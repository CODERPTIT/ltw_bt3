<?php
// admin/trips/_form_layout.php
// File Layout này được dùng chung để hiển thị giao diện nhập thông tin chuyến đi cho cả trang Thêm mới và Chỉnh sửa.
// Các biến mong đợi nhận được trước khi include file này:
// - $trip: Mảng chứa thông tin chuyến đi (các giá trị rỗng/mặc định đối với trang tạo, hoặc thông tin tải từ DB đối với trang sửa)
// - $locations: Mảng chứa danh sách các bến xe để làm dữ liệu cho 2 hộp chọn (Bến đi, Bến đến)
// - $action_url: Tên file xử lý khi submit form ('create_process.php' hoặc 'edit_process.php')
// - $submit_btn_text: Chuỗi hiển thị trên nút gửi form
// - $page_title: Tiêu đề trang
?>
<style>
    /* CSS định dạng các khối giao diện form */
    .trip-form-page .edit-card { max-width: 920px; margin: 0 auto; overflow: hidden; }
    .trip-form-page .form-actions { display: flex; justify-content: flex-end; gap: .75rem; flex-wrap: wrap; }
    .trip-form-page .form-actions .btn-like { min-width: 132px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; }
</style>

<div class="trip-form-page">

<!-- Thanh điều hướng phụ (Breadcrumb) và Tiêu đề chính -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <span>Hệ thống</span>
            <span class="mx-2">/</span>
            <a href="index.php" class="text-warning">Quản lý chuyến</a>
            <span class="mx-2">/</span>
            <!-- Hiển thị "Chỉnh sửa" nếu có mã trip_id, ngược lại hiển thị "Thêm mới" -->
            <span class="text-muted"><?= htmlspecialchars($trip['trip_id'] ? 'Chỉnh sửa' : 'Thêm mới') ?></span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark"><?= htmlspecialchars($page_title) ?></h2>
    </div>
</header>

<div class="edit-card bg-body rounded-3 border border-secondary-subtle shadow-sm">
    <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
        <h5 class="fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-circle"></i> Thông tin chuyến đi
        </h5>
    </div>
    <div class="p-4">
        <!-- Vùng hiển thị thông báo lỗi PHP (Flash Message) nếu có phát sinh khi backend trả về -->
        <?php if (function_exists('flashMessage')) echo flashMessage(); ?>

        <form method="POST" action="<?= htmlspecialchars($action_url) ?>" id="tripForm">
            <!-- Nếu ở chế độ Sửa, tạo một thẻ input ẩn để gửi ID chuyến đi lên backend -->
            <?php if ($trip['trip_id']): ?>
                <input type="hidden" name="id" value="<?= (int)$trip['trip_id'] ?>">
            <?php endif; ?>

            <!-- Dòng 1: Chọn bến đi và bến đến -->
            <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="depart_addr">Bến đi <span class="text-danger">*</span></label>
                    <select name="depart_addr" id="depart_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                        <option value="">-- Chọn điểm đi --</option>
                        <?php foreach ($locations as $loc): ?>
                        <option value="<?= $loc['id'] ?>" <?= $trip['depart_addr'] == $loc['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="arrive_addr">Bến đến <span class="text-danger">*</span></label>
                    <select name="arrive_addr" id="arrive_addr" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                        <option value="">-- Chọn điểm đến --</option>
                        <?php foreach ($locations as $loc): ?>
                        <option value="<?= $loc['id'] ?>" <?= $trip['arrive_addr'] == $loc['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($loc['name']) ?> (<?= htmlspecialchars($loc['city']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Dòng 2: Loại xe, tổng số ghế và giá vé -->
            <div class="row row-cols-1 row-cols-md-3 g-4 mb-4">
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="type">Loại xe <span class="text-danger">*</span></label>
                    <select name="type" id="type" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required>
                        <option value="Giường Nằm" <?= $trip['type'] == 'Giường Nằm' ? 'selected' : '' ?>>Giường Nằm</option>
                        <option value="Limousine" <?= $trip['type'] == 'Limousine' ? 'selected' : '' ?>>Limousine</option>
                        <option value="Ghế Ngồi" <?= $trip['type'] == 'Ghế Ngồi' ? 'selected' : '' ?>>Ghế Ngồi</option>
                    </select>
                </div>
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="total_seat">Tổng số ghế <span class="text-danger">*</span></label>
                    <input type="number" name="total_seat" id="total_seat" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="10" value="<?= htmlspecialchars($trip['total_seat']) ?>">
                </div>
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="price">Giá vé (đ) <span class="text-danger">*</span></label>
                    <input type="number" name="price" id="price" class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required min="0" step="1000" placeholder="VD: 150000" value="<?= htmlspecialchars($trip['price']) ?>">
                </div>
            </div>

            <!-- Dòng 3: Thời gian khởi hành và thời gian dự kiến đến -->
            <div class="row row-cols-1 row-cols-md-2 g-4 mb-4">
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="depart_time">Ngày & Giờ khởi hành <span class="text-danger">*</span></label>
                    <input type="datetime-local" name="depart_time" id="depart_time"
                           class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                           min="<?= !$trip['trip_id'] ? date('Y-m-d\TH:i') : '' ?>"
                           value="<?= $trip['depart_time'] ? date('Y-m-d\TH:i', strtotime($trip['depart_time'])) : '' ?>">
                </div>
                <div>
                    <label class="d-block small fw-bold text-dark mb-1" for="arr_time">Ngày & Giờ dự kiến đến <span class="text-danger">*</span></label>
                    <input type="datetime-local" name="arr_time" id="arr_time"
                           class="w-100 px-3 py-2 bg-body border border-secondary-subtle rounded-3" required
                           min="<?= !$trip['trip_id'] ? date('Y-m-d\TH:i') : '' ?>"
                           value="<?= $trip['arr_time'] ? date('Y-m-d\TH:i', strtotime($trip['arr_time'])) : '' ?>">
                </div>
            </div>

            <!-- Các nút hành động chính của Form -->
            <div class="form-actions">
                <a href="index.php" class="btn-like px-4 py-2 rounded-3 border border-secondary-subtle text-muted fw-bold">Huỷ</a>
                <button type="submit" class="btn-like px-4 py-2 rounded-3 bg-primary text-white fw-bold d-flex align-items-center gap-2" id="submitBtn">
                    <?= htmlspecialchars($submit_btn_text) ?>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
