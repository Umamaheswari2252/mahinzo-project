<?php
require_once __DIR__ . '/../db.php';

/* =====================================================
   1) ADD NEW ZONE
===================================================== */
if (isset($_POST['add_zone'])) {
    $stmt = $pdo->prepare("
        INSERT INTO delivery_zones (zone_name, zone_code, description, pincodes, areas, city, state, delivery_charges, min_delivery_time_minutes, max_delivery_time_minutes, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $_POST['zone_name'],
        $_POST['zone_code'],
        $_POST['description'],
        $_POST['pincodes'],
        $_POST['areas'],
        $_POST['city'],
        $_POST['state'],
        $_POST['delivery_charges'],
        $_POST['min_delivery_time_minutes'],
        $_POST['max_delivery_time_minutes'],
        $_POST['is_active'] ?? 'Yes'
    ]);
    header('Location: delivery_zones.php?msg=Zone added successfully');
    exit;
}

/* =====================================================
   2) UPDATE ZONE
===================================================== */
if (isset($_POST['update_zone'])) {
    $stmt = $pdo->prepare("
        UPDATE delivery_zones 
        SET zone_name=?, zone_code=?, description=?, pincodes=?, areas=?, city=?, state=?, delivery_charges=?, min_delivery_time_minutes=?, max_delivery_time_minutes=?, is_active=?
        WHERE id=?
    ");
    $stmt->execute([
        $_POST['zone_name'],
        $_POST['zone_code'],
        $_POST['description'],
        $_POST['pincodes'],
        $_POST['areas'],
        $_POST['city'],
        $_POST['state'],
        $_POST['delivery_charges'],
        $_POST['min_delivery_time_minutes'],
        $_POST['max_delivery_time_minutes'],
        $_POST['is_active'] ?? 'Yes',
        $_POST['id']
    ]);
    header('Location: delivery_zones.php?msg=Zone updated successfully');
    exit;
}

/* =====================================================
   3) DELETE ZONE
===================================================== */
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM delivery_zones WHERE id=?");
    $stmt->execute([$_GET['delete']]);
    header('Location: delivery_zones.php?msg=Zone deleted');
    exit;
}

/* =====================================================
   4) ASSIGN STAFF TO ZONE
===================================================== */
if (isset($_POST['assign_staff'])) {
    $zoneId = $_POST['zone_id'];
    $staffIds = $_POST['staff_ids'] ?? [];
    $isPrimary = $_POST['is_primary'] ?? 'No';
    
    // Delete existing assignments for this zone
    $pdo->prepare("DELETE FROM zone_staff_assignment WHERE zone_id=?")->execute([$zoneId]);
    
    // Add new assignments
    foreach ($staffIds as $staffId) {
        $stmt = $pdo->prepare("INSERT INTO zone_staff_assignment (zone_id, staff_id, is_primary, assigned_date) VALUES (?, ?, ?, CURDATE())");
        $stmt->execute([$zoneId, $staffId, $isPrimary]);
    }
    
    header('Location: delivery_zones.php?msg=Staff assigned to zone');
    exit;
}

require_once __DIR__ . '/../location/header.php';

