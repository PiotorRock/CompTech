<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) {
    redirect('/auth.php?redirect=/profile.php');
}

$db = Database::getInstance();
$userId = (int)$_SESSION['user_id'];
$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_action']) && $_POST['profile_action'] === 'update_profile') {
    $firstName = trim(isset($_POST['first_name']) ? $_POST['first_name'] : '');
    $lastName = trim(isset($_POST['last_name']) ? $_POST['last_name'] : '');
    $phone = trim(isset($_POST['phone']) ? $_POST['phone'] : '');
    $address = trim(isset($_POST['address']) ? $_POST['address'] : '');
    $db->update('DW_users', array(
        'first_name' => $firstName,
        'last_name' => $lastName,
        'phone' => $phone,
        'address' => $address
    ), 'id = ?', array($userId));
    $message = 'Данные профиля сохранены.';
    $messageType = 'success';
}

$user = $db->fetchOne("SELECT * FROM DW_users WHERE id = ?", array($userId));
$orders = getUserOrdersWithItems($db, $userId);
$wishlistItems = getWishlistItems($db, $userId);
$cart = getCartSummary($db);
$builds = $db->fetchAll("SELECT * FROM DW_pc_builds WHERE user_id = ? ORDER BY updated_at DESC, id DESC", array($userId));

if (!empty($builds)) {
    foreach ($builds as $buildIndex => $buildRow) {
        $buildItems = $db->fetchAll(
            "SELECT bi.component_type, p.name
             FROM DW_pc_build_items bi
             JOIN DW_products p ON p.id = bi.product_id
             WHERE bi.pc_build_id = ?
             ORDER BY bi.slot_index ASC, bi.id ASC",
            array((int)$buildRow['id'])
        );

        $builds[$buildIndex]['items'] = $buildItems;
    }
}

$warrantyCards = array();
foreach ($orders as $order) {
    if (empty($order['items'])) {
        continue;
    }
    foreach ($order['items'] as $item) {
        if (empty($item['warranty_end_date'])) {
            continue;
        }
        $warrantyCards[] = array(
            'order_number' => $order['order_number'],
            'order_date' => $order['created_at'],
            'product_name' => $item['product_name'],
            'product_slug' => $item['slug'],
            'image' => $item['image'],
            'warranty_months' => $item['warranty_months_effective'],
            'warranty_end_date' => $item['warranty_end_date'],
            'days_left' => $item['days_left']
        );
    }
}

usort($warrantyCards, function ($a, $b) {
    return strcmp($a['warranty_end_date'], $b['warranty_end_date']);
});

