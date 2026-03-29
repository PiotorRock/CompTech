<?php
$image = $product['image'] ?? (BASE_URL . '/assets/images/no-image.png');
$discount = (!empty($product['old_price']) && $product['old_price'] > $product['price'])
    ? round((1 - $product['price'] / $product['old_price']) * 100)
    : null;
?>
<article class="product-card" data-product-url="<?= BASE_URL ?>/product/<?= htmlspecialchars($product['slug']) ?>" tabindex="0" role="link" aria-label="Открыть товар <?= htmlspecialchars($product['name']) ?>" onclick="if(!event.target.closest('a,button,input,select,textarea,label,summary,[role=button]')){window.location.href=this.dataset.productUrl;}" onkeydown="if((event.key==='Enter'||event.key===' ')&&!event.target.closest('a,button,input,select,textarea,label,summary,[role=button]')){event.preventDefault();window.location.href=this.dataset.productUrl;}">
    <a class="product-card__media" href="<?= BASE_URL ?>/product/<?= htmlspecialchars($product['slug']) ?>">
        <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($product['name']) ?>" loading="lazy">
        <?php if ($discount): ?>
            <span class="discount-badge">-<?= $discount ?>%</span>
        <?php endif; ?>
        <span class="availability-badge <?= (int)$product['stock_quantity'] > 0 ? 'in-stock' : 'out-of-stock' ?>">
            <?= (int)$product['stock_quantity'] > 0 ? 'В наличии' : 'Нет в наличии' ?>
        </span>
    </a>

    <div class="product-card__body">
        <div class="product-meta-row">
            <span class="product-brand"><?= htmlspecialchars($product['brand_name'] ?? '') ?></span>
            <span class="product-sku">SKU: <?= htmlspecialchars($product['sku'] ?? '') ?></span>
        </div>

        <h3 class="product-title">
            <a href="<?= BASE_URL ?>/product/<?= htmlspecialchars($product['slug']) ?>">
                <?= htmlspecialchars($product['name']) ?>
            </a>
        </h3>

        <?php
        $cardTotalReviews = isset($product['total_reviews']) ? (int)$product['total_reviews'] : 0;
        $cardAverageRating = isset($product['average_rating']) ? round((float)$product['average_rating'], 1) : 0.0;
        $cardRoundedRating = (int)round($cardAverageRating);
        ?>
        <div class="product-rating-inline product-rating-inline--compact" aria-label="Рейтинг товара">
            <div class="rating-stars" aria-hidden="true">
                <?php for ($star = 1; $star <= 5; $star++): ?>
                    <span class="<?= $star <= $cardRoundedRating ? 'is-active' : '' ?>">★</span>
                <?php endfor; ?>
            </div>
            <?php if ($cardTotalReviews > 0): ?>
                <strong><?= htmlspecialchars(number_format($cardAverageRating, 1, ',', ' ')) ?></strong>
                <span class="product-rating-inline__meta"><?= $cardTotalReviews ?> отзыв<?= ($cardTotalReviews % 10 === 1 && $cardTotalReviews % 100 !== 11) ? '' : (($cardTotalReviews % 10 >= 2 && $cardTotalReviews % 10 <= 4 && !in_array($cardTotalReviews % 100, array(12, 13, 14), true)) ? 'а' : 'ов') ?></span>
            <?php else: ?>
                <span class="product-rating-inline__empty">Нет отзывов</span>
            <?php endif; ?>
        </div>

        <?php if (!empty($product['short_description'])): ?>
            <p class="product-short"><?= htmlspecialchars($product['short_description']) ?></p>
        <?php endif; ?>

        <div class="product-price-block">
            <div class="product-price">
                <?php if (!empty($product['old_price']) && $product['old_price'] > $product['price']): ?>
                    <span class="old-price"><?= number_format($product['old_price'], 0, ',', ' ') ?> ₽</span>
                <?php endif; ?>
                <span class="current-price"><?= number_format($product['price'], 0, ',', ' ') ?> ₽</span>
            </div>
            <span class="warranty-pill"><?= (int)($product['warranty_months'] ?? 24) ?> мес. гарантии</span>
        </div>

        <div class="product-actions">
            <button class="btn btn-primary add-to-cart" data-product-id="<?= $product['id'] ?>">
                <i class="fas fa-cart-plus"></i>
                <span>В корзину</span>
            </button>
            <a class="btn btn-outline product-action-icon" href="<?= BASE_URL ?>/compare.php?add=<?= (int)$product['id'] ?>&redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/catalog.php') ?>" aria-label="Сравнить">
                <i class="fas fa-balance-scale"></i>
            </a>
            <button class="btn btn-outline add-to-wishlist product-action-icon" data-product-id="<?= $product['id'] ?>" aria-label="Добавить в избранное">
                <i class="far fa-heart"></i>
            </button>
        </div>
    </div>
</article>
