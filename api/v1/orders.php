<?php
if ($resource !== 'orders') {
    return;
}

requireAuth();
$userId = (int)$_SESSION['user_id'];

if ($method === 'GET' && $action === '') {
    $orders = getUserOrdersWithItems($db, $userId);
    echo json_encode(array('success' => true, 'orders' => $orders));
    exit;
}

if ($method === 'GET' && ctype_digit((string)$action)) {
    $orders = getUserOrdersWithItems($db, $userId);
    $orderId = (int)$action;
    foreach ($orders as $order) {
        if ((int)$order['id'] === $orderId) {
            echo json_encode(array('success' => true, 'order' => $order));
            exit;
        }
    }
    http_response_code(404);
    echo json_encode(array('success' => false, 'error' => 'Заказ не найден'));
    exit;
}

if ($method === 'POST' && $action === 'create') {
    $result = createOrderFromCart($db, $userId, $input);
    if (empty($result['success'])) {
        http_response_code(400);
    }
    echo json_encode($result);
    exit;
}

http_response_code(400);
echo json_encode(array('success' => false, 'error' => 'Not implemented'));
