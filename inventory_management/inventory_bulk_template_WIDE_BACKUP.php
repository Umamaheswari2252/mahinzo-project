<?php
// inventory_bulk_template.php
// Generates the multi-variant Excel template for inventory bulk upload.

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function cloneValidationToRange(Worksheet $sheet, string $range, DataValidation $validation): void
{
    [$startCell, $endCell] = explode(':', $range);
    [$startColumn, $startRow] = Coordinate::coordinateFromString($startCell);
    [$endColumn, $endRow] = Coordinate::coordinateFromString($endCell);

    $startIndex = Coordinate::columnIndexFromString($startColumn);
    $endIndex = Coordinate::columnIndexFromString($endColumn);

    for ($row = (int)$startRow; $row <= (int)$endRow; $row++) {
        for ($columnIndex = $startIndex; $columnIndex <= $endIndex; $columnIndex++) {
            $cellAddress = Coordinate::stringFromColumnIndex($columnIndex) . $row;
            $sheet->getCell($cellAddress)->setDataValidation(clone $validation);
        }
    }
}

$catStmt = $pdo->prepare("SELECT category_name FROM shop_categories ORDER BY category_name");
$catStmt->execute();
$categories = array_values(array_filter(array_map('trim', $catStmt->fetchAll(PDO::FETCH_COLUMN))));

