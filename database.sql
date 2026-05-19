-- Database: busticket
-- Schema chinh chi gom 6 bang: Location, Customer, Trip, `Order`, Seat, Settings.

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

CREATE DATABASE IF NOT EXISTS busticket
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE busticket;

CREATE TABLE `Location` (
  `loca_id` int(11) NOT NULL AUTO_INCREMENT,
  `province` varchar(100) NOT NULL,
  `station` varchar(255) NOT NULL,
  PRIMARY KEY (`loca_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Customer` (
  `cus_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `phoneNum` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`cus_id`),
  KEY `idx_customer_phone` (`phoneNum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Trip` (
  `trip_id` int(11) NOT NULL AUTO_INCREMENT,
  `depart_addr` int(11) NOT NULL,
  `arrive_addr` int(11) NOT NULL,
  `type` varchar(50) NOT NULL,
  `price` int(11) NOT NULL,
  `depart_time` datetime NOT NULL,
  `arr_time` datetime NOT NULL,
  `total_seat` int(11) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'scheduled' COMMENT 'scheduled, ongoing, completed, cancelled',
  `is_template` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`trip_id`),
  KEY `idx_trip_depart_addr` (`depart_addr`),
  KEY `idx_trip_arrive_addr` (`arrive_addr`),
  KEY `idx_trip_depart_time` (`depart_time`),
  KEY `idx_trip_public_search` (`depart_addr`, `arrive_addr`, `status`, `is_template`, `depart_time`),
  CONSTRAINT `fk_trip_depart` FOREIGN KEY (`depart_addr`) REFERENCES `Location`(`loca_id`),
  CONSTRAINT `fk_trip_arrive` FOREIGN KEY (`arrive_addr`) REFERENCES `Location`(`loca_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Order` (
  `order_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_code` varchar(50) NOT NULL,
  `cus_id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `total` int(11) NOT NULL,
  `booking_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'pending',
  `payment_method` varchar(50) NOT NULL DEFAULT 'cash',
  `pickup_type` varchar(50) NOT NULL DEFAULT 'station',
  `pickup_address` varchar(255) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uniq_order_ticket_code` (`ticket_code`),
  KEY `idx_order_customer` (`cus_id`),
  KEY `idx_order_trip` (`trip_id`),
  KEY `idx_order_status` (`status`),
  KEY `idx_order_booking_date` (`booking_date`),
  KEY `idx_order_paid_at` (`paid_at`),
  KEY `idx_order_status_booking_date` (`status`, `booking_date`),
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`cus_id`) REFERENCES `Customer`(`cus_id`),
  CONSTRAINT `fk_order_trip` FOREIGN KEY (`trip_id`) REFERENCES `Trip`(`trip_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Seat` (
  `seat_id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `seat_code` varchar(10) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`seat_id`),
  KEY `idx_seat_order` (`order_id`),
  KEY `idx_seat_trip` (`trip_id`),
  KEY `idx_seat_code` (`seat_code`),
  KEY `idx_seat_trip_active` (`trip_id`, `is_active`, `seat_code`),
  UNIQUE KEY `uniq_active_trip_seat` (`trip_id`, `seat_code`, `is_active`),
  CONSTRAINT `fk_seat_order` FOREIGN KEY (`order_id`) REFERENCES `Order`(`order_id`),
  CONSTRAINT `fk_seat_trip` FOREIGN KEY (`trip_id`) REFERENCES `Trip`(`trip_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `Location` (`province`, `station`) VALUES
('TP. Ho Chi Minh', 'Ben xe Mien Dong'),
('Lam Dong', 'Ben xe Da Lat'),
('Khanh Hoa', 'Ben xe Nha Trang'),
('Binh Thuan', 'Ben xe Phan Thiet'),
('Ba Ria - Vung Tau', 'Ben xe Vung Tau'),
('Ha Noi', 'Ben xe My Dinh'),
('Lao Cai', 'Ben xe Sapa');

INSERT INTO `Trip` (`depart_addr`, `arrive_addr`, `type`, `price`, `depart_time`, `arr_time`, `total_seat`, `status`, `is_template`) VALUES
(1, 2, 'Limousine 22 phong', 350000, DATE_ADD(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 1 DAY) + INTERVAL 6 HOUR, 22, 'scheduled', 0),
(1, 2, 'Giuong nam 40 cho', 250000, DATE_ADD(NOW(), INTERVAL 1 DAY) + INTERVAL 2 HOUR, DATE_ADD(NOW(), INTERVAL 1 DAY) + INTERVAL 8 HOUR, 40, 'scheduled', 0),
(6, 7, 'Limousine 9 cho', 400000, DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 2 DAY) + INTERVAL 5 HOUR, 9, 'scheduled', 0),
(1, 5, 'Ghe ngoi 29 cho', 150000, NOW() + INTERVAL 2 HOUR, NOW() + INTERVAL 4 HOUR, 29, 'scheduled', 0),
(1, 2, 'Giuong nam 40 cho', 250000, '1970-01-01 07:00:00', '1970-01-01 13:00:00', 40, 'scheduled', 1);

INSERT INTO `Customer` (`name`, `phoneNum`, `email`) VALUES
('Nguyen Van An', '0901234567', 'an@example.com'),
('Tran Thi Binh', '0912345678', 'binh@example.com');

INSERT INTO `Order` (`ticket_code`, `cus_id`, `trip_id`, `total`, `status`, `payment_method`) VALUES
('TS-1001', 1, 1, 700000, 'confirmed', 'cash'),
('TS-1002', 2, 1, 350000, 'pending', 'transfer');

INSERT INTO `Seat` (`order_id`, `trip_id`, `seat_code`, `is_active`) VALUES
(1, 1, 'A01', 1),
(1, 1, 'A02', 1),
(2, 1, 'A03', 1);

INSERT INTO `Settings` (`setting_key`, `setting_value`) VALUES
('contact_address', '123 Dien Bien Phu, Binh Thanh, TP.HCM'),
('contact_phone', '0987654321'),
('contact_email', 'contact@transspeed.vn'),
('contact_map', ''),
('contact_zalo', 'https://zalo.me/0987654321'),
('contact_facebook', 'https://facebook.com/transspeed');
