<?php
// login.php — Redesigned split-screen login
session_start();
if (isset($_SESSION['user_id'])) { header('Location: /admin/dashboard.php'); exit; }
$error = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
?>
<!DOCTYPE html>
<html class="light" lang="vi">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Đăng Nhập Quản Trị - TransSpeed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="/assets/css/theme.css" rel="stylesheet">
    <style>
        body {
            background:
                linear-gradient(180deg, rgba(0, 30, 64, .78), rgba(0, 51, 102, .82)),
                url('https://images.unsplash.com/photo-1494515843206-f3117d3f51b7?auto=format&fit=crop&q=80&w=2000');
            background-size: cover;
            background-position: center;
        }
        .login-card-shadow {
            box-shadow: 0 10px 15px -3px rgba(0, 51, 102, 0.1), 0 4px 6px -2px rgba(0, 51, 102, 0.05);
        }
    </style>

    <style>
        body { font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif; color: #132238; }
        a, a:hover, a:focus, a:visited, .btn, .nav-link { text-decoration: none !important; }
        .form-control, .form-select, select, input { border-color: #cfd8e3; border-radius: .75rem; min-height: 44px; }
        .form-control:focus, .form-select:focus, select:focus, input:focus {
            border-color: var(--app-primary); box-shadow: 0 0 0 .2rem rgba(13,110,253,.12);
        }
        .blur-3xl { filter: blur(64px); }
        .pl-10  { padding-left:  2.5rem !important; }
        .pr-12  { padding-right: 3rem   !important; }
        .pr-4   { padding-right: 1rem   !important; }
        .py-3   { padding-top: .75rem !important; padding-bottom: .75rem !important; }
        .mt-8   { margin-top: 2rem !important; }
        .space-y-6 > * + * { margin-top: 1.5rem; }
        .space-y-2 > * + * { margin-top: .5rem; }
        .pt-2   { padding-top: .5rem !important; }
        .w-96   { width: 24rem; }
        .h-96   { height: 24rem; }

        body > .w-100 { max-width: 560px; }
        body > .w-100 > .mb-4 h1,
        body > .w-100 > .mt-8 { color: #fff; }
        .login-card-shadow { max-width: 560px; border-radius: .5rem !important; }
        .login-card-shadow .p-4 { padding: 2.5rem !important; }
        .login-card-shadow input { min-height: 56px; }
        .login-card-shadow .bi { color: #6b7280; }
        .login-card-shadow button[type="submit"] .bi { color: #fff; }
    </style>

</head>
<body class="min-vh-100 d-flex align-items-center justify-content-center text-body px-3">
<div class="w-100 d-flex flex-column align-items-center position-relative z-10">
    <!-- Logo TransSpeed -->
    <div class="mb-4 d-flex flex-column align-items-center gap-2">
        <div class="p-4 bg-body rounded-pill d-flex align-items-center justify-content-center shadow mb-2">
            <i class="bi bi-bus-front"></i>
        </div>
        <h1 class="fs-4 fw-bold" style="color:#fff;">TransSpeed</h1>
    </div>

    <!-- Login Card -->
    <div class="w-100 bg-body rounded-3 login-card-shadow overflow-hidden border">
        <div class="p-4">
            <div class="mb-4">
                <h2 class="fs-4 text-primary mb-1">Đăng nhập Quản trị</h2>
                <p class="text-muted">Chào mừng trở lại. Vui lòng nhập thông tin.</p>
            </div>

            <?php if ($error): ?>
            <div class="bg-danger-subtle text-danger p-4 rounded-3 mb-4 d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
            <?php endif; ?>

            <form class="space-y-6" method="POST" action="/login_process.php" id="loginForm">
                <!-- Username Field -->
                <div class="space-y-2">
                    <label class="text-primary d-block" for="identity">Tên đăng nhập</label>
                    <div class="position-relative d-flex align-items-center">
                        <i class="bi bi-person position-absolute" style="left:14px;"></i>
                        <input class="w-100 border rounded-3 bg-white" style="padding:.75rem 1rem .75rem 2.75rem;" id="identity" name="username" placeholder="admin" type="text" required autofocus />
                    </div>
                </div>

                <!-- Password Field -->
                <div class="space-y-2">
                    <label class="text-primary d-block" for="password">Mật khẩu</label>
                    <div class="position-relative d-flex align-items-center">
                        <i class="bi bi-lock position-absolute" style="left:14px;"></i>
                        <input class="w-100 border rounded-3 bg-white" style="padding:.75rem 3rem .75rem 2.75rem;" id="password" name="password" placeholder="••••••••" type="password" required />
                        <button class="position-absolute border-0 bg-transparent text-muted" type="button" onclick="togglePassword()" style="right:14px;">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Action Button -->
                <div class="pt-2">
                    <button class="w-100 fw-bold fs-5 py-3 rounded-3 shadow d-flex align-items-center justify-content-center gap-2 border-0 text-white"
                            style="background:var(--app-warning);" type="submit" id="loginBtn">
                        <i class="bi bi-box-arrow-in-right"></i>
                        Đăng nhập
                    </button>
                </div>
            </form>
        </div>

        <!-- Card Footer -->
        <div class="bg-body-tertiary py-3 px-4 border-top d-flex justify-content-center">
            <div class="d-flex align-items-center gap-2 small text-muted">
                <i class="bi bi-shield-check"></i>
                Kết nối được mã hóa SSL 256-bit bảo mật
            </div>
        </div>
    </div>

    <div class="mt-8 small text-uppercase text-center" style="color:#fff;">
        Hệ thống quản lý logistics thông minh<br/>
        &copy; <?= date('Y') ?> TransSpeed. All rights reserved.
    </div>
</div>

<!-- Background Decorative Elements -->
<div class="position-fixed top-0 start-0 w-100 h-100 overflow-hidden" style="z-index:-1;">
    <div class="position-absolute w-96 h-96 rounded-pill blur-3xl" style="top:-10%;left:-10%;background:rgba(0,80,180,.18);"></div>
    <div class="position-absolute w-96 h-96 rounded-pill blur-3xl" style="bottom:-10%;right:-10%;background:rgba(0,40,120,.18);"></div>
</div>

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon  = document.querySelector('button[onclick="togglePassword()"] i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) icon.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        if (icon) icon.className = 'bi bi-eye';
    }
}

document.getElementById('loginForm').addEventListener('submit', function () {
    const btn = document.getElementById('loginBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Đang xác thực...';
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
