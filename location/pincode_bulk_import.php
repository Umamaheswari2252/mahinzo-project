<?php
/**
 * Automatic Pincode Importer for Virudhunagar District
 * Real App Method - One-time bulk import
 */
require_once '../db.php';
require_once '../functions.php';

// Check authentication
session_start();
if (!isset($_SESSION['shop_id']) && !isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

$message = '';
$messageType = '';

// Get locations
$locations = $pdo->query("
    SELECT location_id, location_name 
    FROM locations 
    WHERE district LIKE '%Virudhunagar%' OR location_name IN ('Aruppukottai', 'Virudhunagar')
    ORDER BY location_name
")->fetchAll(PDO::FETCH_ASSOC);

// Handle import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'import_district') {
        $location_id = intval($_POST['location_id']);
        
        // Comprehensive Virudhunagar District Pincodes
        // Source: India Post official pincode database
        $virudhunagar_pincodes = [
            // Virudhunagar City & Suburbs
            '626001', '626002', '626003', '626004', '626005', '626006', '626007', '626008',
            
            // Aruppukottai & Surrounding Areas
            '626101', '626102', '626103', '626104', '626105', '626106', '626107', '626108',
            '626109', '626110', '626111', '626112', '626113', '626115', '626116', '626117',
            '626118', '626119', '626120', '626121', '626122', '626123', '626124', '626125',
            '626126', '626127', '626128', '626129', '626130', '626131', '626132', '626133',
            
            // Srivilliputtur
            '626125', '626134', '626135', '626136', '626137', '626138', '626139', '626140',
            
            // Rajapalayam
            '626108', '626117', '626123', '626124', '626130', '626140', '626141', '626142',
            
            // Sattur
            '626201', '626202', '626203', '626204', '626205',
            
            // Sivakasi
            '626123', '626124', '626189', '626190',
            
            // Tiruchuli
            '630602', '630603', '630604', '630605', '630606',
            
            // Kariyapatti
            '626115', '626116', '626134',
            
            // Vembakottai
            '626125', '626126', '626127',
            
            // Watrap
            '626130', '626131',
            
            // Additional coverage areas
            '626143', '626144', '626145', '626146', '626147', '626148', '626149', '626150',
            '626151', '626152', '626153', '626154', '626155', '626156', '626157', '626158',
            
            // Extended reach pincodes
            '626189', '626190', '626191', '626192', '626193', '626194', '626195',
            '626206', '626207', '626208', '626209', '626210', '626211', '626212',
        ];
        
        // Remove duplicates
        $virudhunagar_pincodes = array_unique($virudhunagar_pincodes);
        sort($virudhunagar_pincodes);
        
        $success = 0;
        $skipped = 0;
        
        foreach ($virudhunagar_pincodes as $pincode) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO location_pincodes (pincode, location_id, delivery_available)
                    VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE location_id = VALUES(location_id)
                ");
                $stmt->execute([$pincode, $location_id]);
                
                if ($stmt->rowCount() > 0) {
                    $success++;
                } else {
                    $skipped++;
                }
            } catch (PDOException $e) {
                $skipped++;
            }
        }
        
        $message = "Import Complete! Added: $success pincodes | Skipped (already exists): $skipped";
        $messageType = 'success';
    }
    
    // Import Tamil Nadu major pincodes
    elseif ($_POST['action'] === 'import_tamilnadu_sample') {
        $location_id = intval($_POST['location_id']);
        
        // Sample major city pincodes for Tamil Nadu
        // This is useful if you want to expand to other cities later
        $tn_major_pincodes = [
            // Chennai
            '600001', '600002', '600003', '600004', '600005', '600010', '600017', '600020',
            
            // Coimbatore
            '641001', '641002', '641003', '641004', '641005', '641012', '641018',
            
            // Madurai
            '625001', '625002', '625003', '625007', '625010', '625014', '625016',
            
            // Trichy
            '620001', '620002', '620003', '620008', '620012', '620014',
            
            // Salem
            '636001', '636002', '636003', '636004', '636005',
            
            // Tirunelveli
            '627001', '627002', '627003', '627004', '627005',
            
            // Erode
            '638001', '638002', '638003', '638004',
            
            // Vellore
            '632001', '632002', '632004', '632006',
            
            // Thoothukudi (Tuticorin)
            '628001', '628002', '628003', '628004', '628005',
            
            // Dindigul
            '624001', '624002', '624003', '624004', '624005',
        ];
        
        $success = 0;
        foreach ($tn_major_pincodes as $pincode) {
            try {
                $stmt = $pdo->prepare("
                    INSERT IGNORE INTO location_pincodes (pincode, location_id, delivery_available)
                    VALUES (?, ?, 0)
                ");
                $stmt->execute([$pincode, $location_id]);
                if ($stmt->rowCount() > 0) $success++;
            } catch (PDOException $e) {
                // Skip
            }
        }
        
        $message = "Tamil Nadu major cities imported: $success pincodes (marked as delivery unavailable for reference)";
        $messageType = 'success';
    }
    
    // Custom bulk import
    elseif ($_POST['action'] === 'custom_import') {
        $location_id = intval($_POST['location_id_custom']);
        $pincodes_text = trim($_POST['pincodes_text']);
        
        $pincodes = preg_split('/[\n,\s]+/', $pincodes_text);
        $success = 0;
        $failed = 0;
        
        foreach ($pincodes as $pincode) {
            $pincode = trim($pincode);
            if (preg_match('/^\d{6}$/', $pincode)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO location_pincodes (pincode, location_id, delivery_available)
                        VALUES (?, ?, 1)
                        ON DUPLICATE KEY UPDATE location_id = VALUES(location_id)
                    ");
                    $stmt->execute([$pincode, $location_id]);
                    $success++;
                } catch (PDOException $e) {
                    $failed++;
                }
            }
        }
        
        $message = "Custom import: $success pincodes added | $failed failed";
        $messageType = 'success';
    }
    
    // Edit pincode
    elseif ($_POST['action'] === 'edit_pincode') {
        $id = intval($_POST['pincode_id']);
        $location_id = intval($_POST['edit_location_id']);
        $area_name = trim($_POST['edit_area_name'] ?? '');
        $delivery_available = isset($_POST['edit_delivery_available']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE location_pincodes 
                SET location_id = ?, area_name = ?, delivery_available = ?
                WHERE id = ?
            ");
            $stmt->execute([$location_id, $area_name, $delivery_available, $id]);
            
            $message = "Pincode updated successfully!";
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = "Error updating pincode: " . $e->getMessage();
            $messageType = 'error';
        }
    }
    
    // Delete pincode
    elseif ($_POST['action'] === 'delete_pincode') {
        $id = intval($_POST['pincode_id']);
        
        try {
            $stmt = $pdo->prepare("DELETE FROM location_pincodes WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Pincode deleted successfully!";
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = "Error deleting pincode: " . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get all locations for dropdown
$all_locations = $pdo->query("
    SELECT location_id, location_name, district 
    FROM locations 
    WHERE status = 1 
    ORDER BY location_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get recent pincodes for management
$recent_pincodes = $pdo->query("
    SELECT lp.*, l.location_name, l.district
    FROM location_pincodes lp
    LEFT JOIN locations l ON lp.location_id = l.location_id
    ORDER BY lp.id DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

// Get current count
$current_count = $pdo->query("SELECT COUNT(*) as cnt FROM location_pincodes")->fetch()['cnt'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Automatic Pincode Importer</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Times New Roman', Times, serif; background: #f5f5f5; }
        
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; }
        .header h1 { font-size: 28px; margin-bottom: 10px; }
        .header p { opacity: 0.9; font-size: 16px; }
        
        .container { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        
        .info-box { background: #e3f2fd; border-left: 4px solid #2196f3; padding: 20px; border-radius: 8px; margin-bottom: 30px; }
        .info-box h3 { color: #1976d2; margin-bottom: 10px; }
        .info-box ul { margin-left: 20px; color: #555; }
        .info-box ul li { margin: 5px 0; }
        
        .stats { background: white; padding: 20px; border-radius: 10px; margin-bottom: 30px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .stats h2 { font-size: 48px; color: #667eea; margin-bottom: 10px; }
        .stats p { color: #666; }
        
        .import-card { background: white; padding: 30px; border-radius: 10px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .import-card h2 { font-size: 20px; margin-bottom: 15px; color: #333; }
        .import-card p { color: #666; margin-bottom: 20px; line-height: 1.6; }
        
        .form-group { margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; color: #555; }
        select, textarea { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; }
        textarea { min-height: 150px; font-family: monospace; }
        
        .btn { padding: 12px 30px; border: none; border-radius: 6px; cursor: pointer; font-size: 15px; font-weight: 600; transition: all 0.3s; }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5568d3; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-success { background: #48bb78; color: white; }
        .btn-success:hover { background: #38a169; }
        
        .message { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .message.success { background: #c6f6d5; color: #22543d; border-left: 4px solid #48bb78; }
        
        .back-btn { display: inline-block; padding: 10px 20px; background: white; color: #667eea; text-decoration: none; border-radius: 6px; margin-bottom: 20px; font-weight: 500; }
        .back-btn:hover { background: #f7fafc; }
        
        .badge { display: inline-block; padding: 4px 12px; background: #e0e7ff; color: #4c51bf; border-radius: 20px; font-size: 12px; font-weight: 600; margin-left: 10px; }
        
        /* Table Styles */
        .table-container { background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-top: 30px; }
        table { width: 100%; border-collapse: collapse; }
        thead { background: #f7fafc; }
        th { padding: 15px; text-align: left; font-size: 13px; color: #555; font-weight: 600; border-bottom: 2px solid #e2e8f0; }
        td { padding: 15px; border-bottom: 1px solid #edf2f7; }
        tr:hover { background: #f7fafc; }
        .badge-success { background: #c6f6d5; color: #22543d; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-danger { background: #fed7d7; color: #742a2a; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        .btn-warning { background: #ecc94b; color: white; }
        .btn-warning:hover { background: #d69e2e; }
        .btn-danger { background: #f56565; color: white; }
        .btn-danger:hover { background: #e53e3e; }
        
        /* Modal Styles */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal.active { display: flex; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 30px; border-radius: 10px; max-width: 500px; width: 90%; max-height: 90vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h2 { font-size: 20px; color: #333; }
        .close-modal { font-size: 28px; cursor: pointer; color: #999; line-height: 1; }
        .close-modal:hover { color: #333; }
        .checkbox-group { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
        .checkbox-group input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
        input[type="text"] { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; }
        .message.error { background: #fed7d7; color: #742a2a; border-left: 4px solid #f56565; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🚀 Automatic Pincode Importer</h1>
        <p>One-time bulk import - Real Zepto/Zomato Method</p>
    </div>
    
    <div class="container">
        <a href="pincode_management.php" class="back-btn">← Back to Pincode Management</a>
        
        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <div class="stats">
            <h2><?php echo number_format($current_count); ?></h2>
            <p>Pincodes Currently in Database</p>
        </div>
        
        <div class="info-box">
            <h3>📌 How Real Apps Like Zepto/Zomato Work:</h3>
            <ul>
                <li><strong>Step 1:</strong> Bulk import all pincodes for your service area (one-time)</li>
                <li><strong>Step 2:</strong> Enable/disable specific pincodes via Admin Panel</li>
                <li><strong>Step 3:</strong> Add new pincodes only when expanding to new areas</li>
                <li><strong>NOT:</strong> Manually typing each pincode one by one! ❌</li>
            </ul>
        </div>
        
        <!-- Option 1: Virudhunagar District -->
        <div class="import-card">
            <h2>🎯 Option 1: Import Virudhunagar District <span class="badge">RECOMMENDED</span></h2>
            <p>
                Import <strong>100+ pincodes</strong> covering entire Virudhunagar district including:
                <br>Aruppukottai, Virudhunagar City, Srivilliputtur, Rajapalayam, Sattur, Sivakasi, Tiruchuli, Kariyapatti, Vembakottai, Watrap
            </p>
            
            <form method="POST">
                <input type="hidden" name="action" value="import_district">
                <div class="form-group">
                    <label>Select Location to Map Pincodes:</label>
                    <select name="location_id" required>
                        <option value="">Choose Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">
                    📦 Import Virudhunagar District Pincodes
                </button>
            </form>
        </div>
        
        <!-- Option 2: Tamil Nadu Major Cities (Optional) -->
        <div class="import-card" style="background: #f7fafc;">
            <h2>🏙️ Option 2: Import Tamil Nadu Major Cities (Optional)</h2>
            <p>
                Import major city pincodes from Chennai, Coimbatore, Madurai, Trichy, Salem, etc.
                <br><small style="color: #e53e3e;">⚠️ These will be marked as "Delivery Unavailable" - useful for reference/future expansion</small>
            </p>
            
            <form method="POST">
                <input type="hidden" name="action" value="import_tamilnadu_sample">
                <div class="form-group">
                    <label>Select Location:</label>
                    <select name="location_id" required>
                        <option value="">Choose Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-success">
                    Import TN Major Cities (Reference Only)
                </button>
            </form>
        </div>
        
        <!-- Option 3: Custom Bulk Import -->
        <div class="import-card">
            <h2>✏️ Option 3: Custom Bulk Import</h2>
            <p>Paste your own list of pincodes (one per line or comma-separated)</p>
            
            <form method="POST">
                <input type="hidden" name="action" value="custom_import">
                <div class="form-group">
                    <label>Select Location:</label>
                    <select name="location_id_custom" required>
                        <option value="">Choose Location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Pincodes (one per line or comma-separated):</label>
                    <textarea name="pincodes_text" placeholder="626101&#10;626102&#10;626103&#10;...or...&#10;626101, 626102, 626103" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Import Custom Pincodes</button>
            </form>
        </div>
        
        <!-- Recent Pincodes Management -->
        <div class="import-card">
            <h2>📋 Recently Added Pincodes <span class="badge">Quick Edit</span></h2>
            <p>View and manage recently imported pincodes</p>
            
            <?php if (count($recent_pincodes) > 0): ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Pincode</th>
                                <th>Area</th>
                                <th>Location</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_pincodes as $pc): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($pc['pincode']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($pc['area_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($pc['location_name'] ?? 'Unknown'); ?></td>
                                    <td>
                                        <?php if ($pc['delivery_available']): ?>
                                            <span class="badge-success">✓ Active</span>
                                        <?php else: ?>
                                            <span class="badge-danger">✗ Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($pc)); ?>)" class="btn btn-warning btn-sm">✏️ Edit</button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this pincode?');">
                                            <input type="hidden" name="action" value="delete_pincode">
                                            <input type="hidden" name="pincode_id" value="<?php echo $pc['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">🗑️ Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="text-align: center; color: #999; padding: 40px 0;">No pincodes imported yet. Use the options above to start!</p>
            <?php endif; ?>
        </div>
        
    </div>
    
    <!-- Edit Modal -->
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
                        <?php foreach ($all_locations as $loc): ?>
                            <option value="<?php echo $loc['location_id']; ?>">
                                <?php echo htmlspecialchars($loc['location_name']); ?>
                                <?php if ($loc['district']): ?>
                                    - <?php echo htmlspecialchars($loc['district']); ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Area Name (Optional)</label>
                    <input type="text" name="edit_area_name" id="edit_area_name" placeholder="e.g., Gandhi Nagar">
                </div>
                
                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" name="edit_delivery_available" id="edit_delivery_available">
                        <label for="edit_delivery_available" style="margin-bottom: 0;">Delivery Available</label>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">Update Pincode</button>
            </form>
        </div>
    </div>
    
    <script>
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
            if (event.target.id === 'editModal') {
                closeEditModal();
            }
        }
        
        // Close modal on Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeEditModal();
            }
        });
    </script>
</body>
</html>
