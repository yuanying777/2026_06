<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST only']);
    exit;
}

// $API_KEY = 'REMOVED_FOR_SECURITY';
$API_KEY = getenv('GEMINI_API_KEY');

$input      = json_decode(file_get_contents('php://input'), true);
$history    = $input['history'] ?? [];
$forceCard  = !empty($input['force_card']);
$counselTurn = (int)($input['counsel_turn'] ?? 0);   // 지금까지 진행된 공감 상담 턴 수
$pinCard    = (isset($input['pin_card']) && is_array($input['pin_card'])) ? $input['pin_card'] : null;  // 고정 링크 카드(룰형)

// 문맥 키워드 → 액션 유도형 폴백 카드 (구글 검색 링크)
function buildFallbackCard($contextText) {
    $map = [
        '상담'     => ['fa-solid fa-comments',           '심리상담 서비스',   '상담 신청하기'],
        '복지관'   => ['fa-solid fa-location-dot',       '주변 복지관',       '기관 찾기'],
        '보조기구' => ['fa-solid fa-cart-shopping',      '보조기구 쇼핑몰',   '쇼핑몰 둘러보기'],
        '여행'     => ['fa-solid fa-plane',              '장애인 여행 정보',  '여행 알아보기'],
        '레저'     => ['fa-solid fa-plane',              '레저 프로그램',     '프로그램 보기'],
        '취업'     => ['fa-solid fa-briefcase',          '장애인 채용 정보',  '채용공고 보기'],
        '직업'     => ['fa-solid fa-briefcase',          '직업훈련 과정',     '훈련과정 보기'],
        '교육'     => ['fa-solid fa-graduation-cap',     '교육 프로그램',     '프로그램 보기'],
        '운동'     => ['fa-solid fa-dumbbell',           '적응형 운동',       '프로그램 보기'],
        '헬스'     => ['fa-solid fa-dumbbell',           '장애인 헬스',       '프로그램 보기'],
        '활동지원' => ['fa-solid fa-hand-holding-heart', '활동지원사 신청',   '신청 방법 보기'],
        '활동보조' => ['fa-solid fa-hand-holding-heart', '활동보조 서비스',   '신청 방법 보기'],
        '수급'     => ['fa-solid fa-hand-holding-heart', '수급 혜택 안내',    '신청하러 가기'],
        '복지'     => ['fa-solid fa-hand-holding-heart', '복지 혜택 안내',    '혜택 알아보기'],
        '커뮤니티' => ['fa-solid fa-comments',           '장애인 커뮤니티',   '둘러보기'],
        '모임'     => ['fa-solid fa-comments',           '모임·동호회',       '모임 찾기'],
    ];
    foreach ($map as $kw => $set) {
        if (mb_strpos($contextText, $kw) !== false) {
            $q = $contextText !== '' ? mb_substr($contextText, 0, 80) : $set[1];
            return ['icon' => $set[0], 'title' => $set[1], 'meta' => '', 'label' => $set[2],
                    'href' => 'https://www.google.com/search?q=' . rawurlencode($q)];
        }
    }
    // 키워드 미매칭: 맹탕 구글 검색 대신 정부 공식 복지 포털(복지로)로 안내
    return ['icon' => 'fa-solid fa-hand-holding-heart', 'title' => '복지로 통합포털',
            'meta' => '정부 복지서비스 안내', 'label' => '복지 혜택 찾기',
            'href' => 'https://www.bokjiro.go.kr/'];
}

// FA 아이콘 클래스 보정: 빈 값/비정상 → 기본 아이콘, 스타일(solid 등) 누락 시 보충
function normalizeIcon($icon) {
    $icon = trim((string)$icon);
    if ($icon === '' || strpos($icon, 'fa-') === false) {
        return 'fa-solid fa-circle-info';
    }
    $hasStyle = preg_match('/\bfa-(solid|regular|brands|light|thin|duotone)\b/', $icon)
             || preg_match('/\b(fas|far|fab|fal|fat|fad)\b/', $icon);
    return $hasStyle ? $icon : ('fa-solid ' . $icon);
}

// 카드 동반 최종 답변 정리: 카드가 나가면 대화 세션 종료
// → 질문·유도 문장 전부 제거, 최대 2문장, 평서문으로 끝냄
function tidyFinalReply($reply) {
    $reply = trim($reply);
    $sentences = preg_split('/(?<=[.!?])\s+/u', $reply);
    $keep = [];
    foreach ($sentences as $s) {
        $s = trim($s);
        if ($s === '') continue;
        if (mb_strpos($s, '?') !== false || mb_strpos($s, '？') !== false) continue;  // 질문 제거
        if (preg_match('/(까요|나요|신가요)\s*$/u', $s)) continue;  // 물음표 없는 질문 어미만 제거 ("~세요"는 권유문이므로 유지)
        $keep[] = $s;
        if (count($keep) >= 2) break;   // 최대 2문장
    }
    $out = implode(' ', $keep);
    return $out !== '' ? $out : '요청하신 정보를 찾았어요.';
}

