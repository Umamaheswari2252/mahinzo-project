<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/staff_auth.php';

staff_auth_bootstrap($pdo);
staff_require_permission('staff_manage', BASE_PATH . 'staff_management/delivery_staff.php');

// Reuse delivery_staff table for all staff by adding a staff_role column once.
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM delivery_staff LIKE 'staff_role'");
    if (!$colStmt || !$colStmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN staff_role VARCHAR(50) NOT NULL DEFAULT 'Delivery Boy' AFTER full_name");
    }

    $locationColStmt = $pdo->query("SHOW COLUMNS FROM delivery_staff LIKE 'location_id'");
    if (!$locationColStmt || !$locationColStmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN location_id INT(11) DEFAULT NULL AFTER service_zone");
        $pdo->exec("ALTER TABLE delivery_staff ADD INDEX idx_delivery_staff_location_id (location_id)");
    }
} catch (Throwable $e) {
    // Keep page working even if schema change is already applied externally.
}

/* =====================================================
   HELPER: Generate Unique Staff ID
===================================================== */
function generateStaffID($pdo) {
    $prefix = 'DS';
    $year = date('Y');
    
    // Get last staff ID
    $stmt = $pdo->query("SELECT staff_id FROM delivery_staff WHERE staff_id LIKE '$prefix$year%' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($last && $last['staff_id']) {
        $lastNum = intval(substr($last['staff_id'], -4));
        $newNum = $lastNum + 1;
    } else {
        $newNum = 1;
    }
    
    return $prefix . $year . str_pad($newNum, 4, '0', STR_PAD_LEFT);
}

/* =====================================================
   HELPER: Handle File Upload
===================================================== */
function handleFileUpload($file, $fieldName) {
    if (!isset($file['name']) || empty($file['name'])) {
        return null;
    }
    
    $uploadDir = __DIR__ . '/../uploads/delivery_staff/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = $fieldName . '_' . time() . '_' . rand(1000, 9999) . '.' . $extension;
    $targetPath = $uploadDir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return 'uploads/delivery_staff/' . $filename;
    }
    
    return null;
}

function redirectStaffForm(string $query, string $message): void {
    header('Location: ' . BASE_PATH . 'staff_management/delivery_staff.php?' . $query . '&error=' . urlencode($message));
    exit;
}

