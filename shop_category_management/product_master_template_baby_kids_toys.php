<?php
// Product Master Template for Baby, Kids & Toys
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../db.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Get Baby, Kids & Toys categories from database
$stmt = $pdo->query("SELECT category_name FROM default_shop_categories WHERE LOWER(shop_type) IN ('baby', 'kids', 'toys', 'baby, kids & toys') ORDER BY sort_order, category_name");
$categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Kids & Toys specific columns
$headers = [
   'display_name','tamil_name','category_name','brand','gst_percentage','description','tags','status','image_name',
   'hsn_code','sac_code','storage_type',
   'kt_material_type','kt_fabric_type','kt_season','kt_child_safe','kt_non_toxic','kt_food_type','kt_ingredients','kt_allergenic_info','kt_bpa_free'
];

$dropdowns = [
   'category_name' => $categories,
   'gst_percentage' => ['0', '5', '12', '18'],
   'status' => ['Active', 'Inactive'],
   'storage_type' => ['Room Temperature', 'Refrigerated', 'Cool & Dry Place'],
   'kt_material_type' => ['Plastic', 'Wood', 'Metal', 'Fabric', 'Mixed'],
   'kt_fabric_type' => ['Cotton', 'Polyester', 'Wool', 'Silk', 'Mixed'],
   'kt_season' => ['Summer', 'Winter', 'All'],
   'kt_child_safe' => ['Yes', 'No'],
   'kt_non_toxic' => ['Yes', 'No'],
   'kt_food_type' => ['Powder', 'Liquid', 'Solid'],
   'kt_bpa_free' => ['Yes', 'No']
];

$dropdownSheet = $spreadsheet->createSheet();
$dropdownSheet->setTitle('Dropdowns');
$dropdownSheet->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);
$dropdownCol = 'A';
foreach ($dropdowns as $key => $options) {
   $dropdownSheet->setCellValue($dropdownCol.'1', $key);
   $row = 2;
   foreach ($options as $opt) {
      $dropdownSheet->setCellValue($dropdownCol.$row, $opt);
      $row++;
   }
   $dropdownCol++;
}

$col = 'A';
foreach ($headers as $h) {
   $sheet->setCellValue($col . '1', $h);
   $sheet->getStyle($col . '1')->getFont()->setBold(true);
   $sheet->getColumnDimension($col)->setAutoSize(true);
   if (isset($dropdowns[$h])) {
      $dropdownColIdx = array_search($h, array_keys($dropdowns));
      for ($row = 2; $row <= 1000; $row++) {
         $validation = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
         $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
         $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
         $validation->setAllowBlank(true);
         $validation->setShowInputMessage(true);
         $validation->setShowErrorMessage(true);
         $validation->setShowDropDown(true);
         $validation->setFormula1("=Dropdowns!" . chr(65 + $dropdownColIdx) . "2:" . chr(65 + $dropdownColIdx) . (count($dropdowns[$h])+1));
         $sheet->getCell($col.$row)->setDataValidation($validation);
      }
   }
   $col++;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="product_master_template_baby_kids_toys.xlsx"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
