-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 07:10 AM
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
-- Table structure for table `wastagelog`
--

CREATE TABLE `wastagelog` (
  `wastage_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `wastage_qty` decimal(10,2) NOT NULL,
  `wastage_type` enum('Expired','Spoiled','Damaged','Spillage') NOT NULL,
  `wastage_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reason` varchar(255) DEFAULT NULL,
  `logged_date` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `wastagelog`
--

INSERT INTO `wastagelog` (`wastage_id`, `inventory_id`, `staff_id`, `order_id`, `wastage_qty`, `wastage_type`, `wastage_cost`, `reason`, `logged_date`) VALUES
(1, 5, 2, NULL, 1.50, 'Spoiled', 11.25, 'Left out of the chiller overnight', '2026-11-30 18:15:00'),
(2, 2, 3, NULL, 2.00, 'Expired', 25.00, 'Stored beyond expiry date in back chiller', '2026-11-29 14:40:00');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `wastagelog`
--
ALTER TABLE `wastagelog`
  ADD PRIMARY KEY (`wastage_id`),
  ADD KEY `fk_wastage_inventory` (`inventory_id`),
  ADD KEY `fk_wastage_staff` (`staff_id`),
  ADD KEY `fk_wastage_order` (`order_id`),
  ADD KEY `idx_wastage_logged_date` (`logged_date`),
  ADD KEY `idx_wastage_type` (`wastage_type`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `wastagelog`
--
ALTER TABLE `wastagelog`
  MODIFY `wastage_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `wastagelog`
--
ALTER TABLE `wastagelog`
  ADD CONSTRAINT `fk_wastage_inventory` FOREIGN KEY (`inventory_id`) REFERENCES `inventory` (`inventory_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_wastage_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_wastage_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`staff_id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
