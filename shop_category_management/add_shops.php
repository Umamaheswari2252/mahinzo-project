<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
// Start output buffering to prevent accidental output before headers
ob_start();
?>
<script>
let deleteShopId = null;
function openDeleteModal(shopId) {
    deleteShopId = shopId;
    document.getElementById('deleteDirectId').value = shopId;
    document.getElementById('deleteBackupId').value = shopId;
    document.getElementById('deleteModal').style.display = 'flex';
}
function closeDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
    deleteShopId = null;
}
</script>
<?php
$fssai_number = $_POST['fssai_number'] ?? null;
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../location/header.php';


$success = $error = "";

function normalizeDigits(?string $value): string
{
    return (string) preg_replace('/\D+/', '', trim((string) $value));
}

function normalizePhoneNumber(?string $value): string
{
    return normalizeDigits($value);
}

function normalizeOptionalText(?string $value): ?string
{
    $text = trim((string) $value);
    return $text === '' ? null : $text;
}

function normalizeUppercaseText(?string $value): ?string
{
    $text = strtoupper(trim((string) $value));
    return $text === '' ? null : $text;
}

function hasTextLengthBetween(?string $value, int $min, int $max, bool $allowEmpty = false): bool
{
    $text = trim((string) $value);
    if ($text === '') {
        return $allowEmpty;
    }

    $length = strlen($text);
    return $length >= $min && $length <= $max;
}

function hasMaxTextLength(?string $value, int $max, bool $allowEmpty = true): bool
{
    $text = trim((string) $value);
    if ($text === '') {
        return $allowEmpty;
    }

    return strlen($text) <= $max;
}

function isExactDigits(?string $value, int $length, bool $allowEmpty = false): bool
{
    $digits = normalizeDigits($value);
    if ($digits === '') {
        return $allowEmpty;
    }

    return strlen($digits) === $length;
}

function isValidAlphaNumericLength(?string $value, int $length, bool $allowEmpty = false): bool
{
    $text = strtoupper(trim((string) $value));
    if ($text === '') {
        return $allowEmpty;
    }

    return (bool) preg_match('/^[A-Z0-9]{' . $length . '}$/', $text);
}

function isValidShopPhone(string $value): bool
{
    return isExactDigits($value, 10);
}

function isValidGmailAddress(?string $value): bool
{
    $email = trim((string) $value);
    if ($email === '') {
        return true;
    }

    return (bool) preg_match('/^[A-Z0-9._%+-]+@gmail\.com$/i', $email);
}

function isWithinRange($value, float $min, float $max): bool
{
    return is_numeric($value) && (float) $value >= $min && (float) $value <= $max;
}

/* =============================
   FETCH SHOP CATEGORIES
============================= */
$shopCategories = $pdo->query("SELECT id, category_name FROM shop_categories ORDER BY category_name ASC")
                      ->fetchAll(PDO::FETCH_ASSOC);

/* =============================
   AUTO-DETECT BASE TABLES FROM DATABASE
   No more manual mapping needed!
============================= */
/* =============================
   FETCH ALL LOCATIONS
============================= */

$locations = $pdo->query("
    SELECT location_id, location_name, center_lat, center_lng
    FROM locations
    ORDER BY location_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
// Filter out 'Mahinzo' from locations
$locations = array_filter($locations, function($loc) {
    return strtolower(trim($loc['location_name'])) !== 'mahinzo';
});
// Re-index array to avoid issues in foreach
$locations = array_values($locations);

/* =============================
   ADD SHOP (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_shop'])) {

    $error = "";
    $success = "";

    $shop_name  = trim($_POST['shop_name'] ?? '');
    $latitude   = ($_POST['latitude'] !== '') ? (float)$_POST['latitude'] : null;
    $longitude  = ($_POST['longitude'] !== '') ? (float)$_POST['longitude'] : null;

    if ($shop_name === '') {
        $error = "Shop name is required.";
    }

    /* -----------------------
       Load polygon & validate
    ------------------------*/
    if (!$error && $latitude && $longitude) {

        $polyStmt = $pdo->prepare("
            SELECT polygon_json
            FROM locations_boundaries
            WHERE location_id = ?
        ");
        $polyStmt->execute([$_POST['location_id']]);
        $polyData = json_decode($polyStmt->fetchColumn(), true);

        if (!$polyData) {
    $error = "Service boundary not created for this location.";
}
else {
         function pointInPolygon($point, $polygon)
{
    $x=$point[0]; $y=$point[1]; $inside=false;
    $n=count($polygon);

    for ($i=0,$j=$n-1;$i<$n;$j=$i++) {
        $xi=$polygon[$i][0]; $yi=$polygon[$i][1];
        $xj=$polygon[$j][0]; $yj=$polygon[$j][1];

        $intersect = (($yi>$y)!=($yj>$y))
            && ($x < ($xj-$xi)*($y-$yi)/($yj-$yi)+$xi);

        if ($intersect) $inside = !$inside;
    }
    return $inside;
}

$polyPoints = array_map(fn($p)=>[$p['lng'],$p['lat']], $polyData);

            if (!pointInPolygon([$longitude,$latitude], $polyPoints)) {
                $error = "Shop is OUTSIDE service boundary — cannot save.";
            }
        }
    }
/* -----------------------
   Duplicate shop check
------------------------*/
if (!$error) {
$stmt = $pdo->prepare("
    SELECT id
    FROM shops
    WHERE shop_name = ?
      AND location_id = ?
    LIMIT 1
");
$stmt->execute([$shop_name, $_POST['location_id']]);

if ($stmt->fetch()) {
    $error = "Shop already exists in this location.";
}

}

$shop_phone = normalizePhoneNumber($_POST['shop_phone'] ?? '');
$alternate_phone = normalizePhoneNumber($_POST['alternate_phone'] ?? '');
$shop_email = trim((string) ($_POST['shop_email'] ?? ''));
$owner_name = normalizeOptionalText($_POST['owner_name'] ?? null);
$street = normalizeOptionalText($_POST['street'] ?? null);
$area = normalizeOptionalText($_POST['area'] ?? null);
$pincode = normalizeDigits($_POST['pincode'] ?? '');
$gst_number = normalizeUppercaseText($_POST['gst_number'] ?? null);
$pan_number = normalizeUppercaseText($_POST['pan_number'] ?? null);
$fssai_number = normalizeDigits($_POST['fssai_number'] ?? '');
$delivery_radius_km = $_POST['delivery_radius_km'] ?? 5.00;
$delivery_radius_km = is_numeric($delivery_radius_km) ? (float) $delivery_radius_km : null;
$alternate_phone = ($alternate_phone !== '') ? $alternate_phone : null;
$shop_email = ($shop_email !== '') ? $shop_email : null;

if (!$error && !hasTextLengthBetween($shop_name, 3, 100)) {
    $error = "Shop name must be between 3 and 100 characters.";
} elseif (!$error && !hasTextLengthBetween($owner_name, 3, 60, true)) {
    $error = "Owner name must be between 3 and 60 characters.";
} elseif (!$error && !isValidShopPhone($shop_phone)) {
    $error = "Phone number must be exactly 10 digits.";
} elseif (!$error && $alternate_phone !== null && !isValidShopPhone($alternate_phone)) {
    $error = "Alternate phone number must be exactly 10 digits.";
} elseif (!$error && !isValidGmailAddress($shop_email)) {
    $error = "Shop email must be a valid @gmail.com address.";
} elseif (!$error && !isExactDigits($fssai_number, 14, true)) {
    $error = "FSSAI number must be exactly 14 digits.";
} elseif (!$error && !isValidAlphaNumericLength($gst_number, 15, true)) {
    $error = "GST number must be exactly 15 characters.";
} elseif (!$error && !isValidAlphaNumericLength($pan_number, 10, true)) {
    $error = "PAN number must be exactly 10 characters.";
} elseif (!$error && !isExactDigits($pincode, 6)) {
    $error = "Pincode must be exactly 6 digits.";
} elseif (!$error && !hasMaxTextLength($street, 120, true)) {
    $error = "Street must be 120 characters or less.";
} elseif (!$error && !hasMaxTextLength($area, 120, true)) {
    $error = "Area must be 120 characters or less.";
} elseif (!$error && !isWithinRange($delivery_radius_km, 1, 50)) {
    $error = "Delivery radius must be between 1 and 50 km.";
}

/* 🚫 STOP — do NOT insert if any validation failed */
if ($error) {
    // Stop processing fully
} else {
 // ===========================
// EXTRACT ALL FORM FIELDS
// ===========================
 
// Basic fields

// Address fields (auto-filled from map)
$building_number = normalizeOptionalText($_POST['building_number'] ?? null);
$landmark   = normalizeOptionalText($_POST['landmark'] ?? null);
$city       = normalizeOptionalText($_POST['city'] ?? null);
$district   = normalizeOptionalText($_POST['district'] ?? null);
$state      = normalizeOptionalText($_POST['state'] ?? 'Tamil Nadu') ?? 'Tamil Nadu';

// Business fields
$shop_type  = normalizeOptionalText($_POST['shop_type'] ?? null);
$license_number = normalizeOptionalText($_POST['license_number'] ?? null);

// Operational fields
$weekly_off = $_POST['weekly_off'] ?? 'None';
$holiday_list = normalizeOptionalText($_POST['holiday_list'] ?? null);

// Combine opening time
$opening_time = null;
if (!empty($_POST['opening_hour']) && !empty($_POST['opening_minute']) && !empty($_POST['opening_period'])) {
    $opening_time = $_POST['opening_hour'] . ':' . $_POST['opening_minute'] . ' ' . $_POST['opening_period'];
}

// Combine closing time
$closing_time = null;
if (!empty($_POST['closing_hour']) && !empty($_POST['closing_minute']) && !empty($_POST['closing_period'])) {
    $closing_time = $_POST['closing_hour'] . ':' . $_POST['closing_minute'] . ' ' . $_POST['closing_period'];
}

// Delivery settings
$delivery_enabled = $_POST['delivery_enabled'] ?? 1;
$min_order_amount = $_POST['min_order_amount'] ?? 100.00;
$delivery_fee = $_POST['delivery_fee'] ?? 20.00;
$free_delivery_above = $_POST['free_delivery_above'] ?? 300.00;

// Payment settings
$accept_online_payment = $_POST['accept_online_payment'] ?? 1;
$accept_cod = $_POST['accept_cod'] ?? 1;
$self_pickup_available = $_POST['self_pickup_available'] ?? 1;

$shop_status = $_POST['shop_status'] ?? 'active';

// Generate shop slug
$shop_slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($shop_name)));
$shop_slug = trim($shop_slug, '-');

// Generate shop code (location_shortcode + shop_id will be updated after insert)
$shop_code = null; // Will be updated after getting shop_id

// Upload logo if provided
$logoPath = null;
if (!empty($_FILES['shop_logo']['name']) && $_FILES['shop_logo']['error'] === UPLOAD_ERR_OK) {

    $uploadDir = __DIR__ . '/uploads/shops';

    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }

    $ext = pathinfo($_FILES['shop_logo']['name'], PATHINFO_EXTENSION);
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($shop_name));
    $fileName = $safeName . '_logo_' . time() . '.' . $ext;

    $dest = $uploadDir . '/' . $fileName;

    if (move_uploaded_file($_FILES['shop_logo']['tmp_name'], $dest)) {
        $logoPath = 'uploads/shops/' . $fileName;
    }
}

// Upload banner if provided
$bannerPath = null;
if (!empty($_FILES['shop_banner']['name']) && $_FILES['shop_banner']['error'] === UPLOAD_ERR_OK) {

    $uploadDir = __DIR__ . '/uploads/shops';

    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }

    $ext = pathinfo($_FILES['shop_banner']['name'], PATHINFO_EXTENSION);
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($shop_name));
    $fileName = $safeName . '_banner_' . time() . '.' . $ext;

    $dest = $uploadDir . '/' . $fileName;

    if (move_uploaded_file($_FILES['shop_banner']['tmp_name'], $dest)) {
        $bannerPath = 'uploads/shops/' . $fileName;
    }
}

