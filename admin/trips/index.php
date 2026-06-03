<?php
/**
 * admin/trips/index.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - Đây là trang Quản lý Danh sách Chuyến xe (Trips Management).
 * - Tự động cập nhật trạng thái chuyến (ví dụ: đến giờ chạy thì chuyển thành 'ongoing', đến nơi thì 'completed').
 * - Cho phép lọc chuyến theo điểm đi, điểm đến, ngày khởi hành và trạng thái.
 * - Chứa các hành động (Actions): Đặt vé hộ (book.php), Xem danh sách khách (passengers.php), Sửa chuyến (edit.php) và Huỷ chuyến.
 * - Hỗ trợ thao tác AJAX để cập nhật trực tiếp trạng thái của chuyến xe ngay trên lưới dữ liệu (Grid).
 */
// admin/trips/index.php
require '../../db.php';
require '../auth_check.php';

$page_title = 'Quản Lý Chuyến Đi';

$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// ── Xử lý auto-update status dựa trên thời gian thực tế ─────────────────
$pdo->exec("UPDATE Trip SET status = 'ongoing' WHERE status = 'scheduled' AND is_template = 0 AND depart_time <= NOW() AND arr_time > NOW()");
$pdo->exec("UPDATE Trip SET status = 'completed' WHERE status IN ('scheduled', 'ongoing') AND is_template = 0 AND arr_time <= NOW()");

// ── Xử lý huỷ / cập nhật trạng thái chuyến ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $trip_id = (int)($_POST['trip_id'] ?? 0);
    $ok = false;
    $msg = 'Yêu cầu không hợp lệ.';
    
    if ($trip_id > 0) {
        try {
            if ($action === 'cancel_trip') {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE Trip SET status = 'cancelled' WHERE trip_id = ?")->execute([$trip_id]);
                // Chỉ hủy đơn pending/approved — đơn confirmed đã thu tiền thật, cần xử lý hoàn tiền riêng
                $pdo->prepare("UPDATE `Order` SET status='cancelled' WHERE trip_id=? AND status IN ('pending','approved')")
                    ->execute([$trip_id]);
                // Giải phóng ghế của các đơn vừa bị hủy
                $pdo->prepare("UPDATE Seat SET is_active=NULL WHERE trip_id=? AND order_id IN (SELECT order_id FROM `Order` WHERE trip_id=? AND status='cancelled' AND paid_at IS NULL)")
                    ->execute([$trip_id, $trip_id]);
                $pdo->commit();
                $ok = true;
                $msg = 'Chuyến #TS-' . $trip_id . ' đã được huỷ.';
            } elseif ($action === 'change_status') {
                $new_status = in_array($_POST['new_status'], ['scheduled', 'ongoing', 'completed', 'cancelled']) ? $_POST['new_status'] : 'scheduled';
                if ($new_status === 'cancelled') {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE Trip SET status = 'cancelled' WHERE trip_id = ?")->execute([$trip_id]);
                    // Chỉ hủy đơn pending/approved — không hủy đơn đã thu tiền
                    $pdo->prepare("UPDATE `Order` SET status='cancelled' WHERE trip_id=? AND status IN ('pending','approved')")
                        ->execute([$trip_id]);
                    $pdo->prepare("UPDATE Seat SET is_active=NULL WHERE trip_id=? AND order_id IN (SELECT order_id FROM `Order` WHERE trip_id=? AND status='cancelled' AND paid_at IS NULL)")
                        ->execute([$trip_id, $trip_id]);
                    $pdo->commit();
                } else {
                    $pdo->prepare("UPDATE Trip SET status = ? WHERE trip_id = ?")->execute([$new_status, $trip_id]);
                }
                $ok = true;
                $msg = 'Đã cập nhật trạng thái chuyến #TS-' . $trip_id . ' thành ' . $new_status;
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = 'Lỗi: ' . $e->getMessage();
        }
    }
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $ok, 'msg' => $msg]);
        exit;
    }
    $_SESSION['flash'] = ['type' => $ok ? 'success' : 'danger', 'msg' => $msg];
    header('Location: index.php');
    exit;
}
// Bộ lọc
$where  = ['t.is_template = 0'];
$params = [];

