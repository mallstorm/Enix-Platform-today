<?php
$components = $components ?? [];
$message = $message ?? '';
$error = $error ?? '';
?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success">✅ <?= htmlspecialchars($message) ?></div><?php endif; ?>
<div class="alert alert-info">Компоненты поставляются вместе с Enix Platform. Здесь находятся только штатные подсистемы сайта, а не сторонние плагины.</div>
<div class="modules-grid compact-cards">
<?php foreach ($components as $component): ?>
<section class="module-card <?= !empty($component['enabled']) ? 'is-enabled' : 'is-disabled' ?>">
    <div class="module-icon">
        <?php if (!empty($component['icon_image'])): ?>
        <img src="<?= htmlspecialchars((string)$component['icon_image']) ?>" alt="<?= htmlspecialchars((string)($component['title'] ?? 'Компонент')) ?>" class="module-icon-image">
        <?php else: ?>
        <span><?= htmlspecialchars((string)($component['icon'] ?? '▣')) ?></span>
        <?php endif; ?>
    </div>
    <div class="component-type"><?= htmlspecialchars((string)($component['type_label'] ?? 'Компонент')) ?></div>
    <h3><?= htmlspecialchars((string)($component['title'] ?? 'Компонент')) ?></h3>
    <p><?= htmlspecialchars((string)($component['description'] ?? '')) ?></p>
    <?php if (!empty($component['toggleable'])): ?>
    <form method="post" class="module-switch-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <input type="hidden" name="components_action" value="toggle_component">
        <input type="hidden" name="component_key" value="<?= htmlspecialchars((string)($component['key'] ?? '')) ?>">
        <input type="hidden" name="enabled" value="<?= !empty($component['enabled']) ? '0' : '1' ?>">
        <button type="submit" class="btn <?= !empty($component['enabled']) ? 'btn-secondary' : 'btn-primary' ?>"><?= !empty($component['enabled']) ? 'Отключить' : 'Включить' ?></button>
    </form>
    <?php else: ?><div class="module-static-status"><span class="badge badge-info">Штатная функция</span></div><?php endif; ?>
    <a class="btn btn-secondary module-link" href="<?= htmlspecialchars((string)($component['url'] ?? '#')) ?>">Открыть</a>
</section>
<?php endforeach; ?>
</div>
<style>
.modules-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}.module-card{background:#fff;border-radius:12px;border:1px solid #e5ebf4;box-shadow:0 2px 8px rgba(0,0,0,.04);padding:12px;display:flex;flex-direction:column;min-height:196px}.module-card.is-enabled{border-color:#3ca96b}.module-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#2f9fa8,#2b6e88);color:#fff;margin-bottom:8px;font-weight:700;font-size:.72em;box-shadow:0 3px 8px rgba(0,0,0,.11)}.module-icon-image{width:39px;height:39px;object-fit:contain;filter:drop-shadow(0 1px 1px rgba(0,0,0,.18))}.component-type{font-size:.7em;color:#6a7688;text-transform:uppercase;letter-spacing:.04em}.module-card h3{margin:4px 0;font-size:1.03rem}.module-card p{color:#5e6b7e;font-size:.86em;line-height:1.4;flex:1}.module-switch-form{margin:7px 0}.module-link{justify-content:center}.module-static-status{margin:7px 0}
</style>
