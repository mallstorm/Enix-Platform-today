<?php
/** Knowledge base — article page: docs tree, breadcrumbs, readable article body, prev/next, feedback. */
$verticalSlug = 'knowledge_base';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$a = $vfRecord;
$articles = array_values((array)($vfEntities['articles'] ?? []));
usort($articles, static fn($x, $y) => (int)($x['position'] ?? 0) <=> (int)($y['position'] ?? 0));
$categories = [];
foreach ($vfLookup('kb_categories', [], 'position ASC', 50) as $r) { $categories[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$versions = [];
foreach ($vfLookup('kb_product_versions', [], 'released_at DESC', 20) as $r) { $versions[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$grouped = [];
foreach ($articles as $x) { $grouped[(int)($x['category_id'] ?? 0)][] = $x; }
$pos = 0;
foreach ($articles as $i => $x) { if ((int)($x['id'] ?? 0) === $vfId) { $pos = $i; } }
$prev = $articles[$pos - 1] ?? null; $next = $articles[$pos + 1] ?? null;
// Lightweight text formatting: blank-line paragraphs, "# " / "## " headings, "- " lists. Everything is escaped.
$renderDoc = static function (string $text) use ($vfH): string {
    $out = ''; $toc = [];
    foreach (preg_split("/\R{2,}/u", trim($text)) ?: [] as $block) {
        $block = trim($block);
        if ($block === '') { continue; }
        if (preg_match('/^#{1,3}\s+(.+)$/u', $block, $m)) { $out .= '<h2>' . $vfH($m[1]) . '</h2>'; continue; }
        $lines = preg_split('/\R/u', $block) ?: [];
        if ($lines && count(array_filter($lines, static fn($l) => preg_match('/^\s*[-*]\s+/u', $l))) === count($lines)) {
            $out .= '<ul>' . implode('', array_map(static fn($l) => '<li>' . $vfH(preg_replace('/^\s*[-*]\s+/u', '', $l)) . '</li>', $lines)) . '</ul>';
            continue;
        }
        $out .= '<p>' . nl2br($vfH($block)) . '</p>';
    }
    return $out;
};
?>
<div class="kb-shell">
    <aside class="kb-tree" aria-label="Разделы документации">
        <?php foreach ($grouped as $cid => $rows): ?>
            <details open>
                <summary><?=$vfH($categories[$cid] ?? 'Без раздела')?></summary>
                <ul><?php foreach ($rows as $x): ?><li><a href="<?=$vfH($vfPublicPath . '/' . ($x['slug'] ?? ''))?>"<?= (int)($x['id'] ?? 0) === $vfId ? ' aria-current="page"' : '' ?>><?=$vfH($x['title'] ?? '')?></a></li><?php endforeach; ?></ul>
            </details>
        <?php endforeach; ?>
    </aside>
    <div class="kb-content kb-doc">
        <?php if ($vfNotFound): ?>
            <h1>Статья не найдена</h1><p class="kb-lead">Возможно, она переехала. <a href="<?=$vfH($vfPublicPath)?>">Все статьи →</a></p>
        <?php else: ?>
            <p class="kb-crumbs"><a href="<?=$vfH($vfBase)?>/">Документация</a> <span>/</span> <?=$vfH($categories[(int)($a['category_id'] ?? 0)] ?? 'Статья')?></p>
            <h1><?=$vfH($a['title'] ?? '')?></h1>
            <p class="kb-meta"><?php if (!empty($versions[(int)($a['version_id'] ?? 0)])): ?><span class="kb-badge"><?=$vfH($versions[(int)$a['version_id']])?></span><?php endif; ?> Обновлено <?=$vfH(date('d.m.Y', strtotime((string)($a['updated_at'] ?? 'now')) ?: time()))?></p>
            <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
            <?php if (!empty($a['summary'])): ?><p class="kb-lead"><?=$vfH($a['summary'])?></p><?php endif; ?>
            <div class="kb-body"><?=$renderDoc((string)($a['content'] ?? ''))?></div>
            <nav class="kb-pager" aria-label="Соседние статьи">
                <?php if ($prev): ?><a href="<?=$vfH($vfPublicPath . '/' . ($prev['slug'] ?? ''))?>"><small>← Предыдущая</small><?=$vfH($prev['title'] ?? '')?></a><?php else: ?><span></span><?php endif; ?>
                <?php if ($next): ?><a class="is-next" href="<?=$vfH($vfPublicPath . '/' . ($next['slug'] ?? ''))?>"><small>Следующая →</small><?=$vfH($next['title'] ?? '')?></a><?php endif; ?>
            </nav>
            <div class="vf-forms kb-forms"><?php require dirname(__DIR__, 2) . '/_structured_vertical/forms.php'; ?></div>
        <?php endif; ?>
    </div>
    <nav class="kb-toc" aria-label="Справка">
        <p>Статья</p>
        <a href="#">Наверх</a>
        <a href="<?=$vfH($vfPublicPath)?>">Все статьи</a>
        <p class="kb-toc__stat"><?=count($articles)?> статей в базе</p>
    </nav>
</div>
