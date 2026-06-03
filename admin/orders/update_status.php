<?php
// admin/orders/update_status.php
// File này xử lý các thao tác cập nhật trạng thái đơn hàng (Duyệt, Thu tiền, Huỷ)
// Hỗ trợ cả request dạng POST/GET thông thường và request AJAX

require '../../db.php';
require '../auth_check.php';

// Lấy ID đơn hàng và hành động (action) từ request
$id     = (int)($_GET['id'] ?? $_POST['id'] ?? $_POST['order_id'] ?? 0);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$is_ajax= isset($_GET['ajax']) || isset($_POST['ajax']);

// Ánh xạ trạng thái từ POST status sang action tương ứng nếu có
if ($action === '' && isset($_POST['status'])) {
    $action = match ($_POST['status']) {
        'approved'  => 'approve',
        'confirmed' => 'collect_cash',
        'cancelled' => 'cancel',
        default     => '',
    };
}

// Nếu là request AJAX, set header trả về JSON
if ($is_ajax) {
    header('Content-Type: application/json; charset=utf-8');
}

// Xác định URL để quay lại sau khi thực hiện xong
$return_url = $_POST['return_url'] ?? '';
if (!is_string($return_url) || !str_starts_with($return_url, '/') || str_starts_with($return_url, '//')) {
    $return_url = '/admin/orders/';
}

// Kiểm tra tính hợp lệ của ID và action
if (!$id || !in_array($action, ['approve', 'collect_cash', 'cancel'])) {
    if ($is_ajax) {
        echo json_encode(['success' => false, 'msg' => 'Yêu cầu không hợp lệ.']);
        exit;
    }
    header('Location: /admin/orders/');
    exit;
}

try {
    // Lấy trạng thái hiện tại của đơn hàng
    $order = $pdo->prepare("SELECT status, payment_method FROM `Order` WHERE order_id = ?");
    $order->execute([$id]);
    $o = $order->fetch();

    if (!$o) {
        $msg = "Không tìm thấy đơn hàng #{$id}.";
        if ($is_ajax) { echo json_encode(['success' => false, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => $msg];
        header('Location: ' . $return_url);
        exit;
    }

    $current = $o['status'];

    // Xử lý Duyệt đơn hàng (Pending -> Approved)
    if ($action === 'approve' && $current === 'pending') {
        $pdo->prepare("UPDATE `Order` SET status='approved' WHERE order_id=?")->execute([$id]);
        $msg = "Đã duyệt đơn #{$id}. Ghế đã được giữ, chờ khách đến thanh toán.";
        if ($is_ajax) { echo json_encode(['success' => true, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];

    // Xử lý Xác nhận thu tiền (Approved -> Confirmed)
    } elseif ($action === 'collect_cash' && $current === 'approved') {
        $pdo->prepare("UPDATE `Order` SET status='confirmed', paid_at=NOW() WHERE order_id=?")->execute([$id]);
        $msg = "Đã xác nhận thu tiền đơn #{$id}. Doanh thu đã được cập nhật.";
        if ($is_ajax) { echo json_encode(['success' => true, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];

    // Xử lý Huỷ đơn hàng (Chỉ cho phép huỷ khi chưa thanh toán)
    } elseif ($action === 'cancel' && in_array($current, ['pending', 'approved'])) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE `Order` SET status='cancelled' WHERE order_id=?")->execute([$id]);
        // Xóa liên kết ghế để nhả ghế trống lại cho chuyến xe
        $pdo->prepare("UPDATE Seat SET is_active=NULL WHERE order_id=?")->execute([$id]);
        $pdo->commit();
        
        $msg = "Đã huỷ đơn hàng #{$id}.";
        if ($is_ajax) { echo json_encode(['success' => true, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];

    } else {
        $msg = "Thao tác không hợp lệ với trạng thái hiện tại ({$current}).";
        if ($is_ajax) { echo json_encode(['success' => false, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => $msg];
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $msg = 'Lỗi: ' . $e->getMessage();
    if ($is_ajax) { echo json_encode(['success' => false, 'msg' => $msg]); exit; }
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => $msg];
}

// Redirect về trang gốc (nếu không phải AJAX)
$ref = $return_url !== '/admin/orders/' ? $return_url : ($_SERVER['HTTP_REFERER'] ?? '');
if (str_contains($ref, 'detail.php')) {
    header("Location: /admin/orders/detail.php?id={$id}");
} elseif (is_string($ref) && str_starts_with($ref, '/') && !str_starts_with($ref, '//')) {
    header("Location: {$ref}");
} else {
    header('Location: /admin/orders/');
}
exit;
