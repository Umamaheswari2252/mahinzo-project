<?php
require_once __DIR__ . '/../db.php';

$range = $_GET['range'] ?? 'today';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'payment_report_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=$filename");

    $output = fopen('php://output', 'w');

    fputcsv($output, [
        'Order No',
        'Customer',
        'Phone',
        'Amount',
        'Payment Method',
        'Payment Status',
        'COD Collected',
        'Reference',
        'Date'
    ]);

    $query = "SELECT
                    id,
                    order_number,
                    customer_name,
                    customer_phone,
                    total_amount,
                    payment_method,
                    payment_status,
                    cod_collected,
                    razorpay_payment_id,
                    created_at
              FROM orders WHERE 1 ";
    $params = [];

    switch ($range) {
        case 'today':
            $query .= ' AND DATE(created_at) = CURDATE()';
            break;

        case 'month':
            $query .= ' AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())';
            break;

        case 'year':
            $query .= ' AND YEAR(created_at) = YEAR(CURDATE())';
            break;

        case 'custom':
            if ($from !== '' && $to !== '') {
                $query .= ' AND DATE(created_at) BETWEEN ? AND ?';
                $params[] = $from;
                $params[] = $to;
            }
            break;

        default:
            $query .= ' AND DATE(created_at) = CURDATE()';
            break;
    }

    $query .= ' ORDER BY created_at DESC';

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            trim((string) ($row['order_number'] ?? '')) !== '' ? $row['order_number'] : '#' . ($row['id'] ?? ''),
            $row['customer_name'] ?? 'Walk-in Customer',
            $row['customer_phone'] ?? 'N/A',
            number_format((float) ($row['total_amount'] ?? 0), 2),
            strtoupper((string) ($row['payment_method'] ?? 'N/A')),
            ucfirst((string) ($row['payment_status'] ?? 'pending')),
            !empty($row['cod_collected']) ? 'Yes' : 'No',
            $row['razorpay_payment_id'] ?? 'N/A',
            $row['created_at'] ?? 'N/A',
        ]);
    }

    fclose($output);
    exit;
}

$page_title = 'Payment Reports';
require_once __DIR__ . '/../location/header.php';

$whereParts = [];
$params = [];

switch ($range) {
    case 'today':
        $whereParts[] = 'DATE(created_at) = CURDATE()';
        break;

    case 'month':
        $whereParts[] = 'YEAR(created_at) = YEAR(CURDATE())';
        $whereParts[] = 'MONTH(created_at) = MONTH(CURDATE())';
        break;

    case 'year':
        $whereParts[] = 'YEAR(created_at) = YEAR(CURDATE())';
        break;

    case 'custom':
        if ($from !== '' && $to !== '') {
            $whereParts[] = 'DATE(created_at) BETWEEN ? AND ?';
            $params[] = $from;
            $params[] = $to;
        }
        break;

    default:
        $whereParts[] = 'DATE(created_at) = CURDATE()';
        $range = 'today';
        break;
}

$whereSql = '';
if (!empty($whereParts)) {
    $whereSql = 'WHERE ' . implode(' AND ', $whereParts);
}

$paymentSummarySql = "
    SELECT
        COUNT(*) AS total_transactions,
        COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) IN ('paid', 'completed', 'success') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS collected_amount,
        COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) IN ('pending', 'unpaid') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS pending_amount,
        COALESCE(SUM(CASE WHEN UPPER(COALESCE(payment_method, '')) = 'ONLINE' AND LOWER(COALESCE(payment_status, '')) IN ('paid', 'completed', 'success') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS online_collected,
        COALESCE(SUM(CASE WHEN UPPER(COALESCE(payment_method, '')) = 'COD' AND (COALESCE(cod_collected, 0) = 1 OR LOWER(COALESCE(payment_status, '')) IN ('paid', 'completed', 'success')) THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS cod_collected_amount,
        COALESCE(SUM(CASE WHEN UPPER(COALESCE(payment_method, '')) = 'COD' AND COALESCE(cod_collected, 0) = 0 AND LOWER(COALESCE(payment_status, '')) IN ('pending', 'unpaid') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS cod_pending_amount,
        COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) = 'failed' THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS failed_amount,
        SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) IN ('pending', 'unpaid') THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN UPPER(COALESCE(payment_method, '')) = 'COD' AND COALESCE(cod_collected, 0) = 0 AND LOWER(COALESCE(payment_status, '')) IN ('pending', 'unpaid') THEN 1 ELSE 0 END) AS cod_pending_count,
        SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) = 'failed' THEN 1 ELSE 0 END) AS failed_count
    FROM orders
    $whereSql
";
$paymentSummaryStmt = $pdo->prepare($paymentSummarySql);
$paymentSummaryStmt->execute($params);
$paymentSummary = $paymentSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$paymentMixSql = "
    SELECT
        UPPER(COALESCE(NULLIF(payment_method, ''), 'UNKNOWN')) AS payment_method,
        COUNT(*) AS total_count,
        COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) IN ('paid', 'completed', 'success') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_status, '')) IN ('pending', 'unpaid') THEN COALESCE(total_amount, 0) ELSE 0 END), 0) AS pending_amount
    FROM orders
    $whereSql
    GROUP BY UPPER(COALESCE(NULLIF(payment_method, ''), 'UNKNOWN'))
    ORDER BY paid_amount DESC, total_count DESC, payment_method ASC
