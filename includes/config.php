<?php
// Конфигурация приложения
define('APP_ROOT', dirname(__DIR__));
define('BASE_URL', '/CompTech');
define('API_BASE', BASE_URL . '/api/v1');

// Настройки БД
define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'your_db_name');
define('DB_CHARSET', 'utf8mb4');

// Настройки сессии
session_start();

// Если пользователь уже залогинен, но флаги ролей/прав ещё не установлены в сессии
// (например, после обновления кода или изменения ролей в БД), подтягиваем роли из БД.
// Обновляем роли периодически (чтобы изменения ролей в БД подхватывались без "залипания" сессии)
$needRoleSync = !empty($_SESSION['user_id']) && (
    !isset($_SESSION['roles']) ||
    !isset($_SESSION['is_admin']) ||
    !isset($_SESSION['is_super_admin']) ||
    empty($_SESSION['roles_synced_at']) ||
    (time() - (int)$_SESSION['roles_synced_at'] > 30)
);

if ($needRoleSync) {
    $roles = [];
    try {
        $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if (!$mysqli->connect_error) {
            $mysqli->set_charset(DB_CHARSET);
            $stmt = $mysqli->prepare(
                "SELECT r.name FROM DW_user_roles ur JOIN DW_roles r ON ur.role_id = r.id WHERE ur.user_id = ?"
            );
            if ($stmt) {
                $uid = (int)$_SESSION['user_id'];
                $stmt->bind_param('i', $uid);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $roles[] = $row['name'];
                }
                $stmt->close();
            }
            $mysqli->close();
        }
    } catch (Throwable $e) {
        // молча игнорируем — ниже выставим дефолты
    }

    $_SESSION['roles'] = $roles;
    $_SESSION['is_admin'] = in_array('admin', $roles, true) || in_array('super_admin', $roles, true);
    $_SESSION['is_super_admin'] = in_array('super_admin', $roles, true);
    $_SESSION['can_manage_orders'] = in_array('order_manager', $roles, true);
    $_SESSION['roles_synced_at'] = time();
}
