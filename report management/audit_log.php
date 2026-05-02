<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

$page_title = 'Audit Log';
require_once __DIR__ . '/../location/header.php';

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$action = $_GET['action'] ?? '';
$entity = $_GET['entity'] ?? '';
$user = $_GET['user'] ?? '';
$search = trim($_GET['search'] ?? '');

$sql = 'SELECT * FROM audit_log WHERE 1=1';
$params = [];

if ($from !== '') {
    $sql .= ' AND created_at >= :from';
    $params[':from'] = $from . ' 00:00:00';
}

if ($to !== '') {
    $sql .= ' AND created_at <= :to';
    $params[':to'] = $to . ' 23:59:59';
}

if ($action !== '') {
    $sql .= ' AND action = :action';
    $params[':action'] = $action;
}

if ($entity !== '') {
    $sql .= ' AND entity = :entity';
    $params[':entity'] = $entity;
}

if ($user !== '') {
    $sql .= ' AND user = :user';
    $params[':user'] = $user;
}

if ($search !== '') {
    $sql .= ' AND (
                details LIKE :search
                OR entity LIKE :search
                OR action LIKE :search
                OR user LIKE :search
            )';
    $params[':search'] = '%' . $search . '%';
}

$sql .= ' ORDER BY created_at DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$logCount = count($logs);
$createCount = 0;
$updateCount = 0;
$deleteCount = 0;

foreach ($logs as $log) {
    $normalizedAction = strtolower(trim((string)($log['action'] ?? '')));

    if (in_array($normalizedAction, ['create', 'add'], true)) {
        $createCount++;
    } elseif (in_array($normalizedAction, ['edit', 'update'], true)) {
        $updateCount++;
    } elseif ($normalizedAction === 'delete') {
        $deleteCount++;
    }
}

if (!function_exists('formatAuditDate')) {
    function formatAuditDate(?string $value): string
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

if (!function_exists('auditActionClass')) {
    function auditActionClass(?string $value): string
    {
        $actionValue = strtolower(trim((string)$value));

        if (in_array($actionValue, ['create', 'add'], true)) {
            return 'audit-badge create';
        }

        if (in_array($actionValue, ['edit', 'update'], true)) {
            return 'audit-badge update';
        }

        if ($actionValue === 'delete') {
            return 'audit-badge delete';
        }

        return 'audit-badge neutral';
    }
}
?>

<style>
.lm-wrapper {
    padding: 0 20px 30px;
    background: linear-gradient(180deg, #f4f7fb 0%, #eef3f9 100%);
}

.page-container {
    max-width: min(1520px, calc(100vw - 32px));
}

.audit-shell {
    padding: 10px 0 16px;
    color: #1f2937;
}

.audit-surface {
    border: 1px solid rgba(204, 214, 227, 0.9);
    border-radius: 34px;
    padding: 22px;
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.96) 0%, rgba(248, 250, 252, 0.98) 100%);
    box-shadow:
        0 24px 50px rgba(15, 23, 42, 0.08),
        inset 0 1px 0 rgba(255, 255, 255, 0.85);
}

.audit-page {
    display: grid;
    gap: 22px;
}

.audit-hero {
    border: 1px solid rgba(208, 174, 125, 0.42);
    border-radius: 28px;
    padding: 28px 30px;
    background:
        radial-gradient(circle at top left, rgba(255, 209, 155, 0.2), transparent 32%),
        linear-gradient(135deg, #fffdf8 0%, #fff6e8 52%, #eef4ff 100%);
    box-shadow: 0 24px 48px rgba(126, 95, 43, 0.12);
}

.audit-hero-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(280px, 0.95fr);
    gap: 24px;
    align-items: start;
}

.audit-kicker {
    display: inline-block;
    margin-bottom: 10px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.18em;
    color: #a35a06;
}

.audit-title {
    margin: 0;
    font-size: 40px;
    line-height: 1.08;
    color: #1e293b;
}

.audit-subtitle {
    margin: 12px 0 0;
    max-width: 760px;
    font-size: 18px;
    line-height: 1.65;
    color: #475569;
}

.audit-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 18px;
}

.audit-chip {
    display: inline-flex;
    align-items: center;
    padding: 9px 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(208, 174, 125, 0.45);
    color: #7c4a0d;
    font-size: 14px;
    box-shadow: 0 12px 24px rgba(145, 105, 50, 0.08);
}

.audit-hero-side,
.audit-toolbar,
.audit-card,
.audit-stat {
    border: 1px solid rgba(206, 218, 235, 0.92);
    background: rgba(255, 255, 255, 0.92);
    box-shadow: 0 18px 36px rgba(51, 65, 85, 0.08);
}

.audit-hero-side {
    border-radius: 22px;
    padding: 22px;
}

.audit-hero-side span {
    display: block;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #64748b;
}

.audit-hero-side strong {
    display: block;
    margin-top: 8px;
    font-size: 28px;
    color: #102a43;
}

.audit-hero-side small {
    display: block;
    margin-top: 8px;
    font-size: 14px;
    line-height: 1.5;
    color: #475569;
}