// ===========================
// INSERT SHOP WITH ALL FIELDS
// ===========================
$stmt = $pdo->prepare("
    INSERT INTO shops
    (location_id, shop_name, shop_slug, shop_phone, alternate_phone, shop_email, owner_name,
     building_number, street, area, landmark, city, district, state, country, pincode,
     shop_type, gst_number, pan_number, fssai_number, license_number,
     opening_time, closing_time, weekly_off, holiday_list,
     latitude, longitude, shop_status, shop_logo, shop_banner,
     delivery_enabled, delivery_radius_km, min_order_amount, delivery_fee, free_delivery_above,
     accept_online_payment, accept_cod, self_pickup_available)
    VALUES
    (:location_id, :shop_name, :shop_slug, :phone, :alt_phone, :email, :owner,
     :building, :street, :area, :landmark, :city, :district, :state, :country, :pincode,
     :shop_type, :gst, :pan, :fssai, :license,
     :opening_time, :closing_time, :weekly_off, :holiday_list,
     :lat, :lng, :status, :logo, :banner,
     :delivery_enabled, :delivery_radius, :min_order, :delivery_fee, :free_delivery,
     :online_payment, :cod, :self_pickup)
");

$stmt->execute([
    ':location_id' => $_POST['location_id'] ?? null,
    ':shop_name' => $shop_name,
    ':shop_slug' => $shop_slug,
    ':phone'     => $shop_phone,
    ':alt_phone' => $alternate_phone,
    ':email'     => $shop_email,
    ':owner'     => $owner_name,
    ':building'  => $building_number,
    ':street'    => $street,
    ':area'      => $area,
    ':landmark'  => $landmark,
    ':city'      => $city,
    ':district'  => $district,
    ':state'     => $state,
    ':country'   => 'India',
    ':pincode'   => $pincode,
    ':shop_type' => $shop_type,
    ':gst'       => $gst_number,
    ':pan'       => $pan_number,
    ':fssai'     => $fssai_number,
    ':license'   => $license_number,
    ':opening_time' => $opening_time,
    ':closing_time' => $closing_time,
    ':weekly_off' => $weekly_off,
    ':holiday_list' => $holiday_list,
    ':lat'       => $latitude,
    ':lng'       => $longitude,
    ':status'    => $shop_status,
    ':logo'      => $logoPath,
    ':banner'    => $bannerPath,
    ':delivery_enabled' => $delivery_enabled,
    ':delivery_radius' => $delivery_radius_km,
    ':min_order' => $min_order_amount,
    ':delivery_fee' => $delivery_fee,
    ':free_delivery' => $free_delivery_above,
    ':online_payment' => $accept_online_payment,
    ':cod'       => $accept_cod,
    ':self_pickup' => $self_pickup_available
]);

// GET NEW SHOP ID
$shop_id = $pdo->lastInsertId();

// Generate and update shop code
$locStmt = $pdo->prepare("SELECT short_code FROM locations WHERE location_id = ? LIMIT 1");
$locStmt->execute([$_POST['location_id']]);
$shortCode = $locStmt->fetchColumn() ?: 'SHP';
$shop_code = strtoupper($shortCode) . '-SHP-' . str_pad($shop_id, 3, '0', STR_PAD_LEFT);

$pdo->prepare("UPDATE shops SET shop_code = ? WHERE id = ?")->execute([$shop_code, $shop_id]);
            // 1️⃣ Insert category links for this shop
if (!empty($_POST['category_ids'])) {
    foreach ($_POST['category_ids'] as $cid) {
        $pdo->prepare("
            INSERT INTO shop_category_link (shop_id, category_id)
            VALUES (?, ?)
        ")->execute([$shop_id, $cid]);
    }
}

// Create shop-category specific tables (clone schema from a base table)
if (!empty($_POST['category_ids'])) {
    // safe shop slug
    $shopSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($shop_name))));

    // determine location slug (prefix tables by location)
    $locationSlug = '';
    if (!empty($_POST['location_id'])) {
        $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
        $ls->execute([$_POST['location_id']]);
        $locName = $ls->fetchColumn() ?: '';
        $locationSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($locName))));
    }

    $prefix = trim(($locationSlug ? $locationSlug . '_' : '') . $shopSlug, '_');

    foreach ($_POST['category_ids'] as $cid) {
        $cstmt = $pdo->prepare("SELECT category_name FROM shop_categories WHERE id = ? LIMIT 1");
        $cstmt->execute([$cid]);
        $cname = $cstmt->fetchColumn() ?: 'cat';
        $catSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($cname))));

        // Auto-detect base tables for this category
        $baseProductsTable = $catSlug . '_products';
        $baseVariantsTable = $catSlug . '_variants';
        $baseAddonsTable = $catSlug . '_addons';
        // Check which base tables exist
        $baseTables = [];
        try {
            $checkProducts = $pdo->query("SHOW TABLES LIKE '$baseProductsTable'");
            if ($checkProducts->rowCount() > 0) {
                $baseTables[] = $baseProductsTable;
            }
        } catch (Exception $e) {}
        try {
            $checkVariants = $pdo->query("SHOW TABLES LIKE '$baseVariantsTable'");
            if ($checkVariants->rowCount() > 0) {
                $baseTables[] = $baseVariantsTable;
            }
        } catch (Exception $e) {}
        // Check for add-ons table
        try {
            $checkAddons = $pdo->query("SHOW TABLES LIKE '$baseAddonsTable'");
            if ($checkAddons->rowCount() > 0) {
                $baseTables[] = $baseAddonsTable;
            }
        } catch (Exception $e) {}
        // Clone each base table to create shop-specific tables
        foreach ($baseTables as $baseTable) {
            $table = $prefix . '_' . $baseTable; // e.g. virudhunagar_malarshop_grocery_products
            if (!preg_match('/^[a-z]/', $table)) $table = 's_' . $table;
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `" . $table . "` LIKE `" . $baseTable . "`");
            } catch (Exception $e) {
                error_log("Failed to create table {$table} LIKE {$baseTable}: " . $e->getMessage());
            }
        }
    }
}


           // Save category names in shops table
if (!empty($_POST['category_ids'])) {

    $ids = implode(",", array_map('intval', $_POST['category_ids']));

    $stmt = $pdo->prepare("
        SELECT GROUP_CONCAT(category_name SEPARATOR ', ')
        FROM shop_categories
        WHERE id IN ($ids)
    ");
    $stmt->execute();

    $catNames = $stmt->fetchColumn();

    $pdo->prepare("UPDATE shops SET shop_categories = ? WHERE id = ?")
        ->execute([$catNames, $shop_id]);
}


            $success = "Shop '$shop_name' added successfully.";
        }
    }

/* =============================
   UPDATE SHOP (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_shop'])) {

    $error = "";
    $success = "";

    $id        = (int)($_POST['id'] ?? 0);
    $shop_name = trim($_POST['edit_shop_name'] ?? '');
    $owner_name = normalizeOptionalText($_POST['edit_owner_name'] ?? null);
    $shop_phone = normalizePhoneNumber($_POST['edit_shop_phone'] ?? '');
    $alternate_phone = normalizePhoneNumber($_POST['edit_alternate_phone'] ?? '');
    $shop_email = trim((string) ($_POST['edit_shop_email'] ?? ''));
    $street     = normalizeOptionalText($_POST['edit_street'] ?? null);
    $area       = normalizeOptionalText($_POST['edit_area'] ?? null);
    $city       = normalizeOptionalText($_POST['edit_city'] ?? null);
    $pincode    = normalizeDigits($_POST['edit_pincode'] ?? '');
    $shop_type  = normalizeOptionalText($_POST['edit_shop_type'] ?? null);
    $gst_number = normalizeUppercaseText($_POST['edit_gst_number'] ?? null);
    $fssai_number = normalizeDigits($_POST['edit_fssai_number'] ?? '');
    $alternate_phone = ($alternate_phone !== '') ? $alternate_phone : null;
    $shop_email = ($shop_email !== '') ? $shop_email : null;
    
    // Combine opening time
    $opening_time = null;
    if (!empty($_POST['edit_opening_hour']) && !empty($_POST['edit_opening_minute']) && !empty($_POST['edit_opening_period'])) {
        $opening_time = $_POST['edit_opening_hour'] . ':' . $_POST['edit_opening_minute'] . ' ' . $_POST['edit_opening_period'];
    }
    
    // Combine closing time
    $closing_time = null;
    if (!empty($_POST['edit_closing_hour']) && !empty($_POST['edit_closing_minute']) && !empty($_POST['edit_closing_period'])) {
        $closing_time = $_POST['edit_closing_hour'] . ':' . $_POST['edit_closing_minute'] . ' ' . $_POST['edit_closing_period'];
    }
    
    $shop_status = $_POST['edit_shop_status'] ?? 'active';

    $latitude   = ($_POST['edit_latitude'] !== '') ? (float)$_POST['edit_latitude'] : null;
    $longitude  = ($_POST['edit_longitude'] !== '') ? (float)$_POST['edit_longitude'] : null;

    if ($shop_name === '' || !$id) {
        $error = "Shop name is required.";
    } elseif (!hasTextLengthBetween($shop_name, 3, 100)) {
        $error = "Shop name must be between 3 and 100 characters.";
    } elseif (!hasTextLengthBetween($owner_name, 3, 60, true)) {
        $error = "Owner name must be between 3 and 60 characters.";
    } elseif (!isValidShopPhone($shop_phone)) {
        $error = "Phone number must be exactly 10 digits.";
    } elseif ($alternate_phone !== null && !isValidShopPhone($alternate_phone)) {
        $error = "Alternate phone number must be exactly 10 digits.";
    } elseif (!isValidGmailAddress($shop_email)) {
        $error = "Shop email must be a valid @gmail.com address.";
    } elseif (!isExactDigits($fssai_number, 14, true)) {
        $error = "FSSAI number must be exactly 14 digits.";
    } elseif (!isValidAlphaNumericLength($gst_number, 15, true)) {
        $error = "GST number must be exactly 15 characters.";
    } elseif (!isExactDigits($pincode, 6)) {
        $error = "Pincode must be exactly 6 digits.";
    } elseif (!hasMaxTextLength($street, 120, true)) {
        $error = "Street must be 120 characters or less.";
    } elseif (!hasMaxTextLength($area, 120, true)) {
        $error = "Area must be 120 characters or less.";
    } else {
        // fetch old row for log and keep old logo
        $stmt = $pdo->prepare("SELECT * FROM shops WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$old) {
            $error = "Shop not found.";
        } else {

            // logo – keep old by default
            $logoPath = $old['shop_logo'] ?? null;
            if (!empty($_FILES['edit_shop_logo']['name']) && $_FILES['edit_shop_logo']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = __DIR__ . '/uploads/shops';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }
                $ext = pathinfo($_FILES['edit_shop_logo']['name'], PATHINFO_EXTENSION);
                $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($shop_name));
                $fileName = $safeName . '_' . time() . '.' . $ext;
                $dest = $uploadDir . '/' . $fileName;

                if (move_uploaded_file($_FILES['edit_shop_logo']['tmp_name'], $dest)) {
                    $logoPath = 'uploads/shops/' . $fileName;
                }
            }

            $stmtUp = $pdo->prepare("
                UPDATE shops SET
                 location_id     = :location_id,
                    shop_name       = :shop_name,
                    shop_phone      = :phone,
                    alternate_phone = :alt_phone,
                    shop_email      = :email,
                    owner_name      = :owner,
                    street          = :street,
                    area            = :area,
                    city            = :city,
                    pincode         = :pincode,
                    shop_type       = :shop_type,
                    gst_number      = :gst,
                    fssai_number    = :fssai,
                    latitude        = :lat,
                    longitude       = :lng,
                    shop_status     = :status,
                    shop_logo       = :logo,
                    opening_time    = :opening_time,
                    closing_time    = :closing_time
                WHERE id = :id
            ");
            $stmtUp->execute([
                ':location_id' => $_POST['location_id'] ?? $old['location_id'],
                ':shop_name' => $shop_name,
                ':phone'     => $shop_phone,
                ':alt_phone' => $alternate_phone,
                ':email'     => $shop_email,
                ':owner'     => $owner_name,
                ':street'    => $street,
                ':area'      => $area,
                ':city'      => $city,
                ':pincode'   => $pincode,
                ':shop_type' => $shop_type,
                ':gst'       => $gst_number,
                ':fssai'     => $fssai_number,
                ':lat'       => $latitude,
                ':lng'       => $longitude,
                ':status'    => $shop_status,
                ':logo'      => $logoPath,
                ':opening_time' => $opening_time,
                ':closing_time' => $closing_time,
                ':id'        => $id
            ]);
    
    
/* -------------------------------------------
   ⭐ UPDATE MULTIPLE CATEGORY LINKS HERE ⭐
---------------------------------------------- */

