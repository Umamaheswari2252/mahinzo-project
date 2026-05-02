<?php
/**
 * Verify OTP and Login User
 * This file handles OTP verification and user login
 */

session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../includes/cart_persistence.php';
require_once __DIR__ . '/../includes/remember_me.php';

header('Content-Type: application/json');

function resolve_post_login_redirect(?string $candidate, string $default = 'index.php'): string
{
    $candidate = trim((string) $candidate);

    if ($candidate === '' || preg_match('/^(?:https?:)?\/\//i', $candidate) || str_starts_with($candidate, '/')) {
        return $default;
    }

    $parts = parse_url($candidate);
    if ($parts === false) {
        return $default;
    }

    $path = trim((string) ($parts['path'] ?? ''));
    if ($path === '' || strpos($path, '..') !== false || !preg_match('/^[A-Za-z0-9._-]+\.php$/', $path)) {
        return $default;
    }

    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    return $path . $query;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$mobile = trim($_POST['mobile'] ?? '');
$otp = trim($_POST['otp'] ?? '');

// Validate inputs
if (empty($mobile) || empty($otp)) {
    echo json_encode(['success' => false, 'message' => 'Mobile number and OTP are required']);
    exit;
}

// Verify session mobile matches
if (!isset($_SESSION['otp_mobile']) || $_SESSION['otp_mobile'] !== $mobile) {
    echo json_encode(['success' => false, 'message' => 'Invalid session. Please request OTP again.']);
    exit;
}

try {
    // Find the OTP
    $stmt = $pdo->prepare("
        SELECT * FROM user_otps 
        WHERE mobile = ? 
        AND otp = ? 
        AND is_used = 0 
        AND expires_at > NOW()
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$mobile, $otp]);
    $otp_record = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$otp_record) {
        // Check if OTP exists but expired/used
        $stmt = $pdo->prepare("
            SELECT * FROM user_otps 
            WHERE mobile = ? 
            AND otp = ?
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$mobile, $otp]);
        $expired_otp = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expired_otp) {
            if ($expired_otp['is_used'] == 1) {
                echo json_encode(['success' => false, 'message' => 'OTP already used. Please request a new one.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'OTP expired. Please request a new one.']);
            }
        } else {
            // Increment attempts
            $stmt = $pdo->prepare("UPDATE user_otps SET attempts = attempts + 1 WHERE mobile = ? ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$mobile]);
            
            echo json_encode(['success' => false, 'message' => 'Invalid OTP. Please try again.']);
        }
        exit;
    }
    
    // Mark OTP as used
    $stmt = $pdo->prepare("UPDATE user_otps SET is_used = 1 WHERE id = ?");
    $stmt->execute([$otp_record['id']]);
    
    // Check if this is a new user or existing user
    $is_new_user = isset($_SESSION['is_new_user']) ? $_SESSION['is_new_user'] : false;
    
    // Get user details (if existing user)
    $stmt = $pdo->prepare("SELECT id, name, email, phone FROM users WHERE phone = ?");
    $stmt->execute([$mobile]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // Existing user - Login successful
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_phone'] = $user['phone'];
        mhnz_sync_session_cart_for_user($pdo, (int)$user['id']);
        mhnz_set_remember_me_cookie($pdo, (int)$user['id']);
        $redirect_target = resolve_post_login_redirect($_SESSION['login_redirect_url'] ?? 'index.php');
        
        // Clear OTP session data
        unset($_SESSION['otp_mobile']);
        unset($_SESSION['otp_sent_time']);
        unset($_SESSION['is_new_user']);
        unset($_SESSION['login_redirect_url']);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Login successful!',
            'is_new_user' => false,
            'redirect' => $redirect_target
        ]);
    } else {
        // New user - OTP verified but need to collect details
        echo json_encode([
            'success' => true, 
            'message' => 'OTP verified! Please complete your profile.',
            'is_new_user' => true
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
