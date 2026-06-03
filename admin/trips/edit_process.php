<?php
// admin/trips/edit_process.php
require '../../db.php';
require '../auth_check.php';

// Chỉ cho phép xử lý dữ liệu gửi bằng phương thức POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /admin/trips/');
    exit;
}

// Lấy ID chuyến đi cần cập nhật từ form gửi lên
$id = (int)($_POST['id'] ?? 0);

// Nhập mã xác thực dữ liệu dùng chung (lấy dữ liệu đã lọc và các lỗi vào mảng $errors)
require '_validate.php';

// Bổ sung kiểm tra ID chuyến xe hợp lệ
if (!$id) {
    $errors[] = 'Chuyến đi không hợp lệ.';
}

// Nếu có bất kỳ lỗi nào trong quá trình kiểm tra
if (!empty($errors)) {
    // Lưu các lỗi kết hợp cách dòng bằng thẻ <br> vào session flash để hiển thị lên form sửa
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => implode('<br>', $errors)];
    header('Location: /admin/trips/edit.php?id=' . $id);
    exit;
}

try {
    // Chuẩn bị câu lệnh SQL cập nhật chuyến đi (sử dụng Prepared Statement chống SQL Injection)
    $stmt = $pdo->prepare("
        UPDATE Trip
        SET depart_addr = :from,
            arrive_addr = :to,
            depart_time = :dep,
            arr_time = :arr,
            price = :price,
            total_seat = :seats,
            type = :type
        WHERE trip_id = :id
    ");
    
    // Thực thi câu lệnh cập nhật
    $stmt->execute([
        'from'  => $depart_addr,
        'to'    => $arrive_addr,
        'dep'   => date('Y-m-d H:i:s', $depart_ts), // Chuyển đổi timestamp về định dạng datetime của CSDL
        'arr'   => date('Y-m-d H:i:s', $arrive_ts),
        'price' => $price,
        'seats' => $total_seat,
        'type'  => $type,
        'id'    => $id,
    ]);

    // Gán thông báo cập nhật thành công vào session flash
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Cập nhật chuyến đi thành công!'];
} catch (Exception $e) {
    // Nếu có lỗi hệ thống hoặc lỗi CSDL, lưu thông báo lỗi vào session flash
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Lỗi: ' . $e->getMessage()];
}

// Chuyển hướng về trang danh sách chuyến xe
header('Location: /admin/trips/');
exit;
