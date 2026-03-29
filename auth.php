<?php
require_once 'includes/config.php';
require_once 'includes/database.php';

$db = Database::getInstance();
$action = $_GET['action'] ?? 'login';
$error = '';
$redirectTarget = isset($_GET['redirect']) ? trim($_GET['redirect']) : '';
if ($redirectTarget !== '' && strpos($redirectTarget, '/') !== 0) {
    $redirectTarget = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'login') {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';

        $user = $db->fetchOne("SELECT * FROM DW_users WHERE email = ?", [$email]);

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];

// Роли пользователя
$rolesRows = $db->fetchAll(
    "SELECT r.name FROM DW_user_roles ur JOIN DW_roles r ON ur.role_id = r.id WHERE ur.user_id = ?",
    [$user['id']]
);
$roles = array_values(array_map(fn($r) => $r['name'], $rolesRows));

$_SESSION['roles'] = $roles;
$_SESSION['is_admin'] = in_array('admin', $roles, true) || in_array('super_admin', $roles, true);
$_SESSION['is_super_admin'] = in_array('super_admin', $roles, true);
$_SESSION['can_manage_orders'] = in_array('order_manager', $roles, true);

            $postRedirect = isset($_POST['redirect']) ? trim($_POST['redirect']) : '';
            if ((!empty($_SESSION['is_admin']) || !empty($_SESSION['can_manage_orders'])) && $postRedirect === 'admin') {
                header('Location: ' . BASE_URL . '/admin/');
                exit;
            }
            if ($postRedirect !== '' && strpos($postRedirect, '/') === 0) {
                header('Location: ' . BASE_URL . $postRedirect);
                exit;
            }

            header('Location: ' . BASE_URL . '/');
            exit;
        } else {
            $error = 'Неверный email или пароль';
        }
    } 
    elseif ($action === 'register') {
        $username = $_POST['username'] ?? '';
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $first_name = $_POST['first_name'] ?? '';
        $last_name = $_POST['last_name'] ?? '';

        // Валидация
        if (empty($username) || empty($email) || empty($password)) {
            $error = 'Все обязательные поля должны быть заполнены';
        } elseif ($password !== $confirm_password) {
            $error = 'Пароли не совпадают';
        } elseif (strlen($password) < 6) {
            $error = 'Пароль должен быть не менее 6 символов';
        } else {
            // Проверяем, нет ли уже такого пользователя
            $existing = $db->fetchOne("SELECT id FROM DW_users WHERE email = ? OR username = ?", 
                                     [$email, $username]);
            if ($existing) {
                $error = 'Пользователь с таким email или логином уже существует';
            } else {
                // Создаем пользователя
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $userId = $db->insert('DW_users', [
                    'username' => $username,
                    'email' => $email,
                    'password_hash' => $password_hash,
                    'first_name' => $first_name,
                    'last_name' => $last_name
                ]);

                // Назначаем роль user
                $db->query("INSERT INTO DW_user_roles (user_id, role_id) VALUES (?, 
                    (SELECT id FROM DW_roles WHERE name = 'user'))", [$userId]);

                $_SESSION['user_id'] = $userId;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                $_SESSION['is_admin'] = false;
                $_SESSION['is_super_admin'] = false;
                $_SESSION['can_manage_orders'] = false;

                if ($redirectTarget !== '' && strpos($redirectTarget, '/') === 0) {
                    header('Location: ' . BASE_URL . $redirectTarget);
                    exit;
                }

                header('Location: ' . BASE_URL . '/');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $action === 'login' ? 'Вход' : 'Регистрация' ?> - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .auth-page {
            padding: 2rem 0 3rem;
        }
        .auth-container {
            max-width: 520px;
            margin: 0 auto;
            padding: 2rem;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(226, 232, 240, 0.95);
            border-radius: 28px;
            box-shadow: 0 30px 70px rgba(15, 23, 42, 0.10);
        }
        .auth-header {
            text-align: center;
            margin-bottom: 1.75rem;
        }
        .auth-header h1 {
            margin: 0.85rem 0 0.55rem;
            color: var(--dark-color);
            font-size: clamp(1.85rem, 4vw, 2.35rem);
            line-height: 1.1;
        }
        .auth-header p {
            color: #64748b;
        }
        .auth-header .eyebrow {
            background: rgba(37, 99, 235, 0.10);
        }
        .auth-tabs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.5rem;
            padding: 0.35rem;
            margin-bottom: 1.5rem;
            border-radius: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .auth-tab {
            min-height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            text-decoration: none;
            color: #64748b;
            font-weight: 700;
            border-radius: 16px;
            transition: background .18s ease, color .18s ease, box-shadow .18s ease;
        }
        .auth-tab.active {
            color: var(--primary-color);
            background: #fff;
            box-shadow: 0 10px 24px rgba(37, 99, 235, 0.10);
        }
        .auth-form .form-group {
            margin-bottom: 1rem;
        }
        .auth-form label {
            display: block;
            margin-bottom: 0.45rem;
            font-weight: 600;
            color: var(--dark-color);
        }
        .auth-form input {
            width: 100%;
            min-height: 52px;
            padding: 0.9rem 1rem;
            border: 1px solid #d1d5db;
            border-radius: 16px;
            font-size: 1rem;
            background: #fff;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .auth-form input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 4px rgba(96, 165, 250, 0.16);
        }
        .auth-error,
        .auth-success {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.95rem 1rem;
            border-radius: 18px;
            margin-bottom: 1rem;
            font-weight: 600;
        }
        .auth-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .auth-success {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }
        .auth-links {
            text-align: center;
            margin-top: 1rem;
            color: #64748b;
        }
        .auth-links a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
        }
        .auth-links a:hover {
            text-decoration: underline;
        }
        .auth-container .btn {
            min-height: 52px;
            border-radius: 16px;
        }
        @media (max-width: 980px) {
            .auth-page {
                padding-top: 1.25rem;
            }
            .auth-container {
                max-width: 640px;
                padding: 1.6rem;
                border-radius: 24px;
            }
        }
        @media (max-width: 640px) {
            .auth-page {
                padding-top: 1rem;
            }
            .auth-container {
                padding: 1.25rem;
                border-radius: 22px;
            }
        }
    </style>
</head>
<body>
    <?php include 'views/header.php'; ?>

    <main class="container auth-page">
        <div class="auth-container">
            <div class="auth-header">
                <span class="eyebrow">CompTech account</span>
                <h1><?= $action === 'login' ? 'Вход в аккаунт' : 'Регистрация' ?></h1>
                <p><?= $action === 'login' ? 'Войдите, чтобы управлять заказами и избранным' : 'Создайте аккаунт для удобных покупок' ?></p>
            </div>

            <?php if ($error): ?>
            <div class="auth-error">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <div class="auth-tabs">
                <a href="?action=login" class="auth-tab <?= $action === 'login' ? 'active' : '' ?>">
                    Вход
                </a>
                <a href="?action=register" class="auth-tab <?= $action === 'register' ? 'active' : '' ?>">
                    Регистрация
                </a>
            </div>

            <?php if ($action === 'login'): ?>
            <form method="POST" class="auth-form">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirectTarget) ?>">

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required 
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="password">Пароль</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-sign-in-alt"></i> Войти
                    </button>
                </div>

                <div class="auth-links">
                    <a href="#">Забыли пароль?</a>
                </div>
            </form>
            <?php else: ?>
            <form method="POST" class="auth-form">
                <div class="form-group">
                    <label for="username">Логин <span class="required">*</span></label>
                    <input type="text" id="username" name="username" required 
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="email">Email <span class="required">*</span></label>
                    <input type="email" id="email" name="email" required 
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="first_name">Имя</label>
                    <input type="text" id="first_name" name="first_name" 
                           value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="last_name">Фамилия</label>
                    <input type="text" id="last_name" name="last_name" 
                           value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="password">Пароль <span class="required">*</span></label>
                    <input type="password" id="password" name="password" required>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Подтверждение пароля <span class="required">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-user-plus"></i> Зарегистрироваться
                    </button>
                </div>

                <div class="auth-links">
                    Уже есть аккаунт? <a href="?action=login">Войти</a>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'views/footer.php'; ?>
</body>
</html>
