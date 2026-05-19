<?php
// admin/locations/index.php
require '../../db.php';
require '../auth_check.php';

$page_title = 'Quản Lý Bến Xe';

$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

function locationsRespond(bool $success, string $msg, bool $ajax): void {
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $success, 'msg' => $msg]);
        exit;
    }
    $_SESSION['flash'] = ['type' => $success ? 'success' : 'error', 'msg' => $msg];
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $ok = false;
    $msg = 'Yêu cầu không hợp lệ.';

    if ($action === 'create') {
        $province = trim($_POST['province'] ?? '');
        $station  = trim($_POST['station'] ?? '');
        if ($province && $station) {
            try {
                $pdo->prepare("INSERT INTO Location (province, station) VALUES (?, ?)")
                    ->execute([$province, $station]);
                $ok = true;
                $msg = "Đã thêm bến xe \"$station\" thành công!";
            } catch (Exception $e) {
                $msg = 'Lỗi: ' . $e->getMessage();
            }
        } else {
            $msg = 'Vui lòng điền đầy đủ thông tin.';
        }
    } elseif ($action === 'update') {
        $id       = (int)($_POST['id'] ?? 0);
        $province = trim($_POST['province'] ?? '');
        $station  = trim($_POST['station'] ?? '');
        if ($id && $province && $station) {
            try {
                $pdo->prepare("UPDATE Location SET province=?, station=? WHERE loca_id=?")
                    ->execute([$province, $station, $id]);
                $ok = true;
                $msg = 'Đã cập nhật bến xe thành công!';
            } catch (Exception $e) {
                $msg = 'Lỗi: ' . $e->getMessage();
            }
        } else {
            $msg = 'Vui lòng điền đầy đủ thông tin.';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            try {
                // Check if location is used in trips
                $used = $pdo->prepare("SELECT COUNT(*) FROM Trip WHERE depart_addr=? OR arrive_addr=?");
                $used->execute([$id, $id]);
                if ($used->fetchColumn() > 0) {
                    $msg = 'Không thể xoá! Bến xe này đang được sử dụng trong các chuyến đi.';
                } else {
                    $pdo->prepare("DELETE FROM Location WHERE loca_id=?")->execute([$id]);
                    $ok = true;
                    $msg = 'Đã xoá bến xe thành công.';
                }
            } catch (Exception $e) {
                $msg = 'Lỗi: ' . $e->getMessage();
            }
        }
    }
    locationsRespond($ok, $msg, $is_ajax);
    header('Location: /admin/locations/');
    exit;
}

// Fetch data
$locations = $pdo->query("
    SELECT l.*,
        (SELECT COUNT(*) FROM Trip WHERE depart_addr = l.loca_id OR arrive_addr = l.loca_id) AS trip_count
    FROM Location l
    ORDER BY l.province, l.station
")->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

ob_start();
?>
<style>
    .locations-page .locations-modal {
        max-width: 720px;
    }
    .locations-page #modalOverlay {
        z-index: 2000;
    }
    .locations-page .modal-close-btn {
        width: 36px;
        height: 36px;
        border: 0;
        border-radius: .5rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: var(--admin-soft);
    }
    .locations-toast {
        position: fixed;
        top: 22px;
        right: 24px;
        z-index: 2100;
        max-width: 420px;
        box-shadow: 0 16px 34px rgba(15, 23, 42, .18);
    }
</style>

<div id="locations-page" class="locations-page">

<?php if ($flash): ?>
<div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-danger' ?> d-flex align-items-center gap-2">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
    <span class="fw-medium"><?= htmlspecialchars($flash['msg']) ?></span>
</div>
<?php endif; ?>

<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <span>Hệ thống</span><span class="mx-2">/</span>
            <span class="text-muted">Quản lý bến xe</span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark">Quản lý Bến Xe</h2>
        <p class="text-muted mt-1">Thêm, sửa, xoá các bến xe và địa điểm trong hệ thống.</p>
    </div>
    <button type="button" id="btnOpenCreate"
        class="bg-warning text-white px-4 py-2 rounded-3 fw-bold d-flex align-items-center gap-2 shadow">
        <i class="bi bi-geo-alt"></i> Thêm bến xe
    </button>
</header>