";
$paymentMixStmt = $pdo->prepare($paymentMixSql);
$paymentMixStmt->execute($params);
$paymentMixRows = $paymentMixStmt->fetchAll(PDO::FETCH_ASSOC);

$paymentRowsSql = "
    SELECT
        id,
        order_number,
        customer_name,
        customer_phone,
        total_amount,
        payment_method,
        payment_status,
        cod_collected,
        cod_collected_at,
        razorpay_payment_id,
        created_at
    FROM orders
    $whereSql
    ORDER BY created_at DESC
";
$paymentRowsStmt = $pdo->prepare($paymentRowsSql);
$paymentRowsStmt->execute($params);
$paymentRows = $paymentRowsStmt->fetchAll(PDO::FETCH_ASSOC);

$refundSummary = [
    'completed_amount' => 0.0,
    'completed_count' => 0,
    'open_amount' => 0.0,
    'open_count' => 0,
];

try {
    $refundTableCheck = $pdo->query("SHOW TABLES LIKE 'order_refunds'");
    if ($refundTableCheck && $refundTableCheck->rowCount() > 0) {
        $refundSummarySql = "
            SELECT
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'completed' THEN COALESCE(refund_amount, 0) ELSE 0 END), 0) AS completed_amount,
                SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'completed' THEN 1 ELSE 0 END) AS completed_count,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('pending', 'approved', 'processing') THEN COALESCE(refund_amount, 0) ELSE 0 END), 0) AS open_amount,
                SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('pending', 'approved', 'processing') THEN 1 ELSE 0 END) AS open_count
            FROM order_refunds
            $whereSql
        ";
        $refundSummaryStmt = $pdo->prepare($refundSummarySql);
        $refundSummaryStmt->execute($params);
        $refundSummary = $refundSummaryStmt->fetch(PDO::FETCH_ASSOC) ?: $refundSummary;
    }
} catch (Throwable $exception) {
    $refundSummary = $refundSummary;
}

$queryBase = http_build_query([
    'range' => $range,
    'from' => $from,
    'to' => $to,
]);

$rangeLabels = [
    'today' => 'Today',
    'month' => 'This Month',
    'year' => 'This Year',
    'custom' => 'Custom Range',
];

$reportWindowLabel = $rangeLabels[$range] ?? 'Today';
if ($range === 'custom' && $from !== '' && $to !== '') {
    $reportWindowLabel = date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
}

$totalTransactions = (int) ($paymentSummary['total_transactions'] ?? 0);
$totalCollected = (float) ($paymentSummary['collected_amount'] ?? 0);
$pendingAmount = (float) ($paymentSummary['pending_amount'] ?? 0);
$onlineCollected = (float) ($paymentSummary['online_collected'] ?? 0);
$codCollectedAmount = (float) ($paymentSummary['cod_collected_amount'] ?? 0);
$codPendingAmount = (float) ($paymentSummary['cod_pending_amount'] ?? 0);
$failedAmount = (float) ($paymentSummary['failed_amount'] ?? 0);
$pendingCount = (int) ($paymentSummary['pending_count'] ?? 0);
$codPendingCount = (int) ($paymentSummary['cod_pending_count'] ?? 0);
$failedCount = (int) ($paymentSummary['failed_count'] ?? 0);
$completedRefundAmount = (float) ($refundSummary['completed_amount'] ?? 0);
$completedRefundCount = (int) ($refundSummary['completed_count'] ?? 0);
$openRefundAmount = (float) ($refundSummary['open_amount'] ?? 0);
$openRefundCount = (int) ($refundSummary['open_count'] ?? 0);
$avgCollected = $totalTransactions > 0 ? ($totalCollected / $totalTransactions) : 0;

