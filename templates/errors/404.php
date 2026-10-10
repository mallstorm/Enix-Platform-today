<?php
/**
 * Enix CMS - 404 Error Template
 */
?>

<div class="error-page" style="text-align: center; padding: 80px 20px;">
    <div style="font-size: 8em; margin-bottom: 20px; opacity: 0.3;">404</div>
    <h1 style="font-size: 2em; margin-bottom: 15px; color: #333;">Страница не найдена</h1>
    <p style="color: #666; margin-bottom: 30px; font-size: 1.1em;">
        К сожалению, запрашиваемая страница не существует или была перемещена.
    </p>
    
    <div style="margin-bottom: 40px;">
        <a href="<?= $config['site_url'] ?? '/' ?>" 
           style="display: inline-block; padding: 15px 30px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; border-radius: 8px; text-decoration: none; font-weight: 600;">
            🏠 Вернуться на главную
        </a>
    </div>
    
    <!-- Поиск -->
    <div style="max-width: 500px; margin: 0 auto;">
        <p style="color: #999; margin-bottom: 15px;">Или попробуйте найти нужную информацию:</p>
        <form method="get" action="<?= $config['site_url'] ?? '/' ?>search" style="display: flex; gap: 10px;">
            <input type="text" name="q" placeholder="Поиск по сайту..." 
                   style="flex: 1; padding: 12px 15px; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 1em;">
            <button type="submit" style="padding: 12px 20px; background: #667eea; color: #fff; border: none; border-radius: 8px; cursor: pointer;">
                🔍
            </button>
        </form>
    </div>
    
    <!-- Популярные страницы -->
    <?php if (!empty($popularPages)): ?>
    <div style="margin-top: 50px;">
        <h3 style="color: #333; margin-bottom: 20px;">Популярные страницы</h3>
        <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 10px;">
            <?php foreach ($popularPages as $page): ?>
            <a href="<?= htmlspecialchars($page['url']) ?>" 
               style="padding: 8px 16px; background: #f8f9fa; border-radius: 20px; color: #333; text-decoration: none;">
                <?= htmlspecialchars($page['title']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<style>
.error-page {
    min-height: 60vh;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
</style>