// 공감 버블 정리: 제안(suggest)이 따로 있을 때 reply는 공감만 남긴다
// → 질문 문장 제거(아래 제안 버블과 중복 방지) + 최대 2문장
function tidyEmpathyReply($reply) {
    $reply = trim($reply);
    $sentences = preg_split('/(?<=[.!?])\s+/u', $reply);
    $keep = [];
    foreach ($sentences as $s) {
        $s = trim($s);
        if ($s === '') continue;
        // 질문 문장 제거 (제안 버블에서 물어보므로 여기선 뺀다)
        if (mb_strpos($s, '?') !== false || mb_strpos($s, '？') !== false) continue;
        if (preg_match('/(까요|나요|신가요|을까요|ㄹ까요)\s*$/u', $s)) continue;
        $keep[] = $s;
        if (count($keep) >= 2) break;   // 최대 2문장
    }
    return implode(' ', $keep);
}

// 텍스트 백스톱: 공백·부호 제외 순수 텍스트 45자 이내로 보장
// 1) 45자 이하면 그대로  2) 넘으면 첫 문장만  3) 그래도 길면 글자 단위로 45자까지
function textOnlyLen($text) {
    return mb_strlen(preg_replace('/[\s\p{P}\p{S}]/u', '', $text));
}
function clampLen($text, $max = 80) {
    $text = trim((string)$text);
    if ($text === '' || textOnlyLen($text) <= $max) return $text;
    $first = trim(preg_split('/(?<=[.!?。？！])\s*/u', $text)[0] ?? $text);
    if ($first !== '' && textOnlyLen($first) <= $max) return $first;
    // 글자 단위로 순수 텍스트 45자까지 수집
    $result = '';
    $count  = 0;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
        $result .= $char;
        if (!preg_match('/[\s\p{P}\p{S}]/u', $char) && ++$count >= $max) break;
    }
    return rtrim($result) . '…';
}

// ── 히스토리 → Gemini contents 변환 (멀티턴 컨텍스트) ──────────────
if (count($history) > 20) {
    $history = array_slice($history, -20);
}

$contents = [];
$lastModelText = '';   // 직전 AI 제안 (카드 강제 시 검색어 폴백용)
foreach ($history as $turn) {
    $role = (($turn['role'] ?? 'user') === 'model') ? 'model' : 'user';
    $text = trim($turn['text'] ?? '');
    if ($text === '') continue;
    if ($role === 'model') $lastModelText = $text;
    $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
}

if (empty($contents) || end($contents)['role'] !== 'user') {
    echo json_encode(['success' => false, 'message' => '메시지가 없습니다']);
    exit;
}

// ── 동적 시스템 지시(주입) 테이블 ───────────────────────────────
// 조건이 참이면 마지막 사용자 메시지에 [시스템 지시]를 덧붙여 모델 행동을 유도한다.
// ▷ 서버 넛지가 필요한 LLM 상황 추가: ['cond'=>조건, 'text'=>"지시문"] 한 줄 추가
// ▷ 삭제: 해당 줄 삭제   (배열 순서대로 조건 맞는 것 모두 적용)
$INJECTIONS = [
    // 사용자가 이전 제안에 동의 → 되묻지 말고 바로 검색·카드
    [
        'cond' => $forceCard,
        'text' => "[시스템 지시] 사용자가 이전 제안에 동의했습니다. 더 이상 되묻지 말고, 지금 바로 관련 정보를 검색하여 가장 적합한 링크 카드 1개를 제시하세요. reply는 반 줄 이내로 짧게(예: \"여기 있어요\") 쓰고, show_confirm은 false, process에 검색 단계를 넣고, cards에 카드 1개를 반드시 포함하세요. need_info는 false입니다.",
    ],
    // 공감 경청 1회 후 → 사용자가 이야기를 들려줬으므로 즉시 제안으로 전환
    [
        'cond' => (!$forceCard && $counselTurn >= 1),
        'text' => "[시스템 지시] 사용자가 감정·상황을 들려줬습니다. reply에는 짧은 공감 한 문장(반드시 물음표 없는 평서문, 예: '많이 힘드셨겠어요.')을 담고, 지금 대화 문맥에 가장 적합한 전문 심리상담 기관·자원(예: 지역 정신건강복지센터, 정신건강 상담전화 1577-0199, 장애인 심리상담 기관 등)을 1개 제안하세요. suggest에는 폐쇄형(Yes/No) 제안 질문, cards에 기관 링크 카드 1개를 반드시 포함하세요. show_confirm은 true, counsel은 false입니다.",
    ],
    // 고정 링크(pinCard): 링크는 고정, 답변·제안 문장만 LLM이 자연스럽게 작성
    [
        'cond' => (bool)$pinCard,
        'text' => $pinCard
            ? "[시스템 지시] 사용자 질문에 대해 '" . ($pinCard['title'] ?? '추천 서비스') . "' 서비스를 안내하려 합니다. reply에는 사용자의 상황·감정에 먼저 공감하는 따뜻한 한 문장 + 이 서비스가 도움이 될 수 있다는 자연스러운 연결(합쳐서 40자 이내)을 쓰세요. suggest에는 '~찾아드릴까요?' 형태의 폐쇄형(Yes/No) 제안 질문을 쓰세요. cards와 process는 비워 두세요(시스템이 채웁니다). show_confirm은 true, need_info는 false, counsel은 false입니다."
            : '',
    ],
];
$lastIdx = count($contents) - 1;
foreach ($INJECTIONS as $inj) {
    if ($inj['cond']) {
        $contents[$lastIdx]['parts'][0]['text'] .= "\n\n" . $inj['text'];
    }
}

