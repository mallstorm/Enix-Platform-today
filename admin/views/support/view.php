<?php if (empty($conversation)): ?>
<div class="alert alert-error">Обращение не найдено.</div>
<?php else:
$status = (string)($conversation['status'] ?? '');
$closed = in_array($status, ['closed','archived','spam'], true);
$retentionDays = (int)($support_retention_days ?? 30);
?>
<div class="table-actions support-view-actions">
    <a class="btn btn-secondary" href="?page=support&scope=<?= $closed ? 'closed' : 'active' ?>">← К списку</a>
    <?php if (!$closed): ?>
    <form method="post" action="?page=support&action=assign&id=<?= (int)$conversation['id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <button class="btn btn-secondary">Принять</button>
    </form>
    <form method="post" action="?page=support&action=close&id=<?= (int)$conversation['id'] ?>" onsubmit="return confirm('Завершить диалог? Он исчезнет из активной очереди и переместится в архив.');">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <button class="btn btn-secondary">Завершить диалог</button>
    </form>
    <?php else: ?>
    <form method="post" action="?page=support&action=delete&id=<?= (int)$conversation['id'] ?>" onsubmit="return confirm('Удалить диалог, сообщения и прикреплённые скриншоты навсегда? Восстановить данные будет невозможно.');">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <button class="btn btn-danger">Удалить навсегда</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($closed): ?>
<div class="alert alert-info">Диалог завершён и находится в архиве. Новые ответы отключены. <?= $retentionDays > 0 ? 'Автоматическое удаление — через '.(int)$retentionDays.' дн. после завершения.' : 'Автоматическое удаление отключено.' ?></div>
<?php endif; ?>
<div class="support-visitor-card"><b>Посетитель:</b> <?= htmlspecialchars((string)($conversation['visitor_name'] ?? '')) ?> · <?= htmlspecialchars((string)($conversation['visitor_phone'] ?? '')) ?> · <?= htmlspecialchars((string)($conversation['visitor_email'] ?? '')) ?></div>
<div class="support-live-row"><span class="support-live-dot" aria-hidden="true"></span><span>Переписка обновляется автоматически</span></div>
<div class="support-thread" data-support-thread>
    <?php foreach (($messages ?? []) as $m): $visitor=(string)($m['sender_type']??'')==='visitor'; ?>
    <div class="support-thread-msg <?= $visitor ? 'is-visitor' : 'is-support' ?>" data-support-message-id="<?= (int)($m['id'] ?? 0) ?>">
        <b><?= htmlspecialchars($visitor ? (string)$m['sender_name'] : 'support') ?></b>
        <span><?= nl2br(htmlspecialchars((string)$m['body'])) ?></span>
        <?php if (!empty($m['attachments'])): ?>
        <div class="support-admin-gallery">
            <?php foreach ((array)$m['attachments'] as $attachment): $url='?page=support&action=attachment&id='.(int)($attachment['id']??0); ?>
            <button class="support-admin-thumb" type="button" data-support-admin-image="<?= htmlspecialchars($url) ?>" aria-label="Открыть скриншот">
                <img src="<?= htmlspecialchars($url) ?>" alt="Прикреплённый скриншот" loading="lazy">
            </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <small><?= htmlspecialchars((string)$m['created_at']) ?></small>
    </div>
    <?php endforeach; ?>
</div>
<?php if (!$closed): ?>
<form class="support-reply-form" data-support-reply-form method="post" action="?page=support&action=reply&id=<?= (int)$conversation['id'] ?>">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <textarea class="form-control" name="message" required rows="4" placeholder="Введите ответ посетителю..."></textarea>
    <button class="btn btn-primary">Отправить ответ</button>
