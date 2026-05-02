<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/staff_auth.php';

staff_auth_bootstrap($pdo);
staff_require_permission('users_manage', BASE_PATH . 'staff_management/admin_user_management.php');

$canManageRoles = staff_has_permission('roles_manage');
$isOwner = staff_is_owner();
$msg = '';
$error = '';

if (isset($_POST['change_owner_credentials'])) {
    if (!$isOwner) {
        staff_render_forbidden('Only the owner can update owner credentials.');
    }

    $ownerId = (int) ($_SESSION['location_admin_id'] ?? $_SESSION['staff_auth_account_id'] ?? 0);
    $newUsername = trim((string) ($_POST['owner_username'] ?? ''));
    $newPassword = (string) ($_POST['owner_password'] ?? '');

    if ($ownerId <= 0 || $newUsername === '') {
        $error = 'Owner username is required.';
    } elseif (staff_identity_exists($pdo, $newUsername, 'admin_panel', $ownerId)) {
        $error = 'That username is already used by another login.';
    } else {
        try {
            if ($newPassword !== '') {
                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("UPDATE admin_panel_users SET username = ?, password_hash = ? WHERE id = ? AND is_owner = 1");
                $stmt->execute([$newUsername, $hash, $ownerId]);
            } else {
                $stmt = $pdo->prepare("UPDATE admin_panel_users SET username = ? WHERE id = ? AND is_owner = 1");
                $stmt->execute([$newUsername, $ownerId]);
            }

            $_SESSION['location_admin_username'] = $newUsername;
            $_SESSION['location_admin_name'] = $newUsername;
            $_SESSION['staff_auth_identity'] = $newUsername;
            $_SESSION['staff_auth_name'] = $_SESSION['staff_auth_name'] ?? 'System Owner';
            $msg = 'Owner credentials updated successfully.';
        } catch (Throwable $e) {
            $error = 'Unable to update owner credentials. Please try a different username.';
        }
    }
}

if (isset($_POST['create_user'])) {
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $roleId = (int) ($_POST['role_id'] ?? 0);

    if ($username === '' || $password === '' || $roleId <= 0) {
        $error = 'Display name, username, password and role are required.';
    } elseif (staff_identity_exists($pdo, $username)) {
        $error = 'That username is already used by another login.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("
                INSERT INTO admin_panel_users (username, password_hash, display_name, is_owner, role_id, is_active)
                VALUES (?, ?, ?, 0, ?, 1)
            ");
            $stmt->execute([$username, $hash, $displayName !== '' ? $displayName : null, $roleId]);
            $msg = 'Admin login user created successfully.';
        } catch (Throwable $e) {
            $error = 'Unable to create login user. Please check the username and role.';
        }
    }
}

if (isset($_POST['toggle_status'])) {
    $userId = (int) ($_POST['user_id'] ?? 0);
    $newStatus = (int) ($_POST['new_status'] ?? 1);

    if ($userId > 0) {
        $stmt = $pdo->prepare("UPDATE admin_panel_users SET is_active = ? WHERE id = ? AND is_owner = 0");
        $stmt->execute([$newStatus, $userId]);
        $msg = 'Login user status updated.';
    }
}

if (isset($_POST['create_role'])) {
    if (!$canManageRoles) {
        staff_render_forbidden('You do not have permission to create roles.');
    }

    $roleName = trim((string) ($_POST['role_name'] ?? ''));
    $description = trim((string) ($_POST['role_description'] ?? ''));

    if ($roleName === '') {
        $error = 'Role name is required.';
    } else {
        try {
            staff_create_role($pdo, $roleName, $description);
            $msg = 'New role created successfully.';
        } catch (Throwable $e) {
            $error = 'Unable to create role. Role name may already exist.';
        }
    }
}

if (isset($_POST['save_role_permissions'])) {
    if (!$canManageRoles) {
        staff_render_forbidden('You do not have permission to update role permissions.');
    }

    $roleId = (int) ($_POST['permission_role_id'] ?? 0);
    $permissionKeys = array_map('strval', (array) ($_POST['permissions'] ?? []));

    if ($roleId <= 0) {
        $error = 'Please select a valid role.';
    } else {
        staff_set_role_permissions($pdo, $roleId, $permissionKeys);
        if ((int) ($_SESSION['staff_auth_role_id'] ?? 0) === $roleId) {
            $_SESSION['staff_auth_permissions'] = staff_fetch_role_permissions($pdo, $roleId);
            $_SESSION['staff_can_manage_users'] = staff_has_any_permission(['users_manage', 'roles_manage']);
        }
        $msg = 'Role permissions updated.';
    }
}