/* =====================================================
   FETCH ZONES
===================================================== */
$zones = $pdo->query("SELECT * FROM delivery_zones ORDER BY zone_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH STAFF
===================================================== */
$allStaff = $pdo->query("SELECT id, full_name, staff_id, status FROM delivery_staff WHERE status IN ('Active', 'Inactive') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH EDIT DATA
===================================================== */
$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM delivery_zones WHERE id=?");
    $stmt->execute([$_GET['edit']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<style>
body { font-family: 'Times New Roman', Times, serif; }
.container {
    max-width: 1400px;
    margin: 20px auto;
    background: #fff;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    padding: 25px;
}

h2 {
    color: #530862;
    margin-bottom: 20px;
    border-bottom: 3px solid #530862;
    padding-bottom: 10px;
}

h3 {
    color: #670a6e;
    margin-top: 25px;
    margin-bottom: 15px;
    padding: 10px;
    background: #f3eaff;
    border-left: 4px solid #530862;
}

.btn {
    padding: 8px 16px;
    border-radius: 6px;
    border: none;
    background: #530862;
    color: #fff;
    cursor: pointer;
    margin-right: 8px;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.btn:hover { background: #670a6e; }
.btn-success { background: #28a745; }
.btn-success:hover { background: #218838; }
.btn-danger { background: #dc3545; }
.btn-danger:hover { background: #c82333; }

table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
}

th, td {
    border: 1px solid #ddd;
    padding: 10px;
    text-align: left;
}

th {
    background: #f3eaff;
    font-weight: 600;
    color: #530862;
}

tbody tr:hover {
    background: #f9f9f9;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-weight: 600;
    margin-bottom: 5px;
    color: #333;
}

.form-group input,
.form-group select,
.form-group textarea {
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
}

.form-group textarea {
    resize: vertical;
    min-height: 80px;
}

.alert {
    padding: 12px 20px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.zone-card {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 15px;
    border-left: 4px solid #530862;
}

.zone-card h4 {
    margin: 0 0 10px 0;
    color: #530862;
}

.badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.badge-active { background: #d4edda; color: #155724; }
.badge-inactive { background: #f8d7da; color: #721c24; }

.staff-list {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 10px;
}

.staff-tag {
    background: #e7f3ff;
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 13px;
    color: #004085;
}
</style>

<div class="container">
    <h2>🗺️ Delivery Zone / Area Management</h2>
    <p style="color: #666; margin-bottom: 20px;">Manage delivery zones, assign staff, and auto-route orders based on area</p>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success">
            ✓ <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <?php if (!isset($_GET['add']) && !isset($_GET['edit']) && !isset($_GET['assign'])): ?>
        <div style="margin-bottom: 20px;">
            <a href="?add=1" class="btn btn-success">➕ Add New Zone</a>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['add']) || isset($_GET['edit'])): ?>
    <!-- ========== ADD / EDIT ZONE FORM ========== -->
    <form method="post">
        <input type="hidden" name="id" value="<?= $edit['id'] ?? '' ?>">

        <div class="form-grid">
            <div class="form-group">
                <label>Zone Name *</label>
                <input type="text" name="zone_name" required
                       value="<?= htmlspecialchars($edit['zone_name'] ?? '') ?>"
                       placeholder="e.g., Zone 1, Trichy East">
            </div>

            <div class="form-group">
                <label>Zone Code *</label>
                <input type="text" name="zone_code" required
                       value="<?= htmlspecialchars($edit['zone_code'] ?? '') ?>"
                       placeholder="e.g., Z1, TRY-EAST">
            </div>

            <div class="form-group">
                <label>City</label>
                <input type="text" name="city"
                       value="<?= htmlspecialchars($edit['city'] ?? '') ?>"
                       placeholder="Trichy">
            </div>

            <div class="form-group">
                <label>State</label>
                <input type="text" name="state"
                       value="<?= htmlspecialchars($edit['state'] ?? '') ?>"
                       placeholder="Tamil Nadu">
            </div>

            <div class="form-group">
                <label>Delivery Charges (₹)</label>
                <input type="number" name="delivery_charges" step="0.01" min="0"
                       value="<?= htmlspecialchars($edit['delivery_charges'] ?? '0') ?>">
            </div>

            <div class="form-group">
                <label>Min Delivery Time (minutes)</label>
                <input type="number" name="min_delivery_time_minutes"
                       value="<?= htmlspecialchars($edit['min_delivery_time_minutes'] ?? '30') ?>">
            </div>

            <div class="form-group">
                <label>Max Delivery Time (minutes)</label>
                <input type="number" name="max_delivery_time_minutes"
                       value="<?= htmlspecialchars($edit['max_delivery_time_minutes'] ?? '90') ?>">
            </div>

            <div class="form-group">
                <label>Status</label>
                <select name="is_active">
                    <option value="Yes" <?= ($edit['is_active'] ?? 'Yes') == 'Yes' ? 'selected' : '' ?>>Active</option>
                    <option value="No" <?= ($edit['is_active'] ?? '') == 'No' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label>Pincodes (comma-separated)</label>
            <textarea name="pincodes" placeholder="620001, 620002, 620003"><?= htmlspecialchars($edit['pincodes'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label>Areas (comma-separated)</label>
            <textarea name="areas" placeholder="Thillai Nagar, Srirangam, Woraiyur"><?= htmlspecialchars($edit['areas'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label>Description</label>
            <textarea name="description" placeholder="Zone description and coverage details"><?= htmlspecialchars($edit['description'] ?? '') ?></textarea>
        </div>

        <div style="margin-top: 20px;">
            <button class="btn btn-success" name="<?= $edit ? 'update_zone' : 'add_zone' ?>">
                <?= $edit ? '💾 Update Zone' : '➕ Add Zone' ?>
            </button>
            <a class="btn" href="delivery_zones.php">✖ Cancel</a>
        </div>
    </form>

    <?php elseif (isset($_GET['assign'])): ?>
    <!-- ========== ASSIGN STAFF TO ZONE ========== -->
    <?php
    $zoneId = $_GET['assign'];
    $stmt = $pdo->prepare("SELECT * FROM delivery_zones WHERE id=?");
    $stmt->execute([$zoneId]);
    $zone = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $assignedStaff = $pdo->prepare("SELECT staff_id FROM zone_staff_assignment WHERE zone_id=?");
    $assignedStaff->execute([$zoneId]);
    $assignedIds = $assignedStaff->fetchAll(PDO::FETCH_COLUMN);
    ?>

    <h3>Assign Staff to Zone: <?= htmlspecialchars($zone['zone_name']) ?></h3>

    <form method="post">
        <input type="hidden" name="zone_id" value="<?= $zoneId ?>">

        <div class="form-group" style="max-width: 600px;">
            <label>Select Staff Members (Hold Ctrl/Cmd to select multiple)</label>
            <select name="staff_ids[]" multiple size="10" style="min-height: 200px;">
                <?php foreach ($allStaff as $staff): ?>
                    <option value="<?= $staff['id'] ?>" <?= in_array($staff['id'], $assignedIds) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($staff['full_name']) ?> (<?= htmlspecialchars($staff['staff_id']) ?>) - <?= $staff['status'] ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="max-width: 300px; margin-top: 15px;">
            <label>Is Primary Zone?</label>
            <select name="is_primary">
                <option value="No">No</option>
                <option value="Yes">Yes (Main zone for selected staff)</option>
            </select>
        </div>

        <div style="margin-top: 20px;">
            <button class="btn btn-success" name="assign_staff">💾 Save Assignment</button>
            <a class="btn" href="delivery_zones.php">✖ Cancel</a>
        </div>
    </form>

    <?php else: ?>
    <!-- ========== ZONES LIST ========== -->
    <table>
        <thead>
            <tr>
                <th>Zone Name</th>
                <th>Zone Code</th>
                <th>City</th>
                <th>Pincodes</th>
                <th>Areas</th>
                <th>Delivery Charges</th>
                <th>Time Range</th>
                <th>Assigned Staff</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($zones as $zone): ?>
                <?php
                // Get assigned staff for this zone
                $staffQuery = $pdo->prepare("
                    SELECT ds.full_name, ds.staff_id, zsa.is_primary
                    FROM zone_staff_assignment zsa
                    JOIN delivery_staff ds ON zsa.staff_id = ds.id
                    WHERE zsa.zone_id = ?
                ");
                $staffQuery->execute([$zone['id']]);
                $assignedStaff = $staffQuery->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($zone['zone_name']) ?></strong></td>
                    <td><?= htmlspecialchars($zone['zone_code']) ?></td>
                    <td><?= htmlspecialchars($zone['city'] ?? '-') ?></td>
                    <td style="font-size: 12px;"><?= htmlspecialchars(substr($zone['pincodes'] ?? '-', 0, 30)) ?><?= strlen($zone['pincodes'] ?? '') > 30 ? '...' : '' ?></td>
                    <td style="font-size: 12px;"><?= htmlspecialchars(substr($zone['areas'] ?? '-', 0, 30)) ?><?= strlen($zone['areas'] ?? '') > 30 ? '...' : '' ?></td>
                    <td>₹<?= number_format($zone['delivery_charges'], 2) ?></td>
                    <td><?= $zone['min_delivery_time_minutes'] ?>-<?= $zone['max_delivery_time_minutes'] ?> mins</td>
                    <td>
                        <strong><?= count($assignedStaff) ?> staff</strong>
                        <div class="staff-list">
                            <?php foreach ($assignedStaff as $staff): ?>
                                <span class="staff-tag">
                                    <?= htmlspecialchars($staff['full_name']) ?>
                                    <?= $staff['is_primary'] == 'Yes' ? '⭐' : '' ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td>
                        <span class="badge <?= $zone['is_active'] == 'Yes' ? 'badge-active' : 'badge-inactive' ?>">
                            <?= $zone['is_active'] ?>
                        </span>
                    </td>
                    <td style="white-space: nowrap;">
                        <a class="btn" href="?edit=<?= $zone['id'] ?>" title="Edit">✏️</a>
                        <a class="btn btn-success" href="?assign=<?= $zone['id'] ?>" title="Assign Staff">👥</a>
                        <a class="btn btn-danger" href="?delete=<?= $zone['id'] ?>" 
                           onclick="return confirm('Delete this zone?')" title="Delete">🗑️</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            
            <?php if (empty($zones)): ?>
                <tr>
                    <td colspan="10" style="text-align: center; padding: 40px;">
                        <div style="font-size: 48px;">🗺️</div>
                        <div style="margin-top: 15px; color: #999;">No zones created yet</div>
                        <div style="margin-top: 10px;">
                            <a href="?add=1" class="btn btn-success">➕ Create First Zone</a>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div style="margin-top: 30px; padding: 20px; background: #f9f9f9; border-radius: 8px; border-left: 4px solid #530862;">
        <h4 style="margin-top: 0; color: #530862;">💡 Why Zone Management is Important?</h4>
        <ul style="color: #666;">
            <li>✅ <strong>Auto-assign orders</strong> to correct staff based on customer address</li>
            <li>✅ <strong>Prevent wrong assignments</strong> - Staff only get orders from their zones</li>
            <li>✅ <strong>Optimize delivery time</strong> - Staff knows their area better</li>
            <li>✅ <strong>Track zone performance</strong> - Which zones are fast/slow</li>
            <li>✅ <strong>Set zone-based charges</strong> - Different zones, different delivery fees</li>
        </ul>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
