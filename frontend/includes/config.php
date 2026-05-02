<?php
// config.php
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

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/cart_persistence.php';
require_once __DIR__ . '/order_inventory_sync.php';
require_once __DIR__ . '/../../includes/delivery_workflow.php';
require_once __DIR__ . '/../../functions.php';
require_once __DIR__ . '/remember_me.php';
require_once __DIR__ . '/payment_config.php';
require_once __DIR__ . '/location_boundary.php';

if (empty($_SESSION['user_id']) && !empty($_COOKIE['mahinzo_remember_me'])) {
    mhnz_restore_user_from_remember_cookie($pdo);
}

$mhnzClearFrontendLocationState = static function (): void {
    unset($_SESSION['user_location'], $_SESSION['user_location_id'], $_SESSION['user_address'], $_SESSION['user_coordinates']);
    setcookie('mahinzo_location_selected', '', time() - 3600, '/');
    setcookie('mahinzo_user_location', '', time() - 3600, '/');
    setcookie('mahinzo_user_location_id', '', time() - 3600, '/');
    setcookie('mahinzo_user_address', '', time() - 3600, '/');
    setcookie('mahinzo_user_lat', '', time() - 3600, '/');
    setcookie('mahinzo_user_lng', '', time() - 3600, '/');
};

if (!empty($_SESSION['user_location']) && empty($_SESSION['user_coordinates'])) {
    $mhnzClearFrontendLocationState();
}

if (empty($_SESSION['user_location']) && !empty($_COOKIE['mahinzo_user_location'])) {
    $savedLocation = trim((string) $_COOKIE['mahinzo_user_location']);
    $savedLat = isset($_COOKIE['mahinzo_user_lat']) && $_COOKIE['mahinzo_user_lat'] !== ''
        ? (float) $_COOKIE['mahinzo_user_lat']
        : null;
    $savedLng = isset($_COOKIE['mahinzo_user_lng']) && $_COOKIE['mahinzo_user_lng'] !== ''
        ? (float) $_COOKIE['mahinzo_user_lng']
        : null;

    if ($savedLocation !== '') {
        try {
            if (!mhnz_validate_coordinate_range($savedLat, $savedLng)) {
                $mhnzClearFrontendLocationState();
            } else {
                $savedLocationMatch = mhnz_match_service_location_by_coordinates($pdo, (float) $savedLat, (float) $savedLng);

                if (!empty($savedLocationMatch['available'])) {
                    $_SESSION['user_location'] = (string) ($savedLocationMatch['location_name'] ?? $savedLocation);
                    $_SESSION['user_location_id'] = (int) ($savedLocationMatch['location_id'] ?? 0);
                    $_SESSION['user_coordinates'] = [
                        'lat' => round((float) $savedLat, 8),
                        'lng' => round((float) $savedLng, 8),
                    ];

                    if (!empty($_COOKIE['mahinzo_user_address'])) {
                        $_SESSION['user_address'] = trim((string) $_COOKIE['mahinzo_user_address']);
                    }
                } else {
                    $mhnzClearFrontendLocationState();
                }
            }
        } catch (Throwable $e) {
            $mhnzClearFrontendLocationState();
        }
    }
}

mhnz_bootstrap_logged_in_cart($pdo);

function mhnz_frontend_assets_base_path(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $isLocal = strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;

    if ($isLocal) {
        return BASE_PATH . 'frontend/assets/';
    }

    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $frontendRoot = realpath(__DIR__ . '/../');

    if ($documentRoot !== false && $frontendRoot !== false) {
        $normalizedDocumentRoot = str_replace('\\', '/', rtrim($documentRoot, '\\/'));
        $normalizedFrontendRoot = str_replace('\\', '/', rtrim($frontendRoot, '\\/'));

        if ($normalizedDocumentRoot === $normalizedFrontendRoot) {
            return '/assets/';
        }
    }

    return '/frontend/assets/';
}

function asset_version($path) {
    $relativePath = ltrim((string) $path, '/');
    $assetUrl = asset($relativePath);
    $assetFile = realpath(__DIR__ . '/../assets/' . $relativePath);

    if ($assetFile === false || !is_file($assetFile)) {
        return $assetUrl;
    }

    $separator = strpos($assetUrl, '?') === false ? '?' : '&';

    return $assetUrl . $separator . 'v=' . filemtime($assetFile);
}

/* ✅ FRONTEND ASSET HELPER — FIXED */
function asset($path) {
    return mhnz_frontend_assets_base_path() . ltrim($path, '/');
}

