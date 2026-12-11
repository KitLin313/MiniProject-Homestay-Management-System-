# Golden Homestay

* **Course:** AMCS2194 Mini Project
* **Semester:** November 2026
* **Tutorial Group:** DCS2 G8

---

## 👥 Team Members & Assigned Modules and Functions

| Member Name | Module Name | Operation Type | Business Functionality Description |
| :--- | :--- | :--- | :--- |
| Chia Teng Feng | Staff Scheduling | Create 1 | Create a new working schedule for staff by inserting fields such as day, shift duration, staff members and assigned duties. |
| Chia Teng Feng | Staff Scheduling | Read 1 | Display a timetable of schedule for staff members to view and allow admin to see any staff member that's taken a leave. |
| Chia Teng Feng | Staff Scheduling | Update 1 | Modify the staff schedule such as assigning schedule to other staff, changing the working hour and updating the status of the leave application. |
| Chia Teng Feng | Staff Scheduling | Delete 1 | Delete the preexisting staff schedule. |
| Chia Teng Feng | Payment | Create 2 | Record a new payment made by a customer and include details such as payment method, sub total and payment date. |
| Chia Teng Feng | Payment | Read 2 | Display the payment receipt of the reservation made by the users. |
| Chia Teng Feng | Payment | Update 2 | Modify payment details, such as updating the payment status when the payment is successful. |
| Chia Teng Feng | Payment | Delete 2 | Process refunds to customers when their reservations are cancelled or when an eligible payment needs to be returned. |
| Chia Teng Feng | Payment | Unique Feature | Receipt PDF generation - Allow customers to generate and download a PDF receipt for completed and refunded receipt. The receipt will contain essential payment and reservation information, providing customers with a digital record of their transactions. |
| Lim Jin Long | Maintenance module | Create 1 | Create a new maintenance request with relevant details. |
| Lim Jin Long | Maintenance module | Read 1 | Display maintenance request with complete details and their current status. |
| Lim Jin Long | Maintenance module | Update 1 | Updates maintenance request details, such as title, types and status. |
| Lim Jin Long | Maintenance module | Delete 1 | Delete maintenance request and update the room's availability status. |
| Lim Jin Long | User module | Create 2 | Create a new user account and assign staff role. |
| Lim Jin Long | User module | Read 2 | Display all staff account with their details and status. |
| Lim Jin Long | User module | Update 2 | Update staff account details, role and status. |
| Lim Jin Long | User module | Delete 2 | Delete or deactivate an existing staff account. |
| Lim Jin Long | User module | Unique Feature | Single Sign-On - allowing users to verify their credentials once and maintain authorized access across multiple sessions without repeated logins. |
| Lin Kit Hoong | Room Module | Create 1 | Create a new room record by inserting the details such as name, room type and facilities. |
| Lin Kit Hoong | Room Module | Read 1 | Display the room and its details to end-users to view and reserve. |
| Lin Kit Hoong | Room Module | Update 1 | Modifies the room details such as changing the facilities of the room and updating the status of room such as "MAINTENANCE". |
| Lin Kit Hoong | Room Module | Delete 1 | Delete the room record. |
| Lin Kit Hoong | Reservation Module | Create 2 | Create new reservation records which require customers to input check in and check out dates. |
| Lin Kit Hoong | Reservation Module | Read 2 | Display the reservation records by the user. |
| Lin Kit Hoong | Reservation Module | Update 2 | The reservation records are able to update the check in and check out date if only if the time slot is available and approved by admin. |
| Lin Kit Hoong | Reservation Module | Delete 2 | Cancelling the reservation and removing the reservation records by providing specific reasons and approved by admin. |
| Lin Kit Hoong | Reservation Module | Unique Feature | Email Notification – Automatically send an email notification to users after successfully completing a booking, providing confirmation and booking details for their reference. |

---

## 🗄️ Database Configuration & SQL Script

### How to Configure the Database

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and run the SQL script below (or import it). It will automatically create the `hostel_management_db` database, all 15 normalized tables, and sample data.
3. Database connection settings are configured in `config/db/database.php` (and can be overridden via `.env`):
   * `DB_HOST`: `localhost` (default)
   * `DB_USER`: `root` (default)
   * `DB_PASS`: `` (empty by default)
   * `DB_NAME`: `hostel_management_db`
   * `DB_PORT`: `3306` (default)

### Complete SQL Script

```sql
-- =============================================================================
-- 3NF DATABASE DESIGN - COMPLETE SQL SCRIPT (DDL + DML + VERIFICATION)
-- Synchronized directly from live phpMyAdmin database (hostel_management_db)
-- Database Engine: MySQL / MariaDB (InnoDB)
-- Character Set: utf8mb4
-- All 15 Normalized Entities (Users, Rooms, Staff, Bookings, Payments, DCR)
-- Includes: Existence check (DROP TABLE IF EXISTS -> RECREATE)
-- =============================================================================

SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS `hostel_management_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `hostel_management_db`;

-- Temporarily disable foreign key checks so tables can be dropped and recreated in any state
SET FOREIGN_KEY_CHECKS = 0;

