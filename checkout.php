<?php
// checkout.php — Nhập thông tin xác nhận trước khi đặt
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }

$trip_id        = (int)($_POST['trip_id'] ?? 0);
$name           = trim($_POST['name'] ?? '');
$phone          = trim($_POST['phone'] ?? '');
$email          = trim($_POST['email'] ?? '');
$selected_seats = $_POST['selected_seats'] ?? '';

if (!$trip_id || empty($name) || empty($phone) || empty($selected_seats)) {
    $_SESSION['booking_error'] = 'Vui lòng điền đầy đủ thông tin và chọn ghế.';
    header("Location: /booking.php?trip_id={$trip_id}");
    exit;
}

// Store in session for process_booking
$_SESSION['checkout'] = [
    'trip_id'        => $trip_id,
    'name'           => $name,
    'phone'          => $phone,
    'email'          => $email,
    'selected_seats' => $selected_seats,
];

// Fetch trip info for display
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

if (!$trip) {
    header("Location: /");
    exit;
}

$seat_codes = array_filter(array_map('trim', explode(',', $selected_seats)));
$total = ($trip['price'] ?? 0) * count($seat_codes);

$t_start = strtotime($trip['depart_time']);
$t_end = strtotime($trip['arr_time']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Thanh Toán - TransSpeed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
    <link href="/assets/css/theme.css" rel="stylesheet">
    <!-- Leaflet CSS & JS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>
        :root {
            --ts-primary: var(--app-primary);
            --ts-blue: var(--app-primary);
            --ts-orange: var(--app-warning);
            --ts-bg: var(--app-bg);
            --ts-border: var(--app-border);
            --ts-muted: var(--app-text-muted);
        }
        body { font-family: Inter, system-ui, sans-serif; background: var(--ts-bg); color: #1e293b; }
        a { text-decoration: none; }
        .text-primary { color: var(--ts-blue) !important; }
        .bg-primary { background-color: var(--ts-primary) !important; }
        .text-warning { color: var(--ts-orange) !important; }
        .bg-warning, .btn-warning { background-color: var(--ts-orange) !important; border-color: var(--ts-orange) !important; }
        .text-success, .text-danger, .text-info { color: var(--ts-blue) !important; }
        .bg-success, .bg-danger, .bg-info { background-color: var(--ts-blue) !important; }
        .bg-success-subtle, .bg-danger-subtle, .bg-info-subtle, .bg-primary-subtle, .bg-warning-subtle { background-color: #f1f5f9 !important; }
        .border-success-subtle, .border-danger-subtle, .border-info-subtle, .border-primary-subtle, .border-warning-subtle {
            border-color: var(--ts-border) !important;
        }
        .section-card { background: #fff; border: 1px solid var(--app-border); border-radius: 1rem; padding: 1.5rem; box-shadow: 0 2px 8px rgba(0,0,0,.05); margin-bottom: 1.25rem; }
        .section-card h2 { font-size: 1rem; font-weight: 700; color: #1e293b; margin-bottom: 1.25rem; display: flex; align-items: center; gap: .5rem; }
        .section-card h2 i { color: var(--ts-blue); }
        .option-label { display: flex; align-items: flex-start; gap: .875rem; padding: 1rem 1.25rem; border: 1.5px solid var(--app-border); border-radius: .75rem; cursor: pointer; transition: border-color .15s, background .15s; margin-bottom: .75rem; }
        .option-label:has(input:checked) { border-color: var(--ts-blue); background: #eff6ff; }
        .option-label input[type=radio] { margin-top: 3px; accent-color: var(--ts-blue); }
        .option-title { font-weight: 600; color: #1e293b; }
        .option-desc { font-size: .82rem; color: var(--app-text-muted); margin: .2rem 0 0; }
        .step-icon { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; }
        .step-line { flex-grow:1; height:2px; margin-bottom:28px; }
        .summary-row { display:flex; justify-content:space-between; align-items:center; padding: .5rem 0; }
        .summary-row + .summary-row { border-top: 1px solid #f1f5f9; }
    </style>


</head>
<body style="background:#f8fafc;">
<header class="bg-white position-sticky top-0 z-3" style="border-bottom:1px solid #e2e8f0;">
    <nav class="d-flex justify-content-between align-items-center px-4" style="height:64px;max-width:1400px;margin:0 auto;">
        <a href="/" class="fs-4 fw-bold" style="color:#1e40af;">TransSpeed</a>
        <div class="d-none d-md-flex align-items-center" style="gap:2.5rem;">
            <a class="text-secondary fw-medium" href="/">Tìm chuyến</a>
            <a class="text-secondary fw-medium" href="#">Vé của tôi</a>
            <a class="text-secondary fw-medium" href="#">Hỗ trợ</a>
        </div>
        <div><?php if (isset($_SESSION['user_id'])): ?>
            <a href="/admin/dashboard.php" class="btn btn-primary px-4 fw-bold">Dashboard</a>
        <?php else: ?>
            <a href="/login.php" class="btn btn-primary px-4 fw-bold">Đăng nhập</a>
        <?php endif; ?></div>
    </nav>
</header>
<main class="py-4 px-3 px-md-5" style="min-height:calc(100vh - 64px);">

    <!-- Stepper -->
    <div class="d-flex justify-content-center mb-5" style="max-width:600px;margin:0 auto 2rem;">
        <div class="d-flex align-items-center w-100">
            <div class="d-flex flex-column align-items-center">
                <div class="step-icon bg-primary text-white"><i class="bi bi-check-lg"></i></div>
                <span class="small fw-semibold mt-2" style="color:#1e40af;">Tìm chuyến</span>
            </div>
            <div class="step-line" style="background:#1e40af;"></div>
            <div class="d-flex flex-column align-items-center">
                <div class="step-icon text-white" style="background:#1e40af;"><i class="bi bi-check-lg"></i></div>
                <span class="small fw-semibold mt-2" style="color:#1e40af;">Chọn ghế</span>
            </div>
            <div class="step-line" style="background:#1e40af;"></div>
            <div class="d-flex flex-column align-items-center">
                <div class="step-icon text-white" style="background:#f59e0b;"><i class="bi bi-cash-coin"></i></div>
                <span class="small fw-bold mt-2" style="color:#f59e0b;">Thanh toán</span>
            </div>
        </div>
    </div>

    <div class="mb-4">
        <a href="javascript:history.back()" class="d-inline-flex align-items-center gap-2 small fw-medium" style="color:#64748b;">
            <i class="bi bi-arrow-left"></i> Quay lại chọn ghế
        </a>
        <h1 class="fs-4 fw-bold mt-2" style="color:#1e293b;">Xác nhận & Thanh toán</h1>
    </div>

    <form method="POST" action="/process_booking.php" id="confirmForm">
        <input type="hidden" name="trip_id" value="<?= $trip_id ?>">
        <input type="hidden" name="selected_seats" value="<?= htmlspecialchars($selected_seats) ?>">

        <div class="row g-4 align-items-start" style="max-width:1200px;margin:0 auto;">

            <!-- LEFT: Forms -->
            <div class="col-lg-7">

                <!-- Customer Info -->
                <div class="section-card">
                    <h2><i class="bi bi-person-circle"></i> Thông tin khách hàng</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Họ và tên *</label>
                            <input type="text" name="name" class="form-control" readonly value="<?= htmlspecialchars($name) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Số điện thoại *</label>
                            <input type="tel" name="phone" class="form-control" readonly value="<?= htmlspecialchars($phone) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Email</label>
                            <input type="email" name="email" class="form-control" readonly value="<?= htmlspecialchars($email) ?>">
                        </div>
                    </div>
                    <p class="mt-3 small fst-italic" style="color:#94a3b8;">* Thông tin đã điền. Nếu sai, hãy quay lại bước trước.</p>
                </div>

                <!-- Pickup -->
                <div class="section-card">
                    <h2><i class="bi bi-geo-alt-fill"></i> Địa điểm lên xe</h2>
                    <label class="option-label">
                        <input type="radio" name="pickup_type" value="station" checked onchange="togglePickupMap()">
                        <div>
                            <div class="option-title">Tự đến bến xe <span class="badge" style="background:#f1f5f9;color:var(--app-primary);font-size:.75rem;">Khuyến dùng</span></div>
                            <p class="option-desc">Lên xe tại: <strong><?= htmlspecialchars($trip['from_loc']) ?></strong></p>
                        </div>
                    </label>
                    <label class="option-label" id="pickup_custom_label">
                        <input type="radio" name="pickup_type" value="custom" class="mt-1" onchange="togglePickupMap()">
                        <div class="flex-grow-1 w-100">
                            <div class="option-title">Đón tẫn nơi / Địa điểm tuỳ chọn</div>
                            <p class="option-desc">Xe trung chuyển sẽ đón bạn tại địa chỉ yêu cầu.</p>
                            <div id="pickup_map_container" class="d-none mt-3">
                                <input type="text" id="pickup_address" name="pickup_address"
                                    class="form-control mb-2" placeholder="Nhập địa chỉ hoặc chọn trên bản đồ...">
                                <div id="map" style="height:220px;border-radius:.75rem;border:1px solid #e2e8f0;"></div>
                                <p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Click vào bản đồ để chọn vị trí chính xác.</p>
                            </div>
                        </div>
                    </label>
                </div>

                <!-- Payment Methods -->
                <div class="section-card">
                    <h2><i class="bi bi-credit-card-2-front-fill"></i> Phương thức thanh toán</h2>
                    <label class="option-label">
                        <input type="radio" name="payment_method" value="transfer" onchange="updatePaymentPolicy()">
                        <div class="flex-grow-1 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="option-title">Chuyển khoản ngân hàng</div>
                                <p class="option-desc">Thanh toán qua quét mã QR (VietQR)</p>
                            </div>
                            <i class="bi bi-bank fs-5 text-muted"></i>
                        </div>
                    </label>
                    <label class="option-label">
                        <input type="radio" name="payment_method" value="cash" checked onchange="updatePaymentPolicy()">
                        <div class="flex-grow-1 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="option-title">Thanh toán khi lên xe</div>
                                <p class="option-desc">Giữ chỗ ngay, thanh toán cho tài xế</p>
                            </div>
                            <i class="bi bi-cash-coin fs-5 text-muted"></i>
                        </div>
                    </label>
                    <div class="d-flex align-items-center gap-2 p-3 rounded-3 mt-1" style="background:#f1f5f9;border:1px solid var(--app-border);">
                        <i class="bi bi-shield-fill-check" style="color:#1e3a8a;"></i>
                        <p id="payment-policy-text" class="small mb-0" style="color:#1e3a8a;">Cam kết giữ chỗ 100%. Vui lòng thanh toán cho tài xế khi lên xe.</p>
                    </div>
                </div>

            </div>

            <!-- RIGHT: Summary -->
            <div class="col-lg-5">
                <div style="position:sticky;top:80px;">

                    <!-- Trip Detail -->
                    <div class="section-card" style="background:#1e3a8a;border-color:#1e3a8a;color:#fff;">
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;">
                            <div>
                                <div style="font-size:.85rem;opacity:.7;margin-bottom:.25rem;">Tuyến đi</div>
                                <div style="font-weight:700;font-size:1rem;"><?= htmlspecialchars($trip['from_loc']) ?> &rarr; <?= htmlspecialchars($trip['to_loc']) ?></div>
                            </div>
                            <i class="bi bi-bus-front" style="font-size:2rem;opacity:.4;"></i>
                        </div>
                        <div style="display:flex;gap:1.5rem;padding-top:1rem;border-top:1px solid rgba(255,255,255,.2);">
                            <div>
                                <div style="font-size:.75rem;opacity:.6;">Khởi hành</div>
                                <div style="font-weight:700;"><?= date('H:i', $t_start) ?></div>
                                <div style="font-size:.8rem;opacity:.7;"><?= date('d/m/Y', $t_start) ?></div>
                            </div>
                            <div style="width:1px;background:rgba(255,255,255,.2);"></div>
                            <div>
                                <div style="font-size:.75rem;opacity:.6;">Đến nơi</div>
                                <div style="font-weight:700;"><?= date('H:i', $t_end) ?></div>
                                <div style="font-size:.8rem;opacity:.7;"><?= date('d/m/Y', $t_end) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Seats & Price -->
                    <div class="section-card">
                        <div class="summary-row">
                            <span class="text-muted small">Loại xe</span>
                            <span class="fw-semibold"><?= htmlspecialchars($trip['type']) ?></span>
                        </div>
                        <div class="summary-row">
                            <span class="text-muted small">Ghế đã chọn</span>
                            <span class="fw-semibold" style="color:#f59e0b;"><?= implode(', ', $seat_codes) ?></span>
                        </div>
                        <div class="summary-row">
                            <span class="text-muted small">Giá vé x <?= count($seat_codes) ?></span>
                            <span class="fw-semibold"><?= number_format($total, 0, ',', '.') ?>đ</span>
                        </div>
                        <div class="summary-row">
                            <span class="text-muted small">Phí dịch vụ</span>
                            <span class="fw-semibold" style="color:#1e3a8a;">Miễn phí</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1rem;padding-top:1rem;border-top:2px solid #e2e8f0;">
                            <span class="fw-bold">Tổng tiền</span>
                            <span style="font-size:1.4rem;font-weight:800;color:#f59e0b;"><?= number_format($total, 0, ',', '.') ?>đ</span>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 mt-3 py-3 fw-bold d-flex align-items-center justify-content-center gap-2" style="font-size:1rem;">
                            <i class="bi bi-lock-fill"></i> Xác nhận đặt vé
                        </button>
                        <p class="text-center small mt-3" style="color:#94a3b8;">Bằng việc đặt vé, bạn đồng ý với <a href="#" style="color:#1e40af;">Điều khoản dịch vụ</a>.</p>
                    </div>

                </div>
            </div>

        </div>
    </form>


<script>
let map, marker;
function initMap() {
    // Tọa độ mặc định (ví dụ: Việt Nam)
    const defaultLocation = [10.762622, 106.660172]; // HCM
    
    map = L.map('map').setView(defaultLocation, 13);
    
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap'
    }).addTo(map);

    marker = L.marker(defaultLocation, {draggable: true}).addTo(map);

    // Cập nhật địa chỉ khi kéo thả marker
    marker.on('dragend', function(e) {
        const position = marker.getLatLng();
        reverseGeocode(position.lat, position.lng);
    });

    // Cập nhật marker khi click bản đồ
    map.on('click', function(e) {
        marker.setLatLng(e.latlng);
        reverseGeocode(e.latlng.lat, e.latlng.lng);
    });
}

function reverseGeocode(lat, lng) {
    const input = document.getElementById('pickup_address');
    input.value = 'Đang tải địa chỉ...';
    
    fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`)
        .then(response => response.json())
        .then(data => {
            if (data && data.display_name) {
                input.value = data.display_name;
            } else {
                input.value = 'Không tìm thấy địa chỉ cho tọa độ này.';
            }
        })
        .catch(err => {
            input.value = 'Lỗi kết nối bản đồ.';
            console.error(err);
        });
}

function togglePickupMap() {
    const isCustom = document.querySelector('input[name="pickup_type"]:checked').value === 'custom';
    const container = document.getElementById('pickup_map_container');
    const customLabel = document.getElementById('pickup_custom_label');
    
    if (isCustom) {
        container.classList.remove('d-none');
        customLabel.classList.add('border-primary', 'bg-body-tertiary');
        customLabel.classList.remove('border-secondary-subtle');
        document.getElementById('pickup_address').required = true;
        // Fix map rendering issue when unhidden
        if (!map) {
            initMap();
        } else {
            setTimeout(() => { map.invalidateSize(); }, 100);
        }
    } else {
        container.classList.add('d-none');
        customLabel.classList.remove('border-primary', 'bg-body-tertiary');
        customLabel.classList.add('border-secondary-subtle');
        document.getElementById('pickup_address').required = false;
    }
}

function updatePaymentPolicy() {
    const policyText = document.getElementById('payment-policy-text');
    const selectedMethod = document.querySelector('input[name="payment_method"]:checked').value;
    
    if (selectedMethod === 'cash') {
        policyText.innerHTML = "Cam kết giữ chỗ 100%. Vui lòng thanh toán cho tài xế khi lên xe.";
    } else {
        policyText.innerHTML = "Vui lòng chuyển khoản trong vòng 24h, nếu không hệ thống sẽ tự động hủy đơn.";
    }
}

function getCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Trình duyệt của bạn không hỗ trợ chức năng định vị vị trí.');
        return;
    }
    
    const input = document.getElementById('pickup_address');
    const oldVal = input.value;
    input.value = 'Đang lấy vị trí hiện tại...';
    
    navigator.geolocation.getCurrentPosition(
        (position) => {
            const lat = position.coords.latitude;
            const lng = position.coords.longitude;
            
            if (map && marker) {
                map.setView([lat, lng], 15);
                marker.setLatLng([lat, lng]);
            }
            
            reverseGeocode(lat, lng);
        },
        (error) => {
            console.error('Lỗi lấy vị trí:', error);
            alert('Không thể lấy vị trí. Vui lòng kiểm tra quyền truy cập vị trí của trình duyệt hoặc chọn thủ công.');
            input.value = oldVal;
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
