-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 07:08 AM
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
-- Table structure for table `salesanalyticssummary`
--

CREATE TABLE `salesanalyticssummary` (
  `analytics_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `period_date` date NOT NULL,
  `branch_name` varchar(100) NOT NULL,
  `total_revenue` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_orders` int(11) NOT NULL DEFAULT 0,
  `average_order_value` decimal(10,2) NOT NULL DEFAULT 0.00,
  `low_stock_alert_count` int(11) NOT NULL DEFAULT 0,
  `top_selling_product` varchar(120) DEFAULT NULL,
  `export_format` enum('CSV','PDF','XLSX','None') NOT NULL DEFAULT 'None',
  `generated_at` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `salesanalyticssummary`
--

INSERT INTO `salesanalyticssummary` (`analytics_id`, `staff_id`, `period_date`, `branch_name`, `total_revenue`, `total_orders`, `average_order_value`, `low_stock_alert_count`, `top_selling_product`, `export_format`, `generated_at`) VALUES
(1, 1, '2026-12-02', 'Telipok Branch', 1420.50, 38, 37.38, 2, 'Kaya Fish Waffle', 'CSV', '2026-12-04 14:03:16');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `salesanalyticssummary`
--
ALTER TABLE `salesanalyticssummary`
  ADD PRIMARY KEY (`analytics_id`),
  ADD UNIQUE KEY `uq_analytics_branch_period` (`branch_name`,`period_date`),
  ADD KEY `fk_analytics_staff` (`staff_id`),
  ADD KEY `idx_analytics_period_date` (`period_date`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `salesanalyticssummary`
--
ALTER TABLE `salesanalyticssummary`
  MODIFY `analytics_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `salesanalyticssummary`
--
ALTER TABLE `salesanalyticssummary`
  ADD CONSTRAINT `fk_analytics_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`staff_id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
