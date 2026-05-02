<?php
// Simple server-side proxy to Nominatim to avoid browser CORS and allow setting User-Agent.
// Usage: ajax_geocode.php?q=600001%20India

header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if ($q === '') {
    http_response_code(400);
    echo json_encode([]);
    exit;
}

$endpoint = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . urlencode($q);

$ch = curl_init($endpoint);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
// Identify your application per Nominatim usage policy
curl_setopt($ch, CURLOPT_USERAGENT, 'MahinzoInventory/1.0 (contact: admin@mahinzo.example)');

$res = curl_exec($ch);
$err = curl_error($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false) {
    http_response_code(502);
    echo json_encode(['error' => 'upstream error', 'details' => $err]);
    exit;
}

http_response_code($code ?: 200);
echo $res;