$topPaymentMethod = 'Not available';
$topPaymentAmount = 0.0;
$totalPaymentMethods = count($paymentMixRows);

foreach ($paymentMixRows as $paymentMethod) {
    $amount = (float)($paymentMethod['paid_amount'] ?? 0);
    if ($amount > $topPaymentAmount) {
        $topPaymentAmount = $amount;
        $topPaymentMethod = trim((string)($paymentMethod['payment_method'] ?? '')) ?: 'Not available';
    }
}

$topPaymentShare = $totalCollected > 0 ? ($topPaymentAmount / $totalCollected) * 100 : 0;
$netCollected = max($totalCollected - $completedRefundAmount, 0);

$newestBillLabel = !empty($paymentRows)
    ? date('d M Y, h:i A', strtotime($paymentRows[0]['created_at']))
    : 'No payment data';
$oldestBillLabel = !empty($paymentRows)
    ? date('d M Y, h:i A', strtotime($paymentRows[count($paymentRows) - 1]['created_at']))
    : 'No payment data';
$generatedAtLabel = date('d M Y, h:i A');
$reportReference = 'RPT-' . date('Ymd') . '-' . strtoupper(substr(md5($queryBase !== '' ? $queryBase : $range), 0, 5));
$reportStatusLabel = $totalTransactions > 0 ? 'Ready for review' : 'Waiting for payment data';
$reportStatusClass = $totalTransactions > 0 ? 'good' : 'muted';

if (!function_exists('formatReportCurrency')) {
    function formatReportCurrency(float $value): string
    {
        return '&#8377;' . number_format($value, 2);
    }
}

if (!function_exists('formatReportDate')) {
    function formatReportDate(?string $value): string
    {
        if (!$value) {
            return 'Not available';
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return 'Not available';
        }

        return date('d M Y, h:i A', $timestamp);
    }
}

if (!function_exists('paymentBadgeClass')) {
    function paymentBadgeClass(?string $method): string
    {
        $normalized = strtolower(trim((string)$method));

        if ($normalized === 'cash') {
            return 'payment-badge cash';
        }

        if (in_array($normalized, ['card', 'debit card', 'credit card', 'swipe'], true)) {
            return 'payment-badge card';
        }

        if (in_array($normalized, ['upi', 'gpay', 'phonepe', 'paytm', 'online'], true)) {
            return 'payment-badge online';
        }

        return 'payment-badge neutral';
    }
}

if (!function_exists('paymentStatusClass')) {
    function paymentStatusClass(?string $status): string
    {
        $normalized = strtolower(trim((string)$status));

        if (in_array($normalized, ['paid', 'completed', 'success'], true)) {
            return 'status-badge status-paid';
        }

        if (in_array($normalized, ['pending', 'unpaid'], true)) {
            return 'status-badge status-pending';
        }

        if ($normalized === 'refunded') {
            return 'status-badge status-refunded';
        }

        if ($normalized === 'failed') {
            return 'status-badge status-failed';
        }

        return 'status-badge status-neutral';
    }
}
?>

<style>
:root {
    --report-bg: #f1f5f9;
    --report-surface: #ffffff;
    --report-surface-soft: #f8fafc;
    --report-line: #e2e8f0;
    --report-line-strong: #cbd5e1;
    --report-text: #0f172a;
    --report-muted: #64748b;
    --report-accent: #1d4ed8;
    --report-accent-soft: #dbeafe;
    --report-success: #166534;
    --report-success-bg: #ecfdf3;
    --report-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
}

.lm-wrapper {
    padding: 0 20px 30px;
    background: var(--report-bg);
}

.page-container {
    max-width: min(1440px, calc(100vw - 32px));
}

.report-shell {
    padding: 4px 0 12px;
    font-family: "Times New Roman", Times, serif;
    color: var(--report-text);
}

.report-surface {
    border: 1px solid var(--report-line);
    border-radius: 22px;
    padding: 18px;
    background: var(--report-surface);
    box-shadow: var(--report-shadow);
}

.reports-page {
    display: grid;
    gap: 16px;
}

.report-hero {
    border: 1px solid var(--report-line);
    border-top: 5px solid var(--report-accent);
    border-radius: 18px;
    padding: 22px 24px;
    background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
    box-shadow: none;
}

.report-hero-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(320px, 0.9fr);
    gap: 18px;
    align-items: start;
}

.report-kicker,
.panel-kicker {
    display: inline-block;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: var(--report-accent);
    margin-bottom: 8px;
}

