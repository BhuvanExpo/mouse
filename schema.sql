-- Database Schema for Mouse. (Student Peer Network)
-- Run this SQL in your MySQL / MariaDB database (e.g. via phpMyAdmin or CLI)

CREATE DATABASE IF NOT EXISTS `mouse_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `mouse_db`;

-- 1. Users Table (with 4-Digit PIN & Remember-Me Token)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `whatsapp_number` VARCHAR(15) NOT NULL,
    `pin_hash` VARCHAR(255) NULL,
    `remember_token` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_whatsapp` (`whatsapp_number`),
    INDEX `idx_users_remember` (`remember_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Orders Table (with Reference, Delivery URLs, and Concurrency Locks)
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_reference` VARCHAR(50) UNIQUE NOT NULL,
    `user_id` INT NOT NULL,
    `category` ENUM('hardware', 'software') NOT NULL DEFAULT 'software',
    `service_title` VARCHAR(255) NOT NULL,
    `page_count` INT NULL DEFAULT NULL,
    `deadline` DATETIME NOT NULL,
    `file_path` VARCHAR(255) NULL,
    `output_file_url` VARCHAR(255) NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `currency` VARCHAR(5) DEFAULT 'INR',
    `payment_status` ENUM('pending', 'paid', 'failed') DEFAULT 'pending',
    `razorpay_order_id` VARCHAR(100) NULL,
    `razorpay_payment_id` VARCHAR(100) NULL,
    `job_status` ENUM('received', 'in_progress', 'completed') DEFAULT 'received',
    `assigned_member` VARCHAR(100) NULL,
    `telegram_message_id` VARCHAR(50) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Rate Limiting & Brute-Force Protection Table (H-2, H-3)
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `identifier` VARCHAR(100) NOT NULL,
    `attempt_type` VARCHAR(50) NOT NULL,
    `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ident_type_time` (`identifier`, `attempt_type`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Performance Indexes
CREATE INDEX `idx_orders_ref` ON `orders` (`order_reference`);
CREATE INDEX `idx_orders_payment_job` ON `orders` (`payment_status`, `job_status`);
CREATE INDEX `idx_orders_user` ON `orders` (`user_id`);
