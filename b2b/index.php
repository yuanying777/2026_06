<?php
// SQLite3 미지원 또는 DB 미생성 시 index.html로 리다이렉트
if (!class_exists('SQLite3')) {
    header('Location: index.html');
    exit;
}

$dbPath = __DIR__ . '/db/cards.db';

if (!file_exists($dbPath)) {
    header('Location: index.html');
    exit;
}

try {
    $db = new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
} catch (Exception $e) {
    header('Location: index.html');
    exit;
}

$cardsResult = $db->query("SELECT * FROM cards ORDER BY id");
$cards = [];
while ($row = $cardsResult->fetchArray(SQLITE3_ASSOC)) {
    $tagsResult = $db->query("SELECT tag FROM card_tags WHERE card_id = " . (int)$row['id']);
    $tags = [];
    while ($tagRow = $tagsResult->fetchArray(SQLITE3_ASSOC)) {
        $tags[] = $tagRow['tag'];
    }
    $row['tags'] = $tags;
    $cards[] = $row;
}
$db->close();
?>
<!DOCTYPE html>
<html lang="ko">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ESG 프로그램 | 브이드림</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/dist/tabler-icons.min.css" />
  <link rel="stylesheet" href="vdreeam.css" />
</head>
<body>

  <!-- TOP NAV -->
  <nav class="navigation">
    <div class="mo-nav main-page">
      <a href="#" class="logo">
        <img src="https://www.vdream.co.kr/images/logo-black.svg" alt="브이드림 로고">
      </a>
      <div class="nav">
        <button class="nav-btn" id="moMenuBtn" aria-label="메뉴 열기">
          <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M3 5h14M3 10h14M3 15h14" stroke="#111827" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </button>
      </div>
      <div class="nav__overlay" id="moMenuOverlay" style="display: none;"></div>
      <div class="nav__list" id="moMenuList" style="display: none;">
        <a href="#">회사소개</a>
        <a href="#">V-MATCH</a>
        <a href="#">V-WORK</a>
        <a href="#" class="on">B2B 솔루션</a>
        <a href="#">BLOG</a>
      </div>
    </div>

    <div class="pc-nav-wrapper">
      <div class="nav-background main-page">
        <div class="pc-nav">
          <a href="#" class="logo">
            <img src="https://www.vdream.co.kr/images/logo-black.svg" alt="브이드림 로고">
          </a>
          <div class="nav">
            <a href="#">회사소개</a>
            <a href="#">V-MATCH</a>
            <a href="#">V-WORK</a>
            <a href="#" class="on">B2B 솔루션</a>
            <a href="#">BLOG</a>
          </div>
        </div>
      </div>
    </div>
  </nav>

  <div class="main-wrapper">
    <!-- SUB NAV -->
    <div class="snb">
      <div class="snb-inner">
        <a href="#" class="active">ESG 프로그램</a>
        <a href="#">장애인 고용 신고 대행</a>
        <a href="#">API 요청</a>
        <a href="#">계약서 작성 가이드</a>
        <a href="#">연구 협업/장애인 실증</a>
        <a href="#">V-WORK</a>
      </div>
    </div>

    <!-- CARDS -->
    <div class="cards-wrap">
      <div class="section-header">
        <span class="section-tag">함께 만드는 공간</span>
        <p class="section-title">다름이 만나 새로운 경험이 됩니다</p>
        <p class="section-desc">
          장애인과 비장애인이 한 공간에서 함께 보고, 듣고, 만들고, 즐기는 프로그램들을 소개합니다.<br>
          누군가의 일상을 특별하게 만드는 것이 아니라, 모두의 일상을 함께 채워가는 이야기입니다.
        </p>
      </div>

      <div class="grid">
        <?php foreach ($cards as $card): ?>
        <div class="card">
          <div class="card-top">
            <div class="card-icon icon-<?= htmlspecialchars($card['category_key']) ?>">
              <i class="<?= htmlspecialchars($card['icon_class']) ?>" style="font-size:20px" aria-hidden="true"></i>
            </div>
            <span class="card-badge badge-<?= htmlspecialchars($card['category_key']) ?>">
              <?= htmlspecialchars($card['category_label']) ?>
            </span>
          </div>
          <div>
            <p class="card-title"><?= htmlspecialchars($card['title']) ?></p>
            <p class="card-sub"><?= htmlspecialchars($card['description']) ?></p>
          </div>
          <div class="divider"></div>
          <div class="tags">
            <?php foreach ($card['tags'] as $tag): ?>
            <span class="tag"><?= htmlspecialchars($tag) ?></span>
            <?php endforeach; ?>
          </div>
          <p class="msg">"<?= htmlspecialchars($card['quote']) ?>"</p>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <footer>
      <strong>브이드림</strong><br>
      장애인과 기업이 함께 만드는 진정성 있는 ESG 상생 프로그램<br><br>
      © 2025 V-Dream. All rights reserved.
    </footer>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const menuBtn = document.getElementById('moMenuBtn');
      const overlay = document.getElementById('moMenuOverlay');
      const menuList = document.getElementById('moMenuList');
      if (menuBtn && overlay && menuList) {
        menuBtn.addEventListener('click', function () {
          const isOpen = menuList.style.display === 'flex';
          menuList.style.display = isOpen ? 'none' : 'flex';
          overlay.style.display  = isOpen ? 'none' : 'block';
        });
        overlay.addEventListener('click', function () {
          menuList.style.display = 'none';
          overlay.style.display  = 'none';
        });
      }
    });
  </script>

</body>
</html>
