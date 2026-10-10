<?php
/**
 * Login template
 */

$flash = $flash ?? [];
$oauthConfig = (array)($config['oauth'] ?? []);
$twoFactorPending = !empty($two_factor_pending);
$twoFactorUserLabel = (string)($two_factor_user_label ?? '');
$currentAccount = is_array($current_account ?? null) ? $current_account : null;
$rememberedAccounts = array_values((array)($remembered_accounts ?? []));
$multiAccountLimit = max(1, (int)($multi_account_limit ?? 3));
$canAddAccount = array_key_exists('can_add_account', get_defined_vars())
    ? !empty($can_add_account)
    : count($rememberedAccounts) < $multiAccountLimit;
$showLoginForm = !empty($show_login_form);
$siteBase = rtrim((string)($config['site_url'] ?? ''), '/');
$recaptchaEnabled = function_exists('should_use_recaptcha') && should_use_recaptcha('login');
$recaptchaSiteKey = function_exists('recaptcha_site_key') ? recaptcha_site_key() : '';
$turnstileLoginEnabled = function_exists('should_use_turnstile') && should_use_turnstile('login');
$providerMap = [
    'vk' => ['label' => 'VK', 'class' => 'social-vk', 'url' => url('auth/vk')],
    'telegram' => ['label' => 'TG', 'class' => 'social-tg', 'url' => url('auth/tg')],
    'google' => ['label' => 'G', 'class' => 'social-g', 'url' => url('auth/google')],
    'yandex' => ['label' => 'Y', 'class' => 'social-y', 'url' => url('auth/yandex')],
    'facebook' => ['label' => 'FB', 'class' => 'social-fb', 'url' => url('auth/facebook')],
    'mailru' => ['label' => 'Mail', 'class' => 'social-mail', 'url' => url('auth/mailru')],
    'ok' => ['label' => 'OK', 'class' => 'social-ok', 'url' => url('auth/ok')],
];
$enabledProviders = [];
foreach ($providerMap as $key => $meta) {
    if (!empty($oauthConfig[$key]['enabled'])) {
        $enabledProviders[$key] = $meta;
    }
}

$avatarUrl = static function (array $account) use ($siteBase): string {
    $avatar = trim((string)($account['avatar'] ?? ''));
    if ($avatar === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $avatar)) {
        return $avatar;
    }
    return ($siteBase !== '' ? $siteBase : '') . '/' . ltrim($avatar, '/');
};
$initial = static function (array $account): string {
    $name = trim((string)($account['name'] ?? $account['username'] ?? 'U'));
    if ($name === '') {
        $name = 'U';
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1));
};
?>

