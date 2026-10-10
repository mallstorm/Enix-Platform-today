<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$definition = is_array($definition ?? null) ? $definition : [];
$item = is_array($item ?? null) ? $item : [];
$verticalSlug = preg_replace('/[^a-z0-9_-]/i', '', (string)($vertical_slug ?? 'catalog')) ?: 'catalog';
$title = (string)($definition['title'] ?? 'Вертикаль');
$baseUrl = (string)($definition['base_url'] ?? '/' . $verticalSlug);
$actionLabel = (string)($definition['action_label'] ?? 'Оставить заявку');
$csrf = (string)($csrf_token ?? '');
$flashMessages = is_array($flash_messages ?? null) ? $flash_messages : [];
$related = is_array($related_items ?? null) ? $related_items : [];
$schema = (string)($definition['schema_org'] ?? 'CreativeWork');
?>
<style>
.product-vertical-page{max-width:1120px;margin:0 auto;padding:32px 18px 56px;overflow-x:hidden}.pv-breadcrumbs{font-size:13px;color:#64748b;margin-bottom:14px}.pv-breadcrumbs a{color:#2563eb;text-decoration:none}.pv-detail{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(300px,.8fr);gap:22px;align-items:start;min-width:0}.pv-panel{border:1px solid rgba(15,23,42,.08);border-radius:24px;background:#fff;box-shadow:0 18px 45px rgba(15,23,42,.08);padding:26px;min-width:0}.pv-cover{aspect-ratio:16/9;border-radius:20px;background:linear-gradient(135deg,#eaf2ff,#f8fbff);display:grid;place-items:center;color:#7690b4;font-weight:900;font-size:48px;margin-bottom:20px}.pv-kicker{font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#2563eb;margin-bottom:10px}.pv-detail h1{margin:0 0 14px;font-size:clamp(28px,5vw,46px);line-height:1.08;color:#102033}.pv-detail p{color:#526172;line-height:1.7}.pv-price{display:inline-flex;margin:12px 0 0;padding:9px 13px;border-radius:999px;background:#e9fbf1;color:#116138;font-weight:900}.pv-lead-form{display:grid;gap:12px}.pv-lead-form input,.pv-lead-form textarea{width:100%;min-width:0;border:1px solid #dbe4ee;border-radius:14px;padding:12px;background:#fff}.pv-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;border-radius:14px;padding:12px 15px;font-weight:800;text-decoration:none;cursor:pointer}.pv-btn-primary{background:#2563eb;color:#fff}.pv-btn-soft{background:#eef5ff;color:#1e4fa3}.pv-related{margin-top:24px}.pv-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;min-width:0}.pv-card{border:1px solid rgba(15,23,42,.08);border-radius:18px;background:#fff;padding:16px;min-width:0}.pv-card a{font-weight:800;color:#102033;text-decoration:none}.pv-flash{border-radius:16px;padding:13px 16px;margin-bottom:16px}.pv-flash.success{background:#e9fbf1;color:#116138}.pv-flash.error{background:#fff1f2;color:#9f1239}.pv-meta{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}.pv-chip{border:1px solid #dbe7f7;background:#fff;border-radius:999px;padding:7px 11px;font-size:13px;color:#41516a}@media(max-width:900px){.product-vertical-page{padding:22px 12px 40px}.pv-detail{grid-template-columns:minmax(0,1fr)}.pv-panel{padding:20px}.pv-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:620px){.pv-grid{grid-template-columns:minmax(0,1fr)}.pv-btn{width:100%}}
</style>
<main class="product-vertical-page" itemscope itemtype="https://schema.org/<?= $h($schema) ?>">
  <nav class="pv-breadcrumbs"><a href="<?= $h(url('/')) ?>">Главная</a> / <a href="<?= $h(url($baseUrl)) ?>"><?= $h($title) ?></a> / <?= $h($item['title'] ?? '') ?></nav>
  <?php foreach ($flashMessages as $flash): ?>
    <div class="pv-flash <?= $h((string)($flash['type'] ?? 'success')) ?>"><?= $h((string)($flash['message'] ?? '')) ?></div>
  <?php endforeach; ?>
  <section class="pv-detail">
    <article class="pv-panel">
      <div class="pv-cover"><?= $h(mb_substr((string)($item['title'] ?? 'E'), 0, 1, 'UTF-8')) ?></div>
      <div class="pv-kicker">Карточка вертикали</div>
      <h1 itemprop="name"><?= $h($item['title'] ?? '') ?></h1>
      <div class="pv-meta"><span class="pv-chip">Опубликовано</span><span class="pv-chip"><?= $h($title) ?></span><span class="pv-chip">SEO + OpenGraph</span></div>
      <p itemprop="description"><?= nl2br($h((string)($item['description'] ?? ''))) ?></p>
      <?php if (($item['price'] ?? null) !== null && (string)$item['price'] !== ''): ?><div class="pv-price"><?= $h($item['price']) ?></div><?php endif; ?>
    </article>
    <aside class="pv-panel">
      <div class="pv-kicker">Действие</div>
      <h2><?= $h($actionLabel) ?></h2>
      <form class="pv-lead-form" name="product_vertical_lead" method="post" action="<?= $h(url('/product-vertical-lead/' . $verticalSlug . '/' . (int)($item['id'] ?? 0))) ?>">
        <input type="hidden" name="_token" value="<?= $h($csrf) ?>">
        <input type="hidden" name="workflow" value="<?= $h((string)(((array)($definition['lead_workflows'] ?? ['lead']))[0] ?? 'lead')) ?>">
        <input type="hidden" name="item_id" value="<?= (int)($item['id'] ?? 0) ?>">
        <input type="hidden" name="item_title" value="<?= $h($item['title'] ?? '') ?>">
        <input type="hidden" name="return_url" value="<?= $h(url((string)($item['url'] ?? $baseUrl))) ?>">
        <input name="name" placeholder="Ваше имя" required>
        <input name="phone" placeholder="Телефон или мессенджер">
        <input type="email" name="email" placeholder="Email">
        <textarea name="message" rows="4" placeholder="Комментарий"></textarea>
        <button class="pv-btn pv-btn-primary" type="submit"><?= $h($actionLabel) ?></button>
      </form>
    </aside>
  </section>
  <?php if ($related): ?>
  <section class="pv-related">
    <h2>Похожие материалы</h2>
    <div class="pv-grid">
      <?php foreach ($related as $candidate): ?>
        <div class="pv-card"><a href="<?= $h(url((string)($candidate['url'] ?? '#'))) ?>"><?= $h($candidate['title'] ?? '') ?></a></div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>
