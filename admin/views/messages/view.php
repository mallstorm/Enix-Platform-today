<?php
$error = $error ?? '';
$message = $message ?? null;
$thread = $thread ?? [];
?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<?php if ($message): ?>
<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Сообщение #<?= (int)$message['id'] ?></h3></div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:16px;">
            <div><strong>От:</strong> <?= htmlspecialchars((string)($message['from_name'] ?? 'Система')) ?></div>
            <div><strong>Кому:</strong> <?= htmlspecialchars((string)($message['to_name'] ?? 'Пользователь')) ?></div>
            <div><strong>Тема:</strong> <?= htmlspecialchars((string)($message['subject_label'] ?? 'Без темы')) ?></div>
            <div><strong>Дата:</strong> <?= htmlspecialchars((string)($message['created_at'] ?? '')) ?></div>
        </div>
        <div style="padding:14px 16px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;white-space:pre-wrap;line-height:1.65;"><?= htmlspecialchars((string)($message['content'] ?? '')) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Контекст переписки</h3></div>
    <div class="card-body" style="display:grid;gap:12px;">
        <?php if (empty($thread)): ?>
        <div style="color:#64748b;">Для этого сообщения не найдено других писем в цепочке.</div>
        <?php else: ?>
            <?php foreach ($thread as $row): ?>
            <article style="padding:12px 14px;border-radius:10px;border:1px solid #e2e8f0;background:<?= (int)$row['id'] === (int)$message['id'] ? '#eff6ff' : '#fff' ?>;">
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:6px;">
                    <strong><?= htmlspecialchars((string)($row['from_name'] ?? 'Система')) ?> → <?= htmlspecialchars((string)($row['to_name'] ?? 'Пользователь')) ?></strong>
                    <span style="color:#64748b;"><?= htmlspecialchars((string)($row['created_at'] ?? '')) ?></span>
                </div>
                <div style="font-weight:600;margin-bottom:6px;"><?= htmlspecialchars((string)($row['subject_label'] ?? 'Без темы')) ?></div>
                <div style="white-space:pre-wrap;line-height:1.6;"><?= htmlspecialchars((string)($row['content'] ?? '')) ?></div>
            </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
