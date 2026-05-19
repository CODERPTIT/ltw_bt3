<?php
// search.php — Tìm kiếm chuyến đi
session_start();
require 'db.php';

$from_id = (int)($_GET['from'] ?? 0);
$to_id   = (int)($_GET['to']   ?? 0);
$date    = $_GET['date'] ?? '';

$locations = $pdo->query("SELECT loca_id AS id, station AS name FROM Location ORDER BY station")->fetchAll();

$trips = [];
if ($from_id && $to_id) {
    // Nếu chọn ngày cụ thể → chỉ lọc theo ngày (hiển thị cả chuyến hôm nay)
    // Nếu không chọn ngày → chỉ lấy chuyến còn trong tương lai
    $where = [
        't.depart_addr = :from',
        't.arrive_addr = :to',
        "t.status = 'scheduled'",
        't.is_template = 0',
        't.depart_time > NOW()'
    ];
    $params = ['from' => $from_id, 'to' => $to_id];
    if ($date) {
        $where[] = 'DATE(t.depart_time) = :date';
        $params['date'] = $date;
    }

    $stmt = $pdo->prepare("
        SELECT t.trip_id AS id,
               t.depart_time AS departure_time,
               t.arr_time,
               t.price AS price_base,
               t.type AS vehicle_type,
               t.total_seat AS total_seats,
               l1.station AS from_loc,
               l2.station AS to_loc,
               TIMESTAMPDIFF(MINUTE, t.depart_time, t.arr_time) AS duration_minutes,
               (t.total_seat - (
                   SELECT COUNT(*) FROM Seat s
                   JOIN `Order` o ON s.order_id = o.order_id
                   WHERE o.trip_id = t.trip_id AND o.status != 'cancelled'
               )) AS seats_left
        FROM Trip t
        JOIN Location l1 ON t.depart_addr = l1.loca_id
        JOIN Location l2 ON t.arrive_addr = l2.loca_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.depart_time ASC
        LIMIT 50
    ");
    $stmt->execute($params);
    $trips = $stmt->fetchAll();
}

$from_name = $to_name = '';
if ($from_id) { $s = $pdo->prepare("SELECT station FROM Location WHERE loca_id=?"); $s->execute([$from_id]); $from_name = $s->fetchColumn(); }
if ($to_id)   { $s = $pdo->prepare("SELECT station FROM Location WHERE loca_id=?"); $s->execute([$to_id]);   $to_name   = $s->fetchColumn(); }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Tìm Chuyến Đi — TransSpeed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
    <link href="/assets/css/theme.css" rel="stylesheet">
    
    <!-- Tom Select -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .ts-wrapper { border-radius: .75rem; }
        .ts-wrapper .ts-control {
            min-height: 46px !important;
            padding: .6rem 2.75rem .6rem .95rem !important;
            border: 1px solid #cfd8e3 !important;
            border-radius: .75rem !important;
            background: #fff !important;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .04) !important;
            display: flex;
            align-items: center;
        }
        .ts-wrapper.focus .ts-control {
            border-color: var(--app-primary) !important;
            box-shadow: 0 0 0 .2rem rgba(30, 58, 138, .12) !important;
        }
        .ts-wrapper.single .ts-control input { font-size: .95rem; }
        .ts-dropdown {
            border-color: #dbe4ef !important;
            border-radius: .75rem !important;
            box-shadow: 0 16px 34px rgba(15, 23, 42, .14) !important;
            overflow: hidden;
        }
    </style>

<style id="bootstrap-polish">
:root{
  --ts-primary: var(--app-primary);
  --ts-blue: var(--app-primary);
  --ts-orange: var(--app-warning);
  --ts-bg: var(--app-bg);
  --ts-card: #ffffff;
  --ts-border: var(--app-border);
  --ts-muted: var(--app-text-muted);
}
body{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--ts-bg);color:#132238;}
a,a:hover,a:focus,a:visited,.btn,.nav-link,.text-decoration-underline{text-decoration:none!important;}
.px-margin-desktop{padding-left:clamp(1rem,5vw,4rem)!important;padding-right:clamp(1rem,5vw,4rem)!important;}
.py-xl{padding-top:4rem!important;padding-bottom:4rem!important;}.pt-xl{padding-top:4rem!important}.pb-lg{padding-bottom:2rem!important}.mt-2xl{margin-top:4rem!important}
.mt-xl{margin-top:2rem!important}.mb-lg{margin-bottom:1.5rem!important}.mt-sm{margin-top:.5rem!important}.mt-xs{margin-top:.25rem!important}.gap-md{gap:1rem!important}.gap-xl{gap:2rem!important}.gap-xs{gap:.35rem!important}.px-lg{padding-left:1.25rem!important;padding-right:1.25rem!important}.py-sm{padding-top:.65rem!important;padding-bottom:.65rem!important}.px-md{padding-left:1rem!important;padding-right:1rem!important}.py-xs{padding-top:.35rem!important;padding-bottom:.35rem!important}
.text-primary{color:var(--ts-blue)!important}.bg-primary{background-color:var(--ts-primary)!important}.bg-warning,.btn-warning{background-color:var(--ts-orange)!important;border-color:var(--ts-orange)!important}.text-warning{color:var(--ts-orange)!important}
.text-success,.text-danger,.text-info{color:var(--ts-blue)!important}.bg-success,.bg-danger,.bg-info{background-color:var(--ts-blue)!important}
.bg-success-subtle,.bg-danger-subtle,.bg-info-subtle,.bg-primary-subtle,.bg-warning-subtle{background-color:#f1f5f9!important}
.border-success-subtle,.border-danger-subtle,.border-info-subtle,.border-primary-subtle,.border-warning-subtle{border-color:var(--ts-border)!important}
.btn,.rounded-3{border-radius:.5rem!important}.rounded-4{border-radius:1rem!important}.shadow-soft{box-shadow:0 18px 45px rgba(15,23,42,.12)}
.form-control,.form-select,select,input{border-color:#cfd8e3;border-radius:.75rem;min-height:44px;}
.form-control:focus,.form-select:focus,select:focus,input:focus{border-color:var(--ts-blue);box-shadow:0 0 0 .2rem rgba(13,110,253,.12);}
.card,.bg-body.border,.trip-card{border-color:var(--ts-border)!important;border-radius:.75rem!important;box-shadow:0 4px 14px rgba(0,51,102,.08);}
header.bg-body{backdrop-filter:blur(10px);background:rgba(248,249,255,.94)!important;border-bottom:1px solid var(--ts-border);}
footer.bg-primary .text-primary,footer.bg-primary a{color:#dce9ff!important;}
footer.bg-primary .border-top{border-color:rgba(220,233,255,.24)!important;}
.hero-gradient{min-height:620px!important;background-size:cover;background-position:center;}
.hero-gradient:before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,30,64,.42),rgba(0,30,64,.68));}
.hero-gradient>.mx-auto{position:relative;z-index:1;}
.hero-gradient h1{font-weight:800;letter-spacing:0;color:#fff;text-shadow:0 4px 24px rgba(0,0,0,.35);}
.hero-gradient form { position: relative; z-index: 10; }
.search-page{padding-top:2.25rem!important;}
.search-panel{padding:1.25rem;border-radius:1rem!important;}
.search-panel label{font-weight:700;color:#475569!important;margin-bottom:.45rem!important;}
.search-control-wrap{position:relative;}
.search-control-wrap>i{position:absolute;right:1rem;top:50%;transform:translateY(-50%);z-index:3;color:var(--app-text-muted);pointer-events:none;}
.search-input{min-height:46px!important;border-radius:.75rem!important;background:#fff!important;box-shadow:0 2px 8px rgba(15,23,42,.04);}
.search-submit{min-height:46px;border-radius:.75rem!important;background:var(--ts-orange);border:1px solid var(--ts-orange);box-shadow:0 10px 20px rgba(245,158,11,.22);transition:transform .15s ease,box-shadow .15s ease,background-color .15s ease;}
.search-submit:hover,.search-submit:focus{background:#d97706;border-color:#d97706;transform:translateY(-1px);box-shadow:0 14px 28px rgba(245,158,11,.28);}
.booking-stepper{margin:1.75rem 0 1.5rem;}
.booking-stepper .step{position:relative;flex:1;text-align:center;color:var(--app-text-muted);}
.booking-stepper .step:not(:last-child)::after{content:"";position:absolute;top:18px;left:50%;right:-50%;height:2px;background:var(--app-border);z-index:0;}
.booking-stepper .step.is-active:not(:last-child)::after{background:var(--app-primary);}
.booking-stepper .step-icon{position:relative;z-index:1;width:36px;height:36px;margin:0 auto .55rem;border-radius:999px;display:flex;align-items:center;justify-content:center;background:#f1f5f9;color:#94a3b8;border:1px solid var(--app-border);}
.booking-stepper .step.is-active .step-icon{background:var(--app-primary);color:#fff;border-color:var(--app-primary);box-shadow:0 8px 18px rgba(37,99,235,.22);}
.booking-stepper .step-label{font-size:.82rem;font-weight:700;}
.filter-card{position:sticky;top:88px;overflow:hidden;padding:0!important;border-radius:1rem!important;}
.filter-card .filter-head{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.75rem;padding:1rem 1.05rem;background:#f8fafc;border-bottom:1px solid #e5edf8;}
.filter-card h3{font-size:1.22rem;margin:0;line-height:1.2;}
.filter-card h4{font-size:.82rem;text-transform:uppercase;letter-spacing:.06em;color:#475569;margin-bottom:.75rem!important;}
.filter-card-body{padding:1rem 1.05rem;}
.filter-clear-btn{min-height:34px;padding:.4rem .75rem!important;font-size:.78rem;line-height:1;white-space:nowrap;background:#fff!important;border-color:#dbe4ef!important;box-shadow:0 4px 10px rgba(15,23,42,.05);}
.filter-option{min-height:44px;padding:.65rem .75rem;border:1px solid #e5edf8;border-radius:.75rem;background:#fff;transition:border-color .15s ease,background-color .15s ease,box-shadow .15s ease;}
.filter-option+.filter-option{margin-top:.5rem;}
.filter-option:hover{border-color:var(--app-primary);background:#f8fafc;box-shadow:0 8px 18px rgba(15,23,42,.06);}
.filter-option input{width:17px;height:17px;min-height:17px;accent-color:var(--ts-orange);}
.filter-option input:checked+span{color:var(--app-primary)!important;font-weight:800;}
.filter-price-section{margin:1rem -1.05rem -1rem;padding:1rem 1.05rem;background:#fbfdff;border-top:1px solid #e5edf8;}
.filter-price-title{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;margin-bottom:.75rem;}
.filter-price-title h4{margin-bottom:0!important;}
.filter-price-title span{white-space:nowrap;}
.filter-range{accent-color:var(--ts-orange);display:block;width:100%;height:30px;margin:.2rem 0 .9rem;}
.filter-range-wrap{padding-right:.15rem;}
.filter-range-labels{padding-top:.15rem;}
.trip-results-header{display:flex;align-items:flex-end;justify-content:space-between;gap:1rem;margin-bottom:1rem;}
.trip-card{transition:transform .15s ease,box-shadow .15s ease;}
.trip-card:hover{transform:translateY(-2px);box-shadow:0 14px 28px rgba(0,51,102,.12)!important;}
.trip-card-main{display:grid;grid-template-columns:220px minmax(0,1fr) 180px;gap:1.25rem;align-items:center;padding:1.35rem;}
.vehicle-icon{width:44px;height:44px;border-radius:.75rem;background:#eff6ff;color:var(--app-primary);display:flex;align-items:center;justify-content:center;}
.rating-strip{display:inline-flex;align-items:center;gap:.35rem;padding:.5rem .75rem;background:#f8fafc;border-radius:.75rem;}
.timeline-line-row{height:2px;background:#dbe4ef;position:relative;min-width:120px;}
.timeline-line-row::before,.timeline-line-row::after{content:"";position:absolute;top:50%;width:8px;height:8px;border-radius:999px;transform:translateY(-50%);background:#fff;border:2px solid var(--app-primary);}
.timeline-line-row::before{left:0;}
.timeline-line-row::after{right:0;background:var(--app-primary);}
.trip-action-btn{min-height:48px;border-radius:.75rem!important;display:flex!important;align-items:center;justify-content:center;}
.trip-card-footer{padding:.85rem 1.35rem;border-top:1px solid #eef2f7;}
.bottom-nav-active{background:var(--app-primary)!important;color:#fff!important;}
@media(max-width:992px){
  .search-page{padding-top:1.25rem!important;padding-bottom:5rem!important;}
  .filter-card{position:static;}
  .trip-card-main{grid-template-columns:1fr;}
  .trip-results-header{align-items:flex-start;flex-direction:column;}
}
@media(min-width:992px) and (max-width:1260px){
  .search-page>.row{--bs-gutter-x:1rem;}
  .filter-card h3{font-size:1.15rem;}
  .filter-clear-btn{padding:.35rem .55rem!important;}
}
@media(max-width:576px){
  .search-panel{padding:1rem;}
  .booking-stepper .step:not(:last-child)::after{top:16px;}
  .booking-stepper .step-icon{width:32px;height:32px;}
  .trip-card-footer{align-items:flex-start!important;flex-direction:column;gap:.75rem;}
}

.object-fit-cover{object-fit:cover}.h-auto{height:auto!important}.space-y-md>*+*{margin-top:1rem}.py-10{padding-top:3rem!important;padding-bottom:3rem!important}.col-span-4{grid-column:1/-1}.bottom-0{bottom:0}.end-0{right:0}
@media(max-width:992px){.hero-gradient{min-height:720px!important}}
.items-end{align-items:flex-end!important}.space-y-4>*+*{margin-top:1rem}.py-\[10px\]{padding-top:.65rem!important;padding-bottom:.65rem!important}.px-xl{padding-left:1.5rem!important;padding-right:1.5rem!important}.pl-lg{padding-left:1.25rem!important}.gap-sm{gap:.5rem!important}
.pl-10{padding-left:2.5rem!important}.pr-4{padding-right:1rem!important}.pr-12{padding-right:3rem!important}.pr-md{padding-right:1rem!important}.pr-lg{padding-right:1.25rem!important}.pl-lg{padding-left:1.25rem!important}.py-md{padding-top:1rem!important;padding-bottom:1rem!important}.mt-8{margin-top:2rem!important}.space-y-xs>*+*{margin-top:.35rem}.space-y-sm>*+*{margin-top:.5rem}.space-y-lg>*+*{margin-top:1.5rem}.space-y-2>*+*{margin-top:.5rem}.space-y-6>*+*{margin-top:1.5rem}.w-8{width:2rem}.h-8{height:2rem}.w-48{width:12rem}.h-48{height:12rem}.w-2{width:.5rem}.h-2{height:.5rem}.w-1{width:.25rem}.h-1{height:.25rem}.w-5{width:1.25rem}.h-5{height:1.25rem}.w-96{width:24rem}.h-96{height:24rem}.opacity-80{opacity:.8}.opacity-75{opacity:.75}.whitespace-nowrap{white-space:nowrap}.cursor-not-allowed{cursor:not-allowed}.fill-current{fill:currentColor}.blur-3xl{filter:blur(64px)}
</style>

</head>
<body class="bg-body-tertiary text-body">
<!-- TopAppBar -->
<header class="bg-body shadow-sm position-sticky top-0 z-3">
    <div class="d-flex justify-content-between align-items-center px-margin-desktop w-100 mx-auto py-3">
        <a href="/" class="fs-4 fw-bold text-primary text-decoration-none">TransSpeed</a>
        <nav class="d-none d-md-flex gap-xl">
            <a class="text-primary fw-bold pb-1" href="/">Tìm chuyến</a>
            <a class="text-muted pb-1" href="#">Vé của tôi</a>
            <a class="text-muted pb-1" href="#">Hỗ trợ</a>
        </nav>
        <div class="d-flex align-items-center gap-md">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="/admin/dashboard.php" class="text-primary fw-bold text-decoration-none">Dashboard</a>
            <?php else: ?>
                <a href="/login.php" class="text-primary fw-bold text-decoration-none">Đăng nhập</a>
            <?php endif; ?>
            <div class="rounded-pill bg-body-tertiary overflow-hidden d-flex align-items-center justify-content-center">
                <i class="bi bi-person"></i>
            </div>
        </div>
    </div>
</header>
<main class="mx-auto px-margin-desktop py-xl search-page min-vh-100">
    
    <!-- Header/Search Modifier (Optional) -->
    <div class="bg-body search-panel rounded-3 border shadow-sm mb-4">
        <form method="GET" action="search.php" class="row g-3 align-items-end">
            <div class="col-12 col-lg">
                <label class="d-block small text-muted mb-1">Điểm đi</label>
                <div class="search-control-wrap">
                    <select name="from" class="w-100 bg-white border rounded-3">
                        <option value="">Chọn nơi đi</option>
                        <?php foreach ($locations as $l): ?>
                            <option value="<?= $l['id'] ?>" <?= $from_id == $l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <i class="bi bi-geo-alt"></i>
                </div>
            </div>
            <div class="col-12 col-lg">
                <label class="d-block small text-muted mb-1">Điểm đến</label>
                <div class="search-control-wrap">
                    <select name="to" class="w-100 bg-white border rounded-3">
                        <option value="">Chọn nơi đến</option>
                        <?php foreach ($locations as $l): ?>
                            <option value="<?= $l['id'] ?>" <?= $to_id == $l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <i class="bi bi-geo-alt"></i>
                </div>
            </div>
            <div class="col-12 col-lg">
                <label class="d-block small text-muted mb-1">Ngày đi</label>
                <input type="date" name="date" class="form-control search-input" value="<?= htmlspecialchars($date) ?>" min="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-12 col-lg-auto">
                <button type="submit" class="btn search-submit w-100 px-4 text-white fw-bold d-inline-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-search"></i>
                    <span>Tìm kiếm</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Progress Stepper -->
    <div class="booking-stepper">
        <div class="d-flex align-items-start w-100">
            <div class="step is-active">
                <div class="step-icon">
                    <i class="bi bi-search"></i>
                </div>
                <span class="step-label text-primary">Tìm chuyến</span>
            </div>
            <div class="step">
                <div class="step-icon">
                    <i class="bi bi-person-square"></i>
                </div>
                <span class="step-label">Chọn ghế</span>
            </div>
            <div class="step">
                <div class="step-icon">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <span class="step-label">Thanh toán</span>
            </div>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Left Column: Filters -->
        <aside class="col-lg-3 space-y-lg">
            <div class="bg-body p-lg rounded-3 border shadow-sm filter-card">
                <div class="filter-head mb-3">
                    <h3 class="fw-bold text-primary">Bộ lọc</h3>
                    <button id="clearFiltersBtn" class="filter-clear-btn btn btn-sm btn-light border text-warning fw-bold">Xóa tất cả</button>
                </div>
                <!-- Loại xe -->
                <div class="filter-card-body">
                <div>
                    <h4 class="fw-bold mb-3">Loại xe</h4>
                    <div>
                        <label class="filter-option d-flex align-items-center gap-2">
                            <input class="rounded text-warning filter-type" type="checkbox" value="Giường nằm"/>
                            <span class="text-muted">Giường nằm</span>
                        </label>
                        <label class="filter-option d-flex align-items-center gap-2">
                            <input class="rounded text-warning filter-type" type="checkbox" value="Limousine"/>
                            <span class="text-muted">Limousine</span>
                        </label>
                        <label class="filter-option d-flex align-items-center gap-2">
                            <input class="rounded text-warning filter-type" type="checkbox" value="Ghế ngồi"/>
                            <span class="text-muted">Ghế ngồi</span>
                        </label>
                    </div>
                </div>
                <!-- Giá -->
                <div class="filter-price-section">
                    <div class="filter-price-title">
                        <h4 class="fw-bold">Giá vé tối đa</h4>
                        <span id="priceDisplay" class="text-warning fw-bold">1.000.000đ</span>
                    </div>
                    <div class="filter-range-wrap">
                        <input id="filterPrice" class="filter-range" type="range" min="100000" max="1000000" step="50000" value="1000000"/>
                    </div>
                    <div class="filter-range-labels d-flex justify-content-between small fw-bold text-muted">
                        <span>100.000đ</span>
                        <span>1.000.000đ</span>
                    </div>
                </div>
                </div>
            </div>
        </aside>

        <!-- Right Column: Trip Cards -->
        <div class="col-lg-9 space-y-md">
            
            <?php if ($from_id && $to_id): ?>
                <div class="trip-results-header">
                    <div>
                        <h2 class="fs-4 fw-bold text-primary mb-1">
                            <?php if (!empty($from_name) && !empty($to_name)): ?>
                                <?= htmlspecialchars($from_name) ?> <i class="bi bi-arrow-right"></i> <?= htmlspecialchars($to_name) ?>
                            <?php endif; ?>
                        </h2>
                        <p class="text-muted mb-0" data-trip-count><?= count($trips) ?> chuyến xe được tìm thấy</p>
                    </div>
                    <?php if ($date): ?>
                        <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill">
                            <i class="bi bi-calendar3 me-1"></i><?= date('d/m/Y', strtotime($date)) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (empty($trips)): ?>
                <!-- Empty State -->
                <div class="bg-body rounded-3 border p-xl d-flex flex-column align-items-center justify-content-center text-center">
                    <div class="w-48 h-48 mb-lg bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center">
                        <i class="bi bi-slash-circle"></i>
                    </div>
                    <h3 class="fs-4 text-primary mb-2">Rất tiếc, không tìm thấy chuyến đi nào</h3>
                    <p class="text-muted mx-auto mb-4">Vui lòng điều chỉnh lại bộ lọc hoặc chọn một ngày khởi hành khác.</p>
                </div>
                <?php endif; ?>

                <?php foreach ($trips as $trip): ?>
                <?php
                    $t_start = strtotime($trip['departure_time']);
                    $t_end   = strtotime($trip['arr_time']);
                    $dur_m   = (int)$trip['duration_minutes'];
                    $dur_str = ($dur_m >= 60)
                        ? floor($dur_m / 60) . ' giờ' . ($dur_m % 60 ? ' ' . ($dur_m % 60) . ' phút' : '')
                        : $dur_m . ' phút';
                    
                    $is_departed = $t_start <= time();
                ?>
                <!-- Trip Card -->
                <div class="trip-card bg-body rounded-3 border overflow-hidden" data-type="<?= htmlspecialchars($trip['vehicle_type']) ?>" data-price="<?= $trip['price_base'] ?>">
                    <div class="trip-card-main">
                        <!-- Info Carrier -->
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <div class="vehicle-icon">
                                    <i class="bi bi-bus-front"></i>
                                </div>
                                <div class="min-w-0">
                                    <h5 class="fw-bold text-primary mb-1"><?= htmlspecialchars($trip['vehicle_type']) ?></h5>
                                    <p class="small text-muted mb-0"><?= $trip['total_seats'] ?> chỗ ngồi</p>
                                </div>
                            </div>
                            <div class="rating-strip">
                                <i class="bi bi-star-fill"></i>
                                <span class="small fw-bold">4.8</span>
                                <span class="small text-muted">(<?= rand(100, 2000) ?>)</span>
                            </div>
                        </div>
                        <!-- Schedule — dùng arr_time thật từ DB -->
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="text-start">
                                <span class="fs-4 fw-bold text-primary"><?= date('H:i', $t_start) ?></span>
                                <p class="fw-bold text-muted mt-xs"><?= htmlspecialchars($trip['from_loc']) ?></p>
                                <p class="small text-muted"><?= date('d/m/Y', $t_start) ?></p>
                            </div>
                            <div class="d-flex flex-column align-items-center flex-grow-1">
                                <span class="small text-muted mb-2 fst-italic"><?= $dur_str ?></span>
                                <div class="w-100 d-flex align-items-center gap-2">
                                    <div class="timeline-line-row flex-grow-1"></div>
                                    <i class="bi bi-bus-front"></i>
                                </div>
                            </div>
                            <div class="text-end">
                                <span class="fs-4 fw-bold text-primary"><?= date('H:i', $t_end) ?></span>
                                <p class="fw-bold text-muted mt-xs"><?= htmlspecialchars($trip['to_loc']) ?></p>
                                <p class="small text-muted"><?= date('d/m/Y', $t_end) ?></p>
                            </div>
                        </div>
                        <!-- Pricing & Action -->
                        <div class="d-flex flex-column justify-content-center align-items-lg-end">
                            <span class="fs-4 fw-bold text-warning"><?= number_format($trip['price_base'], 0, ',', '.') ?> đ</span>
                            <p class="small text-muted mb-3">Còn <?= max(0, $trip['seats_left']) ?> chỗ trống</p>
                            <?php if ($is_departed): ?>
                            <button disabled class="btn trip-action-btn w-100 bg-secondary-subtle text-muted fw-bold cursor-not-allowed">
                                Đã khởi hành
                            </button>
                            <?php elseif ($trip['seats_left'] > 0): ?>
                            <a href="/booking.php?trip_id=<?= $trip['id'] ?>" class="btn trip-action-btn w-100 bg-warning text-white fw-bold text-decoration-none">
                                Chọn chỗ
                            </a>
                            <?php else: ?>
                            <button disabled class="btn trip-action-btn w-100 bg-secondary-subtle text-muted fw-bold cursor-not-allowed">
                                Hết chỗ
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="trip-card-footer bg-body-tertiary d-flex justify-content-between align-items-center">
                        <div class="d-flex gap-md">
                            <span class="small text-primary d-flex align-items-center gap-xs">
                                <i class="bi bi-info-circle"></i> Chi tiết chuyến
                            </span>
                            <span class="small text-primary d-flex align-items-center gap-xs">
                                <i class="bi bi-shield-check"></i> Chính sách hủy vé
                            </span>
                        </div>
                        <span class="small text-success fw-bold bg-success-subtle px-md py-xs rounded-pill">Chuyến đi xác nhận tức thì</span>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php else: ?>
                <!-- Not Selected -->
                <div class="bg-body rounded-3 border p-xl d-flex flex-column align-items-center justify-content-center text-center">
                    <div class="w-48 h-48 mb-lg bg-body-tertiary rounded-pill d-flex align-items-center justify-content-center">
                        <i class="bi bi-search"></i>
                    </div>
                    <h3 class="fs-4 text-primary mb-2">Tìm kiếm chuyến đi</h3>
                    <p class="text-muted mx-auto mb-4">Sử dụng bộ lọc ở phía trên để tìm chuyến đi phù hợp với bạn.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- BottomNavBar (Mobile Only) -->
<nav class="position-fixed bottom-0 start-0 w-100 z-3 d-flex d-md-none justify-content-around align-items-center px-3 py-2 bg-body shadow">
    <a href="/" class="d-flex flex-column align-items-center justify-content-center text-muted px-4 py-1 text-decoration-none">
        <i class="bi bi-search"></i>
        <span class="small">Tìm kiếm</span>
    </a>
    <a href="/search.php" class="d-flex flex-column align-items-center justify-content-center bottom-nav-active rounded-pill px-4 py-1 text-decoration-none">
        <i class="bi bi-bus-front"></i>
        <span class="small">Chuyến đi</span>
    </a>
    <a href="/login.php" class="d-flex flex-column align-items-center justify-content-center text-muted px-4 py-1 text-decoration-none">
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
    
    // Form Validation (From != To)
    const searchForm = document.querySelector('form[action="search.php"]');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            var from = document.querySelector('select[name="from"]').value;
            var to = document.querySelector('select[name="to"]').value;
            if (from && to && from === to) {
                e.preventDefault();
                alert('Điểm đến phải khác điểm xuất phát. Vui lòng chọn lại!');
            }
        });
    }

    // Filter Logic
    const filterTypes = document.querySelectorAll('.filter-type');
    const filterPrice = document.getElementById('filterPrice');
    const priceDisplay = document.getElementById('priceDisplay');
    const tripCards = document.querySelectorAll('.trip-card');
    const clearBtn = document.getElementById('clearFiltersBtn');

    function updateFilters() {
        // Lấy danh sách xe được chọn
        const selectedTypes = Array.from(filterTypes)
            .filter(cb => cb.checked)
            .map(cb => cb.value.toLowerCase());
        
        // Cập nhật giá hiển thị
        const maxPrice = parseInt(filterPrice.value);
        priceDisplay.textContent = new Intl.NumberFormat('vi-VN').format(maxPrice) + 'đ';

        let visibleCount = 0;

        // Lọc từng thẻ trip
        tripCards.forEach(card => {
            const cardType = card.getAttribute('data-type').toLowerCase();
            const cardPrice = parseInt(card.getAttribute('data-price'));
            
            let typeMatch = selectedTypes.length === 0 || selectedTypes.includes(cardType);
            let priceMatch = cardPrice <= maxPrice;

            if (typeMatch && priceMatch) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });
        
        // Cập nhật số lượng chuyến tìm thấy
        const countText = document.querySelector('[data-trip-count]');
        if (countText && countText.textContent.includes('chuyến xe được tìm thấy')) {
            countText.textContent = visibleCount + ' chuyến xe được tìm thấy';
        }
    }

    // Gắn Event Listeners
    if (filterTypes.length > 0 && filterPrice) {
        filterTypes.forEach(cb => cb.addEventListener('change', updateFilters));
        filterPrice.addEventListener('input', updateFilters);
        
        if (clearBtn) {
            clearBtn.addEventListener('click', function(e) {
                e.preventDefault();
                filterTypes.forEach(cb => cb.checked = false);
                filterPrice.value = filterPrice.max;
                updateFilters();
            });
        }
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>




