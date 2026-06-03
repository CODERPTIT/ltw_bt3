<?php
/**
 * admin/trips/passengers.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - Trang Danh sách Hành khách của một chuyến xe cụ thể.
 * - Thống kê nhanh: Tổng số khách, Tổng số ghế đã đặt, và Số vé đã thanh toán.
 * - Hiển thị danh sách khách hàng tham gia chuyến đi, thông tin liên lạc (SĐT), các ghế họ ngồi và trạng thái thanh toán.
 * - Cung cấp tính năng In danh sách (Print) cho tài xế/lơ xe kiểm tra vé khi khách lên xe.
 */
// admin/trips/passengers.php — Danh sách hành khách của một chuyến
require '../../db.php';
require '../auth_check.php';

// Lấy ID chuyến xe từ URL (VD: ?id=15)
$trip_id = (int)($_GET['id'] ?? 0);
if (!$trip_id) { header('Location: /admin/trips/'); exit; }

// --- 1. TRUY VẤN THÔNG TIN CHUYẾN XE ---
// JOIN bảng Location 2 lần để lấy tên bến đi (l1) và bến đến (l2)
$trip = $pdo->prepare("
    SELECT t.*, l1.station AS from_loc, l1.province AS from_province,
           l2.station AS to_loc, l2.province AS to_province
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE t.trip_id = ?
");
$trip->execute([$trip_id]);
$trip = $trip->fetch();

// Nếu chuyến xe không tồn tại, quay về trang danh sách
if (!$trip) { header('Location: /admin/trips/'); exit; }

// --- 2. TRUY VẤN DANH SÁCH KHÁCH HÀNG THAM GIA CHUYẾN NÀY ---
// Kết nối bảng Order (lấy đơn hàng) với Customer (lấy tên khách) và Seat (lấy ghế)
$passengers = $pdo->prepare("
    SELECT o.order_id, o.ticket_code, o.status, o.total, o.booking_date,
           o.pickup_type, o.pickup_address,
           c.name AS cus_name, c.phoneNum, c.email,
           -- Gộp tất cả các ghế của 1 đơn hàng thành 1 chuỗi phân cách bởi dấu phẩy (VD: A01, A02)
           GROUP_CONCAT(s.seat_code ORDER BY s.seat_code SEPARATOR ', ') AS seats,
           -- Đếm số lượng ghế đã đặt trong đơn hàng này
           COUNT(s.seat_id) AS seat_count
    FROM `Order` o
    JOIN Customer c ON o.cus_id = c.cus_id
    LEFT JOIN Seat s ON s.order_id = o.order_id
    
    -- Chỉ lấy các đơn thuộc chuyến này và loại trừ các đơn đã bị huỷ
    WHERE o.trip_id = ? AND o.status != 'cancelled'
    
    -- Phải dùng GROUP BY vì 1 đơn hàng có thể có nhiều ghế (nhiều dòng bảng Seat)
    GROUP BY o.order_id
    
    -- Sắp xếp theo ngày giờ đặt vé sớm nhất lên trước
    ORDER BY o.booking_date ASC
");
$passengers->execute([$trip_id]);
$passengers = $passengers->fetchAll();

// --- 3. TÍNH TOÁN THỐNG KÊ NHANH ---
// Tính tổng số lượng ghế đã được đặt bằng cách lấy tổng của cột 'seat_count' trong mảng kết quả
$total_seats_booked = array_sum(array_column($passengers, 'seat_count'));

// Đặt tiêu đề cho tab trình duyệt
$page_title = 'Hành Khách - Chuyến #' . $trip_id;

ob_start();
?>
<style>
    .trip-passengers-page .passenger-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }

    .trip-passengers-page .passenger-stat-card {
        min-height: 118px !important;
        padding: 1.25rem !important;
    }

    .trip-passengers-page .stat-icon {
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
    }

    .trip-passengers-page .passenger-table {
        table-layout: fixed;
    }

    @media (max-width: 1100px) {
        .trip-passengers-page .passenger-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .trip-passengers-page .passenger-stats {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="trip-passengers-page">


<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <nav class="d-flex small text-muted mb-1">
            <a href="index.php" class="">Quản lý chuyến</a>
            <span class="mx-2">/</span>
            <span class="text-muted">Danh sách hành khách</span>
        </nav>
        <h2 class="fs-3 fw-bold text-dark d-flex align-items-center gap-3">
            <i class="bi bi-people"></i>
            Chuyến #<?= $trip_id ?>: <?= htmlspecialchars($trip['from_loc']) ?> → <?= htmlspecialchars($trip['to_loc']) ?>
        </h2>
        <p class="text-muted mt-1">
            Khởi hành: <strong><?= date('H:i d/m/Y', strtotime($trip['depart_time'])) ?></strong>
            &nbsp;|&nbsp; Xe: <strong><?= htmlspecialchars($trip['type']) ?></strong>
            &nbsp;|&nbsp; Tổng ghế: <strong><?= $trip['total_seat'] ?></strong>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-3">
        <a href="index.php" class="px-4 py-2 rounded-3 border border-secondary-subtle fw-bold text-muted d-flex align-items-center gap-2">
            <i class="bi bi-arrow-left"></i> Quay lại
        </a>
    </div>
</header>

<!-- Stats -->
<div class="passenger-stats mb-4">
    <div class="passenger-stat-card bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center gap-4">
        <div class="stat-icon bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center">
            <i class="bi bi-ticket-perforated"></i>
        </div>
        <div>
            <p class="small text-muted">Số đơn</p>
            <p class="fs-4 fw-bold text-dark"><?= count($passengers) ?></p>
        </div>
    </div>
    <div class="passenger-stat-card bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center gap-4">
        <div class="stat-icon bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center">
            <i class="bi bi-person-square"></i>
        </div>
        <div>
            <p class="small text-muted">Ghế đã đặt</p>
            <p class="fs-4 fw-bold text-warning"><?= $total_seats_booked ?>/<?= $trip['total_seat'] ?></p>
        </div>
    </div>
    <div class="passenger-stat-card bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center gap-4">
        <div class="stat-icon bg-success-subtle rounded-pill d-flex align-items-center justify-content-center">
            <i class="bi bi-person-square"></i>
        </div>
        <div>
            <p class="small text-muted">Ghế trống</p>
            <p class="fs-4 fw-bold text-success"><?= $trip['total_seat'] - $total_seats_booked ?></p>
        </div>
    </div>
    <div class="passenger-stat-card bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm d-flex align-items-center gap-4">
        <div class="stat-icon bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center">
            <i class="bi bi-cash-coin"></i>
        </div>
        <div>
            <p class="small text-muted">Tổng doanh thu</p>
            <p class="fs-5 fw-bold text-dark"><?= number_format(array_sum(array_column($passengers, 'total'))) ?>đ</p>
        </div>
    </div>
</div>

<!-- Passenger Table -->
<div class="bg-body rounded-3 border border-secondary-subtle shadow-sm overflow-hidden">
    <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary">
        <h3 class="fw-bold text-dark">Danh sách hành khách (<?= count($passengers) ?> đơn · <?= $total_seats_booked ?> ghế)</h3>
    </div>
    <div class="table-responsive">
        <table class="passenger-table w-100">
            <thead>
                <tr class="bg-body-tertiary border-bottom border-secondary-subtle">
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">STT</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Mã vé</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Họ tên</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Số điện thoại</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Ghế</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Thanh toán</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Trạng thái</th>
                </tr>
            </thead>
            <tbody class="">
                <?php if (empty($passengers)): ?>
                    <tr><td colspan="7" class="px-4 py-10 text-center text-muted">Chưa có hành khách nào đặt vé chuyến này.</td></tr>
                <?php endif; ?>
                <?php foreach ($passengers as $i => $p): ?>
                <tr class="">
                    <td class="px-4 py-3 fw-bold text-muted"><?= $i + 1 ?></td>
                    <td class="px-4 py-3">
                        <span class="fw-bold text-primary bg-secondary-subtle px-3 py-1 rounded-3 small">
                            <?= htmlspecialchars($p['ticket_code']) ?>
                        </span>
                    </td>
                    <td class="px-4 py-3">
                        <p class="fw-bold text-dark">
                            <?= htmlspecialchars($p['cus_name']) ?>
                            <?php if ($p['pickup_type'] === 'custom'): ?>
                            <span class="d-inline-flex ms-1 px-1.5 py-1 rounded small fw-bold text-warning" title="Cần xe trung chuyển đón">
                                <i class="bi bi-bus-front"></i>ĐÓN TẬN NƠI
                            </span>
                            <?php endif; ?>
                        </p>
                        <?php if ($p['pickup_type'] === 'custom'): ?>
                        <p class="small text-warning mt-1 text-truncate" title="<?= htmlspecialchars($p['pickup_address']) ?>">
                            📍 <?= htmlspecialchars($p['pickup_address']) ?>
                        </p>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 fw-bold"><?= htmlspecialchars($p['phoneNum']) ?></td>
                    <td class="px-4 py-3">
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (explode(', ', $p['seats'] ?? '') as $seat): ?>
                            <?php if ($seat): ?>
                            <span class="bg-primary text-white px-2 py-1 rounded small fw-bold"><?= htmlspecialchars($seat) ?></span>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td class="px-4 py-3 fw-bold text-success"><?= number_format($p['total']) ?>đ</td>
                    <td class="px-4 py-3">
                        <?php if ($p['status'] === 'confirmed'): ?>
                            <span class="bg-success-subtle text-success px-3 py-1 rounded-pill small fw-bold">✓ Đã thu tiền</span>
                        <?php elseif ($p['status'] === 'approved'): ?>
                            <span class="bg-primary-subtle text-primary px-3 py-1 rounded-pill small fw-bold d-flex align-items-center w-auto gap-1"><i class="bi bi-cash-coin"></i> Chờ thu</span>
                        <?php else: ?>
                            <span class="bg-warning-subtle text-warning px-3 py-1 rounded-pill small fw-bold d-flex align-items-center w-auto gap-1"><i class="bi bi-clock"></i> Chờ duyệt</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</div>

<?php
$content = ob_get_clean();
require '../layout.php';
