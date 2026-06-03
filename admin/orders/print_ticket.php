<?php
/**
 * admin/orders/print_ticket.php
 * 
 * TỔNG QUAN FILE (FILE OVERVIEW):
 * - Trang HTML đặc biệt được thiết kế để xuất định dạng In vé (In nhiệt hoặc in bill).
 * - Mẫu vé có độ rộng tối ưu (ví dụ 80mm cho máy in nhiệt mini), ẩn hoàn toàn các thanh menu, sidebar.
 * - Tự động tạo mã vạch (Barcode 39) từ mã vé (Ticket Code).
 * - Gọi lệnh `window.print()` tự động bằng Javascript ngay khi load trang.
 */
// admin/orders/print_ticket.php
require '../../db.php';
require '../auth_check.php';

$order_id = (int)($_GET['id'] ?? 0); // Lấy mã đơn hàng từ URL
if (!$order_id) { header('Location: /admin/orders/'); exit; }

// --- TRUY VẤN DỮ LIỆU ĐỂ IN VÉ ---
$stmt = $pdo->prepare("
    SELECT o.*, 
           c.name AS cus_name, c.phoneNum, c.email,
           t.depart_time, t.arr_time, t.type AS vehicle_type,
           
           -- Lấy tên bến đi
           l1.station AS from_loc, l1.province AS from_province,
           -- Lấy tên bến đến
           l2.station AS to_loc, l2.province AS to_province,
           
           -- Gộp các mã ghế thành 1 chuỗi để in gọn trên vé (VD: A01, A02)
           GROUP_CONCAT(s.seat_code ORDER BY s.seat_code SEPARATOR ', ') AS seats,
           COUNT(s.seat_id) AS seat_count
    FROM `Order` o
    JOIN Customer c ON o.cus_id = c.cus_id
    JOIN Trip t ON o.trip_id = t.trip_id
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    LEFT JOIN Seat s ON s.order_id = o.order_id
    WHERE o.order_id = ?
    GROUP BY o.order_id
");
$stmt->execute([$order_id]);
$o = $stmt->fetch();

// Chặn truy cập nếu nhập ID linh tinh
if (!$o) { header('Location: /admin/orders/'); exit; }

// Kiểm tra xem vé này đã thu tiền thật sự chưa
$is_paid = ($o['status'] === 'confirmed' || $o['paid_at'] !== null);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>In Vé - #<?= htmlspecialchars($o['ticket_code']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Libre+Barcode+39+Text&family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #e5e7eb; padding: 20px; display: flex; justify-content: center; }
        
        .ticket {
            background: #fff;
            width: 320px; /* Thermal printer width usually 80mm */
            padding: 24px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            color: #111;
        }

        .header { text-align: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px dashed #ccc; }
        .header h1 { font-size: 24px; font-weight: 800; color: #001e40; letter-spacing: -0.5px; }
        .header p { font-size: 11px; color: #555; margin-top: 2px; }

        .barcode-box { text-align: center; margin-bottom: 20px; }
        .barcode { font-family: 'Libre Barcode 39 Text', cursive; font-size: 42px; line-height: 1; }
        .ticket-code { font-size: 12px; font-weight: 800; letter-spacing: 2px; margin-top: -4px; }

        .row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 13px; }
        .row .lbl { color: #666; font-size: 12px; }
        .row .val { font-weight: 600; text-align: right; max-width: 60%; }

        .divider { border-top: 1px dashed #ccc; margin: 15px 0; }

        .route { text-align: center; margin: 15px 0; background: #f8f9fa; padding: 12px; border-radius: 6px; }
        .route .loc { font-size: 16px; font-weight: 800; color: #001e40; }
        .route .arrow { font-size: 16px; color: #fb7800; margin: 0 8px; }
        .route .time { font-size: 13px; color: #444; margin-top: 6px; font-weight: 600; }

        .total { font-size: 18px; font-weight: 800; color: #001e40; }
        
        .status { text-align: center; margin-top: 20px; padding: 10px; border-radius: 4px; font-weight: 800; font-size: 14px; text-transform: uppercase; }
        .status.paid { background: #eef4ff; color: #001e40; border: 2px solid #001e40; }
        .status.unpaid { background: #fff4e3; color: #fb7800; border: 2px solid #fb7800; }

        .footer { text-align: center; font-size: 10px; color: #888; margin-top: 20px; line-height: 1.4; }

        .action-bar { position: fixed; top: 20px; right: 20px; display: flex; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 14px; font-family: 'Inter', sans-serif; box-shadow: 0 2px 5px rgba(0,0,0,0.2); }
        .btn-print { background: #fb7800; color: #fff; }
        .btn-close { background: #4b5563; color: #fff; }

        @media print {
            body { background: #fff; padding: 0; align-items: flex-start; }
            .ticket { width: 100%; max-width: 320px; margin: 0 auto; box-shadow: none; border-radius: 0; padding: 10px; }
            .action-bar { display: none; }
        }
    </style>
</head>
<body>

<div class="action-bar">
    <button class="btn btn-print" onclick="window.print()">🖨️ In Vé Ngay</button>
    <button class="btn btn-close" onclick="window.close()">Đóng</button>
</div>

<div class="ticket">
    <div class="header">
        <h1>TransSpeed</h1>
        <p>Hành trình an toàn, vạn dặm niềm vui</p>
        <p>Hotline: 1900 1234</p>
    </div>

    <div class="barcode-box">
        <div class="barcode">*<?= htmlspecialchars($o['ticket_code']) ?>*</div>
        <div class="ticket-code">MÃ VÉ: <?= htmlspecialchars($o['ticket_code']) ?></div>
    </div>

    <div class="row">
        <div class="lbl">Hành khách:</div>
        <div class="val"><?= htmlspecialchars($o['cus_name']) ?></div>
    </div>
    <div class="row">
        <div class="lbl">Điện thoại:</div>
        <div class="val"><?= htmlspecialchars($o['phoneNum']) ?></div>
    </div>
    <div class="row">
        <div class="lbl">Loại xe:</div>
        <div class="val"><?= htmlspecialchars($o['vehicle_type']) ?></div>
    </div>

    <div class="route">
        <div>
            <span class="loc"><?= htmlspecialchars($o['from_loc']) ?></span>
            <span class="arrow">→</span>
            <span class="loc"><?= htmlspecialchars($o['to_loc']) ?></span>
        </div>
        <div class="time"><?= date('H:i d/m/Y', strtotime($o['depart_time'])) ?></div>
    </div>

    <div class="row">
        <div class="lbl">Ghế đã đặt:</div>
        <div class="val"><?= htmlspecialchars($o['seats'] ?: 'Chưa chọn') ?> (<?= $o['seat_count'] ?> ghế)</div>
    </div>
    
    <?php if ($o['pickup_type'] === 'custom'): ?>
    <div class="row">
        <div class="lbl">Trung chuyển:</div>
        <div class="val"><?= htmlspecialchars($o['pickup_address']) ?></div>
    </div>
    <?php endif; ?>

    <div class="divider"></div>

    <div class="row">
        <div class="lbl">Tổng tiền:</div>
        <div class="val total"><?= number_format($o['total'], 0, ',', '.') ?>đ</div>
    </div>
    <div class="row">
        <div class="lbl">Hình thức:</div>
        <div class="val"><?= $o['payment_method'] === 'cash' ? 'Tiền mặt' : 'Chuyển khoản' ?></div>
    </div>

    <?php if ($is_paid): ?>
        <div class="status paid">ĐÃ THANH TOÁN</div>
    <?php else: ?>
        <div class="status unpaid">CHƯA THANH TOÁN</div>
    <?php endif; ?>

    <div class="footer">
        Cảm ơn quý khách đã sử dụng dịch vụ.<br>
        Vui lòng có mặt tại bến trước 30 phút.<br>
        <?= date('d/m/Y H:i:s') ?>
    </div>
</div>

<script>
    // JS HỖ TRỢ IN:
    // Tự động mở hộp thoại in (Print Dialog) của hệ điều hành sau 500ms
    // Giúp admin thao tác cực nhanh, không cần ấn chuột thêm.
    setTimeout(() => {
        window.print();
    }, 500);
</script>
</body>
</html>
