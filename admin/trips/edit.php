<?php
// admin/trips/edit.php
require '../../db.php';
require '../auth_check.php';

// Lấy ID chuyến đi cần chỉnh sửa từ URL (ví dụ: edit.php?id=12)
$id = (int)($_GET['id'] ?? 0);
if (!$id) { 
    header('Location: /admin/trips/'); 
    exit; 
}

// Truy vấn thông tin chi tiết của chuyến đi cần sửa
$trip = $pdo->prepare("
    SELECT t.*, l1.station AS from_loc, l2.station AS to_loc
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE t.trip_id = ?
");
$trip->execute([$id]);
$trip = $trip->fetch();

// Nếu không tìm thấy chuyến đi tương ứng với ID, quay về danh sách chuyến
if (!$trip) { 
    header('Location: /admin/trips/'); 
    exit; 
}

// Lấy danh sách toàn bộ các bến xe trong hệ thống, sắp xếp theo tên bến để hiển thị lên hộp chọn (Select)
$locations = $pdo->query("SELECT loca_id AS id, station AS name, province AS city FROM Location ORDER BY station")->fetchAll();

// Cấu hình các thông số Form gửi đi cho luồng Chỉnh sửa
$page_title = 'Chỉnh Sửa Chuyến #' . $id; // Tiêu đề trang
$action_url = 'edit_process.php';       // Đường dẫn xử lý form sửa
$submit_btn_text = 'Lưu thay đổi';      // Nhãn nút bấm lưu

// Bắt đầu bộ đệm đầu ra để lưu mã HTML sinh ra từ layout
ob_start();
include '_form_layout.php';
$content = ob_get_clean(); // Lưu toàn bộ HTML vào biến $content

// Định nghĩa đoạn JavaScript chèn thêm ở cuối trang
$extra_js = <<<JS
<script>
// Lắng nghe sự kiện gửi form chỉnh sửa chuyến đi
document.getElementById('tripForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    // Thay đổi trạng thái nút để người dùng biết hệ thống đang xử lý và khóa nút (chống double submission)
    btn.innerHTML = '<i class="bi bi-circle"></i> Đang lưu...';
    btn.disabled = true;
});
</script>
JS;

// Nạp file giao diện chính của hệ thống Admin để hoàn thiện trang web
require '../layout.php';
