<?php
session_start();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Danh Mục Vật Tư - AI Nhập Kho</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&family=Plus+Jakarta+Sans:wght@300;400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="glass-background"></div>

    <div class="app-container">
        <header>
            <div class="logo">
                <div class="logo-icon"><i class="fas fa-boxes"></i></div>
                <div>
                    <h1>DANH MỤC VẬT TƯ</h1>
                    <p class="logo-sub">Quản lý mã hàng hóa để AI tự động tra cứu</p>
                </div>
            </div>
            <nav>
                <a href="index.php" class="btn-secondary" style="font-size: 0.9rem; padding: 8px 15px; text-decoration: none; display: inline-block;">
                    <i class="fas fa-arrow-left"></i> Quay lại Nhập Kho
                </a>
            </nav>
        </header>

        <main style="margin-top: 1rem;">
            <div class="card glass" style="padding: 1rem 1.5rem;">
                <div class="section-header" style="flex-direction: column; align-items: flex-start; gap: 10px;">
                    <div style="display: flex; justify-content: space-between; width: 100%; align-items: center;">
                        <h3><i class="fas fa-list"></i> Dữ (<span id="material-count">0</span>)</h3>
                        <div class="actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button class="btn-primary" onclick="addMaterialRow()"><i class="fas fa-plus"></i> Thêm</button>
                            <button class="btn-secondary" onclick="openBulkImportModal()" style="border-color: rgba(99,102,241,0.5);"><i class="fas fa-paste"></i> Dán Excel</button>
                            <button class="btn-secondary" onclick="findDuplicateRows()" style="border-color: var(--accent); color: var(--accent);"><i class="fas fa-clone"></i> Tìm Lặp</button>
                            <button class="btn-primary" style="background: var(--success);" onclick="saveMaterials()"><i class="fas fa-save"></i> Lưu Thay Đổi</button>
                        </div>
                    </div>
                    <p style="font-size: 0.9rem; color: var(--text-muted); margin: 0;">Dữ liệu này sẽ làm cơ sở để AI tìm và gán mã tương ứng khi đọc tên vật tư trên hóa đơn.</p>
                </div>

                <!-- Input Tìm Kiếm Lọc (nếu danh sách dài) -->
                <div style="margin-bottom: 1rem;">
                    <div style="position: relative; max-width: 400px;">
                        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted);"></i>
                        <input type="text" id="search-material" placeholder="Tìm kiếm theo mã hoặc tên vật tư..." style="width: 100%; padding: 10px 10px 10px 35px; border-radius: 8px; border: 1px solid var(--border); background: rgba(0,0,0,0.2); color: var(--text); font-family: inherit;">
                    </div>
                </div>

                <div class="table-wrapper" style="max-height: calc(100vh - 280px); overflow-y: auto;">
                    <table id="materials-table">
                        <thead style="position: sticky; top: 0; background: var(--bg); z-index: 10;">
                            <tr>
                                <th style="width: 15%; padding: 8px 15px;">Mã Vật Tư</th>
                                <th style="width: 60%; padding: 8px 15px;">Tên Vật Tư</th>
                                <th style="width: 15%; padding: 8px 15px;">ĐVT</th>
                                <th style="width: 10%; text-align: center; padding: 8px 15px;">Xóa</th>
                            </tr>
                        </thead>
                        <tbody id="materials-body">
                            <!-- JS load info here -->
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
        
        <footer style="margin-top: 2rem;">
            <p>AI Nhập Kho &copy; <?= date('Y') ?> · Powered by Google Gemini</p>
        </footer>
    </div>

    <!-- Modal Nhập Nhanh Hàng Loạt (Paste từ Excel) -->
    <div id="bulk-import-modal" class="modal hidden">
        <div class="modal-content glass" style="max-width: 700px;">
            <div class="modal-header">
                <h2><i class="fas fa-paste"></i> Nhập Hàng Loạt Từ Excel</h2>
                <button class="btn-icon" onclick="closeBulkImportModal()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 10px;">
                    Copy dữ liệu 3 cột (Mã - Tên Vật Tư - ĐVT) từ Excel hoặc Google Sheets và dán thẳng vào ô chữ bên dưới, mỗi dòng là 1 vật tư:
                </p>
                <textarea id="bulk-import-textarea" placeholder="Ví dụ:
LL011   Lõi lọc nước thẩm thấu ngược RO...  cái
DN015   Lọc Y một chiều UPVC    cái
MB015   Máy bơm nước Showfou SHL2-15    cái
..." style="width: 100%; height: 250px; background: rgba(0,0,0,0.2); border: 1px solid var(--border); border-radius: 8px; color: var(--text); padding: 12px; font-family: monospace; font-size: 0.85rem; resize: vertical; line-height: 1.5;"></textarea>
                <div style="margin-top: 15px; display: flex; justify-content: flex-end; gap: 10px;">
                    <button class="btn-secondary" onclick="closeBulkImportModal()">Hủy</button>
                    <button class="btn-primary" onclick="processBulkImport()"><i class="fas fa-check"></i> Chèn Vào Bảng</button>
                </div>
            </div>
        </div>
    </div>

    <script src="sku.js"></script>
</body>
</html>
