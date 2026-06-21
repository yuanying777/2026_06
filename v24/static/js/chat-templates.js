/* =========================================================
   chat-templates.js  —  AI 메시지 렌더 함수
   백엔드(PHP → Python) 교체와 무관하게 재사용 가능한 순수 빌더
   ========================================================= */

/* ----- HTML 이스케이프 (제목·라벨·href를 innerHTML에 안전하게) ----- */
function escHtml(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/* ----- 텍스트 버블 ----- */
function buildTextBubble(text) {
  const esc = text
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/\n/g, '<br>');
  const wrapped = esc.replace(
    /(\p{Emoji_Presentation}|\p{Extended_Pictographic})/gu,
    '<span class="emoji-native">$1</span>'
  );
  return `<span class="ai-text">${wrapped}</span>`;
}

/* ----- 카드 버블 (단일) -----
   opts: {
     icon?: { fa: 'fa-solid fa-location-dot', cls?: 'icon-grad-brand' },
     title, meta?,
     action?: { label, href }
   }
   ※ 이모지 사용 금지 — 아이콘은 반드시 Font Awesome 객체로                */
function buildCardBubble(opts) {
  let iconHtml = '';
  if (opts.icon && typeof opts.icon === 'object') {
    const cls = opts.icon.cls || 'icon-grad-brand';
    iconHtml = `<i class="card-icon ${escHtml(opts.icon.fa)} ${escHtml(cls)}"></i>`;
  }
  const metaCls = opts.metaAccent ? 'card-meta card-meta-accent' : 'card-meta';
  const meta   = opts.meta
    ? `<div class="${metaCls}">${escHtml(opts.meta)}</div>` : '';
  const action = opts.action
    ? `<a class="card-btn" href="${escHtml(opts.action.href)}" target="_blank" rel="noopener"><span class="btn-text">${escHtml(opts.action.label)}</span></a>`
    : '';
  // opts.href 가 있으면 카드 전체가 클릭 가능한 링크처럼 동작 (실제 이동은 위임 핸들러가 처리)
  const wrapAttr = opts.href
    ? ` class="card-bubble card-clickable" data-href="${escHtml(opts.href)}" role="link" tabindex="0" aria-label="${escHtml(opts.title)} 정보 보기"`
    : ` class="card-bubble"`;
  return (
    `<div${wrapAttr}>` +
      iconHtml +
      `<div class="card-body"><div class="card-title">${escHtml(opts.title)}</div>${meta}</div>` +
      action +
    `</div>`
  );
}

/* ----- 말풍선 내부 인라인 링크 (최종 답변용) -----
   카드 박스 없이 텍스트 하단에 아이콘+제목+액션버튼 한 줄          */
function buildInlineCard(opts) {
  let iconHtml = '';
  if (opts.icon && typeof opts.icon === 'object') {
    const cls = opts.icon.cls || 'icon-grad-brand';
    iconHtml = `<i class="card-icon ${escHtml(opts.icon.fa)} ${escHtml(cls)}"></i>`;
  }
  const meta   = opts.meta ? `<div class="card-meta">${escHtml(opts.meta)}</div>` : '';
  const action = opts.action
    ? `<a class="card-btn" href="${escHtml(opts.action.href)}" target="_blank" rel="noopener"><span class="btn-text">${escHtml(opts.action.label)}</span></a>`
    : '';
  return (
    `<div class="card-inline">` +
      iconHtml +
      `<div class="card-body"><div class="card-title">${escHtml(opts.title)}</div>${meta}</div>` +
      action +
    `</div>`
  );
}

/* ----- 타이핑 점 ----- */
function buildTypingDots() {
  return '<div class="typing-dots"><span></span><span></span><span></span></div>';
}

/* ----- 프로세스 버블 -----
   steps: string[]
   모든 단계는 hidden 으로 시작, 첫 단계만 active
   구조: ps-left(아이콘 + 세로선) | ps-text                    */
function buildProcessBubble(steps) {
  const items = steps.map((s, i) => {
    const cls = i === 0 ? 'active' : 'hidden';
    return (
      `<div class="process-step ${cls}">` +
        `<div class="ps-left">` +
          `<span class="ps-icon"></span>` +
          `<span class="ps-line"></span>` +
        `</div>` +
        `<span class="ps-text">${s}</span>` +
      `</div>`
    );
  }).join('');
  return `<div class="process-steps">${items}</div>`;
}

/* ----- 프로세스 단계 애니메이션 -----
   bubble    : .msg-bubble 요소
   stepDelay : 단계별 딜레이(ms)
   onDone    : 전체 완료 후 콜백
   흐름: active(스피너) → done(체크 + 세로선 등장) → 다음 줄 reveal */
function animateProcess(bubble, stepDelay, onDone) {
  const steps = Array.from(bubble.querySelectorAll('.process-step'));
  let cur = 0;
  function next() {
    if (cur > 0) {
      steps[cur - 1].classList.replace('active', 'done');
    }
    if (cur < steps.length) {
      if (cur > 0) {
        steps[cur].classList.remove('hidden');
        steps[cur].classList.add('active');
      }
      cur++;
      setTimeout(next, stepDelay);
    } else {
      if (onDone) onDone();
    }
  }
  next();
}

/* ----- DOM 헬퍼: 아바타 포함 AI 행 생성 -----
   반환: { row, bubble }  — 호출 측에서 chatMessages에 append   */
function createAiRow() {
  const row    = document.createElement('div');
  row.className = 'msg-row ai-row';
  const avatar = document.createElement('i');
  avatar.className = 'fa-solid fa-robot msg-avatar icon-grad-brand';
  const bubble = document.createElement('div');
  bubble.className = 'msg-bubble ai-bubble';
  row.appendChild(avatar);
  row.appendChild(bubble);
  return { row, bubble };
}
