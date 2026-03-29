<?php
// Заказы: список / просмотр / редактирование

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$statuses = [
    'pending' => 'Ожидает',
    'processing' => 'Обрабатывается',
    'shipped' => 'Отправлен',
    'delivered' => 'Доставлен',
    'cancelled' => 'Отменен'
];

$paymentStatuses = [
    'pending' => 'Ожидает',
    'paid' => 'Оплачен',
    'failed' => 'Ошибка'
];

$notice = null;
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Обновление заказа
    if (isset($_POST['save_order'])) {
        $oid = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $payment_status = $_POST['payment_status'] ?? 'pending';
        $shipping_method = trim($_POST['shipping_method'] ?? '');
        $payment_method = trim($_POST['payment_method'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if (!$oid) {
            $noticeType = 'danger';
            $notice = 'Некорректный заказ.';
        } else {
            if (!isset($statuses[$status])) $status = 'pending';
            if (!isset($paymentStatuses[$payment_status])) $payment_status = 'pending';

            $db->update('DW_orders', [
                'status' => $status,
                'payment_status' => $payment_status,
                'shipping_method' => $shipping_method !== '' ? $shipping_method : null,
                'payment_method' => $payment_method !== '' ? $payment_method : null,
                'notes' => $notes !== '' ? $notes : null,
            ], 'id = ?', [$oid]);

            $noticeType = 'success';
            $notice = 'Заказ обновлён.';
            $action = 'view';
            $id = $oid;
        }
    }
}

function ct_order_customer_name($row): string {
    $fn = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    return $fn !== '' ? $fn : ($row['email'] ?? '');
}

?>

<div class="section-header">
    <h2><i class="fas fa-shopping-cart"></i> Заказы</h2>
</div>

<?php if ($notice): ?>
    <div class="alert alert-<?= $noticeType ?>">
        <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($notice) ?>
    </div>
<?php endif; ?>

<?php if ($action === 'view' && $id): ?>

<?php
$order = $db->fetchOne(
    "SELECT o.*, u.email, u.first_name, u.last_name, u.username
     FROM DW_orders o
     LEFT JOIN DW_users u ON u.id = o.user_id
     WHERE o.id = ?",
    [$id]
);

if (!$order) {
    echo '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Заказ не найден.</div>';
    return;
}

$items = $db->fetchAll(
    "SELECT * FROM DW_order_items WHERE order_id = ? ORDER BY id ASC",
    [$id]
);
$assemblyInfo = ct_parse_order_assembly($order, $db);
?>

<div class="form-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
        <h3 style="margin:0;"><i class="fas fa-receipt"></i> Заказ #<?= htmlspecialchars($order['order_number']) ?></h3>
        <div style="display:flex;gap:0.5rem;">
            <a href="?page=orders" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Назад</a>
            <a href="?page=orders&action=edit&id=<?= (int)$order['id'] ?>" class="btn btn-primary"><i class="fas fa-edit"></i> Редактировать</a>
        </div>
    </div>

    <div class="form-row" style="margin-top:1rem;">
        <div class="form-col">
            <div class="form-group">
                <label>Клиент</label>
                <div><strong><?= htmlspecialchars(ct_order_customer_name($order)) ?></strong></div>
                <div class="text-muted"><small><?= htmlspecialchars($order['email'] ?? '') ?></small></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Дата</label>
                <div><?= htmlspecialchars(date('d.m.Y H:i', strtotime($order['created_at']))) ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Сумма</label>
                <div><strong><?= number_format((float)$order['total_amount'], 0, ',', ' ') ?> ₽</strong></div>
            </div>
        </div>
    </div>

    <div class="form-row">
        <div class="form-col">
            <div class="form-group">
                <label>Статус заказа</label>
                <span class="status-badge status-<?= htmlspecialchars($order['status']) ?>">
                    <?= htmlspecialchars($statuses[$order['status']] ?? $order['status']) ?>
                </span>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Статус оплаты</label>
                <span class="status-badge status-<?= htmlspecialchars($order['payment_status']) ?>">
                    <?= htmlspecialchars($paymentStatuses[$order['payment_status']] ?? $order['payment_status']) ?>
                </span>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Оплата</label>
                <div><?= htmlspecialchars($order['payment_method'] ?: '—') ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Сборка</label>
                <div><?= htmlspecialchars($assemblyInfo['label']) ?><?= $assemblyInfo['mode'] === 'with' && $assemblyInfo['fee'] > 0 ? ' (+' . number_format((float)$assemblyInfo['fee'], 0, ',', ' ') . ' ₽)' : '' ?></div>
            </div>
        </div>
    </div>

    <div class="form-row">
        <div class="form-col">
            <div class="form-group">
                <label>Доставка</label>
                <div><?= htmlspecialchars($order['shipping_method'] ?: '—') ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Адрес доставки</label>
                <div style="white-space:pre-wrap;"><?= htmlspecialchars($order['shipping_address'] ?: '—') ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Адрес оплаты</label>
                <div style="white-space:pre-wrap;"><?= htmlspecialchars($order['billing_address'] ?: '—') ?></div>
            </div>
        </div>
    </div>

    <?php if (!empty($order['notes'])): ?>
        <div class="form-group">
            <label>Комментарий</label>
            <div style="white-space:pre-wrap;"><?= htmlspecialchars($order['notes']) ?></div>
        </div>
    <?php endif; ?>
</div>

<div class="dashboard-section">
    <div class="section-header">
        <h2><i class="fas fa-list"></i> Состав заказа</h2>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Товар</th>
                    <th width="120">Цена</th>
                    <th width="120">Кол-во</th>
                    <th width="140">Итого</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($it['product_name']) ?></strong><br>
                        <small class="text-muted">ID товара: <?= (int)$it['product_id'] ?></small>
                    </td>
                    <td><?= number_format((float)$it['product_price'], 0, ',', ' ') ?> ₽</td>
                    <td><?= (int)$it['quantity'] ?></td>
                    <td><strong><?= number_format((float)$it['total_price'], 0, ',', ' ') ?> ₽</strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($action === 'edit' && $id): ?>

<?php
$order = $db->fetchOne(
    "SELECT o.*, u.email, u.first_name, u.last_name
     FROM DW_orders o
     LEFT JOIN DW_users u ON u.id = o.user_id
     WHERE o.id = ?",
    [$id]
);

if (!$order) {
    echo '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Заказ не найден.</div>';
    return;
}
?>

<div class="form-card">
    <h3><i class="fas fa-edit"></i> Редактирование заказа #<?= htmlspecialchars($order['order_number']) ?></h3>

    <form method="POST" action="?page=orders">
        <input type="hidden" name="save_order" value="1">
        <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Статус заказа</label>
                    <select name="status">
                        <?php foreach ($statuses as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= $order['status'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Статус оплаты</label>
                    <select name="payment_status">
                        <?php foreach ($paymentStatuses as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= $order['payment_status'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Способ доставки</label>
                    <input type="text" name="shipping_method" value="<?= htmlspecialchars($order['shipping_method'] ?? '') ?>">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Способ оплаты</label>
                    <input type="text" name="payment_method" value="<?= htmlspecialchars($order['payment_method'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Комментарий администратора</label>
            <textarea name="notes" rows="4"><?= htmlspecialchars($order['notes'] ?? '') ?></textarea>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=orders&action=view&id=<?= (int)$order['id'] ?>" class="btn btn-outline">Отмена</a>
        </div>
    </form>
</div>

<?php else: ?>

<?php
// Список заказов
$filterStatus = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');

$where = [];
$params = [];

if ($filterStatus !== '' && isset($statuses[$filterStatus])) {
    $where[] = 'o.status = ?';
    $params[] = $filterStatus;
}

if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR u.email LIKE ? OR u.username LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$orders = $db->fetchAll(
    "SELECT o.*, u.email, u.first_name, u.last_name
     FROM DW_orders o
     LEFT JOIN DW_users u ON u.id = o.user_id
     $whereSql
     ORDER BY o.created_at DESC
     LIMIT 200",
    $params
);
?>

<div class="dashboard-section">
    <div class="section-header">
        <h2><i class="fas fa-list"></i> Список заказов</h2>
    </div>

    <form method="GET" action="" style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.75rem;">
        <input type="hidden" name="page" value="orders">
        <select name="status" style="max-width:220px;">
            <option value="">Все статусы</option>
            <?php foreach ($statuses as $k => $label): ?>
                <option value="<?= htmlspecialchars($k) ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Поиск: номер / email / логин" style="min-width:260px;">
        <button type="submit" class="btn btn-outline"><i class="fas fa-search"></i> Найти</button>
        <a href="?page=orders" class="btn btn-outline">Сброс</a>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Клиент</th>
                    <th>Дата</th>
                    <th>Сумма</th>
                    <th>Статус</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$orders): ?>
                    <tr><td colspan="6" class="text-center">Заказы не найдены</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td>#<?= htmlspecialchars($o['order_number']) ?></td>
                    <td>
                        <?= htmlspecialchars(ct_order_customer_name($o)) ?><br>
                        <small class="text-muted"><?= htmlspecialchars($o['email'] ?? '') ?></small>
                    </td>
                    <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($o['created_at']))) ?></td>
                    <td><?= number_format((float)$o['total_amount'], 0, ',', ' ') ?> ₽<br><small class="text-muted"><?= htmlspecialchars(ct_parse_order_assembly($o, $db)['label']) ?></small></td>
                    <td>
                        <span class="status-badge status-<?= htmlspecialchars($o['status']) ?>">
                            <?= htmlspecialchars($statuses[$o['status']] ?? $o['status']) ?>
                        </span>
                    </td>
                    <td>
                        <div class="action-buttons">
                            <a href="?page=orders&action=view&id=<?= (int)$o['id'] ?>" class="btn-action btn-view" title="Просмотр"><i class="fas fa-eye"></i></a>
                            <a href="?page=orders&action=edit&id=<?= (int)$o['id'] ?>" class="btn-action btn-edit" title="Редактировать"><i class="fas fa-edit"></i></a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; ?>
