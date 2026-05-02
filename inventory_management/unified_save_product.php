<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: add_product.php");
    exit;
}

$pdo->beginTransaction();

try {
    /* -------------------------------------------------
       CHECK EDIT MODE
    -------------------------------------------------*/
    $edit_id = isset($_POST['edit_id']) ? intval($_POST['edit_id']) : 0;
    $isEditMode = ($edit_id > 0);
    
    /* -------------------------------------------------
       GET BASIC INFO
    -------------------------------------------------*/
    $shop_id   = intval($_POST['shop_id'] ?? 0);
    $shop_name = trim($_POST['shop_name'] ?? '');
    $location_id = intval($_POST['location_id'] ?? 0);
    
    // Get MAIN category directly from form (more reliable than DB lookup)
    // category_name hidden field has the main category text
    $category = strtolower(trim($_POST['category_name'] ?? 'grocery'));
    
    // Fallback: try to get from category_id if category_name is empty
    if (empty($category) || $category === 'grocery') {
        $category_id = intval($_POST['category_id'] ?? 0);
        if ($category_id > 0) {
            $stmt = $pdo->prepare("SELECT shop_type FROM categories WHERE id = ? LIMIT 1");
            $stmt->execute([$category_id]);
            $category = strtolower(trim($stmt->fetchColumn() ?: 'grocery'));
        }
    }
    
    if ($shop_name === '' && $shop_id > 0) {
        $stmt = $pdo->prepare("SELECT shop_name FROM shops WHERE id = ?");
        $stmt->execute([$shop_id]);
        $shop_name = $stmt->fetchColumn() ?: '';
    }
    
    if (empty($location_id) && $shop_id > 0) {
        $stmt = $pdo->prepare("SELECT location_id FROM shops WHERE id = ?");
        $stmt->execute([$shop_id]);
        $location_id = $stmt->fetchColumn() ?: 0;
    }
    
    $location_name = '';
    if ($location_id) {
        $stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ?");
        $stmt->execute([$location_id]);
        $location_name = $stmt->fetchColumn() ?: '';
    }
    
    /* -------------------------------------------------
       AUTOMATIC TABLE DETECTION - No manual mapping!
    -------------------------------------------------*/
    function shop_table_slug($str) {
        return preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($str))));
    }
    
    $shop_slug = shop_table_slug($shop_name);
    $location_slug = shop_table_slug($location_name);
    $category_slug = shop_table_slug($category);
    $prefix = trim(($location_slug ? $location_slug . '_' : '') . $shop_slug, '_');
    
    // Auto-detect base tables for this category
    $baseProductsTable = $category_slug . '_products';
    $baseVariantsTable = $category_slug . '_variants';
    
    // Generate shop-specific table names
    $productsTable = $prefix . '_' . $baseProductsTable;
    if (!preg_match('/^[a-z]/', $productsTable)) $productsTable = 's_' . $productsTable;
    
    $variantsTable = null;
    // Check if variants table exists for this category
    try {
        $checkVariants = $pdo->query("SHOW TABLES LIKE '" . $prefix . "_" . $baseVariantsTable . "'");
        if ($checkVariants->rowCount() > 0) {
            $variantsTable = $prefix . '_' . $baseVariantsTable;
            if (!preg_match('/^[a-z]/', $variantsTable)) $variantsTable = 's_' . $variantsTable;
        }
    } catch (Exception $e) {
        // Variants table doesn't exist, that's okay
    }
    
    /* -------------------------------------------------
       GET EXISTING COLUMNS FROM TABLE
    -------------------------------------------------*/
    $tableColumns = [];
    $stmt = $pdo->query("SHOW COLUMNS FROM `$productsTable`");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $tableColumns[] = $row['Field'];
    }
    
    $variantColumns = [];
    if ($variantsTable) {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$variantsTable`");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $variantColumns[] = $row['Field'];
        }
    }
    
    /* -------------------------------------------------
       INSERT PRODUCT (ONLY MATCHING COLUMNS)
    -------------------------------------------------*/
    $productData = [];
    
    // Map common fields
    $fieldMap = [
        'product_name' => 'name',
        'name' => 'name',
        'product_master_id' => 'product_master_id',
        'shop_id' => 'shop_id',
        'shop_name' => 'shop_name',
        'category_name' => 'category_name',
        'sub_category_name' => 'sub_category_name',
        'unit_type' => 'unit_type',
        'product_type' => 'product_type',
        'whole_weight' => 'whole_weight',
        'whole_weight_unit' => 'whole_weight_unit',
        'whole_weight_amount' => 'whole_weight_amount',
        'expiry_type' => 'expiry_type',
        'best_before_months' => 'best_before_months'
    ];
    
    // Add POST data that matches table columns
    foreach ($_POST as $key => $value) {
        // Skip arrays and system fields
        if (is_array($value) || in_array($key, ['form_token', 'category_mode'])) continue;
        
        // Check if column exists in table (exact match or mapped name)
        $columnName = $fieldMap[$key] ?? $key;
        if (in_array($columnName, $tableColumns)) {
            $productData[$columnName] = $value;
        }
    }
    
    // Ensure required fields
    if (isset($_POST['product_name']) && in_array('name', $tableColumns)) {
        $productData['name'] = trim($_POST['product_name']);
    }
    if (isset($_POST['product_master_id']) && in_array('product_master_id', $tableColumns)) {
        $productData['product_master_id'] = intval($_POST['product_master_id']);
    }

    $productMasterId = isset($_POST['product_master_id']) ? intval($_POST['product_master_id']) : 0;
    $productName = trim($_POST['product_name'] ?? '');
    $tamilName = trim($_POST['tamil_name'] ?? '');
    $subCategoryName = trim($_POST['sub_category_name'] ?? '');
    
    /* -------------------------------------------------
       CREATE OR UPDATE PRODUCT_MASTER ENTRY
    -------------------------------------------------*/
    if ($productName !== '') {
        // Generate product_key for searching/linking
        $productKey = strtolower(preg_replace('/[^a-z0-9]/', '_', $productName));
        
        // Check if product_master entry exists
        if ($productMasterId > 0) {
            // Existing product_master - update it
            $checkStmt = $pdo->prepare("SELECT id FROM product_master WHERE id = ?");
            $checkStmt->execute([$productMasterId]);
            if (!$checkStmt->fetch()) {
                $productMasterId = 0; // ID doesn't exist, create new one
            }
        }
        
        if ($productMasterId == 0) {
            // No product_master_id provided, search by product_key or display_name
            $searchStmt = $pdo->prepare("
                SELECT id FROM product_master 
                WHERE product_key = ? OR LOWER(display_name) = LOWER(?)
                LIMIT 1
            ");
            $searchStmt->execute([$productKey, $productName]);
            $existing = $searchStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $productMasterId = $existing['id'];
            }
        }
        
        // Handle image upload for product_master
        $imagePath = null;
        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../location/uploads/products/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            
            $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $filename = uniqid() . '_' . time() . '.' . $extension;
            $uploadPath = $uploadDir . $filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                $imagePath = 'mahinzo/location/uploads/products/' . $filename;
            }
        }
        
        // Prepare product_master data
        $pmData = [
            'product_key' => $productKey,
            'display_name' => $productName,
            'status' => 'Active'
        ];
        
        // Check if category and sub_category columns exist in product_master
        try {
            $pmColumns = $pdo->query("SHOW COLUMNS FROM product_master")->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('category', $pmColumns)) {
                $pmData['category'] = $category;
            }
            if (in_array('sub_category', $pmColumns) && $subCategoryName !== '') {
                $pmData['sub_category'] = $subCategoryName;
            }
        } catch (Exception $e) {
            // Ignore if columns don't exist
        }
        
        if ($tamilName !== '') {
            $pmData['tamil_name'] = $tamilName;
        }
        
        if ($imagePath !== null) {
            $pmData['image_path'] = $imagePath;
        }
        
        // Add other fields if provided
        if (isset($_POST['brand']) && trim($_POST['brand']) !== '') {
            $pmData['brand'] = trim($_POST['brand']);
        }
        if (isset($_POST['description']) && trim($_POST['description']) !== '') {
            $pmData['description'] = trim($_POST['description']);
        }
        if (isset($_POST['tags']) && trim($_POST['tags']) !== '') {
            $pmData['tags'] = trim($_POST['tags']);
        }
        
        // Insert or Update product_master
        if ($productMasterId > 0) {
            // UPDATE existing product_master
            $updateFields = [];
            foreach ($pmData as $field => $value) {
                if ($field === 'product_key') continue; // Don't update product_key
                if ($field === 'image_path' && $imagePath === null) continue; // Only update image if new one uploaded
                $updateFields[] = "`$field` = ?";
            }
            
            if (!empty($updateFields)) {
                $updateSql = "UPDATE product_master SET " . implode(', ', $updateFields) . " WHERE id = ?";
                $updateStmt = $pdo->prepare($updateSql);
                $updateValues = [];
                foreach ($pmData as $field => $value) {
                    if ($field === 'product_key') continue;
                    if ($field === 'image_path' && $imagePath === null) continue;
                    $updateValues[] = $value;
                }
                $updateValues[] = $productMasterId;
                $updateStmt->execute($updateValues);
            }
        } else {
            // INSERT new product_master
            $insertFields = array_keys($pmData);
            $insertPlaceholders = array_fill(0, count($insertFields), '?');
            
            $insertSql = "INSERT INTO product_master (`" . implode('`, `', $insertFields) . "`) 
                         VALUES (" . implode(', ', $insertPlaceholders) . ")";
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute(array_values($pmData));
            
            $productMasterId = $pdo->lastInsertId();
        }
    }
    
    // Now ensure productData has the correct product_master_id
    if ($productMasterId > 0 && in_array('product_master_id', $tableColumns)) {
        $productData['product_master_id'] = $productMasterId;
    }
    
    // Handle image upload for shop-specific table (if needed)
    if (!empty($_FILES['image']['name']) && in_array('image', $tableColumns)) {
        $uploadDir = __DIR__ . '/../location/uploads/products/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        
        $filename = uniqid() . '_' . basename($_FILES['image']['name']);
        $uploadPath = $uploadDir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
            $productData['image'] = 'mahinzo/location/uploads/products/' . $filename;
        }
    }
    
    // Build INSERT or UPDATE query for product
    if ($isEditMode) {
        // UPDATE existing product
        $setClauses = [];
        foreach (array_keys($productData) as $col) {
            $setClauses[] = "`$col` = ?";
        }
        $sql = "UPDATE `$productsTable` SET " . implode(', ', $setClauses) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $values = array_values($productData);
        $values[] = $edit_id; // Add WHERE id parameter
        $stmt->execute($values);
        $productId = $edit_id; // Use existing ID
    } else {
        // INSERT new product
        $columns = array_keys($productData);
        $placeholders = array_fill(0, count($columns), '?');
        
        $sql = "INSERT INTO `$productsTable` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($productData));
        
        $productId = $pdo->lastInsertId();
    }
    
    /* -------------------------------------------------
       INSERT/UPDATE VARIANTS
    -------------------------------------------------*/
    // If edit mode, delete existing variants first
    if ($isEditMode && $variantsTable) {
        $pdo->prepare("DELETE FROM `$variantsTable` WHERE product_id = ?")->execute([$productId]);
    }
    
    if ($variantsTable && isset($_POST['variant_name']) && is_array($_POST['variant_name'])) {
        $variantCount = count($_POST['variant_name']);
        // Fields to round to 0 decimals
        $roundFields = ['mrp', 'purchase_price', 'expense_amt', 'margin_amt', 'selling_price', 'gst_amt', 'final_selling_price', 'offer_price'];
        for ($i = 0; $i < $variantCount; $i++) {
            // Round price/amount fields before saving
            foreach ($roundFields as $field) {
                if (isset($_POST[$field][$i])) {
                    $_POST[$field][$i] = round(floatval($_POST[$field][$i]), 0);
                }
            }

            $variantData = [];
            // Map variant fields that exist in the table
            $variantFieldMap = [
                'variant_name' => 'variant_name',
                'mrp' => 'mrp',
                'purchase_price' => 'purchase_price',
                'expense_percent' => 'expense_percent',
                'expense_amt' => 'expense_amt',
                'margin_percent' => 'margin_percent',
                'margin_amt' => 'margin_amt',
                'selling_price' => 'selling_price',
                'gst' => 'gst_percent',  // Map to 'gst_percent' column in DB
                'gst_amt' => 'gst_amt',
                'final_selling_price' => 'final_selling_price',
                'offer_price' => 'offer_price',
                'offer_percent' => 'offer_percent',
                'quantity' => 'quantity',
                'variant_mfd' => 'mfd',  // Map to 'mfd' column
                'variant_exp' => 'exp',  // Map to 'exp' column
                'barcode' => 'barcode',
                'batch_no' => 'batch_no'
            ];

            // Add product_id (all variant tables use 'product_id')
            if (in_array('product_id', $variantColumns)) {
                $variantData['product_id'] = $productId;
            }

            if ($productMasterId > 0 && in_array('product_master_id', $variantColumns)) {
                $variantData['product_master_id'] = $productMasterId;
            }

            if ($productName !== '') {
                if (in_array('product_name', $variantColumns)) {
                    $variantData['product_name'] = $productName;
                } elseif (in_array('name', $variantColumns)) {
                    $variantData['name'] = $productName;
                }
            }

            // Add variant fields that exist in table
            foreach ($variantFieldMap as $postKey => $columnName) {
                if (isset($_POST[$postKey][$i]) && in_array($columnName, $variantColumns)) {
                    $value = $_POST[$postKey][$i];
                    // Convert empty strings to null for date fields
                    if (($postKey === 'variant_mfd' || $postKey === 'variant_exp') && empty($value)) {
                        $value = null;
                    }
                    $variantData[$columnName] = $value;
                }
            }

            // Skip empty variants - but only if variant_name is truly empty
            if (!isset($variantData['variant_name']) || trim($variantData['variant_name']) === '') {
                continue;
            }

            // Build and execute INSERT
            if (!empty($variantData)) {
                $cols = array_keys($variantData);
                $placeholders = array_fill(0, count($cols), '?');

                $sql = "INSERT INTO `$variantsTable` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', $placeholders) . ")";
                $pdo->prepare($sql)->execute(array_values($variantData));
            }
        }
    }
    
    // Handle add-ons for hotel/snacks categories
    $addonsTable = $prefix . '_' . $category_slug . '_addons';
    $isHotelSnacks = (strpos($category_slug, 'hotel') !== false || strpos($category_slug, 'hotels') !== false || strpos($category_slug, 'snack') !== false || strpos($category_slug, 'snacks') !== false);
    if ($isHotelSnacks && isset($_POST['addon_name']) && is_array($_POST['addon_name'])) {
        // Check if add-ons table exists
        $checkAddons = $pdo->query("SHOW TABLES LIKE '" . $addonsTable . "'");
        if ($checkAddons->rowCount() > 0) {
            $addonCount = count($_POST['addon_name']);
            for ($i = 0; $i < $addonCount; $i++) {
                $addonName = trim($_POST['addon_name'][$i] ?? '');
                $addonPrice = floatval($_POST['addon_price'][$i] ?? 0);
                if ($addonName === '') continue;
                $stmt = $pdo->prepare("INSERT INTO `$addonsTable` (product_id, addon_name, addon_price, is_active) VALUES (?, ?, ?, 1)");
                $stmt->execute([$productId, $addonName, $addonPrice]);
            }
        }
    }
    
    $pdo->commit();
    
    // Redirect to unified inventory with subcategory
    $msg = $isEditMode ? 'Product updated successfully' : 'Product added successfully';
    $subcategory = isset($_POST['sub_category_name']) ? urlencode($_POST['sub_category_name']) : '';
    $redirectUrl = "unified_inventory.php?location_id=$location_id&shop_id=$shop_id&category=$category&msg=$msg";
    if ($subcategory !== '') {
        $redirectUrl .= "&subcategory=$subcategory";
    }
    header("Location: $redirectUrl");
    exit;
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("Error: " . $e->getMessage());
}
