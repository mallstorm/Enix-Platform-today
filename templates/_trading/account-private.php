<?php
$a = is_array($account ?? null) ? $account : [];
$status = is_array($status ?? null) ? $status : [];
$flash = is_array($flash ?? null) ? $flash : [];
$challenge = is_array($status['ownership_challenge'] ?? null) ? $status['ownership_challenge'] : [];
$challengeSecret = trim((string)($ownership_challenge_secret ?? ''));
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$s = (array)($a['stats'] ?? []);
$accountId = (int)($a['id'] ?? 0);
$challengeLabel = static function (string $value): string {
    return [
        'awaiting_password_change' => 'Ожидается временная смена investor password',
        'queued' => 'Проверка поставлена в очередь',
        'processing' => 'Collector проверяет read-only вход',
        'retry' => 'Нужна повторная попытка',
        'verified' => 'Владение подтверждено',
        'expired' => 'Challenge истёк',
        'failed' => 'Проверка завершилась ошибкой',
        'superseded' => 'Заменён новым challenge',
    ][$value] ?? ($value !== '' ? $value : 'Challenge ещё не создавался');
};
?>
<link rel="stylesheet" href="<?=$h($base)?>/assets/showcase/algo_portfolio.css?v=2.1.0">
<section class="algo-wrap algo-onboarding-page">
  <a class="algo-back" href="<?=$h($base)?>/trading/accounts">← Мои счета</a>
  <?php if (!$a): ?>
    <div class="algo-empty"><h1>Счёт не найден</h1><p>Запрошенный торговый счёт отсутствует или принадлежит другому пользователю.</p></div>
  <?php else: ?>
    <div class="algo-account-head">
      <div>
        <span class="algo-eyebrow">Private read-only account</span>
        <h1><?=$h($a['title'] ?? '')?></h1>
        <p class="algo-muted"><?=$h(strtoupper((string)($a['platform'] ?? '')))?> · <?=$h($a['account_login_masked'] ?? '')?> · <?=$h($status['broker']['name'] ?? '')?> · <?=$h($status['server']['name'] ?? '')?></p>
      </div>
      <span class="algo-status" id="account-sync-badge"><?=$h(!empty($status['completed']) ? 'Подключён · только чтение' : 'Подключаем счёт')?></span>
    </div>

    <?php foreach ($flash as $notice): ?>
      <div class="algo-notice algo-notice--<?=$h($notice['type'] ?? 'info')?>"><?=$h($notice['message'] ?? '')?></div>
    <?php endforeach; ?>

    <section class="algo-panel" id="account-sync-panel">
      <div class="algo-section-head">
        <div><span class="algo-eyebrow">Sync status</span><h2>Сбор статистики</h2></div>
        <small class="algo-muted" id="account-last-sync">Последнее обновление: <?=$h($status['last_sync_at'] ?: 'ещё не было')?></small>
      </div>
      <p class="algo-muted" id="account-connector-message"><?=$h($status['connector_message'] ?? 'Подключение поставлено в очередь.')?></p>
      <ol class="algo-progress" id="account-progress">
        <?php foreach ((array)($status['steps'] ?? []) as $step): ?>
          <li class="<?=$h($step['state'] ?? 'pending')?>" data-key="<?=$h($step['key'] ?? '')?>"><?=$h($step['label'] ?? '')?></li>
        <?php endforeach; ?>
      </ol>
      <div id="account-error" class="algo-notice algo-notice--error" <?=empty($status['failed']) ? 'hidden' : ''?>><?=$h($status['last_error_message'] ?? 'Подключение требует внимания.')?></div>
      <form method="post" action="<?=$h($base)?>/trading/accounts/<?=$accountId?>/retry" class="algo-inline-form">
        <?=csrf_field()?>
        <button class="algo-btn algo-btn--ghost" type="submit">Повторить синхронизацию</button>
      </form>
    </section>

    <section class="algo-kpis">
      <b>Баланс<span><?=$h($s['balance'] ?? '—')?></span></b>
      <b>Equity<span><?=$h($s['equity'] ?? '—')?></span></b>
      <b>Доходность<span><?=array_key_exists('gain', $s) ? $h($s['gain']).'%' : '—'?></span></b>
      <b>Max DD<span><?=array_key_exists('max_drawdown', $s) ? $h($s['max_drawdown']).'%' : '—'?></span></b>
      <b>Profit Factor<span><?=$h($s['profit_factor'] ?? '—')?></span></b>
      <b>Сделок<span><?=$h($s['trades_count'] ?? $s['deals'] ?? '—')?></span></b>
      <b>Открытых позиций<span><?=$h($s['open_positions'] ?? count((array)($a['positions'] ?? [])))?></span></b>
    </section>

    <section class="algo-panel" id="ownership-verification">
      <div class="algo-section-head">
        <div><span class="algo-eyebrow">Ownership verification</span><h2>Подтверждение владения счётом</h2></div>
        <span class="algo-status algo-status--neutral" id="ownership-badge"><?=$h(!empty($status['ownership_verified']) ? 'Подтверждено' : 'Не подтверждено')?></span>
      </div>
      <p class="algo-muted">Подтверждение выполняется отдельно от обычной синхронизации. Enix Platform создаёт временный challenge. Установите его на короткое время как <strong>инвестиционный пароль</strong> у брокера, запустите проверку и после подтверждения верните постоянный investor password. Master password не используется.</p>

      <?php if ($challengeSecret !== ''): ?>
        <div class="algo-challenge-secret">
          <strong>Скопируйте challenge сейчас. Повторно он не показывается.</strong>
          <code id="ownership-challenge-secret"><?=$h($challengeSecret)?></code>
          <button class="algo-btn algo-btn--ghost" type="button" id="copy-ownership-challenge">Скопировать</button>
        </div>
      <?php endif; ?>

      <dl class="algo-metric-list algo-metric-list--wide">
        <dt>Статус проверки</dt><dd id="ownership-challenge-status"><?=$h($challengeLabel((string)($challenge['status'] ?? '')))?></dd>
        <dt>Префикс challenge</dt><dd id="ownership-challenge-prefix"><?=$h($challenge['challenge_prefix'] ?? '—')?></dd>
        <dt>Действует до</dt><dd id="ownership-challenge-expires"><?=$h($challenge['expires_at'] ?? '—')?></dd>
        <dt>Попытки</dt><dd id="ownership-challenge-attempts"><?=(int)($challenge['attempts'] ?? 0)?></dd>
        <dt>Последняя ошибка</dt><dd id="ownership-challenge-error"><?=$h($challenge['last_error_message'] ?? '—')?></dd>
      </dl>

      <div class="algo-action-row">
        <form method="post" action="<?=$h($base)?>/trading/accounts/<?=$accountId?>/ownership/start" class="algo-inline-form">
          <?=csrf_field()?>
          <button class="algo-btn algo-btn--ghost" type="submit"><?=!empty($challenge) ? 'Выпустить новый challenge' : 'Создать challenge'?></button>
        </form>
        <form method="post" action="<?=$h($base)?>/trading/accounts/<?=$accountId?>/ownership/verify" class="algo-inline-form">
          <?=csrf_field()?>
          <button class="algo-btn" type="submit">Проверить read-only вход</button>
        </form>
      </div>
      <p class="algo-note">TCP health-check сервера и вход по investor password — разные проверки. Доступность endpoint не подтверждает владение счётом. Владение считается подтверждённым только после успешного read-only challenge.</p>
    </section>

    <section class="algo-panel">
      <div class="algo-section-head"><div><span class="algo-eyebrow">Live exposure</span><h2>Открытые позиции</h2></div></div>
      <?php if (!(array)($a['positions'] ?? [])): ?>
        <p class="algo-muted">Открытых позиций пока нет.</p>
      <?php else: ?>
        <div class="algo-table-wrap"><table><thead><tr><th>Инструмент</th><th>Тип</th><th>Объём</th><th>Цена открытия</th><th>Текущая цена</th><th>Прибыль</th></tr></thead><tbody>
        <?php foreach ((array)$a['positions'] as $p): ?><tr><td><?=$h($p['symbol'] ?? '')?></td><td><?=$h($p['side'] ?? '')?></td><td><?=$h($p['volume'] ?? '')?></td><td><?=$h($p['open_price'] ?? '')?></td><td><?=$h($p['current_price'] ?? '')?></td><td><?=$h($p['profit'] ?? '')?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>

    <section class="algo-panel">
      <div class="algo-section-head"><div><span class="algo-eyebrow">Security</span><h2>Доступ и безопасность</h2></div></div>
      <dl class="algo-metric-list">
        <dt>Режим подключения</dt><dd>Только чтение</dd>
        <dt>Read-only подтверждён</dt><dd id="readonly-verified"><?=!empty($status['readonly_verified']) ? 'Да' : 'Ожидает проверки'?></dd>
        <dt>Terminal ping</dt><dd id="terminal-ping"><?=(int)($status['terminal_ping_ms']??0)>0 ? (int)$status['terminal_ping_ms'].' ms' : 'Ожидает измерения'?></dd>
        <dt>Владение подтверждено</dt><dd id="ownership-verified"><?=!empty($status['ownership_verified']) ? 'Да' : 'Не проверено'?></dd>
        <dt>Master password</dt><dd>Не принимается CMS</dd>
      </dl>
      <form method="post" action="<?=$h($base)?>/trading/accounts/<?=$accountId?>/delete" class="algo-inline-form algo-danger-zone" onsubmit="return confirm('Удалить счёт из мониторинга?')">
        <?=csrf_field()?>
        <button class="algo-btn algo-btn--danger" type="submit">Удалить из мониторинга</button>
      </form>
    </section>

    <script>
    (()=>{
      const endpoint=<?=json_encode($base.'/trading/accounts/'.$accountId.'/status', JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
      const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
      const label=v=>({awaiting_password_change:'Ожидается временная смена investor password',queued:'Проверка поставлена в очередь',processing:'Collector проверяет read-only вход',retry:'Нужна повторная попытка',verified:'Владение подтверждено',expired:'Challenge истёк',failed:'Проверка завершилась ошибкой',superseded:'Заменён новым challenge'}[v]||(v||'Challenge ещё не создавался'));
      const text=(id,value)=>{const el=document.getElementById(id);if(el)el.textContent=value};
      const copy=document.getElementById('copy-ownership-challenge');
      if(copy)copy.addEventListener('click',async()=>{const code=document.getElementById('ownership-challenge-secret');if(!code)return;try{await navigator.clipboard.writeText(code.textContent||'');copy.textContent='Скопировано';}catch(e){copy.textContent='Скопируйте вручную';}});
      async function poll(){
        try{
          const r=await fetch(endpoint,{headers:{Accept:'application/json'}}), data=await r.json(), a=data.account||{}, c=a.ownership_challenge||{};
          const progress=document.getElementById('account-progress'); if(progress)progress.innerHTML=(a.steps||[]).map(x=>`<li class="${esc(x.state)}" data-key="${esc(x.key)}">${esc(x.label)}</li>`).join('');
          text('account-connector-message',a.connector_message||'');
          text('account-last-sync','Последнее обновление: '+(a.last_sync_at||'ещё не было'));
          text('readonly-verified',a.readonly_verified?'Да':'Ожидает проверки');
          text('terminal-ping',Number(a.terminal_ping_ms||0)>0?Number(a.terminal_ping_ms)+' ms':'Ожидает измерения');
          text('ownership-verified',a.ownership_verified?'Да':'Не проверено');
          text('ownership-badge',a.ownership_verified?'Подтверждено':'Не подтверждено');
          text('account-sync-badge',a.completed?'Подключён · только чтение':'Подключаем счёт');
          text('ownership-challenge-status',label(c.status||''));
          text('ownership-challenge-prefix',c.challenge_prefix||'—');
          text('ownership-challenge-expires',c.expires_at||'—');
          text('ownership-challenge-attempts',Number(c.attempts||0));
          text('ownership-challenge-error',c.last_error_message||'—');
          const err=document.getElementById('account-error');if(err){err.hidden=!a.failed;err.textContent=a.last_error_message||'Подключение требует внимания.';}
        }catch(e){}
        setTimeout(poll,5000);
      }
      setTimeout(poll,3000);
    })();
    </script>
  <?php endif; ?>
</section>
