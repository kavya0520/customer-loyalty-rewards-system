-- =====================================================================
-- KiddoRewards - clean demo database (structure + products + rewards + 2 demo accounts)
-- Safe to publish: contains no real customers, QR codes or transactions.
-- Import with phpMyAdmin (Import tab) or:  mysql -u root < database/schema.sql
-- =====================================================================
CREATE DATABASE IF NOT EXISTS `customer_loyalty_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `customer_loyalty_db`;

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 28, 2026 at 05:17 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `customer_loyalty_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `child_profiles`
--

CREATE TABLE `child_profiles` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `age_group` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `point_transactions`
--

CREATE TABLE `point_transactions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` enum('earned','redeemed','adjustment') NOT NULL,
  `points` int(11) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `qr_code_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `age_group` varchar(50) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) DEFAULT 0.00,
  `points_per_product` int(11) NOT NULL DEFAULT 10,
  `image` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `safety_info` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `category`, `age_group`, `description`, `price`, `points_per_product`, `image`, `is_active`, `created_at`, `safety_info`) VALUES
(1, 'Radio Controller car [Orange]', 'Remote Control Toys', '5-10 years', 'An RC (radio-controlled) car is a miniature vehicle controlled remotely via a radio transmitter.', 500.00, 30, 'https://www.shutterstock.com/image-photo/remote-controlled-toy-car-game-260nw-2459100459.jpg', 1, '2026-11-22 14:02:54', 'Safe RC car play depends on choosing age-appropriate models, handling batteries properly, and driving in safe environments'),
(2, 'Remote Control Car - Red', 'Remote Control Toys', '6-12 years', 'Rechargeable remote control racing car.', 699.00, 40, 'uploads/products/dd3a601d2103e48bbdc9f48a129fbab2.png', 1, '2026-11-28 13:38:27', 'Use under adult supervision.'),
(3, 'Kids Building Blocks', 'Educational Toys', '3-8 years', 'Colorful building blocks for creative play.', 399.00, 25, 'uploads/products/877a4cb0994b0ecee6a97649e28e895a.png', 1, '2026-11-28 13:38:27', 'Contains small parts. Not suitable for children under 3.'),
(4, 'Teddy Bear', 'Dolls & Accessories', '3-8 years', 'Soft and cuddly teddy bear.', 299.00, 20, 'uploads/products/e64e7ad6e77541fe612cec5c7fa5721c.jpg', 1, '2026-11-28 13:38:27', 'Keep away from fire.'),
(5, 'Kids Art and Craft Kit', 'Art & Creativity', '6-12 years', 'Creative drawing and painting kit.', 499.00, 30, 'uploads/products/6a67c417a00c6b12b04e7ef947ed9e1e.webp', 1, '2026-11-28 13:38:27', 'Use art materials under adult supervision.'),
(6, 'Mini Puzzle Game', 'Building Toys', '5-10 years', 'Fun brain development puzzle game.', 199.00, 15, 'uploads/products/6cbab2ab096f10376613a1365762ce7a.jpg', 1, '2026-11-28 13:38:27', 'Contains small parts.'),
(7, 'Kids Basketball', 'Outdoor Toys', '6-12 years', 'Lightweight basketball for children.', 349.00, 22, 'uploads/products/6ca3ba30ee88ef135755ad11e7e608cc.jpg', 1, '2026-11-28 13:38:27', 'Use in a safe playing area.'),
(8, 'Toy Train Set', 'Building Toys', '5-10 years', 'Colorful toy train with tracks.', 599.00, 35, 'uploads/products/ced573a0adfd5b771c658eada96fec73.webp', 1, '2026-11-28 13:38:27', 'Use under adult supervision.'),
(9, 'Kids Musical Keyboard', 'Educational Toys', '6-12 years', 'Beginner electronic musical keyboard.', 899.00, 50, 'uploads/products/3606329b7caa3547d3cc003164bb8700.webp', 1, '2026-11-28 13:38:27', 'Use with the recommended power supply.');

-- --------------------------------------------------------

--
-- Table structure for table `qr_codes`
--

CREATE TABLE `qr_codes` (
  `id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_number` varchar(100) DEFAULT NULL,
  `status` enum('unused','redeemed') DEFAULT 'unused',
  `redeemed_by` int(11) DEFAULT NULL,
  `redeemed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `redemptions`
--

