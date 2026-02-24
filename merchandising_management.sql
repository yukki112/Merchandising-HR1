-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3307
-- Generation Time: Feb 24, 2026 at 05:01 PM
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
-- Database: `merchandising_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_log`
--

CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_log`
--

INSERT INTO `activity_log` (`id`, `user_id`, `action`, `description`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 1, 'create_job_posting', 'Created job posting: MERCH-001 - Store Manager', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 18:33:57'),
(2, 1, 'create_job_posting', 'Created job posting: MERCH-003 - Sales Associate', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 20:05:15'),
(3, 1, 'verify_all_documents', 'Verified all documents for applicant #1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 20:18:58'),
(4, 1, 'update_applicant_status', 'Updated applicant #1 status to shortlisted via screening', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 20:19:24'),
(5, 1, 'screening_evaluation', 'Saved screening evaluation for applicant #1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 20:19:24'),
(6, 1, 'upload_photo', 'Uploaded profile photo', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 20:26:03'),
(7, 1, 'update_profile', 'Updated profile information', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 21:07:41'),
(8, 1, 'update_profile', 'Updated profile information', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 21:07:48');

-- --------------------------------------------------------

--
-- Table structure for table `applicants`
--

CREATE TABLE `applicants` (
  `id` int(11) NOT NULL,
  `application_number` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT 'other',
  `address` text DEFAULT NULL,
  `position_applied` varchar(100) NOT NULL,
  `department` enum('merchandising','store','procurement','admin','management') DEFAULT 'merchandising',
  `experience_years` int(11) DEFAULT 0,
  `education_level` varchar(100) DEFAULT NULL,
  `resume_path` varchar(255) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` enum('new','in_review','shortlisted','interviewed','offered','hired','rejected','on_hold') DEFAULT 'new',
  `application_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `time_in` time DEFAULT NULL,
  `time_out` time DEFAULT NULL,
  `hours_worked` decimal(5,2) DEFAULT NULL,
  `status` enum('present','absent','late','half_day','holiday','leave') DEFAULT 'present',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `communication_log`
--

CREATE TABLE `communication_log` (
  `id` int(11) NOT NULL,
  `applicant_id` int(11) DEFAULT NULL,
  `employee_id` int(11) DEFAULT NULL,
  `communication_type` enum('email','sms','call','notification') DEFAULT 'email',
  `subject` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('sent','delivered','failed') DEFAULT 'sent'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_rewards`
--

CREATE TABLE `employee_rewards` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `reward_id` int(11) NOT NULL,
  `points_spent` int(11) NOT NULL,
  `status` enum('pending','approved','fulfilled','cancelled') DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `fulfilled_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_training`
--

