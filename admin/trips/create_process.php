<?php
// admin/trips/create_process.php
require '../../db.php';
require '../auth_check.php';

// Chỉ cho phép xử lý dữ liệu gửi bằng phương thức POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /admin/trips/');
    exit;
}

// Nhập mã xác thực dữ liệu dùng chung (lấy dữ liệu đã lọc và các lỗi vào mảng $errors)
require '_validate.php';

// Nếu có bất kỳ lỗi nào trong quá trình kiểm tra
if (!empty($errors)) {
    // Lưu các lỗi kết hợp cách dòng bằng thẻ <br> vào session flash để hiển thị lên form
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => implode('<br>', $errors)];
    header('Location: /admin/trips/create.php');
    exit;
}

try {
    // Chuẩn bị câu lệnh SQL chèn thông tin chuyến đi mới (sử dụng Prepared Statement chống SQL Injection)
    $stmt = $pdo->prepare("
        INSERT INTO Trip (depart_addr, arrive_addr, type, price, depart_time, arr_time, total_seat)
        VALUES (:from, :to, :type, :price, :dep, :arr, :seats)
    ");
    
    // Thực thi câu lệnh chèn dữ liệu
    $stmt->execute([
        'from'  => $depart_addr,
        'to'    => $arrive_addr,
        'type'  => $type,
        'price' => $price,
        'dep'   => date('Y-m-d H:i:s', $depart_ts), // Chuyển đổi timestamp về định dạng datetime của CSDL
        'arr'   => date('Y-m-d H:i:s', $arrive_ts),
        'seats' => $total_seat,
    ]);

    // Gán thông báo tạo chuyến xe thành công vào session flash
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Tạo chuyến đi thành công!'];
} catch (Exception $e) {
    // Nếu có lỗi hệ thống hoặc lỗi CSDL, lưu thông báo lỗi vào session flash
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Lỗi: ' . $e->getMessage()];
}

// Chuyển hướng về trang danh sách chuyến xe
header('Location: /admin/trips/');
exit;
