<?php
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth.php');
        exit;
    }
}

function canAccessAdminPanel(): bool {
    return !empty($_SESSION['user_id']) && (!empty($_SESSION['is_admin']) || !empty($_SESSION['can_manage_orders']));
}

function isOrderManagerOnly(): bool {
    return !empty($_SESSION['can_manage_orders']) && empty($_SESSION['is_admin']) && empty($_SESSION['is_super_admin']);
}

function checkAdmin() {
    if (!canAccessAdminPanel()) {
        header('Location: ' . BASE_URL . '/auth.php?redirect=admin');
        exit;
    }
}

function logout() {
    session_destroy();
    header('Location: ' . BASE_URL . '/');
    exit;
}

// API авторизации
if (isset($_GET['api']) && $_GET['api'] === 'logout') {
    logout();
}
