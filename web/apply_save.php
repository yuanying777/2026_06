<?php
header('Content-Type: application/json; charset=utf-8');

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => '잘못된 요청입니다.']);
    exit;
}

// Get form data
$name      = isset($_POST['name'])      ? trim($_POST['name'])      : '';
$field     = isset($_POST['field'])     ? trim($_POST['field'])     : '';
$phone     = isset($_POST['phone'])     ? trim($_POST['phone'])     : '';
$email     = isset($_POST['email'])     ? trim($_POST['email'])     : '';
$portfolio = isset($_POST['portfolio']) ? trim($_POST['portfolio']) : '';
$message   = isset($_POST['message'])  ? trim($_POST['message'])   : '';
$agree     = isset($_POST['agree'])     ? 'Y' : 'N';
$datetime  = date('Y-m-d H:i:s');

// Validation
if (empty($name) || empty($field) || empty($phone) || empty($email)) {
    echo json_encode(['success' => false, 'message' => '필수 항목을 모두 입력해 주세요.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => '올바른 이메일 형식이 아닙니다.']);
    exit;
}

// CSV file path
$csvFile = __DIR__ . '/apply.csv';

// Create header row if file doesn't exist or is empty
$writeHeader = !file_exists($csvFile) || filesize($csvFile) === 0;

// Open file for append
$fp = fopen($csvFile, 'a');
if (!$fp) {
    echo json_encode(['success' => false, 'message' => '파일 저장 중 오류가 발생했습니다.']);
    exit;
}

// Write BOM + header for new file
if ($writeHeader) {
    fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel compatibility
    fputcsv($fp, ['신청일시', '이름', '분야', '연락처', '이메일', '포트폴리오', '자기소개', '동의여부']);
}

// Sanitize message (remove newlines for CSV)
$message = str_replace(["\r\n", "\r", "\n"], ' ', $message);

// Write data row
fputcsv($fp, [$datetime, $name, $field, $phone, $email, $portfolio, $message, $agree]);
fclose($fp);

echo json_encode(['success' => true, 'message' => '신청이 완료되었습니다.']);
?>
