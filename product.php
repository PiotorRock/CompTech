<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$db = Database::getInstance();
$slug = $_GET['slug'] ?? null;
$headerSearchValue = '';

if (!$slug) {
    header('Location: ' . BASE_URL . '/catalog.php');
    exit;
}

function ct_build_product_review_redirect_url($slug, $params = []) {
    $base = BASE_URL . '/product/' . rawurlencode((string)$slug);
    if (!empty($params)) {
        $base .= '?' . http_build_query($params);
    }
    return $base;
}

$product = $db->fetchOne("\n    SELECT p.*, b.name AS brand_name, c.name AS category_name, c.slug AS category_slug\n    FROM DW_products p\n    JOIN DW_brands b ON p.brand_id = b.id\n    JOIN DW_categories c ON p.category_id = c.id\n    WHERE p.slug = ?\n    LIMIT 1\n", [$slug]);
if ($product) {
    $promoProducts = [$product];
    applyPromotionsToProducts($db, $promoProducts);
    $product = $promoProducts[0];
}

if ($product && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $reviewAction = isset($_POST['review_action']) ? trim((string)$_POST['review_action']) : '';
    $currentUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $isAdminReviewer = !empty($_SESSION['is_admin']) || !empty($_SESSION['is_super_admin']);

    if ($reviewAction === 'save') {
        if ($currentUserId <= 0) {
            $redirectTarget = (string)($_SERVER['REQUEST_URI'] ?? (BASE_URL . '/product/' . rawurlencode($slug)));
            if ($redirectTarget === '' || strpos($redirectTarget, BASE_URL) !== 0) {
                $redirectTarget = BASE_URL . '/product/' . rawurlencode($slug);
            }
            header('Location: ' . BASE_URL . '/auth.php?redirect=' . urlencode(substr($redirectTarget, strlen(BASE_URL))));
            exit;
        }

        $result = saveProductReview(
            $db,
            $currentUserId,
            (int)$product['id'],
            (int)($_POST['rating'] ?? 0),
            (string)($_POST['comment'] ?? '')
        );

        $query = ['review_notice' => !empty($result['success']) ? 'saved' : 'error'];
        if (empty($result['success'])) {
            $query['review_message'] = (string)($result['error'] ?? 'Не удалось сохранить отзыв');
        }
        header('Location: ' . ct_build_product_review_redirect_url($slug, $query));
        exit;
    }

    if ($reviewAction === 'delete') {
        if ($currentUserId <= 0) {
            header('Location: ' . BASE_URL . '/auth.php?redirect=' . urlencode('/product/' . rawurlencode($slug)));
            exit;
        }

        $result = deleteProductReview(
            $db,
            (int)($_POST['review_id'] ?? 0),
            $currentUserId,
            $isAdminReviewer
        );

        $query = ['review_notice' => !empty($result['success']) ? 'deleted' : 'error'];
        if (empty($result['success'])) {
            $query['review_message'] = (string)($result['error'] ?? 'Не удалось удалить отзыв');
        }
        header('Location: ' . ct_build_product_review_redirect_url($slug, $query));
        exit;
    }
}

if (!$product) {
    http_response_code(404);
}

$images = [];
$specs = [];
$relatedProducts = [];
$reviews = [];
$reviewStats = ['total_reviews' => 0, 'average_rating' => 0.0];
$userReview = null;
$userCanReview = false;

$builderTypeMap = [
    'processors' => 'cpu',
    'motherboards' => 'motherboard',
    'video-cards' => 'gpu',
    'memory' => 'ram',
    'storage' => 'storage',
    'power-supplies' => 'psu',
    'cases' => 'case',
    'cooling' => 'cooler',
];
$builderComponentType = null;
if ($product && isset($builderTypeMap[$product['category_slug']])) {
    $builderComponentType = $builderTypeMap[$product['category_slug']];
}

