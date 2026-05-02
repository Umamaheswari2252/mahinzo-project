<?php
/**
 * Save First Time User Details
 * This endpoint saves new user information after OTP verification
 */

ob_start();
ini_set('display_errors', '0');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/remember_me.php';

header('Content-Type: application/json');

function respond_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);

    if (ob_get_length()) {
        ob_clean();
    }

    echo json_encode($payload);
    exit;
}

function log_registration_event(string $label, array $context = []): void
{
    $line = date('Y-m-d H:i:s') . ' | ' . $label;

    if ($context !== []) {
        $contextJson = json_encode($context, JSON_UNESCAPED_SLASHES);
        if ($contextJson !== false) {
            $line .= ' | ' . $contextJson;
        }
    }

    @file_put_contents(__DIR__ . '/../../registration_debug.log', $line . PHP_EOL, FILE_APPEND);
}

log_registration_event('REQUEST', $_POST);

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
    respond_json(['success' => false, 'message' => 'Invalid request method'], 405);
}

$mobile = trim($_POST['mobile'] ?? '');
$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$dob = trim($_POST['dob'] ?? '');

// Validate inputs
if (empty($mobile) || empty($name) || empty($dob)) {
    respond_json(['success' => false, 'message' => 'Name and date of birth are required'], 422);
}

// Validate mobile format
if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
    respond_json(['success' => false, 'message' => 'Invalid mobile number format'], 422);
}

// Validate name (minimum 3 characters)
if (strlen($name) < 3) {
    respond_json(['success' => false, 'message' => 'Name must be at least 3 characters'], 422);
}

// Validate email format only when provided
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond_json(['success' => false, 'message' => 'Please enter a valid email address'], 422);
}

// Validate date of birth (must be at least 13 years old)
$dob_date = date_create($dob);
if (!$dob_date) {
    respond_json(['success' => false, 'message' => 'Please enter a valid date of birth'], 422);
}

$today = new DateTime();
$age = $today->diff($dob_date)->y;

if ($age < 13) {
    respond_json(['success' => false, 'message' => 'You must be at least 13 years old'], 422);
}

try {
    $emailToSave = $email !== '' ? $email : null;

    // Check if mobile number already exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE phone = ?");
    $stmt->execute([$mobile]);
    $existing_user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing_user) {
        respond_json(['success' => false, 'message' => 'Mobile number already registered'], 409);
    }

    // Check if email already exists
    if ($emailToSave !== null) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$emailToSave]);
        $existing_email_user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing_email_user) {
            respond_json(['success' => false, 'message' => 'Email address already registered'], 409);
        }
    }
    
    // Insert new user
    $stmt = $pdo->prepare("
        INSERT INTO users (name, email, phone, dob, created_at) 
        VALUES (?, ?, ?, ?, NOW())
    ");
    
    if ($stmt->execute([$name, $emailToSave, $mobile, $dob])) {
        $user_id = $pdo->lastInsertId();
        // Newly registered users should always land on the homepage.
        $redirect_target = 'index.php';
        
        // Ensure session is regenerated on registration
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user_id;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $emailToSave;
        $_SESSION['user_phone'] = $mobile;
        
        mhnz_sync_session_cart_for_user($pdo, (int)$user_id);
        mhnz_set_remember_me_cookie($pdo, (int)$user_id);
        
        // Log success
        log_registration_event('SUCCESS', [
            'user_id' => $user_id,
            'redirect' => $redirect_target,
        ]);
        
        // Clear OTP session data
        unset($_SESSION['otp_mobile']);
        unset($_SESSION['otp_sent_time']);
        unset($_SESSION['is_new_user']);
        unset($_SESSION['login_redirect_url']);
        
        respond_json([
            'success' => true,
            'message' => 'Registration successful!',
            'redirect' => $redirect_target
        ]);
    } else {
        log_registration_event('ERROR', ['message' => 'Failed to execute INSERT']);
        respond_json(['success' => false, 'message' => 'Failed to save user details'], 500);
    }
    
} catch (Throwable $e) {
    log_registration_event('SERVER_ERROR', ['message' => $e->getMessage()]);
    respond_json([
        'success' => false,
        'message' => 'Server error while saving registration. Please check hosting database and file permissions.'
    ], 500);
}
