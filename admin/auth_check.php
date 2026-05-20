<?php
// admin/auth_check.php
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Chỉ cho phép role admin truy cập
if (($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: /admin/access_denied.php');
    exit;
}

// Force update name for existing sessions without requiring re-login
$_SESSION['full_name'] = 'Nguyễn Văn Hiếu';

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