.report-title {
    margin: 0;
    font-size: 34px;
    line-height: 1.1;
    color: var(--report-text);
}

.report-heading-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
}

.report-subtitle {
    margin: 10px 0 0;
    max-width: 720px;
    font-size: 16px;
    line-height: 1.6;
    color: var(--report-muted);
}

.report-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 14px;
}

.report-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    border-radius: 999px;
    background: var(--report-surface);
    border: 1px solid var(--report-line);
    color: #334155;
    font-size: 13px;
    box-shadow: none;
}

.report-status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 36px;
    padding: 7px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    border: 1px solid transparent;
}

.report-status-badge.good {
    background: var(--report-success-bg);
    border-color: #bbf7d0;
    color: var(--report-success);
}

.report-status-badge.muted {
    background: var(--report-surface-soft);
    border-color: var(--report-line);
    color: var(--report-muted);
}

.hero-aside {
    display: grid;
    gap: 12px;
}

.hero-highlight,
.hero-mini-card,
.report-toolbar,
.report-panel,
.summary-card {
    border: 1px solid var(--report-line);
    background: var(--report-surface);
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
}

.hero-highlight {
    border-radius: 16px;
    padding: 18px;
}

.hero-label {
    display: block;
    font-size: 12px;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--report-muted);
}

.hero-value {
    display: block;
    margin-top: 6px;
    font-size: 26px;
    font-weight: 700;
    color: var(--report-text);
}

.hero-meta {
    margin-top: 6px;
    font-size: 14px;
    color: var(--report-muted);
}

.hero-mini-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.hero-mini-card {
    border-radius: 14px;
    padding: 16px;
    background: var(--report-surface-soft);
}

.hero-mini-card span {
    display: block;
    font-size: 12px;
    color: var(--report-muted);
    margin-bottom: 4px;
}

.hero-mini-card strong {
    display: block;
    font-size: 20px;
    color: var(--report-text);
}

.hero-mini-card small {
    display: block;
    margin-top: 6px;
    font-size: 12px;
    color: var(--report-muted);
}

.report-toolbar {
    border-radius: 16px;
    padding: 18px;
    background: linear-gradient(180deg, #fbfdff 0%, #ffffff 100%);
}

.report-filter-form {
    display: grid;
    grid-template-columns: repeat(3, minmax(160px, 1fr)) auto;
    gap: 14px;
    align-items: end;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.filter-field label {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--report-muted);
}

.filter-select,
.filter-input {
    height: 44px;
    border-radius: 12px;
    border: 1px solid var(--report-line-strong);
    background: var(--report-surface);
    padding: 0 14px;
    font-size: 15px;
    color: var(--report-text);
    transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
}

.filter-select:focus,
.filter-input:focus {
    outline: none;
    border-color: var(--report-accent);
    background: #ffffff;
    box-shadow: 0 0 0 4px rgba(29, 78, 216, 0.12);
}

.toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: 8px;
}

.report-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
    padding: 0 16px;
    border-radius: 12px;
    border: 1px solid transparent;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease, color 0.2s ease;
}

.report-btn:hover {
    transform: translateY(-1px);
}

.report-btn-primary {
    background: var(--report-accent);
    color: #ffffff;
    box-shadow: 0 10px 20px rgba(29, 78, 216, 0.16);
}

.report-btn-secondary {
    background: #eff6ff;
    color: var(--report-accent);
    border-color: var(--report-accent-soft);
}

.report-btn-outline {
    background: #ffffff;
    color: var(--report-text);
    border-color: var(--report-line-strong);
}

.report-btn-ghost {
    background: #ffffff;
    color: var(--report-muted);
    border-color: var(--report-line-strong);
}

.summary-shell {
    display: grid;
    gap: 12px;
}

.section-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
}

.section-heading h2 {
    margin: 4px 0 0;
    font-size: 22px;
    color: var(--report-text);
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 12px;
}

.summary-card {
    border-radius: 16px;
    padding: 18px;
    position: relative;
    overflow: hidden;
}

.summary-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 5px;
    background: #cbd5e1;
}

.summary-card.bills::before {
    background: #1d4ed8;
}

.summary-card.sales::before {
    background: #0f766e;
}

.summary-card.average::before {
    background: #7c3aed;
}

.summary-card.discount::before {
    background: #d97706;
}

.summary-card.tax::before {
    background: #b45309;
}

.summary-label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--report-muted);
}

.summary-value {
    display: block;
    margin-top: 8px;
    font-size: 28px;
    font-weight: 700;
    color: var(--report-text);
}

