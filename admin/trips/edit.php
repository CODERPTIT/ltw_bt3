<?php
// admin/trips/edit.php
require '../../db.php';
require '../auth_check.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: /admin/trips/'); exit; }

$trip = $pdo->prepare("
    SELECT t.*, l1.station AS from_loc, l2.station AS to_loc
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE t.trip_id = ?
");
$trip->execute([$id]);
$trip = $trip->fetch();
if (!$trip) { header('Location: /admin/trips/'); exit; }

$locations = $pdo->query("SELECT loca_id AS id, station AS name, province AS city FROM Location ORDER BY station")->fetchAll();

$page_title = 'Chỉnh Sửa Chuyến #' . $id;

ob_start();
?>
<style>
    .trip-edit-page .edit-card { max-width: 920px; margin: 0 auto; overflow: hidden; }
    .trip-edit-page .form-actions { display: flex; justify-content: flex-end; gap: .75rem; flex-wrap: wrap; }
    .trip-edit-page .form-actions .btn-like { min-width: 132px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; }
</style>

<div class="trip-edit-page">

<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <span>Hệ thống</span>
            <span class="mx-2">/</span>
            <a href="index.php" class="text-warning">Quản lý chuyến</a>
            <span class="mx-2">/</span>
            <span class="text-muted">Chỉnh sửa</span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark">Chỉnh Sửa Chuyến #<?= $id ?></h2>
    </div>
</header>

<div class="edit-card bg-body rounded-3 border border-secondary-subtle shadow-sm">
            <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
                <h5 class="fw-bold text-dark d-flex align-items-center gap-2"><i class="bi bi-circle"></i> Thông tin chuyến đi</h5>
            </div>
            <div class="p-4">
                <form method="POST" action="edit_process.php" id="editTripForm">
                    <input type="hidden" name="id" value="<?= $id ?>">

                    <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="depart_addr">Bến đi <span class="text-danger">*</span></label>
                            <select name="depart_addr" id="depart_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>" <?= $trip['depart_addr']==$loc['id']?'selected':'' ?>>
                                    <?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="arrive_addr">Bến đến <span class="text-danger">*</span></label>
                            <select name="arrive_addr" id="arrive_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>" <?= $trip['arrive_addr']==$loc['id']?'selected':'' ?>>
                                    <?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-md-3 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="type">Loại xe <span class="text-danger">*</span></label>
                            <select name="type" id="type" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                                <option value="Giường Nằm" <?= $trip['type']=='Giường Nằm'?'selected':'' ?>>Giường Nằm</option>
                                <option value="Limousine" <?= $trip['type']=='Limousine'?'selected':'' ?>>Limousine</option>
                                <option value="Ghế Ngồi" <?= $trip['type']=='Ghế Ngồi'?'selected':'' ?>>Ghế Ngồi</option>
                            </select>
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="total_seat">Tổng số ghế <span class="text-danger">*</span></label>
                            <input type="number" name="total_seat" id="total_seat" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="10" value="<?= $trip['total_seat'] ?>">
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="price">Giá vé (đ) <span class="text-danger">*</span></label>
                            <input type="number" name="price" id="price" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="0" step="1000" value="<?= $trip['price'] ?>">
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="depart_time">Ngày & Giờ khởi hành <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="depart_time" id="depart_time"
                                   class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                                   value="<?= date('Y-m-d\TH:i', strtotime($trip['depart_time'])) ?>">
                        </div>
                        <div>
                            <label class="d-block small fw-bold text-dark mb-1" for="arr_time">Ngày & Giờ dự kiến đến <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="arr_time" id="arr_time"
                                   class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                                   value="<?= date('Y-m-d\TH:i', strtotime($trip['arr_time'])) ?>">
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="index.php" class="btn-like px-4 py-2 rounded-3 border border-secondary-subtle text-muted fw-bold">Huỷ</a>
                        <button type="submit" class="btn-like px-4 py-2 rounded-3 bg-primary text-white fw-bold d-flex align-items-center gap-2" id="submitEditTrip">
                            <i class="bi bi-circle"></i> Lưu thay đổi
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
document.getElementById('editTripForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitEditTrip');
    btn.innerHTML = '<i class="bi bi-circle"></i> Đang lưu...';
    btn.disabled = true;
});
</script>
JS;
require '../layout.php';
