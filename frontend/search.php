<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/search_helpers.php';

$searchQuery = trim($_GET['q'] ?? '');

if ($searchQuery === '') {
    header('Location: products.php');
    exit;
}

try {
    $results = search_find_products($pdo, $searchQuery, [
        'active_only' => true,
        'limit' => 100,
    ]);

    if (empty($results)) {
        header('Location: products.php?q=' . urlencode($searchQuery));
        exit;
    }

    require_once __DIR__ . '/includes/header.php';
} catch (Throwable $e) {
    header('Location: products.php?q=' . urlencode($searchQuery));
    exit;
}
?>

<style>
.search-results-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 30px 30px 60px;
    min-height: 100vh;
}

.search-header {
    margin-bottom: 30px;
}

.search-header h1 {
    font-size: 28px;
    color: #670a6e;
    font-weight: 700;
    margin-bottom: 8px;
}

.search-header p {
    color: #666;
    font-size: 15px;
}

.search-results-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 24px;
}

.search-result-card {
    background: white;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.3s;
    cursor: pointer;
    text-decoration: none;
    display: block;
}

.search-result-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 24px rgba(103, 10, 110, 0.15);
}

.search-result-image {
    width: 100%;
    height: 180px;
    object-fit: contain;
    margin-bottom: 15px;
    border-radius: 12px;
    background: #f8f9fa;
}

.search-result-name {
    font-size: 17px;
    font-weight: 600;
    color: #1a1a1a;
    margin-bottom: 5px;
}

.search-result-tamil {
    font-size: 14px;
    color: #666;
    margin-bottom: 12px;
}

.search-result-btn {
    width: 100%;
    padding: 12px;
    background: linear-gradient(135deg, #670a6e, #971df7);
    color: white;
    border: none;
    border-radius: 10px;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.3s;
}

.search-result-btn:hover {
    transform: scale(1.02);
    box-shadow: 0 4px 12px rgba(103, 10, 110, 0.3);
}

@media (max-width: 768px) {
    .search-results-container {
        padding: 100px 20px 40px;
    }

    .search-results-grid {
        grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
        gap: 16px;
    }

    .search-header h1 {
        font-size: 22px;
    }
}

@media (max-width: 500px) {
    .search-results-container {
        padding: 8px 8px 30px;
    }

    .search-results-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
        margin-top:-15px;
    }

    .search-result-card {
        padding: 10px;
        border-radius: 10px;
    }

    .search-result-image {
        height: 80px;
        margin-bottom: 8px;
    }

    .search-result-name {
        font-size: 13px;
        margin-bottom: 2px;
    }

    .search-result-tamil {
        font-size: 11px;
        margin-bottom: 6px;
    }

    .search-result-btn {
        padding: 5px;
        font-size: 10px;
        border-radius: 5px;
    }
}
@media (min-width: 500px) and (max-width: 900px) {

    .search-results-grid {
        grid-template-columns: repeat(3, 1fr); /* ✅ fixed 3 cards */
        gap: 18px;
    }

    .search-result-card {
        padding: 14px;
    }

    .search-result-image {
        height: 120px;
    }

    .search-result-name {
        font-size: 15px;
    }

    .search-result-btn {
        padding: 4px;
        font-size: 11px;
    }
    .search-result-tamil {
        font-size: 12px;
        margin-bottom: 6px;
    }
}
@media (max-width: 768px) {
    .search-results-container {
        padding: 10px 20px 40px;
    }
}
</style>

<?php
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumbItems = [
    ['label' => 'Search', 'url' => 'products.php'],
    ['label' => 'Results for "' . htmlspecialchars($searchQuery) . '"'],
];
echo renderBreadcrumb($breadcrumbItems);
?>

<div class="search-results-container">
    <div class="search-header">
         <div>
    <a href="javascript:history.back()" class="back-btn">
        ← Back
    </a>
</div>
        
       
    </div>

    <div class="search-results-grid">
        <?php foreach ($results as $product):
            $imageUrl = !empty($product['image_path'])
                ? image_url($product['image_path'])
                : asset('images/no-image.png');
        ?>
            <a href="product_shops.php?pmid=<?= $product['id'] ?>" class="search-result-card">
                <img src="<?= $imageUrl ?>"
                     alt="<?= htmlspecialchars($product['display_name']) ?>"
                     class="search-result-image">
                <div class="search-result-name">
                    <?= htmlspecialchars($product['display_name']) ?>
                </div>
                <?php if (!empty($product['tamil_name'])): ?>
                    <div class="search-result-tamil">
                        <?= htmlspecialchars($product['tamil_name']) ?>
                    </div>
                <?php endif; ?>
                <button class="search-result-btn">
                    View Available Shops
                </button>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
    .back-btn {
       
        max-width:fit-content; 
        margin-left:15px;
        margin-right:15px;
        margin-top:25px;
    display: inline-block;
    padding: 10px 18px;
    background: #e6d4f4;
    color: #670a6e;
    text-decoration: none;
    font-weight: 600;

    border-radius: 8px;
    border: 1px solid #ddd;
    transition: 0.3s;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
}
@media (max-width:600px){
    .back-btn {
    max-width: fit-content;
    margin-left: -3px;
    margin-right: 15px;
    margin-top: -9px;
        padding: 5px 8px;
    }
    .search-result-image {
    width: 100%;
    height: 90px;
        
    }
    .search-results-container {
        padding: 7px 2px 37px;
    }
}
</style>