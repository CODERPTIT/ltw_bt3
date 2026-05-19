<?php
// admin/auth_check.php
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Kiểm tra quyền theo từng trang
$required_role = $required_role ?? 'staff'; // Mặc định cần ít nhất role staff

$role_hierarchy = ['driver' => 1, 'staff' => 2, 'admin' => 3];
$user_level     = $role_hierarchy[$_SESSION['user_role']] ?? 0;
$required_level = $role_hierarchy[$required_role] ?? 99;

// Force update name for existing sessions without requiring re-login
if ($_SESSION['user_role'] === 'admin') {
    $_SESSION['full_name'] = 'Nguyễn Văn Hiếu';
}

if ($user_level < $required_level) {
    header('Location: /admin/access_denied.php');
    exit;
}

// Helper functions
function active(string $section): string {
    $uri = $_SERVER['REQUEST_URI'];
    return str_contains($uri, "/admin/{$section}") ? 'active' : '';
}

function roleBadge(string $role): string {
    return match($role) {
        'admin'  => 'danger',
        'staff'  => 'primary',
        'driver' => 'success',
        default  => 'secondary',
    };
}

function flashMessage(): string {
    if (!isset($_SESSION['flash'])) return '';
    $f   = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $msg = htmlspecialchars($f['msg']);
    $type = in_array($f['type'], ['success','danger','warning','info']) ? $f['type'] : 'info';
    return "<div class=\"alert alert-{$type} alert-dismissible fade show\" role=\"alert\">
                {$msg}
                <button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>
            </div>";
}

// Đếm đơn chờ duyệt (dùng trong sidebar)
global $pdo;
$pending_count = 0;
try {
    require_once __DIR__ . '/../db.php';
    $pending_count = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn();
} catch (Exception $e) { /* ignore */ }