/* ✅ BASE URL HELPER */
function base_url($path = '') {
    // Auto-detect if running on localhost or production
    $base = (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false)
        ? BASE_PATH . 'frontend/'
        : '/';
    return $base . ltrim($path, '/');
}

if (!function_exists('mhnz_resolve_order_item_images')) {
    function mhnz_resolve_order_item_images(PDO $pdo, array $items): array
    {
        $imageMap = [];
        $masterImageMap = [];
        $idsByTable = [];
        $fallbackIds = [];
        $masterIds = [];
        $productNames = [];

        foreach ($items as $item) {
            $productMasterId = (int) ($item['product_master_id'] ?? 0);
            if ($productMasterId > 0) {
                $masterIds[$productMasterId] = $productMasterId;
            }

            $productName = trim((string) ($item['product_name'] ?? ''));
            if ($productName !== '') {
                $productNames[$productName] = $productName;
            }

            $variantId = (int) ($item['variant_id'] ?? 0);
            if ($variantId <= 0) {
                continue;
            }

            $tableName = trim((string) ($item['table_name'] ?? ''));
            if ($tableName !== ''
                && preg_match('/_variants$/', $tableName)
                && function_exists('mhnz_inventory_table_name_is_valid')
                && mhnz_inventory_table_name_is_valid($tableName)
            ) {
                $idsByTable[$tableName][$variantId] = $variantId;
            } else {
                $fallbackIds[$variantId] = $variantId;
            }
        }

        if (!empty($productNames)) {
            try {
                $names = array_values($productNames);
                $placeholders = implode(',', array_fill(0, count($names), '?'));
                $stmt = $pdo->prepare("
                    SELECT display_name, image_path
                    FROM product_master
                    WHERE display_name IN ($placeholders)
                ");
                $stmt->execute($names);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $name = trim((string) ($row['display_name'] ?? ''));
                    if ($name !== '') {
                        $imageMap['name:' . strtolower($name)] = (string) ($row['image_path'] ?? '');
                    }
                }
            } catch (Throwable $e) {
                // Keep unresolved name-only prebooking items on the default image.
            }
        }

        if (!empty($masterIds)) {
            try {
                $ids = array_values(array_map('intval', $masterIds));
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("
                    SELECT id, image_path
                    FROM product_master
                    WHERE id IN ($placeholders)
                ");
                $stmt->execute($ids);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $masterImageMap[(int) $row['id']] = (string) ($row['image_path'] ?? '');
                }
            } catch (Throwable $e) {
                // Keep unresolved product-master-only items on the default image.
            }
        }

        $resolveFromTable = static function (PDO $pdo, string $tableName, array $variantIds): array {
            $resolved = [];

            if (empty($variantIds)
                || !function_exists('mhnz_inventory_table_name_is_valid')
                || !mhnz_inventory_table_name_is_valid($tableName)
            ) {
                return $resolved;
            }

            try {
                $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
                $hasProductId = in_array('product_id', $columns, true);
                $hasProductMasterId = in_array('product_master_id', $columns, true);

                if (!$hasProductId && !$hasProductMasterId) {
                    return $resolved;
                }

                $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
                $productsTableExists = false;
                $productsColumns = [];

                if (is_string($productsTableName)
                    && $productsTableName !== $tableName
                    && mhnz_inventory_table_name_is_valid($productsTableName)
                ) {
                    try {
                        $productsCheck = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($productsTableName));
                        if ($productsCheck && $productsCheck->rowCount() > 0) {
                            $productsTableExists = true;
                            $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                        }
                    } catch (Throwable $e) {
                        $productsTableExists = false;
                    }
                }

                $pmJoinKey = 'NULL';
                if ($productsTableExists && $hasProductId && in_array('product_master_id', $productsColumns, true)) {
                    $pmJoinKey = 'p.product_master_id';
                } elseif ($hasProductMasterId) {
                    $pmJoinKey = 'v.product_master_id';
                }

                if ($pmJoinKey === 'NULL') {
                    return $resolved;
                }

                $ids = array_values(array_map('intval', $variantIds));
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $query = "
                    SELECT
                        v.id AS variant_id,
                        pm.image_path
                    FROM `$tableName` v
                    " . ($productsTableExists && $hasProductId ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                    LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
                    WHERE v.id IN ($placeholders)
                ";

                $stmt = $pdo->prepare($query);
                $stmt->execute($ids);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $resolved[(int) $row['variant_id']] = (string) ($row['image_path'] ?? '');
                }
            } catch (Throwable $e) {
                return [];
            }

            return $resolved;
        };

        foreach ($idsByTable as $tableName => $variantIds) {
            foreach ($resolveFromTable($pdo, $tableName, $variantIds) as $variantId => $imagePath) {
                $imageMap[$tableName . ':' . $variantId] = $imagePath;
            }
        }

        if (!empty($fallbackIds)) {
            try {
                $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
                $variantTables = array_map(static fn($row) => $row[0], $tablesResult);
                $fallbackImageMap = [];

                foreach ($variantTables as $tableName) {
                    $resolvedIds = array_map('intval', array_keys($fallbackImageMap));
                    $remainingIds = array_values(array_diff(array_values($fallbackIds), $resolvedIds));

                    if (empty($remainingIds)) {
                        break;
                    }

                    foreach ($resolveFromTable($pdo, $tableName, $remainingIds) as $variantId => $imagePath) {
                        $fallbackImageMap[(string) $variantId] = $imagePath;
                    }
                }

                $imageMap += $fallbackImageMap;
            } catch (Throwable $e) {
                // Keep unresolved items on the default placeholder image.
            }
        }

        foreach ($items as &$item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            $productMasterId = (int) ($item['product_master_id'] ?? 0);
            $productName = trim((string) ($item['product_name'] ?? ''));
            $tableName = trim((string) ($item['table_name'] ?? ''));
            $imagePath = $tableName !== ''
                ? ($imageMap[$tableName . ':' . $variantId] ?? '')
                : '';
            $imagePath = $imagePath !== '' ? $imagePath : ($imageMap[(string) $variantId] ?? '');
            $imagePath = $imagePath !== '' ? $imagePath : ($masterImageMap[$productMasterId] ?? '');
            $imagePath = $imagePath !== '' ? $imagePath : ($imageMap['name:' . strtolower($productName)] ?? '');

            $item['product_image_url'] = $imagePath !== ''
                ? image_url($imagePath)
                : asset('images/no-image.png');
        }
        unset($item);

        return $items;
    }
}

