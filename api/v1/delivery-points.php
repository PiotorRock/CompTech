<?php
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
if ($method !== 'GET') {
    http_response_code(405);
    echo json_encode(array('error' => 'Method not allowed'));
    return;
}

if ($type !== '' && !in_array($type, array('pvz', 'pickup'), true)) {
    http_response_code(400);
    echo json_encode(array('error' => 'Unsupported delivery point type'));
    return;
}

$points = getActiveDeliveryPoints($db, $type !== '' ? $type : null);
foreach ($points as $index => $point) {
    $points[$index]['latitude'] = $point['latitude'] !== null ? (float)$point['latitude'] : null;
    $points[$index]['longitude'] = $point['longitude'] !== null ? (float)$point['longitude'] : null;
}

echo json_encode(array('success' => true, 'points' => $points), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
