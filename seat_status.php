<?php
session_start();
require 'db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$trip_id = (int)($_GET['trip_id'] ?? 0);
if (!$trip_id) {
    echo json_encode(['success' => false, 'msg' => 'Trip id không hợp lệ.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT s.seat_code, o.status
    FROM Seat s
    JOIN `Order` o ON s.order_id = o.order_id
    WHERE s.trip_id = ? AND s.is_active = 1
");
$stmt->execute([$trip_id]);

$seats = [];
foreach ($stmt->fetchAll() as $row) {
    $code = $row['seat_code'];
    if (!isset($seats[$code]) || $row['status'] === 'confirmed') {
        $seats[$code] = $row['status'];
    }
}

echo json_encode([
    'success' => true,
    'trip_id' => $trip_id,
    'seats' => $seats,
    'signature' => md5(json_encode($seats)),
]);
