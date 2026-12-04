-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 07:07 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `golden_fish_pos`
--

-- --------------------------------------------------------

--
-- Table structure for table `inventory`
--

CREATE TABLE `inventory` (
  `inventory_id` int(11) NOT NULL,
  `ingredient_name` varchar(120) NOT NULL,
  `category` varchar(60) NOT NULL,
  `branch_name` varchar(100) NOT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 0.00,
  `unit` varchar(20) NOT NULL,
  `reorder_level` decimal(10,2) NOT NULL DEFAULT 0.00,
  `alert_status` enum('Normal','Low Stock','Out of Stock') NOT NULL DEFAULT 'Normal',
  `last_updated` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `expiry_date` date DEFAULT NULL,
  `batch_code` varchar(40) DEFAULT NULL,
  `unit_cost` decimal(10,2) NOT NULL DEFAULT 0.00
) ;

--
-- Dumping data for table `inventory`
--

INSERT INTO `inventory` (`inventory_id`, `ingredient_name`, `category`, `branch_name`, `quantity`, `unit`, `reorder_level`, `alert_status`, `last_updated`, `expiry_date`, `batch_code`, `unit_cost`) VALUES
(1, 'Waffle Batter Mix', 'Batter & Mix', 'Telipok Branch', 85.00, 'kg', 40.00, 'Normal', '2026-12-04 14:03:16', '2027-02-15', 'GF-BM-024', 6.80),
(2, 'Kaya Jam', 'Fillings & Spreads', 'Telipok Branch', 18.00, 'kg', 12.00, 'Normal', '2026-12-04 14:03:16', '2026-12-12', 'GF-FS-024', 12.50),
(3, 'Chocolate Spread', 'Fillings & Spreads', 'Telipok Branch', 9.00, 'kg', 12.00, 'Low Stock', '2026-12-04 14:03:16', '2027-01-08', 'GF-FS-099', 16.00),
(4, 'Matcha Filling', 'Fillings & Spreads', 'Telipok Branch', 0.00, 'kg', 4.00, 'Out of Stock', '2026-12-04 14:03:16', '2027-01-20', 'GF-FS-112', 38.00),
(5, 'Sweet Corn Kernels', 'Toppings & Fresh', 'Telipok Branch', 30.00, 'kg', 15.00, 'Normal', '2026-12-04 14:03:16', '2026-12-05', 'GF-TF-052', 7.50),
(6, 'Paper Bags', 'Packaging', 'Telipok Branch', 450.00, 'units', 100.00, 'Normal', '2026-12-04 14:03:16', NULL, 'GF-PA-152', 0.12);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`inventory_id`),
  ADD KEY `idx_inv_branch_category` (`branch_name`,`category`),
  ADD KEY `idx_inv_alert_status` (`alert_status`),
  ADD KEY `idx_inv_expiry_date` (`expiry_date`),
  ADD KEY `idx_inv_batch_code` (`batch_code`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `inventory`
--
ALTER TABLE `inventory`
  MODIFY `inventory_id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
