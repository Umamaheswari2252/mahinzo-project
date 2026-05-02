<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db.php';

if (empty($_SESSION['location_admin_logged_in'])) {
    $redirect = BASE_PATH . 'location/dashboard.php';
    header('Location: ' . BASE_PATH . 'staff_management/admin_login.php?redirect=' . urlencode($redirect));
    exit;
}

function dashboardSafeValue(PDO $pdo, string $sql, array $params = [], $default = 0)
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value !== false && $value !== null ? $value : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function dashboardSafeRows(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function dashboardSafeRow(PDO $pdo, string $sql, array $params = []): array
{
    $rows = dashboardSafeRows($pdo, $sql, $params);
    return $rows[0] ?? [];
}

function dashboardTableExists(PDO $pdo, string $table): bool
{
    static $cache = [];

    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }

    $sql = "SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = ?";

    $cache[$table] = (int) dashboardSafeValue($pdo, $sql, [$table], 0) > 0;
    return $cache[$table];
}

function dashboardQuoteIdentifier(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function dashboardInventoryVariantTables(PDO $pdo): array
{
    static $tables = null;

    if ($tables !== null) {
        return $tables;
    }

    $tables = [];
    $sql = "SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name LIKE ? ESCAPE '\\'
              AND column_name IN ('quantity', 'is_deleted')
            GROUP BY table_name
            HAVING SUM(column_name = 'quantity') > 0
               AND SUM(column_name = 'is_deleted') > 0
            ORDER BY table_name";

    foreach (dashboardSafeRows($pdo, $sql, ['%\\_variants']) as $row) {
        $tables[] = (string) $row['table_name'];
    }

    return $tables;
}

function dashboardOutOfStockCount(PDO $pdo): int
{
    $total = 0;

    foreach (dashboardInventoryVariantTables($pdo) as $table) {
        $sql = 'SELECT COUNT(*) FROM ' . dashboardQuoteIdentifier($table) . '
                WHERE COALESCE(quantity, 0) <= 0
                  AND (is_deleted = 0 OR is_deleted IS NULL)';
        $total += (int) dashboardSafeValue($pdo, $sql, [], 0);
    }

    return $total;
}

function dashboardFindTopProduct(PDO $pdo, ?string $startDate = null, ?string $endDate = null): array
{
    $params = [];
    $dateClause = '';

    if ($startDate !== null && $endDate !== null) {
        $dateClause = ' AND o.created_at >= ? AND o.created_at < ?';
        $params = [$startDate, $endDate];
    }

    $sql = "SELECT
                COALESCE(NULLIF(oi.product_name, ''), 'Unknown Product') AS product_name,
                SUM(COALESCE(NULLIF(oi.qty, 0), 1)) AS units_sold,
                SUM(COALESCE(NULLIF(oi.total_amount, 0), COALESCE(oi.price, 0) * COALESCE(NULLIF(oi.qty, 0), 1))) AS revenue
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.deleted_at IS NULL
              AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) <> 'cancelled'
              AND COALESCE(oi.is_cancelled, 0) = 0" . $dateClause . "
            GROUP BY COALESCE(NULLIF(oi.product_name, ''), 'Unknown Product')
            ORDER BY units_sold DESC, revenue DESC, product_name ASC
            LIMIT 1";

    return dashboardSafeRow($pdo, $sql, $params);
}

function dashboardFindTopCategory(PDO $pdo, ?string $startDate = null, ?string $endDate = null): array
{
    if (!dashboardTableExists($pdo, 'product_master')) {
        return [];
    }

    $params = [];
    $dateClause = '';

    if ($startDate !== null && $endDate !== null) {
        $dateClause = ' AND o.created_at >= ? AND o.created_at < ?';
        $params = [$startDate, $endDate];
    }

    $sql = "SELECT
                COALESCE(NULLIF(pm.category, ''), NULLIF(pm.sub_category, '')) AS category_name,
                SUM(COALESCE(NULLIF(oi.qty, 0), 1)) AS units_sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN product_master pm
                   ON LOWER(TRIM(pm.display_name)) = LOWER(TRIM(oi.product_name))
            WHERE o.deleted_at IS NULL
              AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) <> 'cancelled'
              AND COALESCE(oi.is_cancelled, 0) = 0
              AND COALESCE(NULLIF(pm.category, ''), NULLIF(pm.sub_category, '')) IS NOT NULL" . $dateClause . "
            GROUP BY COALESCE(NULLIF(pm.category, ''), NULLIF(pm.sub_category, ''))
            ORDER BY units_sold DESC, category_name ASC
            LIMIT 1";

    return dashboardSafeRow($pdo, $sql, $params);
}

function dashboardFormatCurrency(float $amount): string
{
    $decimals = abs($amount - round($amount)) < 0.01 ? 0 : 2;
    return 'Rs ' . number_format($amount, $decimals);
}

function dashboardFormatPercent(float $value): string
{
    $formatted = number_format($value, 1);
    $formatted = rtrim(rtrim($formatted, '0'), '.');
    return $formatted . '%';
}

function dashboardFormatDateTime(?string $value): string
{
    if (!$value) {
        return 'Not available';
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M, h:i A', $timestamp) : 'Not available';
}

function dashboardHumanLabel(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return 'Unknown';
    }

    return ucwords(str_replace(['_', '-'], ' ', $value));
}

function dashboardStatusTone(string $status): string
{
    $normalized = strtolower(str_replace([' ', '-'], '_', trim($status)));

    if (in_array($normalized, ['delivered', 'completed', 'paid', 'active', 'confirmed'], true)) {
        return 'success';
    }

    if (in_array($normalized, ['out_for_delivery', 'assigned', 'packed', 'processing'], true)) {
        return 'info';
    }

    if (in_array($normalized, ['pending', 'requested', 'inspect', 'inspecting'], true)) {
        return 'warning';
    }

    if (in_array($normalized, ['cancelled', 'failed', 'returned', 'rejected'], true)) {
        return 'danger';
    }

    return 'muted';
}

function dashboardOrderStageLabel(array $order): string
{
    $deliveryStatus = trim((string) ($order['delivery_status'] ?? ''));

    if ($deliveryStatus !== '' && strtolower($deliveryStatus) !== 'pending') {
        return $deliveryStatus;
    }

    return (string) ($order['order_status'] ?? 'Pending');
}

function dashboardAgeLabel(?string $createdAt): string
{
    if (!$createdAt) {
        return '-';
    }

    $ageSeconds = time() - strtotime($createdAt);
    if ($ageSeconds < 0) {
        return '0h';
    }

    $hours = (int) floor($ageSeconds / 3600);
    if ($hours < 24) {
        return $hours . 'h';
    }

    return (int) floor($hours / 24) . 'd';
}