<!-- Stats -->
<div class="row row-cols-1 row-cols-md-3 g-4 mb-4">
    <div class="bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center justify-content-between">
        <div>
            <p class="text-muted mb-1">Tổng bến xe</p>
            <h3 class="fs-4 fw-bold text-dark"><?= count($locations) ?> bến</h3>
        </div>
        <i class="bi bi-buildings"></i>
    </div>
    <div class="bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center justify-content-between">
        <div>
            <p class="text-muted mb-1">Tỉnh/TP được phủ</p>
            <h3 class="fs-4 fw-bold text-warning">
                <?= count(array_unique(array_column($locations, 'province'))) ?> tỉnh
            </h3>
        </div>
        <i class="bi bi-map"></i>
    </div>
    <div class="bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center justify-content-between">
        <div>
            <p class="text-muted mb-1">Bến có chuyến chạy</p>
            <h3 class="fs-4 fw-bold text-success">
                <?= count(array_filter($locations, fn($l) => $l['trip_count'] > 0)) ?> bến
            </h3>
        </div>
        <i class="bi bi-bus-front"></i>
    </div>
</div>

<!-- Table -->
<div class="bg-body rounded-3 border border-secondary-subtle shadow-sm overflow-hidden">
    <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-3">
        <h3 class="fw-bold text-dark" id="locationTableTitle">Danh sách bến xe (<?= count($locations) ?>)</h3>
        <!-- Live search with suggestions -->
        <div class="position-relative" style="min-width:220px;max-width:320px;flex:1;">
            <i class="bi bi-search position-absolute text-muted" style="left:12px;top:50%;transform:translateY(-50%);font-size:.9rem;"></i>
            <input type="text" id="locationSearch"
                class="w-100 ps-4 pe-3 py-2 border border-secondary-subtle rounded-3 bg-body"
                placeholder="Tìm bến xe, tỉnh..."
                autocomplete="off">
            <!-- Autocomplete Suggestions List -->
            <ul id="searchSuggestions" class="list-group position-absolute w-100 shadow d-none mt-1" style="top: 100%; left: 0; z-index: 1050; max-height: 250px; overflow-y: auto;">
            </ul>
        </div>
    </div>
    <div class="table-responsive">
        <table class="w-100">
            <thead>
                <tr class="bg-body-tertiary border-bottom border-secondary-subtle">
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">#</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Tên bến xe</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Tỉnh / Thành phố</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Số chuyến liên quan</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody id="locationTableBody">
                <?php if (empty($locations)): ?>
                    <tr><td colspan="5" class="px-4 py-4 text-center text-muted">Chưa có bến xe nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($locations as $loc): ?>
                <tr class="location-row"
                    data-station="<?= htmlspecialchars(mb_strtolower($loc['station']), ENT_QUOTES) ?>"
                    data-province="<?= htmlspecialchars(mb_strtolower($loc['province']), ENT_QUOTES) ?>">
                    <td class="px-4 py-3 fw-bold text-dark"><?= $loc['loca_id'] ?></td>
                    <td class="px-4 py-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded-pill bg-secondary-subtle d-flex align-items-center justify-content-center">
                                <i class="bi bi-geo-alt"></i>
                            </div>
                            <div>
                                <p class="fw-bold text-dark"><?= htmlspecialchars($loc['station']) ?></p>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="bg-secondary-subtle text-muted px-3 py-1 rounded-pill small fw-bold">
                            <?= htmlspecialchars($loc['province']) ?>
                        </span>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($loc['trip_count'] > 0): ?>
                            <span class="text-warning fw-bold"><?= $loc['trip_count'] ?> chuyến</span>
                        <?php else: ?>
                            <span class="text-muted small">Chưa có chuyến</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-end">
                        <div class="d-flex justify-end gap-2">
                            <button type="button"
                                class="js-edit-location icon-btn rounded-3 border border-secondary-subtle bg-body"
                                data-id="<?= (int)$loc['loca_id'] ?>"
                                data-province="<?= htmlspecialchars($loc['province'], ENT_QUOTES, 'UTF-8') ?>"
                                data-station="<?= htmlspecialchars($loc['station'], ENT_QUOTES, 'UTF-8') ?>"
                                title="Sửa">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <?php if ($loc['trip_count'] == 0): ?>
                            <form method="POST" class="inline js-location-form"
                                  onsubmit="return confirm('Xoá bến xe \"<?= htmlspecialchars($loc['station']) ?>\"?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $loc['loca_id'] ?>">
                                <button type="submit" class="icon-btn rounded-3 border border-danger-subtle bg-danger-subtle text-danger" title="Xoá">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            <?php else: ?>
                            <div class="icon-btn rounded-3 border d-flex align-items-center justify-content-center opacity-50" title="Đang được sử dụng, không thể xoá">
                                <i class="bi bi-lock"></i>
                            </div>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <!-- no-results row (hidden by default) -->
                <tr id="locationNoResults" class="d-none">
                    <td colspan="5" class="px-4 py-5 text-center">
                        <i class="bi bi-search fs-3 text-muted d-block mb-2"></i>
                        <span class="text-muted">Không tìm thấy bến xe nào khớp với từ khóa.</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Overlay -->
