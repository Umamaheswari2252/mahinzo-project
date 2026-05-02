<?php
/**
 * Check Login Status
 * Simple endpoint to check if user is logged in
 */

session_start();

header('Content-Type: application/json');

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);

echo json_encode([
    'logged_in' => $isLoggedIn,
    'user_id' => $isLoggedIn ? (int)$_SESSION['user_id'] : null
]);