CREATE TABLE `redemptions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `reward_id` int(11) NOT NULL,
  `points_used` int(11) NOT NULL,
  `redemption_code` varchar(100) NOT NULL,
  `status` enum('pending','fulfilled','cancelled') DEFAULT 'pending',
  `redeemed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `rewards`
--

CREATE TABLE `rewards` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `points_required` int(11) NOT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `image` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rewards`
--

INSERT INTO `rewards` (`id`, `name`, `description`, `points_required`, `stock`, `image`, `is_active`, `created_at`) VALUES
(1, 'Building Blocks Set', 'Colorful educational building blocks for kids.', 100, 19, 'assets/images/rewards/kids building blocks.png', 1, '2026-11-28 13:35:47'),
(2, 'Teddy Bear', 'Soft and cuddly teddy bear.', 150, 15, 'assets/images/rewards/teddy bear.jpeg', 1, '2026-11-28 13:35:47'),
(3, 'Kids Art Kit', 'Creative art kit with colors, brushes and drawing supplies.', 200, 10, 'assets/images/rewards/kids art and craft kit.webp', 1, '2026-11-28 13:35:47'),
(4, 'Remote Control Car', 'Exciting remote control toy car for kids.', 500, 5, 'assets/images/rewards/remote controll car.png', 1, '2026-11-28 13:35:47');

-- --------------------------------------------------------

--
-- Table structure for table `scan_logs`
--

CREATE TABLE `scan_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `qr_code_id` int(11) DEFAULT NULL,
  `status` enum('success','failed') NOT NULL,
  `message` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `scanned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','customer') DEFAULT 'customer',
  `points_balance` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



--
-- Demo accounts (NOT real people). Change these passwords before any real use.
--   Admin:    admin@kiddorewards.com / Admin@12345
--   Customer: demo@kiddorewards.com  / Customer@12345
--
INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password`, `role`, `points_balance`, `is_active`, `created_at`) VALUES
(1, 'Demo Admin', 'admin@kiddorewards.com', NULL, '$2y$10$3ArUnpQZJVcAC2zM39hGEuyo9yGt79xYATlaRYEy48SPLdv.SE2bO', 'admin', 0, 1, '2026-01-01 09:00:00'),
(2, 'Demo Customer', 'demo@kiddorewards.com', NULL, '$2y$10$FCt99VE.oxQltCk0ei1OResHoQCb0l2XDVJRHGojmN7omEqAtqBQ2', 'customer', 0, 1, '2026-01-01 09:05:00');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `child_profiles`
--
ALTER TABLE `child_profiles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Indexes for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `qr_code_id` (`qr_code_id`),
  ADD KEY `idx_transactions_user` (`user_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `qr_codes`
--
ALTER TABLE `qr_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `redeemed_by` (`redeemed_by`),
  ADD KEY `idx_qr_status` (`status`);

--
-- Indexes for table `redemptions`
--
ALTER TABLE `redemptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `redemption_code` (`redemption_code`),
  ADD KEY `reward_id` (`reward_id`),
  ADD KEY `idx_redemptions_user` (`user_id`);

--
-- Indexes for table `rewards`
--
ALTER TABLE `rewards`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `scan_logs`
--
ALTER TABLE `scan_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `qr_code_id` (`qr_code_id`),
  ADD KEY `idx_scan_time` (`scanned_at`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `child_profiles`
--
ALTER TABLE `child_profiles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `point_transactions`
--
ALTER TABLE `point_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `qr_codes`
--
ALTER TABLE `qr_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `redemptions`
--
ALTER TABLE `redemptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `rewards`
--
ALTER TABLE `rewards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `scan_logs`
--
ALTER TABLE `scan_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `child_profiles`
--
ALTER TABLE `child_profiles`
  ADD CONSTRAINT `child_profiles_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD CONSTRAINT `point_transactions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `point_transactions_ibfk_2` FOREIGN KEY (`qr_code_id`) REFERENCES `qr_codes` (`id`);

--
-- Constraints for table `qr_codes`
--
ALTER TABLE `qr_codes`
  ADD CONSTRAINT `qr_codes_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  ADD CONSTRAINT `qr_codes_ibfk_2` FOREIGN KEY (`redeemed_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `redemptions`
--
ALTER TABLE `redemptions`
  ADD CONSTRAINT `redemptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `redemptions_ibfk_2` FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`);

--
-- Constraints for table `scan_logs`
--
ALTER TABLE `scan_logs`
  ADD CONSTRAINT `scan_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `scan_logs_ibfk_2` FOREIGN KEY (`qr_code_id`) REFERENCES `qr_codes` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