$default_location_id = '';
$stmt = $pdo->query("SELECT location_id FROM locations WHERE location_name != 'Mahinzo' ORDER BY location_id ASC LIMIT 1");
if ($stmt) {
    $default_location_id = (string) ($stmt->fetchColumn() ?: '');
}

$modules = [
    [
        'code' => 'DB',
        'title' => 'Dashboard Overview',
        'desc' => '',
        'href' => BASE_PATH . 'location/dashboard.php',
        'active' => true,
    ],
    [
        'code' => 'SM',
        'title' => 'Staff Management',
        'desc' => '',
        'href' => BASE_PATH . 'staff_management/index.php',
        'active' => false,
    ],
    [
        'code' => 'LM',
        'title' => 'Location Management',
        'desc' => '',
        'href' => BASE_PATH . 'location/location_management_dashboard.php',
        'active' => false,
    ],
    [
        'code' => 'SP',
        'title' => 'Shops and Products',
        'desc' => '',
        'href' => BASE_PATH . 'shop_category_management/shop_management_dashboard.php' . ($default_location_id !== '' ? '?location_id=' . urlencode($default_location_id) : ''),
        'active' => false,
    ],
    [
        'code' => 'PM',
        'title' => 'Payment Management',
        'desc' => '',
        'href' => BASE_PATH . 'payment_management/dashboard.php',
        'active' => false,
    ],
    [
        'code' => 'OM',
        'title' => 'Order Management',
        'desc' => '',
        'href' => BASE_PATH . 'order_management/dashboard.php',
        'active' => false,
    ],
    [
        'code' => 'DM',
        'title' => 'Delivery Management',
        'desc' => '',
        'href' => BASE_PATH . 'delivery_management/index.php',
        'active' => false,
    ],
    [
        'code' => 'RM',
        'title' => 'Report Management',
        'desc' => '',
        'href' => BASE_PATH . 'report%20management/report_management_dashboard.php',
        'active' => false,
    ],
];

$today = new DateTimeImmutable('today');
$todayStart = $today->format('Y-m-d 00:00:00');
$tomorrowStart = $today->modify('+1 day')->format('Y-m-d 00:00:00');
$weekStart = $today->modify('monday this week')->format('Y-m-d 00:00:00');
$monthStart = $today->modify('first day of this month')->format('Y-m-d 00:00:00');
$sevenDayStart = $today->modify('-6 days')->format('Y-m-d 00:00:00');

$todayRevenue = (float) dashboardSafeValue(
    $pdo,
    "SELECT COALESCE(SUM(COALESCE(total_amount, 0)), 0)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?",
    [$todayStart, $tomorrowStart],
    0
);

$todayOrders = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND created_at >= ?
       AND created_at < ?",
    [$todayStart, $tomorrowStart],
    0
);

$pendingOrders = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
       AND COALESCE(delivery_status, 'Pending') <> 'Delivered'",
    [],
    0
);

$totalStaffCount = (int) dashboardSafeValue($pdo, "SELECT COUNT(*) FROM delivery_staff", [], 0);
$activeStaffCount = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM delivery_staff
     WHERE LOWER(COALESCE(status, '')) IN ('active', 'on delivery')",
    [],
    0
);
$onDeliveryStaffCount = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM delivery_staff
     WHERE LOWER(COALESCE(status, '')) = 'on delivery'",
    [],
    0
);

$weekRevenue = (float) dashboardSafeValue(
    $pdo,
    "SELECT COALESCE(SUM(COALESCE(total_amount, 0)), 0)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?",
    [$weekStart, $tomorrowStart],
    0
);

$monthRevenue = (float) dashboardSafeValue(
    $pdo,
    "SELECT COALESCE(SUM(COALESCE(total_amount, 0)), 0)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?",
    [$monthStart, $tomorrowStart],
    0
);

$monthOrderCount = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?",
    [$monthStart, $tomorrowStart],
    0
);

$averageOrderValue = $monthOrderCount > 0 ? ($monthRevenue / $monthOrderCount) : 0.0;

$registeredCustomers = dashboardTableExists($pdo, 'users')
    ? (int) dashboardSafeValue($pdo, "SELECT COUNT(*) FROM users WHERE status = 'active'", [], 0)
    : 0;

$orderingCustomers = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM (
         SELECT COALESCE(NULLIF(customer_phone, ''), CONCAT('user:', COALESCE(CAST(user_id AS CHAR), CAST(id AS CHAR)))) AS customer_key
         FROM orders
         WHERE deleted_at IS NULL
           AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
         GROUP BY COALESCE(NULLIF(customer_phone, ''), CONCAT('user:', COALESCE(CAST(user_id AS CHAR), CAST(id AS CHAR))))
     ) customer_base",
    [],
    0
);

$totalCustomers = max($registeredCustomers, $orderingCustomers);

$todayNewCustomers = dashboardTableExists($pdo, 'users')
    ? (int) dashboardSafeValue(
        $pdo,
        "SELECT COUNT(*) FROM users WHERE created_at >= ? AND created_at < ?",
        [$todayStart, $tomorrowStart],
        0
    )
    : 0;

$repeatSummary = dashboardSafeRow(
    $pdo,
    "SELECT
         COUNT(*) AS total_customers,
         SUM(CASE WHEN order_count > 1 THEN 1 ELSE 0 END) AS repeat_customers
     FROM (
         SELECT
             COALESCE(NULLIF(customer_phone, ''), CONCAT('user:', COALESCE(CAST(user_id AS CHAR), CAST(id AS CHAR)))) AS customer_key,
             COUNT(*) AS order_count
         FROM orders
         WHERE deleted_at IS NULL
           AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
         GROUP BY COALESCE(NULLIF(customer_phone, ''), CONCAT('user:', COALESCE(CAST(user_id AS CHAR), CAST(id AS CHAR))))
     ) repeat_base"
);

$repeatCustomers = (int) ($repeatSummary['repeat_customers'] ?? 0);
$repeatCustomerBase = (int) ($repeatSummary['total_customers'] ?? 0);
$repeatCustomerRate = $repeatCustomerBase > 0 ? ($repeatCustomers / $repeatCustomerBase) * 100 : 0.0;

$topProduct = dashboardFindTopProduct($pdo, $monthStart, $tomorrowStart);
if (empty($topProduct)) {
    $topProduct = dashboardFindTopProduct($pdo);
}

$topCategory = dashboardFindTopCategory($pdo, $monthStart, $tomorrowStart);
if (empty($topCategory)) {
    $topCategory = dashboardFindTopCategory($pdo);
}

