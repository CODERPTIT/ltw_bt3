<?php
// admin/dashboard.php
require '../db.php';
require 'auth_check.php';
$page_title = 'Dashboard';

$today = date('Y-m-d');

// KPIs
$revenue_today = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM `Order` WHERE status='confirmed' AND DATE(paid_at)='{$today}'")->fetchColumn();
$orders_today  = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE DATE(booking_date)='{$today}'")->fetchColumn();
$yesterday = date('Y-m-d', strtotime('-1 day'));
$revenue_yesterday = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM `Order` WHERE status='confirmed' AND DATE(paid_at)='{$yesterday}'")->fetchColumn();
$orders_yesterday  = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE DATE(booking_date)='{$yesterday}'")->fetchColumn();

$rev_growth = $revenue_yesterday > 0 ? round(($revenue_today - $revenue_yesterday) / $revenue_yesterday * 100) : ($revenue_today > 0 ? 100 : 0);
$ord_growth = $orders_yesterday > 0 ? round(($orders_today - $orders_yesterday) / $orders_yesterday * 100) : ($orders_today > 0 ? 100 : 0);

$pending_count = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn();
$approved_count= (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='approved'")->fetchColumn();

// Today's occupancy
$occ = $pdo->query("
    SELECT 
        SUM(t.total_seat) AS total_seats,
        (
            SELECT COUNT(s.seat_id) 
            FROM Seat s 
            JOIN `Order` o ON s.order_id = o.order_id 
            JOIN Trip t2 ON o.trip_id = t2.trip_id 
            WHERE o.status = 'confirmed' AND DATE(t2.depart_time) = '{$today}' AND t2.status != 'cancelled' AND t2.is_template = 0
        ) AS total_booked
    FROM Trip t
    WHERE DATE(t.depart_time) = '{$today}' AND t.status != 'cancelled' AND t.is_template = 0
")->fetch();
$total_seats_today = (int)$occ['total_seats'];
$total_booked_today = (int)$occ['total_booked'];
$occ_rate_today = $total_seats_today > 0 ? round($total_booked_today / $total_seats_today * 100) : 0;
$trips_today = (int)$pdo->query("SELECT COUNT(*) FROM Trip WHERE DATE(depart_time)='{$today}' AND status != 'cancelled' AND is_template = 0")->fetchColumn();

$total_customers = (int)$pdo->query("SELECT COUNT(*) FROM Customer")->fetchColumn();
$revenue_month = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM `Order` WHERE status='confirmed' AND DATE_FORMAT(paid_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')")->fetchColumn();

$month_filter = $_GET['month'] ?? date('Y-m'); // e.g., '2026-05'
if (!preg_match('/^\d{4}-\d{2}$/', $month_filter)) {
    $month_filter = date('Y-m');
}
$start_date = $month_filter . '-01';
$end_date = date('Y-m-t', strtotime($start_date));

// Generate continuous date range for the month
$date_range = [];
$current_date = $start_date;
while (strtotime($current_date) <= strtotime($end_date)) {
    $date_range[] = $current_date;
    $current_date = date('Y-m-d', strtotime($current_date . ' +1 day'));
}
$days_in_month = count($date_range);

// Revenue filter by month
$rev_query = $pdo->query("
    SELECT DATE(paid_at) AS d, SUM(total) AS rev
    FROM `Order` WHERE status='confirmed' AND paid_at >= '{$start_date} 00:00:00' AND paid_at <= '{$end_date} 23:59:59'
    GROUP BY DATE(paid_at)
")->fetchAll(PDO::FETCH_KEY_PAIR);

// Orders filter by days
$ord_query = $pdo->query("
    SELECT DATE(booking_date) AS d,
        SUM(status='confirmed') AS confirmed,
        SUM(status='approved')  AS approved,
        SUM(status='pending')   AS pending,
        SUM(status='cancelled') AS cancelled
    FROM `Order` WHERE booking_date >= '{$start_date} 00:00:00' AND booking_date <= '{$end_date} 23:59:59'
    GROUP BY DATE(booking_date)
")->fetchAll(PDO::FETCH_UNIQUE);

$chart_revenue = [];
$chart_orders_conf = [];
$chart_orders_pend = [];

foreach ($date_range as $d) {
    $chart_revenue[] = (float)($rev_query[$d] ?? 0);
    $chart_orders_conf[] = (int)($ord_query[$d]['confirmed'] ?? 0);
    $chart_orders_pend[] = (int)($ord_query[$d]['pending'] ?? 0);
}

// Order status donut (Tính theo tháng hiện tại)
$status_counts = $pdo->query("
    SELECT status, COUNT(*) AS cnt FROM `Order` 
    WHERE booking_date >= '{$start_date} 00:00:00' AND booking_date <= '{$end_date} 23:59:59'
    GROUP BY status
")->fetchAll(PDO::FETCH_KEY_PAIR);

// Top routes
$top_routes = $pdo->query("
    SELECT l1.station AS from_loc, l2.station AS to_loc,
        COUNT(o.order_id) AS total_orders,
        SUM(o.total) AS total_revenue
    FROM `Order` o
    JOIN Trip t ON o.trip_id = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE o.status = 'confirmed'
      AND o.paid_at >= '{$start_date} 00:00:00'
      AND o.paid_at <= '{$end_date} 23:59:59'
      AND t.is_template = 0
    GROUP BY t.depart_addr, t.arrive_addr
    ORDER BY total_revenue DESC, total_orders DESC, from_loc ASC, to_loc ASC LIMIT 5
")->fetchAll();

// Pending orders
$pending_orders = $pdo->query("
    SELECT o.order_id AS id, o.ticket_code, c.name AS customer_name, o.total AS total_amount,
           o.booking_date AS created_at,
           l1.station AS from_loc, l2.station AS to_loc
    FROM `Order` o
    JOIN Customer c ON o.cus_id = c.cus_id
    JOIN Trip t ON o.trip_id = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE o.status = 'pending'
    ORDER BY o.booking_date ASC LIMIT 5
")->fetchAll();

// Recent orders
$recent_orders = $pdo->query("
    SELECT o.order_id AS id, o.ticket_code, c.name AS customer_name, o.total AS total_amount,
           o.status, o.booking_date AS created_at,
           l1.station AS from_loc, l2.station AS to_loc
    FROM `Order` o
    JOIN Customer c ON o.cus_id = c.cus_id
    JOIN Trip t ON o.trip_id = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    ORDER BY o.booking_date DESC LIMIT 5
")->fetchAll();

// Today's trips
$today_trips = $pdo->query("
    SELECT t.trip_id AS id, t.depart_time, l1.station AS from_loc, l2.station AS to_loc,
           t.total_seat,
           (SELECT COUNT(*) FROM Seat s JOIN `Order` o ON s.order_id = o.order_id WHERE o.trip_id = t.trip_id AND o.status = 'confirmed') AS booked
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE DATE(t.depart_time) = '{$today}' AND t.status != 'cancelled' AND t.is_template = 0
    ORDER BY t.depart_time LIMIT 5
")->fetchAll();

$avg_revenue = empty($chart_revenue) ? 0 : array_sum($chart_revenue) / $days_in_month;
$max_revenue = empty($chart_revenue) ? 0 : max($chart_revenue);

$confirmed_cnt = (int)($status_counts['confirmed'] ?? 0);
$pending_cnt   = (int)($status_counts['pending']   ?? 0);
$cancelled_cnt = (int)($status_counts['cancelled'] ?? 0);

ob_start();
?>
<style>
    .dashboard-page {
        --dash-gap: 1rem;
    }

    .dashboard-page .row {
        --bs-gutter-x: var(--dash-gap);
        --bs-gutter-y: var(--dash-gap);
    }

    .dashboard-page .dash-kpi {
        min-height: 148px !important;
        padding: 1.25rem !important;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .dashboard-page .dash-kpi h3 {
        font-size: 1.55rem !important;
        margin-bottom: 0;
    }

    .dashboard-page .dash-kpi p,
    .dashboard-page .dash-panel p,
    .dashboard-page .dash-list p {
        margin-bottom: 0;
    }

    .dashboard-page .dash-icon {
        width: 42px;
        height: 42px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: .5rem;
        background: var(--admin-soft);
    }

    .dashboard-page .dash-panel {
        padding: 1.25rem !important;
        min-height: auto !important;
    }

    .dashboard-page .chart-box {
        height: 245px;
        min-height: 245px;
    }

    .dashboard-page .chart-box.chart-donut {
        height: 235px;
        min-height: 235px;
    }

    .dashboard-page .dash-panel canvas {
        width: 100% !important;
        height: 100% !important;
    }

    .dashboard-page .dash-side-list {
        max-height: 438px;
    }

    .dashboard-page .dash-action-item,
    .dashboard-page .dash-list a {
        min-height: 82px;
        border-bottom: 1px solid var(--admin-border);
    }

    .dashboard-page .dash-list a:last-child {
        border-bottom: 0;
    }

    .dashboard-page .dash-action-item + .dash-action-item {
        margin-top: .75rem;
    }

    .dashboard-page .dash-action-item button {
        width: 42px;
        height: 42px;
        border: 0;
        flex: 0 0 42px;
    }

    .dashboard-page .today-trip-row {
        display: grid !important;
        grid-template-columns: 70px minmax(0, 1fr) 58px 44px;
        align-items: center;
        column-gap: 1rem;
    }

    .dashboard-page .dash-trip-time {
        width: 70px;
    }

    .dashboard-page .progress-line {
        height: 6px;
        width: 100%;
        min-width: 0;
    }

    .dashboard-page .trip-seat-count,
    .dashboard-page .trip-percent {
        text-align: right;
        white-space: nowrap;
    }
</style>

<div class="dashboard-page">

<!-- Header -->
<header class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-4">
    <div>
        <h2 class="fs-3 fw-bold text-dark">Tổng quan hệ thống</h2>
        <p class="text-muted mt-1">Hiệu suất vận hành — Hôm nay: <strong><?= date('d/m/Y') ?></strong></p>
    </div>
    <div class="d-flex gap-3">
        <a href="/admin/trips/create.php"
           class="bg-warning text-white fw-bold px-4 py-2 rounded-3 shadow d-flex align-items-center gap-2">
            <i class="bi bi-plus-lg"></i> Thêm chuyến
        </a>
        <a href="/admin/orders/"
           class="border border-secondary-subtle text-muted fw-bold px-4 py-2 rounded-3 d-flex align-items-center gap-2">
            <i class="bi bi-ticket-perforated"></i> Xem đơn
        </a>
    </div>
</header>

<!-- KPI Cards — 4 equal columns -->
<section class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4 mb-3">

    <!-- Revenue Today -->
    <div class="dash-kpi bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="dash-icon text-dark">
                <i class="bi bi-cash-coin"></i>
            </div>
            <span class="small fw-bold text-muted text-uppercase bg-body-tertiary px-2 py-1 rounded-2">Hôm nay</span>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Doanh thu</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm d-flex align-items-baseline">
                <?= number_format($revenue_today, 0, ',', '.') ?><span class="text-muted fw-semibold ms-1">đ</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <?php if ($rev_growth > 0): ?>
                    <span class="small fw-bold text-success bg-success-subtle px-2 py-1 rounded-2 d-flex align-items-center gap-1 border border-success-subtle">
                        <i class="bi bi-graph-up-arrow"></i>+<?= $rev_growth ?>%
                    </span>
                <?php elseif ($rev_growth < 0): ?>
                    <span class="small fw-bold text-danger bg-danger-subtle px-2 py-1 rounded-2 d-flex align-items-center gap-1 border border-danger-subtle">
                        <i class="bi bi-graph-down-arrow"></i><?= $rev_growth ?>%
                    </span>
                <?php else: ?>
                    <span class="small fw-bold text-muted bg-body-tertiary px-2 py-1 rounded-2">0%</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Orders Today -->
    <div class="dash-kpi bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="dash-icon text-warning">
                <i class="bi bi-bag"></i>
            </div>
            <?php if ($pending_count > 0): ?>
            <span class="small fw-bold text-warning bg-warning-subtle border border-warning-subtle px-2 py-1 rounded-2"><?= $pending_count ?> chờ</span>
            <?php else: ?>
            <span class="small fw-bold text-muted text-uppercase bg-body-tertiary px-2 py-1 rounded-2">Hôm nay</span>
            <?php endif; ?>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Đơn hàng</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm d-flex align-items-baseline">
                <?= $orders_today ?><span class="text-muted fw-semibold ms-1">đơn</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <?php if ($ord_growth > 0): ?>
                    <span class="small fw-bold text-success bg-success-subtle px-2 py-1 rounded-2 d-flex align-items-center gap-1 border border-success-subtle">
                        <i class="bi bi-graph-up-arrow"></i>+<?= $ord_growth ?>%
                    </span>
                <?php elseif ($ord_growth < 0): ?>
                    <span class="small fw-bold text-danger bg-danger-subtle px-2 py-1 rounded-2 d-flex align-items-center gap-1 border border-danger-subtle">
                        <i class="bi bi-graph-down-arrow"></i><?= $ord_growth ?>%
                    </span>
                <?php else: ?>
                    <span class="small fw-bold text-muted bg-body-tertiary px-2 py-1 rounded-2">0%</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Trips Today -->
    <div class="dash-kpi bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="dash-icon bg-primary-subtle text-primary">
                <i class="bi bi-bus-front"></i>
            </div>
            <span class="d-flex align-items-center gap-1 small fw-bold bg-success-subtle text-success px-2 py-1 rounded-2 border border-success-subtle">
                <span class="rounded-pill bg-success"></span>LIVE
            </span>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Lấp đầy ghế</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm d-flex align-items-baseline">
                <?= $occ_rate_today ?><span class="fw-semibold ms-1">%</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold text-primary bg-primary-subtle px-2 py-1 rounded-2 border border-primary-subtle">
                    <?= $total_booked_today ?> / <?= $total_seats_today ?> ghế
                </span>
            </div>
        </div>
    </div>

    <!-- Customers Total -->
    <div class="dash-kpi bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="dash-icon bg-success-subtle text-success">
                <i class="bi bi-people"></i>
            </div>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Tổng khách hàng</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm d-flex align-items-baseline">
                <?= number_format($total_customers, 0, ',', '.') ?><span class="fw-semibold ms-1">khách</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold text-muted bg-body-tertiary px-2 py-1 rounded-2 d-flex align-items-center gap-1">
                    <i class="bi bi-database"></i>Đã đăng ký
                </span>
            </div>
        </div>
    </div>
</section>

<!-- Charts Row -->
<div class="row g-4 mb-3">

    <!-- Revenue Line Chart (2/3 width) -->
    <section class="dash-panel col-lg-8 bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="fw-bold text-dark">Doanh thu tháng <?= date('m/Y', strtotime($start_date)) ?></h3>
                    <p class="small text-muted">TB: <?= number_format($avg_revenue, 0, ',', '.') ?>đ/ngày &middot; Cao nhất: <?= number_format($max_revenue, 0, ',', '.') ?>đ</p>
                </div>
                <form id="chartFilter" method="GET">
                    <input type="month" name="month" value="<?= $month_filter ?>" onchange="document.getElementById('chartFilter').submit()" class="px-3 py-1 border border-secondary-subtle rounded-3 small">
                </form>
            </div>
        <div class="chart-box position-relative mt-3">
            <canvas id="revenueChart"></canvas>
        </div>
    </section>

    <!-- Status Donut Chart -->
    <section class="dash-panel col-lg-4 bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm d-flex flex-column justify-content-between">
        <div class="mb-3">
            <h4 class="fs-5 fw-bold text-dark">Tỉ lệ đơn hàng tháng này</h4>
            <p class="small text-muted">Thống kê theo trạng thái</p>
        </div>
        <div class="chart-box chart-donut position-relative mx-auto w-100">
            <canvas id="statusChart"></canvas>
        </div>
        <div class="mt-3">
            <?php
            $total_st = $confirmed_cnt + $pending_cnt + $cancelled_cnt;
            $p_conf = $total_st > 0 ? round($confirmed_cnt / $total_st * 100) : 0;
            $p_pend = $total_st > 0 ? round($pending_cnt / $total_st * 100) : 0;
            $p_canc = $total_st > 0 ? round($cancelled_cnt / $total_st * 100) : 0;
            ?>
            <div class="d-flex justify-content-between align-items-center">
                <span class="d-flex align-items-center gap-2 small fw-bold text-success"><span class="rounded-pill bg-success d-inline-block"></span>Đã xác nhận</span>
                <span class="fw-bold text-success"><?= $confirmed_cnt ?> <span class="small fw-normal opacity-75">(<?= $p_conf ?>%)</span></span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <span class="d-flex align-items-center gap-2 small fw-bold text-warning"><span class="rounded-pill bg-warning d-inline-block"></span>Chờ duyệt</span>
                <span class="fw-bold text-warning"><?= $pending_cnt ?> <span class="small fw-normal opacity-75">(<?= $p_pend ?>%)</span></span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <span class="d-flex align-items-center gap-2 small fw-bold text-danger"><span class="rounded-pill bg-danger d-inline-block"></span>Đã huỷ</span>
                <span class="fw-bold text-danger"><?= $cancelled_cnt ?> <span class="small fw-normal opacity-75">(<?= $p_canc ?>%)</span></span>
            </div>
        </div>
    </section>
</div>

<!-- Orders Bar Chart + Top Routes -->
<div class="row g-4 mb-3">

    <!-- Orders per day bar chart -->
    <section class="dash-panel col-lg-8 bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm">
        <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="fw-bold text-dark">Lượng vé tháng <?= date('m/Y', strtotime($start_date)) ?></h3>
                    <p class="small text-muted">Phân bổ theo trạng thái</p>
                </div>
        </div>
        <div class="chart-box position-relative">
            <canvas id="ordersChart"></canvas>
        </div>
    </section>

    <!-- Pending Orders Action -->
    <section class="dash-panel col-lg-4 bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm d-flex flex-column h-100">
        <h4 class="fs-5 fw-bold text-danger mb-1 d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle"></i> Cần xử lý ngay
        </h4>
        <p class="small text-muted mb-3">Các đơn hàng đang chờ duyệt</p>
        
        <?php if (empty($pending_orders)): ?>
            <div class="flex-grow-1 d-flex flex-column align-items-center justify-content-center text-muted opacity-75 mt-8">
                <i class="bi bi-check-circle"></i>
                <p>Không có đơn chờ duyệt</p>
            </div>
        <?php else: ?>
            <div class="dash-side-list flex-grow-1 overflow-auto pe-2">
            <?php foreach ($pending_orders as $o): ?>
                <div class="dash-action-item p-3 border rounded-3 d-flex align-items-center justify-content-between gap-2">
                    <div class="min-w-0">
                        <p class="small fw-bold text-body text-truncate"><?= htmlspecialchars($o['customer_name']) ?></p>
                        <p class="small text-muted text-truncate"><?= htmlspecialchars($o['from_loc']) ?> → <?= htmlspecialchars($o['to_loc']) ?></p>
                        <p class="small fw-bold text-danger mt-1"><?= number_format($o['total_amount'], 0, ',', '.') ?>đ</p>
                    </div>
                    <form action="/admin/orders/update_status.php" method="POST" class="flex-shrink-0 js-dashboard-order-action">
                        <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <input type="hidden" name="status" value="approved">
                        <input type="hidden" name="return_url" value="/admin/dashboard.php">
                        <button type="submit" class="bg-danger text-white rounded-pill d-flex align-items-center justify-content-center shadow-sm" title="Duyệt đơn">
                            <i class="bi bi-check-lg"></i>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
            </div>
            <?php if ($pending_count > 5): ?>
                <a href="/admin/orders/?status=pending" class="mt-3 d-block text-center small fw-bold text-danger">Xem tất cả <?= $pending_count ?> đơn →</a>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<!-- Bottom: Recent Orders + Today Trips -->
<div class="row row-cols-1 row-cols-lg-2 g-4">

    <!-- Recent Orders -->
    <section class="bg-body rounded-4 border border-secondary-subtle shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-bottom border-secondary-subtle d-flex justify-content-between align-items-center bg-body-tertiary">
            <h4 class="fw-bold text-dark">Đơn hàng mới nhất</h4>
            <a href="/admin/orders/" class="small fw-bold text-warning">Tất cả →</a>
        </div>
        <div class="dash-list">
            <?php if (empty($recent_orders)): ?>
                <p class="text-center text-muted py-4">Chưa có đơn hàng.</p>
            <?php endif; ?>
            <?php foreach ($recent_orders as $o): ?>
            <a href="/admin/orders/detail.php?id=<?= $o['id'] ?>" class="d-flex align-items-center gap-4 px-4 py-3">
                <div class="rounded-pill bg-primary text-white d-flex align-items-center justify-content-center fw-bold small flex-shrink-0" style="width:32px;height:32px">
                    <?= mb_strtoupper(mb_substr($o['customer_name'], 0, 1)) ?>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <p class="fw-bold text-dark text-truncate"><?= htmlspecialchars($o['customer_name']) ?></p>
                    <p class="small text-muted text-truncate"><?= htmlspecialchars($o['from_loc']) ?> → <?= htmlspecialchars($o['to_loc']) ?></p>
                </div>
                <div class="text-end flex-shrink-0">
                    <p class="small fw-bold text-dark"><?= number_format($o['total_amount']/1000) ?>k</p>
                    <?php if ($o['status']==='pending'): ?>
                        <span class="small px-2 py-1 rounded-pill bg-warning-subtle text-warning fw-bold">Chờ</span>
                    <?php elseif ($o['status']==='confirmed'): ?>
                        <span class="small px-2 py-1 rounded-pill bg-success-subtle text-success fw-bold">✓ OK</span>
                    <?php else: ?>
                        <span class="small px-2 py-1 rounded-pill bg-danger-subtle text-danger fw-bold">Huỷ</span>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Today's Trips -->
    <section class="bg-body rounded-4 border border-secondary-subtle shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-bottom border-secondary-subtle d-flex justify-content-between align-items-center bg-body-tertiary">
            <h4 class="fw-bold text-dark">Chuyến xe hôm nay</h4>
            <span class="d-flex align-items-center gap-1 small text-success bg-success-subtle px-3 py-1 rounded-pill border border-success-subtle fw-bold">
                <span class="rounded-pill bg-success"></span> <?= count($today_trips) ?> chuyến
            </span>
        </div>
        <div class="dash-list">
            <?php if (empty($today_trips)): ?>
                <p class="text-center text-muted py-4">Không có chuyến xe nào hôm nay.</p>
            <?php endif; ?>
            <?php foreach ($today_trips as $t): ?>
            <?php $pct = $t['total_seat'] > 0 ? round($t['booked']/$t['total_seat']*100) : 0; ?>
            <a href="/admin/trips/passengers.php?id=<?= $t['id'] ?>" class="today-trip-row px-4 py-3">
                <div class="dash-trip-time text-center">
                    <p class="fs-5 fw-bold text-dark"><?= date('H:i', strtotime($t['depart_time'])) ?></p>
                </div>
                <div class="min-w-0">
                    <p class="fw-bold text-dark text-truncate"><?= htmlspecialchars($t['from_loc']) ?> <i class="bi bi-arrow-right mx-1 text-muted"></i> <?= htmlspecialchars($t['to_loc']) ?></p>
                    <div class="progress-line bg-secondary-subtle rounded-pill overflow-hidden mt-2">
                        <div class="h-100 <?= $pct >= 80 ? 'bg-danger' : ($pct >= 50 ? 'bg-warning' : 'bg-success') ?>" style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <div class="trip-seat-count small text-muted fw-bold"><?= $t['booked'] ?>/<?= $t['total_seat'] ?></div>
                <div class="trip-percent">
                    <span class="small fw-bold <?= $pct >= 80 ? 'text-danger' : ($pct >= 50 ? 'text-warning' : 'text-success') ?>"><?= $pct ?>%</span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="px-4 py-3 bg-body-tertiary border-top border-secondary-subtle text-center">
            <a href="/admin/trips/" class="small fw-bold text-dark d-flex align-items-center justify-content-center gap-1">Xem tất cả chuyến <i class="bi bi-arrow-right"></i></a>
        </div>
    </section>
</div>

</div>

<?php
$content = ob_get_clean();

// Build chart data as JSON
$j_rev_labels  = json_encode($date_range);
$j_rev_data    = json_encode($chart_revenue);
$j_ord_labels  = json_encode($date_range);
$j_ord_conf    = json_encode($chart_orders_conf);
$j_ord_pend    = json_encode($chart_orders_pend);
$j_status_data = json_encode([$confirmed_cnt, $pending_cnt, $cancelled_cnt]);

$extra_js = <<<JS
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0"></script>
<script>
Chart.defaults.font.family = 'Inter, sans-serif';

let revChart, statusChart, ordChart;

function getChartColors(isDark) {
    return {
        text: isDark ? '#8b949e' : '#737780',
        grid: isDark ? '#30363d' : '#e5eeff',
        lineBorder: isDark ? '#79c0ff' : '#001e40',
        linePointBg: isDark ? '#79c0ff' : '#001e40',
        linePointBorder: isDark ? '#0d1117' : '#fff',
        donutBorder: isDark ? '#161b22' : '#fff',
    };
}

function initCharts() {
    const isDark = document.documentElement.classList.contains('dark');
    const c = getChartColors(isDark);
    Chart.defaults.color = c.text;

    // ── Revenue Line Chart ──────────────────────────────────────────────
    const ctxRev = document.getElementById('revenueChart').getContext('2d');
    const grad = ctxRev.createLinearGradient(0, 0, 0, 220);
    grad.addColorStop(0, isDark ? 'rgba(121,192,255,0.25)' : 'rgba(0,30,64,0.25)');
    grad.addColorStop(1, isDark ? 'rgba(121,192,255,0)' : 'rgba(0,30,64,0)');
    
    revChart = new Chart(ctxRev, {
        type: 'line',
        data: {
            labels: {$j_rev_labels},
            datasets: [{
                label: 'Doanh thu',
                data: {$j_rev_data},
                borderColor: c.lineBorder,
                backgroundColor: grad,
                borderWidth: 2.5,
                tension: 0.4,
                fill: true,
                pointRadius: 3,
                pointBackgroundColor: c.linePointBg,
                pointBorderColor: c.linePointBorder,
                pointBorderWidth: 2,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: { label: v => ' ' + new Intl.NumberFormat('vi-VN').format(v.raw) + 'đ' }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: c.grid },
                    border: { display: false },
                    ticks: { callback: v => (v/1000000).toFixed(1) + 'M' }
                },
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        maxTicksLimit: 7,
                        callback: function(val) {
                            const d = this.getLabelForValue(val);
                            return d ? d.substring(5) : '';
                        }
                    }
                }
            }
        }
    });

    // ── Status Donut Chart ──────────────────────────────────────────────
    const ctxStat = document.getElementById('statusChart').getContext('2d');
    statusChart = new Chart(ctxStat, {
        type: 'doughnut',
        plugins: [ChartDataLabels],
        data: {
            labels: ['Đã xác nhận', 'Chờ duyệt', 'Đã huỷ'],
            datasets: [{
                data: {$j_status_data},
                backgroundColor: ['#001e40', '#fb7800', '#8b949e'],
                borderColor: c.donutBorder,
                borderWidth: 3,
                hoverOffset: 8,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                datalabels: {
                    color: '#ffffff',
                    font: { weight: 'bold', size: 12 },
                    formatter: function(value, context) {
                        let total = context.chart.data.datasets[0].data.reduce((a, b) => a + b, 0);
                        let pct = total > 0 ? Math.round((value / total) * 100) : 0;
                        return value > 0 && pct >= 5 ? pct + '%' : '';
                    }
                },
                legend: { display: false },
                tooltip: { 
                    backgroundColor: 'rgba(0, 30, 64, 0.9)',
                    titleColor: '#ffffff',
                    bodyColor: '#ffffff',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: { 
                        label: function(v) {
                            let total = v.dataset.data.reduce((a, b) => a + b, 0);
                            let pct = total > 0 ? Math.round((v.raw / total) * 100) : 0;
                            return ' ' + v.label + ': ' + v.raw + ' đơn (' + pct + '%)';
                        }
                    } 
                }
            }
        }
    });

    // ── Orders Bar Chart ────────────────────────────────────────────────
    const ctxOrd = document.getElementById('ordersChart').getContext('2d');
    ordChart = new Chart(ctxOrd, {
        type: 'bar',
        data: {
            labels: {$j_ord_labels},
            datasets: [
                {
                    label: 'Xác nhận',
                    data: {$j_ord_conf},
                    backgroundColor: 'rgba(22,163,74,0.85)',
                    borderRadius: 4,
                    borderSkipped: false,
                },
                {
                    label: 'Chờ duyệt',
                    data: {$j_ord_pend},
                    backgroundColor: 'rgba(251,120,0,0.75)',
                    borderRadius: 4,
                    borderSkipped: false,
                }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: { boxWidth: 12, padding: 16, font: { size: 12 } }
                }
            },
            scales: {
                x: {
                    stacked: false,
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        maxTicksLimit: 8,
                        callback: function(val) {
                            const d = this.getLabelForValue(val);
                            return d ? d.substring(5) : '';
                        }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: c.grid },
                    border: { display: false },
                    ticks: { stepSize: 1 }
                }
            }
        }
    });
}

function updateChartTheme(isDark) {
    if (!revChart || !statusChart || !ordChart) return;
    const c = getChartColors(isDark);
    Chart.defaults.color = c.text;
    
    // Update Line Chart
    revChart.options.scales.y.grid.color = c.grid;
    revChart.data.datasets[0].borderColor = c.lineBorder;
    revChart.data.datasets[0].pointBackgroundColor = c.linePointBg;
    revChart.data.datasets[0].pointBorderColor = c.linePointBorder;
    const grad = revChart.ctx.createLinearGradient(0, 0, 0, 220);
    grad.addColorStop(0, isDark ? 'rgba(121,192,255,0.25)' : 'rgba(0,30,64,0.25)');
    grad.addColorStop(1, isDark ? 'rgba(121,192,255,0)' : 'rgba(0,30,64,0)');
    revChart.data.datasets[0].backgroundColor = grad;
    revChart.update();

    // Update Donut Chart
    statusChart.data.datasets[0].borderColor = c.donutBorder;
    statusChart.update();

    // Update Bar Chart
    ordChart.options.scales.y.grid.color = c.grid;
    ordChart.update();
}

document.addEventListener('DOMContentLoaded', initCharts);
window.addEventListener('themeChanged', (e) => updateChartTheme(e.detail.isDark));

function showDashboardToast(message, success = true) {
    const old = document.querySelector('.dashboard-toast');
    if (old) old.remove();
    const toast = document.createElement('div');
    toast.className = 'dashboard-toast alert ' + (success ? 'alert-success' : 'alert-danger') + ' d-flex align-items-center gap-2';
    toast.style.cssText = 'position:fixed;top:22px;right:24px;z-index:2100;max-width:420px;box-shadow:0 16px 34px rgba(15,23,42,.18);';
    toast.innerHTML = '<i class="bi ' + (success ? 'bi-check-circle' : 'bi-exclamation-triangle') + '"></i><span class="fw-medium"></span>';
    toast.querySelector('span').textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 2600);
}

function bindDashboardAjax() {
    document.querySelectorAll('.js-dashboard-order-action').forEach(form => {
        form.addEventListener('submit', event => {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            if (button) button.disabled = true;

            const data = new FormData(form);
            data.set('ajax', '1');

            fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: data
            })
            .then(response => response.json())
            .then(result => {
                if (!result.success) {
                    showDashboardToast(result.msg || 'Có lỗi xảy ra.', false);
                    return;
                }
                showDashboardToast(result.msg || 'Đã cập nhật.');
                return refreshDashboardPage();
            })
            .catch(() => showDashboardToast('Lỗi kết nối máy chủ.', false))
            .finally(() => {
                if (button) button.disabled = false;
            });
        });
    });
}

function refreshDashboardPage() {
    return fetch(window.location.href, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Cache-Control': 'no-cache'
        }
    })
    .then(response => response.text())
    .then(html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const current = document.querySelector('.dashboard-page');
        const next = doc.querySelector('.dashboard-page');
        if (!current || !next) return;

        if (revChart) revChart.destroy();
        if (statusChart) statusChart.destroy();
        if (ordChart) ordChart.destroy();
        revChart = statusChart = ordChart = null;

        current.replaceWith(next);
        initCharts();
        bindDashboardAjax();
    });
}

document.addEventListener('DOMContentLoaded', bindDashboardAjax);
window.addEventListener('adminRealtimeChanged', () => {
    refreshDashboardPage();
});

</script>
JS;

require __DIR__ . '/layout.php';
