<?php

require_once __DIR__ . '/../../location/includes/helpers.php';
require_once __DIR__ . '/location_boundary.php';

if (!defined('MHNZ_DELIVERY_BASE_DISTANCE_KM')) {
    define('MHNZ_DELIVERY_BASE_DISTANCE_KM', 5.0);
}

if (!defined('MHNZ_DELIVERY_BASE_FEE')) {
    define('MHNZ_DELIVERY_BASE_FEE', 30.0);
}

if (!defined('MHNZ_DELIVERY_EXTRA_PER_KM')) {
    define('MHNZ_DELIVERY_EXTRA_PER_KM', 12.0);
}

if (!function_exists('mhnz_calculate_distance_km')) {
    function mhnz_calculate_distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }
}

if (!function_exists('mhnz_load_active_godown_location')) {
    function mhnz_load_active_godown_location(PDO $pdo): ?array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        try {
            $stmt = $pdo->query("
                SELECT id, goddown_name, location_id, latitude, longitude
                FROM goddown_locations
                WHERE is_active = 1
                  AND status = 'active'
                ORDER BY updated_at DESC, id DESC
                LIMIT 1
            ");
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            $row = null;
        }

        if ($row) {
            $row['id'] = (int) ($row['id'] ?? 0);
            $row['location_id'] = (int) ($row['location_id'] ?? 0);
            $row['latitude'] = isset($row['latitude']) ? (float) $row['latitude'] : null;
            $row['longitude'] = isset($row['longitude']) ? (float) $row['longitude'] : null;
        }

        $cache = $row;

        return $cache;
    }
}

if (!function_exists('mhnz_calculate_delivery_fee_from_distance')) {
    function mhnz_calculate_delivery_fee_from_distance(float $distanceKm): array
    {
        $baseFee = MHNZ_DELIVERY_BASE_FEE;
        $includedDistanceKm = MHNZ_DELIVERY_BASE_DISTANCE_KM;
        $extraPerKm = MHNZ_DELIVERY_EXTRA_PER_KM;
        $extraKm = max(0, (int) ceil($distanceKm - $includedDistanceKm));
        $extraFee = $extraKm * $extraPerKm;

        return [
            'fee' => $baseFee + $extraFee,
            'base_fee' => $baseFee,
            'extra_fee' => $extraFee,
            'extra_km' => $extraKm,
            'distance_km' => round($distanceKm, 2),
        ];
    }
}

if (!function_exists('mhnz_calculate_delivery_fee_for_address_context')) {
    function mhnz_calculate_delivery_fee_for_address_context(PDO $pdo, array $addressContext): array
    {
        $fallback = [
            'fee' => MHNZ_DELIVERY_BASE_FEE,
            'base_fee' => MHNZ_DELIVERY_BASE_FEE,
            'extra_fee' => 0.0,
            'extra_km' => 0,
            'distance_km' => null,
            'calculation' => 'fallback',
            'godown_id' => null,
        ];

        $godown = mhnz_load_active_godown_location($pdo);
        if (!$godown) {
            $fallback['calculation'] = 'fallback_no_godown';
            return $fallback;
        }

        if (($godown['latitude'] ?? null) === null || ($godown['longitude'] ?? null) === null) {
            $fallback['calculation'] = 'fallback_invalid_godown_coordinates';
            $fallback['godown_id'] = (int) ($godown['id'] ?? 0);
            return $fallback;
        }

        $latitude = isset($addressContext['latitude']) && $addressContext['latitude'] !== null
            ? (float) $addressContext['latitude']
            : null;
        $longitude = isset($addressContext['longitude']) && $addressContext['longitude'] !== null
            ? (float) $addressContext['longitude']
            : null;

        if ($latitude === null || $longitude === null) {
            $fallback['calculation'] = 'fallback_missing_coordinates';
            $fallback['godown_id'] = (int) ($godown['id'] ?? 0);
            return $fallback;
        }

        $distanceKm = mhnz_calculate_distance_km(
            (float) $godown['latitude'],
            (float) $godown['longitude'],
            $latitude,
            $longitude
        );

        $result = mhnz_calculate_delivery_fee_from_distance($distanceKm);
        $result['calculation'] = 'distance';
        $result['godown_id'] = (int) ($godown['id'] ?? 0);

        return $result;
    }
}