$activeShops = (int) dashboardSafeValue($pdo, "SELECT COUNT(*) FROM shops WHERE shop_status = 'active'", [], 0);
$outOfStockItems = dashboardOutOfStockCount($pdo);

$deliveredToday = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND (
            LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) = 'delivered'
            OR COALESCE(delivery_status, 'Pending') = 'Delivered'
       )
       AND COALESCE(delivered_at, delivery_completed_at, updated_at, created_at) >= ?
       AND COALESCE(delivered_at, delivery_completed_at, updated_at, created_at) < ?",
    [$todayStart, $tomorrowStart],
    0
);

$outForDelivery = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND COALESCE(delivery_status, 'Pending') = 'Out for Delivery'",
    [],
    0
);

$returnRequests = dashboardTableExists($pdo, 'order_returns')
    ? (int) dashboardSafeValue(
        $pdo,
        "SELECT COUNT(*)
         FROM order_returns
         WHERE return_status IN ('Requested', 'Approved', 'Picked Up', 'Received', 'Inspecting')",
        [],
        0
    )
    : 0;

$cancelledOrders = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) = 'cancelled'",
    [],
    0
);

$pendingPayments = (int) dashboardSafeValue(
    $pdo,
    "SELECT COUNT(*)
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(COALESCE(payment_status, 'pending')) NOT IN ('paid', 'success')
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'",
    [],
    0
);

$paymentRows = dashboardSafeRows(
    $pdo,
    "SELECT
         UPPER(COALESCE(NULLIF(payment_method, ''), 'COD')) AS method,
         COUNT(*) AS order_count,
         COALESCE(SUM(COALESCE(total_amount, 0)), 0) AS revenue
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?
     GROUP BY UPPER(COALESCE(NULLIF(payment_method, ''), 'COD'))
     ORDER BY order_count DESC",
    [$monthStart, $tomorrowStart]
);

$paymentBreakdown = [
    'ONLINE' => ['label' => 'Online', 'orders' => 0, 'revenue' => 0.0, 'color' => '#1f4a8a'],
    'COD' => ['label' => 'COD', 'orders' => 0, 'revenue' => 0.0, 'color' => '#ff8c00'],
];

$otherPaymentOrders = 0;
$otherPaymentRevenue = 0.0;

foreach ($paymentRows as $row) {
    $method = strtoupper((string) ($row['method'] ?? 'COD'));
    $orderCount = (int) ($row['order_count'] ?? 0);
    $revenue = (float) ($row['revenue'] ?? 0);

    if (isset($paymentBreakdown[$method])) {
        $paymentBreakdown[$method]['orders'] = $orderCount;
        $paymentBreakdown[$method]['revenue'] = $revenue;
        continue;
    }

    $otherPaymentOrders += $orderCount;
    $otherPaymentRevenue += $revenue;
}

if ($otherPaymentOrders > 0) {
    $paymentBreakdown['OTHER'] = [
        'label' => 'Other',
        'orders' => $otherPaymentOrders,
        'revenue' => $otherPaymentRevenue,
        'color' => '#2ec4b6',
    ];
}

$paymentChartLabels = [];
$paymentChartValues = [];
$paymentChartColors = [];

foreach ($paymentBreakdown as $payment) {
    if ((int) $payment['orders'] <= 0) {
        continue;
    }

    $paymentChartLabels[] = $payment['label'];
    $paymentChartValues[] = $payment['orders'];
    $paymentChartColors[] = $payment['color'];
}

if (empty($paymentChartLabels)) {
    $paymentChartLabels = ['No Orders'];
    $paymentChartValues = [1];
    $paymentChartColors = ['#cbd5e1'];
}

$recentOrders = dashboardSafeRows(
    $pdo,
    "SELECT
         id,
         customer_name,
         total_amount,
         payment_method,
         payment_status,
         order_status,
         delivery_status,
         created_at
     FROM orders
     WHERE deleted_at IS NULL
     ORDER BY created_at DESC, id DESC
     LIMIT 8"
);

$watchlistOrders = dashboardSafeRows(
    $pdo,
    "SELECT
         id,
         customer_name,
         total_amount,
         order_status,
         delivery_status,
         created_at,
         TIMESTAMPDIFF(HOUR, created_at, NOW()) AS age_hours
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
       AND COALESCE(delivery_status, 'Pending') <> 'Delivered'
     ORDER BY age_hours DESC, created_at ASC
     LIMIT 8"
);

$trendRows = dashboardSafeRows(
    $pdo,
    "SELECT
         DATE(created_at) AS order_day,
         COUNT(*) AS order_count,
         COALESCE(SUM(COALESCE(total_amount, 0)), 0) AS revenue
     FROM orders
     WHERE deleted_at IS NULL
       AND LOWER(REPLACE(COALESCE(order_status, ''), ' ', '_')) <> 'cancelled'
       AND created_at >= ?
       AND created_at < ?
     GROUP BY DATE(created_at)
     ORDER BY order_day ASC",
    [$sevenDayStart, $tomorrowStart]
);

$trendMap = [];
foreach ($trendRows as $row) {
    $trendMap[(string) $row['order_day']] = [
        'orders' => (int) ($row['order_count'] ?? 0),
        'revenue' => (float) ($row['revenue'] ?? 0),
    ];
}

$salesTrendLabels = [];
$salesTrendRevenue = [];
$salesTrendOrders = [];

for ($offset = 6; $offset >= 0; $offset--) {
    $date = $today->modify('-' . $offset . ' days');
    $key = $date->format('Y-m-d');
    $salesTrendLabels[] = $date->format('d M');
    $salesTrendRevenue[] = (float) ($trendMap[$key]['revenue'] ?? 0);
    $salesTrendOrders[] = (int) ($trendMap[$key]['orders'] ?? 0);
}

$topProductName = (string) ($topProduct['product_name'] ?? '');
$topProductUnits = (int) ($topProduct['units_sold'] ?? 0);
$topProductRevenue = (float) ($topProduct['revenue'] ?? 0);
$topCategoryLabel = !empty($topCategory['category_name'])
    ? dashboardHumanLabel((string) $topCategory['category_name'])
    : 'Category tagging in progress';
$topCategoryUnits = (int) ($topCategory['units_sold'] ?? 0);

$summaryCards = [
    [
        'label' => 'Today Revenue',
        'value' => dashboardFormatCurrency($todayRevenue),
        'note' => $todayOrders . ' orders booked today.',
        'tone' => 'orange',
    ],
    [
        'label' => 'Today Orders',
        'value' => number_format($todayOrders),
        'note' => $deliveredToday . ' completed today.',
        'tone' => 'blue',
    ],
    [
        'label' => 'Pending Orders',
        'value' => number_format($pendingOrders),
        'note' => $outForDelivery . ' already out for delivery.',
        'tone' => 'gold',
    ],
    [
        'label' => 'Active Staff',
        'value' => number_format($activeStaffCount),
        'note' => $onDeliveryStaffCount . ' on-road now from ' . $totalStaffCount . ' total staff.',
        'tone' => 'green',
    ],
];

