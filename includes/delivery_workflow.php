<?php


if (!function_exists('send_delivery_otp_sms')) {
    $smsConfigPath = __DIR__ . '/../frontend/includes/sms_config.php';
    if (is_file($smsConfigPath)) {
        require_once $smsConfigPath;
    }
}
if (!function_exists('mhnz_normalize_order_status')) {
    function mhnz_normalize_order_status($status)
    {
        $normalized = strtolower(trim((string) $status));
        $normalized = str_replace(['-', ' '], '_', $normalized);

        $aliases = [
            '' => 'pending',
            'canceled' => 'cancelled',
            'assigned_for_delivery' => 'packed',
            'ready_for_delivery' => 'packed',
            'ready_to_dispatch' => 'packed',
            'delivery_in_progress' => 'out_for_delivery',
            'failed_delivery' => 'packed',
            'delivery_failed' => 'packed',
            'picked_up' => 'processing',
            'rto' => 'returned',
        ];

        return $aliases[$normalized] ?? $normalized;
    }
}

if (!function_exists('mhnz_normalize_delivery_status')) {
    function mhnz_normalize_delivery_status($status)
    {
        $normalized = strtolower(trim((string) $status));
        $normalized = str_replace(['-', '_'], ' ', $normalized);

        $aliases = [
            '' => 'Pending',
            'pending' => 'Pending',
            'assigned' => 'Assigned',
            'accepted' => 'Assigned',
            'out for delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'failed' => 'Failed',
            'failed delivery' => 'Failed',
            'returned' => 'Returned',
        ];

        return $aliases[$normalized] ?? ucwords($normalized);
    }
}

if (!function_exists('mhnz_format_order_stage_label')) {
    function mhnz_format_order_stage_label($stage)
    {
        $labels = [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'processing' => 'Processing',
            'packed' => 'Packed',
            'shipped' => 'Shipped',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'returned' => 'Returned',
        ];

        $stage = mhnz_normalize_order_status($stage);

        return $labels[$stage] ?? ucwords(str_replace('_', ' ', $stage));
    }
}

if (!function_exists('mhnz_resolve_assignment_order_status')) {
    function mhnz_resolve_assignment_order_status(array $order): string
    {
        $currentOrderStatus = mhnz_normalize_order_status($order['order_status'] ?? 'pending');

        if (!empty($order['shipped_at']) || in_array($currentOrderStatus, ['packed', 'shipped'], true)) {
            return 'packed';
        }

        return 'processing';
    }
}

if (!function_exists('mhnz_get_tracking_stage')) {
    function mhnz_get_tracking_stage(array $order)
    {
        $orderStatus = mhnz_normalize_order_status($order['order_status'] ?? ($order['status'] ?? 'pending'));
        $deliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');

        if ($orderStatus === 'cancelled') {
            return 'cancelled';
        }

        if ($orderStatus === 'returned' || $deliveryStatus === 'Returned') {
            return 'returned';
        }

        if ($orderStatus === 'delivered' || $deliveryStatus === 'Delivered') {
            return 'delivered';
        }

        if ($deliveryStatus === 'Out for Delivery' || in_array($orderStatus, ['out_for_delivery', 'shipped'], true)) {
            return 'out_for_delivery';
        }

        if ($orderStatus === 'packed' || $deliveryStatus === 'Assigned') {
            return 'processing';
        }

        if (in_array($orderStatus, ['processing', 'confirmed', 'pending'], true)) {
            return $orderStatus;
        }

        return 'pending';
    }
}

if (!function_exists('mhnz_get_customer_facing_order_status')) {
    function mhnz_get_customer_facing_order_status(array $order): array
    {
        $trackingStage = mhnz_get_tracking_stage($order);
        $rawOrderStatus = mhnz_normalize_order_status($order['order_status'] ?? ($order['status'] ?? 'pending'));
        $deliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');

        $displayStage = $trackingStage;
        if (in_array($rawOrderStatus, ['packed', 'shipped', 'out_for_delivery'], true) || $trackingStage === 'out_for_delivery') {
            $displayStage = 'shipped';
        } elseif ($trackingStage === 'pending') {
            $displayStage = 'confirmed';
        }

        $statusLabels = [
            'confirmed' => 'Confirmed',
            'processing' => 'Processing',
            'shipped' => 'Shipped',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'returned' => 'Returned',
        ];

        $statusColors = [
            'confirmed' => '#2196F3',
            'processing' => '#2563EB',
            'shipped' => '#00BCD4',
            'delivered' => '#4CAF50',
            'cancelled' => '#f44336',
            'returned' => '#6B7280',
        ];

        $exceptionMessage = '';
        $exceptionTone = '';
        if ($trackingStage === 'cancelled') {
            $exceptionMessage = 'This order was cancelled before delivery.';
            $exceptionTone = 'danger';
        } elseif ($trackingStage === 'returned') {
            $exceptionMessage = 'This order was returned after delivery handling.';
            $exceptionTone = 'neutral';
        } elseif ($deliveryStatus === 'Failed') {
            $exceptionMessage = 'A delivery attempt was unsuccessful. Our team will reschedule or contact you shortly.';
            $exceptionTone = 'warning';
        }

        $infoMessage = $deliveryStatus === 'Assigned'
            ? 'A delivery partner has been assigned and your order is queued for dispatch.'
            : '';

        return [
            'tracking_stage' => $trackingStage,
            'raw_order_status' => $rawOrderStatus,
            'display_stage' => $displayStage,
            'label' => $statusLabels[$displayStage] ?? mhnz_format_order_stage_label($trackingStage),
            'color' => $statusColors[$displayStage] ?? ($statusColors[$trackingStage] ?? '#999'),
            'delivery_status_label' => $deliveryStatus,
            'exception_message' => $exceptionMessage,
            'exception_tone' => $exceptionTone,
            'info_message' => $infoMessage,
        ];
    }
}

if (!function_exists('mhnz_is_terminal_order_stage')) {
    function mhnz_is_terminal_order_stage($stage)
    {
        $stage = mhnz_normalize_order_status($stage);

        return in_array($stage, ['delivered', 'cancelled', 'returned'], true);
    }
}

if (!function_exists('mhnz_is_order_assignable')) {
    function mhnz_is_order_assignable(array $order)
    {
        $stage = mhnz_get_tracking_stage($order);
        $deliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');

        if (in_array($stage, ['out_for_delivery', 'delivered', 'cancelled', 'returned'], true)) {
            return false;
        }

        return !in_array($deliveryStatus, ['Assigned', 'Out for Delivery', 'Delivered', 'Returned'], true);
    }
}

if (!function_exists('mhnz_staff_available_for_assignment')) {
    function mhnz_staff_available_for_assignment($status)
    {
        $status = strtolower(trim((string) $status));

        return in_array($status, ['active', 'on delivery'], true);
    }
}

