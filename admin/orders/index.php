<?php
/**
 * admin/orders/index.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - File này là màn hình chính Quản lý Đơn hàng (Orders).
 * - Hiển thị danh sách tất cả các đơn đặt vé trong hệ thống với đầy đủ thông tin: 
 *   Mã vé, Thông tin khách, Hành trình, Số ghế, Giá tiền, Trạng thái đơn.
 * - Hỗ trợ các bộ lọc nâng cao: Lọc theo thời gian tạo đơn, theo Trạng thái (Pending, Approved, Confirmed), 
 *   Lọc theo chuyến xe (Trip), và ô tìm kiếm (tìm theo SĐT, mã vé, tên khách).
 * - Hỗ trợ xuất dữ liệu ra file CSV (Tải về báo cáo) thông qua biến `export=csv`.
 * - Tích hợp gọi Ajax cập nhật trạng thái đơn (duyệt/hủy) từ file update_status.php.
 */
// admin/orders/index.php
require '../../db.php';
require '../auth_check.php';

$page_title = 'Quản Lý Đơn Hàng';
$page_title = 'Quản Lý Đơn Hàng';

// --- 1. XÂY DỰNG BỘ LỌC ĐỘNG (DYNAMIC FILTERS) ---
// Mảng $where lưu trữ các điều kiện lọc SQL, mặc định luôn đúng ('1=1') để dễ dàng nối chuỗi bằng AND
$where  = ['1=1'];
// Mảng $params lưu trữ giá trị truyền vào tương ứng với các biến :bind (PDO parameter binding) chống SQL Injection
$params = [];

// 1.1 Lọc theo trạng thái đơn hàng (status)
if (!empty($_GET['status'])) {
    $where[] = 'o.status = :status';
    $params['status'] = $_GET['status'];
}

// 1.2 Lọc tự do bằng thanh tìm kiếm (Tìm theo Tên KH, SĐT, Mã vé hoặc ID)
if (!empty($_GET['search'])) {
    $where[] = '(c.name LIKE :s1 OR c.phoneNum LIKE :s2 OR o.ticket_code LIKE :s3 OR o.order_id = :id_s)';
    // Dùng toán tử % trong LIKE để tìm kiếm chuỗi chứa từ khóa
    $params['s1']   = '%' . $_GET['search'] . '%';
    $params['s2']   = '%' . $_GET['search'] . '%';
    $params['s3']   = '%' . $_GET['search'] . '%';
    // Chuyển search sang dạng số nguyên (nếu có) để tìm chính xác theo order_id
    $params['id_s'] = (int)$_GET['search'];
}

// 1.3 Lọc theo Ngày đặt vé (booking_date)
if (!empty($_GET['date'])) {
    $where[] = 'DATE(o.booking_date) = :date';
    $params['date'] = $_GET['date'];
}

// 1.4 Lọc theo Phương thức thanh toán (cash / transfer)
if (!empty($_GET['payment'])) {
    $where[] = 'o.payment_method = :payment';
    $params['payment'] = $_GET['payment'];
}

// --- 2. TRUY VẤN DANH SÁCH ĐƠN HÀNG (QUERY ORDERS) ---
$sql = "
    SELECT o.order_id AS id, o.ticket_code,
           c.name AS customer_name, c.phoneNum AS phone,
           o.total AS total_amount, o.status,
           o.payment_method, o.pickup_type, o.paid_at,
           o.booking_date AS created_at, o.expires_at,
           t.depart_time AS departure_time,
           l1.station AS from_loc, l2.station AS to_loc,
           
           -- Tính số lượng ghế đã đặt của từng đơn
           COUNT(s.seat_id) AS seat_count
    FROM `Order` o
    -- JOIN để lấy thông tin khách hàng
    JOIN Customer c  ON o.cus_id   = c.cus_id
    -- JOIN để lấy thông tin chuyến xe (Trip) và bến xe (Location)
    JOIN Trip t      ON o.trip_id  = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    -- LEFT JOIN Seat vì có thể có lỗi đơn hàng chưa có ghế
    LEFT JOIN Seat s ON s.order_id = o.order_id
    
    -- Gắn nối chuỗi các điều kiện lọc (Filters)
    WHERE " . implode(' AND ', $where) . "
    
    -- Gộp nhóm theo đơn hàng để đếm (COUNT) số ghế
    GROUP BY o.order_id
    
    -- Sắp xếp ưu tiên: Chờ duyệt (pending) lên đầu, tiếp đến Chờ thu (approved)...
    ORDER BY FIELD(o.status,'pending','approved','confirmed','cancelled'), o.booking_date DESC