.audit-toolbar {
    border-radius: 24px;
    padding: 22px;
}

.audit-filter-form {
    display: grid;
    grid-template-columns: repeat(6, minmax(120px, 1fr)) auto;
    gap: 14px;
    align-items: end;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.filter-field label {
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #475569;
}

.filter-field input,
.filter-field select {
    height: 46px;
    border-radius: 15px;
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    padding: 0 14px;
    font-size: 15px;
    color: #1e293b;
    transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
}

.filter-field input:focus,
.filter-field select:focus {
    outline: none;
    border-color: #d97706;
    background: #ffffff;
    box-shadow: 0 0 0 4px rgba(217, 119, 6, 0.12);
}

.audit-toolbar-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.audit-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 46px;
    padding: 0 18px;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 15px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.audit-btn:hover {
    transform: translateY(-1px);
}

.audit-btn-primary {
    background: linear-gradient(135deg, #dc7f0f 0%, #b45309 100%);
    color: #ffffff;
    box-shadow: 0 16px 28px rgba(180, 83, 9, 0.2);
}

.audit-btn-secondary {
    background: #ffffff;
    color: #7c4a0d;
    border-color: #e3bf8d;
}

.audit-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
}

.audit-stat {
    border-radius: 22px;
    padding: 20px 22px;
}

.audit-stat span {
    display: block;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #64748b;
}

.audit-stat strong {
    display: block;
    margin-top: 8px;
    font-size: 28px;
    color: #102a43;
}

.audit-stat small {
    display: block;
    margin-top: 8px;
    font-size: 14px;
    color: #475569;
}

.audit-card {
    border-radius: 24px;
    padding: 24px;
}

.audit-card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 18px;
}

.audit-card-head h2 {
    margin: 0;
    font-size: 28px;
    color: #1e293b;
}

.audit-card-caption {
    display: inline-flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 999px;
    background: #f8fafc;
    border: 1px solid #dbe4ef;
    color: #475569;
    font-size: 14px;
}

.audit-table-shell {
    overflow-x: auto;
}

.audit-table {
    width: 100%;
    min-width: 940px;
    border-collapse: collapse;
}

.audit-table th,
.audit-table td {
    padding: 14px 12px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    vertical-align: top;
}

.audit-table th {
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #64748b;
    background: #f8fafc;
}

.audit-table td {
    font-size: 15px;
    color: #1f2937;
}

.audit-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 12px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
}

.audit-badge.create {
    background: #ecfdf3;
    color: #166534;
}

.audit-badge.update {
    background: #eff6ff;
    color: #1d4ed8;
}

.audit-badge.delete {
    background: #fef2f2;
    color: #b91c1c;
}

.audit-badge.neutral {
    background: #f8fafc;
    color: #475569;
}

.audit-entity {
    display: block;
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
    text-transform: capitalize;
}

.audit-meta {
    display: block;
    margin-top: 4px;
    font-size: 13px;
    color: #64748b;
}

.json-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 14px 16px;
    white-space: pre-wrap;
    font-family: Consolas, monospace;
    font-size: 13px;
    line-height: 1.6;
    color: #334155;
}

.empty-state {
    border: 1px dashed #cbd5e1;
    border-radius: 18px;
    padding: 28px;
    text-align: center;
    background: #f8fafc;
    color: #475569;
    font-size: 16px;
}

@media (max-width: 1180px) {
    .audit-hero-grid,
    .audit-filter-form {
        grid-template-columns: 1fr;
    }

    .audit-toolbar-actions {
        justify-content: flex-start;
    }
}

@media (max-width: 768px) {
    .page-container {
        max-width: calc(100vw - 20px);
    }

    .audit-surface {
        border-radius: 24px;
        padding: 16px;
    }

    .audit-shell {
        padding-top: 18px;
    }

    .audit-hero,
    .audit-toolbar,
    .audit-card,
    .audit-stat {
        border-radius: 20px;
        padding: 20px;
    }

    .audit-title {
        font-size: 32px;
    }

    .audit-subtitle {
        font-size: 16px;
    }

    .audit-toolbar-actions,
    .audit-btn {
        width: 100%;
    }
}
</style>

