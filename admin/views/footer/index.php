<?php
$sections = $sections ?? [];
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$footerShell = is_array($footerShell ?? null) ? $footerShell : [];
$activeTemplate = (string)($activeTemplate ?? 'default');
$footerBrand = is_array($footerBrand ?? null) ? $footerBrand : \Enix\Modules\FooterBrandSettings::fromConfig([]);
$footerBrandNetworks = is_array($footerBrandNetworks ?? null) ? $footerBrandNetworks : \Enix\Modules\FooterBrandSettings::networks();
$footerActiveSectionCount = (int)($footerActiveSectionCount ?? 0);
$footerSocialRows = array_values((array)($footerBrand['socials'] ?? []));
while (count($footerSocialRows) < 3) { $footerSocialRows[] = ['network' => ['telegram', 'vk', 'youtube'][count($footerSocialRows)] ?? 'link', 'url' => '', 'label' => '']; }
$footerLogoValue = (string)($footerBrand['logo_path'] ?? '') === \Enix\Modules\FooterBrandSettings::DEFAULT_LOGO ? '' : (string)($footerBrand['logo_path'] ?? '');
$fbCheck = static fn(string $key): string => !empty($footerBrand[$key]) ? 'checked' : '';
$fbEsc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
if (isset($_GET['saved'])) $message = 'Секция сохранена';
if (isset($_GET['deleted'])) $message = 'Секция удалена';
if (isset($_GET['reset'])) $message = 'Футер полностью очищен. Все секции удалены. Вы можете создать новые секции начиная с нуля.';
?>

<?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($message !== ''): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<div class="card footer-geometry-card">
    <div class="card-header">
        <h3>Геометрия футера</h3>
        <p>Секции ниже отвечают за содержимое. Эта панель управляет только высотой, шириной и сеткой текущего шаблона <code><?= htmlspecialchars($activeTemplate) ?></code>.</p>
    </div>
    <form method="post" id="footer-geometry-form" class="card-body footer-geometry-grid">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <input type="hidden" name="footer_layout_action" value="save_geometry">
        <input type="hidden" name="footer_shell_json" id="footer-shell-json">
        <label>Режим
            <select class="form-control" data-footer-shell="mode">
                <option value="classic" <?= (($footerShell['mode'] ?? 'classic') === 'classic') ? 'selected' : '' ?>>Классический</option>
                <option value="composer" <?= (($footerShell['mode'] ?? 'classic') === 'composer') ? 'selected' : '' ?>>Управляемая геометрия</option>
            </select>
        </label>
        <label>Высота
            <select class="form-control" data-footer-shell="height">
                <?php foreach (['compact'=>'Узкий','normal'=>'Обычный','high'=>'Высокий','custom'=>'Произвольный'] as $key=>$label): ?>
                <option value="<?= $key ?>" <?= (($footerShell['height'] ?? 'normal') === $key) ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Минимальная высота, px<input class="form-control" data-footer-shell="min_height" type="number" min="0" max="640" value="<?= (int)($footerShell['min_height'] ?? 0) ?>"></label>
        <label>Ширина
            <select class="form-control" data-footer-shell="width">
                <?php foreach (['boxed'=>'В контейнере','wide'=>'Широкая','full'=>'На всю ширину'] as $key=>$label): ?>
                <option value="<?= $key ?>" <?= (($footerShell['width'] ?? 'boxed') === $key) ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Колонок
            <select class="form-control" data-footer-shell="columns">
                <?php foreach (['auto'=>'Автоматически','1'=>'1','2'=>'2','3'=>'3','4'=>'4','5'=>'5','6'=>'6','8'=>'8'] as $key=>$label): ?>
                <option value="<?= $key ?>" <?= ((string)($footerShell['columns'] ?? 'auto') === (string)$key) ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Интервал, px<input class="form-control" data-footer-shell="gap" type="number" min="0" max="80" value="<?= (int)($footerShell['gap'] ?? 24) ?>"></label>
        <label>Отступ сверху/снизу, px<input class="form-control" data-footer-shell="padding_y" type="number" min="0" max="140" value="<?= (int)($footerShell['padding_y'] ?? 28) ?>"></label>
        <div class="footer-geometry-actions"><button class="btn btn-primary" type="submit">Сохранить геометрию</button><a class="btn btn-secondary" href="?page=templates&action=builder">Открыть полный конструктор</a></div>
    </form>
</div>

