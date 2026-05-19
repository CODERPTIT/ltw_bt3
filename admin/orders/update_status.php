<?php
// admin/orders/update_status.php
// Xử lý 3 bước status:
//   pending   → approved    (Admin duyệt: xác nhận giữ chỗ, chưa thu tiền)
//   approved  → confirmed   (Admin thu tiền: cộng vào doanh thu, paid_at = NOW())
//   any       → cancelled   (Huỷ đơn bất kỳ lúc nào trước confirmed)

require '../../db.php';
require '../auth_check.php';

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? $_POST['order_id'] ?? 0);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$is_ajax= isset($_GET['ajax']) || isset($_POST['ajax']);

if ($action === '' && isset($_POST['status'])) {
    $action = match ($_POST['status']) {
        'approved'  => 'approve',
        'confirmed' => 'collect_cash',
        'cancelled' => 'cancel',
        default     => '',
    };
}

if ($is_ajax) {
    header('Content-Type: application/json; charset=utf-8');
}

$return_url = $_POST['return_url'] ?? '';
if (!is_string($return_url) || !str_starts_with($return_url, '/') || str_starts_with($return_url, '//')) {
    $return_url = '/admin/orders/';
}

if (!$id || !in_array($action, ['approve', 'collect_cash', 'cancel'])) {
    if ($is_ajax) {
        echo json_encode(['success' => false, 'msg' => 'Yêu cầu không hợp lệ.']);
        exit;
    }
    header('Location: /admin/orders/');
    exit;
}

try {
    // Lấy đơn hàng hiện tại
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

    if ($action === 'approve' && $current === 'pending') {
        $pdo->prepare("UPDATE `Order` SET status='approved' WHERE order_id=?")->execute([$id]);
        $msg = "Đã duyệt đơn #{$id}. Ghế đã được giữ, chờ khách đến thanh toán.";
        if ($is_ajax) { echo json_encode(['success' => true, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];

    } elseif ($action === 'collect_cash' && $current === 'approved') {
        $pdo->prepare("UPDATE `Order` SET status='confirmed', paid_at=NOW() WHERE order_id=?")->execute([$id]);
        $msg = "Đã xác nhận thu tiền đơn #{$id}. Doanh thu đã được cập nhật.";
        if ($is_ajax) { echo json_encode(['success' => true, 'msg' => $msg]); exit; }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];

    } elseif ($action === 'cancel' && in_array($current, ['pending', 'approved'])) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE `Order` SET status='cancelled' WHERE order_id=?")->execute([$id]);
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
