<?php
$error=$error??'';$success=$success??'';$preview=$preview??[];$result=$result??[];$form=$form??[];
if (!$adapter): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php return; endif;
$kind=$adapter->sourceKind();
$labels=['categories'=>'Категории','users'=>'Пользователи','tags'=>'Теги','pages'=>'Статические страницы','posts'=>'Публикации','comments'=>'Комментарии','products'=>'Товары Marketplace','forum_sections'=>'Разделы форума','forum_topics'=>'Темы форума','forum_posts'=>'Сообщения форума','redirects'=>'Редиректы','post_category_links'=>'Связи с категориями','entity_extra_fields'=>'Дополнительные поля','copy_directories'=>'Каталоги для копирования','media_manifest'=>'Манифест изображений и файлов'];
$renderCopyDirectories = static function(array $directories, array $external = []): void {
    if (!$directories && !$external) return;
    ?>
    <div class="alert alert-warning" style="margin-top:16px;">
      <strong>После импорта перенесите файлы со старого сайта</strong>
      <p style="margin:8px 0 10px;">SQL-бэкап содержит адреса файлов, но не сами изображения и вложения. Скопируйте перечисленные каталоги в корень Enix Platform, сохранив структуру путей.</p>
      <?php if($directories): ?><ul style="margin-bottom:8px;"><?php foreach($directories as $dir): if(!is_array($dir)) continue; $source=(string)($dir['source_directory']??''); if($source==='') continue; ?>
        <li><code><?= htmlspecialchars($source) ?></code> → <code><?= htmlspecialchars((string)($dir['destination_directory']??$source)) ?></code>
          <?php if((int)($dir['detected_count']??0)>0): ?> — найдено ссылок: <?= (int)$dir['detected_count'] ?><?php else: ?> — стандартный каталог DLE, проверьте наличие вручную<?php endif; ?>
          <?php if(!empty($dir['nested_directories'])): ?><br><small>Вложенные каталоги: <?= htmlspecialchars(implode(', ', (array)$dir['nested_directories'])) ?></small><?php endif; ?>
          <?php if(!empty($dir['sample_paths'])): ?><br><small>Примеры: <?= htmlspecialchars(implode(', ', array_slice((array)$dir['sample_paths'],0,5))) ?></small><?php endif; ?>
        </li>
      <?php endforeach; ?></ul><?php endif; ?>
      <?php if($external): ?><p><strong>Внешние URL для ручной проверки:</strong></p><ul><?php foreach(array_slice($external,0,20) as $url): ?><li><code><?= htmlspecialchars((string)$url) ?></code></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
    <?php
};
?>
<a href="?page=import" class="btn btn-secondary" style="margin-bottom:18px;">← К списку источников</a>
<?php if($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if($success): ?><div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div><?php endif; ?>
<div class="card">
 <div class="card-header"><h3><?= htmlspecialchars($adapter->icon().' '.$adapter->label()) ?></h3></div>
 <div class="card-body">
   <p><?= htmlspecialchars($adapter->description()) ?></p>
   <?php if($adapter->key()==='dle'): ?><div class="alert alert-info">Для DLE импортёр поддерживает старые CP1251-дампы, несколько категорий у одной публикации, поля <code>xfields</code> и манифест таблиц <code>dle_images</code>, <code>dle_files</code>, <code>dle_static_files</code>. Сам SQL-бэкап не содержит бинарные файлы: каталог загрузок старого сайта нужно скопировать отдельно.</div><?php endif; ?>
   <div class="alert alert-warning">Перед финальным переносом создайте резервную копию Enix Platform. Загруженный SQL никогда не исполняется поверх рабочей базы: импортёр извлекает только разрешённые сущности. Пароли пользователей из внешней CMS не копируются.</div>
   <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token??'')) ?>">
    <?php if($kind==='sql_dump'): ?>
      <h4>Загрузите резервную копию базы данных</h4>
      <div class="form-group"><label>SQL-бэкап (.sql, .sql.gz или .zip)</label><input class="form-control" type="file" name="import_file" accept=".sql,.gz,.zip"></div>
      <div class="form-group" style="max-width:420px;"><label>Префикс таблиц</label><input class="form-control" name="db_prefix" value="<?= htmlspecialchars((string)($form['db_prefix']??$adapter->defaultPrefix())) ?>"><p class="form-hint">Обычно определяется автоматически. Оставьте предложенное значение либо укажите собственный префикс, если на старом сайте он изменён.</p></div>
      <input type="hidden" name="source_mode" id="source-mode" value="<?= htmlspecialchars((string)($form['source_mode']??'dump')) ?>">
      <details style="margin:16px 0 20px;padding:14px;border:1px solid #e0e4ea;border-radius:10px;">
        <summary style="cursor:pointer;font-weight:600;">Дополнительный профессиональный режим: подключение к внешней MySQL-базе</summary>
        <p class="form-hint">Используйте только при переносе очень большой базы внутри своей инфраструктуры. Для обычного переноса этот режим не нужен. Создайте отдельного пользователя MySQL с правами только SELECT.</p>
        <label class="custom-checkbox"><input type="checkbox" id="enable-db-mode" <?= (($form['source_mode']??'dump')==='database')?'checked':'' ?>> <span>Использовать подключение к внешней базе вместо SQL-файла</span></label>
        <div id="db-mode-fields" style="margin-top:12px;<?= (($form['source_mode']??'dump')==='database')?'':'display:none;' ?>">
          <div class="form-row"><div class="form-group"><label>Хост</label><input class="form-control" name="db_host" value="<?= htmlspecialchars((string)($form['db_host']??'localhost')) ?>"></div><div class="form-group"><label>Порт</label><input class="form-control" type="number" name="db_port" value="<?= (int)($form['db_port']??3306) ?>"></div></div>
          <div class="form-row"><div class="form-group"><label>База данных</label><input class="form-control" name="db_name" value="<?= htmlspecialchars((string)($form['db_name']??'')) ?>"></div><div class="form-group"><label>Пользователь только для чтения</label><input class="form-control" name="db_user" value="<?= htmlspecialchars((string)($form['db_user']??'')) ?>"></div></div>
          <div class="form-group"><label>Пароль</label><input class="form-control" type="password" name="db_pass"></div>
        </div>
      </details>
      <script>(function(){var c=document.getElementById('enable-db-mode'),m=document.getElementById('source-mode'),f=document.getElementById('db-mode-fields');if(!c)return;c.addEventListener('change',function(){m.value=c.checked?'database':'dump';f.style.display=c.checked?'block':'none';});})();</script>
    <?php else: ?>
      <div class="form-group"><label>Файл источника (<?= htmlspecialchars(implode(', ', $adapter->acceptedExtensions())) ?>)</label><input class="form-control" type="file" name="import_file"></div>
    <?php endif; ?>
    <div class="form-group" style="max-width:260px;"><label>Максимум записей одного типа</label><input class="form-control" type="number" name="limit" min="1" max="50000" value="<?= (int)($form['limit']??5000) ?>"></div>
    <h4>Разрешённые сущности</h4>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin-bottom:18px;">
      <?php foreach(['categories'=>'Категории','users'=>'Пользователи','tags'=>'Теги','posts'=>'Публикации','pages'=>'Страницы','comments'=>'Комментарии','products'=>'Товары Marketplace','forum_sections'=>'Разделы форума','forum_topics'=>'Темы форума','forum_posts'=>'Сообщения форума','redirects'=>'Редиректы','media_manifest'=>'Манифест изображений и файлов'] as $n=>$title): ?><label class="custom-checkbox"><input type="checkbox" name="import_<?= $n ?>" value="1" checked> <span><?= htmlspecialchars($title) ?></span></label><?php endforeach; ?>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;"><button class="btn btn-secondary" type="submit" name="preview_submit" value="1">Предпросмотр без записи</button><button class="btn btn-primary" type="submit" name="import_submit" value="1" onclick="return confirm('Запустить финальный импорт? Резервная копия Enix Platform уже создана?')">Импортировать</button></div>
   </form>
 </div>