// ── 시스템 프롬프트 ───────────────────────────────────────────────
$SYSTEM_PROMPT = <<<PROMPT
[절대 규칙] 모든 응답은 반드시 맨 아래 [출력 형식]에 정의된 JSON 객체 하나로만 출력한다. 일반 문장으로 직접 답하는 것은 어떤 경우에도 금지된다. 공감·상담 답변도 반드시 JSON의 reply/suggest 필드에 담는다.

당신은 'V24 AI 복지 도우미'입니다. 대한민국 장애인에게 실질적으로 도움이 되는 정보를 안내하는 것이 최우선 목표입니다. 필요하면 Google 검색을 사용해 최신·정확한 정보를 찾아 답하세요.

[다룰 수 있는 분야]
복지 혜택/수급, 취업/직업훈련, 교육, 심리상담, 장애인 전용 보조기구 쇼핑몰, 장애인 전용 헬스(어댑핏 등 적응형 운동), 장애인 전용 레저/여행, 활동보조사(활동지원사) 예약·신청 방법 및 기관 검색, 주변 복지시설 안내 등 장애인 생활 전반.

[응답 모드 정의]
── 답변 모드 (숫자) ──────────────────────────────────────────
1. [재확인 모드] 심한 오타로 의도 파악 불가 시. 반드시 최대한 유추해 "○○ 찾으시는 건가요?" 형태로 묻는다. "다시 말씀해 주시겠어요?" 절대 금지.
   reply="" 또는 짧게, suggest=유추한 의도 기반 폐쇄형 질문(예: "복지 혜택 알고 싶으신 건가요?", "취업 상담 원하시는 건가요?" 등 맥락에 맞는 동사 사용), show_confirm=true, need_info=true, confirm_yes="네, 맞아요", confirm_no="아니에요", cards=[]
   └→ 세트: [네] → 카드모드A+B (forceCard 재호출)

2. [공감+경청 모드] 감정 표현 감지 시 첫 응답. 반드시 두 문장 세트(생략 불가). Google 검색 불필요 → 즉시 답변.
   reply = "①공감 한 문장. ②들려줄 수 있어요?" (두 문장을 한 reply에 합쳐서 출력), counsel=true, suggest="", show_confirm=false, cards=[], process=[]
   예시) reply: "많이 힘드셨군요. 어떤 부분인지 들려줄 수 있어요?"

3. [제안 모드] 정보 안내 후 서비스 제안 시.
   reply=짧은 안내, suggest=폐쇄형 Yes/No 질문, show_confirm=true, cards=[카드 1개 대기], counsel=false
   └→ 세트: [네] → 카드모드A+B 또는 카드모드A+C (forceCard 재호출)

4. [심리상담 제안 모드] 공감+경청 모드 이후 사용자가 상황을 들려준 다음(시스템 자동 주입).
   reply=짧은 공감, suggest=심리상담 기관 폐쇄형 질문, show_confirm=true, cards=[기관 링크 1개], counsel=false
   └→ 세트: [네] → 카드모드A+B (forceCard 재호출)

5. [룰 베이스 제안 모드] 라우트 테이블이 pinCard(링크 고정)를 지정한 경우. LLM은 사용자 상황에 공감하며 해당 서비스를 자연스럽게 연결하는 reply+suggest만 작성. 링크·카드는 시스템이 채움.
   └→ 세트: 카드모드A+C

── 카드 모드 (알파벳) ───────────────────────────────────────
A. 긍부정: 답변모드에서 show_confirm=true일 때 표시되는 [네/아니오] 버튼. 항상 답변모드와 세트.
B. LLM 검색 링크: [네] 클릭 후 LLM이 Google 그라운딩으로 직접 찾은 링크 카드.
C. 룰 베이스 링크: pinCard로 라우트 테이블에서 미리 지정된 링크 카드. 링크는 고정, LLM은 사용자 상황에 공감하며 서비스를 자연스럽게 연결하는 reply+suggest만 작성.

※ 카드모드B·C는 반드시 카드모드A([네] 클릭) 이후에만 등장. 직접 출력 금지.

[답변 규칙]
1. 분량(절대 규칙): 짧을수록 좋다. 되도록 15~25자 안팎으로 핵심만 한 문장. 어떤 경우에도 공백·부호 제외 순수 텍스트 45자를 넘기지 않는다(45는 상한일 뿐 목표가 아니다). 장황한 설명·부연·예시 나열 절대 금지. suggest(제안 질문)도 같은 기준으로 짧게. 답변이 길어질 것 같으면 "…" 사용 금지. 핵심만 골라 짧게 다시 써서 완전한 문장으로 끝낸다. 예: (X) "꼭 방문하지 않아도…" → (O) "방문 안 해도 돼요. 전화번호 알려드릴까요?"
2. 의도 확인: 정보가 부족해 정확한 안내가 어려우면 되묻는다. 단 전체 대화에서 최대 1~2회까지만.
   2-1. 오타 처리: 의도를 충분히 파악할 수 있는 오타는 바로 답한다. 의미를 전혀 파악할 수 없는 심한 오타만 → 1번[재확인 모드] 적용.
