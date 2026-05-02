<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
if (!isset($_SESSION)) {
    session_start();
}

if (empty($_SESSION['form_token'])) {
    $_SESSION['form_token'] = bin2hex(random_bytes(16));
}

$current_inventory_page = basename($_SERVER['PHP_SELF']);
$auto_back_button = null;

if ($current_inventory_page === 'dashboard.php') {
    $auto_back_button = [
        'href' => BASE_PATH . 'location/dashboard.php',
        'label' => 'Back to Main Dashboard'
    ];
} elseif (in_array($current_inventory_page, ['inventory_dashboard.php', 'print_barcodes.php', 'scanner_test.php'], true)) {
    $auto_back_button = [
        'href' => BASE_PATH . 'inventory_management/dashboard.php',
        'label' => 'Back to Dashboard'
    ];
} else {
    $auto_back_button = [
        'href' => BASE_PATH . 'inventory_management/inventory_dashboard.php',
        'label' => 'Back to Dashboard'
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>MAHINZO - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Global Stylesheet -->
    <link href="assets/css/style.css" rel="stylesheet">

    <!-- Tamil Font -->
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Tamil:wght@400;700&display=swap" rel="stylesheet">

    <style>
        :root{
            --mh-purple:#5b2bb4;
            --mh-purple-dark:#3c1c7f;
            --mh-orange:#F39200;
            --mh-orange-dark:#d78212;
            --mh-bg:#f0f5ff;
            --mh-card:#ffffff;
        }

        /* GLOBAL FONT — TIMES NEW ROMAN */
        html, body, *{
            font-family: "Times New Roman", Times, serif !important;
        }

        input, select, textarea, button{
            font-family: inherit !important;
        }

        body {
            background: var(--mh-bg);
            margin: 0;
            padding: 0;
        }

        /* TOP BAR */
        .site-header {
            background: #FF8C00;
            padding: 8px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #fff;
            box-shadow: 0 2px 6px rgba(0,0,0,0.25);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        /* Brand Section */
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            padding: 5px 15px;
            border-radius: 8px;
            min-width: 220px;
        }

        .brand-logo {
            height: 50px;
            width: auto;
            border-radius: 6px;
        }

        .brand-text {
            font-size: 22px;
            font-weight: bold;
            margin: 0;
            letter-spacing: 1px;
            color: #000000 !important;
        }

        /* Navigation */
        .nav {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .nav a {
            color: #fff;
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 10px;
            font-weight: 500;
            font-size: 18px;
            border: 1px solid transparent;
            transition: .2s;
        }

        .nav a:hover {
            border-color: rgba(255,255,255,.5);
            background: rgba(0,0,0,.10);
        }

        .nav a.active-menu {
            background: #fff;
            color: var(--mh-purple-dark);
            border-color: #fff;
        }

        .mhz-page-actions {
            margin-bottom: 20px;
        }

        .mhz-auto-back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 12px;
            background: #fff;
            color: var(--mh-purple-dark);
            text-decoration: none;
            font-weight: 700;
            border: 1px solid rgba(60, 28, 127, 0.18);
            box-shadow: 0 8px 20px rgba(60, 28, 127, 0.12);
            transition: .2s;
        }

        .mhz-auto-back-link:hover {
            color: var(--mh-purple-dark);
            text-decoration: none;
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(60, 28, 127, 0.16);
        }

        /* DROPDOWN MENU STYLES */
        .menu-dropdown {
            position: relative;
            display: inline-block;
        }

        .menu-dots {
            color: #fff;
            font-size: 28px;
            cursor: pointer;
            padding: 6px 12px;
            border-radius: 10px;
            border: 1px solid transparent;
            transition: .2s;
            user-select: none;
        }

        .menu-dots:hover {
            border-color: rgba(255,255,255,.5);
            background: rgba(0,0,0,.10);
        }

        .dropdown-content {
            display: none;
            position: absolute;
            right: 0;
            top: 45px;
            background-color: white;
            min-width: 280px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2);
            border-radius: 12px;
            z-index: 1000;
            overflow: hidden;
        }

        .dropdown-content a {
            color: #333;
            padding: 14px 18px;
            text-decoration: none;
            display: block;
            border-left: 4px solid transparent;
            transition: all 0.2s;
            font-size: 16px;
            border-bottom: 1px solid #f0f0f0;
        }

        .dropdown-content a:last-child {
            border-bottom: none;
        }

        .dropdown-content a:hover {
            background-color: #f5f0ff;
            border-left-color: var(--mh-purple);
            padding-left: 22px;
        }

        .dropdown-content a.active {
            background-color: #f5f0ff;
            border-left-color: var(--mh-purple);
            font-weight: 600;
            color: var(--mh-purple);
        }

        .dropdown-content.show {
            display: block;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .nav {
                flex-wrap: wrap;
                gap: 10px;
            }
            .nav a {
                font-size: 16px;
                padding: 6px 10px;
            }
            .brand-text {
                font-size: 18px;
            }
        }
    </style>
</head>

<body>

<header class="site-header">

    <!-- Logo + Title -->
    <div class="brand-wrap">
        <img src="<?php echo BASE_PATH; ?>frontenn.png" class="brand-logo" alt="Mahinzo Logo">
        
    </div>

    <!-- Navigation -->
    <nav class="nav">

        <!-- DASHBOARD LINK -->
        <a href="<?php echo BASE_PATH; ?>inventory_management/dashboard.php"
           class="<?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active-menu' : '' ?>">
            🏠 Dashboard
        </a>

        <!-- DROPDOWN MENU -->
        <div class="menu-dropdown">
            <span class="menu-dots" onclick="toggleDropdown()">⋮</span>
            <div id="menuDropdown" class="dropdown-content">
                <a href="<?php echo BASE_PATH; ?>inventory_management/inventory_dashboard.php"
                   class="<?= basename($_SERVER['PHP_SELF']) == 'inventory_dashboard.php' ? 'active' : '' ?>">
                    📊 Inventory Management
                </a>
                
                <a href="<?php echo BASE_PATH; ?>inventory_management/print_barcodes.php"
                   class="<?= basename($_SERVER['PHP_SELF']) == 'print_barcodes.php' ? 'active' : '' ?>">
                    🎫 Print Barcode
                </a>
                
                <a href="<?php echo BASE_PATH; ?>inventory_management/scanner_test.php"
                   class="<?= basename($_SERVER['PHP_SELF']) == 'scanner_test.php' ? 'active' : '' ?>">
                    📷 Scanner Test
                </a>
                
            </div>
        </div>

    </nav>

</header>

<script>
// Toggle dropdown menu
function toggleDropdown() {
    document.getElementById("menuDropdown").classList.toggle("show");
}

// Close dropdown when clicking outside
window.onclick = function(event) {
    if (!event.target.matches('.menu-dots')) {
        var dropdowns = document.getElementsByClassName("dropdown-content");
        for (var i = 0; i < dropdowns.length; i++) {
            var openDropdown = dropdowns[i];
            if (openDropdown.classList.contains('show')) {
                openDropdown.classList.remove('show');
            }
        }
    }
}
</script>

<main class="container-fluid main-content" style="padding: 30px;">
<?php if ($auto_back_button): ?>
    <div class="mhz-page-actions">
        <a href="<?= htmlspecialchars($auto_back_button['href']) ?>" class="mhz-auto-back-link">
            &larr; <?= htmlspecialchars($auto_back_button['label']) ?>
        </a>
    </div>
<?php endif; ?>
<script>
// Update all navigation links to include location_id if present in URL
document.addEventListener('DOMContentLoaded', function() {
    function getLocationId() {
        var m = window.location.search.match(/[?&]location_id=(\d+)/);
        return m ? m[1] : null;
    }
    var locationId = getLocationId();
    if (!locationId) return;
    document.querySelectorAll('a').forEach(function(link) {
        var href = link.getAttribute('href');
        if (!href || href.startsWith('javascript:') || href.startsWith('#') || href.startsWith('mailto:')) return;
        if (href.indexOf('location_id=') !== -1) return;
        if (href.match(/^(http|https|\/)/) && !href.includes('mahinzo/')) return;
        if (href.endsWith('.php')) {
            link.setAttribute('href', href + (href.indexOf('?') === -1 ? '?' : '&') + 'location_id=' + locationId);
        }
    });
});
</script>