";

// --- 3. ĐẾM VÀ PHÂN TRANG (PAGINATION) ---
// Tính tổng số đơn hàng thỏa mãn bộ lọc để tạo các nút Chuyển trang
$count_sql  = "SELECT COUNT(o.order_id) FROM `Order` o JOIN Customer c ON o.cus_id = c.cus_id WHERE " . implode(' AND ', $where);
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_orders = (int)$count_stmt->fetchColumn(); // Tổng số bản ghi (Đơn hàng)

$limit = 20; // 20 đơn / 1 trang
$page  = max(1, (int)($_GET['page'] ?? 1)); // Lấy trang hiện tại
$total_pages = max(1, (int)ceil($total_orders / $limit));
if ($page > $total_pages) $page = $total_pages;

$offset = ($page - 1) * $limit; // Điểm bắt đầu cắt dữ liệu SQL
$sql .= " LIMIT $limit OFFSET $offset";

// Chạy SQL lấy dữ liệu đơn hàng
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// --- 4. TRUY VẤN CÁC CHỈ SỐ NHANH (STATS BADGES) ---
$today = date('Y-m-d');
// Doanh thu hôm nay
$_st = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM `Order` WHERE status='confirmed' AND DATE(paid_at)=?");
$_st->execute([$today]); $rev_today = (float)$_st->fetchColumn();

