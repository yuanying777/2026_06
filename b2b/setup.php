<?php
$dbPath = __DIR__ . '/db/cards.db';
if (file_exists($dbPath)) {
    echo "이미 DB가 존재합니다. 삭제 후 다시 실행하세요: db/cards.db";
    exit;
}

$db = new SQLite3($dbPath);

$db->exec("
  CREATE TABLE cards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_key TEXT NOT NULL,
    category_label TEXT NOT NULL,
    icon_class TEXT NOT NULL,
    title TEXT NOT NULL,
    description TEXT NOT NULL,
    quote TEXT NOT NULL
  );
  CREATE TABLE card_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    card_id INTEGER NOT NULL,
    tag TEXT NOT NULL,
    FOREIGN KEY (card_id) REFERENCES cards(id)
  );
");

$cards = [
  [
    'category_key'   => 'art',
    'category_label' => '미술',
    'icon_class'     => 'ti ti-palette',
    'title'          => '장애인 아티스트 특별 전시',
    'description'    => '사옥 로비가 갤러리로 변합니다. 장애인 작가의 작품이 전시되고, 작가가 직접 도슨트로 나서 자신의 이야기를 들려줍니다. 작품 앞에서 나누는 대화가 진짜 연결이 됩니다.',
    'quote'          => '예술은 장벽 없이, 누구나 감상하고 누구나 창작할 수 있습니다.',
    'tags'           => ['팝업 전시', '오프닝 도슨트 투어', '친필 사인회', '미니 토크'],
  ],
  [
    'category_key'   => 'perf',
    'category_label' => '공연',
    'icon_class'     => 'ti ti-music',
    'title'          => '배리어프리 콘서트 & 매칭 공연',
    'description'    => '발달장애인 밴드와 오케스트라가 사내 음악회 무대에 오릅니다. 시각장애인을 위한 암전(暗電) 콘서트로 음악을 귀로만 듣는 경험도 함께 합니다.',
    'quote'          => '눈을 감고 들을 때, 음악이 더 깊이 닿습니다.',
    'tags'           => ['발달장애인 밴드·오케스트라', '암전 콘서트', '사내 음악회'],
  ],
  [
    'category_key'   => 'culture',
    'category_label' => '조직문화',
    'icon_class'     => 'ti ti-users',
    'title'          => '원스톱 사내 장애인 고용·소통 워크숍',
    'description'    => '장애·비장애 임직원이 함께 참여하는 공감 레크리에이션과 인터뷰 기반 \'인생 프로필\' 촬영을 진행합니다. 같은 팀이라는 감각을 몸으로 익히는 시간입니다.',
    'quote'          => '우리는 원팀입니다. 그 감각을 함께 만드는 하루.',
    'tags'           => ['공감 레크리에이션', '인생 프로필 촬영', '화합 워크숍'],
  ],
  [
    'category_key'   => 'tech',
    'category_label' => '기술',
    'icon_class'     => 'ti ti-device-laptop',
    'title'          => '배리어프리 IT·웹 접근성 해커톤 대회',
    'description'    => '기업 개발자와 장애인 사용자가 한 팀이 되어 앱·웹의 접근성 개선 아이디어를 직접 만들어봅니다. 사용자가 기획자가 되는 경진대회입니다.',
    'quote'          => '장애인도 편리한 기술이 결국 모두에게 편리한 기술입니다.',
    'tags'           => ['개발자·장애인 협업', '접근성 아이디어 경진', '시상식'],
  ],
  [
    'category_key'   => 'sports',
    'category_label' => '체육',
    'icon_class'     => 'ti ti-ball-basketball',
    'title'          => '스포츠 연계 \'임직원 X 선수\' 매치 Day',
    'description'    => '휠체어 농구, 시각장애인 축구 체험 경기와 장애인 연예인 초청 연합 운동회를 함께 진행합니다. 땀방울로 연결되는 순간, 응원이 진심이 됩니다.',
    'quote'          => '땀방울로 하나가 되다. 함께하는 스포츠는 경계가 없습니다.',
    'tags'           => ['휠체어 농구', '시각장애인 축구', '연합 운동회'],
  ],
  [
    'category_key'   => 'life',
    'category_label' => '복지',
    'icon_class'     => 'ti ti-camera',
    'title'          => '장애인 가족 대상 \'인생 사진관\' 팝업',
    'description'    => '사옥 내 전문 헤어·메이크업 팀과 포토그래퍼가 함께하는 프리미엄 팝업 스튜디오를 운영합니다. 장애인 당사자와 가족이 가장 빛나는 순간을 사진으로 남깁니다.',
    'quote'          => '가장 빛나는 순간을 선물합니다. 그 기억이 오래 남도록.',
    'tags'           => ['전문 스튜디오 촬영', '헤어·메이크업', '가족 액자 증정'],
  ],
  [
    'category_key'   => 'market',
    'category_label' => '상생',
    'icon_class'     => 'ti ti-shopping-bag',
    'title'          => '\'가치소비\' 사내 플리마켓 & 팝업스토어',
    'description'    => '장애인 표준사업장 물품으로 구성된 사내 마켓을 운영합니다. 구매 인증 이벤트, 매칭그랜트 기부식과 함께 소비가 연대가 되는 경험을 만듭니다.',
    'quote'          => '착한 소비가 일상이 됩니다. 사는 것만으로 함께할 수 있습니다.',
    'tags'           => ['표준사업장 물품', '럭키드로우', '매칭그랜트 기부'],
  ],
  [
    'category_key'   => 'cafe',
    'category_label' => '카페',
    'icon_class'     => 'ti ti-coffee',
    'title'          => '장애인 바리스타 카페 팝업',
    'description'    => '사내 장애인 직원이 직접 운영하는 하루짜리 카페가 열립니다. 커피 한 잔을 건네는 손길 속에 동료의 또 다른 모습이 담깁니다. 바리스타는 옆자리 동료입니다.',
    'quote'          => '커피 한 잔이 전하는 것은 맛이 아니라 마음입니다.',
    'tags'           => ['재직 직원 운영', '핸드드립 시연', '커피 증정'],
  ],
  [
    'category_key'   => 'sign',
    'category_label' => '소통',
    'icon_class'     => 'ti ti-hand-stop',
    'title'          => '점자·수어 원데이 클래스',
    'description'    => '사내 장애인 직원이 강사로 나서 수어와 점자를 가르쳐줍니다. 배움의 방향이 바뀌는 순간, 관계의 깊이도 달라집니다. 동료에게 "안녕"을 수어로 건네보세요.',
    'quote'          => '가르치는 사람이 달라지면, 배움이 연결이 됩니다.',
    'tags'           => ['재직 직원 강사', '수어 기초', '점자 체험'],
  ],
  [
    'category_key'   => 'mentor',
    'category_label' => '강연',
    'icon_class'     => 'ti ti-speakerphone',
    'title'          => '장애인 직무 전문가 멘토 특강',
    'description'    => '각 분야에서 전문성을 쌓아온 장애인 직무 전문가를 강연자로 초청합니다. 재직 동료 혹은 외부 연사로, 직무 이야기와 삶의 이야기를 함께 나눕니다.',
    'quote'          => '전문가의 조건은 하나입니다. 그 일을 누구보다 잘 아는 것.',
    'tags'           => ['직무 전문가 초청', 'Q&A 세션', '사내 강연'],
  ],
  [
    'category_key'   => 'game',
    'category_label' => '인식',
    'icon_class'     => 'ti ti-puzzle',
    'title'          => '장애 인식 개선 보드게임·퀴즈 대회',
    'description'    => '게임을 통해 장애에 대한 다양한 이야기를 자연스럽게 나눕니다. 딱딱한 교육이 아닌, 웃으면서 알아가는 방식으로 인식이 바뀌는 시간입니다.',
    'quote'          => '함께 웃으며 알아가는 것, 그것이 진짜 인식 개선입니다.',
    'tags'           => ['팀 대항 보드게임', 'OX 퀴즈', '시상 이벤트'],
  ],
  [
    'category_key'   => 'cook',
    'category_label' => '요리',
    'icon_class'     => 'ti ti-tools-kitchen-2',
    'title'          => '장애인 셰프와 함께하는 요리·제빵 클래스',
    'description'    => '외부 장애인 셰프를 초청해 함께 요리하는 클래스를 엽니다. 레시피를 따라가며 나누는 대화 속에서, 음식이 완성되는 것보다 더 많은 것이 만들어집니다.',
    'quote'          => '같은 재료로 함께 만든 음식은 더 맛있습니다.',
    'tags'           => ['장애인 셰프 초청', '쿠킹·베이킹 클래스', '시식 나눔'],
  ],
];