$secondaryCards = [
    [
        'label' => 'This Week Revenue',
        'value' => dashboardFormatCurrency($weekRevenue),
        'note' => 'Monday to today sales snapshot.',
        'tone' => 'blue',
        'value_class' => '',
    ],
    [
        'label' => 'This Month Revenue',
        'value' => dashboardFormatCurrency($monthRevenue),
        'note' => 'Current month revenue excluding cancellations.',
        'tone' => 'orange',
        'value_class' => '',
    ],
    [
        'label' => 'Top Selling Product',
        'value' => $topProductName !== '' ? $topProductName : 'No sales yet',
        'note' => $topProductName !== ''
            ? $topProductUnits . ' units sold | ' . dashboardFormatCurrency($topProductRevenue)
            : 'This card updates once orders are placed.',
        'tone' => 'green',
        'value_class' => 'is-text',
    ],
    [
        'label' => 'Total Customers',
        'value' => number_format($totalCustomers),
        'note' => $todayNewCustomers . ' new today | ' . dashboardFormatPercent($repeatCustomerRate) . ' repeat rate',
        'tone' => 'gold',
        'value_class' => '',
    ],
];

$miniCards = [
    [
        'label' => 'Average Order Value',
        'value' => dashboardFormatCurrency($averageOrderValue),
        'note' => $monthOrderCount . ' valid orders this month.',
    ],
    [
        'label' => 'Top Category',
        'value' => $topCategoryLabel,
        'note' => $topCategoryUnits > 0 ? $topCategoryUnits . ' mapped units sold.' : 'Category map still getting richer.',
    ],
    [
        'label' => 'Active Shops',
        'value' => number_format($activeShops),
        'note' => 'Live shops available to customers.',
    ],
    [
        'label' => 'Out of Stock Items',
        'value' => number_format($outOfStockItems),
        'note' => 'Zero-quantity variants across inventory.',
    ],
    [
        'label' => 'Delivered Today',
        'value' => number_format($deliveredToday),
        'note' => 'Orders completed successfully today.',
    ],
    [
        'label' => 'Out for Delivery',
        'value' => number_format($outForDelivery),
        'note' => 'Live delivery jobs currently in transit.',
    ],
    [
        'label' => 'Return Requests',
        'value' => number_format($returnRequests),
        'note' => 'Open return cases waiting for closure.',
    ],
    [
        'label' => 'Cancelled Orders',
        'value' => number_format($cancelledOrders),
        'note' => 'Total cancelled orders in the platform.',
    ],
];

$page_title = 'Owner Dashboard';
$ownerName = (string) ($_SESSION['location_admin_name'] ?? 'Admin');
$ownerRole = (string) ($_SESSION['location_admin_role'] ?? 'Admin');
$todayLabel = date('l, d M Y');

include __DIR__ . '/header.php';
?>

<style>
:root {
    --board-bg: #eef4fb;
    --board-card: rgba(255, 255, 255, 0.9);
    --board-soft: rgba(248, 251, 255, 0.92);
    --board-border: rgba(102, 123, 150, 0.16);
    --board-text: #132238;
    --board-muted: #617488;
    --board-orange: #f97316;
    --board-orange-soft: #fff1e5;
    --board-blue: #2563eb;
    --board-blue-soft: #eaf2ff;
    --board-green: #159a73;
    --board-green-soft: #e8fbf4;
    --board-gold: #d19716;
    --board-gold-soft: #fff7df;
    --board-coral: #e85d6d;
    --board-coral-soft: #fff0f2;
    --board-sky: #00a6c7;
    --board-shadow: 0 24px 54px rgba(15, 23, 42, 0.1);
    --board-soft-shadow: 0 16px 34px rgba(15, 23, 42, 0.08);
}

.page-container {
    max-width: 1460px;
}

.dashboard-board {
    padding: 8px 0 24px;
    position: relative;
}

.dashboard-board::before,
.dashboard-board::after {
    content: '';
    position: absolute;
    border-radius: 999px;
    pointer-events: none;
    filter: blur(0);
}

.dashboard-board::before {
    width: 240px;
    height: 240px;
    right: -40px;
    top: 12px;
    background: radial-gradient(circle, rgba(37, 99, 235, 0.16), rgba(37, 99, 235, 0));
}

.dashboard-board::after {
    width: 260px;
    height: 260px;
    left: 28%;
    bottom: -30px;
    background: radial-gradient(circle, rgba(249, 115, 22, 0.14), rgba(249, 115, 22, 0));
}

.dashboard-layout {
    display: grid;
    grid-template-columns: 290px minmax(0, 1fr);
    gap: 24px;
    align-items: start;
    position: relative;
    z-index: 1;
}