// Doanh thu tháng này
$_st = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM `Order` WHERE status='confirmed' AND DATE_FORMAT(paid_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')");
$_st->execute([]); $rev_month = (float)$_st->fetchColumn();

// Số lượng đơn các loại trạng thái
$pending_count  = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn();
$approved_count = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='approved'")->fetchColumn();

// Tổng số đơn hôm nay
$_st = $pdo->prepare("SELECT COUNT(*) FROM `Order` WHERE DATE(booking_date)=?");
$_st->execute([$today]); $orders_today = (int)$_st->fetchColumn();

ob_start();
?>
<!-- Header -->
<header class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-4">
    <div>
        <h2 class="fs-3 fw-bold text-dark">Quản lý đơn hàng</h2>
        <p class="text-muted mt-1">Duyệt đặt chỗ và xác nhận thu tiền mặt.</p>
    </div>
    <div id="orders-action-badges" class="d-flex gap-3 flex-wrap">
        <?php if ($pending_count > 0): ?>
        <a href="?status=pending" class="bg-warning-subtle text-warning px-3 py-2 rounded-3 d-flex align-items-center gap-2 fw-bold shadow-sm">
            <i class="bi bi-circle"></i> <?= $pending_count ?> đơn chờ duyệt
        </a>
        <?php endif; ?>
        <?php if ($approved_count > 0): ?>
        <a href="?status=approved" class="bg-primary-subtle text-primary px-3 py-2 rounded-3 d-flex align-items-center gap-2 fw-bold shadow-sm">
            <i class="bi bi-cash-coin"></i> <?= $approved_count ?> đơn chờ thu tiền
        </a>
        <?php endif; ?>
    </div>
</header>

<!-- Stats Grid -->
<section id="orders-stats" class="mb-4 row row-cols-1 row-cols-md-4 g-4">
    <div class="bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="d-flex justify-content-between align-items-start position-relative z-10">
            <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"><i class="bi bi-cash-coin"></i></div>
            <span class="small fw-bold text-muted text-uppercase bg-body-tertiary px-2 py-1 rounded-2">Hôm nay</span>
        </div>
        <div class="mt-3">
            <p class="small fw-bold text-uppercase text-muted mb-1">Doanh thu</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm"><?= number_format($rev_today,0,',','.') ?>đ</h3>
            <span class="small text-muted">Chỉ tính đã thu tiền</span>
        </div>
    </div>
    <div class="bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="d-flex justify-content-between align-items-start">
            <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"><i class="bi bi-cash-coin"></i></div>
            <span class="small fw-bold text-muted text-uppercase bg-body-tertiary px-2 py-1 rounded-2">Tháng này</span>
        </div>
        <div class="mt-3">
            <p class="small fw-bold text-uppercase text-muted mb-1">Doanh thu</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm"><?= number_format($rev_month,0,',','.') ?>đ</h3>
            <span class="small text-muted">Chỉ tính đã thu tiền</span>
        </div>
    </div>
    <div class="bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="d-flex justify-content-between align-items-start">
            <div class="rounded-3 bg-warning-subtle text-warning d-flex align-items-center justify-content-center"><i class="bi bi-circle"></i></div>
        </div>
        <div class="mt-3">
            <p class="small fw-bold text-uppercase text-muted mb-1">Chờ duyệt</p>
            <h3 class="fs-3 fw-bold text-warning lh-sm"><?= $pending_count ?>đơn</h3>
            <span class="small text-muted">Cần duyệt giữ chỗ</span>
        </div>
    </div>
    <div class="bg-body p-4 rounded-4 border border-secondary-subtle shadow-sm position-relative overflow-hidden">
        <div class="d-flex justify-content-between align-items-start">
            <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"><i class="bi bi-clock"></i></div>
        </div>
        <div class="mt-3">
            <p class="small fw-bold text-uppercase text-muted mb-1">Chờ thu tiền</p>
            <h3 class="fs-3 fw-bold text-primary lh-sm"><?= $approved_count ?>đơn</h3>
            <span class="small text-muted">Khách chưa thanh toán</span>
        </div>
    </div>
</section>

<!-- Flow explanation -->
<div class="mb-4 p-4 bg-primary-subtle border border-primary-subtle rounded-3 d-flex align-items-start gap-3">
    <i class="bi bi-info-circle"></i>
    <div class="small text-dark">
        <strong>Quy trình tiền mặt:</strong>
        Khách đặt &#x2192; <span class="fw-bold">Chờ duyệt</span> &#x2192;
        Admin nhấn <span class="fw-bold text-warning">Duyệt chỗ</span> &#x2192;
        Khách đến nhà xe trả tiền &#x2192;
        Admin nhấn <span class="fw-bold text-success">Đã thu tiền</span> &#x2192;
        <span class="fw-bold text-success">Doanh thu cộng vào</span>
    </div>
</div>
<!-- Filters -->
<section class="mb-4">
    <form method="GET" id="orders-filter-form" class="row row-cols-1 row-cols-md-5 g-3">
        <div class="position-relative">
            <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
            <input name="search" id="orderSearch" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                   class="w-100 ps-5 pe-3 py-2 bg-body border border-secondary-subtle rounded-3 small"
                   placeholder="Mã, tên, SĐT..." type="text" autocomplete="off"/>
            <ul id="orderSuggestions" class="list-group position-absolute w-100 shadow d-none mt-1" style="top: 100%; left: 0; z-index: 1050; max-height: 250px; overflow-y: auto;">
            </ul>
        </div>
        <input type="date" name="date" value="<?= $_GET['date'] ?? '' ?>"
               class="px-3 py-2 border border-secondary-subtle rounded-3 small">
        <select name="status" class="px-3 py-2 border border-secondary-subtle rounded-3 small">
            <option value="">Tất cả trạng thái</option>
            <option value="pending"   <?= ($_GET['status']??'')==='pending'   ? 'selected':'' ?>>Chờ duyệt</option>
            <option value="approved"  <?= ($_GET['status']??'')==='approved'  ? 'selected':'' ?>>Chờ thu tiền</option>
            <option value="confirmed" <?= ($_GET['status']??'')==='confirmed' ? 'selected':'' ?>>Đã thu tiền</option>
            <option value="cancelled" <?= ($_GET['status']??'')==='cancelled' ? 'selected':'' ?>>Đã huỷ</option>
        </select>
        <select name="payment" class="px-3 py-2 border border-secondary-subtle rounded-3 small">
            <option value="">Tất cả PT thanh toán</option>
            <option value="cash"     <?= ($_GET['payment']??'')==='cash'     ? 'selected':'' ?>>Tiền mặt</option>
            <option value="transfer" <?= ($_GET['payment']??'')==='transfer' ? 'selected':'' ?>>Chuyển khoản</option>
        </select>
        <div class="d-flex gap-2">
            <button type="submit" class="flex-grow-1 bg-primary text-white rounded-3 fw-bold d-flex align-items-center justify-content-center gap-1 small">
                <i class="bi bi-funnel"></i> Lọc
            </button>
            <a href="/admin/orders/" class="px-3 bg-body-tertiary border border-secondary-subtle text-body rounded-3 d-flex align-items-center justify-content-center">
                <i class="bi bi-x-lg"></i>
            </a>
        </div>
    </form>
</section>

<!-- Table -->
<section id="orders-table" class="bg-body rounded-3 border border-secondary-subtle shadow overflow-hidden">
    <div class="px-4 py-3 border-bottom border-secondary-subtle bg-body-tertiary d-flex justify-content-between align-items-center">
        <h3 class="fw-bold text-dark">Kết quả: <?= $total_orders ?> đơn hàng</h3>
    </div>
    <div class="table-responsive">
        <table class="w-100">
            <thead>
                <tr class="bg-body-tertiary border-bottom border-secondary-subtle">
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Mã đơn</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Khách hàng</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Chuyến đi</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Ghế / Tiền</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Thanh toán</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase">Trạng thái</th>
                    <th class="px-4 py-3 small fw-bold text-muted text-uppercase text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody class="">
                <?php if (empty($orders)): ?>
                <tr><td colspan="7" class="px-4 py-4 text-center text-muted">Không tìm thấy đơn hàng nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                <tr class="">
                    <td class="px-4 py-3">
                        <p class="fw-bold text-dark small">#<?= htmlspecialchars($o['ticket_code']) ?></p>
                        <p class="small text-muted"><?= date('H:i d/m/Y', strtotime($o['created_at'])) ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <p class="fw-bold small">
                            <?= htmlspecialchars($o['customer_name']) ?>
                            <?php if ($o['pickup_type'] === 'custom'): ?>
                            <span class="d-inline-flex ms-1 px-1.5 py-1 rounded fw-bold text-warning" title="Đón tận nơi">
                                <i class="bi bi-bus-front"></i>ĐÓN
                            </span>
                            <?php endif; ?>
                        </p>
                        <p class="text-muted small"><?= htmlspecialchars($o['phone']) ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <p class="fw-bold text-dark small"><?= htmlspecialchars($o['from_loc']) ?> → <?= htmlspecialchars($o['to_loc']) ?></p>
                        <p class="text-muted small"><?= date('H:i d/m/Y', strtotime($o['departure_time'])) ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <p class="fw-bold small"><?= $o['seat_count'] ?> ghế</p>
                        <p class="fw-bold text-success"><?= number_format($o['total_amount'], 0, ',', '.') ?>đ</p>
                    </td>
                    <!-- Cột thanh toán: hiển thị PP + thời gian thu tiền nếu đã thu -->
                    <td class="px-4 py-3">
                        <div class="d-flex align-items-center gap-1 mb-1">
                            <?php if ($o['payment_method'] === 'cash'): ?>
                            <i class="bi bi-cash-coin"></i>
                            <span class="small fw-bold">Tiền mặt</span>
                            <?php else: ?>
                            <i class="bi bi-bank"></i>
                            <span class="small fw-bold">Chuyển khoản</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($o['paid_at']): ?>
                        <p class="small text-success fw-bold">Thu lúc <?= date('H:i d/m', strtotime($o['paid_at'])) ?></p>
                        <?php elseif ($o['status'] === 'pending'): ?>
                        <p class="small text-warning">Chưa thu</p>
                        <?php elseif ($o['status'] === 'approved'): ?>
                        <p class="small text-dark">Khách chưa đến trả</p>
                        <?php endif; ?>
                    </td>
                    <!-- Trạng thái với màu sắc rõ ràng -->
                    <td class="px-4 py-3">
                        <?php if ($o['status'] === 'pending'): ?>
                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill small fw-bold bg-warning-subtle text-warning">
                            <span class="status-dot rounded-pill bg-warning"></span>Chờ duyệt
                        </span>
                        <?php elseif ($o['status'] === 'approved'): ?>
                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill small fw-bold bg-primary-subtle text-primary">
                            <span class="status-dot rounded-pill bg-primary"></span>Chờ thu tiền
                        </span>
                        <?php elseif ($o['status'] === 'confirmed'): ?>
                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill small fw-bold bg-success-subtle text-success">
                            <span class="status-dot rounded-pill bg-success"></span>Đã thu tiền ✓
                        </span>
                        <?php else: ?>
                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill small fw-bold bg-danger-subtle text-danger">Đã huỷ</span>
                        <?php endif; ?>
                    </td>
                    <!-- Nút thao tác theo từng bước -->
                    <td class="px-4 py-3 text-end" style="white-space:nowrap;min-width:140px;">
                        <div class="admin-action-bar">
                            <?php if ($o['status'] === 'pending'): ?>
                            <!-- Bước 1: Duyệt giữ chỗ -->
                            <a href="#"
                               onclick="updateOrderStatus(event, this, 'update_status.php?id=<?= $o['id'] ?>&action=approve&ajax=1', 'Duyệt đơn #<?= $o['ticket_code'] ?>? Ghế sẽ được giữ, chờ khách đến trả tiền mặt.')"
                               class="admin-action-btn bg-warning-subtle text-warning border-warning-subtle" title="Duyệt giữ chỗ">
                                <i class="bi bi-person-check"></i> Duyệt chỗ
                            </a>
                            <a href="#"
                               onclick="updateOrderStatus(event, this, 'update_status.php?id=<?= $o['id'] ?>&action=cancel&ajax=1', 'Huỷ đơn này?')"
                               class="admin-action-btn is-icon bg-danger-subtle text-danger border-danger-subtle" title="Huỷ đơn">
                                <i class="bi bi-x-lg"></i>
                            </a>

                            <?php elseif ($o['status'] === 'approved'): ?>
                            <!-- Bước 2: Xác nhận đã thu tiền thật -->
                            <a href="#"
                               onclick="updateOrderStatus(event, this, 'update_status.php?id=<?= $o['id'] ?>&action=collect_cash&ajax=1', 'Xác nhận đã thu <?= number_format($o['total_amount'],0,'.',',') ?>đ từ khách <?= htmlspecialchars($o['customer_name'], ENT_QUOTES) ?>? Doanh thu sẽ được cập nhật.')"
                               class="admin-action-btn bg-success-subtle text-success border-success-subtle" title="Đã thu tiền mặt">
                                <i class="bi bi-cash-coin"></i> Đã thu tiền
                            </a>
                            <a href="#"
                               onclick="updateOrderStatus(event, this, 'update_status.php?id=<?= $o['id'] ?>&action=cancel&ajax=1', 'Huỷ đơn đã duyệt này?')"
                               class="admin-action-btn is-icon bg-danger-subtle text-danger border-danger-subtle" title="Huỷ đơn">
                                <i class="bi bi-x-lg"></i>
                            </a>
                            <?php endif; ?>

                            <!-- Nút xem chi tiết luôn hiển thị -->
                            <a href="detail.php?id=<?= $o['id'] ?>"
                               class="admin-action-btn is-icon bg-secondary-subtle text-secondary border-secondary-subtle" title="Chi tiết">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="print_ticket.php?id=<?= $o['id'] ?>" target="_blank"
                               class="admin-action-btn is-icon bg-info-subtle text-info border-info-subtle" title="In vé">
                                <i class="bi bi-printer"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="px-4 py-3 border-top border-secondary-subtle d-flex justify-content-between align-items-center">
        <span class="small text-muted">Trang <?= $page ?> / <?= $total_pages ?></span>
        <nav>
            <ul class="pagination pagination-sm admin-pagination mb-0">
                <?php 
                $qs = $_GET;
                if ($page > 1): 
                    $qs['page'] = $page - 1;
                ?>
                <li class="page-item"><a class="page-link" href="?<?= http_build_query($qs) ?>">Trước</a></li>
                <?php endif; ?>
                
                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): 
                    $qs['page'] = $i;
                ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query($qs) ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): 
                    $qs['page'] = $page + 1;
                ?>
                <li class="page-item"><a class="page-link" href="?<?= http_build_query($qs) ?>">Sau</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
