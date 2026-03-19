<?php
/**
 * Main AI Processing Engine
 * Handles file uploads, OCR extraction via Gemini AI, Redis caching, 
 * and material synchronization logic.
 */

require_once 'config.php';
header('Content-Type: application/json');

$apiKey = GEMINI_API_KEY;
if (!$apiKey || $apiKey === 'YOUR_GEMINI_API_KEY_HERE') {
    echo json_encode(['error' => 'Gemini API Key is not configured in config.php']);
    exit;
}

// Ensure a file was actually uploaded
if (!isset($_FILES['file'])) {
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

$file     = $_FILES['file'];
$mimeType = $file['type'];

// Supported MIME types for processing
$allowedMimes = [
    'image/jpeg'       => true,
    'image/jpg'        => true,
    'image/png'        => true,
    'image/webp'       => true,
    'image/gif'        => true,
    'application/pdf'  => true,
];

// Fallback extension check if MIME type is missing or generic
if (!isset($allowedMimes[$mimeType])) {
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $extMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'pdf'  => 'application/pdf',
    ];
    if (isset($extMap[$ext])) {
        $mimeType = $extMap[$ext];
    } else {
        echo json_encode(['error' => 'Unsupported file format: ' . $mimeType]);
        exit;
    }
}

// Convert file to Base64 for Gemini API transmission
$fileData = base64_encode(file_get_contents($file['tmp_name']));
$fileHash = md5($fileData); // Unique hash used as the Redis cache key

/**
 * STEP 1: CACHE VERIFICATION
 * Check if this file has been processed recently to save API tokens and time.
 */
$isCached = false;
$data = null;
$forceRefresh = isset($_POST['force_refresh']) && $_POST['force_refresh'] === '1';

$redis = null;
if (defined('USE_REDIS') && USE_REDIS && class_exists('Redis')) {
    try {
        $redis = new Redis();
        $redis->connect(REDIS_HOST, REDIS_PORT);
        if (defined('REDIS_AUTH') && REDIS_AUTH !== '') {
            $redis->auth(REDIS_AUTH);
        }
        
        if (!$forceRefresh) {
            // Retrieve data from cache if not forcing a re-read
            $cachedData = $redis->get("invoice_ai_cache_" . $fileHash);
            if ($cachedData) {
                $data = json_decode($cachedData, true);
                $isCached = true;
            }
        } else {
            // Force re-reading: Clear existing cache entry
            $redis->del("invoice_ai_cache_" . $fileHash);
        }
    } catch (Exception $e) {
        $redis = null; 
    }
}

/**
 * STEP 2: MATERIAL DATABASE LOADING
 * Load internal material master data for synchronization and mapping.
 */
$materialFile = UPLOAD_DIR . 'materials.json';
$materialsData = [];
if (file_exists($materialFile)) {
    $materialsData = json_decode(file_get_contents($materialFile), true);
    if (!is_array($materialsData)) {
        $materialsData = [];
    }
}

/**
 * STEP 3: AI DATA EXTRACTION (If not cached)
 */
