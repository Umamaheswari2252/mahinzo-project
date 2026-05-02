<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }

    $conn = $pdo;
    $now = new DateTimeImmutable();
    $alerts = [];
    $stats = [
        'late_orders' => 0,
        'overdue_shipments' => 0,
        'avg_tat' => 0,
        'on_time_rate' => 0,
    ];

    $ordersSql = "
        SELECT
            o.id,
            o.order_number,
            o.customer_name,
            o.order_status,
            o.created_at,
            o.updated_at,
            o.assigned_at,
            o.shipped_at,
            o.out_for_delivery_at,
            o.delivered_at,
            o.expected_delivery_date,
            o.delivery_staff_id,
            COALESCE(NULLIF(o.delivery_staff_name, ''), ds.full_name) AS delivery_staff_name
        FROM orders o
        LEFT JOIN delivery_staff ds ON ds.id = o.delivery_staff_id
        WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          AND o.deleted_at IS NULL
          AND LOWER(COALESCE(o.order_status, '')) NOT IN ('delivered', 'cancelled', 'returned')
        ORDER BY o.created_at DESC
    ";
    $orders = $conn->query($ordersSql)->fetchAll(PDO::FETCH_ASSOC);

    foreach ($orders as $order) {
        $status = normalizeSlaStatus($order['order_status'] ?? '');
        $orderCreatedAt = createDateTime($order['created_at']);
        if (!$orderCreatedAt) {
            continue;
        }

        $orderNumber = buildSlaOrderNumber($order);
        $hoursSinceCreated = hoursBetween($orderCreatedAt, $now);
        $customerName = trim((string) ($order['customer_name'] ?? 'Customer'));

        if (in_array($status, ['pending', 'confirmed', 'processing', 'packed'], true) && $hoursSinceCreated > 24) {
            $delayHours = max(1, (int) round($hoursSinceCreated - 24));
            $severity = $delayHours >= 24 ? 'critical' : 'warning';
            $stats['late_orders']++;

            $alerts[] = buildSlaAlert([
                'id' => 'late-order-' . $order['id'],
                'order_id' => (int) $order['id'],
                'type' => 'late_order',
                'severity' => $severity,
                'title' => 'Order Processing Delayed',
                'subtitle' => 'Order #' . $orderNumber . ' • ' . $customerName,
                'time_elapsed' => formatTimeElapsed($hoursSinceCreated),
                'details' => [
                    detailItem('Order Date', formatDisplayDate($order['created_at'])),
                    detailItem('Current Status', formatStatusLabel($status)),
                    detailItem('Expected By', formatDisplayDate($orderCreatedAt->modify('+24 hours')->format('Y-m-d H:i:s'))),
                    detailItem('Delay', $delayHours . 'h', true),
                ],
            ]);
        }

        $shipmentReference = createDateTime($order['shipped_at'] ?: $order['updated_at'] ?: $order['created_at']);
        if (in_array($status, ['shipped', 'out_for_delivery'], true) && $shipmentReference) {
            $shipmentHours = hoursBetween($shipmentReference, $now);

            if ($status === 'shipped' && $shipmentHours > 72) {
                $delayHours = max(1, (int) round($shipmentHours - 72));
                $stats['overdue_shipments']++;

                $alerts[] = buildSlaAlert([
                    'id' => 'overdue-shipment-' . $order['id'],
                    'order_id' => (int) $order['id'],
                    'type' => 'overdue_shipment',
                    'severity' => $delayHours >= 24 ? 'critical' : 'warning',
                    'title' => 'Shipment Overdue',
                    'subtitle' => 'Order #' . $orderNumber . ' • ' . $customerName,
                    'time_elapsed' => formatTimeElapsed($shipmentHours),
                    'details' => [
                        detailItem('Shipped At', formatDisplayDate($shipmentReference->format('Y-m-d H:i:s'))),
                        detailItem('Current Status', formatStatusLabel($status)),
                        detailItem('Expected By', formatDisplayDate($shipmentReference->modify('+72 hours')->format('Y-m-d H:i:s'))),
                        detailItem('Delay', $delayHours . 'h', true),
                    ],
                ]);
            }

            $outForDeliveryReference = createDateTime($order['out_for_delivery_at'] ?: $order['shipped_at']);
            if ($status === 'out_for_delivery' && $outForDeliveryReference) {
                $deliveryHours = hoursBetween($outForDeliveryReference, $now);
                if ($deliveryHours > 12) {
                    $delayHours = max(1, (int) round($deliveryHours - 12));
                    $alerts[] = buildSlaAlert([
                        'id' => 'delivery-delay-' . $order['id'],
                        'order_id' => (int) $order['id'],
                        'type' => 'delivery_delay',
                        'severity' => $delayHours >= 12 ? 'critical' : 'warning',
                        'title' => 'Out-for-Delivery Delay',
                        'subtitle' => 'Order #' . $orderNumber . ' • ' . $customerName,
                        'time_elapsed' => formatTimeElapsed($deliveryHours),
                        'details' => [
                            detailItem('Out For Delivery', formatDisplayDate($outForDeliveryReference->format('Y-m-d H:i:s'))),
                            detailItem('Assigned Staff', (string) ($order['delivery_staff_name'] ?: 'Not assigned')),
                            detailItem('Current Status', formatStatusLabel($status)),
                            detailItem('Delay', $delayHours . 'h', true),
                        ],
                    ]);
                }
            }
        }

        $assignedReference = createDateTime($order['assigned_at']);
        if ($assignedReference && in_array($status, ['confirmed', 'processing', 'packed'], true)) {
            $assignedHours = hoursBetween($assignedReference, $now);
            if ($assignedHours > 12) {
                $delayHours = max(1, (int) round($assignedHours - 12));
                $alerts[] = buildSlaAlert([
                    'id' => 'assigned-stuck-' . $order['id'],
                    'order_id' => (int) $order['id'],
                    'type' => 'delivery_delay',
                    'severity' => $delayHours >= 12 ? 'critical' : 'warning',
                    'title' => 'Assigned Order Not Progressing',
                    'subtitle' => 'Order #' . $orderNumber . ' • ' . $customerName,
                    'time_elapsed' => formatTimeElapsed($assignedHours),
                    'details' => [
                        detailItem('Assigned At', formatDisplayDate($assignedReference->format('Y-m-d H:i:s'))),
                        detailItem('Assigned Staff', (string) ($order['delivery_staff_name'] ?: 'Unknown')),
                        detailItem('Current Status', formatStatusLabel($status)),
                        detailItem('Delay', $delayHours . 'h', true),
                    ],
                ]);
            }
        }
    }

    if (tableExists($conn, 'delivery_staff')) {
        $staffSql = "
            SELECT
                id,
                full_name,
                status,
                current_availability,
                current_assigned_orders_count,
                total_deliveries_completed,
                average_delivery_time_minutes,
                ontime_delivery_percentage,
                COALESCE(last_active_time, last_updated, created_date) AS activity_time
            FROM delivery_staff
            WHERE status IN ('Active', 'On Delivery')
            ORDER BY full_name ASC
        ";
        $staffRows = $conn->query($staffSql)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($staffRows as $staff) {
            $assignedOrders = (int) ($staff['current_assigned_orders_count'] ?? 0);
            $deliveryCount = (int) ($staff['total_deliveries_completed'] ?? 0);
            $avgMinutes = (int) ($staff['average_delivery_time_minutes'] ?? 0);
            $onTimePercent = (float) ($staff['ontime_delivery_percentage'] ?? 0);
            $issues = [];
            $severity = 'warning';
            $timerValue = '';

            if ($assignedOrders >= 5) {
                $issues[] = 'Too many active assignments';
                $severity = 'critical';
                $timerValue = $assignedOrders . ' active';
            } elseif ($assignedOrders >= 3) {
                $issues[] = 'High active assignment load';
                $timerValue = $assignedOrders . ' active';
            }

            if ($deliveryCount > 0 && $onTimePercent < 85) {
                $issues[] = 'On-time rate below target';
                if ($onTimePercent < 70) {
                    $severity = 'critical';
                }
                if ($timerValue === '') {
                    $timerValue = rtrim(rtrim(number_format($onTimePercent, 2), '0'), '.') . '%';
                }
            }

            if ($deliveryCount > 0 && $avgMinutes > 120) {
                $issues[] = 'Average delivery time is high';
                if ($avgMinutes > 180) {
                    $severity = 'critical';
                }
                if ($timerValue === '') {
                    $timerValue = $avgMinutes . ' min';
                }
            }

            if ($issues === []) {
                continue;
            }

            $alerts[] = buildSlaAlert([
                'id' => 'staff-performance-' . $staff['id'],
                'order_id' => null,
                'type' => 'staff_performance',
                'severity' => $severity,
                'title' => 'Staff Performance Needs Attention',
                'subtitle' => 'Delivery Staff • ' . ($staff['full_name'] ?: ('Staff #' . $staff['id'])),
                'time_elapsed' => $timerValue !== '' ? $timerValue : 'Review',
                'details' => [
                    detailItem('Status', (string) ($staff['status'] ?? 'Unknown')),
                    detailItem('Availability', (string) ($staff['current_availability'] ?? 'Unknown')),
                    detailItem('Assigned Orders', (string) $assignedOrders),
                    detailItem('On-Time Rate', $deliveryCount > 0 ? rtrim(rtrim(number_format($onTimePercent, 2), '0'), '.') . '%' : 'No history', $deliveryCount > 0 && $onTimePercent < 85),
                    detailItem('Avg Delivery Time', $deliveryCount > 0 ? $avgMinutes . ' min' : 'No history', $deliveryCount > 0 && $avgMinutes > 120),
                ],
            ]);
        }
    }

    $deliveredSql = "
        SELECT created_at, expected_delivery_date, delivered_at, updated_at
        FROM orders
        WHERE LOWER(COALESCE(order_status, '')) = 'delivered'
          AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ";
    $deliveredRows = $conn->query($deliveredSql)->fetchAll(PDO::FETCH_ASSOC);

    $totalTatHours = 0.0;
    $deliveredCount = 0;
    $onTimeCount = 0;

    foreach ($deliveredRows as $deliveredOrder) {
        $createdAt = createDateTime($deliveredOrder['created_at']);
        $deliveredAt = createDateTime($deliveredOrder['delivered_at'] ?: $deliveredOrder['updated_at']);

        if (!$createdAt || !$deliveredAt) {
            continue;
        }

        $tatHours = hoursBetween($createdAt, $deliveredAt);
        $totalTatHours += $tatHours;
        $deliveredCount++;

        if (!empty($deliveredOrder['expected_delivery_date'])) {
            $deadline = new DateTimeImmutable($deliveredOrder['expected_delivery_date'] . ' 23:59:59');
        } else {
            $deadline = $createdAt->modify('+72 hours');
        }

        if ($deliveredAt <= $deadline) {
            $onTimeCount++;
        }
    }

    if ($deliveredCount > 0) {
        $stats['avg_tat'] = (int) round($totalTatHours / $deliveredCount);
        $stats['on_time_rate'] = (int) round(($onTimeCount / $deliveredCount) * 100);
    }

    echo json_encode([
        'success' => true,
        'alerts' => $alerts,
        'stats' => $stats,
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => 'SLA data error: ' . $e->getMessage(),
    ]);
}

