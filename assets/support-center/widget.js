(function () {
  'use strict';

  const root = document.querySelector('[data-enix-support-widget]');
  if (!root) return;

  const api = root.dataset.api || '';
  const pollInterval = Math.max(2000, Number(root.dataset.poll || 4000));
  const storage = { uuid: 'enix_support_uuid', token: 'enix_support_token' };
  const state = {
    uuid: localStorage.getItem(storage.uuid) || '',
    token: localStorage.getItem(storage.token) || '',
    last: 0,
    open: false,
    pending: false,
    collapseTimer: 0,
    selectedFiles: []
  };

  const $ = (selector) => root.querySelector(selector);
  const $$ = (selector) => Array.from(root.querySelectorAll(selector));
  const escapeHtml = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[char]));

  function syncViewportEdge() {
    const anchor = root.parentElement;
    if (!anchor) return;
    const viewportWidth = document.documentElement.clientWidth;
    const anchorRight = anchor.getBoundingClientRect().right;
    const edgeOffset = Math.max(0, Math.floor(viewportWidth - anchorRight));
    root.style.setProperty('--enix-support-edge-offset', `${edgeOffset}px`);
  }

  function setAvailability(config = {}) {
    const online = config.online !== false;
    const statusText = String(config.status_text || (online ? 'Мы онлайн и готовы помочь' : 'Сейчас мы офлайн. Оставьте сообщение — ответим позже.'));
    root.classList.toggle('is-online', online);
    root.classList.toggle('is-offline', !online);
    const label = online ? 'Поддержка онлайн' : 'Поддержка офлайн';
    const launcher = $('[data-support-toggle]');
    if (launcher) {
      launcher.setAttribute('aria-label', `${label}. Открыть чат`);
      launcher.setAttribute('title', label);
    }
    const heading = $('[data-support-status-text]');
    if (heading) {
      heading.textContent = statusText;
      heading.setAttribute('title', statusText);
    }
  }

  async function refreshAvailability() {
    try { setAvailability(await request('/config')); } catch (_) { /* Сохраняем последний известный статус. */ }
  }

  function resetStartForm() {
    const form = $('[data-support-start-form]');
    if (form) form.reset();
    updateCounter();
    setError('[data-support-error]', '');
    setError('[data-support-chat-error]', '');
  }

  function clearSession() {
    state.uuid = '';
    state.token = '';
    state.last = 0;
    localStorage.removeItem(storage.uuid);
    localStorage.removeItem(storage.token);
    const messages = $('[data-support-messages]');
    if (messages) messages.innerHTML = '';
    state.selectedFiles = [];
    if (typeof syncSelectedFiles === 'function') syncSelectedFiles();
    if (typeof closeLightbox === 'function') closeLightbox();
  }

  function setError(selector, message) {
    const element = $(selector);
    if (element) element.textContent = message || '';
  }

  function showScreen(selector) {
    $$('[data-support-screen]').forEach((screen) => { screen.hidden = true; });
    const active = $(selector);
    if (active) active.hidden = false;
  }

  function setOpen(open) {
    window.clearTimeout(state.collapseTimer);
    state.open = Boolean(open);
    root.classList.remove('is-returning');
    root.classList.toggle('is-open', state.open);
    const panel = $('[data-support-panel]');
    if (panel) panel.setAttribute('aria-hidden', state.open ? 'false' : 'true');
    if (!state.open) return;

    if (state.uuid && state.token) {
      showScreen('[data-support-chat]');
      poll();
      window.setTimeout(() => $('[data-support-input]')?.focus(), 100);
    } else {
      showScreen('[data-support-start]');
      window.setTimeout(() => $('[data-support-start-form] input[name="name"]')?.focus(), 100);
    }
  }

  function collapseToLauncher({ clear = false, delay = 0 } = {}) {
    window.clearTimeout(state.collapseTimer);
    state.collapseTimer = window.setTimeout(() => {
      root.classList.add('is-returning');
      root.classList.remove('is-open');
      state.open = false;
      $('[data-support-panel]')?.setAttribute('aria-hidden', 'true');
      window.setTimeout(() => {
        root.classList.remove('is-returning');
        if (clear) { clearSession(); resetStartForm(); showScreen('[data-support-start]'); }
      }, 270);
    }, delay);
  }

  function handleConversationStatus(conversation) {
    if (!conversation || String(conversation.status || '') !== 'closed') return;
    collapseToLauncher({ clear: true, delay: 900 });
  }

  function senderMeta(message) {
    return String(message.sender_type || '') === 'visitor'
      ? { type: 'visitor', label: '' }
      : { type: 'support', label: 'support' };
  }

  function formatTime(value) {
    const match = String(value || '').match(/(?:T|\s)(\d{2}):(\d{2})/);
    return match ? `${match[1]}:${match[2]}` : '';
  }

  function attachmentUrl(attachment) { return `${api}/conversations/${state.uuid}/attachments/${encodeURIComponent(attachment.uuid || '')}?token=${encodeURIComponent(state.token)}`; }

  function resetLightboxZoom() { const box=$('[data-support-lightbox]'); if (!box) return; box.classList.remove('is-original-size'); box.scrollTop=0; box.scrollLeft=0; }
  function openLightbox(url) { const box=$('[data-support-lightbox]'); const image=$('[data-support-lightbox-image]'); if (!box || !image) return; resetLightboxZoom(); image.src=url; box.hidden=false; }
  function closeLightbox() { const box=$('[data-support-lightbox]'); const image=$('[data-support-lightbox-image]'); if (image) image.removeAttribute('src'); resetLightboxZoom(); if (box) box.hidden=true; }

  function render(messages) {
    const box = $('[data-support-messages]');
    if (!box) return;
    (messages || []).forEach((message) => {
      const id = Number(message.id || 0);
      if (id <= state.last) return;
      state.last = id;
      const sender = senderMeta(message);
      const item = document.createElement('div');
      item.className = `enix-support-message is-${sender.type}`;
      const label = sender.label ? `<b class="enix-support-message-author">${escapeHtml(sender.label)}</b>` : '';
      const ticks = sender.type === 'visitor' ? '<span class="enix-support-message-ticks" aria-hidden="true">✓✓</span>' : '';
      const gallery = (message.attachments || []).map((attachment) => { const url=attachmentUrl(attachment); return `<button class="enix-support-thumb" type="button" data-support-image="${escapeHtml(url)}" aria-label="Открыть скриншот"><img src="${escapeHtml(url)}" alt="Прикреплённый скриншот" loading="lazy"></button>`; }).join('');
      item.innerHTML = `${label}<span class="enix-support-message-body">${escapeHtml(message.body || '')}</span>${gallery ? `<span class="enix-support-message-gallery">${gallery}</span>` : ''}<small class="enix-support-message-meta">${escapeHtml(formatTime(message.created_at))}${ticks}</small>`;
      box.appendChild(item);
    });
    box.scrollTop = box.scrollHeight;
  }

  root.addEventListener('click', (event) => { const button=event.target.closest('[data-support-image]'); if (button) openLightbox(button.getAttribute('data-support-image') || ''); });
  $('[data-support-lightbox-close]')?.addEventListener('click', closeLightbox);
  $('[data-support-lightbox-image]')?.addEventListener('click', (event) => { event.stopPropagation(); $('[data-support-lightbox]')?.classList.toggle('is-original-size'); });
  $('[data-support-lightbox]')?.addEventListener('click', (event) => { if (event.target === event.currentTarget || event.target.matches?.('[data-support-lightbox-stage]')) closeLightbox(); });

  async function request(path, options = {}) {
    options.headers = Object.assign({}, options.headers || {});
    if (!(options.body instanceof FormData) && !options.headers['Content-Type']) options.headers['Content-Type'] = 'application/json';
    if (state.token) options.headers['X-Support-Token'] = state.token;
    const response = await fetch(api + path, options);
    const json = await response.json().catch(() => ({ ok: false, error: 'Сервер вернул некорректный ответ.' }));
    if (!response.ok || (!json.ok && json.enabled === undefined)) {
      const error = new Error(json.error || 'Не удалось выполнить запрос.');
      error.status = response.status;
      throw error;
    }
    return json;
  }

  async function poll() {
    if (!state.uuid || !state.token) return;
    try {
      const json = await request(`/conversations/${state.uuid}/messages?after_id=${state.last}`);
      render((json.data || {}).messages || []);
      handleConversationStatus((json.data || {}).conversation);
    } catch (error) {
      if (error.status === 403) {
        clearSession();
        showScreen('[data-support-start]');
        setError('[data-support-error]', 'Сессия чата истекла. Начните новый диалог.');
      }
    }
  }

  $('[data-support-toggle]')?.addEventListener('click', () => setOpen(true));

  document.addEventListener('pointerdown', (event) => {
    if (!state.open || root.contains(event.target)) return;
    collapseToLauncher();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !$('[data-support-lightbox]')?.hidden) { closeLightbox(); return; }
    if (event.key === 'Escape' && state.open) collapseToLauncher();
  });

  const startMessage = $('[data-support-start-message]');
  const counter = $('[data-support-message-counter]');
  function updateCounter() {
    if (startMessage && counter) counter.textContent = `${startMessage.value.length}/1000`;
  }
  startMessage?.addEventListener('input', updateCounter);
  startMessage?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.ctrlKey) {
      event.preventDefault();
      $('[data-support-start-form]')?.requestSubmit();
    }
  });
  updateCounter();

  $('[data-support-start-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.pending) return;
    const form = event.currentTarget;
    const submit = form.querySelector('button[type="submit"]');
    setError('[data-support-error]', '');
    state.pending = true;
    if (submit) submit.disabled = true;
    try {
      const json = await request('/conversations', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(form).entries())) });
      state.uuid = json.data.uuid;
      state.token = json.data.token;
      state.last = 0;
      localStorage.setItem(storage.uuid, state.uuid);
      localStorage.setItem(storage.token, state.token);
      $('[data-support-messages]').innerHTML = '';
      showScreen('[data-support-chat]');
      render(json.data.messages || []);
      window.setTimeout(() => $('[data-support-input]')?.focus(), 100);
    } catch (error) { setError('[data-support-error]', error.message); }
    finally { state.pending = false; if (submit) submit.disabled = false; }
  });

  const fileInput = $('[data-support-file-input]');
  const selectedFilesBox = $('[data-support-selected-files]');
  function syncSelectedFiles() {
    if (!selectedFilesBox) return;
    selectedFilesBox.hidden = state.selectedFiles.length === 0;
    selectedFilesBox.innerHTML = state.selectedFiles.map((file, index) => `<span>${escapeHtml(file.name)} <button type="button" data-support-remove-file="${index}" aria-label="Убрать файл">×</button></span>`).join('');
  }
  $('[data-support-attach]')?.addEventListener('click', () => fileInput?.click());
  fileInput?.addEventListener('change', () => {
    const picked = Array.from(fileInput.files || []);
    const allowed = ['image/jpeg','image/png','image/webp'];
    for (const file of picked) {
      if (!allowed.includes(file.type)) { setError('[data-support-chat-error]', 'Разрешены только JPG, PNG и WEBP.'); continue; }
      if (file.size > 5 * 1024 * 1024) { setError('[data-support-chat-error]', 'Размер одного скриншота не должен превышать 5 МБ.'); continue; }
      if (state.selectedFiles.length >= 3) { setError('[data-support-chat-error]', 'За один раз можно прикрепить не более трёх скриншотов.'); break; }
      state.selectedFiles.push(file);
    }
    fileInput.value=''; syncSelectedFiles();
  });
  selectedFilesBox?.addEventListener('click', (event) => { const button=event.target.closest('[data-support-remove-file]'); if (!button) return; state.selectedFiles.splice(Number(button.dataset.supportRemoveFile || 0),1); syncSelectedFiles(); });

  $('[data-support-send-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.pending) return;
    const input = $('[data-support-input]');
    const submit = event.currentTarget.querySelector('button[type="submit"]');
    const text = String(input?.value || '').trim();
    if (!text && state.selectedFiles.length === 0) return;
    setError('[data-support-chat-error]', '');
    state.pending = true;
    if (submit) submit.disabled = true;
    try {
      let json;
      if (state.selectedFiles.length) {
        const formData = new FormData(); formData.append('message', text); state.selectedFiles.forEach((file) => formData.append('screenshots[]', file));
        json = await request(`/conversations/${state.uuid}/attachments`, { method: 'POST', body: formData });
      } else { json = await request(`/conversations/${state.uuid}/messages`, { method: 'POST', body: JSON.stringify({ message: text }) }); }
      input.value = ''; state.selectedFiles=[]; syncSelectedFiles();
      render((json.data || {}).messages || []);
    } catch (error) { setError('[data-support-chat-error]', error.message); }
    finally { state.pending = false; if (submit) submit.disabled = false; input?.focus(); }
  });

  $('[data-support-finish]')?.addEventListener('click', async () => {
    if (!state.uuid || !state.token || state.pending) return;
    if (!window.confirm('Завершить диалог с поддержкой?')) return;
    state.pending = true;
    const button = $('[data-support-finish]');
    if (button) button.disabled = true;
    try {
      await request(`/conversations/${state.uuid}/close`, { method: 'POST', body: '{}' });
      collapseToLauncher({ clear: true, delay: 220 });
    } catch (error) { setError('[data-support-chat-error]', error.message); }
    finally { state.pending = false; if (button) button.disabled = false; }
  });

  syncViewportEdge();
  window.addEventListener('resize', syncViewportEdge, { passive: true });
  window.visualViewport?.addEventListener('resize', syncViewportEdge, { passive: true });
  if ('ResizeObserver' in window && root.parentElement) {
    new ResizeObserver(syncViewportEdge).observe(root.parentElement);
  }

  refreshAvailability();
  setInterval(refreshAvailability, Math.max(10000, pollInterval * 3));
  setInterval(poll, pollInterval);
})();
