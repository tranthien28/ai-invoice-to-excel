<?php
/**
 * Excel Export Engine
 * Processes extracted invoice data and writes it into a pre-defined Excel template.
 * Leverages PhpSpreadsheet for high-performance spreadsheet manipulation.
 */

require 'vendor/autoload.php';
require_once 'config.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Optimize resource limits for handling large Excel files
ini_set('memory_limit', '512M');
ini_set('max_execution_time', '180');

// Disable raw error output to maintain clean JSON responses for the frontend
ini_set('display_errors', '0');
error_reporting(0);

header('Content-Type: application/json');

$data         = json_decode($_POST['data'] ?? '[]', true);
$targetFile   = $_POST['target_file'] ?? '';

// Validate incoming data
if (empty($data)) {
    echo json_encode(['error' => 'No data provided for export']);
    exit;
}

// Ensure the upload directory exists and is writable
if (!is_dir(UPLOAD_DIR)) {
    if (!@mkdir(UPLOAD_DIR, 0777, true)) {
        echo json_encode(['error' => 'Permission error: Cannot create directory ' . UPLOAD_DIR]);
        exit;
    }
}
if (!is_writable(UPLOAD_DIR)) {
    echo json_encode(['error' => 'Upload directory (' . UPLOAD_DIR . ') is not writable.']);
    exit;
}

$sourceFile  = TEMPLATE_FILE;
$isAppending = false;

/**
 * Determine if we are creating a new file or appending to an existing one.
 * Target file name is validated for security purposes.
 */
if ($targetFile !== '') {
    if (preg_match('/[^a-zA-Z0-9_\-\.]/', $targetFile)) {
        echo json_encode(['error' => 'Invalid filename format']);
        exit;
    }
    $candidate = UPLOAD_DIR . $targetFile;
    if (file_exists($candidate)) {
        $sourceFile = $candidate;
        $isAppending = true;
    }
}

if (!file_exists($sourceFile)) {
    echo json_encode(['error' => 'Source template not found: ' . basename($sourceFile)]);
    exit;
}

try {
    /**
     * STEP 1: LOAD WORKBOOK
     * Optimized loading by disabling empty cell reading and chart inclusion.
     */
    $reader = IOFactory::createReader('Xlsx');
    $reader->setReadEmptyCells(false);
    $reader->setIncludeCharts(false);

    $spreadsheet = $reader->load($sourceFile);

    /**
     * STEP 2: LOCATE TARGET SHEET
     * Locates the sheet named 'Nhập' (Inventory In) for data entry.
     */
    $sheet = null;
    foreach ($spreadsheet->getSheetNames() as $name) {
        if (trim($name) === 'Nhập') {
            $sheet = $spreadsheet->getSheetByName($name);
            break;
        }
    }
    if (!$sheet) {
        throw new Exception(
            "Target sheet 'Nhập' not found. Available sheets: " .
            implode(', ', $spreadsheet->getSheetNames())
        );
    }

    /**
     * STEP 3: FIND STARTING ROW
     * Data entry starts from row 8. We search for the first empty row in column A.
     */
    $DATA_START = 8;
    $appendRow = $DATA_START;
    $highRow   = $sheet->getHighestRow();
    for ($r = $DATA_START; $r <= $highRow + 1; $r++) {
        $val = $sheet->getCell('A' . $r)->getValue();
        if ($val === null || $val === '') {
            $appendRow = $r;
            break;
        }
        $appendRow = $r + 1;
    }

    /**
     * STEP 4: POPULATE DATA
     * Mapping data to standardized columns in the template:
     * A: Invoice No, B: Date, C: Vendor Code, D: Vendor Name, E: Address, 
     * F: Tax ID, G: Bank Acc, I: Material Code, J: Material Name, K: Unit, 
     * L: Quantity, M: Unit Price, N: Total Amount
     */
    $rowsWritten = 0;

    foreach ($data as $invoice) {
        $soHD   = $invoice['so_hoa_don']  ?? '';
        $ngay   = $invoice['ngay_thang']  ?? '';
        $maNcc  = $invoice['ma_ncc']      ?? '';
        $tenNcc = $invoice['ten_ncc']     ?? '';
        $diaChi = $invoice['dia_chi']     ?? '';
        $mst    = $invoice['ma_so_thue']  ?? '';
        $tk     = $invoice['tai_khoan']   ?? '';
        $items  = $invoice['danh_sach_hang_hoa'] ?? [];

        foreach ($items as $item) {
            $maVt      = $item['ma_vt']        ?? '';
            $tenVt     = $item['ten_vat_tu']   ?? '';
            $dvt       = $item['don_vi']       ?? '';
            $sl        = $item['so_luong']      ?? 0;
            $donGia    = $item['don_gia_nhap']  ?? 0;
            $thanhTien = $item['thanh_tien']    ?? 0;

            $sheet->setCellValue('A' . $appendRow, $soHD);
            $sheet->setCellValue('B' . $appendRow, $ngay);
            $sheet->setCellValue('C' . $appendRow, $maNcc);
            $sheet->setCellValue('D' . $appendRow, $tenNcc);
            $sheet->setCellValue('E' . $appendRow, $diaChi);
            $sheet->setCellValue('F' . $appendRow, $mst);
            if ($tk !== '' && $tk !== null) {
                $sheet->setCellValue('G' . $appendRow, $tk);
            }
            $sheet->setCellValue('I' . $appendRow, $maVt);
            $sheet->setCellValue('J' . $appendRow, $tenVt);
            $sheet->setCellValue('K' . $appendRow, $dvt);
            $sheet->setCellValue('L' . $appendRow, (float)$sl);
            $sheet->setCellValue('M' . $appendRow, (float)$donGia);
            $sheet->setCellValue('N' . $appendRow, (float)$thanhTien);

            $appendRow++;
            $rowsWritten++;
        }
    }

    /**
     * STEP 5: SAVE & OUTPUT
     * Save the file and return the download URL. 
     * Formula pre-calculation is disabled to prevent timeout on complex templates.
     */
    if ($isAppending) {
        $fileName    = $targetFile;
        $filePath    = UPLOAD_DIR . $fileName;
        $downloadUrl = 'uploads/' . $fileName;
    } else {
        $fileName    = 'inventory_in_' . date('d-m-Y_His') . '.xlsx';
        $filePath    = UPLOAD_DIR . $fileName;
        $downloadUrl = 'uploads/' . $fileName;
    }

    $writer = new Xlsx($spreadsheet);
    $writer->setPreCalculateFormulas(false);
    $writer->save($filePath);

    echo json_encode([
        'success'      => true,
        'download_url' => $downloadUrl,
        'filename'     => $fileName,
        'rows_written' => $rowsWritten,
        'is_appended'  => $isAppending
    ]);

} catch (Throwable $e) {
    echo json_encode([
        'error'   => 'Server-side error processing Excel: ' . $e->getMessage()
    ]);
}
