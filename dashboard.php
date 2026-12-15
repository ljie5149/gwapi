<?php
    include_once('common/entry.php');
    global $g_root_url, $g_is_online, $g_online_zhtw, $g_backend_title, $g_supperuser_all;

    // 先確認已登入（未登入會被導回首頁，不會產生 SSO Token）
    uiLocationPage();

    // 登入資訊改由伺服器端 session 取得（cookie 可被使用者偽造，不再採用）
    $login     = sec_get_login();
    $username  = $login['acc_name']  ?? "";
    $userrole  = $login['user_role'] ?? "";
    $acc_id    = $login['acc_id']    ?? "";
    $member_id = $acc_id;

    // 取得 SSO Token (優先使用 Cookie，若無則呼叫 getGoldenKey())
    $sso_token = $_COOKIE['sso_token'] ?? (function_exists('getGoldenKey') ? getGoldenKey() : "");

    uiLocationPage();
    $cloud_url = ($g_is_online) ? "online_cloud.php" : "offline_cloud.php";
    $cloud_url = "online_cloud.php";
    $org_str = "";
    if ($userrole == "superuser") {
        if ($g_supperuser_all) {
            $org_str = '<span class="separator">|</span>
                        <a href="org_management.php" style="font-weight: bold;">機構管理</a>';
        }
    }
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>資料管理 - <?= htmlspecialchars($g_backend_title); ?></title>
    <link href="./css/dashboard.css" rel="stylesheet">
    <!-- Flatpickr CSS -->
    <link rel="stylesheet" href="./css/flatpickr.min.css">
