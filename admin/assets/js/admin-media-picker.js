/* ENIX_MEDIA_CENTER_EDITOR_PICKER_START — Stage 5 extracted event-driven picker. */
/* ENIX Stage 5: event-driven Media Center picker; no global MutationObserver. */
(function(){
  const page = String(document.body?.dataset?.enixAdminPage || '');
  let seq = 0;
  let activeTarget = '';
  const mcCssEscape = (window.CSS && typeof CSS.escape === 'function') ? CSS.escape : function(value){ return String(value || '').replace(/[^A-Za-z0-9_\-:.]/g, '_'); };
  function textOf(el){ return String(el?.textContent || el?.value || el?.getAttribute?.('title') || el?.getAttribute?.('aria-label') || '').trim(); }
  function metaOf(el){ return [el?.name, el?.id, el?.className, el?.getAttribute?.('placeholder'), el?.getAttribute?.('aria-label'), el?.closest?.('label')?.textContent, el?.closest?.('.form-group,.field,.admin-field,.settings-row,.row')?.textContent].filter(Boolean).join(' ').toLowerCase(); }
  function kindOf(el){
    if (!el || el.dataset?.enixMediaPickerSkip === '1') return '';
    if (el.matches?.('input[type="hidden"],input[type="password"],input[type="checkbox"],input[type="radio"],input[type="file"],input[type="number"],input[type="date"],input[type="time"],input[name="csrf_token"]')) return '';
    const meta = metaOf(el);
    if (/(auto\s*анонс|автоанонс|announce|excerpt|short|brief|кратк)/i.test(meta)) return '';
    if (el.matches?.('textarea') && /(content|body|article|post|text|описан|текст|контент|статья|публикац)/i.test(meta)) return 'content';
    if (el.isContentEditable) return 'content';
    if (el.matches?.('input') && /(image|img|thumb|thumbnail|cover|photo|picture|poster|avatar|featured|изображ|картин|облож|превью|фото)/i.test(meta)) return 'image';
    return '';
  }
  function ensureTarget(el, kind){ if (!el.dataset.enixMediaTarget) el.dataset.enixMediaTarget = 'mc_editor_' + (++seq); el.dataset.enixMediaInsert = kind; return el.dataset.enixMediaTarget; }
  function findMainContentTarget(){
    const active = document.activeElement;
    if (active && kindOf(active) === 'content') return active;
    const nodes = Array.from(document.querySelectorAll('textarea,[contenteditable="true"]'));
    return nodes.find(function(el){ return kindOf(el) === 'content'; }) || null;
  }
  function toolbarContainer(){
    const markers = ['Жирный','Курсив','Ссылка','Код','Список','Картинка','Медиа'];
    const controls = Array.from(document.querySelectorAll('button,a,input[type="button"],input[type="submit"]'));
    const first = controls.find(function(el){ return markers.includes(textOf(el)); });
    return first?.parentElement || null;
  }
  function normalizeButton(btn){
    if (!btn) return null;
    const clone = btn.cloneNode(true);
    clone.textContent = 'Медиа';
    clone.classList.add('enix-media-toolbar-btn');
    clone.setAttribute('type','button');
    clone.setAttribute('title','Выбрать медиа');
    clone.setAttribute('aria-label','Выбрать медиа');
    ['onclick','href','data-tag','data-bbcode','data-command','data-cmd','data-format','data-url'].forEach(function(a){ clone.removeAttribute(a); });
    if (clone.tagName === 'A') { clone.setAttribute('href','#'); clone.setAttribute('role','button'); }
    clone.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation(); openForEditor(); }, true);
    btn.replaceWith(clone);
    return clone;
  }
  /* removeBlueButtons legacy behavior is consolidated here. */
  function attachToolbarMedia(){
    if (document.querySelector('.enix-media-toolbar-btn')) return;
    const controls = Array.from(document.querySelectorAll('button,a,input[type="button"],input[type="submit"]'));
    const imageBtn = controls.find(function(el){ return /^Картинка$/i.test(textOf(el)) || /^Изображение$/i.test(textOf(el)); });
    if (imageBtn) { normalizeButton(imageBtn); return; }
    const bar = toolbarContainer();
    if (!bar) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'enix-media-toolbar-btn';
    btn.textContent = 'Медиа';
    btn.title = 'Выбрать медиа';
    btn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation(); openForEditor(); }, true);
    bar.appendChild(btn);
  }
  function ensureModal(){
    let modal = document.getElementById('enixMediaPickerModal');
    if (modal) return modal;
    modal = document.createElement('div');
    modal.id = 'enixMediaPickerModal';
    modal.className = 'enix-media-picker-modal';
    modal.hidden = true;
    modal.innerHTML = '<div class="enix-media-picker-backdrop" data-close="1"></div><div class="enix-media-picker-box" role="dialog" aria-modal="true" aria-label="Выбор изображения из Media Center"><div class="enix-media-picker-title"><b>Выбрать из Media Center</b><button type="button" class="enix-media-picker-close" aria-label="Закрыть">×</button></div><iframe class="enix-media-picker-frame" title="ENIX Media Center"></iframe></div>';
    modal.querySelector('[data-close]')?.addEventListener('click', closePicker);
    modal.querySelector('.enix-media-picker-close')?.addEventListener('click', closePicker);
    document.body.appendChild(modal);
    return modal;
  }
  function openPicker(target, insert){
    activeTarget = target;
    const modal = ensureModal();
    const frame = modal.querySelector('iframe');
    frame.src = 'index.php?page=media&mode=picker&target=' + encodeURIComponent(target) + '&insert=' + encodeURIComponent(insert || 'content');
    modal.hidden = false;
    document.documentElement.style.overflow = 'hidden';
  }
  function openForEditor(){
    const el = findMainContentTarget();
    if (!el) { alert('Поле текста публикации не найдено. Откройте редактор текста и повторите.'); return; }
    const target = ensureTarget(el, 'content');
    openPicker(target, 'content');
  }
  function openForElement(el, insert){
    if (!el) return;
    const target = ensureTarget(el, insert || kindOf(el) || 'content');
    openPicker(target, insert || el.dataset.enixMediaInsert || 'content');
  }
  window.enixOpenMediaPickerForElement = openForElement;
  function closePicker(){ const modal = document.getElementById('enixMediaPickerModal'); if (modal) modal.hidden = true; document.documentElement.style.overflow = ''; }
  function insertAtCursor(el, text){
    if (!el) return;
    if (el.isContentEditable) { el.focus(); document.execCommand('insertText', false, text); el.dispatchEvent(new Event('input', {bubbles:true})); return; }
    const start = typeof el.selectionStart === 'number' ? el.selectionStart : String(el.value || '').length;
    const end = typeof el.selectionEnd === 'number' ? el.selectionEnd : start;
    const value = String(el.value || '');
    el.value = value.slice(0, start) + text + value.slice(end);
    const next = start + text.length;
    try { el.setSelectionRange(next, next); } catch(e) {}
    el.dispatchEvent(new Event('input', {bubbles:true}));
    el.dispatchEvent(new Event('change', {bubbles:true}));
  }

  function stripMediaTokens(value){
    return String(value || '')
      .replace(/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)(?:media:id_[a-z0-9_-]{1,128}|img[a-z0-9_-]{1,64}|id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/gi, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }
  function scrubAnnouncementFields(){
    document.querySelectorAll('textarea,input[type="text"]').forEach(function(el){
      const meta = metaOf(el);
      if (/(auto\s*анонс|автоанонс|announce|excerpt|short|brief|кратк)/i.test(meta)) {
        const cleaned = stripMediaTokens(el.value);
        if (cleaned !== el.value) {
          el.value = cleaned;
          el.dispatchEvent(new Event('change', {bubbles:true}));
        }
      }
    });
  }

  window.addEventListener('message', function(event){
    const msg = event.data || {};
    if (msg.type === 'enix:media-picker-close') { closePicker(); return; }
    if (msg.type !== 'enix:media-selected') return;
    const targetKey = msg.target || activeTarget;
    const el = document.querySelector('[data-enix-media-target="' + mcCssEscape(targetKey) + '"]') || findMainContentTarget();
    const media = msg.media || {};
    const insertKind = String(msg.insert || el?.dataset?.enixMediaInsert || 'content');
    if (el && insertKind === 'image') {
      const value = media.url || media.relative || media.download || (media.id ? '[media:' + media.id + ']' : '');
      if (typeof el.value !== 'undefined') {
        el.value = value;
        el.dispatchEvent(new Event('input', {bubbles:true}));
        el.dispatchEvent(new Event('change', {bubbles:true}));
      } else {
        insertAtCursor(el, value);
      }
    } else if (el) {
      insertAtCursor(el, media.embed || (media.id ? '[media:' + media.id + ']' : (media.url || '')));
    }
    // Keep the mutation deterministic: the selected token and announcement
    // cleanup are completed in the same event turn. Delayed DOM rewrites were
    // a visible source of reflow in the legacy admin shell.
    scrubAnnouncementFields();
    try {
      window.dispatchEvent(new CustomEvent('enix:admin-content-updated', {
        detail: { source: 'media-picker', target: targetKey }
      }));
    } catch (e) {}
    closePicker();
  });

  function attachVerticalMediaButtons(){
    if (['posts','pages'].includes(page)) return;
    document.querySelectorAll('input,textarea').forEach(function(el){
      if (el.dataset.enixVerticalMediaReady === '1') return;
      const kind = kindOf(el);
      if (!kind) return;
      el.dataset.enixVerticalMediaReady = '1';
      el.dataset.enixMediaInsert = kind;
      const row = document.createElement('div');
      row.className = 'enix-vertical-media-row';
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'enix-vertical-media-pick';
      btn.textContent = kind === 'image' ? 'Выбрать изображение из Media Center' : 'Вставить медиа из Media Center';
      btn.addEventListener('click', function(e){ e.preventDefault(); openForElement(el, kind); });
      row.appendChild(btn);
      el.insertAdjacentElement('afterend', row);
    });
  }
  function init(){ attachToolbarMedia(); attachVerticalMediaButtons(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  window.addEventListener('enix:admin-content-updated', init);
})();
