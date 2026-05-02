<?php

require_once dirname(__DIR__, 1) . '/db.php';
require_once __DIR__ . '/location_create.php'; // loads functions

$name = $_GET['name'] ?? '';

$short = generateShortCode($name);
$code  = generateLocationCode($pdo, $short);

echo json_encode([
    "short_code" => $short,
    "location_code" => $code
]);
