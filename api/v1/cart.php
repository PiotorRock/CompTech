<?php
if ($resource !== 'cart') {
    return;
}

if ($method === 'GET' && $action === '') {
    echo json_encode(getCartSummary($db));
    exit;
}

if ($method === 'POST' && $action === 'add') {
    $productId = isset($input['product_id']) ? (int)$input['product_id'] : 0;
    $quantity = isset($input['quantity']) ? (int)$input['quantity'] : 1;
    $result = addProductToCart($db, $productId, $quantity, is_array($input) ? $input : array());
    if (empty($result['success'])) {
        http_response_code(400);
    }
    echo json_encode($result);
    exit;
}

if ($method === 'POST' && $action === 'update') {
    $cartItemId = isset($input['cart_item_id']) ? (int)$input['cart_item_id'] : 0;
    $quantity = isset($input['quantity']) ? (int)$input['quantity'] : 1;
    $result = updateCartItemQuantity($db, $cartItemId, $quantity);
    if (empty($result['success'])) {
        http_response_code(400);
    }
    echo json_encode($result);
    exit;
}

if (($method === 'DELETE' || $method === 'POST') && $action === 'remove') {
    $cartItemId = 0;
    if ($method === 'DELETE') {
        parse_str(file_get_contents('php://input'), $deleteInput);
        $cartItemId = isset($deleteInput['cart_item_id']) ? (int)$deleteInput['cart_item_id'] : 0;
    } else {
        $cartItemId = isset($input['cart_item_id']) ? (int)$input['cart_item_id'] : 0;
    }

    $result = removeCartItem($db, $cartItemId);
    echo json_encode($result);
    exit;
}

if ($method === 'POST' && $action === 'clear') {
    echo json_encode(clearCart($db));
    exit;
}

http_response_code(400);
echo json_encode(array('success' => false, 'error' => 'Bad request'));