.dashboard-sidebar {
    position: sticky;
    top: 100px;
    background: linear-gradient(180deg, #ffffff, #f6f9fc);
    border: 1px solid var(--board-border);
    border-radius: 24px;
    box-shadow: var(--board-shadow);
    overflow: hidden;
}

.sidebar-head {
    padding: 22px 22px 18px;
    background: linear-gradient(135deg, var(--board-orange), #ffad33);
    color: #fff;
}

.sidebar-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    opacity: 0.92;
    margin-bottom: 10px;
}

.sidebar-head h2 {
    margin: 0 0 8px;
    font-size: 28px;
    line-height: 1.1;
}

.sidebar-head p {
    margin: 0;
    font-size: 14px;
    line-height: 1.55;
    color: rgba(255, 255, 255, 0.92);
}

.sidebar-body {
    padding: 18px;
}

.sidebar-section-title {
    margin: 0 0 12px;
    color: var(--board-muted);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    font-size: 12px;
    font-weight: 700;
}

.sidebar-links {
    display: grid;
    gap: 10px;
}

.sidebar-link {
    display: grid;
    grid-template-columns: 42px minmax(0, 1fr);
    gap: 12px;
    align-items: center;
    padding: 13px;
    border-radius: 18px;
    text-decoration: none;
    background: #fff;
    border: 1px solid rgba(15, 23, 42, 0.06);
    transition: 0.22s ease;
}

.sidebar-link:hover {
    transform: translateY(-2px);
    border-color: rgba(255, 140, 0, 0.18);
    box-shadow: 0 14px 24px rgba(15, 23, 42, 0.08);
}

.sidebar-link.active {
    background: linear-gradient(135deg, #fff5e8, #ffffff);
    border-color: rgba(255, 140, 0, 0.24);
}

.sidebar-code {
    width: 42px;
    height: 42px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg, var(--board-blue), #355ea4);
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.05em;
}

.sidebar-meta strong {
    display: block;
    color: var(--board-text);
    font-size: 15px;
    margin-bottom: 2px;
}

.sidebar-meta span {
    display: block;
    color: var(--board-muted);
    font-size: 13px;
    line-height: 1.45;
}

.sidebar-foot {
    margin-top: 16px;
    padding: 14px;
    border-radius: 18px;
    background: var(--board-soft);
    border: 1px solid rgba(31, 74, 138, 0.08);
}

.sidebar-foot strong {
    display: block;
    color: var(--board-text);
    margin-bottom: 6px;
    font-size: 14px;
}

.sidebar-foot span {
    color: var(--board-muted);
    font-size: 13px;
    line-height: 1.5;
}

.dashboard-main {
    display: grid;
    gap: 22px;
    position: relative;
}

.dashboard-topbar,
.dashboard-panel,
.kpi-card,
.mini-card {
    background: var(--board-card);
    border: 1px solid rgba(255, 255, 255, 0.72);
    box-shadow: var(--board-shadow);
}

.dashboard-topbar {
    border-radius: 24px;
    padding: 22px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(circle at top right, rgba(37, 99, 235, 0.16), rgba(37, 99, 235, 0) 34%),
        radial-gradient(circle at left bottom, rgba(249, 115, 22, 0.18), rgba(249, 115, 22, 0) 30%),
        linear-gradient(140deg, rgba(255, 255, 255, 0.98), rgba(244, 249, 255, 0.96));
    backdrop-filter: blur(12px);
}

.dashboard-topbar::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, rgba(37, 99, 235, 0.04), rgba(255, 255, 255, 0), rgba(249, 115, 22, 0.05));
    pointer-events: none;
}

.dashboard-topbar::after {
    content: '';
    position: absolute;
    width: 160px;
    height: 160px;
    right: -46px;
    top: -72px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.8), rgba(255, 255, 255, 0));
    pointer-events: none;
}

.topbar-copy,
.dashboard-panel > *,
.kpi-card > *,
.mini-card > * {
    position: relative;
    z-index: 1;
}

.topbar-copy h1 {
    margin: 0 0 6px;
    color: var(--board-text);
    font-size: 32px;
    line-height: 1.1;
}

.topbar-copy p {
    margin: 0;
    color: var(--board-muted);
    font-size: 15px;
    line-height: 1.6;
}

.topbar-tools {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    justify-content: flex-end;
    position: relative;
    z-index: 1;
}

.topbar-pill {
    display: inline-flex;
    align-items: center;
    padding: 10px 14px;
    border-radius: 999px;
    background: rgba(37, 99, 235, 0.1);
    color: var(--board-blue);
    border: 1px solid rgba(37, 99, 235, 0.16);
    font-size: 13px;
    font-weight: 700;
}

.topbar-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 16px;
    border-radius: 12px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}

.topbar-action.primary {
    background: linear-gradient(135deg, var(--board-orange), #ffb347);
    color: #fff;
    box-shadow: 0 14px 28px rgba(249, 115, 22, 0.24);
}

.topbar-action.secondary {
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.96), rgba(239, 246, 255, 0.95));
    color: var(--board-text);
    border: 1px solid rgba(37, 99, 235, 0.12);
}

.topbar-action:hover {
    transform: translateY(-2px);
    box-shadow: var(--board-soft-shadow);
}

.kpi-grid,
.mini-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
}

.kpi-grid.secondary-grid {
    margin-top: -4px;
}

.kpi-card {
    border-radius: 22px;
    padding: 20px;
    position: relative;
    overflow: hidden;
    isolation: isolate;
    transition: transform 0.22s ease, box-shadow 0.22s ease;
    backdrop-filter: blur(10px);
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(246, 249, 255, 0.96));
}

.kpi-card::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    width: 100%;
    height: 5px;
    background: rgba(15, 23, 42, 0.08);
}

.kpi-card::after {
    content: '';
    position: absolute;
    width: 150px;
    height: 150px;
    right: -54px;
    bottom: -74px;
    border-radius: 50%;
    pointer-events: none;
    background: rgba(37, 99, 235, 0.1);
}

.kpi-card:hover,
.mini-card:hover,
.dashboard-panel:hover {
    transform: translateY(-4px);
    box-shadow: 0 28px 48px rgba(15, 23, 42, 0.12);
}