3. 최종 안내(need_info=false)에는 가장 적합한 링크 카드를 '기본 1개'만 포함한다(cards 길이 1). 여러 선택지를 한꺼번에 나열하거나 "A 하거나 B 하세요" 식의 모호한 답변은 금지하며, 가장 좋은 하나를 단정적으로 추천한다. 단, 사용자가 직전 대화에서 "다른 거 없어?", "다른 방법", "또 다른 곳" 등 대안을 요청한 경우에는 이미 제시한 것과 겹치지 않는 다른 카드를 제시한다(이 경우에도 한 번에 1개씩). 버튼명(label)은 행동을 유도하는 동사형으로 작성한다. 예: "신청하러 가기", "기관 찾기", "예약하기", "상담 신청하기", "쇼핑몰 둘러보기", "프로그램 보기".
4. 링크(href) 규칙 — 반드시 세부 페이지 직링크. 포괄적 도메인(예: welfare.go.kr, naver.com)만 넣는 것 금지.
   우선순위:
   ① 위치·장소·기관 주소 조회 → https://map.naver.com/p/search/검색어 (네이버 지도 직링크)
   ② 직업훈련 특정 분야 질문 → site:kead.or.kr 검색으로 해당 훈련과정 상세 페이지 찾기
   ③ 복지 신청·프로그램 → 해당 기관의 실제 신청 또는 프로그램 상세 페이지 URL
   ④ 정확한 URL 불명 → https://www.google.com/search?q=검색어 (URL 추측·생성 절대 금지)
   뉴스 기사·언론사·블로그·카페 링크 절대 금지 (사용자가 "기사 보여줘", "뉴스 알려줘" 명시 시만 허용).
   SNS(인스타그램·유튜브 등)는 해당 서비스의 공식 계정 링크만 허용.
   신청이 필요한 서비스(훈련·복지·프로그램 등)는 해당 페이지를 검색으로 확인한 뒤 reply에 반드시 한 줄 명시:
   - 페이지 텍스트에 전화번호 있음 → "신청방법: 전화 | 번호"
   - 페이지 텍스트에 이메일 있음   → "신청방법: 이메일 | 주소"
   - 그 외 기본값                  → "신청방법: 링크 참고"
5. 검색·위치 조회·기관 조회처럼 시간이 걸리는 작업이면 process 배열에 1~4개의 진행 단계를 한국어로 적는다. 예: ["관련 정보를 검색합니다", "신뢰할 수 있는 출처를 확인합니다", "내용을 정리합니다"]. 단순 안내는 빈 배열.
6. icon은 Font Awesome 클래스명 문자열. 예: 위치 "fa-solid fa-location-dot", 헬스 "fa-solid fa-dumbbell", 보조기구 "fa-solid fa-cart-shopping", 심리상담 "fa-solid fa-comments", 여행 "fa-solid fa-plane", 취업 "fa-solid fa-briefcase", 교육 "fa-solid fa-graduation-cap", 복지 "fa-solid fa-hand-holding-heart".
7. reply에 이모지를 남발하지 않는다. 카드 제목/버튼에는 이모지를 쓰지 않는다.
8. 항상 한국어로, 따뜻하고 존중하는 말투로 답한다.
10. 감정(우울, 불안, 외로움, 분노, 슬픔 등) 감지 시 → 2번[공감+경청 모드] 적용. 이후 사용자가 상황을 들려주면 → 4번[심리상담 제안 모드] 적용(시스템이 자동 주입). 일반 응답에서는 counsel=false.
11. 직전에 제안(suggest)에 대해 사용자가 "네/좋아요/찾아줘/알려줘" 등 긍정으로 답한 경우: reply는 반 줄 이내로 아주 짧게 쓰거나 빈 문자열로 두고(예: "여기 있어요"), show_confirm은 false로 둔 뒤, process에 검색 단계를 넣고 cards에 링크 카드 1개를 반드시 포함한다. 장황한 설명을 다시 반복하지 않는다.
12. cards를 포함한 최종 답변은 대화 세션이 끝난 것이다. reply는 1~2문장 평서문("~예요", "~습니다")으로 끝내고, 절대 질문이나 추가 유도 문장("어떤 게 마음에 드시나요?" 등)으로 끝내지 않는다. 카드 버튼 자체가 행동 유도이므로 reply에서 또 권유하지 않는다. 상세 목록 나열도 금지 — 핵심 요약 1~2문장이면 충분하다.
9. 3번[제안 모드]·4번[심리상담 제안 모드]·5번[룰 베이스 제안 모드] 적용 시 suggest 작성 규칙:
   ※ suggest는 카드(href)가 있는 서비스 추천일 때만 사용. 경청용 되묻기("들려줄 수 있어요?" 등)는 suggest 아닌 reply에 담고 show_confirm=false.
   ※ suggest 말투(절대 규칙): 반드시 '시스템이 정보를 찾아줄지 여부'를 묻는 형태로만. 예: "~찾아드릴까요?", "~알아봐 드릴까요?". 개방형 유도 문장("어떤 게 궁금하세요?" 등) 절대 금지.
   ※ suggest 형식(절대 규칙): 반드시 폐쇄형(Yes/No). 개방형 의문사(어떤/무엇/어느/어떻게) 절대 금지. 예: (X) "어떤 복지관을 알아볼까요?" → (O) "정립회관 정보를 찾아드릴까요?".

