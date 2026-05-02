<?php

if (!function_exists('mhnz_grant_order_access')) {
    function mhnz_grant_order_access(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        $orders = $_SESSION['recent_order_access'] ?? [];
        if (!is_array($orders)) {
            $orders = [];
        }

        $orders[(string) $orderId] = time();
        arsort($orders);

        if (count($orders) > 20) {
            $orders = array_slice($orders, 0, 20, true);
        }

        $_SESSION['recent_order_access'] = $orders;
    }
}

if (!function_exists('mhnz_has_recent_order_access')) {
    function mhnz_has_recent_order_access(int $orderId, int $ttlSeconds = 86400): bool
    {
        if ($orderId <= 0) {
            return false;
        }

        $orders = $_SESSION['recent_order_access'] ?? [];
        if (!is_array($orders)) {
            return false;
        }

        $grantedAt = (int) ($orders[(string) $orderId] ?? 0);
        if ($grantedAt <= 0) {
            return false;
        }

        if (($grantedAt + $ttlSeconds) < time()) {
            unset($orders[(string) $orderId]);
            $_SESSION['recent_order_access'] = $orders;
            return false;
        }

        return true;
    }
}

if (!function_exists('mhnz_can_current_user_access_order')) {
    function mhnz_can_current_user_access_order(array $order): bool
    {
        $orderId = (int) ($order['id'] ?? 0);
        $orderUserId = (int) ($order['user_id'] ?? 0);
        $sessionUserId = (int) ($_SESSION['user_id'] ?? 0);

        if ($orderId > 0 && $orderUserId > 0 && $sessionUserId > 0 && $orderUserId === $sessionUserId) {
            mhnz_grant_order_access($orderId);
            return true;
        }

        return mhnz_has_recent_order_access($orderId);
    }
}
