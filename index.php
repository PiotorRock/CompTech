<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$db = Database::getInstance();
$headerSearchValue = '';

$featuredProducts = $db->fetchAll("
    SELECT p.*, b.name as brand_name,
           (SELECT image_url FROM DW_product_images
            WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) as image
    FROM DW_products p
    JOIN DW_brands b ON p.brand_id = b.id
    WHERE p.is_active = 1
    ORDER BY p.is_featured DESC, p.created_at DESC
    LIMIT 8
");
applyPromotionsToProducts($db, $featuredProducts);
attachProductReviewStats($db, $featuredProducts);

$specialOfferCandidates = $db->fetchAll(
    "
    SELECT p.*, b.name as brand_name,
           (SELECT image_url FROM DW_product_images
            WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) as image
    FROM DW_products p
    JOIN DW_brands b ON p.brand_id = b.id
    WHERE p.is_active = 1
    ORDER BY p.updated_at DESC, p.created_at DESC
    LIMIT 48
"
);
applyPromotionsToProducts($db, $specialOfferCandidates);
$specialOfferProducts = array_values(array_filter($specialOfferCandidates, static function ($product) {
    return !empty($product['old_price']) && (float)$product['old_price'] > (float)$product['price'];
}));
usort($specialOfferProducts, static function ($a, $b) {
    $aOld = !empty($a['old_price']) ? (float)$a['old_price'] : (float)$a['price'];
    $bOld = !empty($b['old_price']) ? (float)$b['old_price'] : (float)$b['price'];
    $aDiscount = $aOld > 0 ? (($aOld - (float)$a['price']) / $aOld) : 0;
    $bDiscount = $bOld > 0 ? (($bOld - (float)$b['price']) / $bOld) : 0;
    return $bDiscount <=> $aDiscount;
});
$specialOfferProducts = array_slice($specialOfferProducts, 0, 8);
attachProductReviewStats($db, $specialOfferProducts);
$activePromotions = getActivePromotions($db, 6);

$categories = $db->fetchAll("
    SELECT c.*,
           (SELECT COUNT(*) FROM DW_products p
            WHERE p.category_id = c.id AND p.is_active = 1) as product_count
    FROM DW_categories c
    WHERE c.parent_id IS NULL AND c.is_active = 1
    ORDER BY c.sort_order, c.name
");

$stats = $db->fetchOne("
    SELECT
        (SELECT COUNT(*) FROM DW_products WHERE is_active = 1) AS product_total,
        (SELECT COUNT(*) FROM DW_brands) AS brand_total,
        (SELECT COUNT(*) FROM DW_categories WHERE is_active = 1) AS category_total
");
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include 'views/header.php'; ?>

    <main>
        <section class="hero-section">
            <div class="container hero-grid">
                <div class="hero-copy">
                    <span class="eyebrow">CompTech</span>
                    <h1>Комплектующие для ПК</h1>
                    <p>Каталог товаров, конструктор ПК и оформление заказа.</p>
                    <div class="hero-actions">
                        <a href="<?= BASE_URL ?>/catalog.php" class="btn btn-primary">Перейти в каталог</a>
                        <a href="<?= BASE_URL ?>/pc-builder.php" class="btn btn-outline">Собрать ПК</a>
                    </div>
                    <div class="hero-badges">
                        <span><i class="fas fa-check"></i> Каталог</span>
                        <span><i class="fas fa-check"></i> Конструктор ПК</span>
                        <span><i class="fas fa-check"></i> Доставка и получение</span>
                    </div>
                </div>

                <div class="hero-panel">
                    <div class="stats-grid">
                        <article class="stat-card">
                            <strong><?= (int)$stats['product_total'] ?></strong>
                            <span>товаров</span>
                        </article>
                        <article class="stat-card">
                            <strong><?= (int)$stats['brand_total'] ?></strong>
                            <span>брендов</span>
                        </article>
                        <article class="stat-card">
                            <strong><?= (int)$stats['category_total'] ?></strong>
                            <span>категорий</span>
                        </article>
                    </div>
                    <div class="feature-stack">
                        <article>
                            <i class="fas fa-image"></i>
                            <div>
                                <h3>Категории</h3>
                                <p>Процессоры, видеокарты, память и накопители.</p>
                            </div>
                        </article>
                        <article>
                            <i class="fas fa-layer-group"></i>
                            <div>
                                <h3>Получение заказа</h3>
                                <p>Курьер, ПВЗ и самовывоз.</p>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <section class="section-block">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow">Категории</span>
                        <h2>Основные разделы</h2>
                    </div>
                    <a href="<?= BASE_URL ?>/catalog.php" class="text-link">Открыть каталог</a>
                </div>

                <div class="category-grid">
                    <?php foreach ($categories as $category): ?>
                        <?php
                        $slug = (string)($category['slug'] ?? '');
                        $slugKey = strtolower($slug);
                        $nameKey = function_exists('mb_strtolower')
                            ? mb_strtolower((string)($category['name'] ?? ''), 'UTF-8')
                            : strtolower((string)($category['name'] ?? ''));

                        $icon = 'microchip';
                        if (strpos($slugKey, 'processor') !== false || strpos($slugKey, 'cpu') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'процесс') !== false : strpos($nameKey, 'процесс') !== false)) {
                            $icon = 'microchip';
                        } elseif (strpos($slugKey, 'mother') !== false || strpos($slugKey, 'board') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'материн') !== false : strpos($nameKey, 'материн') !== false)) {
                            $icon = 'server';
                        } elseif (strpos($slugKey, 'video') !== false || strpos($slugKey, 'gpu') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'видеокарт') !== false : strpos($nameKey, 'видеокарт') !== false)) {
                            $icon = 'tv';
                        } elseif (strpos($slugKey, 'memory') !== false || strpos($slugKey, 'ram') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'памят') !== false : strpos($nameKey, 'памят') !== false)) {
                            $icon = 'memory';
                        } elseif (strpos($slugKey, 'storage') !== false || strpos($slugKey, 'ssd') !== false || strpos($slugKey, 'hdd') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'накопител') !== false : strpos($nameKey, 'накопител') !== false)) {
                            $icon = 'hard-drive';
                        } elseif (strpos($slugKey, 'power') !== false || strpos($slugKey, 'psu') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'блок') !== false : strpos($nameKey, 'блок') !== false)) {
                            $icon = 'plug';
                        } elseif (strpos($slugKey, 'case') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'корпус') !== false : strpos($nameKey, 'корпус') !== false)) {
                            $icon = 'desktop';
                        } elseif (strpos($slugKey, 'cool') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'охлажд') !== false : strpos($nameKey, 'охлажд') !== false)) {
                            $icon = 'fan';
                        } elseif (strpos($slugKey, 'laptop') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'ноутбук') !== false : strpos($nameKey, 'ноутбук') !== false)) {
                            $icon = 'laptop';
                        } elseif (strpos($slugKey, 'monitor') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'монитор') !== false : strpos($nameKey, 'монитор') !== false)) {
                            $icon = 'tv';
                        } elseif (strpos($slugKey, 'keyboard') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'клавиат') !== false : strpos($nameKey, 'клавиат') !== false)) {
                            $icon = 'keyboard';
                        } elseif (strpos($slugKey, 'mice') !== false || strpos($slugKey, 'mouse') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'мыш') !== false : strpos($nameKey, 'мыш') !== false)) {
                            $icon = 'mouse';
                        } elseif (strpos($slugKey, 'headset') !== false || strpos($slugKey, 'headphone') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'гарнит') !== false : strpos($nameKey, 'гарнит') !== false)) {
                            $icon = 'headphones';
                        } elseif (strpos($slugKey, 'network') !== false || strpos($slugKey, 'router') !== false || strpos($slugKey, 'wifi') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'сетев') !== false : strpos($nameKey, 'сетев') !== false)) {
                            $icon = 'wifi';
                        } elseif (strpos($slugKey, 'ready-pc') !== false || strpos($slugKey, 'readypc') !== false || strpos($slugKey, 'desktop-pc') !== false || (function_exists('mb_strpos') ? mb_strpos($nameKey, 'готов') !== false : strpos($nameKey, 'готов') !== false)) {
                            $icon = 'desktop';
                        }
                        ?>
                        <a href="<?= BASE_URL ?>/catalog/<?= $category['slug'] ?>" class="category-card">
                            <span class="category-card__icon"><i class="fas fa-<?= $icon ?>"></i></span>
                            <div>
                                <h3><?= htmlspecialchars($category['name']) ?></h3>
                                <p><?= htmlspecialchars($category['description']) ?></p>
                            </div>
                            <span class="category-card__count"><?= (int)$category['product_count'] ?> товаров</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="section-block section-block--muted">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow">Хиты и новинки</span>
                        <h2>Популярные товары</h2>
                    </div>
                    <a href="<?= BASE_URL ?>/catalog.php" class="text-link">Смотреть всё</a>
                </div>

                <div class="products-grid">
                    <?php foreach ($featuredProducts as $product): ?>
                        <?php include 'views/product-card.php'; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="section-block">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow">Скидки</span>
                        <h2>Спецпредложения</h2>
                    </div>
                    <a href="<?= BASE_URL ?>/catalog.php?discount=1" class="text-link">Смотреть всё</a>
                </div>

                <?php if (!empty($activePromotions)): ?>
                    <div class="benefits-grid" style="margin-bottom:1.5rem;">
                        <?php foreach ($activePromotions as $promotion): ?>
                            <article class="benefit-card">
                                <i class="fas fa-percent"></i>
                                <h3><?= htmlspecialchars($promotion['name']) ?></h3>
                                <p><?= htmlspecialchars($promotion['description'] ?: 'Акция действует на выбранные товары каталога.') ?></p>
                                <span class="text-link" style="display:inline-block;margin-top:0.5rem;">
                                    <?= htmlspecialchars(ct_format_promotion_label($promotion)) ?> · до <?= date('d.m.Y', strtotime($promotion['end_date'])) ?>
                                    <?php if (!empty($promotion['products_count'])): ?>
                                        · <?= (int)$promotion['products_count'] ?> товар<?= ((int)$promotion['products_count'] % 10 === 1 && (int)$promotion['products_count'] % 100 !== 11) ? '' : (((int)$promotion['products_count'] % 10 >= 2 && (int)$promotion['products_count'] % 10 <= 4 && !in_array((int)$promotion['products_count'] % 100, [12,13,14], true)) ? 'а' : 'ов') ?>
                                    <?php endif; ?>
                                </span>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($specialOfferProducts)): ?>
                    <div class="products-grid">
                        <?php foreach ($specialOfferProducts as $product): ?>
                            <?php include 'views/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <h3>Сейчас активных спецпредложений нет</h3>
                        <p>Товары появятся здесь автоматически, если у них есть старая цена выше текущей или на них действует активная акция.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="section-block">
            <div class="container benefits-grid">
                <article class="benefit-card">
                    <i class="fas fa-tags"></i>
                    <h3>Бренды</h3>
                    <p>Список производителей в каталоге.</p>
                </article>
                <article class="benefit-card">
                    <i class="fas fa-box-open"></i>
                    <h3>Комплектующие</h3>
                    <p>Процессоры, видеокарты, память, SSD и блоки питания.</p>
                </article>
                <article class="benefit-card">
                    <i class="fas fa-sliders"></i>
                    <h3>Получение</h3>
                    <p>ПВЗ, самовывоз или доставка по адресу.</p>
                </article>
            </div>
        </section>
    </main>

    <?php include 'views/footer.php'; ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
