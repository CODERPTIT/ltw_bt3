<?php
// admin/trips/_validate.php
// File này dùng chung để xác thực và làm sạch dữ liệu đầu vào cho cả hai luồng Thêm mới và Chỉnh sửa chuyến đi

// Nhận và ép kiểu dữ liệu từ Form POST để tránh lỗi bảo mật và sai định dạng dữ liệu
$depart_addr = (int)($_POST['depart_addr'] ?? 0); // ID của bến đi (số nguyên)
$arrive_addr = (int)($_POST['arrive_addr'] ?? 0); // ID của bến đến (số nguyên)
$depart_time = $_POST['depart_time'] ?? '';       // Chuỗi ngày giờ khởi hành
$arr_time    = $_POST['arr_time'] ?? '';          // Chuỗi ngày giờ dự kiến đến
$price       = (float)($_POST['price'] ?? 0);     // Giá vé (số thực)
$total_seat  = (int)($_POST['total_seat'] ?? 0);   // Tổng số ghế (số nguyên)
$type        = trim($_POST['type'] ?? '');        // Loại xe (cắt bỏ khoảng trắng thừa)

// Chuyển đổi định dạng ngày giờ sang mã Unix Timestamp để dễ so sánh thời gian
$depart_ts = $depart_time ? strtotime($depart_time) : false;
$arrive_ts = $arr_time ? strtotime($arr_time) : false;

$errors = []; // Mảng chứa danh sách các thông báo lỗi phát hiện được

// 1. Kiểm tra tính hợp lệ của Địa điểm
if (!$depart_addr) {
    $errors[] = 'Vui lòng chọn điểm đi.';
}
if (!$arrive_addr) {
    $errors[] = 'Vui lòng chọn điểm đến.';
}
if ($depart_addr && $depart_addr === $arrive_addr) {
    $errors[] = 'Điểm đi và điểm đến không được trùng nhau.';
}

// 2. Kiểm tra tính hợp lệ của Thời gian chạy
if (!$depart_time || !$depart_ts) {
    $errors[] = 'Thời gian khởi hành không hợp lệ.';
}
if (!$arr_time || !$arrive_ts) {
    $errors[] = 'Thời gian đến không hợp lệ.';
}
if ($depart_ts && $arrive_ts && $arrive_ts <= $depart_ts) {
    $errors[] = 'Thời gian đến phải sau thời gian khởi hành.';
}

// 3. Kiểm tra tính hợp lệ của các thông số khác (Giá vé, ghế ngồi, loại xe)
if ($price <= 0) {
    $errors[] = 'Giá vé không hợp lệ.';
}
if ($total_seat <= 0) {
    $errors[] = 'Tổng số ghế không hợp lệ.';
}
if ($type === '') {
    $errors[] = 'Vui lòng chọn loại xe.';
}