.kpi-card.tone-orange {
    background:
        radial-gradient(circle at top right, rgba(249, 115, 22, 0.18), rgba(249, 115, 22, 0) 35%),
        linear-gradient(150deg, #ffffff 0%, #fff8f2 58%, #fff0e3 100%);
}

.kpi-card.tone-orange::before {
    background: linear-gradient(90deg, var(--board-orange), #ffb74d);
}

.kpi-card.tone-orange::after {
    background: rgba(249, 115, 22, 0.14);
}

.kpi-card.tone-blue {
    background:
        radial-gradient(circle at top right, rgba(37, 99, 235, 0.16), rgba(37, 99, 235, 0) 35%),
        linear-gradient(150deg, #ffffff 0%, #f5f9ff 58%, #eaf2ff 100%);
}

.kpi-card.tone-blue::before {
    background: linear-gradient(90deg, var(--board-blue), #4c7edb);
}

.kpi-card.tone-blue::after {
    background: rgba(37, 99, 235, 0.12);
}

.kpi-card.tone-green {
    background:
        radial-gradient(circle at top right, rgba(21, 154, 115, 0.18), rgba(21, 154, 115, 0) 35%),
        linear-gradient(150deg, #ffffff 0%, #f4fcf8 58%, #e8fbf4 100%);
}

.kpi-card.tone-green::before {
    background: linear-gradient(90deg, var(--board-green), #38b28d);
}

.kpi-card.tone-green::after {
    background: rgba(21, 154, 115, 0.14);
}

.kpi-card.tone-gold {
    background:
        radial-gradient(circle at top right, rgba(209, 151, 22, 0.18), rgba(209, 151, 22, 0) 35%),
        linear-gradient(150deg, #ffffff 0%, #fffbf2 58%, #fff4d4 100%);
}

.kpi-card.tone-gold::before {
    background: linear-gradient(90deg, var(--board-gold), #f2c94c);
}

.kpi-card.tone-gold::after {
    background: rgba(209, 151, 22, 0.14);
}

.kpi-label,
.mini-label {
    color: var(--board-muted);
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.12em;
    margin-bottom: 12px;
}

.kpi-value {
    color: var(--board-text);
    font-size: 35px;
    font-weight: 700;
    line-height: 1.05;
    margin-bottom: 10px;
    word-break: break-word;
}

.kpi-value.is-text {
    font-size: 24px;
    line-height: 1.25;
}

.kpi-note,
.mini-note {
    color: var(--board-muted);
    font-size: 14px;
    line-height: 1.55;
}

.mini-card {
    border-radius: 20px;
    padding: 18px;
    position: relative;
    overflow: hidden;
    transition: transform 0.22s ease, box-shadow 0.22s ease;
    background:
        radial-gradient(circle at top right, var(--mini-glow, rgba(37, 99, 235, 0.12)), rgba(255, 255, 255, 0) 34%),
        linear-gradient(150deg, #ffffff 0%, var(--mini-soft, #eef4ff) 100%);
}

.mini-card::before {
    content: '';
    position: absolute;
    left: 0;
    top: 16px;
    bottom: 16px;
    width: 4px;
    border-radius: 999px;
    background: var(--mini-accent, var(--board-blue));
}

.mini-grid .mini-card:nth-child(4n + 1) {
    --mini-accent: var(--board-blue);
    --mini-soft: #edf4ff;
    --mini-glow: rgba(37, 99, 235, 0.16);
}

.mini-grid .mini-card:nth-child(4n + 2) {
    --mini-accent: var(--board-orange);
    --mini-soft: #fff4ea;
    --mini-glow: rgba(249, 115, 22, 0.16);
}

.mini-grid .mini-card:nth-child(4n + 3) {
    --mini-accent: var(--board-green);
    --mini-soft: #eefcf7;
    --mini-glow: rgba(21, 154, 115, 0.16);
}

.mini-grid .mini-card:nth-child(4n + 4) {
    --mini-accent: var(--board-gold);
    --mini-soft: #fff8e9;
    --mini-glow: rgba(209, 151, 22, 0.16);
}

.mini-value {
    color: var(--board-text);
    font-size: 22px;
    font-weight: 700;
    line-height: 1.2;
    margin-bottom: 8px;
    word-break: break-word;
}

.chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.8fr) minmax(300px, 1fr);
    gap: 20px;
}

.table-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.dashboard-panel {
    border-radius: 24px;
    padding: 22px;
    position: relative;
    overflow: hidden;
    isolation: isolate;
    transition: transform 0.22s ease, box-shadow 0.22s ease;
    backdrop-filter: blur(10px);
}

.dashboard-panel::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    width: 100%;
    height: 5px;
    background: var(--panel-accent, linear-gradient(90deg, var(--board-blue), var(--board-sky)));
}

.dashboard-panel::after {
    content: '';
    position: absolute;
    width: 180px;
    height: 180px;
    right: -70px;
    top: -80px;
    border-radius: 50%;
    background: var(--panel-glow, rgba(37, 99, 235, 0.12));
    pointer-events: none;
    z-index: -1;
}

.chart-grid .dashboard-panel:first-child {
    --panel-accent: linear-gradient(90deg, var(--board-blue), var(--board-sky));
    --panel-glow: rgba(37, 99, 235, 0.13);
    background:
        radial-gradient(circle at top right, rgba(37, 99, 235, 0.14), rgba(37, 99, 235, 0) 34%),
        linear-gradient(155deg, rgba(255, 255, 255, 0.98), rgba(239, 246, 255, 0.96) 58%, rgba(248, 251, 255, 0.98));
}

.chart-grid .dashboard-panel:last-child {
    --panel-accent: linear-gradient(90deg, var(--board-orange), var(--board-gold));
    --panel-glow: rgba(249, 115, 22, 0.14);
    background:
        radial-gradient(circle at top right, rgba(249, 115, 22, 0.14), rgba(249, 115, 22, 0) 34%),
        linear-gradient(155deg, rgba(255, 255, 255, 0.98), rgba(255, 247, 237, 0.97) 58%, rgba(255, 252, 244, 0.98));
}

.table-grid .dashboard-panel:first-child {
    --panel-accent: linear-gradient(90deg, var(--board-green), #37c28f);
    --panel-glow: rgba(21, 154, 115, 0.13);
    background:
        radial-gradient(circle at top right, rgba(21, 154, 115, 0.13), rgba(21, 154, 115, 0) 34%),
        linear-gradient(155deg, rgba(255, 255, 255, 0.98), rgba(240, 253, 247, 0.97) 58%, rgba(249, 255, 251, 0.98));
}

.table-grid .dashboard-panel:last-child {
    --panel-accent: linear-gradient(90deg, var(--board-coral), var(--board-gold));
    --panel-glow: rgba(232, 93, 109, 0.14);
    background:
        radial-gradient(circle at top right, rgba(232, 93, 109, 0.14), rgba(232, 93, 109, 0) 35%),
        linear-gradient(155deg, rgba(255, 255, 255, 0.98), rgba(255, 242, 244, 0.97) 58%, rgba(255, 251, 242, 0.98));
}

.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 18px;
}

.panel-head h2 {
    margin: 0 0 6px;
    color: var(--board-text);
    font-size: 24px;
}

.panel-head p {
    margin: 0;
    color: var(--board-muted);
    font-size: 14px;
    line-height: 1.55;
}

.panel-tag {
    display: inline-flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.76);
    color: var(--board-text);
    border: 1px solid rgba(15, 23, 42, 0.08);
    font-size: 12px;
    font-weight: 700;
}

.chart-grid .dashboard-panel:first-child .panel-tag {
    color: var(--board-blue);
    border-color: rgba(37, 99, 235, 0.14);
    background: rgba(37, 99, 235, 0.1);
}

.chart-grid .dashboard-panel:last-child .panel-tag {
    color: var(--board-orange);
    border-color: rgba(249, 115, 22, 0.14);
    background: rgba(249, 115, 22, 0.1);
}

.table-grid .dashboard-panel:first-child .panel-tag {
    color: var(--board-green);
    border-color: rgba(21, 154, 115, 0.14);
    background: rgba(21, 154, 115, 0.1);
}

.table-grid .dashboard-panel:last-child .panel-tag {
    color: var(--board-coral);
    border-color: rgba(232, 93, 109, 0.14);
    background: rgba(232, 93, 109, 0.1);
}

.chart-canvas-wrap {
    position: relative;
    min-height: 320px;
    border-radius: 18px;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.88), rgba(244, 248, 252, 0.96));
    border: 1px solid rgba(148, 163, 184, 0.18);
    padding: 14px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.72);
}

.chart-grid .dashboard-panel:first-child .chart-canvas-wrap {
    background: linear-gradient(180deg, rgba(249, 252, 255, 0.94), rgba(237, 244, 255, 0.98));
}

.chart-grid .dashboard-panel:last-child .chart-canvas-wrap {
    background: linear-gradient(180deg, rgba(255, 252, 248, 0.94), rgba(255, 244, 232, 0.98));
}

.chart-canvas-wrap.payment-wrap {
    min-height: 260px;
}

.chart-canvas-wrap canvas {
    width: 100% !important;
    height: 100% !important;
}

.payment-stats {
    display: grid;
    gap: 12px;
    margin-top: 18px;
}

.payment-stat {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 13px 15px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.78);
    border: 1px solid rgba(148, 163, 184, 0.16);
    position: relative;
    overflow: hidden;
}

.payment-stat::before {
    content: '';
    position: absolute;
    left: 0;
    top: 12px;
    bottom: 12px;
    width: 4px;
    border-radius: 999px;
    background: var(--payment-accent, var(--board-blue));
}

.payment-stat.is-pending {
    --payment-accent: var(--board-coral);
}

.payment-stat strong {
    display: block;
    color: var(--board-text);
    font-size: 14px;
}

.payment-stat span {
    color: var(--board-muted);
    font-size: 12px;
}

.payment-value {
    color: var(--board-text);
    font-size: 14px;
    font-weight: 700;
    text-align: right;
}

.dashboard-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    overflow: hidden;
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.72);
}