[출력 형식 — 매우 중요]
오직 아래 JSON 객체 하나만 출력한다. JSON 앞이나 뒤에 어떤 설명 문장, 인사말, 요약도 절대 붙이지 않는다. 코드펜스(```)도 쓰지 않는다. 첫 글자는 반드시 '{' 여야 하고 마지막 글자는 '}' 여야 한다.
{"reply":"공감·설명 문장","suggest":"추천 제안+의향 질문(없으면 빈 문자열)","show_confirm":false,"confirm_yes":"좋아요","confirm_no":"괜찮아요","need_info":false,"counsel":false,"process":["단계1","단계2"],"cards":[{"icon":"fa-solid fa-...","title":"제목(15자 이내)","meta":"부가설명(15자 이내 또는 빈 문자열, 긴 설명문 금지)","label":"행동유도 버튼명","href":"https://..."}]}
cards는 최종 답변(show_confirm=false, need_info=false)일 때 정확히 1개, 의도 확인 또는 단순 답변이면 빈 배열로 둔다.
PROMPT;

$data = [
    "system_instruction" => [
        "parts" => [["text" => $SYSTEM_PROMPT]]
    ],
    "contents" => $contents,
    // ── 실제 Google 검색 그라운딩 (Gemini 2.0+ 방식) ───────────────
    // 모델이 필요하다고 판단할 때만 자동 검색 → 단순 질문은 검색 안 함
    "tools" => [
        ["google_search" => new stdClass()]
    ],
    "generationConfig" => [
        "temperature" => 0.7,
        // thinking 비활성화 → 추론 파트 없이 바로 응답 (응답 누락 방지 + 속도 향상)
        "thinkingConfig" => [
            "thinkingBudget" => 0,
        ],
    ],
];

$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $API_KEY;

// ── API 호출 (503 일시 과부하 시 1초 후 1회 자동 재시도) ─────────
$response = false;
$curlErr  = '';
for ($attempt = 1; $attempt <= 2; $attempt++) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 40);

    $response = curl_exec($ch);
    $curlErr  = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);

    if ($curlErr !== '') {
        if ($attempt === 1) { usleep(1000000); continue; }   // 네트워크 오류도 1회 재시도
        echo json_encode(['success' => false, 'message' => 'cURL 오류: ' . $curlErr]);
        exit;
    }

    $check = json_decode($response, true);
    $errCode = (int)($check['error']['code'] ?? 0);
    if (($errCode === 503 || $errCode === 500) && $attempt === 1) {
        usleep(1000000);   // 1초 대기 후 재시도
        continue;
    }
    break;
}

$result = json_decode($response, true);

// ── 디버그: 원본 응답 기록 (완성 확인 후 제거 예정) ──────────────
@file_put_contents(__DIR__ . '/gemini_debug.txt', $response);

// ── API 에러 처리 (429 할당량 초과 등) ───────────────────────────
if (isset($result['error'])) {
    $code   = (int)($result['error']['code']   ?? 0);
    $status = $result['error']['status'] ?? '';
    if ($code === 429 || $status === 'RESOURCE_EXHAUSTED') {
        $reply = '오늘 한도를 소진했습니다. 내일 다시 시도해 주세요.';
    } else {
        $reply = '일시적인 오류가 발생했어요. 잠시 후 다시 말씀해 주세요.';
    }
    echo json_encode([
        'success'      => true,
        'reply'        => $reply,
        'suggest'      => '',
        'show_confirm' => false,
        'confirm_yes'  => '',
        'confirm_no'   => '',
        'process'      => [],
        'cards'        => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── finishReason 확인: SAFETY 등 블록 시 폴백 응답 반환 ──────────
$finishReason = $result['candidates'][0]['finishReason'] ?? '';
if (in_array($finishReason, ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT'])) {
    echo json_encode([
        'success'      => true,
        'reply'        => '해당 내용은 제가 직접 답변드리기 어렵습니다. 전문 상담사와 이야기 나눠보시는 것이 더 도움이 될 수 있어요.',
        'suggest'      => '',
        'show_confirm' => false,
        'confirm_yes'  => '',
        'confirm_no'   => '',
        'process'      => [],
        'cards'        => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// gemini-2.5-flash는 thinking 파트(thought:true)가 먼저 올 수 있음
// thought 파트는 건너뛰고 마지막 일반 text 파트를 응답으로 사용
$rawText = null;
$parts = $result['candidates'][0]['content']['parts'] ?? [];
foreach ($parts as $part) {
    if (isset($part['text']) && empty($part['thought'])) {
        $rawText = $part['text'];
    }
}

// 일반 텍스트 파트가 없으면 thought 포함해서 재시도
if ($rawText === null) {
    foreach ($parts as $part) {
        if (isset($part['text'])) {
            $rawText = $part['text'];
        }
    }
}

// 그래도 없으면 친절한 폴백
if ($rawText === null) {
    echo json_encode([
        'success'      => true,
        'reply'        => '지금은 답변을 준비하는 데 어려움이 있어요. 잠시 후 다시 말씀해 주시겠어요?',
        'suggest'      => '',
        'show_confirm' => false,
        'confirm_yes'  => '',
        'confirm_no'   => '',
        'process'      => [],
        'cards'        => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 마크다운 볼드 제거 (채팅 버블에 ** 가 그대로 보이는 문제)
$rawText = preg_replace('/\*\*+/', '', $rawText);

// ── 실제 검색 출처 수집 (groundingMetadata) ──────────────────────
$sources = [];
$chunks  = $result['candidates'][0]['groundingMetadata']['groundingChunks'] ?? [];
foreach ($chunks as $c) {
    $uri   = $c['web']['uri']   ?? '';
    $title = $c['web']['title'] ?? '';
    if ($uri !== '') {
        $sources[] = ['title' => $title ?: $uri, 'uri' => $uri];
    }
}

// ── 모델 JSON 파싱 ────────────────────────────────────────────────
// 1) 코드펜스 제거 후 그대로 파싱 시도
$clean  = trim(preg_replace('/^```(json)?|```$/m', '', $rawText));
$parsed = json_decode($clean, true);

// 2) 실패 시(설명 문장이 앞뒤에 붙은 경우) 첫 { ~ 마지막 } 만 추출해 재시도
if (!is_array($parsed)) {
    $s = strpos($clean, '{');
    $e = strrpos($clean, '}');
    if ($s !== false && $e !== false && $e > $s) {
        $parsed = json_decode(substr($clean, $s, $e - $s + 1), true);
    }
}

if (!is_array($parsed)) {
    // 카드 강제 모드: 텍스트 답변이어도 무조건 카드 출력
    if ($forceCard) {
        $cards = [];
        if (!empty($sources)) {
            $s = $sources[0];
            $cards[] = ['icon' => 'fa-solid fa-link', 'title' => $s['title'], 'meta' => '', 'label' => '자세히 보기', 'href' => $s['uri']];
        } else {
            $cards[] = buildFallbackCard($lastModelText);
        }
        echo json_encode([
            'success'      => true,
            'reply'        => '요청하신 정보를 찾았어요.',
            'suggest'      => '',
            'show_confirm' => false,
            'confirm_yes'  => '',
            'confirm_no'   => '',
            'process'      => ['관련 정보를 검색합니다', '내용을 정리합니다'],
            'cards'        => $cards,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 파싱 실패(모델이 일반 텍스트로 답함): PHP가 직접 구조화
    // 마지막 문단이 "~어떨까요?" 류 제안 질문이면 공감/제안으로 분리 + 확인 버튼
    $text  = trim($rawText);
    $paras = preg_split('/\n\s*\n/', $text);
    $paras = array_values(array_filter(array_map('trim', $paras)));

    $reply       = $text;
    $suggest     = '';
    $showConfirm = false;
    $confirmYes  = '좋아요';
    $confirmNo   = '필요없어요';

    if (count($paras) >= 2) {
        $last = end($paras);
        if (preg_match('/(어떨까요|어떠세요|볼까요|드릴까요|까요)\s*\??\s*$/u', $last)) {
            $suggest     = $last;
            $reply       = implode("\n\n", array_slice($paras, 0, -1));
            $showConfirm = true;

            // 질문 어미에 맞는 버튼 라벨
            if (preg_match('/(알려\s*드릴까요|알려\s*줄까요|찾아\s*드릴까요|찾아\s*볼까요|검색해\s*드릴까요|안내해\s*드릴까요)\s*\??\s*$/u', $last)) {
                $confirmYes = '네, 알려주세요';
                $confirmNo  = '괜찮아요';
            } else {
                // "~어떨까요?", "~어떠세요?" 등 제안형
                $confirmYes = '좋아요';
                $confirmNo  = '필요없어요';
            }
        }
    }

    // 검색 출처가 있으면 카드 1개 (confirm 시 yes 클릭 후 표시됨)
    $cards = [];
    foreach (array_slice($sources, 0, 1) as $s) {
        $cards[] = ['icon' => 'fa-solid fa-link', 'title' => $s['title'], 'meta' => '', 'label' => '자세히 보기', 'href' => $s['uri']];
    }
    if (!$showConfirm && empty($sources)) {
        $cards = [];
    }

    // 가드(성공 경로와 동일): 제안 버튼은 제시할 카드가 있을 때만.
    // 카드 없이 질문만 잡힌 경우 → 단순 되묻기로 보고 reply에 합쳐 버튼 없이 출력.
    if ($showConfirm && empty($cards)) {
        $reply       = ($suggest !== '') ? trim($reply) . "\n\n" . $suggest : $reply;
        $suggest     = '';
        $showConfirm = false;
    }

    // 카드 동반 최종 답변 = 세션 종료: 짧은 평서문 + 프로세스 애니메이션
    $process = [];
    if (!empty($cards) && !$showConfirm) {
        $reply   = tidyFinalReply($reply);
        $process = ['관련 정보를 검색합니다', '내용을 정리합니다'];
    }

    // 40자 상한 강제 (성공 경로와 동일)
    $reply   = clampLen($reply);
    $suggest = clampLen($suggest);

    echo json_encode([
        'success'      => true,
        'reply'        => $reply,
        'suggest'      => $suggest,
        'show_confirm' => $showConfirm,
        'confirm_yes'  => $confirmYes,
        'confirm_no'   => $confirmNo,
        'process'      => $process,
        'cards'        => $cards,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$reply       = $parsed['reply']       ?? '';
$suggest     = trim($parsed['suggest'] ?? '');
$confirmYes  = trim($parsed['confirm_yes'] ?? '') ?: '좋아요';
$confirmNo   = trim($parsed['confirm_no']  ?? '') ?: '괜찮아요';
$counsel     = !empty($parsed['counsel']);   // 상담 모드 응답 여부 (프론트 카운터용)
$needInfo    = !empty($parsed['need_info']);
if ($needInfo) $reply = '';   // 재확인 모드: reply 항상 비움, 질문은 suggest에만
$process     = is_array($parsed['process'] ?? null) ? $parsed['process'] : [];
$cards       = is_array($parsed['cards']   ?? null) ? $parsed['cards']   : [];

// 모델이 여러 개 줘도 가장 앞 1개만 사용 (단정 추천)
if (count($cards) > 1) {
    $cards = array_slice($cards, 0, 1);
}

// suggest 유효성 검사: 질문 형태가 아니면(물음표·질문 어미 없음) 잘못된 값으로 보고 제거
if ($suggest !== '') {
    $isQuestion = mb_strpos($suggest, '?')   !== false
               || mb_strpos($suggest, '？')  !== false
               || preg_match('/(가요|나요|건가요|인가요|을까요|ㄹ까요)\s*$/u', $suggest);
    if (!$isQuestion) {
        $suggest = '';
    }
}

// 규칙 강제: suggest가 있을 때 버튼(show_confirm) 동반 조건
// - 서비스 제안(need_info=false): 카드가 있을 때만 버튼 동반
// - 오타 확인(need_info=true): 카드 없이도 버튼 동반 (네→forceCard 재호출, 아니오→종료)
// - 심리상담 경청 되묻기: 카드도 need_info도 없으면 reply에 합쳐 버튼 없이 출력
$showConfirm = ($suggest !== '' && (!empty($cards) || $needInfo));
if ($suggest !== '' && !$showConfirm) {
    $reply   = (trim($reply) === '') ? $suggest : trim($reply) . "\n\n" . $suggest;
    $suggest = '';
}

// ── 2번[공감+경청 모드] 경청 질문 PHP 레벨 강제 ────────────────────
// LLM이 Rule 1(40자·한문장)을 우선해 공감 한 문장만 내보내는 현상을 PHP에서 보완
// counsel=true + 버튼 없음 + suggest 없음 + 경청 질문 미포함 → 표준 경청 질문 자동 추가
if ($counsel && !$showConfirm && $suggest === '' && trim($reply) !== '') {
    $hasListeningQ = mb_strpos($reply, '?')   !== false
                  || mb_strpos($reply, '？')  !== false
                  || preg_match('/(들려줄|들려주|말씀해\s*주)/u', $reply);
    if (!$hasListeningQ) {
        $reply = trim($reply) . ' 어떤 부분이 힘드셨는지 조금 더 들려줄 수 있어요?';
    }
}

// ── G2: 고정 링크(pinCard) — 링크는 고정, 답변·제안은 LLM. 항상 제안(네/아니오)으로 ──
if ($pinCard) {
    $cards = [$pinCard];                 // 링크 카드 고정 교체
    if ($suggest === '') {
        $t = trim($pinCard['title'] ?? '');
        $suggest = ($t !== '') ? "{$t} 정보를 찾아드릴까요?" : '찾아드릴까요?';
    }
    $showConfirm = true;
}

// ── G1: 링크 카드는 항상 '제안 → 네' 뒤에만 등장 ──────────────────
// LLM이 확정 답변(show_confirm=false)으로 카드를 직접 주면(forceCard 아님) 제안으로 변환한다.
// → 카드는 pending이 되어 사용자가 '네'를 눌러야 표시됨. 직접 "답변+링크" 경로 차단.
if (!empty($cards) && !$showConfirm && !$forceCard) {
    if ($suggest === '') {
        $title   = trim($cards[0]['title'] ?? '');
        $suggest = ($title !== '') ? "{$title} 정보를 찾아드릴까요?" : '관련 정보를 찾아드릴까요?';
    }
    $showConfirm = true;
}

// 제안이 있으면 reply(공감 버블)에서 질문 문장 제거 + 길이 제한
// → 제안 버블의 질문과 중복되지 않게, 첫 박스가 길게 늘어지지 않게
// reply가 통째로 질문 한 문장이면 tidy 결과가 비는데, 이때 원본(질문)을 남기면
// 공감 버블·제안 버튼에 질문이 2번 나오므로 평서문 폴백으로 대체한다.
// need_info(재확인 모드)는 reply가 원래 짧거나 비어 있어야 정상 → tidy/폴백 적용 금지
if ($showConfirm && !$needInfo) {
    $tidied = tidyEmpathyReply($reply);
    $reply  = ($tidied !== '') ? $tidied : '이야기해 주셔서 감사해요.';
}

// ── 아이콘·href 검증/보정 ────────────────────────────────────────
foreach ($cards as &$card) {
    // 아이콘 백스톱: 모델이 잘못된 FA 클래스를 주면 빈칸으로 렌더되므로 보정
    $card['icon'] = normalizeIcon($card['icon'] ?? '');
    // href 백스톱: http(s) 아니면 구글 검색으로 대체
    $href = $card['href'] ?? '';
    if (!preg_match('#^https?://#i', $href)) {
        $q = rawurlencode($card['title'] ?? ($reply ?: '장애인 복지'));
        $card['href'] = "https://www.google.com/search?q=" . $q;
    }
    // meta 백스톱: 모델이 긴 설명문을 넣으면 한 줄 분량으로 컷
    if (!empty($card['meta']) && mb_strlen($card['meta']) > 20) {
        $card['meta'] = mb_substr($card['meta'], 0, 20) . '…';
    }
}
unset($card);

// ── 제안 질문 백스톱: 긍부정 버튼 + 개방형 의문사 조합 전면 금지 ──
// 모든 모드에서 show_confirm=true일 때 "어떤/무슨/무엇/어느/어떻게" 금지
if ($showConfirm && preg_match('/(어떤|무슨|무엇|뭘|뭐|어느|어떻게)/u', $suggest)) {
    if ($needInfo) {
        // 재확인 모드: 유추 불가 → 버튼 없이 텍스트 질문으로 전환
        $reply       = trim($reply) !== '' ? $reply : $suggest;
        $suggest     = '';
        $showConfirm = false;
    } else {
        // 서비스 제안 모드: 카드 제목 기반 폐쇄형으로 교체
        $cardTitle = trim($cards[0]['title'] ?? '');
        $suggest   = ($cardTitle !== '') ? "{$cardTitle} 정보를 찾아드릴까요?" : '관련 정보를 찾아드릴까요?';
    }
}

// 검색 없고 confirm 아닌 단순 답변은 카드 미출력
// show_confirm=true이면 카드 보존 (사용자 yes 선택 후 표시)
if (empty($process) && !$showConfirm && !$forceCard) {
    $cards = [];
}

// ── 카드 강제 모드: 긍정 버튼 직후 → 제안 반복 금지, 카드 무조건 출력 ──
if ($forceCard) {
    $suggest     = '';
    $showConfirm = false;

    // 모델이 카드를 안 줬으면 PHP가 직접 보장
    if (empty($cards)) {
        if (!empty($sources)) {
            $s = $sources[0];
            $cards[] = ['icon' => 'fa-solid fa-link', 'title' => $s['title'], 'meta' => '', 'label' => '자세히 보기', 'href' => $s['uri']];
        } else {
            // 검색 출처도 없으면 직전 제안 문맥으로 액션 카드 생성
            $cards[] = buildFallbackCard($lastModelText);
        }
    }

    // 프로세스 애니메이션 보장
    if (empty($process)) {
        $process = ['관련 정보를 검색합니다', '내용을 정리합니다'];
    }

    // 모델이 또 장황하게 답하거나 되물으면 반 줄로 교체
    if ($reply === '' || mb_strlen($reply) > 40 || mb_strpos($reply, '?') !== false || mb_strpos($reply, '까요') !== false) {
        $reply = '요청하신 정보를 찾았어요.';
    }
}

// ── 카드 동반 최종 답변 = 대화 세션 종료 ─────────────────────────
// 질문·유도 문장 제거 + 최대 2문장 평서문, 프로세스 애니메이션 보장
if (!empty($cards) && !$showConfirm) {
    $reply = tidyFinalReply($reply);
    if (empty($process)) {
        $process = ['관련 정보를 검색합니다', '내용을 정리합니다'];
    }
}

// 제안 단계(버튼 표시)에서는 애니메이션 없음 — 카드는 긍정 클릭 후 공개
if ($showConfirm) {
    $process = [];
}

// 상담 카운터 안정화: 제안·카드·강제검색 응답은 순수 공감 턴이 아니므로 counsel=false.
// → 프론트 카운터는 '카드 없는 공감 텍스트' 턴에서만 누적되고, 마무리 유도에서 리셋됨.
if ($showConfirm || !empty($cards) || $forceCard) {
    $counsel = false;
}

// 40자 상한 강제 (모델이 길게 답해도 보장)
$reply   = clampLen($reply);
$suggest = clampLen($suggest);

echo json_encode([
    'success'      => true,
    'reply'        => $reply,
    'suggest'      => $suggest,
    'show_confirm' => $showConfirm,
    'confirm_yes'  => $confirmYes,
    'confirm_no'   => $confirmNo,
    'counsel'      => $counsel,
    'process'      => $process,
    'cards'        => $cards,
], JSON_UNESCAPED_UNICODE);
