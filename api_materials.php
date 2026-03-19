<?php
// api_materials.php
require 'config.php';

header('Content-Type: application/json');

$action = $_REQUEST['action'] ?? '';
$dataFile = UPLOAD_DIR . 'materials.json';

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

if ($action === 'get') {
    $content = file_get_contents($dataFile);
    echo json_encode(['success' => true, 'data' => json_decode($content, true)]);
    exit;
}

if ($action === 'save') {
    $raw = $_POST['data'] ?? '';
    if (empty($raw)) {
        echo json_encode(['success' => false, 'error' => 'Không có dữ liệu']);
        exit;
    }
    
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        echo json_encode(['success' => false, 'error' => 'Dữ liệu không hợp lệ']);
        exit;
    }
    
    file_put_contents($dataFile, json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Action không hợp lệ']);
