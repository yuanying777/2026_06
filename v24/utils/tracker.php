<?php
header('Content-Type: application/json; charset=utf-8');

$dbDir  = __DIR__ . '/../db';
$dbFile = $dbDir . '/tracker.db';

if (!file_exists($dbDir)) {
    mkdir($dbDir, 0777, true);
}

try {
    $pdo = new PDO("sqlite:" . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // ── 일별 집계 테이블 ──────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS func_tracker (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        date          TEXT,
        feature       TEXT,
        visits        INTEGER DEFAULT 0,
        calc_uses     INTEGER DEFAULT 0,
        cta_clicks    TEXT    DEFAULT '{}',
        feedback_yes  INTEGER DEFAULT 0,
        feedback_no   INTEGER DEFAULT 0,
        UNIQUE(date, feature)
    )");

    // ── 개별 세션 로그 테이블 ─────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS func_log (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
        feature       TEXT,
        member_cnt    INTEGER,
        disability    TEXT,
        has_living    INTEGER,
        has_disab_pay INTEGER,
        tax_type      TEXT,
        work_hours    REAL,
        work_days     REAL,
        gross_salary  INTEGER,
        net_salary    INTEGER,
        living_after  INTEGER,
        total_idle    INTEGER,
        total_work    INTEGER,
        diff_amount   INTEGER,
        feedback      TEXT
    )");

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'POST only']);
        exit;
    }

    $input   = json_decode(file_get_contents('php://input'), true);
    $action  = $input['action']  ?? '';
    $feature = preg_replace('/[^a-z0-9_]/', '', strtolower($input['feature'] ?? 'unknown'));
    $today   = date('Y-m-d');

    // 오늘 + feature 행 없으면 삽입
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO func_tracker (date, feature) VALUES (:d, :f)");
    $stmt->execute([':d' => $today, ':f' => $feature]);

    // ── action 분기 ───────────────────────────────────────────────

    // 1) 방문 카운트
    if ($action === 'visit') {
        $stmt = $pdo->prepare("UPDATE func_tracker SET visits = visits + 1 WHERE date = :d AND feature = :f");
        $stmt->execute([':d' => $today, ':f' => $feature]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 2) 계산기 사용 (결과보기) + 세션 로그 저장
    if ($action === 'calc_use') {
        $stmt = $pdo->prepare("UPDATE func_tracker SET calc_uses = calc_uses + 1 WHERE date = :d AND feature = :f");
        $stmt->execute([':d' => $today, ':f' => $feature]);

        $sql = "INSERT INTO func_log (
            feature, member_cnt, disability, has_living, has_disab_pay, tax_type,
            work_hours, work_days, gross_salary, net_salary,
            living_after, total_idle, total_work, diff_amount
        ) VALUES (
            :feature, :member_cnt, :disability, :has_living, :has_disab_pay, :tax_type,
            :work_hours, :work_days, :gross_salary, :net_salary,
            :living_after, :total_idle, :total_work, :diff_amount
        )";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':feature'       => $feature,
            ':member_cnt'    => (int)($input['member_cnt']    ?? 1),
            ':disability'    => (string)($input['disability'] ?? 'light'),
            ':has_living'    => (int)($input['has_living']    ?? 0),
            ':has_disab_pay' => (int)($input['has_disab_pay'] ?? 0),
            ':tax_type'      => (string)($input['tax_type']   ?? 'none'),
            ':work_hours'    => (float)($input['work_hours']  ?? 0),
            ':work_days'     => (float)($input['work_days']   ?? 0),
            ':gross_salary'  => (int)($input['gross_salary']  ?? 0),
            ':net_salary'    => (int)($input['net_salary']    ?? 0),
            ':living_after'  => (int)($input['living_after']  ?? 0),
            ':total_idle'    => (int)($input['total_idle']    ?? 0),
            ':total_work'    => (int)($input['total_work']    ?? 0),
            ':diff_amount'   => (int)($input['diff_amount']   ?? 0),
        ]);
        $logId = $pdo->lastInsertId();
        echo json_encode(['success' => true, 'log_id' => (int)$logId]);
        exit;
    }

    // 3) CTA 클릭
    if ($action === 'cta_click') {
        $ctaKey = preg_replace('/[^a-z0-9_]/', '', strtolower($input['cta'] ?? 'unknown'));
        $stmt   = $pdo->prepare("SELECT cta_clicks FROM func_tracker WHERE date = :d AND feature = :f");
        $stmt->execute([':d' => $today, ':f' => $feature]);
        $row    = $stmt->fetch(PDO::FETCH_ASSOC);
        $clicks = json_decode($row['cta_clicks'] ?? '{}', true);
        $clicks[$ctaKey] = ($clicks[$ctaKey] ?? 0) + 1;
        $json = json_encode($clicks);
        $stmt = $pdo->prepare("UPDATE func_tracker SET cta_clicks = :j WHERE date = :d AND feature = :f");
        $stmt->execute([':j' => $json, ':d' => $today, ':f' => $feature]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 4) 피드백 제출
    if ($action === 'feedback') {
        $logId    = (int)($input['log_id']  ?? 0);
        $feedback = (string)($input['feedback'] ?? '');
        if (!in_array($feedback, ['yes', 'no'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid feedback']);
            exit;
        }
        $col  = $feedback === 'yes' ? 'feedback_yes' : 'feedback_no';
        $stmt = $pdo->prepare("UPDATE func_tracker SET $col = $col + 1 WHERE date = :d AND feature = :f");
        $stmt->execute([':d' => $today, ':f' => $feature]);
        if ($logId > 0) {
            $stmt = $pdo->prepare("UPDATE func_log SET feedback = :fb WHERE id = :id");
            $stmt->execute([':fb' => $feedback, ':id' => $logId]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
