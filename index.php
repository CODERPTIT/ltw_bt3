<?php
session_start();
require 'db.php';

$locations = $pdo->query("SELECT loca_id AS id, station AS name, province AS city FROM Location ORDER BY station")->fetchAll();

$featured = $pdo->query("
    SELECT t.trip_id AS id, t.depart_time AS departure_time, t.price AS price_base,
           l1.station AS from_loc, l1.province AS from_city,
           l2.station AS to_loc,   l2.province AS to_city,
           t.total_seat AS total_seats, t.type AS vtype,
           (t.total_seat - (
               SELECT COUNT(*) FROM Seat s 
               JOIN `Order` o ON s.order_id = o.order_id 
               WHERE o.trip_id = t.trip_id AND o.status != 'cancelled'
           )) AS seats_left
    FROM Trip t
    JOIN Location l1 ON t.depart_addr = l1.loca_id
    JOIN Location l2 ON t.arrive_addr = l2.loca_id
    WHERE t.depart_time > NOW() AND t.depart_addr != t.arrive_addr
    ORDER BY t.depart_time ASC
    LIMIT 4
")->fetchAll();

$vehicle_icons = ['standard'=>'🚌','vip'=>'🚐','sleeper'=>'🛏️'];

// Fetch Settings
$settings_query = $pdo->query("SELECT setting_key, setting_value FROM Settings");
$settings_raw = $settings_query->fetchAll(PDO::FETCH_KEY_PAIR);
$settings = [
    'contact_address'  => $settings_raw['contact_address'] ?? '123 Đường ABC, Hà Nội',
    'contact_phone'    => $settings_raw['contact_phone'] ?? '1900 1234',
    'contact_email'    => $settings_raw['contact_email'] ?? 'contact@transspeed.vn',
    'contact_zalo'     => $settings_raw['contact_zalo'] ?? 'https://zalo.me',
    'contact_facebook' => $settings_raw['contact_facebook'] ?? 'https://facebook.com',
    'contact_map'      => $settings_raw['contact_map'] ?? ''
];
?>
<!DOCTYPE html>
<html class="light" lang="vi">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>TransSpeed - Hành trình an toàn, Vạn dặm niềm vui</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet"/>
    <link href="/assets/css/theme.css" rel="stylesheet">
    
    <!-- Tom Select (Bổ sung tính năng gợi ý tìm kiếm) -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        /* Hero background */
        .hero-gradient {
            background: linear-gradient(rgba(0,30,64,0.72), rgba(0,30,64,0.52)), url('https://images.unsplash.com/photo-1544620347-c4fd4a3d5957?auto=format&fit=crop&q=80&w=2000') center/cover no-repeat;
        }
        /* TomSelect fix - integrate cleanly with Bootstrap form-select */
        .ts-wrapper { position: relative; }
        .ts-wrapper.form-select { padding: 0 !important; border: none !important; }
        .ts-wrapper .ts-control {
            border: 1px solid #cfd8e3 !important;
            border-radius: 0.75rem !important;
            min-height: 44px !important;
            padding-left: 2.75rem !important;
            padding-right: 0.75rem !important;
            background: #f8fafc !important;
            box-shadow: none !important;
            display: flex; align-items: center;
        }
        .ts-wrapper.focus .ts-control { border-color: var(--app-primary) !important; box-shadow: 0 0 0 0.2rem rgba(37,99,235,.12) !important; }
        .ts-wrapper .ts-control input { font-size: 0.95rem; }
        .ts-wrapper .ts-dropdown { border-radius: 0.75rem; border-color: var(--app-border); box-shadow: 0 8px 24px rgba(0,0,0,.12); }
        .ts-wrapper .ts-dropdown .option.active, .ts-wrapper .ts-dropdown .option:hover { background-color: #eff6ff; color: var(--app-primary); }
        .hero-search-btn {
            min-height: 44px;
            border-radius: .75rem !important;
            background: var(--app-warning);
            border: 1px solid var(--app-warning);
            color: #fff;
            box-shadow: 0 8px 18px rgba(245, 158, 11, .22);
            transition: transform .16s ease, box-shadow .16s ease, background-color .16s ease;
        }
        .hero-search-btn:hover,
        .hero-search-btn:focus {
            background: #d97706;
            border-color: #d97706;
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(245, 158, 11, .28);
        }
        .hero-search-btn:active {
            transform: translateY(0);
            box-shadow: 0 6px 14px rgba(245, 158, 11, .2);
        }
        /* Route cards */
        .route-card { cursor: pointer; overflow: hidden; border-radius: 1rem; }
        .route-card img { transition: transform .3s ease; }
        .route-card:hover img { transform: scale(1.05); }
        /* Footer fix */
        footer .footer-list li { margin-bottom: 0.4rem; }
        footer .footer-list a { color: #bfdbfe; }
        footer .footer-list a:hover { color: #ffffff; }
    </style>

<style id="bootstrap-polish">
:root {
  --ts-primary: var(--app-primary);
  --ts-blue: var(--app-primary);
  --ts-orange: var(--app-warning);
  --ts-bg: var(--app-bg);
  --ts-border: var(--app-border);
  --ts-muted: var(--app-text-muted);
}
body { font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif; background: var(--ts-bg); color: #1e293b; }
a, a:hover, a:focus { text-decoration: none !important; }
.text-primary { color: var(--ts-blue) !important; }
.bg-primary { background-color: var(--ts-primary) !important; }
.bg-warning, .btn-warning { background-color: var(--ts-orange) !important; border-color: var(--ts-orange) !important; }
.text-warning { color: var(--ts-orange) !important; }
.text-success, .text-danger, .text-info { color: var(--ts-blue) !important; }
.bg-success, .bg-danger, .bg-info { background-color: var(--ts-blue) !important; }
.bg-success-subtle, .bg-danger-subtle, .bg-info-subtle, .bg-primary-subtle, .bg-warning-subtle { background-color: #f1f5f9 !important; }
.border-success-subtle, .border-danger-subtle, .border-info-subtle, .border-primary-subtle, .border-warning-subtle { border-color: var(--ts-border) !important; }
.btn { border-radius: 0.5rem !important; }
.rounded-3 { border-radius: 0.5rem !important; }
.rounded-4 { border-radius: 1rem !important; }
.form-control, .form-select, select, input { border-color: #cfd8e3; border-radius: 0.75rem; min-height: 44px; }
.form-control:focus, .form-select:focus { border-color: var(--ts-blue); box-shadow: 0 0 0 0.2rem rgba(30,58,138,.12); }
header.bg-body { backdrop-filter: blur(10px); background: rgba(248,250,252,.95) !important; border-bottom: 1px solid var(--ts-border); }
footer.bg-primary { background-color: var(--app-primary) !important; }
footer.bg-primary a { color: #bfdbfe !important; }
footer.bg-primary a:hover { color: #ffffff !important; }
footer.bg-primary .text-opacity { color: rgba(255,255,255,.7); }
.hero-gradient { min-height: 620px; position: relative; display: flex; align-items: center; justify-content: center; }
.hero-gradient > .container-hero { position: relative; z-index: 2; width: 100%; }
.hero-gradient h1 { font-weight: 800; color: #fff; text-shadow: 0 4px 24px rgba(0,0,0,.35); }
.px-margin-desktop { padding-left: clamp(1rem,5vw,4rem) !important; padding-right: clamp(1rem,5vw,4rem) !important; }
/* Spacing utilities */
.gap-xs { gap: 0.35rem !important; } .gap-sm { gap: 0.5rem !important; } .gap-md { gap: 1rem !important; } .gap-xl { gap: 2rem !important; }
.py-xl { padding-top: 5rem !important; padding-bottom: 5rem !important; }
.mt-xs { margin-top: 0.25rem !important; } .mt-sm { margin-top: 0.5rem !important; } .mt-xl { margin-top: 2rem !important; }
.px-lg { padding-left: 1.25rem !important; padding-right: 1.25rem !important; }
.py-sm { padding-top: 0.55rem !important; padding-bottom: 0.55rem !important; }
.space-y-sm > * + * { margin-top: 0.5rem; } .space-y-md > * + * { margin-top: 1rem; }
.object-fit-cover { object-fit: cover; }
.cursor-not-allowed { cursor: not-allowed; }
.fill-current { fill: currentColor; }
.w-5 { width: 1.25rem; } .h-5 { height: 1.25rem; }
@media (max-width: 992px) { .hero-gradient { min-height: 720px; } }
</style>

</head>
<body class="bg-body-tertiary text-body">
<!-- TopAppBar -->
<header class="bg-body shadow-sm position-sticky top-0 z-3">
    <nav class="d-flex justify-content-between align-items-center px-margin-desktop w-100 mx-auto" style="height:64px;">
        <a href="/" class="fs-4 fw-bold text-primary">TransSpeed</a>
        <div class="d-none d-md-flex align-items-center" style="gap:2.5rem;">
            <a class="fw-semibold text-primary border-bottom border-2 border-primary pb-1" href="/">Tìm chuyến</a>
            <a class="text-secondary fw-medium" href="#" style="transition:color .2s;">Vé của tôi</a>
            <a class="text-secondary fw-medium" href="#" style="transition:color .2s;">Hỗ trợ</a>
        </div>
        <div class="d-flex align-items-center gap-md">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="/admin/dashboard.php" class="btn btn-primary px-4 py-2 fw-bold">Dashboard</a>
            <?php else: ?>
                <a href="/login.php" class="btn btn-primary px-4 py-2 fw-bold">Đăng nhập</a>
            <?php endif; ?>
        </div>
    </nav>
</header>
<main>
    <!-- Hero Section -->
    <section class="position-relative d-flex align-items-center justify-content-center text-white overflow-hidden hero-gradient" style="min-height:88vh;">
        <div class="mx-auto px-margin-desktop w-100 text-center" style="position:relative;z-index:2;">
            <p class="text-white text-uppercase fw-semibold mb-3 small" style="letter-spacing:.15em;opacity:.85;">Nền tảng đặt vé xe khách #1 Việt Nam</p>
            <h1 class="display-4 fw-black mb-4" style="line-height:1.2;">Hành trình an toàn,<br>Vạn dặm niềm vui</h1>
            <!-- Search Box -->
            <form action="search.php" method="GET" class="mt-xl w-100 bg-body p-4 p-md-5 rounded-4 shadow-lg mx-auto text-body" style="max-width: 1000px;" onsubmit="return validateSearchForm()">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3 text-start">
                        <label class="d-block small fw-semibold text-muted mb-2">Điểm đi</label>
                        <div class="position-relative">
                            <i class="bi bi-geo-alt position-absolute top-50 start-0 translate-middle-y ms-3 text-muted z-3"></i>
                            <select name="from" class="form-select ps-5 py-2 border-secondary-subtle bg-body-tertiary shadow-sm ts-select" required>
                                <option value="">Chọn nơi đi</option>
                                <?php foreach ($locations as $l): ?>
                                    <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-3 text-start">
                        <label class="d-block small fw-semibold text-muted mb-2">Điểm đến</label>
                        <div class="position-relative">
                            <i class="bi bi-geo-alt position-absolute top-50 start-0 translate-middle-y ms-3 text-muted z-3"></i>
                            <select name="to" class="form-select ps-5 py-2 border-secondary-subtle bg-body-tertiary shadow-sm ts-select" required>
                                <option value="">Chọn nơi đến</option>
                                <?php foreach ($locations as $l): ?>
                                    <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-3 text-start">
                        <label class="d-block small fw-semibold text-muted mb-2">Ngày đi</label>
                        <div class="position-relative">
                            <i class="bi bi-calendar3 position-absolute top-50 start-0 translate-middle-y ms-3 text-muted z-3"></i>
                            <input name="date" class="form-control ps-5 py-2 border-secondary-subtle bg-body-tertiary shadow-sm" type="date" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>"/>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn hero-search-btn w-100 px-3 fw-bold d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-search"></i>
                            <span>Tìm kiếm</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- Why Choose Us -->
    <section class="py-xl bg-white">
        <div class="mx-auto px-margin-desktop">
        <div class="text-center mb-5">
            <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-3">Lý do chọn chúng tôi</span>
            <h2 class="fs-2 fw-bold text-dark mb-2">Tại sao chọn TransSpeed?</h2>
            <p class="text-muted mx-auto" style="max-width:480px;">Chúng tôi cam kết mang đến trải nghiệm đặt vé nhanh chóng, an toàn và tiết kiệm nhất.</p>
        </div>
        <div class="row row-cols-1 row-cols-md-3 g-4 mt-4">
            <div class="col">
                <div class="p-4 p-md-5 bg-white border border-secondary-subtle rounded-4 text-center h-100 shadow-sm">
                    <div class="bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-4" style="width: 80px; height: 80px;">
                        <i class="bi bi-patch-check fs-1"></i>
                    </div>
                    <h3 class="fs-4 fw-bold mb-3 text-dark">Uy tín hàng đầu</h3>
                    <p class="text-muted mb-0">Hơn 10 năm kinh nghiệm vận chuyển hành khách với đội ngũ tài xế chuyên nghiệp, tận tâm.</p>
                </div>
            </div>
            <div class="col">
                <div class="p-4 p-md-5 bg-white border border-secondary-subtle rounded-4 text-center h-100 shadow-sm">
                    <div class="bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-4" style="width: 80px; height: 80px;">
                        <i class="bi bi-cash-coin fs-1"></i>
                    </div>
                    <h3 class="fs-4 fw-bold mb-3 text-dark">Giá vé tốt nhất</h3>
                    <p class="text-muted mb-0">Cam kết giá vé cạnh tranh nhất thị trường cùng nhiều chương trình ưu đãi hấp dẫn.</p>
                </div>
            </div>
            <div class="col">
                <div class="p-4 p-md-5 bg-white border border-secondary-subtle rounded-4 text-center h-100 shadow-sm">
                    <div class="bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-4" style="width: 80px; height: 80px;">
                        <i class="bi bi-phone fs-1"></i>
                    </div>
                    <h3 class="fs-4 fw-bold mb-3 text-dark">Đặt vé dễ dàng</h3>
                    <p class="text-muted mb-0">Đặt vé chỉ với vài thao tác đơn giản, hỗ trợ thanh toán trực tuyến nhanh chóng, tiện lợi.</p>
                </div>
            </div>
        </div>
        </div>
    </section>

    <!-- Popular Routes (Dynamic) -->
    <section class="py-xl" style="background:#f1f5f9;">
        <div class="mx-auto px-margin-desktop">
            <div class="d-flex justify-content-between align-items-center mb-5">
                <div>
                    <span class="badge bg-warning-subtle text-warning fw-semibold px-3 py-2 rounded-pill mb-2 d-inline-block">Chuyến đi nổi bật</span>
                    <h2 class="fs-2 fw-bold text-dark mb-1">Tuyến đường phổ biến</h2>
                    <p class="text-muted mb-0">Gợi ý những hành trình tuyệt vời nhất cho bạn</p>
                </div>
                <a class="btn btn-outline-primary fw-semibold d-flex align-items-center gap-2" href="/search.php">
                    Xem tất cả <i class="bi bi-arrow-right"></i>
                </a>
            </div>
            
            <div class="row g-4 mt-2">
                <?php if (!empty($featured)): ?>
                    <?php 
                    $images = [
                        "https://images.unsplash.com/photo-1528127269322-539801943592?auto=format&fit=crop&q=80&w=800", // sapa
                        "https://images.unsplash.com/photo-1583417319070-4a69db38a482?auto=format&fit=crop&q=80&w=800", // nha trang
                        "https://images.unsplash.com/photo-1599839619722-39751411ea63?auto=format&fit=crop&q=80&w=800", // ha giang
                        "https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?auto=format&fit=crop&q=80&w=800"  // dalat
                    ];
                    foreach ($featured as $i => $trip): 
                        $img = $images[$i % count($images)];
                    ?>
                    <div class="col-md-6 col-lg-3" onclick="window.location.href='/booking.php?trip_id=<?= $trip['id'] ?>'">
                        <div class="position-relative overflow-hidden rounded-4 shadow-sm route-card" style="height: 380px; cursor: pointer;">
                            <img class="w-100 h-100 object-fit-cover" src="<?= $img ?>" alt="Route image" />
                            <div class="position-absolute top-0 start-0 w-100 h-100 bg-dark bg-opacity-50 d-flex flex-column justify-content-end p-4 transition">
                                <p class="text-white opacity-75 mb-1 small fw-medium">Khởi hành lúc <?= date('H:i d/m', strtotime($trip['departure_time'])) ?></p>
                                <h4 class="text-white fs-5 fw-bold mb-3"><?= htmlspecialchars($trip['from_loc']) ?> - <?= htmlspecialchars($trip['to_loc']) ?></h4>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="text-white fw-bold">Từ <?= number_format($trip['price_base'], 0, ',', '.') ?>đ</span>
                                    <button class="btn btn-warning btn-sm text-white fw-bold px-3">Đặt vé</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12 text-center py-5">
                        <p class="text-muted">Hiện chưa có chuyến đi nào.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>
<!-- Footer -->
<footer class="bg-primary text-white py-5 mt-5">
    <div class="mx-auto px-margin-desktop">
        <div class="row g-5 mb-5">
            <!-- Col 1: Brand & Contact -->
            <div class="col-12 col-md-6 col-lg-4">
                <h2 class="fs-4 fw-bold text-white mb-3">TransSpeed</h2>
                <p style="color: rgba(255,255,255,0.7); font-size: 0.92rem; line-height: 1.7;">
                    Đơn vị cung cấp giải pháp vận tải hàng đầu Việt Nam, cam kết mang đến những hành trình an toàn và chất lượng nhất.
                </p>
                <ul class="list-unstyled mt-4" style="color: rgba(255,255,255,0.75);">
                    <li class="d-flex align-items-start gap-2 mb-2">
                        <i class="bi bi-geo-alt-fill mt-1 text-warning"></i>
                        <span><?= htmlspecialchars($settings['contact_address']) ?></span>
                    </li>
                    <li class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-telephone-fill text-warning"></i>
                        <a href="tel:<?= htmlspecialchars($settings['contact_phone']) ?>" style="color:rgba(255,255,255,0.85);"><?= htmlspecialchars($settings['contact_phone']) ?></a>
                    </li>
                    <li class="d-flex align-items-center gap-2">
                        <i class="bi bi-envelope-fill text-warning"></i>
                        <a href="mailto:<?= htmlspecialchars($settings['contact_email']) ?>" style="color:rgba(255,255,255,0.85);"><?= htmlspecialchars($settings['contact_email']) ?></a>
                    </li>
                </ul>
            </div>

            <!-- Col 2: Policy Links -->
            <div class="col-6 col-md-3 col-lg-2">
                <h5 class="fw-bold text-white mb-3">Chính sách</h5>
                <ul class="list-unstyled footer-list">
                    <li><a href="#">Điều khoản sử dụng</a></li>
                    <li><a href="#">Chính sách bảo mật</a></li>
                    <li><a href="#">Chính sách hoàn vé</a></li>
                    <li><a href="#">Câu hỏi thường gặp</a></li>
                </ul>
            </div>

            <!-- Col 3: Quick Links -->
            <div class="col-6 col-md-3 col-lg-2">
                <h5 class="fw-bold text-white mb-3">Công ty</h5>
                <ul class="list-unstyled footer-list">
                    <li><a href="#">Về chúng tôi</a></li>
                    <li><a href="#">Tin tức</a></li>
                    <li><a href="#">Tuyển dụng</a></li>
                    <li><a href="#">Liên hệ</a></li>
                </ul>
            </div>

            <!-- Col 4: Connect & App -->
            <div class="col-12 col-md-6 col-lg-4">
                <h5 class="fw-bold text-white mb-3">Kết nối với chúng tôi</h5>
                <div class="d-flex gap-3 mb-4">
                    <a href="<?= htmlspecialchars($settings['contact_facebook']) ?>" target="_blank" 
                       class="d-flex align-items-center justify-content-center rounded-circle bg-white text-primary shadow-sm"
                       style="width:42px;height:42px;" title="Facebook">
                        <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.04C6.5 2.04 2 6.53 2 12.06C2 17.06 5.66 21.21 10.44 21.96V14.96H7.9V12.06H10.44V9.85C10.44 7.34 11.93 5.96 14.22 5.96C15.31 5.96 16.45 6.15 16.45 6.15V8.62H15.19C13.95 8.62 13.56 9.39 13.56 10.18V12.06H16.35L15.9 14.96H13.56V21.96A10 10 0 0 0 22 12.06C22 6.53 17.5 2.04 12 2.04Z"/></svg>
                    </a>
                    <a href="<?= htmlspecialchars($settings['contact_zalo']) ?>" target="_blank"
                       class="d-flex align-items-center justify-content-center rounded-circle shadow-sm fw-bold text-primary bg-white"
                       style="width:42px;height:42px;font-size:0.78rem;" title="Zalo">Zalo</a>
                </div>
                <h6 class="fw-semibold text-white mb-2">Tải ứng dụng</h6>
                <div class="d-flex gap-2">
                    <a href="#" class="d-flex align-items-center gap-2 px-3 py-2 rounded-3 border border-white border-opacity-25" style="color:rgba(255,255,255,0.85);font-size:0.85rem;">
                        <i class="bi bi-google-play"></i> Google Play
                    </a>
                    <a href="#" class="d-flex align-items-center gap-2 px-3 py-2 rounded-3 border border-white border-opacity-25" style="color:rgba(255,255,255,0.85);font-size:0.85rem;">
                        <i class="bi bi-apple"></i> App Store
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Bottom bar -->
        <div class="pt-4 d-flex flex-column flex-md-row align-items-center justify-content-between gap-3 small" style="border-top: 1px solid rgba(255,255,255,0.15); color: rgba(255,255,255,0.55);">
            <div>© <?= date('Y') ?> TransSpeed. All rights reserved.</div>
            <div>Thiết kế bởi đội ngũ TransSpeed Technology</div>
        </div>
    </div>
</footer>
<!-- BottomNavBar (Mobile Only) -->
<nav class="position-fixed bottom-0 start-0 w-100 z-3 d-flex d-md-none justify-content-around align-items-center px-3 py-2 bg-body shadow">
    <a class="d-flex flex-column align-items-center justify-content-center bg-primary text-primary rounded-pill px-4 py-1" href="/">
        <i class="bi bi-search"></i>
        <span class="small">Tìm kiếm</span>
    </a>
    <a class="d-flex flex-column align-items-center justify-content-center text-muted px-4 py-1" href="/search.php">
        <i class="bi bi-bus-front"></i>
        <span class="small">Chuyến đi</span>
    </a>
    <a class="d-flex flex-column align-items-center justify-content-center text-muted px-4 py-1" href="/login.php">
        <i class="bi bi-person"></i>
        <span class="small">Tài khoản</span>
    </a>
</nav>

<!-- Khởi tạo Tom Select -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    const tsSettings = {
        create: false,
        sortField: { field: "text", direction: "asc" },
        placeholder: "Nhập để tìm kiếm..."
    };
    new TomSelect('select[name="from"]', tsSettings);
    new TomSelect('select[name="to"]', tsSettings);
});

function validateSearchForm() {
    var from = document.querySelector('select[name="from"]').value;
    var to = document.querySelector('select[name="to"]').value;
    if (from && to && from === to) {
        alert('Điểm đến phải khác điểm xuất phát. Vui lòng chọn lại!');
        return false;
    }
    return true;
}
</script>


<!-- Floating Contact Buttons -->
<div class="position-fixed end-0 bottom-0 z-3 d-flex flex-column gap-3 m-4">
    <!-- Zalo Button -->
    <a href="<?= htmlspecialchars($settings['contact_zalo']) ?>" target="_blank" class="position-relative p-3 bg-primary text-white rounded-pill d-flex align-items-center justify-content-center shadow-lg border border-white border-2" style="width: 56px; height: 56px; text-decoration: none;">
        <span class="fw-bold small">Zalo</span>
    </a>
    
    <!-- Phone Button -->
    <a href="tel:<?= htmlspecialchars($settings['contact_phone']) ?>" class="position-relative p-3 bg-warning text-white rounded-pill d-flex align-items-center justify-content-center shadow-lg border border-white border-2" style="width: 56px; height: 56px; text-decoration: none;">
        <i class="bi bi-telephone-fill fs-5"></i>
    </a>
</div>


<style>
    .animation-delay-500 { animation-delay: 500ms; }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>