$statusCondition = defaultShopCategoryStatusCondition($pdo);
$subCategoryStmt = $pdo->query("
    SELECT category_name
    FROM default_shop_categories
    WHERE $statusCondition
    ORDER BY shop_type, sort_order, category_name
");
$subcategories = array_values(array_filter(array_map('trim', $subCategoryStmt->fetchAll(PDO::FETCH_COLUMN))));

$productStmt = $pdo->prepare("SELECT display_name FROM product_master ORDER BY display_name");
$productStmt->execute();
$productNames = array_values(array_filter(array_map('trim', $productStmt->fetchAll(PDO::FETCH_COLUMN))));

$variantGroups = [
    [
        'group' => 'KG',
        'variants' => ['25g', '50g', '100g', '250g', '500g', '1kg'],
    ],
    [
        'group' => 'Litre',
        'variants' => ['50ml', '100ml', '200ml', '500ml', '1l'],
    ],
    [
        'group' => 'Piece',
        'variants' => ['Piece'],
    ],
];

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Worksheet');

$sheet->mergeCells('A1:A3');
$sheet->mergeCells('B1:B3');
$sheet->mergeCells('C1:N1');
$sheet->mergeCells('C2:H2');
$sheet->mergeCells('I2:M2');
$sheet->mergeCells('N2:N3');
$sheet->mergeCells('O1:O3');
$sheet->mergeCells('P1:P3');
$sheet->mergeCells('Q1:Q3');
$sheet->mergeCells('R1:R3');
$sheet->mergeCells('S1:S3');
$sheet->mergeCells('T1:T3');
$sheet->mergeCells('U1:U3');

$sheet->setCellValue('A1', 'category');
$sheet->setCellValue('B1', 'product_name');
$sheet->setCellValue('C1', 'Variant Name');
$sheet->setCellValue('C2', 'KG');
$sheet->setCellValue('I2', 'Litre');
$sheet->setCellValue('N2', 'Piece');
$sheet->setCellValue('O1', 'mrp');
$sheet->setCellValue('P1', 'purchase_price');
$sheet->setCellValue('Q1', 'quantity');
$sheet->setCellValue('R1', 'mfd');
$sheet->setCellValue('S1', 'exp');
$sheet->setCellValue('T1', 'barcode');
$sheet->setCellValue('U1', 'sub_category');

$variantColumnIndex = 3;
foreach ($variantGroups as $group) {
    foreach ($group['variants'] as $variantName) {
        $column = Coordinate::stringFromColumnIndex($variantColumnIndex);
        if ($group['group'] !== 'Piece') {
            $sheet->setCellValue($column . '3', $variantName);
        }
        $variantColumnIndex++;
    }
}

$sheet->getStyle('A1:U3')->getFont()->setBold(true);
$sheet->getStyle('A1:U3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle('A1:U3')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getStyle('A1:U3')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

$sheet->getStyle('A1:U1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('4B1468');
$sheet->getStyle('A1:U1')->getFont()->getColor()->setARGB('FFFFFF');

$sheet->getStyle('C2:N2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('F39200');
$sheet->getStyle('C2:N2')->getFont()->getColor()->setARGB('FFFFFF');

$sheet->getStyle('C3:N3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FDF1E3');
$sheet->getStyle('A4:U500')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_HAIR);

$sheet->freezePane('A4');
$sheet->setAutoFilter('A3:U500');

$columnWidths = [
    'A' => 20,
    'B' => 34,
    'C' => 12,
    'D' => 12,
    'E' => 12,
    'F' => 12,
    'G' => 12,
    'H' => 12,
    'I' => 12,
    'J' => 12,
    'K' => 12,
    'L' => 12,
    'M' => 12,
    'N' => 12,
    'O' => 14,
    'P' => 16,
    'Q' => 12,
    'R' => 14,
    'S' => 14,
    'T' => 20,
    'U' => 24,
];

foreach ($columnWidths as $column => $width) {
    $sheet->getColumnDimension($column)->setWidth($width);
}

$sheet->getComment('C1')->getText()->createTextRun('Enter quantity directly under each variant column. One row can create multiple variants for the same product.');
$sheet->getComment('Q1')->getText()->createTextRun('Optional fallback quantity. Use this only when you mark one variant column with X/Yes/1 instead of typing a quantity in the variant column.');
$sheet->getComment('O1')->getText()->createTextRun('MRP and purchase price apply to every variant created from the same row.');
$sheet->getComment('T1')->getText()->createTextRun('If one row creates multiple variants and you enter one barcode here, the system will create unique barcode suffixes automatically.');
$sheet->getComment('U1')->getText()->createTextRun('If left blank, the upload preview will use the Product Master subcategory for valid products.');

$dropdownSheet = $spreadsheet->createSheet();
$dropdownSheet->setTitle('Dropdowns');
$dropdownSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

foreach ($categories as $index => $category) {
    $dropdownSheet->setCellValue('A' . ($index + 1), $category);
}

foreach ($productNames as $index => $productName) {
    $dropdownSheet->setCellValue('B' . ($index + 1), $productName);
}

foreach ($subcategories as $index => $subcategory) {
    $dropdownSheet->setCellValue('C' . ($index + 1), $subcategory);
}

$maxTemplateRows = 500;

$categoryValidation = new DataValidation();
$categoryValidation->setType(DataValidation::TYPE_LIST);
$categoryValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$categoryValidation->setAllowBlank(true);
$categoryValidation->setShowDropDown(true);
$categoryValidation->setShowInputMessage(true);
$categoryValidation->setPromptTitle('Category');
$categoryValidation->setPrompt('Select a category or leave it blank to let Product Master resolve it.');
if (!empty($categories)) {
    $categoryValidation->setFormula1('Dropdowns!$A$1:$A$' . count($categories));
}

$productValidation = new DataValidation();
$productValidation->setType(DataValidation::TYPE_LIST);
$productValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$productValidation->setAllowBlank(false);
$productValidation->setShowDropDown(true);
$productValidation->setShowInputMessage(true);
$productValidation->setPromptTitle('Product Name');
$productValidation->setPrompt('Pick from Product Master. If you type a new name that is not in Product Master, the preview will mark the row as blocked.');
if (!empty($productNames)) {
    $productValidation->setFormula1('Dropdowns!$B$1:$B$' . count($productNames));
}

$subCategoryValidation = new DataValidation();
$subCategoryValidation->setType(DataValidation::TYPE_LIST);
$subCategoryValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$subCategoryValidation->setAllowBlank(true);
$subCategoryValidation->setShowDropDown(true);
$subCategoryValidation->setShowInputMessage(true);
$subCategoryValidation->setPromptTitle('Sub Category');
$subCategoryValidation->setPrompt('Optional. Product Master subcategory will be used for valid products when this is blank.');
if (!empty($subcategories)) {
    $subCategoryValidation->setFormula1('Dropdowns!$C$1:$C$' . count($subcategories));
}

$quantityValidation = new DataValidation();
$quantityValidation->setType(DataValidation::TYPE_DECIMAL);
$quantityValidation->setErrorStyle(DataValidation::STYLE_STOP);
$quantityValidation->setAllowBlank(true);
$quantityValidation->setShowInputMessage(true);
$quantityValidation->setPromptTitle('Variant Quantity');
$quantityValidation->setPrompt('Type stock quantity here. You can fill multiple variant columns in the same row.');
$quantityValidation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
$quantityValidation->setFormula1('0');

$fallbackQuantityValidation = new DataValidation();
$fallbackQuantityValidation->setType(DataValidation::TYPE_DECIMAL);
$fallbackQuantityValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$fallbackQuantityValidation->setAllowBlank(true);
$fallbackQuantityValidation->setShowInputMessage(true);
$fallbackQuantityValidation->setPromptTitle('Fallback Quantity');
$fallbackQuantityValidation->setPrompt('Use this only when you select a single variant column with X, Yes, or 1.');
$fallbackQuantityValidation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
$fallbackQuantityValidation->setFormula1('0');

$dateValidation = new DataValidation();
$dateValidation->setType(DataValidation::TYPE_DATE);
$dateValidation->setErrorStyle(DataValidation::STYLE_INFORMATION);
$dateValidation->setAllowBlank(true);
$dateValidation->setShowInputMessage(true);
$dateValidation->setPromptTitle('Date');
$dateValidation->setPrompt('Use format YYYY-MM-DD or Excel date picker.');

cloneValidationToRange($sheet, 'A4:A' . $maxTemplateRows, $categoryValidation);
cloneValidationToRange($sheet, 'B4:B' . $maxTemplateRows, $productValidation);
cloneValidationToRange($sheet, 'U4:U' . $maxTemplateRows, $subCategoryValidation);
cloneValidationToRange($sheet, 'C4:N' . $maxTemplateRows, $quantityValidation);
cloneValidationToRange($sheet, 'Q4:Q' . $maxTemplateRows, $fallbackQuantityValidation);
cloneValidationToRange($sheet, 'R4:R' . $maxTemplateRows, $dateValidation);
cloneValidationToRange($sheet, 'S4:S' . $maxTemplateRows, $dateValidation);

$sheet->getStyle('O4:P500')->getNumberFormat()->setFormatCode('0');
$sheet->getStyle('Q4:Q500')->getNumberFormat()->setFormatCode('0.##');
$sheet->getStyle('C4:N500')->getNumberFormat()->setFormatCode('0.##');
$sheet->getStyle('R4:S500')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

$spreadsheet->setActiveSheetIndex(0);

$writer = new Xlsx($spreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="inventory_bulk_template.xlsx"');
header('Cache-Control: max-age=0');
$writer->save('php://output');
exit;
