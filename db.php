<?php
// db.php — Kết nối PDO
// Ưu tiên biến môi trường Docker, fallback về XAMPP local
function load_local_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");

        if ($key !== '' && getenv($key) === false) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

load_local_env(__DIR__ . '/.env');

define('DB_HOST',    $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost');
define('DB_PORT',    $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '3310');
define('DB_NAME',    $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'busticket');
define('DB_USER',    $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root');
define('DB_PASS',    $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// ── Múi giờ Việt Nam (UTC+7) ─────────────────────────────────────────
// Áp dụng cho TẤT CẢ hàm PHP: date(), strtotime(), mktime()...
date_default_timezone_set('Asia/Ho_Chi_Minh');

try {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    // ── Múi giờ MySQL session (UTC+7) ────────────────────────────────
    // NOW(), CURDATE(), CURTIME() sẽ trả về giờ Việt Nam cho mọi query
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Không thể kết nối cơ sở dữ liệu.']));
}

// ── Tự động huỷ đơn hết hạn ──────────────────────────────────────────────────
// Hủy các đơn 'pending' hoặc 'approved' khi:
//   (1) expires_at đã qua, HOẶC
//   (2) chuyến xe đã khởi hành (depart_time < NOW())
function auto_cancel_expired_orders(PDO $pdo): void
{
    try {
        $pdo->beginTransaction();

        // Tìm các order cần hủy
        // pending  → hủy khi: (1) hết hạn expires_at, HOẶC (2) chuyến đã khởi hành
        // approved → hủy chỉ khi hết hạn expires_at
        //            (khách đang trên đường đến nhà xe trả tiền → không hủy vội)
        $expired = $pdo->query("
            SELECT o.order_id
            FROM `Order` o
            JOIN `Trip` t ON t.trip_id = o.trip_id
            WHERE (
                o.status = 'pending'
                AND (
                    (o.expires_at IS NOT NULL AND o.expires_at < NOW())
                    OR t.depart_time < NOW()
                )
            )
            OR (
                o.status = 'approved'
                AND o.expires_at IS NOT NULL
                AND o.expires_at < NOW()
            )
            FOR UPDATE
        ")->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($expired)) {
            $placeholders = implode(',', array_fill(0, count($expired), '?'));

            // Hủy đơn
            $pdo->prepare("
                UPDATE `Order`
                SET status = 'cancelled'
                WHERE order_id IN ($placeholders)
            ")->execute($expired);

            // Giải phóng ghế (is_active = NULL giống flow cancel thủ công)
            $pdo->prepare("
                UPDATE Seat
                SET is_active = NULL
                WHERE order_id IN ($placeholders)
            ")->execute($expired);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // Không crash trang — chỉ bỏ qua lỗi cleanup
        error_log('[auto_cancel] ' . $e->getMessage());
    }
}

auto_cancel_expired_orders($pdo);