<div class="card footer-brand-card">
    <div class="card-header">
        <h3>Фирменный блок, соцсети и нижняя строка</h3>
        <p>Левая часть футера (эмблема, название, пиктограммы соцсетей) и нижняя строка (copyright, ссылка на Enix Platform, метрики). Навигационные колонки — это секции ниже, коды счётчиков — в <a href="?page=settings#seo">Настройки → SEO → слоты счётчиков</a>.</p>
    </div>
    <form method="post" class="card-body footer-brand-form">
        <input type="hidden" name="csrf_token" value="<?= $fbEsc($csrf_token ?? '') ?>">
        <input type="hidden" name="footer_layout_action" value="save_brand">

        <fieldset class="footer-brand-group">
            <legend>Эмблема и название</legend>
            <label class="custom-checkbox"><input type="checkbox" name="show_logo" value="1" <?= $fbCheck('show_logo') ?>><span>Показывать эмблему</span></label>
            <label>Файл эмблемы <small>путь от корня сайта или URL; пусто — оригинальная эмблема ENIXCMS</small>
                <input class="form-control" type="text" name="logo_path" maxlength="500" value="<?= $fbEsc($footerLogoValue) ?>" placeholder="<?= $fbEsc(\Enix\Modules\FooterBrandSettings::DEFAULT_LOGO) ?>">
            </label>
            <label class="custom-checkbox"><input type="checkbox" name="show_title" value="1" <?= $fbCheck('show_title') ?>><span>Показывать название</span></label>
            <div class="footer-brand-pair">
                <label>Название, первая часть (фирменный синий)<input class="form-control" type="text" name="title_primary" maxlength="24" value="<?= $fbEsc($footerBrand['title_primary'] ?? 'ENIX') ?>"></label>
                <label>Вторая часть (белый)<input class="form-control" type="text" name="title_secondary" maxlength="24" value="<?= $fbEsc($footerBrand['title_secondary'] ?? 'CMS') ?>"></label>
            </div>
        </fieldset>

        <fieldset class="footer-brand-group">
            <legend>Социальные сети</legend>
            <label class="custom-checkbox"><input type="checkbox" name="show_socials" value="1" <?= $fbCheck('show_socials') ?>><span>Показывать пиктограммы</span></label>
            <p class="footer-brand-hint">Пиктограмма выводится только для заполненной ссылки. Макет рассчитан на три сети; можно до шести.</p>
            <div class="footer-social-rows" id="footer-social-rows">
                <?php foreach ($footerSocialRows as $socialRow): ?>
                <div class="footer-social-row">
                    <select class="form-control" name="social_network[]">
                        <?php foreach ($footerBrandNetworks as $networkKey => $network): ?>
                        <option value="<?= $fbEsc($networkKey) ?>" <?= (string)($socialRow['network'] ?? '') === (string)$networkKey ? 'selected' : '' ?>><?= $fbEsc($network['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input class="form-control" type="text" name="social_url[]" maxlength="500" value="<?= $fbEsc($socialRow['url'] ?? '') ?>" placeholder="https://t.me/канал">
                    <input class="form-control" type="text" name="social_label[]" maxlength="60" value="<?= $fbEsc(($socialRow['label'] ?? '') === ($footerBrandNetworks[$socialRow['network'] ?? 'link']['label'] ?? '') ? '' : ($socialRow['label'] ?? '')) ?>" placeholder="Подсказка (необязательно)">
                    <button type="button" class="btn btn-secondary footer-social-remove" aria-label="Убрать строку">×</button>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-secondary" id="footer-social-add">+ Ещё ссылка</button>
        </fieldset>

        <fieldset class="footer-brand-group">
            <legend>Нижняя строка</legend>
            <label class="custom-checkbox"><input type="checkbox" name="show_copyright" value="1" <?= $fbCheck('show_copyright') ?>><span>Показывать copyright</span></label>
            <label>Владелец в copyright <small>пусто — название сайта из настроек; год подставляется автоматически</small>
                <input class="form-control" type="text" name="copyright_owner" maxlength="160" value="<?= $fbEsc($footerBrand['copyright_owner'] ?? '') ?>">
            </label>
            <label class="custom-checkbox"><input type="checkbox" name="show_powered" value="1" <?= $fbCheck('show_powered') ?>><span>Показывать «Работает на Enix Platform»</span></label>
            <div class="footer-brand-pair">
                <label>Текст ссылки<input class="form-control" type="text" name="powered_label" maxlength="60" value="<?= $fbEsc($footerBrand['powered_label'] ?? 'Enix Platform') ?>"></label>
                <label>Адрес ссылки<input class="form-control" type="text" name="powered_url" maxlength="500" value="<?= $fbEsc($footerBrand['powered_url'] ?? '') ?>" placeholder="https://…"></label>
            </div>
            <label class="custom-checkbox"><input type="checkbox" name="show_metrics" value="1" <?= $fbCheck('show_metrics') ?>><span>Показывать метрики (три слота счётчиков)</span></label>
        </fieldset>

        <div class="footer-brand-actions"><button class="btn btn-primary" type="submit">Сохранить</button></div>
    </form>
</div>

<div class="card footer-columns-card">
    <div class="card-header">
        <h3>Навигационные колонки</h3>
        <p>По макету справа стоят четыре равные колонки: каждая колонка — одна активная секция типа «Ссылки» (заголовок + пункты). Сейчас активных секций: <b><?= $footerActiveSectionCount ?></b><?= $footerActiveSectionCount > 4 ? ' — пятая и следующие перейдут на новую строку' : '' ?>.</p>
    </div>
    <form method="post" class="card-body footer-columns-seed" onsubmit="return confirm('Создать четыре колонки по макету (О проекте, Разделы, Сообщество, Платформа)? Уже существующие секции не изменятся.');">
        <input type="hidden" name="csrf_token" value="<?= $fbEsc($csrf_token ?? '') ?>">
        <input type="hidden" name="footer_layout_action" value="seed_mockup_columns">
        <button class="btn btn-secondary" type="submit">Создать 4 колонки по макету</button>
        <span>Ссылки ведут на разделы платформы (категории, теги, форум, обратная связь, поддержка, RSS) и на статические страницы <code>page/…</code> — после создания поправьте их в «Изменить».</span>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h3>Секции футера</h3>
        <p style="color:#6b7280; font-size:0.9em;">Позиция задаёт порядок секций справа налево: <b>0</b> выводится первой справа, следующие номера размещаются левее и при необходимости переходят на новый ряд. В режиме управляемой геометрии можно выбрать до восьми колонок в одном ряду.</p>
    </div>

    <div class="card-body footer-generator-toolbar">
        <a href="?page=footer&action=create" class="btn btn-primary footer-generator-btn">+ Добавить секцию</a>
        <form method="post" action="?page=footer&action=reset_defaults" class="footer-generator-reset-form" onsubmit="return confirm('Очистить все секции футера? Это удалит все текущие секции и оставит пустой footer. Вы сможете создать новые секции с нуля.');">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <button type="submit" class="btn footer-generator-btn footer-generator-btn-beige">🗑️ Очистить все</button>
        </form>
        <span class="footer-generator-note">При чистой установке футер пуст. Создавайте любое число секций: позиция 0 идёт первой справа, остальные сортируются по возрастанию. Сетка футера поддерживает 1–8 колонок и адаптивное сворачивание.</span>
    </div>

    <?php if (empty($sections)): ?>
    <div class="card-body">
        <div class="empty-state" style="padding:40px 10px; text-align:center;">
            <div class="icon">🔨</div>
            <h3>Секции не найдены</h3>
            <p>Создайте первую секцию для управления содержимым футера.</p>
            <a href="?page=footer&action=create" class="btn btn-primary">Создать секцию</a>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>Название</th>
                    <th>Ключ</th>
                    <th style="width:100px;">Тип</th>
                    <th style="width:80px;">Позиция</th>
                    <th style="width:80px;">Статус</th>
                    <th style="width:200px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sections as $section): ?>
                <tr>
                    <td><?= (int)$section['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)$section['title']) ?></strong>
                    </td>
                    <td><code><?= htmlspecialchars((string)$section['key']) ?></code></td>
                    <td>
                        <?php
                        $types = ['links' => 'Ссылки', 'text' => 'Текст', 'custom' => 'HTML'];
                        echo $types[$section['content_type']] ?? $section['content_type'];
                        ?>
                    </td>
                    <td><?= (int)$section['position'] ?></td>
                    <td>
                        <span class="badge <?= !empty($section['is_active']) ? 'badge-success' : 'badge-warning' ?>">
                            <?= !empty($section['is_active']) ? 'Активна' : 'Неактивна' ?>
                        </span>
                    </td>
                    <td>
                        <div class="table-actions">
                            <a href="?page=footer&action=edit&id=<?= (int)$section['id'] ?>" class="badge-action badge-action-edit">Изменить</a>
                            <form method="post" action="?page=footer&action=delete&id=<?= (int)$section['id'] ?>" style="display:inline; margin:0;" onsubmit="return confirm('Удалить секцию?')">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button type="submit" class="badge-action badge-action-delete">Удалить</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>


<script>
(function(){
 const rows=document.getElementById('footer-social-rows'); const add=document.getElementById('footer-social-add');
 if(rows&&add){
   const sync=function(){ add.disabled=rows.children.length>=<?= (int)\Enix\Modules\FooterBrandSettings::MAX_SOCIALS ?>; };
   rows.addEventListener('click',function(e){ const b=e.target.closest('.footer-social-remove'); if(!b)return; const row=b.closest('.footer-social-row'); if(rows.children.length>1){row.remove();}else{row.querySelectorAll('input').forEach(function(i){i.value='';});} sync(); });
   add.addEventListener('click',function(){ const row=rows.lastElementChild.cloneNode(true); row.querySelectorAll('input').forEach(function(i){i.value='';}); row.querySelector('select').value='link'; rows.appendChild(row); sync(); });
   sync();
 }
})();
(function(){
 const form=document.getElementById('footer-geometry-form'); if(!form)return;
 form.addEventListener('submit',function(){
   const footer={}; document.querySelectorAll('[data-footer-shell]').forEach(function(el){footer[el.dataset.footerShell]=el.type==='number'?Number(el.value):el.value;});
   document.getElementById('footer-shell-json').value=JSON.stringify({footer:footer});
 });
})();
</script>

<style>
.footer-brand-card,.footer-columns-card{margin-bottom:14px}
.footer-brand-card .card-header p,.footer-columns-card .card-header p{color:#64748b;margin:4px 0 0}
.footer-brand-form{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.35fr) minmax(0,1fr);gap:14px;align-items:start}
.footer-brand-group{display:grid;gap:10px;margin:0;padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;min-width:0}
.footer-brand-group legend{padding:0 6px;font-weight:700}
.footer-brand-group label{display:grid;gap:4px;font-size:.9em;margin:0}
.footer-brand-group label small,.footer-brand-hint{color:#64748b;font-size:.85em;margin:0}
.footer-brand-group .custom-checkbox{display:flex;align-items:center;gap:8px}
.footer-brand-pair{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.footer-social-rows{display:grid;gap:8px}
.footer-social-row{display:grid;grid-template-columns:minmax(128px,1fr) minmax(0,1.7fr) 34px;gap:6px;align-items:center;padding-bottom:8px;border-bottom:1px dashed #e5e7eb}
.footer-social-row input[name="social_label[]"]{grid-column:1/3}
.footer-social-row .footer-social-remove{grid-column:3;grid-row:1}
.footer-social-remove{min-width:0;padding:0;height:34px}
.footer-brand-actions{grid-column:1/-1;display:flex;justify-content:flex-end}
.footer-columns-seed{display:flex;flex-wrap:wrap;gap:12px;align-items:center;color:#64748b;font-size:.9em}
@media(max-width:1180px){.footer-brand-form{grid-template-columns:1fr 1fr}}
@media(max-width:760px){.footer-brand-form{grid-template-columns:1fr}.footer-social-row{grid-template-columns:1fr 34px}.footer-social-row input,.footer-social-row select{grid-column:1}.footer-brand-pair{grid-template-columns:1fr}}
.footer-geometry-card{margin-bottom:14px}.footer-geometry-card .card-header p{color:#64748b;margin:4px 0 0}.footer-geometry-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end}.footer-geometry-grid label{display:grid;gap:5px;color:#475569;font-size:.84rem}.footer-geometry-actions{display:flex;gap:8px;align-items:center;grid-column:span 2}.footer-generator-toolbar {
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
    border-bottom:1px solid #e5e7eb;
}
.footer-generator-reset-form { margin:0; }
.footer-generator-btn {
    min-width:194px;
    height:38px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:0 18px;
    line-height:1;
    white-space:nowrap;
}
.footer-generator-btn-beige {
    background:#e8dcc9;
    color:#604a2b;
    border:1px solid #d6c5aa;
}
.footer-generator-btn-beige:hover {
    background:#ddccb2;
    color:#4f3b21;
}
.footer-generator-note { color:#64748b;font-size:.9em; }
.table-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }

/* Badge-style action buttons */
.badge-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.85em;
    font-weight: 500;
    border: 1px solid;
    cursor: pointer;
    transition: all 0.2s;
    text-decoration: none;
    margin: 0;
    background: none;
    min-width: 90px;
    height: 28px;
}

.badge-action-edit {
    background-color: #fff3e0;
    color: #f57c00;
    border-color: #f57c00;
}

.badge-action-edit:hover {
    background-color: #ffe0b2;
}

.badge-action-delete {
    background-color: #ffebee;
    color: #c62828;
    border-color: #c62828;
}

.badge-action-delete:hover {
    background-color: #ffcdd2;
}

@media (max-width: 980px) {
    .footer-geometry-grid { grid-template-columns:1fr 1fr; } .footer-geometry-actions{grid-column:1/-1;}
    .table-actions { flex-direction: column; }
    .footer-generator-btn { min-width:100%; }
    .footer-generator-reset-form { width:100%; }
}
@media (max-width:620px){.footer-geometry-grid{grid-template-columns:1fr}.footer-geometry-actions{flex-direction:column;align-items:stretch}.footer-geometry-actions .btn{width:100%}}
</style>
