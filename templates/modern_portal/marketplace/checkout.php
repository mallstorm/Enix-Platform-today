<?php
$settings = is_array($marketplace_settings ?? null) ? $marketplace_settings : [];
$products = is_array($marketplace_cart_products ?? null) ? $marketplace_cart_products : [];
$payments = is_array($marketplace_payments ?? null) ? $marketplace_payments : [];
$flash = is_array($flash ?? null) ? $flash : [];
$currency = strtoupper((string)($marketplace_preferred_currency ?? $settings['currency'] ?? 'RUB'));
$hasCryptoPayment = false;
foreach ($payments as $payment) {
    if (!empty($payment['is_crypto']) || !empty($payment['wallet_connect'])) {
        $hasCryptoPayment = true;
        break;
    }
}
$total = 0.0;
foreach ($products as $product) {
    $total += max(0, (float)($product['price'] ?? 0));
}
?>

<section class="market-checkout">
    <?php foreach ($flash as $item): ?>
    <div class="market-alert market-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>

    <header>
        <div>
            <h1>Оформление заказа</h1>
            <p>Выберите способ оплаты и подтвердите заказ. Доступ к файлам откроется после оплаты или ручного подтверждения администратором.</p>
        </div>
        <a href="<?= htmlspecialchars(url('marketplace/cart')) ?>">Назад в корзину</a>
    </header>

    <form method="post" class="market-checkout-grid">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <main>
            <section>
                <h2>Предпочитаемая валюта</h2>
                <div class="market-currency-switch">
                    <?php foreach (['RUB' => 'RUB — рубли', 'USD' => 'USD — доллары'] as $curCode => $curTitle): ?>
                    <label>
                        <input type="radio" name="preferred_currency" value="<?= htmlspecialchars($curCode) ?>" <?= $currency === $curCode ? 'checked' : '' ?> data-currency-switch>
                        <span><?= htmlspecialchars($curTitle) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <p class="market-muted">После смены валюты отображаются только способы оплаты, где эта валюта разрешена в настройках шлюза.</p>
            </section>

            <section>
                <h2>Товары</h2>
                <?php foreach ($products as $product): ?>
                <div class="market-checkout-row">
                    <span><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></span>
                    <b><?= number_format((float)($product['price'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars($currency) ?></b>
                </div>
                <?php endforeach; ?>
            </section>

            <section>
                <h2>Способ оплаты</h2>
                <div class="market-pay-options">
                    <?php if (empty($payments)): ?>
                    <div class="market-no-payments">Для валюты <?= htmlspecialchars($currency) ?> пока нет подключенных способов оплаты.</div>
                    <?php else: ?>
                    <?php foreach ($payments as $index => $payment): ?>
                    <?php $paymentCode = (string)($payment['code'] ?? 'manual'); ?>
                    <label>
                        <input type="radio" name="payment_method" value="<?= htmlspecialchars($paymentCode) ?>" <?= $index === 0 ? 'checked' : '' ?> data-crypto-payment="<?= !empty($payment['wallet_connect']) ? '1' : '0' ?>">
                        <span><?= htmlspecialchars((string)($payment['title'] ?? 'Payment')) ?></span>
                    </label>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if ($hasCryptoPayment): ?>
                <div class="market-wallet-box" id="marketWalletBox" hidden>
                    <h3>Криптокошелек</h3>
                    <p>Можно подключить MetaMask, Trust Wallet или другой EVM-кошелек через браузерный провайдер. Адрес кошелька сохранится в заказе.</p>
                    <input type="hidden" name="wallet_provider" id="walletProvider" value="">
                    <input type="hidden" name="wallet_address" id="walletAddress" value="">
                    <button type="button" id="connectWalletBtn">Подключить кошелек</button>
                    <span id="walletStatus">Кошелек не подключен</span>
                </div>
                <?php endif; ?>
            </section>
        </main>

        <aside>
            <h2>К оплате</h2>
            <strong><?= number_format($total, 2, '.', ' ') ?> <?= htmlspecialchars($currency) ?></strong>
            <button type="submit" <?= empty($payments) ? 'disabled' : '' ?>>Подтвердить заказ</button>
            <p>Заказ попадет в журнал Marketplace, а событие оплаты будет сохранено в логах заказа.</p>
        </aside>
    </form>
</section>

<style>
.market-checkout { display:grid; gap:16px; color:#182936; }
.market-alert,.market-checkout header,.market-checkout main section,.market-checkout aside { border:1px solid #d9e4ea; border-radius:8px; background:#fff; box-shadow:0 10px 26px rgba(24,44,58,.07); }
.market-alert { padding:10px 12px; color:#173e57; }
.market-alert--error { border-color:#f3b5b5; background:#fff4f4; color:#9b1c1c; }
.market-alert--success { border-color:#b7dfc2; background:#f2fbf4; color:#166534; }
.market-checkout header { display:flex; justify-content:space-between; gap:16px; align-items:flex-end; padding:22px; border-color:#ffd1a7; background:linear-gradient(135deg,#fff7e8,#ffe1b7 48%,#ffc2d1); }
.market-checkout h1,.market-checkout h2,.market-checkout p { margin:0; }
.market-checkout header p { margin-top:6px; color:#70422b; max-width:720px; }
.market-checkout header a { border-radius:6px; background:#fff; border:1px solid #ffc16f; color:#301b10; padding:9px 13px; text-decoration:none; font-weight:800; }
.market-checkout-grid { display:grid; grid-template-columns:minmax(0,1fr) 280px; gap:16px; align-items:start; margin:0; }
.market-checkout main { display:grid; gap:12px; }
.market-checkout main section,.market-checkout aside { padding:14px; display:grid; gap:12px; }
.market-checkout-row { display:flex; justify-content:space-between; gap:12px; border-top:1px solid #edf2f4; padding-top:10px; }
.market-checkout-row:first-of-type { border-top:0; padding-top:0; }
.market-checkout-row b,.market-checkout aside strong { color:#0f5f6b; }
.market-currency-switch,.market-pay-options { display:grid; gap:8px; }
.market-currency-switch label,
.market-pay-options label { display:flex; align-items:center; gap:9px; border:1px solid #edf2f4; border-radius:7px; padding:10px; cursor:pointer; }
.market-muted,.market-no-payments { color:#667982; font-size:.86rem; line-height:1.45; }
.market-no-payments { border:1px dashed #d6e0e6; border-radius:7px; padding:10px; background:#f8fbfc; }

.market-checkout aside strong { font-size:1.35rem; }
.market-checkout aside button,.market-wallet-box button { border:0; border-radius:6px; background:#f97316; color:#fff; min-height:42px; padding:0 14px; font-weight:800; cursor:pointer; }
.market-checkout aside button:disabled { opacity:.55; cursor:not-allowed; }
.market-wallet-box { border:1px dashed #d6e0e6; border-radius:8px; padding:12px; display:grid; gap:8px; background:#f8fbfc; }
.market-wallet-box h3,.market-wallet-box p { margin:0; }
.market-wallet-box span { color:#31505f; font-size:.88rem; overflow-wrap:anywhere; }
.market-checkout aside p { color:#667982; font-size:.84rem; line-height:1.45; }
@media (max-width: 860px) {
    .market-checkout-grid,.market-checkout header { grid-template-columns:1fr; display:grid; }
}
</style>

<script>
(() => {
    const form = document.querySelector('.market-checkout-grid');
    const currencyInputs = document.querySelectorAll('[data-currency-switch]');
    currencyInputs.forEach((input) => {
        input.addEventListener('change', () => {
            const url = new URL(window.location.href);
            url.searchParams.set('currency', input.value);
            window.location.href = url.toString();
        });
    });

    const walletBox = document.getElementById('marketWalletBox');
    const walletAddress = document.getElementById('walletAddress');
    const walletProvider = document.getElementById('walletProvider');
    const walletStatus = document.getElementById('walletStatus');
    const connectWalletBtn = document.getElementById('connectWalletBtn');
    const paymentInputs = document.querySelectorAll('input[name="payment_method"]');

    const updateWalletBox = () => {
        if (!walletBox) return;
        const selected = document.querySelector('input[name="payment_method"]:checked');
        walletBox.hidden = !selected || selected.dataset.cryptoPayment !== '1';
    };

    paymentInputs.forEach((input) => input.addEventListener('change', updateWalletBox));
    updateWalletBox();

    if (connectWalletBtn) {
        connectWalletBtn.addEventListener('click', async () => {
            const ethereum = window.ethereum;
            if (!ethereum || !ethereum.request) {
                walletStatus.textContent = 'EVM-кошелек не найден. Откройте страницу в MetaMask/Trust Wallet или установите расширение.';
                return;
            }
            try {
                const accounts = await ethereum.request({ method: 'eth_requestAccounts' });
                const address = accounts && accounts[0] ? String(accounts[0]) : '';
                if (!address) {
                    walletStatus.textContent = 'Кошелек не вернул адрес.';
                    return;
                }
                walletAddress.value = address;
                walletProvider.value = ethereum.isTrust ? 'Trust Wallet' : (ethereum.isMetaMask ? 'MetaMask' : 'EVM wallet');
                walletStatus.textContent = walletProvider.value + ': ' + address;
            } catch (error) {
                walletStatus.textContent = 'Подключение отменено или отклонено кошельком.';
            }
        });
    }
})();
</script>
<?php
$__mp_module_skin = __DIR__ . '/../_module_skin.php';
if (!is_file($__mp_module_skin)) {
    $__mp_module_skin = dirname(__DIR__, 2) . '/_module_skin.php';
}
if (is_file($__mp_module_skin)) {
    require $__mp_module_skin;
}
unset($__mp_module_skin);
?>
