<?php
$conversations = is_array($conversations ?? null) ? $conversations : [];
$counts = is_array($support_counts ?? null) ? $support_counts : ['all'=>0,'new'=>0,'active'=>0,'closed'=>0];
$scope = in_array((string)($support_scope ?? 'active'), ['new','active','closed','all'], true) ? (string)$support_scope : 'active';
$retentionDays = (int)($support_retention_days ?? 30);
$isClosedScope = $scope === 'closed';
$isNewScope = $scope === 'new';
$isActiveScope = $scope === 'active';
$statusLabels = [
    'new' => 'Новое',
    'waiting_operator' => 'Новое',
    'assigned' => 'В работе',
    'in_progress' => 'В работе',
    'operator_replied' => 'Ответ оператора',
    'waiting_customer' => 'Ожидает посетителя',
    'visitor_replied' => 'Есть новое сообщение',
    'closed' => 'Завершено',
    'archived' => 'В архиве',
    'spam' => 'Спам',
];
$statusClasses = [
    'new' => 'support-status-new',
    'waiting_operator' => 'support-status-new',
    'assigned' => 'support-status-active',
    'in_progress' => 'support-status-active',
    'operator_replied' => 'support-status-active',
    'waiting_customer' => 'support-status-waiting',
    'visitor_replied' => 'support-status-waiting',
    'closed' => 'support-status-closed',
    'archived' => 'support-status-closed',
    'spam' => 'support-status-closed',
];
$scopeTitles = ['new'=>'Новые обращения','active'=>'Диалоги в работе','closed'=>'Завершённые диалоги','all'=>'Все обращения'];
$supportSignatureRows = [];
foreach ($conversations as $conversation) {
    $supportSignatureRows[] = [
        'id' => (int)($conversation['id'] ?? 0),
        'status' => (string)($conversation['status'] ?? ''),
        'updated_at' => (string)($conversation['updated_at'] ?? ''),
        'last_message_at' => (string)($conversation['last_message_at'] ?? ''),
        'assigned_operator_id' => (int)($conversation['assigned_operator_id'] ?? 0),
    ];
}
$supportQueueSignature = hash('sha256', (string)json_encode($supportSignatureRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
?>

<div class="support-page">
    <?php if (!empty($_GET['deleted'])): ?>
        <div class="alert alert-success">Диалог и связанные сообщения удалены навсегда.</div>
    <?php endif; ?>
    <div class="support-page-header">
        <div>
            <h2><?= htmlspecialchars($scopeTitles[$scope]) ?></h2>
            <p>Активные обращения остаются в рабочей очереди. Завершённые диалоги хранятся в архиве ограниченное время.</p>
        </div>
        <div class="table-actions support-header-actions">
            <a class="btn btn-secondary" href="?page=support&action=settings">Настройки виджета</a>
        </div>
    </div>

    <div class="stats-grid support-stats">
        <a class="stat-card support-stat-link" href="?page=support&scope=all">
            <div class="stat-icon blue">☰</div>
            <div class="stat-info"><h4 data-support-count="all"><?= (int)($counts['all'] ?? 0) ?></h4><p>Всего обращений</p></div>
        </a>
        <a class="stat-card support-stat-link" href="?page=support&scope=new">
            <div class="stat-icon orange">●</div>
            <div class="stat-info"><h4 data-support-count="new"><?= (int)($counts['new'] ?? 0) ?></h4><p>Новые</p></div>
        </a>
        <a class="stat-card support-stat-link" href="?page=support&scope=active">
            <div class="stat-icon green">✓</div>
            <div class="stat-info"><h4 data-support-count="active"><?= (int)($counts['active'] ?? 0) ?></h4><p>В работе</p></div>
        </a>
        <a class="stat-card support-stat-link" href="?page=support&scope=closed">
            <div class="stat-icon red">×</div>
            <div class="stat-info"><h4 data-support-count="closed"><?= (int)($counts['closed'] ?? 0) ?></h4><p>Завершённые</p></div>
        </a>
    </div>
    <div class="support-queue-live"><span class="support-queue-live-dot" aria-hidden="true"></span><span>Очередь обновляется автоматически</span></div>

    <div class="card">
        <div class="card-header support-card-header">
            <div>
                <h3><?= $isClosedScope ? 'Архив завершённых диалогов' : ($isNewScope ? 'Новые обращения' : ($isActiveScope ? 'Диалоги в работе' : 'Все обращения')) ?></h3>
                <p>
                    <?php if ($isClosedScope): ?>
                        <?php if ($retentionDays > 0): ?>Диалоги автоматически удаляются через <?= (int)$retentionDays ?> дн. после завершения.<?php else: ?>Автоматическое удаление отключено.<?php endif; ?>
                    <?php elseif ($isNewScope): ?>Здесь находятся обращения, к которым оператор ещё не подключился и на которые ещё не ответил.
                    <?php elseif ($isActiveScope): ?>Здесь находятся диалоги, где оператор уже включился в переписку. Новое сообщение посетителя отмечается отдельно.
                    <?php else: ?>Полный список новых, активных и завершённых обращений.
                    <?php endif; ?>
                </p>
            </div>
            <?php if (!empty($conversations)): ?>
                <div class="support-filters">
                    <input class="form-control" id="support-search" type="search" placeholder="Поиск по посетителю или email">
                    <?php if ($scope === 'all'): ?>
                    <select class="form-control" id="support-status-filter">
                        <option value="">Все статусы</option>
                        <option value="new">Новые</option>
                        <option value="active">В работе</option>
                        <option value="closed">Завершённые</option>
                    </select>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body support-card-body">
            <?php if (empty($conversations)): ?>
                <div class="empty-state support-empty-state">
                    <div class="icon"><?= $isClosedScope ? '🗄️' : '💬' ?></div>
                    <h3><?= $isClosedScope ? 'Архив пока пуст' : ($isNewScope ? 'Новых обращений пока нет' : ($isActiveScope ? 'Диалогов в работе пока нет' : 'Обращений пока нет')) ?></h3>
                    <p><?= $isClosedScope ? 'Завершённые посетителями и операторами диалоги будут временно храниться здесь.' : ($isNewScope ? 'После первого сообщения посетителя новое обращение появится в этом разделе.' : ($isActiveScope ? 'После принятия обращения или первого ответа оператора диалог появится здесь.' : 'После отправки сообщения из публичного виджета новый диалог появится в списке.')) ?></p>
                    <?php if (!$isClosedScope): ?><a class="btn btn-primary" href="?page=support&action=settings">Открыть настройки виджета</a><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table support-table" id="support-table">
                        <thead><tr><th>ID</th><th>Посетитель</th><th>Контакты</th><th>Статус</th><th>Оператор</th><th>Последнее сообщение</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($conversations as $conversation):
                            $status = (string)($conversation['status'] ?? '');
                            $closed = in_array($status, ['closed','archived','spam'], true);
                            $operatorJoined = (int)($conversation['assigned_operator_id'] ?? 0) > 0 || trim((string)($conversation['assigned_operator_name'] ?? '')) !== '';
                            $hasNewVisitorMessage = !$closed && $operatorJoined && $status === 'waiting_operator';
                            $statusLabel = $hasNewVisitorMessage ? 'Есть новое сообщение' : ($statusLabels[$status] ?? ($status !== '' ? $status : 'Без статуса'));
                            $statusClass = $hasNewVisitorMessage ? 'support-status-attention' : ($statusClasses[$status] ?? 'support-status-active');
                            $statusGroup = $closed ? 'closed' : ((!$operatorJoined && in_array($status, ['new','waiting_operator'], true)) ? 'new' : 'active');
                            $visitor = trim((string)($conversation['visitor_name'] ?? '')) ?: trim((string)($conversation['visitor_email'] ?? '')) ?: 'Гость';
                            $phone = trim((string)($conversation['visitor_phone'] ?? ''));
                            $email = trim((string)($conversation['visitor_email'] ?? ''));
                            $searchText = strtolower($visitor . ' ' . $phone . ' ' . $email);
                        ?>
                            <tr data-support-row data-status="<?= htmlspecialchars($statusGroup) ?>" data-search="<?= htmlspecialchars($searchText) ?>">
                                <td>#<?= (int)($conversation['id'] ?? 0) ?></td>
                                <td><strong><?= htmlspecialchars($visitor) ?></strong></td>
                                <td>
                                    <?php if ($phone !== ''): ?><div><?= htmlspecialchars($phone) ?></div><?php endif; ?>
                                    <?php if ($email !== ''): ?><div class="support-muted"><?= htmlspecialchars($email) ?></div><?php endif; ?>
                                </td>
                                <td><span class="support-status <?= htmlspecialchars($statusClass) ?>"><?= htmlspecialchars($statusLabel) ?></span></td>
                                <td><?= htmlspecialchars((string)($conversation['assigned_operator_name'] ?? '') ?: 'Не назначен') ?></td>
                                <td><?= htmlspecialchars((string)($conversation['last_message_at'] ?? '') ?: '—') ?></td>
                                <td>
                                    <div class="support-row-actions">
                                        <a class="btn btn-secondary btn-sm" href="?page=support&action=view&id=<?= (int)($conversation['id'] ?? 0) ?>">Открыть</a>
                                        <?php if ($closed): ?>
                                        <form method="post" action="?page=support&action=delete&id=<?= (int)($conversation['id'] ?? 0) ?>" onsubmit="return confirm('Удалить диалог и все его сообщения навсегда? Восстановить данные будет невозможно.');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <button class="btn btn-danger btn-sm" type="submit">Удалить навсегда</button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="empty-state support-filter-empty" id="support-filter-empty" hidden><div class="icon">🔎</div><h3>Ничего не найдено</h3><p>Измените строку поиска или выберите другой статус.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<style>
.support-page-header{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:16px}.support-page-header h2{margin:0 0 6px}.support-page-header p,.support-card-header p,.support-empty-state p,.support-filter-empty p{margin:0;color:#6c757d}.support-header-actions{flex-shrink:0}.support-stats{grid-template-columns:repeat(4,minmax(150px,1fr))}.support-queue-live{display:flex;align-items:center;gap:7px;margin:-5px 0 13px;color:#64748b;font-size:12px}.support-queue-live-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.14)}.support-stat-link{text-decoration:none;color:inherit}.support-card-header{gap:16px;align-items:flex-start}.support-card-body{padding:0}.support-filters{display:flex;gap:8px;min-width:min(520px,100%)}.support-filters .form-control{padding:8px 10px;border-width:1px}.support-table th,.support-table td{vertical-align:middle}.support-status{display:inline-flex;padding:4px 9px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}.support-status-new{background:#fff3cd;color:#856404}.support-status-active{background:#d4edda;color:#155724}.support-status-waiting{background:#dbeafe;color:#1d4ed8}.support-status-attention{background:#ffe4e6;color:#be123c}.support-status-closed{background:#eceff3;color:#5b6573}.support-muted{color:#6c757d;font-size:13px}.support-empty-state,.support-filter-empty{padding:54px 20px}.support-empty-state .btn{margin-top:18px}.support-filter-empty{padding:36px 20px}.support-row-actions{display:flex;align-items:center;justify-content:flex-end;gap:6px}.support-row-actions form{margin:0}@media(max-width:1100px){.support-stats{grid-template-columns:repeat(2,minmax(150px,1fr))}.support-card-header{display:block}.support-filters{margin-top:12px;min-width:0}}@media(max-width:640px){.support-page-header{display:block}.support-header-actions{margin-top:12px}.support-stats{grid-template-columns:1fr}.support-filters{display:block}.support-filters .form-control+.form-control{margin-top:8px}.support-row-actions{display:block}.support-row-actions form{margin-top:5px}}
</style>
<script>
(function(){
    var search=document.getElementById('support-search');
    var status=document.getElementById('support-status-filter');
    var rows=Array.prototype.slice.call(document.querySelectorAll('[data-support-row]'));
    var empty=document.getElementById('support-filter-empty');
    var scope=<?= json_encode($scope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var signature=<?= json_encode($supportQueueSignature, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var pollInterval=Math.max(2000,<?= (int)($support_poll_interval_ms ?? 4000) ?>);
    var polling=false;

    function applyFilters(){
        if(!search)return;
        var query=(search.value||'').trim().toLowerCase();
        var selected=status?(status.value||''):'';
        var visible=0;
        rows.forEach(function(row){var show=(!query||(row.getAttribute('data-search')||'').indexOf(query)!==-1)&&(!selected||row.getAttribute('data-status')===selected);row.style.display=show?'':'none';if(show)visible++;});
        if(empty)empty.hidden=visible!==0;
    }
    if(search)search.addEventListener('input',applyFilters);
    if(status)status.addEventListener('change',applyFilters);

    function updateCounts(counts){
        if(!counts)return;
        ['all','new','active','closed'].forEach(function(key){var node=document.querySelector('[data-support-count="'+key+'"]');if(node&&Object.prototype.hasOwnProperty.call(counts,key))node.textContent=String(counts[key]);});
    }
    async function pollQueue(){
        if(polling||document.hidden)return;
        polling=true;
        try{
            var url='?page=support&action=queuePoll&scope='+encodeURIComponent(scope)+'&_='+(Date.now());
            var response=await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'},cache:'no-store'});
            if(!response.ok)return;
            var payload=await response.json();
            if(!payload||payload.ok!==true)return;
            updateCounts(payload.counts||{});
            if(String(payload.signature||'')!==signature){window.location.reload();}
        }catch(error){/* Следующая попытка обновления выполнится автоматически. */}
        finally{polling=false;}
    }
    document.addEventListener('visibilitychange',function(){if(!document.hidden)pollQueue();});
    window.setInterval(pollQueue,pollInterval);
    window.setTimeout(pollQueue,900);
})();
</script>