if ($product) {
    $images = $db->fetchAll("\n        SELECT image_url, alt_text, sort_order, is_main\n        FROM DW_product_images\n        WHERE product_id = ?\n        ORDER BY is_main DESC, sort_order ASC, id ASC\n    ", [$product['id']]);

    if (!$images) {
        $images[] = [
            'image_url' => BASE_URL . '/assets/images/no-image.png',
            'alt_text' => $product['name'],
            'sort_order' => 1,
            'is_main' => 1
        ];
    }

    $rawNumericSpecs = $db->fetchAll("\n        SELECT a.name, a.unit, a.sort_order, pan.numeric_value\n        FROM DW_product_attribute_numeric pan\n        JOIN DW_attributes a ON a.id = pan.attribute_id\n        WHERE pan.product_id = ?\n        ORDER BY a.sort_order ASC, a.name ASC\n    ", [$product['id']]);

    $rawSelectSpecs = $db->fetchAll("\n        SELECT a.name, a.sort_order, av.value\n        FROM DW_product_attribute_values pav\n        JOIN DW_attributes a ON a.id = pav.attribute_id\n        JOIN DW_attribute_values av ON av.id = pav.value_id\n        WHERE pav.product_id = ?\n        ORDER BY a.sort_order ASC, a.name ASC, av.sort_order ASC, av.value ASC\n    ", [$product['id']]);

    foreach ($rawNumericSpecs as $row) {
        $value = (float)$row['numeric_value'];
        $formatted = floor($value) == $value ? (string)(int)$value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        $specs[$row['name']] = [
            'sort_order' => (int)$row['sort_order'],
            'value' => trim($formatted . ' ' . ($row['unit'] ?? ''))
        ];
    }

    foreach ($rawSelectSpecs as $row) {
        if (!isset($specs[$row['name']])) {
            $specs[$row['name']] = [
                'sort_order' => (int)$row['sort_order'],
                'value' => []
            ];
        }
        if (!is_array($specs[$row['name']]['value'])) {
            $specs[$row['name']]['value'] = [$specs[$row['name']]['value']];
        }
        $specs[$row['name']]['value'][] = $row['value'];
    }

    uasort($specs, function ($a, $b) {
        return ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0);
    });

    foreach ($specs as $name => $data) {
        if (is_array($data['value'])) {
            $specs[$name]['value'] = implode(', ', array_unique($data['value']));
        }
    }

    $relatedProducts = $db->fetchAll("\n        SELECT p.*, b.name as brand_name,\n               (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image\n        FROM DW_products p\n        JOIN DW_brands b ON p.brand_id = b.id\n        WHERE p.category_id = ? AND p.id <> ? AND p.is_active = 1\n        ORDER BY p.is_featured DESC, p.created_at DESC\n        LIMIT 4\n    ", [$product['category_id'], $product['id']]);
    applyPromotionsToProducts($db, $relatedProducts);
    attachProductReviewStats($db, $relatedProducts);

    $reviewStats = getProductReviewStats($db, (int)$product['id']);
    $reviews = getProductReviews($db, (int)$product['id']);

    if (!empty($_SESSION['user_id'])) {
        $userReview = getUserProductReview($db, (int)$_SESSION['user_id'], (int)$product['id']);
        $userCanReview = canUserReviewProduct($db, (int)$_SESSION['user_id'], (int)$product['id']);
    }
}

