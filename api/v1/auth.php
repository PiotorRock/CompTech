<?php
if ($resource !== 'auth') {
    return;
}

function loadRoleNames(Database $db, int $userId): array {
    $rows = $db->fetchAll(
        "SELECT r.name FROM DW_user_roles ur JOIN DW_roles r ON r.id = ur.role_id WHERE ur.user_id = ?",
        [$userId]
    );
    return array_values(array_map(fn($r) => $r['name'], $rows));
}

function setUserSession(array $user, array $roles): void {
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

    $_SESSION['roles'] = $roles;
    $_SESSION['is_admin'] = in_array('admin', $roles, true) || in_array('super_admin', $roles, true);
    $_SESSION['is_super_admin'] = in_array('super_admin', $roles, true);
    $_SESSION['can_manage_orders'] = in_array('order_manager', $roles, true);
}

function logoutSession(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'], $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

if ($method === 'POST' && $action === 'register') {
    $username = trim($input['username'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if (!$username || !$email || !$password) {
        http_response_code(400);
        echo json_encode(['error' => 'Все поля обязательны']);
        exit;
    }

    $existing = $db->fetchOne("SELECT id FROM DW_users WHERE email = ? OR username = ?", [$email, $username]);
    if ($existing) {
        http_response_code(409);
        echo json_encode(['error' => 'Пользователь с таким email или логином уже существует']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $conn = $db->getConnection();
    $stmt = $db->query(
        "INSERT INTO DW_users (username, email, password_hash) VALUES (?, ?, ?)",
        [$username, $email, $hash]
    );
    $userId = (int)$conn->insert_id;
    $stmt->close();

    // Назначаем роль user (по имени, без привязки к id=1)
    $db->query(
        "INSERT INTO DW_user_roles (user_id, role_id) VALUES (?, (SELECT id FROM DW_roles WHERE name = 'user' LIMIT 1))",
        [$userId]
    )->close();

    echo json_encode(['success' => true]);
    exit;
}

if ($method === 'POST' && $action === 'login') {
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['error' => 'Введите email и пароль']);
        exit;
    }

    $user = $db->fetchOne("SELECT * FROM DW_users WHERE email = ?", [$email]);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Неверный email или пароль']);
        exit;
    }

    $roles = loadRoleNames($db, (int)$user['id']);
    setUserSession($user, $roles);

    echo json_encode([
        'success' => true,
        'user' => [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'roles' => $roles,
            'is_admin' => (bool)($_SESSION['is_admin'] ?? false),
            'is_super_admin' => (bool)($_SESSION['is_super_admin'] ?? false),
            'can_manage_orders' => (bool)($_SESSION['can_manage_orders'] ?? false),
        ]
    ]);
    exit;
}

if ($method === 'POST' && $action === 'logout') {
    logoutSession();
    echo json_encode(['success' => true]);
    exit;
}

if ($method === 'GET' && $action === 'me') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['user' => null]);
        exit;
    }

    $user = $db->fetchOne(
        "SELECT id, username, email, first_name, last_name FROM DW_users WHERE id = ?",
        [$_SESSION['user_id']]
    );
    if (!$user) {
        echo json_encode(['user' => null]);
        exit;
    }

    $roles = loadRoleNames($db, (int)$user['id']);
    $_SESSION['roles'] = $roles;
    $_SESSION['is_admin'] = in_array('admin', $roles, true) || in_array('super_admin', $roles, true);
    $_SESSION['is_super_admin'] = in_array('super_admin', $roles, true);
    $_SESSION['can_manage_orders'] = in_array('order_manager', $roles, true);

    echo json_encode([
        'user' => [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'roles' => $roles,
            'is_admin' => (bool)$_SESSION['is_admin'],
            'is_super_admin' => (bool)$_SESSION['is_super_admin'],
            'can_manage_orders' => (bool)($_SESSION['can_manage_orders'] ?? false),
        ]
    ]);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Auth endpoint not found']);