// 1️⃣ Delete old category mappings
$pdo->prepare("DELETE FROM shop_category_link WHERE shop_id = ?")->execute([$id]);

// 2️⃣ Insert new selected categories
if (!empty($_POST['edit_category_ids'])) {
    foreach ($_POST['edit_category_ids'] as $cid) {
        $pdo->prepare("INSERT INTO shop_category_link (shop_id, category_id) VALUES (?, ?)")
            ->execute([$id, $cid]);
    }
}
// Create tables for newly selected categories as well (clone base schemas and prefix with location)
if (!empty($_POST['edit_category_ids'])) {
    $stmtShop = $pdo->prepare("SELECT shop_name, location_id FROM shops WHERE id = ? LIMIT 1");
    $stmtShop->execute([$id]);
    $row = $stmtShop->fetch(PDO::FETCH_ASSOC) ?: [];
    $shopNameForSlug = $row['shop_name'] ?? 'shop';
    $locId = $row['location_id'] ?? ($_POST['location_id'] ?? null);

    $shopSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($shopNameForSlug))));

    $locationSlug = '';
    if ($locId) {
        $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
        $ls->execute([$locId]);
        $locName = $ls->fetchColumn() ?: '';
        $locationSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($locName))));
    }

    $prefix = trim(($locationSlug ? $locationSlug . '_' : '') . $shopSlug, '_');

    foreach ($_POST['edit_category_ids'] as $cid) {
        $cstmt = $pdo->prepare("SELECT category_name FROM shop_categories WHERE id = ? LIMIT 1");
        $cstmt->execute([$cid]);
        $cname = $cstmt->fetchColumn() ?: 'cat';
        $catSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($cname))));

        // Auto-detect base tables for this category
        $baseProductsTable = $catSlug . '_products';
        $baseVariantsTable = $catSlug . '_variants';
        $baseAddonsTable = $catSlug . '_addons';
        // Check which base tables exist
        $baseTables = [];
        try {
            $checkProducts = $pdo->query("SHOW TABLES LIKE '$baseProductsTable'");
            if ($checkProducts->rowCount() > 0) {
                $baseTables[] = $baseProductsTable;
            }
        } catch (Exception $e) {}
        try {
            $checkVariants = $pdo->query("SHOW TABLES LIKE '$baseVariantsTable'");
            if ($checkVariants->rowCount() > 0) {
                $baseTables[] = $baseVariantsTable;
            }
        } catch (Exception $e) {}
        // Check for add-ons table
        try {
            $checkAddons = $pdo->query("SHOW TABLES LIKE '$baseAddonsTable'");
            if ($checkAddons->rowCount() > 0) {
                $baseTables[] = $baseAddonsTable;
            }
        } catch (Exception $e) {}
        // Clone each base table to create shop-specific tables
        foreach ($baseTables as $baseTable) {
            $table = $prefix . '_' . $baseTable; // e.g. virudhunagar_malarshop_grocery_products
            if (!preg_match('/^[a-z]/', $table)) $table = 's_' . $table;
            try { $pdo->exec("CREATE TABLE IF NOT EXISTS `" . $table . "` LIKE `" . $baseTable . "`"); }
            catch (Exception $e) { error_log("Failed to create table {$table} LIKE {$baseTable}: " . $e->getMessage()); }
        }
    }
}
// Update categories text in shops table
if (!empty($_POST['edit_category_ids'])) {

    $ids = implode(",", array_map('intval', $_POST['edit_category_ids']));

    $stmt = $pdo->prepare("
        SELECT GROUP_CONCAT(category_name SEPARATOR ', ')
        FROM shop_categories
        WHERE id IN ($ids)
    ");
    $stmt->execute();

    $catNames = $stmt->fetchColumn();

    $pdo->prepare("UPDATE shops SET shop_categories = ? WHERE id = ?")
        ->execute([$catNames, $id]);
}


/* -------------------------------------------
   END OF CATEGORY UPDATE BLOCK
---------------------------------------------- */

            // full address for log
            $fullAddress = trim($street . ', ' . $area . ', ' . $city . ' - ' . $pincode, " ,-\t\n\r\0\x0B");
         // ⭐ FETCH UPDATED CATEGORY LIST FOR LOG ⭐
$catNames = $pdo->query("
    SELECT category_name 
    FROM shop_category_link scl
    JOIN shop_categories sc ON sc.id = scl.category_id
    WHERE scl.shop_id = $id
")->fetchAll(PDO::FETCH_COLUMN);

// ⭐ AUDIT LOG ⭐
log_action($pdo, "shop", "edit", $id, [
    "before" => $old,
    "after"  => [
        "shop_name"  => $shop_name,
        "categories" => implode(", ", $catNames),
        "owner_name" => $owner_name,
        "phone"      => $shop_phone,
        "alternate_phone" => $alternate_phone,
        "shop_email" => $shop_email,
        "address"    => $fullAddress,
        "shop_type"  => $shop_type,
        "gst_number" => $gst_number,
        "status"     => $shop_status,
        "latitude"   => $latitude,
        "longitude"  => $longitude,
        "shop_logo"  => $logoPath
    ]
]);
        }
    }
}

/* =============================
   DELETE SHOP
============================= */

// =============================
//   DELETE SHOP (with backup option)
// =============================
if (isset($_GET['delete'])) {
    $mode = $_GET['mode'] ?? 'direct';

    $id = (int)$_GET['delete'];

    // fetch before delete
    $stmt = $pdo->prepare("SELECT * FROM shops WHERE id = ?");
    $stmt->execute([$id]);
    $old = $stmt->fetch(PDO::FETCH_ASSOC);



    // Drop all per-shop tables matching the shop's naming pattern
    if ($old) {
        $shopSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($old['shop_name']))));
        $locationSlug = '';
        if (!empty($old['location_id'])) {
            $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
            $ls->execute([$old['location_id']]);
            $locName = $ls->fetchColumn() ?: '';
            $locationSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($locName))));
        }
        $prefix = trim(($locationSlug ? $locationSlug . '_' : '') . $shopSlug, '_');
        // Find all tables matching this prefix
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        if ($mode === 'backup') {
            // Create backup folder for this shop
            $backupBaseDir = __DIR__ . '/../uploads/shop_backups';
            $backupFolderName = $locationSlug . '-' . $shopSlug;
            $backupDir = $backupBaseDir . '/' . $backupFolderName;
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0775, true);
            }

            require_once __DIR__ . '/../vendor/autoload.php';
            // Backup each table as a separate Excel file
            foreach ($tables as $tbl) {
                if (stripos($tbl, $prefix . '_') === 0) {
                    $stmtTbl = $pdo->query("SELECT * FROM `$tbl`");
                    $rows = $stmtTbl->fetchAll(PDO::FETCH_ASSOC);
                    // Get headers
                    if (!empty($rows)) {
                        $headers = array_keys($rows[0]);
                    } else {
                        $stmtCols = $pdo->query("SHOW COLUMNS FROM `$tbl`");
                        $headers = array();
                        while ($colRow = $stmtCols->fetch(PDO::FETCH_ASSOC)) {
                            $headers[] = $colRow['Field'];
                        }
                    }
                    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                    $sheet = $spreadsheet->getActiveSheet();
                    // Write headers
                    $col = 1;
                    foreach ($headers as $header) {
                        $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . '1';
                        $sheet->setCellValue($cell, $header);
                        $col++;
                    }
                    // Write data
                    $rowNum = 2;
                    foreach ($rows as $row) {
                        $col = 1;
                        foreach ($row as $val) {
                            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNum;
                            $sheet->setCellValue($cell, $val);
                            $col++;
                        }
                        $rowNum++;
                    }
                    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                    $tableFile = $backupDir . '/' . $tbl . '.xlsx';
                    $writer->save($tableFile);
                }
            }
            // Backup shop info as a separate Excel file
            if ($old) {
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $col = 1;
                foreach (array_keys($old) as $header) {
                    $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . '1';
                    $sheet->setCellValue($cell, $header);
                    $col++;
                }
                $col = 1;
                foreach ($old as $val) {
                    $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . '2';
                    $sheet->setCellValue($cell, $val);
                    $col++;
                }
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $shopInfoFile = $backupDir . '/shop_info.xlsx';
                $writer->save($shopInfoFile);
            }
            // Also backup the shop info itself
            if ($old) {
                // (Old logic removed, now handled above with per-file backup)
            }
            // Output Excel file for download
            // Clean (erase) the output buffer and turn off output buffering
            if (ob_get_length()) ob_end_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="shop_backup_' . $id . '_' . date('Ymd_His') . '.xlsx"');
            header('Cache-Control: max-age=0');
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        }

        foreach ($tables as $tbl) {
            if (stripos($tbl, $prefix . '_') === 0) {
                $pdo->exec("DROP TABLE IF EXISTS `" . $tbl . "`");
            }
        }
    }

    $pdo->prepare("DELETE FROM shops WHERE id = ?")->execute([$id]);

    // ⭐ AUDIT LOG ⭐
    if ($old) {
        $fullAddress = trim(
            ($old['street'] ?? '') . ', ' .
            ($old['area'] ?? '') . ', ' .
            ($old['city'] ?? '') . ' - ' .
            ($old['pincode'] ?? ''),
            " ,-\t\n\r\0\x0B"
        );

        log_action($pdo, "shop", "delete", $id, [
            "shop_name" => $old['shop_name'] ?? '',
            "category_id" => $old['shop_category_id'] ?? null,
            "phone"     => $old['shop_phone'] ?? '',
            "address"   => $fullAddress,
            "status"    => $old['shop_status'] ?? ''
        ]);
    }

    // If backup was done, show backup file path in message
    if ($mode === 'backup' && isset($backupRelPath)) {
        header("Location: add_shops.php?msg=deleted_backup&location_id=".$_GET['location_id']."&backup=".urlencode($backupRelPath));
        exit;
    } else {
        header("Location: add_shops.php?msg=deleted&location_id=".$_GET['location_id']);
        exit;
    }
}

