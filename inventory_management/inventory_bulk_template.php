<?php
// inventory_bulk_template.php
// SIMPLE VERTICAL FORMAT - One row per variant
// Type product name once, leave blank in next rows to reuse same product

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Clear any output buffers to prevent Excel corruption
if (ob_get_length()) ob_clean();

// Fetch categories
$catStmt = $pdo->prepare("SELECT category_name FROM shop_categories ORDER BY category_name");
$catStmt->execute();
$categories = array_values(array_filter(array_map('trim', $catStmt->fetchAll(PDO::FETCH_COLUMN))));

// Fetch subcategories
$statusCondition = defaultShopCategoryStatusCondition($pdo);
$subCategoryStmt = $pdo->query("
    SELECT category_name
    FROM default_shop_categories
    WHERE $statusCondition
    ORDER BY shop_type, sort_order, category_name
");
$subcategories = array_values(array_filter(array_map('trim', $subCategoryStmt->fetchAll(PDO::FETCH_COLUMN))));

// Fetch products
$productStmt = $pdo->prepare("SELECT display_name FROM product_master ORDER BY display_name");
$productStmt->execute();
$productNames = array_values(array_filter(array_map('trim', $productStmt->fetchAll(PDO::FETCH_COLUMN))));

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Inventory Upload');

// VERTICAL FORMAT HEADERS
$headers = [
    'A1' => 'category',
    'B1' => 'product_name', 
    'C1' => 'variant_name',
    'D1' => 'quantity',
    'E1' => 'mrp',
    'F1' => 'purchase_price',
    'G1' => 'barcode',
    'H1' => 'mfd',
    'I1' => 'exp',
    'J1' => 'sub_category'
];

foreach ($headers as $cell => $value) {
    $sheet->setCellValue($cell, $value);
}

// Header styling
$sheet->getStyle('A1:J1')->getFont()->setBold(true)->setSize(11);
$sheet->getStyle('A1:J1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getStyle('A1:J1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('4B1468');
$sheet->getStyle('A1:J1')->getFont()->getColor()->setARGB('FFFFFF');
$sheet->getStyle('A1:J1')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

// Body borders
$sheet->getStyle('A2:J500')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_HAIR);

// Column widths
$columnWidths = [
    'A' => 22,  'B' => 35,  'C' => 18,  'D' => 12,  'E' => 12,
    'F' => 16,  'G' => 20,  'H' => 14,  'I' => 14,  'J' => 24,
];
foreach ($columnWidths as $column => $width) {
    $sheet->getColumnDimension($column)->setWidth($width);
}

// Freeze header
$sheet->freezePane('A2');
$sheet->setAutoFilter('A1:J500');

// Instructions
$sheet->getComment('A1')->getText()->createTextRun('Leave blank to use previous row category.');
$sheet->getComment('B1')->getText()->createTextRun('Type product name ONCE. Leave blank in next rows to reuse.');
$sheet->getComment('C1')->getText()->createTextRun('Variant: 100g, 250g, 500g, 1kg, etc.');
$sheet->getComment('D1')->getText()->createTextRun('Stock quantity (required)');
$sheet->getComment('E1')->getText()->createTextRun('MRP. Leave blank to reuse previous row.');
$sheet->getComment('F1')->getText()->createTextRun('Purchase price. Leave blank to reuse previous row.');
$sheet->getComment('G1')->getText()->createTextRun('Optional. Auto-generated if blank.');
$sheet->getComment('H1')->getText()->createTextRun('Manufacturing date (YYYY-MM-DD).');
$sheet->getComment('I1')->getText()->createTextRun('Expiry date (YYYY-MM-DD).');
$sheet->getComment('J1')->getText()->createTextRun('Auto-filled from Product Master.');

// Hidden dropdown sheet
$dropdownSheet = $spreadsheet->createSheet();
$dropdownSheet->setTitle('Dropdowns');
$dropdownSheet->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);

foreach ($categories as $index => $category) {
    $dropdownSheet->setCellValue('A' . ($index + 1), $category);
}
foreach ($productNames as $index => $productName) {
    $dropdownSheet->setCellValue('B' . ($index + 1), $productName);
}
foreach ($subcategories as $index => $subcategory) {
    $dropdownSheet->setCellValue('C' . ($index + 1), $subcategory);
}

