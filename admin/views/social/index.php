<?php
$providers = $providers ?? [];
$values = $values ?? [];
$providerStates = $providerStates ?? [];
$summary = $summary ?? ['total' => 0, 'enabled' => 0, 'ready' => 0, 'linked_users' => 0];
?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Настройки соцавторизации сохранены.</div><?php endif; ?>
<?php if (!empty($_GET['save_error'])): ?><div class="alert alert-error"><?= htmlspecialchars((string)$_GET['save_error']) ?></div><?php endif; ?>

<div class="stats-grid" style="margin-bottom:18px; grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$summary['total'] ?></h4><p>Провайдеров</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$summary['enabled'] ?></h4><p>Включено</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$summary['ready'] ?></h4><p>Готово</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$summary['linked_users'] ?></h4><p>Связанных аккаунтов</p></div></div>
</div>

<div class="card"><div class="card-header"><h3>Соцавторизация</h3></div><div class="card-body">
<form method="post" action="?page=social">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <div style="display:grid; gap:18px;">
        <?php foreach ($providers as $key => $provider): ?>
        <?php $row = (array)($values[$key] ?? []); ?>
        <?php $state = (array)($providerStates[$key] ?? []); ?>
        <section style="border:1px solid #e5e7eb; border-radius:12px; padding:16px; background:#fff;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:14px; flex-wrap:wrap; margin-bottom:12px;">
                <div>
                    <h4 style="margin:0;"><?= htmlspecialchars((string)($state['title'] ?? $provider['title'] ?? $key)) ?></h4>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:8px;">
                        <span class="badge <?= !empty($state['ready']) ? 'badge-success' : 'badge-warning' ?>"><?= !empty($state['ready']) ? 'Готов к входу' : 'Не хватает полей' ?></span>
                        <span class="badge <?= !empty($state['enabled']) ? 'badge-success' : 'badge-secondary' ?>"><?= !empty($state['enabled']) ? 'Включён' : 'Выключен' ?></span>
                        <span class="badge badge-secondary">Связанных пользователей: <?= (int)($state['linked_users'] ?? 0) ?></span>
                    </div>
                    <?php if (!empty($state['notes'])): ?><p style="margin:8px 0 0; color:#64748b;"><?= htmlspecialchars((string)$state['notes']) ?></p><?php endif; ?>
                </div>
                <label><input type="checkbox" name="oauth[<?= htmlspecialchars((string)$key) ?>][enabled]" value="1" <?= !empty($row['enabled']) ? 'checked' : '' ?>> Включить провайдер</label>
            </div>

            <div style="display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px;">
                <div class="form-group"><label>Client ID</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][client_id]" value="<?= htmlspecialchars((string)($row['client_id'] ?? '')) ?>"></div>
                <div class="form-group"><label>Client Secret</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][client_secret]" value="<?= htmlspecialchars((string)($row['client_secret'] ?? '')) ?>"></div>
                <div class="form-group" style="grid-column:span 2;"><label>Redirect URI</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][redirect_uri]" value="<?= htmlspecialchars((string)($row['redirect_uri'] ?? '')) ?>" placeholder="<?= htmlspecialchars((string)($state['recommended_callback'] ?? '')) ?>"></div>
                <?php if ($key === 'telegram' || $key === 'ok'): ?>
                <div class="form-group"><label>App Key / Public Key</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][app_key]" value="<?= htmlspecialchars((string)($row['app_key'] ?? '')) ?>"></div>
                <?php endif; ?>
                <?php if ($key === 'telegram'): ?>
                <div class="form-group"><label>Bot username</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][bot_username]" value="<?= htmlspecialchars((string)($row['bot_username'] ?? '')) ?>"></div>
                <div class="form-group"><label>Bot token</label><input class="form-control" name="oauth[<?= htmlspecialchars((string)$key) ?>][bot_token]" value="<?= htmlspecialchars((string)($row['bot_token'] ?? '')) ?>"></div>
                <?php endif; ?>
            </div>

            <div style="margin-top:12px; padding:12px 14px; border-radius:10px; background:#f8fafc; border:1px solid #e2e8f0;">
                <div><strong>Вход:</strong> <code><?= htmlspecialchars((string)($state['auth_entry_url'] ?? '')) ?></code></div>
                <div style="margin-top:4px;"><strong>Рекомендуемый callback:</strong> <code><?= htmlspecialchars((string)($state['recommended_callback'] ?? '')) ?></code></div>
                <div style="margin-top:4px;"><strong>Текущий callback:</strong> <code><?= htmlspecialchars((string)($state['callback_url'] ?? '')) ?></code></div>
                <?php if (empty($state['callback_matches'])): ?>
                <div style="margin-top:8px; color:#9a3412;">Текущий callback отличается от рекомендуемого. Проверьте настройки приложения у провайдера.</div>
                <?php endif; ?>
                <?php if (!empty($state['enabled']) && !empty($state['ready'])): ?>
                <div style="margin-top:8px;"><a href="<?= htmlspecialchars((string)($state['auth_entry_url'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer">Открыть старт входа</a></div>
                <?php endif; ?>
            </div>

            <?php if (!empty($state['missing'])): ?>
            <div style="margin-top:10px; padding:10px 12px; border-radius:10px; background:#fff7ed; color:#9a3412;">
                Не заполнены обязательные поля: <strong><?= htmlspecialchars(implode(', ', (array)$state['missing'])) ?></strong>
            </div>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>
    </div>
    <div style="margin-top:16px;"><button class="btn btn-primary">Сохранить</button></div>
</form>
</div></div>
