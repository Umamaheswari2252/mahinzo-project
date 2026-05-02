<?php
// functions.php
// Re-usable helper functions for Mahinzo inventory system.
// Assumes a PDO connection exists in $pdo (from db.php).

// Load config if not already loaded
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/config.php';
}

/**
 * Clean / sanitize string for safe output or storage.
 */
function clean($str) {
    return trim(htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * Build a browser-safe URL for stored image paths.
 * Uses BASE_PATH from config.php
 */
function image_url($path) {
    $path = trim((string)$path);
    if ($path === '') return '';

    $path = str_replace('\\', '/', $path);

    if (preg_match('~^https?://~i', $path) || strpos($path, '/') === 0) {
        return $path;
    }

    $relative = ltrim($path, '/');

    // Handle mahinzo/location/... format
    if (stripos($relative, 'mahinzo/location/') === 0) {
        return is_localhost() ? '/' . $relative : '/' . str_replace('mahinzo/', '', $relative);
    }

    // Handle uploads/master/ and uploads/products/
    if (stripos($relative, 'uploads/master/') === 0 || stripos($relative, 'uploads/products/') === 0) {
        $locationBase = BASE_PATH . 'location/';
        return $locationBase . $relative;
    }
    
    // Check if file exists in root
    $rootPath = __DIR__ . '/' . $relative;
    if (file_exists($rootPath)) {
        return BASE_PATH . $relative;
    }

    // Check if file exists in location folder
    $locationPath = __DIR__ . '/location/' . $relative;
    if (file_exists($locationPath)) {
        $locationBase = BASE_PATH . 'location/';
        return $locationBase . $relative;
    }

    return BASE_PATH . $relative;
}

/**
 * Generate a compact category code (prefix) from a category name.
 * Example: "Vegetables" -> "VEG"
 * Uses up to 3 letters taken from the name (keeps readability & uniqueness).
 */
function generateCategoryPrefix($name, $length = 3) {
    $name = trim($name);
    if ($name === '') return 'CAT';

    // remove anything not a-z
    $safe = preg_replace('/[^A-Za-z]/', '', $name);

    if ($safe === '') return 'CAT';

    $safe = strtoupper($safe);

    // if shorter than 3, pad with X
    if (strlen($safe) < $length) {
        return str_pad($safe, $length, 'X');
    }

    return substr($safe, 0, $length);
}


/**
 * Ensure barcode is unique in variants table.
 * If not unique, append a short suffix until unique.
 * Returns unique barcode string.
 */
function ensureUniqueBarcode(PDO $pdo, $barcode, $table = 'variants') {
    $barcode = trim($barcode);
    if ($barcode === '') {
        $barcode = 'BC-' . strtoupper(substr(sha1(microtime(true)), 0, 8));
    }
    $stmt = $pdo->prepare('SELECT id FROM `'.$table.'` WHERE barcode = :barcode LIMIT 1');
    $attempt = 0;
    $base = $barcode;
    while (true) {
        $stmt->execute([':barcode' => $barcode]);
        $exists = $stmt->fetch();
        if (!$exists) {
            return $barcode;
        }
        // collision -> create a new barcode by appending attempt token
        $attempt++;
        $barcode = $base . '-' . strtoupper(substr(sha1($attempt . microtime(true)), 0, 4));
        // tiny safety: avoid infinite loop
        if ($attempt > 10) {
            // fallback to completely random
            return $base . '-' . strtoupper(substr(sha1(microtime(true)), 0, 8));
        }
    }
}

/**
 * Get category by name (case-insensitive).
 */
function getCategoryByName(PDO $pdo, $name) {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $stmt->execute([':name' => $name]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Create category if not exists and return category row.
 * This keeps backward compatibility with existing DB (no prefix column required).
 * Returns an associative array with id, name, code, base_barcode, created_at.
 */
function findOrCreateCategory(PDO $pdo, $name) {
    $name = trim($name);
    if ($name === '') return false;

    // Check if exists already
    $existing = getCategoryByName($pdo, $name);
    if ($existing) return $existing;

    // Create prefix (FRU, VEG, GRO)
    $prefix = generateCategoryPrefix($name, 3);

    // Create correct base barcode (FRU000)
    $base_barcode = $prefix . "000";

    // Insert new category
    $stmt = $pdo->prepare("
        INSERT INTO categories (name, code, base_barcode)
        VALUES (:name, :code, :base_barcode)
    ");

    $stmt->execute([
        ':name' => $name,
        ':code' => $prefix,
        ':base_barcode' => $base_barcode
    ]);

    return [
        'id' => $pdo->lastInsertId(),
        'name' => $name,
        'code' => $prefix,
        'base_barcode' => $base_barcode,
        'created_at' => date('Y-m-d H:i:s')
    ];
}


/**
 * Generate a new short barcode using auto prefix (from category name) + 3-digit serial.
 *
 * Example: VEG001, GRC002, BEA123
 *
 * Params:
 *   - $pdo: PDO connection
 *   - $category_name: category display name (used to derive prefix)
 *   - $digits: number of digits for serial (default 3)
 *
 * Returns: string barcode (not yet guaranteed unique, but ensureUniqueBarcode will be applied)
 */
function generateShortBarcode(PDO $pdo, $category_name, $digits = 3) {

    // Prefix from category name
    $prefix = generateCategoryPrefix($category_name, 3);

    // Select only numeric barcodes matching prefix
    $stmt = $pdo->prepare("
        SELECT barcode FROM variants 
        WHERE barcode REGEXP :regex
    ");
    $stmt->execute([
        ':regex' => '^' . $prefix . '[0-9]{' . $digits . '}$'
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $max = 0;
    foreach ($rows as $barcode) {
        $num = intval(substr($barcode, strlen($prefix))); // extract number
        if ($num > $max) {
            $max = $num;
        }
    }

    // Next number
    $next = $max + 1;

    // Format with leading zeros
    $serial = str_pad($next, $digits, "0", STR_PAD_LEFT);

    return $prefix . $serial;
}


/**
 * Create product row and return product id.
 * If product with same name in same category exists, returns that id (so duplicates avoided).
 */
function findOrCreateProduct(PDO $pdo, $category_id, $product_name, $brand = null) {
    // try to find product with same name & category
    $stmt = $pdo->prepare('SELECT * FROM products WHERE category_id = :cid AND LOWER(name) = LOWER(:name) LIMIT 1');
    $stmt->execute([':cid' => $category_id, ':name' => $product_name]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($product) return $product['id'];

    $stmt = $pdo->prepare('INSERT INTO products (category_id, name, brand, has_existing_barcode, created_at) VALUES (:cid, :name, :brand, 0, NOW())');
    $stmt->execute([':cid' => $category_id, ':name' => $product_name, ':brand' => $brand]);
    return $pdo->lastInsertId();
}

/**
 * Insert a variant row. Returns inserted variant id.
 * $data is associative array with keys:
 *   variant_name, purchase_price, selling_price, quantity, mfd, exp, barcode, batch_no, auto_generated
 */
function insertVariant(PDO $pdo, $product_id, $data) {
    $sql = 'INSERT INTO variants 
        (product_id, variant_name, purchase_price, selling_price, quantity, mfd, exp, barcode, batch_no, auto_generated, created_at)
        VALUES (:pid, :v, :pp, :sp, :q, :m, :e, :b, :batch, :auto, NOW())';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':pid' => $product_id,
        ':v' => $data['variant_name'],
        ':pp' => $data['purchase_price'] ?? 0,
        ':sp' => $data['selling_price'] ?? 0,
        ':q' => $data['quantity'] ?? 0,
        ':m' => $data['mfd'] ?? null,
        ':e' => $data['exp'] ?? null,
        ':b' => $data['barcode'],
        ':batch' => $data['batch_no'],
        ':auto' => $data['auto_generated'] ? 1 : 0
    ]);
    return $pdo->lastInsertId();
}

/**
 * Format currency (INR) helper â€” returns string like â‚¹ 1,234.00
 */
function formatCurrency($amount, $symbol = 'â‚¹') {
    return $symbol . ' ' . number_format((float)$amount, 2, '.', ',');
}

/**
 * Build an array of category suggestions (id, name, base_barcode) for JS.
 * Limit optional.
 */
/**
 * Returns both GLOBAL categories + SHOP-SPECIFIC categories.
 * If $shopId is provided, returns:
 *   - global categories (shop_id IS NULL)
 *   - categories created for that particular shop
 */
function getCategoryList(PDO $pdo, $limit = 200, $shopId = null) 
{
    $sql = "
        SELECT id, shop_id, name, code, base_barcode, sort_order
        FROM categories
        WHERE 1
    ";

    $params = [];

    // If shop selected â†’ load global + shop-specific categories
    if (!empty($shopId)) {
        $sql .= " AND (shop_id IS NULL OR shop_id = :sid)";
        $params[':sid'] = $shopId;
    }

    $sql .= " ORDER BY 
                CASE WHEN shop_id IS NULL THEN 0 ELSE 1 END,
                sort_order ASC,
                name ASC
              LIMIT :lim";

    $stmt = $pdo->prepare($sql);

    if (!empty($shopId)) {
        $stmt->bindValue(':sid', (int)$shopId, PDO::PARAM_INT);
    }

    $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/**
 * Simple slugify used where needed (not for DB unique constraints)
 */
function slugify($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}

/**
 * Safe retrieval helper for POST arrays (avoid notices)
 */
function post_array($key) {
    return isset($_POST[$key]) ? $_POST[$key] : [];
}

/**
 * Example helper: returns product + variants for inventory listing (limit optional)
 */
function getInventory(PDO $pdo, $limit = 500) {
    $sql = "SELECT v.*, p.name as product_name, p.brand, c.name as category_name
            FROM variants v
            JOIN products p ON p.id = v.product_id
            JOIN categories c ON c.id = p.category_id
            ORDER BY v.created_at DESC
            LIMIT :lim";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Generate a compact category code from a category name (legacy used previously).
 * Kept for backward compatibility with older code paths.
 */
function generateCategoryCode($name) {
    $letters = preg_replace('/[^A-Za-z]/', '', $name);
    $letters = strtoupper(substr($letters, 0, 3));
    if ($letters === '') $letters = 'CAT';
    $ts = date('ymdHis');
    return $letters . $ts;
}

/**
 * OLD base barcode generator (kept for compatibility, not used for short barcodes).
 */
function generateBaseBarcode($code) {
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
    return $safe . '-' . mt_rand(1000, 9999);
}

/**
 * Generate a unique batch number.
 */
function generateBatchNo() {
    return 'BATCH-' . strtoupper(uniqid());
}

/**
 * Universal Audit Logger (Professional ERP Style)
 *
 * Usage:
 * log_action($pdo, "product", "add", $product_id, ["name" => "soap"]);
 * log_action($pdo, "variant", "update_stock", $variant_id, ["before" => 10, "after" => 15]);
 */
function log_action(PDO $pdo, $entity, $action, $record_id = null, $details = []) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_log (entity, action, record_id, user, details)
            VALUES (:entity, :action, :record_id, :user, :details)
        ");

        $user = $_SESSION["username"] ?? "system";

        $stmt->execute([
            ':entity'    => $entity,
            ':action'    => $action,
            ':record_id' => $record_id,
            ':user'      => $user,
            ':details'   => json_encode($details, JSON_UNESCAPED_UNICODE)
        ]);
    } catch (Exception $e) {
        // Avoid breaking the app â€” silently fail
    }
}
/**
 * Ensure default_shop_categories has the status column needed for
 * Active/Inactive control.
 */
function ensureDefaultShopCategoriesStatusColumn(PDO $pdo): bool
{
    static $statusReady = null;

    if ($statusReady !== null) {
        return $statusReady;
    }

    try {
        $hasStatus = $pdo->query("SHOW COLUMNS FROM default_shop_categories LIKE 'status'")
            ->fetch(PDO::FETCH_ASSOC);

        if (!$hasStatus) {
            $pdo->exec("
                ALTER TABLE default_shop_categories
                ADD COLUMN status ENUM('active','inactive') NOT NULL DEFAULT 'active'
                AFTER sort_order
            ");
        }

        $pdo->exec("
            UPDATE default_shop_categories
            SET status = 'active'
            WHERE status IS NULL OR TRIM(status) = ''
        ");

        $hasIndex = $pdo->query("SHOW INDEX FROM default_shop_categories WHERE Key_name = 'idx_default_shop_categories_status'")
            ->fetch(PDO::FETCH_ASSOC);

        if (!$hasIndex) {
            $pdo->exec("
                ALTER TABLE default_shop_categories
                ADD INDEX idx_default_shop_categories_status (status)
            ");
        }

        $statusReady = true;
    } catch (Throwable $e) {
        $statusReady = false;
    }

    return $statusReady;
}

/**
 * Safe SQL condition for filtering active default subcategories.
 * Falls back to 1=1 if the status column is not available yet.
 */
function defaultShopCategoryStatusCondition(PDO $pdo, string $alias = ''): string
{
    if (!ensureDefaultShopCategoriesStatusColumn($pdo)) {
        return '1=1';
    }

    $prefix = $alias !== '' ? rtrim($alias, '.') . '.' : '';
    return $prefix . "status = 'active'";
}

/**
 * Auto-create default categories for hotel, snacks, bakery, meat shops
 * when a new shop is added.
 *
 * Called from shop_save.php AFTER inserting shop.
 */
function createDefaultCategoriesForShop(PDO $pdo, int $shopId, int $shopCategoryId)
{
    // Get shop type name
    $stmt = $pdo->prepare("SELECT LOWER(category_name) FROM shop_categories WHERE id = :id");
    $stmt->execute([':id' => $shopCategoryId]);
    $type = trim($stmt->fetchColumn() ?? '');

    if ($type === '') return;

    // Load defaults from DB
    $statusCondition = defaultShopCategoryStatusCondition($pdo);
    $stmt = $pdo->prepare("
        SELECT category_name, code_prefix, sort_order
        FROM default_shop_categories
        WHERE shop_type = :stype
          AND $statusCondition
        ORDER BY sort_order ASC
    ");
    $stmt->execute([':stype' => $type]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$items) return; // no defaults found

    // Insert into categories table
    foreach ($items as $row) {
    $name   = $row['category_name'];
    $prefix = $row['code_prefix'];

    $code  = $prefix . $shopId;
    $base  = $code . "-000";
    $sort  = $row['sort_order'];

    // Check if category already exists for THIS shop
    $chk = $pdo->prepare("
        SELECT id FROM categories
        WHERE shop_id = :sid AND name = :name
        LIMIT 1
    ");
    $chk->execute([
        ':sid'  => $shopId,
        ':name' => $name
    ]);

    // If category does NOT exist, insert it
    if (!$chk->fetch()) {
        $insert = $pdo->prepare("
            INSERT INTO categories (shop_id, parent_id, name, code, base_barcode, sort_order)
            VALUES (:sid, NULL, :name, :code, :base, :sort)
        ");
        $insert->execute([
            ':sid'  => $shopId,
            ':name' => $name,
            ':code' => $code,
            ':base' => $base,
            ':sort' => $sort
        ]);
    }
}
}