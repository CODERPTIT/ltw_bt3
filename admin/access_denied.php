<?php
// admin/access_denied.php
// File này hiển thị trang lỗi khi người dùng không có quyền truy cập (không phải là admin)
require '../db.php';
require 'auth_check.php';

// Đặt tiêu đề cho trang lỗi
$page_title = 'Truy Cập Bị Từ Chối';

// Bắt đầu bộ đệm đầu ra để lưu HTML giao diện
ob_start();
?>
<div class="access-denied-container">
    <div style="font-size:5rem">🔒</div>
    <h1 class="mt-3">Truy Cập Bị Từ Chối</h1>
    <p class="">Bạn không có quyền truy cập trang này.</p>
    <!-- Nút điều hướng quay trở lại trang chủ quản trị -->
    <a href="/admin/dashboard.php" class="btn btn-primary mt-3">
        <i class="bi bi-arrow-left me-2"></i>Về Dashboard
    </a>
</div>
<?php
// Lưu mã HTML vào biến $content và chèn vào layout tổng
$content = ob_get_clean();
require 'layout.php';