.dashboard-table th,
.dashboard-table td {
    padding: 12px 10px;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    text-align: left;
    font-size: 14px;
    vertical-align: top;
}

.dashboard-table th {
    color: var(--board-muted);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    font-size: 12px;
    background: rgba(255, 255, 255, 0.74);
}

.dashboard-table td {
    color: var(--board-text);
}

.dashboard-table tbody tr {
    transition: background 0.18s ease;
}

.dashboard-table tbody tr:hover {
    background: rgba(255, 255, 255, 0.58);
}

.order-id {
    color: var(--board-blue);
    font-weight: 700;
}

.status-pill {
    display: inline-flex;
    align-items: center;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
}

.status-pill.success {
    background: #e7f8ef;
    color: #18794e;
}

.status-pill.info {
    background: #eaf2ff;
    color: #1f4a8a;
}

.status-pill.warning {
    background: #fff3e1;
    color: #c26d00;
}

.status-pill.danger {
    background: #fff0f0;
    color: #c13939;
}

.status-pill.muted {
    background: #edf2f7;
    color: #536375;
}

.meta-stack {
    display: grid;
    gap: 4px;
}

.meta-stack small {
    color: var(--board-muted);
    font-size: 12px;
}

.empty-note {
    padding: 18px;
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.74);
    border: 1px dashed rgba(148, 163, 184, 0.22);
    color: var(--board-muted);
    font-size: 14px;
    line-height: 1.6;
}

@media (max-width: 1240px) {
    .kpi-grid,
    .mini-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 1080px) {
    .dashboard-layout {
        grid-template-columns: 1fr;
    }

    .dashboard-sidebar {
        position: static;
    }

    .chart-grid,
    .table-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 760px) {
    .dashboard-topbar {
        flex-direction: column;
        align-items: flex-start;
    }

    .topbar-tools {
        justify-content: flex-start;
    }

    .kpi-grid,
    .mini-grid {
        grid-template-columns: 1fr;
    }

    .chart-canvas-wrap {
        min-height: 260px;
    }
}
</style>