function tableExists(PDO $pdo, string $tableName): bool
{
    return (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($tableName))->fetchColumn();
}

function buildSlaAlert(array $alert): array
{
    $alert['details'] = array_values(array_filter($alert['details'] ?? []));
    return $alert;
}

function detailItem(string $label, string $value, bool $highlight = false): array
{
    return [
        'label' => $label,
        'value' => $value,
        'highlight' => $highlight,
    ];
}

function createDateTime(?string $value): ?DateTimeImmutable
{
    if ($value === null || trim($value) === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return null;
    }

    try {
        return new DateTimeImmutable($value);
    } catch (Exception $e) {
        return null;
    }
}

function hoursBetween(DateTimeImmutable $start, DateTimeImmutable $end): float
{
    return max(0, ($end->getTimestamp() - $start->getTimestamp()) / 3600);
}

function formatTimeElapsed(float $hours): string
{
    if ($hours < 24) {
        return round($hours) . 'h';
    }

    $days = floor($hours / 24);
    $remainHours = round($hours % 24);

    return $days . 'd ' . $remainHours . 'h';
}

function formatDisplayDate(?string $value): string
{
    $date = createDateTime($value);
    if (!$date) {
        return 'N/A';
    }

    return $date->format('M d, h:i A');
}

function normalizeSlaStatus(string $status): string
{
    return str_replace([' ', '-'], '_', strtolower(trim($status)));
}

function formatStatusLabel(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function buildSlaOrderNumber(array $order): string
{
    return mhnz_resolve_order_number(
        (int) ($order['id'] ?? 0),
        $order['created_at'] ?? null,
        $order['order_number'] ?? null
    );
}
