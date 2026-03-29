<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$db = Database::getInstance();

// Получаем или создаем ID сессии сравнения
if (!isset($_SESSION['compare_session_id'])) {
    $_SESSION['compare_session_id'] = bin2hex(random_bytes(16));
}

$sessionId = $_SESSION['compare_session_id'];

// Добавление товара в сравнение
if (isset($_GET['add'])) {
    $productId = intval($_GET['add']);

    // Проверяем, есть ли уже сессия
    $session = $db->fetchOne("SELECT * FROM DW_compare_sessions WHERE id = ?", [$sessionId]);
    if (!$session) {
        $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        $db->insert('DW_compare_sessions', [
            'id' => $sessionId,
            'user_id' => $userId
        ]);
    }

    // Добавляем товар
    try {
        $db->insert('DW_compare_items', [
            'session_id' => $sessionId,
            'product_id' => $productId
        ]);
    } catch (Exception $e) {
        // Товар уже в сравнении
    }

    $redirectUrl = isset($_GET['redirect']) ? trim((string)$_GET['redirect']) : '';
    if ($redirectUrl !== '' && strpos($redirectUrl, '/') === 0) {
        header('Location: ' . $redirectUrl);
    } else {
        header('Location: ' . BASE_URL . '/compare.php');
    }
    exit;
}

// Удаление товара из сравнения
if (isset($_GET['remove'])) {
    $productId = intval($_GET['remove']);
    $db->query("DELETE FROM DW_compare_items WHERE session_id = ? AND product_id = ?", 
               [$sessionId, $productId]);
    header('Location: ' . BASE_URL . '/compare.php');
    exit;
}

// Очистка сравнения
if (isset($_GET['clear'])) {
    $db->query("DELETE FROM DW_compare_items WHERE session_id = ?", [$sessionId]);
    header('Location: ' . BASE_URL . '/compare.php');
    exit;
}