if (!empty($_GET['from_loc'])) {
    $where[] = 't.depart_addr = :from_loc';
    $params['from_loc'] = (int)$_GET['from_loc'];
}
if (!empty($_GET['to_loc'])) {
    $where[] = 't.arrive_addr = :to_loc';
    $params['to_loc'] = (int)$_GET['to_loc'];
}
if (!empty($_GET['date'])) {
    $where[] = 'DATE(t.depart_time) = :date';
    $params['date'] = $_GET['date'];
}
if (!empty($_GET['q'])) {
    $where[] = '(l1.station LIKE :q1 OR l2.station LIKE :q2 OR t.trip_id = :qid)';
    $params['q1']   = '%' . $_GET['q'] . '%';
    $params['q2']   = '%' . $_GET['q'] . '%';
    $params['qid'] = (int)$_GET['q'];
}

// Status filter via HAVING (computed column)
$allowed_statuses = ['scheduled', 'ongoing', 'completed', 'cancelled'];
if (!empty($_GET['status']) && in_array($_GET['status'], $allowed_statuses)) {
    $where[] = "t.status = :status";
    $params['status'] = $_GET['status'];
}

// ── Phân trang (Pagination) ────────────────────────────────────────────────
// Tính toán trang hiện tại (lấy từ tham số ?page= trên URL, nếu không có mặc định là 1)
$page = max(1, (int)($_GET['page'] ?? 1));
// Số lượng chuyến xe tối đa hiển thị trên mỗi trang
$limit = 20;
// Tính vị trí bản ghi bắt đầu lấy (OFFSET) dựa trên số trang
$offset = ($page - 1) * $limit;

// Xây dựng câu truy vấn SQL để đếm TỔNG SỐ bản ghi thỏa mãn điều kiện lọc
$count_sql = "SELECT COUNT(*) FROM Trip t JOIN Location l1 ON t.depart_addr = l1.loca_id JOIN Location l2 ON t.arrive_addr = l2.loca_id WHERE " . implode(' AND ', $where);
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
// fetchColumn() lấy ra con số tổng cộng trực tiếp từ cột đầu tiên của kết quả
$total_records = $stmt->fetchColumn(); 
// Tính tổng số trang (làm tròn lên = ceil)
$total_pages = max(1, ceil($total_records / $limit));

// Xây dựng câu SQL chính để lấy danh sách chi tiết chuyến xe hiển thị trên bảng
$sql = "
    SELECT t.trip_id AS id,
           t.depart_time AS departure_time,
           t.arr_time,
           t.price AS price_base,
           t.type AS vehicle_type,
           t.total_seat AS total_seats,
           l1.station AS from_loc,
           l2.station AS to_loc,
           
           -- Truy vấn lồng (Subquery): Đếm số ghế ĐÃ ĐƯỢC ĐẶT của chuyến này
           -- Chỉ đếm những ghế thuộc đơn hàng có trạng thái approved (chờ thu tiền) hoặc confirmed (đã thu)
           (SELECT COUNT(*)
            FROM Seat s
            JOIN `Order` o ON s.order_id = o.order_id
            WHERE o.trip_id = t.trip_id
              AND o.status IN ('approved','confirmed')) AS booked_seats,
              
           t.status AS trip_status
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    
    -- Gắn mảng điều kiện lọc (nếu có) bằng chữ AND
    WHERE " . implode(' AND ', $where) . "
    
    -- Sắp xếp giảm dần theo thời gian khởi hành (chuyến mới nhất lên đầu)
    ORDER BY t.depart_time DESC
    
    -- Giới hạn số lượng bản ghi trả về cho phân trang
    LIMIT " . (int)$limit . " OFFSET " . (int)$offset . "
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$trips = $stmt->fetchAll();

