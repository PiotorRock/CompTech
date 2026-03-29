<?php
// Список клиентов (пользователей) — доступно любому админу

$rows = $db->fetchAll(
    "SELECT u.id, u.username, u.email, u.first_name, u.last_name, u.created_at,
            (SELECT COUNT(*) FROM DW_orders o WHERE o.user_id = u.id) as orders_count,
            (SELECT MAX(created_at) FROM DW_orders o2 WHERE o2.user_id = u.id) as last_order_at,
            GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') as roles
     FROM DW_users u
     LEFT JOIN DW_user_roles ur ON ur.user_id = u.id
     LEFT JOIN DW_roles r ON r.id = ur.role_id
     GROUP BY u.id
     ORDER BY u.id ASC"
);
?>

<div class="section-header">
    <h2><i class="fas fa-users"></i> Клиенты</h2>
    <div class="header-actions">
        <?php if (!empty($_SESSION['is_super_admin'])): ?>
            <a href="?page=users" class="btn btn-outline">
                <i class="fas fa-user-cog"></i> Управление ролями
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="table-card dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Пользователь</th>
                    <th>Email</th>
                    <th>Роли</th>
                    <th>Заказов</th>
                    <th>Последний заказ</th>
                    <th>Регистрация</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $u):
                    $fullName = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                ?>
                <tr>
                    <td><?= (int)$u['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars($fullName ?: $u['username']) ?></strong><br>
                        <small class="text-muted">@<?= htmlspecialchars($u['username']) ?></small>
                    </td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><?= htmlspecialchars($u['roles'] ?: '—') ?></td>
                    <td><?= (int)$u['orders_count'] ?></td>
                    <td><?= $u['last_order_at'] ? date('d.m.Y H:i', strtotime($u['last_order_at'])) : '—' ?></td>
                    <td><?= $u['created_at'] ? date('d.m.Y H:i', strtotime($u['created_at'])) : '—' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