/* =============================
   FETCH SHOP LIST
============================= */
/* Show shops only for selected location */
$selectedLocation = $_GET['location_id'] ?? '';
if ($selectedLocation) {

    $stmt = $pdo->prepare("
        SELECT s.*, l.location_name, l.short_code
        FROM shops s
        LEFT JOIN locations l ON l.location_id = s.location_id
        WHERE s.location_id = ?
        ORDER BY s.id DESC
    ");

    $stmt->execute([$selectedLocation]);
    $shops = $stmt->fetchAll(PDO::FETCH_ASSOC);

} else {
    $shops = [];
}
/* Load polygon for this location */
$polygonStmt = $pdo->prepare("
    SELECT polygon_json
    FROM locations_boundaries
    WHERE location_id = ?
");
$polygonStmt->execute([$selectedLocation]);
$polygonJson = $polygonStmt->fetchColumn();


$msg = $_GET['msg'] ?? '';

$showDeleteConfirm = ($msg === 'backup_done' && isset($_GET['id']) && isset($_GET['location_id']));
if ($showDeleteConfirm) {
    echo '<div style="background:#d4edda;color:#155724;padding:12px 20px;border-radius:6px;margin-bottom:16px;">Backup completed successfully.</div>';
    echo '<div class="alert alert-warning">Do you want to delete this shop?</div>';
    echo '<a href="add_shops.php?mode=delete&id=' . htmlspecialchars($_GET['id']) . '&location_id=' . htmlspecialchars($_GET['location_id']) . '" class="btn btn-danger">Delete Shop</a>';
}
if ($msg === 'deleted') {
    echo '<div style="background:#d4edda;color:#155724;padding:12px 20px;border-radius:6px;margin-bottom:16px;">Shop deleted successfully.</div>';
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Manage Shops - Mahinzo</title>

<style>
body {
    font-family: "Times New Roman", serif;
    background:#eef2f7;
}

/* Page wrapper */
.page-wrapper {
    max-width: 1300px;
    margin:20px auto;
    padding:20px;
}

/* Page title – Mahinzo violet gradient */
.page-title {
    background: linear-gradient(135deg, #670a6eff, #530862db);
    color:white;
    padding:14px 20px;
    border-radius:8px;
    font-size:22px;
    font-weight:700;
    margin-bottom:18px;
    max-width: 300px;
    margin-left: auto;
    margin-right: auto;
    text-align: center;
}

/* Card */
.card {
    background:white;
    padding:17px 5px;
    border-radius:10px;
    border:1px solid #53086233;
    box-shadow:0 6px 25px rgba(0,0,0,0.08);
}

/* ====== Two-column layout for form ======= */
.shop-layout {
    display:flex;
    gap:20px;
    flex-wrap:wrap;
    margin-bottom:20px;
}

.shop-left,
.shop-right {
    background:#fbf8ff;
    border:1px solid #ede0ff;
    border-radius:10px;
    padding:14px 16px;
}

.shop-left {
    flex:2;
    min-width:320px;
}
.shop-right {
    flex:1;
    min-width:260px;
}

.section-title {
    font-weight:700;
    font-size:15px;
    color:#530862;
    margin-bottom:8px;
}

/* Form fields */
.form-row {
    display:flex;
    gap:10px;
    flex-wrap:wrap;
}

.form-group {
    flex:1;
    min-width:150px;
    margin-bottom:10px;
}

label {
    font-weight:600;
    color:#530862;
    margin-bottom:4px;
    font-size:13px;
    display:block;
}

input[type=text],
input[type=tel],
input[type=number],
input[type=file],
select {
    width:100%;
    padding:8px;
    border-radius:6px;
    border:1px solid #aaa;
    font-size:14px;
    box-sizing:border-box;
}

.status-select {
    width:100%;
}

/* Category autocomplete */
.category-wrapper {
    position:relative;
}
.suggestions-box {
    position:absolute;
    top:100%;
    left:0;
    right:0;
    background:white;
    border:1px solid #ccc;
    border-radius:6px;
    max-height:160px;
    overflow-y:auto;
    z-index:1000;
    display:none;
}
.suggestion-item {
    padding:6px 8px;
    font-size:13px;
    cursor:pointer;
}
.suggestion-item:hover {
    background:#f7ecff;
}

/* Form button */
.shop-actions {
    text-align:right;
    margin-top:10px;
}

.btn-primary {
    padding:10px 18px;
    background: linear-gradient(135deg, #670a6eff, #530862db);
    border:none;
    border-radius:6px;
    color:white;
    cursor:pointer;
    font-weight:bold;
}
.btn-primary:hover {
    background:#530862;
}

/* Table */
table {
    width:100%;
    border-collapse:collapse;
    margin-top:15px;
}

table, th, td {
    border:1px solid #530862;
}

th {
    background: linear-gradient(135deg, #670a6eff, #530862db);
    color:white;
    padding:10px;
    font-size:15px;
}

td {
    padding:10px;
    background:white;
    font-size:14px;
}

tbody tr:hover {
    background:#f7ecff;
}

/* Badge for status */
.badge {
    display:inline-block;
    padding:3px 8px;
    border-radius:12px;
    font-size:11px;
    font-weight:600;
}
.badge-active   { background:#e8ffe8; color:#207520; }
.badge-inactive { background:#fff4d6; color:#8a6d00; }
.badge-deleted  { background:#ffe8e8; color:#b50000; }

/* Action buttons */
.action-btn {
    padding:6px 10px;
    border:none;
    border-radius:5px;
    cursor:pointer;
    color:white;
    font-size:12px;
}

.edit-btn {
    background:#670a6eff;
}
.delete-btn {
    background:#d32f2f;
}

/* ===========================
   Modal
=========================== */
#editModal {
    position:fixed;
    left:0; top:0; right:0; bottom:0;
    background:rgba(0,0,0,0.5);
    display:none;
    justify-content:center;
    align-items:center;
    z-index:9999;
}

.modal-box {
    background:white;
    padding:18px;
    width:520px;
    max-width:95%;
    border-radius:10px;
    border:1px solid #53086244;
    box-shadow:0 5px 25px rgba(0,0,0,0.25);
}

.modal-box h3 {
    margin-top:0;
    color:#530862;
}

/* Modal buttons */
.modal-actions {
    text-align:right;
    margin-top:12px;
}
.btn-cancel {
    padding:8px 12px;
    border:none;
    border-radius:6px;
    background:#777;
    color:white;
    cursor:pointer;
}
.view-btn {
    background:#0b63ce;
}
.view-btn:hover {
    background:#084a9c;
}

.btn-save {
    padding:8px 14px;
    border:none;
    border-radius:6px;
    background: linear-gradient(135deg, #670a6eff, #530862db);
    color:white;
    cursor:pointer;
    font-weight:bold;
}
.btn-save:hover {
    background:#530862;
}

/* Simple message styling */
.msg { padding:10px; border-radius:6px; margin-bottom:10px; font-size:14px; }
.msg.success { background:#f5eaff; color:#530862; border-left:4px solid #530862; }
.msg.error   { background:#ffe8e8; color:#b50000; border-left:4px solid #d9534f; }
.form-error-summary {
    margin-bottom:12px;
    padding:10px 12px;
    border-radius:8px;
    background:#fff1f2;
    color:#b42318;
    border:1px solid #f4c7cc;
    font-size:13px;
}
.form-error-summary:empty {
    display:none;
}
.field-error {
    margin-top:4px;
    color:#b42318;
    font-size:12px;
    line-height:1.35;
}
.field-error:empty {
    display:none;
}
.field-invalid {
    border-color:#d9534f !important;
    background:#fff7f7;
}
.leaflet-control-attribution,
.leaflet-control-attribution a {
    pointer-events: none;
    cursor: default;
}


</style>

</head>
<body>

<div class="page-wrapper">

    <div class="page-title">Manage Shops</div>

    <div class="card">

        <?php if ($success): ?>
            <div class="msg success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="msg error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($msg === 'deleted'): ?>
            <div class="msg success">Shop deleted successfully.</div>
        <?php elseif ($msg === 'deleted_backup' && isset($_GET['backup'])): ?>
            <div class="msg success">Shop deleted and backup saved at: <a href="../<?= htmlspecialchars($_GET['backup']) ?>" target="_blank">Download Backup</a></div>
        <?php elseif ($showDeleteConfirm): ?>
            <div class="msg success">Backup is complete. Do you want to delete this shop?</div>
            <a href="add_shops.php?mode=delete&id=<?= htmlspecialchars($_GET['id']) ?>&location_id=<?= htmlspecialchars($_GET['location_id']) ?>" class="btn btn-danger">Delete Shop</a>
        <?php endif; ?>

        <!-- ===========================
             ADD SHOP FORM (Option C)
        ============================ -->
        <!-- Show Add Button — form stays hidden initially -->

    <!-- SELECT LOCATION DROPDOWN -->
    <form method="get" style="display:flex; align-items:center; gap:8px; margin-bottom:15px; justify-content:center;">
        <label style="font-weight:800; color:#530862; margin:0;">Select Branch:</label>
        <select name="location_id"
                onchange="this.form.submit()"
                style="padding:8px;border-radius:6px;border:1px solid #777;max-width:250px;">
            <option value="">-- Select Branch --</option>

            <?php foreach ($locations as $loc): ?>
                <option value="<?= $loc['location_id'] ?>"
                    <?= ($selectedLocation == $loc['location_id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($loc['location_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

<div style="display:flex; gap:10px; align-items:center; justify-content:center;">
    <!-- Add Shop Button -->
   <button type="button"
        class="btn-primary"
        onclick="openShopForm()">
        ➕ Add Shop
    </button>

    <!-- Manage Shops Button -->
    <button type="button"
        class="btn-primary"
        onclick="toggleManageShops()"
        style="background:#0b63ce;">
        📋 Manage Shops
    </button>

    <!-- Back Button -->
    <a href="<?php echo BASE_PATH; ?>shop_category_management/shop_management_dashboard.php"
       style="text-decoration:none;">
        <button type="button" class="btn-primary" style="background:#777;">
            ⬅ Back
        </button>
    </a>
</div>
<br>
<br>
<br><br>
<!-- ADD SHOP FORM WRAPPER -->
<div id="addShopForm" style="display:none;">
    <div class="card" style="margin-bottom:20px;">
        <form method="post" enctype="multipart/form-data" id="addShopFormElement" novalidate>
            <input type="hidden" name="location_id"
       value="<?= htmlspecialchars($selectedLocation) ?>">


            <input type="hidden" name="add_shop" value="1">
            <div class="form-error-summary" data-form-error></div>

            <div class="shop-layout">

                <!-- LEFT SIDE -->
                <div class="shop-left">
                    <div class="section-title">Basic & Contact Details</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Shop Name *</label>
                            <input type="text" name="shop_name" required minlength="3" maxlength="100"
                                   title="Enter 3 to 100 characters">

                            <label>FSSAI Number</label>
                            <input type="text" name="fssai_number" maxlength="14" inputmode="numeric"
                                   pattern="[0-9]{14}" data-digit-limit="14"
                                   title="Enter exactly 14 digits" placeholder="14-digit FSSAI number">
                        </div>

                      <div class="form-group">
    <label>Shop Categories *</label>

    <select name="category_ids[]" multiple required
            style="width:100%; padding:8px; height:120px; border-radius:6px; border:1px solid #aaa;">
        <?php foreach ($shopCategories as $cat): ?>
            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['category_name']) ?></option>
        <?php endforeach; ?>
    </select>

    <span style="font-size:11px; color:#666;">Hold CTRL (Windows) or CMD (Mac) to select multiple.</span>
</div>

                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Owner Name</label>
                            <input type="text" name="owner_name" minlength="3" maxlength="60"
                                   title="Enter 3 to 60 characters">
                        </div>

                        <div class="form-group">
                            <label>Phone *</label>
                            <input type="tel" name="shop_phone" required placeholder="10-digit mobile"
                                   maxlength="10" inputmode="numeric" pattern="[0-9]{10}"
                                   title="Enter exactly 10 digits" data-digit-limit="10">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Alternate Phone</label>
                            <input type="tel" name="alternate_phone" placeholder="Optional"
                                   maxlength="10" inputmode="numeric" pattern="[0-9]{10}"
                                   title="Enter exactly 10 digits" data-digit-limit="10">
                        </div>

                        <div class="form-group">
                            <label>Shop Email (Gmail only)</label>
                            <input type="email" name="shop_email" placeholder="shop@gmail.com"
                                   pattern="[A-Za-z0-9._%+-]+@[Gg][Mm][Aa][Ii][Ll]\.[Cc][Oo][Mm]"
                                   title="Enter a valid @gmail.com address" data-gmail-input="1">
                        </div>
                    </div>

                    <div class="section-title" style="margin-top:12px;">📍 Shop Address (Auto-filled from map)</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Building / Shop Number</label>
                            <input type="text" name="building_number" placeholder="e.g., 23, A-14">
                        </div>
                        <div class="form-group">
                            <label>Street</label>
                            <input type="text" name="street" placeholder="Auto-filled from map" maxlength="120"
                                   title="Maximum 120 characters">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Area / Locality</label>
                            <input type="text" name="area" placeholder="Auto-filled from map" maxlength="120"
                                   title="Maximum 120 characters">
                        </div>
                        <div class="form-group">
                            <label>Landmark (Optional)</label>
                            <input type="text" name="landmark" placeholder="e.g., Near Bus Stand">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>City</label>
                            <input type="text" name="city" placeholder="Auto-filled from map">
                        </div>
                        <div class="form-group">
                            <label>District</label>
                            <input type="text" name="district" placeholder="Auto-filled from map">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>State</label>
                            <input type="text" name="state" value="Tamil Nadu" readonly>
                        </div>
                        <div class="form-group">
                            <label>Pincode *</label>
                            <input type="text" name="pincode" placeholder="Auto-filled from map" required
                                   maxlength="6" inputmode="numeric" pattern="[0-9]{6}"
                                   title="Enter exactly 6 digits" data-digit-limit="6">
                        </div>
                    </div>

                    <div class="section-title" style="margin-top:12px;">Business Info</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Shop Type</label>
                            <select name="shop_type">
                                <option value="">Select Type</option>
                                <option value="Retail">Retail</option>
                                <option value="Wholesale">Wholesale</option>
                                <option value="Distributor">Distributor</option>
                                <option value="Manufacturer">Manufacturer</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>GST Number</label>
                            <input type="text" name="gst_number" maxlength="15" placeholder="15 characters"
                                   pattern="[A-Za-z0-9]{15}" title="Enter exactly 15 characters"
                                   data-uppercase-input="1" style="text-transform:uppercase;">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>PAN Number</label>
                            <input type="text" name="pan_number" maxlength="10" placeholder="10 characters"
                                   pattern="[A-Za-z0-9]{10}" title="Enter exactly 10 characters"
                                   data-uppercase-input="1" style="text-transform:uppercase;">
                        </div>

                        <div class="form-group">
                            <label>License Number</label>
                            <input type="text" name="license_number" placeholder="Any other license">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Opening Time</label>
                            <div style="display:flex;gap:5px;">
                                <select name="opening_hour" style="flex:1;">
                                    <option value="">HH</option>
                                    <?php for($i=1;$i<=12;$i++): ?>
                                        <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select name="opening_minute" style="flex:1;">
                                    <option value="">MM</option>
                                    <?php for($i=0;$i<60;$i+=5): ?>
                                        <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select name="opening_period" style="flex:1;">
                                    <option value="">--</option>
                                    <option value="AM">AM</option>
                                    <option value="PM">PM</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Closing Time</label>
                            <div style="display:flex;gap:5px;">
                                <select name="closing_hour" style="flex:1;">
                                    <option value="">HH</option>
                                    <?php for($i=1;$i<=12;$i++): ?>
                                        <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select name="closing_minute" style="flex:1;">
                                    <option value="">MM</option>
                                    <?php for($i=0;$i<60;$i+=5): ?>
                                        <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select name="closing_period" style="flex:1;">
                                    <option value="">--</option>
                                    <option value="AM">AM</option>
                                    <option value="PM">PM</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Weekly Off</label>
                            <select name="weekly_off">
                                <option value="None">No Weekly Off</option>
                                <option value="Sunday">Sunday</option>
                                <option value="Monday">Monday</option>
                                <option value="Tuesday">Tuesday</option>
                                <option value="Wednesday">Wednesday</option>
                                <option value="Thursday">Thursday</option>
                                <option value="Friday">Friday</option>
                                <option value="Saturday">Saturday</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Holiday List (comma-separated dates)</label>
                            <input type="text" name="holiday_list" placeholder="e.g., 2026-01-26, 2026-08-15">
                        </div>
                    </div>

                </div>

                <!-- RIGHT SIDE -->
                <div class="shop-right">
                    <div class="section-title">Location & Status</div>
                    <div style="font-weight:700;color:#333;margin-bottom:6px;">
    Location: <?= htmlspecialchars($locations[array_search($selectedLocation, array_column($locations,'location_id'))]['location_name'] ?? '-') ?>
</div>
<div class="form-group">
                        <label>Latitude</label>
                        <input type="text" name="latitude" id="latitude" readonly>
                    </div>

                    <div class="form-group">
                        <label>Longitude</label>
                        <input type="text" name="longitude" id="longitude" readonly>
                    </div>

                    <div class="form-group">
                        <button type="button" class="btn-primary" style="width:100%;margin-top:4px;"
                                onclick="fillCurrentLocation()">
                            📍 Use Current Location
                        </button>
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <select name="shop_status" class="status-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="deleted">Deleted</option>
                        </select>
                    </div>
                    <div class="section-title" style="margin-top:12px;">Service Area Boundary</div>

<div style="display:flex; justify-content:space-between; align-items:center;">
    <small style="color:#666;">Click inside polygon to place shop.</small>

    <button type="button"
        onclick="openFullMap()"
        style="padding:6px 10px;border-radius:6px;background:#0b63ce;color:white;border:none;">
        🔍 Open Full Map
    </button>
</div>

<div id="map"
     style="width:100%;height:260px;border-radius:8px;border:1px solid #53086255;margin-top:6px;">
</div>
<div id="geoStatus"
     style="margin-top:6px;font-weight:700;color:#530862;">
</div>

                    <!-- 🚚 DELIVERY SETTINGS SECTION -->
                    <div class="section-title" style="margin-top:12px;">🚚 Delivery & Payment</div>

                    <div class="form-group">
                        <label>Delivery Enabled</label>
                        <select name="delivery_enabled" class="status-select">
                            <option value="1" selected>Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Delivery Radius (km)</label>
                            <input type="number" name="delivery_radius_km" value="5" step="0.5" min="1" max="50">
                        </div>
                        <div class="form-group">
                            <label>Min Order Amount (₹)</label>
                            <input type="number" name="min_order_amount" value="100" step="10" min="0">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Delivery Fee (₹)</label>
                            <input type="number" name="delivery_fee" value="20" step="5" min="0">
                        </div>
                        <div class="form-group">
                            <label>Free Delivery Above (₹)</label>
                            <input type="number" name="free_delivery_above" value="300" step="50" min="0">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label style="font-size:12px;">Accept Online Payment</label>
                            <select name="accept_online_payment" class="status-select">
                                <option value="1" selected>Yes</option>
                                <option value="0">No</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="font-size:12px;">Accept Cash on Delivery</label>
                            <select name="accept_cod" class="status-select">
                                <option value="1" selected>Yes</option>
                                <option value="0">No</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Self Pickup Available</label>
                        <select name="self_pickup_available" class="status-select">
                            <option value="1" selected>Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>

                    <div class="section-title" style="margin-top:12px;">🎨 Branding</div>

                    <div class="form-group">
                        <label>Shop Logo</label>
                        <input type="file" name="shop_logo" accept="image/*">
                    </div>
                    
                    <div class="form-group">
                        <label>Shop Banner</label>
                        <input type="file" name="shop_banner" accept="image/*">
                        <small style="font-size:11px;color:#666;">Recommended: 1200x400px</small>
                    </div>
                </div>

            </div>

            <div class="shop-actions" style="display:flex; justify-content:space-between; align-items:center; margin-top:20px;">
                <button type="button" class="btn-primary" onclick="closeShopForm()" style="background:#777;">
                    ❌ Cancel
                </button>
                <button type="submit" class="btn-primary" style="background:#0b63ce;">
                    ✅ Save Shop
                </button>
            </div>

        </form>
<script>
const latitude  = document.getElementById("latitude");
const longitude = document.getElementById("longitude");

function limitPhoneInput(input) {
    limitDigitInput(input);
}

function limitDigitInput(input) {
    if (!input) {
        return;
    }

    const limit = Number(input.dataset.digitLimit || input.getAttribute('maxlength') || 0);
    let value = input.value.replace(/\D/g, '');

    if (limit > 0) {
        value = value.slice(0, limit);
    }

    input.value = value;
}

function normalizeUppercaseAlphaNumericInput(input) {
    if (!input) {
        return;
    }

    const limit = Number(input.getAttribute('maxlength') || 0);
    let value = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');

    if (limit > 0) {
        value = value.slice(0, limit);
    }

    input.value = value;
}

function isValidPhoneInput(value) {
    return isValidDigits(value, 10);
}

function isValidGmailInput(value) {
    const email = (value || '').trim();
    return email === '' || /^[A-Za-z0-9._%+-]+@gmail\.com$/i.test(email);
}

function isValidDigits(value, length, allowEmpty = false) {
    const digits = (value || '').replace(/\D/g, '');
    if (digits === '') {
        return allowEmpty;
    }

    return digits.length === length;
}

function isValidAlphaNumericLength(value, length, allowEmpty = false) {
    const text = (value || '').trim().toUpperCase();
    if (text === '') {
        return allowEmpty;
    }

    return new RegExp(`^[A-Z0-9]{${length}}$`).test(text);
}

function hasTextLengthBetween(value, min, max, allowEmpty = false) {
    const text = (value || '').trim();
    if (text === '') {
        return allowEmpty;
    }

    return text.length >= min && text.length <= max;
}

function hasMaxLength(value, max, allowEmpty = true) {
    const text = (value || '').trim();
    if (text === '') {
        return allowEmpty;
    }

    return text.length <= max;
}

function isWithinAllowedRange(value, min, max) {
    const numericValue = Number(value);
    return !Number.isNaN(numericValue) && numericValue >= min && numericValue <= max;
}

function getFieldErrorElement(input, create = true) {
    if (!input || !input.parentElement) {
        return null;
    }

    let errorElement = input.parentElement.querySelector(`.field-error[data-error-for="${input.name}"]`);
    if (!errorElement && create) {
        errorElement = document.createElement('div');
        errorElement.className = 'field-error';
        errorElement.dataset.errorFor = input.name;
        input.insertAdjacentElement('afterend', errorElement);
    }

    return errorElement;
}

function clearFieldError(input) {
    if (!input) {
        return;
    }

    const errorElement = getFieldErrorElement(input, false);
    if (errorElement) {
        errorElement.textContent = '';
    }

    input.classList.remove('field-invalid');
    input.removeAttribute('aria-invalid');
}

function setFieldError(input, message) {
    if (!input) {
        return;
    }

    const errorElement = getFieldErrorElement(input, true);
    if (errorElement) {
        errorElement.textContent = message;
    }

    input.classList.add('field-invalid');
    input.setAttribute('aria-invalid', 'true');
}

function clearFormSummary(form) {
    const summary = form ? form.querySelector('[data-form-error]') : null;
    if (summary) {
        summary.textContent = '';
    }
}

function setFormSummary(form, message) {
    const summary = form ? form.querySelector('[data-form-error]') : null;
    if (summary) {
        summary.textContent = message;
    }
}

function clearFormErrors(form) {
    if (!form) {
        return;
    }

    form.querySelectorAll('.field-invalid').forEach((input) => {
        input.classList.remove('field-invalid');
        input.removeAttribute('aria-invalid');
    });

    form.querySelectorAll('.field-error').forEach((errorElement) => {
        errorElement.textContent = '';
    });

    clearFormSummary(form);
}

function normalizeInputValue(input) {
    if (!input) {
        return;
    }

    if (input.matches('[data-digit-limit]')) {
        limitDigitInput(input);
    }

    if (input.dataset.uppercaseInput === '1') {
        normalizeUppercaseAlphaNumericInput(input);
    }
}

function getFieldValidationMessage(input) {
    if (!input) {
        return '';
    }

    const value = input.value || '';

    switch (input.name) {
        case 'shop_name':
        case 'edit_shop_name':
            return hasTextLengthBetween(value, 3, 100) ? '' : 'Shop name must be between 3 and 100 characters.';

        case 'owner_name':
        case 'edit_owner_name':
            return hasTextLengthBetween(value, 3, 60, true) ? '' : 'Owner name must be between 3 and 60 characters.';

        case 'shop_phone':
        case 'edit_shop_phone':
            return isValidPhoneInput(value) ? '' : 'Phone number must be exactly 10 digits.';

        case 'alternate_phone':
        case 'edit_alternate_phone':
            return value.trim() === '' || isValidPhoneInput(value) ? '' : 'Alternate phone number must be exactly 10 digits.';

        case 'shop_email':
        case 'edit_shop_email':
            return isValidGmailInput(value) ? '' : 'Shop email must be a valid @gmail.com address.';

        case 'fssai_number':
        case 'edit_fssai_number':
            return isValidDigits(value, 14, true) ? '' : 'FSSAI number must be exactly 14 digits.';

        case 'gst_number':
        case 'edit_gst_number':
            return isValidAlphaNumericLength(value, 15, true) ? '' : 'GST number must be exactly 15 characters.';

        case 'pan_number':
            return isValidAlphaNumericLength(value, 10, true) ? '' : 'PAN number must be exactly 10 characters.';

        case 'pincode':
        case 'edit_pincode':
            return isValidDigits(value, 6) ? '' : 'Pincode must be exactly 6 digits.';

        case 'street':
        case 'edit_street':
            return hasMaxLength(value, 120, true) ? '' : 'Street must be 120 characters or less.';

        case 'area':
        case 'edit_area':
            return hasMaxLength(value, 120, true) ? '' : 'Area must be 120 characters or less.';

        case 'delivery_radius_km':
            return isWithinAllowedRange(value, 1, 50) ? '' : 'Delivery radius must be between 1 and 50 km.';

        default:
            return '';
    }
}

function isValidatableField(input) {
    return [
        'shop_name',
        'edit_shop_name',
        'owner_name',
        'edit_owner_name',
        'shop_phone',
        'edit_shop_phone',
        'alternate_phone',
        'edit_alternate_phone',
        'shop_email',
        'edit_shop_email',
        'fssai_number',
        'edit_fssai_number',
        'gst_number',
        'edit_gst_number',
        'pan_number',
        'pincode',
        'edit_pincode',
        'street',
        'edit_street',
        'area',
        'edit_area',
        'delivery_radius_km'
    ].includes(input.name);
}

function validateField(input) {
    const message = getFieldValidationMessage(input);

    if (message) {
        setFieldError(input, message);
        return false;
    }

    clearFieldError(input);
    return true;
}

function validateShopForm(form, options = {}) {
    if (!form) {
        return true;
    }

    clearFormSummary(form);

    let firstInvalidField = null;
    const fields = Array.from(form.querySelectorAll('input[name], select[name], textarea[name]'))
        .filter((input) => isValidatableField(input));

    fields.forEach((input) => {
        normalizeInputValue(input);
        if (!validateField(input) && !firstInvalidField) {
            firstInvalidField = input;
        }
    });

    const summaryMessages = [];

    if (firstInvalidField) {
        summaryMessages.push('Please fix the highlighted fields.');
    }

    if (options.requireLocationSelection && !options.locationSelected) {
        summaryMessages.push('Select a location before adding a shop.');
    } else if (options.requireMapPoint && (!latitude.value || !longitude.value)) {
        summaryMessages.push('Select shop location on map before saving.');
    } else if (options.requireMapPoint && latitude.getAttribute('data-valid') !== '1') {
        summaryMessages.push('Selected point is outside service boundary.');
    }

    if (summaryMessages.length > 0) {
        setFormSummary(form, summaryMessages.join(' '));
    }

    if (firstInvalidField) {
        firstInvalidField.focus();
    }

    return summaryMessages.length === 0;
}

function attachInlineValidation(form) {
    if (!form) {
        return;
    }

    const fields = Array.from(form.querySelectorAll('input[name], select[name], textarea[name]'))
        .filter((input) => isValidatableField(input));

    fields.forEach((input) => {
        normalizeInputValue(input);

        input.addEventListener('input', () => {
            normalizeInputValue(input);
            clearFormSummary(form);

            if (input.classList.contains('field-invalid')) {
                validateField(input);
            } else {
                clearFieldError(input);
            }
        });

        input.addEventListener('change', () => {
            normalizeInputValue(input);
            clearFormSummary(form);
            validateField(input);
        });

        input.addEventListener('blur', () => {
            normalizeInputValue(input);
            validateField(input);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const addShopForm = document.getElementById('addShopFormElement');
    const editShopForm = document.getElementById('editShopFormElement');

    attachInlineValidation(addShopForm);
    attachInlineValidation(editShopForm);

    if (addShopForm) {
        addShopForm.addEventListener('submit', function(e) {
            const isValid = validateShopForm(this, {
                requireLocationSelection: true,
                locationSelected: Boolean("<?= $selectedLocation ?>"),
                requireMapPoint: true
            });

            if (!isValid) {
                e.preventDefault();
            }
        });
    }

    if (editShopForm) {
        editShopForm.addEventListener('submit', function(e) {
            if (!validateShopForm(this)) {
                e.preventDefault();
            }
        });
    }
});

</script>
    </div>
</div> <!-- end form wrapper -->

<!-- EXISTING SHOPS SECTION -->
<div id="existingShopsSection" style="display:none;">
<div class="card" style="margin-top:20px;">
        <h3 style="margin-bottom:15px;">Existing Shops</h3>

        <table>
            <tr>
                <th>ID</th>
                <th>Location</th>
                <th>Shop Name</th>
                <th>Category</th>
                <th>Owner</th>
                <th>City</th>
                <th>Phone</th>
                <th>FSSAI Number</th>
                <th>Opening Time</th>
                <th>Closing Time</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>

            <?php if (empty($shops)): ?>
                <tr><td colspan="8" style="text-align:center;">No shops added.</td></tr>
            <?php else: ?>
                <?php foreach ($shops as $s): ?>
                <tr>
                    <td><?= $s['id'] ?></td>
                    <td>
    <?= htmlspecialchars($s['location_name'] ?? '-') ?>
    <?php if (!empty($s['short_code'])): ?>
        <small>(<?= htmlspecialchars($s['short_code']) ?>)</small>
    <?php endif; ?>
</td>
                    <td><?= htmlspecialchars($s['shop_name']) ?></td>
                    <td>
<?php
$cid = $s['id'];
$q = $pdo->query("
    SELECT sc.category_name
    FROM shop_category_link scl
    JOIN shop_categories sc ON sc.id = scl.category_id
    WHERE scl.shop_id = $cid
");
$names = $q->fetchAll(PDO::FETCH_COLUMN);
echo $names ? implode(', ', $names) : "-";
?>
</td>
                    <td><?= htmlspecialchars($s['owner_name'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['city'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['shop_phone'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['fssai_number'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['opening_time'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['closing_time'] ?? '-') ?></td>
                    <td>
                        <?php
                        $st = $s['shop_status'] ?? 'active';
                        $badgeClass = 'badge-active';
                        if ($st === 'inactive') $badgeClass = 'badge-inactive';
                        if ($st === 'deleted')  $badgeClass = 'badge-deleted';
                        ?>
                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars(ucfirst($st)) ?></span>
                    </td>
                    <td>
    <button class="action-btn view-btn"
    onclick="openView(
        <?= $s['id'] ?>,
        '<?= htmlspecialchars($s['shop_name']) ?>',
        '<?= implode(", ", $names) ?>',
        '<?= htmlspecialchars($s['owner_name'] ?? '-') ?>',
        '<?= htmlspecialchars($s['street'] ?? '-') ?>',
        '<?= htmlspecialchars($s['area'] ?? '-') ?>',
        '<?= htmlspecialchars($s['city'] ?? '-') ?>',
        '<?= htmlspecialchars($s['pincode'] ?? '-') ?>',
        '<?= htmlspecialchars($s['shop_phone'] ?? '-') ?>',
        '<?= htmlspecialchars($s['shop_type'] ?? '-') ?>',
        '<?= htmlspecialchars($s['gst_number'] ?? '-') ?>',
        '<?= htmlspecialchars($s['latitude'] ?? '-') ?>',
        '<?= htmlspecialchars($s['longitude'] ?? '-') ?>',
        '<?= htmlspecialchars($s['shop_status'] ?? '-') ?>',
        '<?= htmlspecialchars($s['shop_logo'] ?? '-') ?>',
        '<?= htmlspecialchars($s['fssai_number'] ?? '-') ?>',
        '<?= htmlspecialchars($s['opening_time'] ?? '-') ?>',
        '<?= htmlspecialchars($s['closing_time'] ?? '-') ?>'
    )">View</button>

<button class="action-btn edit-btn"
onclick="openEdit(
    <?= $s['id'] ?>,
    <?= $s['location_id'] ?? 'null' ?>,
    '<?= htmlspecialchars($s['shop_name']) ?>',
    '<?= htmlspecialchars($s['owner_name']) ?>',
    '<?= htmlspecialchars($s['shop_phone']) ?>',
    '<?= htmlspecialchars($s['alternate_phone'] ?? '') ?>',
    '<?= htmlspecialchars($s['shop_email'] ?? '') ?>',
    '<?= htmlspecialchars($s['street']) ?>',
    '<?= htmlspecialchars($s['area']) ?>',
    '<?= htmlspecialchars($s['city']) ?>',
    '<?= htmlspecialchars($s['pincode']) ?>',
    '<?= htmlspecialchars($s['shop_type']) ?>',
    '<?= htmlspecialchars($s['gst_number']) ?>',
    '<?= htmlspecialchars($s['latitude']) ?>',
    '<?= htmlspecialchars($s['longitude']) ?>',
    '<?= htmlspecialchars($s['shop_status']) ?>',
    '<?= htmlspecialchars($s['fssai_number'] ?? '') ?>',
    '<?= htmlspecialchars($s['opening_time'] ?? '') ?>',
    '<?= htmlspecialchars($s['closing_time'] ?? '') ?>'
)">Edit</button>



    <button class="action-btn delete-btn" type="button" onclick="openDeleteModal(<?= $s['id'] ?>)">Delete</button>
</td>

                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>
</div>
</div> <!-- end existing shops section -->

    </div>
</div>

<!-- ===========================
         DELETE CONFIRM MODAL
=========================== -->
<div id="deleteModal" style="display:none;position:fixed;z-index:9999;left:0;top:0;width:100vw;height:100vh;background:rgba(0,0,0,0.3);align-items:center;justify-content:center;">
    <div style="background:#fff;padding:32px 24px;border-radius:10px;box-shadow:0 2px 16px #0002;min-width:320px;max-width:90vw;">
        <h3 style="margin-top:0;">Delete Shop</h3>
        <div style="margin-bottom:18px;">Do you want to backup all shop data before deleting?</div>
        <div style="display:flex;gap:12px;justify-content:flex-end;">
            <button onclick="closeDeleteModal()" style="background:#888;color:#fff;padding:7px 18px;border:none;border-radius:5px;">Cancel</button>
            <form id="deleteDirectForm" method="get" style="display:inline;">
                <input type="hidden" name="delete" id="deleteDirectId">
                <input type="hidden" name="mode" value="direct">
                <button type="submit" style="background:#d32f2f;color:#fff;padding:7px 18px;border:none;border-radius:5px;">Delete Directly</button>
            </form>
            <form id="deleteBackupForm" method="get" style="display:inline;">
                <input type="hidden" name="delete" id="deleteBackupId">
                <input type="hidden" name="mode" value="backup">
                <button type="submit" style="background:#1976d2;color:#fff;padding:7px 18px;border:none;border-radius:5px;">Backup and Delete</button>
            </form>
        </div>
    </div>
</div>

<!-- ===========================
         EDIT MODAL
=========================== -->
<div id="editModal">
    <div class="modal-box">
        <h3>Edit Shop</h3>

        <form method="post" enctype="multipart/form-data" id="editShopFormElement" novalidate>
            <input type="hidden" name="update_shop" value="1">
            <input type="hidden" name="id" id="edit_id">
            <input type="hidden" name="location_id" id="edit_location_id">
            <input type="hidden" name="edit_shop_category_id" id="edit_shop_category_id">
            <div class="form-error-summary" data-form-error></div>

            <div class="form-row">
                <div class="form-group">
                    <label>Shop Name *</label>
                    <input type="text" name="edit_shop_name" id="edit_shop_name" required minlength="3" maxlength="100"
                           title="Enter 3 to 100 characters">
                    <label>FSSAI Number</label>
                    <input type="text" name="edit_fssai_number" id="edit_fssai_number" maxlength="14"
                           inputmode="numeric" pattern="[0-9]{14}" data-digit-limit="14"
                           title="Enter exactly 14 digits" placeholder="14-digit FSSAI number">
                </div>
                <div class="form-group">
    <label>Shop Categories *</label>

    <select id="edit_category_ids" name="edit_category_ids[]" multiple required
            style="width:100%; padding:8px; height:120px; border-radius:6px; border:1px solid #aaa;">
        <?php foreach ($shopCategories as $cat): ?>
            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['category_name']) ?></option>
        <?php endforeach; ?>
    </select>

    <span style="font-size:11px; color:#666;">Hold CTRL (Windows) or CMD (Mac) to select multiple.</span>
</div>

            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Owner Name</label>
                    <input type="text" name="edit_owner_name" id="edit_owner_name" minlength="3" maxlength="60"
                           title="Enter 3 to 60 characters">
                </div>
                <div class="form-group">
                    <label>Phone *</label>
                    <input type="tel" name="edit_shop_phone" id="edit_shop_phone" required
                           maxlength="10" inputmode="numeric" pattern="[0-9]{10}"
                           title="Enter exactly 10 digits" data-digit-limit="10">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Alternate Phone</label>
                    <input type="tel" name="edit_alternate_phone" id="edit_alternate_phone"
                           maxlength="10" inputmode="numeric" pattern="[0-9]{10}"
                           title="Enter exactly 10 digits" data-digit-limit="10">
                </div>
                <div class="form-group">
                    <label>Shop Email (Gmail only)</label>
                    <input type="email" name="edit_shop_email" id="edit_shop_email"
                           placeholder="shop@gmail.com"
                           pattern="[A-Za-z0-9._%+-]+@[Gg][Mm][Aa][Ii][Ll]\.[Cc][Oo][Mm]"
                           title="Enter a valid @gmail.com address" data-gmail-input="1">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Street</label>
                    <input type="text" name="edit_street" id="edit_street" maxlength="120"
                           title="Maximum 120 characters">
                </div>
                <div class="form-group">
                    <label>Area</label>
                    <input type="text" name="edit_area" id="edit_area" maxlength="120"
                           title="Maximum 120 characters">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>City</label>
                    <input type="text" name="edit_city" id="edit_city">
                </div>
                <div class="form-group">
                    <label>Pincode</label>
                    <input type="text" name="edit_pincode" id="edit_pincode" required maxlength="6"
                           inputmode="numeric" pattern="[0-9]{6}" data-digit-limit="6"
                           title="Enter exactly 6 digits">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Shop Type</label>
                    <select name="edit_shop_type" id="edit_shop_type">
                        <option value="">Select Type</option>
                        <option value="Retail">Retail</option>
                        <option value="Wholesale">Wholesale</option>
                        <option value="Distributor">Distributor</option>
                        <option value="Manufacturer">Manufacturer</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>GST Number</label>
                    <input type="text" name="edit_gst_number" id="edit_gst_number" maxlength="15"
                           pattern="[A-Za-z0-9]{15}" title="Enter exactly 15 characters"
                           data-uppercase-input="1" style="text-transform:uppercase;">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Opening Time</label>
                    <div style="display:flex;gap:5px;">
                        <select name="edit_opening_hour" id="edit_opening_hour" style="flex:1;">
                            <option value="">HH</option>
                            <?php for($i=1;$i<=12;$i++): ?>
                                <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                            <?php endfor; ?>
                        </select>
                        <select name="edit_opening_minute" id="edit_opening_minute" style="flex:1;">
                            <option value="">MM</option>
                            <?php for($i=0;$i<60;$i+=5): ?>
                                <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                            <?php endfor; ?>
                        </select>
                        <select name="edit_opening_period" id="edit_opening_period" style="flex:1;">
                            <option value="">--</option>
                            <option value="AM">AM</option>
                            <option value="PM">PM</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Closing Time</label>
                    <div style="display:flex;gap:5px;">
                        <select name="edit_closing_hour" id="edit_closing_hour" style="flex:1;">
                            <option value="">HH</option>
                            <?php for($i=1;$i<=12;$i++): ?>
                                <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                            <?php endfor; ?>
                        </select>
                        <select name="edit_closing_minute" id="edit_closing_minute" style="flex:1;">
                            <option value="">MM</option>
                            <?php for($i=0;$i<60;$i+=5): ?>
                                <option value="<?= str_pad($i,2,'0',STR_PAD_LEFT) ?>"><?= str_pad($i,2,'0',STR_PAD_LEFT) ?></option>
                            <?php endfor; ?>
                        </select>
                        <select name="edit_closing_period" id="edit_closing_period" style="flex:1;">
                            <option value="">--</option>
                            <option value="AM">AM</option>
                            <option value="PM">PM</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Latitude</label>
                    <input type="text" name="edit_latitude" id="edit_latitude">
                </div>
                <div class="form-group">
                    <label>Longitude</label>
                    <input type="text" name="edit_longitude" id="edit_longitude">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Status</label>
                    <select name="edit_shop_status" id="edit_shop_status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="deleted">Deleted</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Shop Logo (optional)</label>
                    <input type="file" name="edit_shop_logo" accept="image/*">
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeEdit()">Cancel</button>
                <button type="submit" class="btn-save">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<!-- ===========================
     VIEW MODAL
=========================== -->
<div id="viewModal" style="
    position:fixed; left:0; top:0; right:0; bottom:0;
    background:rgba(0,0,0,0.5);
    display:none; justify-content:center; align-items:center;
">
    <div style="
        background:white; padding:20px; width:500px;
        border-radius:10px; border:1px solid #53086244;
        max-height:85vh; overflow-y:auto;
    ">
        <h3 style="margin-bottom:10px;">Shop Details</h3>

        <div id="viewContent" style="line-height:1.6; font-size:15px;"></div>

        <div style="text-align:right; margin-top:15px;">
           <button type="button" onclick="closeView()" class="action-btn" style="background:#777;">
    Close
</button>

        </div>
    </div>
</div>

<script>
    function openView(id, name, category, owner, street, area, city, pincode, phone, type, gst, lat, lng, status, logo, fssai, opening_time, closing_time) {

    let fullAddress = `${street}, ${area}, ${city} - ${pincode}`;

    let html = `
        <b>Shop ID:</b> ${id}<br>
        <b>Shop Name:</b> ${name}<br>
        <b>Category:</b> ${category}<br>
        <b>Owner Name:</b> ${owner}<br>
        <b>Address:</b> ${fullAddress}<br><br>

        <b>Phone:</b> ${phone}<br>
        <b>Shop Type:</b> ${type}<br>
        <b>GST Number:</b> ${gst}<br>
        <b>FSSAI Number:</b> ${fssai}<br>
        <b>Opening Time:</b> ${opening_time}<br>
        <b>Closing Time:</b> ${closing_time}<br>

        <b>Latitude:</b> ${lat}<br>
        <b>Longitude:</b> ${lng}<br>
        <b>Status:</b> ${status}<br><br>
    `;

    if (logo && logo !== '-' && logo !== '') {
        html += `<b>Shop Logo:</b><br>
                 <img src="${logo}" style="max-width:120px; border:1px solid #ccc; border-radius:6px;"><br>`;
    }

    document.getElementById("viewContent").innerHTML = html;
    document.getElementById("viewModal").style.display = "flex";
}

// attach autocomplete on load
//setupCategoryAutocomplete('shop_category_name', 'shop_category_id', 'category_suggestions');
//setupCategoryAutocomplete('edit_shop_category_name', 'edit_shop_category_id', 'edit_category_suggestions');

// ===== Location autofill =====
function fillCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Geolocation is not supported.');
        return;
    }
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = pos.coords.latitude.toFixed(6);
            const lng = pos.coords.longitude.toFixed(6);
            const latInput = document.getElementById('latitude');
            const lngInput = document.getElementById('longitude');
            if (latInput) latInput.value = lat;
            if (lngInput) lngInput.value = lng;
        },
        (err) => {
            alert('Unable to fetch location: ' + err.message);
        }
    );
}

// ===== Edit modal fill =====
function openEdit(id, locationId, shopName, owner, phone, alternatePhone, email, street, area, city, pincode,
                  shopType, gst, lat, lng, status, fssai, opening_time, closing_time){

    clearFormErrors(document.getElementById('editShopFormElement'));

    // Fill fields
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_location_id').value = locationId;
    document.getElementById('edit_shop_name').value = shopName;
    document.getElementById('edit_owner_name').value = owner;
    document.getElementById('edit_shop_phone').value = phone;
    document.getElementById('edit_alternate_phone').value = alternatePhone || '';
    document.getElementById('edit_shop_email').value = email || '';
    document.getElementById('edit_street').value = street;
    document.getElementById('edit_area').value = area;
    document.getElementById('edit_city').value = city;
    document.getElementById('edit_pincode').value = pincode;

    document.getElementById('edit_shop_type').value = shopType;
    document.getElementById('edit_gst_number').value = gst;

    limitDigitInput(document.getElementById('edit_shop_phone'));
    limitDigitInput(document.getElementById('edit_alternate_phone'));
    limitDigitInput(document.getElementById('edit_pincode'));
    normalizeUppercaseAlphaNumericInput(document.getElementById('edit_gst_number'));

    document.getElementById('edit_latitude').value = lat;
    document.getElementById('edit_longitude').value = lng;

    document.getElementById('edit_shop_status').value = status;

    // Fill FSSAI number
    if (document.getElementById('edit_fssai_number')) {
        document.getElementById('edit_fssai_number').value = fssai || '';
        limitDigitInput(document.getElementById('edit_fssai_number'));
    }

    // Parse and fill opening time
    if (opening_time && opening_time !== '-') {
        const openParts = opening_time.match(/(\d+):(\d+)\s*(AM|PM)/i);
        if (openParts) {
            document.getElementById('edit_opening_hour').value = openParts[1].padStart(2, '0');
            document.getElementById('edit_opening_minute').value = openParts[2];
            document.getElementById('edit_opening_period').value = openParts[3].toUpperCase();
        }
    }
    
    // Parse and fill closing time
    if (closing_time && closing_time !== '-') {
        const closeParts = closing_time.match(/(\d+):(\d+)\s*(AM|PM)/i);
        if (closeParts) {
            document.getElementById('edit_closing_hour').value = closeParts[1].padStart(2, '0');
            document.getElementById('edit_closing_minute').value = closeParts[2];
            document.getElementById('edit_closing_period').value = closeParts[3].toUpperCase();
        }
    }

    // Reset category multi-select
    let multi = document.getElementById('edit_category_ids');
    for (let i = 0; i < multi.options.length; i++) {
        multi.options[i].selected = false;
    }

    // Load categories via AJAX
    fetch("../../get_shop_categories.php?shop_id=" + id)
        .then(res => res.json())
        .then(catIds => {
            catIds.forEach(cid => {
                let opt = multi.querySelector("option[value='" + cid + "']");
                if (opt) opt.selected = true;
            });
        });

    // Show modal
    document.getElementById('editModal').style.display = 'flex';
}
function closeEdit() {
    clearFormErrors(document.getElementById('editShopFormElement'));
    document.getElementById('editModal').style.display = 'none';
}
function closeView() {
    document.getElementById("viewModal").style.display = "none";
}

</script>

<script>
function toggleAddShopForm() {
    const el = document.getElementById("addShopForm");
    el.style.display = (el.style.display === "none") ? "block" : "none";
}

function toggleExistingShops() {
    const loc = "<?= $selectedLocation ?>";

    if (!loc) {
        alert("Please select a branch first.");
        return;
    }

    // Show existing shops section
    const existingShops = document.getElementById("existingShopsSection");
    existingShops.style.display = "block";
    
    // Hide add shop form
    const addForm = document.getElementById("addShopForm");
    addForm.style.display = "none";
}
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>

<script src="https://cdn.jsdelivr.net/npm/@turf/turf@6/turf.min.js"></script>
<script>
const polygonCoords = <?= json_encode($polygonJson ? json_decode($polygonJson, true) : []) ?>;

const map = L.map('map', {
    attributionControl: false
}).setView([9.50, 78.12], 12);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png')
.addTo(map);

let boundary = null;
let shopMarker = null;

/* Draw polygon */
if (polygonCoords.length) {

    boundary = L.polygon(
        polygonCoords.map(p => [p.lat, p.lng]),
        { weight: 2 }
    ).addTo(map);

    map.fitBounds(boundary.getBounds());
}

/* ===========================
   Place shop marker on map
=========================== */
map.on("click", e => {

    const geoStatus = document.getElementById("geoStatus");

    if (!boundary) {
        alert("Service boundary not created for this location.");
        return;
    }

    // Build valid ring
    let ring = polygonCoords.map(p => [Number(p.lng), Number(p.lat)]);
    ring.push(ring[0]); // close polygon

    const poly  = turf.polygon([ring]);
    const point = turf.point([e.latlng.lng, e.latlng.lat]);

    console.log("Clicked:", point);
    console.log("Polygon Ring:", ring);

    // ❌ outside
    if (!turf.booleanPointInPolygon(point, poly)) {

        geoStatus.style.color = "red";
        geoStatus.innerHTML = "❌ Outside Service Area";

        latitude.value  = "";
        longitude.value = "";

        // mark invalid for form submit
        latitude.setAttribute("data-valid", "0");

        return;
    }

    // 🟢 inside
    geoStatus.style.color = "green";
    geoStatus.innerHTML = "🟢 Inside Service Boundary - Fetching address...";

    if (shopMarker) map.removeLayer(shopMarker);

    shopMarker = L.marker(e.latlng).addTo(map);

    latitude.value  = e.latlng.lat.toFixed(6);
    longitude.value = e.latlng.lng.toFixed(6);

    // mark valid for form submit
    latitude.setAttribute("data-valid", "1");

    // 🌟 AUTO FILL ADDRESS FROM COORDINATES
    autofillAddress(e.latlng.lat, e.latlng.lng);
});

// ===========================
// 🌟 REVERSE GEOCODING FUNCTION
// Auto-fill address fields from lat/lng
// ===========================
async function autofillAddress(lat, lng) {
    
    const geoStatus = document.getElementById("geoStatus");
    
    try {
        
        // 🌐 Nominatim Reverse Geocoding API (Free, No API Key)
        // accept-language=en forces English results (no Tamil script)
        const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&addressdetails=1&accept-language=en`;
        
        const response = await fetch(url, {
            headers: {
                'User-Agent': 'Mahinzo Shop Management System',
                'Accept-Language': 'en'
            }
        });
        
        if (!response.ok) {
            throw new Error('Geocoding failed');
        }
        
        const data = await response.json();
        const addr = data.address || {};
        
        console.log("📍 Geocoded Address (English):", addr);
        
        // Auto-fill form fields
        const buildingInput = document.querySelector("input[name='building_number']");
        const streetInput = document.querySelector("input[name='street']");
        const areaInput = document.querySelector("input[name='area']");
        const landmarkInput = document.querySelector("input[name='landmark']");
        const cityInput = document.querySelector("input[name='city']");
        const districtInput = document.querySelector("input[name='district']");
        const stateInput = document.querySelector("input[name='state']");
        const pincodeInput = document.querySelector("input[name='pincode']");
        
        // Building number (house_number or building)
        if (buildingInput && addr.house_number) {
            buildingInput.value = addr.house_number;
        }
        
        // Street (road, street, or pedestrian)
        if (streetInput) {
            streetInput.value = addr.road || addr.street || addr.pedestrian || '';
        }
        
        // Area (suburb, neighbourhood, or residential)
        if (areaInput) {
            areaInput.value = addr.suburb || addr.neighbourhood || addr.residential || addr.quarter || '';
        }
        
        // Landmark (commercial or building name)
        if (landmarkInput && (addr.shop || addr.commercial || addr.building)) {
            landmarkInput.value = addr.shop || addr.commercial || addr.building || '';
        }
        
        // City (city, town, or village)
        if (cityInput) {
            cityInput.value = addr.city || addr.town || addr.village || addr.municipality || '';
        }
        
        // District (county or state_district)
        if (districtInput) {
            districtInput.value = addr.county || addr.state_district || '';
        }
        
        // State
        if (stateInput) {
            stateInput.value = addr.state || 'Tamil Nadu';
        }
        
        // Pincode (postcode)
        if (pincodeInput) {
            pincodeInput.value = addr.postcode || '';
        }
        
        // Success status
        geoStatus.style.color = "green";
        geoStatus.innerHTML = "✅ Location & Address Detected";
        
    } catch (error) {
        console.error("Geocoding error:", error);
        geoStatus.innerHTML = "⚠️ Location set, but address auto-fill failed. Enter manually.";
    }
}

</script>
<script>
function openShopForm() {

    const loc = "<?= $selectedLocation ?>";

    if (!loc) {
        alert("Select a location first.");
        return;
    }

    // Show add shop form
    const addForm = document.getElementById("addShopForm");
    clearFormErrors(document.getElementById('addShopFormElement'));
    addForm.style.display = "block";
    
    // Hide existing shops section
    const existingShops = document.getElementById("existingShopsSection");
    existingShops.style.display = "none";
}

function closeShopForm() {
    // Hide add shop form
    const addForm = document.getElementById("addShopForm");
    clearFormErrors(document.getElementById('addShopFormElement'));
    addForm.style.display = "none";
    
    // Show existing shops section
    const existingShops = document.getElementById("existingShopsSection");
    existingShops.style.display = "block";
}

function toggleManageShops() {
    const loc = "<?= $selectedLocation ?>";

    if (!loc) {
        alert("Please select a branch first.");
        return;
    }

    // Hide add shop form
    const addForm = document.getElementById("addShopForm");
    addForm.style.display = "none";

    // Toggle existing shops section
    const existingShops = document.getElementById("existingShopsSection");
    if (existingShops.style.display === "none" || existingShops.style.display === "") {
        existingShops.style.display = "block";
    } else {
        existingShops.style.display = "none";
    }
}
</script>
<script>
const locationMap = <?= json_encode($locations) ?>;

function setLocationCenter() {

    const locId = "<?= $selectedLocation ?>";
    if (!locId) return;

    const loc = locationMap.find(l => l.location_id == locId);
    if (!loc || !loc.center_lat || !loc.center_lng) return;

    // Autofill form fields
    latitude.value  = loc.center_lat;
    longitude.value = loc.center_lng;

    // validate center point against polygon (if polygon exists)
    try {
        if (Array.isArray(polygonCoords) && polygonCoords.length && typeof turf !== 'undefined') {
            let ring = polygonCoords.map(p => [Number(p.lng), Number(p.lat)]);
            ring.push(ring[0]);
            const poly  = turf.polygon([ring]);
            const point = turf.point([Number(loc.center_lng), Number(loc.center_lat)]);
            if (turf.booleanPointInPolygon(point, poly)) {
                latitude.setAttribute('data-valid', '1');
            } else {
                latitude.setAttribute('data-valid', '0');
            }
        } else {
            latitude.setAttribute('data-valid', '1');
        }
    } catch (e) {
        latitude.setAttribute('data-valid', '0');
    }

    // Auto-place marker on map
    if (shopMarker) map.removeLayer(shopMarker);

    const pos = [loc.center_lat, loc.center_lng];

    shopMarker = L.marker(pos).addTo(map);
    map.setView(pos, 14);
}
setLocationCenter();
</script>
<div id="fullMapModal"
     style="position:fixed;left:0;top:0;right:0;bottom:0;
            background:rgba(0,0,0,0.6);
            display:none;justify-content:center;align-items:center;
            z-index:99999;">

<div style="background:white;width:92%;height:88%;
            border-radius:10px;padding:10px;display:flex;flex-direction:column;">

    <div style="display:flex;justify-content:space-between;align-items:center;">
        <h3 style="margin:0;">Select Shop Location</h3>

        <button onclick="closeFullMap()"
                style="padding:6px 10px;background:#777;color:white;border:none;border-radius:6px;">
            ✕ Close
        </button>
    </div>

    <div id="fullMap"
         style="flex:1;margin-top:8px;border-radius:8px;border:1px solid #53086255;">
    </div>

</div>
</div>
<script>
    let fullMap = null;
let fullMarker = null;

function openFullMap() {

    document.getElementById("fullMapModal").style.display = "flex";

    setTimeout(() => {

        if (!fullMap) {

            fullMap = L.map("fullMap", { attributionControl:false });

            L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png")
            .addTo(fullMap);

            // draw polygon
            if (polygonCoords.length) {
                const poly = L.polygon(
                    polygonCoords.map(p => [p.lat, p.lng]),
                    { weight:2 }
                ).addTo(fullMap);

                fullMap.fitBounds(poly.getBounds());
            }

            // click to place marker
            fullMap.on("click", e => {

                const point = turf.point([e.latlng.lng, e.latlng.lat]);
                // Convert polygon → [lng, lat] and CLOSE the ring
let ring = polygonCoords.map(p => [Number(p.lng), Number(p.lat)]);

// Add first point again at end (mandatory)
ring.push(ring[0]);

const poly = turf.polygon([ring]);


                if (!turf.booleanPointInPolygon(point, poly)) {
                    document.getElementById("geoStatus").innerHTML =
    "❌ Outside Service Area";
                    // mark invalid for form submit
                    document.getElementById("latitude").setAttribute("data-valid", "0");
                    return;
                }

                if (fullMarker) fullMap.removeLayer(fullMarker);

                fullMarker = L.marker(e.latlng).addTo(fullMap);

                // sync to small map + form fields
                latitude.value  = e.latlng.lat;
                longitude.value = e.latlng.lng;

                // mark valid for form submit
                document.getElementById("latitude").setAttribute("data-valid", "1");

                if (shopMarker) map.removeLayer(shopMarker);
                shopMarker = L.marker(e.latlng).addTo(map);
                map.setView(e.latlng, 15);

                // 🌟 AUTO FILL ADDRESS FROM FULL MAP TOO
                autofillAddress(e.latlng.lat, e.latlng.lng);

                alert("Location selected and address auto-filled!");
            });
        }

        fullMap.invalidateSize();

    }, 300);
}

function closeFullMap() {

    document.getElementById("fullMapModal").style.display = "none";
}

    </script>

<?php include __DIR__ . '/../location/footer.php'; ?>
