<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/search_helpers.php';

header('Content-Type: application/json; charset=UTF-8');

$query = trim($_GET['q'] ?? '');

if ($query === '') {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $suggestions = search_find_products($pdo, $query, [
        'active_only' => true,
        'limit' => 10,
        'threshold' => mb_strlen(search_normalize_text($query), 'UTF-8') <= 2 ? 135.0 : 80.0,
    ]);

    $output = array_map(static function (array $row): array {
        return [
            'id' => $row['id'],
            'name' => $row['display_name'],
            'tamil' => $row['tamil_name'] ?? '',
            'url' => 'product_shops.php?pmid=' . $row['id'],
        ];
    }, $suggestions);

    echo json_encode($output, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
}