-- =============================================================================
-- PART 1: DDL - CHECK IF EXISTS, DROP AND RECREATE ALL TABLES
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. USERS TABLE
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `user_id` varchar(4) NOT NULL,
  `role` varchar(8) NOT NULL,
  `name` varchar(30) NOT NULL,
  `email` varchar(50) NOT NULL,
  `phone_num` varchar(50) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'TRUE = active, FALSE = deactivated',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  CONSTRAINT `chk_users_role` CHECK (`role` in ('Customer','Staff','Admin')),
  CONSTRAINT `chk_users_email` CHECK (`email` regexp '^[^@[:space:]]+@[^@[:space:]]+\\.[^@[:space:]]+$'),
  CONSTRAINT `chk_users_phone` CHECK (`phone_num` regexp '^[+]?[0-9][0-9 -]{7,20}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. ROOM TABLE
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `room`;
CREATE TABLE `room` (
  `room_id` varchar(4) NOT NULL,
  `room_name` varchar(255) NOT NULL,
  `price_per_night` decimal(10,2) NOT NULL,
  `room_type` varchar(25) NOT NULL,
  `capacity` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `status` varchar(11) NOT NULL DEFAULT 'AVAILABLE',
  `picture_support` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`room_id`),
  CONSTRAINT `chk_room_price` CHECK (`price_per_night` >= 0),
  CONSTRAINT `chk_room_capacity` CHECK (`capacity` > 0 and `capacity` <= 99),
  CONSTRAINT `chk_room_status` CHECK (`status` in ('MAINTENANCE','AVAILABLE','RESERVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. FACILITIES TABLE
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `facilities`;
CREATE TABLE `facilities` (
  `facility_id` varchar(4) NOT NULL,
  `facility_name` varchar(30) NOT NULL,
  `category` varchar(30) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`facility_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. SCHEDULES TABLE
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `schedules`;
CREATE TABLE `schedules` (
  `schedule_id` varchar(5) NOT NULL,
  `date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  PRIMARY KEY (`schedule_id`),
  CONSTRAINT `chk_schedules_start` CHECK (`start_time` >= '00:00:00' and `start_time` <= '23:59:59'),
  CONSTRAINT `chk_schedules_end` CHECK (`start_time` <> `end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. ADMIN TABLE (User Subtype -> USERS)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `admin`;
CREATE TABLE `admin` (
  `admin_id` varchar(4) NOT NULL,
  `user_id` varchar(4) NOT NULL,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_admin_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. STAFF TABLE (User Subtype -> USERS)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `staff`;
CREATE TABLE `staff` (
  `staff_id` varchar(4) NOT NULL,
  `user_id` varchar(4) NOT NULL,
  `salary` decimal(10,2) NOT NULL,
  `position` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`staff_id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_staff_salary` CHECK (`salary` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. CUSTOMER TABLE (User Subtype -> USERS)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `customer`;
CREATE TABLE `customer` (
  `cust_id` varchar(4) NOT NULL,
  `user_id` varchar(4) NOT NULL,
  `address` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`cust_id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_customer_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. ROOM_FACILITIES TABLE (Junction: ROOM <-> FACILITIES)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `room_facilities`;
CREATE TABLE `room_facilities` (
  `room_id` varchar(4) NOT NULL,
  `facility_id` varchar(4) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`room_id`,`facility_id`),
  KEY `fk_rf_facility` (`facility_id`),
  CONSTRAINT `fk_rf_facility` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`facility_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rf_room` FOREIGN KEY (`room_id`) REFERENCES `room` (`room_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_rf_quantity` CHECK (`quantity` > 0 and `quantity` <= 99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. STAFF_SCHEDULING TABLE (Junction: STAFF <-> SCHEDULES)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `staff_scheduling`;
CREATE TABLE `staff_scheduling` (
  `staff_id` varchar(4) NOT NULL,
  `schedule_id` varchar(5) NOT NULL,
  `duty_zone` varchar(100) NOT NULL,
  PRIMARY KEY (`staff_id`,`schedule_id`),
  KEY `fk_ss_schedule` (`schedule_id`),
  CONSTRAINT `fk_ss_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`schedule_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ss_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`staff_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. LEAVE_REQUEST TABLE (FK: STAFF, ADMIN)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `leave_request`;
CREATE TABLE `leave_request` (
  `leave_id` varchar(4) NOT NULL,
  `staff_id` varchar(4) NOT NULL,
  `admin_id` varchar(4) DEFAULT NULL,
  `file_support` varchar(255) DEFAULT NULL,
  `submitted_date` date NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL COMMENT 'TRUE = Approved, FALSE = Rejected',
  `replacement_assignments` text DEFAULT NULL,
  PRIMARY KEY (`leave_id`),
  KEY `fk_lr_staff` (`staff_id`),
  KEY `fk_lr_admin` (`admin_id`),
  CONSTRAINT `fk_lr_admin` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_lr_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`staff_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_lr_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. RESERVATION TABLE (FK: CUSTOMER)
-- Note: reserve_date past-date limit check is enforced at application level
--       because MariaDB/MySQL forbids non-deterministic CURDATE() in CHECK clauses.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `reservation`;
CREATE TABLE `reservation` (
  `reservation_id` varchar(5) NOT NULL,
  `cust_id` varchar(4) NOT NULL,
  `reserve_date` date NOT NULL,
  `status` varchar(11) NOT NULL DEFAULT 'CONFIRM',
  PRIMARY KEY (`reservation_id`),
  KEY `fk_reservation_customer` (`cust_id`),
  CONSTRAINT `fk_reservation_customer` FOREIGN KEY (`cust_id`) REFERENCES `customer` (`cust_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_reservation_status` CHECK (`status` in ('PENDING','CONFIRM','CANCEL'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 12. MAINTENANCE TABLE (FK: CUSTOMER, ROOM, STAFF)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `maintenance`;
CREATE TABLE `maintenance` (
  `maintenance_id` varchar(4) NOT NULL,
  `cust_id` varchar(4) NOT NULL,
  `room_id` varchar(4) NOT NULL,
  `assigned_staff_id` varchar(4) DEFAULT NULL,
  `reported_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_date` timestamp NULL DEFAULT NULL,
  `title` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `type` varchar(6) NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'PENDING',
  PRIMARY KEY (`maintenance_id`),
  KEY `fk_maintenance_customer` (`cust_id`),
  KEY `fk_maintenance_room` (`room_id`),
  KEY `idx_maintenance_assigned_status` (`assigned_staff_id`,`status`),
  CONSTRAINT `fk_maintenance_assigned_staff` FOREIGN KEY (`assigned_staff_id`) REFERENCES `staff` (`staff_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_maintenance_customer` FOREIGN KEY (`cust_id`) REFERENCES `customer` (`cust_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_maintenance_room` FOREIGN KEY (`room_id`) REFERENCES `room` (`room_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_maint_type` CHECK (`type` in ('URGENT','LOW','MEDIUM','HIGH')),
  CONSTRAINT `chk_maint_status` CHECK (`status` in ('COMPLETED','IN PROGRESS','PENDING')),
  CONSTRAINT `chk_maint_dates` CHECK (`completed_date` is null or `completed_date` >= `reported_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 13. ROOM_RESERVATION TABLE (Junction: ROOM <-> RESERVATION)
-- Note: check_in_date / check_out_date past-date check enforced at app level.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `room_reservation`;
CREATE TABLE `room_reservation` (
  `room_id` varchar(4) NOT NULL,
  `reservation_id` varchar(5) NOT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `duration` int(11) NOT NULL COMMENT 'Duration in nights',
  PRIMARY KEY (`room_id`,`reservation_id`),
  KEY `fk_rr_reservation` (`reservation_id`),
  CONSTRAINT `fk_rr_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservation` (`reservation_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rr_room` FOREIGN KEY (`room_id`) REFERENCES `room` (`room_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_rr_dates` CHECK (`check_out_date` > `check_in_date`),
  CONSTRAINT `chk_rr_duration` CHECK (`duration` > 0 and `duration` <= 99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 14. PAYMENTS TABLE (FK: RESERVATION)
-- Note: reservation_id is VARCHAR(5) to match reservation(reservation_id).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `payment_id` varchar(4) NOT NULL,
  `reservation_id` varchar(5) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `taxes` decimal(10,2) NOT NULL,
  `grand_total` decimal(10,2) NOT NULL,
  `payment_method` varchar(10) NOT NULL,
  `payment_datetime` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(12) NOT NULL DEFAULT 'IN PROGRESS',
  PRIMARY KEY (`payment_id`),
  KEY `fk_payments_reservation` (`reservation_id`),
  CONSTRAINT `fk_payments_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservation` (`reservation_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_payments_subtotal` CHECK (`subtotal` > 0),
  CONSTRAINT `chk_payments_taxes` CHECK (`taxes` > 0),
  CONSTRAINT `chk_payments_grand_total` CHECK (`grand_total` > 0),
  CONSTRAINT `chk_payments_method` CHECK (`payment_method` in ('Card','DuitNow QR')),
  CONSTRAINT `chk_payments_status` CHECK (`status` in ('VOID','PAID','IN PROGRESS'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 15. DATE_CHANGE_REQUEST TABLE (FK: RESERVATION)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `date_change_request`;
CREATE TABLE `date_change_request` (
  `request_id` varchar(5) NOT NULL,
  `reservation_id` varchar(5) NOT NULL,
  `current_check_in` date NOT NULL,
  `current_check_out` date NOT NULL,
  `current_duration` int(11) NOT NULL,
  `requested_check_in` date NOT NULL,
  `requested_check_out` date NOT NULL,
  `requested_duration` int(11) NOT NULL,
  `reason` text NOT NULL,
  `status` varchar(11) NOT NULL DEFAULT 'PENDING',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  KEY `fk_dcr_reservation` (`reservation_id`),
  CONSTRAINT `fk_dcr_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservation` (`reservation_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_dcr_current_dates` CHECK (`current_check_out` > `current_check_in`),
  CONSTRAINT `chk_dcr_current_duration` CHECK (`current_duration` > 0 and `current_duration` <= 99),
  CONSTRAINT `chk_dcr_req_dates` CHECK (`requested_check_out` > `requested_check_in`),
  CONSTRAINT `chk_dcr_req_duration` CHECK (`requested_duration` > 0 and `requested_duration` <= 99),
  CONSTRAINT `chk_dcr_status` CHECK (`status` in ('PENDING','APPROVED','REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Re-enable foreign key checks for data insertion
SET FOREIGN_KEY_CHECKS = 1;


-- =============================================================================
-- PART 2: DML - DATA INSERTION (IN EXACT FOREIGN KEY ORDER)
-- =============================================================================

-- Step 1: Users (32 rows: 2 Admin, 10 Staff, 20 Customer)
INSERT INTO `users` (`user_id`, `role`, `name`, `email`, `phone_num`, `password`, `must_change_password`, `status`) VALUES
('U001', 'Admin', 'Lin Kit Hoong', 'linkh-wm25@student.tarc.edu.my', '+60 12-201 1001', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U002', 'Admin', 'Nurul Ain', 'nurul.admin@goldenhomestay.com', '+60 12-201 1002', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U003', 'Staff', 'Amirul Hakim', 'amirul.staff@goldenhomestay.com', '+60 13-301 2001', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U004', 'Staff', 'Mei Ling Tan', 'meiling.staff@goldenhomestay.com', '+60 13-301 2002', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U005', 'Staff', 'Rajesh Kumar', 'rajesh.staff@goldenhomestay.com', '+60 13-301 2003', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U006', 'Staff', 'Farah Nadia', 'farah.staff@goldenhomestay.com', '+60 13-301 2004', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U007', 'Staff', 'Jason Wong', 'jason.staff@goldenhomestay.com', '+60 13-301 2005', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U008', 'Staff', 'Hafizuddin Zaki', 'hafiz.staff@goldenhomestay.com', '+60 13-301 2006', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U009', 'Staff', 'Priya Nair', 'priya.staff@goldenhomestay.com', '+60 13-301 2007', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U010', 'Staff', 'Kelvin Chong', 'kelvin.staff@goldenhomestay.com', '+60 13-301 2008', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U011', 'Staff', 'Aisyah Rahman', 'aisyah.staff@goldenhomestay.com', '+60 13-301 2009', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U012', 'Staff', 'Syafiqah Ismail', 'syafiqah.staff@goldenhomestay.com', '+60 13-301 2010', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U013', 'Customer', 'Hoong', 'yulelkh@gmail.com', '+60 16-401 3001', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U014', 'Customer', 'Chloe Yap', 'chloe.yap@outlook.com', '+60 16-401 3002', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U015', 'Customer', 'Vikramjit Singh', 'vikram.singh@yahoo.com', '+60 16-401 3003', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U016', 'Customer', 'Nadia Sofea', 'nadia.sofea@gmail.com', '+60 16-401 3004', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U017', 'Customer', 'Bryan Koh', 'bryan.koh@gmail.com', '+60 16-401 3005', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U018', 'Customer', 'Siti Zulaikha', 'siti.zulaikha@hotmail.com', '+60 16-401 3006', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U019', 'Customer', 'Marcus Lee', 'marcus.lee@gmail.com', '+60 16-401 3007', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U020', 'Customer', 'Anis Natasha', 'anis.natasha@yahoo.com', '+60 16-401 3008', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U021', 'Customer', 'Darren Ong', 'darren.ong@outlook.com', '+60 16-401 3009', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U022', 'Customer', 'Kavitha Devi', 'kavitha.devi@gmail.com', '+60 16-401 3010', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U023', 'Customer', 'Irfan Danish', 'irfan.danish@gmail.com', '+60 16-401 3011', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U024', 'Customer', 'Rachel Ng', 'rachel.ng@outlook.com', '+60 16-401 3012', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U025', 'Customer', 'Haris Iskandar', 'haris.iskandar@yahoo.com', '+60 16-401 3013', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U026', 'Customer', 'Stephanie Lau', 'stephanie.lau@gmail.com', '+60 16-401 3014', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U027', 'Customer', 'Zulhilmi Azman', 'zulhilmi.azman@gmail.com', '+60 16-401 3015', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U028', 'Customer', 'Grace Teoh', 'grace.teoh@hotmail.com', '+60 16-401 3016', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U029', 'Customer', 'Arvind Menon', 'arvind.menon@gmail.com', '+60 16-401 3017', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U030', 'Customer', 'Balqis Hanim', 'balqis.hanim@outlook.com', '+60 16-401 3018', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U031', 'Customer', 'Ethan Goh', 'ethan.goh@gmail.com', '+60 16-401 3019', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1),
('U032', 'Customer', 'Hannah Liew', 'hannah.liew@yahoo.com', '+60 16-401 3020', '$2y$10$CAc2BYfBJNBbt6aL/K.tiOaFcavJMUE5pXIEleRVy/7qq3a/kYzOO', 0, 1);

-- Step 2: Room (6 rows)
INSERT INTO `room` (`room_id`, `room_name`, `price_per_night`, `room_type`, `capacity`, `description`, `status`, `picture_support`) VALUES
('R102', 'Unit A-102 (Quiet Wing)', 85.00, 'Single Deluxe', 1, 'Quiet single deluxe room with garden view', 'AVAILABLE', 'assets/images/rooms/room_102.jpg'),
('R201', 'Unit B-201 (Twin Sharing)', 120.00, 'Double Standard', 2, 'Spacious twin sharing room with twin beds and built-in wardrobe', 'AVAILABLE', 'assets/images/rooms/room_201.jpg'),
('R202', 'Unit B-202 (Pantry Side)', 120.00, 'Double Standard', 2, 'Well-lit twin sharing room close to communal pantry', 'AVAILABLE', 'assets/images/rooms/room_202.jpg'),
('R301', 'Unit C-301 (Suite Loft)', 160.00, 'Family Suite', 4, 'Quad room equipped with bunk beds and en-suite private bathroom', 'AVAILABLE', 'assets/images/rooms/room_301.jpg'),
('R302', 'Unit C-302 (Hillview Loft)', 150.00, 'Double Standard', 2, 'A-frame timber loft suite with panoramic hill views, queen bed, and cozy lounge chairs', 'AVAILABLE', 'assets/images/rooms/room_302.jpg'),
('R303', 'Unit C-303 (Garden Bungalow)', 180.00, 'Family Suite', 4, 'Private rustic wooden bungalow surrounded by tropical garden with covered veranda seating', 'AVAILABLE', 'assets/images/rooms/room_303.jpg');

-- Step 3: Facilities (6 rows)
INSERT INTO `facilities` (`facility_id`, `facility_name`, `category`, `description`) VALUES
('F001', 'Inverter Air Conditioner', 'HVAC', 'Daikin 1.5HP Energy-saving inverter unit'),
('F002', 'High-Speed Wi-Fi 6', 'Connectivity', 'Unlimited 500Mbps dual-band fiber mesh network'),
('F003', 'Study Table & Ergonomic Chair', 'Furniture', 'Ergonomic study set with multi-plug power outlets'),
('F004', 'En-suite Private Bathroom', 'Sanitary', 'Attached hot water shower and modern toilet'),
('F005', 'Smart LED TV 43"', 'Entertainment', 'Smart TV with streaming app support'),
('F006', 'Mini Fridge', 'Appliance', 'Compact personal beverage cooler');

-- Step 4: Schedules (30 rows)
INSERT INTO `schedules` (`schedule_id`, `date`, `start_time`, `end_time`) VALUES
('SE001', '2026-12-01', '08:00:00', '16:00:00'),
('SE002', '2026-12-01', '14:00:00', '22:00:00'),
('SE003', '2026-12-02', '22:00:00', '06:00:00'),
('SE004', '2026-12-02', '08:00:00', '16:00:00'),
('SE005', '2026-12-03', '14:00:00', '22:00:00'),
('SE006', '2026-12-03', '22:00:00', '06:00:00'),
('SE007', '2026-12-04', '08:00:00', '16:00:00'),
('SE008', '2026-12-04', '14:00:00', '22:00:00'),
('SE009', '2026-12-05', '22:00:00', '06:00:00'),
('SE010', '2026-12-05', '08:00:00', '16:00:00'),
('SE011', '2026-12-06', '14:00:00', '22:00:00'),
('SE012', '2026-12-06', '22:00:00', '06:00:00'),
('SE013', '2026-12-07', '08:00:00', '16:00:00'),
('SE014', '2026-12-07', '14:00:00', '22:00:00'),
('SE015', '2026-12-08', '22:00:00', '06:00:00'),
('SE016', '2026-12-08', '08:00:00', '16:00:00'),
('SE017', '2026-12-09', '14:00:00', '22:00:00'),
('SE018', '2026-12-09', '22:00:00', '06:00:00'),
('SE019', '2026-12-10', '08:00:00', '16:00:00'),
('SE020', '2026-12-10', '14:00:00', '22:00:00'),
('SE021', '2026-12-11', '22:00:00', '06:00:00'),
('SE022', '2026-12-11', '08:00:00', '16:00:00'),
('SE023', '2026-12-12', '14:00:00', '22:00:00'),
('SE024', '2026-12-12', '22:00:00', '06:00:00'),
('SE025', '2026-12-13', '08:00:00', '16:00:00'),
('SE026', '2026-12-13', '14:00:00', '22:00:00'),
('SE027', '2026-12-14', '22:00:00', '06:00:00'),
('SE028', '2026-12-14', '08:00:00', '16:00:00'),
('SE029', '2026-12-15', '14:00:00', '22:00:00'),
('SE030', '2026-12-15', '22:00:00', '06:00:00');

-- Step 5: Admin (2 rows)
INSERT INTO `admin` (`admin_id`, `user_id`) VALUES
('A001', 'U001'),
('A002', 'U002');

-- Step 6: Staff (10 rows)
INSERT INTO `staff` (`staff_id`, `user_id`, `salary`, `position`) VALUES
('S001', 'U003', 3400.00, 'Front Desk Lead'),
('S002', 'U004', 2900.00, 'Receptionist'),
('S003', 'U005', 3100.00, 'Maintenance Tech'),
('S004', 'U006', 2600.00, 'Housekeeping'),
('S005', 'U007', 3000.00, 'Maintenance Tech'),
('S006', 'U008', 2700.00, 'Night Warden'),
('S007', 'U009', 2850.00, 'Receptionist'),
('S008', 'U010', 2650.00, 'Housekeeping'),
('S009', 'U011', 2950.00, 'Guest Relations'),
('S010', 'U012', 2750.00, 'Housekeeping');

-- Step 7: Customer (20 rows)
INSERT INTO `customer` (`cust_id`, `user_id`, `address`) VALUES
('C001', 'U013', '15 Jalan Setia 2, Taman Setia, 43000 Kajang, Selangor'),
('C002', 'U014', 'No 88, Lorong Melati 4, 43650 Bandar Baru Bangi, Selangor'),
('C003', 'U015', 'Block A-09-12, Shaftsbury Square, 63000 Cyberjaya, Selangor'),
('C004', 'U016', '24 Jalan SS15/4, 47500 Subang Jaya, Selangor'),
('C005', 'U017', 'No 7, Jalan Desa 3/2, 52100 Kepong, Kuala Lumpur'),
('C006', 'U018', '102 Jalan Damansara, 60000 Kuala Lumpur'),
('C007', 'U019', '33 Lorong Seri, 11600 Georgetown, Penang'),
('C008', 'U020', '19 Jalan Tun Razak, 80000 Johor Bahru, Johor'),
('C009', 'U021', '54 Jalan Bukit Bintang, 55100 Kuala Lumpur'),
('C010', 'U022', '11 Jalan Meru, 41050 Klang, Selangor'),
('C011', 'U023', '15 Jalan Setia 2, Taman Setia, 43000 Kajang, Selangor'),
('C012', 'U024', 'No 88, Lorong Melati 4, 43650 Bandar Baru Bangi, Selangor'),
('C013', 'U025', 'Block A-09-12, Shaftsbury Square, 63000 Cyberjaya, Selangor'),
('C014', 'U026', '24 Jalan SS15/4, 47500 Subang Jaya, Selangor'),
('C015', 'U027', 'No 7, Jalan Desa 3/2, 52100 Kepong, Kuala Lumpur'),
('C016', 'U028', '102 Jalan Damansara, 60000 Kuala Lumpur'),
('C017', 'U029', '33 Lorong Seri, 11600 Georgetown, Penang'),
('C018', 'U030', '19 Jalan Tun Razak, 80000 Johor Bahru, Johor'),
('C019', 'U031', '54 Jalan Bukit Bintang, 55100 Kuala Lumpur'),
('C020', 'U032', '11 Jalan Meru, 41050 Klang, Selangor');

-- Step 8: Room Facilities (22 rows)
INSERT INTO `room_facilities` (`room_id`, `facility_id`, `quantity`) VALUES
('R102', 'F001', 1),
('R102', 'F002', 1),
('R102', 'F003', 1),
('R201', 'F001', 1),
('R201', 'F002', 1),
('R201', 'F003', 2),
('R201', 'F004', 1),
('R202', 'F001', 1),
('R202', 'F002', 1),
('R202', 'F003', 2),
('R301', 'F001', 2),
('R301', 'F002', 1),
('R301', 'F004', 1),
('R301', 'F005', 1),
('R301', 'F006', 1),
('R302', 'F001', 1),
('R302', 'F002', 1),
('R302', 'F005', 1),
('R303', 'F001', 1),
('R303', 'F003', 1),
('R303', 'F004', 1),
('R303', 'F006', 1);

-- Step 9: Staff Scheduling (30 rows)
INSERT INTO `staff_scheduling` (`staff_id`, `schedule_id`, `duty_zone`) VALUES
('S001', 'SE001', 'Reception'),
('S002', 'SE002', 'General Duty'),
('S003', 'SE003', 'Maintenance'),
('S004', 'SE004', 'Housekeeping'),
('S005', 'SE005', 'Reception'),
('S006', 'SE006', 'General Duty'),
('S007', 'SE007', 'Maintenance'),
('S008', 'SE008', 'Housekeeping'),
('S009', 'SE009', 'Reception'),
('S010', 'SE010', 'General Duty'),
('S001', 'SE011', 'Maintenance'),
('S002', 'SE012', 'Housekeeping'),
('S003', 'SE013', 'Reception'),
('S004', 'SE014', 'General Duty'),
('S005', 'SE015', 'Maintenance'),
('S006', 'SE016', 'Housekeeping'),
('S007', 'SE017', 'Reception'),
('S008', 'SE018', 'General Duty'),
('S009', 'SE019', 'Maintenance'),
('S010', 'SE020', 'Housekeeping'),
('S001', 'SE021', 'Reception'),
('S002', 'SE022', 'General Duty'),
('S003', 'SE023', 'Maintenance'),
('S004', 'SE024', 'Housekeeping'),
('S005', 'SE025', 'Reception'),
('S006', 'SE026', 'General Duty'),
('S007', 'SE027', 'Maintenance'),
('S008', 'SE028', 'Housekeeping'),
('S009', 'SE029', 'Reception'),
('S010', 'SE030', 'General Duty');

-- Step 10: Leave Request (10 rows: 5 Complete/Approved + 5 Pending)
INSERT INTO `leave_request` (`leave_id`, `staff_id`, `admin_id`, `file_support`, `submitted_date`, `start_date`, `end_date`, `reason`, `status`, `replacement_assignments`) VALUES
('L001', 'S001', 'A001', 'uploads/leave_docs/mc_amirul_01.pdf', '2026-11-20', '2026-11-25', '2026-11-26', 'MC - Fever and flu recovery', 1, NULL),
('L002', 'S002', 'A001', 'uploads/leave_docs/mc_meiling_02.pdf', '2026-11-24', '2026-11-28', '2026-11-29', 'MC - Dental surgery', 1, NULL),
('L003', 'S003', 'A002', 'uploads/leave_docs/mc_rajesh_03.pdf', '2026-12-01', '2026-12-03', '2026-12-04', 'MC - Sprained ankle', 1, NULL),
('L004', 'S004', 'A002', 'uploads/leave_docs/mc_farah_04.pdf', '2026-12-03', '2026-12-05', '2026-12-06', 'MC - Migraine rest', 1, NULL),
('L005', 'S005', 'A001', 'uploads/leave_docs/mc_jason_05.pdf', '2026-12-05', '2026-12-07', '2026-12-08', 'MC - Food poisoning', 1, NULL),
('L006', 'S006', NULL, 'uploads/leave_docs/mc_hafiz_06.pdf', '2026-12-10', '2026-12-12', '2026-12-13', 'MC - Pending clinic verification', 0, NULL),
('L007', 'S007', NULL, 'uploads/leave_docs/mc_priya_07.pdf', '2026-12-10', '2026-12-14', '2026-12-15', 'MC - Pending medical checkup', 0, NULL),
('L008', 'S008', NULL, 'uploads/leave_docs/mc_kelvin_08.pdf', '2026-12-11', '2026-12-16', '2026-12-17', 'MC - Pending specialist appointment', 0, NULL),
('L009', 'S009', NULL, 'uploads/leave_docs/mc_aisyah_09.pdf', '2026-12-11', '2026-12-18', '2026-12-19', 'MC - Pending outpatient rest', 0, NULL),
('L010', 'S010', NULL, 'uploads/leave_docs/mc_syafiqah_10.pdf', '2026-12-11', '2026-12-20', '2026-12-21', 'MC - Pending follow-up review', 0, NULL);

-- Step 11: Reservation (34 rows: 10 Past, 10 Normal, 4+1 Cancelled, 9 Historical)
INSERT INTO `reservation` (`reservation_id`, `cust_id`, `reserve_date`, `status`) VALUES
('RE001', 'C001', '2024-02-10', 'CONFIRM'),
('RE002', 'C002', '2024-04-12', 'CONFIRM'),
('RE003', 'C003', '2024-06-05', 'CONFIRM'),
('RE004', 'C004', '2024-08-20', 'CONFIRM'),
('RE005', 'C005', '2024-11-01', 'CONFIRM'),
('RE006', 'C006', '2025-01-14', 'CONFIRM'),
('RE007', 'C007', '2025-03-22', 'CONFIRM'),
('RE008', 'C008', '2025-05-10', 'CONFIRM'),
('RE009', 'C009', '2025-07-18', 'CONFIRM'),
('RE010', 'C010', '2025-09-09', 'CONFIRM'),
('RE011', 'C011', '2026-12-11', 'CONFIRM'),
('RE012', 'C012', '2026-12-11', 'CONFIRM'),
('RE013', 'C013', '2026-12-11', 'CONFIRM'),
('RE014', 'C014', '2026-12-11', 'CONFIRM'),
('RE015', 'C015', '2026-12-11', 'CONFIRM'),
('RE016', 'C016', '2026-12-11', 'CONFIRM'),
('RE017', 'C017', '2026-12-11', 'CONFIRM'),
('RE018', 'C018', '2026-12-11', 'CONFIRM'),
('RE019', 'C019', '2026-12-11', 'CONFIRM'),
('RE020', 'C020', '2026-12-11', 'CONFIRM'),
('RE021', 'C001', '2026-11-28', 'CANCEL'),
('RE022', 'C002', '2026-12-01', 'CANCEL'),
('RE023', 'C003', '2026-12-04', 'CANCEL'),
('RE024', 'C004', '2026-12-06', 'CANCEL'),
('RE025', 'C005', '2024-03-11', 'CONFIRM'),
('RE026', 'C006', '2024-09-15', 'CONFIRM'),
('RE027', 'C007', '2025-02-20', 'CONFIRM'),
('RE028', 'C008', '2025-10-10', 'CONFIRM'),
('RE029', 'C009', '2025-12-01', 'CONFIRM'),
('RE030', 'C010', '2026-02-14', 'CONFIRM'),
('RE031', 'C011', '2026-04-18', 'CONFIRM'),
('RE032', 'C012', '2026-06-22', 'CONFIRM'),
('RE033', 'C013', '2026-08-30', 'CONFIRM'),
('RE034', 'C014', '2026-10-12', 'CANCEL');

-- Step 12: Maintenance (7 rows: 3 PENDING, 2 COMPLETED, 2 IN PROGRESS)
INSERT INTO `maintenance` (`maintenance_id`, `cust_id`, `room_id`, `assigned_staff_id`, `reported_date`, `completed_date`, `title`, `description`, `resolution_notes`, `type`, `status`) VALUES
('M001', 'C001', 'R102', NULL, '2026-12-10 09:15:00', NULL, 'Aircond remote unresponsive', 'Remote control batteries replaced but unit still not responding', NULL, 'MEDIUM', 'PENDING'),
('M002', 'C002', 'R201', NULL, '2026-12-10 14:30:00', NULL, 'Loose wardrobe hinge', 'Right wardrobe door hinge is loose and squeaking', NULL, 'LOW', 'PENDING'),
('M003', 'C003', 'R302', NULL, '2026-12-11 08:45:00', NULL, 'Balcony sliding lock jammed', 'Sliding door latch does not lock smoothly', NULL, 'HIGH', 'PENDING'),
('M004', 'C004', 'R202', 'S003', '2026-12-01 10:00:00', '2026-12-02 15:20:00', 'Bathroom exhaust fan noise', 'Exhaust fan rattling loudly when switched on', 'Cleaned fan blades and tightened mounting screws', 'MEDIUM', 'COMPLETED'),
('M005', 'C005', 'R301', 'S005', '2026-12-03 11:10:00', '2026-12-04 16:45:00', 'Water heater thermostat fault', 'Hot water temperature fluctuates during shower', 'Replaced thermostat sensor and tested', 'URGENT', 'COMPLETED'),
('M006', 'C006', 'R303', 'S003', '2026-12-09 13:00:00', NULL, 'Wi-Fi mesh node offline', 'Room mesh repeater showing red indicator light', NULL, 'HIGH', 'IN PROGRESS'),
('M007', 'C007', 'R102', 'S005', '2026-12-11 10:20:00', NULL, 'Desk lamp flickering', 'Study table LED lamp flickers intermittently', NULL, 'LOW', 'IN PROGRESS');

-- Step 13: Room Reservation (34 rows)
INSERT INTO `room_reservation` (`room_id`, `reservation_id`, `check_in_date`, `check_out_date`, `duration`) VALUES
('R102', 'RE001', '2024-02-15', '2024-02-18', 3),
('R201', 'RE002', '2024-04-18', '2024-04-20', 2),
('R202', 'RE003', '2024-06-10', '2024-06-14', 4),
('R301', 'RE004', '2024-08-25', '2024-08-28', 3),
('R302', 'RE005', '2024-11-05', '2024-11-07', 2),
('R303', 'RE006', '2025-01-18', '2025-01-21', 3),
('R102', 'RE007', '2025-03-25', '2025-03-27', 2),
('R201', 'RE008', '2025-05-15', '2025-05-18', 3),
('R202', 'RE009', '2025-07-22', '2025-07-26', 4),
('R301', 'RE010', '2025-09-12', '2025-09-14', 2),
('R102', 'RE011', '2026-12-14', '2026-12-17', 3),
('R201', 'RE012', '2026-12-15', '2026-12-17', 2),
('R202', 'RE013', '2026-12-16', '2026-12-19', 3),
('R301', 'RE014', '2026-12-18', '2026-12-22', 4),
('R302', 'RE015', '2026-12-20', '2026-12-22', 2),
('R303', 'RE016', '2026-12-22', '2026-12-25', 3),
('R102', 'RE017', '2026-12-24', '2026-12-26', 2),
('R201', 'RE018', '2026-12-26', '2026-12-29', 3),
('R202', 'RE019', '2026-12-28', '2026-12-30', 2),
('R301', 'RE020', '2026-12-30', '2027-01-02', 3),
('R102', 'RE021', '2026-12-05', '2026-12-07', 2),
('R201', 'RE022', '2026-12-08', '2026-12-11', 3),
('R302', 'RE023', '2026-12-12', '2026-12-14', 2),
('R303', 'RE024', '2026-12-15', '2026-12-18', 3),
('R102', 'RE025', '2024-03-14', '2024-03-16', 2),
('R202', 'RE026', '2024-09-18', '2024-09-21', 3),
('R303', 'RE027', '2025-02-23', '2025-02-25', 2),
('R302', 'RE028', '2025-10-14', '2025-10-17', 3),
('R201', 'RE029', '2025-12-05', '2025-12-09', 4),
('R301', 'RE030', '2026-02-17', '2026-02-19', 2),
('R102', 'RE031', '2026-04-21', '2026-04-24', 3),
('R202', 'RE032', '2026-06-25', '2026-06-27', 2),
('R303', 'RE033', '2026-09-02', '2026-09-05', 3),
('R201', 'RE034', '2026-10-16', '2026-10-18', 2);

-- Step 14: Payments (34 rows across 3 years: 2024-2026, 5 VOID refund requests)
INSERT INTO `payments` (`payment_id`, `reservation_id`, `subtotal`, `taxes`, `grand_total`, `payment_method`, `payment_datetime`, `status`) VALUES
('P001', 'RE001', 255.00, 15.30, 270.30, 'Card', '2024-02-10 10:15:00', 'PAID'),
('P002', 'RE002', 240.00, 14.40, 254.40, 'DuitNow QR', '2024-04-12 10:16:00', 'PAID'),
('P003', 'RE003', 480.00, 28.80, 508.80, 'Card', '2024-06-05 10:17:00', 'PAID'),
('P004', 'RE004', 480.00, 28.80, 508.80, 'DuitNow QR', '2024-08-20 10:18:00', 'PAID'),
('P005', 'RE005', 300.00, 18.00, 318.00, 'Card', '2024-11-01 10:19:00', 'PAID'),
('P006', 'RE006', 540.00, 32.40, 572.40, 'DuitNow QR', '2025-01-14 10:20:00', 'PAID'),
('P007', 'RE007', 170.00, 10.20, 180.20, 'Card', '2025-03-22 10:21:00', 'PAID'),
('P008', 'RE008', 360.00, 21.60, 381.60, 'DuitNow QR', '2025-05-10 10:22:00', 'PAID'),
('P009', 'RE009', 480.00, 28.80, 508.80, 'Card', '2025-07-18 10:23:00', 'PAID'),
('P010', 'RE010', 320.00, 19.20, 339.20, 'DuitNow QR', '2025-09-09 10:24:00', 'PAID'),
('P011', 'RE011', 255.00, 15.30, 270.30, 'Card', '2026-12-11 10:25:00', 'PAID'),
('P012', 'RE012', 240.00, 14.40, 254.40, 'DuitNow QR', '2026-12-11 10:26:00', 'PAID'),
('P013', 'RE013', 360.00, 21.60, 381.60, 'Card', '2026-12-11 10:27:00', 'PAID'),
('P014', 'RE014', 640.00, 38.40, 678.40, 'DuitNow QR', '2026-12-11 10:28:00', 'PAID'),
('P015', 'RE015', 300.00, 18.00, 318.00, 'Card', '2026-12-11 10:29:00', 'PAID'),
('P016', 'RE016', 540.00, 32.40, 572.40, 'DuitNow QR', '2026-12-11 10:30:00', 'PAID'),
('P017', 'RE017', 170.00, 10.20, 180.20, 'Card', '2026-12-11 10:31:00', 'PAID'),
('P018', 'RE018', 360.00, 21.60, 381.60, 'DuitNow QR', '2026-12-11 10:32:00', 'PAID'),
('P019', 'RE019', 240.00, 14.40, 254.40, 'Card', '2026-12-11 10:33:00', 'PAID'),
('P020', 'RE020', 480.00, 28.80, 508.80, 'DuitNow QR', '2026-12-11 10:34:00', 'PAID'),
('P021', 'RE021', 170.00, 10.20, 180.20, 'Card', '2026-11-28 10:35:00', 'VOID'),
('P022', 'RE022', 360.00, 21.60, 381.60, 'DuitNow QR', '2026-12-01 10:36:00', 'VOID'),
('P023', 'RE023', 300.00, 18.00, 318.00, 'Card', '2026-12-04 10:37:00', 'VOID'),
('P024', 'RE024', 540.00, 32.40, 572.40, 'DuitNow QR', '2026-12-06 10:38:00', 'VOID'),
('P025', 'RE025', 170.00, 10.20, 180.20, 'Card', '2024-03-11 10:39:00', 'PAID'),
('P026', 'RE026', 360.00, 21.60, 381.60, 'DuitNow QR', '2024-09-15 10:40:00', 'PAID'),
('P027', 'RE027', 360.00, 21.60, 381.60, 'Card', '2025-02-20 10:41:00', 'PAID'),
('P028', 'RE028', 450.00, 27.00, 477.00, 'DuitNow QR', '2025-10-10 10:42:00', 'PAID'),
('P029', 'RE029', 480.00, 28.80, 508.80, 'Card', '2025-12-01 10:43:00', 'PAID'),
('P030', 'RE030', 320.00, 19.20, 339.20, 'DuitNow QR', '2026-02-14 10:44:00', 'PAID'),
('P031', 'RE031', 255.00, 15.30, 270.30, 'Card', '2026-04-18 10:45:00', 'PAID'),
('P032', 'RE032', 240.00, 14.40, 254.40, 'DuitNow QR', '2026-06-22 10:46:00', 'PAID'),
('P033', 'RE033', 540.00, 32.40, 572.40, 'Card', '2026-08-30 10:47:00', 'PAID'),
('P034', 'RE034', 240.00, 14.40, 254.40, 'DuitNow QR', '2026-10-12 10:48:00', 'VOID');

-- Step 15: Date Change Request (5 rows)
INSERT INTO `date_change_request` (`request_id`, `reservation_id`, `current_check_in`, `current_check_out`, `current_duration`, `requested_check_in`, `requested_check_out`, `requested_duration`, `reason`, `status`, `created_at`, `reviewed_at`) VALUES
('DC001', 'RE011', '2026-12-14', '2026-12-17', 3, '2026-12-15', '2026-12-18', 3, 'Flight rescheduled by one day', 'PENDING', '2026-12-11 09:00:00', NULL),
('DC002', 'RE012', '2026-12-15', '2026-12-17', 2, '2026-12-16', '2026-12-19', 3, 'Extending stay for conference', 'PENDING', '2026-12-11 10:30:00', NULL),
('DC003', 'RE013', '2026-12-16', '2026-12-19', 3, '2026-12-17', '2026-12-20', 3, 'Family arrival delayed', 'APPROVED', '2026-12-11 11:00:00', '2026-12-11 12:15:00'),
('DC004', 'RE014', '2026-12-18', '2026-12-22', 4, '2026-12-19', '2026-12-23', 4, 'Work schedule adjustment', 'APPROVED', '2026-12-11 13:20:00', '2026-12-11 14:05:00'),
('DC005', 'RE015', '2026-12-20', '2026-12-22', 2, '2026-12-24', '2026-12-26', 2, 'Holiday plans changed', 'REJECTED', '2026-12-11 15:00:00', '2026-12-11 16:10:00');
-- =============================================================================
-- PART 3: VERIFICATION QUERIES (INTEGRITY CHECK)
-- =============================================================================

-- Query 1: Verify Reservation Details with Customer, Room, and Payment Information
SELECT
    r.reservation_id,
    r.status AS reservation_status,
    u.name AS customer_name,
    u.phone_num,
    c.address,
    rm.room_id,
    rm.room_name,
    rm.room_type,
    rr.check_in_date,
    rr.check_out_date,
    rr.duration AS nights,
    p.payment_method,
    p.grand_total,
    p.status AS payment_status
FROM `reservation` r
JOIN `customer` c ON r.cust_id = c.cust_id
JOIN `users` u ON c.user_id = u.user_id
JOIN `room_reservation` rr ON r.reservation_id = rr.reservation_id
JOIN `room` rm ON rr.room_id = rm.room_id
LEFT JOIN `payments` p ON r.reservation_id = p.reservation_id
ORDER BY r.reservation_id;

-- Query 2: Verify Maintenance Requests with Room, Severity, Customer, and Assigned Staff
SELECT
    m.maintenance_id,
    m.title,
    m.type AS severity,
    m.status AS maintenance_status,
    m.room_id,
    rm.room_name,
    rm.room_type,
    cu.name AS reported_by,
    m.assigned_staff_id,
    su.name AS assigned_staff_name,
    m.reported_date,
    m.completed_date
FROM `maintenance` m
JOIN `room` rm ON m.room_id = rm.room_id
JOIN `customer` c ON m.cust_id = c.cust_id
JOIN `users` cu ON c.user_id = cu.user_id
LEFT JOIN `staff` st ON m.assigned_staff_id = st.staff_id
LEFT JOIN `users` su ON st.user_id = su.user_id
ORDER BY m.maintenance_id;

-- Query 3: Verify Staff Scheduling and Duty Zones
SELECT
    s.staff_id,
    u.name AS staff_name,
    s.position,
    ss.duty_zone,
    sch.schedule_id,
    sch.date AS shift_date,
    sch.start_time,
    sch.end_time
FROM `staff` s
JOIN `users` u ON s.user_id = u.user_id
JOIN `staff_scheduling` ss ON s.staff_id = ss.staff_id
JOIN `schedules` sch ON ss.schedule_id = sch.schedule_id
ORDER BY sch.date, sch.start_time, s.staff_id;

-- Query 4: Verify Leave Requests with Staff Applicant and Approving Admin
SELECT
    lr.leave_id,
    su.name AS staff_name,
    s.position,
    au.name AS reviewed_by_admin,
    lr.submitted_date,
    lr.start_date,
    lr.end_date,
    CASE WHEN lr.status = 1 THEN 'Approved' ELSE 'Rejected' END AS leave_status
FROM `leave_request` lr
JOIN `staff` s ON lr.staff_id = s.staff_id
JOIN `users` su ON s.user_id = su.user_id
LEFT JOIN `admin` a ON lr.admin_id = a.admin_id
LEFT JOIN `users` au ON a.user_id = au.user_id
ORDER BY lr.leave_id;

-- Query 5: Verify Room Inventory and Assigned Facilities
SELECT
    rm.room_id,
    rm.room_name,
    rm.room_type,
    rm.price_per_night,
    rm.status AS room_status,
    f.facility_id,
    f.facility_name,
    f.category,
    rf.quantity
FROM `room` rm
JOIN `room_facilities` rf ON rm.room_id = rf.room_id
JOIN `facilities` f ON rf.facility_id = f.facility_id
ORDER BY rm.room_id, f.facility_id;

-- Query 6: Verify Reservation Date Change Requests
SELECT
    dcr.request_id,
    dcr.reservation_id,
    u.name AS customer_name,
    dcr.current_check_in,
    dcr.current_check_out,
    dcr.requested_check_in,
    dcr.requested_check_out,
    dcr.status,
    dcr.created_at,
    dcr.reviewed_at
FROM `date_change_request` dcr
JOIN `reservation` r ON dcr.reservation_id = r.reservation_id
JOIN `customer` c ON r.cust_id = c.cust_id
JOIN `users` u ON c.user_id = u.user_id
ORDER BY dcr.request_id;
```

---

## 🛠️ Tech Stack

* **Application Type:** Web Application
* **Language / Framework:** PHP, HTML, CSS, JavaScript
* **Included Libraries:** `dompdf` (PDF receipt generation) and `PHPMailer` (email notifications) — both are already included in the project.
* **Database:** MySQL (`hostel_management_db`)
* **Prerequisites:** XAMPP (Apache, MySQL, PHP)

---

## 📂 Project Folder Structure

```
├── app/             # Application logic (helper, lib, model, repository, composer.json)
├── config/          # Database connection & configuration (db/database.php)
├── private/         # Protected server files (.htaccess)
├── public/          # Publicly accessible entry points and assets
├── views/           # UI views and templates
├── .env             # Environment variables (SMTP, Google Sign-In, DB overrides)
└── .htaccess        # Apache URL rewriting / access rules
```

---

## 🚀 Installation & Quick Launch Reference

1. **Database Setup:** Create database `hostel_management_db` in MySQL (e.g. via phpMyAdmin) and import your SQL schema/dump if applicable.
2. **Environment / Config:** Configure database credentials (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_PORT`), Gmail SMTP settings, and Google Sign-In (`GOOGLE_CLIENT_ID`) in `.env` or `config/db/database.php`.
3. **Libraries:** `dompdf` and `PHPMailer` are already included in the project (no extra installation required).
4. **Start Application:** Start Apache and MySQL in XAMPP and access the application at `http://localhost/Mini_Project/Homestay/public`.

---

## 🔑 Test Accounts & Google Sign-In (SSO) Access

| Role | Name | Email | Password | Sign-In Method |
| :--- | :--- | :--- | :--- | :--- |
| **Admin** (`U001`) | Lin Kit Hoong | `linkh-wm25@student.tarc.edu.my` | `Chia1234@1234` | Google Sign-In (SSO) or Email & Password |
| **Staff** (`U003`) | Amirul Hakim | `amirul.staff@goldenhomestay.com` | `Chia1234@1234` | Email & Password |
| **Customer** (`U013`) | Hoong | `yulelkh@gmail.com` | `Chia1234@1234` | Google Sign-In (SSO) or Email & Password |

> [!NOTE]
>**All Password is Chia1234@1234**

> **Google Sign-In (SSO) Testing Restriction:**

> Google Sign-In (SSO) via `GOOGLE_CLIENT_ID` is currently only open to **`linkh-wm25@student.tarc.edu.my`** and **`yulelkh@gmail.com`** because the Google OAuth Client API is configured in testing mode and only permits authorized test accounts. Any user not using one of those Google test accounts should sign up using the standard **Register** form instead of Google Sign-In.

---

## ⚠️ Known Issues / Notes

* Google Sign-In (SSO) only works with the approved Google Client API testing accounts (`linkh-wm25@student.tarc.edu.my` and `yulelkh@gmail.com`). Other users can create an account normally via the **Register** tab on the login page.
* Update `.env` with valid Gmail SMTP credentials for email notifications and a valid `GOOGLE_CLIENT_ID` for Google Sign-In.
* Please run on Google Chrome for best layout results.