</form>
<?php endif; ?>
<div class="support-admin-lightbox" data-support-admin-lightbox hidden><button type="button" data-support-admin-lightbox-close aria-label="Закрыть">×</button><span class="support-admin-lightbox-stage" data-support-admin-lightbox-stage><img data-support-admin-lightbox-image alt="Скриншот посетителя" title="Нажмите на изображение, чтобы переключить исходный размер"></span></div>
<style>
.support-view-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.support-view-actions form{margin:0}.support-visitor-card{margin-top:14px;padding:11px 13px;border:1px solid #e1e8f0;border-radius:10px;background:#fff}.support-live-row{display:flex;align-items:center;gap:7px;margin-top:12px;color:#64748b;font-size:12px}.support-live-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.14)}.support-thread{display:flex;flex-direction:column;gap:9px;margin:16px 0}.support-thread-msg{display:flex;width:clamp(320px,33vw,680px);max-width:78%;box-sizing:border-box;flex-direction:column;gap:5px;padding:10px 11px;border:1px solid #e5ebf4;border-radius:12px;background:#fff;box-shadow:0 2px 8px rgba(20,45,70,.04)}.support-thread-msg.is-visitor{align-self:flex-start;border-bottom-left-radius:4px;background:#f5f7fa}.support-thread-msg.is-support{align-self:flex-end;border-bottom-right-radius:4px;background:#eef7ff}.support-thread-msg span{white-space:pre-wrap}.support-thread-msg small{color:#6a7688}.support-admin-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:7px;margin-top:3px}.support-admin-thumb{overflow:hidden;border:1px solid #d4e1ec;border-radius:8px;padding:0;background:#fff;cursor:zoom-in}.support-admin-thumb img{display:block;width:100%;height:96px;object-fit:cover}.support-admin-lightbox{position:fixed;z-index:10000;inset:0;display:block;overflow:auto;padding:0;background:rgba(2,10,20,.92)}.support-admin-lightbox[hidden]{display:none!important}.support-admin-lightbox-stage{display:flex;box-sizing:border-box;width:max-content;min-width:100%;min-height:100%;align-items:center;justify-content:center}.support-admin-lightbox img{display:block;flex:0 0 auto;width:100vw;height:100vh;max-width:none;max-height:none;margin:auto;border-radius:0;box-shadow:none;object-fit:contain;cursor:zoom-in}.support-admin-lightbox.is-original-size{display:block}.support-admin-lightbox.is-original-size .support-admin-lightbox-stage{width:max-content;min-width:100%;min-height:100%;align-items:center;justify-content:center}.support-admin-lightbox.is-original-size img{width:auto;height:auto;max-width:none;max-height:none;margin:auto;object-fit:none;cursor:zoom-out}.support-admin-lightbox button{position:fixed;z-index:2;top:15px;right:20px;border:0;background:rgba(0,0,0,.35);color:#fff;cursor:pointer;font-size:44px;line-height:1;border-radius:50%;width:48px;height:48px}.support-reply-form textarea{margin-bottom:8px}@media (max-width:900px){.support-thread-msg{width:min(82%,520px);max-width:82%}}@media (max-width:560px){.support-thread-msg{width:92%;max-width:92%}}
</style>
<script>
(function(){
    const box=document.querySelector('[data-support-admin-lightbox]');
    const image=document.querySelector('[data-support-admin-lightbox-image]');
    const thread=document.querySelector('[data-support-thread]');
    const conversationId=<?= (int)$conversation['id'] ?>;
    const pollInterval=Math.max(2000,<?= (int)($support_poll_interval_ms ?? 4000) ?>);
    let lastMessageId=0;
    let polling=false;
    let stopped=false;

    document.querySelectorAll('[data-support-message-id]').forEach(function(node){
        lastMessageId=Math.max(lastMessageId,parseInt(node.getAttribute('data-support-message-id')||'0',10)||0);
    });

    function resetZoom(){if(box){box.classList.remove('is-original-size');box.scrollTop=0;box.scrollLeft=0;}}
    function closeLightbox(){if(image)image.removeAttribute('src');resetZoom();if(box)box.hidden=true;}
    function attachmentUrl(id){return '?page=support&action=attachment&id='+encodeURIComponent(String(id||0));}
    function makeAttachment(attachment){
        const url=attachmentUrl(attachment.id);
        const button=document.createElement('button');button.className='support-admin-thumb';button.type='button';button.setAttribute('data-support-admin-image',url);button.setAttribute('aria-label','Открыть скриншот');
        const img=document.createElement('img');img.src=url;img.alt='Прикреплённый скриншот';img.loading='lazy';button.appendChild(img);return button;
    }
    function appendMessage(message){
        if(!thread||!message)return;
        const id=parseInt(message.id||0,10)||0;
        if(id&&thread.querySelector('[data-support-message-id="'+id+'"]')){lastMessageId=Math.max(lastMessageId,id);return;}
        const visitor=String(message.sender_type||'')==='visitor';
        const item=document.createElement('div');item.className='support-thread-msg '+(visitor?'is-visitor':'is-support');item.setAttribute('data-support-message-id',String(id));
        const author=document.createElement('b');author.textContent=visitor?String(message.sender_name||'Посетитель'):'support';item.appendChild(author);
        const body=document.createElement('span');body.textContent=String(message.body||'');item.appendChild(body);
        if(Array.isArray(message.attachments)&&message.attachments.length){const gallery=document.createElement('div');gallery.className='support-admin-gallery';message.attachments.forEach(function(a){gallery.appendChild(makeAttachment(a));});item.appendChild(gallery);}
        const time=document.createElement('small');time.textContent=String(message.created_at||'');item.appendChild(time);
        thread.appendChild(item);lastMessageId=Math.max(lastMessageId,id);
        item.scrollIntoView({behavior:'smooth',block:'nearest'});
    }
    function markClosed(){
        stopped=true;
        const form=document.querySelector('[data-support-reply-form]');
        if(form){form.querySelectorAll('textarea,button').forEach(function(el){el.disabled=true;});form.setAttribute('aria-disabled','true');}
        if(!document.querySelector('[data-support-live-closed]')){const notice=document.createElement('div');notice.className='alert alert-info';notice.setAttribute('data-support-live-closed','1');notice.textContent='Диалог завершён. Новые ответы отключены. Обновите страницу, чтобы открыть архивные действия.';thread?.insertAdjacentElement('afterend',notice);}
    }
    async function poll(){
        if(stopped||polling||document.hidden)return;
        polling=true;
        try{
            const url='?page=support&action=poll&id='+encodeURIComponent(String(conversationId))+'&after_id='+encodeURIComponent(String(lastMessageId))+'&_='+(Date.now());
            const response=await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'},cache:'no-store'});
            if(!response.ok)return;
            const payload=await response.json();
            if(!payload||payload.ok!==true)return;
            (Array.isArray(payload.messages)?payload.messages:[]).forEach(appendMessage);
            lastMessageId=Math.max(lastMessageId,parseInt(payload.last_id||0,10)||0);
            if(payload.closed===true)markClosed();
        }catch(error){/* Временная ошибка сети не должна мешать оператору отвечать вручную. */}
        finally{polling=false;}
    }

    document.addEventListener('click',function(e){const button=e.target.closest('[data-support-admin-image]');if(!button||!box||!image)return;resetZoom();image.src=button.getAttribute('data-support-admin-image')||'';box.hidden=false;});
    image?.addEventListener('click',function(e){e.stopPropagation();box?.classList.toggle('is-original-size');});
    document.querySelector('[data-support-admin-lightbox-close]')?.addEventListener('click',closeLightbox);
    box?.addEventListener('click',function(e){if(e.target===box||e.target.matches?.('[data-support-admin-lightbox-stage]'))closeLightbox();});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&box&&!box.hidden)closeLightbox();});
    document.addEventListener('visibilitychange',function(){if(!document.hidden)poll();});
    window.setInterval(poll,pollInterval);
    window.setTimeout(poll,700);
})();
</script>
<?php endif; ?>
