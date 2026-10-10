(function () {
  'use strict';

  var cfg = window.ENIX_STEALTH_LOGIN || {};
  if (!cfg.enabled || !cfg.endpoint) return;
  if (/\/admin(?:\/|$)/i.test(window.location.pathname || '')) return;

  var state = {
    modal: null,
    form: null,
    error: null,
    opened: false,
    wordBuffer: '',
    pageClicks: [],
    logoClicks: [],
    logoSingleTimer: null
  };

  function esc(text) {
    return String(text == null ? '' : text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function methodEnabled(name) {
    var method = String(cfg.method || 'combined');
    return method === 'combined' || method === name;
  }

  function isTypingTarget(target) {
    if (!target) return false;
    var tag = String(target.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
  }

  function isInteractiveTarget(target) {
    if (!target || !target.closest) return false;
    return !!target.closest('a,button,input,textarea,select,label,[contenteditable="true"],.enix-stealth-modal');
  }

  function clickInsideCorner(event) {
    var margin = 96;
    return event.clientX >= (window.innerWidth - margin) && event.clientY >= (window.innerHeight - margin);
  }

  function addStyle() {
    if (document.getElementById('enix-stealth-login-style')) return;
    var style = document.createElement('style');
    style.id = 'enix-stealth-login-style';
    style.textContent = '' +
      '.enix-stealth-modal{position:fixed;inset:0;z-index:2147483600;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(8,14,30,.58);backdrop-filter:blur(8px);font-family:Inter,Segoe UI,Arial,sans-serif}' +
      '.enix-stealth-card{width:min(430px,100%);background:#fff;border-radius:22px;box-shadow:0 28px 90px rgba(0,0,0,.32);overflow:hidden;border:1px solid rgba(255,255,255,.4)}' +
      '.enix-stealth-head{padding:22px 24px;background:linear-gradient(135deg,#12213f,#2463b6);color:#fff}' +
      '.enix-stealth-kicker{font-size:12px;text-transform:uppercase;letter-spacing:.12em;opacity:.78;margin-bottom:5px}' +
      '.enix-stealth-title{font-size:22px;font-weight:800;margin:0}' +
      '.enix-stealth-sub{margin:7px 0 0;opacity:.84;font-size:13px;line-height:1.45}' +
      '.enix-stealth-body{padding:22px 24px 24px}' +
      '.enix-stealth-row{margin-bottom:14px}' +
      '.enix-stealth-row label{display:block;font-size:13px;font-weight:700;color:#213047;margin-bottom:7px}' +
      '.enix-stealth-row input{width:100%;box-sizing:border-box;border:1px solid #d7deea;border-radius:12px;padding:13px 14px;font-size:15px;outline:none;background:#fbfdff;color:#142033}' +
      '.enix-stealth-row input:focus{border-color:#2463b6;box-shadow:0 0 0 4px rgba(36,99,182,.12);background:#fff}' +
      '.enix-stealth-actions{display:flex;gap:10px;align-items:center;margin-top:18px}' +
      '.enix-stealth-btn{appearance:none;border:0;border-radius:12px;padding:12px 15px;font-weight:800;cursor:pointer;font-size:14px}' +
      '.enix-stealth-btn-primary{flex:1;background:linear-gradient(135deg,#1d4ed8,#2563eb);color:#fff}' +
      '.enix-stealth-btn-secondary{background:#eef2f7;color:#334155}' +
      '.enix-stealth-error{display:none;margin:0 0 14px;padding:10px 12px;border-radius:12px;background:#fff1f2;color:#9f1239;border:1px solid #fecdd3;font-size:13px;line-height:1.4}' +
      '.enix-stealth-hint{margin-top:14px;color:#64748b;font-size:12px;line-height:1.45}' +
      '@media(max-width:520px){.enix-stealth-card{border-radius:18px}.enix-stealth-head,.enix-stealth-body{padding-left:18px;padding-right:18px}.enix-stealth-actions{flex-direction:column}.enix-stealth-btn{width:100%}}';
    document.head.appendChild(style);
  }

  function buildModal() {
    addStyle();
    var modal = document.createElement('div');
    modal.className = 'enix-stealth-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = '' +
      '<div class="enix-stealth-card">' +
        '<div class="enix-stealth-head">' +
          '<div class="enix-stealth-kicker">ENIX System Gateway</div>' +
          '<h2 class="enix-stealth-title">Скрытый вход администратора</h2>' +
          '<p class="enix-stealth-sub">Введите данные администратора. Секретная команда только открывает окно входа и не заменяет пароль.</p>' +
        '</div>' +
        '<form class="enix-stealth-body" autocomplete="on">' +
          '<div class="enix-stealth-error"></div>' +
          '<input type="hidden" name="csrf_token" value="' + esc(cfg.csrfToken || '') + '">' +
          '<div class="enix-stealth-row"><label>Логин или Email</label><input type="text" name="login" required autocomplete="username" autofocus></div>' +
          '<div class="enix-stealth-row"><label>Пароль</label><input type="password" name="password" required autocomplete="current-password"></div>' +
          '<div class="enix-stealth-actions"><button type="submit" class="enix-stealth-btn enix-stealth-btn-primary">Войти в админку</button><button type="button" class="enix-stealth-btn enix-stealth-btn-secondary" data-close>Закрыть</button></div>' +
          '<div class="enix-stealth-hint">Если включена 2FA, система отправит на штатную форму подтверждения.</div>' +
        '</form>' +
      '</div>';
    state.modal = modal;
    state.form = modal.querySelector('form');
    state.error = modal.querySelector('.enix-stealth-error');

    modal.addEventListener('click', function (event) {
      if (event.target === modal || event.target.hasAttribute('data-close')) closeModal();
    });
    state.form.addEventListener('submit', submitLogin);
    document.body.appendChild(modal);
    setTimeout(function () {
      var first = modal.querySelector('input[name="login"]');
      if (first) first.focus();
    }, 30);
  }

  function openModal() {
    if (state.opened) return;
    state.opened = true;
    buildModal();
  }

  function closeModal() {
    state.opened = false;
    if (state.modal && state.modal.parentNode) state.modal.parentNode.removeChild(state.modal);
    state.modal = null;
    state.form = null;
    state.error = null;
  }

  function showError(message) {
    if (!state.error) return;
    state.error.textContent = message || 'Не удалось выполнить вход.';
    state.error.style.display = 'block';
  }

  function submitLogin(event) {
    event.preventDefault();
    if (!state.form) return;
    var button = state.form.querySelector('button[type="submit"]');
    if (button) {
      button.disabled = true;
      button.textContent = 'Проверка...';
    }
    if (state.error) state.error.style.display = 'none';

    var data = new URLSearchParams(new FormData(state.form));
    fetch(cfg.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-CSRF-Token': cfg.csrfToken || ''},
      body: data.toString()
    }).then(function (response) {
      return response.json().catch(function () { return {ok: false, error: 'Сервер вернул некорректный ответ.'}; });
    }).then(function (json) {
      if (json && json.ok && json.redirect) {
        window.location.href = json.redirect;
        return;
      }
      if (json && json.requires_redirect && json.redirect) {
        showError(json.error || 'Требуется дополнительное подтверждение.');
        setTimeout(function () { window.location.href = json.redirect; }, 800);
        return;
      }
      showError((json && json.error) || 'Неверный логин или пароль.');
    }).catch(function () {
      showError('Не удалось связаться с gateway. Проверьте сеть и повторите попытку.');
    }).finally(function () {
      if (button) {
        button.disabled = false;
        button.textContent = 'Войти в админку';
      }
    });
  }

  function installWordTrigger() {
    var word = String(cfg.secretWord || 'enix').toLowerCase();
    if (!word) return;
    document.addEventListener('keydown', function (event) {
      if (state.opened || event.ctrlKey || event.altKey || event.metaKey || isTypingTarget(event.target)) return;
      var key = String(event.key || '').toLowerCase();
      if (key.length !== 1) return;
      state.wordBuffer = (state.wordBuffer + key).slice(-Math.max(32, word.length));
      if (state.wordBuffer.endsWith(word)) {
        state.wordBuffer = '';
        openModal();
      }
    }, true);
  }

  function recordClicks(bucket) {
    var now = Date.now();
    var windowMs = Math.max(500, parseInt(cfg.clickWindowMs || 3000, 10));
    bucket.push(now);
    while (bucket.length && now - bucket[0] > windowMs) bucket.shift();
    return bucket.length >= Math.max(3, parseInt(cfg.clickCount || 5, 10));
  }

  function installPageClickTrigger() {
    document.addEventListener('pointerdown', function (event) {
      if (state.opened || isInteractiveTarget(event.target)) return;
      if (String(cfg.clickZone || 'page') === 'corner' && !clickInsideCorner(event)) return;
      if (recordClicks(state.pageClicks)) {
        state.pageClicks = [];
        openModal();
      }
    }, true);
  }

  function findLogoTarget(target) {
    if (!target || !target.closest) return null;
    return target.closest('[data-enix-stealth-logo],.site-logo,.logo,.brand,.navbar-brand,.header-logo,header a[href="/"],header a[href$="/"]');
  }

  function installLogoClickTrigger() {
    document.addEventListener('click', function (event) {
      var target = findLogoTarget(event.target);
      if (!target || state.opened) return;
      var href = target.href || target.getAttribute('href') || '';
      event.preventDefault();
      clearTimeout(state.logoSingleTimer);
      if (recordClicks(state.logoClicks)) {
        state.logoClicks = [];
        openModal();
        return;
      }
      state.logoSingleTimer = setTimeout(function () {
        if (state.logoClicks.length <= 1 && href) window.location.href = href;
        state.logoClicks = [];
      }, 420);
    }, true);
  }

  function installHotkeyTrigger() {
    var hotkey = String(cfg.hotkey || 'ctrl+alt+e').toLowerCase().split('+').filter(Boolean);
    var key = hotkey[hotkey.length - 1] || 'e';
    document.addEventListener('keydown', function (event) {
      if (state.opened || isTypingTarget(event.target)) return;
      var ok = String(event.key || '').toLowerCase() === key;
      ok = ok && (hotkey.indexOf('ctrl') === -1 || event.ctrlKey);
      ok = ok && (hotkey.indexOf('alt') === -1 || event.altKey);
      ok = ok && (hotkey.indexOf('shift') === -1 || event.shiftKey);
      ok = ok && (hotkey.indexOf('meta') === -1 || event.metaKey);
      if (!ok) return;
      event.preventDefault();
      openModal();
    }, true);
  }

  if (methodEnabled('word')) installWordTrigger();
  if (methodEnabled('logo_clicks')) installLogoClickTrigger();
  if (methodEnabled('page_clicks')) installPageClickTrigger();
  if (methodEnabled('hotkey')) installHotkeyTrigger();

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && state.opened) closeModal();
  });
}());
