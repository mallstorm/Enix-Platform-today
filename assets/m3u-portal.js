document.addEventListener('DOMContentLoaded',()=>{
  const q=document.querySelector('[data-m3u-filter]');
  if(q){q.addEventListener('input',()=>{const v=q.value.trim().toLowerCase();document.querySelectorAll('[data-m3u-channel]').forEach(x=>x.hidden=v!==''&&!String(x.dataset.search||'').includes(v));});}
  const n=document.querySelector('[data-m3u-selected]');const boxes=[...document.querySelectorAll('[data-m3u-check]')];
  const count=()=>{if(n)n.textContent=boxes.filter(x=>x.checked).length+' выбрано';};boxes.forEach(x=>x.addEventListener('change',count));count();
  document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy||'');b.textContent='Скопировано';}catch(e){window.prompt('Скопируйте ссылку:',b.dataset.copy||'');}}));
  const v=document.querySelector('[data-m3u-player]');if(!v)return;
  const src=v.dataset.streamUrl||'';const status=document.querySelector('[data-m3u-player-status]');let h=null;let ts=null;let fallback=false;
  const AUTO_PRIMARY_MODE='direct';let activeMode=AUTO_PRIMARY_MODE;
  const say=t=>{if(status)status.textContent=t;};
  const isHls=u=>/\.m3u8(?:[?#]|$)/i.test(u)||/(?:[?&](?:format|type|output)=)(?:m3u8|hls)(?:[&#]|$)/i.test(u);
  const isFlv=u=>/\.flv(?:[?#]|$)/i.test(u);const isTs=u=>/\.(?:ts|m2ts)(?:[?#]|$)/i.test(u)||/(?:[?&](?:format|type|output)=)(?:ts|mpegts|m2ts)(?:[&#]|$)/i.test(u);
  const stop=()=>{if(h){try{h.destroy();}catch(e){}h=null;}if(ts){try{ts.pause();}catch(e){}try{ts.unload();}catch(e){}try{ts.detachMediaElement();}catch(e){}try{ts.destroy();}catch(e){}ts=null;}try{v.pause();}catch(e){}v.removeAttribute('src');v.load();};
  const native=()=>{stop();activeMode=AUTO_PRIMARY_MODE;v.src=src;v.load();say('Прямое HTML5-подключение имеет приоритет. Нажмите Play.');return true;};
  const hls=()=>{stop();activeMode='hls';if(window.Hls&&window.Hls.isSupported()){h=new window.Hls({enableWorker:true,lowLatencyMode:true});h.loadSource(src);h.attachMedia(v);h.on(window.Hls.Events.MANIFEST_PARSED,()=>say('HLS fallback: manifest загружен. Нажмите Play.'));h.on(window.Hls.Events.ERROR,(_,d)=>{if(d&&d.fatal)say('HLS fallback: поток не открылся. Проверьте ограничения источника, codec и сегменты.');});return true;}if(v.canPlayType('application/vnd.apple.mpegurl')){activeMode='native-hls';v.src=src;v.load();say('Нативный HLS fallback подключён. Нажмите Play.');return true;}say('HLS fallback недоступен в этом браузере.');return false;};
  const mpegts=(type='mpegts')=>{stop();activeMode=type;if(!window.mpegts||typeof window.mpegts.createPlayer!=='function'||(typeof window.mpegts.isSupported==='function'&&!window.mpegts.isSupported())){say('MPEG-TS fallback недоступен в этом браузере.');return false;}try{ts=window.mpegts.createPlayer({type,isLive:true,cors:true,withCredentials:false,url:src},{enableWorker:true,enableStashBuffer:false,liveBufferLatencyChasing:true,liveBufferLatencyMaxLatency:3});ts.attachMediaElement(v);if(window.mpegts.Events&&window.mpegts.Events.ERROR){ts.on(window.mpegts.Events.ERROR,(a,b)=>say('mpegts.js fallback: поток не открылся ('+String(a||'ошибка')+' / '+String(b||'без деталей')+'). Проверьте ограничения источника.'));}ts.load();say('MPEG-TS fallback подключён через MediaSource. Нажмите Play.');return true;}catch(e){say('Не удалось инициализировать MPEG-TS fallback.');return false;}};
  // AUTO_PRIMARY_MODE: direct. Любой URL сначала подключается напрямую к стандартному HTML5 video.
  // Специализированный движок используется только как fallback после ошибки браузера.
  native();
  v.addEventListener('playing',()=>say('Воспроизведение запущено.'));
  v.addEventListener('waiting',()=>say('Плеер ожидает данные потока…'));
  v.addEventListener('error',()=>{if(activeMode===AUTO_PRIMARY_MODE&&!fallback){fallback=true;if(isHls(src)){say('Прямой HTML5 режим не сработал. Пробую HLS fallback…');setTimeout(hls,0);return;}if(isFlv(src)){say('Прямой HTML5 режим не сработал. Пробую FLV fallback…');setTimeout(()=>mpegts('flv'),0);return;}if(isTs(src)||window.mpegts){say('Прямой HTML5 режим не сработал. Пробую MPEG-TS fallback…');setTimeout(()=>mpegts('mpegts'),0);return;}}say('Браузер не смог воспроизвести поток. Проверьте формат, codec и ограничения источника.');});
});