<div id="modalOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center p-4 bg-dark bg-opacity-50">

    <!-- Modal Thêm -->
    <div id="modalCreate" class="locations-modal bg-body rounded-4 w-100 shadow-lg overflow-hidden d-none">
        <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary d-flex justify-content-between align-items-center">
            <h3 class="fs-4 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bi bi-geo-alt"></i> Thêm Bến Xe
            </h3>
            <button type="button" class="js-close-modal modal-close-btn text-muted">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <form method="POST" class="p-4 space-y-4 js-location-form">
            <input type="hidden" name="action" value="create">
            <div>
                <label class="d-block small fw-bold text-dark mb-1">Tên bến xe <span class="text-danger">*</span></label>
                <input type="text" name="station" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3 bg-body" placeholder="VD: Bến xe Miền Đông" required>
            </div>
            <div>
                <label class="d-block small fw-bold text-dark mb-1">Tỉnh / Thành phố <span class="text-danger">*</span></label>
                <input type="text" name="province" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3 bg-body" placeholder="VD: TP. Hồ Chí Minh" required>
            </div>
            <div class="d-flex gap-3 justify-end pt-2">
                <button type="button" class="js-close-modal px-4 py-2 rounded-3 border border-secondary-subtle fw-bold text-muted">Huỷ</button>
                <button type="submit" class="px-4 py-2 rounded-3 bg-warning text-white fw-bold">Thêm bến</button>
            </div>
        </form>
    </div>

    <!-- Modal Sửa -->
    <div id="modalEdit" class="locations-modal bg-body rounded-4 w-100 shadow-lg overflow-hidden d-none">
        <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary d-flex justify-content-between align-items-center">
            <h3 class="fs-4 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bi bi-geo-alt"></i> Sửa Bến Xe
            </h3>
            <button type="button" class="js-close-modal modal-close-btn text-muted">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <form method="POST" class="p-4 space-y-4 js-location-form">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <div>
                <label class="d-block small fw-bold text-dark mb-1">Tên bến xe <span class="text-danger">*</span></label>
                <input type="text" name="station" id="editStation" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3 bg-body" required>
            </div>
            <div>
                <label class="d-block small fw-bold text-dark mb-1">Tỉnh / Thành phố <span class="text-danger">*</span></label>
                <input type="text" name="province" id="editProvince" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3 bg-body" required>
            </div>
            <div class="d-flex gap-3 justify-end pt-2">
                <button type="button" class="js-close-modal px-4 py-2 rounded-3 border border-secondary-subtle fw-bold text-muted">Huỷ</button>
                <button type="submit" class="px-4 py-2 rounded-3 bg-primary text-white fw-bold">Lưu thay đổi</button>
            </div>
        </form>
    </div>

</div>

</div>

<?php
$content = ob_get_clean();
$extra_js = <<<JS
<script>
(function () {
    function getEls() {
        return {
            modalOverlay: document.getElementById('modalOverlay'),
            btnOpenCreate: document.getElementById('btnOpenCreate'),
            modalCreate: document.getElementById('modalCreate'),
            modalEdit: document.getElementById('modalEdit'),
        };
    }

    function showToast(message, success = true) {
        const old = document.querySelector('.locations-toast');
        if (old) old.remove();
        const toast = document.createElement('div');
        toast.className = 'locations-toast alert ' + (success ? 'alert-success' : 'alert-danger') + ' d-flex align-items-center gap-2';
        toast.innerHTML = '<i class="bi ' + (success ? 'bi-check-circle' : 'bi-exclamation-triangle') + '"></i><span class="fw-medium"></span>';
        toast.querySelector('span').textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 2600);
    }

    function openModal(id) {
        const { modalOverlay } = getEls();
        if (!modalOverlay) return;
        modalOverlay.classList.remove('d-none');
        modalOverlay.classList.add('d-flex');
        document.getElementById(id)?.classList.remove('d-none');
    }

    function openEdit(id, province, station) {
        document.getElementById('editId').value = id;
        document.getElementById('editProvince').value = province;
        document.getElementById('editStation').value = station;
        openModal('modalEdit');
    }

    function closeModal() {
        const { modalOverlay } = getEls();
        if (!modalOverlay) return;
        modalOverlay.classList.add('d-none');
        modalOverlay.classList.remove('d-flex');
        modalOverlay.querySelectorAll(':scope > div').forEach(modal => {
            modal.classList.add('d-none');
        });
    }

    function refreshLocationsPage() {
        return fetch(window.location.href, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache'
            }
        })
        .then(response => response.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const current = document.getElementById('locations-page');
            const next = doc.getElementById('locations-page');
            if (current && next) {
                current.replaceWith(next);
                bindLocationsPage();
            }
        });
    }

    function submitLocationForm(form) {
        const submitBtn = form.querySelector('[type="submit"]');
        const oldHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Đang lưu...';
        }

        fetch('/admin/locations/', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                showToast(data.msg || 'Có lỗi xảy ra.', false);
                return;
            }
            closeModal();
            showToast(data.msg || 'Đã cập nhật.');
            return refreshLocationsPage();
        })
        .catch(() => showToast('Lỗi kết nối máy chủ.', false))
        .finally(() => {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = oldHtml;
            }
        });
    }

    function bindLocationsPage() {
        const { modalOverlay, btnOpenCreate, modalCreate, modalEdit } = getEls();

        if (!modalOverlay || !btnOpenCreate || !modalCreate || !modalEdit) return;

        btnOpenCreate.addEventListener('click', () => openModal('modalCreate'));

        document.querySelectorAll('.js-edit-location').forEach(button => {
            button.addEventListener('click', () => {
                openEdit(button.dataset.id, button.dataset.province, button.dataset.station);
            });
        });

        document.querySelectorAll('.js-close-modal').forEach(button => {
            button.addEventListener('click', closeModal);
        });

        document.querySelectorAll('.js-location-form').forEach(form => {
            form.addEventListener('submit', event => {
                event.preventDefault();
                submitLocationForm(form);
            });
        });

        modalOverlay.addEventListener('click', function (event) {
            if (event.target === this) closeModal();
        });
        
        bindLocationSearch();
    }

    bindLocationsPage();
})();