<div class="audit-shell">
    <div class="audit-surface">
    <div class="audit-page">
        <section class="audit-hero">
            <div class="audit-hero-grid">
                <div>
                    <div class="audit-kicker">System Monitoring</div>
                    <h1 class="audit-title">Audit Log</h1>
                    <p class="audit-subtitle">
                        Review system actions, operational edits, and deletion trails with a cleaner reporting view for admins.
                    </p>
                    <div class="audit-chip-row">
                        <span class="audit-chip">Showing latest <?= number_format($logCount) ?> records</span>
                        <span class="audit-chip">Searchable by action, entity, user, and date</span>
                    </div>
                </div>

                <div class="audit-hero-side">
                    <span>Last recorded activity</span>
                    <strong><?= $logCount > 0 ? htmlspecialchars(formatAuditDate($logs[0]['created_at'] ?? null)) : 'No entries' ?></strong>
                    <small>Audit entries are sorted with the most recent activity first.</small>
                </div>
            </div>
        </section>

        <section class="audit-toolbar">
            <form method="get" class="audit-filter-form">
                <div class="filter-field">
                    <label for="from">Date From</label>
                    <input type="date" name="from" id="from" value="<?= htmlspecialchars($from) ?>">
                </div>

                <div class="filter-field">
                    <label for="to">Date To</label>
                    <input type="date" name="to" id="to" value="<?= htmlspecialchars($to) ?>">
                </div>

                <div class="filter-field">
                    <label for="action">Action</label>
                    <select name="action" id="action">
                        <option value="">All</option>
                        <option value="create" <?= $action === 'create' ? 'selected' : '' ?>>Create</option>
                        <option value="add" <?= $action === 'add' ? 'selected' : '' ?>>Add</option>
                        <option value="edit" <?= $action === 'edit' ? 'selected' : '' ?>>Edit</option>
                        <option value="update" <?= $action === 'update' ? 'selected' : '' ?>>Update</option>
                        <option value="delete" <?= $action === 'delete' ? 'selected' : '' ?>>Delete</option>
                    </select>
                </div>

                <div class="filter-field">
                    <label for="entity">Entity</label>
                    <select name="entity" id="entity">
                        <option value="">All</option>
                        <option value="bill" <?= $entity === 'bill' ? 'selected' : '' ?>>Bill</option>
                        <option value="bill_item" <?= $entity === 'bill_item' ? 'selected' : '' ?>>Bill Item</option>
                        <option value="variant" <?= $entity === 'variant' ? 'selected' : '' ?>>Variant</option>
                        <option value="product" <?= $entity === 'product' ? 'selected' : '' ?>>Product</option>
                        <option value="category" <?= $entity === 'category' ? 'selected' : '' ?>>Category</option>
                        <option value="shop" <?= $entity === 'shop' ? 'selected' : '' ?>>Shop</option>
                    </select>
                </div>

                <div class="filter-field">
                    <label for="user">User</label>
                    <select name="user" id="user">
                        <option value="">All</option>
                        <option value="admin" <?= $user === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>

                <div class="filter-field">
                    <label for="search">Search</label>
                    <input type="text" name="search" id="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search details">
                </div>

                <div class="audit-toolbar-actions">
                    <button type="submit" class="audit-btn audit-btn-primary">Apply Filters</button>
                    <a href="<?php echo BASE_PATH; ?>report%20management/audit_log.php" class="audit-btn audit-btn-secondary">Clear Filters</a>
                </div>
            </form>
        </section>

        <section class="audit-stats">
            <article class="audit-stat">
                <span>Total Records</span>
                <strong><?= number_format($logCount) ?></strong>
                <small>Rows returned after current filters are applied.</small>
            </article>

            <article class="audit-stat">
                <span>Create / Add</span>
                <strong><?= number_format($createCount) ?></strong>
                <small>New records or entries created in this filtered view.</small>
            </article>

            <article class="audit-stat">
                <span>Edit / Update</span>
                <strong><?= number_format($updateCount) ?></strong>
                <small>Changes made to existing entities and records.</small>
            </article>

            <article class="audit-stat">
                <span>Delete</span>
                <strong><?= number_format($deleteCount) ?></strong>
                <small>Deletion activity available in the selected window.</small>
            </article>
        </section>

        <section class="audit-card">
            <div class="audit-card-head">
                <div>
                    <div class="audit-kicker">Activity Trail</div>
                    <h2>Recent Entries</h2>
                </div>
                <div class="audit-card-caption">Latest 300 records max</div>
            </div>

            <?php if (empty($logs)): ?>
                <div class="empty-state">No audit entries were found for the selected filters.</div>
            <?php else: ?>
                <div class="audit-table-shell">
                    <table class="audit-table">
                        <thead>
                            <tr>
                                <th style="width: 170px;">Date</th>
                                <th style="width: 150px;">Entity</th>
                                <th style="width: 130px;">Action</th>
                                <th style="width: 120px;">User</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <?php
                                $details = json_decode((string)($log['details'] ?? ''), true);
                                $prettyDetails = is_array($details) || is_object($details)
                                    ? json_encode($details, JSON_PRETTY_PRINT)
                                    : (string)($log['details'] ?? '');
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars(formatAuditDate($log['created_at'] ?? null)) ?></td>
                                    <td>
                                        <span class="audit-entity"><?= htmlspecialchars((string)($log['entity'] ?? 'unknown')) ?></span>
                                        <span class="audit-meta">Entity level activity</span>
                                    </td>
                                    <td>
                                        <span class="<?= auditActionClass($log['action'] ?? '') ?>">
                                            <?= htmlspecialchars((string)($log['action'] ?? 'unknown')) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars((string)($log['user'] ?? 'system')) ?></td>
                                    <td>
                                        <div class="json-box"><?= nl2br(htmlspecialchars($prettyDetails)) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
    </div>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
