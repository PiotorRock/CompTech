<?php

if (!function_exists('ct_api_collect_category_ids')) {
    function ct_api_collect_category_ids($db, $rootId) {
        $ids = array((int)$rootId);
        $queue = array((int)$rootId);

        while (!empty($queue)) {
            $currentId = array_shift($queue);
            $children = $db->fetchAll(
                'SELECT id FROM DW_categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC, name ASC',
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

if ($resource === 'products' && ($action === 'search' || $action === '')) {
    try {
        $category = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
        $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
        $minPrice = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? (float)$_GET['min_price'] : null;
        $maxPrice = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? (float)$_GET['max_price'] : null;
        $discountOnly = isset($_GET['discount']) && (string)$_GET['discount'] === '1';
        $brands = isset($_GET['brands']) ? $_GET['brands'] : array();
        if (isset($_GET['brands[]']) && !isset($_GET['brands'])) {
            $brands = $_GET['brands[]'];
        }
        $page = max(1, (int)(isset($_GET['page']) ? $_GET['page'] : 1));
        $limit = max(1, min(60, (int)(isset($_GET['limit']) ? $_GET['limit'] : 20)));
        $offset = ($page - 1) * $limit;
        $sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'popular';

        $baseSql = " FROM DW_products p
                     LEFT JOIN DW_brands b ON p.brand_id = b.id
                     WHERE p.is_active = 1";
        $params = array();

        if ($search !== '') {
            $searchLike = '%' . $search . '%';
            $baseSql .= ' AND (p.name LIKE ? OR COALESCE(p.description, \'\') LIKE ? OR COALESCE(p.short_description, \'\') LIKE ? OR p.sku LIKE ? OR COALESCE(b.name, \'\') LIKE ?)';
            $params[] = $searchLike;
            $params[] = $searchLike;
            $params[] = $searchLike;
            $params[] = $searchLike;
            $params[] = $searchLike;
        }

        if ($minPrice !== null) {
            $baseSql .= ' AND p.price >= ?';
            $params[] = $minPrice;
        }

        if ($maxPrice !== null) {
            $baseSql .= ' AND p.price <= ?';
            $params[] = $maxPrice;
        }

        if ($discountOnly) {
            $baseSql .= " AND ((p.old_price IS NOT NULL AND p.old_price > p.price) OR EXISTS (
                SELECT 1
                FROM DW_promotion_products pp
                JOIN DW_promotions pr ON pr.id = pp.promotion_id
                WHERE pp.product_id = p.id
                  AND pr.is_active = 1
                  AND CURDATE() BETWEEN pr.start_date AND pr.end_date
                  AND pr.discount_type IN ('percentage', 'fixed')
            ))";
        }

        if (!empty($brands)) {
            if (!is_array($brands)) {
                $brands = array($brands);
            }

            $brandIds = array();
            foreach ($brands as $brandId) {
                $brandId = (int)$brandId;
                if ($brandId > 0) {
                    $brandIds[] = $brandId;
                }
            }

            if (!empty($brandIds)) {
                $placeholders = implode(',', array_fill(0, count($brandIds), '?'));
                $baseSql .= " AND p.brand_id IN ($placeholders)";
                $params = array_merge($params, $brandIds);
            }
        }

        if ($category !== '') {
            $categoryRow = $db->fetchOne(
                'SELECT id FROM DW_categories WHERE slug = ? AND is_active = 1 LIMIT 1',
                array($category)
            );

            if ($categoryRow) {
                $categoryIds = ct_api_collect_category_ids($db, (int)$categoryRow['id']);
                $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
                $baseSql .= " AND p.category_id IN ($placeholders)";
                $params = array_merge($params, $categoryIds);
            } else {
                echo json_encode(array(
                    'products' => array(),
                    'brands' => array(),
                    'total' => 0,
                    'page' => $page,
                    'pages' => 0,
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $sortSql = ' ORDER BY p.is_featured DESC, p.created_at DESC, p.id DESC';
        if ($sort === 'price_asc') {
            $sortSql = ' ORDER BY p.price ASC, p.created_at DESC, p.id DESC';
        } elseif ($sort === 'price_desc') {
            $sortSql = ' ORDER BY p.price DESC, p.created_at DESC, p.id DESC';
        } elseif ($sort === 'newest') {
            $sortSql = ' ORDER BY p.created_at DESC, p.id DESC';
        } elseif ($sort === 'name_asc') {
            $sortSql = ' ORDER BY p.name ASC, p.id DESC';
        }

        $countRow = $db->fetchOne('SELECT COUNT(DISTINCT p.id) AS total' . $baseSql, $params);
        $total = !empty($countRow['total']) ? (int)$countRow['total'] : 0;

        $products = $db->fetchAll(
            "SELECT p.id, p.category_id, p.brand_id, p.sku, p.name, p.slug, p.price, p.old_price, p.stock_quantity,
                    p.short_description, COALESCE(b.name, '') AS brand_name,
                    COALESCE((SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1), '" . addslashes(BASE_URL . "/assets/images/no-image.png") . "') AS image"
            . $baseSql . $sortSql . ' LIMIT ' . (int)$offset . ', ' . (int)$limit,
            $params
        );

        foreach ($products as $index => $row) {
            $products[$index]['id'] = (int)$row['id'];
            $products[$index]['category_id'] = (int)$row['category_id'];
            $products[$index]['brand_id'] = (int)$row['brand_id'];
            $products[$index]['price'] = (float)$row['price'];
            $products[$index]['old_price'] = ($row['old_price'] !== null && $row['old_price'] !== '') ? (float)$row['old_price'] : null;
            $products[$index]['stock_quantity'] = (int)$row['stock_quantity'];
        }
        applyPromotionsToProducts($db, $products);

        $brandsList = $db->fetchAll(
            'SELECT DISTINCT b.id, b.name'
            . $baseSql
            . ' AND b.id IS NOT NULL ORDER BY b.name ASC',
            $params
        );

        echo json_encode(array(
            'products' => $products,
            'brands' => array_values($brandsList),
            'total' => $total,
            'page' => $page,
            'pages' => $limit > 0 ? (int)ceil($total / $limit) : 1,
        ), JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        error_log('CompTech API products error: ' . $e->getMessage());
        echo json_encode(array(
            'error' => 'Не удалось загрузить товары',
            'details' => $e->getMessage(),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
}
