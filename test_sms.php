<?php
require 'frontend/includes/sms_config.php';
$result = send_order_confirmation_sms('9384412743', '41', 'sathyashok', '980');
echo json_encode($result, JSON_PRETTY_PRINT);
?>
