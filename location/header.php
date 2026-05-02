<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 1) . '/db.php';

$page_title = $page_title ?? 'Location Management';
$current_page = urldecode(basename($_SERVER['PHP_SELF']));
$current_module = urldecode(basename(dirname(str_replace('\\', '/', $_SERVER['PHP_SELF']))));
$script_key = $current_module . '/' . $current_page;
$auto_back_button = null;
$is_report_management_section = $current_page === 'report_management_dashboard.php' || $current_module === 'report management';
$is_staff_management_section = $current_module === 'staff_management';
$is_location_management_section = $current_module === 'location';
$is_shop_management_section = $current_module === 'shop_category_management';
$is_order_management_section = $current_module === 'order_management';
$is_delivery_management_section = $current_module === 'delivery_management';
$is_payment_management_section = $current_module === 'payment_management';
$is_location_admin_logged_in = !empty($_SESSION['location_admin_logged_in']);
$is_location_admin_owner = !empty($_SESSION['location_admin_is_owner']);
$is_staff_auth_logged_in = !empty($_SESSION['staff_auth_logged_in']);
$staff_auth_permissions = is_array($_SESSION['staff_auth_permissions'] ?? null) ? $_SESSION['staff_auth_permissions'] : [];
$staff_can_manage_users = !empty($_SESSION['staff_can_manage_users']) || $is_location_admin_owner;
$is_staff_only_session = $is_staff_auth_logged_in && !$is_location_admin_logged_in;
$dashboard_home_href = $is_staff_only_session ? BASE_PATH . 'staff_management/index.php' : BASE_PATH . 'location/dashboard.php';
$can_open_staff_dashboard = $is_location_admin_logged_in || (bool) array_intersect($staff_auth_permissions, ['staff_dashboard_access', 'staff_manage', 'attendance_view', 'users_manage', 'roles_manage']);
$can_open_orders = $is_location_admin_logged_in || in_array('orders_view', $staff_auth_permissions, true);
$can_open_delivery = $is_location_admin_logged_in || in_array('delivery_full', $staff_auth_permissions, true);
$can_open_payments = $is_location_admin_logged_in || in_array('payments_access', $staff_auth_permissions, true);
$can_open_reports = $is_location_admin_logged_in || in_array('reports_access', $staff_auth_permissions, true);

