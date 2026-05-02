<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/shop_delivery_validation.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

function fetch_profile_user(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function fetch_profile_stats(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_orders = (int) ($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $wishlist_count = (int) ($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("SELECT SUM(total_amount) FROM orders WHERE user_id = ? AND payment_status = 'paid'");
    $stmt->execute([$user_id]);
    $total_spent = (float) ($stmt->fetchColumn() ?: 0);

    return [
        'total_orders' => $total_orders,
        'wishlist_count' => $wishlist_count,
        'total_spent' => $total_spent,
    ];
}

function empty_profile_address(string $fallback_location = ''): array
{
    return [
        'type' => 'Home',
        'location' => $fallback_location !== '' ? $fallback_location : 'Saved Address',
        'current_location_used' => '0',
        'flat_floor' => '',
        'building_name' => '',
        'street' => '',
        'landmark' => '',
        'place_name' => '',
    ];
}

function normalize_profile_address_type(string $address_type): string
{
    $normalized_type = ucfirst(strtolower(trim($address_type)));
    return in_array($normalized_type, ['Home', 'Work', 'Other'], true) ? $normalized_type : 'Home';
}

function normalize_profile_street_value(string $street): string
{
    $street = trim($street);
    if ($street === '') {
        return '';
    }

    $lines = preg_split("/\r\n|\n|\r/", $street) ?: [$street];
    $parts = [];

    foreach ($lines as $line) {
        $line = trim((string) $line);
        if ($line === '') {
            continue;
        }

        $line = preg_replace('/^(Flat\s*\/\s*Floor|Building\s*Name)\s*:\s*/i', '', $line) ?? $line;
        $line = trim($line, " ,");

        if ($line !== '') {
            $parts[] = $line;
        }
    }

    $normalized_street = implode(', ', $parts);
    $normalized_street = preg_replace('/\s*,\s*/', ', ', $normalized_street) ?? $normalized_street;
    $normalized_street = preg_replace('/\s+/', ' ', $normalized_street) ?? $normalized_street;

    return trim($normalized_street, " ,");
}

function sanitize_profile_address_entry(array $entry, string $fallback_location = ''): array
{
    $data = empty_profile_address($fallback_location);
    $data['type'] = normalize_profile_address_type((string) ($entry['type'] ?? $data['type']));
    $data['location'] = trim((string) ($entry['location'] ?? $data['location']));
    $data['current_location_used'] = ((string) ($entry['current_location_used'] ?? '0')) === '1' ? '1' : '0';
    $data['flat_floor'] = trim((string) ($entry['flat_floor'] ?? ''));
    $data['building_name'] = trim((string) ($entry['building_name'] ?? ''));
    $data['street'] = normalize_profile_street_value((string) ($entry['street'] ?? ''));
    $data['landmark'] = trim((string) ($entry['landmark'] ?? ''));
    $data['place_name'] = trim((string) ($entry['place_name'] ?? $entry['other_place_name'] ?? ''));

    if ($data['location'] === '') {
        $data['location'] = $fallback_location !== '' ? $fallback_location : 'Saved Address';
    }

    if ($data['type'] !== 'Other') {
        $data['place_name'] = '';
    }

    if ($data['flat_floor'] !== '' || $data['building_name'] !== '') {
        $data['current_location_used'] = '1';
    }

    return $data;
}

function parse_profile_address(?string $stored_address, string $fallback_location = ''): array
{
    $stored_address = trim((string) $stored_address);
    $data = empty_profile_address($fallback_location);

    if ($stored_address === '') {
        return $data;
    }

    $lines = preg_split("/\r\n|\n|\r/", $stored_address) ?: [];
    $lines = array_values(array_filter(array_map('trim', $lines), static function ($line) {
        return $line !== '';
    }));

    if (count($lines) >= 2 && in_array(strtolower($lines[0]), ['home', 'work', 'other'], true)) {
        $data['type'] = ucfirst(strtolower($lines[0]));
        $location_index = 1;

        if ($data['type'] === 'Other' && isset($lines[1]) && stripos($lines[1], 'Place Name:') === 0) {
            $data['place_name'] = trim(substr($lines[1], strlen('Place Name:')));
            $location_index = 2;
        }

        $data['location'] = $lines[$location_index] ?? $data['location'];

        $street_lines = [];
        foreach (array_slice($lines, $location_index + 1) as $line) {
            if (stripos($line, 'Flat / Floor:') === 0) {
                $data['flat_floor'] = trim(substr($line, strlen('Flat / Floor:')));
                $data['current_location_used'] = '1';
                continue;
            }

            if (stripos($line, 'Building Name:') === 0) {
                $data['building_name'] = trim(substr($line, strlen('Building Name:')));
                $data['current_location_used'] = '1';
                continue;
            }

            if (stripos($line, 'Landmark:') === 0) {
                $data['landmark'] = trim(substr($line, strlen('Landmark:')));
                continue;
            }
            $street_lines[] = $line;
        }

        $data['street'] = implode("\n", $street_lines);
        return $data;
    }

    if (count($lines) > 1) {
        $data['location'] = $lines[0];
        $data['street'] = implode("\n", array_slice($lines, 1));
        return $data;
    }

    $data['street'] = $stored_address;
    return $data;
}

function sort_profile_addresses(array $addresses): array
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

function extract_profile_address_json_fragments(string $value): array
{
    $value = trim($value);
    if ($value === '' || strpos($value, '"type"') === false) {
        return [];
    }

    $fragments = [];
    $length = strlen($value);
    $depth = 0;
    $start = null;
    $in_string = false;
    $escape_next = false;

    for ($index = 0; $index < $length; $index++) {
        $character = $value[$index];

        if ($escape_next) {
            $escape_next = false;
            continue;
        }

        if ($character === '\\' && $in_string) {
            $escape_next = true;
            continue;
        }

        if ($character === '"') {
            $in_string = !$in_string;
            continue;
        }

        if ($in_string) {
            continue;
        }

        if ($character === '{') {
            if ($depth === 0) {
                $start = $index;
            }

            $depth++;
            continue;
        }

        if ($character === '}' && $depth > 0) {
            $depth--;

            if ($depth === 0 && $start !== null) {
                $fragments[] = substr($value, $start, ($index - $start) + 1);
                $start = null;
            }
        }
    }

    return $fragments;
}

function decode_profile_address_json(string $value)
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    $candidates = [$value];
    $html_decoded_value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($html_decoded_value !== '' && $html_decoded_value !== $value) {
        $candidates[] = $html_decoded_value;
    }

    foreach ($candidates as $candidate) {
        $decoded = json_decode($candidate, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        $recovered_entries = [];
        foreach (extract_profile_address_json_fragments($candidate) as $fragment) {
            $fragment_decoded = json_decode($fragment, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($fragment_decoded)) {
                continue;
            }

            $recovered_entries[] = $fragment_decoded;
        }

        if ($recovered_entries !== []) {
            return $recovered_entries;
        }

        $stripped_candidate = trim(stripcslashes($candidate));
        if ($stripped_candidate !== '' && $stripped_candidate !== $candidate) {
            $decoded = json_decode($stripped_candidate, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }

            $recovered_entries = [];
            foreach (extract_profile_address_json_fragments($stripped_candidate) as $fragment) {
                $fragment_decoded = json_decode($fragment, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($fragment_decoded)) {
                    continue;
                }

                $recovered_entries[] = $fragment_decoded;
            }

            if ($recovered_entries !== []) {
                return $recovered_entries;
            }
        }
    }

    return null;
}

function collect_profile_addresses($value, string $fallback_location, array &$addresses): void
{
    if (is_string($value)) {
        $trimmed_value = trim($value);
        if ($trimmed_value === '') {
            return;
        }

        $decoded = decode_profile_address_json($trimmed_value);
        if (is_array($decoded)) {
            collect_profile_addresses($decoded, $fallback_location, $addresses);
            return;
        }
        if (is_string($decoded) && $decoded !== $trimmed_value) {
            collect_profile_addresses($decoded, $fallback_location, $addresses);
            return;
        }

        $parsed_address = parse_profile_address($trimmed_value, $fallback_location);
        if ($parsed_address['street'] !== '') {
            $nested_addresses = [];
            $normalized_street = trim(html_entity_decode((string) $parsed_address['street'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $nested_decoded = $normalized_street !== '' ? decode_profile_address_json($normalized_street) : null;

            if ($nested_decoded !== null) {
                collect_profile_addresses($nested_decoded, $fallback_location, $nested_addresses);
            }

            if ($nested_addresses !== []) {
                foreach ($nested_addresses as $type => $nested_address) {
                    $addresses[$type] = $nested_address;
                }
                return;
            }

            $addresses[$parsed_address['type']] = $parsed_address;
        }
        return;
    }

    if (!is_array($value)) {
        return;
    }

    if (isset($value['addresses']) && is_array($value['addresses'])) {
        collect_profile_addresses($value['addresses'], $fallback_location, $addresses);
        return;
    }

    $is_address_entry = isset($value['type']) || isset($value['location']) || isset($value['street']) || isset($value['landmark']) || isset($value['place_name']) || isset($value['other_place_name']) || isset($value['current_location_used']) || isset($value['flat_floor']) || isset($value['building_name']);
    if ($is_address_entry) {
        $street_value = trim((string) ($value['street'] ?? ''));
        $nested_decoded = $street_value !== '' ? decode_profile_address_json($street_value) : null;

        if ($nested_decoded !== null) {
            $nested_addresses = [];

            collect_profile_addresses($nested_decoded, $fallback_location, $nested_addresses);

            if ($nested_addresses !== []) {
                foreach ($nested_addresses as $type => $nested_address) {
                    $addresses[$type] = $nested_address;
                }
                return;
            }
        }

        $parsed_address = sanitize_profile_address_entry($value, $fallback_location);
        if ($parsed_address['street'] !== '') {
            $addresses[$parsed_address['type']] = $parsed_address;
        }
        return;
    }

    foreach ($value as $item) {
        collect_profile_addresses($item, $fallback_location, $addresses);
    }
}

function parse_profile_addresses(?string $stored_address, string $fallback_location = ''): array
{
    $stored_address = trim((string) $stored_address);

    if ($stored_address === '') {
        return [];
    }

    $parsed_addresses = [];
    collect_profile_addresses($stored_address, $fallback_location, $parsed_addresses);

    return $parsed_addresses === []
        ? []
        : sort_profile_addresses(array_values($parsed_addresses));
}

function normalize_profile_address_storage(?string $stored_address, string $fallback_location = ''): string
{
    $stored_address = trim((string) $stored_address);
    if ($stored_address === '') {
        return '';
    }

    $parsed_addresses = parse_profile_addresses($stored_address, $fallback_location);
    if ($parsed_addresses === []) {
        return $stored_address;
    }

    $normalized_address = format_profile_addresses($parsed_addresses, $fallback_location);
    return $normalized_address !== '' ? $normalized_address : $stored_address;
}

function format_profile_address(string $address_type, string $location_name, string $street_address, string $landmark = '', string $place_name = ''): string
{
    $address = sanitize_profile_address_entry([
        'type' => $address_type,
        'location' => $location_name,
        'street' => $street_address,
        'landmark' => $landmark,
        'place_name' => $place_name,
    ]);

    $parts = [$address['type']];

    if ($address['type'] === 'Other' && $address['place_name'] !== '') {
        $parts[] = 'Place Name: ' . $address['place_name'];
    }

    $parts[] = $address['location'];
    $parts[] = $address['street'];

    if ($address['landmark'] !== '') {
        $parts[] = 'Landmark: ' . $address['landmark'];
    }

    $parts = array_values(array_filter($parts, static function ($value) {
        return $value !== '';
    }));

    return implode("\n", $parts);
}

function format_profile_addresses(array $addresses, string $fallback_location = ''): string
{
    $formatted_addresses = [];
    foreach ($addresses as $address) {
        if (!is_array($address)) {
            continue;
        }

        $formatted_address = sanitize_profile_address_entry($address, $fallback_location);
        if ($formatted_address['street'] === '') {
            continue;
        }

        $formatted_addresses[$formatted_address['type']] = $formatted_address;
    }

    $formatted_addresses = sort_profile_addresses(array_values($formatted_addresses));
    return $formatted_addresses === []
        ? ''
        : (json_encode($formatted_addresses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
}

function upsert_profile_address(array $addresses, array $entry, string $fallback_location = ''): array
{
    $address_map = [];
    foreach ($addresses as $address) {
        if (!is_array($address)) {
            continue;
        }

        $normalized_address = sanitize_profile_address_entry($address, $fallback_location);
        if ($normalized_address['street'] === '') {
            continue;
        }

        $address_map[$normalized_address['type']] = $normalized_address;
    }

    $normalized_entry = sanitize_profile_address_entry($entry, $fallback_location);
    if ($normalized_entry['street'] !== '') {
        $address_map[$normalized_entry['type']] = $normalized_entry;
    }

    return sort_profile_addresses(array_values($address_map));
}

function create_profile_address_form(string $fallback_location = ''): array
{
    return [
        'address_type' => 'Home',
        'place_name' => '',
        'location_name' => $fallback_location,
        'current_location_used' => '0',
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
        'editing_address_id' => '',
    ];
}

function sanitize_profile_saved_address_entry(array $entry, string $fallback_location = ''): array
{
    return [
        'type' => isset($entry['type']) ? ucfirst(strtolower(trim((string) $entry['type']))) : 'Home',
        'location' => trim((string) ($entry['location'] ?? $fallback_location)),
        'street' => trim((string) ($entry['street'] ?? '')),
        'landmark' => trim((string) ($entry['landmark'] ?? '')),
        'place_name' => trim((string) ($entry['place_name'] ?? '')),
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

function sort_profile_saved_addresses(array $addresses): array
{
    return sort_profile_addresses($addresses);
}

function clean_profile_address_part(string $value): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
    $value = preg_replace('/^(flat\s*\/\s*floor|building\s*name)\s*:\s*/i', '', (string) $value);

    return trim((string) $value, " ,");
}

function unique_profile_address_parts(array $parts): array
{
    $seen = [];
    $normalized_parts = [];

    foreach ($parts as $part) {
        $segments = preg_split('/\s*,\s*/', (string) $part) ?: [];

        foreach ($segments as $segment) {
            $clean_part = clean_profile_address_part((string) $segment);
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

function compose_profile_street_address(string $street_address, string $flat_floor = '', string $building_name = ''): string
{
    return implode(', ', unique_profile_address_parts([
        $flat_floor,
        $building_name,
        $street_address,
    ]));
}

function build_profile_manual_address_query(array $address_form): string
{
    $parts = [
        (string) ($address_form['place_name'] ?? ''),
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

    return implode(', ', unique_profile_address_parts($parts));
}

function normalize_profile_location_token(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '', $value) ?? '';

    return $value;
}

function resolve_profile_selected_location_candidate(array $address_form, string $fallback_location = ''): ?array
{
    $session_coordinates = $_SESSION['user_coordinates'] ?? null;
    if (!is_array($session_coordinates)) {
        return null;
    }

    $latitude = isset($session_coordinates['lat']) ? (float) $session_coordinates['lat'] : null;
    $longitude = isset($session_coordinates['lng']) ? (float) $session_coordinates['lng'] : null;
    if (!mhnz_validate_coordinate_range($latitude, $longitude)) {
        return null;
    }

    $selected_location = trim((string) ($_SESSION['user_location'] ?? $fallback_location));
    $selected_token = normalize_profile_location_token($selected_location);
    if ($selected_token === '') {
        return null;
    }

    $candidate_parts = [
        (string) ($address_form['location_name'] ?? ''),
        (string) ($address_form['city'] ?? ''),
        $fallback_location,
    ];

    $matches_selected_location = false;
    $has_conflicting_location = false;
    foreach ($candidate_parts as $part) {
        $normalized_part = normalize_profile_location_token((string) $part);
        if ($normalized_part === '') {
            continue;
        }

        if (
            str_contains($normalized_part, $selected_token)
            || str_contains($selected_token, $normalized_part)
        ) {
            $matches_selected_location = true;
            continue;
        }

        if (strlen($normalized_part) >= 4) {
            $has_conflicting_location = true;
        }
    }

    if (!$matches_selected_location || $has_conflicting_location) {
        return null;
    }

    return [
        'latitude' => $latitude,
        'longitude' => $longitude,
        'location_name' => $selected_location,
        'street_address' => trim((string) ($address_form['street_address'] ?? '')),
        'landmark' => trim((string) ($address_form['landmark'] ?? '')),
        'area' => trim((string) ($address_form['area'] ?? '')),
        'city' => trim((string) ($address_form['city'] ?? '')),
        'state' => trim((string) ($address_form['state'] ?? 'Tamil Nadu')),
        'pincode' => trim((string) ($address_form['address_pincode'] ?? '')),
    ];
}

function resolve_profile_manual_address_candidate(PDO $pdo, array $address_form): ?array
{
    $query = build_profile_manual_address_query($address_form);
    if (strlen($query) < 3) {
        return null;
    }

    foreach (mhnz_geocode_search_candidates($query, 5) as $address_payload) {
        $candidate_latitude = isset($address_payload['latitude']) ? (float) $address_payload['latitude'] : null;
        $candidate_longitude = isset($address_payload['longitude']) ? (float) $address_payload['longitude'] : null;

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
            'location_name' => trim((string) ($address_payload['location_name'] ?? '')),
            'street_address' => trim((string) ($address_payload['street_address'] ?? '')),
            'landmark' => trim((string) ($address_payload['landmark'] ?? '')),
            'area' => trim((string) ($address_payload['area'] ?? '')),
            'city' => trim((string) ($address_payload['city'] ?? '')),
            'state' => trim((string) ($address_payload['state'] ?? 'Tamil Nadu')),
            'pincode' => trim((string) ($address_payload['pincode'] ?? '')),
        ];
    }

    return null;
}

function fetch_profile_db_addresses(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT id, address_type, place_name, flat_number, building_name,
               street_address, landmark, area, city, state, pincode, latitude, longitude, is_default
        FROM user_addresses
        WHERE user_id = ?
        ORDER BY is_default DESC, id DESC
    ");
    $stmt->execute([$user_id]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function build_profile_saved_addresses_from_db(array $db_addresses, string $fallback_location = ''): array
{
    $saved_addresses = [];

    foreach ($db_addresses as $addr) {
        $location_parts = array_filter([
            trim((string) ($addr['area'] ?? '')),
            trim((string) ($addr['city'] ?? '')),
        ]);

        $saved_addresses[] = sanitize_profile_saved_address_entry([
            'type' => ucfirst(strtolower(trim((string) ($addr['address_type'] ?? 'Home')))),
            'location' => !empty($location_parts) ? implode(', ', $location_parts) : $fallback_location,
            'street' => compose_profile_street_address(
                (string) ($addr['street_address'] ?? ''),
                (string) ($addr['flat_number'] ?? ''),
                (string) ($addr['building_name'] ?? '')
            ),
            'landmark' => trim((string) ($addr['landmark'] ?? '')),
            'place_name' => trim((string) ($addr['place_name'] ?? '')),
            'pincode' => trim((string) ($addr['pincode'] ?? '')),
            'latitude' => ($addr['latitude'] ?? null) !== null ? (float) $addr['latitude'] : null,
            'longitude' => ($addr['longitude'] ?? null) !== null ? (float) $addr['longitude'] : null,
            'area' => trim((string) ($addr['area'] ?? '')),
            'city' => trim((string) ($addr['city'] ?? '')),
            'state' => trim((string) ($addr['state'] ?? 'Tamil Nadu')),
            'is_default' => !empty($addr['is_default']) ? '1' : '0',
            'db_id' => (int) ($addr['id'] ?? 0),
        ], $fallback_location);
    }

    return sort_profile_saved_addresses($saved_addresses);
}

function load_profile_address_state(PDO $pdo, int $user_id, string $fallback_location = ''): array
{
    $db_addresses = fetch_profile_db_addresses($pdo, $user_id);

    return [
        'db_addresses' => $db_addresses,
        'address_count' => count($db_addresses),
        'user_addresses' => array_slice($db_addresses, 0, 3),
        'saved_addresses' => build_profile_saved_addresses_from_db($db_addresses, $fallback_location),
    ];
}

$fallback_location = trim((string) ($_SESSION['user_location'] ?? ''));
$user_id = (int) $_SESSION['user_id'];
$success_message = '';
$error_message = '';
$active_tab = 'profile-info';
$show_address_modal = false;
$user = [];
$total_orders = 0;
$wishlist_count = 0;
$total_spent = 0.0;

try {
    $user = fetch_profile_user($pdo, $user_id);

    if (!$user) {
        header('Location: login.php');
        exit;
    }

    $stats = fetch_profile_stats($pdo, $user_id);
    $total_orders = $stats['total_orders'];
    $wishlist_count = $stats['wishlist_count'];
    $total_spent = $stats['total_spent'];
} catch (PDOException $e) {
    $error_message = 'Error loading profile: ' . $e->getMessage();
}

try {
    $address_state = load_profile_address_state($pdo, $user_id, $fallback_location);
    $db_addresses = $address_state['db_addresses'];
    $address_count = $address_state['address_count'];
    $user_addresses = $address_state['user_addresses'];
    $saved_addresses = $address_state['saved_addresses'];
} catch (PDOException $e) {
    $db_addresses = [];
    $address_count = 0;
    $user_addresses = [];
    $saved_addresses = [];
}

$address_form = create_profile_address_form($fallback_location);

$is_save_address_request = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (
        isset($_POST['save_address'])
        || trim((string) ($_POST['address_form_action'] ?? '')) === 'save_address'
    );

if ($is_save_address_request) {
    $active_tab = 'addresses';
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
        'editing_address_id' => trim((string) ($_POST['editing_address_id'] ?? '')),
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

    $editing_address_id = (int) $address_form['editing_address_id'];

    if ($address_form['form_mode'] === 'edit' && $editing_address_id <= 0) {
        $error_message = 'Saved address details could not be loaded. Please try again.';
    } elseif ($address_form['city'] === '') {
        $error_message = 'City is required.';
    } elseif ($address_form['address_pincode'] === '') {
        $error_message = 'Pincode is required.';
    } elseif (!preg_match('/^\d{6}$/', $address_form['address_pincode'])) {
        $error_message = 'Enter a valid 6-digit pincode.';
    } elseif ($address_form['street_address'] === '') {
        $error_message = 'Complete address is required.';
    } elseif (
        $address_form['current_location_used'] === '1'
        && $address_form['flat_floor'] === ''
        && $address_form['building_name'] === ''
    ) {
        $error_message = 'Enter flat / floor or building name for the current location address.';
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
                throw new RuntimeException($address_form['address_type'] . ' address already exists. Please edit the existing saved address instead.');
            }

            $saved_type = $address_form['address_type'];
            $location_parts = array_map('trim', explode(',', $address_form['location_name']));
            $area = $address_form['area'] !== '' ? $address_form['area'] : ($location_parts[0] ?? '');
            $city = $address_form['city'] !== '' ? $address_form['city'] : ($location_parts[1] ?? $location_parts[0] ?? 'Not specified');

            $flat_number = trim((string) $address_form['flat_floor']);
            $building_name = trim((string) $address_form['building_name']);
            $street_address = trim((string) $address_form['street_address']);
            $composed_street_address = compose_profile_street_address($street_address, $flat_number, $building_name);
            $resolved_pincode = trim($address_form['address_pincode']);

            if ($resolved_pincode === '' || $resolved_pincode === '000000') {
                $resolved_pincode = mhnz_checkout_extract_pincode(implode(', ', array_filter([
                    $address_form['location_name'],
                    $composed_street_address,
                    $address_form['landmark'],
                ])));
            }

            $resolved_latitude = is_numeric($address_form['address_latitude']) ? (float) $address_form['address_latitude'] : null;
            $resolved_longitude = is_numeric($address_form['address_longitude']) ? (float) $address_form['address_longitude'] : null;

            if (!mhnz_validate_coordinate_range($resolved_latitude, $resolved_longitude)) {
                $manual_candidate = resolve_profile_manual_address_candidate($pdo, $address_form);

                if ($manual_candidate) {
                    $resolved_latitude = (float) $manual_candidate['latitude'];
                    $resolved_longitude = (float) $manual_candidate['longitude'];
                    $address_form['address_latitude'] = (string) $resolved_latitude;
                    $address_form['address_longitude'] = (string) $resolved_longitude;

                    if ($address_form['location_name'] === '' && $manual_candidate['location_name'] !== '') {
                        $address_form['location_name'] = $manual_candidate['location_name'];
                    }

                    if ($address_form['landmark'] === '' && $manual_candidate['landmark'] !== '') {
                        $address_form['landmark'] = $manual_candidate['landmark'];
                    }

                    if ($area === '' && $manual_candidate['area'] !== '') {
                        $area = $manual_candidate['area'];
                    }

                    if ($city === '' || $city === 'Not specified') {
                        if ($manual_candidate['city'] !== '') {
                            $city = $manual_candidate['city'];
                        }
                    }

                    if ($address_form['state'] === '' && $manual_candidate['state'] !== '') {
                        $address_form['state'] = $manual_candidate['state'];
                    }

                    if (($resolved_pincode === '' || $resolved_pincode === '000000') && $manual_candidate['pincode'] !== '') {
                        $resolved_pincode = $manual_candidate['pincode'];
                    }
                }
            }

            if (!mhnz_validate_coordinate_range($resolved_latitude, $resolved_longitude)) {
                $selected_location_candidate = resolve_profile_selected_location_candidate($address_form, $fallback_location);

                if ($selected_location_candidate) {
                    $resolved_latitude = (float) $selected_location_candidate['latitude'];
                    $resolved_longitude = (float) $selected_location_candidate['longitude'];
                    $address_form['address_latitude'] = (string) $resolved_latitude;
                    $address_form['address_longitude'] = (string) $resolved_longitude;

                    if ($address_form['location_name'] === '' && $selected_location_candidate['location_name'] !== '') {
                        $address_form['location_name'] = $selected_location_candidate['location_name'];
                    }

                    if ($area === '' && $selected_location_candidate['area'] !== '') {
                        $area = $selected_location_candidate['area'];
                    }

                    if ($city === '' || $city === 'Not specified') {
                        if ($selected_location_candidate['city'] !== '') {
                            $city = $selected_location_candidate['city'];
                        }
                    }

                    if ($address_form['state'] === '' && $selected_location_candidate['state'] !== '') {
                        $address_form['state'] = $selected_location_candidate['state'];
                    }
                }
            }

            if (!mhnz_validate_coordinate_range($resolved_latitude, $resolved_longitude)) {
                throw new RuntimeException('Use current location, Verify Typed Address, or search and select a deliverable address before saving.');
            }

            $boundary_match = mhnz_match_service_location_by_coordinates($pdo, $resolved_latitude, $resolved_longitude);
            if (empty($boundary_match['available'])) {
                throw new RuntimeException($boundary_match['message'] ?? 'This address is outside our delivery boundary.');
            }

            if ($address_form['form_mode'] === 'edit') {
                $stmt = $pdo->prepare("
                    SELECT id, address_type, is_default
                    FROM user_addresses
                    WHERE id = ? AND user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$editing_address_id, $user_id]);
                $existing_address = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existing_address) {
                    throw new RuntimeException('This saved address could not be found. Please refresh and try again.');
                }

                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                }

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
                    $resolved_pincode !== '' ? $resolved_pincode : '000000',
                    $resolved_latitude,
                    $resolved_longitude,
                    $editing_address_id,
                    $user_id,
                ]);

                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?");
                    $stmt->execute([$editing_address_id, $user_id]);
                }
            } else {
                if ($address_form['is_default'] === '1') {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                }

                $stmt = $pdo->prepare("
                    INSERT INTO user_addresses (
                        user_id, address_type, place_name,
                        flat_number, building_name, street_address, landmark,
                        area, city, state, pincode, latitude, longitude, is_default
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $is_first_address = empty($db_addresses) ? 1 : 0;
                $stmt->execute([
                    $user_id,
                    $saved_type,
                    $address_form['place_name'],
                    $flat_number,
                    $building_name,
                    $street_address,
                    $address_form['landmark'],
                    $area,
                    $city,
                    $address_form['state'] !== '' ? $address_form['state'] : 'Tamil Nadu',
                    $resolved_pincode !== '' ? $resolved_pincode : '000000',
                    $resolved_latitude,
                    $resolved_longitude,
                    $address_form['is_default'] === '1' ? 1 : $is_first_address,
                ]);
            }

            $pdo->commit();

            $address_state = load_profile_address_state($pdo, $user_id, $fallback_location);
            $db_addresses = $address_state['db_addresses'];
            $address_count = $address_state['address_count'];
            $user_addresses = $address_state['user_addresses'];
            $saved_addresses = $address_state['saved_addresses'];
            $address_form = create_profile_address_form($fallback_location);
            $show_address_modal = false;
            $success_message = $saved_type . ' address saved successfully!';
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error_message = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error_message = 'Error saving address: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_address'])) {
    $active_tab = 'addresses';
    $address_id_to_delete = (int) ($_POST['delete_address_id'] ?? 0);

    if ($address_id_to_delete <= 0) {
        $error_message = 'Invalid address selected for deletion.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT id, address_type, is_default
                FROM user_addresses
                WHERE id = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$address_id_to_delete, $user_id]);
            $address_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$address_to_delete) {
                throw new RuntimeException('Address not found or already deleted.');
            }

            $pdo->beginTransaction();

            if (!empty($address_to_delete['is_default'])) {
                $replacementStmt = $pdo->prepare("
                    SELECT id
                    FROM user_addresses
                    WHERE user_id = ? AND id != ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT 1
                ");
                $replacementStmt->execute([$user_id, $address_id_to_delete]);
                $replacement_id = (int) ($replacementStmt->fetchColumn() ?: 0);

                if ($replacement_id > 0) {
                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                    $stmt->execute([$user_id]);

                    $stmt = $pdo->prepare("UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?");
                    $stmt->execute([$replacement_id, $user_id]);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM user_addresses WHERE id = ? AND user_id = ?");
            $stmt->execute([$address_id_to_delete, $user_id]);

            $pdo->commit();

            try {
                $address_state = load_profile_address_state($pdo, $user_id, $fallback_location);
                $db_addresses = $address_state['db_addresses'];
                $address_count = $address_state['address_count'];
                $user_addresses = $address_state['user_addresses'];
                $saved_addresses = $address_state['saved_addresses'];
            } catch (PDOException $refreshException) {
                $db_addresses = [];
                $address_count = 0;
                $user_addresses = [];
                $saved_addresses = [];
            }

            $success_message = trim((string) ($address_to_delete['address_type'] ?? 'Address')) . ' address deleted successfully!';
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error_message = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error_message = 'Unable to delete this address right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $active_tab = 'profile-info';
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? ($user['address'] ?? ''));

    if ($name === '') {
        $error_message = 'Name is required';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Valid email is required';
    } elseif ($phone === '' || !preg_match('/^[6-9]\d{9}$/', $phone)) {
        $error_message = 'Valid 10-digit mobile number is required';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);

            if ($stmt->fetch()) {
                $error_message = 'Email already registered by another user';
            } else {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
                $stmt->execute([$phone, $user_id]);

                if ($stmt->fetch()) {
                    $error_message = 'Mobile number already registered by another user';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET name = ?, email = ?, phone = ?, address = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $email, $phone, $address, $user_id]);

                    $_SESSION['user_name'] = $name;
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_phone'] = $phone;

                    $user = fetch_profile_user($pdo, $user_id);
                    $address_state = load_profile_address_state($pdo, $user_id, $fallback_location);
                    $db_addresses = $address_state['db_addresses'];
                    $address_count = $address_state['address_count'];
                    $user_addresses = $address_state['user_addresses'];
                    $saved_addresses = $address_state['saved_addresses'];
                    $address_form = create_profile_address_form($fallback_location);

                    $success_message = 'Profile updated successfully!';
                }
            }
        } catch (PDOException $e) {
            $error_message = 'Error updating profile: ' . $e->getMessage();
        }
    }
}

$saved_primary_address_types = [];
foreach ($saved_addresses as $saved_address) {
    if (!is_array($saved_address) || !isset($saved_address['type'])) {
        continue;
    }

    $saved_primary_address_types[] = (string) $saved_address['type'];
}

$saved_primary_address_types = array_values(array_unique($saved_primary_address_types));
$display_phone = trim((string) ($user['phone'] ?? ''));
if (preg_match('/^\d{10}$/', $display_phone)) {
    $display_phone = '+91 ' . $display_phone;
}

$address_map_initial_lat = null;
$address_map_initial_lng = null;

if (is_numeric($address_form['address_latitude'] ?? null) && is_numeric($address_form['address_longitude'] ?? null)) {
    $address_map_initial_lat = (float) $address_form['address_latitude'];
    $address_map_initial_lng = (float) $address_form['address_longitude'];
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

require_once __DIR__ . '/includes/header.php';
?>
<style>
.profile-page {
    max-width: 1380px;
    margin: -31px auto 56px;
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
    margin-top:35px;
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
    font-size: 20px;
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
.back-btn {
       
        max-width:fit-content; 
        margin-left:15px;
        margin-right:15px;
        margin-top:25px;
    display: inline-block;
    padding: 10px 18px;
    background: #e6d4f4;
    color: #670a6e;
    text-decoration: none;
    font-weight: 600;

    border-radius: 8px;
    border: 1px solid #ddd;
    transition: 0.3s;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
}
@media (min-width: 1180px) and (max-width: 1500px){
    .profile-header-badge {
    flex-shrink: 0;
    padding: 12px 18px;
    border-radius: 999px;
    background: linear-gradient(135deg, #f7fff4, #ebf8f1);
    color: #1f7a43;
    font-size: 13px;
    font-weight: 700;
    border: 1px solid rgba(76, 175, 80, 0.2);
    margin-top:35px;
}

}

@media (min-width: 600px) and (max-width: 1180px) {
    .profile-page {
        padding: 0 12px;
    }

    .profile-shell {
        grid-template-columns: clamp(230px, 28vw, 300px) minmax(0, 1fr);
        gap: 18px;
        align-items: start;
    }

    .profile-header {
        gap: 16px;
    }

    .profile-header h1 {
        font-size: clamp(26px, 2.8vw, 34px);
    }

    .profile-header p {
        font-size: 14px;
    }

    .profile-header-badge {
        padding: 10px 14px;
        font-size: 12px;
        margin-top:34px;
    }

    .profile-sidebar,
    .profile-section,
    .address-panel,
    .profile-form-card,
    .profile-highlight,
    .profile-stats {
        padding: 18px;
    }

    .profile-user-card {
        gap: 12px;
        margin-bottom: 20px;
    }

    .profile-avatar {
        width: 62px;
        height: 62px;
        font-size: 24px;
    }

    .profile-user-card p {
        font-size: 14px;
    }

    .profile-user-support {
        padding: 16px;
        margin-bottom: 20px;
    }

    .profile-user-support h3 {
        font-size: 16px;
    }

    .profile-user-support p {
        font-size: 13px;
        line-height: 1.5;
    }

    .profile-stat-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .profile-user-card h2 {
        font-size: 23px;
    }

    .profile-nav a {
        padding: 14px 15px;
        font-size: 14px;
    }

    .profile-section-header {
        margin-bottom: 18px;
    }

    .profile-section-header h3 {
        font-size: 24px;
    }

    .profile-section-header p,
    .profile-helper,
    .address-panel-header p,
    .address-card small,
    .address-meta-line,
    .address-detail-line {
        font-size: 13px;
    }

    .profile-field input,
    .profile-field textarea,
    .address-search-box input,
    .address-form-group input,
    .address-form-group textarea,
    .address-form-inline input {
        padding: 12px 14px;
        font-size: 14px;
    }

    .profile-address-note {
        padding: 14px 16px;
        font-size: 13px;
    }

    .profile-submit {
        padding: 13px 22px;
        font-size: 14px;
    }

    .profile-highlight,
    .profile-stats {
        padding: 20px;
    }

    .profile-highlight h4,
    .profile-stats h4,
    .address-panel-header h4 {
        font-size: 17px;
    }

    .address-panel-header {
        margin-bottom: 18px;
    }

    .address-card {
        padding: 20px;
    }

    .address-card h5 {
        font-size: 20px;
    }

    .profile-stat-box strong {
        display: block;
        margin-bottom: 6px;
        font-size: 20px;
        color: #111827;
    }
}

@media (min-width: 600px) and (max-width: 899px) {
    .profile-shell {
        grid-template-columns: minmax(220px, 248px) minmax(0, 1fr);
        gap: 14px;
    }

    .profile-sidebar,
    .profile-section,
    .address-panel,
    .profile-form-card,
    .profile-highlight,
    .profile-stats {
        padding: 14px;
        border-radius: 22px;
    }

    .profile-user-card h2 {
        font-size: 20px;
    }

    .profile-user-support {
        border-radius: 18px;
    }

    .profile-user-support a,
    .profile-submit {
        width: 100%;
        justify-content: center;
    }

    .profile-support-grid {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .profile-stat-box {
        padding: 14px 10px;
        border-radius: 16px;
    }

    .profile-stat-box strong {
        font-size: 18px;
    }

    .profile-stat-box span {
        font-size: 12px;
    }

    .address-card {
        padding: 18px;
    }

    .address-card-top {
        gap: 12px;
        margin-bottom: 14px;
    }

    .address-card-actions {
        justify-content: flex-start;
    }
}

@media (min-width: 600px) and (max-width: 699px) {
    .profile-page {
        padding: 0 10px;
    }

    .profile-shell {
        grid-template-columns: minmax(200px, 220px) minmax(0, 1fr);
        gap: 12px;
    }

    .profile-header {
        gap: 12px;
        margin-bottom: 18px;
    }

    .profile-header-badge {
        padding: 9px 12px;
        font-size: 11px;
    }

    .profile-sidebar,
    .profile-section,
    .address-panel,
    .profile-form-card,
    .profile-highlight,
    .profile-stats {
        padding: 12px;
        border-radius: 20px;
    }

    .profile-avatar {
        width: 56px;
        height: 56px;
        font-size: 22px;
    }

    .profile-user-card h2 {
        font-size: 18px;
    }

    .profile-user-card p,
    .profile-user-support p,
    .profile-nav a,
    .profile-section-header p,
    .profile-helper {
        font-size: 12px;
    }

    .profile-nav a {
        padding: 12px 13px;
        gap: 10px;
    }

    .profile-user-support,
    .address-card,
    .profile-highlight,
    .profile-stats {
        padding: 14px;
    }

    .profile-section-header h3 {
        font-size: 22px;
    }

    .profile-field input,
    .profile-field textarea {
        padding: 11px 12px;
        font-size: 13px;
    }

    .profile-address-note {
        gap: 10px;
        padding: 12px 14px;
        font-size: 12px;
    }

    .profile-submit {
        padding: 12px 18px;
        font-size: 13px;
    }

    .profile-stat-grid {
        gap: 6px;
    }

    .profile-stat-box {
        padding: 12px 8px;
    }

    .profile-stat-box strong {
        font-size: 16px;
    }

    .profile-stat-box span {
        font-size: 11px;
    }
}

@media (max-width: 599px) {
    .profile-shell {
        grid-template-columns: 1fr;
    }

    .profile-sidebar {
        padding: 24px;
    }

    .profile-support-grid {
        grid-template-columns: 1fr;
    }
    .profile-header-badge {
    flex-shrink: 0;
    padding: 12px 18px;
    margin-top: -6px;
}
}

@media (max-width: 820px) {
    .profile-page {
        padding: 0 14px;
    }

    .profile-header {
        flex-direction: column;
        align-items: flex-start;
    }
    

    .profile-form,
    .profile-stat-grid,
    .address-card-meta,
    .address-form-inline,
    .address-extra-grid {
        grid-template-columns: 1fr;
    }

    .profile-section,
    .address-panel,
    .profile-form-card,
    .profile-highlight,
    .profile-stats {
        padding: 20px;
    }

    .profile-address-modal {
        padding: 14px;
        align-items: end;
    }

    .profile-address-dialog {
        width: 100%;
        height: min(90vh, 760px);
        max-height: min(90vh, 760px);
        border-radius: 24px 24px 0 0;
    }

    .address-form-actions {
        flex-direction: column;
    }

    .address-form-actions > * {
        width: 100%;
    }

    .confirm-dialog-actions {
        flex-direction: column;
    }
}

@media (max-width: 640px) {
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
}

@media (max-width: 560px) {
    .profile-sidebar {
        border-radius: 22px;
    }

    .profile-user-card {
        align-items: flex-start;
    }

    .profile-nav a {
        font-size: 14px;
        padding: 14px 15px;
    }

    .address-card-top {
        flex-direction: column;
    }

    .address-card-actions {
        width: 100%;
        justify-content: flex-start;
    }

    .address-type-picker {
        flex-wrap: wrap;
    }
    .profile-page {
    max-width: 1380px;
    margin: -24px auto 56px;
    padding: 0 20px;
}
.back-btn{
    margin-left: 5px;
    padding: 10px 10px;
}
}

body,
body input,
body textarea,
body select,
body button {
    font-family: "Times New Roman", Times, serif;
}
</style>
<div
    class="profile-page"
    data-active-tab="<?= htmlspecialchars($active_tab) ?>"
    data-open-address-modal-on-load="<?= $show_address_modal ? 'true' : 'false' ?>"
    data-saved-address-types='<?= htmlspecialchars(json_encode($saved_primary_address_types, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]', ENT_QUOTES) ?>'
>
    <div class="profile-header">
        <div>
            <a href="javascript:history.back()" class="back-btn">
        ← Back
    </a>
            <h1>My Profile</h1>
            <p>Manage your personal details, saved addresses and order-ready account information from one place.</p>
        </div>
        <div class="profile-header-badge">
            <i class="fa-solid fa-shield-halved"></i> Secured with OTP Authentication
        </div>
    </div>

    <?php if ($success_message): ?>
        <div class="profile-alert profile-alert--success">
            <i class="fa-solid fa-circle-check"></i>
            <span><?= htmlspecialchars($success_message) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="profile-alert profile-alert--error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span><?= htmlspecialchars($error_message) ?></span>
        </div>
    <?php endif; ?>

    <div class="profile-shell">
        <aside class="profile-sidebar">
            <div class="profile-user-card">
                <div class="profile-avatar">
                    <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
                </div>
                <div>
                    <h2><?= htmlspecialchars($user['name'] ?? 'User') ?></h2>
                    <p><?= htmlspecialchars($display_phone) ?></p>
                </div>
            </div>

            <div class="profile-user-support">
                <h3>Fast account help</h3>
                <p>Need quick help with deliveries, profile changes or support updates? Reach us directly anytime.</p>
                <a href="#orders" class="profile-tab" data-target="orders">
                    <i class="fa-solid fa-bag-shopping"></i>
                    <span>View Orders</span>
                </a>
            </div>

            <nav class="profile-nav">
                <a href="#profile-info" class="profile-tab" data-target="profile-info">
                    <i class="fa-solid fa-user"></i>
                    <span>Profile</span>
                </a>
                <a href="#orders" class="profile-tab" data-target="orders">
                    <i class="fa-solid fa-box"></i>
                    <span>Orders</span>
                </a>
                <a href="#prebookings" class="profile-tab" data-target="prebookings">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>Pre-Bookings</span>
                </a>
                <a href="#addresses" class="profile-tab" data-target="addresses">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>Addresses</span>
                </a>
                <a href="#wishlist" class="profile-tab" data-target="wishlist">
                    <i class="fa-solid fa-heart"></i>
                    <span>Wishlist</span>
                </a>
                <a href="logout.php" class="profile-link--danger">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <div class="profile-content">
            <section id="profile-info" class="profile-section">
                <div class="profile-section-header">
                    <h3>Profile Information</h3>
                    <p>Update your basic account details here. Delivery address can be managed from the Addresses tab.</p>
                </div>

                <div class="profile-card profile-form-card">
                    <form method="POST" class="profile-form">
                        <input type="hidden" name="address" value="<?= htmlspecialchars($user['address'] ?? '') ?>">

                        <div class="profile-field">
                            <label for="profile-name">Full Name *</label>
                            <input
                                id="profile-name"
                                type="text"
                                name="name"
                                required
                                value="<?= htmlspecialchars($user['name'] ?? '') ?>"
                            >
                        </div>

                        <div class="profile-field">
                            <label for="profile-phone">Mobile Number *</label>
                            <input
                                id="profile-phone"
                                type="tel"
                                name="phone"
                                required
                                value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                                pattern="[6-9][0-9]{9}"
                                maxlength="10"
                            >
                            <span class="profile-helper">Used for OTP login and order communication.</span>
                        </div>

                        <div class="profile-field profile-field--full">
                            <label for="profile-email">Email Address *</label>
                            <input
                                id="profile-email"
                                type="email"
                                name="email"
                                required
                                value="<?= htmlspecialchars($user['email'] ?? '') ?>"
                            >
                            <span class="profile-helper">Your email address must stay unique for this account.</span>
                        </div>

                        <div class="profile-field profile-field--full">
                            <div class="profile-address-note">
                                <i class="fa-solid fa-location-dot"></i>
                                <span>Open the Addresses tab to add or edit delivery address in the new right-side layout.</span>
                            </div>
                        </div>

                        <div class="profile-field profile-field--full">
                            <button type="submit" name="update_profile" class="profile-submit">
                                <i class="fa-solid fa-floppy-disk"></i>
                                <span>Save Changes</span>
                            </button>
                        </div>
                    </form>
                </div>

                <div class="profile-support-grid">
                    <div class="profile-card profile-highlight">
                        <h4><i class="fa-solid fa-shield-halved"></i> Secure OTP Login</h4>
                        <p>
                            Your account uses OTP-based authentication for safe sign-in. We send a secure code to
                            <strong><?= htmlspecialchars($display_phone) ?></strong> whenever you log in.
                        </p>
                    </div>

                    <div class="profile-card profile-stats">
                        <h4>Account Statistics</h4>
                        <div class="profile-stat-grid">
                            <div class="profile-stat-box profile-stat-box--orders">
                                <strong><?= $total_orders ?></strong>
                                <span>Total Orders</span>
                            </div>
                            <div class="profile-stat-box profile-stat-box--wishlist">
                                <strong><?= $wishlist_count ?></strong>
                                <span>Wishlist Items</span>
                            </div>
                            <div class="profile-stat-box profile-stat-box--spent">
                                <strong>&#8377;<?= number_format($total_spent, 2) ?></strong>
                                <span>Total Spent</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <?php 
            // NEW ADDRESS SYSTEM - Uses user_addresses table
            include __DIR__ . '/includes/profile-addresses-section.php'; 
            ?>

            <!-- ORDERS SECTION -->
            <section id="orders" class="profile-section">
                <div class="profile-section-header">
                    <h3><i class="fa-solid fa-box"></i> My Orders</h3>
                    <p>Track and manage all your orders in one place</p>
                </div>
                <div class="profile-card">
                    <iframe src="orders.php?embed=1" style="width: 100%; min-height: 600px; border: none; border-radius: 12px;" id="orders-iframe"></iframe>
                </div>
            </section>

            <section id="prebookings" class="profile-section">
                <div class="profile-section-header">
                    <h3><i class="fa-solid fa-calendar-check"></i> My Pre-Bookings</h3>
                    <p>Track and manage your pre-booking requests separately from normal orders</p>
                </div>
                <div class="profile-card">
                    <iframe src="prebooking.php?embed=1" style="width: 100%; min-height: 600px; border: none; border-radius: 12px;" id="prebooking-iframe"></iframe>
                </div>
            </section>

            <!-- WISHLIST SECTION -->
            <section id="wishlist" class="profile-section">
                <div class="profile-section-header">
                    <h3><i class="fa-solid fa-heart"></i> My Wishlist</h3>
                    <p>Your saved favorite products</p>
                </div>
                <div class="profile-card">
                    <iframe src="wishlist.php?embed=1" style="width: 100%; min-height: 600px; border: none; border-radius: 12px;" id="wishlist-iframe"></iframe>
                </div>
            </section>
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
                <input type="hidden" name="address_latitude" id="addressLatitudeInput" value="<?= htmlspecialchars($address_form['address_latitude']) ?>">
                <input type="hidden" name="address_longitude" id="addressLongitudeInput" value="<?= htmlspecialchars($address_form['address_longitude']) ?>">
                <input type="hidden" name="editing_address_id" id="editingAddressIdInput" value="<?= htmlspecialchars($address_form['editing_address_id']) ?>">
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

<div class="profile-address-modal" id="deleteAddressModal" aria-hidden="true">
    <div class="profile-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="deleteAddressModalTitle">
        <div class="address-dialog-header">
            <div>
                <h3 id="deleteAddressModalTitle">Delete Address</h3>
                <p id="deleteAddressModalText">This address will be removed from your saved address list.</p>
            </div>
            <button type="button" class="address-dialog-close" data-close-delete-modal aria-label="Close delete modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="confirm-dialog-body">
            <p id="deleteAddressDescription">Are you sure you want to delete this saved address?</p>

            <form method="POST" class="confirm-dialog-actions">
                <input type="hidden" name="delete_address_id" id="deleteAddressIdInput" value="">
                <button type="button" class="confirm-cancel-button" data-close-delete-modal>Cancel</button>
                <button type="submit" name="delete_address" class="confirm-delete-submit">
                    <i class="fa-solid fa-trash"></i>
                    <span>Delete Address</span>
                </button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const profilePage = document.querySelector('.profile-page');

    if (!profilePage) {
        return;
    }

    const tabs = Array.from(document.querySelectorAll('.profile-tab'));
    const sections = Array.from(document.querySelectorAll('.profile-section'));
    const addressesIframe = document.getElementById('addresses-iframe');
    const modal = document.getElementById('addressModal');
    const deleteModal = document.getElementById('deleteAddressModal');
    const openModalButtons = Array.from(document.querySelectorAll('[data-open-address-modal-trigger]'));
    const closeModalButtons = Array.from(document.querySelectorAll('[data-close-address-modal]'));
    const openDeleteModalButtons = Array.from(document.querySelectorAll('[data-open-delete-modal]'));
    const closeDeleteModalButtons = Array.from(document.querySelectorAll('[data-close-delete-modal]'));
    const addAddressForm = modal ? modal.querySelector('form') : null;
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
    const editingAddressIdInput = document.getElementById('editingAddressIdInput');
    const addressPincodeInput = document.getElementById('addressPincodeInput');
    const addressLatitudeInput = document.getElementById('addressLatitudeInput');
    const addressLongitudeInput = document.getElementById('addressLongitudeInput');
    const placeNameInput = document.getElementById('placeNameInput');
    const areaInput = document.getElementById('areaInput');
    const cityInput = document.getElementById('cityInput');
    const stateInput = document.getElementById('stateInput');
    const isDefaultAddressInput = document.getElementById('isDefaultAddress');
    const addressSubmitButton = modal ? modal.querySelector('.address-submit') : null;
    const typeButtons = Array.from(document.querySelectorAll('.address-type-button'));
    const addressModalTitle = document.getElementById('addressModalTitle');
    const addressModalText = document.getElementById('addressModalText');
    const deleteAddressModalTitle = document.getElementById('deleteAddressModalTitle');
    const deleteAddressModalText = document.getElementById('deleteAddressModalText');
    const deleteAddressDescription = document.getElementById('deleteAddressDescription');
    const deleteAddressIdInput = document.getElementById('deleteAddressIdInput');
    const defaultTab = profilePage.dataset.activeTab || 'profile-info';
    const savedAddressTypes = (() => {
        try {
            return JSON.parse((modal && modal.dataset.savedAddressTypes) || profilePage.dataset.savedAddressTypes || '[]');
        } catch (error) {
            return [];
        }
    })();
    let addressBoundaryManager = null;
    let addressPinMap = null;
    let suppressNextAddressPinMapLookup = false;
    let lastVerifiedAddressSource = '';
    let pageScrollY = 0;
    let pageScrollLocked = false;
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
        isDefault: isDefaultAddressInput && isDefaultAddressInput.checked ? '1' : '0',
        editingAddressId: ''
    };

    [modal, deleteModal].forEach((dialog) => {
        if (dialog && dialog.parentNode !== document.body) {
            document.body.appendChild(dialog);
        }
    });

    const setActiveTab = (targetId, pushHash = true) => {
        tabs.forEach((tab) => {
            tab.classList.toggle('is-active', tab.dataset.target === targetId);
        });

        sections.forEach((section) => {
            section.classList.toggle('is-visible', section.id === targetId);
        });

        if (pushHash) {
            history.replaceState(null, '', `#${targetId}`);
        }
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            setActiveTab(tab.dataset.target || defaultTab);
        });
    });

    const initialHash = window.location.hash.replace('#', '');
    const hasInitialSection = sections.some((section) => section.id === initialHash);
    setActiveTab(hasInitialSection ? initialHash : defaultTab, false);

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
        const hasVisibleModal = Boolean(
            (modal && modal.classList.contains('is-visible'))
            || (deleteModal && deleteModal.classList.contains('is-visible'))
        );

        if (hasVisibleModal) {
            lockPageScroll();
            return;
        }

        unlockPageScroll();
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

    const openAddressModal = () => {
        if (!modal) {
            return;
        }

        modal.classList.add('is-visible');
        modal.setAttribute('aria-hidden', 'false');
        syncPageScrollLock();
        initializeAddressBoundaryManager();
        initializeAddressPinMap();

        window.setTimeout(() => {
            if (!addressPinMap) {
                return;
            }

            addressPinMap.invalidateSize();
            syncAddressPinMapToFormCoordinates();
        }, 120);
    };

    const closeAddressModal = () => {
        if (!modal) {
            return;
        }

        modal.classList.remove('is-visible');
        modal.setAttribute('aria-hidden', 'true');
        syncPageScrollLock();
    };

    const openDeleteModal = () => {
        if (!deleteModal) {
            return;
        }

        deleteModal.classList.add('is-visible');
        deleteModal.setAttribute('aria-hidden', 'false');
        syncPageScrollLock();
    };

    const closeDeleteModal = () => {
        if (!deleteModal) {
            return;
        }

        deleteModal.classList.remove('is-visible');
        deleteModal.setAttribute('aria-hidden', 'true');
        syncPageScrollLock();
    };

    const populateDeleteModal = ({
        addressId = 0,
        addressLabel = 'Address',
        isDefault = false,
        hasAlternativeAddress = false
    } = {}) => {
        const normalizedLabel = String(addressLabel || 'Address').trim();

        if (deleteAddressModalTitle) {
            deleteAddressModalTitle.textContent = `Delete ${normalizedLabel}`;
        }

        if (deleteAddressModalText) {
            deleteAddressModalText.textContent = isDefault && hasAlternativeAddress
                ? 'This address will be removed and another saved address will become default automatically.'
                : 'This address will be removed from your saved address list.';
        }

        if (deleteAddressDescription) {
            if (isDefault && hasAlternativeAddress) {
                deleteAddressDescription.textContent = 'This is your default address. If you continue, another saved address will be set as default automatically.';
            } else if (isDefault) {
                deleteAddressDescription.textContent = 'This is your only saved default address. Delete it if you no longer need any saved address.';
            } else {
                deleteAddressDescription.textContent = `Are you sure you want to delete your ${normalizedLabel.toLowerCase()} address?`;
            }
        }

        if (deleteAddressIdInput) {
            deleteAddressIdInput.value = addressId > 0 ? String(addressId) : '';
        }
    };

    const extractAddressLabelFromCard = (card) => {
        if (!card) {
            return 'Address';
        }

        const typeElement = card.querySelector('.address-type');
        const typeText = typeElement ? String(typeElement.textContent || '').replace(/\s+/g, ' ').trim() : '';

        return typeText !== '' ? `${typeText} Address` : 'Address';
    };

    const openDeleteModalForAddress = ({ addressId = 0, addressLabel = 'Address', isDefault = false, hasAlternativeAddress = false } = {}) => {
        populateDeleteModal({
            addressId,
            addressLabel,
            isDefault,
            hasAlternativeAddress
        });
        openDeleteModal();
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

        const initialLatitude = parseCoordinateValue((modal && modal.dataset.initialLat) || '');
        const initialLongitude = parseCoordinateValue((modal && modal.dataset.initialLng) || '');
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
        const editingAddressId = formState.editingAddressId || '';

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

        if (editingAddressIdInput) {
            editingAddressIdInput.value = editingAddressId;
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
            form: addAddressForm,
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

    const readAddressFormState = (source) => {
        let payload = {};

        if (source && source.dataset && source.dataset.addressPayload) {
            try {
                payload = JSON.parse(source.dataset.addressPayload);
            } catch (error) {
                payload = {};
            }
        }

        const addressType = normalizeAddressType(payload.addressType || source.dataset.addressType || 'Home');

        return {
            type: addressType,
            location: payload.locationName || source.dataset.addressLocation || '',
            currentLocationUsed: payload.currentLocationUsed || source.dataset.addressCurrentLocationUsed || '0',
            flatFloor: payload.flatFloor || source.dataset.addressFlatFloor || '',
            buildingName: payload.buildingName || source.dataset.addressBuildingName || '',
            street: payload.streetAddress || source.dataset.addressStreet || '',
            landmark: payload.landmark || source.dataset.addressLandmark || '',
            pincode: payload.pincode || source.dataset.addressPincode || '',
            latitude: payload.latitude !== undefined ? String(payload.latitude) : (source.dataset.addressLatitude || ''),
            longitude: payload.longitude !== undefined ? String(payload.longitude) : (source.dataset.addressLongitude || ''),
            placeName: payload.placeName || source.dataset.addressPlaceName || '',
            area: payload.area || source.dataset.addressArea || '',
            city: payload.city || source.dataset.addressCity || '',
            state: payload.state || source.dataset.addressState || 'Tamil Nadu',
            isDefault: payload.isDefault || source.dataset.addressIsDefault || '0',
            editingAddressId: payload.addressId !== undefined ? String(payload.addressId) : (source.dataset.addressId || '')
        };
    };

    const openAddressModalForTrigger = (button) => {
        setActiveTab('addresses');
        const mode = button.dataset.addressMode === 'edit' ? 'edit' : 'new';

        if (mode === 'edit') {
            const formState = readAddressFormState(button);
            const modalType = formState.type || button.dataset.addressType || 'Home';
            setAddressModalMode('edit', modalType);
            fillAddressForm(formState);
        } else {
            setAddressModalMode('new');
            fillAddressForm(defaultAddressFormState);
        }

        openAddressModal();
    };

    openModalButtons.forEach((button) => {
        button.addEventListener('click', () => {
            openAddressModalForTrigger(button);
        });
    });

    openDeleteModalButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const addressType = button.dataset.addressType || 'Address';
            const addressId = Number(button.dataset.addressId || 0);
            const isDefault = button.dataset.addressIsDefault === '1';

            openDeleteModalForAddress({
                addressId,
                addressLabel: `${addressType} Address`,
                isDefault,
                hasAlternativeAddress: true
            });
        });
    });

    closeModalButtons.forEach((button) => {
        button.addEventListener('click', closeAddressModal);
    });

    closeDeleteModalButtons.forEach((button) => {
        button.addEventListener('click', closeDeleteModal);
    });

    if (modal) {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeAddressModal();
            }
        });
    }

    if (deleteModal) {
        deleteModal.addEventListener('click', (event) => {
            if (event.target === deleteModal) {
                closeDeleteModal();
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        if (deleteModal && deleteModal.classList.contains('is-visible')) {
            closeDeleteModal();
            return;
        }

        if (modal && modal.classList.contains('is-visible')) {
            closeAddressModal();
        }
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
                if (locationStatus) {
                    locationStatus.textContent = 'Address verification ready illa. Konjam time kazhichu try pannunga.';
                }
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
                    multipleMessage: 'Typed address-ku multiple verified matches kidaichirukku. Keela correct result select pannunga.'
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

    [flatFloorInput, buildingNameInput, streetAddressInput, landmarkInput, placeNameInput, areaInput, cityInput, stateInput, addressPincodeInput].forEach((field) => {
        if (!field) {
            return;
        }

        field.addEventListener('input', updateConfirmButtonState);
    });

    if (addAddressForm) {
        addAddressForm.addEventListener('submit', (event) => {
            initializeAddressBoundaryManager();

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

    const wireAddressesIframeDeleteFlow = () => {
        if (!addressesIframe || !addressesIframe.contentWindow || !addressesIframe.contentDocument) {
            return;
        }

        const frameWindow = addressesIframe.contentWindow;
        const frameDocument = addressesIframe.contentDocument;
        const deleteButtons = Array.from(frameDocument.querySelectorAll('.delete-btn'));

        if (typeof frameWindow.deleteAddress === 'function') {
            frameWindow.deleteAddress = (addressId) => {
                const nextAddressId = Number(addressId || 0);
                const button = deleteButtons.find((item) => {
                    return String(item.dataset.addressId || '') === String(nextAddressId);
                });
                const card = button ? button.closest('.address-card') : null;
                const isDefault = Boolean(card && card.classList.contains('default'));
                const addressCount = frameDocument.querySelectorAll('.address-card').length;

                openDeleteModalForAddress({
                    addressId: nextAddressId,
                    addressLabel: extractAddressLabelFromCard(card),
                    isDefault,
                    hasAlternativeAddress: addressCount > 1
                });
            };
        }

        deleteButtons.forEach((button) => {
            if (button.dataset.profileBoundDelete === '1') {
                return;
            }

            const onclickValue = button.getAttribute('onclick') || '';
            const match = onclickValue.match(/deleteAddress\((\d+)\)/);
            const addressId = Number(button.dataset.addressId || (match ? match[1] : 0));

            button.dataset.profileBoundDelete = '1';
            button.dataset.addressId = addressId > 0 ? String(addressId) : '';
            button.setAttribute('type', 'button');
            button.removeAttribute('onclick');
            button.addEventListener('click', (event) => {
                event.preventDefault();

                const card = button.closest('.address-card');
                const addressCount = frameDocument.querySelectorAll('.address-card').length;

                openDeleteModalForAddress({
                    addressId,
                    addressLabel: extractAddressLabelFromCard(card),
                    isDefault: Boolean(card && card.classList.contains('default')),
                    hasAlternativeAddress: addressCount > 1
                });
            });
        });
    };

    const wireAddressesIframeAddressModalFlow = () => {
        if (!addressesIframe || !addressesIframe.contentDocument) {
            return;
        }

        const frameDocument = addressesIframe.contentDocument;
        const addButton = frameDocument.querySelector('.add-address-btn[data-profile-address-action="new"]');
        const editButtons = Array.from(frameDocument.querySelectorAll('[data-profile-address-action="edit"]'));

        if (addButton && addButton.dataset.profileBoundOpen !== '1') {
            addButton.dataset.profileBoundOpen = '1';
            addButton.addEventListener('click', (event) => {
                event.preventDefault();
                setActiveTab('addresses');
                setAddressModalMode('new');
                fillAddressForm(defaultAddressFormState);
                openAddressModal();
            });
        }

        editButtons.forEach((button) => {
            if (button.dataset.profileBoundOpen === '1') {
                return;
            }

            button.dataset.profileBoundOpen = '1';
            button.addEventListener('click', (event) => {
                event.preventDefault();
                setActiveTab('addresses');
                const formState = readAddressFormState(button);
                setAddressModalMode('edit', formState.type || 'Home');
                fillAddressForm(formState);
                openAddressModal();
            });
        });
    };

    if (addressesIframe) {
        addressesIframe.addEventListener('load', () => {
            wireAddressesIframeDeleteFlow();
            wireAddressesIframeAddressModalFlow();
        });

        if (addressesIframe.contentDocument && addressesIframe.contentDocument.readyState === 'complete') {
            wireAddressesIframeDeleteFlow();
            wireAddressesIframeAddressModalFlow();
        }
    }

    initializeAddressBoundaryManager();
    syncAddressTypeButtons(addressTypeInput ? addressTypeInput.value : 'Home');
    toggleCurrentLocationExtraFields(
        (currentLocationUsedInput && currentLocationUsedInput.value === '1') || hasAddressExtraValues()
    );
    if (locationStatus && currentLocationUsedInput && currentLocationUsedInput.value === '1') {
        locationStatus.textContent = 'Current location detected. Fill flat / floor or building name, then save the address.';
    }

    if (modal && modal.dataset.openOnLoad === 'true') {
        setActiveTab('addresses', false);
        const modalMode = addressFormModeInput ? addressFormModeInput.value : 'new';
        const originalType = originalAddressTypeInput ? originalAddressTypeInput.value : (addressTypeInput ? addressTypeInput.value : 'Home');
        setAddressModalMode(modalMode, originalType);
        syncAddressTypeButtons(addressTypeInput ? addressTypeInput.value : originalType);
        openAddressModal();
    }
    // ✅ LAST → success alert fade
    const successAlert = document.querySelector('.profile-alert--success');

    if (successAlert) {
        setTimeout(() => {
            successAlert.style.transition = 'opacity 0.5s ease';
            successAlert.style.opacity = '0';

            setTimeout(() => {
                successAlert.remove();
            }, 500);
        }, 2500);
    }
});

</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
    @media (min-width: 300px)and (max-width: 400px){
    .profile-page {
        padding: 0px 0px;
    }
    .profile-section{
        padding:10px;
    }
    .profile-section-header h3 {
    margin: 0 0 8px;
    font-size: 21px;
    color: #111827;
}
.page-content {
    flex: 1;
    padding: 10px;
}
.addresses-container {
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 0px;
}
}
</style>