$locations = $pdo->query("SELECT loca_id AS id, station AS name FROM Location ORDER BY station")->fetchAll();

// Stats (Cập nhật theo bộ lọc hiện tại, không bị ảnh hưởng bởi pagination)
$stats_sql = "SELECT t.status, COUNT(*) as cnt FROM Trip t JOIN Location l1 ON t.depart_addr = l1.loca_id JOIN Location l2 ON t.arrive_addr = l2.loca_id WHERE " . implode(' AND ', $where) . " GROUP BY t.status";
$stmt_stats = $pdo->prepare($stats_sql);
$stmt_stats->execute($params);
$stats = $stmt_stats->fetchAll(PDO::FETCH_KEY_PAIR);

$total_trips     = array_sum($stats);
$ongoing_trips   = $stats['ongoing'] ?? 0;
$completed_trips = $stats['completed'] ?? 0;
$scheduled_trips = $stats['scheduled'] ?? 0;

$filter_active = !empty($_GET['from_loc']) || !empty($_GET['to_loc']) || !empty($_GET['date']) || !empty($_GET['q']) || !empty($_GET['status']);
$filter_text = $filter_active ? 'Kết quả lọc' : 'Toàn hệ thống';

ob_start();
?>
<style>
    .trips-page {
        --trip-gap: 1rem;
    }

    .trips-page .top-actions {
        width: min(440px, 100%);
    }

    .trips-page .filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(150px, 1fr)) auto auto;
        gap: 1rem;
        align-items: end;
    }

    .trips-page .stat-card {
        min-height: 148px !important;
        padding: 1.25rem !important;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .trips-page .stat-icon {
        width: 42px;
        height: 42px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: .5rem;
        background: var(--admin-soft);
    }

    .trips-page .trips-table {
        table-layout: fixed;
    }

    .trips-page .trips-table th,
    .trips-page .trips-table td {
        vertical-align: middle;
    }

    .trips-page .col-code { width: 110px; }
    .trips-page .col-route { width: 210px; }
    .trips-page .col-time { width: 120px; }
    .trips-page .col-type { width: 170px; }
    .trips-page .col-seat { width: 150px; }
    .trips-page .col-price { width: 120px; }
    .trips-page .col-status { width: 150px; }
    .trips-page .col-action { width: 170px; }

    .trips-page .trip-actions {
        display: grid !important;
        grid-template-columns: repeat(4, 36px);
        justify-content: end;
        gap: .5rem;
    }

    .trips-page .pagination-btn {
        width: 38px;
        height: 38px;
    }

    .trips-toast {
        position: fixed;
        top: 22px;
        right: 24px;
        z-index: 2100;
        max-width: 420px;
        box-shadow: 0 16px 34px rgba(15, 23, 42, .18);
    }

    @media (max-width: 1200px) {
        .trips-page .filter-grid {
            grid-template-columns: repeat(2, minmax(180px, 1fr));
        }
    }

    @media (max-width: 768px) {
        .trips-page .filter-grid {
            grid-template-columns: 1fr;
        }
        .trips-page .top-actions {
            width: 100%;
        }
    }
</style>

<div class="trips-page">
<!-- Header / Top Bar -->
<header class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-4">
    <div>
        <h2 class="fs-3 text-dark">Quản lý chuyến đi</h2>
        <p class="text-muted">Theo dõi và điều phối các chuyến xe phục vụ luồng đặt vé.</p>
    </div>
    <div class="top-actions d-grid gap-3">
        <form method="GET" class="position-relative w-100 js-trip-nav-form">
            <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
            <input name="q" id="tripSearch" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                   class="w-100 ps-5 pe-4 py-2 bg-body border border-secondary-subtle rounded-3"
                   placeholder="Tìm kiếm chuyến..." type="text" autocomplete="off"/>
            <ul id="tripSuggestions" class="list-group position-absolute w-100 shadow d-none mt-1" style="top: 100%; left: 0; z-index: 1050; max-height: 250px; overflow-y: auto;">
            </ul>
            <?php foreach ($_GET as $k => $v): if ($k !== 'q' && $v !== ''): ?>
                <input type="hidden" name="<?= $k ?>" value="<?= htmlspecialchars($v) ?>">
            <?php endif; endforeach; ?>
        </form>
        <a href="create.php" class="bg-primary text-white px-4 py-2 rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2 shadow" title="Tạo chuyến">
            <i class="bi bi-plus-lg"></i> Chuyến đặc biệt
        </a>
    </div>
</header>

<!-- Filter Section -->
<div class="bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm mb-4">
    <form method="GET" class="filter-grid js-trip-nav-form">
        <?php if (!empty($_GET['q'])): ?>
            <input type="hidden" name="q" value="<?= htmlspecialchars($_GET['q']) ?>">
        <?php endif; ?>
        <div>
            <label class="d-block small text-muted mb-1">Điểm khởi hành</label>
            <select name="from_loc" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3">
                <option value="">-- Tất cả --</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= $loc['id'] ?>" <?= ($_GET['from_loc'] ?? '') == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars($loc['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="d-block small text-muted mb-1">Điểm đến</label>
            <select name="to_loc" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3">
                <option value="">-- Tất cả --</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= $loc['id'] ?>" <?= ($_GET['to_loc'] ?? '') == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars($loc['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="d-block small text-muted mb-1">Ngày đi</label>
            <input type="date" name="date" value="<?= $_GET['date'] ?? '' ?>"
                   class="w-100 px-3 py-2 border border-secondary-subtle rounded-3">
        </div>
        <div>
            <label class="d-block small text-muted mb-1">Trạng thái</label>
            <select name="status" class="w-100 px-3 py-2 border border-secondary-subtle rounded-3">
                <option value="">-- Tất cả trạng thái --</option>
                <option value="scheduled" <?= ($_GET['status'] ?? '') == 'scheduled' ? 'selected' : '' ?>>Lên lịch</option>
                <option value="ongoing" <?= ($_GET['status'] ?? '') == 'ongoing' ? 'selected' : '' ?>>Đang chạy</option>
                <option value="completed" <?= ($_GET['status'] ?? '') == 'completed' ? 'selected' : '' ?>>Hoàn thành</option>
                <option value="cancelled" <?= ($_GET['status'] ?? '') == 'cancelled' ? 'selected' : '' ?>>Đã huỷ</option>
            </select>
        </div>
        <div>
            <button type="submit" class="bg-primary text-white px-4 py-2 rounded-3 fw-bold d-flex align-items-center gap-2">Lọc</button>
        </div>
        <div>
            <a href="/admin/trips/" class="text-muted px-3 py-2 d-flex align-items-center rounded-3">Xóa lọc</a>
        </div>
    </form>
</div>

<!-- Stats Overview -->
<div class="row row-cols-1 row-cols-md-4 g-4 mb-4">
    <div class="stat-card bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="stat-icon text-dark">
                <i class="bi bi-signpost-split"></i>
            </div>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Tổng chuyến</p>
            <h3 class="fs-3 fw-bold text-dark lh-sm d-flex align-items-baseline">
                <?= $total_trips ?><span class="fw-semibold ms-1">chuyến</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold <?= $filter_active ? 'text-white bg-primary' : 'text-muted bg-body-tertiary' ?> px-2 py-1 rounded-2">
                    <?= $filter_text ?>
                </span>
            </div>
        </div>
    </div>
    
    <div class="stat-card bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="stat-icon bg-success-subtle text-success">
                <i class="bi bi-bus-front"></i>
            </div>
            <span class="d-flex align-items-center gap-1 small fw-bold bg-success-subtle text-success px-2 py-1 rounded-2 border border-success-subtle">
                <span class="rounded-pill bg-success"></span>LIVE
            </span>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Đang chạy</p>
            <h3 class="fs-3 fw-bold text-success lh-sm d-flex align-items-baseline">
                <?= $ongoing_trips ?><span class="fw-semibold ms-1">xe</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold text-success bg-success-subtle px-2 py-1 rounded-2 border border-success-subtle">
                    Đang trên đường
                </span>
            </div>
        </div>
    </div>
    
    <div class="stat-card bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="stat-icon text-warning">
                <i class="bi bi-check-circle"></i>
            </div>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Đã hoàn thành</p>
            <h3 class="fs-3 fw-bold text-warning lh-sm d-flex align-items-baseline">
                <?= $completed_trips ?><span class="fw-semibold ms-1">chuyến</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold text-muted bg-body-tertiary px-2 py-1 rounded-2">
                    Đã tới bến
                </span>
            </div>
        </div>
    </div>
    
    <div class="stat-card bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="position-absolute rounded-pill"></div>
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="stat-icon bg-primary-subtle text-primary">
                <i class="bi bi-clock"></i>
            </div>
        </div>
        <div class="mt-3 position-relative z-10">
            <p class="small fw-bold text-uppercase text-muted mb-1">Đã lên lịch</p>
            <h3 class="fs-3 fw-bold text-dark lh-sm d-flex align-items-baseline">
                <?= $scheduled_trips ?><span class="fw-semibold ms-1">chuyến</span>
            </h3>
            <div class="mt-3 d-flex align-items-center">
                <span class="small fw-bold text-muted bg-body-tertiary px-2 py-1 rounded-2">
                    Chờ khởi hành
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Data Table -->
<div class="bg-body border border-secondary-subtle rounded-3 shadow-sm overflow-hidden mb-4">
    <div class="table-responsive">
        <table class="trips-table w-100">
            <thead>
                <tr class="bg-body-tertiary border-bottom border-secondary-subtle">
                    <th class="col-code px-4 py-3 small text-muted text-uppercase">Mã chuyến</th>
                    <th class="col-route px-4 py-3 small text-muted text-uppercase">Tuyến đường</th>
                    <th class="col-time px-4 py-3 small text-muted text-uppercase">Khởi hành</th>
                    <th class="col-type px-4 py-3 small text-muted text-uppercase">Loại xe</th>
                    <th class="col-seat px-4 py-3 small text-muted text-uppercase">Số ghế</th>
                    <th class="col-price px-4 py-3 small text-muted text-uppercase">Giá vé</th>
                    <th class="col-status px-4 py-3 small text-muted text-uppercase">Trạng thái</th>
                    <th class="col-action px-4 py-3 small text-muted text-uppercase text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody class="">
                <?php if (empty($trips)): ?>
                    <tr><td colspan="8" class="px-4 py-4 text-center text-muted">Không tìm thấy chuyến đi nào phù hợp.</td></tr>
                <?php endif; ?>
                <?php foreach ($trips as $trip): ?>
                <?php $pct = $trip['total_seats'] > 0 ? round($trip['booked_seats'] / $trip['total_seats'] * 100) : 0; ?>
                <tr class="">
                    <td class="px-4 py-3 fw-bold text-dark">
                        #TS-<?= $trip['id'] ?>
                    </td>
                    <td class="px-4 py-3">
                        <div class="fw-bold text-dark"><?= htmlspecialchars($trip['from_loc']) ?></div>
                        <div class="small text-muted">→ <?= htmlspecialchars($trip['to_loc']) ?></div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="fw-bold"><?= date('H:i', strtotime($trip['departure_time'])) ?></div>
                        <div class="small text-muted"><?= date('d/m/Y', strtotime($trip['departure_time'])) ?></div>
                    </td>
                    <!-- Loại xe (tách riêng) -->
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 text-dark rounded small fw-bold">
                            <?= htmlspecialchars($trip['vehicle_type']) ?>
                        </span>
                    </td>
                    <!-- Số ghế + progress bar (tách riêng) -->
                    <td class="px-4 py-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="progress-mini rounded-pill overflow-hidden">
                                <div class="h-100 <?= $pct >= 80 ? 'bg-danger' : ($pct >= 50 ? 'bg-warning' : 'bg-success') ?>"
                                     style="width: <?= $pct ?>%"></div>
                            </div>
                            <span class="small text-muted fw-bold"><?= $trip['booked_seats'] ?>/<?= $trip['total_seats'] ?></span>
                        </div>
                    </td>
                    <td class="px-4 py-3 fw-semibold text-dark"><?= number_format($trip['price_base'], 0, ',', '.') ?>đ</td>
                    <!-- Trạng thái -->
                    <td class="px-4 py-3">
                        <form method="POST" class="d-inline-block js-trip-form">
                            <input type="hidden" name="action" value="change_status">
                            <input type="hidden" name="trip_id" value="<?= $trip['id'] ?>">
                            <select name="new_status" onchange="this.form.requestSubmit()" 
                                    style="background-image: none !important; padding-right: 0.75rem !important;"
                                    class="form-select form-select-sm rounded-pill fw-bold text-center <?= $trip['trip_status'] === 'scheduled' ? 'bg-primary-subtle text-primary' : ($trip['trip_status'] === 'ongoing' ? 'bg-success-subtle text-success' : ($trip['trip_status'] === 'cancelled' ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-muted')) ?>">
                                <option value="scheduled" <?= $trip['trip_status']==='scheduled'?'selected':'' ?>>Lên lịch</option>
                                <option value="ongoing" <?= $trip['trip_status']==='ongoing'?'selected':'' ?>>Đang chạy</option>
                                <option value="completed" <?= $trip['trip_status']==='completed'?'selected':'' ?>>Hoàn thành</option>
                                <option value="cancelled" <?= $trip['trip_status']==='cancelled'?'selected':'' ?>>Đã huỷ</option>
                            </select>
                        </form>
                    </td>
                    <td class="px-4 py-3 text-end">
                        <div class="trip-actions">
                            <?php if ($trip['trip_status'] === 'scheduled'): ?>
                            <a href="book.php?id=<?= $trip['id'] ?>"
                               class="icon-btn text-success rounded-3 bg-success-subtle" title="Đặt vé hộ (Tổng đài)">
                                <i class="bi bi-cart-plus"></i>
                            </a>
                            <?php endif; ?>
                            <a href="passengers.php?id=<?= $trip['id'] ?>"
                               class="icon-btn text-warning rounded-3 bg-warning-subtle" title="Danh sách hành khách">
                                <i class="bi bi-people"></i>
                            </a>
                            <?php if ($trip['trip_status'] !== 'cancelled'): ?>
                            <a href="edit.php?id=<?= $trip['id'] ?>" class="icon-btn text-muted rounded-3 border border-secondary-subtle" title="Sửa thông tin chuyến">
                                <i class="bi bi-pencil-square"></i>
                            </a>
                            <?php endif; ?>
                            <?php if ($trip['trip_status'] === 'scheduled'): ?>
                            <form method="POST" class="js-trip-form" onsubmit="return confirm('Bạn có chắc chắn huỷ chuyến này? Hệ thống sẽ cập nhật trạng thái các đơn pending thành bị huỷ (hoàn tiền).')">
                                <input type="hidden" name="action" value="cancel_trip">
                                <input type="hidden" name="trip_id" value="<?= $trip['id'] ?>">
                                <button type="submit" class="icon-btn text-danger rounded-3 bg-danger-subtle" title="Huỷ chuyến">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="px-4 py-3 border-top border-secondary-subtle bg-body d-flex flex-wrap justify-content-between align-items-center gap-4">
        <span class="small text-muted">Hiển thị từ <?= $offset + 1 ?> đến <?= min($offset + $limit, $total_records) ?> trong tổng số <?= $total_records ?> chuyến đi</span>
        <div class="d-flex gap-1">
            <?php
            // Function to generate pagination URL keeping existing query params
            function getPageUrl($pageNum) {
                $query = $_GET;
                $query['page'] = $pageNum;
                return '?' . http_build_query($query);
            }
            ?>
            
            <?php if ($page > 1): ?>
                <a href="<?= getPageUrl($page - 1) ?>" class="pagination-btn d-flex align-items-center justify-content-center rounded-3 border border-secondary-subtle text-muted"><i class="bi bi-chevron-left"></i></a>
            <?php endif; ?>
            
            <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                <a href="<?= getPageUrl($i) ?>" class="pagination-btn d-flex align-items-center justify-content-center rounded-3 small fw-bold <?= $i === $page ? 'bg-primary text-white' : 'border border-secondary-subtle text-muted' ?>"><?= $i ?></a>
            <?php endfor; ?>
            
            <?php if ($page < $total_pages): ?>
                <a href="<?= getPageUrl($page + 1) ?>" class="pagination-btn d-flex align-items-center justify-content-center rounded-3 border border-secondary-subtle text-muted"><i class="bi bi-chevron-right"></i></a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>
<?php
$content = ob_get_clean();
$extra_js = <<<JS
<script>
// ==========================================
// 1. MODULE XỬ LÝ SỰ KIỆN & AJAX LÀM MỚI BẢNG CHUYẾN ĐI
// ==========================================
(function () {
    // Hiển thị thông báo Toast góc trên cùng bên phải
    function showTripsToast(message, success = true) {
        const old = document.querySelector('.trips-toast');
        if (old) old.remove();
        const toast = document.createElement('div');
        toast.className = 'trips-toast alert ' + (success ? 'alert-success' : 'alert-danger') + ' d-flex align-items-center gap-2';
        toast.innerHTML = '<i class="bi ' + (success ? 'bi-check-circle' : 'bi-exclamation-triangle') + '"></i><span class="fw-medium"></span>';
        toast.querySelector('span').textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 2600); // Ẩn sau 2.6s
    }

    // Load lại nguyên trang bảng điều khiển hiện tại (Giữ nguyên query filter nếu có)
    function refreshTripsPage() {
        return loadTripsUrl(window.location.href, {push: false});
    }

    // Hàm gọi Ajax tải lại một URL cụ thể
    function loadTripsUrl(url, {push = true} = {}) {
        return fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest', // Báo cho PHP đây là Ajax
                'Cache-Control': 'no-cache'
            }
        })
        .then(response => response.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const current = document.querySelector('.trips-page');
            const next = doc.querySelector('.trips-page');
            if (current && next) {
                current.replaceWith(next); // Thay thế giao diện bằng thẻ mới
                bindTripsForms(); // Gắn lại các sự kiện click, submit
                if (push) history.pushState({}, '', url); // Cập nhật thanh địa chỉ URL
            }
        });
    }

    // Xử lý Gửi Form Cập nhật Trạng thái hoặc Hủy chuyến
    function submitTripForm(form) {
        // Tạm vô hiệu hoá Dropdown/Nút bấm để tránh bấm 2 lần
        const control = form.querySelector('select, button[type="submit"]');
        if (control) control.disabled = true;

        fetch('/admin/trips/', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                showTripsToast(data.msg || 'Có lỗi xảy ra.', false); // Báo lỗi
                return;
            }
            showTripsToast(data.msg || 'Đã cập nhật.'); // Báo thành công
            return refreshTripsPage(); // Load lại trang
        })
        .catch(() => showTripsToast('Lỗi kết nối máy chủ.', false))
        .finally(() => {
            if (control) control.disabled = false;
        });
    }

    // Gắn sự kiện (Event Listener) cho tất cả các nút tương tác
    function bindTripsForms() {
        // Form đổi trạng thái (select) & Hủy (button)
        document.querySelectorAll('.js-trip-form').forEach(form => {
            form.addEventListener('submit', event => {
                event.preventDefault(); // Chặn reload
                submitTripForm(form);
            });
        });

        // Form Lọc (Filter)
        document.querySelectorAll('.js-trip-nav-form').forEach(form => {
            form.addEventListener('submit', event => {
                event.preventDefault();
                const url = '/admin/trips/?' + new URLSearchParams(new FormData(form)).toString();
                loadTripsUrl(url, {push: true});
            });
        });

        // Nút bấm Chuyển trang (Phân trang)
        document.querySelectorAll('.trips-page .pagination-btn').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                loadTripsUrl(link.href, {push: true});
            });
        });
    }

    // --- Khởi tạo ---
    bindTripsForms();
    bindTripSearchSuggestions(); // Nối với hàm bên dưới
    
    // Lắng nghe sự kiện Polling từ `layout.php` ném ra
    // Nếu biến `signature` của Trip có thay đổi, ta sẽ gọi refresh bảng
    window.addEventListener('adminRealtimeChanged', event => {
        if (event.detail && event.detail.trips) {
            refreshTripsPage();
        }
    });
})();

