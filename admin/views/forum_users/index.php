<?php $forum_users = $forum_users ?? []; ?>

<div class="card">
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Пользователь</th>
                    <th>Email</th>
                    <th>Тем</th>
                    <th>Сообщений</th>
                    <th>Предупреждений</th>
                    <th>Бан</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($forum_users)): ?>
                <tr><td colspan="7" style="text-align:center; color:#6b7280;">Пользователи не найдены.</td></tr>
                <?php endif; ?>
                <?php foreach ($forum_users as $user): ?>
                <tr>
                    <td><?= (int)$user['id'] ?></td>
                    <td>
                        <div class="forum-admin-user">
                            <?php if (!empty($user['avatar_url'])): ?>
                            <img class="forum-admin-user__avatar" src="<?= htmlspecialchars((string)$user['avatar_url']) ?>" alt="" loading="lazy">
                            <?php else: ?>
                            <span class="forum-admin-user__avatar forum-admin-user__avatar--fallback"><?= htmlspecialchars((string)($user['avatar_initial'] ?? '?')) ?></span>
                            <?php endif; ?>
                            <div>
                                <strong><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></strong>
                                <?php if (!empty($user['name']) && (string)$user['name'] !== (string)($user['username'] ?? '')): ?>
                                <small><?= htmlspecialchars((string)$user['name']) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td><?= htmlspecialchars((string)($user['email'] ?? '')) ?></td>
                    <td><?= (int)($user['forum_topics_count'] ?? 0) ?></td>
                    <td><?= (int)($user['forum_posts_count'] ?? 0) ?></td>
                    <td><?= (int)($user['forum_warnings_count'] ?? 0) ?></td>
                    <td><?= !empty($user['forum_active_ban']) ? '<span class="badge badge-danger">активен</span>' : '<span class="badge badge-success">нет</span>' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
.forum-admin-user {
    display:flex;
    align-items:center;
    gap:10px;
    min-width:190px;
}
.forum-admin-user__avatar {
    width:34px;
    height:34px;
    flex:0 0 34px;
    border-radius:50%;
    object-fit:cover;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#e2e8f0;
    color:#334155;
    font-weight:700;
}
.forum-admin-user__avatar--fallback {
    border:1px solid #cbd5e1;
}
.forum-admin-user small {
    display:block;
    margin-top:2px;
    color:#6b7280;
}
</style>
