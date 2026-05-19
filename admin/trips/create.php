<?php
// admin/trips/create.php
require '../../db.php';
require '../auth_check.php';

$page_title = 'Tạo Chuyến Đi';

$locations = $pdo->query("SELECT loca_id AS id, station AS name, province AS city FROM Location ORDER BY station")->fetchAll();

ob_start();
?>
<style>
    .trip-create-page .edit-card { max-width: 920px; margin: 0 auto; overflow: hidden; }
    .trip-create-page .form-actions { display: flex; justify-content: flex-end; gap: .75rem; flex-wrap: wrap; }
    .trip-create-page .form-actions .btn-like { min-width: 132px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; }
</style>

<div class="trip-create-page">

<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <span>Hệ thống</span>
            <span class="mx-2">/</span>
            <a href="index.php" class="text-warning">Quản lý chuyến</a>
            <span class="mx-2">/</span>
            <span class="text-muted">Thêm mới</span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark">Tạo Chuyến Đi Mới</h2>
    </div>
</header>

<div class="edit-card bg-body rounded-3 border border-secondary-subtle shadow-sm">
            <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
                <h5 class="fw-bold text-dark d-flex align-items-center gap-2"><i class="bi bi-circle"></i> Thông tin chuyến đi</h5>
            </div>
            <div class="p-4">
                <form method="POST" action="create_process.php" id="createTripForm">

                    <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="depart_addr">Bến đi <span class="text-danger">*</span></label>
                            <select name="depart_addr" id="depart_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <option value="">-- Chọn điểm đi --</option>
                                <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="arrive_addr">Bến đến <span class="text-danger">*</span></label>
                            <select name="arrive_addr" id="arrive_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <option value="">-- Chọn điểm đến --</option>
                                <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-md-3 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="type">Loại xe <span class="text-danger">*</span></label>
                            <select name="type" id="type" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <option value="Giường Nằm">Giường Nằm</option>
                                <option value="Limousine">Limousine</option>
                                <option value="Ghế Ngồi">Ghế Ngồi</option>
                            </select>
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="total_seat">Tổng số ghế <span class="text-danger">*</span></label>
                            <input type="number" name="total_seat" id="total_seat" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="10" value="40">
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="price">Giá vé (đ) <span class="text-danger">*</span></label>
                            <input type="number" name="price" id="price" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="0" step="1000" placeholder="VD: 150000">
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="depart_time">Ngày & Giờ khởi hành <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="depart_time" id="depart_time"
                                   class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                                   min="<?= date('Y-m-d\TH:i') ?>">
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="arr_time">Ngày & Giờ dự kiến đến <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="arr_time" id="arr_time"
                                   class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                                   min="<?= date('Y-m-d\TH:i') ?>">
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="index.php" class="btn-like px-4 py-2 rounded-3 border border-secondary-subtle text-muted fw-bold">Huỷ</a>
                        <button type="submit" class="btn-like px-4 py-2 rounded-3 bg-primary text-white fw-bold d-flex align-items-center gap-2" id="submitCreateTrip">
                            <i class="bi bi-check-lg"></i> Tạo Chuyến
                        </button>
                    </div>
                </form>
            </div>
        </div>
</div>
</div>

<?php
$content = ob_get_clean();
$extra_js = <<<JS
<script>
document.getElementById('createTripForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitCreateTrip');
    btn.innerHTML = '<i class="bi bi-circle"></i> Đang tạo...';
    btn.disabled = true;
});
</script>
JS;
require '../layout.php';