if (!$isCached) {
    // Structured prompt to ensure AI returns strictly formatted JSON
    $prompt = <<<PROMPT
You are an expert accounting assistant. Analyze the provided invoice image/PDF and return a precise JSON object containing the extracted data.

RULES:
1. ONLY list actual line items/products from the invoice table.
2. EXCLUDE non-item lines like: VAT, taxes, total discounts, shipping fees, or grand totals.
3. If a field is missing (e.g., Tax ID or Bank Account), set it to null.
4. Return ONLY the raw JSON object. No markdown code blocks, no explanations.

{
  "so_hoa_don": "invoice or voucher number (string)",
  "ngay_thang": "date in DD/MM/YYYY format",
  "ma_ncc": "vendor short name, max 10 chars, uppercase (e.g., KIM ANH)",
  "ten_ncc": "full legal business name of the seller",
  "dia_chi": "seller's full address",
  "ma_so_thue": "seller's Tax ID (digits only)",
  "tai_khoan": "bank account number if specified, else null",
  "danh_sach_hang_hoa": [
    {
      "ma_vt": "material code if present on invoice, else null",
      "ten_vat_tu": "full name of the product as written on the invoice",
      "don_vi": "unit of measurement",
      "so_luong": 0,
      "don_gia_nhap": 0,
      "thanh_tien": 0
    }
  ]
}
PROMPT;

    // Call Google Gemini API
    $url = "https://generativelanguage.googleapis.com/v1beta/models/" . GEMINI_MODEL . ":generateContent?key=" . $apiKey;

    $payload = [
        "contents" => [[
            "parts" => [
                ["text" => $prompt],
                [
                    "inline_data" => [
                        "mime_type" => $mimeType,
                        "data"      => $fileData
                    ]
                ]
            ]
        ]],
        "generationConfig" => [
            "temperature"     => 0.1,
            "maxOutputTokens" => 4096
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        echo json_encode(['error' => 'Connection error: ' . $curlErr]);
        exit;
    }
    if ($httpCode !== 200) {
        $errData = json_decode($response, true);
        $errMsg  = $errData['error']['message'] ?? ('HTTP ' . $httpCode);
        echo json_encode(['error' => 'Gemini API Error: ' . $errMsg]);
        exit;
    }

    $result = json_decode($response, true);
    $text   = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';

    // Clean up markdown noise from AI response
    $text = preg_replace('/^```(?:json)?\s*/i', '', trim($text));
    $text = preg_replace('/\s*```$/', '', $text);
    $text = trim($text);

    $data = json_decode($text, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        echo json_encode([
            'error' => 'AI returned invalid JSON format',
            'raw'   => substr($text, 0, 500)
        ]);
        exit;
    }

    // Persist extracted data to REDIS for 30 days
    if ($redis) {
        try {
            $redis->setex("invoice_ai_cache_" . $fileHash, 30 * 24 * 3600, json_encode($data));
        } catch (Exception $e) {}
    }
} 

/**
 * STEP 4: DATA NORMALIZATION & MAPPING
 * Normalize product names to match invoice items with internal material codes.
 */
function normalizeString($str) {
    if (!$str) return '';
    $str = mb_strtolower($str, 'UTF-8');
    
    // Remove Vietnamese accents for better fuzzy matching
    $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/", "a", $str);
    $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/", "e", $str);
    $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/", "i", $str);
    $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/", "o", $str);
    $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/", "u", $str);
    $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/", "y", $str);
    $str = preg_replace("/(đ)/", "d", $str);

    $str = preg_replace('/\s+/', ' ', $str); 
    $str = str_replace(['-', '_', '+', ':', ';', ',', '.', '(', ')'], ' ', $str);
    $str = preg_replace('/\s+/', ' ', $str);
    return trim($str);
}

// Compare AI-extracted names against internal master data
if (isset($data['danh_sach_hang_hoa']) && is_array($data['danh_sach_hang_hoa'])) {
    foreach ($data['danh_sach_hang_hoa'] as &$item) {
        $ten_vt = $item['ten_vat_tu'] ?? '';
        $normalized_ten = normalizeString($ten_vt);
        
        $bestMatch = null;
        if (!empty($normalized_ten) && !empty($materialsData)) {
             foreach ($materialsData as $mat) {
                 if (normalizeString($mat['ten_vt']) === $normalized_ten) {
                     $bestMatch = $mat;
                     break;
                 }
             }
        }
        
        // Prioritize internal Material Code over AI-detected codes
        if ($bestMatch) {
            $item['ma_vt'] = ($bestMatch['ma_vt'] !== '') ? $bestMatch['ma_vt'] : null;
            if (!empty($bestMatch['dvt'])) {
                 $item['don_vi'] = $bestMatch['dvt'];
            }
        } else {
            // Nullify codes if no internal match is found to prevent incorrect data entry
            $item['ma_vt'] = null;
        }
    }
}

// Output processed data
echo json_encode(['success' => true, 'data' => $data, 'cached' => $isCached]);
