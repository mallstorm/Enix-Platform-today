<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$definition = is_array($definition ?? null) ? $definition : [];
$items = is_array($items ?? null) ? $items : [];
$filters = is_array($filters ?? null) ? $filters : [];
$verticalSlug = preg_replace('/[^a-z0-9_-]/i', '', (string)($vertical_slug ?? 'catalog')) ?: 'catalog';
$title = (string)($definition['title'] ?? 'Вертикаль');
$baseUrl = (string)($definition['base_url'] ?? '/' . $verticalSlug);
$actionLabel = (string)($definition['action_label'] ?? 'Оставить заявку');
$csrf = (string)($csrf_token ?? '');
$flashMessages = is_array($flash_messages ?? null) ? $flash_messages : [];
?>
<style>
.product-vertical-page{max-width:1180px;margin:0 auto;padding:32px 18px 56px;overflow-x:hidden}.pv-hero{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(280px,.65fr);gap:22px;align-items:stretch;margin-bottom:24px}.pv-panel{border:1px solid rgba(15,23,42,.08);border-radius:24px;background:linear-gradient(135deg,#fff,#f7fbff);box-shadow:0 18px 45px rgba(15,23,42,.08);padding:26px;min-width:0}.pv-kicker{font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#2563eb;margin-bottom:10px}.pv-hero h1{margin:0 0 12px;font-size:clamp(28px,5vw,48px);line-height:1.05;color:#102033}.pv-hero p{margin:0;color:#5b6675;font-size:16px;line-height:1.65}.pv-filters{display:flex;flex-wrap:wrap;gap:9px;margin-top:18px}.pv-chip{border:1px solid #dbe7f7;background:#fff;border-radius:999px;padding:8px 12px;font-size:13px;color:#41516a}.pv-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;min-width:0}.pv-card{display:flex;flex-direction:column;min-width:0;border:1px solid rgba(15,23,42,.08);border-radius:22px;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.07);overflow:hidden}.pv-thumb{aspect-ratio:16/10;background:linear-gradient(135deg,#eaf2ff,#f5f7fb);display:grid;place-items:center;color:#7690b4;font-weight:900;font-size:34px}.pv-card-body{padding:18px;display:flex;flex-direction:column;gap:12px;min-width:0;flex:1}.pv-card h2{margin:0;font-size:20px;color:#102033}.pv-card p{margin:0;color:#5b6675;line-height:1.55}.pv-price{font-weight:800;color:#0f8a5f}.pv-actions{margin-top:auto;display:flex;flex-wrap:wrap;gap:10px}.pv-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;border-radius:14px;padding:11px 14px;font-weight:800;text-decoration:none;cursor:pointer}.pv-btn-primary{background:#2563eb;color:#fff}.pv-btn-soft{background:#eef5ff;color:#1e4fa3}.pv-lead-mini{display:grid;gap:10px}.pv-lead-mini input,.pv-lead-mini textarea{width:100%;min-width:0;border:1px solid #dbe4ee;border-radius:14px;padding:12px;background:#fff}.pv-empty{border:1px dashed #b7c8df;border-radius:22px;padding:28px;text-align:center;background:#f8fbff;color:#516173}.pv-flash{border-radius:16px;padding:13px 16px;margin-bottom:16px}.pv-flash.success{background:#e9fbf1;color:#116138}.pv-flash.error{background:#fff1f2;color:#9f1239}.pv-breadcrumbs{font-size:13px;color:#64748b;margin-bottom:14px}.pv-breadcrumbs a{color:#2563eb;text-decoration:none}@media(max-width:900px){.product-vertical-page{padding:22px 12px 40px}.pv-hero{grid-template-columns:minmax(0,1fr)}.pv-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.pv-panel{padding:20px}}@media(max-width:620px){.pv-grid{grid-template-columns:minmax(0,1fr)}.pv-actions{display:grid;grid-template-columns:minmax(0,1fr)}.pv-btn{width:100%}}
</style>
<main class="product-vertical-page" itemscope itemtype="https://schema.org/CollectionPage">
  <nav class="pv-breadcrumbs"><a href="<?= $h(url('/')) ?>">Главная</a> / <?= $h($title) ?></nav>
  <?php foreach ($flashMessages as $flash): ?>
    <div class="pv-flash <?= $h((string)($flash['type'] ?? 'success')) ?>"><?= $h((string)($flash['message'] ?? '')) ?></div>
  <?php endforeach; ?>
  <section class="pv-hero">
    <div class="pv-panel">
      <div class="pv-kicker">Профильная вертикаль ENIX PLATFORM</div>
      <h1 itemprop="name"><?= $h($title) ?></h1>
      <p itemprop="description">Полноценный публичный фронт: список, карточки, фильтры, форма действия, единый центр заявок, SEO и мобильная адаптация без горизонтального скролла.</p>
      <?php if ($filters): ?><div class="pv-filters"><?php foreach ($filters as $filter): ?><span class="pv-chip"><?= $h($filter) ?></span><?php endforeach; ?></div><?php endif; ?>
    </div>
    <aside class="pv-panel">
      <div class="pv-kicker">Быстрая заявка</div>
      <form class="pv-lead-mini" name="product_vertical_lead" method="post" action="<?= $h(url('/product-vertical-lead/' . $verticalSlug . '/0')) ?>">
        <input type="hidden" name="_token" value="<?= $h($csrf) ?>">
        <input type="hidden" name="workflow" value="<?= $h((string)(((array)($definition['lead_workflows'] ?? ['lead']))[0] ?? 'lead')) ?>">
        <input type="hidden" name="item_title" value="<?= $h($title) ?>">
        <input type="hidden" name="return_url" value="<?= $h(url($baseUrl)) ?>">
        <input name="name" placeholder="Ваше имя" required>
        <input name="phone" placeholder="Телефон или мессенджер">
        <input type="email" name="email" placeholder="Email">
        <textarea name="message" rows="3" placeholder="Комментарий"></textarea>
        <button class="pv-btn pv-btn-primary" type="submit"><?= $h($actionLabel) ?></button>
      </form>
    </aside>
  </section>

  <?php if (!$items): ?>
    <section class="pv-empty">Пока нет опубликованных записей. Вертикаль активна и готова показать корректное пустое состояние без ошибки.</section>
  <?php else: ?>
    <section class="pv-grid" aria-label="Список элементов вертикали">
      <?php foreach ($items as $item): ?>
        <?php $itemUrl = (string)($item['url'] ?? '#'); ?>
        <article class="pv-card" itemprop="hasPart" itemscope itemtype="https://schema.org/CreativeWork">
          <div class="pv-thumb"><?= $h(mb_substr((string)($item['title'] ?? 'E'), 0, 1, 'UTF-8')) ?></div>
          <div class="pv-card-body">
            <h2 itemprop="name"><?= $h($item['title'] ?? '') ?></h2>
            <p itemprop="description"><?= $h(mb_substr(strip_tags((string)($item['description'] ?? '')), 0, 180, 'UTF-8')) ?></p>
            <?php if (($item['price'] ?? null) !== null && (string)$item['price'] !== ''): ?><div class="pv-price"><?= $h($item['price']) ?></div><?php endif; ?>
            <div class="pv-actions">
              <a class="pv-btn pv-btn-soft" href="<?= $h(url($itemUrl)) ?>">Подробнее</a>
              <form method="post" name="product_vertical_lead" action="<?= $h(url('/product-vertical-lead/' . $verticalSlug . '/' . (int)($item['id'] ?? 0))) ?>">
                <input type="hidden" name="_token" value="<?= $h($csrf) ?>">
                <input type="hidden" name="item_title" value="<?= $h($item['title'] ?? '') ?>">
                <input type="hidden" name="return_url" value="<?= $h(url($baseUrl)) ?>">
                <input type="hidden" name="name" value="Гость">
                <input type="hidden" name="phone" value="через сайт">
                <input type="hidden" name="message" value="Интерес к карточке: <?= $h($item['title'] ?? '') ?>">
                <button class="pv-btn pv-btn-primary" type="submit">Быстрый интерес</button>
              </form>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
