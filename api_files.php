<?php
// api_files.php
require 'config.php';

header('Content-Type: application/json');

// ── Xử lý Action GET / POST ──
$action   = $_REQUEST['action'] ?? '';
$filename = $_REQUEST['filename'] ?? '';

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// Hàm format tiền tệ
function formatVND($num) {
    if (!is_numeric($num)) return 0;
    return number_format((float)$num, 0, ',', '.');
}

// ── 1. Danh sách file ──
if ($action === 'list') {
    $files = [];
    $dirStr = rtrim(UPLOAD_DIR, '/');
    if (is_dir($dirStr)) {
        $dh = opendir($dirStr);
        if ($dh) {
            while (($file = readdir($dh)) !== false) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'xlsx') {
                    $path = $dirStr . '/' . $file;
                    $files[] = [
                        'name' => $file,
                        'url'  => 'uploads/' . rawurlencode($file),
                        'time' => filemtime($path),
                        'size' => filesize($path)
                    ];
                }
            }
            closedir($dh);
        }
    }
    
    // Sắp xếp mới nhất lên đầu
    usort($files, function($a, $b) {
        return $b['time'] <=> $a['time'];
    });

    echo json_encode(['success' => true, 'files' => $files]);
    exit;
}

// ── 2. Xóa file ──
if ($action === 'delete') {
    if (empty($filename)) {
        echo json_encode(['success' => false, 'error' => 'Thiếu tên file']);
        exit;
    }
    
    // Bảo mật: cấm duyệt thư mục lùi
    if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
         echo json_encode(['success' => false, 'error' => 'Tên file không hợp lệ']);
         exit;
    }
    
    $filePath = UPLOAD_DIR . $filename;
    
    if (file_exists($filePath)) {
        if (unlink($filePath)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Không thể xóa file. Kiểm tra quyền của server.']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'File không tồn tại trên hệ thống']);
    }
    exit;
}

// ── 3. Xem trước (Preview) chi tiết file ──
if ($action === 'read_preview') {
    if (empty($filename)) {
        echo json_encode(['success' => false, 'error' => 'Thiếu tên file']);
        exit;
    }
    
    // Bảo mật: cấm duyệt thư mục lùi (directory traversal)
    if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
         echo json_encode(['success' => false, 'error' => 'Tên file không hợp lệ']);
         exit;
    }
    
    $filePath = UPLOAD_DIR . $filename;
    if (!file_exists($filePath)) {
        echo json_encode(['success' => false, 'error' => 'Không tìm thấy file']);
        exit;
    }

    try {
        require 'vendor/autoload.php';
        
        // ─── Tải danh mục vật tư để map tên -> mã (Nếu Excel bị khuyết) ───
        $materialsData = [];
        $materialFile = UPLOAD_DIR . 'materials.json';
        if (file_exists($materialFile)) {
            $materialsData = json_decode(file_get_contents($materialFile), true);
            if (!is_array($materialsData)) {
                $materialsData = [];
            }
        }
        
        // Hàm chuẩn hóa chuỗi để so sánh
        if (!function_exists('normalizeString')) {
            function normalizeString($str) {
                if (!$str) return '';
                $str = mb_strtolower($str, 'UTF-8');
                
                // Bỏ dấu tiếng việt
                $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/", "a", $str);
                $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/", "e", $str);
                $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/", "i", $str);
                $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/", "o", $str);
                $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/", "u", $str);
                $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/", "y", $str);
                $str = preg_replace("/(đ)/", "d", $str);
            
                $str = preg_replace('/\s+/', ' ', $str);
                $str = str_replace(['-', '_', '+', ':', ';', ',', '.', '(', ')'], ' ', $str);
                $str = preg_replace('/\s+/', ' ', $str); // Clean
                return trim($str);
            }
        }
        // ──────────────────────────────────────────────────────────────────
        
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
        $reader->setReadEmptyCells(false);
        $spreadsheet = $reader->load($filePath);
        
        $sheet = $spreadsheet->getSheetByName('Nhập ');
        if (!$sheet) {
            foreach ($spreadsheet->getSheetNames() as $name) {
                if (trim($name) === 'Nhập') {
                    $sheet = $spreadsheet->getSheetByName($name);
                    break;
                }
            }
        }
        
        if (!$sheet) {
            echo json_encode(['success' => false, 'error' => 'Excel không có sheet Nhập']);
            exit;
        }

        $highestRow = $sheet->getHighestDataRow();
        $DATA_START = 8;
        $tongSoLuong = 0;
        $tongTien = 0;
        $items = [];
        $sodong = 0;

        // Chỉ Preview tối đa 15 dòng gần nhất để tránh lag (nếu file quá dài)
        $start_preview = max($DATA_START, $highestRow - 14);

        for ($r = $DATA_START; $r <= $highestRow; $r++) {
            $sl = $sheet->getCell('L' . $r)->getCalculatedValue();
            $tt = $sheet->getCell('N' . $r)->getCalculatedValue();
            $sohd = $sheet->getCell('A' . $r)->getValue();
            
            if ($sohd !== null && $sohd !== '') {
                $tongSoLuong += (float)$sl;
                $tongTien += (float)$tt;
                $sodong++;
                
                // Lấy danh sách mẫu (Preview) - 15 dòng cuối
                if ($r >= $start_preview) {
                    $ten_vt = (string)$sheet->getCell('J' . $r)->getValue();
                    $ma_vt_goc = (string)$sheet->getCell('I' . $r)->getValue();
                    $dvt_goc = (string)$sheet->getCell('K' . $r)->getValue();
                    
                    $items[] = [
                        'stt' => count($items) + 1,
                        'so_hd' => $sohd,
                        'ngay' => $sheet->getCell('B' . $r)->getValue(),
                        'ncc' => $sheet->getCell('D' . $r)->getValue(), // Tên NCC (để preview dễ hiểu hơn Mã)
                        'mst' => $sheet->getCell('F' . $r)->getValue(),
                        'ma_vt' => $ma_vt_goc,
                        'ten_vt' => $ten_vt,
                        'dvt' => $dvt_goc,
                        'sl' => $sl,
                        'don_gia' => $sheet->getCell('M' . $r)->getCalculatedValue(),
                        'thanh_tien' => $tt
                    ];
                }
            }
        }

        echo json_encode([
            'success' => true,
            'filename' => $filename,
            'summary' => [
                'so_dong' => $sodong,
                'tong_so_luong' => formatVND($tongSoLuong),
                'tong_tien' => formatVND($tongTien) . ' VNĐ',
                'nhuc_nho' => $sodong > count($items) ? '(Chỉ hiển thị '.count($items).' mục gần nhất)' : ''
            ],
            'recent_items' => $items
        ]);

    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => 'Lỗi đọc file Excel: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Action không hợp lệ']);
