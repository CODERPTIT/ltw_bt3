<?php
// result.php - Kết quả đặt vé
session_start();
require 'db.php';

// Dùng ticket_code (khó đoán) thay order_id (tuần tự, dễ bị dò)
$ticket_code = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $_GET['code'] ?? ''));

if (!$ticket_code) {
    header('Location: /');
    exit;
}

$stmt = $pdo->prepare("
    SELECT o.*, c.name AS customer_name, c.phoneNum AS phone,
           t.depart_time, t.arr_time, t.type AS vehicle_type,
           l1.station AS from_loc, l2.station AS to_loc, l1.province AS from_addr
    FROM `Order` o
    JOIN Customer c  ON o.cus_id = c.cus_id
    JOIN Trip t      ON o.trip_id = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE o.ticket_code = ?
");
$stmt->execute([$ticket_code]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: /');
    exit;
}


$seats = $pdo->prepare("
    SELECT seat_code
    FROM Seat
    WHERE order_id = ?
    ORDER BY seat_code
");
$seats->execute([$order_id]);
$seat_codes_arr = $seats->fetchAll(PDO::FETCH_COLUMN);

$seat_codes = implode(', ', $seat_codes_arr);
$t_start = strtotime($order['depart_time']);
$t_end = strtotime($order['arr_time']);

$payment_label = match ($order['status']) {
    'pending' => $order['payment_method'] === 'transfer'
        ? 'Đang chờ thanh toán chuyển khoản'
        : 'Đang chờ thu tiền mặt tại bến',
    'approved' => 'Đã giữ chỗ, chờ thanh toán',
    'confirmed' => 'Đã thanh toán',
    'cancelled' => 'Đã hủy',
    default => 'Đang xử lý',
};

$qr_data = sprintf(
    "Mã vé: %s\nHành khách: %s\nSĐT: %s\nTuyến: %s - %s\nKhởi hành: %s\nGhế: %s\nTrạng thái: %s",
    $order['ticket_code'],
    $order['customer_name'],
    $order['phone'],
    $order['from_loc'],
    $order['to_loc'],
    date('H:i d/m/Y', $t_start),
    $seat_codes,
    $payment_label
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đặt vé thành công - TransSpeed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="/assets/css/theme.css" rel="stylesheet">
    <style>
        :root {
            --ts-primary: var(--app-primary);
            --ts-primary-2: var(--app-primary-hover);
            --ts-orange: var(--app-warning);
            --ts-bg: var(--app-bg);
            --ts-card: var(--app-surface);
            --ts-border: var(--app-border);
            --ts-muted: var(--app-text-muted);
            --ts-soft: #f7f9fc;
        }

        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: radial-gradient(circle at top left, #e8f0ff 0, transparent 34rem), var(--ts-bg);
            color: #172033;
        }

        a { text-decoration: none; }
        .text-success,
        .text-danger,
        .text-info {
            color: var(--ts-primary) !important;
        }
        .bg-success,
        .bg-danger,
        .bg-info {
            background-color: var(--ts-primary) !important;
        }
        .bg-success-subtle,
        .bg-danger-subtle,
        .bg-info-subtle,
        .bg-primary-subtle,
        .bg-warning-subtle {
            background-color: #f1f5f9 !important;
        }
        .border-success-subtle,
        .border-danger-subtle,
        .border-info-subtle,
        .border-primary-subtle,
        .border-warning-subtle {
            border-color: var(--ts-border) !important;
        }

        .topbar {
            position: sticky;
            top: 0;
            z-index: 10;
            height: 64px;
            background: rgba(255, 255, 255, .92);
            border-bottom: 1px solid var(--ts-border);
            backdrop-filter: blur(12px);
        }

        .page-shell {
            width: min(1120px, calc(100% - 32px));
            margin: 0 auto;
            padding: 32px 0 44px;
        }

        .success-mark {
            width: 48px;
            height: 48px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            color: var(--ts-primary);
            background: #f1f5f9;
            border: 1px solid var(--ts-border);
            font-size: 1.35rem;
        }

        .ticket-card {
            overflow: hidden;
            background: var(--ts-card);
            border: 1px solid var(--ts-border);
            border-radius: 18px;
            box-shadow: 0 20px 55px rgba(0, 30, 64, .12);
        }

        .ticket-hero {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 28px;
            align-items: center;
            min-height: 184px;
            padding: 28px;
            color: #fff;
            background:
                linear-gradient(135deg, rgba(251, 120, 0, .16), transparent 34%),
                linear-gradient(135deg, var(--ts-primary), var(--ts-primary-2));
        }

        .ticket-route {
            margin: 0;
            font-size: clamp(1.45rem, 3vw, 2.45rem);
            font-weight: 800;
            letter-spacing: 0;
            line-height: 1.15;
        }

        .ticket-code {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            margin-bottom: 14px;
            padding: .45rem .75rem;
            border-radius: 999px;
            color: #dcecff;
            background: rgba(255, 255, 255, .12);
            border: 1px solid rgba(255, 255, 255, .22);
            font-size: .86rem;
            font-weight: 700;
        }

        .qr-box {
            width: 172px;
            padding: 10px;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 14px 34px rgba(0, 0, 0, .22);
        }

        .qr-box img {
            display: block;
            width: 100%;
            height: auto;
            border-radius: 8px;
        }

        .ticket-body {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 28px;
            padding: 28px;
        }

        .section-title {
            margin: 0 0 14px;
            color: var(--ts-muted);
            font-size: .78rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .passenger-card,
        .detail-card {
            border: 1px solid var(--ts-border);
            border-radius: 14px;
            background: var(--ts-soft);
        }

        .passenger-card { padding: 20px; }
        .detail-card { padding: 22px; }

        .timeline {
            display: grid;
            grid-template-columns: 26px minmax(0, 1fr);
            gap: 14px;
            margin-top: 22px;
        }

        .timeline-icons {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: 3px;
            color: var(--ts-primary);
        }

        .timeline-line {
            width: 2px;
            min-height: 78px;
            margin: 8px 0;
            background: linear-gradient(var(--ts-primary), #9db1ca);
        }

        .time-block + .time-block { margin-top: 26px; }

        .time-value {
            margin: 0 0 6px;
            color: #111827;
            font-size: 1.05rem;
            font-weight: 800;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .detail-item {
            min-width: 0;
            padding-bottom: 16px;
            border-bottom: 1px solid #e2e8f0;
        }

        .detail-item:nth-last-child(-n + 2) { border-bottom: 0; }
        .detail-label {
            margin: 0 0 6px;
            color: var(--ts-muted);
            font-size: .82rem;
            font-weight: 600;
        }
        .detail-value {
            margin: 0;
            color: #101828;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .price { color: var(--ts-orange); }

        .status-box {
            margin-top: 18px;
            padding: 16px;
            border-radius: 12px;
            background: #fff;
            border: 1px solid var(--ts-border);
        }

        .vietqr {
            margin-top: 14px;
            padding: 16px;
            border-radius: 12px;
            background: #fff;
            border: 1px solid var(--ts-border);
            text-align: center;
        }

        .vietqr img {
            width: 190px;
            max-width: 100%;
            height: auto;
            border-radius: 10px;
        }

        .ticket-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            padding: 22px 28px 28px;
            border-top: 1px dashed #b8c4d4;
        }

        .btn-ticket {
            min-height: 52px;
            border-radius: 12px;
            font-weight: 800;
        }

        .btn-home {
            color: #fff;
            background: var(--ts-orange);
            border-color: var(--ts-orange);
            box-shadow: 0 12px 24px rgba(251, 120, 0, .22);
        }

        @media (max-width: 900px) {
            .ticket-hero,
            .ticket-body {
                grid-template-columns: 1fr;
            }

            .qr-box {
                width: 148px;
                justify-self: start;
            }
        }

        @media (max-width: 640px) {
            .page-shell {
                width: min(100% - 20px, 1120px);
                padding-top: 22px;
            }

            .ticket-hero,
            .ticket-body,
            .ticket-actions {
                padding: 20px;
            }

            .detail-grid,
            .ticket-actions {
                grid-template-columns: 1fr;
            }

            .detail-item:nth-last-child(-n + 2) { border-bottom: 1px solid #e2e8f0; }
            .detail-item:last-child { border-bottom: 0; }
        }

        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .page-shell { width: 100%; padding: 0; }
            .ticket-card {
                border: 0;
                border-radius: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
<header class="topbar no-print">
    <div class="h-100 d-flex justify-content-between align-items-center px-3 px-md-4 mx-auto" style="max-width: 1280px;">
        <a href="/" class="fs-4 fw-bold" style="color: var(--ts-primary);">TransSpeed</a>
        <div class="d-flex align-items-center gap-3">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="/admin/dashboard.php" class="fw-bold" style="color: var(--ts-primary);">Dashboard</a>
            <?php else: ?>
                <a href="/login.php" class="btn btn-sm text-white fw-bold px-3" style="background: var(--ts-primary);">Đăng nhập</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="page-shell">
    <section class="text-center mb-4 no-print">
        <div class="success-mark mb-3">
            <i class="bi bi-check-lg"></i>
        </div>
        <h1 class="fs-3 fw-bold mb-1" style="color: var(--ts-primary);">Đặt vé thành công!</h1>
        <p class="fs-6 text-muted mb-0">Mã đơn hàng của bạn là <strong style="color: var(--ts-primary);">#<?= htmlspecialchars($order['ticket_code']) ?></strong></p>
    </section>

    <article class="ticket-card">
        <header class="ticket-hero">
            <div>
                <div class="ticket-code">
                    <i class="bi bi-ticket-perforated"></i>
                    E-ticket #<?= htmlspecialchars($order['ticket_code']) ?>
                </div>
                <h2 class="ticket-route"><?= htmlspecialchars($order['from_loc']) ?> &rarr; <?= htmlspecialchars($order['to_loc']) ?></h2>
                <p class="mb-0 mt-3 opacity-75">Xuất trình mã QR hoặc mã vé khi lên xe.</p>
            </div>
            <div class="qr-box" aria-label="Mã QR vé">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=<?= urlencode($qr_data) ?>" alt="QR Code">
            </div>
        </header>

        <div class="ticket-body">
            <section>
                <div class="passenger-card">
                    <p class="section-title">Hành khách</p>
                    <h3 class="fs-4 fw-bold text-uppercase mb-1" style="color: var(--ts-primary);"><?= htmlspecialchars($order['customer_name']) ?></h3>
                    <p class="text-muted mb-0"><?= htmlspecialchars($order['phone']) ?></p>
                </div>

                <div class="timeline">
                    <div class="timeline-icons">
                        <i class="bi bi-record-circle"></i>
                        <div class="timeline-line"></div>
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <div class="time-block">
                            <p class="section-title mb-2">Đón khách</p>
                            <p class="time-value"><?= date('H:i, d/m/Y', $t_start) ?></p>
                            <?php if (($order['pickup_type'] ?? 'station') === 'station'): ?>
                                <p class="text-muted mb-0">Tại bến: <?= htmlspecialchars($order['from_loc']) ?> (<?= htmlspecialchars($order['from_addr']) ?>)</p>
                            <?php else: ?>
                                <p class="fw-bold mb-1" style="color: var(--ts-orange);"><i class="bi bi-bus-front me-1"></i>Đón tận nơi</p>
                                <p class="text-muted mb-0"><?= htmlspecialchars($order['pickup_address']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="time-block">
                            <p class="section-title mb-2">Đến nơi dự kiến</p>
                            <p class="time-value"><?= date('H:i, d/m/Y', $t_end) ?></p>
                            <p class="text-muted mb-0"><?= htmlspecialchars($order['to_loc']) ?></p>
                        </div>
                    </div>
                </div>
            </section>

            <aside class="detail-card">
                <p class="section-title">Thông tin vé</p>
                <div class="detail-grid">
                    <div class="detail-item">
                        <p class="detail-label">Số ghế</p>
                        <p class="detail-value" style="color: var(--ts-primary);"><?= htmlspecialchars($seat_codes) ?></p>
                    </div>
                    <div class="detail-item">
                        <p class="detail-label">Loại xe</p>
                        <p class="detail-value"><?= htmlspecialchars($order['vehicle_type']) ?></p>
                    </div>
                    <div class="detail-item">
                        <p class="detail-label">Biển số xe</p>
                        <p class="detail-value">Tự động cấp</p>
                    </div>
                    <div class="detail-item">
                        <p class="detail-label">Tổng tiền</p>
                        <p class="detail-value price"><?= number_format($order['total'], 0, ',', '.') ?>đ</p>
                    </div>
                </div>

                <div class="status-box">
                    <p class="detail-label">Trạng thái thanh toán</p>
                    <?php if ($order['status'] === 'pending'): ?>
                        <?php if ($order['payment_method'] === 'transfer'): ?>
                            <p class="detail-value mb-0">Đang chờ thanh toán chuyển khoản</p>
                            <div class="vietqr no-print">
                                <p class="small fw-bold mb-2" style="color: var(--ts-primary);">Quét mã để thanh toán</p>
                                <img src="https://img.vietqr.io/image/970436-123456789-compact2.png?amount=<?= (int)$order['total'] ?>&addInfo=<?= urlencode('Thanh toán vé ' . $order['ticket_code']) ?>&accountName=Nha%20Xe%20TransSpeed" alt="VietQR">
                                <p class="small text-muted mb-0 mt-2">Dùng app ngân hàng hoặc ví điện tử để quét mã.</p>
                            </div>
                        <?php else: ?>
                            <p class="detail-value mb-0">Đang chờ thu tiền mặt tại bến</p>
                        <?php endif; ?>
                    <?php elseif ($order['status'] === 'approved'): ?>
                        <p class="detail-value mb-0" style="color: var(--ts-primary);">Đã giữ chỗ, chờ thanh toán</p>
                    <?php elseif ($order['status'] === 'confirmed'): ?>
                        <p class="detail-value mb-0 text-success"><i class="bi bi-check-circle me-1"></i>Đã thanh toán</p>
                    <?php else: ?>
                        <p class="detail-value mb-0 text-danger">Đã hủy</p>
                    <?php endif; ?>
                </div>
            </aside>
        </div>

        <footer class="ticket-actions no-print">
            <button type="button" onclick="window.print()" class="btn btn-light border btn-ticket d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-printer"></i>
                In vé
            </button>
            <a href="/" class="btn btn-home btn-ticket d-flex align-items-center justify-content-center">
                Về trang chủ
            </a>
        </footer>
    </article>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
