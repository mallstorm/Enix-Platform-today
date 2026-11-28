<?php
/** Knowledge base — documentation face: left category tree, quick-start cards, grouped articles, FAQ accordion, "on this page" rail. */
$articles = array_values((array)($vfEntities['articles'] ?? []));
usort($articles, static fn($a, $b) => (int)($a['position'] ?? 0) <=> (int)($b['position'] ?? 0));
$faq = array_values((array)($vfEntities['faq'] ?? []));
$categories = [];
foreach ($vfLookup('kb_categories', [], 'position ASC', 50) as $row) { $categories[(int)($row['id'] ?? 0)] = (string)($row['title'] ?? ''); }
$versions = $vfLookup('kb_product_versions', [], 'released_at DESC', 5);
$version = $versions[0] ?? null;
$grouped = [];
foreach ($articles as $a) { $grouped[(int)($a['category_id'] ?? 0)][] = $a; }
$anchor = static fn(int $id): string => 'kb-cat-' . $id;
$quick = array_slice($articles, 0, 3);
?>
<div class="kb-shell">
    <aside class="kb-tree" aria-label="Разделы документации">
        <?php if ($version): ?><p class="kb-version"><span>●</span> <?=$vfH($version['title'] ?? '')?></p><?php endif; ?>
        <?php foreach ($grouped as $cid => $rows): ?>
            <details open>
                <summary><?=$vfH($categories[$cid] ?? 'Без раздела')?></summary>
                <ul>
                    <?php foreach ($rows as $a): ?><li><a href="<?=$vfH($vfBase . '/kb/' . ($a['slug'] ?? ''))?>"><?=$vfH($a['title'] ?? '')?></a></li><?php endforeach; ?>
                </ul>
            </details>
        <?php endforeach; ?>
        <?php if (!$grouped): ?><p class="kb-muted">Разделы появятся после публикации статей.</p><?php endif; ?>
    </aside>

    <div class="kb-content">
        <p class="kb-crumbs">Документация <span>/</span> <?= $vfCatalog ? 'Все статьи' : 'Обзор' ?></p>
        <h1><?= $vfCatalog ? 'Все статьи' : 'Документация' ?></h1>
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <p class="kb-lead">Руководства, ответы на частые вопросы и заметки к версиям. Начните с быстрого старта или найдите нужную тему через поиск — нажмите <kbd>/</kbd>.</p>

        <?php if ($quick): ?>
        <section class="kb-quick" aria-label="Быстрый старт">
            <?php foreach ($quick as $i => $a): ?>
                <a href="<?=$vfH($vfBase . '/kb/' . ($a['slug'] ?? ''))?>">
                    <code><?=sprintf('%02d', $i + 1)?></code>
                    <strong><?=$vfH($a['title'] ?? '')?></strong>
                    <span><?=$vfH($a['summary'] ?? '')?></span>
                </a>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <?php foreach ($grouped as $cid => $rows): ?>
            <section class="kb-group" id="<?=$anchor($cid)?>">
                <h2><a href="#<?=$anchor($cid)?>" aria-hidden="true">#</a><?=$vfH($categories[$cid] ?? 'Без раздела')?></h2>
                <ul class="kb-articles">
                    <?php foreach ($rows as $a): ?>
                        <li class="kb-article" data-text="<?=$vfH(mb_strtolower(($a['title'] ?? '') . ' ' . ($a['summary'] ?? '')))?>">
                            <a href="<?=$vfH($vfBase . '/kb/' . ($a['slug'] ?? ''))?>"><?=$vfH($a['title'] ?? '')?></a>
                            <span><?=$vfH($a['summary'] ?? '')?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        <p class="kb-muted" id="kb-none" hidden>По запросу ничего не найдено.</p>

        <?php if ($faq): ?>
        <section class="kb-faq" id="kb-faq">
            <h2><a href="#kb-faq" aria-hidden="true">#</a>Частые вопросы</h2>
            <?php foreach ($faq as $item): ?>
                <details class="kb-article" data-text="<?=$vfH(mb_strtolower(($item['question'] ?? '') . ' ' . ($item['answer'] ?? '')))?>">
                    <summary><?=$vfH($item['question'] ?? '')?></summary>
                    <p><?=$vfH($item['answer'] ?? '')?></p>
                </details>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <aside class="kb-callout"><b>Совет.</b> Каждая статья помечена версией продукта. Если инструкция расходится с вашим интерфейсом, проверьте номер версии в панели управления.</aside>
    </div>

    <nav class="kb-toc" aria-label="На этой странице">
        <p>На этой странице</p>
        <?php foreach ($grouped as $cid => $rows): ?><a href="#<?=$anchor($cid)?>"><?=$vfH($categories[$cid] ?? 'Без раздела')?></a><?php endforeach; ?>
        <?php if ($faq): ?><a href="#kb-faq">Частые вопросы</a><?php endif; ?>
        <p class="kb-toc__stat"><?=count($articles)?> статей · <?=count($faq)?> ответов</p>
    </nav>
</div>
<script>
(function(){var q=document.getElementById('kb-q'),none=document.getElementById('kb-none');var items=[].slice.call(document.querySelectorAll('.kb-content .kb-article'));if(!q)return;
document.addEventListener('keydown',function(e){if(e.key==='/'&&document.activeElement!==q&&!/input|textarea|select/i.test(document.activeElement.tagName)){e.preventDefault();q.focus();}});
q.addEventListener('input',function(){var t=q.value.trim().toLowerCase(),k=0;items.forEach(function(el){var ok=!t||el.dataset.text.indexOf(t)>-1;el.hidden=!ok;if(ok)k++;if(t&&ok&&el.tagName==='DETAILS')el.open=true;});
[].forEach.call(document.querySelectorAll('.kb-group'),function(g){g.hidden=!g.querySelector('.kb-article:not([hidden])');});if(none)none.hidden=k>0;});})();
</script>