.summary-note {
    display: block;
    margin-top: 6px;
    font-size: 13px;
    line-height: 1.55;
    color: var(--report-muted);
}

.insight-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(300px, 0.9fr);
    gap: 16px;
}

.report-panel {
    border-radius: 18px;
    padding: 20px;
}

.panel-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 14px;
}

.panel-head h2 {
    margin: 0;
    font-size: 22px;
    color: var(--report-text);
}

.panel-caption {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 999px;
    background: var(--report-surface-soft);
    border: 1px solid var(--report-line);
    color: var(--report-muted);
    font-size: 12px;
    white-space: nowrap;
}

.table-shell {
    overflow: auto;
    border: 1px solid var(--report-line);
    border-radius: 16px;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 720px;
}

.report-table th,
.report-table td {
    padding: 12px 14px;
    border-bottom: 1px solid var(--report-line);
    text-align: left;
    vertical-align: top;
}

.report-table th {
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--report-muted);
    background: var(--report-surface-soft);
    position: sticky;
    top: 0;
    z-index: 1;
}

.report-table td {
    font-size: 14px;
    color: var(--report-text);
}

.report-table tbody tr:nth-child(even) {
    background: #fafcff;
}

.report-table tbody tr:hover {
    background: #f8fbff;
}

.text-right {
    text-align: right !important;
}

.payment-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.payment-badge.cash {
    background: #ecfdf3;
    color: #166534;
}

.payment-badge.card {
    background: #eff6ff;
    color: #1d4ed8;
}

.payment-badge.online {
    background: #fff7ed;
    color: #c2410c;
}

.payment-badge.neutral {
    background: #f8fafc;
    color: #475569;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    border: 1px solid transparent;
}

.status-badge.status-paid {
    background: #ecfdf3;
    border-color: #bbf7d0;
    color: #166534;
}

.status-badge.status-pending {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #c2410c;
}

.status-badge.status-refunded {
    background: #eff6ff;
    border-color: #bfdbfe;
    color: #1d4ed8;
}

.status-badge.status-failed {
    background: #fef2f2;
    border-color: #fecaca;
    color: #b91c1c;
}

.status-badge.status-neutral {
    background: #f8fafc;
    border-color: #dbe4ef;
    color: #475569;
}

.cell-title {
    display: block;
    font-size: 15px;
    font-weight: 700;
    color: var(--report-text);
}

.cell-subtext {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    color: var(--report-muted);
}

.total-cell strong {
    color: var(--report-text);
    font-size: 16px;
}

.snapshot-list {
    display: grid;
    gap: 12px;
}

.snapshot-item {
    border: 1px solid var(--report-line);
    border-radius: 14px;
    padding: 16px;
    background: var(--report-surface-soft);
}

.snapshot-item span {
    display: block;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--report-muted);
}

.snapshot-item strong {
    display: block;
    margin-top: 6px;
    font-size: 22px;
    color: var(--report-text);
}

.snapshot-item small {
    display: block;
    margin-top: 6px;
    font-size: 13px;
    line-height: 1.5;
    color: var(--report-muted);
}

.detail-headline {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 10px;
    margin-bottom: 14px;
}

.detail-pill {
    border-radius: 14px;
    border: 1px solid var(--report-line);
    background: var(--report-surface-soft);
    padding: 12px 14px;
}

.detail-pill span {
    display: block;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--report-muted);
}

.detail-pill strong {
    display: block;
    margin-top: 6px;
    font-size: 18px;
    color: var(--report-text);
}

.empty-state {
    border: 1px dashed var(--report-line-strong);
    border-radius: 14px;
    padding: 24px;
    text-align: center;
    background: var(--report-surface-soft);
    color: var(--report-muted);
    font-size: 15px;
}

.empty-row td {
    text-align: center;
    color: #64748b;
    padding: 28px 18px;
}

@media (max-width: 1100px) {
    .report-hero-grid,
    .insight-grid,
    .report-filter-form {
        grid-template-columns: 1fr;
    }

    .report-heading-row,
    .section-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .toolbar-actions {
        justify-content: flex-start;
    }
}

@media (max-width: 768px) {
    .page-container {
        max-width: calc(100vw - 20px);
    }

    .report-surface {
        border-radius: 18px;
        padding: 14px;
    }

    .report-shell {
        padding-top: 18px;
    }

    .report-hero,
    .report-toolbar,
    .report-panel,
    .summary-card {
        border-radius: 16px;
        padding: 16px;
    }

    .report-title {
        font-size: 28px;
    }

    .report-subtitle {
        font-size: 16px;
    }

    .hero-mini-grid {
        grid-template-columns: 1fr;
    }

    .toolbar-actions,
    .report-btn {
        width: 100%;
    }

    .report-table {
        min-width: 640px;
    }
}