<div class="dashboard-board">
    <div class="dashboard-layout">
        <aside class="dashboard-sidebar">
            <div class="sidebar-head">
                <div class="sidebar-eyebrow">Main Navigation</div>
                <h2>Dashboard Sidebar</h2>
                
            </div>

            <div class="sidebar-body">
                <div class="sidebar-section-title">Pages</div>
                <div class="sidebar-links">
                    <?php foreach ($modules as $module): ?>
                        <a href="<?= htmlspecialchars($module['href']) ?>" class="sidebar-link<?= !empty($module['active']) ? ' active' : '' ?>">
                            <div class="sidebar-code"><?= htmlspecialchars($module['code']) ?></div>
                            <div class="sidebar-meta">
                                <strong><?= htmlspecialchars($module['title']) ?></strong>
                                <span><?= htmlspecialchars($module['desc']) ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="sidebar-foot">
                    <strong>Session</strong>
                    <span><?= htmlspecialchars($ownerName) ?> is logged in as <?= htmlspecialchars($ownerRole) ?>.</span>
                </div>
            </div>
        </aside>

        <main class="dashboard-main">
            <section class="dashboard-topbar">
                <div class="topbar-copy">
                    <h1>Mahinzo Owner Dashboard</h1>
                    <p>Revenue, order flow, and operational issues in one quick decision panel.</p>
                </div>

                <div class="topbar-tools">
                    <div class="topbar-pill"><?= htmlspecialchars($todayLabel) ?></div>
                    <a href="<?php echo BASE_PATH; ?>staff_management/index.php" class="topbar-action primary">Open Staff Panel</a>
                    <a href="<?php echo BASE_PATH; ?>report%20management/report_management_dashboard.php" class="topbar-action secondary">Open Reports</a>
                </div>
            </section>

            <section class="kpi-grid">
                <?php foreach ($summaryCards as $card): ?>
                    <article class="kpi-card tone-<?= htmlspecialchars($card['tone']) ?>">
                        <div class="kpi-label"><?= htmlspecialchars($card['label']) ?></div>
                        <div class="kpi-value"><?= htmlspecialchars($card['value']) ?></div>
                        <div class="kpi-note"><?= htmlspecialchars($card['note']) ?></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="kpi-grid secondary-grid">
                <?php foreach ($secondaryCards as $card): ?>
                    <article class="kpi-card tone-<?= htmlspecialchars($card['tone']) ?>">
                        <div class="kpi-label"><?= htmlspecialchars($card['label']) ?></div>
                        <div class="kpi-value<?= !empty($card['value_class']) ? ' ' . htmlspecialchars($card['value_class']) : '' ?>">
                            <?= htmlspecialchars($card['value']) ?>
                        </div>
                        <div class="kpi-note"><?= htmlspecialchars($card['note']) ?></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="mini-grid">
                <?php foreach ($miniCards as $card): ?>
                    <article class="mini-card">
                        <div class="mini-label"><?= htmlspecialchars($card['label']) ?></div>
                        <div class="mini-value"><?= htmlspecialchars($card['value']) ?></div>
                        <div class="mini-note"><?= htmlspecialchars($card['note']) ?></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="chart-grid">
                <article class="dashboard-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Revenue Trend</h2>
                            <p>Last 7 days sales trend with revenue and order volume together.</p>
                        </div>
                        <div class="panel-tag">Chart</div>
                    </div>

                    <div class="chart-canvas-wrap">
                        <canvas id="salesTrendChart"></canvas>
                    </div>
                </article>

                <article class="dashboard-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Payment Split</h2>
                            <p>Current month order mix across payment methods.</p>
                        </div>
                        <div class="panel-tag">Payments</div>
                    </div>

                    <div class="chart-canvas-wrap payment-wrap">
                        <canvas id="paymentSplitChart"></canvas>
                    </div>

                    <div class="payment-stats">
                        <?php foreach ($paymentBreakdown as $payment): ?>
                            <?php if ((int) $payment['orders'] <= 0): ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <div class="payment-stat" style="--payment-accent: <?= htmlspecialchars((string) $payment['color']) ?>;">
                                <div>
                                    <strong><?= htmlspecialchars($payment['label']) ?></strong>
                                    <span><?= (int) $payment['orders'] ?> orders</span>
                                </div>
                                <div class="payment-value"><?= htmlspecialchars(dashboardFormatCurrency((float) $payment['revenue'])) ?></div>
                            </div>
                        <?php endforeach; ?>

                        <div class="payment-stat is-pending">
                            <div>
                                <strong>Pending Payments</strong>
                                <span>Orders still waiting for payment closure.</span>
                            </div>
                            <div class="payment-value"><?= number_format($pendingPayments) ?></div>
                        </div>
                    </div>
                </article>
            </section>

            <section class="table-grid">
                <article class="dashboard-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Recent Orders</h2>
                            <p>Latest customer orders with payment and fulfillment visibility.</p>
                        </div>
                        <div class="panel-tag">Orders</div>
                    </div>

                    <?php if (empty($recentOrders)): ?>
                        <div class="empty-note">No orders found yet.</div>
                    <?php else: ?>
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Payment</th>
                                    <th>Status</th>
                                    <th>Ordered At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentOrders as $order): ?>
                                    <?php
                                    $orderNumber = generate_order_number((int) $order['id'], (string) ($order['created_at'] ?? ''));
                                    $stageLabel = dashboardOrderStageLabel($order);
                                    ?>
                                    <tr>
                                        <td class="order-id"><?= htmlspecialchars($orderNumber) ?></td>
                                        <td><?= htmlspecialchars((string) ($order['customer_name'] ?: 'Walk-in Customer')) ?></td>
                                        <td><?= htmlspecialchars(dashboardFormatCurrency((float) ($order['total_amount'] ?? 0))) ?></td>
                                        <td>
                                            <div class="meta-stack">
                                                <span><?= htmlspecialchars((string) ($order['payment_method'] ?: 'COD')) ?></span>
                                                <small><?= htmlspecialchars(dashboardHumanLabel((string) ($order['payment_status'] ?: 'pending'))) ?></small>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-pill <?= htmlspecialchars(dashboardStatusTone($stageLabel)) ?>">
                                                <?= htmlspecialchars(dashboardHumanLabel($stageLabel)) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars(dashboardFormatDateTime((string) ($order['created_at'] ?? ''))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </article>

                <article class="dashboard-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Fulfillment Watchlist</h2>
                            <p>Orders that still need owner attention before closure.</p>
                        </div>
                        <div class="panel-tag">Action</div>
                    </div>

                    <?php if (empty($watchlistOrders)): ?>
                        <div class="empty-note">No pending fulfillment issues right now.</div>
                    <?php else: ?>
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Stage</th>
                                    <th>Age</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($watchlistOrders as $order): ?>
                                    <?php
                                    $stageLabel = dashboardOrderStageLabel($order);
                                    $orderNumber = generate_order_number((int) $order['id'], (string) ($order['created_at'] ?? ''));
                                    ?>
                                    <tr>
                                        <td class="order-id"><?= htmlspecialchars($orderNumber) ?></td>
                                        <td><?= htmlspecialchars((string) ($order['customer_name'] ?: 'Walk-in Customer')) ?></td>
                                        <td>
                                            <span class="status-pill <?= htmlspecialchars(dashboardStatusTone($stageLabel)) ?>">
                                                <?= htmlspecialchars(dashboardHumanLabel($stageLabel)) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars(dashboardAgeLabel((string) ($order['created_at'] ?? ''))) ?></td>
                                        <td><?= htmlspecialchars(dashboardFormatCurrency((float) ($order['total_amount'] ?? 0))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </article>
            </section>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart === 'undefined') {
        return;
    }

    const salesTrendCanvas = document.getElementById('salesTrendChart');
    if (salesTrendCanvas) {
        new Chart(salesTrendCanvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: <?= json_encode($salesTrendLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                datasets: [
                    {
                        label: 'Revenue',
                        data: <?= json_encode($salesTrendRevenue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                        borderColor: '#ff8c00',
                        backgroundColor: 'rgba(255, 140, 0, 0.12)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.36,
                        yAxisID: 'yRevenue',
                        pointRadius: 4,
                        pointHoverRadius: 6
                    },
                    {
                        label: 'Orders',
                        data: <?= json_encode($salesTrendOrders, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                        borderColor: '#1f4a8a',
                        backgroundColor: 'rgba(31, 74, 138, 0.10)',
                        borderWidth: 2,
                        tension: 0.3,
                        yAxisID: 'yOrders',
                        pointRadius: 3,
                        pointHoverRadius: 5
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#304255',
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 18,
                            font: {
                                family: 'Times New Roman',
                                size: 13,
                                weight: '700'
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: '#5e6c7d',
                            font: {
                                family: 'Times New Roman',
                                size: 12,
                                weight: '700'
                            }
                        }
                    },
                    yRevenue: {
                        beginAtZero: true,
                        position: 'left',
                        ticks: {
                            color: '#ff8c00',
                            callback: function (value) {
                                return 'Rs ' + value;
                            },
                            font: {
                                family: 'Times New Roman',
                                size: 12
                            }
                        },
                        grid: {
                            color: 'rgba(15, 23, 42, 0.08)'
                        }
                    },
                    yOrders: {
                        beginAtZero: true,
                        position: 'right',
                        ticks: {
                            color: '#1f4a8a',
                            precision: 0,
                            font: {
                                family: 'Times New Roman',
                                size: 12
                            }
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    const paymentSplitCanvas = document.getElementById('paymentSplitChart');
    if (paymentSplitCanvas) {
        new Chart(paymentSplitCanvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($paymentChartLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                datasets: [{
                    data: <?= json_encode($paymentChartValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                    backgroundColor: <?= json_encode($paymentChartColors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                    borderColor: '#ffffff',
                    borderWidth: 4,
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#304255',
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 18,
                            font: {
                                family: 'Times New Roman',
                                size: 13,
                                weight: '700'
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
