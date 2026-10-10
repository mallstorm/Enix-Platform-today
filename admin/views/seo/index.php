<?php $seoTools = $seoTools ?? []; ?>
<div class="alert alert-info">SEO-инструменты являются системными настройками Enix Platform. Они вынесены из старого блока модулей, чтобы не смешивать ядро CMS с внешними интеграциями.</div>
<div class="seo-grid compact-cards">
<?php foreach ($seoTools as $tool): ?>
<section class="seo-card">
  <div class="seo-icon-wrap">
    <div class="seo-icon">
      <?php if (!empty($tool['icon_image'])): ?>
      <img src="<?= htmlspecialchars((string)$tool['icon_image']) ?>" alt="<?= htmlspecialchars((string)$tool['title']) ?>" class="seo-icon-image">
      <?php else: ?>
      <span><?= htmlspecialchars((string)($tool['icon'] ?? 'SEO')) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="seo-type"><?= htmlspecialchars((string)($tool['type_label'] ?? 'SEO')) ?></div>
  <h3><?= htmlspecialchars((string)$tool['title']) ?></h3>
  <p><?= htmlspecialchars((string)$tool['description']) ?></p>
  <a class="btn btn-secondary seo-link" href="<?= htmlspecialchars((string)$tool['url']) ?>">Открыть</a>
</section>
<?php endforeach; ?>
</div>
<style>
.seo-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}.seo-card{background:#fff;border:1px solid #e5ebf4;border-radius:12px;padding:12px;display:flex;flex-direction:column;gap:7px;box-shadow:0 2px 8px rgba(0,0,0,.04);min-height:196px}.seo-card p{color:#5e6b7e;flex:1;font-size:.86em;line-height:1.4}.seo-type{font-size:.7em;color:#6a7688;text-transform:uppercase;letter-spacing:.04em}.seo-card h3{margin:2px 0;font-size:1.03rem}.seo-link{justify-content:center}.seo-icon-wrap{display:flex}.seo-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#2bb3c0,#1f6b88);color:#fff;box-shadow:0 3px 8px rgba(0,0,0,.11)}.seo-icon-image{width:39px;height:39px;object-fit:contain;filter:drop-shadow(0 1px 1px rgba(0,0,0,.18))}
</style>