@media print {
    .lm-topbar,
    .mahinzo-footer,
    .mhz-page-actions,
    .report-toolbar {
        display: none !important;
    }

    .lm-wrapper {
        margin-top: 0 !important;
        padding: 0 !important;
    }

    .report-shell {
        padding: 0;
    }

    .report-hero,
    .summary-card,
    .report-panel,
    .report-surface {
        box-shadow: none !important;
        background: #ffffff !important;
        border-color: #d1d5db !important;
    }
}
</style>

<div class="report-shell">
    <div class="report-surface">
    <div class="reports-page">
        <section class="report-hero">
            <div class="report-hero-grid">
                <div>
                    <div class="report-heading-row">
                        <div>
                            <div class="report-kicker">Payment Overview</div>
                            <h1 class="report-title">Payment Reports</h1>
                        </div>
                        <span class="report-status-badge <?= htmlspecialchars($reportStatusClass) ?>">
                            <?= htmlspecialchars($reportStatusLabel) ?>
                        </span>
                    </div>
                    <p class="report-subtitle">
                        See total collection, pending payments, COD position, online receipts, refunds, and the latest payment activity in one page.
                    </p>
                    <div class="report-chip-row">
                        <span class="report-chip">Window: <?= htmlspecialchars($reportWindowLabel) ?></span>
                        <span class="report-chip">Transactions: <?= number_format($totalTransactions) ?></span>
                        <span class="report-chip">Source: Orders and refunds</span>
                        <span class="report-chip">Reference: <?= htmlspecialchars($reportReference) ?></span>
                    </div>
                </div>

                <div class="hero-aside">
                    <div class="hero-highlight">
                        <span class="hero-label">Top collection channel</span>
                        <span class="hero-value"><?= htmlspecialchars($topPaymentMethod) ?></span>
                        <div class="hero-meta">
                            <?= formatReportCurrency($topPaymentAmount) ?>
                            <?php if ($topPaymentAmount > 0): ?>
                                &middot; <?= number_format($topPaymentShare, 1) ?>% of collected amount
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="hero-mini-grid">
                        <div class="hero-mini-card">
                            <span>Generated At</span>
                            <strong><?= htmlspecialchars($generatedAtLabel) ?></strong>
                            <small>Latest refresh time for this report screen.</small>
                        </div>
                        <div class="hero-mini-card">
                            <span>Pending Amount</span>
                            <strong><?= formatReportCurrency($pendingAmount) ?></strong>
                            <small><?= number_format($pendingCount) ?> payments still waiting to clear.</small>
                        </div>
                        <div class="hero-mini-card">
                            <span>Latest Payment</span>
                            <strong><?= htmlspecialchars($newestBillLabel) ?></strong>
                            <small>Most recent payment activity in the selected range.</small>
                        </div>
                        <div class="hero-mini-card">
                            <span>Refunds Completed</span>
                            <strong><?= formatReportCurrency($completedRefundAmount) ?></strong>
                            <small><?= number_format($completedRefundCount) ?> refunds completed in this range.</small>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="report-toolbar">
            <form method="get" class="report-filter-form" id="reportFilterForm">
                <div class="filter-field">
                    <label for="range">Range</label>
                    <select name="range" id="range" class="filter-select">
                        <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Today</option>
                        <option value="month" <?= $range === 'month' ? 'selected' : '' ?>>This Month</option>
                        <option value="year" <?= $range === 'year' ? 'selected' : '' ?>>This Year</option>
                        <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom Range</option>
                    </select>
                </div>

                <div class="filter-field" id="fromDateGroup">
                    <label for="from">From Date</label>
                    <input type="date" name="from" id="from" class="filter-input" value="<?= htmlspecialchars($from) ?>">
                </div>

                <div class="filter-field" id="toDateGroup">
                    <label for="to">To Date</label>
                    <input type="date" name="to" id="to" class="filter-input" value="<?= htmlspecialchars($to) ?>">
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="report-btn report-btn-primary">Apply Filters</button>
                    <button type="button" class="report-btn report-btn-secondary" onclick="window.print();">Print / Save PDF</button>
                    <a class="report-btn report-btn-ghost" href="reports.php">Reset View</a>
                    <a class="report-btn report-btn-outline" href="reports.php?<?= htmlspecialchars($queryBase, ENT_QUOTES, 'UTF-8') ?>&amp;export=csv">Export CSV</a>
                </div>
            </form>
        </section>

        <section class="summary-shell">
            <div class="section-heading">
                <div>
                    <div class="panel-kicker">Summary</div>
                    <h2>Overall Payment Report</h2>
                </div>
                <div class="panel-caption"><?= number_format($totalTransactions) ?> payment rows included</div>
            </div>

            <div class="summary-grid">
                <article class="summary-card sales">
                    <span class="summary-label">Total Collected</span>
                    <span class="summary-value"><?= formatReportCurrency($totalCollected) ?></span>
                    <span class="summary-note">All paid and completed payment value for the selected range.</span>
                </article>

                <article class="summary-card bills">
                    <span class="summary-label">Pending Payments</span>
                    <span class="summary-value"><?= formatReportCurrency($pendingAmount) ?></span>
                    <span class="summary-note"><?= number_format($pendingCount) ?> orders still have pending payment status.</span>
                </article>

                <article class="summary-card average">
                    <span class="summary-label">Average Collection</span>
                    <span class="summary-value"><?= formatReportCurrency($avgCollected) ?></span>
                    <span class="summary-note">Average collected amount across the total payment transactions.</span>
                </article>

                <article class="summary-card discount">
                    <span class="summary-label">Online Collected</span>
                    <span class="summary-value"><?= formatReportCurrency($onlineCollected) ?></span>
                    <span class="summary-note">Successful online receipts captured in this report window.</span>
                </article>

                <article class="summary-card tax">
                    <span class="summary-label">COD Collected</span>
                    <span class="summary-value"><?= formatReportCurrency($codCollectedAmount) ?></span>
                    <span class="summary-note">Collected COD amount already confirmed against placed orders.</span>
                </article>

                <article class="summary-card average">
                    <span class="summary-label">Open Refunds</span>
                    <span class="summary-value"><?= formatReportCurrency($openRefundAmount) ?></span>
                    <span class="summary-note"><?= number_format($openRefundCount) ?> refund requests are still active.</span>
                </article>

                <article class="summary-card bills">
                    <span class="summary-label">Failed Payments</span>
                    <span class="summary-value"><?= formatReportCurrency($failedAmount) ?></span>
                    <span class="summary-note"><?= number_format($failedCount) ?> payments failed in the selected range.</span>
                </article>
            </div>
        </section>

        <section class="insight-grid">
            <article class="report-panel">
                <div class="panel-head">
                        <div>
                            <div class="panel-kicker">Collections</div>
                            <h2>Payment Method Mix</h2>
                        </div>
                        <div class="panel-caption"><?= number_format($totalPaymentMethods) ?> methods active</div>
                    </div>

                <?php if (!empty($paymentMixRows)): ?>
                    <div class="table-shell">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>Payment Method</th>
                                    <th class="text-right">Transactions</th>
                                    <th class="text-right">Collected</th>
                                    <th class="text-right">Pending</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paymentMixRows as $pm): ?>
                                    <?php
                                    $methodLabel = trim((string)($pm['payment_method'] ?? '')) ?: 'Not available';
                                    $methodAmount = (float)($pm['paid_amount'] ?? 0);
                                    $methodPendingAmount = (float)($pm['pending_amount'] ?? 0);
                                    $methodShare = $totalCollected > 0 ? ($methodAmount / $totalCollected) * 100 : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="<?= paymentBadgeClass($methodLabel) ?>"><?= htmlspecialchars($methodLabel) ?></span>
                                            <span class="cell-subtext"><?= number_format($methodShare, 1) ?>% of collected amount</span>
                                        </td>
                                        <td class="text-right"><?= number_format((int)($pm['total_count'] ?? 0)) ?></td>
                                        <td class="text-right"><?= formatReportCurrency($methodAmount) ?></td>
                                        <td class="text-right"><?= formatReportCurrency($methodPendingAmount) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">No payment activity was found for the selected range.</div>
                <?php endif; ?>
            </article>

            <article class="report-panel">
                <div class="panel-head">
                    <div>
                        <div class="panel-kicker">Highlights</div>
                        <h2>Payment Snapshot</h2>
                    </div>
                </div>

                <div class="snapshot-list">
                    <div class="snapshot-item">
                        <span>Report Window</span>
                        <strong><?= htmlspecialchars($reportWindowLabel) ?></strong>
                        <small>Use this when comparing daily, monthly, yearly, or custom payment trends.</small>
                    </div>

                    <div class="snapshot-item">
                        <span>Oldest Payment In View</span>
                        <strong><?= htmlspecialchars($oldestBillLabel) ?></strong>
                        <small>The earliest payment entry included in the current result set.</small>
                    </div>

                    <div class="snapshot-item">
                        <span>COD Pending</span>
                        <strong><?= formatReportCurrency($codPendingAmount) ?></strong>
                        <small><?= number_format($codPendingCount) ?> cash-on-delivery orders are not yet collected.</small>
                    </div>

                    <div class="snapshot-item">
                        <span>Net After Refunds</span>
                        <strong><?= formatReportCurrency($netCollected) ?></strong>
                        <small>Collected amount after completed refunds are considered.</small>
                    </div>
                </div>
            </article>
        </section>

        <section class="report-panel">
            <div class="panel-head">
                <div>
                        <div class="panel-kicker">Payment Register</div>
                        <h2>Payment Details</h2>
                </div>
                <div class="panel-caption"><?= number_format(count($paymentRows)) ?> rows</div>
            </div>

            <div class="detail-headline">
                <div class="detail-pill">
                    <span>Sort Order</span>
                    <strong>Newest First</strong>
                </div>
                <div class="detail-pill">
                    <span>First Activity</span>
                    <strong><?= htmlspecialchars($oldestBillLabel) ?></strong>
                </div>
                <div class="detail-pill">
                    <span>Latest Activity</span>
                    <strong><?= htmlspecialchars($newestBillLabel) ?></strong>
                </div>
                <div class="detail-pill">
                    <span>Refund Pipeline</span>
                    <strong><?= formatReportCurrency($openRefundAmount) ?></strong>
                </div>
            </div>

            <div class="table-shell">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Order No</th>
                            <th>Customer</th>
                            <th class="text-right">Amount</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Reference</th>
                            <th>Date &amp; Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paymentRows)): ?>
                            <tr class="empty-row">
                                <td colspan="7">No payment rows were found for this range. Change the filter and run the report again.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paymentRows as $b): ?>
                                <?php
                                $customerName = trim((string)($b['customer_name'] ?? '')) ?: 'Customer not available';
                                $customerPhone = trim((string)($b['customer_phone'] ?? '')) ?: 'Phone not captured';
                                $paymentMethodLabel = trim((string)($b['payment_method'] ?? '')) ?: 'Not available';
                                $paymentStatusLabel = trim((string)($b['payment_status'] ?? '')) ?: 'pending';
                                $paymentReference = trim((string)($b['razorpay_payment_id'] ?? ''));
                                if ($paymentReference === '' && strtoupper($paymentMethodLabel) === 'COD') {
                                    $paymentReference = !empty($b['cod_collected']) ? 'COD collected' : 'COD pending';
                                }
                                $orderLabel = trim((string)($b['order_number'] ?? '')) !== '' ? (string)$b['order_number'] : '#' . (string)($b['id'] ?? '');
                                ?>
                                <tr>
                                    <td>
                                        <span class="cell-title"><?= htmlspecialchars($orderLabel) ?></span>
                                    </td>
                                    <td>
                                        <span class="cell-title"><?= htmlspecialchars($customerName) ?></span>
                                        <span class="cell-subtext"><?= htmlspecialchars($customerPhone) ?></span>
                                    </td>
                                    <td class="text-right total-cell"><strong><?= formatReportCurrency((float)($b['total_amount'] ?? 0)) ?></strong></td>
                                    <td>
                                        <span class="<?= paymentBadgeClass($paymentMethodLabel) ?>"><?= htmlspecialchars($paymentMethodLabel) ?></span>
                                    </td>
                                    <td><span class="<?= paymentStatusClass($paymentStatusLabel) ?>"><?= htmlspecialchars(ucfirst($paymentStatusLabel)) ?></span></td>
                                    <td><?= htmlspecialchars($paymentReference !== '' ? $paymentReference : 'Reference not available') ?></td>
                                    <td><?= htmlspecialchars(formatReportDate($b['created_at'] ?? null)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    </div>
</div>

<script>
function toggleCustomDates() {
    var range = document.getElementById('range').value;
    var fromGroup = document.getElementById('fromDateGroup');
    var toGroup = document.getElementById('toDateGroup');

    if (range === 'custom') {
        fromGroup.style.display = 'flex';
        toGroup.style.display = 'flex';
    } else {
        fromGroup.style.display = 'none';
        toGroup.style.display = 'none';
    }
}

document.getElementById('range').addEventListener('change', toggleCustomDates);
toggleCustomDates();
</script>
<?php require_once __DIR__ . '/../location/footer.php'; ?>
