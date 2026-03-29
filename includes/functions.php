<?php
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function generateSlug($string) {
    if (class_exists('Transliterator')) {
        $string = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
    }
    $string = preg_replace('/[^a-zA-Z0-9\s]/', '', $string);
    $string = strtolower(trim($string));
    $string = preg_replace('/\s+/', '-', $string);
    return $string;
}

function formatPrice($price) {
    return number_format((float)$price, 0, ',', ' ') . ' ₽';
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
}

function redirect($url) {
    header('Location: ' . BASE_URL . $url);
    exit;
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function calculateDiscountedPrice($price, $discountType, $discountValue) {
    switch ($discountType) {
        case 'percentage':
            return $price * (1 - $discountValue / 100);
        case 'fixed':
            return max(0, $price - $discountValue);
        default:
            return $price;
    }
}


function ct_apply_promotion_discount_amount($basePrice, array $promotion) {
    $basePrice = max(0, (float)$basePrice);
    $discountType = isset($promotion['discount_type']) ? (string)$promotion['discount_type'] : '';
    $discountValue = isset($promotion['discount_value']) ? (float)$promotion['discount_value'] : 0.0;
    $maxDiscount = isset($promotion['max_discount_amount']) && $promotion['max_discount_amount'] !== null && $promotion['max_discount_amount'] !== ''
        ? (float)$promotion['max_discount_amount']
        : null;

    if ($discountType === 'percentage') {
        $discountAmount = $basePrice * ($discountValue / 100);
    } elseif ($discountType === 'fixed') {
        $discountAmount = $discountValue;
    } else {
        return null;
    }

    if ($maxDiscount !== null) {
        $discountAmount = min($discountAmount, $maxDiscount);
    }

    return max(0, min($basePrice, $discountAmount));
}

function ct_apply_promotion_price($basePrice, array $promotion) {
    $minOrderAmount = isset($promotion['min_order_amount']) && $promotion['min_order_amount'] !== null && $promotion['min_order_amount'] !== ''
        ? (float)$promotion['min_order_amount']
        : null;

    if ($minOrderAmount !== null && (float)$basePrice < $minOrderAmount) {
        return null;
    }

    $discountAmount = ct_apply_promotion_discount_amount($basePrice, $promotion);
    if ($discountAmount === null) {
        return null;
    }

    return max(0, round((float)$basePrice - $discountAmount, 2));
}

function ct_format_promotion_label(array $promotion) {
    $discountType = isset($promotion['discount_type']) ? (string)$promotion['discount_type'] : '';
    $discountValue = isset($promotion['discount_value']) ? (float)$promotion['discount_value'] : 0.0;

    if ($discountType === 'percentage') {
        return '-' . rtrim(rtrim(number_format($discountValue, 2, '.', ''), '0'), '.') . '%';
    }
    if ($discountType === 'fixed') {
        return '-' . number_format($discountValue, 0, ',', ' ') . ' ₽';
    }
    if ($discountType === 'bogo') {
        return '1+1';
    }
    return 'Акция';
}

function applyPromotionsToProducts($db, array &$products, $idKey = 'id') {
    if (empty($products) || !dbTableExists($db, 'DW_promotions') || !dbTableExists($db, 'DW_promotion_products')) {
        return;
    }

    $productIds = array();
    foreach ($products as $product) {
        $productId = isset($product[$idKey]) ? (int)$product[$idKey] : 0;
        if ($productId > 0) {
            $productIds[$productId] = $productId;
        }
    }

    if (empty($productIds)) {
        return;
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $promotionRows = $db->fetchAll(
        "SELECT pp.product_id,
                pr.id AS promotion_id,
                pr.name AS promotion_name,
                pr.description AS promotion_description,
                pr.discount_type,
                pr.discount_value,
                pr.min_order_amount,
                pr.max_discount_amount,
                pr.start_date,
                pr.end_date
         FROM DW_promotion_products pp
         JOIN DW_promotions pr ON pr.id = pp.promotion_id
         WHERE pp.product_id IN ($placeholders)
           AND pr.is_active = 1
           AND CURDATE() BETWEEN pr.start_date AND pr.end_date
         ORDER BY pp.product_id ASC, pr.id DESC",
        array_values($productIds)
    );

    $groupedPromotions = array();
    foreach ($promotionRows as $row) {
        $productId = (int)$row['product_id'];
        if (!isset($groupedPromotions[$productId])) {
            $groupedPromotions[$productId] = array();
        }
        $groupedPromotions[$productId][] = $row;
    }

    foreach ($products as $index => $product) {
        $productId = isset($product[$idKey]) ? (int)$product[$idKey] : 0;
        if ($productId <= 0 || empty($groupedPromotions[$productId]) || !isset($product['price'])) {
            continue;
        }

        $basePrice = (float)$product['price'];
        $existingOldPrice = (isset($product['old_price']) && $product['old_price'] !== null && $product['old_price'] !== '' && (float)$product['old_price'] > $basePrice)
            ? (float)$product['old_price']
            : null;

        $bestPromotion = null;
        $bestPrice = null;
        foreach ($groupedPromotions[$productId] as $promotion) {
            $candidatePrice = ct_apply_promotion_price($basePrice, $promotion);
            if ($candidatePrice === null) {
                continue;
            }
            if ($bestPrice === null || $candidatePrice < $bestPrice) {
                $bestPrice = $candidatePrice;
                $bestPromotion = $promotion;
            }
        }

        if ($bestPromotion === null) {
            continue;
        }

        $products[$index]['promotion_id'] = (int)$bestPromotion['promotion_id'];
        $products[$index]['promotion_name'] = (string)$bestPromotion['promotion_name'];
        $products[$index]['promotion_description'] = (string)($bestPromotion['promotion_description'] ?? '');
        $products[$index]['promotion_label'] = ct_format_promotion_label($bestPromotion);
        $products[$index]['promotion_start_date'] = (string)$bestPromotion['start_date'];
        $products[$index]['promotion_end_date'] = (string)$bestPromotion['end_date'];

        if ($bestPrice < $basePrice) {
            $products[$index]['old_price'] = $existingOldPrice !== null ? max($existingOldPrice, $basePrice) : $basePrice;
            $products[$index]['price'] = $bestPrice;
        }
    }
}

function getActivePromotions($db, $limit = 6) {
    if (!dbTableExists($db, 'DW_promotions') || !dbTableExists($db, 'DW_promotion_products')) {
        return array();
    }

    $limit = max(1, (int)$limit);
    return $db->fetchAll(
        "SELECT pr.*,
                COUNT(pp.product_id) AS products_count
         FROM DW_promotions pr
         LEFT JOIN DW_promotion_products pp ON pp.promotion_id = pr.id
         WHERE pr.is_active = 1
           AND CURDATE() BETWEEN pr.start_date AND pr.end_date
         GROUP BY pr.id
         ORDER BY pr.start_date DESC, pr.id DESC
         LIMIT {$limit}"
    );
}

function buildProductUrl($slug) {
    return BASE_URL . '/product/' . rawurlencode($slug);
}

function buildImageUrl($imageUrl) {
    if (!$imageUrl) {
        return BASE_URL . '/assets/images/no-image.png';
    }
    if (strpos($imageUrl, 'http://') === 0 || strpos($imageUrl, 'https://') === 0) {
        return $imageUrl;
    }
    return $imageUrl;
}

function dbColumnExists($db, $table, $column) {
    $row = $db->fetchOne(
        "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        array($table, $column)
    );
    return !empty($row) && !empty($row['cnt']);
}


function dbTableExists($db, $table) {
    $row = $db->fetchOne(
        "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
        array($table)
    );
    return !empty($row) && !empty($row['cnt']);
}

function getDeliveryPointTypes() {
    return array(
        'pvz' => 'Пункт выдачи',
        'pickup' => 'Самовывоз'
    );
}

function getDeliveryMethodLabel($method) {
    $map = array(
        'courier' => 'Курьер',
        'pvz' => 'Пункт выдачи',
        'pickup' => 'Самовывоз',
        'Курьер' => 'Курьер',
        'Пункт выдачи' => 'Пункт выдачи',
        'Самовывоз' => 'Самовывоз'
    );
    return isset($map[$method]) ? $map[$method] : $method;
}

function normalizeDeliveryMethod($method) {
    $method = trim((string)$method);
    $map = array(
        'Курьер' => 'courier',
        'Пункт выдачи' => 'pvz',
        'Самовывоз' => 'pickup',
        'courier' => 'courier',
        'pvz' => 'pvz',
        'pickup' => 'pickup'
    );
    return isset($map[$method]) ? $map[$method] : 'courier';
}

function getActiveDeliveryPoints($db, $type = null) {
    if (!dbTableExists($db, 'DW_delivery_points')) {
        return array();
    }

    $sql = "SELECT * FROM DW_delivery_points WHERE is_active = 1";
    $params = array();
    if ($type !== null && $type !== '') {
        $sql .= " AND point_type = ?";
        $params[] = $type;
    }
    $sql .= " ORDER BY sort_order ASC, id DESC";
    return $db->fetchAll($sql, $params);
}

function getAllDeliveryPoints($db) {
    if (!dbTableExists($db, 'DW_delivery_points')) {
        return array();
    }
    return $db->fetchAll("SELECT * FROM DW_delivery_points ORDER BY point_type ASC, sort_order ASC, id DESC");
}

function getDeliveryPointById($db, $pointId) {
    $pointId = (int)$pointId;
    if ($pointId <= 0 || !dbTableExists($db, 'DW_delivery_points')) {
        return null;
    }
    return $db->fetchOne("SELECT * FROM DW_delivery_points WHERE id = ? LIMIT 1", array($pointId));
}

function getOrCreateCartId($db) {
    $conn = $db->getConnection();
    $sessionId = session_id();
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    $cart = null;

    if ($userId) {
        $cart = $db->fetchOne(
            "SELECT id FROM DW_carts WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1",
            array($userId)
        );
    }

    if (!$cart) {
        $cart = $db->fetchOne(
            "SELECT id, user_id FROM DW_carts WHERE session_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1",
            array($sessionId)
        );
    }

    if (!$cart) {
        $stmt = $db->query(
            "INSERT INTO DW_carts (user_id, session_id) VALUES (?, ?)",
            array($userId, $sessionId)
        );
        $cartId = (int)$conn->insert_id;
        $stmt->close();
        return $cartId;
    }

    $cartId = (int)$cart['id'];
    if ($userId) {
        $db->query(
            "UPDATE DW_carts SET user_id = ?, session_id = ? WHERE id = ?",
            array($userId, $sessionId, $cartId)
        )->close();
    }

    return $cartId;
}

function getCartItems($db, $cartId) {
    $sql = "SELECT ci.id AS cart_item_id, ci.product_id, ci.quantity,
                   p.name, p.slug, p.price, p.old_price, p.stock_quantity,
                   b.name AS brand_name,
                   (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image
            FROM DW_cart_items ci
            JOIN DW_products p ON p.id = ci.product_id
            JOIN DW_brands b ON b.id = p.brand_id
            WHERE ci.cart_id = ?
            ORDER BY ci.id DESC";

    $items = $db->fetchAll($sql, array($cartId));
    $result = array();
    $builderContext = isset($_SESSION['comptech_builder_cart_context'][$cartId]) && is_array($_SESSION['comptech_builder_cart_context'][$cartId])
        ? $_SESSION['comptech_builder_cart_context'][$cartId]
        : array();

    foreach ($items as $item) {
        $item['quantity'] = (int)$item['quantity'];
        $item['price'] = (float)$item['price'];
        $item['old_price'] = $item['old_price'] !== null ? (float)$item['old_price'] : null;
        $item['image'] = buildImageUrl($item['image']);
        $key = (string)(int)$item['product_id'];
        $item['builder_context'] = isset($builderContext[$key]) && is_array($builderContext[$key]) ? $builderContext[$key] : null;
        $result[] = $item;
    }

    applyPromotionsToProducts($db, $result, 'product_id');
    foreach ($result as $index => $item) {
        $result[$index]['line_total'] = (float)$item['price'] * (int)$item['quantity'];
    }

    return $result;
}

function getCartSummary($db) {
    $cartId = getOrCreateCartId($db);
    $items = getCartItems($db, $cartId);

    $totalItems = 0;
    $totalPrice = 0;
    $subtotal = 0;
    $discount = 0;
    $assemblyAvailable = false;
    $builderHasItems = false;
    $assemblyBuildName = '';
    $assemblyBuildId = 0;
    $assemblyFee = getAssemblyServiceFee($db);
    $groups = array();
    $buildCompatibilityCache = array();

    foreach ($items as $item) {
        $totalItems += $item['quantity'];
        $totalPrice += $item['line_total'];
        $comparePrice = $item['old_price'] !== null ? $item['old_price'] : $item['price'];
        $subtotal += $comparePrice * $item['quantity'];
        $discount += max(0, ($comparePrice - $item['price']) * $item['quantity']);

        if (!empty($item['builder_context']['build_token'])) {
            $builderHasItems = true;
            $ctx = $item['builder_context'];
            $token = (string)$ctx['build_token'];
            $buildId = isset($ctx['build_id']) ? (int)$ctx['build_id'] : 0;
            $isCompatible = !empty($ctx['is_fully_compatible']);
            if (!$isCompatible && $buildId > 0) {
                if (!array_key_exists($buildId, $buildCompatibilityCache)) {
                    $buildRow = $db->fetchOne("SELECT compatibility_status FROM DW_pc_builds WHERE id = ? LIMIT 1", array($buildId));
                    $status = $buildRow && isset($buildRow['compatibility_status']) ? (string)$buildRow['compatibility_status'] : '';
                    $buildCompatibilityCache[$buildId] = in_array($status, array('compatible', 'warning'), true);
                }
                $isCompatible = !empty($buildCompatibilityCache[$buildId]);
            }
            if (!isset($groups[$token])) {
                $groups[$token] = array(
                    'count' => 0,
                    'expected' => isset($ctx['components_count']) ? (int)$ctx['components_count'] : 0,
                    'compatible' => $isCompatible,
                    'build_name' => isset($ctx['build_name']) ? (string)$ctx['build_name'] : '',
                    'build_id' => $buildId,
                );
            }
            $groups[$token]['count']++;
            if (!$isCompatible) {
                $groups[$token]['compatible'] = false;
            }
        }
    }

    foreach ($groups as $group) {
        if ($group['compatible'] && $group['expected'] > 0 && $group['count'] >= $group['expected']) {
            $assemblyAvailable = true;
            $assemblyBuildName = $group['build_name'];
            $assemblyBuildId = $group['build_id'];
            break;
        }
    }

    return array(
        'id' => $cartId,
        'items' => $items,
        'total_items' => $totalItems,
        'total_price' => $totalPrice,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'builder_has_items' => $builderHasItems,
        'builder_assembly_available' => $assemblyAvailable,
        'builder_assembly_fee' => $assemblyFee,
        'builder_build_name' => $assemblyBuildName,
        'builder_build_id' => $assemblyBuildId,
    );
}

function addProductToCart($db, $productId, $quantity, $meta = array()) {
    $productId = (int)$productId;
    $quantity = max(1, (int)$quantity);

    $product = $db->fetchOne(
        "SELECT id, stock_quantity FROM DW_products WHERE id = ? AND is_active = 1",
        array($productId)
    );

    if (!$product) {
        return array('success' => false, 'error' => 'Товар не найден');
    }

    $cartId = getOrCreateCartId($db);
    $row = $db->fetchOne(
        "SELECT id, quantity FROM DW_cart_items WHERE cart_id = ? AND product_id = ? LIMIT 1",
        array($cartId, $productId)
    );

    if ($row) {
        $newQty = (int)$row['quantity'] + $quantity;
        $maxStock = (int)$product['stock_quantity'];
        if ($maxStock > 0) {
            $newQty = min($newQty, $maxStock);
        }
        $db->query("UPDATE DW_cart_items SET quantity = ? WHERE id = ?", array($newQty, $row['id']))->close();
    } else {
        $safeQty = $quantity;
        $maxStock = (int)$product['stock_quantity'];
        if ($maxStock > 0) {
            $safeQty = min($safeQty, $maxStock);
        }
        $db->query("INSERT INTO DW_cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)", array($cartId, $productId, $safeQty))->close();
    }

    if (!empty($meta['source']) && $meta['source'] === 'pc_builder' && !empty($meta['build_token'])) {
        if (!isset($_SESSION['comptech_builder_cart_context']) || !is_array($_SESSION['comptech_builder_cart_context'])) {
            $_SESSION['comptech_builder_cart_context'] = array();
        }
        if (!isset($_SESSION['comptech_builder_cart_context'][$cartId]) || !is_array($_SESSION['comptech_builder_cart_context'][$cartId])) {
            $_SESSION['comptech_builder_cart_context'][$cartId] = array();
        }
        $_SESSION['comptech_builder_cart_context'][$cartId][(string)$productId] = array(
            'build_token' => (string)$meta['build_token'],
            'build_id' => isset($meta['build_id']) ? (int)$meta['build_id'] : 0,
            'build_name' => isset($meta['build_name']) ? (string)$meta['build_name'] : '',
            'components_count' => isset($meta['components_count']) ? max(0, (int)$meta['components_count']) : 0,
            'is_fully_compatible' => !empty($meta['is_fully_compatible']),
        );
    }

    return array('success' => true, 'cart' => getCartSummary($db));
}

function updateCartItemQuantity($db, $cartItemId, $quantity) {
    $cartItemId = (int)$cartItemId;
    $quantity = (int)$quantity;

    if ($quantity <= 0) {
        return removeCartItem($db, $cartItemId);
    }

    $cart = getCartSummary($db);
    $row = $db->fetchOne(
        "SELECT ci.id, p.stock_quantity
         FROM DW_cart_items ci
         JOIN DW_products p ON p.id = ci.product_id
         WHERE ci.id = ? AND ci.cart_id = ? LIMIT 1",
        array($cartItemId, $cart['id'])
    );

    if (!$row) {
        return array('success' => false, 'error' => 'Позиция корзины не найдена');
    }

    $safeQty = $quantity;
    if ((int)$row['stock_quantity'] > 0) {
        $safeQty = min($quantity, (int)$row['stock_quantity']);
    }

    $db->query("UPDATE DW_cart_items SET quantity = ? WHERE id = ?", array($safeQty, $cartItemId))->close();
    return array('success' => true, 'cart' => getCartSummary($db));
}

function removeCartItem($db, $cartItemId) {
    $cart = getCartSummary($db);
    $row = $db->fetchOne("SELECT product_id FROM DW_cart_items WHERE id = ? AND cart_id = ? LIMIT 1", array((int)$cartItemId, $cart['id']));
    $db->query("DELETE FROM DW_cart_items WHERE id = ? AND cart_id = ?", array((int)$cartItemId, $cart['id']))->close();
    if ($row && isset($_SESSION['comptech_builder_cart_context'][$cart['id']][(string)(int)$row['product_id']])) {
        unset($_SESSION['comptech_builder_cart_context'][$cart['id']][(string)(int)$row['product_id']]);
    }
    return array('success' => true, 'cart' => getCartSummary($db));
}

function clearCart($db) {
    $cart = getCartSummary($db);
    $db->query("DELETE FROM DW_cart_items WHERE cart_id = ?", array($cart['id']))->close();
    if (isset($_SESSION['comptech_builder_cart_context'][$cart['id']])) {
        unset($_SESSION['comptech_builder_cart_context'][$cart['id']]);
    }
    return array('success' => true, 'cart' => getCartSummary($db));
}

function getOrCreateWishlistId($db, $userId) {
    $wishlist = $db->fetchOne(
        "SELECT id FROM DW_wishlists WHERE user_id = ? ORDER BY id ASC LIMIT 1",
        array((int)$userId)
    );

    if ($wishlist) {
        return (int)$wishlist['id'];
    }

    $stmt = $db->query(
        "INSERT INTO DW_wishlists (user_id, name) VALUES (?, 'Избранное')",
        array((int)$userId)
    );
    $id = (int)$db->getConnection()->insert_id;
    $stmt->close();
    return $id;
}

function getWishlistItems($db, $userId) {
    $wishlistId = getOrCreateWishlistId($db, $userId);
    $sql = "SELECT wi.id, wi.product_id, wi.added_at,
                   p.name, p.slug, p.price, p.old_price, p.stock_quantity,
                   b.name AS brand_name,
                   (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image
            FROM DW_wishlist_items wi
            JOIN DW_products p ON p.id = wi.product_id
            JOIN DW_brands b ON b.id = p.brand_id
            WHERE wi.wishlist_id = ?
            ORDER BY wi.id DESC";

    $items = $db->fetchAll($sql, array($wishlistId));
    foreach ($items as $index => $item) {
        $items[$index]['price'] = (float)$item['price'];
        $items[$index]['old_price'] = $item['old_price'] !== null ? (float)$item['old_price'] : null;
        $items[$index]['image'] = buildImageUrl($item['image']);
    }

    applyPromotionsToProducts($db, $items, 'product_id');
    attachProductReviewStats($db, $items, 'product_id');

    return $items;
}

function getWishlistProductIds($db, $userId) {
    $items = getWishlistItems($db, $userId);
    $ids = array();
    foreach ($items as $item) {
        $ids[] = (int)$item['product_id'];
    }
    return $ids;
}

function toggleWishlistProduct($db, $userId, $productId) {
    $wishlistId = getOrCreateWishlistId($db, $userId);
    $existing = $db->fetchOne(
        "SELECT id FROM DW_wishlist_items WHERE wishlist_id = ? AND product_id = ? LIMIT 1",
        array($wishlistId, (int)$productId)
    );

    if ($existing) {
        $db->query(
            "DELETE FROM DW_wishlist_items WHERE id = ?",
            array((int)$existing['id'])
        )->close();
        return array('success' => true, 'in_wishlist' => false, 'count' => count(getWishlistItems($db, $userId)));
    }

    $db->query(
        "INSERT INTO DW_wishlist_items (wishlist_id, product_id) VALUES (?, ?)",
        array($wishlistId, (int)$productId)
    )->close();

    return array('success' => true, 'in_wishlist' => true, 'count' => count(getWishlistItems($db, $userId)));
}

function removeWishlistProduct($db, $userId, $productId) {
    $wishlistId = getOrCreateWishlistId($db, $userId);
    $db->query(
        "DELETE FROM DW_wishlist_items WHERE wishlist_id = ? AND product_id = ?",
        array($wishlistId, (int)$productId)
    )->close();

    return array('success' => true, 'in_wishlist' => false, 'count' => count(getWishlistItems($db, $userId)));
}

function calculateWarrantyEndDate($purchaseDate, $months) {
    if (!$purchaseDate || !$months) {
        return null;
    }

    $timestamp = strtotime($purchaseDate . ' +' . (int)$months . ' months');
    if (!$timestamp) {
        return null;
    }
    return date('Y-m-d', $timestamp);
}

function getUserOrdersWithItems($db, $userId) {
    $orders = $db->fetchAll(
        "SELECT * FROM DW_orders WHERE user_id = ? ORDER BY created_at DESC, id DESC",
        array((int)$userId)
    );

    $hasPurchasedWarrantyMonths = dbColumnExists($db, 'DW_order_items', 'purchase_warranty_months');

    foreach ($orders as $index => $order) {
        $sql = "SELECT oi.*, p.slug, p.warranty_months,
                       (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image
                FROM DW_order_items oi
                JOIN DW_products p ON p.id = oi.product_id
                WHERE oi.order_id = ?
                ORDER BY oi.id ASC";
        $items = $db->fetchAll($sql, array((int)$order['id']));
        foreach ($items as $itemIndex => $item) {
            $warrantyMonths = $hasPurchasedWarrantyMonths && isset($item['purchase_warranty_months']) && $item['purchase_warranty_months'] !== null
                ? (int)$item['purchase_warranty_months']
                : (int)$item['warranty_months'];
            $warrantyEnd = calculateWarrantyEndDate($order['created_at'], $warrantyMonths);
            $items[$itemIndex]['image'] = buildImageUrl($item['image']);
            $items[$itemIndex]['warranty_months_effective'] = $warrantyMonths;
            $items[$itemIndex]['warranty_end_date'] = $warrantyEnd;
            $items[$itemIndex]['days_left'] = $warrantyEnd ? floor((strtotime($warrantyEnd . ' 23:59:59') - time()) / 86400) : null;
        }
        $orders[$index]['items'] = $items;
    }

    return $orders;
}



function ensureProductReviewsSchema($db) {
    static $ready = false;
    if ($ready) {
        return true;
    }

    if (!dbTableExists($db, 'DW_product_reviews')) {
        $db->query("CREATE TABLE IF NOT EXISTS DW_product_reviews (
            id INT NOT NULL AUTO_INCREMENT,
            product_id INT NOT NULL,
            user_id INT NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            comment TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_dw_product_reviews_user_product (product_id, user_id),
            KEY idx_dw_product_reviews_product_created (product_id, created_at),
            KEY idx_dw_product_reviews_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->close();
    }

    $ready = true;
    return true;
}

function getReviewAuthorName($review) {
    $fullName = trim((string)($review['first_name'] ?? '') . ' ' . (string)($review['last_name'] ?? ''));
    if ($fullName !== '') {
        return $fullName;
    }
    if (!empty($review['username'])) {
        return (string)$review['username'];
    }
    if (!empty($review['email'])) {
        return (string)$review['email'];
    }
    return 'Покупатель';
}

function canUserReviewProduct($db, $userId, $productId) {
    $userId = (int)$userId;
    $productId = (int)$productId;
    if ($userId <= 0 || $productId <= 0) {
        return false;
    }

    ensureProductReviewsSchema($db);

    $row = $db->fetchOne(
        "SELECT COUNT(*) AS cnt
         FROM DW_orders o
         JOIN DW_order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ?
           AND oi.product_id = ?
           AND o.status <> 'cancelled'",
        array($userId, $productId)
    );

    return !empty($row['cnt']);
}

function getUserProductReview($db, $userId, $productId) {
    $userId = (int)$userId;
    $productId = (int)$productId;
    if ($userId <= 0 || $productId <= 0) {
        return null;
    }

    ensureProductReviewsSchema($db);

    return $db->fetchOne(
        "SELECT * FROM DW_product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1",
        array($userId, $productId)
    );
}

function getProductReviewStats($db, $productId) {
    $productId = (int)$productId;
    if ($productId <= 0) {
        return array('total_reviews' => 0, 'average_rating' => 0.0);
    }

    ensureProductReviewsSchema($db);

    $row = $db->fetchOne(
        "SELECT COUNT(*) AS total_reviews, COALESCE(AVG(rating), 0) AS average_rating
         FROM DW_product_reviews
         WHERE product_id = ?",
        array($productId)
    );

    return array(
        'total_reviews' => isset($row['total_reviews']) ? (int)$row['total_reviews'] : 0,
        'average_rating' => isset($row['average_rating']) ? round((float)$row['average_rating'], 1) : 0.0,
    );
}

function getProductReviewStatsMap($db, $productIds) {
    $productIds = array_values(array_unique(array_filter(array_map('intval', (array)$productIds), function ($id) {
        return $id > 0;
    })));

    if (empty($productIds)) {
        return array();
    }

    ensureProductReviewsSchema($db);

    $statsMap = array();
    foreach ($productIds as $productId) {
        $statsMap[$productId] = array(
            'total_reviews' => 0,
            'average_rating' => 0.0,
        );
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $rows = $db->fetchAll(
        "SELECT product_id, COUNT(*) AS total_reviews, COALESCE(AVG(rating), 0) AS average_rating
         FROM DW_product_reviews
         WHERE product_id IN ($placeholders)
         GROUP BY product_id",
        $productIds
    );

    foreach ($rows as $row) {
        $productId = (int)($row['product_id'] ?? 0);
        if ($productId <= 0) {
            continue;
        }
        $statsMap[$productId] = array(
            'total_reviews' => isset($row['total_reviews']) ? (int)$row['total_reviews'] : 0,
            'average_rating' => isset($row['average_rating']) ? round((float)$row['average_rating'], 1) : 0.0,
        );
    }

    return $statsMap;
}

function attachProductReviewStats($db, &$products, $productIdKey = 'id') {
    if (!is_array($products) || empty($products)) {
        return $products;
    }

    $productIds = array();
    foreach ($products as $product) {
        if (isset($product[$productIdKey])) {
            $productIds[] = (int)$product[$productIdKey];
        }
    }

    $statsMap = getProductReviewStatsMap($db, $productIds);

    foreach ($products as $index => $product) {
        $productId = isset($product[$productIdKey]) ? (int)$product[$productIdKey] : 0;
        $stats = $statsMap[$productId] ?? array('total_reviews' => 0, 'average_rating' => 0.0);
        $products[$index]['total_reviews'] = (int)$stats['total_reviews'];
        $products[$index]['average_rating'] = (float)$stats['average_rating'];
    }

    return $products;
}

function getProductReviews($db, $productId) {
    $productId = (int)$productId;
    if ($productId <= 0) {
        return array();
    }

    ensureProductReviewsSchema($db);

    $reviews = $db->fetchAll(
        "SELECT pr.*, u.username, u.email, u.first_name, u.last_name
         FROM DW_product_reviews pr
         JOIN DW_users u ON u.id = pr.user_id
         WHERE pr.product_id = ?
         ORDER BY pr.updated_at DESC, pr.id DESC",
        array($productId)
    );

    foreach ($reviews as $index => $review) {
        $reviews[$index]['rating'] = (int)$review['rating'];
        $reviews[$index]['author_name'] = getReviewAuthorName($review);
    }

    return $reviews;
}

function saveProductReview($db, $userId, $productId, $rating, $comment) {
    $userId = (int)$userId;
    $productId = (int)$productId;
    $rating = (int)$rating;
    $comment = trim((string)$comment);

    if ($userId <= 0) {
        return array('success' => false, 'error' => 'Нужно войти в аккаунт.');
    }
    if ($productId <= 0) {
        return array('success' => false, 'error' => 'Товар не найден.');
    }
    if ($rating < 1 || $rating > 5) {
        return array('success' => false, 'error' => 'Укажите оценку от 1 до 5.');
    }
    if (mb_strlen($comment, 'UTF-8') < 5) {
        return array('success' => false, 'error' => 'Отзыв должен содержать минимум 5 символов.');
    }
    if (mb_strlen($comment, 'UTF-8') > 2000) {
        return array('success' => false, 'error' => 'Отзыв не должен превышать 2000 символов.');
    }
    if (!canUserReviewProduct($db, $userId, $productId)) {
        return array('success' => false, 'error' => 'Оставить отзыв может только покупатель этого товара.');
    }

    ensureProductReviewsSchema($db);

    $existing = getUserProductReview($db, $userId, $productId);
    if ($existing) {
        $db->update(
            'DW_product_reviews',
            array(
                'rating' => $rating,
                'comment' => $comment,
            ),
            'id = ?',
            array((int)$existing['id'])
        );

        return array('success' => true, 'review_id' => (int)$existing['id'], 'updated' => true);
    }

    $reviewId = $db->insert('DW_product_reviews', array(
        'product_id' => $productId,
        'user_id' => $userId,
        'rating' => $rating,
        'comment' => $comment,
    ));

    return array('success' => true, 'review_id' => (int)$reviewId, 'updated' => false);
}

function deleteProductReview($db, $reviewId, $actorUserId, $isAdmin = false) {
    $reviewId = (int)$reviewId;
    $actorUserId = (int)$actorUserId;
    $isAdmin = (bool)$isAdmin;

    if ($reviewId <= 0) {
        return array('success' => false, 'error' => 'Отзыв не найден.');
    }
    if ($actorUserId <= 0 && !$isAdmin) {
        return array('success' => false, 'error' => 'Недостаточно прав.');
    }

    ensureProductReviewsSchema($db);

    $review = $db->fetchOne("SELECT * FROM DW_product_reviews WHERE id = ? LIMIT 1", array($reviewId));
    if (!$review) {
        return array('success' => false, 'error' => 'Отзыв уже удалён или не существует.');
    }

    if (!$isAdmin && (int)$review['user_id'] !== $actorUserId) {
        return array('success' => false, 'error' => 'Можно удалить только свой отзыв.');
    }

    $db->delete('DW_product_reviews', 'id = ?', array($reviewId));

    return array('success' => true, 'product_id' => (int)$review['product_id']);
}

function getAssemblyServiceFee($db) {
    static $fee = null;
    if ($fee !== null) {
        return $fee;
    }
    $fee = 3000.0;
    if (dbTableExists($db, 'DW_settings')) {
        $row = $db->fetchOne("
            SELECT setting_value
            FROM DW_settings
            WHERE setting_key IN ('assembly_service_fee', 'assembly_service_price')
            ORDER BY CASE WHEN setting_key = 'assembly_service_fee' THEN 0 ELSE 1 END
            LIMIT 1
        ");
        if ($row && isset($row['setting_value']) && is_numeric($row['setting_value'])) {
            $fee = max(0, (float)$row['setting_value']);
        }
    }
    return $fee;
}

function ct_parse_order_assembly($order, $db = null) {
    $result = array('mode' => 'none', 'label' => 'Без сборки', 'fee' => 0, 'build_name' => '');
    if (!empty($order['notes']) && preg_match('/\[ASSEMBLY\|(with|without)\|([0-9]+(?:\.[0-9]+)?)\|([^\]]*)\]/u', $order['notes'], $m)) {
        $result['mode'] = $m[1] === 'with' ? 'with' : 'without';
        $result['label'] = $result['mode'] === 'with' ? 'Со сборкой' : 'Без сборки';
        $result['fee'] = (float)$m[2];
        $result['build_name'] = trim($m[3]);
    }
    return $result;
}

function ct_strip_order_service_notes($notes) {
    return trim((string)preg_replace('/\s*\[ASSEMBLY\|[^\]]+\]\s*/u', '', (string)$notes));
}

function createOrderFromCart($db, $userId, $payload) {
    $cart = getCartSummary($db);
    if (empty($cart['items'])) {
        return array('success' => false, 'error' => 'Корзина пуста');
    }

    $shippingAddress = trim(isset($payload['shipping_address']) ? $payload['shipping_address'] : '');
    $phone = trim(isset($payload['phone']) ? $payload['phone'] : '');
    $recipient = trim(isset($payload['recipient_name']) ? $payload['recipient_name'] : '');
    $shippingMethodRaw = isset($payload['shipping_method']) ? $payload['shipping_method'] : 'courier';
    $shippingMethodKey = normalizeDeliveryMethod($shippingMethodRaw);
    $shippingMethod = getDeliveryMethodLabel($shippingMethodKey);
    $paymentMethod = trim(isset($payload['payment_method']) ? $payload['payment_method'] : 'card');
    $notes = trim(isset($payload['notes']) ? $payload['notes'] : '');
    $deliveryPointId = isset($payload['delivery_point_id']) ? (int)$payload['delivery_point_id'] : 0;
    $shippingLat = isset($payload['shipping_lat']) && $payload['shipping_lat'] !== '' ? (float)$payload['shipping_lat'] : null;
    $shippingLng = isset($payload['shipping_lng']) && $payload['shipping_lng'] !== '' ? (float)$payload['shipping_lng'] : null;
    $selectedPoint = null;
    $assemblyOption = isset($payload['assembly_option']) ? trim((string)$payload['assembly_option']) : 'without';
    $assemblyAvailable = !empty($cart['builder_assembly_available']);
    $assemblyFee = ($assemblyAvailable && $assemblyOption === 'with') ? getAssemblyServiceFee($db) : 0;
    if (!$assemblyAvailable) {
        $assemblyOption = 'without';
    }

    if ($shippingMethodKey === 'courier') {
        if ($shippingAddress === '') {
            return array('success' => false, 'error' => 'Укажите адрес доставки');
        }
        if ($shippingLat !== null && $shippingLng !== null) {
            $shippingAddress .= "
Координаты: " . $shippingLat . ', ' . $shippingLng;
        }
    } else {
        $selectedPoint = getDeliveryPointById($db, $deliveryPointId);
        if (!$selectedPoint || empty($selectedPoint['is_active'])) {
            return array('success' => false, 'error' => 'Выберите точку получения на карте');
        }
        if (($shippingMethodKey === 'pvz' && $selectedPoint['point_type'] !== 'pvz') || ($shippingMethodKey === 'pickup' && $selectedPoint['point_type'] !== 'pickup')) {
            return array('success' => false, 'error' => 'Выбранная точка не подходит для этого способа получения');
        }
        $shippingAddress = trim($selectedPoint['name'] . "
" . $selectedPoint['address']);
        $shippingLat = $selectedPoint['latitude'] !== null ? (float)$selectedPoint['latitude'] : $shippingLat;
        $shippingLng = $selectedPoint['longitude'] !== null ? (float)$selectedPoint['longitude'] : $shippingLng;
    }

    if ($recipient !== '') {
        $shippingAddress = $recipient . ($phone !== '' ? ' • ' . $phone : '') . "
" . $shippingAddress;
    } elseif ($phone !== '') {
        $shippingAddress = $phone . "
" . $shippingAddress;
    }

    $conn = $db->getConnection();
    $hasPurchasedWarrantyMonths = dbColumnExists($db, 'DW_order_items', 'purchase_warranty_months');
    $hasDeliveryPointId = dbColumnExists($db, 'DW_orders', 'delivery_point_id');
    $hasShippingLat = dbColumnExists($db, 'DW_orders', 'shipping_lat');
    $hasShippingLng = dbColumnExists($db, 'DW_orders', 'shipping_lng');
    $orderTotal = $cart['total_price'] + $assemblyFee;
    $assemblyMarker = '[ASSEMBLY|' . ($assemblyOption === 'with' ? 'with' : 'without') . '|' . $assemblyFee . '|' . str_replace(array('[', ']'), '', (string)$cart['builder_build_name']) . ']';
    $notesForStorage = trim($notes . ($notes !== '' ? "
" : '') . $assemblyMarker);

    $conn->begin_transaction();
    try {
        $orderNumber = 'CT-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 6));

        if ($hasDeliveryPointId || $hasShippingLat || $hasShippingLng) {
            $columns = array('user_id', 'order_number', 'status', 'total_amount', 'shipping_address', 'shipping_method', 'payment_method', 'payment_status', 'notes');
            $placeholders = array('?', '?', "'processing'", '?', '?', '?', '?', "'pending'", '?');
            $params = array((int)$userId, $orderNumber, $orderTotal, $shippingAddress, $shippingMethod, $paymentMethod, $notesForStorage);
            if ($hasDeliveryPointId && $selectedPoint) { $columns[] = 'delivery_point_id'; $placeholders[] = '?'; $params[] = (int)$selectedPoint['id']; }
            if ($hasShippingLat && $shippingLat !== null) { $columns[] = 'shipping_lat'; $placeholders[] = '?'; $params[] = $shippingLat; }
            if ($hasShippingLng && $shippingLng !== null) { $columns[] = 'shipping_lng'; $placeholders[] = '?'; $params[] = $shippingLng; }
            $db->query("INSERT INTO DW_orders (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")", $params)->close();
        } else {
            $db->query("INSERT INTO DW_orders (user_id, order_number, status, total_amount, shipping_address, shipping_method, payment_method, payment_status, notes) VALUES (?, ?, 'processing', ?, ?, ?, ?, 'pending', ?)", array((int)$userId, $orderNumber, $orderTotal, $shippingAddress, $shippingMethod, $paymentMethod, $notesForStorage))->close();
        }
        $orderId = (int)$conn->insert_id;

        foreach ($cart['items'] as $item) {
            if ($hasPurchasedWarrantyMonths) {
                $productRow = $db->fetchOne("SELECT warranty_months FROM DW_products WHERE id = ?", array((int)$item['product_id']));
                $db->query("INSERT INTO DW_order_items (order_id, product_id, product_name, product_price, quantity, total_price, purchase_warranty_months) VALUES (?, ?, ?, ?, ?, ?, ?)", array($orderId, (int)$item['product_id'], $item['name'], $item['price'], $item['quantity'], $item['line_total'], isset($productRow['warranty_months']) ? (int)$productRow['warranty_months'] : 24))->close();
            } else {
                $db->query("INSERT INTO DW_order_items (order_id, product_id, product_name, product_price, quantity, total_price) VALUES (?, ?, ?, ?, ?, ?)", array($orderId, (int)$item['product_id'], $item['name'], $item['price'], $item['quantity'], $item['line_total']))->close();
            }
            $db->query("UPDATE DW_products SET stock_quantity = GREATEST(stock_quantity - ?, 0) WHERE id = ?", array($item['quantity'], (int)$item['product_id']))->close();
        }

        $db->query("DELETE FROM DW_cart_items WHERE cart_id = ?", array($cart['id']))->close();
        if (isset($_SESSION['comptech_builder_cart_context'][$cart['id']])) {
            unset($_SESSION['comptech_builder_cart_context'][$cart['id']]);
        }
        $conn->commit();
        return array('success' => true, 'order_id' => $orderId, 'order_number' => $orderNumber);
    } catch (Exception $e) {
        $conn->rollback();
        return array('success' => false, 'error' => 'Не удалось оформить заказ: ' . $e->getMessage());
    }
}
