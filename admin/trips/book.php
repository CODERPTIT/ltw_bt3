<?php
/**
 * admin/trips/book.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - Trang Đặt vé hộ dành cho Admin hoặc Nhân viên tổng đài.
 * - Hiển thị sơ đồ ghế động (Dynamic Seat Map) dựa trên số lượng ghế và loại xe (1 tầng/2 tầng).
 * - Sử dụng Database Transaction (Lệnh `SELECT ... FOR UPDATE`) để đảm bảo không bị xung đột (Race Condition) khi 2 nhân viên cùng đặt 1 ghế.
 * - Kết hợp Javascript Polling gửi request ngầm đến `seat_status.php` mỗi 3 giây để cập nhật trạng thái ghế theo thời gian thực.
 */
// admin/trips/book.php
require '../../db.php';
$required_role = 'admin';
require '../auth_check.php';

$trip_id = (int)($_GET['id'] ?? $_POST['trip_id'] ?? 0);

// Fetch Trip Details
$stmt = $pdo->prepare("
    SELECT t.*,
           l1.station AS from_loc, l2.station AS to_loc
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE t.trip_id = ?
      AND t.status = 'scheduled'
      AND t.is_template = 0
      AND t.depart_time > NOW()
");
$stmt->execute([$trip_id]);
$trip = $stmt->fetch();

if (!$trip) {
    $_SESSION['flash'] = ['type'=>'danger', 'msg'=>'Không tìm thấy chuyến hoặc chuyến đã chạy.'];
    header('Location: /admin/trips/');
    exit;
}

// --- Xử lý khi Form Đặt vé hộ được submit (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Giải mã mảng ghế chọn từ chuỗi JSON ẩn trong form (VD: ["A01", "B02"])
    $selected_seats = json_decode($_POST['selected_seats'] ?? '[]', true);
    if (!is_array($selected_seats)) $selected_seats = [];
    
    // Loại bỏ khoảng trắng thừa và lọc các giá trị ghế trùng lặp
    $selected_seats = array_values(array_unique(array_map('trim', $selected_seats)));
    
    // Lấy thông tin khách hàng từ Form
    $cus_name  = trim($_POST['customer_name'] ?? '');
    $cus_phone = trim($_POST['customer_phone'] ?? '');
    
    // Lấy trạng thái thanh toán từ Admin chọn (Mặc định là 'approved' - Chờ thu tiền)
    $status    = $_POST['status'] ?? 'approved'; 
    
    try {
        // 1. KIỂM TRA DỮ LIỆU ĐẦU VÀO (VALIDATION)
        if (empty($selected_seats) || !$cus_name || !$cus_phone) {
            throw new Exception("Vui lòng nhập đủ thông tin và chọn ít nhất 1 ghế.");
        }
        
        // Giới hạn số lượng đặt (chống spam/đặt lố)
        if (count($selected_seats) > 5) {
            throw new Exception("Chỉ được chọn tối đa 5 ghế mỗi lần đặt.");
        }
        
        // Kiểm tra định dạng mã ghế (Ví dụ: A01, B12, C09)
        foreach ($selected_seats as $seat_code) {
            if (!preg_match('/^[A-Z][0-9]{2}$/', $seat_code)) {
                throw new Exception("Mã ghế không hợp lệ.");
            }
        }

        // BẮT ĐẦU GIAO DỊCH (DATABASE TRANSACTION)
        // Rất quan trọng để đảm bảo tính toàn vẹn dữ liệu: Nếu một bước thất bại, toàn bộ bị hủy (Rollback)
        $pdo->beginTransaction();
        
        // 2. TÌM HOẶC TẠO MỚI KHÁCH HÀNG (Dựa vào Số Điện Thoại)
        $cStmt = $pdo->prepare("SELECT cus_id FROM Customer WHERE phoneNum = ?");
        $cStmt->execute([$cus_phone]);
        $cus_id = $cStmt->fetchColumn();
        
        if (!$cus_id) {
            // Nếu khách hàng mới, chèn vào bảng Customer và lấy lại ID vừa tạo
            $pdo->prepare("INSERT INTO Customer (name, phoneNum) VALUES (?, ?)")->execute([$cus_name, $cus_phone]);
            $cus_id = $pdo->lastInsertId();
        } else {
            // Nếu khách hàng cũ, cập nhật lại tên đề phòng họ thay đổi tên
            $pdo->prepare("UPDATE Customer SET name = ? WHERE cus_id = ?")->execute([$cus_name, $cus_id]);
        }
        
        // 3. KIỂM TRA TÌNH TRẠNG CHỖ NGỒI (CONCURRENCY CHECK / CHỐNG XUNG ĐỘT)
        // Tạo các dấu hỏi (?) tương ứng số lượng ghế để dùng cho toán tử IN (...)
        $placeholders = implode(',', array_fill(0, count($selected_seats), '?'));
        $checkParams = array_merge([$trip_id], $selected_seats);
        
        // Câu lệnh "SELECT ... FOR UPDATE" cực kỳ quan trọng!
        // Nó sẽ "Khóa" (Lock) các dòng ghế này lại cho đến khi Transaction kết thúc, 
        // ngăn chặn việc 2 nhân viên đặt cùng lúc 1 ghế gây ra quá số lượng (Overbooking).
        $checkStmt = $pdo->prepare("
            SELECT seat_code FROM Seat s
            WHERE s.trip_id = ? AND s.is_active = 1 AND s.seat_code IN ($placeholders)
            FOR UPDATE
        ");
        $checkStmt->execute($checkParams);
        $taken = $checkStmt->fetchAll(PDO::FETCH_COLUMN); // Lấy danh sách các ghế ĐÃ BỊ ĐẶT
        
        // Nếu mảng $taken có dữ liệu, nghĩa là có ít nhất 1 ghế trong danh sách chọn đã bị người khác mua mất
        if (!empty($taken)) {
            throw new Exception("Ghế " . implode(', ', $taken) . " đã bị người khác đặt mất. Vui lòng chọn ghế khác.");
        }
        
        // 4. TẠO ĐƠN HÀNG MỚI (ORDER)
        // Sinh ngẫu nhiên mã vé bắt đầu bằng chữ B (VD: B9FA21)
        $ticket_code = 'B' . strtoupper(substr(md5(uniqid()), 0, 6));
        $total_amount = count($selected_seats) * $trip['price']; // Tính tổng tiền
        
        $orderStmt = $pdo->prepare("
            INSERT INTO `Order` (cus_id, trip_id, ticket_code, total, status, payment_method, pickup_type)
            VALUES (?, ?, ?, ?, ?, 'cash', 'station')
        ");
        $orderStmt->execute([$cus_id, $trip_id, $ticket_code, $total_amount, $status]);
        $order_id = $pdo->lastInsertId();
        
        // Nếu Admin chọn trạng thái "Đã thu tiền" (confirmed) thì cập nhật luôn thời gian thanh toán
        if ($status === 'confirmed') {
            $pdo->prepare("UPDATE `Order` SET paid_at = NOW() WHERE order_id = ?")->execute([$order_id]);
        }
        
        // 5. GIỮ CHỖ (LƯU VÀO BẢNG SEAT)
        $seatStmt = $pdo->prepare("INSERT INTO Seat (order_id, trip_id, seat_code, is_active) VALUES (?, ?, ?, 1)");
        foreach ($selected_seats as $pos) {
            $seatStmt->execute([$order_id, $trip_id, $pos]);
        }
        
        // HOÀN TẤT GIAO DỊCH (COMMIT) - Lưu vĩnh viễn dữ liệu vào CSDL
        $pdo->commit();
        
        $_SESSION['flash'] = ['type'=>'success', 'msg'=>"Đặt vé hộ thành công! Mã vé: $ticket_code"];
        // Chuyển hướng sang trang chi tiết đơn hàng vừa tạo để in vé
        header("Location: /admin/orders/detail.php?id=$order_id");
        exit;
        
    } catch (Exception $e) {
        // HỦY BỎ GIAO DỊCH (ROLLBACK) nếu có bất kỳ lỗi nào xảy ra ở các bước trên
        if ($pdo->inTransaction()) $pdo->rollBack();
        
        // Mã lỗi 23000 thường là do vi phạm khóa Unique (2 người cố gắng lưu cùng 1 mã ghế)
        $error = ($e instanceof PDOException && $e->getCode() === '23000')
            ? 'Một số ghế vừa được người khác đặt. Vui lòng chọn lại.'
            : $e->getMessage();
    }
}

// Fetch already booked seats to render map
$stmt = $pdo->prepare("
    SELECT s.seat_code 
    FROM Seat s 
    WHERE s.trip_id = ? AND s.is_active = 1
");
$stmt->execute([$trip_id]);
$booked = $stmt->fetchAll(PDO::FETCH_COLUMN);

$page_title = 'Đặt vé hộ (Tổng đài)';
ob_start();
?>
<style>
    .trip-book-page .booking-shell {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 380px;
        gap: 1.25rem;
        align-items: start;
    }

    .trip-book-page .seat-map-card {
        min-height: auto !important;
    }

    .trip-book-page .seat-map-wrap {
        max-width: 680px;
        border-radius: .75rem;
    }

    .trip-book-page .seat-grid {
        display: grid;
        grid-template-columns: 54px 54px 30px 54px 54px; /* 2 seats, aisle, 2 seats */
        justify-content: center;
        gap: .75rem;
    }

    .trip-book-page .seat-btn {
        width: 54px;
        height: 46px;
        min-width: 54px;
        min-height: 46px;
        padding: 0;
    }

    .trip-book-page .legend-chip {
        width: 24px;
        height: 24px;
        flex: 0 0 24px;
    }

    .trip-book-page .booking-panel {
        top: 1rem;
    }

    @media (max-width: 1200px) {
        .trip-book-page .booking-shell {
            grid-template-columns: 1fr;
        }
        .trip-book-page .booking-panel {
            position: static !important;
        }
    }

    @media (max-width: 640px) {
        .trip-book-page .seat-grid {
            grid-template-columns: repeat(4, 48px);
            gap: .65rem;
        }
        .trip-book-page .seat-btn {
            width: 48px;
            min-width: 48px;
        }
    }
</style>

<div class="trip-book-page">


<!-- Header -->
<header class="mb-4">
    <nav class="d-flex small text-muted mb-1">
        <span>Hệ thống</span>
        <span class="mx-2">/</span>
        <a href="/admin/trips/" class="">Quản lý chuyến</a>
        <span class="mx-2">/</span>
        <span class="text-muted">Đặt vé hộ</span>
    </nav>
    <h2 class="fs-3 fw-bold text-dark">Tạo đơn đặt vé mới</h2>
</header>

<?php if (isset($error)): ?>
<div class="mb-4 p-4 bg-danger-subtle text-danger rounded-3 d-flex align-items-center gap-3 border">
    <i class="bi bi-exclamation-triangle"></i>
    <span class="fw-bold"><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<div class="booking-shell">
    
    <!-- Left: Seat Selection Map -->
    <div>
        <div class="seat-map-card bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="fs-4 fw-bold text-dark">Sơ đồ ghế ngồi</h3>
                <div class="text-end">
                    <p class="fw-bold text-dark"><?= htmlspecialchars($trip['from_loc']) ?> → <?= htmlspecialchars($trip['to_loc']) ?></p>
                    <p class="small text-muted"><?= date('H:i d/m/Y', strtotime($trip['depart_time'])) ?> • Xe <?= htmlspecialchars($trip['type']) ?></p>
                </div>
            </div>
            
            <div class="d-flex flex-wrap align-items-center justify-content-center gap-4 mb-4 p-3 bg-body-tertiary rounded-3">
                <div class="d-flex align-items-center gap-2"><div class="legend-chip border border-2 border-secondary-subtle rounded-3 bg-body"></div><span class="small">Ghế trống</span></div>
                <div class="d-flex align-items-center gap-2"><div class="legend-chip border border-2 border-secondary-subtle rounded-3 bg-secondary-subtle text-muted d-flex align-items-center justify-content-center"><i class="bi bi-x-lg"></i></div><span class="small">Đã đặt</span></div>
                <div class="d-flex align-items-center gap-2"><div class="legend-chip rounded-3 bg-primary text-body d-flex align-items-center justify-content-center border border-primary"><i class="bi bi-check-lg"></i></div><span class="small fw-bold text-dark">Đang chọn</span></div>
            </div>

            <!-- Seat Map Generator -->
            <div class="seat-map-wrap position-relative w-100 mx-auto p-4 border border-2 border-secondary-subtle bg-body">
                <div class="mx-auto mb-4 border border-2 border-secondary-subtle rounded-pill d-flex justify-content-between px-2 align-items-center" style="height:8px">
                    <div class="rounded-pill bg-secondary-subtle" style="width:8px;height:8px"></div><div class="rounded-pill bg-secondary-subtle" style="width:8px;height:8px"></div>
                </div>
                
                <?php 
                $total_seats = (int)$trip['total_seat'];
                $seats = [];
                if ($total_seats >= 20 && stripos($trip['type'], 'gh') === false) {
                    $half = ceil($total_seats / 2);
                    for ($i = 1; $i <= $half; $i++) {
                        $code = 'A' . str_pad($i, 2, '0', STR_PAD_LEFT);
                        $seats[] = ['code' => $code, 'is_booked' => in_array($code, $booked)];
                    }
                    for ($i = 1; $i <= ($total_seats - $half); $i++) {
                        $code = 'B' . str_pad($i, 2, '0', STR_PAD_LEFT);
                        $seats[] = ['code' => $code, 'is_booked' => in_array($code, $booked)];
                    }
                } else {
                    for ($i = 1; $i <= $total_seats; $i++) {
                        $code = 'S' . str_pad($i, 2, '0', STR_PAD_LEFT);
                        $seats[] = ['code' => $code, 'is_booked' => in_array($code, $booked)];
                    }
                }
                
                $lower_seats = [];
                $upper_seats = [];
                foreach ($seats as $s) {
                    if (strpos($s['code'], 'B') === 0) {
                        $upper_seats[] = $s;
                    } else {
                        $lower_seats[] = $s;
                    }
                }
                ?>
                <div class="row row-cols-1 row-cols-md-2 g-4">
                    <!-- Tầng 1 -->
                    <div>
                        <div class="text-center fw-bold text-dark mb-3 pb-2 border-bottom">TẦNG 1 (TẦNG DƯỚI)</div>
                        <div class="d-flex justify-content-between mb-4 px-3" style="max-width: 300px; margin: 0 auto;">
                            <div class="bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center text-muted" style="width: 40px; height: 40px;">
                                <i class="bi bi-person fs-5" title="Tài xế"></i>
                            </div>
                            <div class="bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center text-muted" style="width: 40px; height: 40px;">
                                <i class="bi bi-door-open fs-5" title="Cửa lên xuống"></i>
                            </div>
                        </div>
                        <div class="seat-grid">
                            <?php 
                            $col = 0;
                            foreach ($lower_seats as $seat): 
                                $col++;
                            ?>
                                <button type="button" data-seat="<?= htmlspecialchars($seat['code']) ?>" data-price="<?= $trip['price'] ?>"
                                        class="seat-btn aspect-square rounded-3 d-flex align-items-center justify-content-center fw-bold small <?= $seat['is_booked'] ? 'bg-secondary-subtle border border-2 border-secondary-subtle text-muted booked' : 'bg-body border border-2 border-secondary-subtle text-body' ?>"
                                        <?= $seat['is_booked'] ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($seat['code']) ?>
                                </button>
                                <?php if ($col % 4 == 2): ?>
                                    <div class="seat-btn" style="visibility: hidden;"></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Tầng 2 -->
                    <?php if (!empty($upper_seats)): ?>
                    <div>
                        <div class="text-center fw-bold text-dark mb-3 pb-2 border-bottom">TẦNG 2 (TẦNG TRÊN)</div>
                        <div class="mb-4" style="height: 40px;"></div>
                        <div class="seat-grid">
                            <?php 
                            $col = 0;
                            foreach ($upper_seats as $seat): 
                                $col++;
                            ?>
                                <button type="button" data-seat="<?= htmlspecialchars($seat['code']) ?>" data-price="<?= $trip['price'] ?>"
                                        class="seat-btn aspect-square rounded-3 d-flex align-items-center justify-content-center fw-bold small <?= $seat['is_booked'] ? 'bg-secondary-subtle border border-2 border-secondary-subtle text-muted booked' : 'bg-body border border-2 border-secondary-subtle text-body' ?>"
                                        <?= $seat['is_booked'] ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($seat['code']) ?>
                                </button>
                                <?php if ($col % 4 == 2): ?>
                                    <div class="seat-btn" style="visibility: hidden;"></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="mt-4 pt-3 border-secondary-subtle text-center">
                    <i class="bi bi-car-front"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right: Customer Info Form -->
    <div class="">
        <form method="POST" id="bookingForm" class="booking-panel bg-body p-4 rounded-3 border border-secondary-subtle shadow-sm position-sticky">
            <input type="hidden" name="trip_id" value="<?= $trip_id ?>">
            <input type="hidden" name="selected_seats" id="selectedSeatsInput" value="[]">
            
            <h3 class="fs-5 fw-bold text-dark mb-4">Thông tin đặt vé</h3>
            
            <div class="mb-3">
                <label class="d-block small fw-bold text-muted mb-1">Họ tên khách hàng <span class="text-danger">*</span></label>
                <div class="position-relative">
                    <i class="bi bi-person position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" name="customer_name" required class="w-100 ps-5 pe-3 py-2 border border-secondary-subtle rounded-3" placeholder="Ví dụ: Nguyễn Văn A">
                </div>
            </div>
            
            <div class="mb-4">
                <label class="d-block small fw-bold text-muted mb-1">Số điện thoại <span class="text-danger">*</span></label>
                <div class="position-relative">
                    <i class="bi bi-telephone position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="tel" name="customer_phone" required class="w-100 ps-5 pe-3 py-2 border border-secondary-subtle rounded-3" placeholder="Ví dụ: 0912345678">
                </div>
            </div>

            <div class="mb-4 border-top border-secondary-subtle pt-4">
                <label class="d-block small fw-bold text-muted mb-3">Trạng thái đơn hàng</label>
                
                <label class="d-flex align-items-center gap-3 p-3 border border-secondary-subtle rounded-3 mb-2">
                    <input type="radio" name="status" value="approved" checked class="form-check-input flex-shrink-0 m-0 border-primary">
                    <div>
                        <div class="fw-bold text-dark small">Chờ thu tiền (Giữ chỗ)</div>
                        <div class="small text-muted">Khách sẽ đến bến trả tiền sau.</div>
                    </div>
                </label>

                <label class="d-flex align-items-center gap-3 p-3 border border-secondary-subtle rounded-3">
                    <input type="radio" name="status" value="confirmed" class="form-check-input flex-shrink-0 m-0 border-success">
                    <div>
                        <div class="fw-bold text-success small">Đã thu tiền</div>
                        <div class="small text-muted">Khách trả tiền mặt ngay lập tức, cập nhật doanh thu.</div>
                    </div>
                </label>
            </div>
            
            <div class="bg-body-tertiary p-4 rounded-3 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted">Số ghế chọn:</span>
                    <span class="fw-bold text-dark" id="lblSeatCount">0</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Tổng tiền:</span>
                    <span class="fs-5 fw-bold text-danger" id="lblTotalPrice">0đ</span>
                </div>
            </div>
            
            <button type="submit" id="btnSubmit" disabled class="w-100 py-3 bg-primary text-white rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-cart-check"></i>
                Xác nhận tạo đơn
            </button>
        </form>
    </div>
</div>

</div>
<?php
$content = ob_get_clean();
$price = $trip['price'];
$extra_js = <<<JS
<script>
let selectedSeats = [];
const pricePerSeat = $price;

document.querySelectorAll('.seat-btn:not([disabled])').forEach(btn => {
    btn.addEventListener('click', function() {
        const seatId = this.dataset.seat;
        if (selectedSeats.includes(seatId)) {
            selectedSeats = selectedSeats.filter(id => id !== seatId);
            this.classList.remove('bg-primary', 'border-primary');
            this.classList.add('bg-body');
        } else {
            selectedSeats.push(seatId);
            this.classList.remove('bg-body');
            this.classList.add('bg-primary', 'border-primary');
        }
        
        updateSummary();
    });
});

function updateSummary() {
    const count = selectedSeats.length;
    const total = count * pricePerSeat;
    
    document.getElementById('lblSeatCount').innerText = count;
    document.getElementById('lblTotalPrice').innerText = total.toLocaleString('vi-VN') + 'đ';
    document.getElementById('selectedSeatsInput').value = JSON.stringify(selectedSeats);
    
    document.getElementById('btnSubmit').disabled = count === 0;
}

document.getElementById('bookingForm').addEventListener('submit', function(e) {
    if (selectedSeats.length === 0) {
        e.preventDefault();
        alert('Vui lòng chọn ít nhất 1 ghế trên sơ đồ!');
    }
});

let adminSeatStatusSignature = '';
let adminSeatStatusBusy = false;

function markAdminSeatBooked(btn) {
    const seat = btn.dataset.seat;
    selectedSeats = selectedSeats.filter(id => id !== seat);
    btn.disabled = true;
    btn.classList.remove('bg-body', 'bg-primary', 'border-primary', 'text-body');
    btn.classList.add('bg-secondary-subtle', 'border-secondary-subtle', 'text-muted', 'booked');
}

function refreshAdminSeatStatus() {
    if (adminSeatStatusBusy) return;
    adminSeatStatusBusy = true;

    fetch('/seat_status.php?trip_id={$trip_id}', {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Cache-Control': 'no-cache'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) return;
        if (!adminSeatStatusSignature) {
            adminSeatStatusSignature = data.signature;
            return;
        }
        if (data.signature === adminSeatStatusSignature) return;
        adminSeatStatusSignature = data.signature;

        let changedSelectedSeat = false;
        document.querySelectorAll('.seat-btn[data-seat]').forEach(btn => {
            if (data.seats[btn.dataset.seat] && !btn.disabled) {
                if (selectedSeats.includes(btn.dataset.seat)) changedSelectedSeat = true;
                markAdminSeatBooked(btn);
            }
        });
        updateSummary();
        if (changedSelectedSeat) {
            alert('Một số ghế đang chọn vừa được đặt ở nơi khác. Vui lòng chọn lại.');
        }
    })
    .catch(() => {})
    .finally(() => {
        adminSeatStatusBusy = false;
    });
}

refreshAdminSeatStatus();
setInterval(refreshAdminSeatStatus, 3000);
</script>
JS;
require '../layout.php';
