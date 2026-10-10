<?php $integrations = $integrations ?? []; ?>
<div class="alert alert-info">Интеграции связывают Enix Platform с внешними сервисами. Это не сторонние PHP-модули: код адаптеров поставляется вместе с CMS.</div>
<div class="integration-grid compact-cards">
<?php foreach ($integrations as $item): ?>
<section class="integration-card">
  <div class="integration-icon-wrap">
    <div class="integration-icon">
      <?php if (!empty($item['icon_image'])): ?>
      <img src="<?= htmlspecialchars((string)$item['icon_image']) ?>" alt="<?= htmlspecialchars((string)$item['title']) ?>" class="integration-icon-image">
      <?php else: ?>
      <span><?= htmlspecialchars((string)($item['icon'] ?? '↔')) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="integration-type"><?= htmlspecialchars((string)$item['type_label']) ?></div>
  <h3><?= htmlspecialchars((string)$item['title']) ?></h3>
  <p><?= htmlspecialchars((string)$item['description']) ?></p>
  <div class="integration-status">
    <span class="badge <?= !empty($item['configured']) ? 'badge-success' : 'badge-info' ?>"><?= !empty($item['configured']) ? 'Есть конфигурация' : 'Требует настройки' ?></span>
    <span class="badge <?= !empty($item['failover_safe']) ? 'badge-success' : 'badge-warning' ?>"><?= !empty($item['failover_safe']) ? 'Допустимо в SQLite' : 'Проверить при failover' ?></span>
  </div>
  <a class="btn btn-secondary integration-link" href="<?= htmlspecialchars((string)$item['url']) ?>">Настроить</a>
</section>
<?php endforeach; ?>
</div>
<style>
.integration-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}.integration-card{background:#fff;border:1px solid #e5ebf4;border-radius:12px;padding:12px;display:flex;flex-direction:column;gap:7px;box-shadow:0 2px 8px rgba(0,0,0,.04);min-height:196px}.integration-card p{color:#5e6b7e;flex:1;font-size:.86em;line-height:1.4}.integration-type{font-size:.7em;color:#6a7688;text-transform:uppercase;letter-spacing:.04em}.integration-status{display:flex;gap:6px;flex-wrap:wrap}.integration-icon-wrap{display:flex}.integration-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#6772e5,#3947b3);color:#fff;box-shadow:0 3px 8px rgba(0,0,0,.11)}.integration-icon-image{width:39px;height:39px;object-fit:contain;filter:drop-shadow(0 1px 1px rgba(0,0,0,.18))}.integration-card h3{margin:2px 0;font-size:1.03rem}.integration-link{justify-content:center}
</style>
