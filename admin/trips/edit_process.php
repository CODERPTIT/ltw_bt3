<?php
// admin/trips/edit_process.php
require '../../db.php';
require '../auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /admin/trips/');
    exit;
}

$id          = (int)($_POST['id'] ?? 0);
$depart_addr = (int)($_POST['depart_addr'] ?? 0);
$arrive_addr = (int)($_POST['arrive_addr'] ?? 0);
$depart_time = $_POST['depart_time'] ?? '';
$arr_time    = $_POST['arr_time'] ?? '';
$price       = (float)($_POST['price'] ?? 0);
$total_seat  = (int)($_POST['total_seat'] ?? 0);
$type        = trim($_POST['type'] ?? '');

$depart_ts = $depart_time ? strtotime($depart_time) : false;
$arrive_ts = $arr_time ? strtotime($arr_time) : false;

$errors = [];
if (!$id) $errors[] = 'Chuyến đi không hợp lệ.';
if (!$depart_addr) $errors[] = 'Vui lòng chọn điểm đi.';
if (!$arrive_addr) $errors[] = 'Vui lòng chọn điểm đến.';
if ($depart_addr && $depart_addr === $arrive_addr) $errors[] = 'Điểm đi và điểm đến không được trùng nhau.';
if (!$depart_time || !$depart_ts) $errors[] = 'Thời gian khởi hành không hợp lệ.';
if (!$arr_time || !$arrive_ts) $errors[] = 'Thời gian đến không hợp lệ.';
if ($depart_ts && $arrive_ts && $arrive_ts <= $depart_ts) $errors[] = 'Thời gian đến phải sau thời gian khởi hành.';
if ($price <= 0) $errors[] = 'Giá vé không hợp lệ.';
if ($total_seat <= 0) $errors[] = 'Tổng số ghế không hợp lệ.';
if ($type === '') $errors[] = 'Vui lòng chọn loại xe.';

if (!empty($errors)) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => implode('<br>', $errors)];
    header('Location: /admin/trips/edit.php?id=' . $id);
    exit;
}

try {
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
    $stmt->execute([
        'from'  => $depart_addr,
        'to'    => $arrive_addr,
        'dep'   => date('Y-m-d H:i:s', $depart_ts),
        'arr'   => date('Y-m-d H:i:s', $arrive_ts),
        'price' => $price,
        'seats' => $total_seat,
        'type'  => $type,
        'id'    => $id,
    ]);

    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Cập nhật chuyến đi thành công!'];
} catch (Exception $e) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Lỗi: ' . $e->getMessage()];
}

header('Location: /admin/trips/');
exit;
