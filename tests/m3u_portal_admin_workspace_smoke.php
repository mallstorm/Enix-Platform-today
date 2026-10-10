<?php
declare(strict_types=1);
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

final class M3uWorkspaceMemoryDb implements \Enix\Database\DatabaseInterface
{
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $tables = [];
    /** @var array<string,int> */
    private array $sequences = [];
    private int $lastId = 0;

    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return []; }

    public function findOne(string $table, array $conditions = []): ?array
    {
        $rows = $this->findAll($table, $conditions, ['limit' => 1]);
        return $rows[0] ?? null;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        $rows = array_values(array_filter($this->tables[$table] ?? [], fn(array $row): bool => $this->matches($row, $conditions)));
        $order = trim((string)($options['order'] ?? ''));
        if ($order !== '') {
            $clauses = array_values(array_filter(array_map('trim', explode(',', $order))));
            usort($rows, static function (array $a, array $b) use ($clauses): int {
                foreach ($clauses as $clause) {
                    if (!preg_match('/^([a-zA-Z0-9_]+)(?:\s+(ASC|DESC))?$/i', $clause, $m)) { continue; }
                    $field = (string)$m[1]; $direction = strtoupper((string)($m[2] ?? 'ASC'));
                    $left = $a[$field] ?? null; $right = $b[$field] ?? null;
                    $cmp = is_numeric($left) && is_numeric($right) ? ((float)$left <=> (float)$right) : strcmp((string)$left, (string)$right);
                    if ($cmp !== 0) { return $direction === 'DESC' ? -$cmp : $cmp; }
                }
                return 0;
            });
        }
        if (isset($options['limit'])) { $rows = array_slice($rows, 0, max(0, (int)$options['limit'])); }
        return $rows;
    }

    public function insert(string $table, array $data): int
    {
        $next = max(($this->sequences[$table] ?? 0) + 1, (int)($data['id'] ?? 0));
        $id = (int)($data['id'] ?? $next); if ($id <= 0) { $id = $next; }
        $this->sequences[$table] = max($next, $id); $this->lastId = $id; $data['id'] = $id;
        $this->tables[$table][] = $data;
        return $id;
    }

    public function update(string $table, array $data, array $conditions): int
    {
        $changed = 0;
        foreach ($this->tables[$table] ?? [] as $index => $row) {
            if (!$this->matches($row, $conditions)) { continue; }
            $this->tables[$table][$index] = array_replace($row, $data); $changed++;
        }
        return $changed;
    }

    public function delete(string $table, array $conditions): int
    {
        $kept = []; $deleted = 0;
        foreach ($this->tables[$table] ?? [] as $row) {
            if ($this->matches($row, $conditions)) { $deleted++; } else { $kept[] = $row; }
        }
        $this->tables[$table] = $kept;
        return $deleted;
    }

    public function count(string $table, array $conditions = []): int { return count($this->findAll($table, $conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return $this->lastId; }
    public function getType(): string { return 'mysql'; }

    /** @param array<string,mixed> $row @param array<string,mixed> $conditions */
    private function matches(array $row, array $conditions): bool
    {
        foreach ($conditions as $field => $expected) {
            $actual = $row[$field] ?? null;
            if (is_array($expected)) { if (!in_array($actual, $expected, true)) { return false; } }
            elseif ((string)$actual !== (string)$expected) { return false; }
        }
        return true;
    }
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};
$db = new M3uWorkspaceMemoryDb();
$service = new \Enix\Services\M3uPortalService($db, ['m3u_allow_private_targets' => true]);

$source = $service->savePlaylist([
    'title' => 'Базовый источник', 'slug' => 'source', 'short_code' => 'src', 'source_type' => 'manual',
    'status' => 'draft', 'checker_enabled' => 1, 'check_interval_minutes' => 999,
]);
$assert((int)($source['check_interval_minutes'] ?? 0) === 60, 'invalid checker interval normalizes to 60 minutes');
$assert((int)($source['checker_enabled'] ?? 0) === 1, 'checker enabled persists');
$assert(array_keys($service->intervalOptions()) === [60, 240, 600, 1440], 'fixed checker presets');
$epgPresets = $service->epgPresetSources();
$assert(count($epgPresets) >= 4, 'EPG preset catalogue exposes at least four current sources');
$assert(str_contains((string)($epgPresets[0]['url'] ?? ''), 'epgshare01.online'), 'EPG preset catalogue stores selectable XMLTV URLs');

$tmpUpload = tempnam(sys_get_temp_dir(), 'enix-m3u-');
$assert(is_string($tmpUpload) && $tmpUpload !== '', 'temporary upload fixture created');
$uploadBody = <<<'M3U'
#EXTM3U
#EXTINF:-1 group-title="Новости",Загруженный первый
https://example.test/upload-one.ts
#EXTINF:-1 group-title="Новости",Загруженный второй
https://example.test/upload-two.m3u8
M3U;
file_put_contents($tmpUpload, $uploadBody);
$uploaded = $service->importUploadedPlaylist([
    'error' => UPLOAD_ERR_OK, 'name' => 'computer-list.m3u', 'tmp_name' => $tmpUpload, 'size' => filesize($tmpUpload),
], ['checker_enabled' => 1, 'check_interval_minutes' => 600, 'status' => 'draft']);
@unlink($tmpUpload);
$uploadedPlaylist = (array)($uploaded['playlist'] ?? []);
$assert(($uploadedPlaylist['source_type'] ?? '') === 'upload', 'computer M3U creates upload snapshot playlist');
$assert(($uploadedPlaylist['title'] ?? '') === 'computer-list', 'computer M3U derives title from filename');
$assert((int)($uploaded['imported_count'] ?? 0) === 2, 'computer M3U imports both channels');
$uploadedChannels = $db->findAll('m3u_channels', ['playlist_id' => (int)$uploadedPlaylist['id']], ['order' => 'source_position ASC']);
$assert(count($uploadedChannels) === 2, 'uploaded snapshot stores parsed channels');
$uploadedExport = $service->renderAdminPlaylist((int)$uploadedPlaylist['id']);
$assert(str_contains($uploadedExport, '#EXTM3U') && str_contains($uploadedExport, 'https://example.test/upload-one.ts') && str_contains($uploadedExport, 'Загруженный второй'), 'admin M3U export renders selected snapshot playlist');

$first = $service->saveChannel(['playlist_id' => (int)$source['id'], 'title' => 'Первый', 'group_title' => 'Общие', 'stream_url' => 'https://example.test/one.m3u8', 'source_position' => 1]);
$second = $service->saveChannel(['playlist_id' => (int)$source['id'], 'title' => 'Второй', 'group_title' => 'Общие', 'stream_url' => 'https://example.test/two.m3u8', 'source_position' => 2]);
$built = $service->buildPlaylistFromChannels([(int)$second['id'], (int)$first['id'], (int)$second['id']], [
    'title' => 'Моя рабочая сетка', 'slug' => 'workspace', 'short_code' => 'wrk', 'status' => 'draft',
    'checker_enabled' => 1, 'check_interval_minutes' => 240,
]);
$workspace = (array)($built['playlist'] ?? []);
$assert((int)($built['copied_count'] ?? 0) === 2, 'builder de-duplicates selected channels');
$assert(($workspace['source_type'] ?? '') === 'manual', 'builder creates independent manual playlist');
$assert((int)($workspace['check_interval_minutes'] ?? 0) === 240, 'builder stores selected checker preset');
$copies = $db->findAll('m3u_channels', ['playlist_id' => (int)$workspace['id']], ['order' => 'source_position ASC']);
$assert(count($copies) === 2, 'builder copies both channels');
$assert((int)($copies[0]['origin_channel_id'] ?? 0) === (int)$second['id'] && (int)($copies[1]['origin_channel_id'] ?? 0) === (int)$first['id'], 'builder preserves administrator order');
$assert((int)($copies[0]['source_position'] ?? 0) === 10 && (int)($copies[1]['source_position'] ?? 0) === 20, 'builder writes sortable positions');

$remote = $service->savePlaylist([
    'title' => 'Импортируемый лист', 'slug' => 'remote', 'short_code' => 'rem', 'source_type' => 'remote',
    'source_url' => 'https://example.test/source.m3u', 'epg_url' => 'https://example.test/epg.xml', 'status' => 'draft', 'checker_enabled' => 1, 'check_interval_minutes' => 600,
]);
$reflection = new ReflectionClass($service);
$import = $reflection->getMethod('importParsedChannels'); $import->setAccessible(true);
$parsed = $service->parseM3u("#EXTM3U\n#EXTINF:-1 tvg-id=\"stable-news\" group-title=\"Новости\",Название источника\nhttps://example.test/news.m3u8\n");
$import->invoke($service, (int)$remote['id'], $parsed);
$imported = $db->findOne('m3u_channels', ['playlist_id' => (int)$remote['id']]);
$assert(is_array($imported), 'remote import creates channel');
$logoSync = $service->syncPlaylistLogosFromXml((int)$remote['id'], '<tv><channel id="stable-news"><display-name>Название источника</display-name><icon src="https://example.test/logos/stable-news.png" /></channel></tv>', 'fixture');
$assert((int)($logoSync['updated_count'] ?? 0) === 1, 'EPG XMLTV icon sync updates missing channel logo');
$importedLogo = $db->findOne('m3u_channels', ['id' => (int)$imported['id']]);
$assert(($importedLogo['logo_url'] ?? '') === 'https://example.test/logos/stable-news.png', 'EPG icon is stored in channel logo');
$adminExportWithEpg = $service->renderAdminPlaylist((int)$remote['id']);
$assert(str_contains($adminExportWithEpg, 'x-tvg-url="https://example.test/epg.xml"'), 'admin M3U export includes playlist EPG x-tvg-url');
$service->saveChannel(['id' => (int)$imported['id'], 'playlist_id' => (int)$remote['id'], 'title' => 'Моё название', 'group_title' => 'Моя группа', 'stream_url' => (string)$imported['stream_url'], 'source_position' => 77]);
$parsedV2 = $service->parseM3u("#EXTM3U\n#EXTINF:-1 tvg-id=\"stable-news\" group-title=\"Обновлённая группа\",Название источника v2\nhttps://example.test/news.m3u8\n");
$import->invoke($service, (int)$remote['id'], $parsedV2);
$customized = $db->findOne('m3u_channels', ['id' => (int)$imported['id']]);
$assert(($customized['title'] ?? '') === 'Моё название', 'repeat import keeps administrator title override');
$assert(($customized['group_title'] ?? '') === 'Моя группа', 'repeat import keeps administrator group override');
$assert(($customized['source_title'] ?? '') === 'Название источника v2', 'repeat import refreshes original source title');
$assert(($customized['source_group_title'] ?? '') === 'Обновлённая группа', 'repeat import refreshes original source group');
$service->resetChannelCustomization((int)$imported['id']);
$reset = $db->findOne('m3u_channels', ['id' => (int)$imported['id']]);
$assert(($reset['title'] ?? '') === 'Название источника v2' && ($reset['group_title'] ?? '') === 'Обновлённая группа', 'reset applies latest imported values');
$assert((int)($reset['is_customized'] ?? 1) === 0, 'reset clears customization flag');

$locked = $service->savePlaylist(['title' => 'Заблокированный checker', 'slug' => 'locked', 'short_code' => 'lock', 'source_type' => 'manual', 'status' => 'draft', 'checker_enabled' => 1, 'check_interval_minutes' => 1440]);
$db->update('m3u_playlists', ['check_lock_until' => date('Y-m-d H:i:s', time() + 300), 'check_lock_token' => 'occupied'], ['id' => (int)$locked['id']]);
$lockMethod = $reflection->getMethod('acquirePlaylistLock'); $lockMethod->setAccessible(true); $blocked = false;
try { $lockMethod->invoke($service, (int)$locked['id'], (array)$db->findOne('m3u_playlists', ['id' => (int)$locked['id']])); }
catch (Throwable $e) { $blocked = str_contains($e->getMessage(), 'уже проверяется'); }
$assert($blocked, 'active lease blocks parallel checker');

$latencyList = $service->savePlaylist(['title' => 'Фильтр задержки', 'slug' => 'latency', 'short_code' => 'lat', 'source_type' => 'manual', 'status' => 'draft']);
$fast = $service->saveChannel(['playlist_id' => (int)$latencyList['id'], 'title' => 'Быстрый', 'stream_url' => 'https://example.test/fast.ts']);
$edge = $service->saveChannel(['playlist_id' => (int)$latencyList['id'], 'title' => 'Пороговый', 'stream_url' => 'https://example.test/edge.ts']);
$slow = $service->saveChannel(['playlist_id' => (int)$latencyList['id'], 'title' => 'Медленный', 'stream_url' => 'https://example.test/slow.ts']);
$db->update('m3u_channels', ['latency_ms' => 1499, 'last_checked_at' => date('Y-m-d H:i:s')], ['id' => (int)$fast['id']]);
$db->update('m3u_channels', ['latency_ms' => 1500, 'last_checked_at' => date('Y-m-d H:i:s')], ['id' => (int)$edge['id']]);
$db->update('m3u_channels', ['latency_ms' => 3200, 'last_checked_at' => date('Y-m-d H:i:s')], ['id' => (int)$slow['id']]);
$purged = $service->purgeChannelsByLatency((int)$latencyList['id'], 1500);
$assert((int)($purged['deleted_count'] ?? 0) === 2, 'latency purge deletes channels at and above inclusive threshold');
$assert($db->findOne('m3u_channels', ['id' => (int)$fast['id']]) !== null, 'latency purge keeps faster checked channel');
$assert($db->findOne('m3u_channels', ['id' => (int)$edge['id']]) === null && $db->findOne('m3u_channels', ['id' => (int)$slow['id']]) === null, 'latency purge removes threshold and slower channels');
$service->deleteChannel((int)$fast['id']);
$assert($db->findOne('m3u_channels', ['id' => (int)$fast['id']]) === null, 'channel hard delete removes row immediately');
$service->archivePlaylist((int)$remote['id']);
$assert(($db->findOne('m3u_playlists', ['id' => (int)$remote['id']])['status'] ?? '') === 'archived', 'playlist archive stores archived status');
$service->restorePlaylist((int)$remote['id']);
$assert(($db->findOne('m3u_playlists', ['id' => (int)$remote['id']])['status'] ?? '') === 'draft', 'playlist restore returns archive item as draft');
$service->deletePlaylist((int)$latencyList['id']);
$assert($db->findOne('m3u_playlists', ['id' => (int)$latencyList['id']]) === null, 'playlist hard delete removes playlist');

$publicList = $service->savePlaylist(['title' => 'Публичный эфир', 'slug' => 'public-live', 'short_code' => 'live', 'source_type' => 'manual', 'status' => 'draft']);
$publicChannel = $service->saveChannel(['playlist_id' => (int)$publicList['id'], 'title' => 'Публичный канал', 'stream_url' => 'https://example.test/public-live.ts']);
$db->update('m3u_channels', ['online_status' => 'online', 'last_checked_at' => date('Y-m-d H:i:s')], ['id' => (int)$publicChannel['id']]);
$published = $service->publishPlaylist((int)$publicList['id']);
$assert(($published['status'] ?? '') === 'published' && (int)($published['is_public'] ?? 0) === 1, 'one-click publish exposes playlist on homepage');
$assert((int)($published['allow_online_player'] ?? 0) === 1, 'one-click publish enables public channel playback');
$snapshot = $service->publicSnapshot();
$snapshotPlaylist = (array)(($snapshot['playlists'] ?? [])[0] ?? []);
$assert(($snapshotPlaylist['public_status'] ?? '') === 'online', 'homepage snapshot exposes human-readable online state');
$assert((int)($snapshotPlaylist['preview_channel_id'] ?? 0) === (int)$publicChannel['id'], 'homepage snapshot exposes first online channel preview');
$service->unpublishPlaylist((int)$publicList['id']);
$assert(($db->findOne('m3u_playlists', ['id' => (int)$publicList['id']])['status'] ?? '') === 'draft', 'unpublish returns homepage playlist to draft');
$assert(count((array)($service->publicSnapshot()['playlists'] ?? [])) === 0, 'unpublished playlist disappears from homepage snapshot');

$dashboard = $service->dashboard(['playlist_id' => (int)$remote['id'], 'q' => 'v2', 'visibility' => 'active', 'playlist_scope' => 'archived']);
$assert((int)($dashboard['m3u_due_count'] ?? 0) >= 1, 'dashboard exposes due checker queue');
$assert(count((array)($dashboard['m3u_channels'] ?? [])) === 1, 'dashboard filters channel catalogue');
$assert(array_key_exists('archived_playlists', (array)($dashboard['m3u_counts'] ?? [])), 'dashboard exposes archived playlist count');
$assert((string)(($dashboard['m3u_filters'] ?? [])['playlist_scope'] ?? '') === 'archived', 'dashboard preserves playlist scope filter');

echo "M3U PORTAL ADMIN WORKSPACE: PASS\n";