$extra_js = <<<JS
<script>
// ==========================================
// MODULE: LÀM MỚI BẢNG ĐƠN HÀNG TỰ ĐỘNG VÀ XỬ LÝ NÚT THAO TÁC
// ==========================================
let ordersAutoRefreshBusy = false; // Cờ chặn request chồng chéo
let ordersAutoRefreshSignature = ''; // Chữ ký dữ liệu để so sánh xem có thay đổi không

// Hàm tạo "chữ ký" (signature) từ chính nội dung text đang hiển thị trên giao diện
// Nếu nội dung khác đi tức là có đơn hàng mới / đổi trạng thái
function getOrdersSignature() {
    return [
        document.getElementById('orders-action-badges')?.innerText || '',
        document.getElementById('orders-stats')?.innerText || '',
        document.getElementById('orders-table')?.innerText || ''
    ].join('|');
}

// Hàm thay thế một thẻ HTML cũ bằng thẻ HTML mới lấy từ dữ liệu fetch về
function replaceSectionFromDoc(doc, id) {
    const current = document.getElementById(id);
    const next = doc.getElementById(id);
    if (current && next) current.replaceWith(next);
}

// Hàm làm mới lại trang ngầm bằng Ajax
function refreshOrdersNow({highlight = false} = {}) {
    if (ordersAutoRefreshBusy) return Promise.resolve(false);
    ordersAutoRefreshBusy = true;

    return fetch(window.location.href, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest', // Đánh dấu là Ajax
            'Cache-Control': 'no-cache'
        }
    })
    .then(response => response.text())
    .then(html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const oldSignature = ordersAutoRefreshSignature || getOrdersSignature();

        // 1. Cập nhật thanh Badge thống kê
        replaceSectionFromDoc(doc, 'orders-action-badges');
        // 2. Cập nhật dòng Thống kê
        replaceSectionFromDoc(doc, 'orders-stats');
        // 3. Cập nhật nội dung Bảng chính
        replaceSectionFromDoc(doc, 'orders-table');

        const newSignature = getOrdersSignature();
        ordersAutoRefreshSignature = newSignature;

        // Nếu người dùng vừa có hành động (đổi trạng thái) và bảng có thay đổi
        // Tạo hiệu ứng nháy viền Xanh để báo hiệu đã load xong
        if (highlight && oldSignature !== newSignature) {
            const table = document.getElementById('orders-table');
            if (table) {
                table.classList.add('border', 'border-success');
                setTimeout(() => table.classList.remove('border', 'border-success'), 900);
            }
        }
        return oldSignature !== newSignature;
    })
    .catch(() => false)
    .finally(() => {
        ordersAutoRefreshBusy = false; // Cho phép thực thi request khác
    });
}