<style>
.login-wrap { max-width: var(--auth-width, 580px); margin: var(--auth-wrap-margin, 20px auto 28px); padding: var(--auth-wrap-padding, 0); }
.login-card { background: var(--auth-surface, #fff); border: 1px solid var(--auth-border, #dbe2ef); border-radius: var(--auth-radius, 8px); box-shadow: var(--auth-shadow, 0 10px 24px rgba(15, 23, 42, 0.1)); overflow: hidden; color: var(--auth-text, #1f2937); }
.login-head { padding: var(--auth-head-padding, 22px); background: var(--auth-head-bg, linear-gradient(135deg, #345ca8, #5576bb)); color: var(--auth-head-text, #fff); text-align: center; border-bottom: 1px solid var(--auth-head-border, transparent); }
.login-head h1 { margin: 0 0 4px; font-size: var(--auth-title-size, 30px); letter-spacing: var(--auth-title-spacing, 0); font-family: var(--auth-title-font, inherit); color: var(--auth-head-title, currentColor); }
.login-head p { margin: 0; opacity: 0.9; color: var(--auth-head-muted, currentColor); }
.login-body { padding: var(--auth-body-padding, 20px 22px 22px); background: var(--auth-body-bg, transparent); }
.login-field { margin-bottom: 14px; }
.login-field label { display: block; margin: 0 0 6px; font-weight: 700; color: var(--auth-label, #1f2937); }
.login-field input { width: 100%; padding: 11px 12px; border: 1px solid var(--auth-input-border, #cbd5e1); border-radius: var(--auth-input-radius, 6px); font-size: 15px; background: var(--auth-input-bg, #fff); color: var(--auth-input-text, #111827); box-shadow: var(--auth-input-shadow, none); outline: none; }
.login-field input:focus { border-color: var(--auth-input-focus, var(--auth-accent, #345ca8)); box-shadow: var(--auth-focus-shadow, 0 0 0 3px rgba(52, 92, 168, .14)); }
.login-field input::placeholder { color: var(--auth-placeholder, #94a3b8); }
.login-submit { width: 100%; padding: 12px; border: 0; border-radius: var(--auth-button-radius, 6px); background: var(--auth-button-bg, linear-gradient(135deg, #345ca8, #5576bb)); color: var(--auth-button-text, #fff); font-size: 16px; font-weight: 700; cursor: pointer; box-shadow: var(--auth-button-shadow, none); }
.login-submit:hover { filter: brightness(var(--auth-button-hover-brightness, .98)); transform: var(--auth-button-hover-transform, none); }
.login-sep { display: flex; align-items: center; gap: 10px; color: var(--auth-muted, #64748b); margin-top: 18px; }
.login-sep span.line { flex: 1; height: 1px; background: var(--auth-separator, #e2e8f0); }
.social-row { display: flex; justify-content: center; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
.social-btn { padding: 9px 14px; border-radius: 999px; color: #fff; font-weight: 700; }
.social-vk { background: #4a76a8; }
.social-tg { background: #28a9ea; }
.social-g { background: #ea4335; }
.social-y { background: #ff0000; }
.social-fb { background: #1877f2; }
.social-mail { background: #005ff9; }
.social-ok { background: #f58220; }
.login-foot { padding: 14px 18px; background: var(--auth-foot-bg, #f8fafc); border-top: 1px solid var(--auth-border, #e2e8f0); text-align: center; color: var(--auth-foot-text, var(--auth-muted, #64748b)); }
.login-foot a { color: var(--auth-link, var(--auth-accent, #345ca8)); }
.login-alert { margin-bottom: 10px; padding: 10px 12px; border-radius: 8px; }
.login-alert.is-error { background: var(--auth-error-bg, #fee2e2); color: var(--auth-error-text, #991b1b); }
.login-alert.is-success { background: var(--auth-success-bg, #dcfce7); color: var(--auth-success-text, #14532d); }
.account-switcher { display: grid; gap: 18px; text-align: center; }
.account-switcher-title { margin: 0; font-size: 20px; color: var(--auth-text, #172033); letter-spacing: 0; }
.account-switcher-row { display: flex; justify-content: center; align-items: flex-start; gap: 18px; flex-wrap: wrap; }
.account-option { width: 112px; display: grid; justify-items: center; gap: 9px; border: 0; background: transparent; color: var(--auth-text, #1f2937); cursor: pointer; font: inherit; }
.account-circle { width: 76px; height: 76px; border-radius: 999px; border: 3px solid var(--auth-border, #d7dfef); background: var(--auth-soft, #eef3fb); display: inline-flex; align-items: center; justify-content: center; overflow: hidden; box-shadow: 0 10px 22px rgba(15, 23, 42, .12); color: var(--auth-accent, #335aa5); font-size: 30px; font-weight: 800; }
.account-circle img { width: 100%; height: 100%; object-fit: cover; }
.account-option.is-current .account-circle { border-color: var(--auth-accent, #345ca8); }
.account-name { width: 100%; color: var(--auth-text, #253044); font-weight: 700; font-size: 13px; line-height: 1.25; overflow-wrap: anywhere; }
.account-muted { color: var(--auth-muted, #64748b); font-size: 12px; line-height: 1.25; }
.account-add { text-decoration: none; }
.account-add .account-circle { border-style: dashed; background: var(--auth-surface, #fff); color: var(--auth-accent, #345ca8); font-size: 38px; }
.account-actions { display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; }
.account-actions a { display: inline-flex; align-items: center; min-height: 34px; padding: 0 12px; border-radius: 999px; background: var(--auth-soft, #f1f5f9); color: var(--auth-text, #334155); font-weight: 700; }
@media (max-width: 520px) {
    .login-wrap { width: min(92vw, var(--auth-width, 580px)); }
    .login-head h1 { font-size: 25px; }
    .account-switcher-row { gap: 12px; }
    .account-option { width: 96px; }
    .account-circle { width: 66px; height: 66px; font-size: 25px; }
}
</style>

<div class="login-wrap">
    <section class="login-card">
        <div class="login-head">
            <h1><?= $twoFactorPending ? 'Подтверждение входа' : ($showLoginForm ? 'Вход в систему' : 'Выберите аккаунт') ?></h1>
            <p><?= $showLoginForm || $twoFactorPending ? 'Введите данные для доступа к аккаунту' : 'Можно войти текущим профилем или добавить другой аккаунт' ?></p>
        </div>

        <div class="login-body">
            <?php if (!empty($flash)): ?>
                <?php foreach ($flash as $item): ?>
                    <div class="login-alert <?= ($item['type'] ?? '') === 'error' ? 'is-error' : 'is-success' ?>">
                        <?= htmlspecialchars((string)($item['message'] ?? '')) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!$showLoginForm && !$twoFactorPending && !empty($rememberedAccounts)): ?>
            <div class="account-switcher">
                <h2 class="account-switcher-title">Кто сейчас работает с сайтом?</h2>
                <div class="account-switcher-row">
                    <?php foreach ($rememberedAccounts as $account): ?>
                    <form method="post" action="<?= htmlspecialchars(url('login')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="auth_action" value="switch_account">
                        <input type="hidden" name="account_id" value="<?= (int)($account['id'] ?? 0) ?>">
                        <button type="submit" class="account-option <?= !empty($account['is_current']) ? 'is-current' : '' ?>">
                            <span class="account-circle">
                                <?php $src = $avatarUrl($account); ?>
                                <?php if ($src !== ''): ?>
                                    <img src="<?= htmlspecialchars($src) ?>" alt="">
                                <?php else: ?>
                                    <?= htmlspecialchars($initial($account)) ?>
                                <?php endif; ?>
                            </span>
                            <span class="account-name"><?= htmlspecialchars((string)($account['name'] ?? 'Пользователь')) ?></span>
                            <span class="account-muted"><?= !empty($account['is_current']) ? 'текущий' : 'переключить' ?></span>
                        </button>
                    </form>
                    <?php endforeach; ?>

                    <?php if ($canAddAccount): ?>
                    <a class="account-option account-add" href="<?= htmlspecialchars(url('login', ['add' => 1])) ?>">
                        <span class="account-circle">+</span>
                        <span class="account-name">Другой аккаунт</span>
                        <span class="account-muted">логин и пароль</span>
                    </a>
                    <?php endif; ?>
                </div>
                <div class="account-actions">
                    <a href="<?= htmlspecialchars(url('/')) ?>">На главную</a>
                    <a href="<?= htmlspecialchars(url('logout')) ?>">Выйти из всех</a>
                </div>
            </div>
            <?php else: ?>
            <form method="post" action="<?= htmlspecialchars(url('login')) ?>">
                <?= csrf_field() ?>
                <?php if ($twoFactorPending): ?>
                <div class="login-field">
                    <label>Код подтверждения</label>
                    <input type="text" name="two_factor_code" required inputmode="numeric" autocomplete="one-time-code" placeholder="Введите код из письма">
                </div>
                <div style="margin:-4px 0 14px;color:#64748b;">
                    Код отправлен на <?= htmlspecialchars($twoFactorUserLabel) ?>
                </div>
                <?php else: ?>
                <div class="login-field">
                    <label>Email или логин</label>
                    <input type="text" name="login" required placeholder="Введите email или логин">
                </div>
                <div class="login-field" style="margin-bottom:18px;">
                    <label>Пароль</label>
                    <input type="password" name="password" required placeholder="Введите пароль">
                </div>
                <?php if ($turnstileLoginEnabled): ?>
                <div class="login-field" style="margin-bottom:18px;">
                    <?= turnstile_field('login') ?>
                </div>
                <?php endif; ?>
                <?php if ($recaptchaEnabled && $recaptchaSiteKey !== ''): ?>
                <div class="login-field" style="margin-bottom:18px;">
                    <div class="g-recaptcha" data-sitekey="<?= htmlspecialchars($recaptchaSiteKey) ?>"></div>
                </div>
                <?php endif; ?>
                <?php endif; ?>
                <button type="submit" class="login-submit"><?= $twoFactorPending ? 'Подтвердить вход' : 'Войти' ?></button>
            </form>

            <?php if (!$twoFactorPending && $currentAccount): ?>
            <div class="account-actions" style="margin-top:14px;">
                <a href="<?= htmlspecialchars(url('login')) ?>">Вернуться к выбору аккаунта</a>
            </div>
            <?php endif; ?>

            <?php if (!$twoFactorPending && !empty($enabledProviders)): ?>
            <div class="login-sep">
                <span class="line"></span>
                <span>или войдите через</span>
                <span class="line"></span>
            </div>
            <div class="social-row">
                <?php foreach ($enabledProviders as $provider): ?>
                <a href="<?= htmlspecialchars($provider['url']) ?>" class="social-btn <?= htmlspecialchars($provider['class']) ?>"><?= htmlspecialchars($provider['label']) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($showLoginForm && !$twoFactorPending): ?>
        <div class="login-foot">
            Нет аккаунта? <a href="<?= htmlspecialchars(url('register')) ?>" style="font-weight:700;">Регистрация</a>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php if ($recaptchaEnabled && $recaptchaSiteKey !== ''): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
