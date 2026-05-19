<?php
require '../db.php';
require 'auth_check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$pending = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='pending'")->fetchColumn();
$approved = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE status='approved'")->fetchColumn();
$orders_today = (int)$pdo->query("SELECT COUNT(*) FROM `Order` WHERE DATE(booking_date)=CURDATE()")->fetchColumn();
$last_order = $pdo->query("SELECT MAX(order_id) FROM `Order`")->fetchColumn();
$last_paid = $pdo->query("SELECT COALESCE(MAX(paid_at), '') FROM `Order`")->fetchColumn();
$last_trip_update = $pdo->query("SELECT COUNT(*), SUM(status='scheduled'), SUM(status='ongoing'), SUM(status='completed'), SUM(status='cancelled') FROM Trip WHERE is_template=0")->fetch(PDO::FETCH_NUM);

echo json_encode([
    'success' => true,
    'orders' => [
        'pending' => $pending,
        'approved' => $approved,
        'today' => $orders_today,
        'last_order' => (int)$last_order,
        'last_paid' => (string)$last_paid,
        'signature' => implode('|', [$pending, $approved, $orders_today, (int)$last_order, (string)$last_paid]),
    ],
    'trips' => [
        'signature' => implode('|', array_map(fn($v) => (string)$v, $last_trip_update ?: [])),
    ],
]);
