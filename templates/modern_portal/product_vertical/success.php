<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$definition = is_array($definition ?? null) ? $definition : [];
$title = (string)($definition['title'] ?? 'Вертикаль');
$baseUrl = (string)($definition['base_url'] ?? '/');
$flashMessages = is_array($flash_messages ?? null) ? $flash_messages : [];
?>
<style>.pv-success{max-width:760px;margin:0 auto;padding:56px 18px;text-align:center}.pv-success-card{background:#fff;border:1px solid rgba(15,23,42,.08);border-radius:28px;box-shadow:0 18px 45px rgba(15,23,42,.08);padding:36px;min-width:0}.pv-success h1{font-size:clamp(28px,5vw,44px);margin:0 0 12px}.pv-success p{color:#526172;line-height:1.65}.pv-btn{display:inline-flex;align-items:center;justify-content:center;border-radius:14px;padding:12px 16px;font-weight:800;text-decoration:none;background:#2563eb;color:#fff}@media(max-width:620px){.pv-success{padding:34px 12px}.pv-success-card{padding:24px}.pv-btn{width:100%}}</style>
<main class="pv-success">
  <section class="pv-success-card">
    <h1>Заявка принята</h1>
    <?php foreach ($flashMessages as $flash): ?><p><?= $h((string)($flash['message'] ?? 'Заявка сохранена.')) ?></p><?php endforeach; ?>
    <?php if (!$flashMessages): ?><p>Заявка сохранена и передана администратору в единый центр заявок вертикалей.</p><?php endif; ?>
    <p>Раздел: <strong><?= $h($title) ?></strong></p>
    <a class="pv-btn" href="<?= $h(url($baseUrl)) ?>">Вернуться в раздел</a>
  </section>
</main>