$maxRows = 500;

// Category dropdown
$categoryValidation = $sheet->getCell('A2')->getDataValidation();
$categoryValidation->setType(DataValidation::TYPE_LIST);
$categoryValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$categoryValidation->setAllowBlank(true);
$categoryValidation->setShowDropDown(true);
if (!empty($categories)) {
    $categoryValidation->setFormula1('Dropdowns!$A$1:$A$' . count($categories));
}
for ($row = 2; $row <= $maxRows; $row++) {
    $sheet->getCell('A' . $row)->setDataValidation(clone $categoryValidation);
}

// Product dropdown
$productValidation = $sheet->getCell('B2')->getDataValidation();
$productValidation->setType(DataValidation::TYPE_LIST);
$productValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$productValidation->setAllowBlank(true);
$productValidation->setShowDropDown(true);
if (!empty($productNames)) {
    $productValidation->setFormula1('Dropdowns!$B$1:$B$' . count($productNames));
}
for ($row = 2; $row <= $maxRows; $row++) {
    $sheet->getCell('B' . $row)->setDataValidation(clone $productValidation);
}

// Subcategory dropdown
$subCategoryValidation = $sheet->getCell('J2')->getDataValidation();
$subCategoryValidation->setType(DataValidation::TYPE_LIST);
$subCategoryValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$subCategoryValidation->setAllowBlank(true);
$subCategoryValidation->setShowDropDown(true);
if (!empty($subcategories)) {
    $subCategoryValidation->setFormula1('Dropdowns!$C$1:$C$' . count($subcategories));
}
for ($row = 2; $row <= $maxRows; $row++) {
    $sheet->getCell('J' . $row)->setDataValidation(clone $subCategoryValidation);
}

// Quantity validation
$quantityValidation = $sheet->getCell('D2')->getDataValidation();
$quantityValidation->setType(DataValidation::TYPE_DECIMAL);
$quantityValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$quantityValidation->setAllowBlank(false);
$quantityValidation->setOperator(DataValidation::OPERATOR_GREATERTHAN);
$quantityValidation->setFormula1('0');
for ($row = 2; $row <= $maxRows; $row++) {
    $sheet->getCell('D' . $row)->setDataValidation(clone $quantityValidation);
}

// Date validation
$dateValidation = $sheet->getCell('H2')->getDataValidation();
$dateValidation->setType(DataValidation::TYPE_DATE);
$dateValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$dateValidation->setAllowBlank(true);
for ($row = 2; $row <= $maxRows; $row++) {
    $sheet->getCell('H' . $row)->setDataValidation(clone $dateValidation);
    $sheet->getCell('I' . $row)->setDataValidation(clone $dateValidation);
}

// Number formatting
$sheet->getStyle('D2:D500')->getNumberFormat()->setFormatCode('0.##');
$sheet->getStyle('E2:E500')->getNumberFormat()->setFormatCode('0');
$sheet->getStyle('F2:F500')->getNumberFormat()->setFormatCode('0');
$sheet->getStyle('H2:I500')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

// Sample data
$sheet->setCellValue('A2', 'Meats');
$sheet->setCellValue('B2', 'Chicken Curry Cut');
$sheet->setCellValue('C2', '500g');
$sheet->setCellValue('D2', 25);
$sheet->setCellValue('E2', 180);
$sheet->setCellValue('F2', 120);

$sheet->setCellValue('C3', '1kg');
$sheet->setCellValue('D3', 30);
$sheet->setCellValue('E3', 350);
$sheet->setCellValue('F3', 230);

$sheet->setCellValue('A4', 'Spices');
$sheet->setCellValue('B4', 'Pepper');
$sheet->setCellValue('C4', '100g');
$sheet->setCellValue('D4', 10);
$sheet->setCellValue('E4', 50);
$sheet->setCellValue('F4', 30);

$sheet->setCellValue('C5', '250g');
$sheet->setCellValue('D5', 15);
$sheet->setCellValue('E5', 120);
$sheet->setCellValue('F5', 70);

$sheet->getStyle('A2:J5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('F5F5F5');

$spreadsheet->setActiveSheetIndex(0);

$writer = new Xlsx($spreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="inventory_bulk_template.xlsx"');
header('Cache-Control: max-age=0');
$writer->save('php://output');
exit;