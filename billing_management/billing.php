<?php


// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// ---------------------------
// AJAX endpoints (same file)
// ---------------------------
if (isset($_GET['fetchByBarcode'])) {
    $barcode = trim($_GET['fetchByBarcode']);
    
    // Search across ALL variants tables automatically
    $tablesStmt = $pdo->query("SHOW TABLES LIKE '%_variants'");
    $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);
    
    $found = null;
    foreach ($tables as $variantsTable) {
        try {
            // Extract products table name
            $productsTable = str_replace('_variants', '_products', $variantsTable);
            
            // Try to find the barcode in this table
            $stmt = $pdo->prepare("
                SELECT 
                    v.*,
                    p.name AS product_name,
                    p.shop_name,
                    p.category_name
                FROM `$variantsTable` v
                JOIN `$productsTable` p ON p.id = v.product_id
                WHERE v.barcode = :barcode
                LIMIT 1
            ");
            $stmt->execute([':barcode' => $barcode]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($row) {
                $found = $row;
                break; // Stop searching once found
            }
        } catch (Exception $e) {
            // Table might not exist or structure different, continue to next
            continue;
        }
    }
    
    header('Content-Type: application/json');
    if ($found) {
        echo json_encode(['ok' => true, 'variant' => $found]);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Barcode not found']);
    }
    exit;
}

if (isset($_GET['getBatches']) && isset($_GET['product_id'])) {
    $product_master_id = (int)$_GET['product_id'];
    
    // Search across ALL variants tables for this product_master_id
    $tablesStmt = $pdo->query("SHOW TABLES LIKE '%_variants'");
    $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);
    
    $allBatches = [];
    foreach ($tables as $variantsTable) {
        try {
            $productsTable = str_replace('_variants', '_products', $variantsTable);
            
            // Find products matching this product_master_id
            $stmt = $pdo->prepare("
                SELECT 
                    v.*,
                    p.name AS product_name,
                    p.shop_name,
                    p.category_name,
                    p.id AS product_id
                FROM `$variantsTable` v
                JOIN `$productsTable` p ON p.id = v.product_id
                WHERE p.product_master_id = :pmid
                ORDER BY v.id DESC
            ");
            $stmt->execute([':pmid' => $product_master_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($rows) {
                $allBatches = array_merge($allBatches, $rows);
            }
        } catch (Exception $e) {
            // Table might not exist or structure different, continue to next
            continue;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'batches' => $allBatches]);
    exit;
}

// Fetch products list from product_master for manual add product select
$products = $pdo->query("SELECT id, display_name as name FROM product_master ORDER BY display_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Generate a temporary bill number
$bill_no = "" . time();
// CHECK IF EDIT MODE
$edit_bill_id = isset($_GET['bill_id']) ? (int)$_GET['bill_id'] : 0;
$editBill = null;
$editItems = [];

if ($edit_bill_id > 0) {

    // Fetch Bill Header
    $stmt = $pdo->prepare("SELECT * FROM bills WHERE id = ?");
    $stmt->execute([$edit_bill_id]);
    $editBill = $stmt->fetch(PDO::FETCH_ASSOC);

    // Fetch Bill Items (using stored names, not joining old tables)
    $stmt2 = $pdo->prepare("
        SELECT bi.* 
        FROM bill_items bi
        WHERE bi.bill_id = ?
    ");
    $stmt2->execute([$edit_bill_id]);
    $editItems = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    // Bill No (force edit)
    $bill_no = $editBill['bill_no'];
}

$billing_mode_label = $edit_bill_id > 0 ? 'Edit Bill' : 'New Bill';
$billing_mode_note = $edit_bill_id > 0
    ? 'Review the current bill, adjust line items, and save the updated checkout.'
    : 'Start a fresh bill, scan products quickly, and keep checkout smooth.';


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing System - Mahinzo</title>
<style>
:root {
    --bg-start: #f4f8fb;
    --bg-mid: #e8f0f6;
    --bg-end: #fdf7ee;
    --surface: rgba(255, 255, 255, 0.84);
    --surface-solid: #ffffff;
    --border: #d8e4ee;
    --border-strong: #c2d4e2;
    --text: #24425b;
    --text-soft: #678097;
    --heading: #10283d;
    --brand: #0f6c8c;
    --success: #1b8a5a;
    --warm: #b8780a;
    --danger: #b0441a;
    --shadow: 0 24px 64px rgba(16, 40, 61, 0.12);
    --shadow-soft: 0 16px 34px rgba(16, 40, 61, 0.08);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Times New Roman', Times, serif;
    color: var(--text);
    background:
        radial-gradient(circle at top left, rgba(15, 108, 140, 0.12), transparent 24%),
        radial-gradient(circle at bottom right, rgba(184, 120, 10, 0.14), transparent 22%),
        linear-gradient(135deg, var(--bg-start) 0%, var(--bg-mid) 46%, var(--bg-end) 100%);
    min-height: 100vh;
    padding: 24px;
}

.app-toast {
    position: fixed;
    top: 28px;
    right: 28px;
    display: inline-flex;
    align-items: center;
    gap: 14px;
    min-width: 320px;
    max-width: min(420px, calc(100vw - 32px));
    padding: 16px 20px;
    border-radius: 18px;
    border: 1px solid rgba(255, 255, 255, 0.42);
    background: linear-gradient(135deg, #1e8f5c 0%, #2fab74 100%);
    color: #ffffff;
    box-shadow: 0 22px 46px rgba(23, 102, 68, 0.28);
    opacity: 0;
    visibility: hidden;
    transform: translate3d(0, -16px, 0);
    transition: opacity 0.28s ease, transform 0.28s ease, visibility 0.28s ease;
    z-index: 9999;
    pointer-events: none;
}

.app-toast.is-visible {
    opacity: 1;
    visibility: visible;
    transform: translate3d(0, 0, 0);
}

.toast-accent {
    flex: 0 0 auto;
    width: 14px;
    height: 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.92);
    box-shadow: 0 0 0 6px rgba(255, 255, 255, 0.16);
}

.toast-text {
    font-size: 18px;
    font-weight: 700;
    line-height: 1.35;
    letter-spacing: 0.01em;
}

.container-admin {
    max-width: 1560px;
    margin: 0 auto;
    background: var(--surface);
    backdrop-filter: blur(18px);
    border: 1px solid rgba(255, 255, 255, 0.65);
    border-radius: 28px;
    box-shadow: var(--shadow);
    overflow: hidden;
}

.page-header {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 18px 28px;
    color: #ffffff;
    background: linear-gradient(135deg, #14324b 0%, #0f6c8c 58%, #2f9f7c 100%);
}

.page-header::after {
    content: '';
    position: absolute;
    inset: 0;
    background:
        linear-gradient(90deg, rgba(255, 255, 255, 0.08) 1px, transparent 1px),
        linear-gradient(rgba(255, 255, 255, 0.08) 1px, transparent 1px);
    background-size: 22px 22px;
    opacity: 0.16;
    pointer-events: none;
}

.page-title,
.header-actions {
    position: relative;
    z-index: 1;
}

.page-header .eyebrow {
    display: none;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 5px 10px;
    margin-bottom: 8px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.18);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.page-header h1,
.hero-panel h2,
.section-title {
    font-family: 'Times New Roman', Times, serif;
    color: var(--heading);
}

.page-header h1 {
    color: #ffffff;
    font-size: 0;
    line-height: 1;
    margin-bottom: 10px;
}

.page-header h1::after {
    content: 'Billing System';
    display: block;
    font-size: 28px;
    line-height: 1.05;
}

.page-header p {
    max-width: none;
    color: rgba(255, 255, 255, 0.86);
    font-size: 13px;
    line-height: 1.3;
}

.header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    flex-wrap: wrap;
}

.mode-badge,
.live-pill,
.section-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.mode-badge {
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.24);
    color: #ffffff;
}

.live-pill {
    background: rgba(15, 108, 140, 0.1);
    border: 1px solid rgba(15, 108, 140, 0.14);
    color: var(--brand);
}

.live-pill.subtle {
    background: rgba(16, 40, 61, 0.05);
    border-color: rgba(16, 40, 61, 0.08);
    color: var(--text-soft);
}

.section-chip {
    background: rgba(15, 108, 140, 0.08);
    border: 1px solid rgba(15, 108, 140, 0.12);
    color: var(--brand);
}

.section-chip--warm {
    background: rgba(184, 120, 10, 0.1);
    border-color: rgba(184, 120, 10, 0.14);
    color: var(--warm);
}

.content {
    padding: 22px 28px 28px;
}

.hero-strip {
    display: block;
    margin-bottom: 22px;
}

.hero-panel,
.section-card,
.barcode-section,
.manual-add-section,
.payment-section,
.summary-section {
    background: var(--surface-solid);
    border: 1px solid var(--border);
    border-radius: 24px;
    box-shadow: var(--shadow-soft);
}

.hero-panel {
    padding: 0;
    border: none;
    background: transparent;
    box-shadow: none;
}

.hero-panel.primary {
    display: none;
}

.hero-panel h2 {
    font-size: 30px;
    line-height: 1.16;
    margin-bottom: 10px;
}

.hero-panel p {
    max-width: 620px;
    color: var(--text-soft);
    font-size: 15px;
    line-height: 1.75;
}

.quick-tags {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.quick-tag {
    padding: 10px 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.92);
    border: 1px solid var(--border);
    color: var(--heading);
    font-size: 13px;
    font-weight: 700;
}

.hero-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}

.hero-stat {
    min-height: 92px;
    padding: 14px 22px;
    border-radius: 20px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #ffffff 0%, #f6fbfe 100%);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.hero-stat--accent {
    background: linear-gradient(135deg, rgba(15, 108, 140, 0.08) 0%, rgba(27, 138, 90, 0.08) 100%);
}

.stat-label {
    color: var(--text-soft);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
    color: var(--heading);
    line-height: 1.15;
}

.stat-value.stat-compact {
    font-size: 18px;
}

.stat-value.currency {
    color: var(--brand);
}

.content-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) 380px;
    gap: 24px;
    align-items: start;
}

.main-column,
.side-column {
    display: grid;
    gap: 22px;
}

.section-card,
.barcode-section,
.manual-add-section,
.payment-section,
.summary-section {
    padding: 24px;
}

.section-card--table {
    padding-bottom: 20px;
}

.barcode-section {
    background: linear-gradient(135deg, #eef8ff 0%, #ffffff 100%);
    border-color: #bedced;
}

.manual-add-section {
    background: linear-gradient(135deg, #fff8e8 0%, #ffffff 100%);
    border-color: #efd9ac;
}

.payment-section {
    position: sticky;
    top: 24px;
    background: linear-gradient(135deg, #effaf4 0%, #ffffff 100%);
    border-color: #cbe7d8;
}

.summary-section {
    background: linear-gradient(135deg, #f7fbff 0%, #ffffff 100%);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 18px;
}

.section-title-group {
    min-width: 0;
}

.section-kicker {
    display: inline-block;
    margin-bottom: 8px;
    color: var(--brand);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.section-title {
    font-size: 25px;
    line-height: 1.15;
    margin-bottom: 6px;
}

.customer-section > .section-title,
.scanner-section > .section-title,
.manual-section > .section-title,
.items-section > .section-title,
.payment-section > .section-title,
.summary-section > .section-title {
    font-size: 0;
    line-height: 1;
    margin-bottom: 20px;
}

.customer-section > .section-title::after,
.scanner-section > .section-title::after,
.manual-section > .section-title::after,
.items-section > .section-title::after,
.payment-section > .section-title::after,
.summary-section > .section-title::after {
    display: block;
    font-size: 25px;
    line-height: 1.15;
}

.customer-section > .section-title::after {
    content: 'Customer Details';
}

.scanner-section > .section-title::after {
    content: 'Barcode Scanner';
}

.manual-section > .section-title::after {
    content: 'Manual Add';
}

.items-section > .section-title::after {
    content: 'Bill Items';
}

.payment-section > .section-title::after {
    content: 'Payment Information';
}

.summary-section > .section-title::after {
    content: 'Bill Summary';
}

.section-meta {
    color: var(--text-soft);
    font-size: 14px;
    line-height: 1.7;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 18px;
}

.form-group {
    margin: 0;
}

.form-group label {
    display: block;
    margin-bottom: 10px;
    color: #5c7287;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.form-group input,
.form-group select,
.form-group textarea,
input[type=text],
input[type=tel],
input[type=number],
select {
    width: 100%;
    min-height: 52px;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid var(--border-strong);
    background: #fbfdff;
    color: var(--text);
    font-size: 15px;
    font-family: 'Times New Roman', Times, serif;
    transition: border-color 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.8);
}

.form-group input::placeholder,
input::placeholder {
    color: #96a8b7;
}

.form-group input:focus,
.form-group select:focus,
input:focus,
select:focus {
    outline: none;
    border-color: var(--brand);
    background: #ffffff;
    box-shadow: 0 0 0 4px rgba(15, 108, 140, 0.12);
}

.operation-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.barcode-input {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 14px;
    align-items: end;
}

.manual-add-section .barcode-input {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
}

.scanner-note,
.side-note,
.table-note {
    color: var(--text-soft);
    font-size: 14px;
    line-height: 1.65;
}

.scanner-note {
    margin-top: 12px;
}

.table-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
}

.table-shell {
    border: 1px solid var(--border);
    border-radius: 20px;
    overflow: hidden;
    background: #ffffff;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 980px;
    border-collapse: separate;
    border-spacing: 0;
    margin: 0;
    box-shadow: none;
}

th {
    padding: 16px 14px;
    background: linear-gradient(180deg, #17324d 0%, #1f4769 100%);
    color: #f8fbff;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

td {
    padding: 15px 14px;
    border-bottom: 1px solid #e6eef5;
    color: var(--text);
    font-size: 14px;
    vertical-align: middle;
}

tbody tr:nth-child(even) {
    background: #fbfdff;
}

tbody tr:hover {
    background: #f1f8fd;
}

tbody tr:last-child td {
    border-bottom: none;
}

.right {
    text-align: right;
}

.qtyInput,
.priceInput {
    width: 100% !important;
    min-height: 44px !important;
    padding: 10px 12px !important;
    border-radius: 12px !important;
    border: 1px solid var(--border-strong) !important;
    background: #ffffff !important;
    color: var(--text) !important;
    box-shadow: none !important;
}

.btn {
    min-height: 52px;
    padding: 13px 20px;
    border: none;
    border-radius: 14px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-family: 'Times New Roman', Times, serif;
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease, color 0.25s ease, border-color 0.25s ease;
}

.btn:hover {
    transform: translateY(-1px);
}

.btn-primary {
    background: linear-gradient(135deg, #0f6c8c 0%, #1b8388 100%);
    color: #ffffff;
    box-shadow: 0 14px 24px rgba(15, 108, 140, 0.2);
}

.btn-success {
    background: linear-gradient(135deg, #1b8a5a 0%, #31a36f 100%);
    color: #ffffff;
    box-shadow: 0 14px 24px rgba(27, 138, 90, 0.18);
}

.btn-ghost {
    background: #ffffff;
    border: 1px solid var(--border-strong);
    color: var(--heading);
    box-shadow: none;
}

.btn-ghost:hover {
    background: #f5f9fc;
    color: var(--heading);
}

.btn-back {
    min-height: 38px;
    background: rgba(255, 255, 255, 0.12);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.28);
    box-shadow: none;
    font-size: 0;
}

.btn-back:hover {
    background: rgba(255, 255, 255, 0.2);
}

.btn-back::after {
    content: 'Back to Dashboard';
    font-size: 14px;
}

#btnScan,
#btnAddManual,
#btnSavePrint,
#btnSave,
#btnSavedBills {
    font-size: 0;
}

#btnScan::after,
#btnAddManual::after,
#btnSavePrint::after,
#btnSave::after,
#btnSavedBills::after {
    font-size: 14px;
}

#btnScan::after {
    content: 'Add to Bill';
}

#btnAddManual::after {
    content: 'Add Item';
}

#btnSavePrint::after {
    content: 'Save and Print';
}

#btnSave::after {
    content: 'Save Bill';
}

#btnSavedBills::after {
    content: 'Saved Bills';
}

.remove-btn {
    min-height: 40px;
    padding: 8px 12px;
    border-radius: 12px;
    border: 1px solid #efc2b3;
    background: #fff4f1;
    color: var(--danger);
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
}

.remove-btn:hover {
    background: var(--danger);
    color: #ffffff;
    border-color: var(--danger);
}

.summary-list {
    display: grid;
    gap: 12px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin: 0;
    padding: 15px 16px;
    border-radius: 16px;
    border: 1px solid #e6eef5;
    background: #f8fbfd;
    font-size: 15px;
}

.summary-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-top: 16px;
    padding: 18px 20px;
    border: none;
    border-radius: 20px;
    background: linear-gradient(135deg, #14324b 0%, #0f6c8c 100%);
    color: #ffffff;
    box-shadow: 0 18px 32px rgba(15, 108, 140, 0.18);
    font-size: 19px;
    font-weight: 700;
}

.summary-total strong {
    font-size: 28px;
}

.side-note {
    margin-top: 18px;
    padding: 15px 16px;
    border-radius: 16px;
    border: 1px dashed var(--border-strong);
    background: rgba(255, 255, 255, 0.78);
}

.action-panel {
    background: linear-gradient(180deg, #ffffff 0%, #f9fbfd 100%);
}

.action-buttons {
    display: grid;
    gap: 12px;
}

.action-buttons .btn {
    width: 100%;
}

.action-panel {
    padding: 24px;
    background: linear-gradient(180deg, #ffffff 0%, #f9fbfd 100%);
    border: 1px solid var(--border);
    border-radius: 24px;
    box-shadow: var(--shadow-soft);
}

.action-panel::before {
    content: 'Complete Billing';
    display: block;
    margin-bottom: 16px;
    font-family: 'Times New Roman', Times, serif;
    font-size: 25px;
    line-height: 1.15;
    color: var(--heading);
}

.muted {
    color: var(--text-soft);
    font-size: 13px;
}

.small {
    font-size: 13px;
}

img.barcode-img {
    width: 100%;
    height: 22px;
    object-fit: contain;
    filter: grayscale(100%) contrast(200%);
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

@media (max-width: 1240px) {
    .content-layout {
        grid-template-columns: 1fr;
    }

    .payment-section {
        position: static;
    }
}

@media (max-width: 1080px) {
    .hero-strip,
    .operation-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 820px) {
    body {
        padding: 14px;
    }

    .container-admin {
        border-radius: 22px;
    }

    .page-header,
    .content {
        padding: 18px 16px;
    }

    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }

    .page-header h1 {
        font-size: 0;
    }

    .page-header h1::after {
        font-size: 24px;
    }

    .hero-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .barcode-input,
    .manual-add-section .barcode-input,
    .table-meta {
        display: grid;
        grid-template-columns: 1fr;
    }

    .section-header {
        flex-direction: column;
        align-items: flex-start;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 560px) {
    .hero-stats {
        grid-template-columns: 1fr;
    }

    .hero-panel,
    .section-card,
    .barcode-section,
    .manual-add-section,
    .payment-section,
    .summary-section {
        padding: 20px;
    }

    .summary-total {
        flex-direction: column;
        align-items: flex-start;
    }

    .summary-total strong {
        font-size: 24px;
    }
}

@media print {
    body {
        background: #ffffff;
        padding: 0;
    }

    .container-admin {
        background: #ffffff;
        border: none;
        border-radius: 0;
        box-shadow: none;
    }

    .hero-strip,
    .header-actions,
    .barcode-section,
    .manual-add-section,
    .action-panel,
    .action-buttons {
        display: none !important;
    }

    .page-header,
    .content {
        padding: 0 0 14px;
    }

    .content {
        display: block;
    }

    .page-header {
        background: #ffffff;
        color: #000000;
    }

    .page-header h1,
    .page-header p {
        color: #000000;
    }

    .page-header h1::after {
        color: #000000;
    }

    .content-layout {
        display: block;
    }

    .payment-section,
    .summary-section,
    .section-card {
        page-break-inside: avoid;
        box-shadow: none;
    }

    .app-toast {
        display: none !important;
    }
}
</style>
</head>
<body>

<div id="appToast" class="app-toast" role="status" aria-live="polite" aria-atomic="true">
    <span class="toast-accent" aria-hidden="true"></span>
    <span id="appToastMessage" class="toast-text">Bill saved successfully.</span>
</div>

<div class="container-admin">
    <div class="page-header">
        <div class="page-title">
            <span class="eyebrow">Mahinzo Billing Console</span>
            <h1>🧾 Billing System</h1>
            <p><?= htmlspecialchars($billing_mode_note) ?></p>
        </div>
        <div class="header-actions">
            <span class="mode-badge"><?= htmlspecialchars($billing_mode_label) ?></span>
            <a href="<?php echo BASE_PATH; ?>payment_management/dashboard.php" class="btn btn-back">← Back to Dashboard</a>
        </div>
    </div>

    <div class="content">
        <div class="hero-strip">
            <div class="hero-panel">
                <div class="hero-stats">
                    <div class="hero-stat">
                        <span class="stat-label">Bill Mode</span>
                        <strong class="stat-value stat-compact"><?= htmlspecialchars($billing_mode_label) ?></strong>
                    </div>
                    <div class="hero-stat">
                        <span class="stat-label">Bill Number</span>
                        <strong class="stat-value stat-compact" id="billNumberBadge"><?= htmlspecialchars($bill_no) ?></strong>
                    </div>
                    <div class="hero-stat">
                        <span class="stat-label">Line Items</span>
                        <strong class="stat-value" id="itemCountDisplay">0</strong>
                    </div>
                    <div class="hero-stat hero-stat--accent">
                        <span class="stat-label">Current Total</span>
                        <strong class="stat-value currency" id="heroTotalDisplay">₹ 0.00</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-layout">
            <div class="main-column">

    <!-- CUSTOMER DETAILS -->
    <div class="section-card customer-section">
        <div class="section-title">👤 Customer Details</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Customer Name</label>
                <input type="text" id="customer_name" value="<?= htmlspecialchars($editBill['customer_name'] ?? '') ?>" placeholder="Customer name">
            </div>
            <div class="form-group">
                <label>Phone</label>
                <input type="tel" id="customer_phone" value="<?= htmlspecialchars($editBill['customer_phone'] ?? '') ?>" placeholder="Phone">
            </div>
            <div class="form-group">
                <label>Address</label>
                <input type="text" id="customer_address" value="<?= htmlspecialchars($editBill['customer_address'] ?? '') ?>" placeholder="Address">
            </div>
            <div class="form-group">
                <label>Bill No</label>
                <input type="text" id="bill_no" value="<?= htmlspecialchars($bill_no) ?>">
            </div>
        </div>
    </div>

    <!-- BARCODE SCANNING -->
    <div class="barcode-section scanner-section">
        <div class="section-title">📱 Barcode Scanner</div>
        <div class="barcode-input">
            <div class="form-group">
                <label>Scan Barcode</label>
                <input type="text" id="barcode_input" placeholder="Scan or type barcode and press Enter">
            </div>
            <button class="btn btn-primary" id="btnScan">Add Item</button>
        </div>
        <div class="muted" style="margin-top:10px">💡 Scan the product barcode. If barcode is missing, use the manual add section below.</div>
    </div>

    <!-- MANUAL ADD -->
    <div class="manual-add-section manual-section">
        <div class="section-title">✍️ Add Manually</div>
        <div class="barcode-input">
            <div class="form-group">
                <label>Select Product</label>
                <select id="product_select">
                    <option value="">Select product...</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Select Batch/Variant</label>
                <select id="batch_select">
                    <option value="">Select batch/variant...</option>
                </select>
            </div>
            <button id="btnAddManual" class="btn btn-success">Add Item</button>
        </div>
    </div>

    <!-- BILLING ITEMS -->
    <div class="section-card items-section">
        <div class="live-pill subtle" id="unitCountDisplay" style="margin-bottom: 16px;">0 Units</div>
        <div class="section-title">🛒 Bill Items</div>
        <table id="itemsTable" aria-describedby="itemsDesc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Shop</th>
                    <th>Product</th>
                    <th>Variant</th>
                    <th>Batch</th>
                    <th>Qty</th>
                    <th>MRP</th>
                    <th>Price</th>
                    <th>Subtotal</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                <tr id="noItemsRow"><td colspan="10" class="muted" style="text-align:center">No items added.</td></tr>
            </tbody>
        </table>
    </div>

            </div>

            <aside class="side-column">

    <!-- PAYMENT METHOD -->
    <div class="payment-section">
        <div class="live-pill" id="paymentMethodDisplay" style="margin-bottom: 16px;">Cash</div>
        <div class="section-title">💳 Payment Information</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Payment Method</label>
                <select id="payment_method">
                    <option value="cash">Cash</option>
                    <option value="upi">UPI</option>
                    <option value="card">Card (Debit/Credit)</option>
                    <option value="netbanking">NetBanking</option>
                    <option value="wallet">Wallet</option>
                </select>
            </div>
            <div class="form-group">
                <label>Transaction / Ref No</label>
                <input type="text" id="payment_ref" placeholder="Transaction or reference number">
            </div>
        </div>
    </div>

    <!-- SUMMARY -->
    <div class="summary-section">
        <div class="section-title">💰 Bill Summary</div>
        <div class="summary-row">
            <span class="muted">Sub Total:</span>
            <strong id="subTotalDisplay">₹ 0.00</strong>
        </div>
        <div class="summary-row">
            <span class="muted">Discount:</span>
            <strong id="discountDisplay">₹ 0.00</strong>
        </div>
        <div class="summary-row">
            <span class="muted">GST (%):</span>
            <strong id="gstPercentDisplay">0%</strong>
        </div>
        <div class="summary-row">
            <span class="muted">GST Amount:</span>
            <strong id="gstAmountDisplay">₹ 0.00</strong>
        </div>
        <div class="summary-total">
            <span>Grand Total:</span>
            <strong id="totalDisplay">₹ 0.00</strong>
        </div>
    </div>

    <!-- ACTION BUTTONS -->
    <div class="action-buttons action-panel">
        <button id="btnSavePrint" class="btn btn-success">💾 Save & Print</button>
        <button id="btnSave" class="btn btn-primary">💾 Save Bill</button>
        <button id="btnSavedBills" class="btn btn-ghost">📋 Saved Bills</button>
    </div>

            </aside>
        </div>
    </div>
</div>

<script>
(function(){
    // State
    window.items = [];
let items = window.items;
 // each item: {id:variant_id, product_id, product_name, variant_name, batch_no, qty, price, barcode}
    const itemsBody = document.getElementById('itemsBody');
    const noItemsRow = document.getElementById('noItemsRow');

    // Elements
    const barcodeInput = document.getElementById('barcode_input');
    const btnScan = document.getElementById('btnScan');
    const productSelect = document.getElementById('product_select');
    const batchSelect = document.getElementById('batch_select');
    const btnAddManual = document.getElementById('btnAddManual');
    const subTotalDisplay = document.getElementById('subTotalDisplay');
    const totalDisplay = document.getElementById('totalDisplay');
    const discountDisplay = document.getElementById('discountDisplay');
    const gstPercentDisplay = document.getElementById('gstPercentDisplay');
    const gstAmountDisplay = document.getElementById('gstAmountDisplay');
    const btnSave = document.getElementById('btnSave');
    const btnSavePrint = document.getElementById('btnSavePrint');
    const btnSavedBills = document.getElementById('btnSavedBills');
    const paymentMethodDisplay = document.getElementById('paymentMethodDisplay');
    const itemCountDisplay = document.getElementById('itemCountDisplay');
    const unitCountDisplay = document.getElementById('unitCountDisplay');
    const heroTotalDisplay = document.getElementById('heroTotalDisplay');
    const paymentMethod = document.getElementById('payment_method');
    const billNoInput = document.getElementById('bill_no');
    const billNumberBadge = document.getElementById('billNumberBadge');
    const appToast = document.getElementById('appToast');
    const appToastMessage = document.getElementById('appToastMessage');
    let toastTimer = null;

    // Helpers
    function formatCurrency(n){
        n = parseFloat(n) || 0;
        return '₹ ' + n.toFixed(2);
    }

    function formatQuantity(n) {
        const value = parseFloat(n) || 0;
        if (Number.isInteger(value)) {
            return String(value);
        }
        return value.toFixed(3).replace(/\.?0+$/, '');
    }

    function showToast(message) {
        if (!appToast || !appToastMessage) {
            return;
        }

        appToastMessage.textContent = message;
        appToast.classList.add('is-visible');

        if (toastTimer) {
            clearTimeout(toastTimer);
        }

        toastTimer = setTimeout(function() {
            appToast.classList.remove('is-visible');
        }, 3200);
    }

    function syncUiState(totalAmount) {
        if (itemCountDisplay) {
            itemCountDisplay.textContent = String(items.length);
        }

        if (unitCountDisplay) {
            const totalUnits = items.reduce((sum, it) => sum + (parseFloat(it.qty) || 0), 0);
            unitCountDisplay.textContent = formatQuantity(totalUnits) + ' Units';
        }

        if (paymentMethodDisplay && paymentMethod) {
            const selected = paymentMethod.options[paymentMethod.selectedIndex];
            paymentMethodDisplay.textContent = selected ? selected.text : 'Payment';
        }

        if (billNumberBadge && billNoInput) {
            billNumberBadge.textContent = billNoInput.value.trim() || 'Draft';
        }

        if (heroTotalDisplay) {
            heroTotalDisplay.textContent = typeof totalAmount === 'number'
                ? formatCurrency(totalAmount)
                : totalDisplay.textContent;
        }
    }

   // ------------------------------
// CALCULATE TOTALS
// ------------------------------
function recalc() {
    let sub = 0;
    let totalDiscount = 0;
    let totalGstAmount = 0;
    let totalSelling = 0;

    items.forEach(it => {
        const qty = parseFloat(it.qty) || 0;
        const price = parseFloat(it.price) || 0; // This is final_selling_price (already includes GST)
        const offerPrice = parseFloat(it.offer_price) || 0;
        const gstPercent = parseFloat(it.gst_percent) || 0;
        
        const line = price * qty;
        sub += line;
        
        // Calculate discount (offer_price * qty) - just for display
        totalDiscount += offerPrice * qty;
        
        // Use stored gst_amt from item - just for display
        const itemGstAmount = (parseFloat(it.gst_amt) || 0) * qty;
        totalGstAmount += itemGstAmount;
        
        // Track total selling price for weighted GST calculation
        totalSelling += (price - offerPrice) * qty;
    });

    // Calculate weighted average GST % based on actual item gst_percent values
    let avgGstPercent = 0;
    if (totalSelling > 0) {
        let weightedSum = 0;
        items.forEach(it => {
            const qty = parseFloat(it.qty) || 0;
            const price = parseFloat(it.price) || 0;
            const offerPrice = parseFloat(it.offer_price) || 0;
            const itemTotal = (price - offerPrice) * qty;
            const gstPercent = parseFloat(it.gst_percent) || 0;
            weightedSum += (itemTotal / totalSelling) * gstPercent;
        });
        avgGstPercent = weightedSum;
    }

    // Update displays - Discount and GST are just informational
    // Total = SubTotal (because final_selling_price already includes everything)
    subTotalDisplay.textContent = formatCurrency(sub);
    discountDisplay.textContent = formatCurrency(totalDiscount);
    gstPercentDisplay.textContent = avgGstPercent.toFixed(2) + '%';
    gstAmountDisplay.textContent = formatCurrency(totalGstAmount);
    
    // Total is same as subtotal (no calculation needed)
    totalDisplay.textContent = formatCurrency(sub);
    syncUiState(sub);
}

// ------------------------------
// RENDER ITEM TABLE
// ------------------------------
function renderItems() {
    itemsBody.innerHTML = '';

    if (items.length === 0) {
        itemsBody.appendChild(noItemsRow);
        syncUiState(0);
        return;
    }

    items.forEach((it, idx) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx + 1}</td>
            <td>${escapeHtml(it.shop_name || '')}</td>
            <td>${escapeHtml(it.product_name)}</td>
            <td>${escapeHtml(it.variant_name || '')}</td>
            <td>${escapeHtml(it.batch_no || '')}</td>

            <td>
                <input type="number" 
                       min="0.001" 
                       step="0.001" 
                       style="width:90px"
                       value="${it.qty}" 
                       data-idx="${idx}" 
                       class="qtyInput">
            </td>

            <td class="right">
                ${formatCurrency(it.mrp || 0)}
            </td>

            <td>
                <input type="number" 
                       step="0.01" 
                       style="width:110px" 
                       value="${it.price}" 
                       data-idx="${idx}" 
                       class="priceInput">
            </td>

            <td class="right">
                ${formatCurrency((parseFloat(it.price) || 0) * (parseFloat(it.qty) || 0))}
            </td>

            <td class="right">
                <button data-idx="${idx}" class="remove-btn">X</button>
            </td>
        `;
        itemsBody.appendChild(tr);
    });

    // ------------------------------
    // LIVE STOCK CHECK ON QTY CHANGE
    // ------------------------------
    document.querySelectorAll('.qtyInput').forEach(el => {
        el.addEventListener('change', function () {
            const idx = parseInt(this.dataset.idx);
            const newQty = parseFloat(this.value) || 0;

            // Update quantity and recalculate
            items[idx].qty = newQty;
            renderItems();
            recalc();
        });
    });

    // ------------------------------
    // PRICE CHANGE
    // ------------------------------
    document.querySelectorAll('.priceInput').forEach(el => {
        el.addEventListener('change', function () {
            const idx = parseInt(this.dataset.idx);
            items[idx].price = parseFloat(this.value) || 0;
            renderItems();
            recalc();
        });
    });

    // ------------------------------
    // REMOVE ITEM
    // ------------------------------
    document.querySelectorAll('.remove-btn').forEach(b => {
        b.addEventListener('click', function () {
            const idx = parseInt(this.dataset.idx);
            items.splice(idx, 1);
            renderItems();
            recalc();
        });
    });

    recalc();
}

// ------------------------------
// ESCAPE HTML
// ------------------------------
function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, function (m) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[m];
    });
}


    // Barcode add
    function addByBarcode(code){
        if (!code) return;
        fetch(window.location.pathname + '?fetchByBarcode=' + encodeURIComponent(code))
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    alert('Barcode not found. Try manual add.');
                    return;
                }
                const v = data.variant;
                // STOP if variant quantity = 0
if (parseFloat(v.quantity) <= 0) {
    alert("Out of Stock!\nThis product has 0 qty in inventory.");
    barcodeInput.value = '';
    return;
}

                // add to items (if existing variant exists, increment qty)
                const existing = items.find(it => it.variant_id == v.id);
                if (existing) {
                    existing.qty = parseFloat(existing.qty) + 1;
                } else {
                    items.push({
    variant_id: v.id,
    product_id: v.product_id,
    product_name: v.product_name,
    variant_name: v.variant_name || '',
    batch_no: v.batch_no || '',
    qty: 1,
    mrp: parseFloat(v.mrp) || 0,
    price: parseFloat(v.final_selling_price) || 0,
    barcode: v.barcode || '',
    shop_name: v.shop_name,
    category_name: v.category_name || '',
    offer_price: parseFloat(v.offer_price) || 0,
    gst_percent: parseFloat(v.gst_percent) || 0,
    gst_amt: parseFloat(v.gst_amt) || 0
});


                }
                barcodeInput.value = '';
                renderItems();
                recalc();
            }).catch(e=>{console.error(e); alert('Error fetching barcode');});
    }

    btnScan.addEventListener('click', function(){ addByBarcode(barcodeInput.value.trim()); });
    barcodeInput.addEventListener('keydown', function(e){
        if (e.key === 'Enter') {
            e.preventDefault();
            addByBarcode(barcodeInput.value.trim());
        }
    });

    // Manual add: when product changes, load batches
    productSelect.addEventListener('change', function(){
        const pid = this.value;
        batchSelect.innerHTML = '<option value="">Loading...</option>';
        if (!pid) { batchSelect.innerHTML = '<option value="">Select batch/variant...</option>'; return; }
        fetch(window.location.pathname + '?getBatches=1&product_id=' + encodeURIComponent(pid))
            .then(r=>r.json())
            .then(data=>{
                if (!data.ok) { batchSelect.innerHTML = '<option value="">No batches</option>'; return; }
                batchSelect.innerHTML = '<option value="">Select batch/variant...</option>';
                data.batches.forEach(b=>{
                    const opt = document.createElement('option');
                    opt.value = b.id;
                    opt.textContent = (b.variant_name ? b.variant_name+' - ' : '') + (b.batch_no ? 'Batch: '+b.batch_no+' - ' : '') + 'Qty:'+(b.quantity||0) + ' - ₹' + (parseFloat(b.selling_price||0)).toFixed(2);
                    opt.dataset.json = JSON.stringify(b);
                    batchSelect.appendChild(opt);
                });
            }).catch(e=>{ console.error(e); batchSelect.innerHTML = '<option value="">Error</option>'; });
    });

    btnAddManual.addEventListener('click', function(){
        const bid = batchSelect.value;
        if (!bid) { alert('Select a batch/variant to add'); return; }
        const opt = batchSelect.selectedOptions[0];
        if (!opt) return;
        const b = JSON.parse(opt.dataset.json);
        // STOP if batch quantity = 0
if (parseFloat(b.quantity) <= 0) {
    alert("Out of Stock!\nThis batch has 0 qty in inventory.");
    return;
}

        // if exists increment, else push
        const existing = items.find(it => it.variant_id == b.id);
        if (existing) {
            existing.qty = parseFloat(existing.qty) + 1;
        } else {
items.push({
    variant_id: b.id,
    product_id: b.product_id || productSelect.value,
    product_name: b.product_name || productSelect.selectedOptions[0].textContent,
    variant_name: b.variant_name || '',
    batch_no: b.batch_no || '',
    qty: 1,
    shop_name: b.shop_name || '',
    category_name: b.category_name || '',
    mrp: parseFloat(b.mrp) || 0,
    price: parseFloat(b.final_selling_price) || 0,
    barcode: b.barcode || '',
    offer_price: parseFloat(b.offer_price) || 0,
    gst_percent: parseFloat(b.gst_percent) || 0,
    gst_amt: parseFloat(b.gst_amt) || 0
});

        }
        renderItems(); recalc();
    });

    // Save
    function collectBillData(){
        const cust = {
            name: document.getElementById('customer_name').value.trim(),
            phone: document.getElementById('customer_phone').value.trim(),
            address: document.getElementById('customer_address').value.trim()
        };
        const bill_no = document.getElementById('bill_no').value.trim();
        const payment = {
            method: document.getElementById('payment_method').value,
            ref: document.getElementById('payment_ref').value.trim()
        };
        
        // Calculate totals from display
        const disc = parseFloat(discountDisplay.textContent.replace('₹', '').trim()) || 0;
        const gstAmt = parseFloat(gstAmountDisplay.textContent.replace('₹', '').trim()) || 0;
        const gstPct = parseFloat(gstPercentDisplay.textContent.replace('%', '').trim()) || 0;

      return {
    edit_bill_id: <?= $edit_bill_id ?>,   // ⭐ IMPORTANT FOR UPDATE
    bill_no,
    customer: cust,
    items: items,
    discount: disc,
    tax_percent: gstPct,
    tax_amount: gstAmt,
    payment
};

    }

    function saveBill(thenPrint){
    if (items.length === 0) { alert('Add at least one item'); return; }

    btnSave.disabled = true;
    btnSavePrint.disabled = true;

    const payload = collectBillData();

    fetch('save_bill.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(data => {
        btnSave.disabled = false;
        btnSavePrint.disabled = false;

        if (!data || !data.ok) {
            alert('Failed to save bill: ' + (data && data.error ? data.error : 'Unknown'));
            return;
        }

        if (thenPrint) {
            // DIRECT THERMAL PRINT
            window.location.href = '../order_management/escpos_print.php?bill_id=' + encodeURIComponent(data.bill_id);
            return;
        }

        // If normal Save
        showToast('Bill saved successfully. Bill ID: ' + data.bill_id);

        // reset form
        items = [];
        renderItems();
        recalc();
        document.getElementById('customer_name').value = '';
        document.getElementById('customer_phone').value = '';
        document.getElementById('customer_address').value = '';
        document.getElementById('bill_no').value = 'BILL-' + Math.floor(Date.now()/1000);
        syncUiState(0);
    })
    .catch(err => {
        console.error('Save bill error:', err);
        btnSave.disabled = false;
        btnSavePrint.disabled = false;
        alert('Error saving bill: ' + (err.message || err));
    });
}


    btnSave.addEventListener('click', function(){ saveBill(false); });
    btnSavePrint.addEventListener('click', function(){ saveBill(true); });

    btnSavedBills.addEventListener('click', function(){ window.location.href = 'bills.php'; });

    if (paymentMethod) {
        paymentMethod.addEventListener('change', function() {
            syncUiState();
        });
    }

    if (billNoInput) {
        billNoInput.addEventListener('input', function() {
            syncUiState();
        });
    }

    // LOAD EXISTING ITEMS IF EDIT MODE
<?php if (!empty($editItems)): ?>
items = <?= json_encode($editItems) ?>.map(it => ({
    variant_id: it.variant_id,
    product_id: it.product_id,
    product_name: it.product_name,
    variant_name: it.variant_name || '',
    batch_no: it.batch_no || '',
    qty: parseFloat(it.qty) || 1,
    mrp: parseFloat(it.mrp) || 0,
    price: parseFloat(it.price) || 0,
    barcode: it.barcode || '',
    shop_name: it.shop_name || '',
    category_name: it.category_name || '',
    offer_price: parseFloat(it.offer_price) || 0,
    gst_percent: parseFloat(it.gst_percent) || 0,
    gst_amt: parseFloat(it.gst_amt) || 0
}));
<?php endif; ?>


    // initial render
    renderItems();
    syncUiState(0);
})();
</script>
<script>
// Clear billing form after printing
function clearBillingForm() {

    // Customer fields
    document.getElementById("customer_name").value = "";
    document.getElementById("customer_phone").value = "";
    document.getElementById("customer_address").value = "";

    // Clear items
    const tbody = document.getElementById("itemsBody");
    if (tbody) {
        tbody.innerHTML = '<tr id="noItemsRow"><td colspan="10" class="muted" style="text-align:center">No items added.</td></tr>';
    }

    // Reset totals
    document.getElementById("subTotalDisplay").textContent = "₹ 0.00";
    document.getElementById("discountDisplay").textContent = "₹ 0.00";
    document.getElementById("gstPercentDisplay").textContent = "0%";
    document.getElementById("gstAmountDisplay").textContent = "₹ 0.00";
    document.getElementById("totalDisplay").textContent = "₹ 0.00";
    if (document.getElementById("heroTotalDisplay")) {
        document.getElementById("heroTotalDisplay").textContent = "₹ 0.00";
    }
    if (document.getElementById("itemCountDisplay")) {
        document.getElementById("itemCountDisplay").textContent = "0";
    }
    if (document.getElementById("unitCountDisplay")) {
        document.getElementById("unitCountDisplay").textContent = "0 Units";
    }
    if (document.getElementById("paymentMethodDisplay")) {
        document.getElementById("paymentMethodDisplay").textContent = "Cash";
    }
    if (document.getElementById("billNumberBadge") && document.getElementById("bill_no")) {
        document.getElementById("billNumberBadge").textContent = document.getElementById("bill_no").value.trim();
    }

    // Reset internal items array
    window.items = [];
}

// Auto-clear if redirected
if (window.location.search.includes("printed=1")) {
    clearBillingForm();
}
</script>

</body>
</html>
