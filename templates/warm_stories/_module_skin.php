<?php
/**
 * Enix Platform Warm Stories 2.3.35 — общая визуальная оболочка модулей.
 * Подключается в конце шаблонов forum/marketplace, чтобы перекрывать их старые inline-стили без изменения логики.
 */
if (defined('ENIX_WARM_STORIES_MODULE_SKIN_PRINTED')) {
    return;
}
define('ENIX_WARM_STORIES_MODULE_SKIN_PRINTED', true);
?>
<style id="warm-stories-module-skin-2346">
body.theme-warm_stories :where(.forum-index,.forum-module-shell,.forum-page,.forum-profile,.marketplace-app,.market-view,.market-cart,.market-checkout,.market-account,.market-seller,.market-seller-center,.market-seller-storefront) {
    --mpm-bg: rgba(255,255,255,.94);
    --mpm-soft: #fffaf2;
    --mpm-soft-blue: #f1e7d8;
    --mpm-border: rgba(116,91,65,.18);
    --mpm-border-strong: rgba(116,91,65,.26);
    --mpm-text: #2f2923;
    --mpm-title: #241f1a;
    --mpm-muted: #7b7165;
    --mpm-blue: #b85c37;
    --mpm-blue-dark: #8f4329;
    --mpm-shadow: 0 16px 38px rgba(80,57,35,.09);
    color: var(--mpm-text) !important;
}

/* Общие панели модулей */
body.theme-warm_stories :where(
    .forum-index__titlebar,.forum-index-stats,.forum-index-category,.forum-index-empty,.forum-topic-mini,
    .forum-module-main,.forum-page,.forum-section-head,.forum-topic-card,.forum-post-card,.forum-poll,
    .forum-search-head,.forum-search-form,.forum-search-summary,.forum-search-result,.forum-profile-head,
    .forum-profile-panel,.forum-compose-panel,.forum-compose-card,.forum-compose-aside-card,.forum-alert,
    .marketplace-head,.marketplace-toolbar,.marketplace-section,.market-product,.marketplace-side section,
    .market-view__media,.market-view__info,.market-view__content,.market-view__side section,.market-buy,
    .market-gallery,.market-specs,.market-description,.market-download,.market-review-form,.market-related,
    .market-account-head,.market-account-grid section,.market-order-card,.market-fav-card,.market-account-licenses,
    .market-cart-head,.market-cart-list,.market-cart-summary,.market-checkout-grid > section,.market-wallet-box,
    .market-seller header,.market-seller-grid section,.market-empty,.market-seller-list article,
    .seller-hero,.seller-tabs,.seller-kpis article,.seller-card,.seller-form-card,.seller-subcard,.seller-pro-panel,
    .market-seller-storefront .storefront-hero,.storefront-note,.storefront-empty,.storefront-product,.storefront-toolbar
) {
    border: 1px solid var(--mpm-border) !important;
    border-radius: 20px !important;
    background: var(--mpm-bg) !important;
    box-shadow: var(--mpm-shadow) !important;
    color: var(--mpm-text) !important;
}
body.theme-warm_stories :where(.forum-index h1,.forum-page h1,.forum-page h2,.forum-profile h1,.forum-profile h2,.marketplace-app h1,.marketplace-app h2,.market-view h1,.market-view h2,.market-cart h1,.market-checkout h1,.market-account h1,.market-account h2,.market-seller h1,.market-seller h2,.market-seller-center h1,.market-seller-center h2,.market-seller-storefront h1,.market-seller-storefront h2) {
    color: var(--mpm-title) !important;
    letter-spacing: -.035em !important;
}
body.theme-warm_stories :where(.forum-index p,.forum-muted,.forum-index-muted,.forum-search-result__meta,.forum-profile-rank,.marketplace-app p,.market-muted,.market-product__meta,.market-product__stats,.market-side-item span,.market-account-stats span,.market-card-row span,.market-seller p,.market-seller-list span,.seller-card p,.seller-empty p,.seller-hint,.storefront-product-body span,.storefront-product-body p,.storefront-profile p,.storefront-note p) {
    color: var(--mpm-muted) !important;
}

