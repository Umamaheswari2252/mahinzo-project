<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../location/header.php';

$success = $error = "";

/* =============================
   CREATE UPLOADS DIRECTORY IF NOT EXISTS
============================= */
$uploadDir = __DIR__ . '/../uploads/banners/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

/* =============================
   ADD BANNER (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_banner'])) {
    
    $banner_title = trim($_POST['banner_title'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $display_order = (int)($_POST['display_order'] ?? 0);
    $link_url = trim($_POST['link_url'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Validation
    if ($banner_title === '') {
        $error = "Banner title is required.";
    } elseif ($start_date === '' || $end_date === '') {
        $error = "Start date and end date are required.";
    } elseif (strtotime($end_date) < strtotime($start_date)) {
        $error = "End date must be after start date.";
    } elseif (!isset($_FILES['banner_image']) || $_FILES['banner_image']['error'] !== UPLOAD_ERR_OK) {
        $error = "Banner image is required.";
    } else {
        // Handle image upload
        $file = $_FILES['banner_image'];
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) {
            $error = "Only JPG, PNG, GIF, WEBP images are allowed.";
        } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB max
            $error = "Image size must be less than 5MB.";
        } else {
            // Generate unique filename
            $filename = 'banner_' . time() . '_' . uniqid() . '.' . $ext;
            $targetPath = $uploadDir . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                // Insert into database
                $relativePath = 'uploads/banners/' . $filename;
                
                $stmt = $pdo->prepare("
                    INSERT INTO banners 
                    (banner_title, banner_image_path, start_date, end_date, is_active, display_order, link_url, description)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                if ($stmt->execute([$banner_title, $relativePath, $start_date, $end_date, $is_active, $display_order, $link_url, $description])) {
                    $success = "Banner added successfully!";
                } else {
                    $error = "Failed to save banner to database.";
                    unlink($targetPath); // Remove uploaded file
                }
            } else {
                $error = "Failed to upload image.";
            }
        }
    }
}

/* =============================
   EDIT BANNER (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_banner'])) {
    
    $edit_id = (int)$_POST['edit_id'];
    $banner_title = trim($_POST['edit_banner_title'] ?? '');
    $start_date = $_POST['edit_start_date'] ?? '';
    $end_date = $_POST['edit_end_date'] ?? '';
    $is_active = isset($_POST['edit_is_active']) ? 1 : 0;
    $display_order = (int)($_POST['edit_display_order'] ?? 0);
    $link_url = trim($_POST['edit_link_url'] ?? '');
    $description = trim($_POST['edit_description'] ?? '');
    
    // Validation
    if ($banner_title === '') {
        $error = "Banner title is required.";
    } elseif ($start_date === '' || $end_date === '') {
        $error = "Start date and end date are required.";
    } elseif (strtotime($end_date) < strtotime($start_date)) {
        $error = "End date must be after start date.";
    } else {
        // Check if new image is uploaded
        if (isset($_FILES['edit_banner_image']) && $_FILES['edit_banner_image']['error'] === UPLOAD_ERR_OK) {
            // Handle new image upload
            $file = $_FILES['edit_banner_image'];
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if (!in_array($ext, $allowed)) {
                $error = "Only JPG, PNG, GIF, WEBP images are allowed.";
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $error = "Image size must be less than 5MB.";
            } else {
                // Get old image path
                $oldStmt = $pdo->prepare("SELECT banner_image_path FROM banners WHERE id = ?");
                $oldStmt->execute([$edit_id]);
                $oldImage = $oldStmt->fetchColumn();
                
                // Generate unique filename
                $filename = 'banner_' . time() . '_' . uniqid() . '.' . $ext;
                $targetPath = $uploadDir . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    $relativePath = 'uploads/banners/' . $filename;
                    
                    // Update with new image
                    $stmt = $pdo->prepare("
                        UPDATE banners 
                        SET banner_title = ?, banner_image_path = ?, start_date = ?, end_date = ?, 
                            is_active = ?, display_order = ?, link_url = ?, description = ?
                        WHERE id = ?
                    ");
                    
                    if ($stmt->execute([$banner_title, $relativePath, $start_date, $end_date, $is_active, $display_order, $link_url, $description, $edit_id])) {
                        // Delete old image
                        $oldImagePath = __DIR__ . '/../' . $oldImage;
                        if (file_exists($oldImagePath)) {
                            unlink($oldImagePath);
                        }
                        $success = "Banner updated successfully!";
                    } else {
                        $error = "Failed to update banner.";
                    }
                } else {
                    $error = "Failed to upload new image.";
                }
            }
        } else {
            // Update without changing image
            $stmt = $pdo->prepare("
                UPDATE banners 
                SET banner_title = ?, start_date = ?, end_date = ?, 
                    is_active = ?, display_order = ?, link_url = ?, description = ?
                WHERE id = ?
            ");
            
            if ($stmt->execute([$banner_title, $start_date, $end_date, $is_active, $display_order, $link_url, $description, $edit_id])) {
                $success = "Banner updated successfully!";
            } else {
                $error = "Failed to update banner.";
            }
        }
    }
}

/* =============================
   DELETE BANNER
============================= */
if (isset($_GET['delete_id'])) {
    $deleteId = (int)$_GET['delete_id'];
    
    // Get image path before deleting
    $stmt = $pdo->prepare("SELECT banner_image_path FROM banners WHERE id = ?");
    $stmt->execute([$deleteId]);
    $banner = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($banner) {
        // Delete from database
        $deleteStmt = $pdo->prepare("DELETE FROM banners WHERE id = ?");
        if ($deleteStmt->execute([$deleteId])) {
            // Delete image file
            $imagePath = __DIR__ . '/../' . $banner['banner_image_path'];
            if (file_exists($imagePath)) {
                unlink($imagePath);
            }
            $success = "Banner deleted successfully!";
        } else {
            $error = "Failed to delete banner.";
        }
    }
}

