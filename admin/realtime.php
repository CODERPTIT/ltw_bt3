<?php
// admin/realtime.php
// File này cung cấp API trả về trạng thái tổng quan của hệ thống theo thời gian thực (Polling JS)

require '../db.php';
require 'auth_check.php';

// Thiết lập Header trả về định dạng JSON và không lưu Cache trên trình duyệt
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// Truy vấn các chỉ số thống kê tổng quan
$pending = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn(); // Đơn chờ duyệt
$approved = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='approved'")->fetchColumn(); // Đơn đã giữ chỗ (chờ thu tiền)
$orders_today = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE DATE(booking_date)=CURDATE()")->fetchColumn(); // Số đơn trong ngày hôm nay
$last_order = $pdo->query("SELECT MAX(order_id) FROM `Order`")->fetchColumn(); // ID của đơn hàng mới nhất
$last_paid = $pdo->query("SELECT COALESCE(MAX(paid_at), '') FROM `Order`")->fetchColumn(); // Thời gian thanh toán gần nhất

// Truy vấn tổng hợp số lượng chuyến xe theo từng trạng thái
$last_trip_update = $pdo->query("SELECT COUNT(*), SUM(status='scheduled'), SUM(status='ongoing'), SUM(status='completed'), SUM(status='cancelled') FROM Trip WHERE is_template=0")->fetch(PDO::FETCH_NUM);

// Trả về dữ liệu dạng JSON cho Javascript phía Client xử lý
echo json_encode([
    'success' => true,
    'orders' => [
        'pending' => $pending,
        'approved' => $approved,
        'today' => $orders_today,
        'last_order' => (int)$last_order,
        'last_paid' => (string)$last_paid,
        // Tạo chữ ký (Signature) bằng cách ghép các thông số để Client dễ so sánh xem dữ liệu có thay đổi không
        'signature' => implode('|', [$pending, $approved, $orders_today, (int)$last_order, (string)$last_paid]),
    ],
    'trips' => [
        // Tạo chữ ký (Signature) cho trạng thái các chuyến xe
        'signature' => implode('|', array_map(fn($v) => (string)$v, $last_trip_update ?: [])),
    ],
]);
