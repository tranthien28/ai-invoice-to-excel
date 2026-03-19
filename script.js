(() => {
    // ── State ──
    let extractedData = [];

    // ── Elements ──
    const dropZone = document.getElementById('drop-zone');
    const fileInput = document.getElementById('file-input');
    const processSection = document.getElementById('process-section');
    const resultSection = document.getElementById('result-section');
    const resultBody = document.getElementById('result-body');
    const resultCount = document.getElementById('result-count');
    const progressBar = document.getElementById('progress-bar');
    const progressText = document.getElementById('progress-text');
    const processStatus = document.getElementById('process-status');
    const fileList = document.getElementById('file-list');

    const serverFileList = document.getElementById('server-file-list');
    const btnExportNew = document.getElementById('btn-export-new');
    const btnExportAppend = document.getElementById('btn-export-append');

    // ── File Management API (Đưa lên đầu để tránh lỗi ReferenceError) ──
    async function loadFiles() {
        try {
            const res = await fetch('api_files.php?action=list');
            const json = await res.json();
            if (json.success) {
                renderServerFiles(json.files);
            }
        } catch (err) {
            console.error(err);
        }
    }

    // ── Init ──
    loadFiles();

    const stageSection = document.getElementById('stage-section');
    const stagedFileList = document.getElementById('staged-file-list');
    const stageCount = document.getElementById('stage-count');
    const btnProcessStaged = document.getElementById('btn-process-staged');

    let selectedServerFile = null;
    let stagedFiles = [];

    renderStagedUI(); // Initial render of staged files

    // ── Drop Zone ──
    dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('drag-over'); });
    dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
    dropZone.addEventListener('drop', e => {
        e.preventDefault();
        dropZone.classList.remove('drag-over');
        addToStage(e.dataTransfer.files);
    });
    fileInput.addEventListener('change', e => addToStage(e.target.files));

    // ── Stage Logic ──
    window.clearStaged = () => {
        stagedFiles = [];
        renderStagedUI();
    };

    window.removeStaged = (index) => {
        stagedFiles.splice(index, 1);
        renderStagedUI();
    };

    btnProcessStaged.addEventListener('click', processStagedFiles);

    function formatSizeStr(bytes) {
        if (bytes === 0) return '0 B';
        const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    function addToStage(files) {
        const fileArray = Array.from(files);
        if (fileArray.length === 0) return;
        stagedFiles = stagedFiles.concat(fileArray);
        renderStagedUI();
        fileInput.value = '';
    }

    function renderStagedUI() {
        if (stagedFiles.length === 0) {
            stageSection.classList.add('hidden');
            return;
        }
        stageSection.classList.remove('hidden');
        stagedFileList.innerHTML = '';
        if (stageCount) stageCount.textContent = stagedFiles.length;

        stagedFiles.forEach((file, idx) => {
            const div = document.createElement('div');
            div.className = 'file-item';
            div.innerHTML = `
                <i class="fas fa-file-${file.name.endsWith('.pdf') ? 'pdf' : 'image'}" style="color:var(--text-muted);flex-shrink:0; margin-right: 8px;"></i>
                <span class="file-name" style="flex:1" title="${file.name}">${file.name}</span>
                <span style="font-size:0.8rem; color:var(--text-muted); margin-right: 15px;">${formatSizeStr(file.size)}</span>
                <button class="btn-icon" style="color:var(--error); padding:4px" onclick="removeStaged(${idx})" title="Bỏ file này"><i class="fas fa-times"></i></button>
            `;
            stagedFileList.appendChild(div);
        });
    }

    // ── Export buttons ──
    btnExportNew.addEventListener('click', () => doExport(''));
    btnExportAppend.addEventListener('click', () => {
        if (!selectedServerFile) {
            showToast('Vui lòng click chọn một file ở danh sách bên phải trước!', 'error');
            return;
        }
        doExport(selectedServerFile);
    });

    // ── Toggle password visibility (unused now, kept for safety) ──
    window.togglePass = () => { };

    // ── Clear results ──
    window.clearResults = () => {
        extractedData = [];
        resultBody.innerHTML = '';
        resultCount.textContent = '0 dòng';
        resultSection.classList.add('hidden');
        processSection.classList.add('hidden');
        progressBar.style.width = '0%';
        fileInput.value = '';
    };

    // ── Handle AI Processing ──
    async function processStagedFiles() {
        if (stagedFiles.length === 0) return;

        // --- CHECK TRÙNG LẶP FILE TRONG RỔ CHỜ ---
        const seen = new Map();
        let hasDuplicate = false;
        const duplicateIndices = new Set();

        stagedFiles.forEach((f, idx) => {
            const key = f.name + '|' + f.size;
            if (seen.has(key)) {
                hasDuplicate = true;
                duplicateIndices.add(idx);
                duplicateIndices.add(seen.get(key));
            } else {
                seen.set(key, idx);
            }
        });

        if (hasDuplicate) {
            const itemNodes = stagedFileList.querySelectorAll('.file-item');
            itemNodes.forEach((node, idx) => {
                if (duplicateIndices.has(idx)) {
                    node.style.border = '2px solid var(--error)';
                    node.style.background = 'rgba(239, 68, 68, 0.1)';
                } else {
                    node.style.border = '';
                    node.style.background = '';
                }
            });
            alert('Cảnh báo: Có file ảnh đang bị Up trùng lặp (Viền đỏ). Vui lòng kiểm tra và nhấp "HỦY" (X) bỏ file dư thừa để tránh AI đọc đúp!');
            return;
        }

        const fileArray = [...stagedFiles];

        // Dọn sạch khu vực chờ
        stagedFiles = [];
        renderStagedUI();

        processSection.classList.remove('hidden');
        fileList.innerHTML = '';
        progressBar.style.width = '0%';
        progressText.textContent = `0 / ${fileArray.length}`;
        processStatus.textContent = 'Đang xử lý...';
        processStatus.className = 'status-badge processing';

        let completed = 0;

        for (let i = 0; i < fileArray.length; i++) {
            const file = fileArray[i];
            const itemEl = addFileItem(file.name);

            try {
                const formData = new FormData();
                formData.append('file', file);
                // Đọc lại nếu user tick "Đọc lại"
                const forceRefresh = document.getElementById('chk-force-refresh');
                if (forceRefresh && forceRefresh.checked) {
                    formData.append('force_refresh', '1');
                }

                const res = await fetch('process.php', { method: 'POST', body: formData });
                const json = await res.json();

                if (json.success && json.data) {
                    const newData = json.data;
                    const cacheNote = json.cached ? ' [Lấy từ Cache ⚡]' : '';

                    // --- GOM HÓA ĐƠN TRÙNG MÃ SỐ ---
                    let existingIdx = -1;
                    if (newData.so_hoa_don && newData.so_hoa_don !== 'null' && newData.so_hoa_don !== '') {
                        existingIdx = extractedData.findIndex(hd => hd.so_hoa_don === newData.so_hoa_don);
                    }

                    if (existingIdx !== -1) {
                        // Nếu đã có Hóa đơn này rồi -> Nối tiếp hàng hóa vào dòng cũ, không đẻ thêm
                        const oldItemCount = extractedData[existingIdx].danh_sach_hang_hoa ? extractedData[existingIdx].danh_sach_hang_hoa.length : 0;
                        const newItemCount = newData.danh_sach_hang_hoa ? newData.danh_sach_hang_hoa.length : 0;
                        extractedData[existingIdx].danh_sach_hang_hoa = (extractedData[existingIdx].danh_sach_hang_hoa || []).concat(newData.danh_sach_hang_hoa || []);
                        setFileStatus(itemEl, 'success', `✓ Trùng mã số. Đã gom chung ${newItemCount} sản phẩm vào Hóa Đơn số ${newData.so_hoa_don}${cacheNote}`);
                    } else {
                        // Thêm mới
                        extractedData.push(newData);
                        setFileStatus(itemEl, 'success', `✓ Đọc được ${newData.danh_sach_hang_hoa?.length || 0} mặt hàng mới${cacheNote}`);
                    }

                    renderTable();
                } else {
                    setFileStatus(itemEl, 'error', '✗ ' + (json.error || 'Lỗi không xác định'));
                    console.error('process.php error:', json);
                }
            } catch (err) {
                setFileStatus(itemEl, 'error', '✗ Lỗi kết nối mạng');
                console.error(err);
            }

            completed++;
            const pct = Math.round((completed / fileArray.length) * 100);
            progressBar.style.width = pct + '%';
            progressText.textContent = `${completed} / ${fileArray.length}`;
        }

        processStatus.textContent = 'Hoàn tất!';
        processStatus.className = 'status-badge done';

        if (extractedData.length > 0) {
            resultSection.classList.remove('hidden');
            resultSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        // Reset file input so same files can be re-selected
        fileInput.value = '';
    }

    // ── File list UI helpers ──
    function addFileItem(name) {
        const div = document.createElement('div');
        div.className = 'file-item';
        div.innerHTML = `
            <i class="fas fa-file-${name.endsWith('.pdf') ? 'pdf' : 'image'}" style="color:var(--text-muted);flex-shrink:0"></i>
            <span class="file-name" title="${name}">${name}</span>
            <span class="file-status processing">Đang xử lý...</span>
        `;
        fileList.appendChild(div);
        return div;
    }

    function setFileStatus(el, type, text) {
        const s = el.querySelector('.file-status');
        s.textContent = text;
        s.className = 'file-status ' + type;
    }

    // ── Render table ──
    function renderTable() {
        resultBody.innerHTML = '';
        let stt = 1;
        let totalRows = 0;

        extractedData.forEach(inv => {
            const items = inv.danh_sach_hang_hoa || [];
            items.forEach(item => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${stt++}</td>
                    <td>${esc_html(inv.so_hoa_don)}</td>
                    <td>${esc_html(inv.ngay_thang)}</td>
                    <td title="${esc_attr(inv.ten_ncc)}">${esc_html(inv.ten_ncc)}</td>
                    <td>${esc_html(inv.ma_so_thue)}</td>
                    <td>${esc_html(item.ma_vt)}</td>
                    <td title="${esc_attr(item.ten_vat_tu)}">${esc_html(item.ten_vat_tu)}</td>
                    <td>${esc_html(item.don_vi)}</td>
                    <td>${fmt(item.so_luong)}</td>
                    <td>${fmt(item.don_gia_nhap)}</td>
                    <td>${fmt(item.thanh_tien)}</td>
                `;
                resultBody.appendChild(tr);
                totalRows++;
            });
        });

        resultCount.textContent = totalRows + ' dòng';
    }

    // ── Export Excel ──
    async function doExport(targetFile) {
        if (extractedData.length === 0) { showToast('Chưa có dữ liệu. Vui lòng tải hóa đơn trước.', 'error'); return; }

        const btn = targetFile === '' ? btnExportNew : btnExportAppend;
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang xuất...';

        try {
            const formData = new FormData();
            formData.append('data', JSON.stringify(extractedData));
            if (targetFile) {
                formData.append('target_file', targetFile);
            }

            const res = await fetch('export.php', { method: 'POST', body: formData });

            let json;
            try {
                json = await res.json();
            } catch (parseErr) {
                const text = await res.text();
                console.error("Lỗi parse JSON. Server trả về:", text);
                showToast('Lỗi máy chủ (xem Console)', 'error');
                return;
            }

            if (json.success) {
                let msg = json.is_appended ? `✓ Đã ghi nối tiếp ${json.rows_written} dòng vào ${json.filename}!` : `✓ Đã tạo mới file và điền ${json.rows_written} dòng!`;
                showToast(msg);
            } else {
                showToast('✗ ' + (json.error || 'Lỗi xuất file'), 'error');
                console.error(json);
            }
        } catch (err) {
            showToast('✗ Lỗi mạng hoặc máy chủ', 'error');
            console.error(err);
        } finally {
            btn.disabled = !!(targetFile && !selectedServerFile); // Re-disable auto-append if needed
            btn.innerHTML = originalText;
            loadFiles(); // Reload file list
        }
    }

    // ── File actions ──

    window.selectFile = async (filename) => {
        selectedServerFile = filename;
        btnExportAppend.disabled = false;

        // Cập nhật UI active state
        document.querySelectorAll('.server-file-item').forEach(el => el.classList.remove('active'));
        const el = document.getElementById('sfile-' + filename.replace(/\./g, '_'));
        if (el) el.classList.add('active');

        // Hiển thị khung xem trước (Preview)
        const previewSection = document.getElementById('file-preview-section');
        const previewFilename = document.getElementById('preview-filename');
        const previewContent = document.getElementById('preview-content');

        previewSection.classList.remove('hidden');
        previewFilename.textContent = filename;
        previewContent.innerHTML = '<div style="text-align: center; color: var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Đang tải thông tin...</div>';

        try {
            const res = await fetch(`api_files.php?action=read_preview&filename=${encodeURIComponent(filename)}`);
            const json = await res.json();

            if (json.success) {
                let html = `
                    <div style="display: flex; gap: 15px; margin-bottom: 10px; background: rgba(0,0,0,0.2); padding: 10px; border-radius: 8px;">
                        <div><strong style="color:var(--text-muted)">Tổng số dòng Nhập:</strong> <span style="font-weight:bold; color:var(--text)">${json.summary.so_dong}</span> dòng</div>
                        <div><strong style="color:var(--text-muted)">Tổng Tiền:</strong> <span style="color:var(--success); font-weight:bold">${json.summary.tong_tien}</span></div>
                        <div style="margin-left:auto"><a href="uploads/${encodeURIComponent(filename)}" class="btn-secondary" style="font-size: 0.75rem; padding: 4px 10px;" download><i class="fas fa-download"></i> Tải xuống file</a></div>
                    </div>
                `;

                if (json.recent_items && json.recent_items.length > 0) {
                    html += `<div style="color:var(--text-muted); font-size: 0.8rem; margin-bottom: 5px;">Thống kê vật tư được nhập gần nhất ${json.summary.nhuc_nho}</div>`;
                    html += `<div class="table-wrapper"><table style="font-size:0.8rem">
                        <thead><tr><th>Số HĐ</th><th>Ngày</th><th>Nhà Cung Cấp</th><th>MST</th><th>Mã VT</th><th>Tên Vật Tư</th><th>ĐVT</th><th>SL</th><th>Đơn Giá</th><th>Thành tiền</th></tr></thead><tbody>`;

                    json.recent_items.forEach(it => {
                        html += `<tr>
                            <td>${esc_html(it.so_hd)}</td>
                            <td>${esc_html(it.ngay)}</td>
                            <td>${esc_html(it.ncc)}</td>
                            <td>${esc_html(it.mst)}</td>
                            <td>${esc_html(it.ma_vt)}</td>
                            <td>${esc_html(it.ten_vt)}</td>
                            <td>${esc_html(it.dvt)}</td>
                            <td style="text-align:right">${fmt(it.sl)}</td>
                            <td style="text-align:right">${fmt(it.don_gia)}</td>
                            <td style="text-align:right">${fmt(it.thanh_tien)}</td>
                        </tr>`;
                    });
                    html += `</tbody></table></div>`;
                } else {
                    html += `<div style="color:var(--text-muted); font-style: italic;">File chưa có dữ liệu ở Sheet Nhập</div>`;
                }

                previewContent.innerHTML = html;
            } else {
                previewContent.innerHTML = `<div style="color: var(--error);"><i class="fas fa-exclamation-triangle"></i> ${json.error}</div>`;
            }
        } catch (err) {
            previewContent.innerHTML = `<div style="color: var(--error);"><i class="fas fa-exclamation-triangle"></i> Lỗi kết nối máy chủ</div>`;
        }
    };

    window.deleteFile = async (e, filename) => {
        e.stopPropagation(); // Không kích hoạt click select file
        if (!confirm(`Bạn muốn đưa file ${filename} vào thùng rác? Dữ liệu sẽ mất vĩnh viễn.`)) return;
        try {
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('filename', filename);
            const res = await fetch('api_files.php', { method: 'POST', body: fd });
            const json = await res.json();
            if (json.success) {
                showToast(`Đã xóa ${filename}`);
                if (selectedServerFile === filename) {
                    selectedServerFile = null;
                    btnExportAppend.disabled = true;
                    document.getElementById('file-preview-section').classList.add('hidden');
                }
                loadFiles();
            } else {
                showToast(json.error || 'Lỗi xóa file', 'error');
            }
        } catch (err) {
            showToast('Lỗi kết nối mạng', 'error');
        }
    };

    function renderServerFiles(files) {
        serverFileList.innerHTML = '';

        // Kiểm tra xem file đang chọn có còn tồn tại không
        if (selectedServerFile && !files.find(f => f.name === selectedServerFile)) {
            selectedServerFile = null;
            btnExportAppend.disabled = true;
        }

        if (files.length === 0) {
            serverFileList.innerHTML = '<div style="text-align:center; padding:1.5rem; color:var(--text-muted); font-size: 0.9rem;">Chưa có dữ liệu<br><small>Hãy bấm Tạo Excel mới trước</small></div>';
            return;
        }

        const formatSize = (bytes) => {
            if (bytes === 0) return '0 B';
            const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        };

        files.forEach(f => {
            // Add to File list Sidebar
            const div = document.createElement('div');
            const idSafe = 'sfile-' + f.name.replace(/\./g, '_');
            const isActive = selectedServerFile === f.name ? ' active' : '';
            div.className = 'server-file-item file-item' + isActive;
            div.id = idSafe;
            div.setAttribute('onclick', `selectFile('${f.name}')`);
            div.style.cursor = 'pointer';

            div.innerHTML = `
                <i class="fas fa-file-excel" style="color:#10b981;flex-shrink:0; font-size: 1.25rem;"></i>
                <div class="file-name" style="flex:1; margin-left:8px;" title="${f.name}">
                    <div style="font-weight: 600; font-size: 0.88rem; color: var(--text)">${f.name}</div>
                    <div style="font-size: 0.72rem; color:var(--text-muted); display:flex; justify-content:space-between; margin-top:4px;">
                        <span><i class="far fa-clock"></i> ${new Date(f.time * 1000).toLocaleString('vi-VN')}</span>
                        <span style="color:var(--primary-light); background: rgba(99,102,241,0.12); padding: 1px 5px; border-radius: 4px;">${formatSize(f.size)}</span>
                    </div>
                </div>
                <div style="display:flex; flex-direction:column; gap:5px; margin-left: 5px;">
                    <button class="btn-icon" style="color:var(--primary-light); padding:2px" onclick="event.stopPropagation(); window.location.href='${f.url}'" title="Tải xuống"><i class="fas fa-download"></i></button>
                    <button class="btn-icon" style="color:#ef4444; padding:2px" onclick="deleteFile(event, '${f.name}')" title="Xóa file"><i class="fas fa-trash"></i></button>
                </div>
            `;
            serverFileList.appendChild(div);
        });
    }

    // ── Helpers ──
    function esc_html(v) {
        if (v === null || v === undefined || v === '') return '<span style="color:var(--text-muted)">—</span>';
        return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function esc_attr(v) {
        if (v === null || v === undefined || v === '') return 'Không có';
        return String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function fmt(v) {
        if (v === null || v === undefined || v === '') return '<span style="color:var(--text-muted)">—</span>';
        const n = parseFloat(v);
        if (isNaN(n)) return esc_html(v);
        return n.toLocaleString('vi-VN');
    }

    function showToast(msg, type = 'success') {
        const t = document.createElement('div');
        t.style.cssText = `
            position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999;
            background:${type === 'error' ? '#ef4444' : '#10b981'};
            color:#fff; padding:0.75rem 1.25rem; border-radius:12px;
            font-size:0.875rem; font-weight:600; box-shadow:0 8px 24px rgba(0,0,0,0.4);
            transform:translateY(20px); opacity:0; transition:all 0.3s;
        `;
        t.textContent = msg;
        document.body.appendChild(t);
        requestAnimationFrame(() => {
            t.style.transform = 'translateY(0)';
            t.style.opacity = '1';
        });
        setTimeout(() => {
            t.style.opacity = '0';
            t.style.transform = 'translateY(20px)';
            setTimeout(() => t.remove(), 300);
        }, 4000);
    }

})();
