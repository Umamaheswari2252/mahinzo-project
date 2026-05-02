<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/staff_auth.php';

staff_auth_bootstrap($pdo);
staff_require_login(BASE_PATH . 'staff_management/index.php');

$page_title = 'Staff Management Dashboard';
$currentUser = staff_current_user();
$cards = [];

if (staff_has_permission('staff_manage')) {
    $cards[] = [
        'href' => BASE_PATH . 'staff_management/delivery_staff.php',
        'title' => 'Add Staff',
        'description' => 'Create staff records, assign roles and store login access securely.',
    ];
}

if (staff_has_permission('attendance_view')) {
    $cards[] = [
        'href' => BASE_PATH . 'staff_management/staff_attendance.php',
        'title' => 'Staff Attendance',
        'description' => staff_has_permission('attendance_manage')
            ? 'View, mark and update daily attendance.'
            : 'View attendance records based on your assigned access.',
    ];
}

if (staff_has_permission('users_manage')) {
    $cards[] = [
        'href' => BASE_PATH . 'staff_management/admin_user_management.php',
        'title' => 'Login User Management',
        'description' => 'Manage owner/admin users, roles and permission mapping.',
    ];
}

require_once __DIR__ . '/../location/header.php';
?>

<style>
.staff-page-wrap {
    width: 95%;
    max-width: 1200px;
    margin: 30px auto;
}

.staff-title {
    background: linear-gradient(135deg, #7c3aed, #5b21b6);
    color: #fff;
    font-size: 26px;
    font-weight: 700;
    text-align: center;
    padding: 14px 25px;
    border-radius: 12px;
    width: fit-content;
    margin: 0 auto 30px auto;
}

.staff-meta {
    background: #ffffff;
    border-radius: 16px;
    padding: 18px 22px;
    margin-bottom: 20px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    display: flex;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.staff-meta strong {
    color: #0f172a;
}

.staff-panel {
    background: #f3f4f6;
    border-radius: 16px;
    padding: 30px;
}

.staff-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 20px;
}

.staff-card {
    background: linear-gradient(135deg, #7c3aed, #4c1d95);
    color: #fff;
    border-radius: 16px;
    padding: 30px;
    text-align: center;
    text-decoration: none;
    transition: 0.3s;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
}

.staff-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 25px rgba(0, 0, 0, 0.25);
}

.staff-card h3 {
    margin: 10px 0;
    font-size: 20px;
}

.staff-card p {
    font-size: 14px;
    opacity: 0.9;
}

.empty-state {
    background: #fff7ed;
    border: 1px solid #fed7aa;
    color: #9a3412;
    border-radius: 14px;
    padding: 18px 20px;
    font-size: 15px;
}

@media (max-width: 700px) {
    .staff-meta {
        flex-direction: column;
    }
}
</style>

<div class="staff-page-wrap">
    <div class="staff-title">Staff Management Dashboard</div>

    <div class="staff-meta">
        <div><strong>User:</strong> <?= htmlspecialchars($currentUser['name'] ?: 'Unknown User') ?></div>
        <div><strong>Role:</strong> <?= htmlspecialchars($currentUser['role_name'] ?: 'Unassigned') ?></div>
    </div>

    <?php if (isset($_GET['error'])): ?>
        <div class="empty-state" style="margin-bottom: 20px;"><?= htmlspecialchars((string) $_GET['error']) ?></div>
    <?php endif; ?>

    <div class="staff-panel">
        <?php if (empty($cards)): ?>
            <div class="empty-state">
                No staff management pages are assigned to this login yet. Owner can map permissions from Login User Management.
            </div>
        <?php else: ?>
            <div class="staff-grid">
                <?php foreach ($cards as $card): ?>
                    <a href="<?= htmlspecialchars($card['href']) ?>" class="staff-card">
                        <h3><?= htmlspecialchars($card['title']) ?></h3>
                        <p><?= htmlspecialchars($card['description']) ?></p>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../location/footer.php'; ?>
