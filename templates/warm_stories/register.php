<?php
/**
 * Register template
 */

$flash = $flash ?? [];
$old = $old ?? [];
$step = $step ?? 'agreement';
$agreement = $agreement ?? '';
$antiSpamQuestion = $anti_spam_question ?? null;
$oauthConfig = (array)($config['oauth'] ?? []);
$recaptchaEnabled = function_exists('should_use_recaptcha') && should_use_recaptcha('register');
$recaptchaSiteKey = function_exists('recaptcha_site_key') ? recaptcha_site_key() : '';
$turnstileRegisterEnabled = function_exists('should_use_turnstile') && should_use_turnstile('register');
$providerMap = [
    'vk' => ['label' => 'VK', 'style' => 'background:#4a76a8;', 'url' => url('auth/vk')],
    'telegram' => ['label' => 'TG', 'style' => 'background:#28a9ea;', 'url' => url('auth/tg')],
    'google' => ['label' => 'G', 'style' => 'background:#ea4335;', 'url' => url('auth/google')],
    'yandex' => ['label' => 'Y', 'style' => 'background:#ff0000;', 'url' => url('auth/yandex')],
    'facebook' => ['label' => 'FB', 'style' => 'background:#1877f2;', 'url' => url('auth/facebook')],
    'mailru' => ['label' => 'Mail', 'style' => 'background:#005ff9;', 'url' => url('auth/mailru')],
    'ok' => ['label' => 'OK', 'style' => 'background:#f58220;', 'url' => url('auth/ok')],
];
$enabledProviders = [];
foreach ($providerMap as $key => $meta) {
    if (!empty($oauthConfig[$key]['enabled'])) {
        $enabledProviders[$key] = $meta;
    }
}
?>

