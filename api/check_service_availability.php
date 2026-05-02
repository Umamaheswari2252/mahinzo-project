<?php
/**
 * =====================================================
 * MAHINZO SERVICE AVAILABILITY CHECK API
 * Real E-commerce Level Delivery Availability Checker
 * =====================================================
 * 
 * Usage Examples:
 * 
 * 1. Check by Pincode:
 *    /api/check_service_availability.php?pincode=625001
 * 
 * 2. Check by Coordinates:
 *    /api/check_service_availability.php?lat=9.9252&lng=78.1198
 * 
 * 3. Check with Order Amount (for free delivery):
 *    /api/check_service_availability.php?lat=9.9252&lng=78.1198&order_amount=1000
 * 
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');

require_once __DIR__ . '/../db.php';


/* ========================================
   HELPER: Calculate Distance (Haversine)
======================================== */
function calculateDistance($lat1, $lng1, $lat2, $lng2) {
    $earthRadius = 6371; // km
    
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    
    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLng/2) * sin($dLng/2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    
    return $earthRadius * $c;
}


/* ========================================
   HELPER: Check Point in Polygon
======================================== */
function isPointInPolygon($lat, $lng, $polygon) {
    $vertices = count($polygon);
    $inside = false;
    
    for ($i = 0, $j = $vertices - 1; $i < $vertices; $j = $i++) {
        $xi = $polygon[$i]['lat'];
        $yi = $polygon[$i]['lng'];
        $xj = $polygon[$j]['lat'];
        $yj = $polygon[$j]['lng'];
        
        $intersect = (($yi > $lng) != ($yj > $lng))
            && ($lat < ($xj - $xi) * ($lng - $yi) / ($yj - $yi) + $xi);
        
        if ($intersect) $inside = !$inside;
    }
    
    return $inside;
}


/* ========================================
   MAIN LOGIC
======================================== */