// ==========================================
// 2. MODULE TÌM KIẾM GỢI Ý CHUYẾN ĐI (AUTOCOMPLETE)
// ==========================================
function bindTripSearchSuggestions() {
    const input = document.getElementById('tripSearch');
    const suggestionsBox = document.getElementById('tripSuggestions');
    if (!input || !suggestionsBox) return;

    // Hàm xóa dấu Tiếng Việt
    function normalize(str) {
        return str.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    input.addEventListener('input', function () {
        const q = normalize(this.value.trim());
        let suggestions = new Set();
        
        // Quét dữ liệu trực tiếp từ các cột trong bảng đang hiển thị
        const rows = document.querySelectorAll('.trips-table tbody tr');

        if (q) {
            rows.forEach(row => {
                // 1. Quét tìm mã vé (trip id)
                const codeEl = row.querySelector('td:nth-child(1)');
                if (codeEl) {
                    const code = codeEl.textContent.trim().replace('#', '');
                    if (normalize(code).includes(q)) suggestions.add(code);
                }
                
                // 2. Quét tìm bến xuất phát
                const fromEl = row.querySelector('td:nth-child(2) div.fw-bold');
                if (fromEl) {
                    const from = fromEl.textContent.trim();
                    if (normalize(from).includes(q)) suggestions.add(from);
                }
                
                // 3. Quét tìm bến đích
                const toEl = row.querySelector('td:nth-child(2) div.text-muted');
                if (toEl) {
                    const to = toEl.textContent.trim().replace('→', '').trim();
                    if (normalize(to).includes(q)) suggestions.add(to);
                }
            });
        }

        suggestionsBox.innerHTML = '';
        if (q && suggestions.size > 0) {
            suggestionsBox.classList.remove('d-none');
            // Gắn danh sách kết quả (tối đa bằng số suggestion tìm được)
            suggestions.forEach(suggestion => {
                const li = document.createElement('li');
                li.className = 'list-group-item list-group-item-action cursor-pointer small py-2';
                li.textContent = suggestion;
                li.style.cursor = 'pointer';
                
                // Sự kiện: Khách chọn một từ khoá trong Hộp gợi ý
                li.addEventListener('mousedown', function(e) {
                    e.preventDefault(); // Giữ nguyên trỏ chuột
                    input.value = suggestion; // Bỏ chữ vào input
                    suggestionsBox.classList.add('d-none'); // Ẩn hộp
                    
                    const form = input.closest('form');
                    if(form) form.dispatchEvent(new Event('submit')); // Chủ động submit form ngay lập tức
                });
                suggestionsBox.appendChild(li);
            });
        } else {
            suggestionsBox.classList.add('d-none');
        }
    });

    // Ẩn hộp khi nhấn chuột ra ngoài
    input.addEventListener('blur', function() {
        suggestionsBox.classList.add('d-none');
    });

    // Hiện hộp khi ấn vào thanh tìm kiếm
    input.addEventListener('focus', function() {
        if (this.value.trim() && suggestionsBox.children.length > 0) {
            suggestionsBox.classList.remove('d-none');
        }
    });
}
</script>
JS;
require '../layout.php';
