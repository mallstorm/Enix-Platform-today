<?php
$sections = $sections ?? [];
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$footerShell = is_array($footerShell ?? null) ? $footerShell : [];
$activeTemplate = (string)($activeTemplate ?? 'default');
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
 const form=document.getElementById('footer-geometry-form'); if(!form)return;
 form.addEventListener('submit',function(){
   const footer={}; document.querySelectorAll('[data-footer-shell]').forEach(function(el){footer[el.dataset.footerShell]=el.type==='number'?Number(el.value):el.value;});
   document.getElementById('footer-shell-json').value=JSON.stringify({footer:footer});
 });
})();
</script>

<style>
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
