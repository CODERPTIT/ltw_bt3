<?php
// booking.php — Chọn ghế
session_start();
require 'db.php';

$trip_id = (int)($_GET['trip_id'] ?? 0);
if (!$trip_id) { header('Location: /'); exit; }

$stmt = $pdo->prepare("
    SELECT t.*, l1.station AS from_loc, l2.station AS to_loc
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
if (!$trip) { header('Location: /search.php'); exit; }

$stmt = $pdo->prepare("
    SELECT s.seat_code, o.status AS order_status
    FROM Seat s
    JOIN `Order` o ON s.order_id = o.order_id
    WHERE s.trip_id = ? AND s.is_active = 1
");
$stmt->execute([$trip_id]);
// Map seat_code => status
$seat_status_map = [];
foreach ($stmt->fetchAll() as $row) {
    // confirmed beats pending if somehow double-booked
    if (!isset($seat_status_map[$row['seat_code']]) || $row['order_status'] === 'confirmed') {
        $seat_status_map[$row['seat_code']] = $row['order_status'];
    }
}

$total_seats = (int)$trip['total_seat'];
$seats = [];
if ($total_seats >= 20 && stripos($trip['type'], 'gh') === false) {
    $half = ceil($total_seats / 2);
    for ($i = 1; $i <= $half; $i++) {
        $code = 'A' . str_pad($i, 2, '0', STR_PAD_LEFT);
        $seats[] = ['id' => $code, 'seat_code' => $code, 'status' => $seat_status_map[$code] ?? 'available'];
    }
    for ($i = 1; $i <= ($total_seats - $half); $i++) {
        $code = 'B' . str_pad($i, 2, '0', STR_PAD_LEFT);
        $seats[] = ['id' => $code, 'seat_code' => $code, 'status' => $seat_status_map[$code] ?? 'available'];
    }
} else {
    for ($i = 1; $i <= $total_seats; $i++) {
        $code = 'S' . str_pad($i, 2, '0', STR_PAD_LEFT);
        $seats[] = ['id' => $code, 'seat_code' => $code, 'status' => $seat_status_map[$code] ?? 'available'];
    }
}

$booked_count    = count(array_filter($seats, fn($s) => $s['status'] !== 'available'));
$available_count = count($seats) - $booked_count;

$error = $_SESSION['booking_error'] ?? null;
unset($_SESSION['booking_error']);

// Separate seats into lower and upper decks
$lower_seats = [];
$upper_seats = [];
foreach ($seats as $s) {
    if (strpos($s['seat_code'], 'B') === 0) {
        $upper_seats[] = $s;
    } else {
        $lower_seats[] = $s;
    }
}

// Helper: CSS classes per status
function seatClasses(string $status): string {
    return match($status) {
        'confirmed' => 'bg-secondary-subtle border-secondary-subtle text-muted disabled confirmed',
        'pending'   => 'bg-warning border-warning text-dark disabled pending',
        default     => 'bg-white border-secondary-subtle text-body available',
    };
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Chọn Ghế — TransSpeed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
    <link href="/assets/css/theme.css" rel="stylesheet">
    <style>
        :root {
            --ts-primary: var(--app-primary);
            --ts-blue: var(--app-primary);
            --ts-orange: var(--app-warning);
            --ts-bg: var(--app-bg);
            --ts-border: var(--app-border);
            --ts-muted: var(--app-text-muted);
        }
        body { font-family: Inter, system-ui, sans-serif; background: #f8fafc; color: #1e293b; }
        a { text-decoration: none; }
        .text-primary { color: var(--ts-blue) !important; }
        .bg-primary { background-color: var(--ts-primary) !important; }
        .text-warning { color: var(--ts-orange) !important; }
        .bg-warning, .btn-warning { background-color: var(--ts-orange) !important; border-color: var(--ts-orange) !important; }
        .text-danger, .text-success, .text-info { color: var(--ts-blue) !important; }
        .bg-danger, .bg-success, .bg-info { background-color: var(--ts-blue) !important; }
        .bg-danger-subtle, .bg-success-subtle, .bg-info-subtle, .bg-primary-subtle, .bg-warning-subtle { background-color: #f1f5f9 !important; }
        .border-danger, .border-success, .border-info,
        .border-danger-subtle, .border-success-subtle, .border-info-subtle, .border-primary-subtle, .border-warning-subtle {
            border-color: var(--ts-border) !important;
        }
        /* Seat buttons */
        .seat-btn {
            width: 56px; height: 48px;
            border-radius: 8px !important;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s ease;
        }
        .seat-btn.available {
            background: #fff;
            border-color: #94a3b8 !important;
            color: #475569;
        }
        .seat-btn.available:hover {
            background: #eff6ff;
            border-color: var(--app-primary) !important;
            color: var(--app-primary);
        }
        .seat-btn.pending {
            background: #f1f5f9;
            border-color: var(--app-warning) !important;
            color: #8a5200;
            cursor: not-allowed;
        }
        .seat-btn.confirmed {
            background: #eef2f6 !important;
            border-color: #cbd5e1 !important;
            color: var(--app-text-muted) !important;
            cursor: not-allowed;
        }
        .seat-btn.seat-selected {
            background: var(--app-primary) !important;
            border-color: var(--app-primary) !important;
            color: #fff !important;
        }
        .seat-btn:disabled { opacity: 0.85; }
        /* Stepper */
        .step-icon { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1rem; }
        .step-line { flex-grow: 1; height: 2px; margin-bottom: 28px; }
        /* Seat panel */
        .seat-panel {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0;
        }
        /* 2-floor container */
        .two-floor-wrap {
            display: flex;
            gap: 0;
            justify-content: center;
            align-items: flex-start;
            flex-wrap: wrap;
        }
        .deck-panel {
            flex: 1;
            min-width: 240px;
            max-width: 340px;
            padding: 0 20px 16px;
        }
        .deck-panel:first-child {
            border-right: 2px dashed #e2e8f0;
        }
        .deck-title {
            text-align: center;
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.04em;
            color: #1e40af;
            padding-bottom: 12px;
            margin-bottom: 16px;
            border-bottom: 1px solid #e2e8f0;
        }
        .deck-icons-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding: 0 4px;
        }
        .deck-icon-box {
            width: 36px; height: 32px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
        }
    </style>



</head>
<body class="bg-body-tertiary text-body min-vh-100">
<!-- TopAppBar -->
<header class="bg-white shadow-sm position-sticky top-0 z-3" style="border-bottom:1px solid #e2e8f0;">
    <nav class="d-flex justify-content-between align-items-center px-4 w-100 mx-auto" style="height:64px; max-width:1400px;">
        <a href="/" class="fs-4 fw-bold" style="color:#1e40af;">TransSpeed</a>
        <div class="d-none d-md-flex align-items-center" style="gap:2.5rem;">
            <a class="text-secondary fw-medium" href="/">Tìm chuyến</a>
            <a class="text-secondary fw-medium" href="#">Vé của tôi</a>
            <a class="text-secondary fw-medium" href="#">Hỗ trợ</a>
        </div>
        <div>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="/admin/dashboard.php" class="btn btn-primary px-4 fw-bold">Dashboard</a>
            <?php else: ?>
                <a href="/login.php" class="btn btn-primary px-4 fw-bold">Đăng nhập</a>
            <?php endif; ?>
        </div>
    </nav>
</header>
<main class="py-4 px-3 px-md-5" style="min-height:calc(100vh - 64px);">

    <!-- Stepper -->
    <div class="d-flex justify-content-center mb-5" style="max-width:600px;margin:0 auto 2rem;">
        <div class="d-flex align-items-center w-100">
            <!-- Step 1 -->
            <div class="d-flex flex-column align-items-center">
                <div class="step-icon bg-primary text-white shadow-sm">
                    <i class="bi bi-check-lg"></i>
                </div>
                <span class="small fw-semibold mt-2" style="color:#1e40af;">Tìm chuyến</span>
            </div>
            <div class="step-line" style="background:#1e40af;"></div>
            <!-- Step 2 -->
            <div class="d-flex flex-column align-items-center">
                <div class="step-icon text-white shadow" style="background:#f59e0b;">
                    <i class="bi bi-grid-3x2-gap-fill"></i>
                </div>
                <span class="small fw-bold mt-2" style="color:#f59e0b;">Chọn ghế</span>
            </div>
            <div class="step-line" style="background:#e2e8f0;"></div>
            <!-- Step 3 -->
            <div class="d-flex flex-column align-items-center opacity-50">
                <div class="step-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <span class="small text-muted mt-2">Thanh toán</span>
            </div>
        </div>
    </div>

    <?php if ($error): ?>
    <div class="bg-danger-subtle text-danger p-4 rounded-3 mb-4 d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle"></i>
        <span><?= htmlspecialchars($error) ?></span>
    </div>
    <?php endif; ?>

    <div class="row g-4 align-items-start" style="max-width:1200px;margin:0 auto;">
        <!-- Left: Seat Map -->
        <div class="col-lg-8">
            <div class="bg-white rounded-4 border border-secondary-subtle shadow-sm p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start mb-4">
                    <div>
                        <h2 class="fs-5 fw-bold mb-1" style="color:#1e293b;">Chọn ghế của bạn</h2>
                        <p class="text-muted small mb-0"><?= $available_count ?> ghế trống còn lại</p>
                    </div>
                    <!-- Legend -->
                    <div class="d-flex flex-wrap gap-3 mt-1">
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:22px;height:20px;border-radius:5px;background:#fff;border:2px solid #94a3b8;"></div>
                            <span class="small text-muted">Trống</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:22px;height:20px;border-radius:5px;background:#f1f5f9;border:2px solid var(--app-warning);"></div>
                            <span class="small text-muted">Đang giữ</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:22px;height:20px;border-radius:5px;background:#eef2f6;border:2px solid #cbd5e1;"></div>
                            <span class="small text-muted">Đã bán</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:22px;height:20px;border-radius:5px;background:#1e40af;border:2px solid #1e40af;"></div>
                            <span class="small text-muted">Đang chọn</span>
                        </div>
                    </div>
                </div>
                <?php if (!empty($upper_seats)): ?>
                <!-- 2-FLOOR BUS -->
                <div class="two-floor-wrap">

                    <!-- TẦNG 1 (DƯỚI) -->
                    <div class="deck-panel">
                        <div class="deck-title">Tầng 1 (Tầng Dưới)</div>
                        <!-- Driver + Door row -->
                        <div class="deck-icons-row">
                            <div class="deck-icon-box" title="Tài xế">
                                <i class="bi bi-person-fill text-muted" style="font-size:.85rem;"></i>
                            </div>
                            <div class="deck-icon-box" title="Cửa">
                                <i class="bi bi-door-open text-muted" style="font-size:.85rem;"></i>
                            </div>
                        </div>
                        <!-- Seats: 2 left | aisle | 2 right per row -->
                        <?php
                        $chunks = array_chunk($lower_seats, 4);
                        foreach ($chunks as $row):
                            $left  = array_slice($row, 0, 2);
                            $right = array_slice($row, 2, 2);
                        ?>
                        <div class="d-flex gap-2 mb-2 justify-content-center">
                            <div class="d-flex gap-1">
                                <?php foreach ($left as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div style="width:18px;"></div>
                            <div class="d-flex gap-1">
                                <?php foreach ($right as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="text-center mt-3 text-muted"><i class="bi bi-bus-front fs-5"></i></div>
                    </div>

                    <!-- TẦNG 2 (TRÊN) -->
                    <div class="deck-panel">
                        <div class="deck-title">Tầng 2 (Tầng Trên)</div>
                        <!-- Spacer: align rows with Tầng 1 (driver/door row height) -->
                        <div style="height:44px;margin-bottom:12px;"></div>
                        <?php
                        $chunks2 = array_chunk($upper_seats, 4);
                        foreach ($chunks2 as $row):
                            $left  = array_slice($row, 0, 2);
                            $right = array_slice($row, 2, 2);
                        ?>
                        <div class="d-flex gap-2 mb-2 justify-content-center">
                            <div class="d-flex gap-1">
                                <?php foreach ($left as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div style="width:18px;"></div>
                            <div class="d-flex gap-1">
                                <?php foreach ($right as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="text-center mt-3 text-muted"><i class="bi bi-bus-front fs-5"></i></div>
                    </div>
                </div>

                <?php else: ?>
                <!-- SINGLE-FLOOR BUS: no label, only seat map -->
                <div class="bg-body-tertiary rounded-3 p-4 border text-center">
                    <div class="seat-panel">
                        <?php $sChunks = array_chunk($lower_seats, 4); ?>
                        <!-- Header: driver icon | aisle | door icon -->
                        <div style="display:grid;grid-template-columns:1fr 24px 1fr;gap:6px;margin-bottom:10px;width:fit-content;">
                            <div style="display:flex;justify-content:flex-start;">
                                <div style="width:36px;height:32px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;display:flex;align-items:center;justify-content:center;" title="Tài xế">
                                    <i class="bi bi-person-fill text-muted" style="font-size:.85rem;"></i>
                                </div>
                            </div>
                            <div style="width:24px;"></div>
                            <div style="display:flex;justify-content:flex-end;">
                                <div style="width:36px;height:32px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;display:flex;align-items:center;justify-content:center;" title="Cửa">
                                    <i class="bi bi-door-open text-muted" style="font-size:.85rem;"></i>
                                </div>
                            </div>
                        </div>
                        <?php foreach ($sChunks as $row):
                            $left  = array_slice($row, 0, 2);
                            $right = array_slice($row, 2, 2);
                        ?>
                        <div style="display:grid;grid-template-columns:1fr 24px 1fr;gap:6px;margin-bottom:6px;width:fit-content;">
                            <div style="display:flex;gap:6px;justify-content:flex-end;">
                                <?php foreach ($left as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div style="width:24px;"></div>
                            <div style="display:flex;gap:6px;justify-content:flex-start;">
                                <?php foreach ($right as $seat): $isDisabled = $seat['status'] !== 'available'; ?>
                                <button type="button"
                                    class="seat-btn <?= seatClasses($seat['status']) ?>"
                                    data-seat-id="<?= htmlspecialchars($seat['id']) ?>"
                                    data-seat-code="<?= htmlspecialchars($seat['seat_code']) ?>"
                                    data-status="<?= $seat['status'] ?>"
                                    <?= $isDisabled ? 'disabled' : 'onclick="toggleSeat(this)"' ?>
                                    title="<?= $seat['seat_code'] ?>"><?= htmlspecialchars($seat['seat_code']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="mt-3 text-muted"><i class="bi bi-bus-front fs-5"></i></div>
                    </div>
                </div>
                <?php endif; ?>


            </div>

            <!-- Form -->
            <div class="bg-body rounded-3 p-4 border shadow-sm">
                <h3 class="fs-5 fw-bold text-primary mb-3">Thông tin hành khách</h3>
                <form method="POST" action="/checkout.php" id="bookingForm" class="space-y-4">
                    <input type="hidden" name="trip_id" value="<?= $trip_id ?>">
                    <input type="hidden" name="selected_seats" id="hidden-seats" value="">
                    <input type="hidden" name="price_per_seat" id="price-per-seat" data-price="<?= $trip['price'] ?>" value="<?= $trip['price'] ?>">
                    
                    <div>
                        <label class="d-block small fw-bold text-muted mb-1">Họ tên <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="w-100 px-3 py-2 border rounded-3" required placeholder="Nguyễn Văn A">
                    </div>
                    <div>
                        <label class="d-block small fw-bold text-muted mb-1">Số điện thoại <span class="text-danger">*</span></label>
                        <input type="tel" name="phone" class="w-100 px-3 py-2 border rounded-3" required placeholder="0901234567">
                    </div>
                    <div>
                        <label class="d-block small fw-bold text-muted mb-1">Email</label>
                        <input type="email" name="email" class="w-100 px-3 py-2 border rounded-3" placeholder="email@example.com">
                    </div>
                </form>
            </div>
            

        </div>

        <!-- Right Content: Order Summary Sticky Sidebar -->
        <div class="col-lg-4 position-sticky">
            <div class="bg-body rounded-3 border shadow overflow-hidden">
                <div class="bg-primary p-4 text-white position-relative overflow-hidden">
                    <div class="position-relative z-10">
                        <h3 class="fs-5 fw-bold mb-1">Chuyến đi</h3>
                        <p class="opacity-75"><?= htmlspecialchars($trip['from_loc']) ?> → <?= htmlspecialchars($trip['to_loc']) ?></p>
                        <div class="mt-3 d-flex align-items-center gap-2">
                            <i class="bi bi-circle"></i>
                            <span class="fw-bold"><?= date('H:i d/m', strtotime($trip['depart_time'])) ?></span>
                        </div>
                    </div>
                    <i class="bi bi-bus-front"></i>
                </div>
                
                <div class="p-4">
                    <div class="space-y-4 mb-4">
                        <div class="d-flex justify-content-between align-items-center pb-4 border-bottom">
                            <span class="text-muted">Loại xe</span>
                            <span class="fw-bold text-primary"><?= htmlspecialchars($trip['type']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pb-4 border-bottom">
                            <span class="text-muted">Biển số xe</span>
                            <span class="fw-bold text-primary">Tự động sắp xếp</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pb-4 border-bottom">
                            <span class="text-muted">Giá vé/ghế</span>
                            <span class="fw-bold text-warning"><?= number_format($trip['price'], 0, ',', '.') ?>đ</span>
                        </div>
                    </div>

                    <div class="bg-body p-4 rounded-3 mb-4">
                        <p class="small fw-bold text-muted mb-2 text-uppercase">Ghế đang chọn</p>
                        <div id="selected-seats-container" class="d-flex flex-wrap gap-2">
                            <span class="text-muted fst-italic" id="empty-seat-msg">Chưa chọn ghế nào</span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between items-end mb-4">
                        <span class="fw-bold text-muted">Tổng tạm tính</span>
                        <div class="text-end">
                            <p class="fs-4 fw-bold text-primary" id="total-price">0đ</p>
                            <p class="small text-muted" id="seat-count-text">0 ghế</p>
                        </div>
                    </div>

                    <button type="button" onclick="document.getElementById('bookingForm').submit();" id="btn-submit" disabled 
                            class="w-100 bg-primary text-white rounded-3 fw-bold d-flex align-items-center justify-content-center gap-2">
                        Tiếp tục thanh toán <i class="bi bi-arrow-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
    const selectedSeats = new Set();
    const pricePerSeat = parseInt(document.getElementById('price-per-seat').dataset.price);
    
    function toggleSeat(btn) {
        if (btn.classList.contains('booked')) return;
        
        const seatId = btn.dataset.seatId;
        const seatCode = btn.dataset.seatCode;
        
        if (selectedSeats.has(seatCode)) {
            selectedSeats.delete(seatCode);
            btn.classList.remove('seat-selected');
        } else {
            if (selectedSeats.size >= 5) {
                alert("Bạn chỉ được chọn tối đa 5 ghế một lần đặt.");
                return;
            }
            selectedSeats.add(seatCode);
            btn.classList.add('seat-selected');
        }
        
        updateSummary();
    }
    
    function updateSummary() {
        const container = document.getElementById('selected-seats-container');
        const emptyMsg = document.getElementById('empty-seat-msg');
        const totalEl = document.getElementById('total-price');
        const countEl = document.getElementById('seat-count-text');
        const btnSubmit = document.getElementById('btn-submit');
        const hiddenInput = document.getElementById('hidden-seats');
        
        // Xoá các tag ghế cũ, giữ lại emptyMsg
        container.querySelectorAll('span:not(#empty-seat-msg)').forEach(el => el.remove());
        
        if (selectedSeats.size === 0) {
            emptyMsg.style.display = 'block';
            totalEl.textContent = '0đ';
            countEl.textContent = '0 ghế';
            btnSubmit.disabled = true;
            hiddenInput.value = '';
        } else {
            emptyMsg.style.display = 'none';
            const sortedSeats = Array.from(selectedSeats).sort();
            
            sortedSeats.forEach(code => {
                const tag = document.createElement('span');
                tag.className = 'bg-warning text-white px-3 py-1 rounded-3 small fw-bold shadow-sm';
                tag.textContent = code;
                container.appendChild(tag);
            });
            
            const total = selectedSeats.size * pricePerSeat;
            totalEl.textContent = new Intl.NumberFormat('vi-VN').format(total) + 'đ';
            countEl.textContent = selectedSeats.size + ' ghế';
            btnSubmit.disabled = false;
            hiddenInput.value = Array.from(selectedSeats).join(',');
        }
    } // End of updateSummary

    // Khôi phục trạng thái nếu quay lại bằng nút Back của trình duyệt
    window.addEventListener('DOMContentLoaded', () => {
        const hiddenInput = document.getElementById('hidden-seats');
        if (hiddenInput && hiddenInput.value) {
            const seatsToRestore = hiddenInput.value.split(',');
            seatsToRestore.forEach(code => {
                if(code.trim() !== '') {
                    const btn = document.querySelector(`.seat-btn[data-seat-code="${code.trim()}"]`);
                    if(btn && !btn.classList.contains('seat-selected') && !btn.disabled) {
                        selectedSeats.add(code.trim());
                        btn.classList.add('seat-selected');
                    }
                }
            });
            updateSummary();
        }
    });

    let seatStatusSignature = '';
    let seatStatusBusy = false;

    function markSeatUnavailable(btn, status) {
        const seatCode = btn.dataset.seatCode;
        if (selectedSeats.has(seatCode)) {
            selectedSeats.delete(seatCode);
        }
        btn.disabled = true;
        btn.classList.remove('available', 'seat-selected', 'bg-white', 'border-secondary-subtle', 'text-body');
        btn.classList.add(status === 'pending' ? 'pending' : 'confirmed');
        btn.classList.add(status === 'pending' ? 'bg-warning' : 'bg-secondary-subtle');
        btn.classList.add(status === 'pending' ? 'border-warning' : 'border-secondary-subtle');
        btn.classList.add(status === 'pending' ? 'text-dark' : 'text-muted');
        btn.dataset.status = status;
        btn.removeAttribute('onclick');
    }

    function refreshSeatStatus() {
        if (seatStatusBusy) return;
        seatStatusBusy = true;

        fetch('/seat_status.php?trip_id=<?= $trip_id ?>', {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) return;
            if (!seatStatusSignature) {
                seatStatusSignature = data.signature;
                return;
            }
            if (data.signature === seatStatusSignature) return;
            seatStatusSignature = data.signature;

            let changedSelectedSeat = false;
            document.querySelectorAll('.seat-btn').forEach(btn => {
                const status = data.seats[btn.dataset.seatCode];
                if (status && !btn.disabled) {
                    if (selectedSeats.has(btn.dataset.seatCode)) changedSelectedSeat = true;
                    markSeatUnavailable(btn, status);
                }
            });
            updateSummary();
            if (changedSelectedSeat) {
                alert('Một số ghế bạn đang chọn vừa được đặt bởi người khác. Vui lòng chọn lại.');
            }
        })
        .catch(() => {})
        .finally(() => {
            seatStatusBusy = false;
        });
    }

    window.addEventListener('DOMContentLoaded', () => {
        refreshSeatStatus();
        setInterval(refreshSeatStatus, 3000);
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
