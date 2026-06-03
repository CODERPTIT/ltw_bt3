<?php
// admin/trips/create.php
require '../../db.php';
require '../auth_check.php';

// Tiêu đề của trang hiển thị
$page_title = 'Tạo Chuyến Đi';

// Lấy danh sách toàn bộ các bến xe trong hệ thống, sắp xếp theo tên bến để hiển thị lên hộp chọn (Select)
$locations = $pdo->query("SELECT loca_id AS id, station AS name, province AS city FROM Location ORDER BY station")->fetchAll();

// Các giá trị mặc định cho form tạo chuyến xe mới (để tránh lỗi biến undefined khi nạp layout dùng chung)
$trip = [
    'trip_id' => '',
    'depart_addr' => '',
    'arrive_addr' => '',
    'type' => 'Giường Nằm',
    'total_seat' => 40,
    'price' => '',
    'depart_time' => '',
    'arr_time' => ''
];

// Cấu hình các thông số Form gửi đi
$action_url = 'create_process.php'; // Đường dẫn xử lý form tạo
$submit_btn_text = 'Tạo Chuyến';     // Nhãn nút bấm lưu

// Bắt đầu bộ đệm đầu ra để lưu mã HTML sinh ra từ layout
ob_start();
include '_form_layout.php';
$content = ob_get_clean(); // Lưu toàn bộ HTML vào biến $content

// Định nghĩa đoạn JavaScript chèn thêm ở cuối trang
$extra_js = <<<JS
<script>
// Lắng nghe sự kiện gửi form tạo chuyến đi
document.getElementById('tripForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    // Thay đổi trạng thái nút để người dùng biết hệ thống đang xử lý và khóa nút (chống double submission)
    btn.innerHTML = '<i class="bi bi-circle"></i> Đang tạo...';
    btn.disabled = true;
});
</script>
JS;

// Nạp file giao diện chính của hệ thống Admin để hoàn thiện trang web
require '../layout.php';
