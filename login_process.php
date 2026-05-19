<?php
// login_process.php
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login.php');
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if (empty($username) || empty($password)) {
    $_SESSION['login_error'] = 'Vui lòng nhập đầy đủ thông tin.';
    header('Location: /login.php');
    exit;
}

if ($username === 'admin' && $password === 'admin123') {
    session_regenerate_id(true); // Chống Session Fixation
    $_SESSION['user_id']   = 1;
    $_SESSION['username']  = 'admin';
    $_SESSION['full_name'] = 'Nguyễn Văn Hiếu';
    $_SESSION['user_role'] = 'admin';

    $redirect = $_GET['redirect'] ?? '/admin/dashboard.php';
    if (!is_string($redirect) || !str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
        $redirect = '/admin/dashboard.php';
    }
    header('Location: ' . $redirect);
    exit;
}

// Không tiết lộ username hay password sai
$_SESSION['login_error'] = 'Thông tin đăng nhập không hợp lệ.';
header('Location: /login.php');
exit;