$stmtCard = $db->prepare("
  INSERT INTO cards (category_key, category_label, icon_class, title, description, quote)
  VALUES (:cat_key, :cat_label, :icon, :title, :desc, :quote)
");
$stmtTag = $db->prepare("
  INSERT INTO card_tags (card_id, tag) VALUES (:card_id, :tag)
");

foreach ($cards as $card) {
    $stmtCard->bindValue(':cat_key',   $card['category_key']);
    $stmtCard->bindValue(':cat_label', $card['category_label']);
    $stmtCard->bindValue(':icon',      $card['icon_class']);
    $stmtCard->bindValue(':title',     $card['title']);
    $stmtCard->bindValue(':desc',      $card['description']);
    $stmtCard->bindValue(':quote',     $card['quote']);
    $stmtCard->execute();
    $stmtCard->reset();

    $cardId = $db->lastInsertRowID();
    foreach ($card['tags'] as $tag) {
        $stmtTag->bindValue(':card_id', $cardId);
        $stmtTag->bindValue(':tag',     $tag);
        $stmtTag->execute();
        $stmtTag->reset();
    }
}

$db->close();
$tagCount = 0;
foreach ($cards as $c) { $tagCount += count($c['tags']); }
echo "DB 생성 완료 (" . count($cards) . "개 카드, " . $tagCount . "개 태그)";
