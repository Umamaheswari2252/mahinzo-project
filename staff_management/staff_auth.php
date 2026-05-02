<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
if (session_status() === PHP_SESSION_NONE) {
    if (PHP_SAPI === 'cli') {
        $cliSessionPath = sys_get_temp_dir();
        if (is_dir($cliSessionPath) && is_writable($cliSessionPath)) {
            session_save_path($cliSessionPath);
        }
    }
    session_start();
}

require_once __DIR__ . '/../db.php';

// Session timeout: 30 minutes (1800 seconds)
define('STAFF_SESSION_TIMEOUT', 1800);

/**
 * Check and enforce session timeout
 * Auto-logout if inactive for 30 minutes
 */
function staff_check_session_timeout(): void
{
    // Check session directly to avoid circular dependency with staff_is_logged_in()
    $isLoggedIn = !empty($_SESSION['staff_auth_logged_in']) || !empty($_SESSION['location_admin_logged_in']);
    
    if (!$isLoggedIn) {
        return;
    }

    $currentTime = time();
    $lastActivity = $_SESSION['staff_last_activity'] ?? $currentTime;

    // If inactive for more than 30 minutes, logout
    if (($currentTime - $lastActivity) > STAFF_SESSION_TIMEOUT) {
        staff_logout();
        return;
    }

    // Update last activity time
    $_SESSION['staff_last_activity'] = $currentTime;
}

function staff_default_roles(): array
{
    return [
        ['name' => 'Owner', 'description' => 'Full access across staff and linked modules.'],
        ['name' => 'Admin', 'description' => 'Management access for staff operations and attendance.'],
        ['name' => 'Delivery', 'description' => 'Delivery staff access and delivery module permissions.'],
        ['name' => 'Support', 'description' => 'Support team access for assigned modules.'],
    ];
}

function staff_default_permissions(): array
{
    return [
        ['module' => 'staff_management', 'action' => 'dashboard_access', 'permission_key' => 'staff_dashboard_access', 'label' => 'Open staff dashboard'],
        ['module' => 'staff_management', 'action' => 'manage_staff', 'permission_key' => 'staff_manage', 'label' => 'Create, edit and remove staff'],
        ['module' => 'staff_management', 'action' => 'attendance_view', 'permission_key' => 'attendance_view', 'label' => 'View attendance'],
        ['module' => 'staff_management', 'action' => 'attendance_manage', 'permission_key' => 'attendance_manage', 'label' => 'Mark and edit attendance'],
        ['module' => 'staff_management', 'action' => 'manage_users', 'permission_key' => 'users_manage', 'label' => 'Create login users'],
        ['module' => 'staff_management', 'action' => 'manage_roles', 'permission_key' => 'roles_manage', 'label' => 'Manage roles and permissions'],
        ['module' => 'orders', 'action' => 'view', 'permission_key' => 'orders_view', 'label' => 'View order module'],
        ['module' => 'delivery', 'action' => 'full', 'permission_key' => 'delivery_full', 'label' => 'Full delivery module access'],
        ['module' => 'payments', 'action' => 'access', 'permission_key' => 'payments_access', 'label' => 'Payment module access'],
        ['module' => 'reports', 'action' => 'access', 'permission_key' => 'reports_access', 'label' => 'Report module access'],
    ];
}

function staff_default_role_permissions(): array
{
    return [
        'Owner' => [
            'staff_dashboard_access',
            'staff_manage',
            'attendance_view',
            'attendance_manage',
            'users_manage',
            'roles_manage',
            'orders_view',
            'delivery_full',
            'payments_access',
            'reports_access',
        ],
        'Admin' => [
            'staff_dashboard_access',
            'staff_manage',
            'attendance_view',
            'attendance_manage',
            'users_manage',
            'orders_view',
            'reports_access',
        ],
        'Delivery' => [
            'delivery_full',
        ],
        'Support' => [
            'staff_dashboard_access',
            'attendance_view',
            'orders_view',
            'reports_access',
        ],
    ];
}