if (!function_exists('mhnz_build_order_items_payload_from_cart')) {
    function mhnz_build_order_items_payload_from_cart(PDO $pdo, array $cart): array
    {
        $payload = [];

        foreach ($cart as $item) {
            $payload[] = mhnz_build_order_item_payload($pdo, $item);
        }

        return $payload;
    }
}

if (!function_exists('mhnz_checkout_extract_pincode')) {
    function mhnz_checkout_extract_pincode(string $value): string
    {
        if (preg_match('/\b(\d{6})\b/', $value, $matches)) {
            return $matches[1];
        }

        return '';
    }
}

if (!function_exists('mhnz_delivery_point_in_polygon')) {
    function mhnz_delivery_point_in_polygon(float $lat, float $lng, array $polygon): bool
    {
        $inside = false;
        $vertices = count($polygon);

        for ($i = 0, $j = $vertices - 1; $i < $vertices; $j = $i++) {
            $xi = (float) ($polygon[$i]['lat'] ?? 0);
            $yi = (float) ($polygon[$i]['lng'] ?? 0);
            $xj = (float) ($polygon[$j]['lat'] ?? 0);
            $yj = (float) ($polygon[$j]['lng'] ?? 0);

            $intersect = (($yi > $lng) !== ($yj > $lng))
                && ($lat < ($xj - $xi) * ($lng - $yi) / (($yj - $yi) ?: 0.0000001) + $xi);

            if ($intersect) {
                $inside = !$inside;
            }
        }

        return $inside;
    }
}

if (!function_exists('mhnz_load_checkout_address_context')) {
    function mhnz_load_checkout_address_context(PDO $pdo, int $userId, int $addressId, string $rawAddress = ''): array
    {
        $context = [
            'address_id' => $addressId,
            'address' => trim($rawAddress),
            'pincode' => mhnz_checkout_extract_pincode($rawAddress),
            'latitude' => null,
            'longitude' => null,
        ];

        if ($userId <= 0 || $addressId <= 0) {
            return $context;
        }

        $stmt = $pdo->prepare("
            SELECT id, street_address, landmark, area, city, state, pincode, latitude, longitude
            FROM user_addresses
            WHERE id = ?
              AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$addressId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return $context;
        }

        $context['address_id'] = (int) ($row['id'] ?? $addressId);
        $context['address'] = trim(implode(', ', array_filter([
            trim((string) ($row['street_address'] ?? '')),
            trim((string) ($row['landmark'] ?? '')),
            trim((string) ($row['area'] ?? '')),
            trim((string) ($row['city'] ?? '')),
            trim((string) ($row['state'] ?? '')),
            trim((string) ($row['pincode'] ?? '')),
        ])));

        $rowPincode = trim((string) ($row['pincode'] ?? ''));
        if ($rowPincode !== '' && $rowPincode !== '000000') {
            $context['pincode'] = $rowPincode;
        }

        if (($row['latitude'] ?? null) !== null && ($row['longitude'] ?? null) !== null) {
            $context['latitude'] = (float) $row['latitude'];
            $context['longitude'] = (float) $row['longitude'];
        }

        return $context;
    }
}

