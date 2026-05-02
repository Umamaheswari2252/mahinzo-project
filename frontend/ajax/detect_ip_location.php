<?php
/**
 * =====================================================
 * IP-BASED LOCATION DETECTION (FALLBACK)
 * When GPS permission is denied
 * =====================================================
 * 
 * Uses free IP geolocation service to detect city/country
 * 
 * Response:
 * {
 *   "success": true,
 *   "city": "Madurai",
 *   "region": "Tamil Nadu",
 *   "country": "India",
 *   "lat": 9.9252,
 *   "lng": 78.1198
 * }
 */

require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    
    // Get user's IP address
    $userIP = $_SERVER['REMOTE_ADDR'] ?? null;
    
    // For local development, use a public IP for testing
    if ($userIP === '127.0.0.1' || $userIP === '::1' || strpos($userIP, '192.168.') === 0) {
        // Use cloudflare DNS IP for testing (will return approximate location)
        $userIP = '1.1.1.1';
        $isLocalTest = true;
    } else {
        $isLocalTest = false;
    }
    
    if (!$userIP) {
        echo json_encode([
            'success' => false,
            'message' => 'Could not detect IP address'
        ]);
        exit;
    }
    
    
    /* ========================================
       METHOD 1: IP-API.com (Free, No key needed)
       Limit: 45 requests/minute
    ======================================== */
    $apiUrl = "http://ip-api.com/json/{$userIP}?fields=status,message,country,regionName,city,lat,lon,timezone";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_USERAGENT, 'MahinzoApp/1.0');
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode !== 200 || !$response) {
        throw new Exception('IP geolocation service unavailable');
    }
    
    $data = json_decode($response, true);
    
    if (!$data || $data['status'] !== 'success') {
        throw new Exception($data['message'] ?? 'Failed to get location from IP');
    }
    
    
    /* ========================================
       BUILD RESPONSE
    ======================================== */
    $result = [
        'success' => true,
        'city' => $data['city'] ?? 'Unknown',
        'region' => $data['regionName'] ?? '',
        'country' => $data['country'] ?? '',
        'lat' => floatval($data['lat'] ?? 0),
        'lng' => floatval($data['lon'] ?? 0),
        'timezone' => $data['timezone'] ?? '',
        'method' => 'ip',
        'is_local_test' => $isLocalTest ?? false
    ];
    
    
    /* ========================================
       CHECK IF THIS LOCATION IS SERVICEABLE
    ======================================== */
    if ($result['lat'] && $result['lng']) {
        
        // Call service area check
        $baseUrl = (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false) 
            ? '/mahinzo/frontend' 
            : '';
        $checkUrl = 'http://' . $_SERVER['HTTP_HOST'] . $baseUrl . '/ajax/check_service_area.php';
        
        $checkData = [
            'lat' => $result['lat'],
            'lng' => $result['lng']
        ];
        
        $ch = curl_init($checkUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($checkData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $checkResponse = curl_exec($ch);
        $serviceData = json_decode($checkResponse, true);
        curl_close($ch);
        
        if ($serviceData) {
            $result['serviceable'] = $serviceData['available'] ?? false;
            $result['matched_location'] = $serviceData['location'] ?? null;
            $result['distance_km'] = $serviceData['distance_km'] ?? null;
        }
    }
    
    echo json_encode($result);
    
} catch (Exception $e) {
    
    /* ========================================
       FALLBACK: Return error with manual selection prompt
    ======================================== */
    echo json_encode([
        'success' => false,
        'message' => 'Could not detect location automatically',
        'error' => $e->getMessage(),
        'fallback' => 'manual_selection'
    ]);
}