if ($current_module === 'shop_category_management') {
    if ($current_page === 'shop_management_dashboard.php') {
        $auto_back_button = [
            'href' => BASE_PATH . 'location/dashboard.php',
            'label' => 'Back to Main Dashboard'
        ];
    } elseif (!in_array($current_page, ['manage_banners.php'], true)) {
        $auto_back_button = [
            'href' => BASE_PATH . 'shop_category_management/shop_management_dashboard.php',
            'label' => 'Back to Dashboard'
        ];
    }
} elseif ($current_module === 'delivery_management') {
    if ($current_page === 'index.php') {
        $auto_back_button = [
            'href' => BASE_PATH . 'location/dashboard.php',
            'label' => 'Back to Main Dashboard'
        ];
    } else {
        $auto_back_button = [
            'href' => BASE_PATH . 'delivery_management/index.php',
            'label' => 'Back to Dashboard'
        ];
    }
} elseif ($current_module === 'staff_management') {
    if ($current_page === 'index.php') {
        $auto_back_button = [
            'href' => BASE_PATH . 'location/dashboard.php',
            'label' => 'Back to Main Dashboard'
        ];
    } else {
        $auto_back_button = [
            'href' => BASE_PATH . 'staff_management/index.php',
            'label' => 'Back to Dashboard'
        ];
    }
} elseif ($script_key === 'order_management/dashboard.php') {
    $auto_back_button = [
        'href' => BASE_PATH . 'location/dashboard.php',
        'label' => 'Back to Main Dashboard'
    ];
} elseif ($current_module === 'report management') {
    if ($current_page === 'report_management_dashboard.php') {
        $auto_back_button = [
            'href' => BASE_PATH . 'location/dashboard.php',
            'label' => 'Back to Main Dashboard'
        ];
    } else {
        $auto_back_button = [
            'href' => BASE_PATH . 'report%20management/report_management_dashboard.php',
            'label' => 'Back to Dashboard'
        ];
    }
} elseif ($current_module === 'location') {
    if ($current_page === 'audit_log.php') {
        $auto_back_button = [
            'href' => BASE_PATH . 'report%20management/report_management_dashboard.php',
            'label' => 'Back to Dashboard'
        ];
    } elseif (in_array($current_page, ['location_create.php', 'location_view.php'], true)) {
        $auto_back_button = [
            'href' => BASE_PATH . 'location/location_management_dashboard.php',
            'label' => 'Back to Dashboard'
        ];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?php echo htmlspecialchars($page_title); ?> — Mahinzo</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
<link rel="stylesheet" href="<?php echo BASE_PATH; ?>location/location-common.css">

<style>
:root{
    --mh-purple:#5b2bb4;
    --mh-purple-dark:#3c1c7f;
    --mh-orange:#f29b1d;
    --mh-bg:#f7f7fb;
    --mh-card:#ffffff;
}

/* ===============================
   GLOBAL FONT
   =============================== */

html, body, *{
    font-family:"Times New Roman", Times, serif !important;
}

html,
body{
    overflow-x:hidden;
}

body{
    background:var(--mh-bg);
    margin:0;
}

/* ===============================
   FIXED TOP BAR
   =============================== */

.lm-topbar{
    background:#FF8C00;
    padding:8px 20px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:16px;
    color:#fff;

    position:fixed;
    top:0;
    left:0;
    right:0;

    z-index:1000;
    height:70px; /* 🔥 fixed height */
}

/* BRAND */

.lm-brand{
    display:flex;
    align-items:center;
    background:#fff;
    padding:5px 15px;
    border-radius:8px;
}

.lm-brand img{
    height:45px;
    width:auto;
}

/* NAV LINKS */

.lm-nav{
    display:flex;
    align-items:center;
    gap:10px;
    flex-shrink:0;
}

.lm-nav a{
    color:#fff;
    text-decoration:none;
    padding:8px 14px;
    border-radius:14px;
    font-weight:500;
    font-size:20px;
    transition:background .18s ease, color .18s ease, box-shadow .18s ease;
}

.lm-nav a:hover,
.lm-nav a:focus-visible{
    background:rgba(255,255,255,.16);
    box-shadow:0 0 0 1px rgba(255,255,255,.25) inset;
    outline:none;
}

.lm-nav a.active{
    background:#fff;
    color:var(--mh-purple-dark);
    box-shadow:0 10px 26px rgba(60,28,127,0.18);
}

/* ===============================
   DROPDOWN MENU
   =============================== */

.menu-dropdown{
    position:relative;
}

.menu-dots{
    cursor:pointer;
    width:44px;
    height:44px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:0;
    border:0;
    border-radius:50%;
    background:transparent;
    color:#fff;
    font-size:28px;
    line-height:1;
    transition:background .18s ease, box-shadow .18s ease, transform .18s ease;
}

.menu-dots:hover,
.menu-dots:focus-visible,
.menu-dots[aria-expanded="true"]{
    background:rgba(255,255,255,.18);
    box-shadow:0 0 0 1px rgba(255,255,255,.25) inset;
    outline:none;
}

.menu-dots[aria-expanded="true"]{
    transform:scale(1.02);
}

.menu-dots span[aria-hidden="true"]{
    transform:translateY(-1px);
}

.sr-only{
    position:absolute;
    width:1px;
    height:1px;
    padding:0;
    margin:-1px;
    overflow:hidden;
    clip:rect(0, 0, 0, 0);
    white-space:nowrap;
    border:0;
}

.dropdown-content{
    position:absolute;
    right:0;
    top:calc(100% + 12px);
    background:#fff;
    width:min(340px, calc(100vw - 24px));
    min-width:280px;
    max-height:min(460px, calc(100vh - 108px));
    padding:6px;
    border:1px solid rgba(95,99,104,.18);
    box-shadow:0 18px 42px rgba(32,33,36,.28), 0 4px 12px rgba(32,33,36,.16);
    border-radius:24px;
    overflow-x:hidden;
    overflow-y:auto;
    overscroll-behavior:contain;
    -webkit-overflow-scrolling:touch;
    opacity:0;
    visibility:hidden;
    pointer-events:none;
    transform:translateY(-10px) scale(.98);
    transform-origin:top right;
    transition:opacity .18s ease, transform .18s ease, visibility .18s ease;
    z-index:1100;
}

.dropdown-content::-webkit-scrollbar{
    width:8px;
}

.dropdown-content::-webkit-scrollbar-track{
    background:transparent;
}

.dropdown-content::-webkit-scrollbar-thumb{
    background:rgba(95,99,104,.3);
    border-radius:999px;
}

.dropdown-content::-webkit-scrollbar-thumb:hover{
    background:rgba(95,99,104,.5);
}

.dropdown-content a{
    display:flex;
    align-items:center;
    min-height:0;
    padding:10px 14px;
    color:#333;
    text-decoration:none;
    border-radius:16px;
    font-size:18px;
    line-height:1.50;
    transition:background .18s ease, color .18s ease, transform .18s ease;
}

.dropdown-content a:hover{
    background:#f1f3f4;
    color:#202124;
    transform:translateX(2px);
}

.dropdown-content a.active{
    background:#e8f0fe;
    color:#1a73e8;
    font-weight:600;
}

.dropdown-content.show{
    opacity:1;
    visibility:visible;
    pointer-events:auto;
    transform:translateY(0) scale(1);
}

/* ===============================
   PAGE WRAPPER — FULL WIDTH
   =============================== */
.lm-wrapper{
    width: 100%;
    margin-top: 80px; /* header height */
    padding: 0 18px;
    box-sizing: border-box;
}

/* ===============================
   CENTERED PAGE CONTAINER
   =============================== */

.page-container{
    max-width: 1100px;
    margin: 0 auto;
    width: 100%;
}

/* OPTIONAL: centered content container */

.container-full{
    max-width:1200px;
    margin:0 auto;
}

.mhz-page-actions{
    margin:18px 0 12px;
}

.mhz-auto-back-link{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:10px 18px;
    border-radius:12px;
    background:#fff;
    color:var(--mh-purple-dark);
    text-decoration:none;
    font-weight:700;
    border:1px solid rgba(60,28,127,0.18);
    box-shadow:0 8px 20px rgba(60,28,127,0.12);
    transition:.2s;
}

.mhz-auto-back-link:hover{
    color:var(--mh-purple-dark);
    text-decoration:none;
    transform:translateY(-1px);
    box-shadow:0 12px 24px rgba(60,28,127,0.16);
}
/* ===============================
   STICKY FOOTER SUPPORT
   =============================== */

html, body {
    height: 100%;
}

body {
    display: flex;
    flex-direction: column;
}

/* Main content area grows */
.lm-wrapper {
    flex: 1;
}

@media (max-width: 768px){
    .lm-topbar{
        padding:8px 12px;
        min-height:70px;
    }

    .lm-brand{
        padding:4px 10px;
        max-width:44vw;
        overflow:hidden;
    }

    .lm-brand img{
        height:38px;
        max-width:100%;
        object-fit:contain;
    }

    .lm-nav{
        gap:8px;
    }

    .lm-nav a{
        font-size:18px;
        padding:8px 12px;
    }

    .dropdown-content{
        position:fixed;
        top:82px;
        right:12px;
        left:12px;
        width:auto;
        min-width:0;
        max-height:calc(100vh - 96px);
        border-radius:22px;
    }
}

@media (max-width: 480px){
    .lm-nav a{
        font-size:17px;
        padding:8px 10px;
    }

    .dropdown-content a{
        font-size:17px;
    }
}

</style>
</head>

<body>

<header class="lm-topbar">

    <div class="lm-brand">
        <img src="<?php echo BASE_PATH; ?>frontenn.png" alt="Mahinzo Logo">
    </div>

    <nav class="lm-nav">

        <a href="<?php echo htmlspecialchars($dashboard_home_href); ?>"
           class="<?php echo ($current_page === 'dashboard.php') || ($is_staff_only_session && $current_module === 'staff_management' && $current_page === 'index.php') ? 'active' : ''; ?>">
            🏠 Dashboard
        </a>

        <div class="menu-dropdown">
            <button type="button"
                    class="menu-dots"
                    id="menuToggle"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="menuDropdown">
                <span aria-hidden="true">&#8942;</span>
                <span class="sr-only">Open navigation menu</span>
            </button>

            <div id="menuDropdown" class="dropdown-content" role="menu">

                <?php if ($is_location_admin_logged_in || $is_staff_auth_logged_in): ?>
                    <a href="<?php echo BASE_PATH; ?>staff_management/admin_logout.php">🚪 Logout</a>
                   
                <?php endif; ?>

                <?php if ($can_open_staff_dashboard): ?>
                    <a href="<?php echo BASE_PATH; ?>staff_management/index.php"
                       class="<?php echo $is_staff_management_section ? 'active' : ''; ?>">👥 Staff Management</a>
                <?php endif; ?>

                <?php if (!$is_staff_only_session): ?>
                    <a href="<?php echo BASE_PATH; ?>location/location_management_dashboard.php"
                       class="<?php echo $is_location_management_section ? 'active' : ''; ?>">🏢 Location Management</a>
                <?php endif; ?>

                <?php if (!$is_staff_only_session): ?>
                    <a href="<?php echo BASE_PATH; ?>shop_category_management/shop_management_dashboard.php"
                       class="<?php echo $is_shop_management_section ? 'active' : ''; ?>">🏪 Shops & Category Management</a>
                <?php endif; ?>


                <?php if ($can_open_orders): ?>
                    <a href="<?php echo BASE_PATH; ?>order_management/dashboard.php"
                       class="<?php echo $is_order_management_section ? 'active' : ''; ?>">📦 Order Management</a>
                <?php endif; ?>

                <?php if ($can_open_delivery): ?>
                    <a href="<?php echo BASE_PATH; ?>delivery_management/index.php"
                       class="<?php echo $is_delivery_management_section ? 'active' : ''; ?>">🚚 Delivery Management</a>
                <?php endif; ?>

                <?php if ($can_open_payments): ?>
                    <a href="<?php echo BASE_PATH; ?>payment_management/dashboard.php"
                       class="<?php echo $is_payment_management_section ? 'active' : ''; ?>">💳 Payment Management</a>
                <?php endif; ?>

                <?php if ($can_open_reports): ?>
                    <a href="<?php echo BASE_PATH; ?>report%20management/report_management_dashboard.php"
                       class="<?php echo $is_report_management_section ? 'active' : ''; ?>">📊 Report Management</a>
                <?php endif; ?>

            </div>
        </div>

    </nav>

</header>

<script>
const menuToggle = document.getElementById('menuToggle');
const menuDropdown = document.getElementById('menuDropdown');

function toggleDropdown(forceState){
    if (!menuToggle || !menuDropdown) {
        return;
    }

    const shouldOpen = typeof forceState === 'boolean'
        ? forceState
        : !menuDropdown.classList.contains('show');

    menuDropdown.classList.toggle('show', shouldOpen);
    menuToggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
}

if (menuToggle && menuDropdown) {
    menuToggle.addEventListener('click', function(event){
        event.preventDefault();
        event.stopPropagation();
        toggleDropdown();
    });

    document.addEventListener('click', function(event){
        if (!event.target.closest('.menu-dropdown')) {
            toggleDropdown(false);
        }
    });

    document.addEventListener('keydown', function(event){
        if (event.key === 'Escape') {
            toggleDropdown(false);
            menuToggle.focus();
        }
    });

    window.addEventListener('resize', function(){
        toggleDropdown(false);
    });
}
</script>

<div class="lm-wrapper">
      <div class="page-container">
        <?php if ($auto_back_button): ?>
        <div class="mhz-page-actions">
            <a href="<?php echo htmlspecialchars($auto_back_button['href']); ?>" class="mhz-auto-back-link">
                &larr; <?php echo htmlspecialchars($auto_back_button['label']); ?>
            </a>
        </div>
        <?php endif; ?>
