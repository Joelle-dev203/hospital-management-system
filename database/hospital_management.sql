-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 07:29 PM
-- Server version: 8.0.27
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hospital_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('super_admin','admin') DEFAULT 'admin',
  `status` enum('active','inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `password_hash`, `full_name`, `role`, `status`) VALUES
(1, 'admin', 'admin123', 'System Administrator', 'super_admin', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `appointment_id` int NOT NULL,
  `appointment_unique_id` varchar(20) NOT NULL,
  `patient_id` int NOT NULL,
  `doctor_id` int DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `duration` int DEFAULT '30' COMMENT 'in minutes',
  `reason` text NOT NULL,
  `symptoms` text,
  `status` enum('pending','scheduled','checked_in','completed','cancelled','no_show') DEFAULT 'pending',
  `cancellation_reason` text,
  `notes` text,
  `created_by` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`appointment_id`, `appointment_unique_id`, `patient_id`, `doctor_id`, `appointment_date`, `appointment_time`, `duration`, `reason`, `symptoms`, `status`, `cancellation_reason`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'A-20260306-7540', 1, 1, '2026-03-06', '18:56:10', 30, 'respiratory difficulties', NULL, 'checked_in', NULL, NULL, 'joelle tchoffo', '2026-03-06 18:56:10', NULL),
(3, 'A-20260317-1239', 4, 1, '2026-03-17', '10:00:00', 30, 'fever', NULL, 'checked_in', NULL, NULL, NULL, '2026-03-17 16:02:07', '2026-03-17 16:58:14'),
(4, 'A-20260317-9194', 5, 1, '2026-03-17', '13:00:00', 30, 'follow up', NULL, 'checked_in', NULL, NULL, NULL, '2026-03-17 17:05:17', '2026-03-17 18:38:23');

-- --------------------------------------------------------

--
-- Table structure for table `billing`
--

CREATE TABLE `billing` (
  `invoice_id` int NOT NULL,
  `invoice_unique_id` varchar(20) NOT NULL,
  `patient_id` int NOT NULL,
  `appointment_id` int DEFAULT NULL,
  `invoice_date` date NOT NULL,
  `due_date` date NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `tax_rate` decimal(5,2) DEFAULT '0.00',
  `tax_amount` decimal(10,2) DEFAULT '0.00',
  `discount_amount` decimal(10,2) DEFAULT '0.00',
  `total_amount` decimal(10,2) NOT NULL,
  `insurance_coverage` decimal(10,2) DEFAULT '0.00',
  `amount_paid` decimal(10,2) DEFAULT '0.00',
  `outstanding_balance` decimal(10,2) GENERATED ALWAYS AS (((`total_amount` - `insurance_coverage`) - `amount_paid`)) STORED,
  `payment_status` enum('paid','partial','pending','overdue') DEFAULT 'pending',
  `payment_method` enum('cash','card','mobile_money','bank_transfer','insurance','cheque') DEFAULT NULL,
  `payment_date` datetime DEFAULT NULL,
  `notes` text,
  `created_by` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `billing_items`
--

CREATE TABLE `billing_items` (
  `item_id` int NOT NULL,
  `invoice_id` int NOT NULL,
  `description` varchar(200) NOT NULL,
  `quantity` int DEFAULT '1',
  `unit_price` decimal(10,2) NOT NULL,
  `total_price` decimal(10,2) GENERATED ALWAYS AS ((`quantity` * `unit_price`)) STORED,
  `item_type` enum('consultation','lab_test','medication','procedure','room_charge','other') DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `department_code` varchar(20) NOT NULL,
  `location` varchar(100) DEFAULT NULL,
  `extension` varchar(20) DEFAULT NULL,
  `total_beds` int DEFAULT '0',
  `available_beds` int DEFAULT '0',
  `description` text,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `head_of_department` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`department_id`, `department_name`, `department_code`, `location`, `extension`, `total_beds`, `available_beds`, `description`, `status`, `created_at`, `head_of_department`) VALUES
(1, 'Cardiology', 'CARD17', '3rd floor', '1234', 0, 0, 'For all problems related to the heart', 'active', '2026-03-05 18:58:51', NULL),
(2, 'Generalist', 'GENE31', '2nd floor', '1234', 0, 0, '', 'active', '2026-03-06 18:15:52', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `departments_backup`
--

CREATE TABLE `departments_backup` (
  `department_id` int NOT NULL DEFAULT '0',
  `department_name` varchar(100) NOT NULL,
  `department_code` varchar(20) NOT NULL,
  `location` varchar(100) DEFAULT NULL,
  `extension` varchar(20) DEFAULT NULL,
  `total_beds` int DEFAULT '0',
  `available_beds` int DEFAULT '0',
  `description` text,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `head_of_department` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `departments_backup`
--

INSERT INTO `departments_backup` (`department_id`, `department_name`, `department_code`, `location`, `extension`, `total_beds`, `available_beds`, `description`, `status`, `created_at`, `head_of_department`) VALUES
(1, 'Cardiology', 'CARD17', '3rd floor', '1234', 0, 0, 'For all problems related to the heart', 'active', '2026-03-05 18:58:51', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `doctors`
--

CREATE TABLE `doctors` (
  `doctor_id` int NOT NULL,
  `doctor_unique_id` varchar(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `specialization` varchar(100) NOT NULL,
  `department_id` int DEFAULT NULL,
  `qualification` varchar(200) DEFAULT NULL,
  `experience_years` int DEFAULT NULL,
  `license_number` varchar(50) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) NOT NULL,
  `address` text,
  `consultation_fee` decimal(10,2) DEFAULT NULL,
  `schedule` text,
  `available_days` varchar(100) DEFAULT NULL,
  `available_time_start` time DEFAULT NULL,
  `available_time_end` time DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `status` enum('active','onleave','inactive') DEFAULT 'active',
  `notes` text,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `doctors`
--

INSERT INTO `doctors` (`doctor_id`, `doctor_unique_id`, `first_name`, `last_name`, `specialization`, `department_id`, `qualification`, `experience_years`, `license_number`, `phone`, `email`, `address`, `consultation_fee`, `schedule`, `available_days`, `available_time_start`, `available_time_end`, `joining_date`, `status`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'D-12330', 'Fotso', 'victor', 'cardiology', 1, NULL, NULL, 'LIC-32772', '6523284278', 'victor@gmail.com', NULL, NULL, NULL, NULL, NULL, NULL, '2026-03-06', 'active', NULL, '2026-03-06 16:20:28', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `lab_tests`
--

CREATE TABLE `lab_tests` (
  `test_id` int NOT NULL,
  `test_unique_id` varchar(20) NOT NULL,
  `patient_id` int NOT NULL,
  `doctor_id` int NOT NULL,
  `test_name` varchar(100) NOT NULL,
  `test_type` varchar(50) DEFAULT NULL,
  `priority` enum('routine','urgent','stat') DEFAULT 'routine',
  `requested_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `collection_date` datetime DEFAULT NULL,
  `result_date` datetime DEFAULT NULL,
  `result_value` text,
  `normal_range` varchar(100) DEFAULT NULL,
  `units` varchar(20) DEFAULT NULL,
  `status` enum('pending','in_progress','completed','cancelled') DEFAULT 'pending',
  `notes` text,
  `performed_by` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `lab_tests`
--

INSERT INTO `lab_tests` (`test_id`, `test_unique_id`, `patient_id`, `doctor_id`, `test_name`, `test_type`, `priority`, `requested_date`, `collection_date`, `result_date`, `result_value`, `normal_range`, `units`, `status`, `notes`, `performed_by`, `created_at`) VALUES
(1, 'LAB-1001', 3, 1, 'Complete Blood Count', 'Hematology', 'routine', '2026-03-16 20:16:32', NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, '2026-03-18 20:16:32'),
(2, 'LAB-1002', 3, 1, 'Malaria Rapid Test', 'Parasitology', 'urgent', '2026-03-17 20:16:32', NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, '2026-03-18 20:16:32'),
(3, 'LAB-1003', 3, 1, 'Blood Glucose', 'Biochemistry', 'stat', '2026-03-18 20:16:32', NULL, NULL, NULL, NULL, NULL, 'in_progress', NULL, NULL, '2026-03-18 20:16:32'),
(4, 'LAB-1004', 3, 1, 'Urinalysis', 'Clinical Pathology', 'routine', '2026-03-13 20:16:32', NULL, NULL, NULL, NULL, NULL, 'completed', NULL, NULL, '2026-03-18 20:16:32'),
(5, 'LAB-1005', 3, 1, 'Lipid Profile', 'Biochemistry', 'routine', '2026-03-15 20:16:32', NULL, NULL, NULL, NULL, NULL, 'completed', NULL, NULL, '2026-03-18 20:16:32'),
(6, 'LAB-20260318-7350', 4, 1, 'Complete blood count', 'Hematology', 'stat', '2026-03-18 20:27:14', NULL, NULL, NULL, NULL, NULL, 'pending', '', NULL, '2026-03-18 20:27:14');

-- --------------------------------------------------------

--
-- Table structure for table `medical_records`
--

CREATE TABLE `medical_records` (
  `record_id` int NOT NULL,
  `patient_id` int NOT NULL,
  `doctor_id` int NOT NULL,
  `appointment_id` int DEFAULT NULL,
  `record_date` date NOT NULL,
  `diagnosis` text NOT NULL,
  `symptoms` text,
  `notes` text,
  `attachments` varchar(255) DEFAULT NULL,
  `is_private` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `patient_id` int NOT NULL,
  `patient_unique_id` varchar(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `date_of_birth` date NOT NULL,
  `gender` enum('M','F','O') NOT NULL,
  `marital_status` enum('single','married','divorced','widowed') DEFAULT 'single',
  `occupation` varchar(100) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `alternate_phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `address` text,
  `city` varchar(50) DEFAULT NULL,
  `region` varchar(50) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `emergency_contact_name` varchar(100) DEFAULT NULL,
  `emergency_contact_relation` varchar(50) DEFAULT NULL,
  `emergency_contact_phone` varchar(20) DEFAULT NULL,
  `blood_type` enum('A+','A-','B+','B-','AB+','AB-','O+','O-') DEFAULT NULL,
  `allergies` text,
  `insurance_provider` varchar(100) DEFAULT NULL,
  `insurance_policy_number` varchar(50) DEFAULT NULL,
  `insurance_coverage` varchar(50) DEFAULT NULL,
  `insurance_expiry` date DEFAULT NULL,
  `registration_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `registered_by` varchar(50) DEFAULT NULL,
  `status` enum('active','inactive','deceased') DEFAULT 'active',
  `notes` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `patients`
--

INSERT INTO `patients` (`patient_id`, `patient_unique_id`, `first_name`, `last_name`, `date_of_birth`, `gender`, `marital_status`, `occupation`, `phone`, `alternate_phone`, `email`, `password_hash`, `address`, `city`, `region`, `postal_code`, `emergency_contact_name`, `emergency_contact_relation`, `emergency_contact_phone`, `blood_type`, `allergies`, `insurance_provider`, `insurance_policy_number`, `insurance_coverage`, `insurance_expiry`, `registration_date`, `registered_by`, `status`, `notes`) VALUES
(1, 'P-59977', 'joelle', 'tchoffo', '2026-03-04', 'F', 'single', NULL, '6776465453', NULL, 'joelletchoffo@gmail.com', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'joelle', NULL, NULL, '2026-03-05 17:44:55', NULL, 'active', NULL),
(2, 'P-55304', 'Tchoffo', 'Ruan', '2018-07-07', 'M', 'single', 'student', '674040593', '683104080', 'ruan@gmail.com', NULL, 'bonaberi', 'Douala', 'west', '23561', 'carine', 'mother', '671163218', NULL, NULL, NULL, NULL, NULL, NULL, '2026-03-06 17:28:01', 'joelle tchoffo', 'active', ''),
(3, 'P-05676', 'john', 'nkeh', '2005-06-04', 'M', 'single', 'student', '63256363', '632534647', 'nkeh@gmail.com', NULL, 'bonaberi', 'Douala', 'west', '23561', 'Esther', 'sister', '638723412', NULL, NULL, NULL, NULL, NULL, NULL, '2026-03-06 18:34:32', 'joelle tchoffo', 'active', ''),
(4, 'P-69B946C8364A5', 'Ningha', 'Nike', '2004-03-07', 'M', 'single', 'student', '674040594', NULL, 'nike@gmail.com', '$2y$10$/IuIuMTc5xRYxb2ayfL3FerMZ4AzmxKAKVefLXD1i5s0E29rs4kAa', 'Bonaberi', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-03-17 13:19:20', NULL, 'active', NULL),
(5, 'P-69B97B8C43C0B', 'Ngon', 'Constantine', '1987-05-22', 'M', 'single', 'Teacher', '674937217', NULL, 'ngon@gmail.com', '$2y$10$YWvzON1Wkj6F/xRL7yz6QeeTcGzahkEl4AhR4f6LJ4w5WnptR0g3e', 'Bepanda', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-03-17 17:04:28', NULL, 'active', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `prescriptions`
--

CREATE TABLE `prescriptions` (
  `prescription_id` int NOT NULL,
  `prescription_unique_id` varchar(20) NOT NULL,
  `appointment_id` int DEFAULT NULL,
  `patient_id` int NOT NULL,
  `doctor_id` int NOT NULL,
  `medication_name` varchar(100) NOT NULL,
  `strength` varchar(50) DEFAULT NULL,
  `form` enum('tablet','capsule','liquid','injection','cream','inhaler','drops') DEFAULT NULL,
  `dosage` varchar(100) NOT NULL,
  `frequency` varchar(100) DEFAULT NULL,
  `duration` varchar(50) DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `refills` int DEFAULT '0',
  `instructions` text,
  `prescribed_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `status` enum('active','completed','cancelled') DEFAULT 'active',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `prescriptions`
--

INSERT INTO `prescriptions` (`prescription_id`, `prescription_unique_id`, `appointment_id`, `patient_id`, `doctor_id`, `medication_name`, `strength`, `form`, `dosage`, `frequency`, `duration`, `quantity`, `refills`, `instructions`, `prescribed_date`, `expiry_date`, `status`, `created_at`, `updated_at`) VALUES
(3, 'RX-42042', NULL, 4, 1, 'Metformin', NULL, NULL, '1tablet daily for 7 days', NULL, NULL, NULL, 0, 'to be taken after meal', '2026-03-18', NULL, 'completed', '2026-03-18 17:38:28', '2026-09-23 15:11:53'),
(4, 'RX-14514', NULL, 5, 1, 'Amlodipine', NULL, NULL, '1 tablet', 'twice daily', '7 days', NULL, 2, 'Avoid alcohol while taking ', '2026-03-18', NULL, 'active', '2026-03-18 17:52:23', '2026-09-23 15:11:53'),
(5, 'RX-07390', NULL, 5, 1, 'Amlodipine', NULL, NULL, '1 tablet', 'twice daily', '7 days', NULL, 2, 'Avoid alcohol while taking ', '2026-03-18', NULL, 'completed', '2026-03-18 17:53:19', '2026-09-23 15:11:53');

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `staff_id` int NOT NULL,
  `staff_unique_id` varchar(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'other',
  `specialization` varchar(100) DEFAULT NULL,
  `license_number` varchar(50) DEFAULT NULL,
  `department_id` int DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) NOT NULL,
  `address` text,
  `hire_date` date NOT NULL,
  `salary` decimal(10,2) DEFAULT NULL,
  `shift` enum('morning','afternoon','night','rotating') DEFAULT NULL,
  `status` enum('active','onleave','terminated') DEFAULT 'active',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`staff_id`, `staff_unique_id`, `first_name`, `last_name`, `role`, `specialization`, `license_number`, `department_id`, `phone`, `email`, `address`, `hire_date`, `salary`, `shift`, `status`, `created_at`) VALUES
(1, 'R-52065', 'joelle', 'tchoffo', 'receptionist', NULL, NULL, 1, '65433357887', 'joelletchoffo@gmail.com', NULL, '2026-03-05', NULL, NULL, 'active', '2026-03-05 19:00:54'),
(2, 'N-70304', 'Tchoffo', 'Sarah', 'nurse', NULL, NULL, NULL, '674040593', 'sarahtchoffo@gmail.com', NULL, '2026-03-06', NULL, NULL, 'active', '2026-03-06 15:14:51'),
(3, 'P-78015', 'Marie', 'claire', 'pharmacist', NULL, NULL, NULL, '637326482', 'marie@gmail.com', NULL, '2026-03-06', NULL, NULL, 'active', '2026-03-06 15:24:12'),
(4, 'P-73577', 'Tchoffo', 'verone', 'pharmacist', NULL, NULL, NULL, '634228378', 'verone@gmail.com', NULL, '2026-03-06', NULL, NULL, 'active', '2026-03-06 18:10:52'),
(5, 'L-40628', 'kelly', 'white', 'lab technician', NULL, NULL, NULL, '6732817612', 'kelly@gmail.com', NULL, '2026-03-18', NULL, NULL, 'active', '2026-03-18 19:39:20');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_id` int NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text,
  `setting_type` enum('text','number','boolean','json','time') DEFAULT 'text',
  `description` text,
  `updated_by` int DEFAULT NULL,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_id`, `setting_key`, `setting_value`, `setting_type`, `description`, `updated_by`, `updated_at`) VALUES
(1, 'hospital_name', 'Nexus Hospital', 'text', 'Hospital display name', NULL, '2026-03-07 10:16:27'),
(2, 'hospital_phone', '+237 123 456 789', 'text', 'Main contact number', NULL, '2026-03-07 10:16:27'),
(3, 'hospital_email', 'info@nexus.cm', 'text', 'General inquiries email', NULL, '2026-03-07 10:16:27'),
(4, 'hospital_address', '123 Health Avenue, Douala, Cameroon', 'text', 'Physical address', NULL, '2026-03-07 10:16:27'),
(5, 'currency', 'XAF', 'text', 'Default currency', NULL, '2026-03-07 10:16:27'),
(6, 'timezone', 'WAT', 'text', 'System timezone', NULL, '2026-03-07 10:16:28'),
(7, 'tax_rate', '19.25', 'number', 'Default tax rate percentage', NULL, '2026-03-07 10:16:28'),
(8, 'weekday_start', '08:00', 'time', 'Weekday opening time', NULL, '2026-03-07 10:16:28'),
(9, 'weekday_end', '18:00', 'time', 'Weekday closing time', NULL, '2026-03-07 10:16:28'),
(10, 'saturday_start', '09:00', 'time', 'Saturday opening time', NULL, '2026-03-07 10:16:28'),
(11, 'saturday_end', '14:00', 'time', 'Saturday closing time', NULL, '2026-03-07 10:16:28'),
(12, 'sunday_start', '10:00', 'time', 'Sunday opening time', NULL, '2026-03-07 10:16:28'),
(13, 'sunday_end', '12:00', 'time', 'Sunday closing time', NULL, '2026-03-07 10:16:28'),
(14, 'appointment_slot_duration', '30', 'number', 'Default appointment slot in minutes', NULL, '2026-03-07 10:16:28'),
(15, 'auto_invoice', '1', 'boolean', 'Enable automatic invoice generation', NULL, '2026-03-07 10:16:29'),
(16, 'insurance_verification', '1', 'boolean', 'Require insurance verification', NULL, '2026-03-07 10:16:29'),
(17, 'online_payments', '1', 'boolean', 'Allow online payments', NULL, '2026-03-07 10:16:29'),
(18, 'sms_reminders', '1', 'boolean', 'Send SMS appointment reminders', NULL, '2026-03-07 10:16:29'),
(19, 'email_reminders', '1', 'boolean', 'Send email appointment reminders', NULL, '2026-03-07 10:16:29'),
(20, 'whatsapp_notifications', '0', 'boolean', 'Send WhatsApp notifications', NULL, '2026-03-07 10:16:29'),
(21, 'reminder_hours', '2', 'number', 'Hours before appointment to send reminder', NULL, '2026-03-07 10:16:29'),
(22, '2fa_staff', '1', 'boolean', 'Two-factor authentication for staff', NULL, '2026-03-07 10:16:29'),
(23, '2fa_doctors', '1', 'boolean', 'Two-factor authentication for doctors', NULL, '2026-03-07 10:16:30'),
(24, '2fa_admins', '1', 'boolean', 'Two-factor authentication for admins', NULL, '2026-03-07 10:16:30'),
(25, 'password_expiry_days', '90', 'number', 'Days before password expires', NULL, '2026-03-07 10:16:30'),
(26, 'session_timeout', '30', 'number', 'Session timeout in minutes', NULL, '2026-03-07 10:16:30'),
(27, 'auto_backup', '1', 'boolean', 'Enable automatic daily backup', NULL, '2026-03-07 10:16:30');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `user_type` enum('patient','doctor','staff','admin') NOT NULL,
  `reference_id` int NOT NULL COMMENT 'patient_id/doctor_id/staff_id/admin_id',
  `last_login` datetime DEFAULT NULL,
  `login_attempts` int DEFAULT '0',
  `account_locked` tinyint(1) DEFAULT '0',
  `two_factor_enabled` tinyint(1) DEFAULT '0',
  `two_factor_secret` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vitals`
--

CREATE TABLE `vitals` (
  `vital_id` int NOT NULL,
  `patient_id` int NOT NULL,
  `appointment_id` int DEFAULT NULL,
  `nurse_id` int NOT NULL,
  `blood_pressure_systolic` int NOT NULL,
  `blood_pressure_diastolic` int NOT NULL,
  `temperature` decimal(4,1) NOT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `notes` text,
  `recorded_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `vitals`
--

INSERT INTO `vitals` (`vital_id`, `patient_id`, `appointment_id`, `nurse_id`, `blood_pressure_systolic`, `blood_pressure_diastolic`, `temperature`, `weight`, `notes`, `recorded_at`) VALUES
(1, 4, 3, 2, 120, 80, 36.6, 70.00, 'feeling dizzy', '2026-03-17 17:58:08');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD UNIQUE KEY `appointment_unique_id` (`appointment_unique_id`),
  ADD UNIQUE KEY `unique_appointment` (`doctor_id`,`appointment_date`,`appointment_time`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `idx_date` (`appointment_date`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `billing`
--
ALTER TABLE `billing`
  ADD PRIMARY KEY (`invoice_id`),
  ADD UNIQUE KEY `invoice_unique_id` (`invoice_unique_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `idx_status` (`payment_status`),
  ADD KEY `idx_due_date` (`due_date`);

--
-- Indexes for table `billing_items`
--
ALTER TABLE `billing_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`),
  ADD UNIQUE KEY `department_code` (`department_code`),
  ADD KEY `head_of_department` (`head_of_department`);

--
-- Indexes for table `doctors`
--
ALTER TABLE `doctors`
  ADD PRIMARY KEY (`doctor_id`),
  ADD UNIQUE KEY `doctor_unique_id` (`doctor_unique_id`),
  ADD UNIQUE KEY `license_number` (`license_number`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_name` (`first_name`,`last_name`),
  ADD KEY `idx_specialization` (`specialization`);

--
-- Indexes for table `lab_tests`
--
ALTER TABLE `lab_tests`
  ADD PRIMARY KEY (`test_id`),
  ADD UNIQUE KEY `test_unique_id` (`test_unique_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `doctor_id` (`doctor_id`),
  ADD KEY `performed_by` (`performed_by`);

--
-- Indexes for table `medical_records`
--
ALTER TABLE `medical_records`
  ADD PRIMARY KEY (`record_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `doctor_id` (`doctor_id`),
  ADD KEY `appointment_id` (`appointment_id`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`patient_id`),
  ADD UNIQUE KEY `patient_unique_id` (`patient_unique_id`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_name` (`first_name`,`last_name`),
  ADD KEY `idx_phone` (`phone`),
  ADD KEY `idx_email` (`email`);

--
-- Indexes for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD PRIMARY KEY (`prescription_id`),
  ADD UNIQUE KEY `prescription_unique_id` (`prescription_unique_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `doctor_id` (`doctor_id`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`staff_id`),
  ADD UNIQUE KEY `staff_unique_id` (`staff_unique_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_role` (`role`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`),
  ADD KEY `updated_by` (`updated_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_user_type` (`user_type`);

--
-- Indexes for table `vitals`
--
ALTER TABLE `vitals`
  ADD PRIMARY KEY (`vital_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `nurse_id` (`nurse_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `appointment_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `billing`
--
ALTER TABLE `billing`
  MODIFY `invoice_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `billing_items`
--
ALTER TABLE `billing_items`
  MODIFY `item_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `doctors`
--
ALTER TABLE `doctors`
  MODIFY `doctor_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lab_tests`
--
ALTER TABLE `lab_tests`
  MODIFY `test_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `medical_records`
--
ALTER TABLE `medical_records`
  MODIFY `record_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `patient_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `prescriptions`
--
ALTER TABLE `prescriptions`
  MODIFY `prescription_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `staff_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `setting_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vitals`
--
ALTER TABLE `vitals`
  MODIFY `vital_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE;

--
-- Constraints for table `billing`
--
ALTER TABLE `billing`
  ADD CONSTRAINT `billing_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `billing_ibfk_2` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`) ON DELETE SET NULL;

--
-- Constraints for table `billing_items`
--
ALTER TABLE `billing_items`
  ADD CONSTRAINT `billing_items_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `billing` (`invoice_id`) ON DELETE CASCADE;

--
-- Constraints for table `lab_tests`
--
ALTER TABLE `lab_tests`
  ADD CONSTRAINT `lab_tests_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`),
  ADD CONSTRAINT `lab_tests_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`),
  ADD CONSTRAINT `lab_tests_ibfk_3` FOREIGN KEY (`performed_by`) REFERENCES `staff` (`staff_id`);

--
-- Constraints for table `medical_records`
--
ALTER TABLE `medical_records`
  ADD CONSTRAINT `medical_records_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `medical_records_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`),
  ADD CONSTRAINT `medical_records_ibfk_3` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`);

--
-- Constraints for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD CONSTRAINT `prescriptions_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`),
  ADD CONSTRAINT `prescriptions_ibfk_2` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`),
  ADD CONSTRAINT `prescriptions_ibfk_3` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`);

--
-- Constraints for table `staff`
--
ALTER TABLE `staff`
  ADD CONSTRAINT `staff_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);

--
-- Constraints for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `admins` (`admin_id`);

--
-- Constraints for table `vitals`
--
ALTER TABLE `vitals`
  ADD CONSTRAINT `vitals_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vitals_ibfk_2` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `vitals_ibfk_3` FOREIGN KEY (`nurse_id`) REFERENCES `staff` (`staff_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
