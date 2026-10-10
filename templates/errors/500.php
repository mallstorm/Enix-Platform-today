<?php
/** Enix Platform - emergency 500 fallback without theme dependencies. */
http_response_code(500);
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Внутренняя ошибка сайта</title></head><body style="font-family:Arial,sans-serif;max-width:760px;margin:80px auto;padding:0 20px;color:#1f2937"><h1>Внутренняя ошибка сайта</h1><p>Страница временно недоступна. Ошибка зарегистрирована в журнале CMS.</p><p><a href="<?= htmlspecialchars((string)($config['site_url'] ?? '/'), ENT_QUOTES, 'UTF-8') ?>">Вернуться на главную</a></p></body></html>