try {
    
    $pincode = $_GET['pincode'] ?? $_POST['pincode'] ?? null;
    $lat = floatval($_GET['lat'] ?? $_POST['lat'] ?? 0);
    $lng = floatval($_GET['lng'] ?? $_POST['lng'] ?? 0);
    $orderAmount = floatval($_GET['order_amount'] ?? $_POST['order_amount'] ?? 0);
    
    $response = [
        'success' => false,
        'service_available' => false,
        'location' => null,
        'delivery_fee' => 0,
        'free_delivery' => false,
        'distance_km' => null,
        'check_type' => null,
        'message' => ''
    ];
    
    
    /* ========================================
       METHOD 1: Check by Pincode
    ======================================== */
    if ($pincode) {
        
        $stmt = $pdo->prepare("
            SELECT 
                lp.*,
                l.location_id,
                l.location_name,
                l.location_type,
                l.geo_lat,
                l.geo_lng,
                l.delivery_radius_km
            FROM location_pincodes lp
            JOIN locations l ON lp.location_id = l.location_id
            WHERE lp.pincode = ? 
              AND lp.delivery_available = 1
              AND l.status = 1
            LIMIT 1
        ");
        
        $stmt->execute([$pincode]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            
            $response['success'] = true;
            $response['service_available'] = true;
            $response['check_type'] = 'pincode';
            $response['location'] = [
                'id' => $result['location_id'],
                'name' => $result['location_name'],
                'type' => $result['location_type'],
                'area' => $result['area_name']
            ];
            
            // Get delivery fee (use smallest distance rule as default)
            $feeStmt = $pdo->prepare("
                SELECT delivery_fee, free_delivery_above
                FROM delivery_fee_rules
                WHERE location_id = ?
                  AND status = 1
                ORDER BY min_distance_km ASC
                LIMIT 1
            ");
            $feeStmt->execute([$result['location_id']]);
            $feeRule = $feeStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($feeRule) {
                $response['delivery_fee'] = floatval($feeRule['delivery_fee']);
                
                if ($orderAmount > 0 && $feeRule['free_delivery_above'] 
                    && $orderAmount >= $feeRule['free_delivery_above']) {
                    $response['free_delivery'] = true;
                    $response['delivery_fee'] = 0;
                }
            }
            
            $response['message'] = 'Delivery available in your area!';
            
        } else {
            $response['message'] = 'Delivery not available for pincode ' . $pincode;
        }
        
        // Log the check
        logServiceCheck($pdo, 0, 0, $pincode, $result['location_id'] ?? null, 
                       $response['service_available'], null, 
                       $response['delivery_fee'], 'pincode');
        
        echo json_encode($response);
        exit;
    }
    
    
    /* ========================================
       METHOD 2: Check by Coordinates
    ======================================== */
    if ($lat && $lng) {
        
        // Get all active locations with boundaries
        $stmt = $pdo->query("
            SELECT 
                l.location_id,
                l.location_name,
                l.location_type,
                l.geo_lat,
                l.geo_lng,
                l.delivery_radius_km,
                l.polygon_center_lat,
                l.polygon_center_lng,
                lb.polygon_json
            FROM locations l
            LEFT JOIN locations_boundaries lb ON l.location_id = lb.location_id
            WHERE l.status = 1
            ORDER BY l.location_id
        ");
        
        $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $bestMatch = null;
        $bestDistance = PHP_FLOAT_MAX;
        
        foreach ($locations as $loc) {
            
            // Priority 1: Check if inside polygon boundary
            if ($loc['polygon_json']) {
                $polygon = json_decode($loc['polygon_json'], true);
                
                if (is_array($polygon) && isPointInPolygon($lat, $lng, $polygon)) {
                    
                    // Calculate distance from polygon center (or geo_lat/lng)
                    $centerLat = $loc['polygon_center_lat'] ?: $loc['geo_lat'];
                    $centerLng = $loc['polygon_center_lng'] ?: $loc['geo_lng'];
                    
                    $distance = calculateDistance($lat, $lng, $centerLat, $centerLng);
                    
                    if ($distance < $bestDistance) {
                        $bestMatch = $loc;
                        $bestDistance = $distance;
                        $response['check_type'] = 'polygon';
                    }
                }
            }
            
            // Priority 2: Check if within radius
            if (!$bestMatch && $loc['geo_lat'] && $loc['geo_lng'] && $loc['delivery_radius_km']) {
                
                $distance = calculateDistance($lat, $lng, $loc['geo_lat'], $loc['geo_lng']);
                
                if ($distance <= $loc['delivery_radius_km'] && $distance < $bestDistance) {
                    $bestMatch = $loc;
                    $bestDistance = $distance;
                    $response['check_type'] = 'radius';
                }
            }
        }
        
        
        if ($bestMatch) {
            
            $response['success'] = true;
            $response['service_available'] = true;
            $response['distance_km'] = round($bestDistance, 2);
            $response['location'] = [
                'id' => $bestMatch['location_id'],
                'name' => $bestMatch['location_name'],
                'type' => $bestMatch['location_type']
            ];
            
            // Get delivery fee based on distance
            $feeStmt = $pdo->prepare("
                SELECT delivery_fee, free_delivery_above
                FROM delivery_fee_rules
                WHERE location_id = ?
                  AND min_distance_km <= ?
                  AND max_distance_km >= ?
                  AND status = 1
                ORDER BY min_distance_km ASC
                LIMIT 1
            ");
            $feeStmt->execute([$bestMatch['location_id'], $bestDistance, $bestDistance]);
            $feeRule = $feeStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($feeRule) {
                $response['delivery_fee'] = floatval($feeRule['delivery_fee']);
                
                if ($orderAmount > 0 && $feeRule['free_delivery_above'] 
                    && $orderAmount >= $feeRule['free_delivery_above']) {
                    $response['free_delivery'] = true;
                    $response['delivery_fee'] = 0;
                    $response['message'] = 'Free delivery available! 🎉';
                } else {
                    $response['message'] = 'Delivery available - ₹' . $response['delivery_fee'];
                }
            } else {
                $response['message'] = 'Delivery available in your area!';
            }
            
        } else {
            $response['message'] = 'Sorry, delivery not available at this location yet.';
        }
        
        // Log the check
        logServiceCheck($pdo, $lat, $lng, null, $bestMatch['location_id'] ?? null,
                       $response['service_available'], $response['distance_km'],
                       $response['delivery_fee'], $response['check_type']);
        
        echo json_encode($response);
        exit;
    }
    
    
    // Invalid request
    $response['message'] = 'Please provide either pincode or coordinates (lat, lng)';
    echo json_encode($response);
    
    
} catch (Exception $e) {
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}


/* ========================================
   LOG SERVICE CHECK
======================================== */
function logServiceCheck($pdo, $lat, $lng, $pincode, $locationId, $serviceable, $distance, $fee, $type) {
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO service_check_logs 
            (customer_lat, customer_lng, pincode, location_id, is_serviceable, 
             distance_km, delivery_fee, check_type, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $lat ?: 0,
            $lng ?: 0,
            $pincode,
            $locationId,
            $serviceable ? 1 : 0,
            $distance,
            $fee,
            $type,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
        
    } catch (Exception $e) {
        // Silent fail - logging should not break the API
        error_log('Service check logging failed: ' . $e->getMessage());
    }
}
