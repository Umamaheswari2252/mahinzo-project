<?php

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/shop_delivery_validation.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid request method',
    ]);
    exit;
}

try {
    $cart = $_SESSION['cart'] ?? [];
    if ($cart === []) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Your cart is empty',
        ]);
        exit;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $selectedAddressId = (int) ($_POST['selected_address_id'] ?? 0);
    $rawAddress = trim((string) ($_POST['address'] ?? ''));

    $addressContext = mhnz_load_checkout_address_context($pdo, $userId, $selectedAddressId, $rawAddress);
    $orderItemsPayload = mhnz_build_order_items_payload_from_cart($pdo, $cart);
    $validation = mhnz_validate_order_items_delivery_for_address($pdo, $orderItemsPayload, $addressContext);

    if (!$validation['ok']) {
        http_response_code(422);
        echo json_encode([
            'status' => 'error',
            'message' => 'No delivery available for this location',
        ]);
        exit;
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Delivery available',
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'No delivery available for this location',
    ]);
}