/**
 * Check if product is prebooking only
 * Uses is_prebooking column from product_master table
 * 
 * @param array|string $product Product array or product data
 * @return bool True if prebooking only, false otherwise
 */
function mhnz_is_prebooking_only_product($product): bool
{
    // Only check database column - no keyword detection
    if (is_array($product)) {
        // Check is_prebooking field from product_master
        $isPrebook = $product['is_prebooking'] ?? '';
        return strtolower(trim($isPrebook)) === 'yes';
    }
    
    return false;
}

function mhnz_render_prebooking_badge($product, string $variant = 'card'): string
{
    if (!mhnz_is_prebooking_only_product($product)) {
        return '';
    }

    $variantClass = $variant === 'hero'
        ? ' prebooking-only-ribbon--hero'
        : ' prebooking-only-ribbon--card';

    return '
        <div class="prebooking-only-ribbon' . $variantClass . '" aria-label="Prebooking only">
            <span class="prebooking-only-ribbon__plate">
                <span class="prebooking-only-ribbon__title">PREBOOKING</span>
                <span class="prebooking-only-ribbon__tag">ONLY</span>
            </span>
        </div>
    ';
}

/**
 * Render appropriate action button (Add to Cart OR Pre-Book Now)
 * For prebooking products, shows Pre-Book button that opens modal
 * For regular products, returns empty string (normal Add to Cart button will be used)
 */
function mhnz_render_product_action_button($product): string
{
    if (!mhnz_is_prebooking_only_product($product)) {
        return ''; // Regular product - use normal Add to Cart button
    }
    
    // Prebooking product - show Pre-Book button
    $productData = htmlspecialchars(json_encode([
        'id' => $product['product_master_id'] ?? 0,
        'name' => $product['product_name'] ?? $product['name'] ?? '',
        'tamil_name' => $product['tamil_name'] ?? '',
        'price' => $product['selling_price'] ?? 0,
        'image' => image_url($product['image_path'] ?? ''),
        'shop_id' => $product['shop_id'] ?? null,
        'shop_name' => $product['shop_name'] ?? null,
        'variants' => []
    ]), ENT_QUOTES, 'UTF-8');
    
    return '
        <button 
            class="prebooking-action-btn" 
            onclick="event.preventDefault(); event.stopPropagation(); openPrebookingModal(' . $productData . ');"
            type="button"
        >
            <i class="fa fa-calendar-check"></i>
            Pre-Book Now
        </button>
    ';
}

// Note: image_url() is defined in functions.php (global helper)

// Note: generate_order_number() is now in db.php (global helper)