$activeWarrantyCount = 0;
foreach ($warrantyCards as $card) {
    if ($card['days_left'] !== null && $card['days_left'] >= 0) {
        $activeWarrantyCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/account-ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include 'views/header.php'; ?>
    <main class="container account-shell">
        <section class="account-hero">
            <div class="account-hero__grid">
                <div>
                    <h1>Личный кабинет</h1>
                    <p><?= htmlspecialchars(trim(($user['first_name'] ? $user['first_name'] : $user['username']) . ' ' . ($user['last_name'] ? $user['last_name'] : ''))) ?>, здесь собраны твои заказы, гарантии, избранное и сохранённые сборки.</p>
                </div>
                <div class="account-stats">
                    <div class="account-stat">
                        <span class="account-stat__label">Заказов</span>
                        <span class="account-stat__value"><?= count($orders) ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">Активных гарантий</span>
                        <span class="account-stat__value"><?= $activeWarrantyCount ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">В избранном</span>
                        <span class="account-stat__value"><?= count($wishlistItems) ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">Сборок ПК</span>
                        <span class="account-stat__value"><?= count($builds) ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice-bar notice-bar--<?= $messageType === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="account-grid">
            <section>
                <div class="surface-card">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">Быстрый доступ</div>
                            <div class="surface-card__subtitle">Управляй покупками и любимыми товарами в один клик.</div>
                        </div>
                    </div>
                    <div class="dashboard-shortcuts">
                        <a class="shortcut-tile" href="<?= BASE_URL ?>/cart.php">
                            <i class="fas fa-shopping-cart"></i>
                            <strong>Корзина</strong>
                            <span><?= (int)$cart['total_items'] ?> товаров ждут оформления</span>
                        </a>
                        <a class="shortcut-tile" href="<?= BASE_URL ?>/wishlist.php">
                            <i class="far fa-heart"></i>
                            <strong>Избранное</strong>
                            <span><?= count($wishlistItems) ?> сохранённых товаров</span>
                        </a>
                        <a class="shortcut-tile" href="#orders">
                            <i class="fas fa-receipt"></i>
                            <strong>История заказов</strong>
                            <span>Проверить статус, состав и сумму</span>
                        </a>
                        <a class="shortcut-tile" href="#warranty">
                            <i class="fas fa-shield-alt"></i>
                            <strong>Гарантия</strong>
                            <span>Показываем, когда заканчивается гарантия</span>
                        </a>
                    </div>
                </div>

                <div class="surface-card">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">Личные данные</div>
                            <div class="surface-card__subtitle">Информация подставляется в оформление заказа.</div>
                        </div>
                    </div>
                    <form method="post">
                        <input type="hidden" name="profile_action" value="update_profile">
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="first_name">Имя</label>
                                <input id="first_name" name="first_name" type="text" value="<?= htmlspecialchars($user['first_name']) ?>">
                            </div>
                            <div class="form-group">
                                <label for="last_name">Фамилия</label>
                                <input id="last_name" name="last_name" type="text" value="<?= htmlspecialchars($user['last_name']) ?>">
                            </div>
                            <div class="form-group">
                                <label for="email">Email</label>
                                <input id="email" type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label for="phone">Телефон</label>
                                <input id="phone" name="phone" type="text" value="<?= htmlspecialchars($user['phone']) ?>">
                            </div>
                            <div class="form-group form-group--full">
                                <label for="address">Адрес</label>
                                <textarea id="address" name="address"><?= htmlspecialchars($user['address']) ?></textarea>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit"><i class="fas fa-save"></i> Сохранить</button>
                        </div>
                    </form>
                </div>

                <div class="surface-card" id="orders">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">История заказов</div>
                            <div class="surface-card__subtitle">Статус, состав заказа и сумма покупки.</div>
                        </div>
                    </div>
                    <?php if (empty($orders)): ?>
                        <div class="empty-state">
                            <i class="fas fa-receipt"></i>
                            <h3>Заказов пока нет</h3>
                            <p>Когда оформишь покупку, она появится здесь.</p>
                            <a class="btn btn-primary" href="<?= BASE_URL ?>/catalog.php">Выбрать товары</a>
                        </div>
                    <?php else: ?>
                        <div class="orders-list">
                            <?php foreach ($orders as $order): ?>
                                <?php $assemblyInfo = ct_parse_order_assembly($order, $db); ?>
                                <?php
                                    $statusClass = 'account-pill';
                                    $statusLabel = 'В обработке';
                                    if ($order['status'] === 'delivered') {
                                        $statusClass = 'account-pill account-pill--success';
                                        $statusLabel = 'Доставлен';
                                    } elseif ($order['status'] === 'cancelled') {
                                        $statusClass = 'account-pill account-pill--danger';
                                        $statusLabel = 'Отменён';
                                    } elseif ($order['status'] === 'shipped') {
                                        $statusClass = 'account-pill';
                                        $statusLabel = 'Отправлен';
                                    }
                                ?>
                                <article class="order-card">
                                    <div class="order-card__head">
                                        <div>
                                            <h3 style="margin-bottom:0.3rem;">Заказ <?= htmlspecialchars($order['order_number']) ?></h3>
                                            <div class="item-subtitle">Оформлен <?= date('d.m.Y', strtotime($order['created_at'])) ?></div>
                                        </div>
                                        <span class="<?= $statusClass ?>"><?= $statusLabel ?></span>
                                    </div>
                                    <div class="order-card__meta">
                                        <div class="meta-tile"><span>Сумма</span><strong><?= formatPrice($order['total_amount']) ?></strong></div>
                                        <div class="meta-tile"><span>Оплата</span><strong><?= htmlspecialchars($order['payment_method']) ?></strong></div>
                                        <div class="meta-tile"><span>Доставка</span><strong><?= htmlspecialchars($order['shipping_method']) ?></strong></div>
                                        <div class="meta-tile"><span>Сборка</span><strong><?= htmlspecialchars($assemblyInfo['label']) ?><?= $assemblyInfo['mode'] === 'with' && $assemblyInfo['fee'] > 0 ? ' +' . formatPrice($assemblyInfo['fee']) : '' ?></strong></div>
                                    </div>
                                    <div class="order-products">
                                        <?php foreach ($order['items'] as $item): ?>
                                            <div class="order-product">
                                                <div class="order-product__media"><img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['product_name']) ?>"></div>
                                                <div>
                                                    <a class="order-product__title" href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['product_name']) ?></a>
                                                    <div class="order-product__sub"><?= (int)$item['quantity'] ?> × <?= formatPrice($item['product_price']) ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <aside>
                <div class="surface-card" id="warranty">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">Гарантия на покупки</div>
                            <div class="surface-card__subtitle">Показываем точную дату окончания гарантии по каждому купленному товару.</div>
                        </div>
                    </div>
                    <?php if (empty($warrantyCards)): ?>
                        <div class="empty-state">
                            <i class="fas fa-shield-alt"></i>
                            <h3>Гарантий пока нет</h3>
                            <p>После оформления заказа здесь появятся сроки гарантии.</p>
                        </div>
                    <?php else: ?>
                        <div class="warranty-list">
                            <?php foreach ($warrantyCards as $card): ?>
                                <?php
                                    $pillClass = 'account-pill account-pill--success';
                                    $pillText = 'Гарантия действует';
                                    if ($card['days_left'] !== null && $card['days_left'] < 0) {
                                        $pillClass = 'account-pill account-pill--danger';
                                        $pillText = 'Гарантия завершена';
                                    } elseif ($card['days_left'] !== null && $card['days_left'] <= 30) {
                                        $pillClass = 'account-pill account-pill--warning';
                                        $pillText = 'Скоро закончится';
                                    }
                                ?>
                                <article class="warranty-card">
                                    <div class="warranty-card__head">
                                        <div>
                                            <div style="font-weight:700; margin-bottom:0.25rem;"><?= htmlspecialchars($card['product_name']) ?></div>
                                            <div class="item-subtitle">Заказ <?= htmlspecialchars($card['order_number']) ?> от <?= date('d.m.Y', strtotime($card['order_date'])) ?></div>
                                        </div>
                                        <span class="<?= $pillClass ?>"><?= $pillText ?></span>
                                    </div>
                                    <div class="warranty-product">
                                        <div class="warranty-product__media"><img src="<?= htmlspecialchars($card['image']) ?>" alt="<?= htmlspecialchars($card['product_name']) ?>"></div>
                                        <div>
                                            <a class="warranty-product__title" href="<?= buildProductUrl($card['product_slug']) ?>">Открыть карточку товара</a>
                                            <div class="warranty-product__sub">Гарантия: <?= (int)$card['warranty_months'] ?> мес.</div>
                                            <div class="warranty-product__sub">Заканчивается: <strong><?= date('d.m.Y', strtotime($card['warranty_end_date'])) ?></strong></div>
                                            <?php if ($card['days_left'] !== null): ?>
                                                <div class="warranty-product__sub">
                                                    <?php if ($card['days_left'] >= 0): ?>
                                                        Осталось дней: <strong><?= (int)$card['days_left'] ?></strong>
                                                    <?php else: ?>
                                                        Гарантия закончилась <?= abs((int)$card['days_left']) ?> дн. назад
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="surface-card">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">Сохранённые сборки</div>
                            <div class="surface-card__subtitle">Все конфигурации из конструктора ПК.</div>
                        </div>
                    </div>
                    <?php if (empty($builds)): ?>
                        <div class="empty-state" style="padding:1.5rem 1rem;">
                            <i class="fas fa-desktop"></i>
                            <h3>Сборок пока нет</h3>
                            <p>Собери свой ПК, и он появится здесь.</p>
                            <a class="btn btn-outline" href="<?= BASE_URL ?>/pc-builder.php">Открыть конструктор</a>
                        </div>
                    <?php else: ?>
                        <div class="orders-list">
                            <?php foreach ($builds as $build): ?>
                                <article class="meta-tile" style="background:#fff; border:1px solid #e5e7eb; display:grid; gap:0.65rem;">
                                    <div>
                                        <span><?= date('d.m.Y', strtotime($build['updated_at'])) ?></span>
                                        <strong style="display:block; margin:0.35rem 0 0.2rem;"><?= htmlspecialchars($build['name']) ?></strong>
                                        <div class="item-subtitle">Статус: <?= htmlspecialchars($build['compatibility_status']) ?></div>
                                        <div class="item-subtitle">Бюджет: <?= formatPrice($build['total_price']) ?></div>
                                    </div>
                                    <?php if (!empty($build['items'])): ?>
                                        <div class="item-subtitle">
                                            В сборке: <?= htmlspecialchars(implode(', ', array_map(function ($item) { return $item['name']; }, array_slice($build['items'], 0, 3)))) ?><?= count($build['items']) > 3 ? '…' : '' ?>
                                        </div>
                                    <?php endif; ?>
                                    <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
                                        <a class="btn btn-outline" href="<?= BASE_URL ?>/pc-builder.php?build_id=<?= (int)$build['id'] ?>">Открыть в конструкторе</a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </main>
    <?php include 'views/footer.php'; ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