</head>
<body>

    <!-- 頂部導航列 -->
    <header class="navbar">
        <nav class="nav-links"><span><?= htmlspecialchars($g_online_zhtw) ?></span>
            <a href="dashboard.php" style="font-weight: bold;">資料管理</a>
            <span class="separator">|</span>
            <a href="device_list.php">設備序號清單</a>
            <span class="separator">|</span>
            <a href="<?= htmlspecialchars($cloud_url); ?>">離線/雲端管理</a>
            <?= $org_str; ?>
        </nav>
        <div class="user-info">
            <span>登入者：<?php echo htmlspecialchars($username); ?></span>
            <!-- 觸發登出 Modal 對話框 -->
            <button type="button" id="openLogoutModal" class="logout-btn">登出</button>
        </div>
    </header>

    <main class="main-container">
        <h1 class="page-title">資料管理</h1>

        <!-- 頁籤按鈕 -->
        <div class="tabs">
            <button class="tab-btn active" id="btnRaw">原始資料</button>
            <button class="tab-btn inactive" id="btnCommon">共通格式</button>
        </div>

        <!-- 篩選列 -->
        <div class="filter-bar">
            <span class="filter-label">日期範圍</span>
            <div class="date-input-container">
                <input type="text" id="dateRangeInput" placeholder="請選擇起迄日期" readonly>
            </div>

            <span class="filter-label" style="margin-left: 15px;">量測設備</span>
            <div class="select-container">
                <!-- 量測設備動態選單 (由 JTG_devselection API 載入) -->
                <select id="deviceSelect">
                    <option value="">載入中...</option>
                </select>
            </div>

            <button class="action-btn btn-download" id="btnDownload">下載</button>
            <button class="action-btn btn-delete" id="btnDelete">刪除</button>
        </div>

        <!-- 通用搜尋列 -->
        <div class="search-bar" id="searchRow" style="display: flex;">
            <span class="filter-label">搜尋</span>
            <input type="text" id="searchInput" class="search-input" placeholder="請輸入檔案名稱關鍵字...">
        </div>

        <!-- 資料表格容器 -->
        <div class="table-card">
            <!-- 1. 原始資料表格 -->
            <div id="rawTable">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="checkbox-col"><input type="checkbox" class="select-all"></th>
                            <th>檔案日期</th>
                            <th>量測設備</th>
                            <th>檔案名稱</th>
                            <th>檔案大小</th>
                        </tr>
                    </thead>
                    <tbody id="rawTableBody">
                        <tr><td colspan="5" class="no-data">資料載入中...</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- 2. 共通格式表格 -->
            <div id="commonTable" style="display: none;">
                <table class="data-table">
                    <thead id="commonTableHead">
                        <tr>
                            <th class="checkbox-col"><input type="checkbox" class="select-all"></th>
                            <th>檔案日期</th>
                            <th>量測設備</th>
                            <th>檔案名稱</th>
                            <th>檔案大小</th>
                        </tr>
                    </thead>
                    <tbody id="commonTableBody">
                        <tr><td colspan="9" class="no-data">資料載入中...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- 分頁區塊 -->
    <footer class="pagination" id="pagination"></footer>

    <!-- 下載確認 Modal 對話方塊 -->
    <div class="modal-overlay" id="downloadModal" style="display: none;">
        <div class="modal-container">
            <div class="modal-close" id="closeDownloadModal">X</div>
            <h2 class="modal-title">資料匯出與下載</h2>
            <p class="modal-desc" id="downloadModalDesc">請確認下載資料筆數與格式。</p>

            <div class="modal-btn-group">
                <button type="button" class="btn-modal-cancel" id="cancelDownloadBtn">取消</button>
                <button type="button" class="btn-modal-confirm-download" id="confirmDownloadBtn">確定下載</button>
            </div>
        </div>
    </div>

    <!-- 刪除確認 Modal 對話方塊 -->
    <div class="modal-overlay" id="deleteModal" style="display: none;">
        <div class="modal-container">
            <div class="modal-close" id="closeDeleteModal">X</div>
            <h2 class="modal-title">資料刪除確認</h2>
            <p class="modal-desc" id="deleteModalDesc">確定要刪除選取的資料嗎？</p>
            <div class="modal-btn-group">
                <button type="button" class="btn-modal-cancel" id="cancelDeleteBtn">取消</button>
                <button type="button" class="btn-modal-confirm-delete" id="confirmDeleteBtn">確定刪除</button>
            </div>
        </div>
    </div>

    <!-- 登出確認 Modal 對話方塊 -->
    <div class="modal-overlay" id="logoutModal" style="display: none;">
        <div class="modal-container">
            <div class="modal-close" id="closeLogoutModal">X</div>
            <h2 class="modal-title">系統登出</h2>
            <p class="modal-desc">確定要登出目前帳號嗎？</p>
            <div class="modal-btn-group">
                <button type="button" class="btn-modal-cancel" id="cancelLogoutBtn">取消</button>
                <a href="logout.php" class="btn-modal-confirm-logout">確定登出</a>
            </div>
        </div>
    </div>

    <!-- Flatpickr JS 與 繁體中文語系包 -->
    <script src="./js/flatpickr.js"></script>
    <script src="./js/flatpickr.zh-tw.js"></script>
    <script src="./js/jszip/jszip.min.js"></script>
    <script src="./js/FileSaver/FileSaver.min.js"></script>

    <script>
        const DEV_API_URL = '<?= $g_root_url ?>api/JTG_devselection.php';
        const MEASURE_API_URL = '<?= $g_root_url ?>api/JTG_measure.php';
        const SSO_TOKEN = '<?= htmlspecialchars($sso_token); ?>';

        let currentMeasureData = []; 
        let filterMeasureData = []; 
        let debounceTimer = null;
        let pendingDeleteIds = [];
        // 跨分頁保留的勾選項目 (存 id 字串)；重新查詢、切換頁籤時清空
        const selectedIds = new Set();
        let pendingDownloadData = []; 
        let curTab = "Raw";
        
        // 分頁相關變數
        let currentPage = 1;        // 當前頁碼
        const PAGE_SIZE = 10;       // 每頁顯示 10 筆
        const PAGE_SELECT_THRESHOLD = 100;  // 資料超過此筆數時，分頁區加上頁碼選單並精簡頁碼

        const btnRaw = document.getElementById('btnRaw');
        const btnCommon = document.getElementById('btnCommon');
        const rawTable = document.getElementById('rawTable');
        const commonTable = document.getElementById('commonTable');
        const searchInput = document.getElementById('searchInput');

        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
        }

        function formatFileSize(bytes) {
            if (!bytes || bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        // =========================================================
        // 1. 動態載入量測設備選單 (JTG_devselection API)
        // =========================================================
        async function loadDeviceOptions() {
            const selectElem = document.getElementById('deviceSelect');
            try {
                const params = new URLSearchParams();
                params.append('sso_token', SSO_TOKEN);
                params.append('get_all', '1');

                const response = await fetch(`${DEV_API_URL}?${params.toString()}`, { method: 'GET' });
                const res = await response.json();

                let deviceList = [];
                if (res.status === 'true' && res.data && Array.isArray(res.data)) {
                    deviceList = res.data;
                }

                let optionsHtml = '<option value="">全部設備</option>';
                if (deviceList.length > 0) {
                    optionsHtml += deviceList.map(dev => `
                        <option value="${escapeHtml(dev.device_type)}" data-name="${escapeHtml(dev.device_name)}">
                            ${escapeHtml(dev.device_name)}
                        </option>
                    `).join('');
                }
                selectElem.innerHTML = optionsHtml;
            } catch (err) {
                console.error('載入量測設備選單失敗:', err);
                selectElem.innerHTML = '<option value="">載入失敗</option>';
            }
        }

        // =========================================================
        // 2. 取得健檢量測資料 (JTG_measure API - GET)
        // =========================================================
        async function fetchMeasureData() {
            const rawTbody = document.getElementById('rawTableBody');
            const commonTbody = document.getElementById('commonTableBody');
            rawTbody.innerHTML = '<tr><td colspan="5" class="no-data">資料載入中...</td></tr>';
            commonTbody.innerHTML = '<tr><td colspan="9" class="no-data">資料載入中...</td></tr>';
            
            clearSelections();

            const dateRangeVal = document.getElementById('dateRangeInput').value.trim();
            let startDate = '';
            let endDate = '';

            if (dateRangeVal) {
                // 直接取出 YYYY-MM-DD，不受區間分隔字元（" - "、"to"、"~"）影響；只選一天時起迄相同
                const matchedDates = dateRangeVal.match(/\d{4}-\d{2}-\d{2}/g) || [];
                startDate = matchedDates[0] || '';
                endDate = matchedDates[1] || matchedDates[0] || '';
            }

            const deviceType = document.getElementById('deviceSelect').value;
            const searchKeyword = searchInput.value.trim();
            const isRawTabActive = rawTable.style.display !== 'none';

            try {
                const params = new URLSearchParams();
                params.append('sso_token', SSO_TOKEN);
                if (startDate) params.append('start_date', startDate + ' 00:00:00');
                if (endDate) params.append('end_date', endDate + ' 23:59:59');
                if (deviceType) params.append('machine_model', deviceType);

                if (isRawTabActive && searchKeyword) {
                    params.append('file_name', searchKeyword);
                }

                const response = await fetch(`${MEASURE_API_URL}?${params.toString()}`, { method: 'GET' });
                const res = await response.json();

                if (res.status === 'true' && res.data && Array.isArray(res.data)) {
                    currentMeasureData = res.data;
                } else {
                    currentMeasureData = [];
                }

                renderTables(curTab);
            } catch (err) {
                console.error('取得量測資料失敗:', err);
                rawTbody.innerHTML = '<tr><td colspan="5" class="no-data">載入失敗，請重試</td></tr>';
                commonTbody.innerHTML = '<tr><td colspan="9" class="no-data">載入失敗，請重試</td></tr>';
            }
        }

        // 重新繪製當前表格 (修正分頁衝突點)
        function renderTables(cur_tab) {
            const selectElem = document.getElementById('deviceSelect');
            const selectedOption = selectElem.options[selectElem.selectedIndex];
            const deviceName = selectedOption ? (selectedOption.getAttribute('data-name') || selectedOption.text.trim()) : '';

            if (cur_tab === "Raw") {
                renderRawTable(currentMeasureData);
            } else {
                renderCommonTable(currentMeasureData, deviceName);
            }
        }

        // =========================================================
        // 3. 渲染原始資料表格 (Raw Table)
        // =========================================================
        function renderRawTable(dataList) {
            const rawTbody = document.getElementById('rawTableBody');
            const keyword = searchInput.value.trim().toLowerCase();

            if (!dataList || dataList.length === 0) {
                filterMeasureData = [];
                rawTbody.innerHTML = '<tr><td colspan="5" class="no-data">查無原始資料</td></tr>';
                renderPagination(0);
                return;
            }

            // 關鍵字過濾
            const filteredList = dataList.filter(row => {
                if (!row.file_data || String(row.file_name).trim() === '') return false;
                const fileName = row.file_name || '';
                if (keyword && !fileName.toLowerCase().includes(keyword)) return false;
                return true;
            });

            filterMeasureData = filteredList;

            if (filteredList.length === 0) {
                rawTbody.innerHTML = '<tr><td colspan="5" class="no-data">查無符合條件的原始資料</td></tr>';
                renderPagination(0);
                return;
            }

            // 分頁裁切 (每頁 10 筆)
            const startIndex = (currentPage - 1) * PAGE_SIZE;
            const paginatedList = filteredList.slice(startIndex, startIndex + PAGE_SIZE);

            let html = '';
            paginatedList.forEach(row => {
                const dateOnly = row.measure_date ? row.measure_date.split(' ')[0] : '-';
                const deviceName = row.device_type_zhtw || row.machine_model || row.device_no || '-';
                const fileName = row.file_name;
                const fileSize = row.file_size ? formatFileSize(row.file_size) : '-';

                html += `
                    <tr>
                        <td class="checkbox-col"><input type="checkbox" class="row-checkbox" value="${escapeHtml(row.id)}"${selectedIds.has(String(row.id)) ? ' checked' : ''}></td>
                        <td>${escapeHtml(dateOnly)}</td>
                        <td>${escapeHtml(deviceName)}</td>
                        <td>${escapeHtml(fileName)}</td>
                        <td>${escapeHtml(fileSize)}</td>
                    </tr>
                `;
            });

            rawTbody.innerHTML = html;
            renderPagination(filteredList.length);
            syncSelectAllState();
        }

        // =========================================================
        // 4. 渲染動態設備表格 (Dynamic Device Table - 共通格式)
        // =========================================================
        function renderCommonTable(dataList, selectedDeviceName) {
            const commonThead = document.getElementById('commonTableHead');
            const commonTbody = document.getElementById('commonTableBody');
            const keyword = searchInput.value.trim().toLowerCase();

            const baseColumns = [
                { title: "身份證號", getVal: (p, r) => p.id_card || p.person_id || r.tester_identifier || '-' },
                { title: "姓名", getVal: (p, r) => p.name || p.user_name || r.tester_name || '-' },
                { title: "工號", getVal: (p, r) => p.emp_id || p.staff_id || r.tester_work_id || '-' },
                { title: "流水號", getVal: (p, r) => r.measure_no || r.sid || '-' }
            ];

            // 輔助函式：從物件根目錄或 extra_data 陣列中抓取 value (完全相容 API 規格書)
            const getExtraVal = (p, tagKey) => {
                if (!p) return '-';
                if (p[tagKey] !== undefined && p[tagKey] !== null) return p[tagKey];
                if (Array.isArray(p.extra_data)) {
                    const item = p.extra_data.find(item => item.tag === tagKey);
                    if (item && item.value !== undefined && item.value !== null) return item.value;
                }
                return '-';
            };

            // 依序嘗試多個 tag，取第一個有值者（空字串視為無值），都沒有則用 fallback
            const getFirstExtraVal = (p, tagKeys, fallback) => {
                for (const tagKey of tagKeys) {
                    const val = getExtraVal(p, tagKey);
                    if (val !== '-' && val !== '') return val;
                }
                return (fallback !== undefined && fallback !== null && fallback !== '') ? fallback : '-';
            };

            let deviceColumns = [];
            switch (selectedDeviceName) {
                case "眼壓儀":
                    deviceColumns = [
                        { title: "次數", getVal: (p, r, idx) => idx + 1 },
                        { title: "眼壓值(L)", getVal: (p) => getExtraVal(p, 'iop_l') !== '-' ? getExtraVal(p, 'iop_l') : (p.LeftEye_mmHg ?? '-') },
                        { title: "眼壓值(R)", getVal: (p) => getExtraVal(p, 'iop_r') !== '-' ? getExtraVal(p, 'iop_r') : (p.RightEye_mmHg ?? '-') },
                        { title: "量測時間", getVal: (p, r) => p.measured_at || r.measure_date || '-' }
                    ];
                    break;

                case "身高體重計":
                    deviceColumns = [
                        { title: "次數", getVal: (p, r, idx) => idx + 1 },
                        { title: "身高", getVal: (p) => getExtraVal(p, 'height') !== '-' ? getExtraVal(p, 'height') : (p.Height_cm ?? '-') },
                        { title: "體重", getVal: (p) => getExtraVal(p, 'weight') !== '-' ? getExtraVal(p, 'weight') : (p.Weight_kg ?? '-') },
                        { title: "BMI", getVal: (p) => getExtraVal(p, 'bmi') !== '-' ? getExtraVal(p, 'bmi') : (p.BMI ?? '-') },
                        { title: "量測時間", getVal: (p, r) => p.measured_at || r.measure_date || '-' }
                    ];
                    break;

                case "血壓計":
                    deviceColumns = [
                        { title: "次數", getVal: (p, r, idx) => idx + 1 },
                        { title: "收縮壓", getVal: (p) => getExtraVal(p, 'systolic') !== '-' ? getExtraVal(p, 'systolic') : (p.SYS ?? p.sys ?? '-') },
                        { title: "舒張壓", getVal: (p) => getExtraVal(p, 'diastolic') !== '-' ? getExtraVal(p, 'diastolic') : (p.DIA ?? p.dia ?? '-') },
                        { title: "脈搏", getVal: (p) => getExtraVal(p, 'pulse') !== '-' ? getExtraVal(p, 'pulse') : (p.Pulse ?? '-') },
                        { title: "量測時間", getVal: (p, r) => p.measured_at || r.measure_date || '-' }
                    ];
                    break;

                case "驗光機":
                    deviceColumns = [
                        { title: "次數", getVal: (p, r, idx) => idx + 1 },
                        // gateway 上傳的 tag 為 sph_l/sph_r/cyl_l/cyl_r (common/entry.php)；保留舊 tag 與原始 JSON 欄位作備援
                        { title: "屈光度(L)", getVal: (p) => getFirstExtraVal(p, ['sph_l', 'sph_uncorrected_l'], p.LeftEyeTypical?.SPH) },
                        { title: "屈光度(R)", getVal: (p) => getFirstExtraVal(p, ['sph_r', 'sph_uncorrected_r'], p.RightEyeTypical?.SPH) },
                        { title: "散光度(L)", getVal: (p) => getFirstExtraVal(p, ['cyl_l', 'cyl_uncorrected_l'], p.LeftEyeTypical?.CYL) },
                        { title: "散光度(R)", getVal: (p) => getFirstExtraVal(p, ['cyl_r', 'cyl_uncorrected_r'], p.RightEyeTypical?.CYL) },
                        { title: "量測時間", getVal: (p, r) => p.measured_at || r.measure_date || '-' }
                    ];
                    break;

                default:
                    deviceColumns = [
                        { title: "檔案日期", getVal: (p, r) => (p.measured_at || r.measure_date) ? (p.measured_at || r.measure_date).split(' ')[0] : '-' },
                        { title: "量測設備", getVal: (p, r) => p.instrument_name || r.device_type_zhtw || r.machine_model || selectedDeviceName || '-' },
                        { title: "檔案名稱", getVal: (p, r) => r.file_name || '-' },
                        { title: "檔案大小", getVal: (p, r) => r.file_size ? formatFileSize(r.file_size) : '-' }
                    ];
                    break;
            }

            const columns = [...baseColumns, ...deviceColumns];
            const totalColumns = columns.length + 1;

            if (commonThead) {
                let headHtml = '<tr><th class="checkbox-col"><input type="checkbox" class="select-all"></th>';
                columns.forEach(col => {
                    headHtml += `<th>${escapeHtml(col.title)}</th>`;
                });
                headHtml += '</tr>';
                commonThead.innerHTML = headHtml;
                // 全選事件改由 document 層級委派處理 (見「全選/單筆勾選」區塊)
            }

            if (!dataList || dataList.length === 0) {
                filterMeasureData = [];
                commonTbody.innerHTML = `<tr><td colspan="${totalColumns}" class="no-data">查無共通格式資料</td></tr>`;
                renderPagination(0);
                return;
            }

            // 關鍵字與條件過濾
            const filteredList = dataList.filter(row => {
                const hasFileData = row.file_data && String(row.file_data).trim() !== '';
                const hasFileName = row.file_name && String(row.file_name).trim() !== '';
                if (hasFileData && hasFileName) return false;

                let parsedObj = {};
                try {
                    if (row.up_json_data) {
                        parsedObj = typeof row.up_json_data === 'string' ? JSON.parse(row.up_json_data) : row.up_json_data;
                    } else if (row.json_data) {
                        parsedObj = typeof row.json_data === 'string' ? JSON.parse(row.json_data) : row.json_data;
                    }
                } catch (e) { parsedObj = {}; }

                if (keyword) {
                    const idCard = parsedObj.id_card || parsedObj.person_id || row.tester_identifier || '';
                    const name = parsedObj.name || parsedObj.user_name || row.tester_name || '';
                    const empId = parsedObj.emp_id || parsedObj.staff_id || row.tester_work_id || '';
                    // 流水號欄顯示 measure_no（健檢流水號），row.sid 為系統識別碼 (MD_xxx)；兩者皆納入比對
                    const measureNo = row.measure_no || '';
                    const sid = row.sid || '';
                    const matchText = `${idCard} ${name} ${empId} ${measureNo} ${sid}`.toLowerCase();
                    if (!matchText.includes(keyword)) return false;
                }

                return true;
            });

            filterMeasureData = filteredList;

            if (filteredList.length === 0) {
                commonTbody.innerHTML = `<tr><td colspan="${totalColumns}" class="no-data">查無符合搜尋條件的資料</td></tr>`;
                renderPagination(0);
                return;
            }

            // 分頁裁切 (每頁 10 筆)
            const startIndex = (currentPage - 1) * PAGE_SIZE;
            const paginatedList = filteredList.slice(startIndex, startIndex + PAGE_SIZE);

            let bodyHtml = '';
            paginatedList.forEach((row, index) => {
                let parsedObj = {};
                try {
                    if (row.up_json_data) {
                        parsedObj = typeof row.up_json_data === 'string' ? JSON.parse(row.up_json_data) : row.up_json_data;
                    } else if (row.json_data) {
                        parsedObj = typeof row.json_data === 'string' ? JSON.parse(row.json_data) : row.json_data;
                    }
                } catch (e) { parsedObj = {}; }

                const actualIndex = startIndex + index;
                bodyHtml += `<tr><td class="checkbox-col"><input type="checkbox" class="row-checkbox" value="${escapeHtml(row.id)}"${selectedIds.has(String(row.id)) ? ' checked' : ''}></td>`;
                columns.forEach(col => {
                    const val = col.getVal(parsedObj, row, actualIndex);
                    bodyHtml += `<td>${escapeHtml(String(val))}</td>`;
                });
                bodyHtml += '</tr>';
            });

            commonTbody.innerHTML = bodyHtml;
            renderPagination(filteredList.length);
            syncSelectAllState();
        }

        // =========================================================
        // 5. 執行打包壓縮 ZIP 並下載
        // =========================================================
        async function executeZipDownload(dataList) {
            if (!dataList || dataList.length === 0) {
                alert('無可匯出的資料！');
                return;
            }

            const zip = new JSZip();

            dataList.forEach((item) => {
                const originalFileName = item.file_name || '';
                if (originalFileName !== '' && item.file_data) {
                    const lastDotIndex = originalFileName.lastIndexOf('.');
                    const ext = lastDotIndex !== -1 ? originalFileName.substring(lastDotIndex) : '';

                    const measureDate = (item.measure_date || '').replace(/[- :]/g, '');
                    const measureNo = item.measure_no || item.sid || '';
                    const machineModel = item.machine_model || '';
                    const assetNo = item.asset_no || '';

                    const newFileName = `${measureDate}_${measureNo}_${machineModel}_${assetNo}${ext}`;
                    let binaryData = item.file_data;

                    if (typeof binaryData === 'string') {
                        if (binaryData.includes(',')) {
                            binaryData = binaryData.split(',')[1];
                        }
                        binaryData = binaryData.replace(/\s/g, '');
                        zip.file(newFileName, binaryData, { base64: true });
                    } else {
                        zip.file(newFileName, binaryData);
                    }
                } else {
                    const measureDate = (item.measure_date || '').replace(/[- :]/g, '');
                    const measureNo = item.measure_no || item.sid || '';
                    const machineModel = item.machine_model || '';
                    const assetNo = item.asset_no || '';
                    
                    const txtFileName = `${measureDate}_${measureNo}_${machineModel}_${assetNo}.txt`;

                    let parsedJson = {};
                    try {
                        if (item.up_json_data) {
                            parsedJson = typeof item.up_json_data === 'string' ? JSON.parse(item.up_json_data) : item.up_json_data;
                        } else if (item.json_data) {
                            parsedJson = typeof item.json_data === 'string' ? JSON.parse(item.json_data) : item.json_data;
                        }
                    } catch(e) {
                        parsedJson = {};
                    }

                    let txtContent = "";
                    txtContent += `measure_no: ${item.measure_no || ''}\n`;
                    txtContent += `tester_identifier: ${item.tester_identifier || ''}\n`;
                    txtContent += `tester_work_id: ${item.tester_work_id || ''}\n`;
                    txtContent += `tester_name: ${item.tester_name || ''}\n`;
                    txtContent += `tester_age: ${item.tester_age || ''}\n`;
                    txtContent += `tester_height: ${item.tester_height || ''}\n`;
                    txtContent += `editor: ${item.editor || ''}\n`;
                    txtContent += `asset_no: ${item.asset_no || ''}\n`;
                    txtContent += `device_type_zhtw: ${item.device_type_zhtw || ''}\n`;
                    txtContent += `machine_model: ${item.machine_model || ''}\n`;

                    txtContent += `--- JSON DATA ---\n`;
                    for (const [key, value] of Object.entries(parsedJson)) {
                        txtContent += `${key}: ${typeof value === 'object' ? JSON.stringify(value) : value}\n`;
                    }

                    zip.file(txtFileName, txtContent);
                }
            });

            const zipFileName = `MeasureData_${getFormattedCurrentDateTime()}.zip`;
            const content = await zip.generateAsync({ type: "blob" });
            saveAs(content, zipFileName);
        }

        function getFormattedCurrentDateTime() {
            const now = new Date();
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            const hh = String(now.getHours()).padStart(2, '0');
            const min = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            return `${yyyy}${mm}${dd}${hh}${min}${ss}`;
        }

        // =========================================================
        // 6. 批次刪除執行邏輯
        // =========================================================
        async function executeDelete(ids) {
            let successCount = 0;
            let failCount = 0;

            for (const id of ids) {
                try {
                    const response = await fetch(MEASURE_API_URL, {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            sso_token: SSO_TOKEN,
                            id: parseInt(id),
                            who_call: 'dashboard'
                        })
                    });
                    const res = await response.json();
                    if (res.status === 'true') {
                        successCount++;
                    } else {
                        failCount++;
                    }
                } catch (err) {
                    console.error(`刪除 ID ${id} 失敗:`, err);
                    failCount++;
                }
            }

            alert(`刪除完成！成功：${successCount} 筆，失敗：${failCount} 筆`);
            fetchMeasureData();
        }

        // 預設日期範圍：近 7 天（含今日）
        function getDefaultDateRange() {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const start = new Date(today);
            start.setDate(start.getDate() - 6);
            return [start, today];
        }

        function initDateRangePicker() {
            flatpickr("#dateRangeInput", {
                mode: "range",
                dateFormat: "Y-m-d",
                defaultDate: getDefaultDateRange(),
                locale: "zh_tw",
                locale: { rangeSeparator: " - " },
                onChange: function(selectedDates) {
                    if (selectedDates.length === 2) {
                        currentPage = 1; // 重置頁碼
                        fetchMeasureData();
                    }
                }
            });
        }

        // =========================================================
        // 事件監聽與切換
        // =========================================================
        
        btnRaw.addEventListener('click', function() {
            btnRaw.className = 'tab-btn active';
            btnCommon.className = 'tab-btn inactive';
            rawTable.style.display = 'block';
            commonTable.style.display = 'none';
            
            searchInput.placeholder = "請輸入檔案名稱關鍵字...";
            searchInput.value = '';
            
            curTab = "Raw";
            currentPage = 1;

            clearSelections();
            fetchMeasureData();
        });

        btnCommon.addEventListener('click', function() {
            btnCommon.className = 'tab-btn active';
            btnRaw.className = 'tab-btn inactive';
            rawTable.style.display = 'none';
            commonTable.style.display = 'block';
            
            searchInput.placeholder = "請輸入流水號、身分證號、姓名...";
            searchInput.value = '';
            
            curTab = "Common";
            currentPage = 1;

            clearSelections();
            fetchMeasureData();
        });

        // =========================================================
        // 全選/單筆勾選 (跨分頁)：全選 = 選取目前搜尋結果的所有分頁項目
        // =========================================================
        document.addEventListener('change', function(e) {
            const target = e.target;
            if (target.classList.contains('select-all')) {
                selectedIds.clear();
                if (target.checked) {
                    filterMeasureData.forEach(item => selectedIds.add(String(item.id)));
                }
                document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = target.checked);
                syncSelectAllState();
            } else if (target.classList.contains('row-checkbox')) {
                if (target.checked) {
                    selectedIds.add(String(target.value));
                } else {
                    selectedIds.delete(String(target.value));
                }
                syncSelectAllState();
            }
        });

        // 依 selectedIds 更新表頭全選框：全部選取→勾選、部分選取→半選
        function syncSelectAllState() {
            const total = filterMeasureData.length;
            const count = filterMeasureData.filter(item => selectedIds.has(String(item.id))).length;
            document.querySelectorAll('.select-all').forEach(cb => {
                cb.checked = total > 0 && count === total;
                cb.indeterminate = count > 0 && count < total;
            });
        }

        document.getElementById('dateRangeInput').addEventListener('change', function() {
            currentPage = 1;
            fetchMeasureData();
        });

        // 重點修復：選擇設備時重置頁碼為第 1 頁
        document.getElementById('deviceSelect').addEventListener('change', function() {
            currentPage = 1;
            fetchMeasureData();
        });

        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                currentPage = 1;
                fetchMeasureData();
            }, 400);
        });

        // 下載 Modal 控制邏輯
        const downloadModal = document.getElementById('downloadModal');
        const openDownloadModalBtn = document.getElementById('btnDownload');
        const closeDownloadModalBtn = document.getElementById('closeDownloadModal');
        const cancelDownloadBtn = document.getElementById('cancelDownloadBtn');
        const confirmDownloadBtn = document.getElementById('confirmDownloadBtn');
        const downloadModalDesc = document.getElementById('downloadModalDesc');

        const allowDefaultDownloadAll = false;

        openDownloadModalBtn.addEventListener('click', function() {
            // 查詢結果為空時優先提示無資料 (GW-022)，不再要求先勾選
            if (!filterMeasureData || filterMeasureData.length === 0) {
                alert('目前無可下載的資料！');
                return;
            }

            if (selectedIds.size > 0) {
                pendingDownloadData = filterMeasureData.filter(item => selectedIds.has(String(item.id)));
                downloadModalDesc.textContent = `您已勾選 ${pendingDownloadData.length} 筆資料，準備匯出。`;
            } else {
                if (!allowDefaultDownloadAll) {
                    alert('請先勾選要下載的項目！');
                    return;
                }

                pendingDownloadData = filterMeasureData;
                downloadModalDesc.textContent = `目前未勾選特定資料，將為您匯出頁面上全部 ${pendingDownloadData.length} 筆資料。`;
            }

            if (pendingDownloadData.length === 0) {
                alert('目前無可下載的資料！');
                return;
            }

            downloadModal.style.display = 'flex';
        });

        closeDownloadModalBtn.addEventListener('click', function() { downloadModal.style.display = 'none'; });
        cancelDownloadBtn.addEventListener('click', function() { downloadModal.style.display = 'none'; });

        confirmDownloadBtn.addEventListener('click', function() {
            downloadModal.style.display = 'none';
            executeZipDownload(pendingDownloadData);
        });

        // 刪除 Modal 控制邏輯
        const deleteModal = document.getElementById('deleteModal');
        const openDeleteModalBtn = document.getElementById('btnDelete');
        const closeDeleteModalBtn = document.getElementById('closeDeleteModal');
        const cancelDeleteBtn = document.getElementById('cancelDeleteBtn');
        const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
        const deleteModalDesc = document.getElementById('deleteModalDesc');

        openDeleteModalBtn.addEventListener('click', function() {
            pendingDeleteIds = filterMeasureData
                .filter(item => selectedIds.has(String(item.id)))
                .map(item => String(item.id));

            if (pendingDeleteIds.length === 0) {
                alert('請先勾選欲刪除的資料！');
                return;
            }

            deleteModalDesc.textContent = `確定要刪除選取的 ${pendingDeleteIds.length} 筆資料嗎？`;
            deleteModal.style.display = 'flex';
        });

        closeDeleteModalBtn.addEventListener('click', function() { deleteModal.style.display = 'none'; });
        cancelDeleteBtn.addEventListener('click', function() { deleteModal.style.display = 'none'; });

        confirmDeleteBtn.addEventListener('click', async function() {
            deleteModal.style.display = 'none';
            await executeDelete(pendingDeleteIds);
        });

        // 登出 Modal 控制邏輯
        const logoutModal = document.getElementById('logoutModal');
        const openLogoutModalBtn = document.getElementById('openLogoutModal');
        const closeLogoutModalBtn = document.getElementById('closeLogoutModal');
        const cancelLogoutBtn = document.getElementById('cancelLogoutBtn');

        openLogoutModalBtn.addEventListener('click', function() { logoutModal.style.display = 'flex'; });
        closeLogoutModalBtn.addEventListener('click', function() { logoutModal.style.display = 'none'; });
        cancelLogoutBtn.addEventListener('click', function() { logoutModal.style.display = 'none'; });

        window.addEventListener('click', function(e) {
            if (e.target === logoutModal) logoutModal.style.display = 'none';
            if (e.target === deleteModal) deleteModal.style.display = 'none';
            if (e.target === downloadModal) downloadModal.style.display = 'none';
        });

        document.addEventListener('DOMContentLoaded', async function() {
            initDateRangePicker();
            await loadDeviceOptions();
            await fetchMeasureData();
        });
        
        function clearSelections() {
            selectedIds.clear();
            document.querySelectorAll('.select-all').forEach(cb => { cb.checked = false; cb.indeterminate = false; });
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
        }

        // =========================================================
        // 動態渲染分頁 UI 控制項
        // =========================================================
        function renderPagination(totalItems) {
            const paginationContainer = document.getElementById('pagination');
            if (!paginationContainer) return;

            const totalPages = Math.ceil(totalItems / PAGE_SIZE) || 1;

            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            let html = '';

            // 上一頁按鈕
            if (currentPage === 1) {
                html += `<span class="page-link disabled">&larr; Previous</span>`;
            } else {
                html += `<a href="javascript:void(0)" class="page-link" onclick="goToPage(${currentPage - 1})">&larr; Previous</a>`;
            }

            // 頁號按鈕：資料超過門檻時只顯示首頁、末頁與目前頁前後 2 頁，其餘以「…」省略
            const isLargeData = totalItems > PAGE_SELECT_THRESHOLD;
            const pageLink = (i) => (i === currentPage)
                ? `<a href="javascript:void(0)" class="page-link active">${i}</a>`
                : `<a href="javascript:void(0)" class="page-link" onclick="goToPage(${i})">${i}</a>`;

            if (!isLargeData) {
                for (let i = 1; i <= totalPages; i++) html += pageLink(i);
            } else {
                const from = Math.max(2, currentPage - 2);
                const to = Math.min(totalPages - 1, currentPage + 2);
                html += pageLink(1);
                if (from > 2) html += `<span class="page-ellipsis">…</span>`;
                for (let i = from; i <= to; i++) html += pageLink(i);
                if (to < totalPages - 1) html += `<span class="page-ellipsis">…</span>`;
                if (totalPages > 1) html += pageLink(totalPages);
            }

            // 下一頁按鈕
            if (currentPage === totalPages || totalPages === 0) {
                html += `<span class="page-link disabled">Next &rarr;</span>`;
            } else {
                html += `<a href="javascript:void(0)" class="page-link" onclick="goToPage(${currentPage + 1})">Next &rarr;</a>`;
            }

            // 頁碼選單：資料超過 100 筆時顯示，可直接跳至指定頁
            if (isLargeData) {
                let options = '';
                for (let i = 1; i <= totalPages; i++) {
                    options += `<option value="${i}"${i === currentPage ? ' selected' : ''}>${i}</option>`;
                }
                html += `<span class="page-select-wrap">跳至第
                            <select class="page-select" onchange="goToPage(parseInt(this.value, 10))">${options}</select>
                            頁 / 共 ${totalPages} 頁（${totalItems} 筆）
                         </span>`;
            }

            paginationContainer.innerHTML = html;
        }

        // 換頁觸發動作
        function goToPage(page) {
            currentPage = page;
            renderTables(curTab);   // 換頁保留勾選 (selectedIds)，由 render 時還原勾選狀態
        }
    </script>
</body>
</html>