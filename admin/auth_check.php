<?php
// admin/auth_check.php
// File này được include ở tất cả các trang quản trị để kiểm tra quyền truy cập

// Khởi tạo phiên làm việc (Session) nếu chưa có
if (session_status() === PHP_SESSION_NONE) session_start();

// Kiểm tra trạng thái đăng nhập, nếu chưa đăng nhập thì đẩy về trang login
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Kiểm tra quyền (Role) của người dùng, chỉ cho phép 'admin' được phép đi tiếp
if (($_SESSION['user_role'] ?? '') !== 'admin') {
    // Nếu không phải admin, đẩy về trang thông báo từ chối truy cập
    header('Location: /admin/access_denied.php');
    exit;
}

// Cập nhật lại tên hiển thị của Admin (tiện ích đồng bộ tên không cần đăng nhập lại)
$_SESSION['full_name'] = 'Nguyễn Văn Hiếu';

/**
 * Hàm lấy thông báo flash (thông báo lỗi/thành công tạm thời) từ Session và tạo mã HTML hiển thị
 * @return string Đoạn mã HTML chứa thông báo Bootstrap Alert (nếu có)
 */
function flashMessage(): string {
    if (!isset($_SESSION['flash'])) return '';
    $f   = $_SESSION['flash'];
    unset($_SESSION['flash']); // Xóa thông báo khỏi session sau khi đã lấy ra
    $msg = htmlspecialchars($f['msg']);
    // Phân loại thông báo (thành công, lỗi, cảnh báo, thông tin)
    $type = in_array($f['type'], ['success','danger','warning','info']) ? $f['type'] : 'info';
    return "<div class=\"alert alert-{$type} alert-dismissible fade show\" role=\"alert\">
                {$msg}
                <button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>
            </div>";
}

// Bộ đếm số lượng đơn hàng đang chờ duyệt để hiển thị badge đỏ trên thanh Sidebar
global $pdo;
$pending_count = 0;
try {
    require_once __DIR__ . '/../db.php';
    // Đếm tổng số đơn có trạng thái 'pending'
    $pending_count = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn();
} catch (Exception $e) { 
    /* Bỏ qua lỗi kết nối database ở đây nếu có để không làm sập giao diện */ 
}