// Hàm tải nội dung từ URL nhưng bằng Ajax (Dành cho việc Lọc / Phân trang không load lại trang)
function loadOrdersUrl(url, {push = true, highlight = false} = {}) {
    if (ordersAutoRefreshBusy) return Promise.resolve(false);
    ordersAutoRefreshBusy = true;

    return fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Cache-Control': 'no-cache'
        }
    })
    .then(response => response.text())
    .then(html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        replaceSectionFromDoc(doc, 'orders-action-badges');
        replaceSectionFromDoc(doc, 'orders-stats');
        replaceSectionFromDoc(doc, 'orders-table');
        ordersAutoRefreshSignature = getOrdersSignature();
        
        // Cập nhật đường link trên thanh địa chỉ trình duyệt (History API) mà không load trang
        if (push) history.pushState({}, '', url);
        
        // Nháy viền Xanh dương báo hiệu đã tải url thành công
        if (highlight) {
            const table = document.getElementById('orders-table');
            if (table) {
                table.classList.add('border', 'border-primary');
                setTimeout(() => table.classList.remove('border', 'border-primary'), 700);
            }
        }
        return true;
    })
    .catch(() => false)
    .finally(() => {
        ordersAutoRefreshBusy = false;
    });
}

// Hàm Xử lý khi Admin ấn Duyệt / Huỷ / Thu tiền ngay trên bảng
function updateOrderStatus(e, btn, url, confirmMsg) {
    e.preventDefault();
    if (!confirm(confirmMsg)) return; // Hỏi xác nhận
    
    // Khoá các nút bấm trong cùng một dòng để chống double click
    const row = btn.closest('tr');
    const buttons = row.querySelectorAll('a');
    buttons.forEach(b => {
        b.style.pointerEvents = 'none';
        b.style.opacity = '0.5';
    });
    
    // Hiện thông báo "Đang xử lý..."
    const oldHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Đang xử lý...';
    
    fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            row.classList.add('bg-green-50'); // Tô nền xanh dòng thành công
            // Chờ một chút rồi gọi hàm refresh bảng để lấy dữ liệu mới nhất
            setTimeout(() => refreshOrdersNow({highlight: true}), 300);
        } else {
            alert(data.msg || 'Có lỗi xảy ra.'); // Báo lỗi
            // Phục hồi lại nút
            buttons.forEach(b => {
                b.style.pointerEvents = 'auto';
                b.style.opacity = '1';
            });
            btn.innerHTML = oldHtml;
        }
    })
    .catch(err => {
        alert('Lỗi kết nối máy chủ.');
        buttons.forEach(b => {
            b.style.pointerEvents = 'auto';
            b.style.opacity = '1';
        });
        btn.innerHTML = oldHtml;
    });
}

