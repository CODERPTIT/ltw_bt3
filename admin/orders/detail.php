<?php
/**
 * admin/orders/detail.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - Hiển thị thông tin Chi tiết của một Đơn hàng cụ thể dựa vào `id` trên URL.
 * - Giao diện được thiết kế dạng thẻ (Card) chia làm 3 phần: Thông tin đơn hàng (trạng thái, mã vé, tiền), 
 *   Thông tin khách hàng (tên, SĐT, email), và Thông tin hành trình (bến đi, bến đến, danh sách mã ghế).
 * - Cung cấp các nút Action cho Admin thao tác trực tiếp: Duyệt giữ chỗ, Xác nhận thu tiền mặt, Huỷ vé, In vé.
 * - Các nút thao tác sẽ POST sang file `update_status.php` để xử lý CSDL và quay ngược trở lại trang này.
 */
// admin/orders/detail.php
require '../../db.php';
require '../auth_check.php';

$id = (int)($_GET['id'] ?? 0); // Lấy mã đơn hàng từ URL
if (!$id) { header('Location: /admin/orders/'); exit; }

// --- 1. LẤY THÔNG TIN CHUNG CỦA ĐƠN HÀNG VÀ CHUYẾN ĐI ---
$order = $pdo->prepare("
    SELECT o.order_id AS id, o.ticket_code, c.name AS customer_name, c.phoneNum AS phone, c.email, o.total AS total_amount, o.status, o.booking_date AS created_at,
           o.payment_method, o.paid_at, o.pickup_type, o.pickup_address,
           t.depart_time AS departure_time, t.price AS price_base,
           
           -- Nối bảng để lấy tên Bến Đi và Tỉnh Đi
           l1.station AS from_loc, l1.province AS from_addr,
           -- Nối bảng để lấy tên Bến Đến và Tỉnh Đến
           l2.station AS to_loc,   l2.province AS to_addr,
           
           -- Fake Biển số xe vì Database chưa có bảng Xe (Vehicle) chi tiết
           'Tự động cấp' AS license_plate, 'Xe ' AS vehicle_name, t.type AS vehicle_type

    FROM `Order` o
    JOIN Customer c    ON o.cus_id = c.cus_id
    JOIN Trip t        ON o.trip_id = t.trip_id
    JOIN Location l1   ON t.depart_addr = l1.loca_id
    JOIN Location l2   ON t.arrive_addr = l2.loca_id
    WHERE o.order_id = ?
");
$order->execute([$id]);
$order = $order->fetch();

// Nếu không tìm thấy đơn, chuyển hướng về trang danh sách
if (!$order) { header('Location: /admin/orders/'); exit; }

// --- 2. LẤY DANH SÁCH MÃ GHẾ ĐÃ ĐẶT CHO ĐƠN NÀY ---
$seats = $pdo->prepare("
    SELECT seat_code, 'standard' AS seat_type FROM Seat
    WHERE order_id = ?
    ORDER BY seat_code -- Sắp xếp theo tên ghế (VD: A01, A02)
");
$seats->execute([$id]);
$seats = $seats->fetchAll();

$page_title = 'Chi Tiết Đơn #' . $id;

ob_start();
?>
<div id="order-detail-page">

<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <span>Hệ thống</span>
            <span class="mx-2">/</span>
            <a href="index.php" class="text-warning">Quản lý vé & Đơn</a>
            <span class="mx-2">/</span>
            <span class="text-muted">Chi tiết đơn</span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark d-flex align-items-center gap-3">
            <i class="bi bi-receipt"></i> Chi Tiết Đơn #<?= $id ?>
        </h2>
    </div>
    <div class="d-flex gap-2">
        <a href="print_ticket.php?id=<?= $id ?>" target="_blank" class="px-4 py-2 rounded-3 bg-primary text-white fw-bold d-flex align-items-center gap-2 shadow-sm">
            <i class="bi bi-printer"></i> In vé
        </a>
        <a href="index.php" class="px-4 py-2 rounded-3 border border-secondary-subtle text-muted fw-bold d-flex align-items-center gap-2">
            <i class="bi bi-arrow-left"></i> Quay lại
        </a>
    </div>
</header>

<div class="row row-cols-1 row-cols-lg-3 g-4">
    <!-- Left: Order Info -->
    <div class="col-lg-8 space-y-8">
        
        <!-- Thông tin khách hàng -->
        <div class="bg-body rounded-3 border border-secondary-subtle shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary d-flex justify-content-between align-items-center">
                <h5 class="fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <span><i class="bi bi-person"></i></span> Thông tin khách hàng
                </h5>
                <?php if ($order['status'] === 'pending'): ?>
                    <span class="bg-warning-subtle text-warning px-3 py-1 rounded-pill small fw-bold d-flex align-items-center gap-1 border border-warning-subtle text-nowrap" style="width:auto; height:auto;"><span><i class="bi bi-clock"></i></span> Chờ duyệt</span>
                <?php elseif ($order['status'] === 'approved'): ?>
                    <span class="bg-primary-subtle text-primary px-3 py-1 rounded-pill small fw-bold d-flex align-items-center gap-1 border border-primary-subtle text-nowrap" style="width:auto; height:auto;"><span><i class="bi bi-cash-coin"></i></span> Chờ thu tiền</span>
                <?php elseif ($order['status'] === 'confirmed'): ?>
                    <span class="bg-success-subtle text-success px-3 py-1 rounded-pill small fw-bold d-flex align-items-center gap-1 border border-success-subtle text-nowrap" style="width:auto; height:auto;"><span><i class="bi bi-check-circle"></i></span> Đã xác nhận</span>
                <?php else: ?>
                    <span class="bg-danger-subtle text-danger px-3 py-1 rounded-pill small fw-bold d-flex align-items-center gap-1 border text-nowrap" style="width:auto; height:auto;"><span><i class="bi bi-x-circle"></i></span> Đã huỷ</span>
                <?php endif; ?>
            </div>
            <div class="p-4">
                <div class="row row-cols-1 row-cols-md-2 g-4">
                    <div>
                        <p class="small text-muted mb-1 text-uppercase fw-bold">Họ tên</p>
                        <p class="fs-5 fw-bold text-dark"><?= htmlspecialchars($order['customer_name']) ?></p>
                    </div>
                    <div>
                        <p class="small text-muted mb-1 text-uppercase fw-bold">Số điện thoại</p>
                        <p class="fs-5 fw-bold text-dark"><?= htmlspecialchars($order['phone']) ?></p>
                    </div>
                    <div>
                        <p class="small text-muted mb-1 text-uppercase fw-bold">Email</p>
                        <p class="fs-5 fw-bold text-dark"><?= $order['email'] ? htmlspecialchars($order['email']) : '<span class="text-muted fw-normal">—</span>' ?></p>
                    </div>
                    <div>
                        <p class="small text-muted mb-1 text-uppercase fw-bold">Thời gian đặt</p>
                        <p class="fs-5 fw-bold text-dark"><?= date('d/m/Y H:i:s', strtotime($order['created_at'])) ?></p>
                    </div>
                </div>
                
                <hr class="border-secondary-subtle my-6">
                
                <!-- Pickup Info -->
                <div class="bg-body p-4 rounded-3 border d-flex align-items-start gap-3">
                    <span class="text-dark fs-5"><i class="bi bi-geo-alt"></i></span>
                    <div>
                        <p class="small text-muted mb-1 fw-bold text-uppercase text-nowrap">Địa điểm đón khách</p>
                        <?php if ($order['pickup_type'] === 'station'): ?>
                            <p class="fw-bold text-dark">Tự đến bến xe</p>
                            <p class="small text-muted mt-1"><?= htmlspecialchars($order['from_loc']) ?> (<?= htmlspecialchars($order['from_addr']) ?>)</p>
                        <?php else: ?>
                            <p class="fw-bold text-warning">Đón tận nơi</p>
                            <p class="small text-muted mt-1"><?= htmlspecialchars($order['pickup_address']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>


        <!-- Thông tin chuyến đi -->
        <div class="bg-body rounded-3 border border-secondary-subtle shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
                <h5 class="fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <span><i class="bi bi-signpost-split"></i></span> Thông tin chuyến đi
                </h5>
            </div>
            <div class="p-4">
                <div class="d-flex flex-column flex-md-row align-items-center gap-4 mb-4 bg-body-tertiary p-4 rounded-3 border border-secondary-subtle">
                    <div class="flex-grow-1 text-center">
                        <div class="fs-5 fw-bold text-dark"><?= htmlspecialchars($order['from_loc']) ?></div>
                        <div class="small text-muted mt-1"><?= htmlspecialchars($order['from_addr'] ?? '') ?></div>
                    </div>
                    <div class="d-flex flex-column align-items-center flex-grow-1 px-3">
                        <i class="bi bi-arrow-right"></i>
                        <div class="bg-warning text-white px-3 py-1 rounded-pill small fw-bold shadow-sm">
                            <?= date('H:i d/m/Y', strtotime($order['departure_time'])) ?>
                        </div>
                    </div>
                    <div class="flex-grow-1 text-center">
                        <div class="fs-5 fw-bold text-dark"><?= htmlspecialchars($order['to_loc']) ?></div>
                        <div class="small text-muted mt-1"><?= htmlspecialchars($order['to_addr'] ?? '') ?></div>
                    </div>
                </div>
                
                <hr class="border-secondary-subtle mb-4">
                
                <div class="row row-cols-1 row-cols-md-3 g-4">
                    <div class="bg-body p-4 rounded-3 border">
                        <p class="small text-muted mb-1 fw-bold">Xe</p>
                        <p class="fw-bold text-dark"><?= htmlspecialchars($order['license_plate']) ?> — <?= htmlspecialchars($order['vehicle_name']) ?></p>
                    </div>
                    <div class="bg-body p-4 rounded-3 border">
                        <p class="small text-muted mb-1 fw-bold">Loại xe</p>
                        <p class="fw-bold text-dark"><?= ucfirst($order['vehicle_type']) ?></p>
                    </div>
                    <div class="bg-body p-4 rounded-3 border">
                        <p class="small text-muted mb-1 fw-bold">Giá/ghế</p>
                        <p class="fw-bold text-success"><?= number_format($order['price_base']) ?>đ</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right: Summary + Actions -->
    <div class="space-y-6">
        
        <div class="bg-body rounded-3 border border-secondary-subtle shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
                <h5 class="fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <span><i class="bi bi-person-square"></i></span> Ghế đã đặt (<?= count($seats) ?>)
                </h5>
            </div>
            <div class="p-4">
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <?php foreach ($seats as $seat): ?>
                    <span class="d-inline-flex align-items-center justify-content-center bg-primary text-body rounded-3 fw-bold shadow-sm border border-primary" style="width: 48px; height: 48px;">
                        <?= htmlspecialchars($seat['seat_code']) ?: '?' ?>
                    </span>
                    <?php endforeach; ?>
                </div>
                
                <hr class="border-secondary-subtle mb-3">
                
                <div class="">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted fw-medium">Số ghế:</span>
                        <span class="fw-bold text-dark"><?= count($seats) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted fw-medium">Giá/ghế:</span>
                        <span class="fw-bold text-dark"><?= number_format($order['price_base']) ?>đ</span>
                    </div>
                </div>
                
                <hr class="border-secondary-subtle my-4">
                
                <div class="d-flex justify-content-between align-items-center bg-body-tertiary p-4 rounded-3 border border-secondary-subtle">
                    <span class="fw-bold text-dark">Tổng tiền:</span>
                    <span class="fs-4 fw-bold text-success"><?= number_format($order['total_amount']) ?>đ</span>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <?php if ($order['status'] === 'pending'): ?>
        <div class="bg-body p-4 rounded-3 border border-2 border-warning-subtle shadow">
            <div class="d-flex flex-column gap-3">
                <a href="update_status.php?id=<?= $id ?>&action=approve"
                   data-confirm="Xác nhận duyệt chỗ cho đơn hàng #<?= $id ?>?"
                   class="js-detail-order-action w-100 bg-warning-subtle text-warning py-3 rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-sm">
                    <i class="bi bi-person-check"></i> Duyệt Giữ Chỗ
                </a>
                <a href="update_status.php?id=<?= $id ?>&action=cancel"
                   data-confirm="Huỷ đơn hàng #<?= $id ?>?"
                   class="js-detail-order-action w-100 bg-danger-subtle text-danger py-3 rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-x-circle"></i> Huỷ Đơn
                </a>
            </div>
        </div>
        
        <?php elseif ($order['status'] === 'approved'): ?>
        <div class="bg-body p-4 rounded-3 border border-2 border-primary-subtle shadow">
            <div class="d-flex flex-column gap-3">
                <a href="update_status.php?id=<?= $id ?>&action=collect_cash"
                   data-confirm="Xác nhận đã thu tiền đơn hàng #<?= $id ?>?"
                   class="js-detail-order-action w-100 bg-success-subtle text-success py-3 rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-sm">
                    <i class="bi bi-cash-coin"></i> Đã Thu Tiền (Hoàn Tất)
                </a>
                <a href="update_status.php?id=<?= $id ?>&action=cancel"
                   data-confirm="Huỷ đơn hàng #<?= $id ?>?"
                   class="js-detail-order-action w-100 bg-danger-subtle text-danger py-3 rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-x-circle"></i> Huỷ Đơn
                </a>
            </div>
        </div>

        <?php elseif ($order['status'] === 'confirmed'): ?>
        <div class="bg-success-subtle p-4 rounded-3 border border-success-subtle text-center shadow-sm">
            <i class="bi bi-check-circle"></i>
            <h3 class="fs-5 fw-bold text-success mb-1">Đơn đã hoàn tất</h3>
            <p class="small">Tiền vé đã được thu (Lúc <?= date('H:i d/m', strtotime($order['paid_at'])) ?>)</p>
        </div>
        
        <?php else: ?>
        <div class="p-4 rounded-3 border text-center shadow-sm">
            <i class="bi bi-x-circle"></i>
            <h3 class="fs-5 fw-bold text-danger mb-1">Đơn đã bị huỷ</h3>
        </div>
        <?php endif; ?>
    </div>
</div>

</div>

<?php
$content = ob_get_clean();
$extra_js = <<<JS
<script>
(function () {
    function showOrderDetailToast(message, success = true) {
        const old = document.querySelector('.order-detail-toast');
        if (old) old.remove();
        const toast = document.createElement('div');
        toast.className = 'order-detail-toast alert ' + (success ? 'alert-success' : 'alert-danger') + ' d-flex align-items-center gap-2';
        toast.style.cssText = 'position:fixed;top:22px;right:24px;z-index:2100;max-width:420px;box-shadow:0 16px 34px rgba(15,23,42,.18);';
        toast.innerHTML = '<i class="bi ' + (success ? 'bi-check-circle' : 'bi-exclamation-triangle') + '"></i><span class="fw-medium"></span>';
        toast.querySelector('span').textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 2600);
    }

    function refreshOrderDetail() {
        return fetch(window.location.href, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache'
            }
        })
        .then(response => response.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const current = document.getElementById('order-detail-page');
            const next = doc.getElementById('order-detail-page');
            if (current && next) {
                current.replaceWith(next);
                bindOrderDetailAjax();
            }
        });
    }

    function bindOrderDetailAjax() {
        document.querySelectorAll('.js-detail-order-action').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                if (!confirm(link.dataset.confirm || 'Xác nhận thao tác này?')) return;

                link.style.pointerEvents = 'none';
                link.style.opacity = '.65';
                const url = link.href + (link.href.includes('?') ? '&' : '?') + 'ajax=1';

                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(response => response.json())
                    .then(data => {
                        if (!data.success) {
                            showOrderDetailToast(data.msg || 'Có lỗi xảy ra.', false);
                            return;
                        }
                        showOrderDetailToast(data.msg || 'Đã cập nhật.');
                        return refreshOrderDetail();
                    })
                    .catch(() => showOrderDetailToast('Lỗi kết nối máy chủ.', false))
                    .finally(() => {
                        link.style.pointerEvents = '';
                        link.style.opacity = '';
                    });
            });
        });
    }

    bindOrderDetailAjax();
})();
</script>
JS;
require '../layout.php';
