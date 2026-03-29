<?php
if ($resource !== 'wishlist') {
    return;
}

if (!isset($_SESSION['user_id'])) {
    if ($method === 'GET' && $action === '') {
        echo json_encode(array('success' => true, 'items' => array(), 'count' => 0));
        exit;
    }

    if ($method === 'GET' && $action === 'ids') {
        echo json_encode(array('success' => true, 'product_ids' => array(), 'count' => 0));
        exit;
    }

    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'Требуется авторизация'));
    exit;
}

$userId = (int)$_SESSION['user_id'];

if ($method === 'GET' && $action === '') {
    $items = getWishlistItems($db, $userId);
    echo json_encode(array('success' => true, 'items' => $items, 'count' => count($items)));
    exit;
}

if ($method === 'GET' && $action === 'ids') {
    $ids = getWishlistProductIds($db, $userId);
    echo json_encode(array('success' => true, 'product_ids' => $ids, 'count' => count($ids)));
    exit;
}

if ($method === 'POST' && $action === 'toggle') {
    $productId = isset($input['product_id']) ? (int)$input['product_id'] : 0;
    if (!$productId) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'error' => 'Не передан product_id'));
        exit;
    }
    echo json_encode(toggleWishlistProduct($db, $userId, $productId));
    exit;
}

$productId = $action ? (int)$action : 0;

if ($method === 'POST' && $productId) {
    $existingIds = getWishlistProductIds($db, $userId);
    if (in_array($productId, $existingIds, true)) {
        echo json_encode(array('success' => true, 'in_wishlist' => true, 'count' => count($existingIds)));
        exit;
    }
    $wishlistId = getOrCreateWishlistId($db, $userId);
    $db->query(
        "INSERT INTO DW_wishlist_items (wishlist_id, product_id) VALUES (?, ?)",
        array($wishlistId, $productId)
    )->close();
    $count = count(getWishlistItems($db, $userId));
    echo json_encode(array('success' => true, 'in_wishlist' => true, 'count' => $count));
    exit;
}

if (($method === 'DELETE' || $method === 'POST') && $productId) {
    echo json_encode(removeWishlistProduct($db, $userId, $productId));
    exit;
}

if ($method === 'POST' && $action === 'move-to-cart') {
    $productId = isset($input['product_id']) ? (int)$input['product_id'] : 0;
    if (!$productId) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'error' => 'Не передан product_id'));
        exit;
    }

    $addResult = addProductToCart($db, $productId, 1);
    if (empty($addResult['success'])) {
        http_response_code(400);
        echo json_encode($addResult);
        exit;
    }

    removeWishlistProduct($db, $userId, $productId);
    $items = getWishlistItems($db, $userId);
    echo json_encode(array(
        'success' => true,
        'cart' => $addResult['cart'],
        'count' => count($items)
    ));
    exit;
}

http_response_code(400);
echo json_encode(array('success' => false, 'error' => 'Bad request'));