function bindLocationSearch() {
    const input = document.getElementById('locationSearch');
    const noResults = document.getElementById('locationNoResults');
    const title = document.getElementById('locationTableTitle');
    const suggestionsBox = document.getElementById('searchSuggestions');
    if (!input) return;

    // Chuẩn hóa chuỗi: bỏ dấu + lowercase để so sánh không phân biệt dấu tiếng Việt
    function normalize(str) {
        return str.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    input.addEventListener('input', function () {
        const q = normalize(this.value.trim());
        const rows = document.querySelectorAll('#locationTableBody .location-row');
        let visible = 0;
        let suggestions = new Set(); // Dùng Set để lọc trùng lặp gợi ý

        rows.forEach(row => {
            const rawStation = row.dataset.station || '';
            const rawProvince = row.dataset.province || '';
            const station  = normalize(rawStation);
            const province = normalize(rawProvince);
            
            const match = !q || station.includes(q) || province.includes(q);
            row.style.display = match ? '' : 'none';
            
            if (match) {
                visible++;
                if (q) {
                    if (station.includes(q)) suggestions.add(rawStation.replace(/(^\w|\s\w)/g, m => m.toUpperCase()));
                    if (province.includes(q)) suggestions.add(rawProvince.replace(/(^\w|\s\w)/g, m => m.toUpperCase()));
                }
            }
        });

        // Hàng "không tìm thấy"
        if (noResults) noResults.classList.toggle('d-none', visible > 0 || !q);

        // Cập nhật tiêu đề bảng
        if (title) {
            title.textContent = q
                ? 'Danh sách bến xe \u2014 ' + visible + ' kết quả'
                : 'Danh sách bến xe (' + rows.length + ')';
        }

        // Hiển thị gợi ý (suggestions)
        if (suggestionsBox) {
            suggestionsBox.innerHTML = '';
            if (q && suggestions.size > 0) {
                suggestionsBox.classList.remove('d-none');
                suggestions.forEach(suggestion => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action cursor-pointer small py-2';
                    li.textContent = suggestion;
                    li.style.cursor = 'pointer';
                    li.addEventListener('mousedown', function(e) {
                        e.preventDefault(); // Ngăn mất focus của input
                        input.value = suggestion;
                        input.dispatchEvent(new Event('input')); // Kích hoạt lại sự kiện lọc
                        suggestionsBox.classList.add('d-none');
                    });
                    suggestionsBox.appendChild(li);
                });
            } else {
                suggestionsBox.classList.add('d-none');
            }
        }
    });

    // Ẩn gợi ý khi click ra ngoài (blur)
    input.addEventListener('blur', function() {
        if (suggestionsBox) suggestionsBox.classList.add('d-none');
    });

    input.addEventListener('focus', function() {
        if (this.value.trim() && suggestionsBox && suggestionsBox.children.length > 0) {
            suggestionsBox.classList.remove('d-none');
        }
    });
}
</script>
JS;
require '../layout.php';