/* Верхние hero-панели модулей */
body.theme-warm_stories :where(.forum-index__titlebar,.forum-section-head,.forum-search-head,.forum-profile-head,.forum-compose-head,.marketplace-head,.market-account-head,.market-cart-head,.seller-hero,.storefront-profile) {
    padding: clamp(20px, 3vw, 34px) !important;
    border-radius: 24px !important;
    background:
        radial-gradient(circle at 86% 22%, rgba(37,99,235,.12), transparent 30%),
        linear-gradient(135deg, rgba(255,255,255,.98), rgba(255,255,255,.90)) !important;
}
body.theme-warm_stories :where(.marketplace-head__stats span,.forum-index-stats div,.market-account-stats div,.seller-kpis article,.seller-mini-grid div,.seller-finance-grid div,.storefront-meta a,.storefront-meta span,.seller-eyebrow,.storefront-eyebrow,.forum-badge,.market-view__category,.market-product__meta span) {
    border: 1px solid rgba(37,99,235,.13) !important;
    background: var(--mpm-soft-blue) !important;
    color: var(--mpm-blue-dark) !important;
    border-radius: 999px !important;
}

/* Кнопки и ссылки действий */
body.theme-warm_stories :where(.forum-primary-btn,.forum-secondary-btn,.forum-index__tools a,.forum-topic-actions a,.forum-inline-form button,.forum-search-form button,.forum-compose-actions button,.forum-compose-actions a,.marketplace-toolbar button,.market-account-head__actions a,.market-account-link,.market-buy-actions a,.market-buy-actions button,.market-login,.market-cart-summary button,.market-checkout button,.market-seller button,.market-seller header a,.seller-hero-actions a,.seller-card-head a,.seller-product-actions a,.seller-form-actions button,.seller-form-actions a,.storefront-product-foot a,.storefront-meta a,.market-product__foot a) {
    border: 1px solid rgba(37,99,235,.18) !important;
    border-radius: 13px !important;
    background: linear-gradient(135deg, #b85c37, #8f4329) !important;
    color: #fff !important;
    font-weight: 900 !important;
    text-decoration: none !important;
    box-shadow: 0 10px 22px rgba(80,57,35,.12) !important;
}
body.theme-warm_stories :where(.forum-secondary-btn,.forum-index__tools a,.seller-card-head a,.market-back,.market-account-head__actions a:nth-child(n+2),.seller-hero-actions a:nth-child(n+2),.market-favorite-form button) {
    background: #fff !important;
    color: var(--mpm-blue-dark) !important;
    box-shadow: 0 8px 18px rgba(30,75,135,.06) !important;
}
body.theme-warm_stories :where(.forum-primary-btn:hover,.forum-secondary-btn:hover,.marketplace-toolbar button:hover,.market-buy-actions a:hover,.market-product__foot a:hover,.seller-hero-actions a:hover,.storefront-product-foot a:hover) {
    transform: translateY(-1px);
}

/* Формы */
body.theme-warm_stories :where(.forum-input,.forum-textarea,.forum-rich-textarea,.forum-search-form input,.forum-search-form select,.marketplace-toolbar input,.marketplace-toolbar select,.market-checkout input,.market-checkout select,.market-checkout textarea,.market-cart input,.market-seller input,.market-seller select,.market-seller textarea,.seller-product-form input,.seller-product-form select,.seller-product-form textarea,.seller-pro-panel input,.seller-pro-panel select,.seller-pro-panel textarea,.storefront-toolbar select) {
    border: 1px solid rgba(37,99,235,.15) !important;
    border-radius: 14px !important;
    background: #fff !important;
    color: var(--mpm-text) !important;
    box-shadow: 0 8px 18px rgba(30,75,135,.04) !important;
}
body.theme-warm_stories :where(input:focus,select:focus,textarea:focus,.forum-rich-textarea:focus) {
    outline: none !important;
    border-color: rgba(37,99,235,.42) !important;
    box-shadow: 0 0 0 4px rgba(37,99,235,.10) !important;
}

/* Forum */
body.theme-warm_stories .forum-index__shell,
body.theme-warm_stories .forum-module-shell { gap: 20px !important; }
body.theme-warm_stories .forum-index-stats { padding: 14px !important; grid-template-columns: repeat(4, minmax(0,1fr)) !important; }
body.theme-warm_stories .forum-index-stats div { min-height: 82px !important; border-radius: 18px !important; background: linear-gradient(135deg,#fff,#f3f8ff) !important; }
body.theme-warm_stories .forum-index-row,
body.theme-warm_stories .forum-topic-card,
body.theme-warm_stories .forum-search-result,
body.theme-warm_stories .forum-post-card {
    border-color: rgba(37,99,235,.10) !important;
    background: linear-gradient(135deg,#fff,#fffaf2) !important;
}
body.theme-warm_stories .forum-index-row__icon,
body.theme-warm_stories .forum-topic-card__flags,
body.theme-warm_stories .forum-profile-avatar,
body.theme-warm_stories .forum-topic-mini__dot {
    background: linear-gradient(135deg,#f1e7d8,#cfe2f8) !important;
    color: var(--mpm-blue-dark) !important;
}
body.theme-warm_stories .forum-editor-shell,
body.theme-warm_stories .forum-editor-bar,
body.theme-warm_stories .forum-editor-panel,
body.theme-warm_stories .forum-editor-footer {
    border-color: rgba(37,99,235,.12) !important;
    background: #fff !important;
}
body.theme-warm_stories .forum-editor-tab.is-active,
body.theme-warm_stories .forum-pagination .active,
body.theme-warm_stories .forum-pagination a:hover {
    background: var(--mpm-blue) !important;
    color: #fff !important;
    border-color: var(--mpm-blue) !important;
}
body.theme-warm_stories .forum-post-card__author { background: #fffaf2 !important; border-color: rgba(37,99,235,.10) !important; }
body.theme-warm_stories .forum-code,
body.theme-warm_stories .forum-quote { background: #eef6ff !important; border-color: rgba(37,99,235,.14) !important; color: #1f3658 !important; }

/* Marketplace */
body.theme-warm_stories .marketplace-shell,
body.theme-warm_stories .market-view__shell,
body.theme-warm_stories .market-cart-grid,
body.theme-warm_stories .market-checkout-grid,
body.theme-warm_stories .market-account-grid,
body.theme-warm_stories .seller-dashboard-grid,
body.theme-warm_stories .seller-files-grid,
body.theme-warm_stories .seller-detail-grid {
    gap: 20px !important;
}
body.theme-warm_stories .market-category-strip,
body.theme-warm_stories .seller-tabs {
    padding: 10px !important;
    border: 1px solid var(--mpm-border) !important;
    border-radius: 999px !important;
    background: rgba(255,255,255,.86) !important;
    box-shadow: 0 12px 28px rgba(30,75,135,.06) !important;
}
body.theme-warm_stories .market-category-strip a,
body.theme-warm_stories .seller-tabs a {
    border-radius: 999px !important;
    color: var(--mpm-blue-dark) !important;
    background: transparent !important;
    border: 1px solid transparent !important;
}
body.theme-warm_stories .market-category-strip a.is-active,
body.theme-warm_stories .market-category-strip a:hover,
body.theme-warm_stories .seller-tabs a.is-active,
body.theme-warm_stories .seller-tabs a:hover {
    background: var(--mpm-blue) !important;
    color: #fff !important;
    border-color: var(--mpm-blue) !important;
}
body.theme-warm_stories .marketplace-grid,
body.theme-warm_stories .storefront-grid { gap: 18px !important; }
body.theme-warm_stories .market-product__media,
body.theme-warm_stories .market-view__media,
body.theme-warm_stories .storefront-product-cover,
body.theme-warm_stories .seller-product-cover,
body.theme-warm_stories .market-fav-card img,
body.theme-warm_stories .market-product__media span {
    background: linear-gradient(135deg,#edf6ff,#cfe2f8) !important;
    color: var(--mpm-blue-dark) !important;
    border-radius: 16px !important;
}
body.theme-warm_stories .market-product h3 a,
body.theme-warm_stories .market-side-item strong,
body.theme-warm_stories .market-view__info h1,
body.theme-warm_stories .seller-product-main strong,
body.theme-warm_stories .storefront-product-body strong { color: var(--mpm-title) !important; }
body.theme-warm_stories .market-product__foot,
body.theme-warm_stories .market-cart-summary,
body.theme-warm_stories .market-buy,
body.theme-warm_stories .seller-finance-panel {
    background: #fffaf2 !important;
    border-color: rgba(37,99,235,.10) !important;
}
body.theme-warm_stories .market-product__foot strong,
body.theme-warm_stories .market-buy strong,
body.theme-warm_stories .market-cart-summary strong,
body.theme-warm_stories .storefront-product-foot b {
    color: var(--mpm-blue-dark) !important;
}

/* Seller Center Pro */
body.theme-warm_stories .market-seller-center { display: grid !important; gap: 18px !important; }
body.theme-warm_stories .seller-kpis { grid-template-columns: repeat(6, minmax(0,1fr)) !important; gap: 12px !important; }
body.theme-warm_stories .seller-kpis article {
    min-height: 92px !important;
    padding: 16px !important;
    border-radius: 18px !important;
    background: linear-gradient(135deg,#fff,#f3f8ff) !important;
}
body.theme-warm_stories .seller-status,
body.theme-warm_stories .seller-check,
body.theme-warm_stories .market-card-row em {
    border-radius: 999px !important;
    padding: 6px 10px !important;
    background: var(--mpm-soft-blue) !important;
    color: var(--mpm-blue-dark) !important;
    font-weight: 900 !important;
}
body.theme-warm_stories .seller-products-list article,
body.theme-warm_stories .seller-order-list article,
body.theme-warm_stories .seller-review-list article,
body.theme-warm_stories .seller-coupon-list article,
body.theme-warm_stories .seller-bundle-list article,
body.theme-warm_stories .seller-file-list article,
body.theme-warm_stories .seller-version-list article,
body.theme-warm_stories .seller-image-grid article,
body.theme-warm_stories .seller-payout-list article {
    border: 1px solid rgba(37,99,235,.10) !important;
    border-radius: 16px !important;
    background: linear-gradient(135deg,#fff,#fffaf2) !important;
    box-shadow: 0 8px 20px rgba(30,75,135,.05) !important;
}
body.theme-warm_stories .seller-warning,
body.theme-warm_stories .seller-alert--info { background:#eef6ff !important; color:#174f9b !important; border-color:rgba(37,99,235,.18) !important; }
body.theme-warm_stories .seller-alert--success,.market-alert--success { background:#f0fbf5 !important; color:#166534 !important; border-color:#bbf7d0 !important; }
body.theme-warm_stories .seller-alert--error,.market-alert--error,.forum-alert--error { background:#fff4f4 !important; color:#9b1c1c !important; border-color:#fecaca !important; }

/* Витрина продавца */
body.theme-warm_stories .storefront-banner { border-radius: 22px 22px 0 0 !important; }
body.theme-warm_stories .storefront-avatar { background: linear-gradient(135deg,#f1e7d8,#cfe2f8) !important; color: var(--mpm-blue-dark) !important; }

@media (max-width: 1100px) {
    body.theme-warm_stories .seller-kpis { grid-template-columns: repeat(3, minmax(0,1fr)) !important; }
    body.theme-warm_stories .marketplace-shell,
    body.theme-warm_stories .market-view__shell,
    body.theme-warm_stories .market-cart-grid,
    body.theme-warm_stories .market-checkout-grid,
    body.theme-warm_stories .market-account-grid,
    body.theme-warm_stories .seller-dashboard-grid,
    body.theme-warm_stories .seller-files-grid,
    body.theme-warm_stories .seller-detail-grid { grid-template-columns: 1fr !important; }
}
@media (max-width: 760px) {
    body.theme-warm_stories .forum-index-stats,
    body.theme-warm_stories .seller-kpis,
    body.theme-warm_stories .marketplace-grid,
    body.theme-warm_stories .storefront-grid { grid-template-columns: 1fr !important; }
    body.theme-warm_stories .seller-tabs,
    body.theme-warm_stories .market-category-strip { border-radius: 18px !important; overflow-x: auto !important; }
    body.theme-warm_stories .forum-index-row,
    body.theme-warm_stories .forum-topic-card,
    body.theme-warm_stories .market-seller-grid,
    body.theme-warm_stories .storefront-profile { grid-template-columns: 1fr !important; display: grid !important; }
}

/* Enix Platform 2.3.36: точечная доводка форума Warm Stories */
body.theme-warm_stories .forum-page { display: grid !important; gap: 18px !important; }
body.theme-warm_stories .forum-section-head {
    justify-content: flex-start !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 14px !important;
    padding: clamp(20px, 2.6vw, 32px) !important;
}
body.theme-warm_stories .forum-section-head > div:first-child {
    flex: 1 1 360px !important;
    min-width: 240px !important;
    margin-right: auto !important;
}
body.theme-warm_stories .forum-section-head > a,
body.theme-warm_stories .forum-section-head .forum-inline-form { flex: 0 0 auto !important; }
body.theme-warm_stories .forum-empty {
    display: block !important;
    padding: clamp(22px, 2.5vw, 34px) !important;
    border: 1px solid var(--mpm-border) !important;
    border-radius: 18px !important;
    background: linear-gradient(135deg,#fff,#fffaf2) !important;
    box-shadow: var(--mpm-shadow) !important;
    margin: 0 !important;
    min-height: 92px !important;
}
body.theme-warm_stories .forum-empty h2 { margin: 0 0 8px !important; color: var(--mpm-title) !important; }
body.theme-warm_stories .forum-empty p { margin: 0 !important; color: var(--mpm-muted) !important; line-height: 1.55 !important; }
body.theme-warm_stories .forum-compose-page { gap: 18px !important; }
body.theme-warm_stories .forum-compose-head {
    align-items: center !important;
    gap: 18px !important;
    padding: clamp(22px, 2.8vw, 34px) !important;
}
body.theme-warm_stories .forum-compose-head > div:first-child { flex: 1 1 auto !important; min-width: 240px !important; }
body.theme-warm_stories .forum-compose-panel { border-radius: 20px !important; overflow: hidden !important; }
body.theme-warm_stories .forum-compose-panel__head {
    min-height: auto !important;
    padding: 18px 22px !important;
    background: linear-gradient(90deg, #1f6fd4, #2458bd) !important;
    color: #fff !important;
}
body.theme-warm_stories .forum-compose-panel__head h2,
body.theme-warm_stories .forum-compose-panel__head p {
    color: #fff !important;
}
body.theme-warm_stories .forum-compose-panel__head p { color: rgba(255,255,255,.84) !important; }
body.theme-warm_stories .forum-compose-card { padding: clamp(18px, 2.2vw, 26px) !important; gap: 20px !important; }
body.theme-warm_stories .forum-compose-grid { grid-template-columns: minmax(0, 1fr) minmax(240px, 300px) !important; gap: 22px !important; }
body.theme-warm_stories .forum-editor-shell { border-radius: 16px !important; overflow: hidden !important; }
body.theme-warm_stories .forum-editor-bar { align-items: center !important; flex-wrap: wrap !important; gap: 12px !important; padding: 12px !important; }
body.theme-warm_stories .forum-editor-tools { justify-content: flex-end !important; margin-left: auto !important; }
body.theme-warm_stories .forum-rich-textarea,
body.theme-warm_stories .forum-editor-preview { min-height: 320px !important; }
@media (max-width: 980px) {
    body.theme-warm_stories .forum-compose-grid { grid-template-columns: 1fr !important; }
    body.theme-warm_stories .forum-compose-head,
    body.theme-warm_stories .forum-section-head { align-items: stretch !important; flex-direction: column !important; }
    body.theme-warm_stories .forum-compose-head .forum-secondary-btn,
    body.theme-warm_stories .forum-section-head > a,
    body.theme-warm_stories .forum-section-head .forum-inline-form,
    body.theme-warm_stories .forum-inline-form .forum-secondary-btn,
    body.theme-warm_stories .forum-subscribe-mode { width: 100% !important; max-width: none !important; }
    body.theme-warm_stories .forum-editor-tools { justify-content: flex-start !important; margin-left: 0 !important; }
}



/* Enix Platform 2.3.37 — Warm Stories forum compose layout polish */
body.theme-warm_stories .forum-module-shell {
    align-items: start !important;
}
body.theme-warm_stories .forum-compose-page {
    gap: 20px !important;
}
body.theme-warm_stories .forum-compose-head {
    margin: 0 !important;
    border-radius: 24px !important;
    overflow: hidden !important;
}
body.theme-warm_stories .forum-compose-panel {
    border-radius: 24px !important;
    overflow: hidden !important;
    background: #fff !important;
}
body.theme-warm_stories .forum-compose-panel__head {
    padding: 18px 24px !important;
    background: linear-gradient(135deg, #1f6fd4 0%, #2458bd 100%) !important;
    border: 0 !important;
}
body.theme-warm_stories .forum-compose-panel__head h2 {
    margin: 0 !important;
    font-size: 1.05rem !important;
    line-height: 1.2 !important;
    color: #ffffff !important;
}
body.theme-warm_stories .forum-compose-panel__head p {
    margin-top: 7px !important;
    color: rgba(255,255,255,.86) !important;
    line-height: 1.45 !important;
}
body.theme-warm_stories .forum-compose-card {
    padding: clamp(22px, 2.4vw, 30px) !important;
    gap: 22px !important;
    background: linear-gradient(135deg, #ffffff 0%, #fbfdff 100%) !important;
    border: 0 !important;
    box-shadow: none !important;
}
body.theme-warm_stories .forum-compose-grid {
    grid-template-columns: minmax(0, 1fr) minmax(250px, 300px) !important;
    gap: 24px !important;
    align-items: start !important;
}
body.theme-warm_stories .forum-compose-main,
body.theme-warm_stories .forum-compose-aside {
    min-width: 0 !important;
}
body.theme-warm_stories .forum-compose-row {
    gap: 9px !important;
}
body.theme-warm_stories .forum-compose-row label,
body.theme-warm_stories .forum-editor-label {
    color: #08325f !important;
    font-weight: 850 !important;
}
body.theme-warm_stories .forum-input,
body.theme-warm_stories .forum-textarea,
body.theme-warm_stories .forum-rich-textarea {
    border-color: rgba(37,99,235,.16) !important;
    border-radius: 16px !important;
}
body.theme-warm_stories .forum-compose-row--title .forum-input,
body.theme-warm_stories .forum-input[type="text"] {
    min-height: 52px !important;
    padding-left: 14px !important;
    padding-right: 14px !important;
}
body.theme-warm_stories .forum-editor-shell {
    width: 100% !important;
    max-width: 100% !important;
    border-radius: 18px !important;
    overflow: hidden !important;
    border-color: rgba(37,99,235,.16) !important;
    box-shadow: 0 12px 28px rgba(30,75,135,.06) !important;
}
body.theme-warm_stories .forum-editor-bar {
    padding: 12px 13px !important;
    gap: 12px !important;
    background: #fffaf2 !important;
    border-bottom: 1px solid rgba(37,99,235,.12) !important;
}
body.theme-warm_stories .forum-editor-tabs,
body.theme-warm_stories .forum-editor-tools {
    gap: 7px !important;
}
body.theme-warm_stories .forum-editor-tools {
    margin-left: auto !important;
    justify-content: flex-end !important;
}
body.theme-warm_stories .forum-editor-tab,
body.theme-warm_stories .forum-editor-tools button {
    min-height: 34px !important;
    border-radius: 10px !important;
    padding: 0 11px !important;
    font-weight: 750 !important;
}
body.theme-warm_stories .forum-rich-textarea,
body.theme-warm_stories .forum-editor-preview {
    min-height: 245px !important;
    padding: 16px !important;
    line-height: 1.62 !important;
    box-shadow: none !important;
}
body.theme-warm_stories .forum-editor-footer {
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    gap: 14px !important;
    padding: 12px 16px !important;
    background: #fffaf2 !important;
    border-top: 1px solid rgba(37,99,235,.12) !important;
    color: #7b7165 !important;
}
body.theme-warm_stories .forum-editor-footer span {
    min-width: 0 !important;
    line-height: 1.45 !important;
}
body.theme-warm_stories .forum-editor-counter {
    flex: 0 0 auto !important;
    white-space: nowrap !important;
    color: #08325f !important;
}
body.theme-warm_stories .forum-compose-extra,
body.theme-warm_stories .forum-compose-aside-card {
    border-radius: 18px !important;
    overflow: hidden !important;
    background: #fbfdff !important;
}
body.theme-warm_stories .forum-compose-aside-card__head,
body.theme-warm_stories .forum-compose-extra summary {
    padding: 14px 16px !important;
    background: #f4f9ff !important;
    color: #08325f !important;
    border-bottom-color: rgba(37,99,235,.12) !important;
}
body.theme-warm_stories .forum-compose-extra__body,
body.theme-warm_stories .forum-compose-aside-card__body {
    padding: 16px !important;
}
body.theme-warm_stories .forum-upload-row input[type="file"] {
    width: 100% !important;
    max-width: 100% !important;
    min-width: 0 !important;
    box-sizing: border-box !important;
    padding: 10px !important;
    overflow: hidden !important;
    font-size: .84rem !important;
}
body.theme-warm_stories .forum-compose-actions,
body.theme-warm_stories .forum-compose-actions--sticky {
    position: static !important;
    z-index: auto !important;
    display: flex !important;
    flex-wrap: wrap !important;
    gap: 10px !important;
    padding: 18px 0 0 !important;
    margin-top: 0 !important;
    border-top: 1px solid rgba(37,99,235,.12) !important;
    background: transparent !important;
    box-shadow: none !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
}
body.theme-warm_stories .forum-compose-actions .forum-primary-btn,
body.theme-warm_stories .forum-compose-actions .forum-secondary-btn {
    min-height: 42px !important;
    border-radius: 13px !important;
    padding: 0 17px !important;
}
@media (max-width: 980px) {
    body.theme-warm_stories .forum-compose-grid {
        grid-template-columns: 1fr !important;
    }
    body.theme-warm_stories .forum-editor-tools {
        justify-content: flex-start !important;
        margin-left: 0 !important;
    }
    body.theme-warm_stories .forum-compose-head .forum-secondary-btn {
        width: auto !important;
        align-self: flex-start !important;
    }
}
@media (max-width: 640px) {
    body.theme-warm_stories .forum-compose-card {
        padding: 18px !important;
    }
    body.theme-warm_stories .forum-rich-textarea,
    body.theme-warm_stories .forum-editor-preview {
        min-height: 220px !important;
    }
    body.theme-warm_stories .forum-editor-footer {
        align-items: flex-start !important;
        flex-direction: column !important;
    }
}
</style>
