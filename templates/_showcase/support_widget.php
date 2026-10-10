<?php
/** Публичный чат поддержки для независимых showcase-шаблонов. */
if (!isset($showcaseSupportEnabled) || !$showcaseSupportEnabled) { return; }
$supportConfig = (array)($config['support_center'] ?? []);
$supportOnline = !array_key_exists('operators_online', $supportConfig) || !empty($supportConfig['operators_online']);
?>
<link rel="stylesheet" href="<?= $showcaseE($showcaseUrl('assets/support-center/widget.css?v=2.1.0')) ?>">
<div class="footer-bottom showcase-support-anchor">
<div class="enix-support-widget <?= $supportOnline ? 'is-online' : 'is-offline' ?>" data-enix-support-widget data-api="<?= $showcaseE($showcaseUrl('api/support')) ?>" data-poll="<?= (int)($supportConfig['poll_interval_ms'] ?? 4000) ?>">
  <div class="enix-support-panel" data-support-panel aria-hidden="true">
    <div class="enix-support-header">
      <span class="enix-support-header-icon" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M8 14a8 8 0 0 1 16 0v8" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><rect x="5" y="14" width="5" height="8" rx="2.5" fill="currentColor"/><rect x="22" y="14" width="5" height="8" rx="2.5" fill="currentColor"/><path d="M24 22c0 3-2.5 4-6 4" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><circle cx="16" cy="26" r="1.6" fill="currentColor"/></svg></span>
      <span class="enix-support-heading"><b><?= $showcaseE((string)($supportConfig['title'] ?? 'Поддержка')) ?></b><span data-support-status-text><?= $supportOnline ? 'Мы онлайн и готовы помочь' : $showcaseE(trim((string)($supportConfig['offline_text'] ?? '')) !== '' ? (string)$supportConfig['offline_text'] : 'Сейчас мы офлайн. Оставьте сообщение — ответим позже.') ?></span></span>
    </div>
    <div class="enix-support-screen" data-support-screen data-support-start>
      <p class="enix-support-intro"><strong>Расскажите, чем мы можем помочь?</strong><span>Заполните контакты и задайте вопрос. Ответ появится в этом чате.</span></p>
      <form class="enix-support-start-form" data-support-start-form>
        <input name="website" class="enix-support-honeypot" tabindex="-1" autocomplete="off">
        <div class="enix-support-contact-grid">
          <label class="enix-support-field"><span>Имя <em>*</em></span><input name="name" required maxlength="190" autocomplete="name" placeholder="Ваше имя"></label>
          <label class="enix-support-field"><span>Email <em>*</em></span><input name="email" required maxlength="190" type="email" autocomplete="email" placeholder="you@example.com"></label>
        </div>
        <label class="enix-support-field"><span>Телефон <small class="enix-support-optional">необязательно</small></span><input name="phone" maxlength="64" autocomplete="tel" placeholder="+7 ..."></label>
        <label class="enix-support-field enix-support-question"><span>Ваш вопрос <em>*</em></span><textarea name="message" data-support-start-message required maxlength="1000" placeholder="Опишите вопрос подробнее..."></textarea><small class="enix-support-counter" data-support-message-counter>0/1000</small></label>
        <input type="hidden" name="entry_url" value="<?= $showcaseE((string)($current_url ?? '')) ?>">
        <span class="enix-support-error" data-support-error></span>
        <div class="enix-support-start-actions"><small class="enix-support-submit-hint">После отправки откроется чат · Ctrl + Enter</small><button class="enix-support-button enix-support-start-submit" type="submit"><span>Начать диалог</span><svg viewBox="0 0 24 24" fill="none"><path d="M21 3 9.7 14.3M21 3l-7.2 18-4.1-6.7L3 10.2 21 3Z" stroke="currentColor" stroke-width="1.8"/></svg></button></div>
      </form>
    </div>
    <div class="enix-support-screen enix-support-chat-screen" data-support-screen data-support-chat hidden>
      <div class="enix-support-divider">Чат с поддержкой</div><div class="enix-support-messages" data-support-messages></div>
      <div class="enix-support-chat-bottom"><div class="enix-support-chat-tools"><span class="enix-support-error" data-support-chat-error></span><button class="enix-support-finish" type="button" data-support-finish>Завершить диалог</button></div><div class="enix-support-selected-files" data-support-selected-files hidden></div>
      <form class="enix-support-chat-composer" data-support-send-form><input class="enix-support-file-input" type="file" data-support-file-input accept="image/jpeg,image/png,image/webp" multiple hidden><button class="enix-support-attach-button" type="button" data-support-attach aria-label="Прикрепить скриншот">📎</button><textarea data-support-input maxlength="4000" rows="1" placeholder="Введите сообщение..."></textarea><button class="enix-support-send-button" type="submit" aria-label="Отправить">➤</button></form></div>
    </div>
  </div>
  <div class="enix-support-lightbox" data-support-lightbox hidden><button type="button" data-support-lightbox-close aria-label="Закрыть изображение">×</button><span class="enix-support-lightbox-stage" data-support-lightbox-stage><img data-support-lightbox-image alt="Скриншот из чата"></span></div>
  <button class="enix-support-toggle" type="button" data-support-toggle aria-label="Открыть чат поддержки"><span class="enix-support-status-dot" data-support-status-dot aria-hidden="true"></span><span class="enix-support-toggle-label"><?= $showcaseE((string)($supportConfig['button_text'] ?? 'Написать нам')) ?></span></button>
</div>
</div>
<script src="<?= $showcaseE($showcaseUrl('assets/support-center/widget.js?v=2.1.0')) ?>" defer></script>
