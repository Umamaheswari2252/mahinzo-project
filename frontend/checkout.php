<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/payment_config.php';
require_once __DIR__ . '/includes/order_access.php';
require_once __DIR__ . '/includes/cart_totals.php';
require_once __DIR__ . '/includes/shop_delivery_validation.php';
require_once __DIR__ . '/includes/order_bill_email_helper.php';

// Clear any pending payment session data when user returns to checkout
// This ensures fresh checkout process if user clicked back from payment page
unset($_SESSION['pending_order_data']);
unset($_SESSION['pending_order_amount']);
unset($_SESSION['pending_order_id']);
unset($_SESSION['razorpay_order_id']);

// Check if this is a prebooking checkout
$isPrebookingCheckout = isset($_GET['prebooking_id']) && !empty($_GET['prebooking_id']);
$prebooking = null;

if ($isPrebookingCheckout) {
    $prebookingId = (int)$_GET['prebooking_id'];
    $userId = $_SESSION['user_id'] ?? 0;
    
    if ($prebookingId > 0 && $userId > 0) {
        $stmt = $pdo->prepare("
            SELECT 
                p.*,
                pm.display_name as product_display_name,
                pm.tamil_name as product_tamil_name,
                pm.image_path as product_image_path,
                s.shop_name,
                s.shop_phone,
                s.area as shop_area,
                s.city as shop_city
            FROM prebookings p
            LEFT JOIN product_master pm ON pm.id = p.product_master_id
            LEFT JOIN shops s ON s.id = p.shop_id
            WHERE p.id = ? AND p.customer_id = ? AND p.status = 'confirmed'
        ");
        $stmt->execute([$prebookingId, $userId]);
        $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$prebooking) {
            $_SESSION['error_message'] = 'Prebooking not found or not yet confirmed by shop';
            header('Location: orders.php');
            exit;
        }
        
        // Store prebooking ID for later use
        $_SESSION['checkout_prebooking_id'] = $prebookingId;
        
        // Create a simple cart display (won't go through inventory validation)
        $_SESSION['prebooking_display_cart'] = [
            [
                'product_name' => $prebooking['product_name'],
                'variant_name' => number_format($prebooking['quantity'], 2) . ' kg',
                'price' => (float)$prebooking['unit_price'],
                'qty' => (float)$prebooking['quantity'],
            ]
        ];
    }
}

$cart = $isPrebookingCheckout ? ($_SESSION['prebooking_display_cart'] ?? []) : ($_SESSION['cart'] ?? []);

if (empty($cart)) {
    require_once __DIR__ . '/includes/header.php';
    echo "<p>Your cart is empty.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Calculate totals
if ($isPrebookingCheckout && $prebooking) {
    // For prebooking: Calculate fees like normal products
    $subtotalAmount = (float)$prebooking['total_amount'];
    
    // Calculate handling fee based on subtotal (like normal products)
    if (!defined('MHNZ_HANDLING_FEE_PERCENT')) {
        define('MHNZ_HANDLING_FEE_PERCENT', 2.0);
    }
    if (!defined('MHNZ_HANDLING_FEE_WAIVER_MIN_SUBTOTAL')) {
        define('MHNZ_HANDLING_FEE_WAIVER_MIN_SUBTOTAL', 500.0);
    }
    
    $handlingFeeOriginal = ($subtotalAmount * MHNZ_HANDLING_FEE_PERCENT) / 100;
    $handlingFeePayable = ($subtotalAmount >= MHNZ_HANDLING_FEE_WAIVER_MIN_SUBTOTAL) ? 0.00 : $handlingFeeOriginal;
    
    // Delivery fee (can be updated by address selection, default to base fee)
    if (!defined('MHNZ_DELIVERY_BASE_FEE')) {
        define('MHNZ_DELIVERY_BASE_FEE', 40.0);
    }
    $deliveryFee = MHNZ_DELIVERY_BASE_FEE;
    
    $totalAmount = $subtotalAmount + $handlingFeePayable + $deliveryFee;
} else {
    $cartTotals = mhnz_calculate_cart_totals($cart);
    $subtotalAmount = (float) $cartTotals['subtotal'];
    $totalAmount = (float) $cartTotals['grand_total'];
    $deliveryFee = (float) $cartTotals['delivery_fee'];
    $handlingFeeOriginal = (float) $cartTotals['handling_fee_original'];
    $handlingFeePayable = (float) $cartTotals['handling_fee_payable'];
}

function checkout_create_address_form(string $fallback_location = ''): array
{
    return [
        'address_type' => 'Home',
        'location_name' => $fallback_location,
        'current_location_used' => '0',
        'place_name' => '',
        'flat_floor' => '',
        'building_name' => '',
        'street_address' => '',
        'landmark' => '',
        'area' => '',
        'city' => '',
        'state' => 'Tamil Nadu',
        'address_pincode' => '',
        'address_latitude' => '',
        'address_longitude' => '',
        'is_default' => '0',
        'form_mode' => 'new',
        'original_address_type' => '',
    ];
}

function checkout_sanitize_address_entry(array $entry, string $fallback_location = ''): array
{
    return [
        'type' => isset($entry['type']) ? ucfirst(strtolower(trim($entry['type']))) : 'Home',
        'location' => trim($entry['location'] ?? $fallback_location),
        'street' => trim($entry['street'] ?? ''),
        'landmark' => trim($entry['landmark'] ?? ''),
        'place_name' => trim($entry['place_name'] ?? ''),
        'db_id' => isset($entry['db_id']) ? (int) $entry['db_id'] : 0,
        'pincode' => trim((string) ($entry['pincode'] ?? '')),
        'latitude' => (($entry['latitude'] ?? '') !== '' && ($entry['latitude'] ?? null) !== null) ? (float) $entry['latitude'] : null,
        'longitude' => (($entry['longitude'] ?? '') !== '' && ($entry['longitude'] ?? null) !== null) ? (float) $entry['longitude'] : null,
        'area' => trim((string) ($entry['area'] ?? '')),
        'city' => trim((string) ($entry['city'] ?? '')),
        'state' => trim((string) ($entry['state'] ?? 'Tamil Nadu')),
        'is_default' => !empty($entry['is_default']) ? '1' : '0',
    ];
}

function checkout_normalize_address_type(string $address_type): string
{
    $normalized_type = ucfirst(strtolower(trim($address_type)));
    return in_array($normalized_type, ['Home', 'Work', 'Other'], true) ? $normalized_type : 'Home';
}

function checkout_sort_addresses(array $addresses): array
{
    $order = [
        'Home' => 0,
        'Work' => 1,
        'Other' => 2,
    ];

    usort($addresses, static function (array $left, array $right) use ($order): int {
        return ($order[$left['type']] ?? 99) <=> ($order[$right['type']] ?? 99);
    });

    return array_values($addresses);
}

function checkout_clean_address_part(string $value): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
    $value = preg_replace('/^(flat\s*\/\s*floor|building\s*name)\s*:\s*/i', '', (string) $value);

    return trim((string) $value, " ,");
}

function checkout_unique_address_parts(array $parts): array
{
    $seen = [];
    $normalized_parts = [];

    foreach ($parts as $part) {
        $segments = preg_split('/\s*,\s*/', (string) $part) ?: [];

        foreach ($segments as $segment) {
            $clean_part = checkout_clean_address_part((string) $segment);
            if ($clean_part === '') {
                continue;
            }

            $key = strtolower($clean_part);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized_parts[] = $clean_part;
        }
    }

    return $normalized_parts;
}

function checkout_compose_street_address(string $street_address, string $flat_floor = '', string $building_name = ''): string
{
    return implode(', ', checkout_unique_address_parts([
        $flat_floor,
        $building_name,
        $street_address,
    ]));
}

function checkout_build_manual_address_query(array $address_form): string
{
    $parts = [
        (string) ($address_form['flat_floor'] ?? ''),
        (string) ($address_form['building_name'] ?? ''),
        (string) ($address_form['street_address'] ?? ''),
        (string) ($address_form['landmark'] ?? ''),
        (string) ($address_form['area'] ?? ''),
        (string) ($address_form['city'] ?? ''),
        (string) ($address_form['state'] ?? ''),
        (string) ($address_form['address_pincode'] ?? ''),
        (string) ($address_form['location_name'] ?? ''),
    ];

    return implode(', ', checkout_unique_address_parts($parts));
}

function checkout_compose_locality_line(array $address): string
{
    $parts = checkout_unique_address_parts([
        (string) ($address['location'] ?? ''),
        (string) ($address['area'] ?? ''),
        (string) ($address['city'] ?? ''),
    ]);

    $locality = implode(', ', $parts);
    $pincode = preg_replace('/\D+/', '', (string) ($address['pincode'] ?? '')) ?? '';

    if ($pincode !== '') {
        return $locality !== '' ? $locality . ' - ' . $pincode : $pincode;
    }

    return $locality;
}

function checkout_normalize_location_token(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '', $value) ?? '';

    return $value;
}

function checkout_resolve_selected_location_candidate(array $address_form, string $fallback_location = ''): ?array
{
    $sessionCoordinates = $_SESSION['user_coordinates'] ?? null;
    if (!is_array($sessionCoordinates)) {
        return null;
    }

    $latitude = isset($sessionCoordinates['lat']) ? (float) $sessionCoordinates['lat'] : null;
    $longitude = isset($sessionCoordinates['lng']) ? (float) $sessionCoordinates['lng'] : null;
    if (!mhnz_validate_coordinate_range($latitude, $longitude)) {
        return null;
    }

    $selectedLocation = trim((string) ($_SESSION['user_location'] ?? $fallback_location));
    $selectedToken = checkout_normalize_location_token($selectedLocation);
    if ($selectedToken === '') {
        return null;
    }

    $candidateParts = [
        (string) ($address_form['location_name'] ?? ''),
        (string) ($address_form['city'] ?? ''),
        $fallback_location,
    ];

    $matchesSelectedLocation = false;
    $hasConflictingLocation = false;
    foreach ($candidateParts as $part) {
        $normalizedPart = checkout_normalize_location_token((string) $part);
        if ($normalizedPart === '') {
            continue;
        }

        if (
            str_contains($normalizedPart, $selectedToken)
            || str_contains($selectedToken, $normalizedPart)
        ) {
            $matchesSelectedLocation = true;
            continue;
        }

        if (strlen($normalizedPart) >= 4) {
            $hasConflictingLocation = true;
        }
    }

    if (!$matchesSelectedLocation || $hasConflictingLocation) {
        return null;
    }

    return [
        'latitude' => $latitude,
        'longitude' => $longitude,
        'location_name' => $selectedLocation,
        'street_address' => trim((string) ($address_form['street_address'] ?? '')),
        'landmark' => trim((string) ($address_form['landmark'] ?? '')),
        'area' => trim((string) ($address_form['area'] ?? '')),
        'city' => trim((string) ($address_form['city'] ?? '')),
        'state' => trim((string) ($address_form['state'] ?? 'Tamil Nadu')),
        'pincode' => trim((string) ($address_form['address_pincode'] ?? '')),
        'source' => 'selected_location',
    ];
}

function checkout_resolve_manual_address_candidate(PDO $pdo, array $address_form): ?array
{
    $query = checkout_build_manual_address_query($address_form);
    if (strlen($query) < 3) {
        return null;
    }

    foreach (mhnz_geocode_search_candidates($query, 5) as $addressPayload) {
        $candidate_latitude = isset($addressPayload['latitude']) ? (float) $addressPayload['latitude'] : null;
        $candidate_longitude = isset($addressPayload['longitude']) ? (float) $addressPayload['longitude'] : null;

        if (!mhnz_validate_coordinate_range($candidate_latitude, $candidate_longitude)) {
            continue;
        }

        $boundary_match = mhnz_match_service_location_by_coordinates($pdo, $candidate_latitude, $candidate_longitude);
        if (empty($boundary_match['available'])) {
            continue;
        }

        return [
            'latitude' => $candidate_latitude,
            'longitude' => $candidate_longitude,
            'location_name' => trim((string) ($addressPayload['location_name'] ?? '')),
            'street_address' => trim((string) ($addressPayload['street_address'] ?? '')),
            'landmark' => trim((string) ($addressPayload['landmark'] ?? '')),
            'area' => trim((string) ($addressPayload['area'] ?? '')),
            'city' => trim((string) ($addressPayload['city'] ?? '')),
            'state' => trim((string) ($addressPayload['state'] ?? 'Tamil Nadu')),
            'pincode' => trim((string) ($addressPayload['pincode'] ?? '')),
        ];
    }

    return null;
}

function checkout_format_selected_address(array $address): string
{
    $address = checkout_sanitize_address_entry($address);
    $parts = [];
    $locality_line = checkout_compose_locality_line($address);

    if ($address['type'] === 'Other' && $address['place_name'] !== '') {
        $parts[] = $address['place_name'];
    } else {
        $parts[] = $address['type'];
    }

    if ($address['street'] !== '') {
        $parts[] = $address['street'];
    }

    if ($address['landmark'] !== '') {
        $parts[] = 'Landmark: ' . $address['landmark'];
    }

    if ($locality_line !== '' && strcasecmp($locality_line, 'Saved Address') !== 0) {
        $parts[] = $locality_line;
    }

    return implode("\n", array_values(array_filter($parts, static function ($value) {
        return trim((string) $value) !== '';
    })));
}

function checkout_format_address_preview(array $address): string
{
    $address = checkout_sanitize_address_entry($address);
    $locality_line = checkout_compose_locality_line($address);

    return implode(', ', array_values(array_filter([
        $address['street'] !== '' ? preg_replace("/\s+/", ' ', str_replace("\n", ', ', $address['street'])) : '',
        $address['landmark'] !== '' ? 'Landmark: ' . $address['landmark'] : '',
        $locality_line !== '' ? $locality_line : '',
    ], static function ($value) {
        return trim((string) $value) !== '';
    })));
}

function checkout_address_title(array $address): string
{
    $address = checkout_sanitize_address_entry($address);

    if ($address['type'] === 'Other' && $address['place_name'] !== '') {
        return $address['place_name'];
    }

    return $address['type'];
}

function checkout_address_icon(string $type): string
{
    if ($type === 'Work') {
        return 'fa-solid fa-briefcase';
    }

    if ($type === 'Other') {
        return 'fa-solid fa-location-dot';
    }

    return 'fa-solid fa-house';
}

function checkout_normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    if (strlen($digits) > 10) {
        $digits = substr($digits, -10);
    }

    return $digits;
}

function checkout_consume_flash(): array
{
    $flash = $_SESSION['checkout_flash'] ?? [];

    if (!is_array($flash)) {
        $flash = [];
    }

    unset($_SESSION['checkout_flash']);

    return $flash;
}

function checkout_redirect_with_flash(array $flash): void
{
    $_SESSION['checkout_flash'] = $flash;
    header('Location: checkout.php');
    exit;
}

$checkout_flash = checkout_consume_flash();
$checkout_flash_form = is_array($checkout_flash['form'] ?? null) ? $checkout_flash['form'] : [];
$fallback_location = trim((string) ($_SESSION['user_location'] ?? ''));
$autofill_name = trim((string) ($checkout_flash_form['customer_name'] ?? $_POST['customer_name'] ?? ''));
$autofill_phone = checkout_normalize_phone((string) ($checkout_flash_form['customer_phone'] ?? $_POST['customer_phone'] ?? ''));
$address_value = trim((string) ($checkout_flash_form['address'] ?? $_POST['address'] ?? ''));
$selected_address_id = (int) ($checkout_flash_form['selected_address_id'] ?? $_POST['selected_address_id'] ?? 0);
$selected_payment_method = (string) ($checkout_flash_form['payment_method'] ?? $_POST['payment_method'] ?? 'ONLINE');
$saved_addresses = [];
$show_saved_address_picker = !empty($_SESSION['user_id']);
$selected_address_title = 'Select your address';
$selected_address_preview = 'Choose one saved address for this delivery.';
$selected_address_index = null;
$address_form = checkout_create_address_form($fallback_location);
$show_address_modal = !empty($checkout_flash['show_address_modal']);
$success_message = trim((string) ($checkout_flash['success_message'] ?? ''));
$error = trim((string) ($checkout_flash['error'] ?? ''));
$userRow = [];

if (!in_array($selected_payment_method, ['ONLINE', 'COD'], true)) {
    $selected_payment_method = 'ONLINE';
}

if (!empty($checkout_flash['address_form']) && is_array($checkout_flash['address_form'])) {
    $address_form = array_merge($address_form, $checkout_flash['address_form']);
}

