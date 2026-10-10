<?php
$portfolios=is_array($portfolios??null)?$portfolios:[];
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$base=rtrim((string)($base_url??''),'/');
$flash=is_array($flash??null)?$flash:[];
?>
<link rel="stylesheet" href="<?=$h($base)?>/assets/showcase/algo_portfolio.css?v=2.1.0">
<section class="algo-wrap algo-onboarding-page">
  <a class="algo-back" href="<?=$h($base)?>/trading/accounts">← Мои счета</a>
  <div class="algo-account-head"><div><span class="algo-eyebrow">Read-only monitoring</span><h1>Подключить торговый счёт</h1><p class="algo-muted">Введите только инвестиционный пароль. Он используется для просмотра статистики и не разрешает торговые операции.</p></div><span class="algo-status">MT4 / MT5 · только чтение</span></div>
  <?php foreach($flash as $notice):?><div class="algo-notice algo-notice--<?=$h($notice['type']??'info')?>"><?=$h($notice['message']??'')?></div><?php endforeach;?>
  <div class="algo-onboarding-grid">
    <form method="post" class="algo-panel algo-connect-form" autocomplete="off" id="connect-account-form">
      <?=csrf_field()?>
      <div class="algo-section-head"><div><span class="algo-eyebrow">Шаг 1</span><h2>Данные счёта</h2></div></div>
      <label>Название счёта<input name="title" required maxlength="255" placeholder="Например, Skalper 5m"></label>
      <label>Портфолио<select name="portfolio_id"><option value="0">Без портфолио</option><?php foreach($portfolios as $portfolio):?><option value="<?=(int)($portfolio['id']??0)?>"><?=$h($portfolio['title']??'')?></option><?php endforeach;?></select></label>
      <label class="algo-check"><input type="checkbox" name="create_portfolio" value="1" id="create-portfolio-toggle"> Создать новое портфолио</label>
      <label id="new-portfolio-wrap" hidden>Название нового портфолио<input name="new_portfolio_title" maxlength="255" placeholder="Например, Скальпинг"></label>
      <label>Платформа<select name="platform" id="platform-select" required><option value="mt5">MetaTrader 5</option><option value="mt4">MetaTrader 4</option></select></label>
      <div class="algo-combobox"><label>Брокер<input id="broker-search" type="search" placeholder="Начните вводить название брокера" spellcheck="false" required></label><input type="hidden" name="broker_id" id="broker-id" required><div id="broker-results" class="algo-combobox-results" hidden></div></div>
      <label>Торговый сервер<select name="broker_server_id" id="server-select" required disabled><option value="">Сначала выберите брокера</option></select></label>
      <label>Номер торгового счёта<input name="account_login" required maxlength="191" inputmode="numeric" placeholder="Номер, выданный брокером"></label>
      <label>Инвестиционный пароль<input type="password" name="investor_password" required maxlength="512" autocomplete="new-password" placeholder="Investor password"></label>
      <div class="algo-readonly-note"><strong>Граница безопасности</strong><p>Master password вводить нельзя. Enix Platform ставит задачу на серверный read-only collector и после подключения отдельно проверяет отсутствие торговых прав.</p></div>
      <button class="algo-btn" type="submit">Подключить счёт</button>
    </form>
    <aside class="algo-panel algo-connect-aside">
      <span class="algo-eyebrow">Как это работает</span><h2>Подключение без лишних настроек</h2>
      <ol class="algo-progress algo-progress--compact"><li class="done">Выберите MT4 или MT5</li><li class="done">Найдите брокера в справочнике</li><li class="done">Выберите его торговый сервер</li><li>Введите номер счёта</li><li>Введите инвестиционный пароль</li><li>Дождитесь загрузки истории и статистики</li></ol>
      <div class="algo-readonly-note"><strong>Не нашли брокера или сервер?</strong><p>Отправьте запрос. Администратор проверит название сервера и добавит его в централизованный справочник.</p><a class="algo-btn algo-btn--ghost" href="#broker-request">Отправить запрос</a></div>
    </aside>
  </div>
  <section class="algo-panel" id="broker-request"><span class="algo-eyebrow">Broker registry</span><h2>Запросить добавление брокера или сервера</h2><form method="post" action="<?=$h($base)?>/trading/accounts/broker-request" class="algo-filter algo-registry-request"><?=csrf_field()?>
    <label>Название брокера<input name="broker_name" required maxlength="255"></label><label>Платформа<select name="platform"><option value="mt5">MT5</option><option value="mt4">MT4</option></select></label><label>Название сервера<input name="server_name" required maxlength="255" placeholder="Точно как в окне входа MetaTrader"></label><label>Сайт брокера<input name="broker_website" maxlength="1000" placeholder="https://"></label><label class="span-2">Комментарий<input name="comment" maxlength="4000" placeholder="Дополнительные сведения"></label><button class="algo-btn algo-btn--ghost" type="submit">Отправить на модерацию</button>
  </form></section>