$owner = $pdo->query("
    SELECT apu.*, r.name AS role_name
    FROM admin_panel_users apu
    LEFT JOIN roles r ON r.id = apu.role_id
    WHERE apu.is_owner = 1
    ORDER BY apu.id ASC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$adminUsers = $pdo->query("
    SELECT apu.id, apu.username, apu.display_name, apu.is_active, apu.is_owner, apu.created_at, apu.role_id, r.name AS role_name
    FROM admin_panel_users apu
    LEFT JOIN roles r ON r.id = apu.role_id
    ORDER BY apu.is_owner DESC, apu.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$staffPortalUsers = $pdo->query("
    SELECT ds.id, ds.staff_id, ds.full_name, ds.login_username, ds.email, ds.can_login, ds.status, ds.role_id, r.name AS role_name
    FROM delivery_staff ds
    LEFT JOIN roles r ON r.id = ds.role_id
    ORDER BY ds.can_login DESC, ds.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$roles = staff_fetch_roles($pdo, true);
$assignableRoles = staff_fetch_roles($pdo, false);
$permissionCatalog = staff_fetch_permissions($pdo);
$permissionGroups = [];
foreach ($permissionCatalog as $permission) {
    $permissionGroups[$permission['module']][] = $permission;
}

$rolePermissionMap = [];
foreach ($roles as $role) {
    $rolePermissionMap[(int) $role['id']] = staff_fetch_role_permissions($pdo, (int) $role['id']);
}

$page_title = 'Login User Management';
require_once __DIR__ . '/../location/header.php';
?>
<style>
.wrap { max-width: 1220px; margin: 24px auto; }
.panel { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 10px 24px rgba(0,0,0,.08); margin-bottom: 18px; }
.title { margin: 0 0 16px; color: #0f172a; }
.muted { color: #64748b; margin-top: -6px; margin-bottom: 16px; }
.grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 12px; }
.grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 16px; }
.role-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
.role-card { border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px; background: #f8fafc; }
.role-card h3 { margin: 0 0 8px; color: #1e293b; }
.role-card p { margin: 0 0 14px; color: #64748b; font-size: 14px; }
.permission-group { border-top: 1px solid #e2e8f0; padding-top: 12px; margin-top: 12px; }
.permission-group h4 { margin: 0 0 10px; color: #475569; text-transform: capitalize; font-size: 15px; }
.permission-item { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 8px; color: #0f172a; }
.permission-item input { margin-top: 3px; }
label { display:block; margin-bottom:6px; font-weight:700; color:#1e293b; }
input, select, textarea { width:100%; box-sizing:border-box; border:1px solid #cbd5e1; border-radius:10px; padding:10px; font-family:"Times New Roman", Times, serif; }
textarea { min-height: 90px; resize: vertical; }
.btn { border:none; border-radius:10px; padding:10px 14px; text-decoration:none; cursor:pointer; font-weight:700; font-family:"Times New Roman", Times, serif; display:inline-block; }
.btn-primary { background:#0f766e; color:#fff; }
.btn-secondary { background:#475569; color:#fff; }
.btn-danger { background:#b91c1c; color:#fff; }
.alert-ok { background:#dcfce7; color:#166534; border:1px solid #bbf7d0; padding:12px; border-radius:10px; margin-bottom:14px; }
.alert-bad { background:#fee2e2; color:#991b1b; border:1px solid #fecaca; padding:12px; border-radius:10px; margin-bottom:14px; }
table { width:100%; border-collapse:collapse; }
th, td { border-bottom:1px solid #e2e8f0; padding:12px 10px; text-align:left; vertical-align: top; }
th { color:#334155; background: #f8fafc; }
.pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700; }
.pill-ok { background:#dcfce7; color:#166534; }
.pill-off { background:#fee2e2; color:#991b1b; }
.hint { font-size: 13px; color: #64748b; margin-top: 8px; }
.stack-actions { display:flex; flex-wrap:wrap; gap:10px; }
@media (max-width: 980px) {
    .grid, .grid-2 { grid-template-columns: 1fr; }
}
</style>

<div class="wrap">
    <?php if ($msg !== ''): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-bad"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if ($isOwner && $owner): ?>
        <div class="panel">
            <h2 class="title">Owner Credentials</h2>
            <p class="muted">Owner login keeps the full dashboard access. This account always uses the Owner role.</p>
            <form method="post" class="grid">
                <div>
                    <label>Owner Username</label>
                    <input type="text" name="owner_username" required value="<?= htmlspecialchars((string) ($owner['username'] ?? 'owner')) ?>">
                </div>
                <div>
                    <label>New Owner Password</label>
                    <input type="password" name="owner_password" placeholder="Leave blank to keep current password">
                </div>
                <div style="display:flex; align-items:end;">
                    <button class="btn btn-primary" type="submit" name="change_owner_credentials">Update Owner Login</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="panel">
        <h2 class="title">Create Admin Login User</h2>
        <p class="muted">Use this for office/admin accounts. Staff operational logins can also be created directly from Add Staff.</p>
        <form method="post" class="grid">
            <div>
                <label>Display Name</label>
                <input type="text" name="display_name" placeholder="Staff name" required>
            </div>
            <div>
                <label>Username</label>
                <input type="text" name="username" placeholder="login username" required>
            </div>
            <div>
                <label>Password</label>
                <input type="password" name="password" required>
            </div>
            <div>
                <label>Role</label>
                <select name="role_id" required>
                    <option value="">Select role</option>
                    <?php foreach ($assignableRoles as $role): ?>
                        <option value="<?= (int) $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <button class="btn btn-primary" type="submit" name="create_user">Create Login User</button>
            </div>
        </form>
    </div>

    <?php if ($canManageRoles): ?>
        <div class="panel">
            <h2 class="title">Create Custom Role</h2>
            <form method="post" class="grid-2">
                <div>
                    <label>Role Name</label>
                    <input type="text" name="role_name" placeholder="HR / Accounts / Warehouse" required>
                </div>
                <div>
                    <label>Role Description</label>
                    <input type="text" name="role_description" placeholder="Short summary of this role">
                </div>
                <div style="grid-column: 1 / -1;">
                    <button class="btn btn-primary" type="submit" name="create_role">Create Role</button>
                </div>
            </form>
        </div>

        <div class="panel">
            <h2 class="title">Role Permission Mapping</h2>
            <p class="muted">Owner role stays full-access automatically. Other roles can be tuned per module here.</p>
            <div class="role-grid">
                <?php foreach ($roles as $role): ?>
                    <div class="role-card">
                        <h3><?= htmlspecialchars($role['name']) ?></h3>
                        <p><?= htmlspecialchars((string) ($role['description'] ?: 'No description')) ?></p>
                        <?php if ($role['name'] === 'Owner'): ?>
                            <div class="alert-ok" style="margin:0;">Owner role always keeps every permission.</div>
                        <?php else: ?>
                            <form method="post">
                                <input type="hidden" name="permission_role_id" value="<?= (int) $role['id'] ?>">
                                <?php foreach ($permissionGroups as $module => $modulePermissions): ?>
                                    <div class="permission-group">
                                        <h4><?= htmlspecialchars(str_replace('_', ' ', $module)) ?></h4>
                                        <?php foreach ($modulePermissions as $permission): ?>
                                            <label class="permission-item">
                                                <input type="checkbox" name="permissions[]" value="<?= htmlspecialchars($permission['permission_key']) ?>"
                                                    <?= in_array($permission['permission_key'], $rolePermissionMap[(int) $role['id']] ?? [], true) ? 'checked' : '' ?>>
                                                <span><?= htmlspecialchars($permission['label']) ?><br><small><?= htmlspecialchars($permission['permission_key']) ?></small></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                                <button class="btn btn-primary" type="submit" name="save_role_permissions">Save Permissions</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="panel">
        <h2 class="title">Admin Login Users</h2>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($adminUsers as $user): ?>
                    <tr>
                        <td><?= htmlspecialchars((string) ($user['display_name'] ?: ($user['is_owner'] ? 'System Owner' : '-'))) ?></td>
                        <td><?= htmlspecialchars((string) $user['username']) ?></td>
                        <td><?= htmlspecialchars((string) ($user['role_name'] ?: 'Unassigned')) ?></td>
                        <td>
                            <span class="pill <?= (int) $user['is_active'] === 1 ? 'pill-ok' : 'pill-off' ?>">
                                <?= (int) $user['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars((string) $user['created_at']) ?></td>
                        <td>
                            <?php if ((int) $user['is_owner'] === 1): ?>
                                <span class="hint">Protected owner account</span>
                            <?php else: ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <input type="hidden" name="new_status" value="<?= (int) $user['is_active'] === 1 ? 0 : 1 ?>">
                                    <button class="btn <?= (int) $user['is_active'] === 1 ? 'btn-danger' : 'btn-secondary' ?>" type="submit" name="toggle_status">
                                        <?= (int) $user['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2 class="title">Staff Logins From Add Staff</h2>
        <p class="muted">These accounts are created inside Add Staff. Edit role, login username or password from the staff profile page.</p>
        <table>
            <thead>
                <tr>
                    <th>Staff</th>
                    <th>Login Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Login Access</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staffPortalUsers)): ?>
                    <tr><td colspan="7">No staff records found yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($staffPortalUsers as $staffUser): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) $staffUser['full_name']) ?><br><small><?= htmlspecialchars((string) ($staffUser['staff_id'] ?: '-')) ?></small></td>
                            <td><?= htmlspecialchars((string) ($staffUser['login_username'] ?: '-')) ?></td>
                            <td><?= htmlspecialchars((string) ($staffUser['email'] ?: '-')) ?></td>
                            <td><?= htmlspecialchars((string) ($staffUser['role_name'] ?: 'Unassigned')) ?></td>
                            <td>
                                <span class="pill <?= (int) $staffUser['can_login'] === 1 ? 'pill-ok' : 'pill-off' ?>">
                                    <?= (int) $staffUser['can_login'] === 1 ? 'Enabled' : 'Disabled' ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars((string) $staffUser['status']) ?></td>
                            <td>
                                <a class="btn btn-secondary" href="<?php echo BASE_PATH; ?>staff_management/delivery_staff.php?edit=<?= (int) $staffUser['id'] ?>">Open Staff Profile</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
