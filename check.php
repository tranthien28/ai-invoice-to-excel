<?php
require 'vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;
$reader = IOFactory::createReader('Xlsx');
$reader->setReadEmptyCells(false);
$spreadsheet = $reader->load('sample/sample.xlsx');
$sheet = $spreadsheet->getSheetByName('Nhập ');
if (!$sheet) {
    foreach ($spreadsheet->getSheetNames() as $name) {
        if (trim($name) === 'Nhập') {
            $sheet = $spreadsheet->getSheetByName($name);
            break;
        }
    }
}
if (!$sheet) exit("Sheet Nhap not found\n");

echo '=== Sheet: ' . $sheet->getTitle() . " ===\n";
foreach ($sheet->getRowIterator(3, 7) as $row) {
    echo 'Row ' . $row->getRowIndex() . ': ';
    foreach ($row->getCellIterator('A', 'Q') as $cell) {
        $v = $cell->getValue();
        if ($v !== null && $v !== '') {
            echo $cell->getCoordinate() . ': ' . json_encode($v, JSON_UNESCAPED_UNICODE) . ' | ';
        }
    }
    echo "\n";
}
