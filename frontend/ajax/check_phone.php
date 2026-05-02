<?php
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');

$phone = trim($_GET['phone'] ?? '');

if (empty($phone)) {
    echo json_encode(['exists' => false]);
    exit;
}

// Check if phone exists in database
$stmt = $pdo->prepare("SELECT id FROM users WHERE phone = ? LIMIT 1");
$stmt->execute([$phone]);
$exists = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode(['exists' => (bool)$exists]);
