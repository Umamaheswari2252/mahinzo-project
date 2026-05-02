<?php
require_once __DIR__ . '/includes/config.php';

$logoutUserId = (int)($_SESSION['user_id'] ?? 0);

if ($logoutUserId > 0 && function_exists('mhnz_save_user_cart')) {
    mhnz_save_user_cart($pdo, $logoutUserId, $_SESSION['cart'] ?? []);
}

if (function_exists('mhnz_clear_remember_me_cookie')) {
    mhnz_clear_remember_me_cookie($pdo);
}

// Clear all session variables
$_SESSION = array();

// Destroy the session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Destroy the session
session_destroy();

// Redirect to home page
header('Location: index.php');
exit;
?>