CREATE TABLE `employee_training` (
  `id` int(11) NOT NULL,
  `new_hire_id` int(11) NOT NULL,
  `training_id` int(11) NOT NULL,
  `completed` tinyint(1) DEFAULT 0,
  `completion_date` date DEFAULT NULL,
  `score` int(11) DEFAULT NULL,
  `certificate_path` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `interviews`
--

CREATE TABLE `interviews` (
  `id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `job_posting_id` int(11) DEFAULT NULL,
  `interviewer_id` int(11) DEFAULT NULL,
  `interview_date` date NOT NULL,
  `interview_time` time DEFAULT NULL,
  `interview_type` enum('initial','technical','hr','final') DEFAULT 'initial',
  `location` varchar(255) DEFAULT NULL,
  `meeting_link` varchar(255) DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled','rescheduled') DEFAULT 'scheduled',
  `feedback` text DEFAULT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 10),
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_applications`
--

CREATE TABLE `job_applications` (
  `id` int(11) NOT NULL,
  `application_number` varchar(50) NOT NULL,
  `job_posting_id` int(11) NOT NULL,
  `job_posting_link_id` int(11) DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT 'other',
  `address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `province` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `elementary_school` varchar(255) DEFAULT NULL,
  `elementary_year` varchar(50) DEFAULT NULL,
  `high_school` varchar(255) DEFAULT NULL,
  `high_school_year` varchar(50) DEFAULT NULL,
  `senior_high` varchar(255) DEFAULT NULL,
  `senior_high_strand` varchar(100) DEFAULT NULL,
  `senior_high_year` varchar(50) DEFAULT NULL,
  `college` varchar(255) DEFAULT NULL,
  `college_course` varchar(255) DEFAULT NULL,
  `college_year` varchar(50) DEFAULT NULL,
  `vocational` varchar(255) DEFAULT NULL,
  `vocational_course` varchar(255) DEFAULT NULL,
  `vocational_year` varchar(50) DEFAULT NULL,
  `work_experience` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`work_experience`)),
  `skills` text DEFAULT NULL,
  `certifications` text DEFAULT NULL,
  `references_info` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`references_info`)),
  `resume_path` varchar(255) DEFAULT NULL,
  `cover_letter_path` varchar(255) DEFAULT NULL,
  `documents_verified` tinyint(1) DEFAULT 0,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` enum('new','in_review','shortlisted','interviewed','offered','hired','rejected') DEFAULT 'new',
  `notes` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_applications`
--

INSERT INTO `job_applications` (`id`, `application_number`, `job_posting_id`, `job_posting_link_id`, `first_name`, `last_name`, `email`, `phone`, `birth_date`, `gender`, `address`, `city`, `province`, `postal_code`, `elementary_school`, `elementary_year`, `high_school`, `high_school_year`, `senior_high`, `senior_high_strand`, `senior_high_year`, `college`, `college_course`, `college_year`, `vocational`, `vocational_course`, `vocational_year`, `work_experience`, `skills`, `certifications`, `references_info`, `resume_path`, `cover_letter_path`, `documents_verified`, `photo_path`, `status`, `notes`, `ip_address`, `user_agent`, `applied_at`, `updated_at`) VALUES
(1, 'APP-202602-9A994D', 1, NULL, 'Rei ', 'Naoi', 'Reinaoi@gmail.com', '09984319585', '2004-02-10', 'female', '54 gold', 'QuezonCity NCR', 'metro manila', '1121', 'Manuel L Quezon', '2012', 'Commonwealth Highschool', '2016', 'Electron College', 'TVL', '2020', 'bestlink', 'IT', '2022', '', '', '', '[{\"company\":\"testtt\",\"position\":\"test\",\"from_year\":\"2021\",\"to_year\":\"2023\",\"responsibilities\":\"taga hugas\"}]', 'Microsoft office', 'Professional Driver', '[{\"name\":\"Viray Stephen kyle\",\"position\":\"Manager\",\"company\":\"asdasd\",\"contact\":\"09984319585\",\"relationship\":\"Supervisor\"}]', 'uploads/applications/APP-202602-9A994D/resume.docx', 'uploads/applications/APP-202602-9A994D/cover_letter.docx', 1, 'uploads/applications/APP-202602-9A994D/photo.jpg', 'shortlisted', '\n[2026-02-23 21:19] Status updated to shortlisted based on screening evaluation.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 11:49:29', '2026-02-23 20:19:24'),
(2, 'APP-202602-FCA61B', 2, NULL, 'Minji', 'Kim', 'Kimminji@gmail.com', '09984319585', '2004-02-10', 'female', '54 gold', 'QuezonCity NCR', 'metro manila', '1121', 'Manuel L Quezon', '2012', 'Commonwealth Highschool', '2016', 'Electron College', 'TVL', '2020', 'bestlink', 'IT', '2022', '', '', '', '[{\"company\":\"asdasd\",\"position\":\"asdasd\",\"from_year\":\"2021\",\"to_year\":\"2023\",\"responsibilities\":\"asgadsadasd\"}]', 'Warehouse Management', 'Professional driver', '[{\"name\":\"Viray Stephen kyle\",\"position\":\"Manager\",\"company\":\"asdasd\",\"contact\":\"09984319585\",\"relationship\":\"Supervisor\"}]', 'uploads/applications/APP-202602-FCA61B/resume.docx', 'uploads/applications/APP-202602-FCA61B/cover_letter.docx', 0, 'uploads/applications/APP-202602-FCA61B/photo.jpg', 'new', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-02-23 13:18:39', '2026-02-23 20:18:39');

-- --------------------------------------------------------

--
-- Table structure for table `job_postings`
--

CREATE TABLE `job_postings` (
  `id` int(11) NOT NULL,
  `job_code` varchar(50) NOT NULL,
  `api_position_id` varchar(50) DEFAULT NULL,
  `api_synced` tinyint(1) DEFAULT 0,
  `last_api_sync` timestamp NULL DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `department` enum('merchandising','store','procurement','admin','management') NOT NULL,
  `employment_type` enum('full_time','part_time','contract','probationary') DEFAULT 'full_time',
  `experience_required` varchar(100) DEFAULT NULL,
  `education_required` varchar(100) DEFAULT NULL,
  `license_required` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `requirements` text DEFAULT NULL,
  `responsibilities` text DEFAULT NULL,
  `salary_min` decimal(10,2) DEFAULT NULL,
  `salary_max` decimal(10,2) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `application_link` varchar(255) DEFAULT NULL,
  `link_expiration` datetime DEFAULT NULL,
  `link_code` varchar(100) DEFAULT NULL,
  `slots_available` int(11) DEFAULT 1,
  `slots_filled` int(11) DEFAULT 0,
  `status` enum('draft','published','closed','cancelled') DEFAULT 'draft',
  `published_date` date DEFAULT NULL,
  `closing_date` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_postings`
--

INSERT INTO `job_postings` (`id`, `job_code`, `api_position_id`, `api_synced`, `last_api_sync`, `title`, `department`, `employment_type`, `experience_required`, `education_required`, `license_required`, `description`, `requirements`, `responsibilities`, `salary_min`, `salary_max`, `location`, `application_link`, `link_expiration`, `link_code`, `slots_available`, `slots_filled`, `status`, `published_date`, `closing_date`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'MERCH-001', NULL, 0, NULL, 'Store Manager', 'store', 'full_time', '3 years supervisory experience', 'Bachelor\'s Degree', 'Retail Management Certification', 'Oversee daily store operations, manage staff, ensure sales targets are met', 'Leadership, Inventory Management, Customer Service, Sales Analysis\r\n\r\nEducation: Bachelor\'s Degree\r\n\r\nCertifications: Retail Management Certification', 'test', 17000.00, 20000.00, 'SM Mall of Asia', 'http://localhost/merchandising/apply.php?code=97e871b5adada91310aea736f203170d', '2026-03-25 19:33:57', '97e871b5adada91310aea736f203170d', 2, 0, 'published', '2026-02-23', '2026-03-26', 1, '2026-02-23 18:33:57', '2026-02-23 18:33:57'),
(2, 'MERCH-003', NULL, 0, NULL, 'Sales Associate', 'store', 'full_time', '6 months experience', 'College Level', 'None required', 'Assist customers, process sales, maintain store appearance', 'Customer Service, Product Knowledge, Cash Handling, Communication\r\n\r\nEducation: College Level\r\n\r\nCertifications: None required', 'test', 15000.00, 20000.00, 'SM Megamall', 'http://localhost/merchandising/apply.php?code=6978ddef0c58c182bd0294cd1a213c7e', '2026-03-25 21:05:15', '6978ddef0c58c182bd0294cd1a213c7e', 8, 0, 'published', '2026-02-23', '2026-03-16', 1, '2026-02-23 20:05:15', '2026-02-23 20:05:15');

-- --------------------------------------------------------

--
-- Table structure for table `job_posting_links`
--

CREATE TABLE `job_posting_links` (
  `id` int(11) NOT NULL,
  `job_posting_id` int(11) NOT NULL,
  `unique_link` varchar(100) NOT NULL,
  `link_code` varchar(50) NOT NULL,
  `expiration_date` datetime NOT NULL,
  `max_applications` int(11) DEFAULT NULL,
  `current_applications` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `milestones`
--

CREATE TABLE `milestones` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `milestone_type` enum('work_anniversary','birthday','promotion','certification','other') DEFAULT 'work_anniversary',
  `milestone_date` date NOT NULL,
  `years` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `recognized` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `new_hires`
--

CREATE TABLE `new_hires` (
  `id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `employee_id` varchar(50) NOT NULL,
  `job_posting_id` int(11) DEFAULT NULL,
  `hire_date` date NOT NULL,
  `start_date` date DEFAULT NULL,
  `probation_end_date` date DEFAULT NULL,
  `position` varchar(100) NOT NULL,
  `department` enum('merchandising','store','procurement','admin','management') NOT NULL,
  `supervisor_id` int(11) DEFAULT NULL,
  `employment_status` enum('probationary','regular','contractual') DEFAULT 'probationary',
  `contract_signed` tinyint(1) DEFAULT 0,
  `contract_signed_date` date DEFAULT NULL,
  `id_submitted` tinyint(1) DEFAULT 0,
  `medical_clearance` tinyint(1) DEFAULT 0,
  `training_completed` tinyint(1) DEFAULT 0,
  `orientation_completed` tinyint(1) DEFAULT 0,
  `equipment_assigned` tinyint(1) DEFAULT 0,
  `system_access_granted` tinyint(1) DEFAULT 0,
  `uniform_size` varchar(20) DEFAULT NULL,
  `assigned_vehicle` varchar(100) DEFAULT NULL,
  `assigned_device` varchar(100) DEFAULT NULL,
  `locker_number` varchar(50) DEFAULT NULL,
  `system_username` varchar(100) DEFAULT NULL,
  `system_role` varchar(100) DEFAULT NULL,
  `status` enum('onboarding','active','terminated','resigned') DEFAULT 'onboarding',
  `onboarding_progress` int(11) DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `type` enum('info','success','warning','danger') DEFAULT 'info',
  `module` varchar(50) DEFAULT 'system',
  `is_read` tinyint(1) DEFAULT 0,
  `link` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `module`, `is_read`, `link`, `created_at`) VALUES
(1, 1, 'New Job Posting Created', 'Job posting MERCH-001 - Store Manager has been created', 'success', 'recruitment', 0, '?page=recruitment&subpage=job-posting', '2026-02-23 18:33:57'),
(2, 1, 'New Job Posting Created', 'Job posting MERCH-003 - Sales Associate has been created', 'success', 'recruitment', 0, '?page=recruitment&subpage=job-posting', '2026-02-23 20:05:15');

-- --------------------------------------------------------

--
-- Table structure for table `performance_reviews`
--

CREATE TABLE `performance_reviews` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `reviewer_id` int(11) DEFAULT NULL,
  `review_type` enum('probation','monthly','quarterly','annual') DEFAULT 'probation',
  `review_date` date DEFAULT NULL,
  `metrics` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metrics`)),
  `kpi_rating` decimal(3,2) DEFAULT NULL,
  `attendance_rating` decimal(3,2) DEFAULT NULL,
  `quality_rating` decimal(3,2) DEFAULT NULL,
  `teamwork_rating` decimal(3,2) DEFAULT NULL,
  `overall_rating` decimal(3,2) DEFAULT NULL,
  `strengths` text DEFAULT NULL,
  `improvements` text DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `status` enum('draft','submitted','acknowledged') DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `recognitions`
--

CREATE TABLE `recognitions` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `recognizer_id` int(11) DEFAULT NULL,
  `recognition_type` enum('employee_month','spotlight','kudos','milestone','achievement') DEFAULT 'kudos',
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `points` int(11) DEFAULT 0,
  `badge` varchar(100) DEFAULT NULL,
  `published` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rewards_catalog`
--

CREATE TABLE `rewards_catalog` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `points_required` int(11) NOT NULL,
  `category` enum('gift_card','merchandise','bonus','privilege','other') DEFAULT 'gift_card',
  `stock` int(11) DEFAULT 999,
  `image_path` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `screening_evaluations`
--

CREATE TABLE `screening_evaluations` (
  `id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `screening_score` int(11) DEFAULT NULL,
  `qualification_match` int(11) DEFAULT NULL,
  `screening_notes` text DEFAULT NULL,
  `evaluated_by` int(11) DEFAULT NULL,
  `evaluation_date` datetime DEFAULT NULL,
  `screening_result` enum('pass','fail','pending') DEFAULT 'pending',
  `status_updated_to` varchar(50) DEFAULT NULL,
  `ai_analysis` text DEFAULT NULL,
  `ai_recommendation` enum('strong_reject','reject','maybe','consider','strong_hire') DEFAULT NULL,
  `ai_confidence` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `screening_evaluations`
--

INSERT INTO `screening_evaluations` (`id`, `applicant_id`, `screening_score`, `qualification_match`, `screening_notes`, `evaluated_by`, `evaluation_date`, `screening_result`, `status_updated_to`, `ai_analysis`, `ai_recommendation`, `ai_confidence`, `created_at`, `updated_at`) VALUES
(1, 1, 86, 90, 'wowers', 1, '2026-02-24 04:19:24', 'pass', NULL, NULL, NULL, NULL, '2026-02-23 20:19:24', '2026-02-23 20:19:24');

-- --------------------------------------------------------

--
-- Table structure for table `training_modules`
--

CREATE TABLE `training_modules` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `department` enum('merchandising','store','procurement','admin','management','all') DEFAULT 'all',
  `content` text DEFAULT NULL,
  `duration_hours` int(11) DEFAULT NULL,
  `required` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `role` enum('admin','merchandiser','store_manager','procurement_officer') DEFAULT 'procurement_officer',
  `phone` varchar(20) DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `full_name`, `company_name`, `role`, `phone`, `profile_picture`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'stephenviray12@gmail.com', '$2y$10$dhNQxGX2wQ90hMb38OCwY.8H38/5169BNBzdW5z0VuLu/B8GAZ3AO', 'Yukki', 'SFOS', 'admin', '09984319585', 'uploads/profiles/profile_1_1771878363.jpg', '2026-02-23 16:24:18', '2026-02-23 21:07:48');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `applicants`
--
ALTER TABLE `applicants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `application_number` (`application_number`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_position` (`position_applied`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attendance` (`employee_id`,`date`);

--
-- Indexes for table `communication_log`
--
ALTER TABLE `communication_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `applicant_id` (`applicant_id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `sent_by` (`sent_by`);

--
-- Indexes for table `employee_rewards`
--
ALTER TABLE `employee_rewards`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `reward_id` (`reward_id`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `employee_training`
--
ALTER TABLE `employee_training`
  ADD PRIMARY KEY (`id`),
  ADD KEY `new_hire_id` (`new_hire_id`),
  ADD KEY `training_id` (`training_id`);

--
-- Indexes for table `interviews`
--
ALTER TABLE `interviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `applicant_id` (`applicant_id`),
  ADD KEY `job_posting_id` (`job_posting_id`),
  ADD KEY `interviewer_id` (`interviewer_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `job_applications`
--
ALTER TABLE `job_applications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `application_number` (`application_number`),
  ADD KEY `job_posting_id` (`job_posting_id`),
  ADD KEY `job_posting_link_id` (`job_posting_link_id`),
  ADD KEY `email` (`email`),
  ADD KEY `status` (`status`);

--
-- Indexes for table `job_postings`
--
ALTER TABLE `job_postings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `job_code` (`job_code`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_department` (`department`);

--
-- Indexes for table `job_posting_links`
--
ALTER TABLE `job_posting_links`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_link` (`unique_link`),
  ADD UNIQUE KEY `link_code` (`link_code`),
  ADD KEY `job_posting_id` (`job_posting_id`),
  ADD KEY `is_active` (`is_active`),
  ADD KEY `expiration_date` (`expiration_date`);

--
-- Indexes for table `milestones`
--
ALTER TABLE `milestones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`);

--
-- Indexes for table `new_hires`
--
ALTER TABLE `new_hires`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `applicant_id` (`applicant_id`),
  ADD UNIQUE KEY `employee_id` (`employee_id`),
  ADD KEY `job_posting_id` (`job_posting_id`),
  ADD KEY `supervisor_id` (`supervisor_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_read` (`user_id`,`is_read`);

--
-- Indexes for table `performance_reviews`
--
ALTER TABLE `performance_reviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `reviewer_id` (`reviewer_id`);

--
-- Indexes for table `recognitions`
--
ALTER TABLE `recognitions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `recognizer_id` (`recognizer_id`);

--
-- Indexes for table `rewards_catalog`
--
ALTER TABLE `rewards_catalog`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `screening_evaluations`
--
ALTER TABLE `screening_evaluations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `evaluated_by` (`evaluated_by`),
  ADD KEY `idx_applicant` (`applicant_id`),
  ADD KEY `idx_result` (`screening_result`);

--
-- Indexes for table `training_modules`
--
ALTER TABLE `training_modules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `applicants`
--
ALTER TABLE `applicants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `communication_log`
--
ALTER TABLE `communication_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_rewards`
--
ALTER TABLE `employee_rewards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_training`
--
ALTER TABLE `employee_training`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `interviews`
--
ALTER TABLE `interviews`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `job_applications`
--
ALTER TABLE `job_applications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `job_postings`
--
ALTER TABLE `job_postings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `job_posting_links`
--
ALTER TABLE `job_posting_links`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `milestones`
--
ALTER TABLE `milestones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `new_hires`
--
ALTER TABLE `new_hires`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `performance_reviews`
--
ALTER TABLE `performance_reviews`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `recognitions`
--
ALTER TABLE `recognitions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rewards_catalog`
--
ALTER TABLE `rewards_catalog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `screening_evaluations`
--
ALTER TABLE `screening_evaluations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `training_modules`
--
ALTER TABLE `training_modules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `communication_log`
--
ALTER TABLE `communication_log`
  ADD CONSTRAINT `communication_log_ibfk_1` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `communication_log_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `communication_log_ibfk_3` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `employee_rewards`
--
ALTER TABLE `employee_rewards`
  ADD CONSTRAINT `employee_rewards_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `employee_rewards_ibfk_2` FOREIGN KEY (`reward_id`) REFERENCES `rewards_catalog` (`id`),
  ADD CONSTRAINT `employee_rewards_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `employee_training`
--
ALTER TABLE `employee_training`
  ADD CONSTRAINT `employee_training_ibfk_1` FOREIGN KEY (`new_hire_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `employee_training_ibfk_2` FOREIGN KEY (`training_id`) REFERENCES `training_modules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `interviews`
--
ALTER TABLE `interviews`
  ADD CONSTRAINT `interviews_ibfk_1` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `interviews_ibfk_2` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `interviews_ibfk_3` FOREIGN KEY (`interviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `interviews_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `job_applications`
--
ALTER TABLE `job_applications`
  ADD CONSTRAINT `job_applications_ibfk_1` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `job_applications_ibfk_2` FOREIGN KEY (`job_posting_link_id`) REFERENCES `job_posting_links` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `job_postings`
--
ALTER TABLE `job_postings`
  ADD CONSTRAINT `job_postings_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `job_posting_links`
--
ALTER TABLE `job_posting_links`
  ADD CONSTRAINT `job_posting_links_ibfk_1` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `milestones`
--
ALTER TABLE `milestones`
  ADD CONSTRAINT `milestones_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `new_hires`
--
ALTER TABLE `new_hires`
  ADD CONSTRAINT `new_hires_ibfk_1` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `new_hires_ibfk_2` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `new_hires_ibfk_3` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `new_hires_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `performance_reviews`
--
ALTER TABLE `performance_reviews`
  ADD CONSTRAINT `performance_reviews_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `performance_reviews_ibfk_2` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `recognitions`
--
ALTER TABLE `recognitions`
  ADD CONSTRAINT `recognitions_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `new_hires` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `recognitions_ibfk_2` FOREIGN KEY (`recognizer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `screening_evaluations`
--
ALTER TABLE `screening_evaluations`
  ADD CONSTRAINT `screening_evaluations_ibfk_1` FOREIGN KEY (`applicant_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `screening_evaluations_ibfk_2` FOREIGN KEY (`evaluated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `training_modules`
--
ALTER TABLE `training_modules`
  ADD CONSTRAINT `training_modules_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