function fetchActiveLocations(PDO $pdo): array {
    $stmt = $pdo->query("\n        SELECT 
            location_id,
            COALESCE(NULLIF(display_name, ''), location_name) AS location_label,
            location_name,
            pincode
        FROM locations
        WHERE status = 1
        ORDER BY location_label ASC
    ");

    if (!$stmt) {
        return [];
    }

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function resolveServiceZoneFromLocation(array $post, array $locationsById, bool $isDeliveryRole): array {
    if (!$isDeliveryRole) {
        return [
            'service_zone' => null,
            'location_id' => null,
            'error' => null,
        ];
    }

    $locationId = (int) ($post['location_id'] ?? 0);
    if ($locationId <= 0 || !isset($locationsById[$locationId])) {
        return [
            'service_zone' => null,
            'location_id' => null,
            'error' => 'Please select a valid service location.',
        ];
    }

    return [
        'service_zone' => $locationsById[$locationId]['location_label'],
        'location_id' => $locationId,
        'error' => null,
    ];
}

$locationOptions = fetchActiveLocations($pdo);
$locationsById = [];
foreach ($locationOptions as $loc) {
    $locationsById[(int) $loc['location_id']] = $loc;
}

function resolveStaffAccessPayload(PDO $pdo, array $post, ?array $existing = null): array {
    $roleId = (int) ($post['role_id'] ?? 0);
    $roleName = staff_get_role_name($pdo, $roleId);
    $canLogin = isset($post['can_login']) ? 1 : 0;
    $loginUsername = trim((string) ($post['login_username'] ?? ''));
    $loginPassword = (string) ($post['login_password'] ?? '');

    if ($roleId <= 0 || $roleName === '' || $roleName === 'Owner') {
        return ['error' => 'Please choose a valid access role for this staff account.'];
    }

    if ($canLogin === 1) {
        if ($loginUsername === '') {
            return ['error' => 'Login username is required when portal login is enabled.'];
        }

        $excludeId = $existing ? (int) ($existing['id'] ?? 0) : null;
        if (staff_identity_exists($pdo, $loginUsername, 'delivery_staff', $excludeId)) {
            return ['error' => 'That login username is already used by another account.'];
        }
    }

    $passwordHash = $existing['password_hash'] ?? null;
    if ($canLogin === 1 && $loginPassword !== '') {
        $passwordHash = password_hash($loginPassword, PASSWORD_BCRYPT);
    }
    if ($canLogin === 1 && !$passwordHash) {
        return ['error' => 'Password is required when enabling portal login.'];
    }

    if ($canLogin === 0) {
        $loginUsername = '';
        $passwordHash = null;
    }

    return [
        'role_id' => $roleId,
        'role_name' => $roleName,
        'can_login' => $canLogin,
        'login_username' => $loginUsername !== '' ? $loginUsername : null,
        'password_hash' => $passwordHash,
    ];
}

/* =====================================================
   HANDLE ADD STAFF
===================================================== */
if (isset($_POST['add_staff'])) {

    $roleOption = trim((string) ($_POST['staff_role'] ?? 'Delivery Boy'));
    $customRole = trim((string) ($_POST['custom_staff_role'] ?? ''));
    $staffRole = $roleOption === 'Others' ? $customRole : 'Delivery Boy';
    if ($staffRole === '') {
        $staffRole = 'Others';
    }
    $isDeliveryRole = strcasecmp($staffRole, 'Delivery Boy') === 0;
    $accessPayload = resolveStaffAccessPayload($pdo, $_POST);
    if (!empty($accessPayload['error'])) {
        redirectStaffForm('add=1', (string) $accessPayload['error']);
    }
    $locationPayload = resolveServiceZoneFromLocation($_POST, $locationsById, $isDeliveryRole);
    if (!empty($locationPayload['error'])) {
        redirectStaffForm('add=1', (string) $locationPayload['error']);
    }

    // Handle file uploads
    $profilePhoto = handleFileUpload($_FILES['profile_photo'] ?? null, 'profile');
    $aadhaarPhoto = handleFileUpload($_FILES['aadhaar_photo'] ?? null, 'aadhaar');
    $licensePhoto = $isDeliveryRole ? handleFileUpload($_FILES['license_photo'] ?? null, 'license') : null;
    $rcBookUpload = $isDeliveryRole ? handleFileUpload($_FILES['rc_book_upload'] ?? null, 'rc') : null;
    
    // Generate Staff ID
    $staffID = generateStaffID($pdo);
    
    $stmt = $pdo->prepare("
        INSERT INTO delivery_staff (
            full_name, staff_role, role_id, phone_primary, phone_alternate, email, login_username, password_hash, can_login, profile_photo, 
            date_of_birth, gender, blood_group, emergency_contact_name, emergency_contact_number,
            current_address, permanent_address, city, area, pincode, landmark, service_zone, location_id,
            aadhaar_number, pan_number, driving_license_number, license_expiry_date, 
            aadhaar_photo, license_photo, police_verification_status,
            vehicle_type, vehicle_number, vehicle_model, rc_book_upload, insurance_expiry_date, fuel_type,
            staff_id, joining_date, shift_timing, working_days, delivery_type,
            status, current_availability,
            payment_type, salary_amount, per_delivery_rate, bank_account_number, ifsc_code, upi_id,
            notes, admin_comments
        )
        VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?,
            ?, ?, ?, ?, ?, ?,
            ?, ?
        )
    ");

    $stmt->execute([
        // Personal Details
        $_POST['full_name'],
        $staffRole,
        $accessPayload['role_id'],
        $_POST['phone_primary'],
        $_POST['phone_alternate'] ?? null,
        $_POST['email'] ?? null,
        $accessPayload['login_username'],
        $accessPayload['password_hash'],
        $accessPayload['can_login'],
        $profilePhoto,
        $_POST['date_of_birth'] ?? null,
        $_POST['gender'] ?? null,
        $_POST['blood_group'] ?? null,
        $_POST['emergency_contact_name'] ?? null,
        $_POST['emergency_contact_number'] ?? null,
        // Address Details
        $_POST['current_address'] ?? null,
        $_POST['permanent_address'] ?? null,
        $_POST['city'] ?? null,
        $_POST['area'] ?? null,
        $_POST['pincode'] ?? null,
        $_POST['landmark'] ?? null,
        $locationPayload['service_zone'],
        $locationPayload['location_id'],
        // ID & Verification
        $_POST['aadhaar_number'] ?? null,
        $_POST['pan_number'] ?? null,
        $isDeliveryRole ? ($_POST['driving_license_number'] ?? null) : null,
        $isDeliveryRole ? ($_POST['license_expiry_date'] ?? null) : null,
        $aadhaarPhoto,
        $licensePhoto,
        $_POST['police_verification_status'] ?? 'Pending',
        // Vehicle Details
        $isDeliveryRole ? ($_POST['vehicle_type'] ?? 'Bike') : 'None',
        $isDeliveryRole ? ($_POST['vehicle_number'] ?? null) : null,
        $isDeliveryRole ? ($_POST['vehicle_model'] ?? null) : null,
        $rcBookUpload,
        $isDeliveryRole ? ($_POST['insurance_expiry_date'] ?? null) : null,
        $isDeliveryRole ? ($_POST['fuel_type'] ?? 'Petrol') : 'Not Applicable',
        // Work Details
        $staffID,
        $_POST['joining_date'] ?? date('Y-m-d'),
        $_POST['shift_timing'] ?? 'Full Day',
        $_POST['working_days'] ?? null,
        $isDeliveryRole ? ($_POST['delivery_type'] ?? 'Full-time') : null,
        // Status
        $_POST['status'] ?? 'Active',
        $isDeliveryRole ? ($_POST['current_availability'] ?? 'Offline') : 'Offline',
        // Payment Details
        $_POST['payment_type'] ?? 'Per Delivery',
        $_POST['salary_amount'] ?? 0,
        $isDeliveryRole ? ($_POST['per_delivery_rate'] ?? 0) : 0,
        $_POST['bank_account_number'] ?? null,
        $_POST['ifsc_code'] ?? null,
        $_POST['upi_id'] ?? null,
        // System Fields
        $_POST['notes'] ?? null,
        $_POST['admin_comments'] ?? null
    ]);

    header('Location: ' . BASE_PATH . 'staff_management/delivery_staff.php?msg=Staff added successfully with ID: ' . $staffID);
    exit;
}

/* =====================================================
   HANDLE EDIT STAFF
===================================================== */
if (isset($_POST['edit_staff']) && !empty($_POST['id'])) {

    $roleOption = trim((string) ($_POST['staff_role'] ?? 'Delivery Boy'));
    $customRole = trim((string) ($_POST['custom_staff_role'] ?? ''));
    $staffRole = $roleOption === 'Others' ? $customRole : 'Delivery Boy';
    if ($staffRole === '') {
        $staffRole = 'Others';
    }
    $isDeliveryRole = strcasecmp($staffRole, 'Delivery Boy') === 0;

    // Get existing record for file comparison
    $existingStmt = $pdo->prepare("SELECT * FROM delivery_staff WHERE id=?");
    $existingStmt->execute([$_POST['id']]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
    $accessPayload = resolveStaffAccessPayload($pdo, $_POST, $existing ?: null);
    if (!empty($accessPayload['error'])) {
        redirectStaffForm('edit=' . urlencode((string) $_POST['id']), (string) $accessPayload['error']);
    }
    $locationPayload = resolveServiceZoneFromLocation($_POST, $locationsById, $isDeliveryRole);
    if (!empty($locationPayload['error'])) {
        redirectStaffForm('edit=' . urlencode((string) $_POST['id']), (string) $locationPayload['error']);
    }
    
    // Handle file uploads (keep existing if no new upload)
    $profilePhoto = handleFileUpload($_FILES['profile_photo'] ?? null, 'profile') ?? $existing['profile_photo'];
    $aadhaarPhoto = handleFileUpload($_FILES['aadhaar_photo'] ?? null, 'aadhaar') ?? $existing['aadhaar_photo'];
    $licensePhoto = $isDeliveryRole
        ? (handleFileUpload($_FILES['license_photo'] ?? null, 'license') ?? $existing['license_photo'])
        : null;
    $rcBookUpload = $isDeliveryRole
        ? (handleFileUpload($_FILES['rc_book_upload'] ?? null, 'rc') ?? $existing['rc_book_upload'])
        : null;

    $stmt = $pdo->prepare("
        UPDATE delivery_staff
        SET full_name=?, staff_role=?, role_id=?, phone_primary=?, phone_alternate=?, email=?, login_username=?, password_hash=?, can_login=?, profile_photo=?,
            date_of_birth=?, gender=?, blood_group=?, emergency_contact_name=?, emergency_contact_number=?,
            current_address=?, permanent_address=?, city=?, area=?, pincode=?, landmark=?, service_zone=?, location_id=?,
            aadhaar_number=?, pan_number=?, driving_license_number=?, license_expiry_date=?,
            aadhaar_photo=?, license_photo=?, police_verification_status=?,
            vehicle_type=?, vehicle_number=?, vehicle_model=?, rc_book_upload=?, insurance_expiry_date=?, fuel_type=?,
            joining_date=?, shift_timing=?, working_days=?, delivery_type=?,
            status=?, current_availability=?,
            payment_type=?, salary_amount=?, per_delivery_rate=?, bank_account_number=?, ifsc_code=?, upi_id=?,
            notes=?, admin_comments=?
        WHERE id=?
    ");

    $stmt->execute([
        // Personal Details
        $_POST['full_name'],
        $staffRole,
        $accessPayload['role_id'],
        $_POST['phone_primary'],
        $_POST['phone_alternate'] ?? null,
        $_POST['email'] ?? null,
        $accessPayload['login_username'],
        $accessPayload['password_hash'],
        $accessPayload['can_login'],
        $profilePhoto,
        $_POST['date_of_birth'] ?? null,
        $_POST['gender'] ?? null,
        $_POST['blood_group'] ?? null,
        $_POST['emergency_contact_name'] ?? null,
        $_POST['emergency_contact_number'] ?? null,
        // Address Details
        $_POST['current_address'] ?? null,
        $_POST['permanent_address'] ?? null,
        $_POST['city'] ?? null,
        $_POST['area'] ?? null,
        $_POST['pincode'] ?? null,
        $_POST['landmark'] ?? null,
        $locationPayload['service_zone'],
        $locationPayload['location_id'],
        // ID & Verification
        $_POST['aadhaar_number'] ?? null,
        $_POST['pan_number'] ?? null,
        $isDeliveryRole ? ($_POST['driving_license_number'] ?? null) : null,
        $isDeliveryRole ? ($_POST['license_expiry_date'] ?? null) : null,
        $aadhaarPhoto,
        $licensePhoto,
        $_POST['police_verification_status'] ?? 'Pending',
        // Vehicle Details
        $isDeliveryRole ? ($_POST['vehicle_type'] ?? 'Bike') : 'None',
        $isDeliveryRole ? ($_POST['vehicle_number'] ?? null) : null,
        $isDeliveryRole ? ($_POST['vehicle_model'] ?? null) : null,
        $rcBookUpload,
        $isDeliveryRole ? ($_POST['insurance_expiry_date'] ?? null) : null,
        $isDeliveryRole ? ($_POST['fuel_type'] ?? 'Petrol') : 'Not Applicable',
        // Work Details
        $_POST['joining_date'] ?? date('Y-m-d'),
        $_POST['shift_timing'] ?? 'Full Day',
        $_POST['working_days'] ?? null,
        $isDeliveryRole ? ($_POST['delivery_type'] ?? 'Full-time') : null,
        // Status
        $_POST['status'] ?? 'Active',
        $isDeliveryRole ? ($_POST['current_availability'] ?? 'Offline') : 'Offline',
        // Payment Details
        $_POST['payment_type'] ?? 'Per Delivery',
        $_POST['salary_amount'] ?? 0,
        $isDeliveryRole ? ($_POST['per_delivery_rate'] ?? 0) : 0,
        $_POST['bank_account_number'] ?? null,
        $_POST['ifsc_code'] ?? null,
        $_POST['upi_id'] ?? null,
        // System Fields
        $_POST['notes'] ?? null,
        $_POST['admin_comments'] ?? null,
        // Where clause
        $_POST['id']
    ]);

    header('Location: ' . BASE_PATH . 'staff_management/delivery_staff.php?msg=Staff updated successfully');
    exit;
}

/* =====================================================
   HANDLE DELETE STAFF
===================================================== */
if (isset($_GET['delete'])) {

    $stmt = $pdo->prepare("DELETE FROM delivery_staff WHERE id=?");
    $stmt->execute([$_GET['delete']]);

    header('Location: ' . BASE_PATH . 'staff_management/delivery_staff.php?msg=Staff deleted');
    exit;
}

/* =====================================================
   INCLUDE HEADER AFTER ALL REDIRECT LOGIC
===================================================== */
$page_title = 'Staff Management';
require_once __DIR__ . '/../location/header.php';

$roleOptions = staff_fetch_roles($pdo, false);

/* =====================================================
   FETCH STAFF LIST WITH PERFORMANCE METRICS
===================================================== */
$staff = $pdo->query("
    SELECT ds.*, r.name AS access_role_name
    FROM delivery_staff ds
    LEFT JOIN roles r ON r.id = ds.role_id
    ORDER BY status='Active' DESC, status='Busy' DESC, full_name
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH EDIT DATA IF REQUESTED
===================================================== */
$edit = null;

if (isset($_GET['edit'])) {
    $st = $pdo->prepare("
        SELECT ds.*, r.name AS access_role_name
        FROM delivery_staff ds
        LEFT JOIN roles r ON r.id = ds.role_id
        WHERE ds.id = ?
    ");
    $st->execute([$_GET['edit']]);
    $edit = $st->fetch(PDO::FETCH_ASSOC);
}

/* =====================================================
   VIEW MODE - Show complete staff details
===================================================== */
$viewStaff = null;
if (isset($_GET['view'])) {
    $st = $pdo->prepare("
        SELECT ds.*, r.name AS access_role_name
        FROM delivery_staff ds
        LEFT JOIN roles r ON r.id = ds.role_id
        WHERE ds.id = ?
    ");
    $st->execute([$_GET['view']]);
    $viewStaff = $st->fetch(PDO::FETCH_ASSOC);
}

$staffPageUrl = BASE_PATH . 'staff_management/delivery_staff.php';
$requestedAddLocationId = (int) ($_GET['location_id'] ?? 0);
$hasRequestedAddLocation = $requestedAddLocationId > 0 && isset($locationsById[$requestedAddLocationId]);
$showLocationChooser = isset($_GET['add']) && !isset($_GET['edit']) && !$hasRequestedAddLocation;
$showStaffForm = isset($_GET['edit']) || (isset($_GET['add']) && $hasRequestedAddLocation);
?>

<style>
body { font-family: 'Times New Roman', Times, serif; }
* {
    box-sizing: border-box;
}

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
    font-size: 18px;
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

.btn-info { background: #17a2b8; }
.btn-info:hover { background: #138496; }

.btn-secondary { background: #6c757d; }
.btn-secondary:hover { background: #5a6268; }

table {
    width:100%;
    border-collapse:collapse;
    margin:20px 0;
    font-size: 14px;
}

th, td {
    border:1px solid #ddd;
    padding:10px;
    text-align: left;
}

th { 
    background:#f3eaff; 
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

.status-active { background: #d4edda; color: #155724; }
.status-inactive { background: #f8d7da; color: #721c24; }
.status-onleave { background: #fff3cd; color: #856404; }
.status-busy { background: #cce5ff; color: #004085; }
.status-suspended { background: #e2e3e5; color: #383d41; }
.status-blocked { background: #f5c6cb; color: #721c24; }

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
    font-size: 14px;
}

.form-group input,
.form-group select,
.form-group textarea {
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
    width: 100%;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #530862;
    box-shadow: 0 0 0 2px rgba(83, 8, 98, 0.1);
}

.form-group textarea {
    resize: vertical;
    min-height: 80px;
}

.form-section {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 25px;
    border: 1px solid #e5e5e5;
}

.alert {
    padding: 12px 20px;
    border-radius: 6px;
    margin-bottom: 20px;
    font-weight: 500;
}

.alert-success {
    background:#d4edda;
    color:#155724;
    border: 1px solid #c3e6cb;
}

.form-actions {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 2px solid #e5e5e5;
}

.view-detail-row {
    display: grid;
    grid-template-columns: 200px 1fr;
    padding: 12px;
    border-bottom: 1px solid #eee;
}

.view-detail-label {
    font-weight: 600;
    color: #555;
}

.view-detail-value {
    color: #333;
}

.view-section {
    background: #fff;
    padding: 20px;
    margin-bottom: 20px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.staff-photo {
    max-width: 150px;
    max-height: 150px;
    border-radius: 8px;
    border: 2px solid #ddd;
}

.file-preview {
    font-size: 12px;
    color: #666;
    margin-top: 5px;
}

.performance-metrics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin: 20px 0;
}

.metric-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 20px;
    border-radius: 10px;
    color: white;
    text-align: center;
}

.metric-card h4 {
    margin: 0 0 10px 0;
    font-size: 14px;
    opacity: 0.9;
}

.metric-card .value {
    font-size: 28px;
    font-weight: bold;
}

.required {
    color: red;
}

.delivery-only {
    transition: all 0.2s ease;
}

.role-hint {
    margin: 8px 0 0 0;
    padding: 8px 10px;
    border-radius: 6px;
    background: #eef6ff;
    color: #0b4f8a;
    font-size: 12px;
}

.custom-role-wrap {
    margin-top: 10px;
}

.login-only {
    transition: all 0.2s ease;
}
</style>

<?php if ($viewStaff): ?>
<!-- ================= VIEW STAFF DETAILS ================= -->
<div class="container">
    <h2>📋 Delivery Staff Details - <?= htmlspecialchars($viewStaff['full_name']) ?></h2>
    
    <div style="margin-bottom: 20px;">
        <a class="btn btn-secondary" href="delivery_staff.php">← Back to List</a>
        <a class="btn btn-info" href="?edit=<?= $viewStaff['id'] ?>">✏️ Edit</a>
    </div>

    <!-- Performance Metrics -->
    <div class="performance-metrics">
        <div class="metric-card">
            <h4>Total Deliveries</h4>
            <div class="value"><?= $viewStaff['total_deliveries_completed'] ?? 0 ?></div>
        </div>
        <div class="metric-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
            <h4>Customer Rating</h4>
            <div class="value"><?= number_format($viewStaff['customer_rating'] ?? 0, 2) ?> ⭐</div>
        </div>
        <div class="metric-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
            <h4>On-Time %</h4>
            <div class="value"><?= number_format($viewStaff['ontime_delivery_percentage'] ?? 0, 1) ?>%</div>
        </div>
        <div class="metric-card" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);">
            <h4>Avg Time (mins)</h4>
            <div class="value"><?= $viewStaff['average_delivery_time_minutes'] ?? 0 ?></div>
        </div>
    </div>

    <!-- Personal Details -->
    <div class="view-section">
        <h3>👤 Personal Details</h3>
        <?php if ($viewStaff['profile_photo']): ?>
            <div style="margin-bottom: 15px;">
                <img src="../<?= htmlspecialchars($viewStaff['profile_photo']) ?>" class="staff-photo" alt="Profile Photo">
            </div>
        <?php endif; ?>
        
        <div class="view-detail-row">
            <div class="view-detail-label">Staff ID:</div>
            <div class="view-detail-value"><strong><?= htmlspecialchars($viewStaff['staff_id']) ?></strong></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Full Name:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['full_name']) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Role:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['staff_role'] ?? 'Delivery Boy') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Access Role:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['access_role_name'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Portal Login:</div>
            <div class="view-detail-value"><?= !empty($viewStaff['can_login']) ? 'Enabled' : 'Disabled' ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Login Username:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['login_username'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Phone (Primary):</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['phone_primary']) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Phone (Alternate):</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['phone_alternate'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Email:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['email'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Date of Birth:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['date_of_birth'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Gender:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['gender'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Blood Group:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['blood_group'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Emergency Contact:</div>
            <div class="view-detail-value">
                <?= htmlspecialchars($viewStaff['emergency_contact_name'] ?? '-') ?> 
                <?php if ($viewStaff['emergency_contact_number']): ?>
                    - <?= htmlspecialchars($viewStaff['emergency_contact_number']) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Address Details -->
    <div class="view-section">
        <h3>📍 Address Details</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Current Address:</div>
            <div class="view-detail-value"><?= nl2br(htmlspecialchars($viewStaff['current_address'] ?? '-')) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Permanent Address:</div>
            <div class="view-detail-value"><?= nl2br(htmlspecialchars($viewStaff['permanent_address'] ?? '-')) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">City / Area:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['city'] ?? '-') ?> / <?= htmlspecialchars($viewStaff['area'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Pincode:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['pincode'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Landmark:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['landmark'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Service Zone:</div>
            <div class="view-detail-value"><strong><?= htmlspecialchars($viewStaff['service_zone'] ?? '-') ?></strong></div>
        </div>
    </div>

    <!-- ID & Verification -->
    <div class="view-section">
        <h3>🆔 ID & Verification Details</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Aadhaar Number:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['aadhaar_number'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">PAN Number:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['pan_number'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Driving License:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['driving_license_number'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">License Expiry:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['license_expiry_date'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Police Verification:</div>
            <div class="view-detail-value">
                <span class="status-badge <?= $viewStaff['police_verification_status'] == 'Verified' ? 'status-active' : 'status-onleave' ?>">
                    <?= htmlspecialchars($viewStaff['police_verification_status'] ?? '-') ?>
                </span>
            </div>
        </div>
        <?php if ($viewStaff['aadhaar_photo'] || $viewStaff['license_photo']): ?>
            <div class="view-detail-row">
                <div class="view-detail-label">Documents:</div>
                <div class="view-detail-value">
                    <?php if ($viewStaff['aadhaar_photo']): ?>
                        <a href="../<?= htmlspecialchars($viewStaff['aadhaar_photo']) ?>" target="_blank" class="btn btn-sm">View Aadhaar</a>
                    <?php endif; ?>
                    <?php if ($viewStaff['license_photo']): ?>
                        <a href="../<?= htmlspecialchars($viewStaff['license_photo']) ?>" target="_blank" class="btn btn-sm">View License</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Vehicle Details -->
    <div class="view-section">
        <h3>🏍️ Vehicle Details</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Vehicle Type:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['vehicle_type'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Vehicle Number:</div>
            <div class="view-detail-value"><strong><?= htmlspecialchars($viewStaff['vehicle_number'] ?? '-') ?></strong></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Model:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['vehicle_model'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Fuel Type:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['fuel_type'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Insurance Expiry:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['insurance_expiry_date'] ?? '-') ?></div>
        </div>
        <?php if ($viewStaff['rc_book_upload']): ?>
            <div class="view-detail-row">
                <div class="view-detail-label">RC Book:</div>
                <div class="view-detail-value">
                    <a href="../<?= htmlspecialchars($viewStaff['rc_book_upload']) ?>" target="_blank" class="btn btn-sm">View RC Book</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Work Details -->
    <div class="view-section">
        <h3>💼 Work Details</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Joining Date:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['joining_date'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Delivery Type:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['delivery_type'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Shift Timing:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['shift_timing'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Working Days:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['working_days'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Current Status:</div>
            <div class="view-detail-value">
                <span class="status-badge <?= 
                    $viewStaff['status'] == 'Active' ? 'status-active' : 
                    ($viewStaff['status'] == 'On Leave' ? 'status-onleave' : 'status-inactive') 
                ?>">
                    <?= htmlspecialchars($viewStaff['status'] ?? '-') ?>
                </span>
            </div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Current Availability:</div>
            <div class="view-detail-value">
                <span class="status-badge <?= 
                    $viewStaff['current_availability'] == 'Available' ? 'status-active' : 
                    ($viewStaff['current_availability'] == 'Busy' ? 'status-busy' : 'status-inactive') 
                ?>">
                    <?= htmlspecialchars($viewStaff['current_availability'] ?? '-') ?>
                </span>
            </div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Assigned Orders:</div>
            <div class="view-detail-value"><?= $viewStaff['current_assigned_orders_count'] ?? 0 ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Last Active:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['last_active_time'] ?? '-') ?></div>
        </div>
    </div>

    <!-- Payment Details -->
    <div class="view-section">
        <h3>💰 Payment Details</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Payment Type:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['payment_type'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Monthly Salary:</div>
            <div class="view-detail-value">₹<?= number_format($viewStaff['salary_amount'] ?? 0, 2) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Per Delivery Rate:</div>
            <div class="view-detail-value">₹<?= number_format($viewStaff['per_delivery_rate'] ?? 0, 2) ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Bank Account:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['bank_account_number'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">IFSC Code:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['ifsc_code'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">UPI ID:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['upi_id'] ?? '-') ?></div>
        </div>
    </div>

    <!-- System Info -->
    <div class="view-section">
        <h3>⚙️ System Information</h3>
        <div class="view-detail-row">
            <div class="view-detail-label">Created Date:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['created_date'] ?? '-') ?></div>
        </div>
        <div class="view-detail-row">
            <div class="view-detail-label">Last Updated:</div>
            <div class="view-detail-value"><?= htmlspecialchars($viewStaff['last_updated'] ?? '-') ?></div>
        </div>
        <?php if ($viewStaff['notes']): ?>
            <div class="view-detail-row">
                <div class="view-detail-label">Notes:</div>
                <div class="view-detail-value"><?= nl2br(htmlspecialchars($viewStaff['notes'])) ?></div>
            </div>
        <?php endif; ?>
        <?php if ($viewStaff['admin_comments']): ?>
            <div class="view-detail-row">
                <div class="view-detail-label">Admin Comments:</div>
                <div class="view-detail-value"><?= nl2br(htmlspecialchars($viewStaff['admin_comments'])) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div style="margin-top: 20px;">
        <a class="btn btn-secondary" href="<?= htmlspecialchars($staffPageUrl) ?>">← Back to List</a>
        <a class="btn btn-info" href="?edit=<?= $viewStaff['id'] ?>">✏️ Edit</a>
    </div>
</div>

<?php else: ?>
<!-- ================= MAIN STAFF MANAGEMENT PAGE ================= -->
<div class="container">

    <h2>👥 Staff Management (Common)</h2>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success">
            ✓ <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <?php if(isset($_GET['error'])): ?>
        <div class="alert" style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;">
            <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <?php if (!isset($_GET['add']) && !isset($_GET['edit'])): ?>
        <!-- ================= ADD NEW BUTTON ================= -->
        <div style="margin-bottom: 20px;">
            <a href="<?= htmlspecialchars($staffPageUrl) ?>?add=1" class="btn btn-success">➕ Add New Staff</a>
        </div>
    <?php endif; ?>

    <?php if ($showLocationChooser): ?>
    <div class="form-section" style="max-width:700px;">
        <h3>📍 Choose Location First</h3>
        <?php if (empty($locationOptions)): ?>
            <div class="alert" style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;">
                No active locations found. Please create/activate a location first.
            </div>
            <a class="btn btn-secondary" href="<?= htmlspecialchars($staffPageUrl) ?>">← Back to List</a>
        <?php else: ?>
            <form method="get" action="<?= htmlspecialchars($staffPageUrl) ?>">
                <input type="hidden" name="add" value="1">
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label>Select Service Location <span class="required">*</span></label>
                        <select name="location_id" required>
                            <option value="">Choose location</option>
                            <?php foreach ($locationOptions as $loc): ?>
                                <option value="<?= (int) $loc['location_id'] ?>">
                                    <?= htmlspecialchars($loc['location_label']) ?><?= !empty($loc['pincode']) ? ' (' . htmlspecialchars($loc['pincode']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color:#666;">After choosing location, full staff form will open.</small>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-success" type="submit">Continue</button>
                    <a class="btn btn-secondary" href="<?= htmlspecialchars($staffPageUrl) ?>">✖ Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($showStaffForm): ?>
    <!-- ================= COMPREHENSIVE ADD / EDIT FORM ================= -->

    <form method="post" enctype="multipart/form-data">

        <input type="hidden" name="id" value="<?= $edit['id'] ?? '' ?>">

        <!-- ========== SECTION 1: PERSONAL DETAILS ========== -->
        <div class="form-section">
            <h3>👤 1) Personal Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Role <span class="required">*</span></label>
                    <?php
                    $savedRole = $edit['staff_role'] ?? 'Delivery Boy';
                    $selectedRole = ($savedRole === 'Delivery Boy') ? 'Delivery Boy' : 'Others';
                    $customRoleValue = ($savedRole === 'Delivery Boy') ? '' : $savedRole;
                    ?>
                    <select name="staff_role" id="staff_role" required>
                        <?php foreach (['Delivery Boy', 'Others'] as $role): ?>
                            <option value="<?= $role ?>" <?= $selectedRole == $role ? 'selected' : '' ?>><?= $role ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-group custom-role-wrap" id="customRoleWrap">
                        <label>Enter Role <span class="required">*</span></label>
                        <input type="text" id="custom_staff_role" name="custom_staff_role" placeholder="Manager / Admin / Support / Warehouse" value="<?= htmlspecialchars($customRoleValue) ?>">
                    </div>
                    <div class="role-hint">Select Delivery Boy for rider fields. Select Others to enter custom role.</div>
                </div>

                <div class="form-group">
                    <label>Full Name <span class="required">*</span></label>
                    <input type="text" name="full_name" required
                           value="<?= htmlspecialchars($edit['full_name'] ?? '') ?>"
                           placeholder="Enter full name">
                </div>

                <div class="form-group">
                    <label>Phone Number (Primary) <span class="required">*</span></label>
                    <input type="tel" name="phone_primary" required
                           value="<?= htmlspecialchars($edit['phone_primary'] ?? '') ?>"
                           placeholder="+91 9876543210">
                </div>

                <div class="form-group">
                    <label>Alternate Phone</label>
                    <input type="tel" name="phone_alternate"
                           value="<?= htmlspecialchars($edit['phone_alternate'] ?? '') ?>"
                           placeholder="Optional">
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email"
                           value="<?= htmlspecialchars($edit['email'] ?? '') ?>"
                           placeholder="staff@example.com">
                </div>

                <div class="form-group">
                    <label>Date of Birth</label>
                    <input type="date" name="date_of_birth"
                           value="<?= htmlspecialchars($edit['date_of_birth'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>Gender</label>
                    <select name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male" <?= ($edit['gender'] ?? '') == 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($edit['gender'] ?? '') == 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= ($edit['gender'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Blood Group</label>
                    <select name="blood_group">
                        <option value="">Select Blood Group</option>
                        <?php foreach(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
                            <option value="<?= $bg ?>" <?= ($edit['blood_group'] ?? '') == $bg ? 'selected' : '' ?>><?= $bg ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Profile Photo</label>
                    <input type="file" name="profile_photo" accept="image/*">
                    <?php if (!empty($edit['profile_photo'])): ?>
                        <div class="file-preview">Current: <a href="../<?= $edit['profile_photo'] ?>" target="_blank">View</a></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Emergency Contact Name</label>
                    <input type="text" name="emergency_contact_name"
                           value="<?= htmlspecialchars($edit['emergency_contact_name'] ?? '') ?>"
                           placeholder="Contact person name">
                </div>

                <div class="form-group">
                    <label>Emergency Contact Number</label>
                    <input type="tel" name="emergency_contact_number"
                           value="<?= htmlspecialchars($edit['emergency_contact_number'] ?? '') ?>"
                           placeholder="+91 9876543210">
                </div>
            </div>
        </div>

        <!-- ========== SECTION 2: ADDRESS DETAILS ========== -->
        <div class="form-section">
            <h3>📍 2) Address Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Current Address</label>
                    <textarea name="current_address" placeholder="Enter current residential address"><?= htmlspecialchars($edit['current_address'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Permanent Address</label>
                    <textarea name="permanent_address" placeholder="Enter permanent address"><?= htmlspecialchars($edit['permanent_address'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>City <span class="required">*</span></label>
                    <input type="text" name="city" required
                           value="<?= htmlspecialchars($edit['city'] ?? '') ?>"
                           placeholder="e.g., Trichy, Chennai">
                </div>

                <div class="form-group">
                    <label>Area</label>
                    <input type="text" name="area"
                           value="<?= htmlspecialchars($edit['area'] ?? '') ?>"
                           placeholder="e.g., Thillai Nagar">
                </div>

                <div class="form-group">
                    <label>Pincode</label>
                    <input type="text" name="pincode" maxlength="6"
                           value="<?= htmlspecialchars($edit['pincode'] ?? '') ?>"
                           placeholder="620001">
                </div>

                <div class="form-group">
                    <label>Landmark</label>
                    <input type="text" name="landmark"
                           value="<?= htmlspecialchars($edit['landmark'] ?? '') ?>"
                           placeholder="Near temple/mall">
                </div>

                <div class="form-group delivery-only">
                    <label>Service Zone / Delivery Area <span class="required">*</span></label>
                    <?php
                    $selectedLocationId = (int) ($_POST['location_id'] ?? 0);
                    if ($selectedLocationId <= 0 && isset($_GET['add']) && !isset($_GET['edit']) && $hasRequestedAddLocation) {
                        $selectedLocationId = $requestedAddLocationId;
                    }
                    if ($selectedLocationId <= 0 && !empty($edit['location_id'])) {
                        $selectedLocationId = (int) $edit['location_id'];
                    }
                    if ($selectedLocationId <= 0 && !empty($edit['service_zone'])) {
                        foreach ($locationOptions as $loc) {
                            if (($loc['location_label'] ?? '') === $edit['service_zone']) {
                                $selectedLocationId = (int) $loc['location_id'];
                                break;
                            }
                        }
                    }
                    ?>
                    <select name="location_id" required>
                        <option value="">Select service location</option>
                        <?php foreach ($locationOptions as $loc): ?>
                            <option value="<?= (int) $loc['location_id'] ?>" <?= $selectedLocationId === (int) $loc['location_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($loc['location_label']) ?><?= !empty($loc['pincode']) ? ' (' . htmlspecialchars($loc['pincode']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small style="color:#666;">Loaded from locations table (active locations only).</small>
                </div>
            </div>
        </div>

        <!-- ========== SECTION 3: ID & VERIFICATION ========== -->
        <div class="form-section">
            <h3>🆔 3) ID & Verification Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Aadhaar Number</label>
                    <input type="text" name="aadhaar_number" maxlength="12"
                           value="<?= htmlspecialchars($edit['aadhaar_number'] ?? '') ?>"
                           placeholder="XXXX XXXX XXXX">
                </div>

                <div class="form-group">
                    <label>PAN Number</label>
                    <input type="text" name="pan_number" maxlength="10"
                           value="<?= htmlspecialchars($edit['pan_number'] ?? '') ?>"
                           placeholder="ABCDE1234F" style="text-transform: uppercase;">
                </div>

                <div class="form-group delivery-only">
                    <label>Driving License Number</label>
                    <input type="text" name="driving_license_number"
                           value="<?= htmlspecialchars($edit['driving_license_number'] ?? '') ?>"
                           placeholder="DL-XXXXXXXXXX">
                </div>

                <div class="form-group delivery-only">
                    <label>License Expiry Date</label>
                    <input type="date" name="license_expiry_date"
                           value="<?= htmlspecialchars($edit['license_expiry_date'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>Aadhaar Photo Upload</label>
                    <input type="file" name="aadhaar_photo" accept="image/*,application/pdf">
                    <?php if (!empty($edit['aadhaar_photo'])): ?>
                        <div class="file-preview">Current: <a href="../<?= $edit['aadhaar_photo'] ?>" target="_blank">View</a></div>
                    <?php endif; ?>
                </div>

                <div class="form-group delivery-only">
                    <label>License Photo Upload</label>
                    <input type="file" name="license_photo" accept="image/*,application/pdf">
                    <?php if (!empty($edit['license_photo'])): ?>
                        <div class="file-preview">Current: <a href="../<?= $edit['license_photo'] ?>" target="_blank">View</a></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Police Verification Status</label>
                    <select name="police_verification_status">
                        <option value="Pending" <?= ($edit['police_verification_status'] ?? '') == 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Verified" <?= ($edit['police_verification_status'] ?? '') == 'Verified' ? 'selected' : '' ?>>Verified</option>
                        <option value="Not Required" <?= ($edit['police_verification_status'] ?? '') == 'Not Required' ? 'selected' : '' ?>>Not Required</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- ========== SECTION 4: VEHICLE DETAILS ========== -->
        <div class="form-section delivery-only">
            <h3>🏍️ 4) Vehicle Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Vehicle Type</label>
                    <select name="vehicle_type">
                        <option value="Bike" <?= ($edit['vehicle_type'] ?? 'Bike') == 'Bike' ? 'selected' : '' ?>>Bike</option>
                        <option value="Cycle" <?= ($edit['vehicle_type'] ?? '') == 'Cycle' ? 'selected' : '' ?>>Cycle</option>
                        <option value="EV" <?= ($edit['vehicle_type'] ?? '') == 'EV' ? 'selected' : '' ?>>EV</option>
                        <option value="Auto" <?= ($edit['vehicle_type'] ?? '') == 'Auto' ? 'selected' : '' ?>>Auto</option>
                        <option value="Car" <?= ($edit['vehicle_type'] ?? '') == 'Car' ? 'selected' : '' ?>>Car</option>
                        <option value="None" <?= ($edit['vehicle_type'] ?? '') == 'None' ? 'selected' : '' ?>>None</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Vehicle Number</label>
                    <input type="text" name="vehicle_number"
                           value="<?= htmlspecialchars($edit['vehicle_number'] ?? '') ?>"
                           placeholder="TN-01-AB-1234" style="text-transform: uppercase;">
                </div>

                <div class="form-group">
                    <label>Vehicle Model</label>
                    <input type="text" name="vehicle_model"
                           value="<?= htmlspecialchars($edit['vehicle_model'] ?? '') ?>"
                           placeholder="Honda Activa 6G">
                </div>

                <div class="form-group">
                    <label>Fuel Type</label>
                    <select name="fuel_type">
                        <option value="Petrol" <?= ($edit['fuel_type'] ?? 'Petrol') == 'Petrol' ? 'selected' : '' ?>>Petrol</option>
                        <option value="Diesel" <?= ($edit['fuel_type'] ?? '') == 'Diesel' ? 'selected' : '' ?>>Diesel</option>
                        <option value="Electric" <?= ($edit['fuel_type'] ?? '') == 'Electric' ? 'selected' : '' ?>>Electric</option>
                        <option value="CNG" <?= ($edit['fuel_type'] ?? '') == 'CNG' ? 'selected' : '' ?>>CNG</option>
                        <option value="Not Applicable" <?= ($edit['fuel_type'] ?? '') == 'Not Applicable' ? 'selected' : '' ?>>Not Applicable</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Insurance Expiry Date</label>
                    <input type="date" name="insurance_expiry_date"
                           value="<?= htmlspecialchars($edit['insurance_expiry_date'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>RC Book Upload</label>
                    <input type="file" name="rc_book_upload" accept="image/*,application/pdf">
                    <?php if (!empty($edit['rc_book_upload'])): ?>
                        <div class="file-preview">Current: <a href="../<?= $edit['rc_book_upload'] ?>" target="_blank">View</a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ========== SECTION 5: WORK DETAILS ========== -->
        <div class="form-section">
            <h3>💼 5) Work Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Joining Date <span class="required">*</span></label>
                    <input type="date" name="joining_date" required
                           value="<?= htmlspecialchars($edit['joining_date'] ?? date('Y-m-d')) ?>">
                </div>

                <div class="form-group delivery-only">
                    <label>Delivery Type</label>
                    <select name="delivery_type">
                        <option value="Full-time" <?= ($edit['delivery_type'] ?? 'Full-time') == 'Full-time' ? 'selected' : '' ?>>Full-time</option>
                        <option value="Part-time" <?= ($edit['delivery_type'] ?? '') == 'Part-time' ? 'selected' : '' ?>>Part-time</option>
                        <option value="Contract" <?= ($edit['delivery_type'] ?? '') == 'Contract' ? 'selected' : '' ?>>Contract</option>
                        <option value="Freelance" <?= ($edit['delivery_type'] ?? '') == 'Freelance' ? 'selected' : '' ?>>Freelance</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Shift Timing</label>
                    <select name="shift_timing">
                        <option value="Full Day" <?= ($edit['shift_timing'] ?? 'Full Day') == 'Full Day' ? 'selected' : '' ?>>Full Day</option>
                        <option value="Morning" <?= ($edit['shift_timing'] ?? '') == 'Morning' ? 'selected' : '' ?>>Morning (6 AM - 2 PM)</option>
                        <option value="Evening" <?= ($edit['shift_timing'] ?? '') == 'Evening' ? 'selected' : '' ?>>Evening (2 PM - 10 PM)</option>
                        <option value="Night" <?= ($edit['shift_timing'] ?? '') == 'Night' ? 'selected' : '' ?>>Night (8 PM - 4 AM)</option>
                        <option value="Flexible" <?= ($edit['shift_timing'] ?? '') == 'Flexible' ? 'selected' : '' ?>>Flexible</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Working Days</label>
                    <input type="text" name="working_days"
                           value="<?= htmlspecialchars($edit['working_days'] ?? '') ?>"
                           placeholder="Mon-Sat, All Days, etc.">
                </div>
            </div>
        </div>

        <!-- ========== SECTION 6: PORTAL LOGIN & ACCESS ========== -->
        <div class="form-section">
            <h3>🔐 6) Portal Login & Access</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Access Role <span class="required">*</span></label>
                    <select name="role_id" required>
                        <option value="">Select access role</option>
                        <?php foreach ($roleOptions as $role): ?>
                            <option value="<?= (int) $role['id'] ?>" <?= ((int) ($edit['role_id'] ?? 0) === (int) $role['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($role['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="role-hint">This role controls which dashboard and pages this staff login can open.</div>
                </div>

                <div class="form-group">
                    <label style="margin-bottom:10px;">Portal Login</label>
                    <label style="display:flex;align-items:center;gap:10px;font-weight:600;">
                        <input type="checkbox" id="can_login" name="can_login" value="1" <?= !empty($edit['can_login']) ? 'checked' : '' ?> style="width:auto;">
                        Enable username/password login for this staff account
                    </label>
                </div>

                <div class="form-group login-only">
                    <label>Login Username</label>
                    <input type="text" name="login_username" id="login_username"
                           value="<?= htmlspecialchars($edit['login_username'] ?? '') ?>"
                           placeholder="Enter unique login username">
                </div>

                <div class="form-group login-only">
                    <label><?= $edit ? 'New Password' : 'Password' ?></label>
                    <input type="password" name="login_password" id="login_password"
                           placeholder="<?= $edit ? 'Leave blank to keep current password' : 'Enter login password' ?>">
                </div>
            </div>
        </div>

        <!-- ========== SECTION 7: STATUS & AVAILABILITY ========== -->
        <div class="form-section">
            <h3>📊 7) Account Status & Live Availability</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="Active" <?= ($edit['status'] ?? 'Active') == 'Active' ? 'selected' : '' ?>>Active</option>
                        <option value="Inactive" <?= ($edit['status'] ?? '') == 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        <option value="On Leave" <?= ($edit['status'] ?? '') == 'On Leave' ? 'selected' : '' ?>>On Leave</option>
                        <option value="Suspended" <?= ($edit['status'] ?? '') == 'Suspended' ? 'selected' : '' ?>>Suspended</option>
                        <option value="Blocked" <?= ($edit['status'] ?? '') == 'Blocked' ? 'selected' : '' ?>>Blocked</option>
                        <option value="Resigned" <?= ($edit['status'] ?? '') == 'Resigned' ? 'selected' : '' ?>>Resigned</option>
                    </select>
                </div>

                <div class="form-group delivery-only">
                    <label>Current Availability</label>
                    <select name="current_availability">
                        <option value="Available" <?= ($edit['current_availability'] ?? '') == 'Available' ? 'selected' : '' ?>>Available</option>
                        <option value="Busy" <?= ($edit['current_availability'] ?? '') == 'Busy' ? 'selected' : '' ?>>Busy</option>
                        <option value="Offline" <?= ($edit['current_availability'] ?? 'Offline') == 'Offline' ? 'selected' : '' ?>>Offline</option>
                        <option value="On Break" <?= ($edit['current_availability'] ?? '') == 'On Break' ? 'selected' : '' ?>>On Break</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- ========== SECTION 8: PAYMENT DETAILS ========== -->
        <div class="form-section">
            <h3>💰 8) Salary / Payment Details</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Payment Type</label>
                    <select name="payment_type">
                        <option value="Per Delivery" <?= ($edit['payment_type'] ?? 'Per Delivery') == 'Per Delivery' ? 'selected' : '' ?>>Per Delivery</option>
                        <option value="Monthly Salary" <?= ($edit['payment_type'] ?? '') == 'Monthly Salary' ? 'selected' : '' ?>>Monthly Salary</option>
                        <option value="Hybrid" <?= ($edit['payment_type'] ?? '') == 'Hybrid' ? 'selected' : '' ?>>Hybrid (Salary + Per Delivery)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Monthly Salary Amount (₹)</label>
                    <input type="number" name="salary_amount" step="0.01" min="0"
                           value="<?= htmlspecialchars($edit['salary_amount'] ?? '0') ?>"
                           placeholder="0.00">
                </div>

                <div class="form-group delivery-only">
                    <label>Per Delivery Rate (₹)</label>
                    <input type="number" name="per_delivery_rate" step="0.01" min="0"
                           value="<?= htmlspecialchars($edit['per_delivery_rate'] ?? '0') ?>"
                           placeholder="0.00">
                </div>

                <div class="form-group">
                    <label>Bank Account Number</label>
                    <input type="text" name="bank_account_number"
                           value="<?= htmlspecialchars($edit['bank_account_number'] ?? '') ?>"
                           placeholder="XXXXXXXXXXXX">
                </div>

                <div class="form-group">
                    <label>IFSC Code</label>
                    <input type="text" name="ifsc_code" maxlength="11"
                           value="<?= htmlspecialchars($edit['ifsc_code'] ?? '') ?>"
                           placeholder="SBIN0001234" style="text-transform: uppercase;">
                </div>

                <div class="form-group">
                    <label>UPI ID</label>
                    <input type="text" name="upi_id"
                           value="<?= htmlspecialchars($edit['upi_id'] ?? '') ?>"
                           placeholder="user@paytm">
                </div>
            </div>
        </div>

        <!-- ========== SECTION 9: ADMIN NOTES ========== -->
        <div class="form-section">
            <h3>📝 9) System Fields & Admin Notes</h3>
            <div class="form-grid">
                <div class="form-group">
                    <label>Internal Notes</label>
                    <textarea name="notes" placeholder="Internal admin notes (not visible to staff)"><?= htmlspecialchars($edit['notes'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Admin Comments</label>
                    <textarea name="admin_comments" placeholder="Admin remarks, warnings, achievements, etc."><?= htmlspecialchars($edit['admin_comments'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- ========== FORM ACTIONS ========== -->
        <div class="form-actions">
            <button class="btn btn-success" name="<?= $edit ? 'edit_staff' : 'add_staff' ?>">
                <?= $edit ? '💾 Update Staff' : '➕ Add Staff' ?>
            </button>

            <a class="btn btn-secondary" href="<?= htmlspecialchars($staffPageUrl) ?>">✖ Cancel</a>
        </div>

    </form>

    <?php endif; ?>

    <?php if (!isset($_GET['add']) && !isset($_GET['edit'])): ?>
    <!-- ================= STAFF TABLE ================= -->

    <table>
        <thead>
        <tr>
            <th>Staff ID</th>
            <th>Name</th>
            <th>Job Role</th>
            <th>Access Role</th>
            <th>Login</th>
            <th>Phone</th>
            <th>Service Zone</th>
            <th>Type</th>
            <th>Status</th>
            <th>Availability</th>
            <th>Performance</th>
            <th>Actions</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach($staff as $s): ?>
            <tr>
                <td><strong><?= htmlspecialchars($s['staff_id'] ?? '-') ?></strong></td>
                <td>
                    <?= htmlspecialchars($s['full_name']) ?>
                    <?php if ($s['delivery_type']): ?>
                        <br><small style="color:#666;"><?= htmlspecialchars($s['shift_timing'] ?? '') ?></small>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($s['staff_role'] ?? 'Delivery Boy') ?></td>
                <td><?= htmlspecialchars($s['access_role_name'] ?? '-') ?></td>
                <td>
                    <?= !empty($s['can_login']) ? 'Enabled' : 'Disabled' ?>
                    <?php if (!empty($s['login_username'])): ?>
                        <br><small style="color:#666;"><?= htmlspecialchars($s['login_username']) ?></small>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($s['phone_primary']) ?></td>
                <td><?= htmlspecialchars($s['service_zone'] ?? '-') ?></td>
                <td><?= htmlspecialchars($s['delivery_type'] ?? '-') ?></td>
                <td>
                    <span class="status-badge <?= 
                        $s['status'] == 'Active' ? 'status-active' : 
                        ($s['status'] == 'On Leave' ? 'status-onleave' : 
                        ($s['status'] == 'Suspended' ? 'status-suspended' :
                        ($s['status'] == 'Blocked' ? 'status-blocked' : 'status-inactive')))
                    ?>">
                        <?= htmlspecialchars($s['status']) ?>
                    </span>
                </td>
                <td>
                    <span class="status-badge <?= 
                        $s['current_availability'] == 'Available' ? 'status-active' : 
                        ($s['current_availability'] == 'Busy' ? 'status-busy' : 'status-inactive')
                    ?>">
                        <?= htmlspecialchars($s['current_availability']) ?>
                    </span>
                    <?php if ($s['current_assigned_orders_count'] > 0): ?>
                        <br><small><?= $s['current_assigned_orders_count'] ?> orders</small>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="font-size: 12px;">
                        <strong><?= $s['total_deliveries_completed'] ?? 0 ?></strong> deliveries
                        <br>⭐ <?= number_format($s['customer_rating'] ?? 0, 2) ?> rating
                        <br>🎯 <?= number_format($s['ontime_delivery_percentage'] ?? 0, 1) ?>% on-time
                    </div>
                </td>
                <td style="white-space: nowrap;">
                    <a class="btn btn-info" href="?view=<?= $s['id'] ?>" title="View Full Details">👁️</a>
                    <a class="btn" href="?edit=<?= $s['id'] ?>" title="Edit">✏️</a>
                    <a class="btn btn-danger"
                       href="?delete=<?= $s['id'] ?>"
                       onclick="return confirm('Delete this delivery staff?\n\nStaff ID: <?= htmlspecialchars($s['staff_id']) ?>\nName: <?= htmlspecialchars($s['full_name']) ?>\n\nThis action cannot be undone!')"
                       title="Delete">🗑️</a>
                </td>
            </tr>
        <?php endforeach; ?>
        
        <?php if (empty($staff)): ?>
            <tr>
                <td colspan="12" style="text-align: center; padding: 30px; color: #999;">
                    <div style="font-size: 48px;">📦</div>
                    <div style="margin-top: 15px; font-size: 16px;">No delivery staff added yet</div>
                    <div style="margin-top: 10px;">
                        <a href="?add=1" class="btn btn-success">➕ Add First Delivery Staff</a>
                    </div>
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>

    <div style="margin-top: 30px; padding: 20px; background: #f9f9f9; border-radius: 8px; border-left: 4px solid #530862;">
        <h4 style="margin-top: 0; color: #530862;">📊 Summary Statistics</h4>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px;">
            <?php
            $totalStaff = count($staff);
            $activeStaff = count(array_filter($staff, fn($s) => $s['status'] == 'Active'));
            $availableStaff = count(array_filter($staff, fn($s) => $s['current_availability'] == 'Available'));
            $busyStaff = count(array_filter($staff, fn($s) => $s['current_availability'] == 'Busy'));
            $totalDeliveries = array_sum(array_column($staff, 'total_deliveries_completed'));
            ?>
            
            <div style="background: white; padding: 15px; border-radius: 6px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="font-size: 28px; font-weight: bold; color: #530862;"><?= $totalStaff ?></div>
                <div style="color: #666; margin-top: 5px;">Total Staff</div>
            </div>
            
            <div style="background: white; padding: 15px; border-radius: 6px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="font-size: 28px; font-weight: bold; color: #28a745;"><?= $activeStaff ?></div>
                <div style="color: #666; margin-top: 5px;">Active Staff</div>
            </div>
            
            <div style="background: white; padding: 15px; border-radius: 6px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="font-size: 28px; font-weight: bold; color: #17a2b8;"><?= $availableStaff ?></div>
                <div style="color: #666; margin-top: 5px;">Available Now</div>
            </div>
            
            <div style="background: white; padding: 15px; border-radius: 6px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="font-size: 28px; font-weight: bold; color: #ffc107;"><?= $busyStaff ?></div>
                <div style="color: #666; margin-top: 5px;">Busy</div>
            </div>
            
            <div style="background: white; padding: 15px; border-radius: 6px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="font-size: 28px; font-weight: bold; color: #670a6e;"><?= $totalDeliveries ?></div>
                <div style="color: #666; margin-top: 5px;">Total Deliveries</div>
            </div>
        </div>
    </div>

    <?php endif; ?>

</div>

<?php endif; // End of main if-else for view mode ?>

<?php if (isset($_GET['add']) || isset($_GET['edit'])): ?>
<script>
(function () {
    const roleSelect = document.getElementById('staff_role');
    const canLoginCheckbox = document.getElementById('can_login');
    const loginBlocks = document.querySelectorAll('.login-only');
    const loginUsername = document.getElementById('login_username');
    const loginPassword = document.getElementById('login_password');

    if (!roleSelect) return;
    const deliveryBlocks = document.querySelectorAll('.delivery-only');
    const customRoleWrap = document.getElementById('customRoleWrap');
    const customRoleInput = document.getElementById('custom_staff_role');

    function toggleDeliveryFields() {
        const isDelivery = roleSelect.value === 'Delivery Boy';

        if (customRoleWrap) {
            customRoleWrap.style.display = isDelivery ? 'none' : '';
        }
        if (customRoleInput) {
            customRoleInput.required = !isDelivery;
        }

        deliveryBlocks.forEach((block) => {
            block.style.display = isDelivery ? '' : 'none';

            block.querySelectorAll('input, select, textarea').forEach((field) => {
                if (isDelivery) {
                    if (field.dataset.wasRequired === '1') {
                        field.required = true;
                    }
                } else {
                    if (field.required) {
                        field.dataset.wasRequired = '1';
                    }
                    field.required = false;
                }
            });
        });
    }

    function toggleLoginFields() {
        if (!canLoginCheckbox) return;

        loginBlocks.forEach((block) => {
            block.style.display = canLoginCheckbox.checked ? '' : 'none';
        });

        if (loginUsername) {
            loginUsername.required = canLoginCheckbox.checked;
        }
        if (loginPassword) {
            loginPassword.required = canLoginCheckbox.checked && !<?= $edit ? 'true' : 'false' ?>;
        }
    }

    roleSelect.addEventListener('change', toggleDeliveryFields);
    if (canLoginCheckbox) {
        canLoginCheckbox.addEventListener('change', toggleLoginFields);
    }
    toggleDeliveryFields();
    toggleLoginFields();
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
