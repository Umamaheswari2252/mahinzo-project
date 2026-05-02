<?php
/**
 * MAHINZO - Global Configuration
 * Auto-detects environment (localhost vs production)
 * Works on: Localhost, Hostinger, Namecheap, or any hosting
 */

// Auto-detect environment
$isLocalhost = (
    strpos($_SERVER['HTTP_HOST'], 'localhost') !== false || 
    strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false ||
    strpos($_SERVER['HTTP_HOST'], '::1') !== false
);

// Define BASE_PATH based on environment
if ($isLocalhost) {
    // Localhost: uses /mahinzo/ folder
    define('BASE_PATH', '/mahinzo/');
} else {
    // Production (Hostinger/Namecheap): files are in root public_html
    define('BASE_PATH', '/');
}

// Define SITE_URL
if ($isLocalhost) {
    define('SITE_URL', 'http://localhost/mahinzo');
} else {
    // Auto-detect production domain
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    define('SITE_URL', $protocol . '://' . $host);
}

/**
 * Helper function: Generate correct URL for any path
 * Usage: url('location/dashboard.php') or url('/location/dashboard.php')
 */
function url($path = '') {
    $path = ltrim($path, '/');
    return BASE_PATH . $path;
}

/**
 * Helper function: Redirect to a page
 * Usage: redirect('location/dashboard.php')
 */
function redirect($path = '') {
    header('Location: ' . url($path));
    exit;
}

/**
 * Helper function: Get asset URL (CSS, JS, images)
 * Usage: asset('assets/css/style.css')
 */
if (!function_exists('asset')) {
    function asset($path = '') {
        $path = ltrim($path, '/');
        return BASE_PATH . $path;
    }
}

/**
 * Helper function: Check if running on localhost
 */
function is_localhost() {
    return BASE_PATH === '/mahinzo/';
}

/**
 * Helper function: Check if running on production
 */
function is_production() {
    return BASE_PATH === '/';
}
