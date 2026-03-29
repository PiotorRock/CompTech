<?php
require_once '../../../includes/config.php';
require_once '../../../includes/database.php';
require_once '../../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];
$path = $_GET['path'] ?? '';
$parts = array_values(array_filter(explode('/', $path)));
$resource = $parts[0] ?? '';
$id = $parts[1] ?? null;
$subresource = $parts[2] ?? null;

// Быстрая проверка доступа (нужна для admin/index.html)
if ($resource === 'verify') {
    echo json_encode([
        'is_admin' => !empty($_SESSION['is_admin']),
        'is_super_admin' => !empty($_SESSION['is_super_admin']),
        'can_manage_orders' => !empty($_SESSION['can_manage_orders']),
        'user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
    ]);
    exit;
}

// Проверка авторизации админа
checkAdminAuth();

function checkAdminAuth() {
    if (empty($_SESSION['user_id']) || (empty($_SESSION['is_admin']) && empty($_SESSION['can_manage_orders']))) {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
}

function isOrderManagerOnlyApi(): bool {
    return !empty($_SESSION['can_manage_orders']) && empty($_SESSION['is_admin']) && empty($_SESSION['is_super_admin']);
}

function jsonInput() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}


if (isOrderManagerOnlyApi() && $resource !== '' && $resource !== 'verify' && $resource !== 'orders') {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit;
}

function generateSlugApi($string) {
    if (function_exists('transliterator_transliterate')) {
        $string = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
    }
    $string = preg_replace('/[^a-zA-Z0-9\s-]/', '', $string);
    $string = strtolower(trim($string));
    $string = preg_replace('/[\s-]+/', '-', $string);
    return $string;
}

function handleNotImplementedResource(string $resource): void {
    http_response_code(501);
    echo json_encode(['error' => 'Resource not implemented', 'resource' => $resource]);
}

switch ($resource) {
    case 'products':
        handleProducts($method, $id, $subresource);
        break;
    case 'stats':
        handleStats();
        break;
    case 'categories':
    case 'orders':
    case 'users':
    case 'export':
        handleNotImplementedResource($resource);
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint not found']);
}

