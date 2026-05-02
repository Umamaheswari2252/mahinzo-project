<?php
session_start();
require_once '../db.php';
require_once '../functions.php';

// Check authentication
if (!isset($_SESSION['shop_id']) && !isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

$page_title = "Pincode Management";

// Handle actions
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action'])) {
            
            // Add single pincode
            if ($_POST['action'] === 'add_pincode') {
                $pincode = trim($_POST['pincode']);
                $location_id = intval($_POST['location_id']);
                $delivery_available = isset($_POST['delivery_available']) ? 1 : 0;
                $area_name = trim($_POST['area_name'] ?? '');
                
                $stmt = $pdo->prepare("
                    INSERT INTO location_pincodes (pincode, location_id, delivery_available, area_name)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        location_id = VALUES(location_id),
                        delivery_available = VALUES(delivery_available),
                        area_name = VALUES(area_name)
                ");
                $stmt->execute([$pincode, $location_id, $delivery_available, $area_name]);
                
                $message = "Pincode $pincode added/updated successfully!";
                $messageType = 'success';
            }
            
            // Bulk add pincodes
            elseif ($_POST['action'] === 'bulk_add') {
                $pincodes_text = trim($_POST['pincodes_bulk']);
                $location_id = intval($_POST['location_id_bulk']);
                $delivery_available = isset($_POST['delivery_available_bulk']) ? 1 : 0;
                
                // Split by newline or comma
                $pincodes = preg_split('/[\n,]+/', $pincodes_text);
                $success_count = 0;
                
                foreach ($pincodes as $pincode) {
                    $pincode = trim($pincode);
                    if (preg_match('/^\d{6}$/', $pincode)) {
                        $stmt = $pdo->prepare("
                            INSERT INTO location_pincodes (pincode, location_id, delivery_available)
                            VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE 
                                location_id = VALUES(location_id),
                                delivery_available = VALUES(delivery_available)
                        ");
                        $stmt->execute([$pincode, $location_id, $delivery_available]);
                        $success_count++;
                    }
                }
                
                $message = "Bulk import: $success_count pincodes added/updated!";
                $messageType = 'success';
            }
            
            // Delete pincode
            elseif ($_POST['action'] === 'delete') {
                $id = intval($_POST['id']);
                $stmt = $pdo->prepare("DELETE FROM location_pincodes WHERE id = ?");
                $stmt->execute([$id]);
                
                $message = "Pincode deleted successfully!";
                $messageType = 'success';
            }
            
            // Toggle delivery status
            elseif ($_POST['action'] === 'toggle_status') {
                $id = intval($_POST['id']);
                $stmt = $pdo->prepare("
                    UPDATE location_pincodes 
                    SET delivery_available = 1 - delivery_available 
                    WHERE id = ?
                ");
                $stmt->execute([$id]);
                
                $message = "Delivery status updated!";
                $messageType = 'success';
            }
            
            // Edit pincode
            elseif ($_POST['action'] === 'edit_pincode') {
                $id = intval($_POST['pincode_id']);
                $location_id = intval($_POST['edit_location_id']);
                $area_name = trim($_POST['edit_area_name'] ?? '');
                $delivery_available = isset($_POST['edit_delivery_available']) ? 1 : 0;
                
                $stmt = $pdo->prepare("
                    UPDATE location_pincodes 
                    SET location_id = ?, area_name = ?, delivery_available = ?
                    WHERE id = ?
                ");
                $stmt->execute([$location_id, $area_name, $delivery_available, $id]);
                
                $message = "Pincode updated successfully!";
                $messageType = 'success';
            }
        }
    } catch (PDOException $e) {
        $message = "Error: " . $e->getMessage();
        $messageType = 'error';
    }
}

// Get all locations
$locations = $pdo->query("
    SELECT location_id, location_name, district, state 
    FROM locations 
    WHERE status = 1 
    ORDER BY location_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get pincodes with pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_location = isset($_GET['location']) ? intval($_GET['location']) : 0;

$where_clauses = [];
$params = [];

if ($search !== '') {
    $where_clauses[] = "(lp.pincode LIKE ? OR lp.area_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($filter_location > 0) {
    $where_clauses[] = "lp.location_id = ?";
    $params[] = $filter_location;
}

$where_sql = count($where_clauses) > 0 ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Count total
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) as total 
    FROM location_pincodes lp 
    $where_sql
");
$count_stmt->execute($params);
$total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_records / $per_page);

// Get pincodes
$stmt = $pdo->prepare("
    SELECT lp.*, l.location_name, l.district, l.state
    FROM location_pincodes lp
    LEFT JOIN locations l ON lp.location_id = l.location_id
    $where_sql
    ORDER BY lp.pincode
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$pincodes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total_pincodes,
        COUNT(DISTINCT location_id) as locations_covered,
        SUM(CASE WHEN delivery_available = 1 THEN 1 ELSE 0 END) as active_pincodes,
        SUM(CASE WHEN delivery_available = 0 THEN 1 ELSE 0 END) as inactive_pincodes
    FROM location_pincodes
")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - Mahinzo</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Times New Roman', Times, serif; background: #f5f5f5; }
        
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header h1 { font-size: 24px; margin-bottom: 5px; }
        .header p { opacity: 0.9; font-size: 14px; }
        
        .container { max-width: 1400px; margin: 20px auto; padding: 0 20px; }
        
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .stat-card h3 { font-size: 14px; color: #666; margin-bottom: 10px; text-transform: uppercase; }
        .stat-card .number { font-size: 32px; font-weight: bold; color: #667eea; }
        
        .actions-bar { background: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); display: flex; gap: 10px; flex-wrap: wrap; }
        .actions-bar h2 { font-size: 18px; margin-bottom: 15px; color: #333; }
        .actions-bar a { text-decoration: none; }
        
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; transition: all 0.3s; }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5568d3; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-success { background: #48bb78; color: white; }
        .btn-success:hover { background: #38a169; }
        .btn-danger { background: #f56565; color: white; }
        .btn-danger:hover { background: #e53e3e; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-size: 13px; color: #555; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select, .form-group textarea { padding: 10px; border: 1px solid #ddd; border-radius: 5px; font-size: 14px; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #667eea; }
        
        .checkbox-group { display: flex; align-items: center; gap: 8px; }
        .checkbox-group input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
        
        .message { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .message.success { background: #c6f6d5; color: #22543d; border-left: 4px solid #48bb78; }
        .message.error { background: #fed7d7; color: #742a2a; border-left: 4px solid #f56565; }
        
        .table-container { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead { background: #f7fafc; }
        th { padding: 15px; text-align: left; font-size: 13px; color: #555; font-weight: 600; border-bottom: 2px solid #e2e8f0; }
        td { padding: 15px; border-bottom: 1px solid #edf2f7; }
        tr:hover { background: #f7fafc; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: #c6f6d5; color: #22543d; }
        .badge-danger { background: #fed7d7; color: #742a2a; }
        
        .pagination { display: flex; gap: 10px; justify-content: center; margin-top: 20px; padding: 20px; }
        .pagination a, .pagination span { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #667eea; border: 1px solid #e2e8f0; }
        .pagination .active { background: #667eea; color: white; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal.active { display: flex; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 30px; border-radius: 10px; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h2 { font-size: 20px; color: #333; }
        .close-modal { font-size: 28px; cursor: pointer; color: #999; }
        .close-modal:hover { color: #333; }
        
        .search-filter { display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; }
        .search-filter input, .search-filter select { padding: 10px; border: 1px solid #ddd; border-radius: 5px; flex: 1; min-width: 200px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📍 Pincode Management</h1>
        <p>Manage delivery pincodes for your locations</p>
    </div>
    
    <div class="container">
        <!-- Back Button -->
        <div style="margin-bottom: 20px;">
            <a href="location_management_dashboard.php" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: white; border-radius: 8px; text-decoration: none; color: #667eea; font-weight: 500; box-shadow: 0 2px 8px rgba(0,0,0,0.1); transition: all 0.3s;">
                ← Back to Location Dashboard
            </a>
        </div>
        
        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <!-- Statistics -->
        <div class="stats">
            <div class="stat-card">
                <h3>Total Pincodes</h3>
                <div class="number"><?php echo number_format($stats['total_pincodes']); ?></div>
            </div>
            <div class="stat-card">
                <h3>Active Pincodes</h3>
                <div class="number" style="color: #48bb78;"><?php echo number_format($stats['active_pincodes']); ?></div>
            </div>
            <div class="stat-card">
                <h3>Inactive Pincodes</h3>
                <div class="number" style="color: #f56565;"><?php echo number_format($stats['inactive_pincodes']); ?></div>
            </div>
            <div class="stat-card">
                <h3>Locations Covered</h3>
                <div class="number" style="color: #764ba2;"><?php echo $stats['locations_covered']; ?></div>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="actions-bar">
            <button class="btn btn-primary" onclick="openModal('addModal')">➕ Add Pincode</button>
            <button class="btn btn-success" onclick="openModal('bulkModal')">📦 Bulk Import</button>
            <a href="pincode_bulk_import.php" class="btn" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white;">🚀 Auto Import (District-wise)</a>
        </div>
        
        <!-- Search & Filter -->
        <div class="search-filter">
            <form method="GET" style="display: flex; gap: 15px; flex: 1; flex-wrap: wrap;">
                <input type="text" name="search" placeholder="Search pincode or area..." value="<?php echo htmlspecialchars($search); ?>">
                <select name="location">
                    <option value="0">All Locations</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?php echo $loc['location_id']; ?>" <?php echo $filter_location == $loc['location_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($loc['location_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">🔍 Search</button>
                <a href="pincode_management.php" class="btn" style="background: #e2e8f0; color: #333;">Clear</a>
            </form>
        </div>
        
        <!-- Pincodes Table -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Pincode</th>
                        <th>Area Name</th>
                        <th>Location</th>
                        <th>District / State</th>
                        <th>Status</th>
                        <th>Added On</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($pincodes) > 0): ?>
                        <?php foreach ($pincodes as $pc): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($pc['pincode']); ?></strong></td>
                                <td><?php echo htmlspecialchars($pc['area_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($pc['location_name'] ?? 'Unknown'); ?></td>
                                <td><?php echo htmlspecialchars(($pc['district'] ?? '') . ', ' . ($pc['state'] ?? '')); ?></td>
                                <td>
                                    <?php if ($pc['delivery_available']): ?>
                                        <span class="badge badge-success">✓ Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">✗ Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d M Y', strtotime($pc['created_at'])); ?></td>
                                <td>
                                    <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($pc)); ?>)" class="btn btn-sm" style="background: #667eea; color: white;">✏️ Edit</button>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id" value="<?php echo $pc['id']; ?>">
                                        <button type="submit" class="btn btn-sm" style="background: #ecc94b; color: white;">Toggle</button>
                                    </form>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this pincode?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $pc['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">🗑️ Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #999;">
                                No pincodes found. Add some pincodes to start!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&location=<?php echo $filter_location; ?>" 
                       class="<?php echo $page == $i ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Add Pincode Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add New Pincode</h2>
                <span class="close-modal" onclick="closeModal('addModal')">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_pincode">
                <div class="form-group">
                    <label>Pincode *</label>
                    <input type="text" name="pincode" pattern="\d{6}" placeholder="626101" required>
                </div>
                <div class="form-group">
                    <label>Location *</label>
                    <select name="location_id" required>
                        <option value="">Select Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Area Name (Optional)</label>
                    <input type="text" name="area_name" placeholder="Gandhi Nagar">
                </div>
                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" name="delivery_available" id="delivery_available" checked>
                        <label for="delivery_available">Delivery Available</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">Add Pincode</button>
            </form>
        </div>
    </div>
    
    <!-- Bulk Import Modal -->
    <div id="bulkModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Bulk Import Pincodes</h2>
                <span class="close-modal" onclick="closeModal('bulkModal')">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="bulk_add">
                <div class="form-group">
                    <label>Location *</label>
                    <select name="location_id_bulk" required>
                        <option value="">Select Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Pincodes (one per line or comma separated) *</label>
                    <textarea name="pincodes_bulk" rows="10" placeholder="626101&#10;626102&#10;626103&#10;..." required></textarea>
                </div>
                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" name="delivery_available_bulk" id="delivery_available_bulk" checked>
                        <label for="delivery_available_bulk">Delivery Available</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 10px;">Import Pincodes</button>
            </form>
        </div>
    </div>
    
    <!-- Edit Pincode Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>✏️ Edit Pincode</h2>
                <span class="close-modal" onclick="closeEditModal()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="edit_pincode">
                <input type="hidden" name="pincode_id" id="edit_pincode_id">
                <div class="form-group">
                    <label>Pincode</label>
                    <input type="text" id="edit_pincode_value" readonly style="background: #f7fafc;">
                </div>
                <div class="form-group">
                    <label>Location *</label>
                    <select name="edit_location_id" id="edit_location_id" required>
                        <option value="">Select Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Area Name (Optional)</label>
                    <input type="text" name="edit_area_name" id="edit_area_name" placeholder="Gandhi Nagar">
                </div>
                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" name="edit_delivery_available" id="edit_delivery_available">
                        <label for="edit_delivery_available">Delivery Available</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">Update Pincode</button>
            </form>
        </div>
    </div>
    
    <script>
        function openModal(id) {
            document.getElementById(id).classList.add('active');
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }
        
        function openEditModal(pincode) {
            document.getElementById('edit_pincode_id').value = pincode.id;
            document.getElementById('edit_pincode_value').value = pincode.pincode;
            document.getElementById('edit_location_id').value = pincode.location_id;
            document.getElementById('edit_area_name').value = pincode.area_name || '';
            document.getElementById('edit_delivery_available').checked = pincode.delivery_available == 1;
            
            document.getElementById('editModal').classList.add('active');
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
        }
        
        // Close modal on outside click
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        }
        
        // Close on Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal('addModal');
                closeModal('bulkModal');
                closeEditModal();
            }
        });
    </script>
</body>
</html>
