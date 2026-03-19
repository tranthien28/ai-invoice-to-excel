(() => {
    const materialsBody = document.getElementById('materials-body');
    const searchInput = document.getElementById('search-material');
    const materialCount = document.getElementById('material-count');

    let allMaterials = [];

    async function loadMaterials() {
        materialsBody.innerHTML = '<tr><td colspan="4" style="text-align:center; padding: 20px;"><i class="fas fa-spinner fa-spin"></i> Đang tải dữ liệu...</td></tr>';
        try {
            const res = await fetch('api_materials.php?action=get');
            const json = await res.json();
            if (json.success) {
                allMaterials = json.data;
                materialsBody.innerHTML = '';
                renderMaterials();
            } else {
                materialsBody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--error); padding: 20px;">Lỗi đọc danh sách vật tư</td></tr>';
            }
        } catch (e) {
            materialsBody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--error); padding: 20px;">Lỗi kết nối máy chủ</td></tr>';
        }
    }

    function renderMaterials(filterQuery = '') {
        const q = filterQuery.toLowerCase().trim();

        // Lần đầu tải chưa có thẻ tr nào thì mới gen
        if (materialsBody.querySelectorAll('tr:not(.empty-row)').length === 0 && allMaterials.length > 0) {
            materialsBody.innerHTML = '';
            const frag = document.createDocumentFragment();
            allMaterials.forEach(item => {
                const tr = createRowNode(item.ma_vt, item.ten_vt, item.dvt);
                frag.appendChild(tr);
            });
            materialsBody.appendChild(frag);
        }

        // Ẩn / Hiện Dòng (Không xóa Element để giữ state DOM)
        const rows = materialsBody.querySelectorAll('tr:not(.empty-row)');
        let visibleCount = 0;

        rows.forEach(tr => {
            const inMa = tr.querySelector('.mat-ma');
            const inTen = tr.querySelector('.mat-ten');
            const inDvt = tr.querySelector('.mat-dvt');

            if (!inMa || !inTen) return;

            const ma = (inMa.value || '').toLowerCase();
            const ten = (inTen.value || '').toLowerCase();

            if (q === '' || ma.includes(q) || ten.includes(q)) {
                tr.style.display = '';
                visibleCount++;
            } else {
                tr.style.display = 'none';
            }
        });

        // Xử lý dòng thông báo rỗng
        let emptyRow = materialsBody.querySelector('.empty-row');
        if (visibleCount === 0) {
            if (!emptyRow) {
                materialsBody.insertAdjacentHTML('beforeend', '<tr class="empty-row"><td colspan="4" style="text-align:center; padding: 20px; color: var(--text-muted); font-style: italic;">Không có dữ liệu phù hợp</td></tr>');
            } else {
                emptyRow.style.display = '';
            }
        } else {
            if (emptyRow) emptyRow.style.display = 'none';
        }

        if (materialCount) materialCount.textContent = visibleCount;
    }

    function createRowNode(ma_vt, ten_vt, dvt) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td style="padding: 4px 8px;"><input type="text" class="mat-ma" value="${esc_attr(ma_vt)}" placeholder="Mã VT..." style="width:100%; border:1px solid var(--border); background:rgba(255,255,255,0.05); color:var(--text); padding:5px 8px; border-radius:6px; font-weight: 500;"></td>
            <td style="padding: 4px 8px;"><input type="text" class="mat-ten" value="${esc_attr(ten_vt)}" placeholder="Tên vật tư chi tiết..." style="width:100%; border:1px solid var(--border); background:rgba(255,255,255,0.05); color:var(--text); padding:5px 8px; border-radius:6px;"></td>
            <td style="padding: 4px 8px;"><input type="text" class="mat-dvt" value="${esc_attr(dvt)}" placeholder="ĐVT" style="width:100%; border:1px solid var(--border); background:rgba(255,255,255,0.05); color:var(--text); padding:5px 8px; border-radius:6px;"></td>
            <td style="text-align:center; padding: 4px 8px;"><button class="btn-icon" style="color:var(--error); padding: 4px 6px; border-radius: 4px; background: rgba(239, 68, 68, 0.1);" onclick="this.closest('tr').remove(); window.updateMaterialCountUI();" title="Xóa"><i class="fas fa-trash"></i></button></td>
        `;
        return tr;
    }

    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            renderMaterials(e.target.value);
        });
    }

    window.addMaterialRow = (ma_vt = '', ten_vt = '', dvt = '') => {
        // Luôn luôn thêm vào cuối của danh sách hoặc đầu tùy ý
        materialsBody.insertBefore(createRowNode(ma_vt, ten_vt, dvt), materialsBody.firstChild);
        window.updateMaterialCountUI();
    };

    window.updateMaterialCountUI = () => {
        if (materialCount) {
            // Chỉ đếm những dòng đang không bị ẩn (trừ dòng empty-row)
            let count = 0;
            const rows = materialsBody.querySelectorAll('tr:not(.empty-row)');
            rows.forEach(tr => {
                if (tr.style.display !== 'none') count++;
            });
            materialCount.textContent = count;
        }
    };

    window.saveMaterials = async () => {
        // Lấy tất cả Row (Kể cả bị ẩn bởi tìm kiếm)
        // Vì giờ ta xài style="display:none" chứ ko xóa element nên Data an toàn 100%

        const rows = materialsBody.querySelectorAll('tr');
        const data = [];
        let hasError = false;

        rows.forEach(tr => {
            if (tr.querySelector('.mat-ma') == null) return; // Ignore skeleton TRs

            const ma = tr.querySelector('.mat-ma').value.trim();
            const ten = tr.querySelector('.mat-ten').value.trim();
            const dv = tr.querySelector('.mat-dvt').value.trim();

            if (ma || ten) {
                // Cho phép lưu ngay cả khi khuyết Mã hoặc khuyết Tên (Miễn là có 1 trong 2)
                data.push({ ma_vt: ma, ten_vt: ten, dvt: dv });
            }
        });

        // Bỏ qua cảnh báo bắt điền đủ Mã & Tên nếu user muốn lưu khuyết
        // if (hasError) { ... }

        const btnSave = document.querySelector('button[onclick="saveMaterials()"]');
        if (btnSave) btnSave.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang lưu...';

        try {
            const fd = new FormData();
            fd.append('action', 'save');
            fd.append('data', JSON.stringify(data));

            const res = await fetch('api_materials.php', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.success) {
                allMaterials = data; // Cập nhật lại cache state
                showToast('Đã Lưu Danh Mục Thành Công!', 'success');
            } else {
                showToast(json.error || 'Lỗi khi lưu vật tư', 'error');
            }
        } catch (e) {
            showToast('Lỗi kết nối khi lưu', 'error');
        } finally {
            if (btnSave) btnSave.innerHTML = '<i class="fas fa-save"></i> Lưu Thay Đổi';
        }
    };

    // Helper functions
    function esc_attr(v) {
        if (!v) return '';
        return String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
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
        t.innerHTML = msg;
        document.body.appendChild(t);
        requestAnimationFrame(() => {
            t.style.transform = 'translateY(0)';
            t.style.opacity = '1';
        });
        setTimeout(() => {
            t.style.opacity = '0';
            t.style.transform = 'translateY(20px)';
            setTimeout(() => t.remove(), 300);
        }, 3000);
    }

    // ── XỬ LÝ NHẬP HÀNG LOẠT (BULK IMPORT) ──
    const modal = document.getElementById('bulk-import-modal');
    const textarea = document.getElementById('bulk-import-textarea');

    window.openBulkImportModal = () => {
        modal.classList.remove('hidden');
        textarea.value = '';
        setTimeout(() => textarea.focus(), 100);
    };

    window.closeBulkImportModal = () => {
        modal.classList.add('hidden');
    };

    window.processBulkImport = () => {
        const text = textarea.value.trim();
        if (!text) {
            alert('Vui lòng dán dữ liệu vào ô trống!');
            return;
        }

        // Phân tích dữ liệu theo chuẩn CSV/TSV có hỗ trợ chuỗi trong ngoặc kép chứa xuống dòng
        const parsedRows = parseExcelTSV(text);
        let insertedCount = 0;

        // Tạo Fragment để render nhanh nhiều dòng
        const frag = document.createDocumentFragment();

        parsedRows.forEach(row => {
            const ma = row[0] ? row[0].trim() : '';
            const ten = row[1] ? row[1].trim() : '';
            const dvt = row[2] ? row[2].trim() : '';

            // Chỉ thêm nếu dòng đó có ít nhất Mã Hoặc Tên
            if (ma || ten) {
                frag.appendChild(createRowNode(ma, ten, dvt));
                insertedCount++;
            }
        });

        if (insertedCount > 0) {
            // Chèn lên đầu bảng
            materialsBody.insertBefore(frag, materialsBody.firstChild);
            window.updateMaterialCountUI();

            showToast(`Đã dán thành công ${insertedCount} dòng! Nhớ ấn LƯU THAY ĐỔI.`);
            closeBulkImportModal();

            // Auto check duplicates after paste
            setTimeout(() => {
                const hasDup = window.findDuplicateRows(true);
                if (hasDup) {
                    alert(`Đã dán xong! TUY NHIÊN hệ thống phát hiện có MÃ VẬT TƯ BỊ TRÙNG LẶP.\n\nCác ô trùng mã đã được Tô Đỏ, hãy cuộn xem và xóa bớt đi nhé!`);
                }
            }, 300);
        } else {
            alert('Không tìm thấy dữ liệu hợp lệ (Cần có mã hoặc tên, phân cách bằng tab).');
        }
    };

    // Hàm Parser TSV/CSV do Excel sinh ra (xử lý chuỗi được bọc ngoặc kép chứa \n)
    function parseExcelTSV(tsv) {
        let rows = [];
        let r = 0; // Row index
        let c = 0; // Col index
        let inQuote = false;

        // Khởi tạo mảng rỗng
        rows[r] = [];
        rows[r][c] = "";

        for (let i = 0; i < tsv.length; i++) {
            let char = tsv[i];
            let nextChar = tsv[i + 1];

            if (!inQuote) {
                // Đang bên ngoài Quote
                // QUAN TRỌNG: Chỉ bắt đầu Quote mode nếu Dấu Ngoáy Kép đó NẰM Ở VỊ TRÍ ĐẦU TIÊN CỦA Ô.
                // Tránh lỗi nuốt hàng trăm dòng do gõ: Lưỡi cắt 1/2" hoặc Lưỡi cắt "A"
                if (char === '"' && rows[r][c] === "") {
                    inQuote = true; // Bắt đầu quote wrap
                } else if (char === '\t') {
                    // Chuyển sang cột tiếp theo
                    c++;
                    rows[r][c] = "";
                } else if (char === '\r' || char === '\n') {
                    // Chuyển sang dòng mới
                    if (char === '\r' && nextChar === '\n') {
                        i++; // Bỏ qua \n nếu là CRLF
                    }
                    if (i < tsv.length - 1) { // Nếu chưa kết thúc chuỗi
                        r++;
                        c = 0;
                        rows[r] = [];
                        rows[r][c] = "";
                    }
                } else {
                    // Ký tự bình thường
                    rows[r][c] += char;
                }
            } else {
                // Đang bên trong Quote
                if (char === '"') {
                    if (nextChar === '"') {
                        // Double Quote lặp lại "" -> Excel escape -> in 1 quote
                        rows[r][c] += '"';
                        i++; // Bỏ qua chữ kế
                    } else {
                        // Đóng ngoặc kép
                        inQuote = false;
                    }
                } else {
                    // Ký tự bình thường gài trong Quote (KỂ CẢ XUỐNG DÒNG \n vẫn cho bào)
                    rows[r][c] += char;
                }
            }
        }

        // Cleanup nếu người dùng paste nội dung từ màn hình khác sang bị dính Space chứ k dính Tab
        if (rows.length > 0 && rows[0].length === 1 && rows[0][0].indexOf('\t') === -1) {
            // Thử chẻ bằng khoảng trắng kép
            rows = rows.map(rowLine => {
                if (rowLine.length === 1 && rowLine[0]) {
                    return rowLine[0].split(/ {2,}/);
                }
                return rowLine;
            });
        }

        // Lọc bỏ dòng trống đuôi
        let finalRows = rows.filter(r => r.join('').trim() !== '');

        return finalRows;
    }

    // ── XỬ LÝ TÌM TRÙNG LẶP ──
    window.findDuplicateRows = (silent = false) => {
        // Xóa search filter nếu đang tìm để có cái nhìn toàn cảnh
        if (searchInput.value.trim() !== '') {
            searchInput.value = '';
            renderMaterials('');
        }

        const rows = materialsBody.querySelectorAll('tr');
        const codeMap = new Map();

        // Đếm lại toàn bộ
        rows.forEach(tr => {
            const input = tr.querySelector('.mat-ma');
            if (input) {
                const ma = input.value.trim().toLowerCase();
                if (ma) codeMap.set(ma, (codeMap.get(ma) || 0) + 1);

                // Trả viền về gốc
                input.style.borderColor = 'var(--border)';
                input.style.backgroundColor = 'rgba(255,255,255,0.05)';
            }
        });

        let duplicateCount = 0;
        let firstDupRow = null;

        rows.forEach(tr => {
            const input = tr.querySelector('.mat-ma');
            if (input) {
                const ma = input.value.trim().toLowerCase();
                if (ma && codeMap.get(ma) > 1) {
                    input.style.borderColor = 'var(--error)';
                    input.style.backgroundColor = 'rgba(239, 68, 68, 0.1)';
                    duplicateCount++;
                    if (!firstDupRow) firstDupRow = tr;
                }
            }
        });

        if (duplicateCount > 0) {
            if (firstDupRow) firstDupRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (!silent) {
                alert(`Cảnh báo: Phát hiện ${duplicateCount} dòng (tính cả gốc và bản sao) đang CÓ CÙNG MÃ VẬT TƯ.\n\nHệ thống đã Bôi Đỏ các ô Mã bị trùng. Bạn hãy kéo xem và ấn nút Thùng Rác để xóa gọn nhé!`);
            }
            return true;
        } else {
            if (!silent) {
                alert('Tốt lắm! Danh mục hiện tại hoàn toàn Sạch, KHÔNG có Mã Vật Tư nào bị trùng.');
            }
            return false;
        }
    };

    // Init load
    loadMaterials();
})();