function handleProducts($method, $id, $subresource) {
    global $db;

    // Отдельный endpoint для обновления статуса
    if ($id && $subresource === 'status' && $method === 'PUT') {
        $input = jsonInput();
        $isActive = isset($input['is_active']) ? (int)$input['is_active'] : 0;
        $db->update('DW_products', ['is_active' => $isActive], 'id = ?', [$id]);
        echo json_encode(['success' => true]);
        return;
    }

    switch ($method) {
        case 'GET':
            if ($id) {
                // Один товар
                $product = $db->fetchOne("
                    SELECT p.*, c.name AS category_name, b.name AS brand_name
                    FROM DW_products p
                    LEFT JOIN DW_categories c ON p.category_id = c.id
                    LEFT JOIN DW_brands b ON p.brand_id = b.id
                    WHERE p.id = ?
                ", [$id]);

                if (!$product) {
                    http_response_code(404);
                    echo json_encode(['error' => 'Product not found']);
                    return;
                }

                // Изображения
                $product['images'] = $db->fetchAll("
                    SELECT * FROM DW_product_images
                    WHERE product_id = ?
                    ORDER BY is_main DESC, sort_order ASC, id ASC
                ", [$id]);

                // Атрибуты
                $product['attributes'] = $db->fetchAll("
                    SELECT a.id, a.name, a.type, a.unit,
                           pav.value_id, av.value AS attr_value,
                           pan.numeric_value
                    FROM DW_attributes a
                    LEFT JOIN DW_product_attribute_values pav 
                        ON a.id = pav.attribute_id AND pav.product_id = ?
                    LEFT JOIN DW_attribute_values av 
                        ON pav.value_id = av.id
                    LEFT JOIN DW_product_attribute_numeric pan 
                        ON a.id = pan.attribute_id AND pan.product_id = ?
                    WHERE pav.product_id IS NOT NULL OR pan.product_id IS NOT NULL
                ", [$id, $id]);

                echo json_encode($product);
            } else {
                // Список товаров
                $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
                $limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 20;
                $offset = ($page - 1) * $limit;

                $products = $db->fetchAll("
                    SELECT p.*, c.name AS category_name, b.name AS brand_name
                    FROM DW_products p
                    LEFT JOIN DW_categories c ON p.category_id = c.id
                    LEFT JOIN DW_brands b ON p.brand_id = b.id
                    ORDER BY p.id DESC
                    LIMIT ? OFFSET ?
                ", [$limit, $offset]);

                $total = $db->fetchOne("SELECT COUNT(*) AS total FROM DW_products")['total'];

                echo json_encode([
                    'products' => $products,
                    'total' => (int)$total,
                    'page' => $page,
                    'pages' => (int)ceil($total / $limit)
                ]);
            }
            break;

        case 'POST':
            // Создание товара
            $input = jsonInput();
            if (empty($input['name']) || empty($input['sku'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Name and SKU are required']);
                return;
            }

            $data = [
                'sku' => $input['sku'],
                'name' => $input['name'],
                'slug' => generateSlugApi($input['name']),
                'category_id' => $input['category_id'] ?? null,
                'brand_id' => $input['brand_id'] ?? null,
                'price' => $input['price'] ?? 0,
                'old_price' => $input['old_price'] ?? null,
                'stock_quantity' => $input['stock_quantity'] ?? 0,
                'description' => $input['description'] ?? '',
                'short_description' => $input['short_description'] ?? '',
                'is_active' => isset($input['is_active']) ? (int)$input['is_active'] : 1,
                'is_featured' => isset($input['is_featured']) ? (int)$input['is_featured'] : 0,
                'warranty_months' => $input['warranty_months'] ?? null,
                'weight_kg' => $input['weight_kg'] ?? null,
                'dimensions' => $input['dimensions'] ?? null
            ];

            $productId = $db->insert('DW_products', $data);

            // Атрибуты
            if (!empty($input['attributes']) && is_array($input['attributes'])) {
                foreach ($input['attributes'] as $attrId => $value) {
                    if ($value === '' || $value === null) continue;

                    $attr = $db->fetchOne("SELECT type FROM DW_attributes WHERE id = ?", [$attrId]);
                    if (!$attr) continue;

                    if ($attr['type'] === 'select' || $attr['type'] === 'boolean') {
                        $db->insert('DW_product_attribute_values', [
                            'product_id' => $productId,
                            'attribute_id' => $attrId,
                            'value_id' => $value
                        ]);
                    } elseif ($attr['type'] === 'number') {
                        $db->insert('DW_product_attribute_numeric', [
                            'product_id' => $productId,
                            'attribute_id' => $attrId,
                            'numeric_value' => $value
                        ]);
                    }
                }
            }

            echo json_encode(['success' => true, 'id' => $productId]);
            break;

        case 'PUT':
            if (!$id) {
                http_response_code(400);
                echo json_encode(['error' => 'Product ID required']);
                return;
            }

            $input = jsonInput();
            if (empty($input['name']) || empty($input['sku'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Name and SKU are required']);
                return;
            }

            $data = [
                'sku' => $input['sku'],
                'name' => $input['name'],
                'slug' => generateSlugApi($input['name']),
                'category_id' => $input['category_id'] ?? null,
                'brand_id' => $input['brand_id'] ?? null,
                'price' => $input['price'] ?? 0,
                'old_price' => $input['old_price'] ?? null,
                'stock_quantity' => $input['stock_quantity'] ?? 0,
                'description' => $input['description'] ?? '',
                'short_description' => $input['short_description'] ?? '',
                'is_active' => isset($input['is_active']) ? (int)$input['is_active'] : 1,
                'is_featured' => isset($input['is_featured']) ? (int)$input['is_featured'] : 0,
                'warranty_months' => $input['warranty_months'] ?? null,
                'weight_kg' => $input['weight_kg'] ?? null,
                'dimensions' => $input['dimensions'] ?? null
            ];

            $db->update('DW_products', $data, 'id = ?', [$id]);

            // Перезаписываем атрибуты
            $db->query("DELETE FROM DW_product_attribute_values WHERE product_id = ?", [$id]);
            $db->query("DELETE FROM DW_product_attribute_numeric WHERE product_id = ?", [$id]);

            if (!empty($input['attributes']) && is_array($input['attributes'])) {
                foreach ($input['attributes'] as $attrId => $value) {
                    if ($value === '' || $value === null) continue;

                    $attr = $db->fetchOne("SELECT type FROM DW_attributes WHERE id = ?", [$attrId]);
                    if (!$attr) continue;

                    if ($attr['type'] === 'select' || $attr['type'] === 'boolean') {
                        $db->insert('DW_product_attribute_values', [
                            'product_id' => $id,
                            'attribute_id' => $attrId,
                            'value_id' => $value
                        ]);
                    } elseif ($attr['type'] === 'number') {
                        $db->insert('DW_product_attribute_numeric', [
                            'product_id' => $id,
                            'attribute_id' => $attrId,
                            'numeric_value' => $value
                        ]);
                    }
                }
            }

            echo json_encode(['success' => true]);
            break;

        case 'DELETE':
            if (!$id) {
                http_response_code(400);
                echo json_encode(['error' => 'Product ID required']);
                return;
            }
            $db->query("DELETE FROM DW_products WHERE id = ?", [$id]);
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
    }
}

function handleStats() {
    global $db;

    $stats = [
        'total_products' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_products")['count'],
        'total_orders' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_orders")['count'],
        'total_users' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_users")['count'],
        'total_revenue' => (float)($db->fetchOne("SELECT SUM(total_amount) AS total FROM DW_orders WHERE status = 'delivered'")['total'] ?? 0),
        'pending_orders' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_orders WHERE status = 'pending'")['count'],
        'today_orders' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_orders WHERE DATE(created_at) = CURDATE()")['count'],
        'low_stock' => (int)$db->fetchOne("SELECT COUNT(*) AS count FROM DW_products WHERE stock_quantity < 10")['count']
    ];

    // Продажи за последние 7 дней
    $salesData = $db->fetchAll("
        SELECT DATE(created_at) AS date, 
               COUNT(*) AS orders, 
               SUM(total_amount) AS revenue
        FROM DW_orders 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date
    ");

    // Популярные категории
    $popularCategories = $db->fetchAll("
        SELECT c.name, COUNT(*) AS product_count
        FROM DW_products p
        JOIN DW_categories c ON p.category_id = c.id
        GROUP BY c.id
        ORDER BY product_count DESC
        LIMIT 5
    ");

    echo json_encode([
        'stats' => $stats,
        'sales_data' => $salesData,
        'popular_categories' => $popularCategories
    ]);
}
