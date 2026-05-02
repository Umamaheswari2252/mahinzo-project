<?php
/**
 * SMS Configuration Test
 * Visit: http://localhost/mahinzo/frontend/test_sms.php to test SMS
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/sms_config.php';

echo "<h1>SMS Configuration Test</h1>";
echo "<hr>";

// Check if SMS provider is configured
echo "<h3>1. SMS Provider Configuration</h3>";
echo "<p><strong>SMS Provider:</strong> " . SMS_PROVIDER . "</p>";
echo "<p><strong>MSG91 Auth Key:</strong> " . (defined('MSG91_AUTH_KEY') ? substr(MSG91_AUTH_KEY, 0, 10) . '***' : 'NOT SET') . "</p>";
echo "<p><strong>MSG91 Sender ID:</strong> " . MSG91_SENDER_ID . "</p>";
echo "<p><strong>Template ID (Order Confirmation):</strong> " . MSG91_TEMPLATE_ORDER_CONFIRMATION . "</p>";

echo "<hr>";

// Test sending SMS
echo "<h3>2. Send Test SMS</h3>";
echo "<form method='POST'>";
echo "<label>Customer Phone (10 digits): <input type='text' name='phone' placeholder='9876543210' required></label><br><br>";
echo "<label>Customer Name: <input type='text' name='name' placeholder='John' required></label><br><br>";
echo "<label>Order ID: <input type='number' name='order_id' placeholder='123' value='999' required></label><br><br>";
echo "<label>Total Amount: <input type='text' name='total_amount' placeholder='980' value='980' required></label><br><br>";
echo "<button type='submit' name='test_sms'>Send Test SMS</button>";
echo "</form>";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['test_sms'])) {
    $phone = preg_replace('/[^0-9]/', '', $_POST['phone'] ?? '');
    $name = $_POST['name'] ?? '';
    $order_id = $_POST['order_id'] ?? '';
    $total_amount = trim((string) ($_POST['total_amount'] ?? '0'));
    
    if (strlen($phone) < 10) {
        echo "<p style='color: red;'><strong>Error:</strong> Phone must be at least 10 digits</p>";
    } elseif (empty($name)) {
        echo "<p style='color: red;'><strong>Error:</strong> Name is required</p>";
    } else {
        echo "<p style='color: blue;'><strong>Testing SMS...</strong></p>";
        echo "<pre>";
        echo "Phone: 91$phone\n";
        echo "Name: $name\n";
        echo "Order ID: $order_id\n";
        echo "Total Amount: Rs $total_amount\n";
        echo "</pre>";

        $result = send_order_confirmation_sms($phone, $order_id, $name, $total_amount);
        
        echo "<h4>SMS Result:</h4>";
        echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT) . "</pre>";
        
        if ($result['success']) {
            echo "<p style='color: green;'><strong>✅ SMS sent successfully!</strong></p>";
            echo "<p>Check your phone for the SMS message in the next 30 seconds.</p>";
        } else {
            echo "<p style='color: red;'><strong>❌ Failed to send SMS:</strong> " . htmlspecialchars($result['message']) . "</p>";
            if (!empty($result['response'])) {
                echo "<h4>MSG91 API Response:</h4>";
                echo "<pre>" . json_encode($result['response'], JSON_PRETTY_PRINT) . "</pre>";
            }
        }
    }
}

echo "<hr>";

// Check error logs
echo "<h3>3. Recent Error Logs</h3>";
echo "<p>Check PHP error logs at: <code>c:\\xampp\\apache\\logs\\error.log</code></p>";
echo "<p>Or check: <code>c:\\xampp\\php\\logs\\php_errors.log</code></p>";
echo "<p>Search for 'SMS' or 'Order Confirmation' to find relevant logs</p>";

echo "<hr>";

// Test database connection
echo "<h3>4. Database Test</h3>";
try {
    // Get a sample order
    $stmt = $pdo->prepare("SELECT id, customer_name, customer_phone FROM orders ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($order) {
        echo "<p><strong>Last Order Found:</strong></p>";
        echo "<pre>";
        echo "Order ID: " . htmlspecialchars($order['id']) . "\n";
        echo "Name: " . htmlspecialchars($order['customer_name']) . "\n";
        echo "Phone: " . htmlspecialchars($order['customer_phone']) . "\n";
        echo "</pre>";
        
        // Suggest using this order for testing
        echo "<form method='POST'>";
        echo "<input type='hidden' name='phone' value='" . htmlspecialchars($order['customer_phone']) . "'>";
        echo "<input type='hidden' name='name' value='" . htmlspecialchars($order['customer_name']) . "'>";
        echo "<input type='hidden' name='order_id' value='" . htmlspecialchars($order['id']) . "'>";
        echo "<input type='hidden' name='total_amount' value='980'>";
        echo "<button type='submit' name='test_sms'>Test SMS with Last Order</button>";
        echo "</form>";
    } else {
        echo "<p>No orders found in database</p>";
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>Database Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p><strong>💡 Debug Steps:</strong></p>";
echo "<ol>";
echo "<li>Check if MSG91_AUTH_KEY is correctly set in <code>frontend/includes/sms_config.php</code></li>";
echo "<li>Verify the phone number is in correct format (10 digits, no special characters)</li>";
echo "<li>Check if orders table has <code>customer_phone</code> and <code>customer_name</code> columns</li>";
echo "<li>Check error logs for any API errors from MSG91</li>";
echo "<li>Visit MSG91 dashboard to check account balance and API key</li>";
echo "</ol>";
?>
