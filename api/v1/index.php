<?php
header('Content-Type: application/json');
require_once '../../includes/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/auth.php';

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];
$endpoint = $_GET['endpoint'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);

// Разделяем endpoint на части
$parts = explode('/', trim($endpoint, '/'));
$resource = $parts[0] ?? '';
$action = $parts[1] ?? '';

// Авторизация для защищенных endpoints
function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
}

function requireAdmin() {
    requireAuth();
    if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
        http_response_code(403);
        echo json_encode(['error' => 'Admin access required']);
        exit;
    }
}

switch ($resource) {
    case 'products':
        require_once 'products.php';
        break;
    case 'cart':
        require_once 'cart.php';
        break;
    case 'auth':
        require_once 'auth.php';
        break;
    case 'wishlist':
        require_once 'wishlist.php';
        break;
    case 'orders':
        require_once 'orders.php';
        break;
    case 'delivery-points':
        require_once 'delivery-points.php';
        break;
    case 'pc-builder':
        require_once 'pc-builder.php';
        break;
    case 'admin':
        requireAdmin();
        require_once 'admin/index.php';
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint not found']);
}
