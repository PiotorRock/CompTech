<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

checkAdmin();

$db = Database::getInstance();
$page = $_GET['page'] ?? 'dashboard';
$action = $_GET['action'] ?? '';

$isSuperAdmin = !empty($_SESSION['is_super_admin']);
$isAdmin = !empty($_SESSION['is_admin']);
$isOrderManager = !empty($_SESSION['can_manage_orders']);
$isOrderManagerOnly = $isOrderManager && !$isAdmin && !$isSuperAdmin;

$allPages = [
    'dashboard', 'products', 'categories', 'brands', 'reviews', 'orders', 'delivery-points',
    'customers', 'users', 'promotions', 'attributes', 'compatibility', 'settings'
];
$allowedPages = $isOrderManagerOnly ? ['orders'] : $allPages;
$accessDeniedNotice = null;

if ($isOrderManagerOnly && ($page === '' || $page === 'dashboard')) {
    $page = 'orders';
}

if (!in_array($page, $allowedPages, true)) {
    $accessDeniedNotice = 'У вас есть доступ только к разделу заказов.';
    $page = 'orders';
    $action = '';
}

// Обработка POST запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($page) {
        case 'products':
            // handleProductAction($action); // Можно реализовать при необходимости
            break;
        case 'categories':
            // handleCategoryAction($action);
            break;
        case 'orders':
            // handleOrderAction($action);
            break;
        case 'users':
            // handleUserAction($action);
            break;
        case 'promotions':
            // handlePromotionAction($action);
            break;
    }
}

if (!function_exists('generateSlug')) {
function generateSlug($string) {
    if (function_exists('transliterator_transliterate')) {
        $string = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
    }
    $string = preg_replace('/[^a-zA-Z0-9\s-]/', '', $string);
    $string = strtolower(trim($string));
    $string = preg_replace('/[\s-]+/', '-', $string);
    return $string;
}
}