// Получаем товары для сравнения
$compareItems = $db->fetchAll("
    SELECT p.*, b.name as brand_name, c.name as category_name,
           (SELECT image_url FROM DW_product_images 
            WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) as image,
           ci.added_at
    FROM DW_compare_items ci
    JOIN DW_products p ON ci.product_id = p.id
    LEFT JOIN DW_brands b ON p.brand_id = b.id
    LEFT JOIN DW_categories c ON p.category_id = c.id
    WHERE ci.session_id = ? AND p.is_active = 1
    ORDER BY ci.added_at DESC
    LIMIT 10
", [$sessionId]);

foreach ($compareItems as &$item) {
    $item['price'] = (float)$item['price'];
    $item['old_price'] = $item['old_price'] !== null ? (float)$item['old_price'] : null;
    $item['stock_quantity'] = (int)$item['stock_quantity'];
    $item['brand_name'] = $item['brand_name'] ?: '—';
    $item['category_name'] = $item['category_name'] ?: '—';
    $item['image'] = buildImageUrl($item['image']);
}
unset($item);
applyPromotionsToProducts($db, $compareItems);

// Получаем атрибуты для сравнения
$attributes = [];
if (!empty($compareItems)) {
    $productIds = array_column($compareItems, 'id');
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));

    // Получаем атрибуты товаров
    $productAttrs = $db->fetchAll("
        SELECT DISTINCT a.id, a.name, a.type, a.unit
        FROM DW_attributes a
        WHERE EXISTS (
            SELECT 1 FROM DW_product_attribute_values pav 
            WHERE pav.attribute_id = a.id AND pav.product_id IN ($placeholders)
        ) OR EXISTS (
            SELECT 1 FROM DW_product_attribute_numeric pan 
            WHERE pan.attribute_id = a.id AND pan.product_id IN ($placeholders)
        )
        ORDER BY a.name
    ", array_merge($productIds, $productIds));

    foreach ($productAttrs as $attr) {
        $attributes[$attr['id']] = $attr;

        // Получаем значения для каждого товара
        foreach ($compareItems as &$item) {
            if ($attr['type'] === 'select') {
                $value = $db->fetchOne("
                    SELECT av.value 
                    FROM DW_product_attribute_values pav
                    JOIN DW_attribute_values av ON pav.value_id = av.id
                    WHERE pav.product_id = ? AND pav.attribute_id = ?
                ", [$item['id'], $attr['id']]);
                $item['attributes'][$attr['id']] = $value ? $value['value'] : '-';
            } elseif ($attr['type'] === 'number') {
                $value = $db->fetchOne("
                    SELECT numeric_value 
                    FROM DW_product_attribute_numeric 
                    WHERE product_id = ? AND attribute_id = ?
                ", [$item['id'], $attr['id']]);
                $item['attributes'][$attr['id']] = $value ? $value['numeric_value'] . ($attr['unit'] ? ' ' . $attr['unit'] : '') : '-';
            } else {
                $item['attributes'][$attr['id']] = '-';
            }
        }
        unset($item);
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Сравнение товаров - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .compare-page {
            padding: 2rem 0 3rem;
        }

        .compare-container {
            display: grid;
            gap: 1.5rem;
        }

        .compare-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1.25rem;
            padding: 1.5rem;
            border-radius: 28px;
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.98), rgba(124, 58, 237, 0.92));
            color: #fff;
            box-shadow: 0 28px 60px rgba(37, 99, 235, 0.18);
        }

        .compare-header h1 {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            margin-top: 0.9rem;
            font-size: clamp(1.8rem, 4vw, 2.5rem);
            line-height: 1.08;
        }

        .compare-header p {
            margin-top: 0.8rem;
            max-width: 42rem;
            opacity: 0.92;
        }

        .compare-header .eyebrow {
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
        }

        .compare-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .compare-actions .btn {
            min-height: 48px;
            border-radius: 16px;
        }

        .compare-header .btn-outline {
            border-color: rgba(255, 255, 255, 0.35);
            color: #fff;
            background: rgba(255, 255, 255, 0.06);
        }

        .compare-header .btn-outline:hover {
            border-color: rgba(255, 255, 255, 0.8);
            color: #fff;
            background: rgba(255, 255, 255, 0.12);
        }

        .compare-header .btn-primary {
            background: #fff;
            color: #1d4ed8;
        }

        .compare-table-wrap {
            overflow-x: auto;
            border: 1px solid rgba(226, 232, 240, 0.95);
            border-radius: 28px;
            background: rgba(255, 255, 255, 0.92);
            box-shadow: 0 24px 55px rgba(15, 23, 42, 0.08);
        }

        .compare-table {
            width: max-content;
            min-width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
        }

        .compare-table th,
        .compare-table td {
            min-width: 280px;
            padding: 1rem;
            border-right: 1px solid #e5e7eb;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            background: rgba(255, 255, 255, 0.92);
            color: #1f2937;
        }

        .compare-table tr:last-child th,
        .compare-table tr:last-child td {
            border-bottom: none;
        }

        .compare-table th:last-child,
        .compare-table td:last-child {
            border-right: none;
        }

        .compare-table .compare-row-title {
            position: sticky;
            left: 0;
            z-index: 3;
            min-width: 220px;
            width: 220px;
            font-weight: 700;
            color: #475569;
            background: #f8fbff;
        }

        .compare-table .compare-row-title.compare-row-title--top {
            z-index: 4;
        }

        .compare-table .compare-product-cell {
            padding: 1.3rem 1rem;
        }

        .compare-product {
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.75rem;
        }

        .compare-product-image {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 170px;
            width: 100%;
            padding: 0.85rem;
            border-radius: 20px;
            background: linear-gradient(180deg, #fbfdff, #eef4ff);
            text-decoration: none;
        }

        .compare-product-image img {
            max-height: 100%;
            max-width: 100%;
            object-fit: contain;
        }

        .compare-product-title {
            font-size: 0.98rem;
            line-height: 1.35;
            min-height: 2.8em;
            margin: 0;
        }

        .compare-product-title a {
            color: #111827;
            text-decoration: none;
        }

        .compare-product-title a:hover {
            color: #2563eb;
        }

        .compare-product-price {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--primary-color);
            margin-bottom: 0.2rem;
        }

        .compare-product-actions {
            width: 100%;
            display: grid;
            gap: 0.75rem;
        }

        .compare-product-actions .btn {
            width: 100%;
            min-height: 44px;
            justify-content: center;
        }

        .compare-mobile-list {
            display: none;
        }

        .compare-mobile-card {
            border: 1px solid rgba(226, 232, 240, 0.95);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.96);
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .compare-mobile-product {
            padding: 1rem;
            display: grid;
            gap: 0.85rem;
            border-bottom: 1px solid #e5e7eb;
        }

        .compare-mobile-product .compare-product-image {
            height: 180px;
        }

        .compare-mobile-table {
            display: grid;
        }

        .compare-mobile-row {
            display: grid;
            grid-template-columns: minmax(104px, 42%) 1fr;
            gap: 0.75rem;
            padding: 0.95rem 1rem;
            border-bottom: 1px solid #e5e7eb;
            align-items: start;
        }

        .compare-mobile-row:last-child {
            border-bottom: none;
        }

        .compare-mobile-label {
            font-weight: 700;
            color: #475569;
        }

        .compare-mobile-value {
            color: #111827;
            min-width: 0;
            word-break: break-word;
        }

        .compare-empty {
            text-align: center;
            padding: 3rem 2rem;
            border-radius: 28px;
            background: rgba(255, 255, 255, 0.94);
            border: 1px dashed #cbd5e1;
            box-shadow: 0 24px 55px rgba(15, 23, 42, 0.05);
        }

        .compare-empty-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 84px;
            height: 84px;
            border-radius: 26px;
            background: #eef4ff;
            color: #2563eb;
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .attribute-diff {
            background: #fff7ed;
            color: #9a3412;
        }

        .attribute-same {
            background: #ecfdf5;
            color: #047857;
        }

        .compare-reco {
            display: grid;
            gap: 1rem;
        }

        @media (max-width: 1180px) {
            html, body {
                overflow-x: hidden;
            }

            .compare-page {
                padding-top: 1rem;
            }

            .compare-header {
                flex-direction: column;
                align-items: stretch;
            }

            .compare-actions {
                width: 100%;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .compare-actions .btn {
                width: 100%;
                justify-content: center;
            }

            .compare-table-wrap {
                display: none;
            }

            .compare-mobile-list {
                display: grid;
                gap: 1rem;
                width: 100%;
            }
        }

        @media (max-width: 900px) {
            html, body {
                overflow-x: hidden;
            }

            .compare-page {
                padding-top: 1rem;
            }

            .compare-header {
                flex-direction: column;
                align-items: stretch;
            }

            .compare-actions {
                width: 100%;
                display: grid;
                grid-template-columns: 1fr 1fr;
            }

            .compare-actions .btn {
                width: 100%;
                justify-content: center;
            }

            .compare-table-wrap {
                display: none;
            }

            .compare-mobile-list {
                display: grid;
                gap: 1rem;
                width: 100%;
            }
        }

        @media (max-width: 640px) {
            .compare-header,
            .compare-empty,
            .compare-mobile-card {
                border-radius: 22px;
            }

            .compare-mobile-product .compare-product-image {
                height: 150px;
            }

            .compare-actions,
            .compare-product-actions {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 367px) {
            .compare-page {
                padding-top: 0.75rem;
            }

            .compare-container {
                gap: 1rem;
            }

            .compare-header {
                padding: 1rem;
                border-radius: 18px;
            }

            .compare-header h1 {
                font-size: 1.65rem;
            }

            .compare-header p {
                font-size: 0.95rem;
            }

            .compare-actions .btn,
            .compare-product-actions .btn {
                min-height: 42px;
                font-size: 0.92rem;
                padding-left: 0.85rem;
                padding-right: 0.85rem;
            }

            .compare-mobile-card {
                border-radius: 18px;
            }

            .compare-mobile-product,
            .compare-mobile-row {
                padding-left: 0.8rem;
                padding-right: 0.8rem;
            }

            .compare-mobile-row {
                grid-template-columns: minmax(92px, 42%) 1fr;
                gap: 0.6rem;
            }

            .compare-mobile-label,
            .compare-mobile-value {
                font-size: 0.94rem;
            }
        }
</style>
</head>
<body>
    <?php include 'views/header.php'; ?>

    <main class="container compare-page">
        <div class="compare-container">
            <div class="compare-header">
                <div>
                    <span class="eyebrow">CompTech compare</span>
                    <h1><i class="fas fa-balance-scale"></i> Сравнение товаров</h1>
                    <p>Сопоставь цену, наличие и ключевые характеристики. Сейчас в списке: <?= count($compareItems) ?> <?= count($compareItems) === 1 ? 'товар' : (count($compareItems) < 5 ? 'товара' : 'товаров') ?>.</p>
                </div>

                <div class="compare-actions">
                    <?php if (!empty($compareItems)): ?>
                    <a href="?clear=1" class="btn btn-outline" onclick="return confirm('Очистить список сравнения?')">
                        <i class="fas fa-trash"></i> Очистить
                    </a>
                    <a href="<?= BASE_URL ?>/catalog.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Добавить еще
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($compareItems)): ?>
            <div class="compare-empty">
                <div class="compare-empty-icon">
                    <i class="fas fa-balance-scale"></i>
                </div>
                <h2>Список сравнения пуст</h2>
                <p>Добавьте товары для сравнения их характеристик</p>
                <a href="<?= BASE_URL ?>/catalog.php" class="btn btn-primary mt-3">
                    <i class="fas fa-shopping-bag"></i> Перейти в каталог
                </a>
            </div>
            <?php else: ?>
            <div class="compare-table-wrap">
                <table class="compare-table" aria-label="Таблица сравнения товаров">
                    <tbody>
                        <tr>
                            <th scope="row" class="compare-row-title compare-row-title--top">Товары</th>
                            <?php foreach ($compareItems as $item): ?>
                            <td class="compare-product-cell">
                                <div class="compare-product">
                                    <a href="<?= buildProductUrl($item['slug']) ?>" class="compare-product-image">
                                        <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                    </a>
                                    <h3 class="compare-product-title">
                                        <a href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['name']) ?></a>
                                    </h3>
                                    <div class="compare-product-price"><?= number_format($item['price'], 0, ',', ' ') ?> ₽</div>
                                    <div class="compare-product-actions">
                                        <button class="btn btn-primary add-to-cart" data-product-id="<?= $item['id'] ?>">
                                            <i class="fas fa-cart-plus"></i> В корзину
                                        </button>
                                        <a href="?remove=<?= $item['id'] ?>" class="btn btn-outline">
                                            <i class="fas fa-trash"></i> Убрать
                                        </a>
                                    </div>
                                </div>
                            </td>
                            <?php endforeach; ?>
                        </tr>

                        <tr>
                            <th scope="row" class="compare-row-title">Цена</th>
                            <?php foreach ($compareItems as $item): ?>
                            <td><?= number_format($item['price'], 0, ',', ' ') ?> ₽</td>
                            <?php endforeach; ?>
                        </tr>

                        <tr>
                            <th scope="row" class="compare-row-title">Бренд</th>
                            <?php foreach ($compareItems as $item): ?>
                            <td><?= htmlspecialchars($item['brand_name']) ?></td>
                            <?php endforeach; ?>
                        </tr>

                        <tr>
                            <th scope="row" class="compare-row-title">Категория</th>
                            <?php foreach ($compareItems as $item): ?>
                            <td><?= htmlspecialchars($item['category_name']) ?></td>
                            <?php endforeach; ?>
                        </tr>

                        <tr>
                            <th scope="row" class="compare-row-title">Наличие</th>
                            <?php foreach ($compareItems as $item): ?>
                            <td><?php if ($item['stock_quantity'] > 10): ?><span class="text-success">В наличии</span><?php elseif ($item['stock_quantity'] > 0): ?><span class="text-warning">Мало</span><?php else: ?><span class="text-danger">Нет в наличии</span><?php endif; ?></td>
                            <?php endforeach; ?>
                        </tr>

                        <?php foreach ($attributes as $attrId => $attr): ?>
                        <tr>
                            <th scope="row" class="compare-row-title">
                                <?= htmlspecialchars($attr['name']) ?><?php if ($attr['unit']): ?> <small class="text-muted">(<?= htmlspecialchars($attr['unit']) ?>)</small><?php endif; ?>
                            </th>
                            <?php foreach ($compareItems as $item):
                                $value = $item['attributes'][$attrId] ?? '-';
                                $cellClass = '';
                                if (count($compareItems) > 1) {
                                    $allValues = [];
                                    foreach ($compareItems as $ci) {
                                        $allValues[] = $ci['attributes'][$attrId] ?? null;
                                    }
                                    $firstValue = $allValues[0] ?? null;
                                    $allSame = true;
                                    foreach ($allValues as $v) {
                                        if ($v !== $firstValue) {
                                            $allSame = false;
                                            break;
                                        }
                                    }
                                    if ($allSame && $firstValue !== '-' && $firstValue !== null) {
                                        $cellClass = 'attribute-same';
                                    } elseif (!$allSame && $value !== '-' && $value !== null) {
                                        $cellClass = 'attribute-diff';
                                    }
                                }
                            ?>
                            <td class="<?= $cellClass ?>"><?= htmlspecialchars($value) ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="compare-mobile-list">
                <?php foreach ($compareItems as $item): ?>
                <article class="compare-mobile-card">
                    <div class="compare-mobile-product">
                        <a href="<?= buildProductUrl($item['slug']) ?>" class="compare-product-image">
                            <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                        </a>
                        <h3 class="compare-product-title">
                            <a href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['name']) ?></a>
                        </h3>
                        <div class="compare-product-price"><?= number_format($item['price'], 0, ',', ' ') ?> ₽</div>
                        <div class="compare-product-actions">
                            <button class="btn btn-primary add-to-cart" data-product-id="<?= $item['id'] ?>">
                                <i class="fas fa-cart-plus"></i> В корзину
                            </button>
                            <a href="?remove=<?= $item['id'] ?>" class="btn btn-outline">
                                <i class="fas fa-trash"></i> Убрать
                            </a>
                        </div>
                    </div>
                    <div class="compare-mobile-table">
                        <div class="compare-mobile-row">
                            <div class="compare-mobile-label">Цена</div>
                            <div class="compare-mobile-value"><?= number_format($item['price'], 0, ',', ' ') ?> ₽</div>
                        </div>
                        <div class="compare-mobile-row">
                            <div class="compare-mobile-label">Бренд</div>
                            <div class="compare-mobile-value"><?= htmlspecialchars($item['brand_name']) ?></div>
                        </div>
                        <div class="compare-mobile-row">
                            <div class="compare-mobile-label">Категория</div>
                            <div class="compare-mobile-value"><?= htmlspecialchars($item['category_name']) ?></div>
                        </div>
                        <div class="compare-mobile-row">
                            <div class="compare-mobile-label">Наличие</div>
                            <div class="compare-mobile-value"><?php if ($item['stock_quantity'] > 10): ?><span class="text-success">В наличии</span><?php elseif ($item['stock_quantity'] > 0): ?><span class="text-warning">Мало</span><?php else: ?><span class="text-danger">Нет в наличии</span><?php endif; ?></div>
                        </div>
                        <?php foreach ($attributes as $attrId => $attr):
                            $value = $item['attributes'][$attrId] ?? '-';
                            $rowClass = 'compare-mobile-row';
                            if (count($compareItems) > 1) {
                                $allValues = [];
                                foreach ($compareItems as $ci) {
                                    $allValues[] = $ci['attributes'][$attrId] ?? null;
                                }
                                $firstValue = $allValues[0] ?? null;
                                $allSame = true;
                                foreach ($allValues as $v) {
                                    if ($v !== $firstValue) {
                                        $allSame = false;
                                        break;
                                    }
                                }
                                if ($allSame && $firstValue !== '-' && $firstValue !== null) {
                                    $rowClass .= ' attribute-same';
                                } elseif (!$allSame && $value !== '-' && $value !== null) {
                                    $rowClass .= ' attribute-diff';
                                }
                            }
                        ?>
                        <div class="<?= $rowClass ?>">
                            <div class="compare-mobile-label"><?= htmlspecialchars($attr['name']) ?><?php if ($attr['unit']): ?> (<?= htmlspecialchars($attr['unit']) ?>)<?php endif; ?></div>
                            <div class="compare-mobile-value"><?= htmlspecialchars($value) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <!-- Рекомендации на основе сравнения -->
            <?php if (count($compareItems) >= 2): 
                $categoryIds = array_unique(array_column($compareItems, 'category_id'));
                $placeholdersCat = implode(',', array_fill(0, count($categoryIds), '?'));
                $excludeIds = array_column($compareItems, 'id');
                $placeholdersEx = implode(',', array_fill(0, count($excludeIds), '?'));
                $paramsRec = array_merge($categoryIds, $excludeIds);

                $recommended = $db->fetchAll("
                    SELECT p.*, b.name as brand_name,
                           (SELECT image_url FROM DW_product_images 
                            WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) as image
                    FROM DW_products p
                    JOIN DW_brands b ON p.brand_id = b.id
                    WHERE p.category_id IN (" . $placeholdersCat . ")
                      AND p.is_active = 1
                      AND p.id NOT IN (" . $placeholdersEx . ")
                    ORDER BY p.is_featured DESC, p.created_at DESC
                    LIMIT 4
                ", $paramsRec);
                applyPromotionsToProducts($db, $recommended);
                attachProductReviewStats($db, $recommended);

                if (!empty($recommended)):
            ?>
            <div class="compare-reco mt-5">
                <div class="section-heading section-heading--compact">
                    <div>
                        <span class="eyebrow">Подборка</span>
                        <h2><i class="fas fa-lightbulb"></i> Рекомендуем посмотреть</h2>
                    </div>
                </div>
                <div class="products-grid mt-3">
                    <?php foreach ($recommended as $product): 
                        include 'views/product-card.php';
                    endforeach; ?>
                </div>
            </div>
            <?php endif; endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'views/footer.php'; ?>

    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