</section>
<script>
(()=>{
 const base=<?=json_encode($base,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
 const platform=document.getElementById('platform-select'), query=document.getElementById('broker-search'), id=document.getElementById('broker-id'), results=document.getElementById('broker-results'), servers=document.getElementById('server-select');
 const toggle=document.getElementById('create-portfolio-toggle'), portfolioWrap=document.getElementById('new-portfolio-wrap');
 let timer=0, controller=null;
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
 function resetServers(){servers.innerHTML='<option value="">Сначала выберите брокера</option>';servers.disabled=true;}
 async function loadServers(brokerId){resetServers(); if(!brokerId)return; servers.innerHTML='<option value="">Загрузка серверов…</option>'; try{const r=await fetch(base+'/api/trading/onboarding/v1/servers?broker_id='+encodeURIComponent(brokerId)+'&platform='+encodeURIComponent(platform.value),{headers:{'Accept':'application/json'}}); const data=await r.json(); const rows=Array.isArray(data.items)?data.items:[]; servers.innerHTML='<option value="">Выберите торговый сервер</option>'+rows.map(x=>`<option value="${Number(x.id)||0}">${esc(x.name)}${x.environment&&x.environment!=='unknown'?' · '+esc(x.environment):''}${x.verified?' · проверен':' · не проверен'}${x.health_status&&x.health_status!=='unknown'?' · '+esc(x.health_status):''}${Number(x.tcp_latency_ms||0)>0?' · TCP '+Number(x.tcp_latency_ms)+' ms':''}${Number(x.terminal_ping_ms||0)>0?' · MT '+Number(x.terminal_ping_ms)+' ms':''}</option>`).join('');servers.disabled=!rows.length;}catch(e){servers.innerHTML='<option value="">Не удалось загрузить серверы</option>';servers.disabled=true;}}
 async function search(){const text=query.value.trim();id.value='';resetServers(); if(controller)controller.abort();controller=new AbortController(); try{const r=await fetch(base+'/api/trading/onboarding/v1/brokers?q='+encodeURIComponent(text)+'&platform='+encodeURIComponent(platform.value),{headers:{'Accept':'application/json'},signal:controller.signal});const data=await r.json();const rows=Array.isArray(data.items)?data.items:[];results.innerHTML=rows.length?rows.map(x=>`<button type="button" data-id="${Number(x.id)||0}" data-name="${esc(x.name)}"><strong>${esc(x.name)}</strong><small>${Number(x.servers_count)||0} серверов${x.verified?' · проверен':''}</small></button>`).join(''):'<p>Подходящих брокеров пока нет.</p>';results.hidden=false;}catch(e){if(e.name!=='AbortError'){results.hidden=true;}}}
 query.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(search,180)});query.addEventListener('focus',search);platform.addEventListener('change',()=>{id.value='';query.value='';results.hidden=true;resetServers()});results.addEventListener('click',e=>{const b=e.target.closest('button[data-id]');if(!b)return;id.value=b.dataset.id;query.value=b.dataset.name;results.hidden=true;loadServers(b.dataset.id)});document.addEventListener('click',e=>{if(!e.target.closest('.algo-combobox'))results.hidden=true});toggle.addEventListener('change',()=>{portfolioWrap.hidden=!toggle.checked});
})();
</script>