if (!empty($_SESSION['user_id'])) {
    $uid = (int) $_SESSION['user_id'];
    
    // Fetch user profile data for name and phone
    $stmt = $pdo->prepare("SELECT name, phone FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$uid]);

    if ($fetched_user = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $userRow = $fetched_user;

        if ($autofill_name === '') {
            $autofill_name = trim((string) ($userRow['name'] ?? ''));
        }

        if ($autofill_phone === '') {
            $autofill_phone = checkout_normalize_phone((string) ($userRow['phone'] ?? ''));
        }
    }
    
    // Fetch addresses from user_addresses table
    $stmt = $pdo->prepare("
        SELECT id, address_type, place_name, flat_number, building_name, 
               street_address, landmark, area, city, state, pincode, latitude, longitude, is_default
        FROM user_addresses 
        WHERE user_id = ?
        ORDER BY is_default DESC, id DESC
    ");
    $stmt->execute([$uid]);
    $db_addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Convert database addresses to checkout format
    $saved_addresses = [];
    foreach ($db_addresses as $addr) {
        $location_parts = array_filter([
            trim($addr['area'] ?? ''),
            trim($addr['city'] ?? ''),
        ]);

        $saved_addresses[] = [
            'type' => ucfirst(strtolower(trim($addr['address_type'] ?? 'Home'))),
            'location' => !empty($location_parts) ? implode(', ', $location_parts) : $fallback_location,
            'street' => checkout_compose_street_address(
                (string) ($addr['street_address'] ?? ''),
                (string) ($addr['flat_number'] ?? ''),
                (string) ($addr['building_name'] ?? '')
            ),
            'landmark' => trim($addr['landmark'] ?? ''),
            'place_name' => trim($addr['place_name'] ?? ''),
            'pincode' => trim((string) ($addr['pincode'] ?? '')),
            'latitude' => ($addr['latitude'] ?? null) !== null ? (float) $addr['latitude'] : null,
            'longitude' => ($addr['longitude'] ?? null) !== null ? (float) $addr['longitude'] : null,
            'area' => trim((string) ($addr['area'] ?? '')),
            'city' => trim((string) ($addr['city'] ?? '')),
            'state' => trim((string) ($addr['state'] ?? 'Tamil Nadu')),
            'is_default' => !empty($addr['is_default']) ? '1' : '0',
            'db_id' => $addr['id'], // Store database ID for updates
        ];
    }
    
    $saved_addresses = checkout_sort_addresses($saved_addresses);
}

$is_save_address_request = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (
        isset($_POST['save_address'])
        || trim((string) ($_POST['address_form_action'] ?? '')) === 'save_address'
    );

if ($is_save_address_request) {
    $show_address_modal = true;
    $address_form = [
        'address_type' => trim((string) ($_POST['address_type'] ?? 'Home')),
        'place_name' => trim((string) ($_POST['place_name'] ?? '')),
        'location_name' => trim((string) ($_POST['location_name'] ?? $_POST['location_search'] ?? '')),
        'current_location_used' => ($_POST['current_location_used'] ?? '0') === '1' ? '1' : '0',
        'flat_floor' => trim((string) ($_POST['flat_floor'] ?? '')),
        'building_name' => trim((string) ($_POST['building_name'] ?? '')),
        'street_address' => trim((string) ($_POST['street_address'] ?? '')),
        'landmark' => trim((string) ($_POST['landmark'] ?? '')),
        'area' => trim((string) ($_POST['area'] ?? '')),
        'city' => trim((string) ($_POST['city'] ?? '')),
        'state' => trim((string) ($_POST['state'] ?? 'Tamil Nadu')),
        'address_pincode' => trim((string) ($_POST['address_pincode'] ?? '')),
        'address_latitude' => trim((string) ($_POST['address_latitude'] ?? '')),
        'address_longitude' => trim((string) ($_POST['address_longitude'] ?? '')),
        'is_default' => isset($_POST['is_default']) ? '1' : '0',
        'form_mode' => trim((string) ($_POST['address_form_mode'] ?? 'new')),
        'original_address_type' => trim((string) ($_POST['original_address_type'] ?? '')),
    ];

    if (!in_array($address_form['address_type'], ['Home', 'Work', 'Other'], true)) {
        $address_form['address_type'] = 'Home';
    }

    if (!in_array($address_form['form_mode'], ['new', 'edit'], true)) {
        $address_form['form_mode'] = 'new';
    }

    if (!in_array($address_form['original_address_type'], ['Home', 'Work', 'Other'], true)) {
        $address_form['original_address_type'] = '';
    }

    if ($address_form['address_type'] !== 'Other') {
        $address_form['place_name'] = '';
    }

    if ($address_form['location_name'] === '') {
        $address_form['location_name'] = implode(', ', array_filter([
            $address_form['area'],
            $address_form['city'],
        ]));
    }

    if (!$show_saved_address_picker || empty($_SESSION['user_id'])) {
        $error = 'Please log in to save a delivery address.';
    } elseif ($address_form['city'] === '') {
        $error = 'City is required.';
    } elseif ($address_form['address_pincode'] === '') {
        $error = 'Pincode is required.';
    } elseif (!preg_match('/^\d{6}$/', $address_form['address_pincode'])) {
        $error = 'Enter a valid 6-digit pincode.';
    } elseif ($address_form['street_address'] === '') {
        $error = 'Complete address is required.';
    } elseif (
        $address_form['current_location_used'] === '1'
        && $address_form['flat_floor'] === ''
        && $address_form['building_name'] === ''
    ) {
        $error = 'Enter flat / floor or building name for the current location address.';
    } else {
        try {
            $pdo->beginTransaction();

            $saved_address_types = [];
            foreach ($saved_addresses as $saved_address) {
                if (!is_array($saved_address) || !isset($saved_address['type'])) {
                    continue;
                }

                $saved_address_types[(string) $saved_address['type']] = true;
            }

            $is_locked_primary_type = in_array($address_form['address_type'], ['Home', 'Work'], true)
                && isset($saved_address_types[$address_form['address_type']])
                && !(
                    $address_form['form_mode'] === 'edit'
                    && $address_form['original_address_type'] === $address_form['address_type']
                );

            if ($is_locked_primary_type) {
                throw new RuntimeException($address_form['address_type'] . ' address already exists. Please edit it from your profile.');
            }

            $base_addresses = [];
            foreach ($saved_addresses as $saved_address) {
                if (!is_array($saved_address)) {
                    continue;
                }

                if (
                    $address_form['form_mode'] === 'edit'
                    && ($saved_address['type'] ?? '') === $address_form['original_address_type']
                ) {
                    continue;
                }

                $base_addresses[] = $saved_address;
            }

            $saved_type = $address_form['address_type'];
            
            // Parse area/city from location_name (format: "Area, City" or just "Area")
            $location_parts = array_map('trim', explode(',', $address_form['location_name']));
            $area = $address_form['area'] !== '' ? $address_form['area'] : ($location_parts[0] ?? '');
            $city = $address_form['city'] !== '' ? $address_form['city'] : ($location_parts[1] ?? $location_parts[0] ?? 'Not specified');
            
            // Store flat/building/street separately so checkout and saved-address views can render the full address cleanly.
            $flat_number = trim((string) $address_form['flat_floor']);
            $building_name = trim((string) $address_form['building_name']);
            $street_address = trim((string) $address_form['street_address']);
            $composedStreetAddress = checkout_compose_street_address($street_address, $flat_number, $building_name);
            $resolvedPincode = trim($address_form['address_pincode']);
            if ($resolvedPincode === '' || $resolvedPincode === '000000') {
                $resolvedPincode = mhnz_checkout_extract_pincode(implode(', ', array_filter([
                    $address_form['location_name'],
                    $composedStreetAddress,
                    $address_form['landmark'],
                ])));
            }

	            $resolvedLatitude = is_numeric($address_form['address_latitude']) ? (float) $address_form['address_latitude'] : null;
	            $resolvedLongitude = is_numeric($address_form['address_longitude']) ? (float) $address_form['address_longitude'] : null;

                if (!mhnz_validate_coordinate_range($resolvedLatitude, $resolvedLongitude)) {
                    $manualCandidate = checkout_resolve_manual_address_candidate($pdo, $address_form);

                    if ($manualCandidate) {
                        $resolvedLatitude = (float) $manualCandidate['latitude'];
                        $resolvedLongitude = (float) $manualCandidate['longitude'];
                        $address_form['address_latitude'] = (string) $resolvedLatitude;
                        $address_form['address_longitude'] = (string) $resolvedLongitude;

                        if ($address_form['location_name'] === '' && $manualCandidate['location_name'] !== '') {
                            $address_form['location_name'] = $manualCandidate['location_name'];
                        }

                        if ($address_form['landmark'] === '' && $manualCandidate['landmark'] !== '') {
                            $address_form['landmark'] = $manualCandidate['landmark'];
                        }

                        if (($area ?? '') === '' && $manualCandidate['area'] !== '') {
                            $area = $manualCandidate['area'];
                        }

                        if (($city ?? '') === '' || ($city ?? '') === 'Not specified') {
                            if ($manualCandidate['city'] !== '') {
                                $city = $manualCandidate['city'];
                            }
                        }

                        if ($address_form['state'] === '' && $manualCandidate['state'] !== '') {
                            $address_form['state'] = $manualCandidate['state'];
                        }

                        if (($resolvedPincode === '' || $resolvedPincode === '000000') && $manualCandidate['pincode'] !== '') {
                            $resolvedPincode = $manualCandidate['pincode'];
                        }
                    }
                }

                if (!mhnz_validate_coordinate_range($resolvedLatitude, $resolvedLongitude)) {
                    $selectedLocationCandidate = checkout_resolve_selected_location_candidate($address_form, $fallback_location);

                    if ($selectedLocationCandidate) {
                        $resolvedLatitude = (float) $selectedLocationCandidate['latitude'];
                        $resolvedLongitude = (float) $selectedLocationCandidate['longitude'];
                        $address_form['address_latitude'] = (string) $resolvedLatitude;
                        $address_form['address_longitude'] = (string) $resolvedLongitude;

                        if ($address_form['location_name'] === '' && $selectedLocationCandidate['location_name'] !== '') {
                            $address_form['location_name'] = $selectedLocationCandidate['location_name'];
                        }

                        if (($area ?? '') === '' && $selectedLocationCandidate['area'] !== '') {
                            $area = $selectedLocationCandidate['area'];
                        }

                        if (($city ?? '') === '' || ($city ?? '') === 'Not specified') {
                            if ($selectedLocationCandidate['city'] !== '') {
                                $city = $selectedLocationCandidate['city'];
                            }
                        }

                        if ($address_form['state'] === '' && $selectedLocationCandidate['state'] !== '') {
                            $address_form['state'] = $selectedLocationCandidate['state'];
                        }
                    }
                }

                if (!mhnz_validate_coordinate_range($resolvedLatitude, $resolvedLongitude)) {
                    throw new RuntimeException('Use current location, Verify Typed Address, or search and select a deliverable address before saving.');
                }

                $boundaryMatch = mhnz_match_service_location_by_coordinates($pdo, $resolvedLatitude, $resolvedLongitude);
                if (empty($boundaryMatch['available'])) {
                    throw new RuntimeException($boundaryMatch['message'] ?? 'This address is outside our delivery boundary.');
                }
	            
	            //Check if editing existing address (find db_id by matching type)
	            $updating_db_id = null;
            if ($address_form['form_mode'] === 'edit') {
                foreach ($saved_addresses as $saved_address) {
                    if (($saved_address['type'] ?? '') === $address_form['original_address_type']) {
                        $updating_db_id = $saved_address['db_id'] ?? null;
                        break;
                    }
                }
            }
            
            if ($updating_db_id) {
                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                    $stmt->execute([(int) $_SESSION['user_id']]);
                }

                // Update existing address
                $stmt = $pdo->prepare("
                    UPDATE user_addresses SET
                        address_type = ?,
                        place_name = ?,
                        flat_number = ?,
                        building_name = ?,
                        street_address = ?,
                        landmark = ?,
                        area = ?,
                        city = ?,
                        state = ?,
                        pincode = ?,
                        latitude = ?,
                        longitude = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([
                    $saved_type,
                    $address_form['place_name'],
                    $flat_number,
                    $building_name,
                    $street_address,
                    $address_form['landmark'],
                    $area,
                    $city,
                    $address_form['state'] !== '' ? $address_form['state'] : 'Tamil Nadu',
                    $resolvedPincode !== '' ? $resolvedPincode : '000000',
                    $resolvedLatitude,
                    $resolvedLongitude,
                    $updating_db_id,
                    (int) $_SESSION['user_id']
                ]);

                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?");
                    $stmt->execute([$updating_db_id, (int) $_SESSION['user_id']]);
                }

                $selected_address_id = (int) $updating_db_id;
            } else {
                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                    $stmt->execute([(int) $_SESSION['user_id']]);
                }

                // Insert new address
                $stmt = $pdo->prepare("
                    INSERT INTO user_addresses (
                        user_id, address_type, place_name,
                        flat_number, building_name, street_address, landmark,
                        area, city, state, pincode, latitude, longitude, is_default
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $is_first_address = empty($saved_addresses) ? 1 : 0;
                $stmt->execute([
                    (int) $_SESSION['user_id'],
                    $saved_type,
                    $address_form['place_name'],
                    $flat_number,
                    $building_name,
                    $street_address,
                    $address_form['landmark'],
                    $area,
                    $city,
                    $address_form['state'] !== '' ? $address_form['state'] : 'Tamil Nadu',
                    $resolvedPincode !== '' ? $resolvedPincode : '000000',
                    $resolvedLatitude,
                    $resolvedLongitude,
                    $address_form['is_default'] === '1' ? 1 : $is_first_address
                ]);
                $selected_address_id = (int) $pdo->lastInsertId();
            }

            $pdo->commit();
            
            $stmt = $pdo->prepare("
                SELECT id, address_type, place_name, flat_number, building_name, 
                       street_address, landmark, area, city, state, pincode, latitude, longitude, is_default
                FROM user_addresses 
                WHERE user_id = ?
                ORDER BY is_default DESC, id DESC
            ");
            $stmt->execute([(int) $_SESSION['user_id']]);
            $db_addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Convert to checkout format
            $saved_addresses = [];
            foreach ($db_addresses as $addr) {
                $location_parts = array_filter([
                    trim($addr['area'] ?? ''),
                    trim($addr['city'] ?? ''),
                ]);

            $saved_addresses[] = [
                'type' => ucfirst(strtolower(trim($addr['address_type'] ?? 'Home'))),
                'location' => !empty($location_parts) ? implode(', ', $location_parts) : $fallback_location,
                'street' => checkout_compose_street_address(
                    (string) ($addr['street_address'] ?? ''),
                        (string) ($addr['flat_number'] ?? ''),
                        (string) ($addr['building_name'] ?? '')
                    ),
                    'landmark' => trim($addr['landmark'] ?? ''),
                'place_name' => trim($addr['place_name'] ?? ''),
                'pincode' => trim((string) ($addr['pincode'] ?? '')),
                'latitude' => ($addr['latitude'] ?? null) !== null ? (float) $addr['latitude'] : null,
                'longitude' => ($addr['longitude'] ?? null) !== null ? (float) $addr['longitude'] : null,
                'area' => trim((string) ($addr['area'] ?? '')),
                'city' => trim((string) ($addr['city'] ?? '')),
                'state' => trim((string) ($addr['state'] ?? 'Tamil Nadu')),
                'is_default' => !empty($addr['is_default']) ? '1' : '0',
                'db_id' => $addr['id'],
            ];
        }
            
            $saved_addresses = checkout_sort_addresses($saved_addresses);
            $address_form = checkout_create_address_form($fallback_location);
            $show_address_modal = false;
            $success_message = $saved_type . ' address saved successfully!';

            foreach ($saved_addresses as $saved_address) {
                if ($selected_address_id > 0 && (int) ($saved_address['db_id'] ?? 0) !== $selected_address_id) {
                    continue;
                }

                if ($selected_address_id <= 0 && ($saved_address['type'] ?? '') !== $saved_type) {
                    continue;
                }

                $address_value = checkout_format_selected_address($saved_address);
                break;
            }
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Error saving address: ' . $e->getMessage();
        }
    }

    checkout_redirect_with_flash([
        'form' => [
            'customer_name' => $autofill_name,
            'customer_phone' => $autofill_phone,
            'address' => $address_value,
            'selected_address_id' => $selected_address_id,
            'payment_method' => $selected_payment_method,
        ],
        'address_form' => $address_form,
        'show_address_modal' => $show_address_modal,
        'success_message' => $success_message,
        'error' => $error,
    ]);
}

$saved_primary_address_types = [];
foreach ($saved_addresses as $saved_address) {
    if (!is_array($saved_address) || !isset($saved_address['type'])) {
        continue;
    }

    $saved_primary_address_types[] = (string) $saved_address['type'];
}
$saved_primary_address_types = array_values(array_unique($saved_primary_address_types));

// Skip address validation for prebooking (doesn't need inventory mapping)
if (!$isPrebookingCheckout) {
    $saved_address_validation_payload = mhnz_build_order_items_payload_from_cart($pdo, $cart);
} else {
    $saved_address_validation_payload = [];
}

foreach ($saved_addresses as $index => &$saved_address) {
    $saved_address = checkout_sanitize_address_entry($saved_address, $fallback_location);
    $saved_address['formatted_value'] = checkout_format_selected_address($saved_address);
    $saved_address['preview'] = checkout_format_address_preview($saved_address);
    $saved_address['title'] = checkout_address_title($saved_address);
    $saved_address['icon'] = checkout_address_icon($saved_address['type']);
    
    // Skip delivery validation for prebooking
    if (!$isPrebookingCheckout) {
        $saved_address['delivery_validation'] = mhnz_validate_order_items_delivery_for_address($pdo, $saved_address_validation_payload, [
            'address_id' => (int) ($saved_address['db_id'] ?? 0),
            'address' => $saved_address['formatted_value'],
            'pincode' => trim((string) ($saved_address['pincode'] ?? '')),
            'latitude' => $saved_address['latitude'],
            'longitude' => $saved_address['longitude'],
        ]);
        $saved_address['is_serviceable'] = !empty($saved_address['delivery_validation']['ok']);
        $saved_address['delivery_fee_data'] = mhnz_calculate_delivery_fee_for_address_context($pdo, $saved_address);
        $saved_address['delivery_fee'] = (float) ($saved_address['delivery_fee_data']['fee'] ?? MHNZ_DELIVERY_BASE_FEE);
        $saved_address['total_amount'] = $subtotalAmount + $handlingFeePayable + $saved_address['delivery_fee'];
    } else {
        // Prebooking: Skip validation, assume serviceable
        $saved_address['delivery_validation'] = ['ok' => true];
        $saved_address['is_serviceable'] = true;
        $saved_address['delivery_fee_data'] = ['fee' => 0];
        $saved_address['delivery_fee'] = 0;
        $saved_address['total_amount'] = $subtotalAmount;
    }

    if (
        !empty($saved_address['is_serviceable'])
        && $selected_address_id > 0
        && (int) ($saved_address['db_id'] ?? 0) === $selected_address_id
    ) {
        $selected_address_index = $index;
        $address_value = $saved_address['formatted_value'];
    } elseif (
        !empty($saved_address['is_serviceable'])
        && $address_value !== ''
        && $saved_address['formatted_value'] === $address_value
    ) {
        $selected_address_index = $index;
        $selected_address_id = (int) ($saved_address['db_id'] ?? 0);
    }
}
unset($saved_address);

if ($show_saved_address_picker && $selected_address_index === null && $saved_addresses !== []) {
    foreach ($saved_addresses as $candidateIndex => $candidateAddress) {
        if (empty($candidateAddress['is_serviceable'])) {
            continue;
        }

        $selected_address_index = $candidateIndex;
        $address_value = $candidateAddress['formatted_value'];
        $selected_address_id = (int) ($candidateAddress['db_id'] ?? 0);
        break;
    }
}

if ($show_saved_address_picker && $selected_address_index === null) {
    $address_value = '';
    $selected_address_id = 0;
}

if ($show_saved_address_picker && $selected_address_index !== null && isset($saved_addresses[$selected_address_index])) {
    $selected_address_title = $saved_addresses[$selected_address_index]['title'];
    $selected_address_preview = $saved_addresses[$selected_address_index]['preview'];
    $selected_address_id = (int) ($saved_addresses[$selected_address_index]['db_id'] ?? 0);
    $deliveryFee = (float) ($saved_addresses[$selected_address_index]['delivery_fee'] ?? $deliveryFee);
    $totalAmount = (float) ($saved_addresses[$selected_address_index]['total_amount'] ?? ($subtotalAmount + $handlingFeePayable + $deliveryFee));
} elseif ($show_saved_address_picker && $address_value !== '') {
    $selected_address_title = 'Selected Address';
    $selected_address_preview = preg_replace("/\s+/", ' ', str_replace("\n", ', ', $address_value));
} elseif ($show_saved_address_picker && $saved_addresses === []) {
    $selected_address_title = 'No saved address yet';
    $selected_address_preview = 'Add your Home, Work or Other address here and apply it instantly.';
} elseif ($show_saved_address_picker) {
    $selected_address_title = 'No deliverable saved address';
    $selected_address_preview = 'Add or update an address that falls inside your configured delivery boundary.';
}

$address_map_initial_lat = null;
$address_map_initial_lng = null;

if (is_numeric($address_form['address_latitude'] ?? null) && is_numeric($address_form['address_longitude'] ?? null)) {
    $address_map_initial_lat = (float) $address_form['address_latitude'];
    $address_map_initial_lng = (float) $address_form['address_longitude'];
} elseif ($selected_address_index !== null && isset($saved_addresses[$selected_address_index])) {
    $selected_latitude = $saved_addresses[$selected_address_index]['latitude'] ?? null;
    $selected_longitude = $saved_addresses[$selected_address_index]['longitude'] ?? null;

    if (is_numeric($selected_latitude) && is_numeric($selected_longitude)) {
        $address_map_initial_lat = (float) $selected_latitude;
        $address_map_initial_lng = (float) $selected_longitude;
    }
}

if (
    ($address_map_initial_lat === null || $address_map_initial_lng === null)
    && !empty($_SESSION['user_coordinates'])
    && is_array($_SESSION['user_coordinates'])
) {
    $session_latitude = $_SESSION['user_coordinates']['lat'] ?? null;
    $session_longitude = $_SESSION['user_coordinates']['lng'] ?? null;

    if (is_numeric($session_latitude) && is_numeric($session_longitude)) {
        $address_map_initial_lat = (float) $session_latitude;
        $address_map_initial_lng = (float) $session_longitude;
    }
}

if ($address_map_initial_lat === null || $address_map_initial_lng === null) {
    foreach ($saved_addresses as $saved_address) {
        $saved_latitude = $saved_address['latitude'] ?? null;
        $saved_longitude = $saved_address['longitude'] ?? null;

        if (is_numeric($saved_latitude) && is_numeric($saved_longitude)) {
            $address_map_initial_lat = (float) $saved_latitude;
            $address_map_initial_lng = (float) $saved_longitude;
            break;
        }
    }
}

/* -------------------------------------------------
   PLACE ORDER (BEFORE header.php to allow redirect)
------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_save_address_request) {
    // Check if this is a prebooking order
    $checkout_prebooking_id = isset($_SESSION['checkout_prebooking_id']) ? (int)$_SESSION['checkout_prebooking_id'] : 0;
    
    if ($checkout_prebooking_id > 0) {
        // Handle prebooking order (bypass inventory system)
        $customer_name = trim($_POST['customer_name'] ?? '');
        $customer_phone = checkout_normalize_phone((string) ($_POST['customer_phone'] ?? ''));
        $address = trim($_POST['address'] ?? '');
        $selected_address_id = (int) ($_POST['selected_address_id'] ?? 0);
        $payment_method = $_POST['payment_method'] ?? 'ONLINE';
        
        // Get prebooking details
        $userId = (int)$_SESSION['user_id'];
        $stmt = $pdo->prepare("SELECT * FROM prebookings WHERE id = ? AND customer_id = ? AND status = 'confirmed'");
        $stmt->execute([$checkout_prebooking_id, $userId]);
        $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$prebooking) {
            $error = "Prebooking not found or already processed.";
        } elseif ($customer_name === '' || $customer_phone === '' || $address === '') {
            $error = "All fields are required.";
        } else {
            try {
                $user_email = mhnz_normalize_email_address((string) ($_SESSION['user_email'] ?? ''));
                
                // Calculate totals like page load
                $prebooking_subtotal = (float)$prebooking['total_amount'];
                $prebooking_handling_fee = ($prebooking_subtotal >= 500) ? 0.00 : (($prebooking_subtotal * 2) / 100);
                $prebooking_delivery_fee = 40.00; // Base delivery fee
                $prebooking_total = $prebooking_subtotal + $prebooking_handling_fee + $prebooking_delivery_fee;
                
                // For ONLINE payment
                if ($payment_method === 'ONLINE') {
                    $_SESSION['pending_prebooking_data'] = [
                        'prebooking_id' => $checkout_prebooking_id,
                        'customer_name' => $customer_name,
                        'customer_phone' => $customer_phone,
                        'customer_email' => $user_email,
                        'address' => $address,
                        'subtotal' => $prebooking_subtotal,
                        'handling_fee' => $prebooking_handling_fee,
                        'delivery_fee' => $prebooking_delivery_fee,
                        'amount' => $prebooking_total,
                    ];
                    $_SESSION['pending_order_amount'] = $prebooking_total;
                    
                    header("Location: payment.php");
                    exit;
                }
                
                // For COD payment - Create order immediately
                $pdo->beginTransaction();
                
                $orderStmt = $pdo->prepare("
                    INSERT INTO orders (
                        user_id, shop_id, customer_name, customer_phone, customer_email,
                        address, subtotal, tax_amount, delivery_charges, discount_amount,
                        total_amount, payment_method, payment_status, order_status, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $orderStmt->execute([
                    $userId,
                    $prebooking['shop_id'],
                    $customer_name,
                    $customer_phone,
                    $user_email ?: null,
                    $address,
                    $prebooking_subtotal,
                    $prebooking_handling_fee,
                    $prebooking_delivery_fee,
                    0,
                    $prebooking_total,
                    $payment_method,
                    'pending',
                    'confirmed',
                ]);
                
                $order_id = $pdo->lastInsertId();
                
                // Add order item
                $itemStmt = $pdo->prepare("
                    INSERT INTO order_items (
                        order_id, shop_id, shop_name, table_name,
                        product_name, variant_name, price, qty, total_amount, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $itemStmt->execute([
                    $order_id,
                    $prebooking['shop_id'],
                    $prebooking['shop_name'] ?? '',
                    'product_master',
                    $prebooking['product_name'],
                    number_format($prebooking['quantity'], 2) . ' kg',
                    $prebooking['unit_price'],
                    1,
                    $prebooking_subtotal
                ]);
                
                // Update prebooking status
                $updateStmt = $pdo->prepare("UPDATE prebookings SET status = 'completed', updated_at = NOW() WHERE id = ?");
                $updateStmt->execute([$checkout_prebooking_id]);
                
                $pdo->commit();
                
                // Clean up
                unset($_SESSION['checkout_prebooking_id']);
                unset($_SESSION['prebooking_display_cart']);
                
                header("Location: order_success.php?order_id=" . $order_id);
                exit;
                
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = "Order failed. Please try again.";
                error_log("Prebooking order error: " . $e->getMessage());
            }
        }
        
        // If error, show form again
        checkout_redirect_with_flash([
            'form' => [
                'customer_name' => $customer_name,
                'customer_phone' => $customer_phone,
                'address' => $address,
                'selected_address_id' => $selected_address_id,
                'payment_method' => $payment_method,
            ],
            'show_address_modal' => false,
            'success_message' => '',
            'error' => $error,
        ]);
        exit; // Stop execution after error redirect
        
    } else {
        // Regular cart checkout
    $customer_name = trim($_POST['customer_name'] ?? '');
    $customer_phone = checkout_normalize_phone((string) ($_POST['customer_phone'] ?? ''));
    $address = trim($_POST['address'] ?? '');
    $selected_address_id = (int) ($_POST['selected_address_id'] ?? $selected_address_id);
    $selected_address = null;

    foreach ($saved_addresses as $addr) {
        $matchesAddressId = $selected_address_id > 0 && (int) ($addr['db_id'] ?? 0) === $selected_address_id;
        $matchesAddressValue = ($addr['formatted_value'] ?? '') === $address;

        if ($matchesAddressId || $matchesAddressValue) {
            $selected_address = $addr;
            $selected_address_id = (int) ($addr['db_id'] ?? 0);
            break;
        }
    }

    if ($selected_address) {
        $address = checkout_format_selected_address($selected_address);
    }
    $payment_method = $_POST['payment_method'] ?? 'COD';

    if ($customer_name === '' || $customer_phone === '') {
        $error = "All fields are required.";
    } elseif (strlen($customer_phone) !== 10) {
        $error = "Phone number must be exactly 10 digits.";
    } elseif ($address === '') {
        $error = $show_saved_address_picker
            ? "Please select a delivery address."
            : "Address is required.";
    } else {
        try {
            mhnz_ensure_order_item_inventory_columns($pdo);
            mhnz_ensure_order_bill_email_support($pdo);

            $orderItemsPayload = [];
            foreach ($cart as $item) {
                $orderItemsPayload[] = mhnz_build_order_item_payload($pdo, $item);
            }
            $user_id = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $customer_email = mhnz_normalize_email_address((string) ($_SESSION['user_email'] ?? ''));

            if ($customer_email === '' && $user_id) {
                $emailStmt = $pdo->prepare("SELECT email FROM users WHERE id = ? LIMIT 1");
                $emailStmt->execute([$user_id]);
                $userRow = $emailStmt->fetch(PDO::FETCH_ASSOC);
                $customer_email = mhnz_normalize_email_address((string) ($userRow['email'] ?? ''));

                if ($customer_email !== '') {
                    $_SESSION['user_email'] = $customer_email;
                }
            }

            $addressContext = mhnz_load_checkout_address_context(
                $pdo,
                (int) ($_SESSION['user_id'] ?? 0),
                $selected_address_id,
                $address
            );
            $deliveryValidation = mhnz_validate_order_items_delivery_for_address($pdo, $orderItemsPayload, $addressContext);
            if (!$deliveryValidation['ok']) {
                throw new RuntimeException('No delivery available for this location');
            }

            // For ONLINE payment: Store data in session, create order only after payment success
            if ($payment_method === 'ONLINE') {
                $_SESSION['pending_order_data'] = [
                    'user_id' => $user_id,
                    'customer_name' => $customer_name,
                    'customer_phone' => $customer_phone,
                    'customer_email' => $customer_email !== '' ? $customer_email : null,
                    'address' => $address,
                    'subtotal' => $subtotalAmount,
                    'tax_amount' => 0,
                    'delivery_charges' => $deliveryFee,
                    'discount_amount' => 0,
                    'total_amount' => $totalAmount,
                    'payment_method' => $payment_method,
                    'order_items' => $orderItemsPayload,
                ];
                $_SESSION['pending_order_amount'] = $totalAmount;
                
                header("Location: payment.php");
                exit;
            }

            // For COD: Create order immediately
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO orders
                    (user_id, customer_name, customer_phone,customer_email, address, subtotal, tax_amount, delivery_charges, discount_amount, total_amount, payment_method, payment_status, order_status, created_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");

            $payment_status = 'pending';
            $order_status = 'confirmed';

            $stmt->execute([
                $user_id,
                $customer_name,
                $customer_phone,
                $customer_email !== '' ? $customer_email : null,
                $address,
                $subtotalAmount,
                0,
                $deliveryFee,
                0,
                $totalAmount,
                $payment_method,
                $payment_status,
                $order_status,
            ]);

            $order_id = $pdo->lastInsertId();
            mhnz_sync_order_number($pdo, (int) $order_id, date('Y-m-d H:i:s'));
            mhnz_grant_order_access((int) $order_id);

            $stmtItem = $pdo->prepare("
                INSERT INTO order_items
                    (order_id, variant_id, shop_id, shop_name, table_name, product_name, variant_name, price, purchase_price, mrp, total_amount, qty)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($orderItemsPayload as $item) {
                $stmtItem->execute([
                    $order_id,
                    $item['variant_id'],
                    $item['shop_id'],
                    $item['shop_name'],
                    $item['table_name'],
                    $item['product_name'],
                    $item['variant_name'],
                    $item['price'],
                    $item['purchase_price'],
                    $item['mrp'],
                    $item['total_amount'],
                    $item['qty'],
                ]);
            }

            mhnz_deduct_order_inventory($pdo, (int) $order_id);

            $pdo->commit();

            if ($user_id) {
                mhnz_clear_user_cart($pdo, (int)$user_id);
            }
            unset($_SESSION['cart']);
            try {
                mhnz_send_order_bill_email($pdo, (int) $order_id);
            } catch (Throwable $mailException) {
                error_log('COD order bill email dispatch failed: ' . $mailException->getMessage());
            }
            header("Location: order_success.php?order_id=" . $order_id);
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage() === 'No delivery available for this location'
                ? $e->getMessage()
                : "Order failed. Please try again. " . $e->getMessage();
        }
    }

    checkout_redirect_with_flash([
        'form' => [
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'address' => $address,
            'selected_address_id' => $selected_address_id,
            'payment_method' => $payment_method,
        ],
        'show_address_modal' => false,
        'success_message' => '',
        'error' => $error,
    ]);
    } // End regular cart checkout
}

require_once __DIR__ . '/includes/header.php';
?>
<div>
    <a href="javascript:history.back()" class="back-btn">
        ← Back
    </a>
</div>
<section class="checkout-hero">
    <div class="checkout-hero__text">
        <p class="checkout-hero__eyebrow">Secure Checkout</p>
        <h2 class="checkout-hero__title">Review your order, add delivery details</h2>
        <p class="checkout-hero__sub">Fast delivery, verified sellers, easy returns.</p>
    </div>
    <div class="checkout-hero__badge">
        <span class="checkout-hero__badge-label">Trust</span>
        <span class="checkout-hero__badge-value">100% Safe Payments</span>
    </div>
</section>

<?php if ($success_message !== ''): ?>
    <div class="checkout-alert checkout-alert--success">
        <?= htmlspecialchars($success_message) ?>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="checkout-alert checkout-alert--error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<div class="checkout-grid">
    <div class="checkout-main">
        <div class="checkout-card checkout-card--soft">
            <div class="checkout-step">
                <div class="checkout-step__index">1</div>
                <div>
                    <h3 class="checkout-step__title">Delivery Details</h3>
                    <p class="checkout-step__desc">Choose a saved address or add a new one for doorstep delivery.</p>
                </div>
            </div>

            <form method="post" class="checkout-form">
                <label class="checkout-label">Name</label>
                <input type="text" name="customer_name" required class="checkout-input" placeholder="Full name" value="<?= htmlspecialchars($autofill_name) ?>">

                <label class="checkout-label">Phone</label>
                <input type="text" name="customer_phone" required class="checkout-input" placeholder="Mobile number" value="<?= htmlspecialchars($autofill_phone) ?>" inputmode="numeric" autocomplete="tel-national" pattern="[0-9]{10}" maxlength="10">

                <label class="checkout-label">Address</label>
                <?php if ($show_saved_address_picker): ?>
                    <input type="hidden" name="address" id="checkoutAddressInput" value="<?= htmlspecialchars($address_value) ?>">
                    <input type="hidden" name="selected_address_id" id="checkoutSelectedAddressId" value="<?= (int) $selected_address_id ?>">
                    <button type="button" class="checkout-address-picker<?= $selected_address_index !== null ? ' is-selected' : '' ?>" id="checkoutAddressTrigger" aria-haspopup="dialog" aria-controls="checkoutAddressModal">
                        <span class="checkout-address-picker__top">
                            <span class="checkout-address-picker__label">Saved Delivery Address</span>
                            <span class="checkout-address-picker__action">Change</span>
                        </span>
                        <span class="checkout-address-picker__title" id="checkoutAddressTitle"><?= htmlspecialchars($selected_address_title) ?></span>
                        <span class="checkout-address-picker__text" id="checkoutAddressText"><?= htmlspecialchars($selected_address_preview) ?></span>
                    </button>
                    <p class="checkout-address-note">
                        Tap this box to pick a saved address or add a new one instantly.
                    </p>
                <?php else: ?>
                    <textarea name="address" required class="checkout-textarea" placeholder="House no, street, area, city"><?= htmlspecialchars($address_value) ?></textarea>
                <?php endif; ?>

                <div style="margin: 20px 0;">
                    <label class="checkout-label">Payment Method</label>
                    <div class="payment-options">
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="ONLINE" <?= $selected_payment_method !== 'COD' ? 'checked' : '' ?>>
                            <div class="payment-option-content">
                                <div class="payment-option-icon">💶</div>
                                <div>
                                    <strong>Pay Online</strong>
                                    <p style="font-size: 13px; color: #666; margin: 5px 0 0 0;">Pay securely using UPI, Cards, Net Banking</p>
                                </div>
                            </div>
                        </label>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="COD" <?= $selected_payment_method === 'COD' ? 'checked' : '' ?>>
                            
                        </label>
                    </div>
                </div>

                <div class="checkout-actions">
                    <button type="submit" class="checkout-btn">
                        Proceed to Payment
                    </button>
                    <p class="checkout-hint">By placing the order, you agree to our terms.</p>
                </div>
            </form>
        </div>

        <div class="checkout-card">
            <div class="checkout-step">
                <div class="checkout-step__index">2</div>
                <div>
                    <h3 class="checkout-step__title">Delivery Preferences</h3>
                    <p class="checkout-step__desc">We will notify you before delivery.</p>
                </div>
            </div>
            <div class="checkout-pill-group">
                <span class="checkout-pill checkout-pill--active">Standard Delivery</span>
                <span class="checkout-pill">Pay on Delivery</span>
                <span class="checkout-pill">Safe Packaging</span>
            </div>
        </div>
    </div>

    <aside class="checkout-summary">
        <div class="checkout-card checkout-summary__card">
            <h3 class="checkout-summary__title">Order Summary</h3>

            <div class="checkout-summary__items">
                <?php foreach ($cart as $item): ?>
                    <div class="checkout-item">
                        <div>
                            <p class="checkout-item__name">
                                <?= htmlspecialchars($item['product_name']) ?>
                            </p>
                            <p class="checkout-item__variant">
                                <?= htmlspecialchars($item['variant_name']) ?> · Qty <?= $item['qty'] ?>
                            </p>
                        </div>
                        <p class="checkout-item__price">
                            ₹<?= number_format($item['price'] * $item['qty'], 2) ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="checkout-summary__meta">
                <div class="checkout-summary__meta-row">
                    <span>Items Total</span>
                    <strong>₹<?= number_format($subtotalAmount, 2) ?></strong>
                </div>
                <div class="checkout-summary__meta-row">
                    <span>Handling Fee</span>
                    <strong>
                        <?php if ($handlingFeeOriginal > $handlingFeePayable): ?>
                            <span class="checkout-summary__strike">₹<?= number_format($handlingFeeOriginal, 2) ?></span>
                            FREE
                        <?php else: ?>
                            ₹<?= number_format($handlingFeePayable, 2) ?>
                        <?php endif; ?>
                    </strong>
                </div>
                <div class="checkout-summary__meta-row">
                    <span>Delivery Fee</span>
                    <strong>₹<?= number_format($deliveryFee, 2) ?></strong>
                </div>
            </div>

            <div class="checkout-summary__total">
                <span>To Pay</span>
                <strong>₹<?= number_format($totalAmount, 2) ?></strong>
            </div>
        </div>

        <div class="checkout-card checkout-support">
            <h4>Need help?</h4>
            <p>Chat with us for faster delivery updates and order changes.</p>
            <a href="tel:+911234567890" class="checkout-support__cta">Call Support</a>
        </div>
    </aside>
</div>

<div
    class="checkout-whatsapp-widget"
    aria-hidden="false"
    style="position: fixed; right: 22px; bottom: 22px; z-index: 9999; display: flex; flex-direction: column; align-items: flex-end; gap: 14px;"
>
    <div class="checkout-whatsapp-card">
        <div class="checkout-whatsapp-card__header">
            <strong>Welcome to Our Support</strong>
            <span>Fast help for your checkout questions</span>
        </div>
        <div class="checkout-whatsapp-card__body">
            <div class="checkout-whatsapp-card__message">
                Hello! How can we assist you today?
            </div>
        </div>
        <div class="checkout-whatsapp-card__footer">
            <span class="checkout-whatsapp-card__placeholder">Type your message here...</span>
            <a
                href="https://wa.me/919962820101?text=Hi%2C%20I%20need%20help%20with%20my%20order."
                target="_blank"
                rel="noopener noreferrer"
                id="checkoutWhatsappButton"
                class="checkout-whatsapp-card__send"
                aria-label="Send message on WhatsApp"
            >
                <i class="fa-solid fa-paper-plane"></i>
            </a>
        </div>
    </div>
    <a
        href="https://wa.me/919962820101?text=Hi%2C%20I%20need%20help%20with%20my%20order."
        target="_blank"
        rel="noopener noreferrer"
        id="checkoutWhatsappFab"
        class="checkout-whatsapp-fab"
        aria-label="WhatsApp Support"
    >
        <i class="fa-brands fa-whatsapp"></i>
    </a>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const whatsappWidget = document.querySelector('.checkout-whatsapp-widget');
    if (whatsappWidget && whatsappWidget.parentNode !== document.body) {
        document.body.appendChild(whatsappWidget);
    }
});
</script>

<?php if ($show_saved_address_picker): ?>
<div class="checkout-address-modal" id="checkoutAddressModal" aria-hidden="true">
    <div class="checkout-address-dialog" role="dialog" aria-modal="true" aria-labelledby="checkoutAddressModalTitle">
        <div class="checkout-address-dialog__header">
            <div>
                <h3 id="checkoutAddressModalTitle">Select an Address</h3>
                <p>Choose one saved address and apply it to this order.</p>
            </div>
            <button type="button" class="checkout-address-dialog__close" id="checkoutAddressClose" aria-label="Close address selector">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="checkout-address-dialog__body">
            <button type="button" class="checkout-address-add" id="openAddressModalBtn">
                <span class="checkout-address-add__icon"><i class="fa-solid fa-plus"></i></span>
                <span class="checkout-address-add__content">
                    <strong>Add New Address</strong>
                    <small>Save Home, Work or Other address right here.</small>
                </span>
                <span class="checkout-address-add__arrow">
                    <i class="fa-solid fa-chevron-right"></i>
                </span>
            </button>
            <div class="checkout-address-modal__section-title">Saved Addresses</div>

            <?php if ($saved_addresses !== []): ?>
                <div class="checkout-address-list">
                    <?php foreach ($saved_addresses as $index => $saved_address): ?>
	                        <button
	                            type="button"
	                            class="checkout-address-option<?= $selected_address_index === $index ? ' is-selected' : '' ?><?= empty($saved_address['is_serviceable']) ? ' is-disabled' : '' ?>"
	                            data-address-id="<?= (int) ($saved_address['db_id'] ?? 0) ?>"
	                            data-address-value="<?= htmlspecialchars(base64_encode($saved_address['formatted_value']), ENT_QUOTES) ?>"
	                            data-address-title="<?= htmlspecialchars($saved_address['title'], ENT_QUOTES) ?>"
	                            data-address-preview="<?= htmlspecialchars($saved_address['preview'], ENT_QUOTES) ?>"
	                            data-address-delivery-fee="<?= htmlspecialchars((string) number_format((float) ($saved_address['delivery_fee'] ?? 0), 2, '.', ''), ENT_QUOTES) ?>"
	                            data-address-total="<?= htmlspecialchars((string) number_format((float) ($saved_address['total_amount'] ?? 0), 2, '.', ''), ENT_QUOTES) ?>"
	                            data-address-serviceable="<?= !empty($saved_address['is_serviceable']) ? '1' : '0' ?>"
	                            data-address-error="<?= htmlspecialchars((string) ($saved_address['delivery_validation']['message'] ?? 'No delivery available for this location'), ENT_QUOTES) ?>"
	                        >
	                            <span class="checkout-address-option__icon">
	                                <i class="<?= htmlspecialchars($saved_address['icon']) ?>"></i>
	                            </span>
	                            <span class="checkout-address-option__content">
                                <span class="checkout-address-option__head">
                                    <span class="checkout-address-option__title"><?= htmlspecialchars($saved_address['title']) ?></span>
                                    <span class="checkout-address-option__type"><?= htmlspecialchars($saved_address['type']) ?></span>
                                </span>
	                                <span class="checkout-address-option__meta">
                                        <?= htmlspecialchars($saved_address['location']) ?>
                                        <?= !empty($saved_address['is_serviceable']) ? ' · Deliverable' : ' · Outside delivery zone' ?>
                                    </span>
	                                <span class="checkout-address-option__text"><?= htmlspecialchars($saved_address['preview']) ?></span>
	                            </span>
	                        </button>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="checkout-address-empty">
                    <div class="checkout-address-empty__icon">
                        <i class="fa-solid fa-map-location-dot"></i>
                    </div>
                    <h4>No saved address found</h4>
                    <p>Add your address here, then pick it for this order right away.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div
    class="profile-address-modal"
    id="addressModal"
    aria-hidden="true"
    data-open-on-load="<?= $show_address_modal ? 'true' : 'false' ?>"
    data-saved-address-types='<?= htmlspecialchars(json_encode($saved_primary_address_types, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]', ENT_QUOTES) ?>'
    data-initial-lat="<?= $address_map_initial_lat !== null ? htmlspecialchars((string) $address_map_initial_lat) : '' ?>"
    data-initial-lng="<?= $address_map_initial_lng !== null ? htmlspecialchars((string) $address_map_initial_lng) : '' ?>"
>
    <div class="profile-address-dialog" role="dialog" aria-modal="true" aria-labelledby="addressModalTitle">
        <div class="address-dialog-header">
            <div>
                <h3 id="addressModalTitle">Add New Address</h3>
                <p id="addressModalText">Add a separate address for Home, Work or Other.</p>
            </div>
            <button type="button" class="address-dialog-close" data-close-address-modal aria-label="Close address modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="address-dialog-body">
            <form method="POST">
                <input type="hidden" name="address_form_action" value="save_address">
                <input type="hidden" name="customer_name" id="addressFormCustomerName" value="<?= htmlspecialchars($autofill_name) ?>">
                <input type="hidden" name="customer_phone" id="addressFormCustomerPhone" value="<?= htmlspecialchars($autofill_phone) ?>">
                <input type="hidden" name="payment_method" id="addressFormPaymentMethod" value="<?= htmlspecialchars($selected_payment_method) ?>">
                <input type="hidden" name="address" id="addressFormSelectedAddress" value="<?= htmlspecialchars($address_value) ?>">
                <input type="hidden" name="selected_address_id" id="addressFormSelectedAddressId" value="<?= (int) $selected_address_id ?>">
                <input type="hidden" name="address_latitude" id="addressLatitudeInput" value="<?= htmlspecialchars($address_form['address_latitude']) ?>">
                <input type="hidden" name="address_longitude" id="addressLongitudeInput" value="<?= htmlspecialchars($address_form['address_longitude']) ?>">
                    <div class="address-map-card">
                        <div class="address-map-card__top">
                            <div>
                                <h4>Pin Your Exact Delivery Spot</h4>
                                <p>Map-a move pannunga. Center pin irukkura idam than exact delivery point.</p>
                            </div>

                            <button type="button" class="address-locate-button" id="detectAddressLocation">
                                <i class="fa-solid fa-location-crosshairs"></i>
                                <span>Use Current Location</span>
                            </button>
                        </div>

                        <div class="address-pin-map" id="addressPinMap" aria-label="Pin your exact delivery location on map">
                            <div class="address-pin-map__loader" id="addressPinMapLoader" hidden>Checking pinned location...</div>
                            <div class="address-pin-map__center" aria-hidden="true">
                                <span class="address-pin-map__pin">
                                    <i class="fa-solid fa-location-dot"></i>
                                </span>
                                <span class="address-pin-map__shadow"></span>
                            </div>
                        </div>

                        <div class="address-map-meta">
                            <p id="addressPinMapHint">Search pannunga, current location use pannunga, illa map move panni exact place pin pannunga.</p>
                            <span class="address-map-coordinates" id="addressPinMapCoords">Awaiting pin...</span>
                        </div>
                    </div>

	                <div class="address-search-box">
	                    <i class="fa-solid fa-magnifying-glass"></i>
	                    <input
	                        type="text"
	                        id="locationSearchInput"
	                        name="location_search"
	                        placeholder="Search a deliverable address"
	                        value="<?= htmlspecialchars($address_form['location_name']) ?>"
	                    >
	                </div>
                    <div id="addressSearchSuggestions" class="mhnz-address-suggestions"></div>

	                <div class="address-form-card">
                    <div class="address-form-inline">
                        <div>
                            <label for="locationNameInput">Area / Location</label>
                            <input
                                id="locationNameInput"
                                type="text"
                                name="location_name"
                                value="<?= htmlspecialchars($address_form['location_name']) ?>"
                                placeholder="Enter area or locality"
                            >
                        </div>

                        <div class="address-type-picker">
                            <button type="button" class="address-type-button<?= $address_form['address_type'] === 'Home' ? ' is-active' : '' ?>" data-address-type="Home">Home</button>
                            <button type="button" class="address-type-button<?= $address_form['address_type'] === 'Work' ? ' is-active' : '' ?>" data-address-type="Work">Work</button>
                            <button type="button" class="address-type-button<?= $address_form['address_type'] === 'Other' ? ' is-active' : '' ?>" data-address-type="Other">Other</button>
                        </div>
                    </div>

                    <input type="hidden" name="address_type" id="addressTypeInput" value="<?= htmlspecialchars($address_form['address_type']) ?>">
                    <input type="hidden" name="address_form_mode" id="addressFormModeInput" value="<?= htmlspecialchars($address_form['form_mode']) ?>">
                    <input type="hidden" name="original_address_type" id="originalAddressTypeInput" value="<?= htmlspecialchars($address_form['original_address_type']) ?>">
                    <input type="hidden" name="current_location_used" id="currentLocationUsedInput" value="<?= htmlspecialchars($address_form['current_location_used']) ?>">

                    <div class="address-form-group" id="placeNameGroup"<?= $address_form['address_type'] === 'Other' ? '' : ' hidden' ?>>
                        <label for="placeNameInput">Place Name</label>
                        <input
                            id="placeNameInput"
                            type="text"
                            name="place_name"
                            value="<?= htmlspecialchars($address_form['place_name']) ?>"
                            placeholder="e.g. Friend's House, Parents Home"
                        >
                    </div>

	                    <p class="address-location-status" id="addressLocationStatus">
	                        Type your address manually, tap Verify Typed Address, search and select a deliverable address, or use the location button.
	                    </p>

                    <div
                        class="address-extra-grid<?= $address_form['current_location_used'] === '1' ? ' is-visible' : '' ?>"
                        id="currentLocationExtraFields"
                        <?= $address_form['current_location_used'] === '1' ? '' : 'hidden' ?>
                    >
                        <div class="address-form-group address-form-group--compact">
                            <label for="flatFloorInput">Flat No. / Floor</label>
                            <input
                                id="flatFloorInput"
                                type="text"
                                name="flat_floor"
                                value="<?= htmlspecialchars($address_form['flat_floor']) ?>"
                                placeholder="Flat no, floor"
                            >
                        </div>

                        <div class="address-form-group address-form-group--compact">
                            <label for="buildingNameInput">Building Name</label>
                            <input
                                id="buildingNameInput"
                                type="text"
                                name="building_name"
                                value="<?= htmlspecialchars($address_form['building_name']) ?>"
                                placeholder="Apartment or building name"
                            >
                        </div>
                        <p class="address-extra-note" id="currentLocationExtraNote">Use Current Location choose pannina, indha rendu field-la any one fill pannunga.</p>
                    </div>

                    <div class="address-form-group">
                        <label for="streetAddressInput">Street Address</label>
                        <textarea
                            id="streetAddressInput"
                            name="street_address"
                            required
                            placeholder="House no, street, area, city"
                        ><?= htmlspecialchars($address_form['street_address']) ?></textarea>
                    </div>

                    <div class="address-form-group">
                        <label for="landmarkInput">Landmark</label>
                        <input
                            id="landmarkInput"
                            type="text"
                            name="landmark"
                            value="<?= htmlspecialchars($address_form['landmark']) ?>"
                            placeholder="Nearby landmark for easy delivery"
                        >
                    </div>

                    <div class="address-form-inline address-form-inline--equal">
                        <div class="address-form-group">
                            <label for="areaInput">Area</label>
                            <input
                                id="areaInput"
                                type="text"
                                name="area"
                                value="<?= htmlspecialchars($address_form['area']) ?>"
                                placeholder="Area / Locality"
                            >
                        </div>

                        <div class="address-form-group">
                            <label for="cityInput">City *</label>
                            <input
                                id="cityInput"
                                type="text"
                                name="city"
                                required
                                value="<?= htmlspecialchars($address_form['city']) ?>"
                                placeholder="City"
                            >
                        </div>
                    </div>

                    <div class="address-form-inline address-form-inline--equal">
                        <div class="address-form-group">
                            <label for="stateInput">State</label>
                            <input
                                id="stateInput"
                                type="text"
                                name="state"
                                value="<?= htmlspecialchars($address_form['state']) ?>"
                                placeholder="State"
                                readonly
                            >
                        </div>

                        <div class="address-form-group">
                            <label for="addressPincodeInput">Pincode *</label>
                            <input
                                id="addressPincodeInput"
                                type="text"
                                name="address_pincode"
                                required
                                value="<?= htmlspecialchars($address_form['address_pincode']) ?>"
                                placeholder="6-digit pincode"
                                maxlength="6"
                                pattern="[0-9]{6}"
                                inputmode="numeric"
                            >
                        </div>
                    </div>

                    <div class="checkbox-group" style="margin-top: 6px;">
                        <input type="checkbox" name="is_default" id="isDefaultAddress" <?= !empty($address_form['is_default']) && $address_form['is_default'] === '1' ? 'checked' : '' ?>>
                        <label for="isDefaultAddress">Set as default address</label>
                    </div>

                    <div class="address-form-actions">
                        <button type="button" class="address-verify-button" id="verifyTypedAddressButton">
                            <i class="fa-solid fa-circle-check"></i>
                            <span>Verify Typed Address</span>
                        </button>

                        <button type="submit" name="save_address" class="address-submit" disabled>
                            <span>Confirm &amp; Continue</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
    crossorigin=""
>
<script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
    crossorigin=""
></script>
<script src="<?= asset_version('js/address-boundary.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const addressModal = document.getElementById('checkoutAddressModal');
    const addressTrigger = document.getElementById('checkoutAddressTrigger');
    const addressClose = document.getElementById('checkoutAddressClose');
    const addressInput = document.getElementById('checkoutAddressInput');
    const selectedAddressIdInput = document.getElementById('checkoutSelectedAddressId');
    const addressTitle = document.getElementById('checkoutAddressTitle');
    const addressText = document.getElementById('checkoutAddressText');
    const addAddressModal = document.getElementById('addressModal');
    const openAddAddressButton = document.getElementById('openAddressModalBtn');

    if (!addressModal || !addressTrigger || !addressInput || !addressTitle || !addressText || !addAddressModal || !openAddAddressButton) {
        return;
    }

    [addressModal, addAddressModal].forEach((modal) => {
        if (modal && modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
    });

	    const addAddressForm = addAddressModal.querySelector('form');
	    const addAddressCloseButtons = Array.from(addAddressModal.querySelectorAll('[data-close-address-modal]'));
	    const locationSearchInput = document.getElementById('locationSearchInput');
        const addressSearchSuggestions = document.getElementById('addressSearchSuggestions');
	    const locationNameInput = document.getElementById('locationNameInput');
    const currentLocationUsedInput = document.getElementById('currentLocationUsedInput');
    const currentLocationExtraFields = document.getElementById('currentLocationExtraFields');
    const currentLocationExtraNote = document.getElementById('currentLocationExtraNote');
    const placeNameGroup = document.getElementById('placeNameGroup');
    const flatFloorInput = document.getElementById('flatFloorInput');
    const buildingNameInput = document.getElementById('buildingNameInput');
    const streetAddressInput = document.getElementById('streetAddressInput');
    const landmarkInput = document.getElementById('landmarkInput');
    const locationStatus = document.getElementById('addressLocationStatus');
    const detectAddressButton = document.getElementById('detectAddressLocation');
    const verifyTypedAddressButton = document.getElementById('verifyTypedAddressButton');
    const addressPinMapElement = document.getElementById('addressPinMap');
    const addressPinMapHint = document.getElementById('addressPinMapHint');
    const addressPinMapCoords = document.getElementById('addressPinMapCoords');
    const addressPinMapLoader = document.getElementById('addressPinMapLoader');
    const addressTypeInput = document.getElementById('addressTypeInput');
    const addressFormModeInput = document.getElementById('addressFormModeInput');
    const originalAddressTypeInput = document.getElementById('originalAddressTypeInput');
    const addressModalTitle = document.getElementById('addressModalTitle');
    const addressModalText = document.getElementById('addressModalText');
    const addressSubmitButton = addAddressModal.querySelector('.address-submit');
    const typeButtons = Array.from(addAddressModal.querySelectorAll('.address-type-button'));
    const checkoutForm = document.querySelector('.checkout-form');
    const checkoutSummaryCard = document.querySelector('.checkout-summary__card');
    const checkoutNameInput = checkoutForm ? checkoutForm.querySelector('input[name="customer_name"]') : null;
    const checkoutPhoneInput = checkoutForm ? checkoutForm.querySelector('input[name="customer_phone"]') : null;
    const checkoutSubmitButton = checkoutForm ? checkoutForm.querySelector('.checkout-btn') : null;
    const checkoutSummaryDeliveryFee = checkoutSummaryCard ? checkoutSummaryCard.querySelector('.checkout-summary__meta-row:nth-child(3) strong') : null;
    const checkoutSummaryGrandTotal = checkoutSummaryCard ? checkoutSummaryCard.querySelector('.checkout-summary__total strong') : null;
    const preservedCustomerName = document.getElementById('addressFormCustomerName');
    const preservedCustomerPhone = document.getElementById('addressFormCustomerPhone');
    const preservedPaymentMethod = document.getElementById('addressFormPaymentMethod');
    const preservedSelectedAddress = document.getElementById('addressFormSelectedAddress');
    const preservedSelectedAddressId = document.getElementById('addressFormSelectedAddressId');
    const addressPincodeInput = document.getElementById('addressPincodeInput');
    const addressLatitudeInput = document.getElementById('addressLatitudeInput');
    const addressLongitudeInput = document.getElementById('addressLongitudeInput');
    const placeNameInput = document.getElementById('placeNameInput');
    const areaInput = document.getElementById('areaInput');
    const cityInput = document.getElementById('cityInput');
    const stateInput = document.getElementById('stateInput');
    const isDefaultAddressInput = document.getElementById('isDefaultAddress');
	    const savedAddressTypes = (() => {
	        try {
	            return JSON.parse(addAddressModal.dataset.savedAddressTypes || '[]');
	        } catch (error) {
	            return [];
	        }
	    })();
        let addressBoundaryManager = null;
        let addressPinMap = null;
        let suppressNextAddressPinMapLookup = false;
        let lastVerifiedAddressSource = '';
	    const defaultAddressFormState = {
        type: addressTypeInput ? addressTypeInput.value : 'Home',
        location: locationNameInput ? locationNameInput.value : '',
        currentLocationUsed: currentLocationUsedInput ? currentLocationUsedInput.value : '0',
        flatFloor: flatFloorInput ? flatFloorInput.value : '',
        buildingName: buildingNameInput ? buildingNameInput.value : '',
        street: streetAddressInput ? streetAddressInput.value : '',
        landmark: landmarkInput ? landmarkInput.value : '',
        pincode: addressPincodeInput ? addressPincodeInput.value : '',
        latitude: addressLatitudeInput ? addressLatitudeInput.value : '',
        longitude: addressLongitudeInput ? addressLongitudeInput.value : '',
        placeName: placeNameInput ? placeNameInput.value : '',
        area: areaInput ? areaInput.value : '',
        city: cityInput ? cityInput.value : '',
        state: stateInput ? stateInput.value : 'Tamil Nadu',
        isDefault: isDefaultAddressInput && isDefaultAddressInput.checked ? '1' : '0'
    };
    let reopenSelectorOnClose = false;
    let isProgrammaticCheckoutSubmit = false;
    let isCheckoutValidationPending = false;
    let pageScrollY = 0;
    let pageScrollLocked = false;

    const lockPageScroll = () => {
        if (pageScrollLocked) {
            return;
        }

        pageScrollY = window.scrollY || window.pageYOffset || 0;
        document.body.style.position = 'fixed';
        document.body.style.top = `-${pageScrollY}px`;
        document.body.style.left = '0';
        document.body.style.right = '0';
        document.body.style.width = '100%';
        document.body.style.overflow = 'hidden';
        pageScrollLocked = true;
    };

    const unlockPageScroll = () => {
        if (!pageScrollLocked) {
            return;
        }

        document.body.style.position = '';
        document.body.style.top = '';
        document.body.style.left = '';
        document.body.style.right = '';
        document.body.style.width = '';
        document.body.style.overflow = '';

        window.scrollTo(0, pageScrollY);
        pageScrollLocked = false;
    };

    const syncPageScrollLock = () => {
        const hasVisibleModal =
            addressModal.classList.contains('is-visible') ||
            addAddressModal.classList.contains('is-visible');

        if (hasVisibleModal) {
            lockPageScroll();
            return;
        }

        unlockPageScroll();
    };

    const decodeAddressValue = (encodedValue) => {
        if (!encodedValue) {
            return '';
        }

        try {
            return decodeURIComponent(Array.from(atob(encodedValue), (character) => {
                return '%' + character.charCodeAt(0).toString(16).padStart(2, '0');
            }).join(''));
        } catch (error) {
            return '';
        }
    };

    const getSelectedPaymentMethod = () => {
        const checkedOption = checkoutForm ? checkoutForm.querySelector('input[name="payment_method"]:checked') : null;
        return checkedOption ? checkedOption.value : (preservedPaymentMethod ? preservedPaymentMethod.value : 'ONLINE');
    };

    const normalizePhoneValue = (value) => {
        return String(value || '')
            .replace(/\D+/g, '')
            .slice(0, 10);
    };

    const syncCheckoutPhoneField = () => {
        if (!checkoutPhoneInput) {
            return '';
        }

        const normalizedPhone = normalizePhoneValue(checkoutPhoneInput.value);

        if (checkoutPhoneInput.value !== normalizedPhone) {
            checkoutPhoneInput.value = normalizedPhone;
        }

        checkoutPhoneInput.setCustomValidity(
            normalizedPhone === '' || normalizedPhone.length === 10
                ? ''
                : 'Enter a valid 10-digit mobile number.'
        );

        return normalizedPhone;
    };

    const syncPreservedCheckoutFields = () => {
        if (preservedCustomerName && checkoutNameInput) {
            preservedCustomerName.value = checkoutNameInput.value;
        }

        if (preservedCustomerPhone && checkoutPhoneInput) {
            preservedCustomerPhone.value = syncCheckoutPhoneField();
        }

        if (preservedPaymentMethod) {
            preservedPaymentMethod.value = getSelectedPaymentMethod();
        }

        if (preservedSelectedAddress) {
            preservedSelectedAddress.value = addressInput.value;
        }

        if (preservedSelectedAddressId && selectedAddressIdInput) {
            preservedSelectedAddressId.value = selectedAddressIdInput.value;
        }
    };

    const checkoutCurrencyFormatter = new Intl.NumberFormat('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    const formatCheckoutMoney = (amount) => {
        return `₹${checkoutCurrencyFormatter.format(Number(amount || 0))}`;
    };

    const updateCheckoutFeeSummary = (deliveryFee, totalAmount) => {
        if (checkoutSummaryDeliveryFee) {
            checkoutSummaryDeliveryFee.textContent = formatCheckoutMoney(deliveryFee);
        }

        if (checkoutSummaryGrandTotal) {
            checkoutSummaryGrandTotal.textContent = formatCheckoutMoney(totalAmount);
        }
    };

    const ensureCheckoutToastStyles = () => {
        if (document.getElementById('checkout-toast-styles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'checkout-toast-styles';
        style.textContent = `
            .checkout-toast {
                position: fixed;
                top: 24px;
                right: 24px;
                min-width: min(320px, calc(100vw - 32px));
                max-width: min(420px, calc(100vw - 32px));
                padding: 14px 16px;
                border-radius: 16px;
                background: #ffffff;
                border: 1px solid rgba(248, 113, 113, 0.25);
                box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
                color: #0f172a;
                font-size: 14px;
                font-weight: 600;
                line-height: 1.45;
                opacity: 0;
                transform: translateY(-12px);
                transition: opacity 0.25s ease, transform 0.25s ease;
                z-index: 12000;
            }

            .checkout-toast.show {
                opacity: 1;
                transform: translateY(0);
            }

            .checkout-toast.error {
                border-color: rgba(244, 63, 94, 0.28);
                background: linear-gradient(180deg, #fff7f7 0%, #ffffff 100%);
                color: #9f1239;
            }

            .checkout-toast.success {
                border-color: rgba(16, 185, 129, 0.24);
                background: linear-gradient(180deg, #f2fcf7 0%, #ffffff 100%);
                color: #047857;
            }

            @media (max-width: 640px) {
                .checkout-toast {
                    top: 16px;
                    right: 16px;
                    left: 16px;
                    min-width: auto;
                    max-width: none;
                }
            }
        `;

        document.head.appendChild(style);
    };

    const showCheckoutToast = (message, type = 'error') => {
        ensureCheckoutToastStyles();

        const existingToast = document.querySelector('.checkout-toast');
        if (existingToast) {
            existingToast.remove();
        }

        const toast = document.createElement('div');
        toast.className = `checkout-toast ${type}`;
        toast.textContent = message;
        document.body.appendChild(toast);

        requestAnimationFrame(() => {
            toast.classList.add('show');
        });

        window.setTimeout(() => {
            toast.classList.remove('show');
            window.setTimeout(() => toast.remove(), 250);
        }, 3200);
    };

    const openAddressModal = () => {
        addressModal.classList.add('is-visible');
        addressModal.setAttribute('aria-hidden', 'false');
        syncPageScrollLock();
    };

    const closeAddressModal = (preserveBodyLock = false) => {
        addressModal.classList.remove('is-visible');
        addressModal.setAttribute('aria-hidden', 'true');

        if (!preserveBodyLock) {
            syncPageScrollLock();
        }
    };

    const openAddAddressModal = () => {
        addAddressModal.classList.add('is-visible');
        addAddressModal.setAttribute('aria-hidden', 'false');
        syncPageScrollLock();
        initializeAddressPinMap();

        window.setTimeout(() => {
            if (!addressPinMap) {
                return;
            }

            addressPinMap.invalidateSize();
            syncAddressPinMapToFormCoordinates();
        }, 120);
    };

    const closeAddAddressModal = (shouldReopenSelector = false) => {
        addAddressModal.classList.remove('is-visible');
        addAddressModal.setAttribute('aria-hidden', 'true');

        if (shouldReopenSelector) {
            openAddressModal();
        } else {
            syncPageScrollLock();
        }

        reopenSelectorOnClose = false;
    };

    const normalizeAddressType = (type) => {
        return ['Home', 'Work', 'Other'].includes(type) ? type : 'Home';
    };

    const isLockedPrimaryType = (type) => {
        const nextType = normalizeAddressType(type);
        const isPrimaryType = nextType === 'Home' || nextType === 'Work';
        const modalMode = addressFormModeInput ? addressFormModeInput.value : 'new';
        const originalType = originalAddressTypeInput ? originalAddressTypeInput.value : '';

        if (!isPrimaryType || !savedAddressTypes.includes(nextType)) {
            return false;
        }

        return !(modalMode === 'edit' && originalType === nextType);
    };

    const getAvailableAddressType = (preferredType) => {
        const nextType = normalizeAddressType(preferredType);

        if (!isLockedPrimaryType(nextType)) {
            return nextType;
        }

        const firstEnabledButton = typeButtons.find((button) => {
            return !isLockedPrimaryType(button.dataset.addressType || 'Home');
        });

        return firstEnabledButton ? normalizeAddressType(firstEnabledButton.dataset.addressType || 'Home') : nextType;
    };

    const addressManualStatusText = 'Type your address manually, tap Verify Typed Address, search and select a deliverable address, or use the location button.';
    const addressChangedStatusText = 'Address changed. Finish the fields and save to check delivery availability.';
    const addressPinMapDefaultHint = 'Search pannunga, current location use pannunga, illa map move panni exact place pin pannunga.';

    const parseCoordinateValue = (value) => {
        const numericValue = Number.parseFloat(String(value || '').trim());
        return Number.isFinite(numericValue) ? numericValue : null;
    };

    const hasVerifiedAddressCoordinates = () => {
        const latitude = parseCoordinateValue(addressLatitudeInput ? addressLatitudeInput.value : '');
        const longitude = parseCoordinateValue(addressLongitudeInput ? addressLongitudeInput.value : '');

        return latitude !== null && longitude !== null;
    };

    const isPinnedAddressVerificationActive = () => {
        return lastVerifiedAddressSource === 'map' && hasVerifiedAddressCoordinates();
    };

    const updateAddressPinMapCoordinates = (latitude, longitude) => {
        if (!addressPinMapCoords) {
            return;
        }

        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
            addressPinMapCoords.textContent = 'Awaiting pin...';
            return;
        }

        addressPinMapCoords.textContent = `${latitude.toFixed(6)}, ${longitude.toFixed(6)}`;
    };

    const setAddressPinMapHint = (message) => {
        if (!addressPinMapHint) {
            return;
        }

        addressPinMapHint.textContent = message || addressPinMapDefaultHint;
    };

    const setAddressPinMapLoading = (loading, message = 'Checking pinned location...') => {
        if (addressPinMapElement) {
            addressPinMapElement.classList.toggle('is-verifying', Boolean(loading));
        }

        if (!addressPinMapLoader) {
            return;
        }

        addressPinMapLoader.hidden = !loading;
        addressPinMapLoader.textContent = message;
    };

    const setVerifyTypedAddressButtonLoading = (loading) => {
        if (!verifyTypedAddressButton) {
            return;
        }

        if (loading) {
            verifyTypedAddressButton.disabled = true;
            verifyTypedAddressButton.dataset.originalHtml = verifyTypedAddressButton.innerHTML;
            verifyTypedAddressButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>Verifying typed address...</span>';
            return;
        }

        verifyTypedAddressButton.disabled = false;
        if (verifyTypedAddressButton.dataset.originalHtml) {
            verifyTypedAddressButton.innerHTML = verifyTypedAddressButton.dataset.originalHtml;
            delete verifyTypedAddressButton.dataset.originalHtml;
        }
    };

    const getAddressPinMapTarget = () => {
        const latitude = parseCoordinateValue(addressLatitudeInput ? addressLatitudeInput.value : '');
        const longitude = parseCoordinateValue(addressLongitudeInput ? addressLongitudeInput.value : '');

        if (latitude !== null && longitude !== null) {
            return {
                latitude,
                longitude,
                zoom: 18
            };
        }

        const initialLatitude = parseCoordinateValue(addAddressModal.dataset.initialLat || '');
        const initialLongitude = parseCoordinateValue(addAddressModal.dataset.initialLng || '');
        if (initialLatitude !== null && initialLongitude !== null) {
            return {
                latitude: initialLatitude,
                longitude: initialLongitude,
                zoom: 17
            };
        }

        return {
            latitude: 10.7905,
            longitude: 78.7047,
            zoom: 7
        };
    };

    const syncAddressPinMapToCoordinates = (latitude, longitude, zoom = null) => {
        if (!addressPinMap || !Number.isFinite(latitude) || !Number.isFinite(longitude)) {
            updateAddressPinMapCoordinates(latitude, longitude);
            return;
        }

        suppressNextAddressPinMapLookup = true;
        const nextZoom = typeof zoom === 'number' ? zoom : addressPinMap.getZoom();
        addressPinMap.setView(
            [latitude, longitude],
            nextZoom,
            { animate: false }
        );
        updateAddressPinMapCoordinates(latitude, longitude);
    };

    const syncAddressPinMapToFormCoordinates = () => {
        const latitude = parseCoordinateValue(addressLatitudeInput ? addressLatitudeInput.value : '');
        const longitude = parseCoordinateValue(addressLongitudeInput ? addressLongitudeInput.value : '');

        if (latitude !== null && longitude !== null) {
            syncAddressPinMapToCoordinates(latitude, longitude, 18);
            return;
        }

        const target = getAddressPinMapTarget();
        syncAddressPinMapToCoordinates(target.latitude, target.longitude, target.zoom);
    };

    const initializeAddressPinMap = () => {
        if (!addressPinMapElement || addressPinMap) {
            return;
        }

        if (!window.L || typeof window.L.map !== 'function') {
            setAddressPinMapHint('Map load aagala. Search illena current location use pannitu continue pannalaam.');
            updateAddressPinMapCoordinates(null, null);
            return;
        }

        const target = getAddressPinMapTarget();
        addressPinMap = window.L.map(addressPinMapElement, {
            center: [target.latitude, target.longitude],
            zoom: target.zoom,
            zoomControl: false,
            attributionControl: true,
            scrollWheelZoom: true
        });

        window.L.control.zoom({
            position: 'bottomright'
        }).addTo(addressPinMap);

        window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(addressPinMap);

        addressPinMap.on('movestart', () => {
            addressPinMapElement.classList.add('is-moving');
            setAddressPinMapHint('Map-a move pannitu release pannunga. Center pin irukkura idam than exact spot.');
            setAddressPinMapLoading(false);
        });

        addressPinMap.on('move', () => {
            const center = addressPinMap.getCenter();
            updateAddressPinMapCoordinates(center.lat, center.lng);
        });

        addressPinMap.on('moveend', async () => {
            addressPinMapElement.classList.remove('is-moving');

            if (suppressNextAddressPinMapLookup) {
                suppressNextAddressPinMapLookup = false;
                return;
            }

            if (!addressBoundaryManager) {
                return;
            }

            const center = addressPinMap.getCenter();
            updateAddressPinMapCoordinates(center.lat, center.lng);
            setAddressPinMapLoading(true);
            setAddressPinMapHint('Pinned spot-a verify pannrom...');

            try {
                await addressBoundaryManager.verifyCoordinates(center.lat, center.lng, {
                    source: 'map'
                });
            } finally {
                setAddressPinMapLoading(false);
            }
        });

        updateAddressPinMapCoordinates(target.latitude, target.longitude);
        setAddressPinMapHint(addressPinMapDefaultHint);
    };

    const toggleCurrentLocationExtraFields = (shouldShow, clearValues = false) => {
        const isVisible = Boolean(shouldShow);

        if (currentLocationExtraFields) {
            currentLocationExtraFields.hidden = !isVisible;
            currentLocationExtraFields.classList.toggle('is-visible', isVisible);
        }

        if (!isVisible && clearValues) {
            if (flatFloorInput) {
                flatFloorInput.value = '';
                delete flatFloorInput.dataset.autofilled;
            }

            if (buildingNameInput) {
                buildingNameInput.value = '';
                delete buildingNameInput.dataset.autofilled;
            }
        }

        if (currentLocationExtraNote) {
            const isCurrentLocation = currentLocationUsedInput && currentLocationUsedInput.value === '1';
            currentLocationExtraNote.textContent = isCurrentLocation
                ? 'Use Current Location choose pannina, indha rendu field-la any one fill pannunga.'
                : (
                    lastVerifiedAddressSource === 'map'
                        ? 'Map-la pin pannina address-ku flat / floor, building name irundha inga set pannunga.'
                        : 'Flat / floor, building name irundha inga add pannunga.'
                );
        }
    };

    const setCurrentLocationUsed = (isCurrentLocation) => {
        if (currentLocationUsedInput) {
            currentLocationUsedInput.value = isCurrentLocation ? '1' : '0';
        }
    };

    const hasAddressExtraValues = () => {
        return (flatFloorInput ? flatFloorInput.value : '').trim() !== ''
            || (buildingNameInput ? buildingNameInput.value : '').trim() !== '';
    };

    const updateConfirmButtonState = () => {
        if (!addressSubmitButton) {
            return;
        }

        const hasLocation = ((locationNameInput ? locationNameInput.value : '') || (locationSearchInput ? locationSearchInput.value : '') || (areaInput ? areaInput.value : '') || (cityInput ? cityInput.value : '')).trim() !== '';
        const hasStreet = (streetAddressInput ? streetAddressInput.value : '').trim() !== '';
        const hasCity = (cityInput ? cityInput.value : '').trim() !== '';
        const pincodeDigits = String(addressPincodeInput ? addressPincodeInput.value : '').replace(/\D+/g, '').slice(0, 6);
        if (addressPincodeInput && addressPincodeInput.value !== pincodeDigits) {
            addressPincodeInput.value = pincodeDigits;
        }
	        const hasPincode = pincodeDigits.length === 6;
	        const hasFlatFloor = (flatFloorInput ? flatFloorInput.value : '').trim() !== '';
	        const hasBuildingName = (buildingNameInput ? buildingNameInput.value : '').trim() !== '';
	        const requiresCurrentLocationDetails = currentLocationUsedInput && currentLocationUsedInput.value === '1';
	        const hasCurrentLocationExtra = !requiresCurrentLocationDetails || hasFlatFloor || hasBuildingName;

	        addressSubmitButton.disabled = !(hasLocation && hasStreet && hasCity && hasPincode && hasCurrentLocationExtra);
	    };

    const invalidateVerifiedAddressDetails = () => {
        if (!hasVerifiedAddressCoordinates() || !addressBoundaryManager) {
            updateConfirmButtonState();
            return;
        }

        const isUsingCurrentLocation = currentLocationUsedInput && currentLocationUsedInput.value === '1';
        if (isUsingCurrentLocation || isPinnedAddressVerificationActive()) {
            updateConfirmButtonState();
            return;
        }

        addressBoundaryManager.clearVerifiedCoordinates(true);

        if (typeof addressBoundaryManager.setStatus === 'function') {
            addressBoundaryManager.setStatus(addressChangedStatusText, 'info');
        }

        setAddressPinMapHint('Address details maari irukku. Search pannunga illa map-a move panni marubadiyum verify pannunga.');
        updateConfirmButtonState();
    };

    const syncAddressTypeButtons = (type) => {
        const nextType = getAvailableAddressType(type || 'Home');

        typeButtons.forEach((button) => {
            const buttonType = normalizeAddressType(button.dataset.addressType || 'Home');
            const isLocked = isLockedPrimaryType(buttonType);

            button.disabled = isLocked;
            button.classList.toggle('is-disabled', isLocked);
            button.classList.toggle('is-active', buttonType === nextType);
            button.title = isLocked ? `${buttonType} address already saved` : '';
        });

        if (addressTypeInput) {
            addressTypeInput.value = nextType;
        }

        if (placeNameGroup) {
            placeNameGroup.hidden = nextType !== 'Other';
        }

        if (placeNameInput && nextType !== 'Other') {
            placeNameInput.value = '';
        }

        updateConfirmButtonState();
    };

    const setAddressModalMode = (mode, type = 'Home') => {
        const nextMode = mode === 'edit' ? 'edit' : 'new';
        const normalizedType = normalizeAddressType(type);

        if (addressFormModeInput) {
            addressFormModeInput.value = nextMode;
        }

        if (originalAddressTypeInput) {
            originalAddressTypeInput.value = nextMode === 'edit' ? normalizedType : '';
        }

        if (addressModalTitle) {
            addressModalTitle.textContent = nextMode === 'edit' ? `Edit ${normalizedType} Address` : 'Add New Address';
        }

        if (addressModalText) {
            addressModalText.textContent = nextMode === 'edit'
                ? 'Update and save changes for this saved address.'
                : 'Add a separate address for Home, Work or Other.';
        }
    };

    const fillAddressForm = (formState) => {
        const location = formState.location || '';
        const currentLocationUsed = formState.currentLocationUsed === '1';
        const flatFloor = formState.flatFloor || '';
        const buildingName = formState.buildingName || '';
        const street = formState.street || '';
        const landmark = formState.landmark || '';
        const type = formState.type || 'Home';
        const pincode = formState.pincode || '';
        const latitude = formState.latitude || '';
        const longitude = formState.longitude || '';
        const placeName = formState.placeName || '';
        const area = formState.area || '';
        const city = formState.city || '';
        const state = formState.state || 'Tamil Nadu';
        const isDefault = formState.isDefault === '1';

        if (locationSearchInput) {
            locationSearchInput.value = location;
        }

        if (locationNameInput) {
            locationNameInput.value = location;
            delete locationNameInput.dataset.touched;
        }

        if (flatFloorInput) {
            flatFloorInput.value = flatFloor;
            delete flatFloorInput.dataset.autofilled;
        }

        if (buildingNameInput) {
            buildingNameInput.value = buildingName;
            delete buildingNameInput.dataset.autofilled;
        }

        if (streetAddressInput) {
            streetAddressInput.value = street;
        }

        if (landmarkInput) {
            landmarkInput.value = landmark;
        }

        if (addressPincodeInput) {
            addressPincodeInput.value = pincode;
        }

        if (addressLatitudeInput) {
            addressLatitudeInput.value = latitude;
        }

        if (addressLongitudeInput) {
            addressLongitudeInput.value = longitude;
        }

        if (placeNameInput) {
            placeNameInput.value = placeName;
        }

        if (areaInput) {
            areaInput.value = area;
        }

        if (cityInput) {
            cityInput.value = city;
        }

        if (stateInput) {
            stateInput.value = state;
        }

        if (isDefaultAddressInput) {
            isDefaultAddressInput.checked = isDefault;
        }

        setCurrentLocationUsed(currentLocationUsed);
        toggleCurrentLocationExtraFields(currentLocationUsed || flatFloor !== '' || buildingName !== '', !currentLocationUsed);
        syncAddressTypeButtons(type);

	        if (locationStatus) {
	            locationStatus.textContent = currentLocationUsed
	                ? 'Current location detected. Fill flat / floor or building name, then save the address.'
	                : addressManualStatusText;
	        }

            setAddressPinMapHint(currentLocationUsed
                ? 'Current location pin ready. Need-na map move panni exact spot fine-tune pannalaam.'
                : addressPinMapDefaultHint
            );
            setAddressPinMapLoading(false);

            if (addressBoundaryManager) {
                addressBoundaryManager.clearVerifiedCoordinates(true);
                addressBoundaryManager.syncExistingCoordinates();
            }

            syncAddressPinMapToFormCoordinates();

            lastVerifiedAddressSource = latitude !== '' && longitude !== ''
                ? (currentLocationUsed ? 'coords' : 'saved')
                : '';

	        updateConfirmButtonState();
	    };

        const initializeAddressBoundaryManager = () => {
            if (addressBoundaryManager || !window.MahinzoAddressBoundary) {
                return;
            }

            addressBoundaryManager = window.MahinzoAddressBoundary.createManager({
                searchInput: locationSearchInput,
                suggestionsElement: addressSearchSuggestions,
                statusElement: locationStatus,
                currentLocationButton: detectAddressButton,
                flatFloorInput: flatFloorInput,
                buildingNameInput: buildingNameInput,
                streetInput: streetAddressInput,
                landmarkInput: landmarkInput,
                areaInput: areaInput,
                cityInput: cityInput,
                stateInput: stateInput,
                pincodeInput: addressPincodeInput,
                latitudeInput: addressLatitudeInput,
                longitudeInput: addressLongitudeInput,
                locationNameInput: locationNameInput,
                defaultStatusText: addressManualStatusText,
                onStateChange: () => {
                    updateConfirmButtonState();
                },
                onCandidateSelected: (candidate, source) => {
                    lastVerifiedAddressSource = String(source || '').trim() || 'search';

                    if (locationNameInput) {
                        delete locationNameInput.dataset.touched;
                    }

                    if (source === 'coords') {
                        setCurrentLocationUsed(true);
                        toggleCurrentLocationExtraFields(true);
                        if (locationStatus) {
                            locationStatus.textContent = 'Current location verified. Fill flat / floor or building name, then save the address.';
                        }
                        setAddressPinMapHint('Current location pin set aagiduchu. Need-na map move panni exact spot fine-tune pannalaam.');
                    } else if (source === 'manual') {
                        setCurrentLocationUsed(false);
                        toggleCurrentLocationExtraFields(hasAddressExtraValues(), false);
                        if (locationStatus) {
                            locationStatus.textContent = 'Typed address verified inside the delivery boundary. You can save now.';
                        }
                        setAddressPinMapHint('Typed address exact spot map-la set aagiduchu. Need-na innum fine tune panna map-a move pannunga.');
                    } else if (source === 'map') {
                        setCurrentLocationUsed(false);
                        toggleCurrentLocationExtraFields(true, false);
                        if (locationStatus) {
                            locationStatus.textContent = 'Pinned location verified inside the delivery boundary. Flat / floor or building name irundha add pannitu save pannalaam.';
                        }
                        setAddressPinMapHint('Pin locked. Innum konjam adjust venumna map-a move pannunga.');
                    } else {
                        setCurrentLocationUsed(false);
                        toggleCurrentLocationExtraFields(hasAddressExtraValues(), false);
                        if (locationStatus) {
                            locationStatus.textContent = 'Address verified inside the delivery boundary. You can save now.';
                        }
                        setAddressPinMapHint('Search result map-la set aagiduchu. Need-na map move panni exact spot select pannunga.');
                    }

                    const candidateLatitude = parseCoordinateValue(candidate ? candidate.latitude : null);
                    const candidateLongitude = parseCoordinateValue(candidate ? candidate.longitude : null);
                    if (candidateLatitude !== null && candidateLongitude !== null) {
                        updateAddressPinMapCoordinates(candidateLatitude, candidateLongitude);

                        if (source !== 'map') {
                            syncAddressPinMapToCoordinates(candidateLatitude, candidateLongitude, source === 'coords' ? 19 : 18);
                        }
                    }

                    updateConfirmButtonState();
                },
                onUnavailableCoordinates: (candidate, source) => {
                    if (source !== 'map') {
                        return;
                    }

                    toggleCurrentLocationExtraFields(false, false);
                    setAddressPinMapHint(
                        candidate && candidate.message
                            ? candidate.message
                            : 'Indha pinned spot delivery boundary-ku velila irukku. Map-a konjam move pannunga.'
                    );
                },
                onVerificationCleared: (manager) => {
                    lastVerifiedAddressSource = '';

                    if (manager && typeof manager.setStatus === 'function') {
                        manager.setStatus(addressManualStatusText, 'info');
                    }

                    if (!(currentLocationUsedInput && currentLocationUsedInput.value === '1')) {
                        setAddressPinMapHint(addressPinMapDefaultHint);
                    }

                    updateConfirmButtonState();
                }
            });
        };

	    const normalizeAddressText = (value) => {
	        return String(value || '')
            .replace(/\s+/g, ' ')
            .replace(/\s*,\s*/g, ', ')
            .replace(/(^,\s*|\s*,\s*$)/g, '')
            .trim();
    };

    const uniqueAddressParts = (parts) => {
        const seen = new Set();

        return parts.reduce((result, part) => {
            const normalizedPart = normalizeAddressText(part);

            if (normalizedPart === '') {
                return result;
            }

            const key = normalizedPart.toLowerCase();
            if (seen.has(key)) {
                return result;
            }

            seen.add(key);
            result.push(normalizedPart);
            return result;
        }, []);
    };

    const composeManualAddressQuery = () => {
        const parts = uniqueAddressParts([
            placeNameInput ? placeNameInput.value : '',
            flatFloorInput ? flatFloorInput.value : '',
            buildingNameInput ? buildingNameInput.value : '',
            streetAddressInput ? streetAddressInput.value : '',
            landmarkInput ? landmarkInput.value : '',
            areaInput ? areaInput.value : '',
            cityInput ? cityInput.value : '',
            stateInput ? stateInput.value : '',
            addressPincodeInput ? addressPincodeInput.value : '',
            locationNameInput ? locationNameInput.value : '',
            locationSearchInput ? locationSearchInput.value : ''
        ]);

        return parts.join(', ');
    };

    const getAddressComponent = (address, keys) => {
        if (!address) {
            return '';
        }

        for (const key of keys) {
            const value = normalizeAddressText(address[key] || '');
            if (value !== '') {
                return value;
            }
        }

        return '';
    };

    const formatAddressParts = (addressInfo) => {
        if (!addressInfo || !addressInfo.address) {
            return '';
        }

        const address = addressInfo.address;
        const parts = uniqueAddressParts([
            address.house_number,
            address.house_name,
            address.building,
            address.road || address.pedestrian || address.residential,
            address.suburb || address.neighbourhood || address.quarter || address.hamlet,
            address.city || address.town || address.village,
            address.state_district || address.county,
            address.state,
            address.postcode
        ]);

        return parts.join(', ');
    };

    const getLocationName = (addressInfo) => {
        if (!addressInfo || !addressInfo.address) {
            const fallbackName = normalizeAddressText(
                (addressInfo && addressInfo.name) ? addressInfo.name : ''
            );
            const displayName = normalizeAddressText(addressInfo ? (addressInfo.displayName || addressInfo.display_name || '') : '');

            return fallbackName || normalizeAddressText(displayName.split(',')[0] || '');
        }

        const address = addressInfo.address;
        return getAddressComponent(address, [
            'suburb',
            'neighbourhood',
            'quarter',
            'hamlet',
            'city',
            'town',
            'village',
            'county',
            'state_district'
        ]) || normalizeAddressText(
            (normalizeAddressText(addressInfo.name || '') || normalizeAddressText((addressInfo.displayName || addressInfo.display_name || '').split(',')[0] || ''))
        );
    };

    const getLandmarkName = (addressInfo) => {
        if (!addressInfo || !addressInfo.address) {
            return '';
        }

        return getAddressComponent(addressInfo.address, [
            'building',
            'amenity',
            'shop',
            'office',
            'tourism',
            'leisure',
            'mall',
            'house_name',
            'apartment',
            'road',
            'suburb',
            'neighbourhood'
        ]);
    };

    const reverseGeocode = async (latitude, longitude) => {
        if (window.locationSelector && typeof window.locationSelector.reverseGeocode === 'function') {
            return window.locationSelector.reverseGeocode(latitude, longitude);
        }

        const response = await fetch(
            `https://nominatim.openstreetmap.org/reverse?format=json&lat=${latitude}&lon=${longitude}&zoom=18&addressdetails=1`
        );

        if (!response.ok) {
            throw new Error('Reverse geocoding failed');
        }

        return response.json();
    };

    const getGeolocationErrorMessage = async (error) => {
        if (!window.isSecureContext) {
            return 'Current location works only on HTTPS or localhost. Open this site in https:// or http://localhost and try again.';
        }

        let permissionState = '';
        if (navigator.permissions && typeof navigator.permissions.query === 'function') {
            try {
                const result = await navigator.permissions.query({ name: 'geolocation' });
                permissionState = result && result.state ? result.state : '';
            } catch (permissionError) {
                permissionState = '';
            }
        }

        if (error && error.code === 1) {
            if (permissionState === 'denied') {
                return 'Browser location permission is blocked. Allow location in the address-bar site settings, then try again.';
            }

            return 'Location permission was denied. Please allow location access and try again.';
        }

        if (error && error.code === 2) {
            return 'Your current location could not be detected. Turn on device location/GPS and try again.';
        }

        if (error && error.code === 3) {
            return 'Current location request timed out. Please try again where signal is better.';
        }

        return 'Current location could not be accessed. Check browser permission and device location settings, then try again.';
    };

    addressTrigger.addEventListener('click', openAddressModal);

    if (addressClose) {
        addressClose.addEventListener('click', () => {
            closeAddressModal();
        });
    }

    addressModal.addEventListener('click', (event) => {
        if (event.target === addressModal) {
            closeAddressModal();
        }
    });
openAddAddressButton.addEventListener('click', () => {
        syncPreservedCheckoutFields();
        reopenSelectorOnClose = addressModal.classList.contains('is-visible');
        setAddressModalMode('new');
        fillAddressForm(defaultAddressFormState);
        closeAddressModal(true);
        openAddAddressModal();
    });

    addAddressCloseButtons.forEach((button) => {
        button.addEventListener('click', () => {
            closeAddAddressModal(reopenSelectorOnClose);
        });
    });

    addAddressModal.addEventListener('click', (event) => {
        if (event.target === addAddressModal) {
            closeAddAddressModal(reopenSelectorOnClose);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        if (addAddressModal.classList.contains('is-visible')) {
            closeAddAddressModal(reopenSelectorOnClose);
            return;
        }

        if (addressModal.classList.contains('is-visible')) {
            closeAddressModal();
        }
    });

	    document.querySelectorAll('.checkout-address-option').forEach((option) => {
	        option.addEventListener('click', () => {
                if ((option.dataset.addressServiceable || '0') !== '1') {
                    showCheckoutToast(option.dataset.addressError || 'No delivery available for this location', 'error');
                    return;
                }

	            const nextAddressValue = decodeAddressValue(option.dataset.addressValue || '');
	            const nextAddressId = option.dataset.addressId || '';
	            const nextTitle = option.dataset.addressTitle || 'Selected Address';
            const nextPreview = option.dataset.addressPreview || '';
            const nextDeliveryFee = Number(option.dataset.addressDeliveryFee || 0);
            const nextTotal = Number(option.dataset.addressTotal || 0);

            addressInput.value = nextAddressValue;
            if (selectedAddressIdInput) {
                selectedAddressIdInput.value = nextAddressId;
            }
            addressTitle.textContent = nextTitle;
            addressText.textContent = nextPreview;
            addressTrigger.classList.add('is-selected');
            updateCheckoutFeeSummary(nextDeliveryFee, nextTotal);

            document.querySelectorAll('.checkout-address-option').forEach((item) => {
                item.classList.remove('is-selected');
            });
            option.classList.add('is-selected');

            syncPreservedCheckoutFields();
            closeAddressModal();
        });
    });

    typeButtons.forEach((button) => {
        button.addEventListener('click', () => {
            syncAddressTypeButtons(button.dataset.addressType || 'Home');
        });
    });

    if (locationSearchInput && locationNameInput) {
        locationSearchInput.addEventListener('input', () => {
            if (!locationNameInput.dataset.touched || locationNameInput.value.trim() === '') {
                locationNameInput.value = locationSearchInput.value.trim();
            }

            updateConfirmButtonState();
        });

        locationNameInput.addEventListener('input', () => {
            locationNameInput.dataset.touched = 'true';
            updateConfirmButtonState();
        });
    }

    if (verifyTypedAddressButton) {
        verifyTypedAddressButton.addEventListener('click', async () => {
            initializeAddressBoundaryManager();

            if (!addressBoundaryManager) {
                showCheckoutToast('Address verification ready illa. Konjam time kazhichu try pannunga.', 'error');
                return;
            }

            const hasStreet = normalizeAddressText(streetAddressInput ? streetAddressInput.value : '') !== '';
            const hasCity = normalizeAddressText(cityInput ? cityInput.value : '') !== '';
            const pincodeDigits = String(addressPincodeInput ? addressPincodeInput.value : '').replace(/\D+/g, '').slice(0, 6);
            const manualQuery = composeManualAddressQuery();

            if (!hasStreet || !hasCity || pincodeDigits.length !== 6) {
                if (typeof addressBoundaryManager.setStatus === 'function') {
                    addressBoundaryManager.setStatus('Friend address verify panna complete address, city, and 6-digit pincode fill pannunga.', 'info');
                }
                setAddressPinMapHint('Typed friend address-ku check panna street, city, pincode full-a fill pannunga.');
                updateConfirmButtonState();
                return;
            }

            if (locationSearchInput) {
                locationSearchInput.value = manualQuery;
            }

            setVerifyTypedAddressButtonLoading(true);
            setAddressPinMapLoading(true, 'Checking typed address...');
            setAddressPinMapHint('Typed address-a boundary-ku match pannrom...');

            try {
                const candidate = await addressBoundaryManager.lookupByQuery(manualQuery, {
                    source: 'manual',
                    autoApplySingleServiceable: true,
                    multipleMessage: 'Typed address-ku multiple verified matches கிடைச்சிருக்கு. Keela correct result select pannunga.'
                });

                if (!candidate) {
                    const hasSuggestions = addressSearchSuggestions && addressSearchSuggestions.childElementCount > 0;
                    setAddressPinMapHint(
                        hasSuggestions
                            ? 'Typed address-ku multiple results irukku. Keela correct deliverable result select pannunga.'
                            : 'Typed address verify aagala. Search illa map use panni exact spot select pannunga.'
                    );
                }
            } finally {
                setVerifyTypedAddressButtonLoading(false);
                setAddressPinMapLoading(false);
            }
        });
    }

    [locationNameInput, streetAddressInput, areaInput, cityInput, addressPincodeInput].forEach((field) => {
        if (!field) {
            return;
        }

        field.addEventListener('input', invalidateVerifiedAddressDetails);
    });

    if (checkoutPhoneInput) {
        checkoutPhoneInput.addEventListener('input', syncCheckoutPhoneField);
        checkoutPhoneInput.addEventListener('blur', syncCheckoutPhoneField);
        syncCheckoutPhoneField();
    }

    [flatFloorInput, buildingNameInput, streetAddressInput, landmarkInput, placeNameInput, areaInput, cityInput, stateInput, addressPincodeInput].forEach((field) => {
        if (!field) {
            return;
        }

        field.addEventListener('input', updateConfirmButtonState);
    });

        initializeAddressBoundaryManager();

    if (addAddressForm) {
        addAddressForm.addEventListener('submit', (event) => {
            syncPreservedCheckoutFields();

            if (hasVerifiedAddressCoordinates()) {
                return;
            }

            event.preventDefault();

            if (addressBoundaryManager && typeof addressBoundaryManager.setStatus === 'function') {
                addressBoundaryManager.setStatus(
                    'Map pin, current location, or verified address result select pannunga. Appuram Confirm & Continue use pannalaam.',
                    'error'
                );
            }

            setAddressPinMapHint('Continue panna munnaadi map-a pin panni verify pannunga, current location use pannunga, illa verified search result select pannunga.');

            if (locationSearchInput) {
                locationSearchInput.focus();
            }
        });
    }

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', async (event) => {
            if (isProgrammaticCheckoutSubmit) {
                return;
            }

            const normalizedPhone = syncCheckoutPhoneField();

            if (checkoutPhoneInput && normalizedPhone.length !== 10) {
                event.preventDefault();
                checkoutPhoneInput.reportValidity();
                checkoutPhoneInput.focus();
                return;
            }

            if (!checkoutForm.reportValidity()) {
                event.preventDefault();
                return;
            }

            event.preventDefault();
            syncPreservedCheckoutFields();

            if (isCheckoutValidationPending) {
                return;
            }

            isCheckoutValidationPending = true;

            const originalButtonText = checkoutSubmitButton ? checkoutSubmitButton.innerHTML : '';
            if (checkoutSubmitButton) {
                checkoutSubmitButton.disabled = true;
                checkoutSubmitButton.innerHTML = 'Checking delivery...';
            }

            try {
                const response = await fetch(BASE_CONFIG.ajax('validate_shop_delivery.php'), {
                    method: 'POST',
                    body: new FormData(checkoutForm),
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                let payload = null;
                try {
                    payload = await response.json();
                } catch (jsonError) {
                    payload = null;
                }

                if (!response.ok || !payload || payload.status !== 'success') {
                    showCheckoutToast(
                        (payload && payload.message) ? payload.message : 'No delivery available for this location',
                        'error'
                    );
                    return;
                }

                isProgrammaticCheckoutSubmit = true;
                checkoutForm.submit();
            } catch (error) {
                showCheckoutToast('Unable to verify delivery availability right now. Please try again.', 'error');
            } finally {
                if (!isProgrammaticCheckoutSubmit) {
                    isCheckoutValidationPending = false;

                    if (checkoutSubmitButton) {
                        checkoutSubmitButton.disabled = false;
                        checkoutSubmitButton.innerHTML = originalButtonText;
                    }
                }
            }
        });
    }

    syncAddressTypeButtons(addressTypeInput ? addressTypeInput.value : 'Home');
    toggleCurrentLocationExtraFields(
        (currentLocationUsedInput && currentLocationUsedInput.value === '1') || hasAddressExtraValues()
    );
    if (locationStatus && currentLocationUsedInput && currentLocationUsedInput.value === '1') {
        locationStatus.textContent = 'Current location detected. Fill flat / floor or building name, then save the address.';
    }
    syncPreservedCheckoutFields();

    const whatsappButton = document.getElementById('checkoutWhatsappButton');
    const whatsappFab = document.getElementById('checkoutWhatsappFab');
    const updateWhatsappLink = () => {
        if (!whatsappButton && !whatsappFab) {
            return;
        }

        const phoneValue = normalizePhoneValue(checkoutPhoneInput ? checkoutPhoneInput.value : '');
        const businessNumber = '919962820101';
        const defaultText = 'Hi, I need help with my order.';
        const text = phoneValue.length === 10
            ? `Hi, my mobile number is ${phoneValue}. I need help with my order.`
            : defaultText;
        const nextLink = `https://wa.me/${businessNumber}?text=${encodeURIComponent(text)}`;

        if (whatsappButton) {
            whatsappButton.href = nextLink;
        }

        if (whatsappFab) {
            whatsappFab.href = nextLink;
        }
    };

    if (checkoutPhoneInput) {
        checkoutPhoneInput.addEventListener('input', updateWhatsappLink);
        checkoutPhoneInput.addEventListener('blur', updateWhatsappLink);
    }

    updateWhatsappLink();

    if (addAddressModal.dataset.openOnLoad === 'true') {
        const modalMode = addressFormModeInput ? addressFormModeInput.value : 'new';
        const originalType = originalAddressTypeInput ? originalAddressTypeInput.value : (addressTypeInput ? addressTypeInput.value : 'Home');
        setAddressModalMode(modalMode, originalType);
        syncAddressTypeButtons(addressTypeInput ? addressTypeInput.value : originalType);
        openAddAddressModal();
    }
});
    /* Legacy modal handler disabled after consolidating checkout address interactions.
    openBtn.addEventListener('click', () => {
    document.getElementById('checkoutAddressModal').classList.remove('is-visible'); // 🔥 ADD THIS

    modal.classList.add('is-visible');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
});

    closeBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            modal.classList.remove('is-visible');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        });
    });

    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            modal.classList.remove('is-visible');
            document.body.style.overflow = '';
        }
    });

});
    */
    document.addEventListener("DOMContentLoaded", function () {
    const alerts = document.querySelectorAll(".checkout-alert");

    if (alerts.length > 0) {
        setTimeout(() => {
            alerts.forEach(alert => {
                alert.style.transition = "opacity 0.5s ease";
                alert.style.opacity = "0";

                setTimeout(() => {
                    alert.remove();
                }, 500);
            });
        }, 5000); // 5 seconds
    }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
    * {
    font-family: "Times New Roman", Times, serif;
}
.checkout-hero,
.checkout-alert {
    width: calc(100% - 40px);
    max-width: 1160px;
    box-sizing: border-box;
}

.checkout-summary__card {
    position: static !important;
    top: auto !important;
}

.checkout-summary__meta {
    margin-top: 18px;
    padding-top: 14px;
    border-top: 1px solid #e5e7eb;
}

.checkout-summary__meta-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 8px 0;
    color: #475569;
    font-size: 15px;
}

.checkout-summary__meta-row strong {
    color: #0f172a;
    font-weight: 700;
}

.checkout-summary__strike {
    margin-right: 8px;
    color: #94a3b8;
    text-decoration: line-through;
    font-weight: 600;
}

.checkout-step__index {
    flex: 0 0 34px;
    min-width: 34px;
    min-height: 34px;
    flex-shrink: 0;
}

.checkout-whatsapp-widget {
    position: fixed;
    right: 22px;
    bottom: 22px;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 14px;
}

.checkout-whatsapp-card {
    width: min(320px, calc(100vw - 36px));
    border-radius: 18px;
    overflow: hidden;
    border: 1px solid #d8e7de;
    background: #ffffff;
    box-shadow: 0 18px 44px rgba(15, 23, 42, 0.16);
}

.checkout-whatsapp-card__header {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 14px 16px 13px;
    background: linear-gradient(135deg, #11897a 0%, #0f766e 100%);
    color: #ffffff;
}

.checkout-whatsapp-card__header strong {
    font-size: 14px;
    font-weight: 700;
    line-height: 1.2;
}

.checkout-whatsapp-card__header span {
    font-size: 12px;
    color: rgba(255, 255, 255, 0.86);
    line-height: 1.35;
}

.checkout-whatsapp-card__body {
    padding: 16px;
    background:
        radial-gradient(circle at 20% 20%, rgba(255, 255, 255, 0.58) 0, rgba(255, 255, 255, 0) 38%),
        radial-gradient(circle at 80% 30%, rgba(15, 118, 110, 0.08) 0, rgba(15, 118, 110, 0) 34%),
        linear-gradient(180deg, #edf4ef 0%, #f7faf8 100%);
}

.checkout-whatsapp-card__message {
    max-width: 88%;
    padding: 11px 12px;
    border-radius: 12px;
    background: #ffffff;
    color: #334155;
    font-size: 13px;
    line-height: 1.45;
    box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
}

.checkout-whatsapp-card__footer {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    background: #ffffff;
    border-top: 1px solid #edf2f7;
}

.checkout-whatsapp-card__placeholder {
    flex: 1;
    min-height: 40px;
    display: inline-flex;
    align-items: center;
    padding: 0 14px;
    border-radius: 999px;
    background: #f4f6f7;
    color: #9aa4b2;
    font-size: 12px;
    line-height: 1.2;
}

.checkout-whatsapp-card__send,
.checkout-whatsapp-fab {
    text-decoration: none;
    transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
}

.checkout-whatsapp-card__send {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #128c7e;
    color: #ffffff;
    font-size: 17px;
    box-shadow: 0 10px 22px rgba(18, 140, 126, 0.22);
}

.checkout-whatsapp-card__send:hover,
.checkout-whatsapp-card__send:focus-visible {
    transform: translateY(-1px);
    background: #0f766e;
    box-shadow: 0 14px 24px rgba(15, 118, 110, 0.25);
}

.checkout-whatsapp-fab {
    width: 62px;
    height: 62px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #29d667 0%, #22c55e 100%);
    color: #ffffff;
    font-size: 32px;
    box-shadow: 0 18px 36px rgba(34, 197, 94, 0.3);
    animation: whatsapp-fab-bounce 6s ease-in-out infinite;
}

.checkout-whatsapp-fab:hover,
.checkout-whatsapp-fab:focus-visible {
    transform: translateY(-2px) scale(1.02);
    box-shadow: 0 22px 40px rgba(34, 197, 94, 0.34);
    animation-play-state: paused;
}

@keyframes whatsapp-fab-bounce {
    0%, 100% {
        transform: translateY(0) scale(1);
    }
    10%, 50% {
        transform: translateY(-16px) scale(1.05);
    }
    30%, 70% {
        transform: translateY(-8px) scale(1.025);
    }
}

@media (max-width: 700px) {
    .checkout-whatsapp-widget {
        right: 16px;
        bottom: 16px;
    }

    .checkout-whatsapp-card {
        display: none;
    }

    .checkout-whatsapp-fab {
        width: 58px;
        height: 58px;
        font-size: 29px;
    }
}

@media (max-height: 760px) {
    .checkout-whatsapp-card {
        display: none;
    }
}

.checkout-address-dialog__body {
    display: block !important; /* 🔥 important */
}

.checkout-alert {
    width: min(calc(100% - 40px), 920px);
    max-width: 920px;
    margin: 18px auto 0;
    padding: 14px 18px;
    border-radius: 16px;
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: break-word;
}

.checkout-alert--success {
    background: #edf9ef;
    border: 1px solid #b7e2c0;
    color: #166534;
}

.checkout-alert--error {
    background: #fff1f2;
    border: 1px solid #fecdd3;
    color: #be123c;
}

.checkout-address-add {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 18px 20px;
    border: 1px solid #fbcfe8;
    border-radius: 18px;
    background: #fff;
    cursor: pointer;
    transition: 0.2s;
}

/* LEFT ICON */
.checkout-address-add__icon {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    background: #ffe4ec;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ff2d6f;
    font-size: 18px;
}

/* TEXT BLOCK */
.checkout-address-add__content {
    flex: 1;
    text-align: left;
}

.checkout-address-add__content strong {
    display: block;
    font-size: 18px;
    color: #ff2d6f;
    font-weight: 700;
}

.checkout-address-add__content small {
    display: block;
    color: #6b7280;
    font-size: 13px;
}

/* RIGHT ARROW */
.checkout-address-add__arrow {
    color: #6b7280;
    font-size: 18px;
}

/* HOVER EFFECT */
.checkout-address-add:hover {
    background: #fff1f7;
    border-color: #f472b6;
}
.profile-page {
    max-width: 1380px;
    margin: 36px auto 56px;
    padding: 0 20px;
}

.profile-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 26px;
}

.profile-header h1 {
    margin: 0 0 10px;
    font-size: clamp(28px, 3vw, 40px);
    color: #191919;
}

.profile-header p {
    margin: 0;
    color: #697386;
    font-size: 15px;
    line-height: 1.6;
}

.profile-header-badge {
    flex-shrink: 0;
    padding: 12px 18px;
    border-radius: 999px;
    background: linear-gradient(135deg, #f7fff4, #ebf8f1);
    color: #1f7a43;
    font-size: 13px;
    font-weight: 700;
    border: 1px solid rgba(76, 175, 80, 0.2);
}

.profile-alert {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px 18px;
    border-radius: 16px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.5;
}

.profile-alert--success {
    background: #edf9ef;
    border: 1px solid #b7e2c0;
    color: #166534;
}

.profile-alert--error {
    background: #fff1f2;
    border: 1px solid #fecdd3;
    color: #be123c;
}

.profile-shell {
    display: grid;
    grid-template-columns: 320px minmax(0, 1fr);
    gap: 22px;
}

.profile-sidebar {
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 28px;
    padding: 28px;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.07);
    align-self: start;
}

.profile-user-card {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 28px;
}

.profile-avatar {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    background: linear-gradient(135deg, #c084fc 0%, #7c3aed 100%);
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    font-weight: 800;
    box-shadow: 0 18px 30px rgba(124, 58, 237, 0.22);
}

.profile-user-card h2 {
    margin: 0 0 6px;
    font-size: 26px;
    color: #0f172a;
}

.profile-user-card p {
    margin: 0;
    color: #64748b;
    font-size: 15px;
}

.profile-user-support {
    padding: 18px;
    border-radius: 22px;
    background: linear-gradient(135deg, #f6f7fb, #eef2ff);
    border: 1px solid #d9def8;
    margin-bottom: 24px;
}

.profile-user-support h3 {
    margin: 0 0 14px;
    font-size: 17px;
    color: #111827;
}

.profile-user-support p {
    margin: 0 0 16px;
    color: #5b6475;
    font-size: 14px;
    line-height: 1.6;
}

.profile-user-support a {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 11px 16px;
    border-radius: 14px;
    background: #111111;
    color: #ffffff;
    font-weight: 700;
}

.profile-nav {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.profile-nav a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    border-radius: 18px;
    color: #0f172a;
    font-size: 16px;
    font-weight: 600;
    transition: background 0.2s ease, transform 0.2s ease, color 0.2s ease;
}

.profile-nav a:hover {
    background: #f8fafc;
    transform: translateX(3px);
}

.profile-nav .profile-tab.is-active {
    background: #dbe3f0;
    color: #111827;
}

.profile-nav .profile-link--danger {
    color: #dc2626;
    margin-top: 4px;
    border-top: 1px solid #eef2f7;
    padding-top: 20px;
}

.profile-content {
    min-width: 0;
}

.profile-section {
    display: none;
    background: #f3f5f9;
    border: 1px solid #dde4ee;
    border-radius: 28px;
    padding: 22px;
    box-shadow: 0 20px 40px rgba(15, 23, 42, 0.05);
}

.profile-section.is-visible {
    display: block;
}

.profile-section-header {
    margin-bottom: 22px;
}

.profile-section-header h3 {
    margin: 0 0 8px;
    font-size: 28px;
    color: #111827;
}

.profile-section-header p {
    margin: 0;
    color: #667085;
    font-size: 14px;
}

.profile-card {
    background: #ffffff;
    border-radius: 24px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 14px 30px rgba(15, 23, 42, 0.05);
}

.profile-form-card {
    padding: 28px;
    margin-bottom: 18px;
}

.profile-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.profile-field {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.profile-field--full {
    grid-column: 1 / -1;
}

.profile-field label,
.address-form-group label,
.address-form-inline label {
    font-size: 14px;
    font-weight: 700;
    color: #334155;
}

.profile-field input,
.profile-field textarea,
.address-search-box input,
.address-form-group input,
.address-form-group textarea,
.address-form-inline input {
    width: 100%;
    border: 1px solid #d7dce4;
    border-radius: 16px;
    background: #ffffff;
    color: #111827;
    font-size: 15px;
    padding: 14px 16px;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.profile-field input:focus,
.profile-field textarea:focus,
.address-search-box input:focus,
.address-form-group input:focus,
.address-form-group textarea:focus,
.address-form-inline input:focus {
    border-color: #f43f7b;
    box-shadow: 0 0 0 4px rgba(244, 63, 123, 0.12);
}

.profile-field textarea,
.address-form-group textarea {
    min-height: 110px;
    resize: vertical;
}

.profile-helper {
    font-size: 12px;
    color: #8b93a7;
}

.profile-address-note {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    border-radius: 18px;
    background: #fdf2f8;
    color: #9d174d;
    font-size: 14px;
    font-weight: 600;
}

.profile-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-top: 8px;
    padding: 14px 28px;
    border: none;
    border-radius: 16px;
    background: linear-gradient(135deg, #111111, #252525);
    color: #ffffff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}

.profile-support-grid {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 18px;
}

.profile-highlight {
    padding: 26px;
    background: linear-gradient(135deg, #effaf2 0%, #daf4de 100%);
    border: 1px solid #cbe9d2;
}

.profile-highlight h4,
.profile-stats h4 {
    margin: 0 0 12px;
    font-size: 18px;
    color: #14532d;
}

.profile-highlight p {
    margin: 0;
    color: #1f5133;
    font-size: 14px;
    line-height: 1.8;
}

.profile-stats {
    padding: 26px;
}

.profile-stats h4 {
    color: #111827;
}

.profile-stat-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.profile-stat-box {
    padding: 18px 14px;
    border-radius: 20px;
    text-align: center;
}

.profile-stat-box strong {
    display: block;
    margin-bottom: 6px;
    font-size: 28px;
    color: #111827;
}

.profile-stat-box span {
    font-size: 13px;
    color: #667085;
}

.profile-stat-box--orders {
    background: #ecfdf3;
}

.profile-stat-box--wishlist {
    background: #eff6ff;
}

.profile-stat-box--spent {
    background: #fff7ed;
}

.address-toolbar {
    margin-bottom: 18px;
}

.address-add-button {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 22px;
    border: 1px solid #d7dce6;
    border-radius: 18px;
    background: #ffffff;
    color: #f43f7b;
    font-size: 15px;
    font-weight: 800;
    cursor: pointer;
}

.address-add-button span {
    display: inline-flex;
    align-items: center;
    gap: 14px;
}

.address-panel {
    background: #ffffff;
    border: 1px solid #dbe2ec;
    border-radius: 24px;
    padding: 28px;
}

.address-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 24px;
}

.address-panel-header h4 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #111827;
}

.address-panel-header p {
    margin: 0;
    color: #697386;
    font-size: 14px;
}

.address-zone-badge {
    padding: 10px 14px;
    border-radius: 999px;
    background: #fdf2f8;
    color: #be185d;
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.address-card {
    border: 1px solid #dce3ee;
    border-radius: 24px;
    padding: 24px;
    background: linear-gradient(135deg, #ffffff 0%, #fbfcfe 100%);
}

.address-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.address-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 18px;
}

.address-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 78px;
    padding: 7px 14px;
    border-radius: 999px;
    background: #111827;
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    margin-bottom: 12px;
}

.address-card h5 {
    margin: 0 0 6px;
    font-size: 22px;
    color: #111827;
}

.address-card small {
    color: #6b7280;
    font-size: 13px;
}

.address-edit-button {
    border: 1px solid #f9a8d4;
    border-radius: 999px;
    background: #fff1f7;
    color: #be185d;
    padding: 10px 16px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.address-card-meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}

.address-meta-line,
.address-detail-line {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    color: #475569;
    font-size: 14px;
    line-height: 1.7;
}

.address-detail-line {
    margin-top: 6px;
}

.address-empty {
    min-height: 520px;
    border: 1px solid #dce3ee;
    border-radius: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 34px;
    text-align: center;
    background: linear-gradient(180deg, #ffffff 0%, #fcfdff 100%);
}

.address-empty-inner {
    max-width: 420px;
}

.address-empty-illustration {
    width: 170px;
    height: 170px;
    margin: 0 auto 22px;
    border-radius: 50%;
    background:
        radial-gradient(circle at 50% 35%, rgba(244, 63, 123, 0.2), transparent 30%),
        radial-gradient(circle at 68% 42%, rgba(250, 204, 21, 0.34), transparent 16%),
        linear-gradient(180deg, #fff7ed 0%, #fdf2f8 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #f59e0b;
    font-size: 72px;
    position: relative;
}

.address-empty-illustration::before,
.address-empty-illustration::after {
    content: '';
    position: absolute;
    border-radius: 999px;
    opacity: 0.85;
}

.address-empty-illustration::before {
    width: 14px;
    height: 14px;
    background: #ef4444;
    top: 24px;
    right: 28px;
}

.address-empty-illustration::after {
    width: 18px;
    height: 18px;
    border: 4px solid #c084fc;
    left: 28px;
    top: 86px;
}

.address-empty h5 {
    margin: 0 0 12px;
    font-size: 22px;
    color: #111827;
}

.address-empty p {
    margin: 0;
    color: #6b7280;
    font-size: 15px;
    line-height: 1.7;
}

.profile-address-modal {
    position: fixed;
    inset: 0;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(17, 24, 39, 0.48);
    backdrop-filter: blur(3px);
    z-index: 10020;
}

.profile-address-modal.is-visible {
    display: flex;
}

.profile-address-dialog {
    width: min(100%, 740px);
    height: min(86vh, 760px);
    max-height: min(86vh, 760px);
    background: #ffffff;
    border-radius: 26px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 28px 60px rgba(15, 23, 42, 0.25);
}

.address-dialog-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 22px 24px;
    border-bottom: 1px solid #eef2f7;
}

.address-dialog-header h3 {
    margin: 0 0 6px;
    font-size: 20px;
    color: #111827;
}

.address-dialog-header p {
    margin: 0;
    color: #282a2d;
    font-size: 13px;
}

.address-dialog-close {
    width: 40px;
    height: 40px;
    border: none;
    border-radius: 50%;
    background: #f5f7fb;
    color: #8a94a6;
    cursor: pointer;
    font-size: 18px;
}

.address-dialog-body {
    flex: 1;
    min-height: 0;
    padding: 18px 22px 22px;
    overflow-y: auto;
    overscroll-behavior: contain;
}

.address-search-box {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 16px;
    border: 1px solid #ead8e5;
    border-radius: 16px;
    background: #ffffff;
    margin-bottom: 18px;
}

.address-search-box i {
    color: #8b93a7;
    font-size: 16px;
}

.address-search-box input {
    border: none;
    box-shadow: none;
    padding-left: 0;
    padding-right: 0;
}

.address-search-box input:focus {
    box-shadow: none;
}

.address-form-card {
    background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
    border: 1px solid #e5e7eb;
    border-radius: 24px;
    padding: 22px;
    box-shadow: 0 18px 36px rgba(15, 23, 42, 0.12);
}

.address-map-card {
    margin-bottom: 18px;
    padding: 18px;
    border: 1px solid #d9e2f4;
    border-radius: 22px;
    background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
    box-shadow: 0 18px 34px rgba(59, 130, 246, 0.08);
}

.address-map-card__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 14px;
}

.address-map-card__top h4 {
    margin: 0;
    color: #0f172a;
    font-size: 16px;
    font-weight: 800;
}

.address-map-card__top p {
    margin: 6px 0 0;
    color: #5b6477;
    font-size: 13px;
    line-height: 1.6;
}

.address-map-card .address-locate-button {
    flex-shrink: 0;
    min-height: 48px;
    white-space: nowrap;
}

.address-pin-map {
    position: relative;
    height: 280px;
    border-radius: 20px;
    overflow: hidden;
    border: 1px solid #cbd5e1;
    background: linear-gradient(180deg, #dbeafe 0%, #f8fafc 100%);
}

.address-pin-map.is-verifying::after {
    content: '';
    position: absolute;
    inset: 0;
    background: rgba(255, 255, 255, 0.18);
    z-index: 420;
    pointer-events: none;
}

.address-pin-map .leaflet-control-attribution,
.address-pin-map .leaflet-control-scale {
    background: rgba(255, 255, 255, 0.86);
}

.address-pin-map .leaflet-control-attribution {
    font-size: 10px;
    padding: 2px 6px;
}

.address-pin-map__loader {
    position: absolute;
    top: 14px;
    left: 14px;
    z-index: 430;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    border-radius: 999px;
    background: rgba(17, 24, 39, 0.78);
    color: #ffffff;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.01em;
    backdrop-filter: blur(8px);
}

.address-pin-map__loader[hidden] {
    display: none !important;
}

.address-pin-map__center {
    position: absolute;
    left: 50%;
    top: 50%;
    z-index: 410;
    pointer-events: none;
    transform: translate(-50%, -100%);
    display: inline-flex;
    flex-direction: column;
    align-items: center;
}

.address-pin-map__pin {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ff186f;
    font-size: 40px;
    line-height: 1;
    filter: drop-shadow(0 10px 18px rgba(244, 63, 123, 0.24));
    transition: transform 0.22s ease;
}

.address-pin-map__shadow {
    width: 20px;
    height: 8px;
    margin-top: 4px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.25);
    filter: blur(0.4px);
    transition: transform 0.22s ease, opacity 0.22s ease;
}

.address-pin-map.is-moving .address-pin-map__pin {
    transform: translateY(-8px) scale(1.04);
}

.address-pin-map.is-moving .address-pin-map__shadow {
    transform: scale(0.82);
    opacity: 0.7;
}

.address-map-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-top: 12px;
}

.address-map-meta p {
    margin: 0;
    color: #475569;
    font-size: 12px;
    line-height: 1.6;
}

.address-map-coordinates {
    display: inline-flex;
    align-items: center;
    padding: 8px 10px;
    border-radius: 999px;
    background: #eef2ff;
    color: #4338ca;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.01em;
    white-space: nowrap;
}

.address-form-actions {
    display: flex;
    align-items: center;
    gap: 14px;
}

.address-verify-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 14px 18px;
    border: 1px solid #cbd5e1;
    border-radius: 18px;
    background: #ffffff;
    color: #0f172a;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 12px 22px rgba(15, 23, 42, 0.06);
}

.address-verify-button:disabled {
    opacity: 0.7;
    cursor: wait;
}

.address-form-actions .address-submit {
    flex: 1;
    width: auto;
}

.address-locate-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 14px 18px;
    border: 1px solid #d9def8;
    border-radius: 18px;
    background: #f8faff;
    color: #4f46e5;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
}

.address-card-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.address-delete-form {
    margin: 0;
}

.address-delete-button {
    border: 1px solid #fecaca;
    border-radius: 999px;
    background: #fff5f5;
    color: #dc2626;
    padding: 10px 16px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.profile-confirm-dialog {
    width: min(100%, 420px);
    background: #ffffff;
    border-radius: 26px;
    overflow: hidden;
    box-shadow: 0 28px 60px rgba(15, 23, 42, 0.25);
}

.confirm-dialog-body {
    padding: 24px;
}

.confirm-dialog-body h3 {
    margin: 0 0 10px;
    font-size: 22px;
    color: #111827;
}

.confirm-dialog-body p {
    margin: 0;
    margin-top:2px;
    color: #282a2d;
    font-size: 14px;
    line-height: 1.7;
}

.confirm-dialog-actions {
    display: flex;
    gap: 12px;
    margin-top: 22px;
}

.confirm-dialog-actions > * {
    flex: 1;
}

.confirm-cancel-button,
.confirm-delete-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: none;
    border-radius: 16px;
    padding: 14px 16px;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
}

.confirm-cancel-button {
    background: #f3f4f6;
    color: #111827;
}

.confirm-delete-submit {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: #ffffff;
}

.address-locate-button:disabled {
    opacity: 0.7;
    cursor: wait;
}

.address-submit:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    box-shadow: none;
}

.address-form-inline {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 16px;
    margin-bottom: 18px;
}

.address-form-inline--equal {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.address-type-picker {
    display: flex;
    align-items: end;
    gap: 10px;
}

.address-type-button {
    min-width: 74px;
    height: 48px;
    border: 1px solid #dbe2ec;
    border-radius: 14px;
    background: #ffffff;
    color: #475569;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.address-type-button:disabled,
.address-type-button.is-disabled {
    opacity: 0.42;
    cursor: not-allowed;
    filter: blur(0.8px);
    box-shadow: none;
}

.address-type-button.is-active {
    border-color: #f43f7b;
    background: #fff1f7;
    color: #be185d;
}

.address-form-group {
    margin-bottom: 16px;
}

.address-form-group--compact {
    margin-bottom: 0;
}

.address-extra-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 16px;
}

.address-extra-grid[hidden] {
    display: none !important;
}

.address-extra-grid.is-visible {
    display: grid;
}

.address-extra-note {
    grid-column: 1 / -1;
    margin: 0;
    color: #6b7280;
    font-size: 12px;
    font-weight: 600;
}

.address-form-group[hidden] {
    display: none;         
}

.checkbox-group {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: #334155;
    font-size: 14px;
    font-weight: 600;
}

.checkbox-group input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: #f43f7b;
    cursor: pointer;
}

.address-location-status {
    margin: 0 0 16px;
    color: #7c3aed;
    font-size: 13px;
    font-weight: 600;
}

.address-submit {
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: none;
    border-radius: 18px;
    background: linear-gradient(135deg, #ff186f 0%, #f43f7b 100%);
    color: #ffffff;
    padding: 16px 18px;
    font-size: 16px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 18px 28px rgba(244, 63, 123, 0.25);
}

@media (min-width: 601px) {
    .payment-options {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .payment-option {
        min-width: 0;
    }

    .payment-option-content {
        height: 100%;
    }

    .checkout-actions {
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
    }

    .checkout-btn {
    background: linear-gradient(135deg, #f7941d 0%, #f36f21 100%);
    border: none;
    color: #ffffff;
    font-size: 20px;
    font-weight: 700;
    padding: 15px 90px;
    border-radius: 999px;
    cursor: pointer;
    box-shadow: 0 10px 18px rgba(247, 148, 29, 0.25);
}

    .checkout-hint {
        margin: 0;
        text-align: center;
    }
}

@media (max-width: 640px) {
    .profile-address-modal {
        align-items: end;
        padding: 12px;
    }

    .profile-address-dialog {
        width: 100%;
        height: min(90vh, 760px);
        max-height: min(90vh, 760px);
        border-radius: 24px 24px 0 0;
    }

    .address-extra-grid {
        grid-template-columns: 1fr;
    }
}
/* ========== BACK BUTTON ========== */
.back-btn {
    display: block;
    margin: 0 auto 24px;
    margin-left:144px;
    padding: 10px 20px;
    background: #c8b8ec;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    width: fit-content;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
}
@media (max-width: 1090px) {
    .back-btn {
    display: block;
    margin: 0 auto 24px;
    margin-left:10px;
    padding: 10px 20px;
    background: #c8b8ec;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    width: fit-content;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
}
    
}
@media (max-width: 1090px) {
    .page-content {
        padding: 0px;
    }
}
@media (max-width: 640px) {
    .checkout-hero__title {
        font-size: 17px;
    }
    
            }
@media (max-width: 600px) {
    .checkout-hero,
    .checkout-alert {
        width: calc(100% - 24px);
    }

    .checkout-grid {
        margin-bottom: 36px;
        padding: 0 12px;
        gap: 16px;
    }

    .checkout-card {
        padding: 16px;
        border-radius: 18px;
    }

    .checkout-step {
        align-items: flex-start;
    }

    .checkout-step > div {
        min-width: 0;
    }

    .checkout-step__title {
        font-size: 18px;
        line-height: 1.3;
    }

    .checkout-step__desc {
        line-height: 1.5;
    }

    .checkout-input,
    .checkout-textarea,
    .address-search-box input,
    .address-form-group input,
    .address-form-group textarea,
    .address-form-inline input {
        font-size: 16px;
        box-sizing: border-box;
    }

    .checkout-address-picker {
        padding: 14px;
        border-radius: 14px;
    }

    .checkout-address-picker__top {
        flex-wrap: wrap;
        gap: 6px 12px;
    }

    .checkout-address-picker__title {
        font-size: 15px;
    }

    .checkout-address-picker__text {
        -webkit-line-clamp: 3;
        line-height: 1.5;
    }

    .payment-option-content {
        align-items: flex-start;
        gap: 12px;
        padding: 14px 15px;
    }

    .payment-option-icon {
        font-size: 24px;
    }

    .payment-option strong {
        font-size: 15px;
    }

    .checkout-actions {
        align-items: stretch;
    }

    .checkout-btn {
        width: 100%;
        max-width: none;
        padding: 14px 18px;
        font-size: 16px;
        text-align: center;
    }

    .checkout-summary__items {
        gap: 12px;
    }

    .checkout-item {
        gap: 8px;
    }

    .checkout-item__price {
        white-space: nowrap;
    }

    .checkout-summary__meta-row,
    .checkout-summary__total {
        gap: 10px;
        font-size: 14px;
    }

    .checkout-support__cta {
        width: 100%;
    }

    .checkout-address-modal,
    .profile-address-modal {
        padding: 10px;
        align-items: flex-end;
    }

    .checkout-address-dialog,
    .profile-address-dialog {
        width: 100%;
        max-width: 100%;
        border-radius: 24px 24px 0 0;
    }

    .checkout-address-dialog {
        max-height: 90vh;
    }

    .profile-address-dialog {
        height: min(90vh, 760px);
        max-height: min(90vh, 760px);
    }

    .checkout-address-dialog__header,
    .address-dialog-header {
        align-items: flex-start;
        gap: 12px;
        padding: 18px 18px 16px;
    }

    .checkout-address-dialog__header h3,
    .address-dialog-header h3 {
        font-size: 22px;
        line-height: 1.2;
    }

    .checkout-address-dialog__header p,
    .address-dialog-header p {
        line-height: 1.5;
    }

    .checkout-address-dialog__close,
    .address-dialog-close {
        width: 38px;
        height: 38px;
        flex-shrink: 0;
    }

    .checkout-address-dialog__body,
    .address-dialog-body {
        padding: 16px;
    }

    .checkout-address-add {
        margin-bottom: 18px;
        padding: 14px 16px;
        border-radius: 16px;
    }

    .checkout-address-add__content strong {
        font-size: 16px;
    }

    .checkout-address-add__content small {
        font-size: 12px;
    }

    .checkout-address-option {
        gap: 12px;
        padding: 14px;
    }

    .checkout-address-option.is-disabled {
        opacity: 0.65;
        border-style: dashed;
    }

    .checkout-address-option__icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        font-size: 16px;
    }

    .checkout-address-option__title {
        font-size: 16px;
    }

    .checkout-address-option__meta {
        font-size: 12px;
    }

    .checkout-address-option__text {
        font-size: 13px;
        line-height: 1.5;
    }

    .address-search-box {
        margin-bottom: 14px;
        padding: 0 14px;
    }

    .address-search-box input {
        min-width: 0;
    }

    .address-form-card {
        padding: 16px;
        border-radius: 20px;
        box-sizing: border-box;
    }

    .address-map-card {
        padding: 14px;
        border-radius: 18px;
        margin-bottom: 14px;
    }

    .address-map-card__top {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }

    .address-map-card .address-locate-button {
        width: 100%;
        justify-content: center;
    }

    .address-pin-map {
        height: 230px;
        border-radius: 16px;
    }

    .address-map-meta {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .address-map-coordinates {
        justify-content: center;
    }

    .address-form-inline {
        grid-template-columns: 1fr;
        gap: 14px;
        margin-bottom: 14px;
    }

    .address-form-inline > div:first-child {
        min-width: 0;
    }

    .address-type-picker {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        align-items: stretch;
        gap: 8px;
        width: 100%;
    }

    .address-type-button {
        width: 100%;
        min-width: 0;
        min-height: 44px;
        height: auto;
        padding: 10px 8px;
        border-radius: 12px;
        font-size: 13px;
    }

    .address-location-status {
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .address-form-group {
        margin-bottom: 14px;
    }

    .address-form-group textarea {
        min-height: 100px;
    }

    .address-extra-grid {
        grid-template-columns: 1fr;
        gap: 12px;
        margin-bottom: 14px;
    }

    .address-extra-note {
        line-height: 1.5;
    }

    .address-form-actions {
        flex-direction: column;
        gap: 10px;
    }

    .address-verify-button,
    .address-locate-button,
    .address-submit {
        width: 100%;
        justify-content: center;
        padding: 14px 16px;
    }
}
            @media (max-width: 400px) {
            .checkout-step__desc {
    font-size: 12px;
    color: #6b7280;
    padding-left:5px;
}
.checkout-step__title {
    font-size: 20px;
    color: #1f2937;
    margin: 0px 9px 4px;
}
.checkout-step__index {
    width: 36px;
    height: 36px;
    min-width: 36px;
    min-height: 36px;
    flex: 0 0 36px;
    border-radius: 50%;
    background: #3b0764;
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
}
.checkout-btn {
    display: block;
    margin-top: 0px;
    text-align: center;
}
.checkout-hero__badge {
    background: #ffffff;
    padding: 3px 14px;
    border-radius: 14px;
    border: 1px solid rgba(247, 148, 29, 0.25);
    box-shadow: 0 10px 20px rgba(247, 148, 29, 0.15);
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin: -6px auto 0;   /* center horizontally */
    align-items: center;   /* text center */
    text-align: center;
}
.address-form-group input{
    font-size: 14px;
        box-sizing: border-box;
}
.checkout-whatsapp-fab {
        width: 45px;
        height: 45px;
        font-size: 27px;
    }
            }
            .checkout-support__cta {
        width: 39%;
    }
    
           
</style>
                            
