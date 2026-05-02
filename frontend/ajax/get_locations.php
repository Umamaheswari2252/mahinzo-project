<?php
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');

try {
    // Fetch available locations (excluding 'Mahinzo' which is the parent location)
	    $stmt = $pdo->prepare("
	        SELECT location_id, location_name 
	        FROM locations 
	        WHERE location_name != ? AND location_name != ''
              AND status = 1
	        ORDER BY location_name ASC
	    ");
    $stmt->execute(['Mahinzo']);
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'locations' => $locations
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Failed to fetch locations'
    ]);
}
