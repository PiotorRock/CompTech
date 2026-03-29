<?php
require_once __DIR__ . '/../../includes/settings.php';

// Порог "низкого остатка" из настроек
$lowStockThreshold = (int)(ct_get_setting($db, 'low_stock_threshold', 10) ?? 10);

// Получаем статистику
$stats = [
    'total_products' => $db->fetchOne("SELECT COUNT(*) as count FROM DW_products")['count'],
    'total_orders' => $db->fetchOne("SELECT COUNT(*) as count FROM DW_orders")['count'],
    'total_users' => $db->fetchOne("SELECT COUNT(*) as count FROM DW_users")['count'],
    'total_revenue' => $db->fetchOne("SELECT SUM(total_amount) as total FROM DW_orders WHERE status = 'delivered'")['total'] ?? 0,
    'pending_orders' => $db->fetchOne("SELECT COUNT(*) as count FROM DW_orders WHERE status = 'pending'")['count'],
    'low_stock' => $db->fetchOne("SELECT COUNT(*) as count FROM DW_products WHERE stock_quantity < ?", [$lowStockThreshold])['count']
];

// Последние заказы
$recentOrders = $db->fetchAll("
    SELECT o.*, u.email, u.first_name, u.last_name 
    FROM DW_orders o
    LEFT JOIN DW_users u ON o.user_id = u.id
    ORDER BY o.created_at DESC
    LIMIT 10
");

// Популярные товары
$popularProducts = $db->fetchAll("
    SELECT p.id, p.name, p.price, b.name as brand_name,
           (SELECT COUNT(*) FROM DW_order_items oi WHERE oi.product_id = p.id) as sold_count
    FROM DW_products p
    LEFT JOIN DW_brands b ON p.brand_id = b.id
    ORDER BY sold_count DESC
    LIMIT 10
");
?>
<div class="dashboard">
    <!-- Статистика -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background: #3b82f6;">
                <i class="fas fa-box"></i>
            </div>
            <div class="stat-info">
                <h3 id="total-products"><?= $stats['total_products'] ?></h3>
                <p>Товаров</p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: #10b981;">
                <i class="fas fa-shopping-cart"></i>
            </div>
            <div class="stat-info">
                <h3 id="total-orders"><?= $stats['total_orders'] ?></h3>
                <p>Заказов</p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: #8b5cf6;">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-info">
                <h3><?= $stats['total_users'] ?></h3>
                <p>Пользователей</p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: #f59e0b;">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="stat-info">
                <h3 id="total-revenue"><?= number_format($stats['total_revenue'], 0, ',', ' ') ?> ₽</h3>
                <p>Выручка</p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: #ef4444;">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-info">
                <h3><?= $stats['pending_orders'] ?></h3>
                <p>Ожидают обработки</p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: #ec4899;">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="stat-info">
                <h3><?= $stats['low_stock'] ?></h3>
                <p>Низкий остаток</p>
            </div>
        </div>
    </div>

    <!-- Последние заказы -->
    <div class="dashboard-section">
        <div class="section-header">
            <h2><i class="fas fa-clock"></i> Последние заказы</h2>
            <a href="?page=orders" class="btn-link">Все заказы <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Клиент</th>
                        <th>Дата</th>
                        <th>Сумма</th>
                        <th>Статус</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td>#<?= $order['order_number'] ?></td>
                        <td>
                            <?= htmlspecialchars(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')) ?><br>
                            <small><?= htmlspecialchars($order['email'] ?? '') ?></small>
                        </td>
                        <td><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?></td>
                        <td><?= number_format($order['total_amount'], 0, ',', ' ') ?> ₽</td>
                        <td>
                            <span class="status-badge status-<?= $order['status'] ?>">
                                <?php
                                $statuses = [
                                    'pending' => 'Ожидает',
                                    'processing' => 'Обрабатывается',
                                    'shipped' => 'Отправлен',
                                    'delivered' => 'Доставлен',
                                    'cancelled' => 'Отменен'
                                ];
                                echo $statuses[$order['status']] ?? $order['status'];
                                ?>
                            </span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <a href="?page=orders&action=view&id=<?= $order['id'] ?>" 
                                   class="btn-action btn-view" title="Просмотр">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="?page=orders&action=edit&id=<?= $order['id'] ?>" 
                                   class="btn-action btn-edit" title="Редактировать">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Популярные товары -->
    <div class="dashboard-section">
        <div class="section-header">
            <h2><i class="fas fa-chart-line"></i> Популярные товары</h2>
            <a href="?page=products" class="btn-link">Все товары <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="products-mini-grid">
            <?php foreach ($popularProducts as $product): ?>
            <div class="product-mini-card">
                <div class="product-mini-image">
                    <?php
                    $image = $db->fetchOne("SELECT image_url FROM DW_product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1", 
                                           [$product['id']]);
                    ?>
                    <img src="<?= $image['image_url'] ?? BASE_URL . '/assets/images/no-image.png' ?>" 
                         alt="<?= htmlspecialchars($product['name']) ?>">
                </div>
                <div class="product-mini-info">
                    <h4><?= htmlspecialchars($product['name']) ?></h4>
                    <p class="brand"><?= htmlspecialchars($product['brand_name']) ?></p>
                    <div class="product-stats">
                        <span class="price"><?= number_format($product['price'], 0, ',', ' ') ?> ₽</span>
                        <span class="sales">Продано: <?= $product['sold_count'] ?></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