<style>
.reg-wrap { max-width: var(--auth-reg-width, 760px); margin: var(--auth-wrap-margin, 20px auto 28px); padding: var(--auth-wrap-padding, 0); }
.reg-card { background: var(--auth-surface, #fff); border-radius: var(--auth-radius, 8px); box-shadow: var(--auth-shadow, 0 16px 30px rgba(0, 0, 0, .08)); overflow: hidden; border: 1px solid var(--auth-border, #dbe2ef); color: var(--auth-text, #1f2937); }
.reg-head { padding: var(--auth-head-padding, 22px); background: var(--auth-head-bg, linear-gradient(135deg, #5368de, #7d3fb2)); color: var(--auth-head-text, #fff); text-align: center; border-bottom: 1px solid var(--auth-head-border, transparent); }
.reg-head .title { font-size: var(--auth-title-size, 28px); font-weight: 700; font-family: var(--auth-title-font, inherit); letter-spacing: var(--auth-title-spacing, 0); color: var(--auth-head-title, currentColor); }
.reg-head p { margin: 6px 0 0; opacity: .9; color: var(--auth-head-muted, currentColor); }
.reg-steps { display: flex; gap: 10px; justify-content: center; margin-top: 12px; flex-wrap: wrap; }
.reg-step { padding: 5px 10px; border-radius: 999px; border: 1px solid var(--auth-step-border, rgba(255, 255, 255, .45)); font-size: 12px; opacity: .75; }
.reg-step.active { opacity: 1; background: var(--auth-step-active-bg, rgba(255, 255, 255, .16)); color: var(--auth-step-active-text, currentColor); }
.reg-body { padding: var(--auth-body-padding, 20px 24px); background: var(--auth-body-bg, transparent); }
.reg-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.reg-field label { display: block; margin: 0 0 6px; color: var(--auth-label, var(--auth-text, #1f2937)); font-weight: 700; }
.reg-field input, .reg-field select, .reg-field textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--auth-input-border, #cbd5e1); border-radius: var(--auth-input-radius, 8px); background: var(--auth-input-bg, #fff); color: var(--auth-input-text, #111827); outline: none; }
.reg-field input:focus, .reg-field select:focus, .reg-field textarea:focus { border-color: var(--auth-input-focus, var(--auth-accent, #4f46e5)); box-shadow: var(--auth-focus-shadow, 0 0 0 3px rgba(79, 70, 229, .14)); }
.reg-field input::placeholder, .reg-field textarea::placeholder { color: var(--auth-placeholder, #94a3b8); }
.reg-submit { width: 100%; padding: 12px 14px; border: 0; border-radius: var(--auth-button-radius, 10px); background: var(--auth-button-bg, linear-gradient(135deg, #4f46e5, #7c3aed)); color: var(--auth-button-text, #fff); font-size: 17px; font-weight: 700; cursor: pointer; box-shadow: var(--auth-button-shadow, none); }
.agreement-box { max-height: 320px; overflow: auto; padding: 14px; border-radius: 8px; border: 1px solid var(--auth-border, #d7dce5); background: var(--auth-soft, #f8fafc); color: var(--auth-text, #1e293b); line-height: 1.55; }
.reg-check { display: flex; gap: 8px; align-items: flex-start; margin: 14px 0 18px; color: var(--auth-text, #1f2937); }
.reg-sep { display: flex; align-items: center; gap: 10px; color: var(--auth-muted, #64748b); margin-top: 20px; }
.reg-sep span.line { flex: 1; height: 1px; background: var(--auth-separator, #e2e8f0); }
.reg-social { display: flex; justify-content: center; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
.reg-social a { padding: 9px 14px; border-radius: 999px; color: #fff; }
.reg-foot { padding: 14px 18px; background: var(--auth-foot-bg, #f8fafc); border-top: 1px solid var(--auth-border, #e2e8f0); text-align: center; color: var(--auth-foot-text, var(--auth-muted, #64748b)); }
.reg-foot a { color: var(--auth-link, var(--auth-accent, #4f46e5)); }
@media (max-width: 820px) { .reg-wrap { width: min(92vw, var(--auth-reg-width, 760px)); } .reg-grid { grid-template-columns: 1fr; } }
</style>

<div class="reg-wrap">
    <section class="reg-card">
        <div class="reg-head">
            <div class="title">Регистрация</div>
            <p>Создайте аккаунт для доступа ко всем функциям</p>
            <div class="reg-steps">
                <span class="reg-step <?= $step === 'agreement' ? 'active' : '' ?>">1. Соглашение</span>
                <span class="reg-step <?= $step === 'form' ? 'active' : '' ?>">2. Данные профиля</span>
            </div>
        </div>

        <div class="reg-body">
            <?php if (!empty($flash)): ?>
                <?php foreach ($flash as $item): ?>
                    <div style="margin-bottom:10px;padding:10px 12px;border-radius:8px;<?= ($item['type'] ?? '') === 'error' ? 'background:#fee2e2;color:#991b1b;' : 'background:#dcfce7;color:#14532d;' ?>">
                        <?= htmlspecialchars((string)($item['message'] ?? '')) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($step === 'agreement'): ?>
                <form method="post" action="<?= htmlspecialchars(url('register')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="register_step" value="agreement">
                    <div class="agreement-box"><?= nl2br(htmlspecialchars((string)$agreement)) ?></div>
                    <label class="reg-check">
                        <input type="checkbox" name="agree_terms" value="1" required style="margin-top:3px;">
                        <span>Я принимаю пользовательское соглашение и даю согласие на обработку персональных данных.</span>
                    </label>
                    <button type="submit" class="reg-submit">Продолжить регистрацию</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= htmlspecialchars(url('register')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="register_step" value="form">

                    <div class="reg-grid">
                        <div class="reg-field">
                            <label>Логин *</label>
                            <input type="text" name="username" required pattern="[a-zA-Z0-9_]{3,30}" value="<?= htmlspecialchars((string)($old['username'] ?? '')) ?>" placeholder="3-30 символов (a-z, 0-9, _)">
                        </div>
                        <div class="reg-field">
                            <label>Email *</label>
                            <input type="email" name="email" required value="<?= htmlspecialchars((string)($old['email'] ?? '')) ?>" placeholder="you@email.com">
                        </div>
                        <div class="reg-field">
                            <label>Имя *</label>
                            <input type="text" name="full_name" required value="<?= htmlspecialchars((string)($old['full_name'] ?? '')) ?>" placeholder="Ваше имя">
                        </div>
                        <div class="reg-field">
                            <label>Год рождения</label>
                            <input type="number" name="birth_year" min="1900" max="<?= (int)date('Y') ?>" value="<?= htmlspecialchars((string)($old['birth_year'] ?? '')) ?>" placeholder="1990">
                        </div>
                        <div class="reg-field">
                            <label>Пароль *</label>
                            <input type="password" name="password" required minlength="12" placeholder="Минимум 12 символов">
                        </div>
                        <div class="reg-field">
                            <label>Повтор пароля *</label>
                            <input type="password" name="password_confirm" required placeholder="Повторите пароль">
                        </div>
                    </div>

                    <?php if (!empty($antiSpamQuestion)): ?>
                    <input type="hidden" name="anti_spam_question_id" value="<?= (int)($antiSpamQuestion['id'] ?? 0) ?>">
                    <div class="reg-field" style="margin-top:14px;">
                        <label>Антиспам-вопрос *</label>
                        <div style="margin-bottom:8px; padding:10px 12px; border-radius:8px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a;">
                            <?= htmlspecialchars((string)($antiSpamQuestion['question'] ?? '')) ?>
                        </div>
                        <input type="text" name="anti_spam_answer" required value="" placeholder="Введите ответ">
                    </div>
                    <?php endif; ?>

                    <?php if ($recaptchaEnabled && $recaptchaSiteKey !== ''): ?>
                    <div class="reg-field" style="margin-top:14px;">
                        <div class="g-recaptcha" data-sitekey="<?= htmlspecialchars($recaptchaSiteKey) ?>"></div>
                    </div>
                    <?php endif; ?>

                    <?php if ($turnstileRegisterEnabled): ?>
                    <div class="form-group">
                        <?= turnstile_field('register') ?>
                    </div>
                    <?php endif; ?>
                    <button type="submit" class="reg-submit" style="margin-top:14px;">Создать аккаунт</button>
                </form>

                <?php if (!empty($enabledProviders)): ?>
                <div class="reg-sep">
                    <span class="line"></span>
                    <span>или войдите через</span>
                    <span class="line"></span>
                </div>
                <div class="reg-social">
                    <?php foreach ($enabledProviders as $provider): ?>
                    <a href="<?= htmlspecialchars($provider['url']) ?>" style="<?= htmlspecialchars($provider['style']) ?>"><?= htmlspecialchars($provider['label']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="reg-foot">
            Уже есть аккаунт? <a href="<?= htmlspecialchars(url('login')) ?>" style="font-weight:700;">Войти</a>
        </div>
    </section>
</div>
<?php if ($recaptchaEnabled && $recaptchaSiteKey !== ''): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
