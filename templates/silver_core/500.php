<?php
/**
 * Enix Platform - 500 Error Template
 */
?>
<div class="error-page" style="text-align:center; padding:80px 20px;">
    <div style="font-size:8em; margin-bottom:20px; opacity:0.22;">500</div>
    <h1 style="font-size:2em; margin-bottom:15px; color:#333;">Внутренняя ошибка сайта</h1>
    <p style="color:#666; margin-bottom:18px; font-size:1.1em;">
        Не удалось сформировать страницу. Ошибка зарегистрирована в журнале CMS.
    </p>
    <p style="color:#999; margin-bottom:30px;">
        Повторите попытку позднее или сообщите администратору адрес страницы.
    </p>
    <a href="<?= htmlspecialchars((string)($config['site_url'] ?? '/'), ENT_QUOTES, 'UTF-8') ?>" style="display:inline-block; padding:15px 30px; background:linear-gradient(135deg,#475569 0%,#1e293b 100%); color:#fff; border-radius:8px; text-decoration:none; font-weight:600;">На главную</a>
</div>
<style>.error-page{min-height:60vh;display:flex;flex-direction:column;justify-content:center}</style>