// Khởi chạy khi DOM load xong
document.addEventListener('DOMContentLoaded', () => {
    ordersAutoRefreshSignature = getOrdersSignature();
    
    // Tự động Polling làm mới bảng 3 giây một lần (Không làm F5 trang)
    setInterval(() => refreshOrdersNow({highlight: true}), 3000);

    // Bắt sự kiện Gửi Form Lọc (Filter) bằng Ajax
    const filterForm = document.getElementById('orders-filter-form');
    if (filterForm) {
        filterForm.addEventListener('submit', event => {
            event.preventDefault();
            const url = '/admin/orders/?' + new URLSearchParams(new FormData(filterForm)).toString();
            loadOrdersUrl(url, {push: true, highlight: true});
        });
    }

    // Bắt sự kiện Chuyển trang (Pagination) bằng Ajax
    document.addEventListener('click', event => {
        const pageLink = event.target.closest('#orders-table .pagination a');
        if (!pageLink) return;
        event.preventDefault(); // Chặn hành vi click thẻ <a>
        loadOrdersUrl(pageLink.href, {push: true, highlight: true});
    });

    bindOrderSearchSuggestions();
});

// ==========================================
// MODULE: TÌM KIẾM ĐƠN HÀNG TRỰC TIẾP (AUTOCOMPLETE SUGGESTIONS)
// ==========================================
function bindOrderSearchSuggestions() {
    const input = document.getElementById('orderSearch');
    const suggestionsBox = document.getElementById('orderSuggestions');
    if (!input || !suggestionsBox) return;

    // Chuẩn hoá chuỗi bỏ dấu tiếng Việt để so sánh
    function normalize(str) {
        return str.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    input.addEventListener('input', function () {
        const q = normalize(this.value.trim());
        let suggestions = new Set();
        
        // Quét tất cả các dòng trên bảng hiện hành
        const rows = document.querySelectorAll('#orders-table tbody tr');

        if (q) {
            rows.forEach(row => {
                // 1. Quét tìm mã vé (Ticket Code)
                const codeEl = row.querySelector('td:nth-child(1) p.fw-bold');
                if (codeEl) {
                    const code = codeEl.textContent.trim().replace('#', '');
                    if (normalize(code).includes(q)) suggestions.add(code);
                }
                
                // 2. Quét tìm tên Hành khách
                const nameEl = row.querySelector('td:nth-child(2) p.fw-bold');
                if (nameEl) {
                    let nameClone = nameEl.cloneNode(true);
                    const span = nameClone.querySelector('span');
                    if (span) span.remove(); // Bỏ badge "custom"
                    const name = nameClone.textContent.trim();
                    if (normalize(name).includes(q)) suggestions.add(name);
                }
                
                // 3. Quét tìm số điện thoại
                const phoneEl = row.querySelector('td:nth-child(2) p.text-muted');
                if (phoneEl) {
                    const phone = phoneEl.textContent.trim();
                    if (normalize(phone).includes(q)) suggestions.add(phone);
                }
            });
        }

        // Vẽ hộp Gợi ý nếu tìm thấy
        suggestionsBox.innerHTML = '';
        if (q && suggestions.size > 0) {
            suggestionsBox.classList.remove('d-none');
            suggestions.forEach(suggestion => {
                const li = document.createElement('li');
                li.className = 'list-group-item list-group-item-action cursor-pointer small py-2';
                li.textContent = suggestion;
                li.style.cursor = 'pointer';
                li.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    input.value = suggestion;
                    suggestionsBox.classList.add('d-none');
                    const form = input.closest('form');
                    if(form) form.dispatchEvent(new Event('submit'));
                });
                suggestionsBox.appendChild(li);
            });
        } else {
            suggestionsBox.classList.add('d-none');
        }
    });

    input.addEventListener('blur', function() {
        suggestionsBox.classList.add('d-none');
    });

    input.addEventListener('focus', function() {
        if (this.value.trim() && suggestionsBox.children.length > 0) {
            suggestionsBox.classList.remove('d-none');
        }
    });
}

window.addEventListener('adminRealtimeChanged', () => {
    refreshOrdersNow({highlight: true});
});
</script>
JS;
require '../layout.php';