$userRoleLabel = 'Администратор';
$userRoleIcon = 'fa-user-shield';
if ($isSuperAdmin) {
    $userRoleLabel = 'Главный администратор';
} elseif ($isOrderManagerOnly) {
    $userRoleLabel = 'Менеджер заказов';
    $userRoleIcon = 'fa-clipboard-check';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Админ-панель - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl/dist/maplibre-gl.css">
    <script>
        window.BASE_URL = "<?= BASE_URL ?>";
    </script>
</head>
<body>
    <div class="admin-wrapper">
        <aside class="admin-sidebar" id="admin-sidebar" aria-hidden="true">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-cog logo-icon"></i>
                    <h2>CompTech Admin</h2>
                </div>
                <button type="button" class="sidebar-close" id="admin-sidebar-close" aria-label="Закрыть навигацию">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <nav class="sidebar-nav">
                <ul>
                    <?php if ($isOrderManagerOnly): ?>
                        <li class="nav-section">Заказы</li>
                        <li>
                            <a href="?page=orders" class="<?= $page === 'orders' ? 'active' : '' ?>">
                                <i class="fas fa-shopping-cart"></i> Заказы
                            </a>
                        </li>
                    <?php else: ?>
                        <li>
                            <a href="?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>">
                                <i class="fas fa-tachometer-alt"></i> Дашборд
                            </a>
                        </li>
                        <li class="nav-section">Товары</li>
                        <li>
                            <a href="?page=products" class="<?= $page === 'products' && $action !== 'add' && $action !== 'edit' ? 'active' : '' ?>">
                                <i class="fas fa-box"></i> Все товары
                            </a>
                        </li>
                        <li>
                            <a href="?page=products&action=add" class="<?= $page === 'products' && $action === 'add' ? 'active' : '' ?>">
                                <i class="fas fa-plus-circle"></i> Добавить товар
                            </a>
                        </li>
                        <li>
                            <a href="?page=categories" class="<?= $page === 'categories' ? 'active' : '' ?>">
                                <i class="fas fa-folder"></i> Категории
                            </a>
                        </li>
                        <li>
                            <a href="?page=brands" class="<?= $page === 'brands' ? 'active' : '' ?>">
                                <i class="fas fa-tags"></i> Бренды
                            </a>
                        </li>

                        <li>
                            <a href="?page=reviews" class="<?= $page === 'reviews' ? 'active' : '' ?>">
                                <i class="fas fa-star"></i> Отзывы
                            </a>
                        </li>

                        <li class="nav-section">Продажи</li>
                        <li>
                            <a href="?page=orders" class="<?= $page === 'orders' ? 'active' : '' ?>">
                                <i class="fas fa-shopping-cart"></i> Заказы
                            </a>
                        </li>
                        <li>
                            <a href="?page=delivery-points" class="<?= $page === 'delivery-points' ? 'active' : '' ?>">
                                <i class="fas fa-map-marked-alt"></i> Точки выдачи
                            </a>
                        </li>
                        <li>
                            <a href="?page=customers" class="<?= $page === 'customers' ? 'active' : '' ?>">
                                <i class="fas fa-users"></i> Клиенты
                            </a>
                        </li>

                        <?php if ($isSuperAdmin): ?>
                            <li class="nav-section">Доступ</li>
                            <li>
                                <a href="?page=users" class="<?= $page === 'users' ? 'active' : '' ?>">
                                    <i class="fas fa-user-cog"></i> Пользователи
                                </a>
                            </li>
                        <?php endif; ?>

                        <li class="nav-section">Маркетинг</li>
                        <li>
                            <a href="?page=promotions" class="<?= $page === 'promotions' ? 'active' : '' ?>">
                                <i class="fas fa-percent"></i> Акции
                            </a>
                        </li>

                        <li class="nav-section">Настройки</li>
                        <li>
                            <a href="?page=attributes" class="<?= $page === 'attributes' ? 'active' : '' ?>">
                                <i class="fas fa-list"></i> Атрибуты
                            </a>
                        </li>
                        <li>
                            <a href="?page=compatibility" class="<?= $page === 'compatibility' ? 'active' : '' ?>">
                                <i class="fas fa-cogs"></i> Совместимость
                            </a>
                        </li>
                        <li>
                            <a href="?page=settings" class="<?= $page === 'settings' ? 'active' : '' ?>">
                                <i class="fas fa-sliders-h"></i> Настройки
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="sidebar-footer">
                <div class="user-info">
                    <div class="user-avatar">
                        <i class="fas <?= $userRoleIcon ?>"></i>
                    </div>
                    <div class="user-details">
                        <strong><?= htmlspecialchars($_SESSION['user_name'] ?? 'Администратор') ?></strong>
                        <span><?= htmlspecialchars($userRoleLabel) ?></span>
                    </div>
                </div>
                <a href="<?= BASE_URL ?>/logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i> Выйти
                </a>
            </div>
        </aside>
        <button type="button" class="admin-sidebar-backdrop" id="admin-sidebar-backdrop" aria-label="Закрыть навигацию"></button>

        <main class="admin-content">
            <header class="admin-header">
                <div class="header-left">
                    <button id="mobile-menu-toggle" class="mobile-menu-toggle" type="button" aria-expanded="false" aria-controls="admin-sidebar" aria-label="Открыть навигацию">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1>
                        <?php
                        $titles = [
                            'dashboard' => 'Дашборд',
                            'products' => 'Товары',
                            'categories' => 'Категории',
                            'brands' => 'Бренды',
                            'reviews' => 'Отзывы',
                            'orders' => 'Заказы',
                            'delivery-points' => 'Точки выдачи',
                            'customers' => 'Клиенты',
                            'users' => 'Пользователи',
                            'promotions' => 'Акции',
                            'attributes' => 'Атрибуты',
                            'compatibility' => 'Совместимость',
                            'settings' => 'Настройки'
                        ];
                        echo $titles[$page] ?? 'Дашборд';
                        ?>
                    </h1>
                </div>
                <div class="header-right">
                    <a href="<?= BASE_URL ?>" target="_blank" class="btn btn-outline">
                        <i class="fas fa-external-link-alt"></i> Перейти в магазин
                    </a>
                </div>
            </header>

            <div class="content-wrapper">
                <?php
                if ($accessDeniedNotice) {
                    echo '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($accessDeniedNotice) . '</div>';
                }
                if (isset($_GET['success'])) {
                    echo '<div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> Операция выполнена успешно
                    </div>';
                }
                if (isset($_GET['error'])) {
                    echo '<div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> Произошла ошибка
                    </div>';
                }

                $contentFile = __DIR__ . "/pages/{$page}.php";
                if (file_exists($contentFile)) {
                    include $contentFile;
                } else {
                    include __DIR__ . '/pages/dashboard.php';
                }
                ?>
            </div>
        </main>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/maplibre-gl/dist/maplibre-gl.js"></script>
    <script src="https://unpkg.com/@maplibre/maplibre-gl-leaflet/leaflet-maplibre-gl.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.6/tinymce.min.js" referrerpolicy="origin"></script>
    <script src="<?= BASE_URL ?>/assets/js/admin.js"></script>
</body>
</html>
