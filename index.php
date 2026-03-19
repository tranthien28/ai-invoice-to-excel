<?php
if (!is_dir('uploads/')) mkdir('uploads/', 0777, true);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Nhập Kho - Tự động đọc hóa đơn</title>
    <meta name="description" content="Tự động đọc hóa đơn bằng AI và điền vào sổ kho vật tư">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&family=Plus+Jakarta+Sans:wght@300;400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="glass-background"></div>

    <div style="width: 100%; padding: 0 20px; box-sizing: border-box;">
        <header>
            <div class="logo">
                <div class="logo-icon"><i class="fas fa-robot"></i></div>
                <div>
                    <h1>AI NHẬP KHO</h1>
                    <p class="logo-sub">Đọc hóa đơn · Tổng hợp vào sheet Nhập</p>
                </div>
            </div>
            <nav>
                <a href="sku.php" class="btn-secondary" style="font-size: 0.9rem; padding: 8px 15px; text-decoration: none; display: inline-block;">
                    <i class="fas fa-boxes"></i> Quản lý Mã Vật Tư
                </a>
            </nav>
        </header>

        <div class="app-layout">
            <!-- Sidebar bên trái -->
            <aside class="sidebar-left">
                <div class="card glass sidebar-card">
                    <div class="section-header">
                        <h3><i class="fas fa-folder"></i> Quản lý File</h3>
                        <button class="btn-icon" onclick="loadFiles()" title="Làm mới"><i class="fas fa-sync-alt"></i></button>
                    </div>
                    <div id="server-file-list" class="server-files">
                        <!-- Danh sách file hiển thị ở đây -->
                    </div>
                </div>
            </aside>

            <!-- Nội dung chính bên phải -->
            <main class="content-right">
                <!-- Processing Section -->
                <section class="hidden" id="process-section" style="margin-bottom: 1.5rem;">
                    <div class="card glass highlight">
                        <div class="section-header">
                            <h3><i class="fas fa-brain"></i> AI đang xử lý hóa đơn</h3>
                            <div class="status-badge processing" id="process-status">Đang khởi động...</div>
                        </div>
                        <div class="progress-container">
                            <div class="progress-bar" id="progress-bar"></div>
                            <span class="progress-text" id="progress-text">0 / 0</span>
                        </div>
                        <div id="file-list" class="file-list"></div>
                    </div>
                </section>

                <!-- Upload Zone -->
                <section>
                    <div class="card glass upload-card" id="drop-zone">
                        <div class="upload-content">
                            <div class="pulse-circle">
                                <i class="fas fa-file-invoice"></i>
                            </div>
                            <h2>Tải hóa đơn lên</h2>
                            <p>Kéo & thả hoặc nhấp để chọn · Hỗ trợ <strong>JPG, PNG, WebP, PDF</strong></p>
                            <p class="note"><i class="fas fa-info-circle"></i> Có thể chọn nhiều file cùng lúc</p>
                            <input type="file" id="file-input" multiple hidden accept="image/*,application/pdf">
                            <button class="btn-primary" onclick="document.getElementById('file-input').click()">
                                <i class="fas fa-folder-open"></i> Chọn file
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Preview Selected File Section -->
                <section class="hidden" id="file-preview-section" style="margin-bottom: 1.5rem;">
                    <div class="card glass" style="border-color: rgba(99,102,241,0.5); background: rgba(99,102,241,0.02)">
                        <div class="section-header" style="margin-bottom: 0px">
                            <h3><i class="fas fa-file-excel" style="color:#10b981;"></i> Đang xem: <span id="preview-filename" style="color:var(--text)">...</span></h3>
                        </div>
                        <div id="preview-content" style="margin-top: 10px; font-size: 0.9rem;">
                            <!-- Data fetched via AJAX -->
                            <div style="text-align: center; color: var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Đang tải thông tin file...</div>
                        </div>
                    </div>
                </section>

                <!-- Stage Section: Manage uploaded files before pressing process -->
                <section class="hidden" id="stage-section" style="margin-bottom: 1.5rem;">
                    <div class="card glass">
                        <div class="section-header" style="margin-bottom: 0.5rem">
                            <h3><i class="fas fa-list-check"></i> Ảnh đã chọn (<span id="stage-count">0</span>)</h3>
                            <div class="actions">
                                <button class="btn-secondary" style="color:var(--error); border-color:rgba(239,68,68,0.3)" onclick="clearStaged()"><i class="fas fa-trash"></i> Hủy tất cả</button>
                                <label style="display:flex; align-items:center; gap:6px; font-size:0.85rem; color:var(--text-muted); cursor:pointer; user-select:none;" title="Bỏ qua kết quả cũ, ép AI đọc lại hóa đơn từ đầu">
                                    <input type="checkbox" id="chk-force-refresh" style="width:15px; height:15px; cursor:pointer; accent-color: var(--accent);">
                                    <i class="fas fa-sync-alt" style="font-size:0.8rem;"></i> Đọc lại (bỏ cache)
                                </label>
                                <button class="btn-primary" style="margin-top:0" id="btn-process-staged"><i class="fas fa-play"></i> Gửi AI Đọc Liệu</button>
                            </div>
                        </div>
                        <div id="staged-file-list" class="file-list" style="max-height: 250px; overflow-y: auto;"></div>
                    </div>
                </section>



                <!-- Result Section -->
                <section class="hidden" id="result-section">
                    <div class="card glass">
                        <div class="section-header">
                            <h3>
                                <i class="fas fa-table"></i> Kết quả
                                <span class="badge" id="result-count">0 dòng</span>
                            </h3>
                            <div class="actions">
                                <button class="btn-secondary" onclick="clearResults()">
                                    <i class="fas fa-redo"></i> Xóa bảng
                                </button>
                                <button class="btn-primary" id="btn-export-append" style="background:var(--success)" disabled>
                                    <i class="fas fa-layer-group"></i> Ghi nối tiếp File đã chọn
                                </button>
                                <button class="btn-primary" id="btn-export-new">
                                    <i class="fas fa-file-excel"></i> Tạo Excel mới
                                </button>
                            </div>
                        </div>

                        <div class="table-wrapper">
                            <table id="result-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Số HĐ</th>
                                        <th>Ngày</th>
                                        <th>Nhà cung cấp</th>
                                        <th>MST</th>
                                        <th>Mã VT</th>
                                        <th>Tên vật tư</th>
                                        <th>ĐVT</th>
                                        <th>SL</th>
                                        <th>Đơn giá</th>
                                        <th>Thành tiền</th>
                                    </tr>
                                </thead>
                                <tbody id="result-body"></tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </main>
        </div>


        <footer>
            <p>AI Nhập Kho &copy; <?= date('Y') ?> · Powered by Google Gemini</p>
        </footer>
    </div>

    <script src="script.js"></script>
</body>
</html>