if (!function_exists('mhnz_location_allows_pincode')) {
    function mhnz_location_allows_pincode(PDO $pdo, int $locationId, string $pincode): bool
    {
        static $cache = [];

        $pincode = trim($pincode);
        if ($locationId <= 0 || $pincode === '') {
            return false;
        }

        $cacheKey = $locationId . ':' . $pincode;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $stmt = $pdo->prepare("
            SELECT 1
            FROM location_pincodes
            WHERE location_id = ?
              AND pincode = ?
              AND delivery_available = 1
            LIMIT 1
        ");
        $stmt->execute([$locationId, $pincode]);

        $cache[$cacheKey] = (bool) $stmt->fetchColumn();

        return $cache[$cacheKey];
    }
}

if (!function_exists('mhnz_validate_location_delivery_for_address')) {
    function mhnz_validate_location_delivery_for_address(PDO $pdo, int $locationId, array $addressContext): array
    {
        if ($locationId <= 0) {
            return [
                'ok' => false,
                'method' => null,
            ];
        }

        $location = mhnz_fetch_location_with_latest_boundary($pdo, $locationId);
        if (!$location || (int) ($location['status'] ?? 0) !== 1) {
            return [
                'ok' => false,
                'method' => null,
            ];
        }

        $polygon = json_decode((string) ($location['polygon_json'] ?? ''), true);
        $hasPolygon = mhnz_is_valid_polygon_points($polygon);
        $latitude = isset($addressContext['latitude']) ? (float) $addressContext['latitude'] : null;
        $longitude = isset($addressContext['longitude']) ? (float) $addressContext['longitude'] : null;
        $pincode = trim((string) ($addressContext['pincode'] ?? ''));

        if ($hasPolygon) {
            if (!mhnz_validate_coordinate_range($latitude, $longitude)) {
                return [
                    'ok' => false,
                    'method' => 'polygon_coordinates_required',
                ];
            }

            return [
                'ok' => mhnz_delivery_point_in_polygon($latitude, $longitude, $polygon),
                'method' => 'polygon',
            ];
        }

        if (
            mhnz_validate_coordinate_range($latitude, $longitude)
            && mhnz_validate_coordinate_range(
                isset($location['geo_lat']) ? (float) $location['geo_lat'] : null,
                isset($location['geo_lng']) ? (float) $location['geo_lng'] : null
            )
            && !empty($location['delivery_radius_km'])
        ) {
            $distance = mhnz_calculate_distance_km(
                $latitude,
                $longitude,
                (float) $location['geo_lat'],
                (float) $location['geo_lng']
            );

            return [
                'ok' => $distance <= (float) $location['delivery_radius_km'],
                'method' => 'radius',
            ];
        }

        if ($pincode !== '') {
            return [
                'ok' => mhnz_location_allows_pincode($pdo, $locationId, $pincode),
                'method' => 'pincode',
            ];
        }

        return [
            'ok' => false,
            'method' => $hasPolygon ? 'polygon' : 'pincode',
        ];
    }
}

if (!function_exists('mhnz_validate_order_items_delivery_for_address')) {
    function mhnz_validate_order_items_delivery_for_address(PDO $pdo, array $orderItemsPayload, array $addressContext): array
    {
        $shopIds = [];
        foreach ($orderItemsPayload as $item) {
            $shopId = (int) ($item['shop_id'] ?? 0);
            if ($shopId > 0) {
                $shopIds[$shopId] = $shopId;
            }
        }

        if ($shopIds === []) {
            return [
                'ok' => true,
                'message' => 'Delivery validation skipped.',
            ];
        }

        $placeholders = implode(',', array_fill(0, count($shopIds), '?'));
        $stmt = $pdo->prepare("
            SELECT s.id, s.shop_name, s.location_id, l.location_name
            FROM shops s
            LEFT JOIN locations l ON l.location_id = s.location_id
            WHERE s.id IN ($placeholders)
        ");
        $stmt->execute(array_values($shopIds));

        $shops = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $shops[(int) ($row['id'] ?? 0)] = $row;
        }

        foreach ($shopIds as $shopId) {
            $shop = $shops[$shopId] ?? null;
            $locationId = (int) ($shop['location_id'] ?? 0);

            if (!$shop || $locationId <= 0) {
                return [
                    'ok' => false,
                    'message' => 'No delivery available for this location',
                    'shop_id' => $shopId,
                    'shop_name' => (string) ($shop['shop_name'] ?? ''),
                    'location_id' => $locationId,
                ];
            }

            $result = mhnz_validate_location_delivery_for_address($pdo, $locationId, $addressContext);
            if (!$result['ok']) {
                return [
                    'ok' => false,
                    'message' => 'No delivery available for this location',
                    'shop_id' => $shopId,
                    'shop_name' => (string) ($shop['shop_name'] ?? ''),
                    'location_id' => $locationId,
                    'location_name' => (string) ($shop['location_name'] ?? ''),
                    'method' => $result['method'] ?? null,
                ];
            }
        }

        return [
            'ok' => true,
            'message' => 'Delivery available for selected address.',
        ];
    }
}
