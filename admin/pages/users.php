<?php
// Только главный админ
if (empty($_SESSION['is_super_admin'])) {
    echo '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Недостаточно прав. Эта страница доступна только главному администратору.</div>';
    return;
}

// Роли
$rolesList = $db->fetchAll("SELECT id, name FROM DW_roles ORDER BY id");
$roleIdByName = [];
foreach ($rolesList as $r) {
    $roleIdByName[$r['name']] = (int)$r['id'];
}
$superAdminRoleId = $roleIdByName['super_admin'] ?? null;

$notice = null;
$noticeType = 'success';

// Обработка сохранения ролей
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $userId = (int)($_POST['user_id'] ?? 0);
    $selectedRoleIds = array_map('intval', $_POST['roles'] ?? []);
    $selectedRoleIds = array_values(array_unique($selectedRoleIds));

    if ($userId <= 0) {
        $noticeType = 'danger';
        $notice = 'Некорректный пользователь.';
    } elseif (empty($selectedRoleIds)) {
        $noticeType = 'danger';
        $notice = 'У пользователя должна быть хотя бы одна роль.';
    } else {
        // Защита от снятия super_admin с себя
        if ($superAdminRoleId && $userId === (int)($_SESSION['user_id'] ?? 0) && !in_array($superAdminRoleId, $selectedRoleIds, true)) {
            $selectedRoleIds[] = $superAdminRoleId;
        }

        // Защита от удаления последнего super_admin
        if ($superAdminRoleId && !in_array($superAdminRoleId, $selectedRoleIds, true)) {
            $hadSuper = $db->fetchOne(
                "SELECT 1 as ok FROM DW_user_roles WHERE user_id = ? AND role_id = ? LIMIT 1",
                [$userId, $superAdminRoleId]
            );
            if ($hadSuper) {
                $others = $db->fetchOne(
                    "SELECT COUNT(*) as cnt FROM DW_user_roles WHERE role_id = ? AND user_id <> ?",
                    [$superAdminRoleId, $userId]
                );
                if ((int)($others['cnt'] ?? 0) <= 0) {
                    $noticeType = 'danger';
                    $notice = 'Нельзя снять роль super_admin с последнего главного администратора.';
                }
            }
        }

        if (!$notice) {
            // Обновляем роли: удаляем старые и вставляем выбранные
            $db->delete('DW_user_roles', 'user_id = ?', [$userId]);
            foreach ($selectedRoleIds as $rid) {
                $db->query('INSERT INTO DW_user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $rid]);
            }

            // Если редактировали себя — обновим сессию
            if ($userId === (int)($_SESSION['user_id'] ?? 0)) {
                $rows = $db->fetchAll(
                    "SELECT r.name FROM DW_user_roles ur JOIN DW_roles r ON ur.role_id = r.id WHERE ur.user_id = ?",
                    [$userId]
                );
                $roles = array_values(array_map(fn($x) => $x['name'], $rows));
                $_SESSION['roles'] = $roles;
                $_SESSION['is_admin'] = in_array('admin', $roles, true) || in_array('super_admin', $roles, true);
                $_SESSION['is_super_admin'] = in_array('super_admin', $roles, true);
                $_SESSION['can_manage_orders'] = in_array('order_manager', $roles, true);
            }

            $noticeType = 'success';
            $notice = 'Роли успешно обновлены.';
        }
    }
}

// Пользователи + роли
$users = $db->fetchAll(
    "SELECT u.id, u.username, u.email, u.first_name, u.last_name
     FROM DW_users u
     ORDER BY u.id ASC"
);

$userRolesRows = $db->fetchAll(
    "SELECT ur.user_id, ur.role_id
     FROM DW_user_roles ur"
);

$userRoleIds = [];
foreach ($userRolesRows as $ur) {
    $uid = (int)$ur['user_id'];
    $rid = (int)$ur['role_id'];
    if (!isset($userRoleIds[$uid])) $userRoleIds[$uid] = [];
    $userRoleIds[$uid][] = $rid;
}

?>

<div class="section-header">
    <h2><i class="fas fa-user-cog"></i> Роли пользователей</h2>
    <div class="header-actions">
        <span class="text-muted">Роль order_manager открывает доступ только к разделу заказов</span>
    </div>
</div>

<?php if ($notice): ?>
    <div class="alert alert-<?= $noticeType ?>">
        <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($notice) ?>
    </div>
<?php endif; ?>

<div class="table-card dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Пользователь</th>
                    <th>Email</th>
                    <th>Роли</th>
                    <th width="220">Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u):
                $uid = (int)$u['id'];
                $current = $userRoleIds[$uid] ?? [];
                $fullName = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
            ?>
                <tr>
                    <td><?= $uid ?></td>
                    <td>
                        <strong><?= htmlspecialchars($fullName ?: $u['username']) ?></strong><br>
                        <small class="text-muted">@<?= htmlspecialchars($u['username']) ?></small>
                    </td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td>
                        <form method="POST" action="?page=users" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                            <?php foreach ($rolesList as $role):
                                $rid = (int)$role['id'];
                                $checked = in_array($rid, $current, true);
                                $disabled = false;
                                // Не даём снять super_admin с себя
                                if ($superAdminRoleId && $uid === (int)($_SESSION['user_id'] ?? 0) && $rid === (int)$superAdminRoleId) {
                                    $disabled = true;
                                }
                            ?>
                                <label style="display:inline-flex;align-items:center;gap:0.35rem;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:999px;padding:0.25rem 0.6rem;">
                                    <input type="checkbox" name="roles[]" value="<?= $rid ?>" <?= $checked ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?> >
                                    <span><?= htmlspecialchars($role['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                    </td>
                    <td>
                            <button type="submit" class="btn btn-primary" style="padding:8px 12px;">
                                <i class="fas fa-save"></i> Сохранить
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
