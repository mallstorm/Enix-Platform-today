<?php
/**
 * Legacy compatibility page for old bookmarks.
 */
?>
<div class="alert alert-info">
    Старый раздел «Сторонние модули» расформирован. Штатные функции CMS, внешние сервисы и реальные расширения теперь разделены, чтобы административное меню не вводило в заблуждение.
</div>
<div class="legacy-modules-grid">
    <section class="legacy-modules-card">
        <h3>Компоненты</h3>
        <p>Форум, Marketplace, галерея, баннеры, личные сообщения, медиаплееры и единый Email-центр с рассылками.</p>
        <a class="btn btn-primary" href="?page=components">Перейти</a>
    </section>
    <section class="legacy-modules-card">
        <h3>Интеграции</h3>
        <p>CDN Security Center, облачные резервные копии, OAuth, социальный вход и RSS-источники.</p>
        <a class="btn btn-primary" href="?page=integrations">Перейти</a>
    </section>
    <section class="legacy-modules-card">
        <h3>Настройки скрипта</h3>
        <p>Кеш, SEO, robots.txt, sitemap.xml, nofollow, SQLite failover и системные параметры.</p>
        <a class="btn btn-primary" href="?page=settings">Перейти</a>
    </section>
    <section class="legacy-modules-card">
        <h3>Центр расширений</h3>
        <p>Безопасная установка внешних ZIP-пакетов: manifest, staging, права, включение, hooks и логи. Встроенные возможности CMS остаются в ядре.</p>
        <a class="btn btn-primary" href="?page=extensions">Перейти</a>
    </section>
</div>
<style>
.legacy-modules-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}.legacy-modules-card{background:#fff;border:1px solid #e5ebf4;border-radius:12px;padding:15px;display:flex;flex-direction:column}.legacy-modules-card p{color:#5e6b7e;flex:1}
</style>
