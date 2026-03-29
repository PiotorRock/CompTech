<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

if (!function_exists('ct_catalog_collect_category_ids_safe')) {
    function ct_catalog_collect_category_ids_safe($db, $rootId) {
        $ids = array((int)$rootId);
        $queue = array((int)$rootId);

        while (!empty($queue)) {
            $currentId = array_shift($queue);
            $children = $db->fetchAll(
                'SELECT id FROM DW_categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order, name',
                array((int)$currentId)
            );

            foreach ($children as $child) {
                $childId = (int)$child['id'];
                if (!in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }
}

if (!function_exists('ct_catalog_build_query_string_safe')) {
    function ct_catalog_build_query_string_safe($overrides) {
        $params = $_GET;

        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '' || $value === array()) {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }

        return http_build_query($params);
    }
}

if (!function_exists('ct_catalog_resolve_image_safe')) {
    function ct_catalog_resolve_image_safe($image) {
        if (!$image) {
            return BASE_URL . '/assets/images/no-image.png';
        }

        if (strpos($image, 'http://') === 0 || strpos($image, 'https://') === 0) {
            return $image;
        }

        if (strpos($image, BASE_URL . '/') === 0) {
            return $image;
        }

        return '/' . ltrim($image, '/');
    }
}

if (!function_exists('ct_catalog_normalize_attribute_filters_safe')) {
    function ct_catalog_normalize_attribute_filters_safe($rawFilters) {
        $normalized = array();

        if (!is_array($rawFilters)) {
            return $normalized;
        }

        foreach ($rawFilters as $slug => $values) {
            $slug = trim((string)$slug);
            if ($slug === '' || !preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
                continue;
            }

            $valueList = is_array($values) ? $values : array($values);
            $cleanValues = array();

            foreach ($valueList as $value) {
                $value = trim((string)$value);
                if ($value === '') {
                    continue;
                }

                if (!in_array($value, $cleanValues, true)) {
                    $cleanValues[] = $value;
                }
            }

            if (!empty($cleanValues)) {
                $normalized[$slug] = $cleanValues;
            }
        }

        ksort($normalized);

        return $normalized;
    }
}

if (!function_exists('ct_catalog_humanize_filter_slug_safe')) {
    function ct_catalog_humanize_filter_slug_safe($slug) {
        $label = str_replace(array('-', '_'), ' ', (string)$slug);
        $label = preg_replace('/\s+/', ' ', $label);
        $label = trim($label);

        if ($label === '') {
            return 'Характеристика';
        }

        return function_exists('mb_convert_case')
            ? mb_convert_case($label, MB_CASE_TITLE, 'UTF-8')
            : ucfirst($label);
    }
}

$db = null;
$categories = array();
$brands = array();
$availableBrands = array();
$products = array();
$categoryCounts = array();
$availableAttributeFilters = array();
$catalogTotalAllProducts = 0;
$catalogMaxPrice = null;
$total = 0;
$totalPages = 1;
$pageTitle = 'Все комплектующие';
$pageSubtitle = 'Ищи по названию, фильтруй по бренду, цене и характеристикам.';
$loadError = '';

$categorySlug = isset($_GET['category']) ? trim($_GET['category']) : '';
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$brandSlug = isset($_GET['brand']) ? trim($_GET['brand']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$minPrice = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? (float)$_GET['min_price'] : null;
$maxPrice = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? (float)$_GET['max_price'] : null;
$discountOnly = isset($_GET['discount']) && (string)$_GET['discount'] === '1';
$attributeFilters = ct_catalog_normalize_attribute_filters_safe(isset($_GET['attrs']) ? $_GET['attrs'] : array());
$page = max(1, (int)(isset($_GET['page']) ? $_GET['page'] : 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;
$currentCategory = null;

try {
    $db = Database::getInstance();

    $categories = $db->fetchAll(
        'SELECT id, parent_id, name, slug FROM DW_categories WHERE is_active = 1 ORDER BY sort_order, name'
    );
    $brands = $db->fetchAll(
        'SELECT id, name, slug FROM DW_brands ORDER BY name'
    );

    if ($categorySlug !== '') {
        $currentCategory = $db->fetchOne(
            'SELECT id, name, slug FROM DW_categories WHERE slug = ? AND is_active = 1 LIMIT 1',
            array($categorySlug)
        );

        if ($currentCategory) {
            $pageTitle = $currentCategory['name'];
        }
    }

    $allProductsRow = $db->fetchOne('SELECT COUNT(*) AS total, MAX(price) AS max_price FROM DW_products WHERE is_active = 1');
    $catalogTotalAllProducts = !empty($allProductsRow['total']) ? (int)$allProductsRow['total'] : 0;
    $catalogMaxPrice = isset($allProductsRow['max_price']) ? (float)$allProductsRow['max_price'] : null;

    foreach ($categories as $categoryItem) {
        $categoryIds = ct_catalog_collect_category_ids_safe($db, (int)$categoryItem['id']);
        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
        $countRow = $db->fetchOne(
            "SELECT COUNT(*) AS total FROM DW_products WHERE is_active = 1 AND category_id IN ($placeholders)",
            $categoryIds
        );
        $categoryCounts[$categoryItem['slug']] = !empty($countRow['total']) ? (int)$countRow['total'] : 0;
    }

    $scopeWhereClauses = array('p.is_active = 1');
    $scopeParams = array();

    if ($categorySlug !== '') {
        if ($currentCategory) {
            $categoryIds = ct_catalog_collect_category_ids_safe($db, (int)$currentCategory['id']);
            if (!empty($categoryIds)) {
                $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
                $scopeWhereClauses[] = "p.category_id IN ($placeholders)";
                $scopeParams = array_merge($scopeParams, $categoryIds);
            }
        } else {
            $scopeWhereClauses[] = '1 = 0';
        }
    }

    if ($searchTerm !== '') {
        $searchLike = '%' . $searchTerm . '%';
        $scopeWhereClauses[] = '(p.name LIKE ? OR p.description LIKE ? OR p.short_description LIKE ? OR p.sku LIKE ? OR b.name LIKE ?)';
        $scopeParams[] = $searchLike;
        $scopeParams[] = $searchLike;
        $scopeParams[] = $searchLike;
        $scopeParams[] = $searchLike;
        $scopeParams[] = $searchLike;
    }

    if ($minPrice !== null) {
        $scopeWhereClauses[] = 'p.price >= ?';
        $scopeParams[] = $minPrice;
    }

    if ($maxPrice !== null) {
        $scopeWhereClauses[] = 'p.price <= ?';
        $scopeParams[] = $maxPrice;
    }

    if ($discountOnly) {
        $scopeWhereClauses[] = "( (p.old_price IS NOT NULL AND p.old_price > p.price) OR EXISTS (
            SELECT 1
            FROM DW_promotion_products pp
            JOIN DW_promotions pr ON pr.id = pp.promotion_id
            WHERE pp.product_id = p.id
              AND pr.is_active = 1
              AND CURDATE() BETWEEN pr.start_date AND pr.end_date
              AND pr.discount_type IN ('percentage', 'fixed')
        ) )";
    }

    $baseFromSql = ' FROM DW_products p JOIN DW_brands b ON p.brand_id = b.id';
    $scopeWhereSql = ' WHERE ' . implode(' AND ', $scopeWhereClauses);

    $availableBrands = $db->fetchAll(
        'SELECT b.id, b.name, b.slug, COUNT(DISTINCT p.id) AS total' . $baseFromSql . $scopeWhereSql . ' GROUP BY b.id, b.name, b.slug ORDER BY b.name ASC',
        $scopeParams
    );

    $attributeScopeClauses = $scopeWhereClauses;
    $attributeScopeParams = $scopeParams;

    if ($brandSlug !== '') {
        $attributeScopeClauses[] = 'b.slug = ?';
        $attributeScopeParams[] = $brandSlug;
    }

    $attributeScopeWhereSql = ' WHERE ' . implode(' AND ', $attributeScopeClauses);
    $attributeRows = $db->fetchAll(
        'SELECT a.id, a.name, a.slug, a.sort_order, av.value, av.sort_order AS value_sort_order, COUNT(DISTINCT p.id) AS total'
        . ' FROM DW_products p'
        . ' JOIN DW_brands b ON p.brand_id = b.id'
        . ' JOIN DW_product_attribute_values pav ON pav.product_id = p.id'
        . ' JOIN DW_attributes a ON a.id = pav.attribute_id AND a.is_filterable = 1 AND a.type = "select"'
        . ' JOIN DW_attribute_values av ON av.id = pav.value_id'
        . $attributeScopeWhereSql
        . ' GROUP BY a.id, a.name, a.slug, a.sort_order, av.value, av.sort_order'
        . ' ORDER BY a.sort_order ASC, a.name ASC, av.sort_order ASC, av.value ASC',
        $attributeScopeParams
    );

    foreach ($attributeRows as $row) {
        $slug = (string)$row['slug'];
        if (!isset($availableAttributeFilters[$slug])) {
            $availableAttributeFilters[$slug] = array(
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'slug' => $slug,
                'sort_order' => (int)$row['sort_order'],
                'options' => array(),
            );
        }

        $availableAttributeFilters[$slug]['options'][] = array(
            'value' => $row['value'],
            'count' => (int)$row['total'],
            'sort_order' => (int)$row['value_sort_order'],
        );
    }

    foreach ($availableAttributeFilters as $slug => $group) {
        $hasMultipleOptions = count($group['options']) > 1;
        $isSelected = isset($attributeFilters[$slug]);

        if (!$hasMultipleOptions && !$isSelected) {
            unset($availableAttributeFilters[$slug]);
        }
    }

    uasort($availableAttributeFilters, function ($a, $b) {
        if ((int)$a['sort_order'] === (int)$b['sort_order']) {
            return strcmp((string)$a['name'], (string)$b['name']);
        }
        return ((int)$a['sort_order'] < (int)$b['sort_order']) ? -1 : 1;
    });

    $sql = 'SELECT p.*, b.name AS brand_name,'
         . ' (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image'
         . $baseFromSql
         . $scopeWhereSql;
    $params = $scopeParams;

    if ($brandSlug !== '') {
        $sql .= ' AND b.slug = ?';
        $params[] = $brandSlug;
    }

    foreach ($attributeFilters as $attributeSlug => $values) {
        if (empty($values)) {
            continue;
        }

        $valuePlaceholders = implode(',', array_fill(0, count($values), '?'));
        $sql .= ' AND EXISTS ('
              . 'SELECT 1 FROM DW_product_attribute_values pavf '
              . 'JOIN DW_attributes af ON af.id = pavf.attribute_id '
              . 'JOIN DW_attribute_values avf ON avf.id = pavf.value_id '
              . 'WHERE pavf.product_id = p.id AND af.slug = ? AND avf.value IN (' . $valuePlaceholders . ')'
              . ')';
        $params[] = $attributeSlug;
        foreach ($values as $value) {
            $params[] = $value;
        }
    }

    $sortSql = ' ORDER BY p.created_at DESC';
    if ($sort === 'popular') {
        $sortSql = ' ORDER BY p.is_featured DESC, p.created_at DESC';
    } elseif ($sort === 'price_asc') {
        $sortSql = ' ORDER BY p.price ASC, p.created_at DESC';
    } elseif ($sort === 'price_desc') {
        $sortSql = ' ORDER BY p.price DESC, p.created_at DESC';
    } elseif ($sort === 'name_asc') {
        $sortSql = ' ORDER BY p.name ASC';
    }

    $countSql = 'SELECT COUNT(*) AS total FROM (' . $sql . ') AS catalog_items';
    $countStmt = $db->query($countSql, $params);
    $countRow = $countStmt->get_result()->fetch_assoc();
    $total = !empty($countRow['total']) ? (int)$countRow['total'] : 0;
    $countStmt->close();

    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $listSql = $sql . $sortSql . ' LIMIT ' . (int)$offset . ', ' . (int)$perPage;
    $products = $db->fetchAll($listSql, $params);
    applyPromotionsToProducts($db, $products);
    attachProductReviewStats($db, $products);

    $subtitleParts = array();
    if ($currentCategory) {
        $subtitleParts[] = 'Подборка по категории «' . $currentCategory['name'] . '»';
    }
    if ($searchTerm !== '') {
        $subtitleParts[] = 'Поиск: «' . $searchTerm . '»';
    }
    if ($brandSlug !== '') {
        foreach ($brands as $brandItem) {
            if ($brandItem['slug'] === $brandSlug) {
                $subtitleParts[] = 'Бренд: ' . $brandItem['name'];
                break;
            }
        }
    }
    foreach ($attributeFilters as $attributeSlug => $values) {
        $attributeName = isset($availableAttributeFilters[$attributeSlug]['name']) ? $availableAttributeFilters[$attributeSlug]['name'] : ct_catalog_humanize_filter_slug_safe($attributeSlug);
        $subtitleParts[] = $attributeName . ': ' . implode(', ', $values);
    }
    if ($discountOnly) {
        array_unshift($subtitleParts, 'Только товары со скидкой');
        if ($pageTitle === 'Все комплектующие') {
            $pageTitle = 'Товары со скидкой';
        }
    }
    if (!empty($subtitleParts)) {
        $pageSubtitle = implode(' · ', $subtitleParts);
    }
} catch (Exception $e) {
    $loadError = 'Не удалось открыть каталог. Попробуй обновить страницу или заменить файл из патча.';
    error_log('CompTech catalog fatal: ' . $e->getMessage());
}

$resultsHintParts = array();
if ($searchTerm !== '') {
    $resultsHintParts[] = 'по запросу «' . $searchTerm . '»';
}
if ($minPrice !== null || $maxPrice !== null) {
    $priceLabel = 'цена';
    if ($minPrice !== null) {
        $priceLabel .= ' от ' . number_format($minPrice, 0, ',', ' ');
    }
    if ($maxPrice !== null) {
        $priceLabel .= ' до ' . number_format($maxPrice, 0, ',', ' ');
    }
    $resultsHintParts[] = $priceLabel . ' ₽';
}
if ($brandSlug !== '') {
    foreach ($brands as $brandItem) {
        if ($brandItem['slug'] === $brandSlug) {
            $resultsHintParts[] = 'бренд ' . $brandItem['name'];
            break;
        }
    }
}
if (!empty($attributeFilters)) {
    foreach ($attributeFilters as $attributeSlug => $values) {
        $attributeName = isset($availableAttributeFilters[$attributeSlug]['name']) ? $availableAttributeFilters[$attributeSlug]['name'] : ct_catalog_humanize_filter_slug_safe($attributeSlug);
        $resultsHintParts[] = $attributeName . ': ' . implode(', ', $values);
    }
}
$resultsHint = !empty($resultsHintParts) ? implode(' · ', $resultsHintParts) : 'Показываем актуальные товары каталога.';
if ($discountOnly) {
    $resultsHint = 'Показываем товары со скидкой и активными акциями.' . (!empty($resultsHintParts) ? ' · ' . implode(' · ', $resultsHintParts) : '');
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - CompTech</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(180deg, #eef3fb 0%, #f6f8fd 240px, #f4f7fb 100%);
        }
        .catalog-page {
            padding: 18px 0 48px;
        }
        .catalog-breadcrumbs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 14px;
            color: #7d8597;
            font-size: 14px;
        }
        .catalog-breadcrumbs a {
            color: #7d8597;
            text-decoration: none;
        }
        .catalog-breadcrumbs span::before {
            content: '/';
            margin-right: 8px;
            color: #b3bccd;
        }
        .catalog-hero {
            background: linear-gradient(135deg, #102449 0%, #1b3575 35%, #2453db 100%);
            border-radius: 28px;
            padding: 22px 22px 18px;
            color: #fff;
            box-shadow: 0 18px 45px rgba(23, 52, 120, .18);
        }
        .catalog-hero__eyebrow {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .16em;
            text-transform: uppercase;
            color: #8fe5ff;
            margin-bottom: 8px;
        }
        .catalog-hero__title {
            margin: 0 0 8px;
            font-size: clamp(34px, 4vw, 56px);
            line-height: 1.02;
            font-weight: 800;
        }
        .catalog-hero__text {
            margin: 0;
            max-width: 720px;
            color: rgba(255, 255, 255, .82);
            font-size: 15px;
        }
        .catalog-chip-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }
        .catalog-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 999px;
            text-decoration: none;
            background: rgba(255, 255, 255, .12);
            color: rgba(255,255,255,.92);
            border: 1px solid rgba(255,255,255,.08);
            backdrop-filter: blur(8px);
            transition: transform .2s ease, background .2s ease, border-color .2s ease;
        }
        .catalog-chip:hover {
            transform: translateY(-1px);
            background: rgba(255,255,255,.16);
        }
        .catalog-chip.is-active {
            background: #ffffff;
            color: #17305f;
            border-color: #ffffff;
            box-shadow: 0 10px 26px rgba(14, 30, 67, .18);
        }
        .catalog-chip__count {
            min-width: 22px;
            height: 22px;
            padding: 0 6px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            background: rgba(255,255,255,.13);
            color: inherit;
        }
        .catalog-chip.is-active .catalog-chip__count {
            background: #e9efff;
        }
        .catalog-filters-box,
        .catalog-results-box {
            margin-top: 16px;
            background: rgba(255,255,255,.88);
            border: 1px solid rgba(205, 214, 230, .9);
            border-radius: 24px;
            padding: 18px;
            box-shadow: 0 14px 34px rgba(25, 43, 83, .06);
            backdrop-filter: blur(10px);
        }
        .catalog-section-title {
            margin: 0;
            font-size: 17px;
            line-height: 1.15;
            color: #132543;
            font-weight: 800;
        }
        .catalog-section-subtitle {
            margin: 6px 0 0;
            color: #8a93a5;
            font-size: 14px;
        }
        .catalog-filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 16px;
            align-items: start;
        }
        .catalog-field {
            min-width: 0;
        }
        .catalog-field--wide {
            grid-column: span 2;
        }
        .catalog-field--options {
            grid-column: span 2;
        }
        .catalog-field label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 700;
            color: #677186;
        }
        .catalog-field input,
        .catalog-field select {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border-radius: 12px;
            border: 1px solid #d6ddeb;
            background: #fff;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.6);
            font-size: 14px;
            color: #122442;
        }
        .catalog-field input:focus,
        .catalog-field select:focus {
            outline: none;
            border-color: #6d98ff;
            box-shadow: 0 0 0 4px rgba(64, 105, 255, .12);
        }
        .catalog-checkbox-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            min-height: 46px;
            padding: 2px 0;
        }
        .catalog-check {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid #d6ddeb;
            background: #fff;
            color: #122442;
            cursor: pointer;
            transition: border-color .2s ease, box-shadow .2s ease, background .2s ease, transform .2s ease;
        }
        .catalog-check:hover {
            transform: translateY(-1px);
            border-color: #9eb8ff;
        }
        .catalog-check input {
            width: 16px;
            height: 16px;
            margin: 0;
            padding: 0;
            accent-color: #2e68f4;
            box-shadow: none;
        }
        .catalog-check__label {
            font-size: 13px;
            font-weight: 700;
            line-height: 1.2;
        }
        .catalog-check__count {
            font-size: 12px;
            color: #7f8aa3;
        }
        .catalog-check:has(input:checked) {
            border-color: #6d98ff;
            background: #eef3ff;
            box-shadow: 0 0 0 3px rgba(64, 105, 255, .10);
        }
        .catalog-filters-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 4px;
            grid-column: 1 / -1;
        }
        .catalog-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            padding: 0 18px;
            border-radius: 14px;
            text-decoration: none;
            border: 1px solid transparent;
            font-weight: 700;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease, background .2s ease;
        }
        .catalog-btn:hover {
            transform: translateY(-1px);
        }
        .catalog-btn--primary {
            background: linear-gradient(135deg, #2e68f4 0%, #4b8dff 100%);
            color: #fff;
            box-shadow: 0 14px 28px rgba(52, 99, 239, .22);
        }
        .catalog-btn--ghost {
            background: #eef3ff;
            border-color: #dae5ff;
            color: #284a9d;
        }
        .catalog-results-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }
        .catalog-results-meta {
            color: #6f7a8f;
            font-size: 14px;
        }
        .catalog-results-meta strong {
            color: #102449;
        }
        .catalog-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(248px, 1fr));
            gap: 16px;
        }
        .catalog-card {
            position: relative;
            display: flex;
            flex-direction: column;
            min-height: 100%;
            border-radius: 22px;
            overflow: hidden;
            background: #ffffff;
            border: 1px solid #dbe3f0;
            box-shadow: 0 16px 36px rgba(28, 46, 82, .08);
            transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
            cursor: pointer;
        }
        .catalog-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 42px rgba(28, 46, 82, .12);
        }
        .catalog-card__image {
            display: block;
            aspect-ratio: 1 / 1;
            padding: 18px;
            background:
                radial-gradient(circle at top right, rgba(73, 129, 255, .12), transparent 36%),
                linear-gradient(180deg, #ffffff 0%, #f5f8ff 100%);
        }
        .catalog-card__image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .catalog-card__body {
            display: flex;
            flex: 1;
            flex-direction: column;
            padding: 0 18px 18px;
        }
        .catalog-card__brand {
            margin-top: 4px;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .14em;
            color: #67c4ff;
        }
        .catalog-card__title {
            margin: 10px 0 8px;
            font-size: 22px;
            line-height: 1.14;
            font-weight: 800;
            color: #0e1f3e;
        }
        .catalog-card__title a {
            color: inherit;
            text-decoration: none;
            display: inline-block;
        }
        .catalog-card__title a:hover {
            color: #2453db;
        }
        .catalog-card__rating {
            margin-top: 0;
            margin-bottom: 12px;
        }
        .catalog-card__desc {
            margin: 0 0 14px;
            color: #7a8395;
            font-size: 14px;
            min-height: 42px;
        }
        .catalog-card__price {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 10px;
            margin-top: auto;
            margin-bottom: 14px;
        }
        .catalog-card__price-current {
            font-size: 28px;
            line-height: 1;
            font-weight: 800;
            color: #132a63;
        }
        .catalog-card__price-old {
            font-size: 15px;
            color: #a2a9b8;
            text-decoration: line-through;
        }
        .catalog-card__actions {
            display: grid;
            grid-template-columns: 1fr auto auto;
            gap: 10px;
        }
        .catalog-icon-btn {
            width: 46px;
            min-width: 46px;
            padding: 0;
        }
        .catalog-empty,
        .catalog-error {
            border-radius: 22px;
            padding: 28px 20px;
            background: linear-gradient(180deg, #ffffff 0%, #f6f8fe 100%);
            border: 1px dashed #d8e0ef;
            text-align: center;
        }
        .catalog-empty__icon,
        .catalog-error__icon {
            width: 56px;
            height: 56px;
            border-radius: 18px;
            margin: 0 auto 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #2f6bf4 0%, #5a95ff 100%);
            color: #fff;
            box-shadow: 0 14px 30px rgba(49, 101, 243, .22);
        }
        .catalog-empty h3,
        .catalog-error h3 {
            margin: 0 0 8px;
            font-size: 22px;
            color: #122344;
        }
        .catalog-empty p,
        .catalog-error p {
            margin: 0;
            color: #7b8497;
        }
        .catalog-pagination {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 18px;
        }
        .catalog-pagination a,
        .catalog-pagination span {
            min-width: 42px;
            height: 42px;
            padding: 0 12px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            border: 1px solid #d9e1ef;
            background: #fff;
            color: #16274b;
            font-weight: 700;
        }
        .catalog-pagination .is-current {
            background: linear-gradient(135deg, #2e68f4 0%, #4d8eff 100%);
            border-color: transparent;
            color: #fff;
            box-shadow: 0 12px 26px rgba(49, 100, 238, .2);
        }
        @media (max-width: 1280px) {
            .catalog-filters-form {
                grid-template-columns: minmax(0, 1.5fr) repeat(3, minmax(0, 1fr));
            }
        }
        @media (max-width: 980px) {
            .catalog-filters-form {
                grid-template-columns: 1fr 1fr;
            }
        }
        @media (max-width: 720px) {
            .catalog-page {
                padding-top: 12px;
            }
            .catalog-hero,
            .catalog-filters-box,
            .catalog-results-box {
                border-radius: 20px;
            }
            .catalog-hero__title {
                font-size: 32px;
            }
            .catalog-filters-form,
            .catalog-card__actions {
                grid-template-columns: 1fr;
            }
            .catalog-results-head {
                flex-direction: column;
                align-items: flex-start;
            }
        }
        @media (max-width: 560px) {
            .catalog-hero,
            .catalog-filters-box,
            .catalog-results-box {
                padding: 16px;
            }
            .catalog-grid {
                grid-template-columns: 1fr;
            }
            .catalog-card__body {
                padding: 0 14px 14px;
            }
            .catalog-card__title {
                font-size: 20px;
            }
        }
        @media (max-width: 367px) {
            .catalog-page {
                padding-top: 10px;
            }
            .catalog-hero__title {
                font-size: 28px;
            }
            .catalog-chip {
                width: 100%;
                justify-content: space-between;
            }
            .catalog-btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<?php include 'views/header.php'; ?>
<main class="container catalog-page">
    <nav class="catalog-breadcrumbs" aria-label="Хлебные крошки">
        <a href="<?php echo BASE_URL; ?>/">Главная</a>
        <span><a href="<?php echo BASE_URL; ?>/catalog.php">Каталог</a></span>
        <?php if ($currentCategory): ?>
            <span><?php echo htmlspecialchars($currentCategory['name']); ?></span>
        <?php endif; ?>
    </nav>

    <section class="catalog-hero">
        <div class="catalog-hero__eyebrow">Каталог</div>
        <h1 class="catalog-hero__title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <p class="catalog-hero__text"><?php echo htmlspecialchars($pageSubtitle); ?></p>

        <div class="catalog-chip-row">
            <a class="catalog-chip <?php echo $categorySlug === '' ? 'is-active' : ''; ?>" href="<?php echo BASE_URL; ?>/catalog.php<?php echo ($searchTerm !== '' || $brandSlug !== '' || $minPrice !== null || $maxPrice !== null || $sort !== '') ? '?' . htmlspecialchars(ct_catalog_build_query_string_safe(array('category' => null, 'page' => null))) : ''; ?>">
                <span>Все</span>
                <span class="catalog-chip__count"><?php echo (int)$catalogTotalAllProducts; ?></span>
            </a>
            <?php foreach ($categories as $category): ?>
                <?php $chipCount = isset($categoryCounts[$category['slug']]) ? (int)$categoryCounts[$category['slug']] : 0; ?>
                <a class="catalog-chip <?php echo $categorySlug === $category['slug'] ? 'is-active' : ''; ?>" href="<?php echo BASE_URL; ?>/catalog.php?<?php echo htmlspecialchars(ct_catalog_build_query_string_safe(array('category' => $category['slug'], 'page' => null))); ?>">
                    <span><?php echo htmlspecialchars($category['name']); ?></span>
                    <span class="catalog-chip__count"><?php echo $chipCount; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="catalog-filters-box">
        <h2 class="catalog-section-title">Фильтры каталога</h2>
        <p class="catalog-section-subtitle">Фильтруй товары по бренду, цене и характеристикам вроде сокета, интерфейса и разъёма питания.</p>

        <form id="catalogFiltersForm" class="catalog-filters-form" method="get" action="<?php echo BASE_URL; ?>/catalog.php">
            <?php if ($categorySlug !== ''): ?>
                <input type="hidden" name="category" value="<?php echo htmlspecialchars($categorySlug); ?>">
            <?php endif; ?>

            <div class="catalog-field catalog-field--wide">
                <label for="search">Поиск</label>
                <input id="search" type="search" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>" placeholder="Например, RTX 5070, AM5 или DDR5">
            </div>
            <div class="catalog-field">
                <label for="brand">Бренд</label>
                <select id="brand" name="brand">
                    <option value="">Все бренды</option>
                    <?php foreach ($availableBrands as $brand): ?>
                        <option value="<?php echo htmlspecialchars($brand['slug']); ?>" <?php echo $brandSlug === $brand['slug'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($brand['name']); ?><?php echo !empty($brand['total']) ? ' (' . (int)$brand['total'] . ')' : ''; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="catalog-field">
                <label for="min_price">Цена от</label>
                <input id="min_price" type="number" name="min_price" value="<?php echo $minPrice !== null ? htmlspecialchars((string)$minPrice) : ''; ?>" min="0" placeholder="0">
            </div>
            <div class="catalog-field">
                <label for="max_price">Цена до</label>
                <input id="max_price" type="number" name="max_price" value="<?php echo $maxPrice !== null ? htmlspecialchars((string)$maxPrice) : ''; ?>" min="0" placeholder="<?php echo $catalogMaxPrice !== null ? htmlspecialchars((string)ceil($catalogMaxPrice)) : 'Без лимита'; ?>">
            </div>
            <div class="catalog-field">
                <label for="sort">Сортировка</label>
                <select id="sort" name="sort">
                    <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Сначала новые</option>
                    <option value="popular" <?php echo $sort === 'popular' ? 'selected' : ''; ?>>Сначала популярные</option>
                    <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>Сначала дешевле</option>
                    <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Сначала дороже</option>
                    <option value="name_asc" <?php echo $sort === 'name_asc' ? 'selected' : ''; ?>>По названию</option>
                </select>
            </div>

            <?php foreach ($availableAttributeFilters as $filterGroup): ?>
                <div class="catalog-field catalog-field--options">
                    <label><?php echo htmlspecialchars($filterGroup['name']); ?></label>
                    <div class="catalog-checkbox-list">
                        <?php foreach ($filterGroup['options'] as $option): ?>
                            <?php $isChecked = isset($attributeFilters[$filterGroup['slug']]) && in_array($option['value'], $attributeFilters[$filterGroup['slug']], true); ?>
                            <label class="catalog-check">
                                <input type="checkbox" name="attrs[<?php echo htmlspecialchars($filterGroup['slug']); ?>][]" value="<?php echo htmlspecialchars($option['value']); ?>" <?php echo $isChecked ? 'checked' : ''; ?>>
                                <span class="catalog-check__label"><?php echo htmlspecialchars($option['value']); ?></span>
                                <span class="catalog-check__count"><?php echo (int)$option['count']; ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="catalog-filters-actions">
                <button class="catalog-btn catalog-btn--primary" type="submit"><i class="fas fa-sliders-h"></i> Применить</button>
                <a class="catalog-btn catalog-btn--ghost" href="<?php echo BASE_URL; ?>/catalog.php<?php echo $categorySlug !== '' ? '?category=' . urlencode($categorySlug) : ''; ?>">Сбросить</a>
            </div>
        </form>
    </section>

    <section class="catalog-results-box">
        <div class="catalog-results-head">
            <div>
                <h2 class="catalog-section-title">Результаты</h2>
                <p class="catalog-section-subtitle"><?php echo htmlspecialchars($resultsHint); ?></p>
            </div>
            <div class="catalog-results-meta">Найдено: <strong><?php echo (int)$total; ?></strong> · Страница <strong><?php echo (int)$page; ?></strong> из <strong><?php echo (int)$totalPages; ?></strong></div>
        </div>

        <?php if ($loadError !== ''): ?>
            <div class="catalog-error">
                <div class="catalog-error__icon"><i class="fas fa-exclamation"></i></div>
                <h3>Не удалось загрузить товары</h3>
                <p><?php echo htmlspecialchars($loadError); ?></p>
            </div>
        <?php elseif (empty($products)): ?>
            <div class="catalog-empty">
                <div class="catalog-empty__icon"><i class="fas fa-search"></i></div>
                <h3>Товары не найдены</h3>
                <p>Попробуй изменить поисковый запрос или сбросить фильтры.</p>
            </div>
        <?php else: ?>
            <div class="catalog-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                        $image = ct_catalog_resolve_image_safe(isset($product['image']) ? $product['image'] : '');
                        $productUrl = BASE_URL . '/product/' . rawurlencode($product['slug']);
                        $shortDescription = !empty($product['short_description']) ? $product['short_description'] : 'Товар из каталога CompTech';
                    ?>
                    <article class="catalog-card" data-product-url="<?php echo htmlspecialchars($productUrl); ?>" tabindex="0" role="link" aria-label="Открыть товар <?php echo htmlspecialchars($product['name']); ?>">
                        <?php
                            $catalogTotalReviews = isset($product['total_reviews']) ? (int)$product['total_reviews'] : 0;
                            $catalogAverageRating = isset($product['average_rating']) ? round((float)$product['average_rating'], 1) : 0.0;
                            $catalogRoundedRating = (int)round($catalogAverageRating);
                        ?>
                        <a class="catalog-card__image" href="<?php echo htmlspecialchars($productUrl); ?>">
                            <img src="<?php echo htmlspecialchars($image); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                        </a>
                        <div class="catalog-card__body">
                            <div class="catalog-card__brand"><?php echo htmlspecialchars(isset($product['brand_name']) ? $product['brand_name'] : ''); ?></div>
                            <h3 class="catalog-card__title"><a href="<?php echo htmlspecialchars($productUrl); ?>"><?php echo htmlspecialchars($product['name']); ?></a></h3>
                            <div class="catalog-card__rating product-rating-inline product-rating-inline--compact" aria-label="Рейтинг товара">
                                <div class="rating-stars" aria-hidden="true">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <span class="<?= $star <= $catalogRoundedRating ? 'is-active' : '' ?>">★</span>
                                    <?php endfor; ?>
                                </div>
                                <?php if ($catalogTotalReviews > 0): ?>
                                    <strong><?= htmlspecialchars(number_format($catalogAverageRating, 1, ',', ' ')) ?></strong>
                                    <span class="product-rating-inline__meta">
                                        <?= $catalogTotalReviews ?>
                                        <?= ($catalogTotalReviews % 10 === 1 && $catalogTotalReviews % 100 !== 11) ? 'отзыв' : (($catalogTotalReviews % 10 >= 2 && $catalogTotalReviews % 10 <= 4 && !in_array($catalogTotalReviews % 100, array(12, 13, 14), true)) ? 'отзыва' : 'отзывов') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="product-rating-inline__empty">Нет отзывов</span>
                                <?php endif; ?>
                            </div>
                            <p class="catalog-card__desc"><?php echo htmlspecialchars($shortDescription); ?></p>
                            <div class="catalog-card__price">
                                <?php if (!empty($product['old_price']) && (float)$product['old_price'] > (float)$product['price']): ?>
                                    <span class="catalog-card__price-old"><?php echo number_format((float)$product['old_price'], 0, ',', ' '); ?> ₽</span>
                                <?php endif; ?>
                                <span class="catalog-card__price-current"><?php echo number_format((float)$product['price'], 0, ',', ' '); ?> ₽</span>
                            </div>
                            <div class="catalog-card__actions">
                                <button class="catalog-btn catalog-btn--primary add-to-cart" data-product-id="<?php echo (int)$product['id']; ?>"><i class="fas fa-cart-plus"></i> В корзину</button>
                                <a class="catalog-btn catalog-btn--ghost catalog-icon-btn" href="<?= BASE_URL ?>/compare.php?add=<?php echo (int)$product['id']; ?>&redirect=<?php echo urlencode($_SERVER['REQUEST_URI'] ?? '/catalog.php'); ?>" aria-label="Сравнить"><i class="fas fa-balance-scale"></i></a>
                                <a class="catalog-btn catalog-btn--ghost catalog-icon-btn" href="<?php echo htmlspecialchars($productUrl); ?>" aria-label="Открыть товар"><i class="fas fa-arrow-up-right-from-square"></i></a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="catalog-pagination" aria-label="Пагинация каталога">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo BASE_URL; ?>/catalog.php?<?php echo htmlspecialchars(ct_catalog_build_query_string_safe(array('page' => $page - 1))); ?>">&laquo;</a>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="is-current"><?php echo $i; ?></span>
                        <?php elseif ($i === 1 || $i === $totalPages || abs($i - $page) <= 2): ?>
                            <a href="<?php echo BASE_URL; ?>/catalog.php?<?php echo htmlspecialchars(ct_catalog_build_query_string_safe(array('page' => $i))); ?>"><?php echo $i; ?></a>
                        <?php elseif ($i === 2 || $i === $totalPages - 1): ?>
                            <span>…</span>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?php echo BASE_URL; ?>/catalog.php?<?php echo htmlspecialchars(ct_catalog_build_query_string_safe(array('page' => $page + 1))); ?>">&raquo;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>
<?php include 'views/footer.php'; ?>
<script src="<?php echo BASE_URL; ?>/assets/js/app.js"></script>
</body>
</html>