$reviewNotice = null;
if (!empty($_GET['review_notice'])) {
    $noticeCode = (string)$_GET['review_notice'];
    if ($noticeCode === 'saved') {
        $reviewNotice = ['type' => 'success', 'text' => 'Отзыв сохранён.'];
    } elseif ($noticeCode === 'deleted') {
        $reviewNotice = ['type' => 'success', 'text' => 'Отзыв удалён.'];
    } elseif ($noticeCode === 'error') {
        $reviewNotice = ['type' => 'danger', 'text' => trim((string)($_GET['review_message'] ?? 'Не удалось выполнить действие с отзывом.'))];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $product ? htmlspecialchars($product['name']) . ' — CompTech' : 'Товар не найден — CompTech' ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include 'views/header.php'; ?>

    <main class="container">
        <?php if (!$product): ?>
            <section class="empty-state empty-state--page">
                <i class="fas fa-box-open"></i>
                <h1>Товар не найден</h1>
                <p>Похоже, ссылка устарела или товар был удалён из каталога.</p>
                <a href="<?= BASE_URL ?>/catalog.php" class="btn btn-primary">Вернуться в каталог</a>
            </section>
        <?php else: ?>
            <nav class="breadcrumbs" aria-label="Хлебные крошки">
                <a href="<?= BASE_URL ?>/">Главная</a>
                <span>/</span>
                <a href="<?= BASE_URL ?>/catalog.php">Каталог</a>
                <span>/</span>
                <a href="<?= BASE_URL ?>/catalog/<?= htmlspecialchars($product['category_slug']) ?>"><?= htmlspecialchars($product['category_name']) ?></a>
                <span>/</span>
                <span><?= htmlspecialchars($product['name']) ?></span>
            </nav>

            <section class="product-shell">
                <div class="product-gallery">
                    <div class="product-gallery__main">
                        <?php $mainImage = $images[0]; ?>
                        <img id="product-main-image" src="<?= htmlspecialchars($mainImage['image_url']) ?>" alt="<?= htmlspecialchars($mainImage['alt_text'] ?: $product['name']) ?>">
                    </div>
                    <div class="product-gallery__thumbs">
                        <?php foreach ($images as $index => $image): ?>
                            <button
                                class="gallery-thumb <?= $index === 0 ? 'is-active' : '' ?>"
                                type="button"
                                data-image-src="<?= htmlspecialchars($image['image_url'], ENT_QUOTES) ?>"
                                data-image-alt="<?= htmlspecialchars($image['alt_text'] ?: $product['name'], ENT_QUOTES) ?>"
                            >
                                <img src="<?= htmlspecialchars($image['image_url']) ?>" alt="<?= htmlspecialchars($image['alt_text'] ?: $product['name']) ?>">
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="product-summary">
                    <div class="product-summary__top">
                        <span class="eyebrow"><?= htmlspecialchars($product['brand_name']) ?></span>
                        <h1><?= htmlspecialchars($product['name']) ?></h1>
                        <div class="product-rating-inline" aria-label="Рейтинг товара">
                            <div class="rating-stars" aria-hidden="true">
                                <?php $roundedAverage = (int)round((float)$reviewStats['average_rating']); ?>
                                <?php for ($star = 1; $star <= 5; $star++): ?>
                                    <span class="<?= $star <= $roundedAverage ? 'is-active' : '' ?>">★</span>
                                <?php endfor; ?>
                            </div>
                            <strong><?= $reviewStats['total_reviews'] > 0 ? htmlspecialchars(number_format((float)$reviewStats['average_rating'], 1, ',', ' ')) : '0,0' ?></strong>
                            <span><?= (int)$reviewStats['total_reviews'] ?> <?= ((int)$reviewStats['total_reviews'] % 10 === 1 && (int)$reviewStats['total_reviews'] % 100 !== 11) ? 'отзыв' : (((int)$reviewStats['total_reviews'] % 10 >= 2 && (int)$reviewStats['total_reviews'] % 10 <= 4 && !in_array((int)$reviewStats['total_reviews'] % 100, [12,13,14], true)) ? 'отзыва' : 'отзывов') ?></span>
                        </div>
                        <?php if (!empty($product['short_description'])): ?>
                            <p class="product-lead"><?= htmlspecialchars($product['short_description']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="product-price-box">
                        <div>
                            <?php if (!empty($product['old_price']) && $product['old_price'] > $product['price']): ?>
                                <span class="old-price"><?= number_format($product['old_price'], 0, ',', ' ') ?> ₽</span>
                            <?php endif; ?>
                            <div class="current-price current-price--large"><?= number_format($product['price'], 0, ',', ' ') ?> ₽</div>
                        </div>
                        <span class="availability-badge <?= (int)$product['stock_quantity'] > 0 ? 'in-stock' : 'out-of-stock' ?>">
                            <?= (int)$product['stock_quantity'] > 0 ? 'Есть в наличии' : 'Нет в наличии' ?>
                        </span>
                    </div>

                    <?php if (!empty($product['promotion_name'])): ?>
                        <div style="margin-top:1rem;padding:1rem 1.15rem;border:1px solid #dbe7ff;border-radius:18px;background:#f5f9ff;">
                            <strong><i class="fas fa-percent"></i> <?= htmlspecialchars($product['promotion_name']) ?> <?= !empty($product['promotion_label']) ? '(' . htmlspecialchars($product['promotion_label']) . ')' : '' ?></strong>
                            <?php if (!empty($product['promotion_description'])): ?>
                                <p style="margin:0.45rem 0 0;color:#4b5563;"><?= htmlspecialchars($product['promotion_description']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="product-actions product-actions--wide">
                        <button class="btn btn-primary add-to-cart" data-product-id="<?= $product['id'] ?>">
                            <i class="fas fa-cart-plus"></i>
                            <span>Добавить в корзину</span>
                        </button>
                        <button class="btn btn-outline add-to-wishlist" data-product-id="<?= $product['id'] ?>">
                            <i class="far fa-heart"></i>
                            <span>В избранное</span>
                        </button>
                        <a class="btn btn-outline" href="<?= BASE_URL ?>/compare.php?add=<?= (int)$product['id'] ?>&redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('/product/' . $product['slug'])) ?>">
                            <i class="fas fa-balance-scale"></i>
                            <span>Сравнить</span>
                        </a>
                        <?php if ($builderComponentType !== null): ?>
                            <button
                                class="btn btn-outline add-to-builder"
                                type="button"
                                data-builder-type="<?= htmlspecialchars($builderComponentType) ?>"
                                data-product-id="<?= (int)$product['id'] ?>"
                                data-product-name="<?= htmlspecialchars($product['name'], ENT_QUOTES) ?>"
                                data-product-price="<?= htmlspecialchars((string)$product['price'], ENT_QUOTES) ?>"
                                data-product-slug="<?= htmlspecialchars($product['slug'], ENT_QUOTES) ?>"
                                data-product-brand="<?= htmlspecialchars($product['brand_name'], ENT_QUOTES) ?>"
                                data-product-image="<?= htmlspecialchars($mainImage['image_url'], ENT_QUOTES) ?>"
                            >
                                <i class="fas fa-desktop"></i>
                                <span>Добавить в сборку</span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="meta-pills">
                        <span class="meta-pill"><i class="fas fa-barcode"></i> SKU: <?= htmlspecialchars($product['sku']) ?></span>
                        <span class="meta-pill"><i class="fas fa-shield"></i> Гарантия <?= (int)($product['warranty_months'] ?? 24) ?> мес.</span>
                        <?php if (!empty($product['dimensions'])): ?>
                            <span class="meta-pill"><i class="fas fa-ruler-combined"></i> <?= htmlspecialchars($product['dimensions']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="product-content-grid">
                <article class="content-card">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <span class="eyebrow">Описание</span>
                            <h2>О товаре</h2>
                        </div>
                    </div>
                    <div class="rich-text">
                        <?= nl2br(htmlspecialchars($product['description'] ?: 'Описание пока не заполнено.')) ?>
                    </div>
                </article>

                <article class="content-card">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <span class="eyebrow">Характеристики</span>
                            <h2>Основные параметры</h2>
                        </div>
                    </div>
                    <?php if ($specs): ?>
                        <div class="specs-table">
                            <?php foreach ($specs as $name => $data): ?>
                                <div class="spec-row">
                                    <span><?= htmlspecialchars($name) ?></span>
                                    <strong><?= htmlspecialchars($data['value']) ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="muted-text">Для этого товара дополнительные характеристики пока не добавлены.</p>
                    <?php endif; ?>
                </article>
            </section>

            <section class="reviews-section">
                <div class="reviews-layout">
                    <article class="content-card reviews-card reviews-card--sticky">
                        <div class="section-heading section-heading--compact">
                            <div>
                                <span class="eyebrow">Отзывы</span>
                                <h2>Оценки покупателей</h2>
                            </div>
                        </div>

                        <?php if ($reviewNotice): ?>
                            <div class="alert alert-<?= htmlspecialchars($reviewNotice['type']) ?> review-alert">
                                <i class="fas <?= $reviewNotice['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                                <?= htmlspecialchars($reviewNotice['text']) ?>
                            </div>
                        <?php endif; ?>

                        <div class="review-stat-grid">
                            <div class="review-stat">
                                <span class="review-stat__label">Средняя оценка</span>
                                <strong><?= $reviewStats['total_reviews'] > 0 ? htmlspecialchars(number_format((float)$reviewStats['average_rating'], 1, ',', ' ')) : '0,0' ?></strong>
                                <div class="rating-stars" aria-hidden="true">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <span class="<?= $star <= $roundedAverage ? 'is-active' : '' ?>">★</span>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="review-stat">
                                <span class="review-stat__label">Всего отзывов</span>
                                <strong><?= (int)$reviewStats['total_reviews'] ?></strong>
                                <span class="review-stat__muted">Оставляют только покупатели</span>
                            </div>
                        </div>

                        <?php if (!empty($_SESSION['user_id'])): ?>
                            <?php if ($userCanReview || $userReview): ?>
                                <form method="POST" class="review-form">
                                    <input type="hidden" name="review_action" value="save">
                                    <div class="review-form__head">
                                        <h3><?= $userReview ? 'Ваш отзыв' : 'Оставить отзыв' ?></h3>
                                        <span class="review-verified-pill"><i class="fas fa-check-circle"></i> Покупка подтверждена</span>
                                    </div>

                                    <label class="review-label" for="rating">Оценка</label>
                                    <select name="rating" id="rating" required>
                                        <option value="">Выберите оценку</option>
                                        <?php for ($rating = 5; $rating >= 1; $rating--): ?>
                                            <option value="<?= $rating ?>" <?= (int)($userReview['rating'] ?? 0) === $rating ? 'selected' : '' ?>>
                                                <?= $rating ?> <?= $rating === 1 ? 'звезда' : ($rating < 5 ? 'звезды' : 'звёзд') ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>

                                    <label class="review-label" for="comment">Текст отзыва</label>
                                    <textarea name="comment" id="comment" rows="6" required maxlength="2000" placeholder="Расскажите, что понравилось или что можно улучшить"><?= htmlspecialchars($userReview['comment'] ?? '') ?></textarea>

                                    <div class="review-form__actions">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-paper-plane"></i>
                                            <span><?= $userReview ? 'Обновить отзыв' : 'Опубликовать отзыв' ?></span>
                                        </button>
                                    </div>
                                </form>
                                <?php if ($userReview): ?>
                                    <form method="POST" class="review-delete-form review-delete-form--standalone" onsubmit="return confirm('Удалить ваш отзыв?');">
                                        <input type="hidden" name="review_action" value="delete">
                                        <input type="hidden" name="review_id" value="<?= (int)$userReview['id'] ?>">
                                        <button type="submit" class="btn btn-outline">
                                            <i class="fas fa-trash"></i>
                                            <span>Удалить</span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="review-note review-note--muted">
                                    <i class="fas fa-lock"></i>
                                    <div>
                                        <strong>Оставить отзыв может только покупатель.</strong>
                                        <p>Когда этот товар будет в одном из ваших заказов, здесь появится форма для отзыва.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="review-note review-note--muted">
                                <i class="fas fa-user-lock"></i>
                                <div>
                                    <strong>Чтобы оставить отзыв, войдите в аккаунт.</strong>
                                    <p>Отзывы доступны только авторизованным покупателям этого товара.</p>
                                </div>
                                <a class="btn btn-outline" href="<?= BASE_URL ?>/auth.php?redirect=<?= urlencode('/product/' . rawurlencode($product['slug'])) ?>">Войти</a>
                            </div>
                        <?php endif; ?>
                    </article>

                    <article class="content-card reviews-card">
                        <div class="section-heading section-heading--compact">
                            <div>
                                <span class="eyebrow">Лента</span>
                                <h2>Отзывы покупателей</h2>
                            </div>
                        </div>

                        <?php if (empty($reviews)): ?>
                            <div class="review-empty">
                                <i class="fas fa-comment-dots"></i>
                                <strong>Пока нет отзывов</strong>
                                <p>Будьте первым покупателем, который поделится впечатлениями об этом товаре.</p>
                            </div>
                        <?php else: ?>
                            <div class="review-list">
                                <?php foreach ($reviews as $review): ?>
                                    <?php $canDeleteReview = !empty($_SESSION['user_id']) && (((int)$_SESSION['user_id'] === (int)$review['user_id']) || !empty($_SESSION['is_admin']) || !empty($_SESSION['is_super_admin'])); ?>
                                    <article class="review-item">
                                        <div class="review-item__head">
                                            <div>
                                                <div class="review-item__author-row">
                                                    <strong><?= htmlspecialchars($review['author_name']) ?></strong>
                                                    <span class="review-verified-pill review-verified-pill--inline"><i class="fas fa-check-circle"></i> Купил товар</span>
                                                </div>
                                                <div class="review-item__meta">
                                                    <div class="rating-stars" aria-label="Оценка <?= (int)$review['rating'] ?> из 5">
                                                        <?php for ($star = 1; $star <= 5; $star++): ?>
                                                            <span class="<?= $star <= (int)$review['rating'] ? 'is-active' : '' ?>">★</span>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <span><?= htmlspecialchars(date('d.m.Y', strtotime($review['created_at']))) ?></span>
                                                </div>
                                            </div>

                                            <?php if ($canDeleteReview): ?>
                                                <form method="POST" class="review-delete-form" onsubmit="return confirm('Удалить этот отзыв?');">
                                                    <input type="hidden" name="review_action" value="delete">
                                                    <input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm">
                                                        <i class="fas fa-trash"></i>
                                                        <span>Удалить</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                        <div class="review-item__comment">
                                            <?= nl2br(htmlspecialchars($review['comment'])) ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                </div>
            </section>

            <?php if ($relatedProducts): ?>
                <section class="section-block section-block--muted related-section">
                    <div class="section-heading">
                        <div>
                            <span class="eyebrow">Похожие товары</span>
                            <h2>Что ещё посмотреть</h2>
                        </div>
                    </div>
                    <div class="products-grid">
                        <?php foreach ($relatedProducts as $product): ?>
                            <?php include 'views/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php include 'views/footer.php'; ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/product.js"></script>
</body>
</html>
