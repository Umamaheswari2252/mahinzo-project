<?php
if (session_status() === PHP_SESSION_NONE) {
    $sessionLifetime = 60 * 60 * 24 * 30; // 30 days
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    ini_set('session.cookie_lifetime', (string) $sessionLifetime);
    session_start();
}
require_once __DIR__ . '/config.php';

/* =====================================================
   MAIN CATEGORIES
===================================================== */
$shopCategories = $pdo->query("
    SELECT category_name, image_path
    FROM shop_categories
    WHERE status = 'active'
    ORDER BY display_order ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   SUB CATEGORIES (GROUPED BY NORMALIZED KEY)
===================================================== */
$defaultSubsRaw = $pdo->query("
    SELECT shop_type, category_name
    FROM default_shop_categories
    WHERE status = 'active'
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

$defaultSubCategories = [];

foreach ($defaultSubsRaw as $row) {
    $key = strtolower(trim($row['shop_type']));
    $key = str_replace([' & ', '&', ' '], '_', $key);
    $defaultSubCategories[$key][] = $row['category_name'];
}

$categoryLoopItems = $shopCategories;
$categoryLoopMinimum = 12;
$shopCategoryCount = count($shopCategories);

// Repeat mid-sized category sets so the header carousel never ends with a blank slot.
if ($shopCategoryCount >= 5 && $shopCategoryCount < $categoryLoopMinimum) {
    $categoryLoopItems = [];
    $loopSets = (int) ceil($categoryLoopMinimum / $shopCategoryCount);

    for ($set = 0; $set < $loopSets; $set++) {
        foreach ($shopCategories as $cat) {
            $cat['_is_loop_clone'] = $set > 0;
            $categoryLoopItems[] = $cat;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>Mahinzo</title>
    <!-- LOADER CSS -->
    <link rel="stylesheet" id="loader-css" href="<?= asset_version('css/loader.css') ?>">


    <!-- MAIN CSS -->
    <link rel="stylesheet" href="<?= asset_version('css/main.css') ?>">

   
    <!-- BASE CONFIG (Must load first) -->
    <script src="<?= asset_version('js/config.js') ?>"></script>
    
    <!-- MAIN JS -->
    <script src="<?= asset_version('js/main.js') ?>" defer></script>
    <script src="<?= asset_version('js/wishlist.js') ?>" defer></script>
    <script src="<?= asset_version('js/location.js') ?>" defer></script>

    <!-- SWIPER -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js" defer></script>

    <!-- FONT AWESOME -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- FRONTEND RESPONSIVE CSS -->
    <link rel="stylesheet" href="<?= asset_version('css/frontend-responsive.css') ?>">
       
    <!-- HEADER & FOOTER RESPONSIVE CSS -->
    <link rel="stylesheet" href="<?= asset_version('css/header-footer-responsive.css') ?>">
    <noscript>
        <style>
            body.page-loading {
                overflow: auto !important;
            }

            #page-loader {
                display: none !important;
            }

            body.page-loading .site-header,
            body.page-loading .page-content,
            body.page-loading .mahinzo-footer {
                opacity: 1 !important;
                transform: none !important;
            }
        </style>
    </noscript>
</head>

<body class="page-loading"<?php echo (!empty($_SESSION['user_location']) && !empty($_SESSION['user_coordinates'])) ? ' data-location-set="true"' : ''; ?>>
<div id="page-loader" aria-live="polite" aria-label="Loading page">
    <div class="page-loader-inner">
        <div class="spinner" aria-hidden="true"></div>
        <div class="page-loader-title">Mahinzo</div>
        <div class="page-loader-text">Loading your shopping experience</div>
    </div>
</div>

<header class="site-header">

    <!-- ================= TOP HEADER ================= -->
    <div class="header-inner">

        <!-- LOGO -->
        <a href="<?= base_url('index.php') ?>" class="brand">
            <img src="<?= base_url('includes/frontenn.png') ?>"
     alt="Mahinzo Logo"
     class="brand-logo">

        </a>

        <!-- SEARCH -->
        <form class="header-search dookan-search" action="search.php" method="get">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input style="font-family: 'Times New Roman', Times, serif;" type="text" name="q" placeholder="Search for products you want">
            <button type="submit">Search</button>
        </form>

        <!-- NAV -->
        <nav class="header-nav">
            <?php if (!empty($_SESSION['user_location']) && !empty($_SESSION['user_coordinates'])): ?>
                <div class="current-location-badge" id="currentLocationBadge" onclick="if(typeof locationSelector !== 'undefined') locationSelector.openModal()">
                    <i class="fa-solid fa-location-dot"></i>
                    <span id="currentLocationName"><?= htmlspecialchars($_SESSION['user_location']) ?></span>
                </div>
            <?php endif; ?>
            
            <a href="index.php" class="nav-btn">
                <i class="fa-solid fa-house"></i> Home
            </a>

            <a href="#" class="nav-btn category-toggle">
                Categories
                <i class="fa-solid fa-caret-down category-toggle-icon"></i>
            </a>

            <a href="wishlist.php" class="nav-btn">
                <i class="fa-solid fa-heart"></i> Wishlist
            </a>
        </nav>

        <!-- USER -->
        <?php if (!empty($_SESSION['user_id'])): ?>
            <div class="user-menu">
                <a href="profile.php#profile-info" class="nav-btn user-btn" aria-haspopup="true" aria-expanded="false" aria-label="Open account menu">
                    <div class="user-avatar" title="<?= htmlspecialchars($_SESSION['user_name']) ?>">
                        <?= strtoupper(substr($_SESSION['user_name'], 0, 1)) ?>
                    </div>
                </a>
                <div class="user-dropdown">
                    <a href="orders.php"><i class="fa-solid fa-box"></i> My Orders</a>
                    <a href="prebooking.php"><i class="fa-solid fa-calendar-check"></i> My Pre-Bookings</a>
                    <a href="profile.php#profile-info"><i class="fa-solid fa-user-circle"></i> My Profile</a>
                    <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
                </div>
            </div>
        <?php else: ?>
            <a href="login.php" class="nav-btn login-btn">
                <i class="fa-solid fa-user"></i> Login
            </a>
        <?php endif; ?>

        <!-- CART -->
      <a href="<?= base_url('cart.php') ?>" class="cart-link" title="Cart">
    <i class="fa-solid fa-cart-shopping"></i>

    <span id="cartCount" class="cart-count">
        <?= count($_SESSION['cart'] ?? []) ?>
    </span>
</a>

    </div>

    <!-- ================= CATEGORY BAR ================= -->
    <div class="category-bar-shell">

        <button class="category-scroll-btn left">&lt;</button>

        <div class="category-bar">

            <?php foreach ($categoryLoopItems as $cat): 
                $key = strtolower(trim($cat['category_name']));
                $key = str_replace([' & ', '&', ' '], '_', $key);
                $isLoopClone = !empty($cat['_is_loop_clone']);
            ?>
                <div class="category-item has-dropdown<?= $isLoopClone ? ' is-loop-clone' : '' ?>"
                     data-cat="<?= htmlspecialchars($key) ?>"
                     data-loop-clone="<?= $isLoopClone ? 'true' : 'false' ?>">

                    <!-- MAIN CATEGORY -->
                    <a class="category-main"
                       href="products.php?shop_type=<?= urlencode($key) ?>">
                        <img src="<?= htmlspecialchars(image_url($cat['image_path'])) ?>" alt="">
                        <span class="category-name">
                            <?= htmlspecialchars($cat['category_name']) ?>
                        </span>
                    </a>

                    <!-- SUB CATEGORIES -->
                    <?php if (!empty($defaultSubCategories[$key])): ?>
                        <div class="sub-category-box">
                            <?php foreach ($defaultSubCategories[$key] as $sub): ?>
                                <a href="products.php?shop_type=<?= urlencode($key) ?>&subcategory=<?= urlencode($sub) ?>">
                                    <?= htmlspecialchars($sub) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>

        </div>

        <button class="category-scroll-btn right">&gt;</button>
    </div>
    
    

</header>
<!-- CATEGORY BAR HTML here -->

<!-- GLOBAL LOADER OVERLAY -->
<div id="global-loader" class="loader-overlay" aria-hidden="true"><div class="loader-spinner"></div></div>

<main class="page-content">
<style>

/* ================= MOBILE ================= */
@media (max-width:600px){

.header-inner{
display:grid;
grid-template-columns:auto auto auto;
grid-template-areas:
"logo user cart"
"search search search"
"nav nav nav";

align-items:center;
gap:8px;
padding:8px 10px;
}

/* LOGO */

.brand{
grid-area:logo;
display:flex;
align-items:center;
}

.brand-logo{
height:34px;
width:auto;
display:block;
}

/* USER */

.user-menu,
.login-btn{
grid-area:user;
justify-self:end;
}

/* CART */

.cart-link{
grid-area:cart;
justify-self:end;
font-size:22px;
margin-right:30px;
}

/* SEARCH */

.header-search{
grid-area:search;
width:80%;
display:flex;
gap:6px;
}

.header-search input{
flex:1;
font-size:13px;
padding:6px 8px;
}

.header-search button{
font-size:12px;
padding:6px 10px;
}

.dookan-search{
align-items:center;
height:36px;
min-width:90%;
}

/* NAV */

.header-nav{
grid-area:nav;
display:flex;
justify-content:space-between;
align-items:center;
gap:6px;
margin-top:2px;
}

.header-nav .nav-btn{
font-size:14px;
padding:6px 6px;
}

.category-bar-shell{
width:calc(100% - 14px);
padding:8px 0;
--category-side-slot:34px;
--category-bar-gap:6px;
}

.category-bar{
width:calc(100% - (var(--category-side-slot) * 2));
padding:8px 2px 10px;
gap:var(--category-bar-gap);
}



.category-item img,
.category-bar--few .category-item img{
width:54px !important;
height:54px !important;
min-width:54px;
min-height:54px;
}

.category-main{
gap:4px;
}

.category-name{
font-size:10px;
padding:0 2px;
}

.category-scroll-btn{
width:30px;
height:30px;
font-size:20px;
}
.category-bar-shell::before, .category-bar-shell::after {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    width: 0px;
    pointer-events: none;
    z-index: 12;
    opacity: 1;
    transition: opacity 0.2s ease;
}

}
/* 🔥 FIX ONLY PROBLEM SIZES */
@media (min-width:300px) and (max-width:320px),
       (min-width:400px) and (max-width:420px){

    .header-nav{
        flex-wrap: nowrap !important; /* ❌ wrap ஆக கூடாது */
        overflow-x: auto;             /* 👉 space illa na scroll */
        gap:4px;
    }

    .header-nav .nav-btn{
        font-size:13px;   /* 🔥 reduce size */
        padding:4px 4px;  /* 🔥 reduce padding */
        white-space:nowrap;
    }

    /* 🔥 location badge shrink */
    .current-location-badge{
        font-size:11px;
        padding:4px 2px;
    }
}
@media (max-width: 1024px) {
    .nav-btn {
        font-size: 14px;
        padding: 1px 10px;
    }
}
/* ================= 400px – 600px (4 ITEMS) ================= */
@media (min-width:400px) and (max-width:600px){

.category-bar .category-item{
    flex: 0 0 calc((100% - (3 * var(--category-bar-gap))) / 4) !important;
    max-width: calc((100% - (3 * var(--category-bar-gap))) / 4) !important;
}

}

/* ================= BELOW 400px (3 ITEMS) ================= */
@media (max-width:399px){

.category-bar .category-item{
    flex: 0 0 calc((100% - (2 * var(--category-bar-gap))) / 3) !important;
    max-width: calc((100% - (2 * var(--category-bar-gap))) / 3) !important;
}

}
/* ================= 600–900px → 6 ITEMS ================= */
@media (min-width:601px) and (max-width:900px){

.category-bar .category-item{
    flex: 0 0 calc((100% - (5 * var(--category-bar-gap))) / 6) !important;
    max-width: calc((100% - (5 * var(--category-bar-gap))) / 6) !important;
}
.category-bar-shell::before, .category-bar-shell::after {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    width: 24px;
    pointer-events: none;
    z-index: 12;
    opacity: 1;
    transition: opacity 0.2s ease;
}
.cart-link{
grid-column:4;
grid-row:1;
justify-self:end;
margin-right: 24px;
}
    .header-search input {
        font-size: 1rem;
        padding: 8px 0px;
    }
.dookan-search button{
    padding: 6px 14px;
    margin-right: 6px;
}
.dookan-search{
    min-width: 318px;
    padding: 3px 6px 4px 13px;
}
    .brand-logo {
        height: 36px;
    }

}
@media (min-width:1200px) and (max-width:1290px){
    .dookan-search {
    min-width: 280px;
}
    .dookan-search button {
        padding: 4px 5px;
    }
    .dookan-search input {
    font-size: 14px;
}
}
@media (min-width:901px) and (max-width:1199px){
.dookan-search {
    min-width: 295px;
}
.dookan-search button {
    padding: 8px 10px;
}
.dookan-search input {
    font-size: 14px;
}
}
/* ===== ADD THIS BELOW THE ABOVE CODE ===== */

@media (max-width:400px){

.header-inner{
gap:5px;
padding:6px 5px;
}

.brand-logo{
height:35px;
}

.cart-link{
grid-area:cart;
justify-self:end;
font-size:22px;
margin-right:25px;
}
.header-search input{
font-size:12px;
padding:5px 6px;
}

.header-search button{
font-size:11px;
padding:5px 8px;
}

.dookan-search{
min-width:0;
width:90%;
height:32px;
}

.header-nav .nav-btn{
font-size:12px;
padding:4px 5px;
}
.current-location-badge {
    display: flex;
    gap: 4px;
    padding: 8px 1px;
    font-size: 12px;
    
}


    }
/* default hide */
.sub-category-box{
    display: none;
}

/* when active (mobile click) */
.category-item.active .sub-category-box{
    display: block;
}
@media (min-width:901px){
    .category-item:hover .sub-category-box{
        display: block;
    }
}

    </style>

<!-- SEARCH AUTOCOMPLETE SCRIPT -->
<script>
    document.addEventListener('click', function(e){
    if(!e.target.closest('.category-item')){
        document.querySelectorAll('.category-item').forEach(i=>{
            i.classList.remove('active');
        });
    }
});
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.querySelector('.header-search input[name="q"]');
    const searchForm = document.querySelector('.header-search');
    const userMenu = document.querySelector('.user-menu');
    const userMenuTrigger = userMenu ? userMenu.querySelector('.user-btn') : null;
    const userDropdown = userMenu ? userMenu.querySelector('.user-dropdown') : null;

    if (userMenu && userMenuTrigger && userDropdown) {
        const mobileUserMenuQuery = window.matchMedia('(max-width: 1299px)');
        const syncUserMenuState = () => {
            userMenuTrigger.setAttribute(
                'aria-expanded',
                userMenu.classList.contains('is-open') ? 'true' : 'false'
            );
        };
        const closeUserMenu = () => {
            userMenu.classList.remove('is-open');
            syncUserMenuState();
        };

        userMenuTrigger.addEventListener('click', function(e) {
            if (!mobileUserMenuQuery.matches) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            const shouldOpen = !userMenu.classList.contains('is-open');
            closeUserMenu();

            if (shouldOpen) {
                userMenu.classList.add('is-open');
            }

            syncUserMenuState();
        });

        document.addEventListener('click', function(e) {
            if (!userMenu.contains(e.target)) {
                closeUserMenu();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeUserMenu();
            }
        });

        window.addEventListener('resize', function() {
            if (!mobileUserMenuQuery.matches) {
                closeUserMenu();
            }
        });

        userDropdown.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', closeUserMenu);
        });

        syncUserMenuState();
    }

    if (!searchInput) return;

    // Create suggestions dropdown
    const suggestionsDiv = document.createElement('div');
    suggestionsDiv.className = 'search-suggestions';
    suggestionsDiv.style.cssText = `
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 1px solid #ddd;
        border-top: none;
        border-radius: 0 0 8px 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        z-index: 1000;
        max-height: 300px;
        overflow-y: auto;
        display: none;
    `;
    searchForm.style.position = 'relative';
    searchForm.appendChild(suggestionsDiv);

    let currentTimeout;
    let selectedIndex = -1;

    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!searchForm.contains(e.target)) {
            suggestionsDiv.style.display = 'none';
            selectedIndex = -1;
        }
    });

    // Handle input
    searchInput.addEventListener('input', function() {
        const query = this.value.trim();

        clearTimeout(currentTimeout);
        selectedIndex = -1;

        if (query.length < 1) {
            suggestionsDiv.style.display = 'none';
            return;
        }

        currentTimeout = setTimeout(() => {
            fetchSuggestions(query);
        }, 50);
    });

    // Handle keyboard navigation
    searchInput.addEventListener('keydown', function(e) {
        const items = suggestionsDiv.querySelectorAll('.suggestion-item');

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            selectedIndex = Math.min(selectedIndex + 1, items.length - 1);
            updateSelection(items);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            selectedIndex = Math.max(selectedIndex - 1, -1);
            updateSelection(items);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (selectedIndex >= 0 && items[selectedIndex]) {
                items[selectedIndex].click();
            } else {
                searchForm.submit();
            }
        } else if (e.key === 'Escape') {
            suggestionsDiv.style.display = 'none';
            selectedIndex = -1;
        }
    });
    function updateCartCount(count){
    document.getElementById("cartCount").innerText = count;
}

    function updateSelection(items) {
        items.forEach((item, index) => {
            item.classList.toggle('selected', index === selectedIndex);
        });
    }

    function fetchSuggestions(query) {
        fetch(`search_suggestions.php?q=${encodeURIComponent(query)}`)
            .then(response => response.json())
            .then(data => {
                suggestionsDiv.innerHTML = '';

                if (data.length === 0) {
                    suggestionsDiv.style.display = 'none';
                    return;
                }

                data.forEach((item, index) => {
                    const div = document.createElement('div');
                    div.className = 'suggestion-item';
                    div.style.cssText = `
                        padding: 12px 15px;
                        cursor: pointer;
                        border-bottom: 1px solid #f0f0f0;
                        display: flex;
                        align-items: center;
                        gap: 10px;
                    `;

                    div.innerHTML = `
                        <div style="flex: 1;">
                            <div style="font-weight: 600; color: #333; margin-bottom: 2px;">${escapeHtml(item.name)}</div>
                            ${item.tamil ? `<div style="font-size: 12px; color: #666;">${escapeHtml(item.tamil)}</div>` : ''}
                        </div>
                        <div style="font-size: 12px; color: #999;">→</div>
                    `;

                    div.addEventListener('click', function() {
                        window.location.href = item.url;
                    });

                    div.addEventListener('mouseenter', function() {
                        selectedIndex = index;
                        updateSelection(suggestionsDiv.querySelectorAll('.suggestion-item'));
                    });

                    suggestionsDiv.appendChild(div);
                });

                suggestionsDiv.style.display = 'block';
            })
            .catch(error => {
                console.error('Error fetching suggestions:', error);
                suggestionsDiv.style.display = 'none';
            });
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
});
document.querySelectorAll('.category-item.has-dropdown').forEach(item => {

    item.addEventListener('click', function(e){

        // ✅ If subcategory clicked → allow navigation
        if (e.target.closest('.sub-category-box a')) {
            return;
        }

        // ✅ If main category clicked → allow navigation to products page
        if (e.target.closest('.category-main')) {
            item.classList.remove('active');
            return;
        }

        // ✅ Optional fallback: clicking empty item area can still toggle dropdown
        if (item.querySelector('.sub-category-box')) {
            document.querySelectorAll('.category-item').forEach(i=>{
                if(i !== item){
                    i.classList.remove('active');
                }
            });

            item.classList.toggle('active');
        }

    });

});
</script>