if (!function_exists('mhnz_fetch_order')) {
    function mhnz_fetch_order(PDO $pdo, $orderId)
    {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $orderId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_fetch_staff')) {
    function mhnz_fetch_staff(PDO $pdo, $staffId)
    {
        $stmt = $pdo->prepare(
            "SELECT id, full_name, phone_primary, status, service_zone, city, area, pincode
             FROM delivery_staff
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->execute([(int) $staffId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_fetch_assignment_by_id')) {
    function mhnz_fetch_assignment_by_id(PDO $pdo, $assignmentId)
    {
        $stmt = $pdo->prepare('SELECT * FROM order_assignments WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $assignmentId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_fetch_active_assignment')) {
    function mhnz_fetch_active_assignment(PDO $pdo, $orderId, $staffId = null)
    {
        $query = 'SELECT * FROM order_assignments WHERE order_id = ? AND is_active = 1';
        $params = [(int) $orderId];

        if ($staffId !== null) {
            $query .= ' AND delivery_staff_id = ?';
            $params[] = (int) $staffId;
        }

        $query .= ' ORDER BY assigned_at DESC LIMIT 1';

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_reconcile_delivery_assignments')) {
    function mhnz_reconcile_delivery_assignments(PDO $pdo, $staffId = null, $orderId = null)
    {
        $query = "
            SELECT
                oa.order_id,
                oa.delivery_staff_id,
                oa.delivery_staff_name,
                oa.assigned_at,
                oa.accepted_at,
                o.order_status,
                o.delivery_status,
                o.shipped_at,
                o.delivery_staff_id AS order_delivery_staff_id,
                o.delivery_staff_name AS order_delivery_staff_name,
                o.delivery_assigned_at,
                o.assigned_at AS order_assigned_at
            FROM order_assignments oa
            JOIN orders o ON o.id = oa.order_id
            WHERE oa.is_active = 1
              AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
              AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Failed', 'Returned')
        ";
        $params = [];

        if ($staffId !== null) {
            $query .= ' AND oa.delivery_staff_id = ?';
            $params[] = (int) $staffId;
        }

        if ($orderId !== null) {
            $query .= ' AND oa.order_id = ?';
            $params[] = (int) $orderId;
        }

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            return 0;
        }

        $updated = 0;
        $updateStmt = $pdo->prepare(
            "UPDATE orders
             SET order_status = ?,
                 delivery_status = ?,
                 delivery_staff_id = ?,
                 delivery_staff_name = ?,
                 delivery_assigned_at = ?,
                 assigned_at = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );

        foreach ($rows as $row) {
            $currentOrderStatus = mhnz_normalize_order_status($row['order_status'] ?? 'pending');
            $currentDeliveryStatus = mhnz_normalize_delivery_status($row['delivery_status'] ?? 'Pending');
            $isOutForDelivery = $currentOrderStatus === 'out_for_delivery' || $currentDeliveryStatus === 'Out for Delivery';

            $targetOrderStatus = $isOutForDelivery
                ? 'out_for_delivery'
                : mhnz_resolve_assignment_order_status($row);
            $targetDeliveryStatus = $isOutForDelivery ? 'Out for Delivery' : 'Assigned';
            $assignedAt = $row['delivery_assigned_at'] ?: ($row['order_assigned_at'] ?: $row['assigned_at']);
            $needsUpdate =
                $currentOrderStatus !== $targetOrderStatus ||
                $currentDeliveryStatus !== $targetDeliveryStatus ||
                (int) ($row['order_delivery_staff_id'] ?? 0) !== (int) ($row['delivery_staff_id'] ?? 0) ||
                trim((string) ($row['order_delivery_staff_name'] ?? '')) !== trim((string) ($row['delivery_staff_name'] ?? '')) ||
                empty($row['delivery_assigned_at']) ||
                empty($row['order_assigned_at']);

            if (!$needsUpdate) {
                continue;
            }

            $updateStmt->execute([
                $targetOrderStatus,
                $targetDeliveryStatus,
                $row['delivery_staff_id'] !== null ? (int) $row['delivery_staff_id'] : null,
                $row['delivery_staff_name'],
                $assignedAt,
                $assignedAt,
                (int) $row['order_id'],
            ]);
            $updated++;
        }

        return $updated;
    }
}

if (!function_exists('mhnz_is_cod_order')) {
    function mhnz_is_cod_order(array $order)
    {
        $paymentMethod = strtoupper(trim((string) ($order['payment_method'] ?? '')));

        return !empty($order['is_cod']) || $paymentMethod === 'COD';
    }
}

if (!function_exists('mhnz_ensure_cod_collection_for_order')) {
    function mhnz_ensure_cod_collection_for_order(PDO $pdo, $orderId, $staffId = null, $note = '')
    {
        try {
            $order = mhnz_fetch_order($pdo, $orderId);
            if (!$order || !mhnz_is_cod_order($order)) {
                return false;
            }

            $existingStmt = $pdo->prepare('SELECT * FROM cod_collections WHERE order_id = ? LIMIT 1');
            $existingStmt->execute([(int) $orderId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $codAmount = (float) ($order['cod_collected_amount'] ?: ($order['total_amount'] ?? 0));
            $status = !empty($order['cod_collected']) ? 'Collected' : 'Pending';
            $collectedAmount = !empty($order['cod_collected']) ? $codAmount : ($existing['collected_amount'] ?? 0);
            $collectedDate = !empty($order['cod_collected_at']) ? $order['cod_collected_at'] : ($existing['collected_date'] ?? null);
            $resolvedStaffId = $staffId !== null ? (int) $staffId : (int) ($order['delivery_staff_id'] ?? 0);
            $notes = trim((string) $note);

            if ($existing) {
                $stmt = $pdo->prepare(
                    "UPDATE cod_collections
                     SET staff_id = ?,
                         cod_amount = ?,
                         collection_status = CASE
                             WHEN collection_status = 'Verified' THEN collection_status
                             ELSE ?
                         END,
                         collected_amount = CASE
                             WHEN ? > 0 THEN ?
                             ELSE collected_amount
                         END,
                         collected_date = CASE
                             WHEN ? IS NOT NULL THEN ?
                             ELSE collected_date
                         END,
                         notes = CASE
                             WHEN ? <> '' THEN ?
                             ELSE notes
                         END
                     WHERE order_id = ?"
                );
                $stmt->execute([
                    $resolvedStaffId ?: null,
                    $codAmount,
                    $status,
                    $collectedAmount,
                    $collectedAmount,
                    $collectedDate,
                    $collectedDate,
                    $notes,
                    $notes,
                    (int) $orderId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO cod_collections
                    (order_id, staff_id, cod_amount, collected_amount, collection_status, collected_date, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    (int) $orderId,
                    $resolvedStaffId ?: null,
                    $codAmount,
                    $collectedAmount,
                    $status,
                    $collectedDate,
                    $notes !== '' ? $notes : 'Auto-created from delivery workflow',
                ]);
            }

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mhnz_reconcile_cod_collections')) {
    function mhnz_reconcile_cod_collections(PDO $pdo)
    {
        try {
            $stmt = $pdo->query(
                "SELECT o.*
                 FROM orders o
                 LEFT JOIN cod_collections c ON c.order_id = o.id
                 WHERE c.id IS NULL
                   AND (o.is_cod = 1 OR UPPER(COALESCE(o.payment_method, '')) = 'COD')
                   AND o.delivery_status = 'Delivered'"
            );
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $count = 0;
            foreach ($orders as $order) {
                if (mhnz_ensure_cod_collection_for_order($pdo, (int) $order['id'], (int) ($order['delivery_staff_id'] ?? 0), 'Backfilled from delivery reconciliation')) {
                    $count++;
                }
            }

            return $count;
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('mhnz_refresh_staff_operational_snapshot')) {
    function mhnz_refresh_staff_operational_snapshot(PDO $pdo, $staffId)
    {
        try {
            $staffId = (int) $staffId;
            if ($staffId <= 0) {
                return;
            }

            $staffStmt = $pdo->prepare('SELECT status FROM delivery_staff WHERE id = ? LIMIT 1');
            $staffStmt->execute([$staffId]);
            $staff = $staffStmt->fetch(PDO::FETCH_ASSOC);
            if (!$staff) {
                return;
            }

            $openAssignmentsStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM order_assignments oa
                 JOIN orders o ON o.id = oa.order_id
                 WHERE oa.delivery_staff_id = ?
                   AND oa.is_active = 1
                   AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
                   AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Failed', 'Returned')"
            );
            $openAssignmentsStmt->execute([$staffId]);
            $activeCount = (int) $openAssignmentsStmt->fetchColumn();

            $performanceStmt = $pdo->prepare(
                "SELECT
                    SUM(CASE WHEN delivery_status = 'Delivered' THEN 1 ELSE 0 END) AS delivered_count,
                    SUM(CASE WHEN delivery_status IN ('Failed', 'Returned') THEN 1 ELSE 0 END) AS exception_count,
                    AVG(
                        CASE
                            WHEN delivery_status = 'Delivered'
                             AND assigned_at IS NOT NULL
                             AND COALESCE(delivered_at, delivery_completed_at) IS NOT NULL
                            THEN TIMESTAMPDIFF(MINUTE, assigned_at, COALESCE(delivered_at, delivery_completed_at))
                            ELSE NULL
                        END
                    ) AS avg_minutes
                 FROM orders
                 WHERE delivery_staff_id = ?"
            );
            $performanceStmt->execute([$staffId]);
            $performance = $performanceStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $currentStatus = (string) ($staff['status'] ?? 'Active');
            $protectedStatuses = ['Inactive', 'On Leave', 'Suspended', 'Blocked', 'Resigned'];
            $newStatus = in_array($currentStatus, $protectedStatuses, true)
                ? $currentStatus
                : ($activeCount > 0 ? 'On Delivery' : 'Active');
            $availability = $activeCount > 0 ? 'Busy' : 'Available';

            $updateStmt = $pdo->prepare(
                "UPDATE delivery_staff
                 SET status = ?,
                     current_availability = ?,
                     current_assigned_orders_count = ?,
                     total_deliveries_completed = ?,
                     cancelled_deliveries = ?,
                     average_delivery_time_minutes = ?,
                     last_active_time = CURRENT_TIMESTAMP,
                     last_updated = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );
            $updateStmt->execute([
                $newStatus,
                $availability,
                $activeCount,
                (int) ($performance['delivered_count'] ?? 0),
                (int) ($performance['exception_count'] ?? 0),
                (int) round((float) ($performance['avg_minutes'] ?? 0)),
                $staffId,
            ]);
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('mhnz_get_staff_open_assignment_count')) {
    function mhnz_get_staff_open_assignment_count(PDO $pdo, $staffId, $excludeOrderId = null)
    {
        $query = "
            SELECT COUNT(*)
            FROM order_assignments oa
            JOIN orders o ON o.id = oa.order_id
            WHERE oa.delivery_staff_id = ?
              AND oa.is_active = 1
              AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
              AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Returned')
        ";
        $params = [(int) $staffId];

        if ($excludeOrderId !== null) {
            $query .= ' AND oa.order_id <> ?';
            $params[] = (int) $excludeOrderId;
        }

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}

if (!function_exists('mhnz_record_order_note')) {
    function mhnz_record_order_note(PDO $pdo, $orderId, $note, $noteType = 'Internal', $createdBy = null, $createdByName = null)
    {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO order_notes
                (order_id, note_type, note, created_by, created_by_name, created_at)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
            );
            $stmt->execute([
                (int) $orderId,
                $noteType,
                trim((string) $note),
                $createdBy !== null ? (int) $createdBy : null,
                $createdByName,
            ]);
        } catch (PDOException $e) {
        }
    }
}

if (!function_exists('mhnz_record_order_timeline')) {
    function mhnz_record_order_timeline(PDO $pdo, $orderId, $eventType, $title, $description, $createdBy = null, $createdByName = null)
    {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO order_timeline
                (order_id, event_type, title, description, created_by, created_by_name, created_at)
                VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
            );
            $stmt->execute([
                (int) $orderId,
                $eventType,
                $title,
                $description,
                $createdBy !== null ? (int) $createdBy : null,
                $createdByName,
            ]);
        } catch (PDOException $e) {
        }
    }
}

if (!function_exists('mhnz_record_status_history')) {
    function mhnz_record_status_history(PDO $pdo, $orderId, $oldStatus, $newStatus, $reason = '', $note = '', $role = 'System', $changedBy = null, $changedByName = null)
    {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO order_status_history
                (order_id, old_status, new_status, changed_by, changed_by_name, changed_by_role, change_reason, change_notes, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
            );
            $stmt->execute([
                (int) $orderId,
                $oldStatus !== '' ? $oldStatus : null,
                $newStatus,
                $changedBy !== null ? (int) $changedBy : null,
                $changedByName,
                $role,
                $reason !== '' ? $reason : null,
                $note !== '' ? $note : null,
            ]);
        } catch (PDOException $e) {
        }
    }
}

if (!function_exists('mhnz_add_delivery_log')) {
    function mhnz_add_delivery_log(PDO $pdo, $orderId, $staffId, $status, $location = '')
    {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO delivery_logs (order_id, staff_id, status, location)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([
                (int) $orderId,
                $staffId !== null ? (int) $staffId : null,
                $status,
                $location,
            ]);
        } catch (PDOException $e) {
        }
    }
}

if (!function_exists('mhnz_notify_staff_assignment')) {
    function mhnz_notify_staff_assignment(PDO $pdo, $staffId, $message)
    {
        if (function_exists('add_notification')) {
            try {
                add_notification($pdo, 'staff', (int) $staffId, $message);
            } catch (Throwable $e) {
            }
        }
    }
}

if (!function_exists('mhnz_close_active_assignments')) {
    function mhnz_close_active_assignments(PDO $pdo, $orderId, $reason, $rejected = false, $rejectionReason = null)
    {
        $query = "
            UPDATE order_assignments
            SET is_active = 0,
                unassigned_at = CURRENT_TIMESTAMP,
                unassign_reason = ?,
                rejected_at = " . ($rejected ? 'CURRENT_TIMESTAMP' : 'rejected_at') . ",
                rejection_reason = " . ($rejected ? '?' : 'rejection_reason') . "
            WHERE order_id = ?
              AND is_active = 1
        ";

        $params = [$reason];
        if ($rejected) {
            $params[] = $rejectionReason !== null ? $rejectionReason : $reason;
        }
        $params[] = (int) $orderId;

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
    }
}

if (!function_exists('mhnz_touch_assignment_acceptance')) {
    function mhnz_touch_assignment_acceptance(PDO $pdo, $assignmentId)
    {
        $stmt = $pdo->prepare(
            "UPDATE order_assignments
             SET accepted_at = COALESCE(accepted_at, CURRENT_TIMESTAMP)
             WHERE id = ?"
        );
        $stmt->execute([(int) $assignmentId]);
    }
}

if (!function_exists('mhnz_assign_order_to_staff')) {
    function mhnz_assign_order_to_staff(PDO $pdo, $orderId, $staffId, $notes = '', $assignedBy = 1, $assignedByName = 'Admin')
    {
        $order = mhnz_fetch_order($pdo, $orderId);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        if (!mhnz_is_order_assignable($order)) {
            return ['success' => false, 'message' => 'Only active orders that are not yet out for delivery can be assigned to delivery staff'];
        }

        if (mhnz_fetch_active_assignment($pdo, $orderId)) {
            return ['success' => false, 'message' => 'Order is already assigned'];
        }

        $staff = mhnz_fetch_staff($pdo, $staffId);
        if (!$staff) {
            return ['success' => false, 'message' => 'Delivery staff not found'];
        }

        if (!mhnz_staff_available_for_assignment($staff['status'] ?? '')) {
            return ['success' => false, 'message' => 'Selected delivery staff is not available for assignment'];
        }

        if (mhnz_get_staff_open_assignment_count($pdo, $staffId, $orderId) >= 10) {
            return ['success' => false, 'message' => 'Selected delivery staff has reached the active order limit'];
        }

        $oldStatus = mhnz_normalize_order_status($order['order_status'] ?? 'pending');
        $targetOrderStatus = mhnz_resolve_assignment_order_status($order);
        $staffName = $staff['full_name'] ?? 'Unknown';
        $notes = trim((string) $notes);
        $noteText = 'Order assigned to delivery staff ' . $staffName . '.';
        if ($notes !== '') {
            $noteText .= ' Notes: ' . $notes;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO order_assignments
                (order_id, delivery_staff_id, delivery_staff_name, assigned_by, assigned_by_name, assigned_at, is_active, assignment_notes)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, 1, ?)"
            );
            $stmt->execute([
                (int) $orderId,
                (int) $staffId,
                $staffName,
                $assignedBy !== null ? (int) $assignedBy : null,
                $assignedByName,
                $notes !== '' ? $notes : null,
            ]);

            $pdo->prepare(
                "UPDATE orders
                 SET order_status = ?,
                     delivery_staff_id = ?,
                     delivery_staff_name = ?,
                     delivery_status = 'Assigned',
                     delivery_assigned_at = CURRENT_TIMESTAMP,
                     assigned_at = CURRENT_TIMESTAMP,
                     delivery_completed_at = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([$targetOrderStatus, (int) $staffId, $staffName, (int) $orderId]);

            if ($oldStatus !== $targetOrderStatus) {
                mhnz_record_status_history(
                    $pdo,
                    $orderId,
                    $oldStatus,
                    $targetOrderStatus,
                    'Delivery assignment',
                    $notes,
                    'Admin',
                    $assignedBy,
                    $assignedByName
                );
            }

            mhnz_record_order_note($pdo, $orderId, $noteText, 'Delivery', $assignedBy, $assignedByName);
            mhnz_record_order_timeline($pdo, $orderId, 'assignment', 'Order Assigned', $noteText, $assignedBy, $assignedByName);
            mhnz_add_delivery_log($pdo, $orderId, $staffId, 'Assigned', 'Assigned from order management');
            mhnz_notify_staff_assignment($pdo, $staffId, 'New delivery assignment for order #' . $orderId);
            mhnz_refresh_staff_operational_snapshot($pdo, $staffId);

            $pdo->commit();

            $statusLabel = mhnz_format_order_stage_label($targetOrderStatus);
            return ['success' => true, 'message' => 'Order assigned successfully. Current stage: ' . $statusLabel];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('mhnz_reassign_order_to_staff')) {
    function mhnz_reassign_order_to_staff(PDO $pdo, $assignmentId, $newStaffId, $reason = '', $assignedBy = 1, $assignedByName = 'Admin')
    {
        $assignment = mhnz_fetch_assignment_by_id($pdo, $assignmentId);
        if (!$assignment) {
            return ['success' => false, 'message' => 'Assignment not found'];
        }

        $order = mhnz_fetch_order($pdo, $assignment['order_id']);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $trackingStage = mhnz_get_tracking_stage($order);
        if (in_array($trackingStage, ['out_for_delivery', 'delivered', 'cancelled', 'returned'], true)) {
            return ['success' => false, 'message' => 'This order can no longer be reassigned from the assignment queue'];
        }

        $staff = mhnz_fetch_staff($pdo, $newStaffId);
        if (!$staff) {
            return ['success' => false, 'message' => 'New delivery staff not found'];
        }

        if (!mhnz_staff_available_for_assignment($staff['status'] ?? '')) {
            return ['success' => false, 'message' => 'Selected delivery staff is not available for reassignment'];
        }

        if ((int) $assignment['delivery_staff_id'] === (int) $newStaffId) {
            return ['success' => false, 'message' => 'Order is already assigned to this delivery staff'];
        }

        if (mhnz_get_staff_open_assignment_count($pdo, $newStaffId, $assignment['order_id']) >= 10) {
            return ['success' => false, 'message' => 'Selected delivery staff has reached the active order limit'];
        }

        $reason = trim((string) $reason);
        $targetOrderStatus = mhnz_resolve_assignment_order_status($order);
        $staffName = $staff['full_name'] ?? 'Unknown';
        $noteText = 'Order reassigned to delivery staff ' . $staffName . '.';
        if ($reason !== '') {
            $noteText .= ' Reason: ' . $reason;
        }

        try {
            $pdo->beginTransaction();

            mhnz_close_active_assignments(
                $pdo,
                $assignment['order_id'],
                $reason !== '' ? $reason : 'Reassigned from order management'
            );

            $stmt = $pdo->prepare(
                "INSERT INTO order_assignments
                (order_id, delivery_staff_id, delivery_staff_name, assigned_by, assigned_by_name, assigned_at, is_active, assignment_notes)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, 1, ?)"
            );
            $stmt->execute([
                (int) $assignment['order_id'],
                (int) $newStaffId,
                $staffName,
                $assignedBy !== null ? (int) $assignedBy : null,
                $assignedByName,
                $reason !== '' ? 'Reassigned: ' . $reason : 'Reassigned from order management',
            ]);

            $pdo->prepare(
                "UPDATE orders
                 SET order_status = ?,
                     delivery_staff_id = ?,
                     delivery_staff_name = ?,
                     delivery_status = 'Assigned',
                     delivery_assigned_at = CURRENT_TIMESTAMP,
                     assigned_at = CURRENT_TIMESTAMP,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([$targetOrderStatus, (int) $newStaffId, $staffName, (int) $assignment['order_id']]);

            mhnz_record_order_note($pdo, $assignment['order_id'], $noteText, 'Delivery', $assignedBy, $assignedByName);
            mhnz_record_order_timeline($pdo, $assignment['order_id'], 'assignment', 'Order Reassigned', $noteText, $assignedBy, $assignedByName);
            mhnz_add_delivery_log($pdo, $assignment['order_id'], $newStaffId, 'Assigned', 'Reassigned from order management');
            mhnz_notify_staff_assignment($pdo, $newStaffId, 'New delivery reassignment for order #' . $assignment['order_id']);
            mhnz_refresh_staff_operational_snapshot($pdo, $newStaffId);
            mhnz_refresh_staff_operational_snapshot($pdo, (int) ($assignment['delivery_staff_id'] ?? 0));

            $pdo->commit();

            $statusLabel = mhnz_format_order_stage_label($targetOrderStatus);
            return ['success' => true, 'message' => 'Order reassigned successfully. Current stage: ' . $statusLabel];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('mhnz_accept_order_assignment')) {
    function mhnz_accept_order_assignment(PDO $pdo, $orderId, $staffId, $actorName = null)
    {
        $order = mhnz_fetch_order($pdo, $orderId);
        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);

        if (!$order || !$assignment) {
            return ['success' => false, 'message' => 'Active assignment not found for this order'];
        }

        $actorName = $actorName ?: ($order['delivery_staff_name'] ?? 'Delivery Staff');

        try {
            $pdo->beginTransaction();

            mhnz_touch_assignment_acceptance($pdo, $assignment['id']);

            $pdo->prepare(
                "UPDATE orders
                 SET delivery_status = 'Assigned',
                     order_status = 'processing',
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([(int) $orderId]);

            $noteText = $actorName . ' accepted the delivery assignment.';
            mhnz_record_order_note($pdo, $orderId, $noteText, 'Delivery', $staffId, $actorName);
            mhnz_record_order_timeline($pdo, $orderId, 'assignment', 'Assignment Accepted', $noteText, $staffId, $actorName);
            mhnz_refresh_staff_operational_snapshot($pdo, $staffId);

            $pdo->commit();

            return ['success' => true, 'message' => 'Assignment accepted'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('mhnz_reject_order_assignment')) {
    function mhnz_reject_order_assignment(PDO $pdo, $orderId, $staffId, $reason = '', $actorName = null)
    {
        $order = mhnz_fetch_order($pdo, $orderId);
        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);

        if (!$order || !$assignment) {
            return ['success' => false, 'message' => 'Active assignment not found for this order'];
        }

        $reason = trim((string) $reason);
        if ($reason === '') {
            return ['success' => false, 'message' => 'Please provide a rejection reason'];
        }

        $actorName = $actorName ?: ($order['delivery_staff_name'] ?? 'Delivery Staff');

        try {
            $pdo->beginTransaction();

            mhnz_close_active_assignments($pdo, $orderId, $reason, true, $reason);

            $pdo->prepare(
                "UPDATE orders
                 SET delivery_staff_id = NULL,
                     delivery_staff_name = NULL,
                     delivery_status = 'Pending',
                     delivery_assigned_at = NULL,
                     assigned_at = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([(int) $orderId]);

            $noteText = $actorName . ' rejected the delivery assignment. Reason: ' . $reason;
            mhnz_record_order_note($pdo, $orderId, $noteText, 'Delivery', $staffId, $actorName);
            mhnz_record_order_timeline($pdo, $orderId, 'assignment', 'Assignment Rejected', $noteText, $staffId, $actorName);

            if (function_exists('add_notification')) {
                try {
                    add_notification($pdo, 'admin', 1, 'Order #' . $orderId . ' assignment rejected by ' . $actorName);
                } catch (Throwable $e) {
                }
            }

            mhnz_refresh_staff_operational_snapshot($pdo, $staffId);

            $pdo->commit();

            return ['success' => true, 'message' => 'Assignment rejected and returned to the queue'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('mhnz_order_has_delivery_proof')) {
    function mhnz_order_has_delivery_proof(PDO $pdo, $orderId)
    {
        $stmt = $pdo->prepare('SELECT id FROM delivery_proof WHERE order_id = ? LIMIT 1');
        $stmt->execute([(int) $orderId]);

        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('mhnz_ensure_delivery_otp_table')) {
    function mhnz_ensure_delivery_otp_table(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        $checked = true;
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS delivery_order_otps (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                customer_phone VARCHAR(30) DEFAULT NULL,
                otp_code VARCHAR(10) NOT NULL,
                status ENUM('Pending', 'Used', 'Expired') NOT NULL DEFAULT 'Pending',
                generated_by_staff_id INT DEFAULT NULL,
                generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME DEFAULT NULL,
                verified_at DATETIME DEFAULT NULL,
                otp_send_count INT NOT NULL DEFAULT 0,
                otp_resend_count INT NOT NULL DEFAULT 0,
                UNIQUE KEY uniq_delivery_otp_order (order_id),
                KEY idx_delivery_otp_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        try {
            $pdo->exec("ALTER TABLE delivery_order_otps ADD COLUMN otp_send_count INT NOT NULL DEFAULT 0");
        } catch (Throwable $e) {
        }

        try {
            $pdo->exec("ALTER TABLE delivery_order_otps ADD COLUMN otp_resend_count INT NOT NULL DEFAULT 0");
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('mhnz_generate_delivery_otp')) {
    function mhnz_generate_delivery_otp(PDO $pdo, int $orderId, string $customerPhone = '', int $staffId = 0, bool $isResend = false): array
    {
        mhnz_ensure_delivery_otp_table($pdo);

        $otpCode = (string) random_int(100000, 999999);
        $expiresAt = date('Y-m-d H:i:s', time() + (20 * 60));
        $resendIncrement = $isResend ? 1 : 0;

        $stmt = $pdo->prepare(
            "INSERT INTO delivery_order_otps
            (order_id, customer_phone, otp_code, status, generated_by_staff_id, generated_at, expires_at, verified_at, otp_send_count, otp_resend_count)
            VALUES (?, ?, ?, 'Pending', ?, CURRENT_TIMESTAMP, ?, NULL, 1, ?)
            ON DUPLICATE KEY UPDATE
                customer_phone = VALUES(customer_phone),
                otp_code = VALUES(otp_code),
                status = 'Pending',
                generated_by_staff_id = VALUES(generated_by_staff_id),
                generated_at = CURRENT_TIMESTAMP,
                expires_at = VALUES(expires_at),
                verified_at = NULL,
                otp_send_count = COALESCE(otp_send_count, 0) + 1,
                otp_resend_count = COALESCE(otp_resend_count, 0) + ?"
        );

        $stmt->execute([
            $orderId,
            $customerPhone !== '' ? $customerPhone : null,
            $otpCode,
            $staffId > 0 ? $staffId : null,
            $expiresAt,
            $resendIncrement,
            $resendIncrement,
        ]);

        $metaStmt = $pdo->prepare("SELECT otp_send_count, otp_resend_count FROM delivery_order_otps WHERE order_id = ? LIMIT 1");
        $metaStmt->execute([$orderId]);
        $meta = $metaStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // Optional SMS notification if project has SMS helper configured.
        $smsDispatchOk = true;
        $smsDispatchMessage = '';
        if ($customerPhone !== '' && function_exists('send_delivery_otp_sms')) {
            try {
                $smsResult = send_delivery_otp_sms($customerPhone, $otpCode);
                $smsDispatchOk = !empty($smsResult['success']);
                $smsDispatchMessage = (string) ($smsResult['message'] ?? 'Delivery OTP SMS failed');
                if (function_exists('mhnz_sms_debug_log')) {
                    mhnz_sms_debug_log('delivery_otp_send_result', [
                        'order_id' => $orderId,
                        'mobile' => $customerPhone,
                        'provider' => 'msg91',
                        'result' => $smsResult,
                    ]);
                }
            } catch (Throwable $e) {
                if (function_exists('mhnz_sms_debug_log')) {
                    mhnz_sms_debug_log('delivery_otp_send_exception', [
                        'order_id' => $orderId,
                        'mobile' => $customerPhone,
                        'message' => $e->getMessage(),
                    ]);
                }
                $smsDispatchOk = false;
                $smsDispatchMessage = 'Delivery OTP SMS exception: ' . $e->getMessage();
            }
        } elseif ($customerPhone !== '' && function_exists('send_sms')) {
            try {
                if (function_exists('mhnz_sms_debug_log')) {
                    mhnz_sms_debug_log('delivery_otp_send_fallback', [
                        'order_id' => $orderId,
                        'mobile' => $customerPhone,
                        'provider' => 'legacy_send_sms',
                    ]);
                }
                @send_sms($customerPhone, 'Mahinzo Delivery OTP for Order #' . $orderId . ': ' . $otpCode . '. Do not share this OTP with anyone.');
            } catch (Throwable $e) {
                if (function_exists('mhnz_sms_debug_log')) {
                    mhnz_sms_debug_log('delivery_otp_send_fallback_exception', [
                        'order_id' => $orderId,
                        'mobile' => $customerPhone,
                        'message' => $e->getMessage(),
                    ]);
                }
                $smsDispatchOk = false;
                $smsDispatchMessage = 'Fallback SMS sender failed: ' . $e->getMessage();
            }
        } elseif (function_exists('mhnz_sms_debug_log')) {
            mhnz_sms_debug_log('delivery_otp_send_unavailable', [
                'order_id' => $orderId,
                'mobile' => $customerPhone,
                'send_delivery_otp_sms' => function_exists('send_delivery_otp_sms'),
                'send_sms' => function_exists('send_sms'),
            ]);
            $smsDispatchOk = false;
            $smsDispatchMessage = 'No SMS sender configured for delivery OTP';
        }

        if ($customerPhone !== '' && !$smsDispatchOk) {
            return [
                'success' => false,
                'message' => $smsDispatchMessage !== '' ? $smsDispatchMessage : 'Delivery OTP generated but SMS not sent',
                'otp_code' => $otpCode,
                'expires_at' => $expiresAt,
                'otp_send_count' => (int) ($meta['otp_send_count'] ?? 1),
                'otp_resend_count' => (int) ($meta['otp_resend_count'] ?? ($isResend ? 1 : 0)),
            ];
        }

        return [
            'success' => true,
            'otp_code' => $otpCode,
            'expires_at' => $expiresAt,
            'otp_send_count' => (int) ($meta['otp_send_count'] ?? 1),
            'otp_resend_count' => (int) ($meta['otp_resend_count'] ?? ($isResend ? 1 : 0)),
        ];
    }
}

if (!function_exists('mhnz_validate_delivery_otp')) {
    function mhnz_validate_delivery_otp(PDO $pdo, int $orderId, string $enteredOtp): array
    {
        mhnz_ensure_delivery_otp_table($pdo);

        $stmt = $pdo->prepare(
            "SELECT otp_code, status, expires_at
             FROM delivery_order_otps
             WHERE order_id = ?
             LIMIT 1"
        );
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['success' => false, 'message' => 'Delivery OTP not generated for this order. Start delivery trip first.'];
        }

        $status = (string) ($row['status'] ?? 'Pending');
        if ($status === 'Used') {
            return ['success' => false, 'message' => 'Delivery OTP already used for this order.'];
        }

        $expiresAt = (string) ($row['expires_at'] ?? '');
        if ($expiresAt !== '' && strtotime($expiresAt) < time()) {
            $pdo->prepare("UPDATE delivery_order_otps SET status = 'Expired' WHERE order_id = ?")->execute([$orderId]);
            return ['success' => false, 'message' => 'Delivery OTP expired. Start trip again to generate a new OTP.'];
        }

        $expected = trim((string) ($row['otp_code'] ?? ''));
        if ($enteredOtp === '' || $enteredOtp !== $expected) {
            return ['success' => false, 'message' => 'Invalid delivery OTP. Please verify with customer.'];
        }

        return ['success' => true];
    }
}

if (!function_exists('mhnz_mark_delivery_otp_used')) {
    function mhnz_mark_delivery_otp_used(PDO $pdo, int $orderId): void
    {
        mhnz_ensure_delivery_otp_table($pdo);
        $stmt = $pdo->prepare("UPDATE delivery_order_otps SET status = 'Used', verified_at = CURRENT_TIMESTAMP WHERE order_id = ?");
        $stmt->execute([$orderId]);
    }
}

if (!function_exists('mhnz_get_next_delivery_attempt_number')) {
    function mhnz_get_next_delivery_attempt_number(PDO $pdo, $orderId)
    {
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(attempt_number), 0) + 1 FROM delivery_attempts WHERE order_id = ?');
        $stmt->execute([(int) $orderId]);

        return max(1, (int) $stmt->fetchColumn());
    }
}

if (!function_exists('mhnz_save_delivery_proof')) {
    function mhnz_save_delivery_proof(PDO $pdo, array $payload, array $files = [], $actorName = null)
    {
        $orderId = (int) ($payload['order_id'] ?? 0);
        $staffId = (int) ($payload['staff_id'] ?? 0);
        $order = mhnz_fetch_order($pdo, $orderId);
        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);

        if (!$order || (!$assignment && (int) ($order['delivery_staff_id'] ?? 0) !== $staffId)) {
            return ['success' => false, 'message' => 'Only the assigned delivery staff can upload proof for this order'];
        }

        $currentStage = mhnz_get_tracking_stage($order);
        if (!in_array($currentStage, ['out_for_delivery', 'delivered'], true)) {
            return ['success' => false, 'message' => 'Move the order to Out for Delivery before completing proof of delivery'];
        }

        $existingProofStmt = $pdo->prepare('SELECT * FROM delivery_proof WHERE order_id = ? LIMIT 1');
        $existingProofStmt->execute([$orderId]);
        $existingProof = $existingProofStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $uploadDir = dirname(__DIR__) . '/uploads/delivery_proof/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
            return ['success' => false, 'message' => 'Unable to create the delivery proof upload folder'];
        }

        $photoPath = $existingProof['delivery_photo'] ?? null;
        $signaturePath = $existingProof['signature_image'] ?? null;
        $newPhotoPath = null;
        $newSignaturePath = null;

        if (!empty($files['delivery_photo']['name']) && is_uploaded_file($files['delivery_photo']['tmp_name'])) {
            $photoName = time() . '_' . uniqid('', true) . '_' . basename((string) $files['delivery_photo']['name']);
            $newPhotoPath = 'uploads/delivery_proof/' . $photoName;
            if (!move_uploaded_file($files['delivery_photo']['tmp_name'], $uploadDir . $photoName)) {
                return ['success' => false, 'message' => 'Delivery photo upload failed'];
            }
            $photoPath = $newPhotoPath;
        }

        if (!empty($files['signature_image']['name']) && is_uploaded_file($files['signature_image']['tmp_name'])) {
            $signatureName = time() . '_sig_' . uniqid('', true) . '_' . basename((string) $files['signature_image']['name']);
            $newSignaturePath = 'uploads/delivery_proof/' . $signatureName;
            if (!move_uploaded_file($files['signature_image']['tmp_name'], $uploadDir . $signatureName)) {
                if ($newPhotoPath && file_exists(dirname(__DIR__) . '/' . $newPhotoPath)) {
                    @unlink(dirname(__DIR__) . '/' . $newPhotoPath);
                }

                return ['success' => false, 'message' => 'Signature upload failed'];
            }
            $signaturePath = $newSignaturePath;
        }

        $deliveryOtp = trim((string) ($payload['delivery_otp'] ?? ''));

        if ($deliveryOtp === '') {
            return ['success' => false, 'message' => 'Enter customer delivery OTP to complete delivery'];
        }

        $otpValidation = mhnz_validate_delivery_otp($pdo, $orderId, $deliveryOtp);
        if (empty($otpValidation['success'])) {
            return $otpValidation;
        }

        $hasEvidence =
            $deliveryOtp !== '' ||
            !empty($photoPath) ||
            !empty($signaturePath);

        if (!$hasEvidence) {
            if ($newPhotoPath && file_exists(dirname(__DIR__) . '/' . $newPhotoPath)) {
                @unlink(dirname(__DIR__) . '/' . $newPhotoPath);
            }
            if ($newSignaturePath && file_exists(dirname(__DIR__) . '/' . $newSignaturePath)) {
                @unlink(dirname(__DIR__) . '/' . $newSignaturePath);
            }

            return ['success' => false, 'message' => 'Capture at least one proof item: OTP, photo, or signature'];
        }

        $receiverRelation = trim((string) ($payload['receiver_relation'] ?? 'Self'));
        $latitude = ($payload['location_lat'] ?? '') !== '' ? $payload['location_lat'] : null;
        $longitude = ($payload['location_lng'] ?? '') !== '' ? $payload['location_lng'] : null;
        $otpVerified = 'Yes';

        $stmt = $pdo->prepare(
            "INSERT INTO delivery_proof
            (order_id, staff_id, delivery_otp, otp_verified, delivery_photo, signature_image, receiver_name, receiver_phone, relation_to_customer, delivery_notes, latitude, longitude, delivered_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                staff_id = VALUES(staff_id),
                delivery_otp = VALUES(delivery_otp),
                otp_verified = VALUES(otp_verified),
                delivery_photo = VALUES(delivery_photo),
                signature_image = VALUES(signature_image),
                receiver_name = VALUES(receiver_name),
                receiver_phone = VALUES(receiver_phone),
                relation_to_customer = VALUES(relation_to_customer),
                delivery_notes = VALUES(delivery_notes),
                latitude = VALUES(latitude),
                longitude = VALUES(longitude),
                delivered_at = VALUES(delivered_at)"
        );

        $stmt->execute([
            $orderId,
            $staffId,
            $deliveryOtp !== '' ? $deliveryOtp : null,
            $otpVerified,
            $photoPath,
            $signaturePath,
            trim((string) ($payload['receiver_name'] ?? '')),
            trim((string) ($payload['receiver_phone'] ?? '')),
            $receiverRelation,
            trim((string) ($payload['delivery_notes'] ?? '')),
            $latitude,
            $longitude,
        ]);

        $result = mhnz_update_delivery_progress(
            $pdo,
            $orderId,
            $staffId,
            'Delivered',
            ($latitude !== null && $longitude !== null)
                ? $latitude . ',' . $longitude
                : 'Updated from proof of delivery',
            trim((string) ($payload['delivery_notes'] ?? '')),
            $actorName ?: 'Delivery Staff'
        );

        if (!$result['success']) {
            return $result;
        }

        mhnz_mark_delivery_otp_used($pdo, $orderId);

        return ['success' => true, 'message' => 'Proof saved and delivery completed successfully'];
    }
}

if (!function_exists('mhnz_log_delivery_attempt')) {
    function mhnz_log_delivery_attempt(PDO $pdo, array $payload, $actorName = null, array $files = [])
    {
        $orderId = (int) ($payload['order_id'] ?? 0);
        $staffId = (int) ($payload['staff_id'] ?? 0);
        $order = mhnz_fetch_order($pdo, $orderId);
        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);

        if (!$order || (!$assignment && (int) ($order['delivery_staff_id'] ?? 0) !== $staffId)) {
            return ['success' => false, 'message' => 'Please assign the order to this delivery staff before logging an attempt'];
        }

        $attemptStatus = trim((string) ($payload['status'] ?? ''));
        if ($attemptStatus === '') {
            return ['success' => false, 'message' => 'Choose the failed attempt reason before saving'];
        }

        $attemptNumber = (int) ($payload['attempt_number'] ?? 0);
        if ($attemptNumber <= 0) {
            $attemptNumber = mhnz_get_next_delivery_attempt_number($pdo, $orderId);
        }

        $photoProofPath = null;
        if (!empty($files['photo_proof']['name']) && is_uploaded_file($files['photo_proof']['tmp_name'])) {
            $uploadDir = dirname(__DIR__) . '/uploads/delivery_attempts/';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
                return ['success' => false, 'message' => 'Unable to create the failed-attempt proof folder'];
            }

            $photoName = time() . '_attempt_' . uniqid('', true) . '_' . basename((string) $files['photo_proof']['name']);
            $photoProofPath = 'uploads/delivery_attempts/' . $photoName;

            if (!move_uploaded_file($files['photo_proof']['tmp_name'], $uploadDir . $photoName)) {
                return ['success' => false, 'message' => 'Failed attempt photo upload failed'];
            }
        }

        $stmt = $pdo->prepare(
            "INSERT INTO delivery_attempts
            (order_id, staff_id, attempt_number, status, failure_reason, customer_feedback, attempt_date, next_attempt_date, location_lat, location_lng, photo_proof, created_by)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $orderId,
            $staffId,
            $attemptNumber,
            $attemptStatus,
            trim((string) ($payload['failure_reason'] ?? '')),
            trim((string) ($payload['customer_feedback'] ?? '')),
            ($payload['next_attempt_date'] ?? '') !== '' ? $payload['next_attempt_date'] : null,
            ($payload['location_lat'] ?? '') !== '' ? $payload['location_lat'] : null,
            ($payload['location_lng'] ?? '') !== '' ? $payload['location_lng'] : null,
            $photoProofPath,
            $staffId,
        ]);

        $locationLabel = (
            ($payload['location_lat'] ?? '') !== '' &&
            ($payload['location_lng'] ?? '') !== ''
        )
            ? $payload['location_lat'] . ',' . $payload['location_lng']
            : 'Updated from delivery attempts';

        $note = 'Attempt status: ' . $attemptStatus;
        if (!empty($payload['next_attempt_date'])) {
            $note .= ' | Next attempt: ' . $payload['next_attempt_date'];
        }

        return mhnz_update_delivery_progress(
            $pdo,
            $orderId,
            $staffId,
            'Failed',
            $locationLabel,
            $note,
            $actorName ?: 'Delivery Staff'
        );
    }
}

if (!function_exists('mhnz_update_delivery_progress')) {
    function mhnz_update_delivery_progress(PDO $pdo, $orderId, $staffId, $deliveryStatus, $location = '', $note = '', $actorName = null)
    {
        $order = mhnz_fetch_order($pdo, $orderId);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);
        $isAssignedStaff = ((int) ($order['delivery_staff_id'] ?? 0) === (int) $staffId);
        if (!$assignment && !$isAssignedStaff) {
            return ['success' => false, 'message' => 'This order is not assigned to the selected delivery staff'];
        }

        $deliveryStatus = mhnz_normalize_delivery_status($deliveryStatus);
        $allowedStatuses = ['Assigned', 'Out for Delivery', 'Delivered', 'Failed', 'Returned'];
        if (!in_array($deliveryStatus, $allowedStatuses, true)) {
            return ['success' => false, 'message' => 'Invalid delivery status'];
        }

        $actorName = $actorName ?: ($order['delivery_staff_name'] ?? 'Delivery Staff');
        $oldOrderStatus = mhnz_normalize_order_status($order['order_status'] ?? 'pending');
        $wasDeliveredBefore = ($oldOrderStatus === 'delivered')
            || (mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending') === 'Delivered');
        $newOrderStatus = $oldOrderStatus;
        $closeAssignments = false;
        $closeReason = '';

        if ($deliveryStatus === 'Delivered') {
            if ($oldOrderStatus !== 'out_for_delivery' && mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending') !== 'Delivered') {
                return ['success' => false, 'message' => 'Move the order to Out for Delivery before marking it delivered'];
            }

            if (!mhnz_order_has_delivery_proof($pdo, $orderId)) {
                return ['success' => false, 'message' => 'Capture proof of delivery before completing the order'];
            }
        }

        if ($deliveryStatus === 'Assigned') {
            $newOrderStatus = 'processing';
        } elseif ($deliveryStatus === 'Out for Delivery') {
            $newOrderStatus = 'out_for_delivery';
        } elseif ($deliveryStatus === 'Delivered') {
            $newOrderStatus = 'delivered';
            $closeAssignments = true;
            $closeReason = 'Delivered to customer';
        } elseif ($deliveryStatus === 'Failed') {
            $newOrderStatus = 'processing';
            $closeAssignments = true;
            $closeReason = 'Delivery attempt failed';
        } elseif ($deliveryStatus === 'Returned') {
            $newOrderStatus = 'returned';
            $closeAssignments = true;
            $closeReason = 'Returned to origin';
        }

        $note = trim((string) $note);
        $noteText = 'Delivery status updated to ' . $deliveryStatus . ' by ' . $actorName . '.';
        if ($note !== '') {
            $noteText .= ' Notes: ' . $note;
        }

        $responseMessage = 'Delivery status updated successfully';

        try {
            $pdo->beginTransaction();

            if ($assignment) {
                mhnz_touch_assignment_acceptance($pdo, $assignment['id']);
            }

            $updateSql = "
                UPDATE orders
                SET order_status = ?,
                    delivery_status = ?,
                    updated_at = CURRENT_TIMESTAMP,
                    delivery_completed_at = " . ($deliveryStatus === 'Delivered' || $deliveryStatus === 'Returned' ? 'CURRENT_TIMESTAMP' : 'NULL') . ",
                    out_for_delivery_at = " . ($newOrderStatus === 'out_for_delivery' ? 'COALESCE(out_for_delivery_at, CURRENT_TIMESTAMP)' : 'out_for_delivery_at') . ",
                    delivered_at = " . ($newOrderStatus === 'delivered' ? 'COALESCE(delivered_at, CURRENT_TIMESTAMP)' : 'delivered_at') . "
                WHERE id = ?
            ";

            $pdo->prepare($updateSql)->execute([$newOrderStatus, $deliveryStatus, (int) $orderId]);

            if ($deliveryStatus === 'Out for Delivery' && mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending') !== 'Out for Delivery') {
                $responseMessage = 'Delivery trip started. Use Send OTP to share the delivery code with customer.';
            }

            if ($closeAssignments) {
                mhnz_close_active_assignments($pdo, $orderId, $closeReason);
            }

            if ($deliveryStatus === 'Delivered') {
                mhnz_ensure_cod_collection_for_order($pdo, $orderId, $staffId, 'Auto-created after delivery completion');
            }

            if ($newOrderStatus !== $oldOrderStatus) {
                mhnz_record_status_history(
                    $pdo,
                    $orderId,
                    $oldOrderStatus,
                    $newOrderStatus,
                    'Delivery progress update',
                    $note,
                    'Staff',
                    $staffId,
                    $actorName
                );
            }

            mhnz_record_order_note($pdo, $orderId, $noteText, 'Delivery', $staffId, $actorName);
            mhnz_record_order_timeline($pdo, $orderId, 'delivery', 'Delivery Status Updated', $noteText, $staffId, $actorName);
            mhnz_add_delivery_log($pdo, $orderId, $staffId, $deliveryStatus, $location !== '' ? $location : 'Updated from delivery dashboard');
            mhnz_refresh_staff_operational_snapshot($pdo, $staffId);

            $pdo->commit();

            if ($deliveryStatus === 'Delivered' && !$wasDeliveredBefore) {
                try {
                    if (function_exists('send_order_delivered_sms') && !empty($order['customer_phone'])) {
                        $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $orderId, $order['created_at'] ?? null, $order['order_number'] ?? null)
                            : generate_order_number((int) $orderId, $order['created_at'] ?? null);

                        $smsResult = send_order_delivered_sms(
                            (string) $order['customer_phone'],
                            $displayOrderNumber,
                            (string) ($order['customer_name'] ?? 'Customer')
                        );

                        if (function_exists('mhnz_sms_debug_log')) {
                            mhnz_sms_debug_log('delivery_completed_sms_result', [
                                'order_id' => (int) $orderId,
                                'display_order_number' => $displayOrderNumber,
                                'mobile' => (string) $order['customer_phone'],
                                'result' => $smsResult,
                            ]);
                        }
                    }
                } catch (Throwable $smsException) {
                    if (function_exists('mhnz_sms_debug_log')) {
                        mhnz_sms_debug_log('delivery_completed_sms_exception', [
                            'order_id' => (int) $orderId,
                            'error' => $smsException->getMessage(),
                        ]);
                    }
                }
            }

            return ['success' => true, 'message' => $responseMessage];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('mhnz_update_order_status')) {
    function mhnz_update_order_status(PDO $pdo, $orderId, $newStatus, $note = '', $changedByRole = 'Admin', $changedBy = null, $changedByName = null)
    {
        $order = mhnz_fetch_order($pdo, $orderId);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $oldStatus = mhnz_normalize_order_status($order['order_status'] ?? 'pending');
        $wasDeliveredBefore = ($oldStatus === 'delivered')
            || (mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending') === 'Delivered');
        $newStatus = mhnz_normalize_order_status($newStatus);
        $activeAssignment = mhnz_fetch_active_assignment($pdo, $orderId);
        $currentDeliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');
        $derivedDeliveryStatus = $currentDeliveryStatus;
        $clearDeliveryOwner = false;
        $closeAssignments = false;
        $closeReason = '';
        $staffToRefresh = [];

        if (!empty($order['delivery_staff_id'])) {
            $staffToRefresh[] = (int) $order['delivery_staff_id'];
        }
        if (!empty($activeAssignment['delivery_staff_id'])) {
            $staffToRefresh[] = (int) $activeAssignment['delivery_staff_id'];
        }

        if (in_array($newStatus, ['pending', 'confirmed'], true)) {
            $derivedDeliveryStatus = 'Pending';
            $clearDeliveryOwner = true;
            $closeAssignments = $activeAssignment !== null;
            $closeReason = 'Order status moved before delivery readiness';
        } elseif ($newStatus === 'processing') {
            if ($currentDeliveryStatus === 'Failed') {
                $derivedDeliveryStatus = 'Failed';
            } else {
                $derivedDeliveryStatus = $activeAssignment ? 'Assigned' : 'Pending';
            }
        } elseif ($newStatus === 'packed') {
            $newStatus = 'processing';
            if ($currentDeliveryStatus === 'Failed') {
                $derivedDeliveryStatus = 'Failed';
            } else {
                $derivedDeliveryStatus = $activeAssignment ? 'Assigned' : 'Pending';
            }
        } elseif (in_array($newStatus, ['shipped', 'out_for_delivery'], true)) {
            $newStatus = 'out_for_delivery';
            $derivedDeliveryStatus = 'Out for Delivery';
        } elseif ($newStatus === 'delivered') {
            $derivedDeliveryStatus = 'Delivered';
            $closeAssignments = $activeAssignment !== null;
            $closeReason = 'Delivered';
        } elseif ($newStatus === 'cancelled') {
            $derivedDeliveryStatus = 'Pending';
            $clearDeliveryOwner = true;
            $closeAssignments = $activeAssignment !== null;
            $closeReason = 'Order cancelled';
        } elseif ($newStatus === 'returned') {
            $derivedDeliveryStatus = 'Returned';
            $closeAssignments = $activeAssignment !== null;
            $closeReason = 'Returned';
        }

        $note = trim((string) $note);

        try {
            $pdo->beginTransaction();

            if ($activeAssignment && $newStatus === 'out_for_delivery') {
                mhnz_touch_assignment_acceptance($pdo, $activeAssignment['id']);
            }

            $sql = "
                UPDATE orders
                SET order_status = ?,
                    delivery_status = ?,
                    updated_at = CURRENT_TIMESTAMP,
                    out_for_delivery_at = " . ($newStatus === 'out_for_delivery' ? 'COALESCE(out_for_delivery_at, CURRENT_TIMESTAMP)' : 'out_for_delivery_at') . ",
                    delivered_at = " . ($newStatus === 'delivered' ? 'COALESCE(delivered_at, CURRENT_TIMESTAMP)' : 'delivered_at') . ",
                    cancelled_at = " . ($newStatus === 'cancelled' ? 'COALESCE(cancelled_at, CURRENT_TIMESTAMP)' : 'cancelled_at') . ",
                    delivery_completed_at = " . (in_array($newStatus, ['delivered', 'returned'], true) ? 'CURRENT_TIMESTAMP' : ($newStatus === 'cancelled' ? 'NULL' : 'delivery_completed_at')) . ",
                    delivery_staff_id = " . ($clearDeliveryOwner ? 'NULL' : 'delivery_staff_id') . ",
                    delivery_staff_name = " . ($clearDeliveryOwner ? 'NULL' : 'delivery_staff_name') . ",
                    delivery_assigned_at = " . ($clearDeliveryOwner ? 'NULL' : 'delivery_assigned_at') . ",
                    assigned_at = " . ($clearDeliveryOwner ? 'NULL' : 'assigned_at') . "
                WHERE id = ?
            ";

            $pdo->prepare($sql)->execute([$newStatus, $derivedDeliveryStatus, (int) $orderId]);

            if ($closeAssignments) {
                mhnz_close_active_assignments($pdo, $orderId, $closeReason);
            }

            if ($newStatus === 'delivered') {
                $primaryStaffId = !empty($order['delivery_staff_id'])
                    ? (int) $order['delivery_staff_id']
                    : (int) ($activeAssignment['delivery_staff_id'] ?? 0);
                mhnz_ensure_cod_collection_for_order($pdo, $orderId, $primaryStaffId, 'Auto-created after order delivery');
            }

            if ($newStatus !== $oldStatus) {
                mhnz_record_status_history(
                    $pdo,
                    $orderId,
                    $oldStatus,
                    $newStatus,
                    'Manual status update',
                    $note,
                    $changedByRole,
                    $changedBy,
                    $changedByName
                );
            }

            $timelineDescription = 'Order status updated to ' . mhnz_format_order_stage_label($newStatus) . '.';
            if ($note !== '') {
                $timelineDescription .= ' Notes: ' . $note;
            }

            mhnz_record_order_timeline(
                $pdo,
                $orderId,
                'status',
                'Order Status Updated',
                $timelineDescription,
                $changedBy,
                $changedByName
            );

            foreach (array_unique(array_filter($staffToRefresh)) as $staffId) {
                mhnz_refresh_staff_operational_snapshot($pdo, (int) $staffId);
            }

            $pdo->commit();

            if ($newStatus === 'delivered' && !$wasDeliveredBefore) {
                try {
                    if (function_exists('send_order_delivered_sms') && !empty($order['customer_phone'])) {
                        $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $orderId, $order['created_at'] ?? null, $order['order_number'] ?? null)
                            : generate_order_number((int) $orderId, $order['created_at'] ?? null);

                        $smsResult = send_order_delivered_sms(
                            (string) $order['customer_phone'],
                            $displayOrderNumber,
                            (string) ($order['customer_name'] ?? 'Customer')
                        );

                        if (function_exists('mhnz_sms_debug_log')) {
                            mhnz_sms_debug_log('order_status_delivered_sms_result', [
                                'order_id' => (int) $orderId,
                                'display_order_number' => $displayOrderNumber,
                                'mobile' => (string) $order['customer_phone'],
                                'result' => $smsResult,
                            ]);
                        }
                    }
                } catch (Throwable $smsException) {
                    if (function_exists('mhnz_sms_debug_log')) {
                        mhnz_sms_debug_log('order_status_delivered_sms_exception', [
                            'order_id' => (int) $orderId,
                            'error' => $smsException->getMessage(),
                        ]);
                    }
                }
            }

            return ['success' => true, 'message' => 'Order status updated successfully'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}