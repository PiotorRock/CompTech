<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$db = Database::getInstance();
$message = '';
$messageType = 'info';

if (!isLoggedIn()) {
    $wishlistItems = array();
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = isset($_POST['action']) ? $_POST['action'] : '';
        $productId = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
        if ($action === 'remove') {
            $result = removeWishlistProduct($db, $_SESSION['user_id'], $productId);
            $message = !empty($result['success']) ? 'Товар удалён из избранного.' : $result['error'];
            $messageType = !empty($result['success']) ? 'success' : 'error';
        } elseif ($action === 'move_to_cart') {
            $addResult = addProductToCart($db, $productId, 1);
            if (!empty($addResult['success'])) {
                removeWishlistProduct($db, $_SESSION['user_id'], $productId);
                $message = 'Товар перемещён в корзину.';
                $messageType = 'success';
            } else {
                $message = $addResult['error'];
                $messageType = 'error';
            }
        }
    }

    $wishlistItems = getWishlistItems($db, $_SESSION['user_id']);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Избранное - CompTech</title>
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
                    <h1>Избранное</h1>
                    <p>Сохраняй понравившиеся комплектующие, сравнивай варианты и быстро возвращайся к ним позже.</p>
                </div>
                <div class="account-stats">
                    <div class="account-stat">
                        <span class="account-stat__label">Сохранено товаров</span>
                        <span class="account-stat__value"><?= isLoggedIn() ? count($wishlistItems) : 0 ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">Готово к покупке</span>
                        <span class="account-stat__value"><?= isLoggedIn() ? count($wishlistItems) : 0 ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice-bar notice-bar--<?= $messageType === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!isLoggedIn()): ?>
            <div class="empty-state">
                <i class="far fa-heart"></i>
                <h3>Войди в аккаунт, чтобы пользоваться избранным</h3>
                <p>После входа товары будут сохраняться за твоим профилем и не потеряются.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/auth.php?redirect=/wishlist.php">Войти</a>
            </div>
        <?php elseif (empty($wishlistItems)): ?>
            <div class="empty-state">
                <i class="far fa-heart"></i>
                <h3>Пока ничего не добавлено</h3>
                <p>Нажимай на сердечко в карточках товаров, чтобы собирать подборку.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/catalog.php">Перейти в каталог</a>
            </div>
        <?php else: ?>
            <section class="wishlist-grid">
                <?php foreach ($wishlistItems as $item): ?>
                    <article class="wishlist-card" data-product-url="<?= buildProductUrl($item['slug']) ?>" tabindex="0" role="link" aria-label="Открыть товар <?= htmlspecialchars($item['name']) ?>">
                        <a class="wishlist-card__media" href="<?= buildProductUrl($item['slug']) ?>">
                            <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                        </a>
                        <div class="wishlist-card__body">
                            <div class="item-subtitle"><?= htmlspecialchars($item['brand_name']) ?></div>
                            <h3 class="product-title wishlist-card__title"><a href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['name']) ?></a></h3>
                            <?php
                            $wishlistTotalReviews = isset($item['total_reviews']) ? (int)$item['total_reviews'] : 0;
                            $wishlistAverageRating = isset($item['average_rating']) ? round((float)$item['average_rating'], 1) : 0.0;
                            $wishlistRoundedRating = (int)round($wishlistAverageRating);
                            ?>
                            <div class="product-rating-inline product-rating-inline--compact wishlist-card__rating" aria-label="Рейтинг товара">
                                <div class="rating-stars" aria-hidden="true">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <span class="<?= $star <= $wishlistRoundedRating ? 'is-active' : '' ?>">★</span>
                                    <?php endfor; ?>
                                </div>
                                <?php if ($wishlistTotalReviews > 0): ?>
                                    <strong><?= htmlspecialchars(number_format($wishlistAverageRating, 1, ',', ' ')) ?></strong>
                                    <span class="product-rating-inline__meta"><?= $wishlistTotalReviews ?> отзыв<?= ($wishlistTotalReviews % 10 === 1 && $wishlistTotalReviews % 100 !== 11) ? '' : (($wishlistTotalReviews % 10 >= 2 && $wishlistTotalReviews % 10 <= 4 && !in_array($wishlistTotalReviews % 100, array(12, 13, 14), true)) ? 'а' : 'ов') ?></span>
                                <?php else: ?>
                                    <span class="product-rating-inline__empty">Нет отзывов</span>
                                <?php endif; ?>
                            </div>
                            <div class="inline-price wishlist-card__price">
                                <?php if (!empty($item['old_price']) && $item['old_price'] > $item['price']): ?>
                                    <span class="old-price"><?= formatPrice($item['old_price']) ?></span>
                                <?php endif; ?>
                                <span class="current-price"><?= formatPrice($item['price']) ?></span>
                            </div>
                            <div class="form-actions wishlist-card__actions">
                                <form method="post" class="wishlist-card__form">
                                    <input type="hidden" name="action" value="move_to_cart">
                                    <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                                    <button class="btn btn-primary" type="submit"><i class="fas fa-shopping-cart"></i> В корзину</button>
                                </form>
                                <form method="post" class="wishlist-card__form">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                                    <button class="btn btn-outline" type="submit"><i class="fas fa-trash"></i> Удалить</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php include 'views/footer.php'; ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