function staff_table_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($column));
    return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
}

function staff_table_has_index(PDO $pdo, string $table, string $indexName): bool
{
    $stmt = $pdo->query("SHOW INDEX FROM `$table` WHERE Key_name = " . $pdo->quote($indexName));
    return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
}

function staff_auth_bootstrap(PDO $pdo): void
{
    static $booted = false;
    if ($booted) {
        return;
    }
    $booted = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS roles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL UNIQUE,
            description VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            module VARCHAR(80) NOT NULL,
            action VARCHAR(80) NOT NULL,
            permission_key VARCHAR(100) NOT NULL UNIQUE,
            label VARCHAR(150) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS role_permissions (
            role_id INT NOT NULL,
            permission_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (role_id, permission_id),
            CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_panel_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(80) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            display_name VARCHAR(120) DEFAULT NULL,
            is_owner TINYINT(1) NOT NULL DEFAULT 0,
            role_id INT DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $schemaUpdates = [
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'admin_panel_users', 'is_owner')) {
                $pdo->exec("ALTER TABLE admin_panel_users ADD COLUMN is_owner TINYINT(1) NOT NULL DEFAULT 0 AFTER display_name");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'admin_panel_users', 'role_id')) {
                $pdo->exec("ALTER TABLE admin_panel_users ADD COLUMN role_id INT DEFAULT NULL AFTER is_owner");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'delivery_staff', 'staff_role')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN staff_role VARCHAR(50) NOT NULL DEFAULT 'Delivery Boy' AFTER full_name");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'delivery_staff', 'role_id')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN role_id INT DEFAULT NULL AFTER staff_role");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'delivery_staff', 'login_username')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN login_username VARCHAR(120) DEFAULT NULL AFTER email");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'delivery_staff', 'password_hash')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL AFTER login_username");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_column($pdo, 'delivery_staff', 'can_login')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD COLUMN can_login TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash");
            }
        },
        function () use ($pdo): void {
            if (!staff_table_has_index($pdo, 'delivery_staff', 'uniq_delivery_staff_login_username')) {
                $pdo->exec("ALTER TABLE delivery_staff ADD UNIQUE KEY uniq_delivery_staff_login_username (login_username)");
            }
        },
    ];

    foreach ($schemaUpdates as $updateSchema) {
        try {
            $updateSchema();
        } catch (Throwable $e) {
            // Keep bootstrap resilient for existing installs.
        }
    }

    $insertRole = $pdo->prepare("INSERT IGNORE INTO roles (name, description) VALUES (?, ?)");
    $updateRole = $pdo->prepare("UPDATE roles SET description = ? WHERE name = ?");
    foreach (staff_default_roles() as $role) {
        $insertRole->execute([$role['name'], $role['description']]);
        $updateRole->execute([$role['description'], $role['name']]);
    }

    $insertPermission = $pdo->prepare("INSERT IGNORE INTO permissions (module, action, permission_key, label) VALUES (?, ?, ?, ?)");
    $updatePermission = $pdo->prepare("UPDATE permissions SET module = ?, action = ?, label = ? WHERE permission_key = ?");
    foreach (staff_default_permissions() as $permission) {
        $insertPermission->execute([
            $permission['module'],
            $permission['action'],
            $permission['permission_key'],
            $permission['label'],
        ]);
        $updatePermission->execute([
            $permission['module'],
            $permission['action'],
            $permission['label'],
            $permission['permission_key'],
        ]);
    }

    $roles = staff_fetch_roles($pdo, true);
    $roleIdByName = [];
    foreach ($roles as $role) {
        $roleIdByName[$role['name']] = (int) $role['id'];
    }

    $permissionIdByKey = [];
    foreach (staff_fetch_permissions($pdo) as $permission) {
        $permissionIdByKey[$permission['permission_key']] = (int) $permission['id'];
    }

    $deleteRolePermissions = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = ?");
    $insertRolePermission = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");

    if (!empty($roleIdByName['Owner'])) {
        $deleteRolePermissions->execute([$roleIdByName['Owner']]);
        foreach (staff_default_role_permissions()['Owner'] as $permissionKey) {
            if (!empty($permissionIdByKey[$permissionKey])) {
                $insertRolePermission->execute([$roleIdByName['Owner'], $permissionIdByKey[$permissionKey]]);
            }
        }
    }

    $rolePermissionCount = $pdo->prepare("SELECT COUNT(*) FROM role_permissions WHERE role_id = ?");
    foreach (staff_default_role_permissions() as $roleName => $permissionKeys) {
        if ($roleName === 'Owner' || empty($roleIdByName[$roleName])) {
            continue;
        }
        $roleId = $roleIdByName[$roleName];
        $rolePermissionCount->execute([$roleId]);
        if ((int) $rolePermissionCount->fetchColumn() > 0) {
            continue;
        }
        foreach ($permissionKeys as $permissionKey) {
            if (!empty($permissionIdByKey[$permissionKey])) {
                $insertRolePermission->execute([$roleId, $permissionIdByKey[$permissionKey]]);
            }
        }
    }

    $ownerRoleId = $roleIdByName['Owner'] ?? null;
    $adminRoleId = $roleIdByName['Admin'] ?? null;
    $deliveryRoleId = $roleIdByName['Delivery'] ?? null;
    $supportRoleId = $roleIdByName['Support'] ?? null;

    $ownerSeedHash = '$2y$10$jdftABmRi/ikC1qlHmI5budbdskdyURix9JgdU7vqxsFJQq95kSIy';
    if (staff_table_has_column($pdo, 'admin_panel_users', 'role_id')) {
        $ownerInsert = $pdo->prepare("
            INSERT IGNORE INTO admin_panel_users (username, password_hash, display_name, is_owner, role_id, is_active)
            VALUES ('owner', ?, 'System Owner', 1, ?, 1)
        ");
        $ownerInsert->execute([$ownerSeedHash, $ownerRoleId]);

        if ($ownerRoleId) {
            $ownerUpdate = $pdo->prepare("UPDATE admin_panel_users SET role_id = ?, is_owner = 1 WHERE username = 'owner'");
            $ownerUpdate->execute([$ownerRoleId]);
        }
        if ($adminRoleId) {
            $adminBackfill = $pdo->prepare("UPDATE admin_panel_users SET role_id = ? WHERE is_owner = 0 AND (role_id IS NULL OR role_id = 0)");
            $adminBackfill->execute([$adminRoleId]);
        }
    } else {
        $ownerInsert = $pdo->prepare("
            INSERT IGNORE INTO admin_panel_users (username, password_hash, display_name, is_owner, is_active)
            VALUES ('owner', ?, 'System Owner', 1, 1)
        ");
        $ownerInsert->execute([$ownerSeedHash]);
    }
    if ($deliveryRoleId && $supportRoleId) {
        $deliveryBackfill = $pdo->prepare("
            UPDATE delivery_staff
            SET role_id = CASE
                WHEN LOWER(COALESCE(staff_role, '')) = 'delivery boy' THEN ?
                ELSE ?
            END
            WHERE role_id IS NULL OR role_id = 0
        ");
        $deliveryBackfill->execute([$deliveryRoleId, $supportRoleId]);
    }
}

function staff_fetch_roles(PDO $pdo, bool $includeOwner = true): array
{
    staff_auth_bootstrap($pdo);
    if ($includeOwner) {
        return $pdo->query("SELECT id, name, description FROM roles ORDER BY FIELD(name, 'Owner', 'Admin', 'Delivery', 'Support'), name")->fetchAll(PDO::FETCH_ASSOC);
    }

    $stmt = $pdo->prepare("SELECT id, name, description FROM roles WHERE name <> 'Owner' ORDER BY FIELD(name, 'Admin', 'Delivery', 'Support'), name");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function staff_fetch_permissions(PDO $pdo): array
{
    staff_auth_bootstrap($pdo);
    return $pdo->query("SELECT id, module, action, permission_key, label FROM permissions ORDER BY module, id")->fetchAll(PDO::FETCH_ASSOC);
}

function staff_fetch_role_permissions(PDO $pdo, int $roleId): array
{
    staff_auth_bootstrap($pdo);
    $stmt = $pdo->prepare("
        SELECT p.permission_key
        FROM role_permissions rp
        INNER JOIN permissions p ON p.id = rp.permission_id
        WHERE rp.role_id = ?
        ORDER BY p.module, p.id
    ");
    $stmt->execute([$roleId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function staff_set_role_permissions(PDO $pdo, int $roleId, array $permissionKeys): void
{
    staff_auth_bootstrap($pdo);
    $stmt = $pdo->prepare("SELECT name FROM roles WHERE id = ? LIMIT 1");
    $stmt->execute([$roleId]);
    $roleName = (string) ($stmt->fetchColumn() ?: '');
    if ($roleName === 'Owner') {
        return;
    }

    $deleteStmt = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = ?");
    $deleteStmt->execute([$roleId]);

    if (empty($permissionKeys)) {
        return;
    }

    $permissionLookup = $pdo->prepare("SELECT id FROM permissions WHERE permission_key = ? LIMIT 1");
    $insertStmt = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
    foreach (array_unique($permissionKeys) as $permissionKey) {
        $permissionLookup->execute([$permissionKey]);
        $permissionId = (int) ($permissionLookup->fetchColumn() ?: 0);
        if ($permissionId > 0) {
            $insertStmt->execute([$roleId, $permissionId]);
        }
    }
}

function staff_create_role(PDO $pdo, string $name, string $description = ''): void
{
    staff_auth_bootstrap($pdo);
    $stmt = $pdo->prepare("INSERT INTO roles (name, description) VALUES (?, ?)");
    $stmt->execute([$name, $description !== '' ? $description : null]);
}

function staff_get_role_name(PDO $pdo, ?int $roleId): string
{
    staff_auth_bootstrap($pdo);
    if (!$roleId) {
        return '';
    }

    $stmt = $pdo->prepare("SELECT name FROM roles WHERE id = ? LIMIT 1");
    $stmt->execute([$roleId]);
    return (string) ($stmt->fetchColumn() ?: '');
}

function staff_get_role_id_by_name(PDO $pdo, string $roleName): int
{
    staff_auth_bootstrap($pdo);
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE name = ? LIMIT 1");
    $stmt->execute([$roleName]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

function staff_identity_exists(PDO $pdo, string $identity, ?string $excludeType = null, ?int $excludeId = null): bool
{
    staff_auth_bootstrap($pdo);
    $identity = trim($identity);
    if ($identity === '') {
        return false;
    }

    $adminSql = "SELECT id FROM admin_panel_users WHERE username = ?";
    $adminParams = [$identity];
    if ($excludeType === 'admin_panel') {
        $adminSql .= " AND id <> ?";
        $adminParams[] = $excludeId ?? 0;
    }
    $adminSql .= " LIMIT 1";
    $stmt = $pdo->prepare($adminSql);
    $stmt->execute($adminParams);
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        return true;
    }

    $staffSql = "SELECT id FROM delivery_staff WHERE login_username = ?";
    $staffParams = [$identity];
    if ($excludeType === 'delivery_staff') {
        $staffSql .= " AND id <> ?";
        $staffParams[] = $excludeId ?? 0;
    }
    $staffSql .= " LIMIT 1";
    $stmt = $pdo->prepare($staffSql);
    $stmt->execute($staffParams);
    return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
}

function staff_clear_auth_session(): void
{
    $keys = [
        'staff_auth_logged_in',
        'staff_auth_user_type',
        'staff_auth_account_id',
        'staff_auth_staff_id',
        'staff_auth_identity',
        'staff_auth_name',
        'staff_auth_role_id',
        'staff_auth_role_name',
        'staff_auth_permissions',
        'staff_auth_is_owner',
        'staff_can_manage_users',
        'staff_last_activity',
        'location_admin_logged_in',
        'location_admin_id',
        'location_admin_username',
        'location_admin_role',
        'location_admin_name',
        'location_admin_is_owner',
    ];

    foreach ($keys as $key) {
        unset($_SESSION[$key]);
    }
}

/**
 * Logout user and clear session
 */
function staff_logout(): void
{
    staff_clear_auth_session();
}

function staff_sign_in(array $account, string $accountType, array $permissions): void
{
    staff_clear_auth_session();

    $roleName = (string) ($account['role_name'] ?? '');
    $roleId = (int) ($account['role_id'] ?? 0);
    $isOwner = !empty($account['is_owner']) || $roleName === 'Owner';
    $displayName = $accountType === 'admin_panel'
        ? (string) ($account['display_name'] ?: $account['username'])
        : (string) ($account['full_name'] ?: $account['login_username']);

    $_SESSION['staff_auth_logged_in'] = true;
    $_SESSION['staff_auth_user_type'] = $accountType;
    $_SESSION['staff_auth_account_id'] = (int) ($account['id'] ?? 0);
    $_SESSION['staff_auth_staff_id'] = $accountType === 'delivery_staff' ? (int) ($account['id'] ?? 0) : null;
    $_SESSION['staff_auth_identity'] = $accountType === 'admin_panel'
        ? (string) ($account['username'] ?? '')
        : (string) ($account['login_username'] ?: $account['email'] ?: $account['phone_primary']);
    $_SESSION['staff_auth_name'] = $displayName;
    $_SESSION['staff_auth_role_id'] = $roleId;
    $_SESSION['staff_auth_role_name'] = $roleName;
    $_SESSION['staff_auth_permissions'] = array_values(array_unique($permissions));
    $_SESSION['staff_auth_is_owner'] = $isOwner;
    $_SESSION['staff_can_manage_users'] = in_array('users_manage', $permissions, true) || in_array('roles_manage', $permissions, true) || $isOwner;
    $_SESSION['staff_last_activity'] = time(); // Set initial login time

    if ($accountType === 'admin_panel') {
        $_SESSION['location_admin_logged_in'] = true;
        $_SESSION['location_admin_id'] = (int) ($account['id'] ?? 0);
        $_SESSION['location_admin_username'] = (string) ($account['username'] ?? '');
        $_SESSION['location_admin_role'] = $roleName !== '' ? $roleName : ($isOwner ? 'Owner' : 'Admin');
        $_SESSION['location_admin_name'] = $displayName;
        $_SESSION['location_admin_is_owner'] = $isOwner;
    }
}

function staff_is_logged_in(): bool
{
    $loggedIn = !empty($_SESSION['staff_auth_logged_in']) || !empty($_SESSION['location_admin_logged_in']);
    
    if ($loggedIn) {
        staff_check_session_timeout();
        // Re-check after timeout enforcement
        $loggedIn = !empty($_SESSION['staff_auth_logged_in']) || !empty($_SESSION['location_admin_logged_in']);
    }
    
    return $loggedIn;
}

function staff_is_owner(): bool
{
    return !empty($_SESSION['staff_auth_is_owner']) || !empty($_SESSION['location_admin_is_owner']);
}

function staff_has_permission(string $permission): bool
{
    if (staff_is_owner()) {
        return true;
    }

    $sessionPermissions = $_SESSION['staff_auth_permissions'] ?? [];
    if (is_array($sessionPermissions) && in_array($permission, $sessionPermissions, true)) {
        return true;
    }

    if (!empty($_SESSION['location_admin_logged_in']) && empty($sessionPermissions)) {
        return true;
    }

    return false;
}

function staff_has_any_permission(array $permissions): bool
{
    foreach ($permissions as $permission) {
        if (staff_has_permission($permission)) {
            return true;
        }
    }
    return false;
}

function staff_current_user(): array
{
    return [
        'logged_in' => staff_is_logged_in(),
        'user_type' => (string) ($_SESSION['staff_auth_user_type'] ?? ''),
        'account_id' => (int) ($_SESSION['staff_auth_account_id'] ?? 0),
        'staff_id' => (int) ($_SESSION['staff_auth_staff_id'] ?? 0),
        'name' => (string) ($_SESSION['staff_auth_name'] ?? ($_SESSION['location_admin_name'] ?? '')),
        'role_id' => (int) ($_SESSION['staff_auth_role_id'] ?? 0),
        'role_name' => (string) ($_SESSION['staff_auth_role_name'] ?? ($_SESSION['location_admin_role'] ?? '')),
        'permissions' => (array) ($_SESSION['staff_auth_permissions'] ?? []),
        'is_owner' => staff_is_owner(),
    ];
}

/**
 * Check if current user is a delivery boy
 */
function staff_is_delivery_boy(): bool
{
    return ($_SESSION['staff_auth_user_type'] ?? '') === 'delivery_staff';
}

/**
 * Check if current user is a manager/admin
 */
function staff_is_manager(): bool
{
    return ($_SESSION['staff_auth_user_type'] ?? '') === 'admin_panel';
}

function staff_can_access_path(string $path): bool
{
    $normalized = (string) parse_url($path, PHP_URL_PATH);
    if ($normalized === '') {
        return false;
    }

    // Delivery boys can ONLY access delivery_staff_dashboard.php
    if (staff_is_delivery_boy()) {
        $allowedPaths = [
            BASE_PATH . 'delivery_management/delivery_staff_dashboard.php',
            BASE_PATH . 'staff_management/admin_login.php',
        ];
        return in_array($normalized, $allowedPaths, true);
    }

    // Permission map for managers/admins
    $map = [
        BASE_PATH . 'staff_management/index.php' => ['staff_dashboard_access', 'staff_manage', 'attendance_view', 'users_manage', 'roles_manage'],
        BASE_PATH . 'staff_management/delivery_staff.php' => ['staff_manage'],
        BASE_PATH . 'staff_management/staff_attendance.php' => ['attendance_view'],
        BASE_PATH . 'staff_management/admin_user_management.php' => ['users_manage'],
        BASE_PATH . 'report%20management/report_management_dashboard.php' => ['reports_access'],
        BASE_PATH . 'payment_management/dashboard.php' => ['payments_access'],
        BASE_PATH . 'order_management/dashboard.php' => ['orders_view'],
        BASE_PATH . 'delivery_management/index.php' => ['delivery_full'],
        BASE_PATH . 'delivery_management/delivery_staff_dashboard.php' => ['delivery_full'],
    ];

    if ($normalized === BASE_PATH . 'location/dashboard.php') {
        return !empty($_SESSION['location_admin_logged_in']);
    }

    if (!isset($map[$normalized])) {
        return !empty($_SESSION['location_admin_logged_in']);
    }

    return staff_has_any_permission($map[$normalized]);
}

function staff_default_redirect(): string
{
    // Delivery boys go to their dashboard ONLY
    if (staff_is_delivery_boy()) {
        return BASE_PATH . 'delivery_management/delivery_staff_dashboard.php';
    }

    if (!empty($_SESSION['location_admin_logged_in'])) {
        return BASE_PATH . 'location/dashboard.php';
    }
    if (staff_has_permission('staff_dashboard_access') || staff_has_any_permission(['staff_manage', 'attendance_view', 'users_manage', 'roles_manage'])) {
        return BASE_PATH . 'staff_management/index.php';
    }
    if (staff_has_permission('delivery_full')) {
        return BASE_PATH . 'delivery_management/index.php';
    }
    if (staff_has_permission('orders_view')) {
        return BASE_PATH . 'order_management/dashboard.php';
    }
    if (staff_has_permission('payments_access')) {
        return BASE_PATH . 'payment_management/dashboard.php';
    }
    if (staff_has_permission('reports_access')) {
        return BASE_PATH . 'report%20management/report_management_dashboard.php';
    }
    return BASE_PATH . 'staff_management/index.php?error=' . urlencode('No modules are assigned to this login yet.');
}

function staff_resolve_redirect(string $requestedRedirect): string
{
    $requestedRedirect = trim($requestedRedirect);
    if ($requestedRedirect !== '' && str_starts_with($requestedRedirect, BASE_PATH . '') && staff_can_access_path($requestedRedirect)) {
        return $requestedRedirect;
    }
    return staff_default_redirect();
}

function staff_attempt_login(PDO $pdo, string $identity, string $password, string $requestedRedirect): array
{
    staff_auth_bootstrap($pdo);

    $identity = trim($identity);
    if ($identity === '' || $password === '') {
        return ['success' => false, 'error' => 'Please enter username/email and password.'];
    }

    $stmt = $pdo->prepare("
        SELECT apu.*, r.name AS role_name
        FROM admin_panel_users apu
        LEFT JOIN roles r ON r.id = apu.role_id
        WHERE apu.username = ? AND apu.is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$identity]);
    $adminUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($adminUser && password_verify($password, (string) $adminUser['password_hash'])) {
        $permissions = staff_fetch_role_permissions($pdo, (int) ($adminUser['role_id'] ?? 0));
        staff_sign_in($adminUser, 'admin_panel', $permissions);
        return ['success' => true, 'redirect' => staff_resolve_redirect($requestedRedirect)];
    }

    $stmt = $pdo->prepare("
        SELECT ds.*, r.name AS role_name
        FROM delivery_staff ds
        LEFT JOIN roles r ON r.id = ds.role_id
        WHERE ds.can_login = 1
          AND ds.password_hash IS NOT NULL
          AND ds.status NOT IN ('Blocked', 'Resigned')
          AND (ds.login_username = ? OR ds.email = ? OR ds.phone_primary = ?)
        LIMIT 1
    ");
    $stmt->execute([$identity, $identity, $identity]);
    $staffUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($staffUser && password_verify($password, (string) $staffUser['password_hash'])) {
        $permissions = staff_fetch_role_permissions($pdo, (int) ($staffUser['role_id'] ?? 0));
        staff_sign_in($staffUser, 'delivery_staff', $permissions);
        return ['success' => true, 'redirect' => staff_resolve_redirect($requestedRedirect)];
    }

    return ['success' => false, 'error' => 'Invalid username/email or password.'];
}

function staff_require_login(string $redirectPath = ''): void
{
    if (staff_is_logged_in()) {
        return;
    }

    if ($redirectPath === '') {
        $redirectPath = $_SERVER['REQUEST_URI'] ?? BASE_PATH;
    }

    header('Location: ' . BASE_PATH . 'staff_management/admin_login.php?redirect=' . urlencode($redirectPath));
    exit;
}

function staff_render_forbidden(string $message = 'Access denied'): void
{
    http_response_code(403);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Access Denied</title>';
    echo '<style>body{font-family:"Times New Roman",Times,serif;background:#f8fafc;margin:0;display:grid;place-items:center;min-height:100vh;padding:20px}.card{max-width:520px;background:#fff;padding:28px;border-radius:18px;box-shadow:0 20px 40px rgba(15,23,42,.12)}h1{margin:0 0 12px;color:#7f1d1d}p{margin:0 0 18px;color:#334155;line-height:1.5}.btn{display:inline-block;padding:10px 16px;border-radius:10px;background:#0f766e;color:#fff;text-decoration:none;font-weight:700}</style>';
    echo '</head><body><div class="card"><h1>Access Denied</h1><p>' . htmlspecialchars($message) . '</p><a class="btn" href="<?php echo BASE_PATH; ?>staff_management/index.php">Back to Staff Dashboard</a></div></body></html>';
    exit;
}

function staff_require_permission(string $permission, string $redirectPath, ?string $message = null): void
{
    staff_require_login($redirectPath);
    if (!staff_has_permission($permission)) {
        staff_render_forbidden($message ?: 'You do not have permission to open this page.');
    }
}
