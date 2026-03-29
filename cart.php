<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$db = Database::getInstance();
$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    if ($action === 'update') {
        $result = updateCartItemQuantity($db, isset($_POST['cart_item_id']) ? $_POST['cart_item_id'] : 0, isset($_POST['quantity']) ? $_POST['quantity'] : 1);
        $message = !empty($result['success']) ? 'Количество обновлено.' : $result['error'];
        $messageType = !empty($result['success']) ? 'success' : 'error';
    } elseif ($action === 'remove') {
        $result = removeCartItem($db, isset($_POST['cart_item_id']) ? $_POST['cart_item_id'] : 0);
        $message = !empty($result['success']) ? 'Товар удалён из корзины.' : $result['error'];
        $messageType = !empty($result['success']) ? 'success' : 'error';
    } elseif ($action === 'clear') {
        clearCart($db);
        $message = 'Корзина очищена.';
        $messageType = 'success';
    }
}

$cart = getCartSummary($db);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Корзина - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/account-ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="page-cart">
    <?php include 'views/header.php'; ?>

    <main class="container account-shell">
        <section class="account-hero">
            <div class="account-hero__grid">
                <div>
                    <h1>Корзина</h1>
                    <p>Проверь товары, измени количество и переходи к оформлению заказа.</p>
                </div>
                <div class="account-stats">
                    <div class="account-stat">
                        <span class="account-stat__label">Позиции</span>
                        <span class="account-stat__value"><?= (int)$cart['total_items'] ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">Итого</span>
                        <span class="account-stat__value"><?= formatPrice($cart['total_price']) ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice-bar notice-bar--<?= $messageType === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cart['items'])): ?>
            <div class="empty-state">
                <i class="fas fa-shopping-cart"></i>
                <h3>Корзина пока пустая</h3>
                <p>Добавь товары из каталога, и они появятся здесь.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/catalog.php">Перейти в каталог</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <section class="cart-list">
                    <?php foreach ($cart['items'] as $item): ?>
                        <article class="cart-item cart-item--balanced">
                            <div class="media-box cart-item__media">
                                <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                            </div>

                            <div class="item-meta cart-item__meta">
                                <div>
                                    <div class="item-subtitle"><?= htmlspecialchars($item['brand_name']) ?></div>
                                    <h3><a href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['name']) ?></a></h3>
                                </div>

                                <div class="inline-price">
                                    <?php if (!empty($item['old_price']) && $item['old_price'] > $item['price']): ?>
                                        <span class="old-price"><?= formatPrice($item['old_price']) ?></span>
                                    <?php endif; ?>
                                    <span class="current-price"><?= formatPrice($item['price']) ?></span>
                                </div>

                                <form method="post" class="cart-item-form cart-item__form" data-ajax="off">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="cart_item_id" value="<?= (int)$item['cart_item_id'] ?>">
                                    <div class="quantity-control">
                                        <button type="button" class="qty-btn" data-direction="minus" aria-label="Уменьшить количество">−</button>
                                        <input type="text" class="qty-input" inputmode="numeric" pattern="[0-9]*" name="quantity" value="<?= (int)$item['quantity'] ?>" aria-label="Количество товара">
                                        <button type="button" class="qty-btn" data-direction="plus" aria-label="Увеличить количество">+</button>
                                    </div>
                                    <noscript><button class="btn btn-outline btn-small" type="submit">Обновить</button></noscript>
                                </form>
                            </div>

                            <div class="cart-item__aside">
                                <div class="cart-item__line-total"><?= formatPrice($item['line_total']) ?></div>
                                <div class="cart-item__aside-sub"><?= (int)$item['quantity'] ?> шт.</div>
                                <form method="post" class="cart-item__remove-form">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="cart_item_id" value="<?= (int)$item['cart_item_id'] ?>">
                                    <button class="btn btn-outline btn-small" type="submit"><i class="fas fa-trash"></i> Удалить</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <aside class="summary-box">
                    <h3>Итоги заказа</h3>
                    <div class="summary-line"><span>Товаров</span><strong><?= (int)$cart['total_items'] ?></strong></div>
                    <div class="summary-line"><span>Цена без скидки</span><strong><?= formatPrice($cart['subtotal']) ?></strong></div>
                    <div class="summary-line"><span>Скидка</span><strong><?= formatPrice($cart['discount']) ?></strong></div>
                    <?php if (!empty($cart['builder_assembly_available'])): ?>
                        <div class="summary-line"><span>Сборка ПК</span><strong><?= formatPrice($cart['builder_assembly_fee']) ?></strong></div>
                        <div class="summary-line"><span>Итого со сборкой</span><strong><?= formatPrice($cart['total_price'] + $cart['builder_assembly_fee']) ?></strong></div>
                    <?php endif; ?>
                    <div class="summary-total"><span>К оплате</span><strong><?= formatPrice($cart['total_price']) ?></strong></div>
                    <div class="form-actions" style="margin-top:1.25rem;">
                        <a class="btn btn-primary" href="<?= BASE_URL ?>/checkout.php"><i class="fas fa-arrow-right"></i> Оформить заказ</a>
                        <form method="post" style="display:flex; flex:1;">
                            <input type="hidden" name="action" value="clear">
                            <button class="btn btn-outline" type="submit" style="width:100%; justify-content:center;">Очистить корзину</button>
                        </form>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <?php include 'views/footer.php'; ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/cart-page.js"></script>
</body>
</html>
