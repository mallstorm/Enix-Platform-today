<?php
$h = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$counts = (array)($m3u_counts ?? []);
$runtime = (array)($m3u_runtime ?? []);
$section = (string)($section ?? 'overview');
$csrf = $h($_SESSION['csrf_token'] ?? '');
$playlists = (array)($m3u_playlists ?? []);
$playlistMap = (array)($m3u_playlist_map ?? []);
$channels = (array)($m3u_channels ?? []);
$filters = (array)($m3u_filters ?? []);
$editPlaylist = is_array($m3u_edit_playlist ?? null) ? $m3u_edit_playlist : [];
$editChannel = is_array($m3u_edit_channel ?? null) ? $m3u_edit_channel : [];
$intervals = (array)($runtime['interval_options'] ?? [60 => '1 час', 240 => '4 часа', 600 => '10 часов', 1440 => '24 часа']);
$tabs = ['overview' => 'Обзор', 'playlists' => 'Плейлисты', 'channels' => 'Каналы и сборка', 'checks' => 'Проверки', 'custom' => 'Подборки'];
$epgPresets = (array)($m3u_epg_presets ?? []);
$checked = static fn(array $row, string $key, bool $default = false): string => array_key_exists($key, $row) ? (!empty($row[$key]) ? ' checked' : '') : ($default ? ' checked' : '');
$selected = static fn($left, $right): string => (string)$left === (string)$right ? ' selected' : '';
$playlistTitle = static function ($id) use ($playlistMap): string { $row = $playlistMap[(int)$id] ?? []; return (string)($row['title'] ?? ('#' . (int)$id)); };
$sourceTypeLabels = ['remote' => 'URL-источник', 'manual' => 'Ручной рабочий лист', 'upload' => 'Загруженный файл'];
$isPublishedOnHome = static fn(array $row): bool => (string)($row['status'] ?? '') === 'published' && !empty($row['is_public']);
$playlistScope = (string)($filters['playlist_scope'] ?? 'active');
if (!in_array($playlistScope, ['active', 'archived', 'all'], true)) { $playlistScope = 'active'; }
$visiblePlaylists = array_values(array_filter($playlists, static function (array $row) use ($playlistScope): bool {
    $archived = (string)($row['status'] ?? '') === 'archived';
    return $playlistScope === 'all' || ($playlistScope === 'archived' ? $archived : !$archived);
}));
?>
<link rel="stylesheet" href="assets/css/m3u-portal-admin.css?v=2.1.7">
<div class="m3ua">
  <div class="m3ua-head">
    <div>
      <h1>M3U-портал</h1>
      <p>Рабочая панель разрешённых IPTV/M3U-источников: импорт, checker, ручная редактура, сборка плейлистов и прямой просмотр потока в браузере.</p>
    </div>
    <a class="m3ua-btn" href="../iptv" target="_blank" rel="noopener">Открыть портал ↗</a>
  </div>

  <?php if (!empty($message)): ?><div class="m3ua-alert success"><?= $h($message) ?></div><?php endif; ?>
  <?php if (!empty($error)): ?><div class="m3ua-alert danger"><?= $h($error) ?></div><?php endif; ?>

  <nav class="m3ua-tabs">
    <?php foreach ($tabs as $key => $label): ?><a class="<?= $section === $key ? 'active' : '' ?>" href="?page=m3u_portal&amp;section=<?= $h($key) ?>"><?= $h($label) ?></a><?php endforeach; ?>
  </nav>

  <?php if ($section === 'overview'): ?>
    <div class="m3ua-grid stats">
      <?php foreach ([['Плейлисты', $counts['playlists'] ?? 0], ['Опубликовано', $counts['published_playlists'] ?? 0], ['Каналы', $counts['channels'] ?? 0], ['Онлайн', $counts['online_channels'] ?? 0], ['Офлайн', $counts['offline_channels'] ?? 0], ['Ожидают checker', $m3u_due_count ?? 0]] as $stat): ?>
        <div class="m3ua-card"><b><?= $h($stat[1]) ?></b><span><?= $h($stat[0]) ?></span></div>
      <?php endforeach; ?>
    </div>
    <div class="m3ua-grid two">
      <section class="m3ua-panel">
        <h2>Среда выполнения</h2>
        <dl class="m3ua-dl">
          <dt>cURL</dt><dd><?= !empty($runtime['curl']) ? 'Доступен' : 'Нет, используется stream fallback' ?></dd>
          <dt>Запись checker</dt><dd><?= !empty($runtime['primary_writable']) ? 'Разрешена: основной MySQL' : 'Приостановлена: аварийный режим' ?></dd>
          <dt>Private targets</dt><dd><?= !empty($runtime['allow_private_targets']) ? 'Разрешены конфигом' : 'Заблокированы SSRF-защитой' ?></dd>
          <dt>Timeout</dt><dd><?= $h($runtime['timeout_seconds'] ?? 5) ?> сек.</dd>
          <dt>Лимит за проход</dt><dd><?= $h($runtime['max_channels_per_scan'] ?? 300) ?> каналов</dd>
        </dl>
      </section>
      <section class="m3ua-panel">
        <h2>Планировщик</h2>
        <p>Запускайте диспетчер каждые 5 минут. Он сам выберет листы, срок проверки которых наступил, и применит выбранный интервал 1 / 4 / 10 / 24 часа.</p>
        <code>*/5 * * * * php <?= $h(dirname(__DIR__, 3)) ?>/cron/m3u-maintenance.php 5</code>
        <p class="muted">Потоки не проксируются сервером CMS. Предпросмотр и публичный плеер открывают URL напрямую в браузере.</p>
      </section>
    </div>
    <section class="m3ua-panel">
      <div class="m3ua-inline"><h2>Очередь checker</h2><a href="?page=m3u_portal&amp;section=checks">Открыть журнал →</a></div>
      <?php if (!empty($m3u_due_playlists)): ?>
        <div class="m3ua-list">
          <?php foreach ((array)$m3u_due_playlists as $row): ?><div class="m3ua-list-row"><strong><?= $h($row['title'] ?? '') ?></strong><span>следующая проверка: <?= $h($row['next_check_at'] ?? 'сейчас') ?></span></div><?php endforeach; ?>
        </div>
      <?php else: ?><p class="muted">Просроченных плейлистов нет.</p><?php endif; ?>
    </section>

  <?php elseif ($section === 'playlists'): ?>
    <section class="m3ua-panel">
      <div class="m3ua-inline"><div><h2>Загрузить M3U с компьютера</h2><p class="muted">Файл разбирается в памяти и не сохраняется на диске сервера. Каналы попадут во входящий лист: их можно проверить, просмотреть, отфильтровать и собрать в новый M3U.</p></div><span class="m3ua-badge">.m3u · .m3u8 · .txt</span></div>
      <form class="m3ua-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="upload_playlist">
        <div class="m3ua-grid two compact"><label>M3U-файл<input type="file" name="playlist_file" accept=".m3u,.m3u8,.txt,text/plain,application/x-mpegURL,application/vnd.apple.mpegurl" required></label><label>Название входящего листа<input name="title" placeholder="Если пусто — из имени файла"></label></div>
        <input type="hidden" name="status" value="draft">
        <div class="m3ua-grid two compact"><label>Интервал checker<select name="check_interval_minutes"><?php foreach ($intervals as $minutes => $label): ?><option value="<?= $h($minutes) ?>"><?= $h($label) ?></option><?php endforeach; ?></select></label><label>Исключить от, мс<input class="m3ua-latency-input" name="initial_latency_limit_ms" type="number" min="0" max="9999" step="50" value="1500" inputmode="numeric" title="0 — не удалять каналы по задержке"></label></div>
        <div class="m3ua-epg-box"><label>EPG из доступных<select name="epg_preset_url" data-m3ua-epg-preset><option value="">Не выбирать</option><?php foreach ($epgPresets as $preset): ?><option value="<?= $h($preset['url'] ?? '') ?>"><?= $h($preset['label'] ?? '') ?></option><?php endforeach; ?><option value="custom">Вписать свой URL ниже</option></select></label><label>Свой URL EPG<input name="epg_url" type="url" data-m3ua-epg-custom placeholder="https://provider.example/epg.xml или .xml.gz"></label></div>
        <div class="m3ua-checks"><label><input type="checkbox" name="checker_enabled" value="1" checked> Автопроверка</label><label><input type="checkbox" name="scan_after_upload" value="1" checked> Сразу запустить checker после импорта</label><label><input type="checkbox" name="sync_epg_logos" value="1" checked> Подтянуть иконки из EPG</label><label><input type="checkbox" name="publish_after_import" value="1"> После проверки опубликовать на главной</label></div>
        <div class="m3ua-upload-note">После загрузки checker сразу проверит каналы. Потоки с задержкой от указанного значения будут удалены из входящего листа. Значение 0 отключает автоисключение. Для повторной очистки используйте инструмент на странице «Каналы и сборка».</div>
        <button class="m3ua-btn">Загрузить и импортировать</button>
      </form>
    </section>
    <div class="m3ua-grid two">
      <section class="m3ua-panel">
        <div class="m3ua-inline"><h2><?= $editPlaylist ? 'Редактировать плейлист' : 'Добавить плейлист' ?></h2><?php if ($editPlaylist): ?><a href="?page=m3u_portal&amp;section=playlists">Новый источник</a><?php endif; ?></div>
        <form class="m3ua-form" method="post">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
          <input type="hidden" name="m3u_action" value="save_playlist">
          <input type="hidden" name="playlist_form" value="1">
          <?php if ($editPlaylist): ?><input type="hidden" name="id" value="<?= $h($editPlaylist['id'] ?? 0) ?>"><?php endif; ?>
          <label>Название<input name="title" required value="<?= $h($editPlaylist['title'] ?? '') ?>"></label>
          <div class="m3ua-grid two compact"><label>Slug<input name="slug" placeholder="news-tv" value="<?= $h($editPlaylist['slug'] ?? '') ?>"></label><label>Короткий код<input name="short_code" placeholder="news" value="<?= $h($editPlaylist['short_code'] ?? '') ?>"></label></div>
          <label>Тип<select name="source_type"><option value="remote"<?= $selected($editPlaylist['source_type'] ?? 'remote', 'remote') ?>>Удалённый M3U</option><option value="manual"<?= $selected($editPlaylist['source_type'] ?? '', 'manual') ?>>Ручной рабочий лист</option><option value="upload"<?= $selected($editPlaylist['source_type'] ?? '', 'upload') ?>>Загруженный файл</option></select></label>
          <label>URL M3U<input name="source_url" type="url" placeholder="https://provider.example/playlist.m3u" value="<?= $h($editPlaylist['source_url'] ?? '') ?>"></label>
          <?php if (!$editPlaylist): ?><div class="m3ua-latency-line"><label>Первичный фильтр задержки, мс<input class="m3ua-latency-input" name="initial_latency_limit_ms" type="number" min="0" max="9999" step="50" value="1500" inputmode="numeric" title="0 — не удалять каналы по задержке"></label><span class="muted">При добавлении URL источник сразу импортируется и проверяется. Каналы с задержкой от порога удаляются. 0 — оставить все.</span></div><?php endif; ?>
          <div class="m3ua-epg-box"><label>EPG из доступных<select name="epg_preset_url" data-m3ua-epg-preset><option value="">Не выбирать / оставить текущий</option><?php foreach ($epgPresets as $preset): ?><option value="<?= $h($preset['url'] ?? '') ?>"<?= $selected($editPlaylist['epg_url'] ?? '', $preset['url'] ?? '') ?>><?= $h($preset['label'] ?? '') ?></option><?php endforeach; ?><option value="custom">Вписать свой URL ниже</option></select></label><label>Свой URL EPG<input name="epg_url" type="url" data-m3ua-epg-custom placeholder="https://provider.example/epg.xml или .xml.gz" value="<?= $h($editPlaylist['epg_url'] ?? '') ?>"></label><p class="muted">M3U-экспорт получит x-tvg-url. Если в XMLTV есть &lt;channel&gt;&lt;icon src=&quot;...&quot;&gt;, модуль сможет подтянуть недостающие логотипы каналов.</p></div>
          <label>Описание<textarea name="description" rows="3"><?= $h($editPlaylist['description'] ?? '') ?></textarea></label>
          <div class="m3ua-grid two compact">
            <label>Интервал checker<select name="check_interval_minutes"><?php foreach ($intervals as $minutes => $label): ?><option value="<?= $h($minutes) ?>"<?= $selected($editPlaylist['check_interval_minutes'] ?? 60, $minutes) ?>><?= $h($label) ?></option><?php endforeach; ?></select></label>
            <label>Статус<select name="status"><option value="draft"<?= $selected($editPlaylist['status'] ?? 'draft', 'draft') ?>>Черновик</option><option value="published"<?= $selected($editPlaylist['status'] ?? '', 'published') ?>>Опубликован</option><option value="archived"<?= $selected($editPlaylist['status'] ?? '', 'archived') ?>>Архив</option></select></label>
          </div>
          <div class="m3ua-checks">
            <label><input type="checkbox" name="checker_enabled" value="1"<?= $checked($editPlaylist, 'checker_enabled', true) ?>> Автопроверка</label>
            <?php if (!$editPlaylist): ?><label><input type="checkbox" name="sync_epg_logos" value="1" checked> Подтянуть иконки из EPG</label><label><input type="checkbox" name="publish_after_import" value="1"> После первичной проверки опубликовать на главной</label><?php endif; ?>
            <label><input type="checkbox" name="is_public" value="1"<?= $checked($editPlaylist, 'is_public') ?>> Публичная страница</label>
            <label><input type="checkbox" name="allow_online_player" value="1"<?= $checked($editPlaylist, 'allow_online_player') ?>> Просмотр каналов на сайте</label>
            <label><input type="checkbox" name="allow_builder" value="1"<?= $checked($editPlaylist, 'allow_builder') ?>> Публичный конструктор</label>
          </div>
          <div class="m3ua-publication-note"><b>Как вывести лист на главную:</b> после проверки нажмите в списке справа кнопку «Опубликовать на главной». Она автоматически включает публичную страницу и просмотр каналов. Расширенные флажки выше можно использовать для ручной настройки.</div>
          <button class="m3ua-btn"><?= !$editPlaylist ? 'Добавить и первично проверить' : 'Сохранить плейлист' ?></button>
        </form>
      </section>
      <section class="m3ua-panel">
        <div class="m3ua-inline"><div><h2>Источники и рабочие листы</h2><p class="muted">Архив — обратимое скрытие. Удаление — безвозвратное удаление листа и его каналов.</p></div><span class="m3ua-badge">В архиве: <?= $h($counts['archived_playlists'] ?? 0) ?></span></div>
        <div class="m3ua-scope-links"><a class="<?= $playlistScope === 'active' ? 'active' : '' ?>" href="?page=m3u_portal&amp;section=playlists&amp;playlist_scope=active">Рабочие</a><a class="<?= $playlistScope === 'archived' ? 'active' : '' ?>" href="?page=m3u_portal&amp;section=playlists&amp;playlist_scope=archived">Архив</a><a class="<?= $playlistScope === 'all' ? 'active' : '' ?>" href="?page=m3u_portal&amp;section=playlists&amp;playlist_scope=all">Все</a></div>
        <div class="m3ua-list">
          <?php foreach ($visiblePlaylists as $row): ?>
            <?php $isArchived = (string)($row['status'] ?? '') === 'archived'; $isPublished = $isPublishedOnHome($row); $publicHref = '../iptv/' . rawurlencode((string)($row['slug'] ?? '')); ?>
            <article class="m3ua-source<?= $isArchived ? ' archived' : '' ?>">
              <div>
                <strong><?= $h($row['title'] ?? '') ?></strong>
                <?php if ($isArchived): ?><span class="m3ua-badge">архив</span><?php elseif ($isPublished): ?><span class="m3ua-badge published">на главной</span><?php else: ?><span class="m3ua-badge draft">черновик</span><?php endif; ?>
                <small><?= $h($sourceTypeLabels[(string)($row['source_type'] ?? '')] ?? ($row['source_type'] ?? '')) ?> · потоки: <?= $h($row['channels_online'] ?? 0) ?>/<?= $h($row['channels_total'] ?? 0) ?> онлайн · проверка источника: <?= $h($row['last_fetch_status'] ?? 'never') ?></small>
                <small>Публикация: <?= $isPublished ? 'показывается на главной и в каталоге /iptv' : ($isArchived ? 'скрыт в архиве' : 'не показывается на сайте') ?>.</small>
                <small>checker: <?= !empty($row['checker_enabled']) ? $h($intervals[(int)($row['check_interval_minutes'] ?? 60)] ?? (($row['check_interval_minutes'] ?? 60) . ' мин.')) : 'выключен' ?> · следующий запуск: <?= $h($row['next_check_at'] ?? '—') ?></small>
                <small>EPG: <?= trim((string)($row['epg_url'] ?? '')) !== '' ? $h($row['epg_url']) : 'не выбран' ?></small>
              </div>
              <div class="m3ua-actions">
                <?php if (!$isArchived): ?>
                  <?php if ($isPublished): ?>
                    <a class="m3ua-btn" href="<?= $h($publicHref) ?>" target="_blank" rel="noopener">Просмотреть на сайте ↗</a>
                    <form method="post" onsubmit="return confirm('Снять плейлист с главной? Каналы останутся в черновике.');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="unpublish_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn ghost">Снять с главной</button></form>
                  <?php else: ?>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="publish_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn publish">Опубликовать на главной</button></form>
                  <?php endif; ?>
                  <a class="m3ua-btn ghost" href="?page=m3u_portal&amp;section=playlists&amp;edit_playlist=<?= $h($row['id'] ?? 0) ?>">Изменить</a>
                  <a class="m3ua-btn ghost" href="?page=m3u_portal&amp;action=download_playlist&amp;id=<?= $h($row['id'] ?? 0) ?>">Скачать M3U</a>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="scan_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn ghost">Проверить</button></form>
                  <?php if (trim((string)($row['epg_url'] ?? '')) !== ''): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="sync_epg_logos"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn ghost">Иконки из EPG</button></form><?php endif; ?>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="archive_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn ghost">В архив</button></form>
                <?php else: ?>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="restore_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn">Восстановить</button></form>
                <?php endif; ?>
                <form method="post" onsubmit="return confirm('Удалить плейлист и все его каналы безвозвратно?');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="delete_playlist"><input type="hidden" name="playlist_id" value="<?= $h($row['id'] ?? 0) ?>"><button class="m3ua-btn danger">Удалить</button></form>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if (!$visiblePlaylists): ?><p class="muted"><?= $playlistScope === 'archived' ? 'Архив плейлистов пуст.' : 'В выбранном разделе плейлистов нет.' ?></p><?php endif; ?>
        </div>
      </section>
    </div>

  <?php elseif ($section === 'channels'): ?>
    <section class="m3ua-panel">
      <div class="m3ua-inline"><h2>Фильтр каталога</h2><span class="m3ua-badge"><?= count($channels) ?> записей показано</span></div>
      <form class="m3ua-filter" method="get">
        <input type="hidden" name="page" value="m3u_portal"><input type="hidden" name="section" value="channels">
        <label>Плейлист<select name="playlist_id"><option value="0">Все плейлисты</option><?php foreach ($playlists as $row): ?><option value="<?= $h($row['id'] ?? 0) ?>"<?= $selected($filters['playlist_id'] ?? 0, $row['id'] ?? 0) ?>><?= $h($row['title'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label>Онлайн-статус<select name="online_status"><option value="all"<?= $selected($filters['online_status'] ?? 'all', 'all') ?>>Все</option><option value="online"<?= $selected($filters['online_status'] ?? '', 'online') ?>>Онлайн</option><option value="offline"<?= $selected($filters['online_status'] ?? '', 'offline') ?>>Офлайн</option><option value="unknown"<?= $selected($filters['online_status'] ?? '', 'unknown') ?>>Не проверен</option></select></label>
        <label>Видимость<select name="visibility"><option value="active"<?= $selected($filters['visibility'] ?? 'active', 'active') ?>>Активные</option><option value="hidden"<?= $selected($filters['visibility'] ?? '', 'hidden') ?>>Скрытые</option><option value="removed"<?= $selected($filters['visibility'] ?? '', 'removed') ?>>Удалённые источником</option><option value="all"<?= $selected($filters['visibility'] ?? '', 'all') ?>>Все</option></select></label>
        <label>Поиск<input name="q" value="<?= $h($filters['q'] ?? '') ?>" placeholder="Название, группа, tvg-id или URL"></label>
        <button class="m3ua-btn">Применить</button>
      </form>
    </section>

    <section class="m3ua-panel">
      <div class="m3ua-inline"><div><h2>Очистить каналы по задержке</h2><p class="muted">Удаляет только уже проверенные каналы выбранного плейлиста с задержкой от указанного значения. Действие безвозвратное.</p></div><span class="m3ua-badge">повторный фильтр</span></div>
      <form class="m3ua-actions m3ua-latency-tool" method="post" onsubmit="return confirm('Удалить проверенные каналы с задержкой от указанного порога безвозвратно?');">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="purge_latency">
        <label>Плейлист<select name="playlist_id" required><option value="">Выберите плейлист</option><?php foreach ($playlists as $row): ?><?php if ((string)($row['status'] ?? '') !== 'archived'): ?><option value="<?= $h($row['id'] ?? 0) ?>"<?= $selected($filters['playlist_id'] ?? 0, $row['id'] ?? 0) ?>><?= $h($row['title'] ?? '') ?></option><?php endif; ?><?php endforeach; ?></select></label>
        <label>Удалить от<input class="m3ua-latency-input" name="latency_from_ms" type="number" min="1" max="9999" step="50" value="1500" inputmode="numeric" required></label><span class="muted">мс</span>
        <button class="m3ua-btn danger">Удалить медленные</button>
      </form>
    </section>

    <div class="m3ua-grid two">
      <section class="m3ua-panel">
        <div class="m3ua-inline"><h2><?= $editChannel ? 'Редактировать канал' : 'Добавить канал вручную' ?></h2><?php if ($editChannel): ?><a href="?page=m3u_portal&amp;section=channels">Новый канал</a><?php endif; ?></div>
        <form class="m3ua-form" method="post">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="save_channel">
          <?php if ($editChannel): ?><input type="hidden" name="id" value="<?= $h($editChannel['id'] ?? 0) ?>"><?php endif; ?>
          <label>Плейлист<select name="playlist_id" required><?php foreach ($playlists as $row): ?><option value="<?= $h($row['id'] ?? 0) ?>"<?= $selected($editChannel['playlist_id'] ?? ($filters['playlist_id'] ?? 0), $row['id'] ?? 0) ?>><?= $h($row['title'] ?? '') ?></option><?php endforeach; ?></select></label>
          <label>Название<input name="title" required value="<?= $h($editChannel['title'] ?? '') ?>"></label>
          <label>URL потока<input name="stream_url" type="url" required value="<?= $h($editChannel['stream_url'] ?? '') ?>"></label>
          <div class="m3ua-grid two compact"><label>Группа<input name="group_title" value="<?= $h($editChannel['group_title'] ?? '') ?>"></label><label>Позиция<input name="source_position" type="number" min="0" value="<?= $h($editChannel['source_position'] ?? 0) ?>"></label></div>
          <label>Логотип URL<input name="logo_url" type="url" value="<?= $h($editChannel['logo_url'] ?? '') ?>"></label>
          <div class="m3ua-grid two compact"><label>tvg-id<input name="tvg_id" value="<?= $h($editChannel['tvg_id'] ?? '') ?>"></label><label>tvg-name<input name="tvg_name" value="<?= $h($editChannel['tvg_name'] ?? '') ?>"></label></div>
          <div class="m3ua-grid two compact"><label>Язык<input name="language" value="<?= $h($editChannel['language'] ?? '') ?>"></label><label>Страна<input name="country" value="<?= $h($editChannel['country'] ?? '') ?>"></label></div>
          <label class="m3ua-checkbox"><input type="checkbox" name="is_radio" value="1"<?= $checked($editChannel, 'is_radio') ?>> Радиоканал</label>
          <button class="m3ua-btn">Сохранить канал</button>
        </form>
      </section>

      <section class="m3ua-panel m3ua-builder">
        <h2>Собрать отдельный рабочий плейлист</h2>
        <p class="muted">Отмечайте каналы в таблице. В корзине можно изменить порядок стрелками. При сохранении создаётся независимый ручной лист: его названия и сортировку можно менять без влияния на исходники.</p>
        <form class="m3ua-form" method="post" id="m3ua-builder-form">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="build_playlist">
          <label>Название нового листа<input name="title" required placeholder="Мой рабочий плейлист"></label>
          <div class="m3ua-grid two compact"><label>Slug<input name="slug" placeholder="my-tv"></label><label>Короткий код<input name="short_code" placeholder="mytv"></label></div>
          <label>Описание<textarea name="description" rows="2"></textarea></label>
          <div class="m3ua-grid two compact"><label>Интервал checker<select name="check_interval_minutes"><?php foreach ($intervals as $minutes => $label): ?><option value="<?= $h($minutes) ?>"><?= $h($label) ?></option><?php endforeach; ?></select></label><label>Статус<select name="status"><option value="draft">Черновик</option><option value="published">Опубликован</option></select></label></div>
          <div class="m3ua-checks"><label><input type="checkbox" name="checker_enabled" value="1" checked> Автопроверка</label><label><input type="checkbox" name="is_public" value="1"> Публичный</label><label><input type="checkbox" name="allow_online_player" value="1"> Онлайн-плеер</label><label><input type="checkbox" name="allow_builder" value="1"> Публичный конструктор</label></div>
          <div class="m3ua-basket-head"><strong>Выбранные каналы</strong><span data-m3ua-selected-count>0</span></div>
          <ol class="m3ua-basket" data-m3ua-basket><li class="muted" data-m3ua-empty>Выберите каналы в таблице ниже.</li></ol>
          <noscript><p class="m3ua-alert danger">Для изменения порядка включите JavaScript. Без JavaScript выбранные каналы сохранятся в порядке таблицы.</p></noscript>
          <button class="m3ua-btn">Создать рабочий плейлист</button>
        </form>
      </section>
    </div>

    <section class="m3ua-panel">
      <div class="m3ua-inline"><h2>Каталог каналов</h2><span class="muted">Предпросмотр работает напрямую из браузера; доступность воспроизведения зависит от формата и CORS источника.</span></div>
      <div class="m3ua-table-wrap">
        <table class="m3ua-table channels">
          <thead><tr><th></th><th>Канал</th><th>Источник</th><th>Checker</th><th class="m3ua-channel-actions-head">Действия</th></tr></thead>
          <tbody>
          <?php foreach ($channels as $row): ?>
            <?php $status = (string)($row['online_status'] ?? 'unknown'); $rowId = (int)($row['id'] ?? 0); ?>
            <tr data-m3ua-channel-row data-channel-id="<?= $h($rowId) ?>" data-channel-title="<?= $h($row['title'] ?? '') ?>">
              <td><?php if ((string)($row['status'] ?? 'active') === 'active'): ?><input type="checkbox" name="channel_ids[]" value="<?= $h($rowId) ?>" form="m3ua-builder-form" data-m3ua-select><?php endif; ?></td>
              <td><strong><?= $h($row['title'] ?? '') ?></strong><small><?= $h($row['group_title'] ?? 'Без группы') ?><?php if (!empty($row['is_customized'])): ?> · <span class="m3ua-badge">ручная правка</span><?php endif; ?></small></td>
              <td><small><?= $h($playlistTitle($row['playlist_id'] ?? 0)) ?></small><small>#<?= $h($row['source_position'] ?? 0) ?> · <?= $h($row['status'] ?? 'active') ?></small></td>
              <td><span class="m3ua-status <?= $h($status) ?>"><?= $h($status) ?></span><small>HTTP <?= $h($row['last_http_status'] ?? 0) ?> · <?= $h($row['latency_ms'] ?? 0) ?> мс</small></td>
              <td class="m3ua-channel-actions-cell"><div class="m3ua-actions compact m3ua-channel-actions">
                <button class="m3ua-btn ghost" type="button" data-m3ua-preview data-url="<?= $h($row['stream_url'] ?? '') ?>" data-title="<?= $h($row['title'] ?? '') ?>">Смотреть</button>
                <a class="m3ua-btn ghost" href="?page=m3u_portal&amp;section=channels&amp;edit_channel=<?= $h($rowId) ?>">Изменить</a>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="scan_channel"><input type="hidden" name="channel_id" value="<?= $h($rowId) ?>"><button class="m3ua-btn ghost">Чек</button></form>
                <?php if ((string)($row['status'] ?? 'active') === 'active'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="hide_channel"><input type="hidden" name="channel_id" value="<?= $h($rowId) ?>"><button class="m3ua-btn ghost">Скрыть</button></form><?php else: ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="restore_channel"><input type="hidden" name="channel_id" value="<?= $h($rowId) ?>"><button class="m3ua-btn">Вернуть</button></form><?php endif; ?>
                <form method="post" onsubmit="return confirm('Удалить канал безвозвратно?');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="delete_channel"><input type="hidden" name="channel_id" value="<?= $h($rowId) ?>"><button class="m3ua-btn danger">Удалить</button></form>
                <?php if (!empty($row['is_customized'])): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="reset_channel"><input type="hidden" name="channel_id" value="<?= $h($rowId) ?>"><button class="m3ua-btn ghost">Сбросить</button></form><?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$channels): ?><tr><td colspan="5" class="muted">По текущему фильтру каналов нет.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

  <?php elseif ($section === 'checks'): ?>
    <section class="m3ua-panel">
      <div class="m3ua-inline">
        <div><h2>Очередь и журнал проверок</h2><p class="muted">Cron запускается часто, но каждый плейлист проверяется только по собственному пресету. Блокировка защищает от параллельного сканирования одного источника.</p></div>
        <form class="m3ua-actions" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="scan_due"><label>Лимит <input name="limit" type="number" min="1" max="30" value="5"></label><button class="m3ua-btn">Проверить просроченные</button></form>
      </div>
      <div class="m3ua-table-wrap"><table class="m3ua-table"><thead><tr><th>ID</th><th>Плейлист</th><th>Статус</th><th>Импорт</th><th>Проверено</th><th>Онлайн</th><th>Офлайн</th><th>Время</th><th>Ошибка</th></tr></thead><tbody>
        <?php foreach ((array)($m3u_runs ?? []) as $row): ?><tr><td><?= $h($row['id'] ?? 0) ?></td><td><?= $h($playlistTitle($row['playlist_id'] ?? 0)) ?></td><td><?= $h($row['status'] ?? '') ?></td><td><?= $h($row['imported_count'] ?? 0) ?></td><td><?= $h($row['checked_count'] ?? 0) ?></td><td><?= $h($row['online_count'] ?? 0) ?></td><td><?= $h($row['offline_count'] ?? 0) ?></td><td><?= $h($row['duration_ms'] ?? 0) ?> мс</td><td><?= $h($row['error_message'] ?? '') ?></td></tr><?php endforeach; ?>
        <?php if (empty($m3u_runs)): ?><tr><td colspan="9" class="muted">Запусков checker пока нет.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>

  <?php else: ?>
    <section class="m3ua-panel">
      <div class="m3ua-inline"><div><h2>Пользовательские подборки</h2><p class="muted">Временные публичные подборки, созданные посетителями через конструктор портала.</p></div><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="m3u_action" value="cleanup_custom"><button class="m3ua-btn">Удалить просроченные</button></form></div>
      <div class="m3ua-table-wrap"><table class="m3ua-table"><thead><tr><th>ID</th><th>Название</th><th>Каналов</th><th>Истекает</th></tr></thead><tbody><?php foreach ((array)($m3u_custom_playlists ?? []) as $row): ?><tr><td><?= $h($row['id'] ?? 0) ?></td><td><?= $h($row['title'] ?? '') ?></td><td><?= $h($row['channels_count'] ?? 0) ?></td><td><?= $h($row['expires_at'] ?? '') ?></td></tr><?php endforeach; ?><?php if (empty($m3u_custom_playlists)): ?><tr><td colspan="4" class="muted">Подборок пока нет.</td></tr><?php endif; ?></tbody></table></div>
    </section>
  <?php endif; ?>

  <dialog class="m3ua-player-dialog" data-m3ua-dialog>
    <div class="m3ua-dialog-head"><div><h2 data-m3ua-preview-title>Предпросмотр канала</h2><small>Большой HTML5-плеер: прямое подключение приоритетно, HLS.js и MPEG-TS доступны как fallback.</small></div><button class="m3ua-icon-btn" type="button" data-m3ua-close aria-label="Закрыть">×</button></div>
    <div class="m3ua-player-stage"><video controls playsinline preload="metadata" data-m3ua-player></video></div>
    <div class="m3ua-player-toolbar"><span class="m3ua-badge">Режим: <b data-m3ua-player-mode>авто · HTML5 сначала</b></span><button class="m3ua-btn ghost small" type="button" data-m3ua-player-retry data-mode="auto">Авто · HTML5 сначала</button><button class="m3ua-btn ghost small" type="button" data-m3ua-player-retry data-mode="direct">Прямой HTML5</button><button class="m3ua-btn ghost small" type="button" data-m3ua-player-retry data-mode="hls">HLS fallback</button><button class="m3ua-btn ghost small" type="button" data-m3ua-player-retry data-mode="mpegts">MPEG-TS fallback</button></div>
    <p class="muted" data-m3ua-player-status>Выберите канал.</p>
    <div class="m3ua-actions"><a class="m3ua-btn ghost" data-m3ua-open-stream href="#" target="_blank" rel="noopener noreferrer">Открыть URL потока ↗</a><button class="m3ua-btn ghost" type="button" data-m3ua-close>Закрыть</button></div>
  </dialog>
</div>
<script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
<script src="https://cdn.jsdelivr.net/npm/mpegts.js@1.8.0/dist/mpegts.min.js"></script>
<script src="assets/js/m3u-portal-admin.js?v=2.1.5"></script>