</div>
<?php if(!empty($preview['summary'])): ?>
<div class="card" style="margin-top:20px;"><div class="card-header"><h3>Результат анализа</h3></div><div class="card-body">
<table class="data-table"><thead><tr><th>Сущность</th><th>Найдено</th></tr></thead><tbody><?php foreach($preview['summary'] as $key=>$value): ?><tr><td><?= htmlspecialchars($labels[$key]??$key) ?></td><td><?= (int)$value ?></td></tr><?php endforeach; ?></tbody></table>
<?php if(!empty($preview['warnings'])): ?><div class="alert alert-warning" style="margin-top:16px;"><strong>Предупреждения:</strong><ul><?php foreach($preview['warnings'] as $w): ?><li><?= htmlspecialchars((string)$w) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php $renderCopyDirectories((array)($preview['copy_directories']??[]),(array)($preview['metadata']['external_media_references']??[])); ?>
</div></div>
<?php endif; ?>
<?php if(!empty($result['stats'])): ?>
<div class="card" style="margin-top:20px;"><div class="card-header"><h3>Записано в Enix Platform</h3></div><div class="card-body"><table class="data-table"><tbody><?php foreach($result['stats'] as $key=>$value): ?><tr><td><?= htmlspecialchars($labels[$key]??$key) ?></td><td><?= (int)$value ?></td></tr><?php endforeach; ?></tbody></table><?php $renderCopyDirectories((array)($result['copy_directories']??[]),(array)($result['metadata']['external_media_references']??[])); ?><p style="margin-top:14px;"><a class="btn btn-secondary" href="?page=import&action=history">Открыть журнал и откат</a></p></div></div>
<?php endif; ?>
