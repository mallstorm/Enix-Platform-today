(() => {
  'use strict';

  const dialog = document.querySelector('[data-m3ua-dialog]');
  const video = document.querySelector('[data-m3ua-player]');
  const status = document.querySelector('[data-m3ua-player-status]');
  const title = document.querySelector('[data-m3ua-preview-title]');
  const streamLink = document.querySelector('[data-m3ua-open-stream]');
  const modeBadge = document.querySelector('[data-m3ua-player-mode]');
  let currentUrl = '';
  let currentMode = 'auto';
  let hls = null;
  let mpegtsPlayer = null;
  let directFallbackAttempted = false;
  const AUTO_PRIMARY_MODE = 'direct';

  const say = (text, type = '') => {
    if (!status) return;
    status.textContent = text;
    status.dataset.type = type;
  };
  const setMode = (mode, label) => {
    currentMode = mode;
    if (modeBadge) modeBadge.textContent = label || mode;
  };
  const isHlsUrl = (url) => /\.m3u8(?:[?#]|$)/i.test(url) || /(?:[?&](?:format|type|output)=)(?:m3u8|hls)(?:[&#]|$)/i.test(url);
  const isFlvUrl = (url) => /\.flv(?:[?#]|$)/i.test(url);
  const isTsUrl = (url) => /\.(?:ts|m2ts)(?:[?#]|$)/i.test(url) || /(?:[?&](?:format|type|output)=)(?:ts|mpegts|m2ts)(?:[&#]|$)/i.test(url);
  const mediaErrorText = () => {
    if (!video || !video.error) return 'браузер не сообщил код ошибки';
    const map = { 1: 'воспроизведение прервано', 2: 'сетевая ошибка', 3: 'ошибка декодирования', 4: 'формат или источник не поддерживается' };
    return map[video.error.code] || ('код ошибки ' + video.error.code);
  };

  const stopPreview = () => {
    if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
    if (mpegtsPlayer) {
      try { mpegtsPlayer.pause(); } catch (e) {}
      try { mpegtsPlayer.unload(); } catch (e) {}
      try { mpegtsPlayer.detachMediaElement(); } catch (e) {}
      try { mpegtsPlayer.destroy(); } catch (e) {}
      mpegtsPlayer = null;
    }
    if (video) {
      try { video.pause(); } catch (e) {}
      video.removeAttribute('src');
      video.load();
    }
  };

  const attachNative = (url, label = 'HTML5') => {
    if (!video) return false;
    stopPreview();
    setMode('direct', label);
    video.src = url;
    video.load();
    say(label + ': URL подключён напрямую. Нажмите Play. Если экран останется пустым, попробуйте MPEG-TS.', 'info');
    return true;
  };

  const attachHls = (url) => {
    if (!video) return false;
    stopPreview();
    if (window.Hls && window.Hls.isSupported()) {
      setMode('hls', 'HLS.js');
      hls = new window.Hls({ enableWorker: true, lowLatencyMode: true });
      hls.loadSource(url);
      hls.attachMedia(video);
      hls.on(window.Hls.Events.MEDIA_ATTACHED, () => say('HLS.js: видеоплеер подключён, загружается manifest…', 'info'));
      hls.on(window.Hls.Events.MANIFEST_PARSED, () => say('HLS.js: manifest загружен. Нажмите Play.', 'success'));
      hls.on(window.Hls.Events.ERROR, (_, data) => {
        if (!data) return;
        const detail = String(data.details || data.type || 'неизвестная ошибка');
        if (data.fatal) say('HLS.js: поток не открылся (' + detail + '). Проверьте CORS, codec и доступность сегментов.', 'danger');
        else say('HLS.js: временная проблема потока (' + detail + ').', 'warning');
      });
      return true;
    }
    if (video.canPlayType('application/vnd.apple.mpegurl')) {
      return attachNative(url, 'Нативный HLS');
    }
    say('HLS: браузер не поддерживает ни MediaSource, ни нативное HLS-воспроизведение.', 'danger');
    return false;
  };

  const attachMpegTs = (url, forcedType = '') => {
    if (!video) return false;
    stopPreview();
    const api = window.mpegts;
    if (!api || typeof api.createPlayer !== 'function' || (typeof api.isSupported === 'function' && !api.isSupported())) {
      say('MPEG-TS: библиотека mpegts.js недоступна или MediaSource не поддерживается браузером.', 'danger');
      return false;
    }
    const type = forcedType || (isFlvUrl(url) ? 'flv' : 'mpegts');
    setMode(type, type === 'flv' ? 'mpegts.js · FLV' : 'mpegts.js · MPEG-TS');
    try {
      mpegtsPlayer = api.createPlayer({ type, isLive: true, cors: true, withCredentials: false, url }, {
        enableWorker: true,
        enableStashBuffer: false,
        liveBufferLatencyChasing: true,
        liveBufferLatencyMaxLatency: 3,
      });
      mpegtsPlayer.attachMediaElement(video);
      if (api.Events && api.Events.ERROR) {
        mpegtsPlayer.on(api.Events.ERROR, (errorType, errorDetail) => {
          say('mpegts.js: поток не открылся (' + String(errorType || 'ошибка') + ' / ' + String(errorDetail || 'без деталей') + '). Проверьте CORS источника и codec.', 'danger');
        });
      }
      mpegtsPlayer.load();
      say('mpegts.js: поток MPEG-TS подключён через MediaSource. Нажмите Play.', 'success');
      return true;
    } catch (error) {
      say('mpegts.js: не удалось инициализировать плеер (' + String(error && error.message ? error.message : error) + ').', 'danger');
      return false;
    }
  };

  const attachByMode = (url, mode = 'auto') => {
    directFallbackAttempted = false;
    if (!url) { say('URL потока отсутствует.', 'danger'); return; }
    if (mode === 'hls') { attachHls(url); return; }
    if (mode === 'mpegts') { attachMpegTs(url, 'mpegts'); return; }
    if (mode === 'flv') { attachMpegTs(url, 'flv'); return; }
    if (mode === 'direct') { attachNative(url, 'Прямой HTML5'); return; }
    // AUTO_PRIMARY_MODE: direct. Сначала всегда отдаём URL обычному HTML5 <video>.
    // HLS.js и mpegts.js включаются только после реальной ошибки браузера либо вручную.
    attachNative(url, 'HTML5 авто · приоритет');
  };

  const openPreview = (button) => {
    if (!dialog || !video) return;
    currentUrl = String(button.dataset.url || '');
    const channelTitle = String(button.dataset.title || 'Канал');
    if (title) title.textContent = channelTitle;
    if (streamLink) streamLink.href = currentUrl || '#';
    dialog.showModal();
    attachByMode(currentUrl, 'auto');
  };

  document.querySelectorAll('[data-m3ua-preview]').forEach((button) => button.addEventListener('click', () => openPreview(button)));
  document.querySelectorAll('[data-m3ua-close]').forEach((button) => button.addEventListener('click', () => { stopPreview(); if (dialog) dialog.close(); }));
  document.querySelectorAll('[data-m3ua-player-retry]').forEach((button) => button.addEventListener('click', () => attachByMode(currentUrl, String(button.dataset.mode || 'auto'))));
  if (dialog) dialog.addEventListener('close', stopPreview);
  if (video) {
    video.addEventListener('playing', () => say('Воспроизведение запущено: ' + (modeBadge ? modeBadge.textContent : currentMode) + '.', 'success'));
    video.addEventListener('waiting', () => say('Плеер ожидает данные потока…', 'warning'));
    video.addEventListener('stalled', () => say('Получение данных приостановилось. Возможны сетевые ограничения или CORS источника.', 'warning'));
    video.addEventListener('loadedmetadata', () => say('Метаданные потока получены. Нажмите Play.', 'success'));
    video.addEventListener('error', () => {
      if (currentMode === AUTO_PRIMARY_MODE && !directFallbackAttempted) {
        directFallbackAttempted = true;
        const reason = mediaErrorText();
        if (isHlsUrl(currentUrl)) {
          say('Прямой HTML5 не смог открыть поток (' + reason + '). Пробую HLS fallback…', 'warning');
          window.setTimeout(() => attachHls(currentUrl), 0);
          return;
        }
        if (isFlvUrl(currentUrl)) {
          say('Прямой HTML5 не смог открыть поток (' + reason + '). Пробую FLV через mpegts.js…', 'warning');
          window.setTimeout(() => attachMpegTs(currentUrl, 'flv'), 0);
          return;
        }
        if (window.mpegts && typeof window.mpegts.createPlayer === 'function') {
          say('Прямой HTML5 не смог открыть поток (' + reason + '). Пробую MPEG-TS fallback…', 'warning');
          window.setTimeout(() => attachMpegTs(currentUrl, 'mpegts'), 0);
          return;
        }
      }
      say('HTML5: ' + mediaErrorText() + '. Попробуйте режим HLS или MPEG-TS и проверьте ограничения источника.', 'danger');
    });
  }

  const basket = document.querySelector('[data-m3ua-basket]');
  const count = document.querySelector('[data-m3ua-selected-count]');
  const form = document.getElementById('m3ua-builder-form');
  const boxes = Array.from(document.querySelectorAll('[data-m3ua-select]'));
  const selectedIds = [];
  const meta = new Map();
  boxes.forEach((box) => {
    const row = box.closest('[data-m3ua-channel-row]');
    const id = String(box.value || '');
    meta.set(id, { title: String((row && row.dataset.channelTitle) || ('Канал #' + id)), box });
    box.dataset.submitName = box.name || 'channel_ids[]';
    box.removeAttribute('name');
  });

  const syncHidden = () => {
    if (!form) return;
    form.querySelectorAll('[data-m3ua-hidden-id]').forEach((node) => node.remove());
    selectedIds.forEach((id) => {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = 'channel_ids[]'; input.value = id; input.dataset.m3uaHiddenId = '1';
      form.appendChild(input);
    });
  };
  const move = (id, delta) => {
    const index = selectedIds.indexOf(id); const target = index + delta;
    if (index < 0 || target < 0 || target >= selectedIds.length) return;
    [selectedIds[index], selectedIds[target]] = [selectedIds[target], selectedIds[index]];
    renderBasket();
  };
  const remove = (id) => {
    const index = selectedIds.indexOf(id);
    if (index >= 0) selectedIds.splice(index, 1);
    const item = meta.get(id); if (item) item.box.checked = false;
    renderBasket();
  };
  const button = (label, titleText, handler) => {
    const node = document.createElement('button'); node.type = 'button'; node.textContent = label; node.title = titleText; node.addEventListener('click', handler); return node;
  };
  const renderBasket = () => {
    if (!basket) return;
    basket.innerHTML = '';
    if (!selectedIds.length) {
      const empty = document.createElement('li'); empty.className = 'muted'; empty.textContent = 'Выберите каналы в таблице ниже.'; basket.appendChild(empty);
    }
    selectedIds.forEach((id) => {
      const item = meta.get(id); const row = document.createElement('li');
      const label = document.createElement('span'); label.textContent = item ? item.title : ('Канал #' + id); row.appendChild(label);
      row.appendChild(button('↑', 'Поднять выше', () => move(id, -1)));
      row.appendChild(button('↓', 'Опустить ниже', () => move(id, 1)));
      row.appendChild(button('×', 'Убрать', () => remove(id)));
      basket.appendChild(row);
    });
    if (count) count.textContent = String(selectedIds.length);
    syncHidden();
  };
  boxes.forEach((box) => box.addEventListener('change', () => {
    const id = String(box.value || ''); const index = selectedIds.indexOf(id);
    if (box.checked && index < 0) selectedIds.push(id);
    if (!box.checked && index >= 0) selectedIds.splice(index, 1);
    renderBasket();
  }));
  if (form) form.addEventListener('submit', () => { if (!selectedIds.length) boxes.forEach((box) => { if (box.checked) selectedIds.push(String(box.value || '')); }); syncHidden(); });
  renderBasket();
})();

(() => {
  'use strict';
  document.querySelectorAll('[data-m3ua-epg-preset]').forEach((select) => {
    const box = select.closest('.m3ua-epg-box') || select.closest('form');
    const input = box ? box.querySelector('[data-m3ua-epg-custom]') : null;
    if (!input) return;
    select.addEventListener('change', () => {
      const value = String(select.value || '');
      if (value !== '' && value !== 'custom') input.value = value;
      if (value === 'custom') { input.focus(); input.select(); }
    });
  });
})();
