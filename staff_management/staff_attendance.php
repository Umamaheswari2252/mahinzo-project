<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/staff_auth.php';

staff_auth_bootstrap($pdo);
staff_require_permission('attendance_view', BASE_PATH . 'staff_management/staff_attendance.php');

$canManageAttendance = staff_has_permission('attendance_manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canManageAttendance) {
    staff_render_forbidden('You do not have permission to modify attendance records.');
}

/* =====================================================
   1) MARK ATTENDANCE
===================================================== */
if (isset($_POST['mark_attendance'])) {
    // Check if already marked today
    $check = $pdo->prepare("SELECT id FROM staff_attendance WHERE staff_id=? AND attendance_date=CURDATE()");
    $check->execute([$_POST['staff_id']]);
    
    if ($check->rowCount() > 0) {
        header('Location: staff_attendance.php?error=Attendance already marked for today');
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO staff_attendance 
        (staff_id, attendance_date, check_in_time, status, check_in_lat, check_in_lng, notes)
        VALUES (?, CURDATE(), NOW(), ?, ?, ?, ?)
    ");

    $stmt->execute([
        $_POST['staff_id'],
        $_POST['status'],
        $_POST['check_in_lat'] ?: null,
        $_POST['check_in_lng'] ?: null,
        $_POST['notes'] ?? ''
    ]);

    header('Location: staff_attendance.php?msg=Attendance marked successfully');
    exit;
}

/* =====================================================
   2) MARK CHECK-OUT
===================================================== */
if (isset($_POST['mark_checkout'])) {
    $stmt = $pdo->prepare("
        UPDATE staff_attendance 
        SET check_out_time=NOW(), total_hours=TIMESTAMPDIFF(HOUR, check_in_time, NOW())
        WHERE id=?
    ");
    $stmt->execute([$_POST['id']]);
    header('Location: staff_attendance.php?msg=Check-out marked');
    exit;
}

/* =====================================================
   3) UPDATE ATTENDANCE
===================================================== */
if (isset($_POST['update_attendance'])) {
    $stmt = $pdo->prepare("
        UPDATE staff_attendance 
        SET status=?, notes=?
        WHERE id=?
    ");

    $stmt->execute([
        $_POST['status'],
        $_POST['notes'] ?? '',
        $_POST['id']
    ]);

    header('Location: staff_attendance.php?msg=Attendance updated');
    exit;
}

$page_title = 'Staff Attendance';
require_once __DIR__ . '/../location/header.php';

/* =====================================================
   FETCH ATTENDANCE WITH FILTERS
===================================================== */
$where = [];
$params = [];

if (!empty($_GET['staff_id'])) {
    $where[] = "sa.staff_id = ?";
    $params[] = $_GET['staff_id'];
}

if (!empty($_GET['status'])) {
    $where[] = "sa.status = ?";
    $params[] = $_GET['status'];
}

if (!empty($_GET['date'])) {
    $where[] = "sa.attendance_date = ?";
    $params[] = $_GET['date'];
} else {
    // Default to current month
    $where[] = "MONTH(sa.attendance_date) = MONTH(CURDATE())";
    $where[] = "YEAR(sa.attendance_date) = YEAR(CURDATE())";
}

$sql = "
    SELECT sa.*, ds.full_name as staff_name, ds.staff_id as staff_code, ds.phone_primary
    FROM staff_attendance sa
    JOIN delivery_staff ds ON sa.staff_id = ds.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY sa.attendance_date DESC, sa.check_in_time DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attendanceRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH ALL STAFF
===================================================== */
$staff = $pdo->query("SELECT id, full_name, staff_id FROM delivery_staff WHERE status='Active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   TODAY'S STATISTICS
===================================================== */
$todayStats = $pdo->query("
    SELECT 
        COUNT(*) as total_staff,
        COUNT(CASE WHEN status='Present' THEN 1 END) as present_count,
        COUNT(CASE WHEN status='Absent' THEN 1 END) as absent_count,
        COUNT(CASE WHEN status='Half Day' THEN 1 END) as half_day_count,
        COUNT(CASE WHEN status='On Leave' THEN 1 END) as on_leave_count,
        ROUND(AVG(total_hours), 1) as avg_hours
    FROM staff_attendance 
    WHERE attendance_date = CURDATE()
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   MONTH SUMMARY
===================================================== */
$monthStats = $pdo->query("
    SELECT 
        ds.id, ds.full_name, ds.staff_id,
        COUNT(*) as total_days,
        COUNT(CASE WHEN sa.status='Present' THEN 1 END) as present_days,
        COUNT(CASE WHEN sa.status='Absent' THEN 1 END) as absent_days,
        COUNT(CASE WHEN sa.status='Half Day' THEN 1 END) as half_days,
        SUM(sa.total_hours) as total_hours,
        SUM(sa.deliveries_completed) as total_deliveries,
        SUM(sa.distance_covered_km) as total_distance
    FROM delivery_staff ds
    LEFT JOIN staff_attendance sa ON ds.id = sa.staff_id 
        AND MONTH(sa.attendance_date) = MONTH(CURDATE())
        AND YEAR(sa.attendance_date) = YEAR(CURDATE())
    WHERE ds.status = 'Active'
    GROUP BY ds.id
    ORDER BY ds.full_name
")->fetchAll(PDO::FETCH_ASSOC);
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin: 20px 0;
}

.stat-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 20px;
    border-radius: 10px;
    color: white;
    text-align: center;
}

.stat-card.present {
    background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
}

.stat-card.absent {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.stat-card.half-day {
    background: linear-gradient(135deg, #fbc2eb 0%, #a6c1ee 100%);
}

.stat-card .value {
    font-size: 32px;
    font-weight: bold;
    margin-bottom: 5px;
}

.stat-card .label {
    font-size: 13px;
    opacity: 0.9;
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
.btn-warning { background: #ffc107; color: #000; }
.btn-warning:hover { background: #e0a800; }

.filter-bar {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.filter-bar form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    font-size: 12px;
    font-weight: 600;
    color: #666;
    margin-bottom: 5px;
}

.filter-group select,
.filter-group input {
    padding: 6px 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
    font-size: 13px;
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

.status-badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    display: inline-block;
}

.status-present { background: #d4edda; color: #155724; }
.status-absent { background: #f8d7da; color: #721c24; }
.status-half-day { background: #fff3cd; color: #856404; }
.status-on-leave { background: #d1ecf1; color: #0c5460; }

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

.alert-danger {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
    overflow-y: auto;
}

.modal-content {
    background-color: #fefefe;
    margin: 30px auto;
    padding: 30px;
    border-radius: 10px;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}

.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.close:hover {
    color: #000;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 5px;
    color: #333;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.tabs {
    display: flex;
    border-bottom: 2px solid #530862;
    margin-bottom: 20px;
}

.tab {
    padding: 10px 20px;
    cursor: pointer;
    border: none;
    background: transparent;
    color: #666;
    font-weight: 600;
}

.tab.active {
    background: #530862;
    color: white;
    border-radius: 6px 6px 0 0;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}
</style>

<div class="container">
    <h2>📅 Staff Attendance Management</h2>
    <p style="color: #666; margin-bottom: 20px;">Track daily attendance, working hours, and overtime</p>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success">
            ✓ <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <?php if(isset($_GET['error'])): ?>
        <div class="alert alert-danger">
            ❌ <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <!-- TABS -->
    <div class="tabs">
        <button class="tab active" onclick="switchTab('daily')">Today's Attendance</button>
        <button class="tab" onclick="switchTab('monthly')">Monthly Summary</button>
    </div>

    <!-- TAB 1: DAILY ATTENDANCE -->
    <div id="daily-tab" class="tab-content active">
        <!-- TODAY'S STATISTICS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="value"><?= $todayStats['total_staff'] ?? 0 ?></div>
                <div class="label">Total Staff</div>
            </div>
            <div class="stat-card present">
                <div class="value"><?= $todayStats['present_count'] ?? 0 ?></div>
                <div class="label">Present</div>
            </div>
            <div class="stat-card absent">
                <div class="value"><?= $todayStats['absent_count'] ?? 0 ?></div>
                <div class="label">Absent</div>
            </div>
            <div class="stat-card half-day">
                <div class="value"><?= $todayStats['half_day_count'] ?? 0 ?></div>
                <div class="label">Half Day</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
                <div class="value"><?= $todayStats['avg_hours'] ?? 0 ?>h</div>
                <div class="label">Avg Hours</div>
            </div>
        </div>

        <!-- FILTERS -->
        <div class="filter-bar">
            <form method="get">
                <div class="filter-group">
                    <label>Staff</label>
                    <select name="staff_id">
                        <option value="">All Staff</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($_GET['staff_id'] ?? '') == $s['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['full_name']) ?> (<?= $s['staff_id'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Status</option>
                        <option value="Present" <?= ($_GET['status'] ?? '') == 'Present' ? 'selected' : '' ?>>Present</option>
                        <option value="Absent" <?= ($_GET['status'] ?? '') == 'Absent' ? 'selected' : '' ?>>Absent</option>
                        <option value="Half Day" <?= ($_GET['status'] ?? '') == 'Half Day' ? 'selected' : '' ?>>Half Day</option>
                        <option value="On Leave" <?= ($_GET['status'] ?? '') == 'On Leave' ? 'selected' : '' ?>>On Leave</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Date</label>
                    <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? date('Y-m-d')) ?>">
                </div>

                <div class="filter-group">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn">🔍 Filter</button>
                    <a href="staff_attendance.php" class="btn btn-success">↺ Reset</a>
                    <?php if ($canManageAttendance): ?>
                        <button type="button" class="btn btn-success" onclick="document.getElementById('markModal').style.display='block'">+ Mark Attendance</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- ATTENDANCE TABLE -->
        <?php if (!empty($attendanceRecords)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Staff</th>
                        <th>Check-In</th>
                        <th>Check-Out</th>
                        <th>Total Hours</th>
                        <th>Deliveries</th>
                        <th>Status</th>
                        <th>Distance</th>
                        <th>Notes</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendanceRecords as $a): ?>
                        <tr>
                            <td><?= date('d M Y', strtotime($a['attendance_date'])) ?></td>
                            <td>
                                <?= htmlspecialchars($a['staff_name']) ?><br>
                                <small style="color: #666;"><?= $a['staff_code'] ?></small>
                            </td>
                            <td><?= $a['check_in_time'] ? date('h:i A', strtotime($a['check_in_time'])) : '-' ?></td>
                            <td>
                                <?php if ($a['check_out_time']): ?>
                                    <?= date('h:i A', strtotime($a['check_out_time'])) ?>
                                <?php else: ?>
                                    <?php if ($canManageAttendance): ?>
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="id" value="<?= $a['id'] ?>">
                                            <button type="submit" name="mark_checkout" class="btn btn-warning">⏱️ Check-Out</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color: #999;">Pending</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= $a['total_hours'] ?? 0 ?>h</strong></td>
                            <td><?= $a['deliveries_completed'] ?? 0 ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $a['status'])) ?>">
                                    <?= $a['status'] ?>
                                </span>
                            </td>
                            <td><?= number_format($a['distance_covered_km'] ?? 0, 1) ?> km</td>
                            <td><?= htmlspecialchars($a['notes'] ?? '-') ?></td>
                            <td>
                                <?php if ($canManageAttendance): ?>
                                    <button class="btn btn-warning" onclick="editAttendance(<?= htmlspecialchars(json_encode($a)) ?>)">✏️ Edit</button>
                                <?php endif; ?>
                                <?php if ($a['check_in_lat'] && $a['check_in_lng']): ?>
                                    <a href="https://www.google.com/maps?q=<?= $a['check_in_lat'] ?>,<?= $a['check_in_lng'] ?>" 
                                       target="_blank" class="btn" style="background: #17a2b8;">📍 Map</a>
                                <?php elseif (!$canManageAttendance): ?>
                                    <span style="color: #999;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #999;">
                <div style="font-size: 48px;">📋</div>
                <div style="margin-top: 15px;">No attendance records found</div>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 2: MONTHLY SUMMARY -->
    <div id="monthly-tab" class="tab-content">
        <h3>This Month's Summary (<?= date('F Y') ?>)</h3>
        <table>
            <thead>
                <tr>
                    <th>Staff</th>
                    <th>Total Days</th>
                    <th>Present</th>
                    <th>Absent</th>
                    <th>Half Days</th>
                    <th>Total Hours</th>
                    <th>Deliveries</th>
                    <th>Distance (km)</th>
                    <th>Attendance %</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($monthStats as $ms): ?>
                    <tr>
                        <td>
                            <?= htmlspecialchars($ms['full_name']) ?><br>
                            <small style="color: #666;"><?= $ms['staff_id'] ?></small>
                        </td>
                        <td><?= $ms['total_days'] ?></td>
                        <td><span style="color: green; font-weight: 600;"><?= $ms['present_days'] ?></span></td>
                        <td><span style="color: red; font-weight: 600;"><?= $ms['absent_days'] ?></span></td>
                        <td><?= $ms['half_days'] ?></td>
                        <td><?= $ms['total_hours'] ?? 0 ?>h</td>
                        <td><?= $ms['total_deliveries'] ?? 0 ?></td>
                        <td><?= number_format($ms['total_distance'] ?? 0, 1) ?></td>
                        <td>
                            <?php 
                            $attendance_pct = $ms['total_days'] > 0 ? ($ms['present_days'] / $ms['total_days']) * 100 : 0;
                            $color = $attendance_pct >= 90 ? 'green' : ($attendance_pct >= 75 ? 'orange' : 'red');
                            ?>
                            <span style="color: <?= $color ?>; font-weight: 600;">
                                <?= number_format($attendance_pct, 1) ?>%
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManageAttendance): ?>
<!-- MODAL: Mark Attendance -->
<div id="markModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('markModal')">&times;</span>
        <h3>📅 Mark Attendance</h3>
        <form method="post">
            <div class="form-group">
                <label>Delivery Staff *</label>
                <select name="staff_id" required>
                    <option value="">Select Staff</option>
                    <?php foreach ($staff as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (<?= $s['staff_id'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Status *</label>
                <select name="status" required>
                    <option value="Present">✅ Present</option>
                    <option value="Absent">❌ Absent</option>
                    <option value="Half Day">⏰ Half Day</option>
                    <option value="On Leave">🏖️ On Leave</option>
                </select>
            </div>

            <div class="form-group">
                <label>Location (GPS Check-In)</label>
                <input type="text" name="check_in_lat" placeholder="Latitude" id="mark_lat">
                <input type="text" name="check_in_lng" placeholder="Longitude" id="mark_lng" style="margin-top: 5px;">
                <button type="button" class="btn" onclick="captureLocation('mark')" style="margin-top: 5px;">📍 Get GPS</button>
            </div>

            <div class="form-group">
                <label>Notes</label>
                <textarea name="notes" placeholder="Additional notes"></textarea>
            </div>

            <button type="submit" name="mark_attendance" class="btn btn-success">✓ Mark Attendance</button>
            <button type="button" class="btn" onclick="closeModal('markModal')">Cancel</button>
        </form>
    </div>
</div>

<!-- MODAL: Edit Attendance -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('editModal')">&times;</span>
        <h3>✏️ Edit Attendance</h3>
        <form method="post">
            <input type="hidden" name="id" id="edit_id">
            
            <div class="form-group">
                <label>Status *</label>
                <select name="status" id="edit_status" required>
                    <option value="Present">✅ Present</option>
                    <option value="Absent">❌ Absent</option>
                    <option value="Half Day">⏰ Half Day</option>
                    <option value="On Leave">🏖️ On Leave</option>
                </select>
            </div>

            <div class="form-group">
                <label>Notes</label>
                <textarea name="notes" id="edit_notes" placeholder="Additional notes"></textarea>
            </div>

            <button type="submit" name="update_attendance" class="btn btn-success">✓ Update</button>
            <button type="button" class="btn" onclick="closeModal('editModal')">Cancel</button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function switchTab(tabName) {
    const tabs = document.querySelectorAll('.tab');
    const contents = document.querySelectorAll('.tab-content');
    
    tabs.forEach(t => t.classList.remove('active'));
    contents.forEach(c => c.classList.remove('active'));
    
    event.target.classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}

function editAttendance(attendance) {
    <?php if (!$canManageAttendance): ?>
    return;
    <?php endif; ?>
    document.getElementById('edit_id').value = attendance.id;
    document.getElementById('edit_status').value = attendance.status;
    document.getElementById('edit_notes').value = attendance.notes || '';
    document.getElementById('editModal').style.display = 'block';
}

function captureLocation(prefix) {
    <?php if (!$canManageAttendance): ?>
    return;
    <?php endif; ?>
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById(prefix + '_lat').value = position.coords.latitude.toFixed(6);
            document.getElementById(prefix + '_lng').value = position.coords.longitude.toFixed(6);
            alert('Location captured!');
        }, function() {
            alert('Unable to get location.');
        });
    } else {
        alert('Geolocation not supported.');
    }
}

function closeModal(modalId) {
    <?php if (!$canManageAttendance): ?>
    return;
    <?php endif; ?>
    document.getElementById(modalId).style.display = 'none';
}

// Close modal when clicking outside
window.addEventListener('click', function(event) {
    <?php if (!$canManageAttendance): ?>
    return;
    <?php endif; ?>
    const modals = ['markModal', 'editModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
});
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
