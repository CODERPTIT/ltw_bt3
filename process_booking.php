<?php
// process_booking.php — Xử lý đặt vé với transaction + lock
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }

$trip_id        = (int)($_POST['trip_id'] ?? 0);
$name           = trim($_POST['name'] ?? '');
$phone          = trim($_POST['phone'] ?? '');
$email          = trim($_POST['email'] ?? '');
$seat_codes     = array_filter(array_map('trim', explode(',', $_POST['selected_seats'] ?? '')));
$seat_codes     = array_values(array_unique($seat_codes));
$payment_method = in_array($_POST['payment_method'] ?? '', ['cash','transfer']) ? $_POST['payment_method'] : 'cash';
$pickup_type    = in_array($_POST['pickup_type'] ?? '', ['station','custom']) ? $_POST['pickup_type'] : 'station';
$pickup_addr    = trim($_POST['pickup_address'] ?? '');
if ($pickup_type === 'station') $pickup_addr = null;

// Validate cơ bản
if (!$trip_id || empty($name) || empty($phone) || empty($seat_codes)) {
    $_SESSION['booking_error'] = 'Dữ liệu không hợp lệ. Vui lòng thử lại.';
    header("Location: /booking.php?trip_id={$trip_id}");
    exit;
}

if (count($seat_codes) > 5) {
    $_SESSION['booking_error'] = 'Bạn chỉ được chọn tối đa 5 ghế mỗi lần đặt.';
    header("Location: /booking.php?trip_id={$trip_id}");
    exit;
}

foreach ($seat_codes as $seat_code) {
    if (!preg_match('/^[A-Z][0-9]{2}$/', $seat_code)) {
        $_SESSION['booking_error'] = 'Mã ghế không hợp lệ.';
        header("Location: /booking.php?trip_id={$trip_id}");
        exit;
    }
}

if (!preg_match('/^(0|\+84)[0-9]{9}$/', str_replace(' ', '', $phone))) {
    $_SESSION['booking_error'] = 'Số điện thoại không hợp lệ.';
    header("Location: /booking.php?trip_id={$trip_id}");
    exit;
}

// Kiểm tra chuyến còn hợp lệ (scheduled, chưa khởi hành)
$trip_stmt = $pdo->prepare("
    SELECT total_seat, type
    FROM Trip
    WHERE trip_id = ?
      AND status = 'scheduled'
      AND is_template = 0
      AND depart_time > NOW()
");
$trip_stmt->execute([$trip_id]);
$trip_meta = $trip_stmt->fetch();
if (!$trip_meta) {
    $_SESSION['booking_error'] = 'Chuyến đi không còn hợp lệ.';
    header("Location: /");
    exit;
}

$valid_seats  = [];
$total_seats  = (int)$trip_meta['total_seat'];
if ($total_seats >= 20 && stripos($trip_meta['type'], 'gh') === false) {
    $half = (int)ceil($total_seats / 2);
    for ($i = 1; $i <= $half; $i++) {
        $valid_seats[] = 'A' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
    }
    for ($i = 1; $i <= ($total_seats - $half); $i++) {
        $valid_seats[] = 'B' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
    }
} else {
    for ($i = 1; $i <= $total_seats; $i++) {
        $valid_seats[] = 'S' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
    }
}

if (array_diff($seat_codes, $valid_seats)) {
    $_SESSION['booking_error'] = 'Mã ghế không thuộc chuyến đi này.';
    header("Location: /booking.php?trip_id={$trip_id}");
    exit;
}

$pdo->beginTransaction();
try {
    // 1. Kiểm tra khóa: LOCK bảng để tránh 2 request cùng đặt 1 ghế
    $placeholders = implode(',', array_fill(0, count($seat_codes), '?'));

    $check = $pdo->prepare("
        SELECT s.seat_code FROM Seat s
        WHERE s.seat_code IN ($placeholders)
          AND s.trip_id = ?
          AND s.is_active = 1
        FOR UPDATE
    ");
    $check->execute([...$seat_codes, $trip_id]);
    $already_booked = $check->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($already_booked)) {
        throw new Exception('Một số ghế (' . implode(', ', $already_booked) . ') vừa được người khác đặt. Vui lòng chọn lại.');
    }

    // 2. Tính tổng tiền (lock trip để chắc chắn giá không thay đổi)
    $price_stmt = $pdo->prepare("
        SELECT price
        FROM Trip
        WHERE trip_id = ?
          AND status = 'scheduled'
          AND is_template = 0
          AND depart_time > NOW()
        FOR UPDATE
    ");
    $price_stmt->execute([$trip_id]);
    $price = $price_stmt->fetchColumn();

    if ($price === false) {
        throw new Exception('Chuyến đi không còn hợp lệ. Vui lòng tìm chuyến khác.');
    }

    $total = $price * count($seat_codes);

    // 3. Khách hàng
    $cus_stmt = $pdo->prepare("SELECT cus_id FROM Customer WHERE phoneNum = ?");
    $cus_stmt->execute([$phone]);
    $cus_id = $cus_stmt->fetchColumn();

    if (!$cus_id) {
        $ins_cus = $pdo->prepare("INSERT INTO Customer (name, phoneNum, email) VALUES (?, ?, ?)");
        $ins_cus->execute([$name, $phone, $email ?: null]);
        $cus_id = $pdo->lastInsertId();
    } else {
        $upd_cus = $pdo->prepare("UPDATE Customer SET name = ?, email = ? WHERE cus_id = ?");
        $upd_cus->execute([$name, $email ?: null, $cus_id]);
    }

    // 4. Tạo đơn hàng — status = 'pending', expires_at = +24 giờ
    $ticket_code = 'TS-' . strtoupper(substr(uniqid(), -6));
    $order_stmt  = $pdo->prepare("
        INSERT INTO `Order` (ticket_code, cus_id, trip_id, total, status, payment_method, pickup_type, pickup_address, expires_at)
        VALUES (?, ?, ?, ?, 'pending', ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))
    ");
    $order_stmt->execute([$ticket_code, $cus_id, $trip_id, $total, $payment_method, $pickup_type, $pickup_addr]);
    $order_id = $pdo->lastInsertId();

    // 5. Ghi chi tiết ghế
    $detail_stmt = $pdo->prepare("INSERT INTO Seat (order_id, trip_id, seat_code, is_active) VALUES (?, ?, ?, 1)");
    foreach ($seat_codes as $sc) {
        $detail_stmt->execute([$order_id, $trip_id, $sc]);
    }

    $pdo->commit();

    // Xoá session checkout
    unset($_SESSION['checkout']);

    // Redirect đến trang kết quả — dùng ticket_code thay order_id (khó đoán hơn)
    header("Location: /result.php?code={$ticket_code}");
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    $_SESSION['booking_error'] = ($e instanceof PDOException && $e->getCode() === '23000')
        ? 'Một số ghế vừa được người khác đặt. Vui lòng chọn lại.'
        : $e->getMessage();
    header("Location: /booking.php?trip_id={$trip_id}&error=1");
    exit;
}
