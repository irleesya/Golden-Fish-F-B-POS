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
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `staff_id` int(11) NOT NULL,
  `staff_code` varchar(20) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `ic_number` varchar(20) NOT NULL,
  `phone_num` varchar(20) NOT NULL,
  `email` varchar(120) DEFAULT NULL,
  `branch_code` varchar(20) NOT NULL,
  `branch_name` varchar(100) NOT NULL,
  `role` varchar(50) NOT NULL,
  `access_level` varchar(30) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `hire_date` date NOT NULL,
  `account_status` enum('Active','Inactive','Suspended') NOT NULL DEFAULT 'Active',
  `last_login` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`staff_id`, `staff_code`, `full_name`, `username`, `ic_number`, `phone_num`, `email`, `branch_code`, `branch_name`, `role`, `access_level`, `password_hash`, `hire_date`, `account_status`, `last_login`) VALUES
(1, 'STF-001', 'Eddie Tang Yong Kong', 'eddie.mgr', '050101-12-5551', '012-8001001', 'eddie@goldenfish.my', 'BR-TLP', 'Telipok Branch', 'Manager', 'ADMIN', '$2y$10$demo_hash_replace_in_prod_01', '2025-01-10', 'Active', NULL),
(2, 'STF-002', 'Irleesya Erza', 'irleesya.cs', '071215-12-5552', '012-8001002', 'irleesya@goldenfish.my', 'BR-TLP', 'Telipok Branch', 'Cashier', 'STAFF', '$2y$10$demo_hash_replace_in_prod_02', '2025-03-01', 'Active', NULL),
(3, 'STF-003', 'Au Ka Chuin', 'au.cs', '060404-12-5553', '012-8001003', 'au@goldenfish.my', 'BR-TLP', 'Telipok Branch', 'Cashier', 'STAFF', '$2y$10$demo_hash_replace_in_prod_03', '2025-03-15', 'Active', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`staff_id`),
  ADD UNIQUE KEY `staff_code` (`staff_code`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `ic_number` (`ic_number`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `staff_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
