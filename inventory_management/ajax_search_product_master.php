<?php
require_once __DIR__ . '/../db.php';

$q = trim($_GET['q'] ?? '');
$shop_id = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;

if ($q === '' || strlen($q) < 1) {
    exit;
}

// ✅ Always search Product Master names (single source of truth)
// Shop customization will be applied when product is selected & displayed
$stmt = $pdo->prepare("
    SELECT id, display_name
    FROM product_master
    WHERE display_name COLLATE utf8mb4_unicode_ci LIKE ?
    ORDER BY display_name ASC
    LIMIT 10
");
$stmt->execute([$q . '%']);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    echo '<div class="ps-item"
              data-id="'.$r['id'].'"
              data-name="'.htmlspecialchars($r['display_name']).'"
              style="
                padding:10px;
                cursor:pointer;
                border-bottom:1px solid #eee;
              ">
            '.htmlspecialchars($r['display_name']).'
          </div>';
}
