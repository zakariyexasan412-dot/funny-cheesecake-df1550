<?php
require 'config.php';

if (!empty($_SESSION['user_id'])) {
    log_activity($pdo, (int)$_SESSION['user_id'], (string)($_SESSION['role'] ?? 'user'), 'user_logout', 'user', (int)$_SESSION['user_id'], 'User signed out');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
go('index.php');
