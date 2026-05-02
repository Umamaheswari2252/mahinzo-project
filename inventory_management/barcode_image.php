<?php
// Enable error display
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include Composer autoload
require __DIR__ . '/../vendor/autoload.php';

use Picqer\Barcode\BarcodeGeneratorPNG;

// Get code from URL


$code = $_GET['code'] ?? '';
$code = trim($code);
if ($code === '') {
    http_response_code(400);
    echo "Code required";
    exit;
}

// Debug: Log barcode value to a file for troubleshooting
file_put_contents(__DIR__ . '/barcode_debug.log', date('Y-m-d H:i:s') . " | code: $code\n", FILE_APPEND);

// Only check for printable ASCII (CODE_128 supports all printable ASCII)
if (!preg_match('/^[\x20-\x7E]+$/', $code)) {
    http_response_code(400);
    echo "Invalid barcode: $code";
    exit;
}

// Generate barcode
$generator = new BarcodeGeneratorPNG();
$png = $generator->getBarcode($code, $generator::TYPE_CODE_128);

// Output image
header('Content-Type: image/png');
echo $png;
exit; // make sure nothing else is sent after this
?>