/* =============================
   TOGGLE ACTIVE STATUS
============================= */
if (isset($_GET['toggle_id'])) {
    $toggleId = (int)$_GET['toggle_id'];
    
    $stmt = $pdo->prepare("UPDATE banners SET is_active = NOT is_active WHERE id = ?");
    if ($stmt->execute([$toggleId])) {
        $success = "Banner status updated!";
    }
}

/* =============================
   FETCH ALL BANNERS WITH SEARCH/FILTER
============================= */
$searchQuery = $_GET['search'] ?? '';
$filterStatus = $_GET['status'] ?? '';

$sql = "SELECT * FROM banners WHERE 1=1";
$params = [];

// Search by title
if ($searchQuery !== '') {
    $sql .= " AND banner_title LIKE ?";
    $params[] = '%' . $searchQuery . '%';
}

// Filter by status
if ($filterStatus === 'active') {
    $sql .= " AND is_active = 1";
} elseif ($filterStatus === 'inactive') {
    $sql .= " AND is_active = 0";
}

$sql .= " ORDER BY display_order ASC, created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$banners = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Banners - Mahinzo</title>
    
    <style>
        body {
            font-family: 'Times New Roman', Times, serif;
            background: #f4f6f9;
            margin: 0;
            padding: 20px;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .page-header {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color: white;
            padding: 20px 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .page-header h1 {
            margin: 0;
            font-size: 28px;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .card h2 {
            color: #670a6eff;
            margin-top: 0;
            margin-bottom: 25px;
            font-size: 22px;
            border-bottom: 3px solid #670a6eff;
            padding-bottom: 10px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
            font-size: 15px;
        }
        
        .form-group input[type="text"],
        .form-group input[type="date"],
        .form-group input[type="number"],
        .form-group input[type="file"],
        .form-group textarea,
        .form-group select {
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 15px;
            font-family: 'Times New Roman', Times, serif;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #670a6eff;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Times New Roman', Times, serif;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(103, 10, 110, 0.4);
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
            padding: 8px 16px;
            font-size: 14px;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
            padding: 8px 16px;
            font-size: 14px;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #333;
            padding: 8px 16px;
            font-size: 14px;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .btn-info {
            background: #17a2b8;
            color: white;
            padding: 8px 16px;
            font-size: 14px;
        }
        
        .btn-info:hover {
            background: #138496;
        }
        
        .banner-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        .banner-table th {
            background: #670a6eff;
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        
        .banner-table td {
            padding: 15px;
            border-bottom: 1px solid #ddd;
        }
        
        .banner-table tr:hover {
            background: #f8f9fa;
        }
        
        .banner-thumb {
            width: 150px;
            height: 80px;
            object-fit: cover;
            border-radius: 6px;
            border: 2px solid #ddd;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #670a6eff;
            text-decoration: none;
            font-weight: 600;
            font-size: 16px;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        /* Search Bar */
        .search-bar {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .search-form {
            display: flex;
            gap: 15px;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        
        .search-input {
            flex: 1;
            min-width: 250px;
        }
        
        .search-input input,
        .search-input select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 15px;
        }
        
        .search-input label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }
        
        /* Edit Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 10000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            overflow-y: auto;
        }
        
        .modal-content {
            background: white;
            margin: 50px auto;
            padding: 30px;
            border-radius: 12px;
            max-width: 800px;
            width: 90%;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #670a6eff;
        }
        
        .modal-header h2 {
            margin: 0;
            color: #670a6eff;
        }
        
        .close-modal {
            font-size: 32px;
            font-weight: bold;
            color: #999;
            cursor: pointer;
            line-height: 1;
            border: none;
            background: none;
        }
        
        .close-modal:hover {
            color: #333;
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .banner-table {
                font-size: 14px;
            }
            
            .banner-table th,
            .banner-table td {
                padding: 10px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

<div class="container">
    
    <a href="shop_management_dashboard.php" class="back-link">← Back to Dashboard</a>
    
    <div class="page-header">
        <h1>🎨 Manage Frontend Banners</h1>
    </div>
    
    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <!-- ADD BANNER FORM -->
    <div class="card">
        <h2>➕ Add New Banner</h2>
        
        <form method="POST" enctype="multipart/form-data">
            <div class="form-grid">
                
                <div class="form-group">
                    <label for="banner_title">Banner Title *</label>
                    <input type="text" id="banner_title" name="banner_title" required>
                </div>
                
                <div class="form-group">
                    <label for="banner_image">Banner Image * (JPG, PNG, GIF, WEBP - Max 5MB)</label>
                    <input type="file" id="banner_image" name="banner_image" accept="image/*" required>
                </div>
                
                <div class="form-group">
                    <label for="start_date">Start Date *</label>
                    <input type="date" id="start_date" name="start_date" required value="<?= date('Y-m-d') ?>">
                </div>
                
                <div class="form-group">
                    <label for="end_date">End Date *</label>
                    <input type="date" id="end_date" name="end_date" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                </div>
                
                <div class="form-group">
                    <label for="display_order">Display Order</label>
                    <input type="number" id="display_order" name="display_order" min="0" value="0">
                </div>
                
                <div class="form-group">
                    <label for="link_url">Link URL (Optional)</label>
                    <input type="text" id="link_url" name="link_url" placeholder="https://example.com">
                </div>
                
            </div>
            
            <div class="form-group">
                <label for="description">Description (Optional)</label>
                <textarea id="description" name="description" placeholder="Banner description..."></textarea>
            </div>
            
            <div class="form-group">
                <div class="checkbox-group">
                    <input type="checkbox" id="is_active" name="is_active" checked>
                    <label for="is_active">Active (Show on frontend)</label>
                </div>
            </div>
            
            <button type="submit" name="add_banner" class="btn btn-primary">
                ➕ Add Banner
            </button>
        </form>
    </div>
    
    <!-- EXISTING BANNERS -->
    <div class="card">
        <h2>📋 Existing Banners (<?= count($banners) ?>)</h2>
        
        <!-- SEARCH BAR -->
        <div class="search-bar">
            <form method="GET" class="search-form">
                <div class="search-input">
                    <label for="search">🔍 Search by Title</label>
                    <input type="text" id="search" name="search" 
                           placeholder="Enter banner title..." 
                           value="<?= htmlspecialchars($searchQuery) ?>">
                </div>
                
                <div class="search-input" style="min-width: 180px;">
                    <label for="status">Filter by Status</label>
                    <select id="status" name="status">
                        <option value="">All Banners</option>
                        <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>Active Only</option>
                        <option value="inactive" <?= $filterStatus === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary" style="align-self: flex-end;">
                    🔍 Search
                </button>
                
                <?php if ($searchQuery !== '' || $filterStatus !== ''): ?>
                    <a href="manage_banners.php" class="btn btn-warning" style="align-self: flex-end;">
                        ✖ Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>
        
        <?php if (empty($banners)): ?>
            <p style="text-align: center; color: #999; padding: 40px 0;">
                No banners found. Add your first banner above!
            </p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table class="banner-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Preview</th>
                            <th>Title</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Order</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($banners as $banner): ?>
                            <tr>
                                <td><?= $banner['id'] ?></td>
                                <td>
                                    <img src="<?php echo BASE_PATH; ?><?= htmlspecialchars($banner['banner_image_path']) ?>" 
                                         alt="<?= htmlspecialchars($banner['banner_title']) ?>"
                                         class="banner-thumb">
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($banner['banner_title']) ?></strong>
                                    <?php if ($banner['link_url']): ?>
                                        <br><small>🔗 <?= htmlspecialchars($banner['link_url']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('M d, Y', strtotime($banner['start_date'])) ?></td>
                                <td><?= date('M d, Y', strtotime($banner['end_date'])) ?></td>
                                <td><?= $banner['display_order'] ?></td>
                                <td>
                                    <span class="status-badge <?= $banner['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $banner['is_active'] ? '✓ Active' : '✗ Inactive' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button onclick="openEditModal(<?= $banner['id'] ?>)" class="btn btn-info">
                                            ✏️ Edit
                                        </button>
                                        
                                        <a href="?toggle_id=<?= $banner['id'] ?>" 
                                           class="btn <?= $banner['is_active'] ? 'btn-warning' : 'btn-success' ?>"
                                           onclick="return confirm('Toggle banner status?')">
                                            <?= $banner['is_active'] ? '⏸ Deactivate' : '▶ Activate' ?>
                                        </a>
                                        
                                        <a href="?delete_id=<?= $banner['id'] ?>" 
                                           class="btn btn-danger"
                                           onclick="return confirm('Delete this banner permanently?')">
                                            🗑 Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        
    </div>
    
</div>

<!-- EDIT MODAL -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>✏️ Edit Banner</h2>
            <button class="close-modal" onclick="closeEditModal()">&times;</button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" id="editForm">
            <input type="hidden" name="edit_id" id="edit_id">
            
            <div class="form-grid">
                
                <div class="form-group">
                    <label for="edit_banner_title">Banner Title *</label>
                    <input type="text" id="edit_banner_title" name="edit_banner_title" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_banner_image">Change Banner Image (Optional)</label>
                    <input type="file" id="edit_banner_image" name="edit_banner_image" accept="image/*">
                    <small style="color: #666;">Leave empty to keep current image</small>
                </div>
                
                <div class="form-group">
                    <label for="edit_start_date">Start Date *</label>
                    <input type="date" id="edit_start_date" name="edit_start_date" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_end_date">End Date *</label>
                    <input type="date" id="edit_end_date" name="edit_end_date" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_display_order">Display Order</label>
                    <input type="number" id="edit_display_order" name="edit_display_order" min="0">
                </div>
                
                <div class="form-group">
                    <label for="edit_link_url">Link URL (Optional)</label>
                    <input type="text" id="edit_link_url" name="edit_link_url" placeholder="https://example.com">
                </div>
                
            </div>
            
            <div class="form-group">
                <label for="edit_description">Description (Optional)</label>
                <textarea id="edit_description" name="edit_description" placeholder="Banner description..."></textarea>
            </div>
            
            <div class="form-group">
                <div class="checkbox-group">
                    <input type="checkbox" id="edit_is_active" name="edit_is_active">
                    <label for="edit_is_active">Active (Show on frontend)</label>
                </div>
            </div>
            
            <div class="form-group">
                <label>Current Image Preview:</label>
                <img id="current_image_preview" src="" alt="Current Banner" style="max-width: 300px; border-radius: 8px; border: 2px solid #ddd;">
            </div>
            
            <div style="display: flex; gap: 15px; margin-top: 20px;">
                <button type="submit" name="edit_banner" class="btn btn-primary">
                    💾 Update Banner
                </button>
                <button type="button" onclick="closeEditModal()" class="btn btn-warning">
                    ✖ Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Banners data for JavaScript
const bannersData = <?= json_encode($banners) ?>;

// Open Edit Modal
function openEditModal(bannerId) {
    const banner = bannersData.find(b => b.id == bannerId);
    if (!banner) return;
    
    // Populate form fields
    document.getElementById('edit_id').value = banner.id;
    document.getElementById('edit_banner_title').value = banner.banner_title;
    document.getElementById('edit_start_date').value = banner.start_date;
    document.getElementById('edit_end_date').value = banner.end_date;
    document.getElementById('edit_display_order').value = banner.display_order;
    document.getElementById('edit_link_url').value = banner.link_url || '';
    document.getElementById('edit_description').value = banner.description || '';
    document.getElementById('edit_is_active').checked = banner.is_active == 1;
    document.getElementById('current_image_preview').src="<?php echo BASE_PATH; ?>" + banner.banner_image_path;
    
    // Show modal
    document.getElementById('editModal').style.display = 'block';
}

// Close Edit Modal
function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('editModal');
    if (event.target == modal) {
        closeEditModal();
    }
}

// Image preview before upload
document.getElementById('banner_image').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            // You can add preview functionality here if needed
            console.log('Image selected:', file.name);
        }
        reader.readAsDataURL(file);
    }
});

// Auto-set end date to 30 days after start date
document.getElementById('start_date').addEventListener('change', function() {
    const startDate = new Date(this.value);
    const endDate = new Date(startDate);
    endDate.setDate(endDate.getDate() + 30);
    
    document.getElementById('end_date').value = endDate.toISOString().split('T')[0];
});
</script>

</body>
</html>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
