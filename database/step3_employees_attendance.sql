-- =====================================================
-- STEP 3: DEPARTMENTS, EMPLOYEES, ATTENDANCE
-- Employee Management System - shingelbana.com
-- 100% cPanel Compatible
-- =====================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================
-- 1. DEPARTMENTS TABLE
-- =====================================================
DROP TABLE IF EXISTS `departments`;
CREATE TABLE `departments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `manager_id` INT UNSIGNED NULL COMMENT 'User ID of department manager',
    `parent_id` INT UNSIGNED NULL COMMENT 'For sub-departments',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_departments_status` (`status`),
    INDEX `idx_departments_manager` (`manager_id`),
    FOREIGN KEY (`manager_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`parent_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 2. EMPLOYEES TABLE
-- =====================================================
DROP TABLE IF EXISTS `employees`;
CREATE TABLE `employees` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL COMMENT 'Link to users table for login',
    `employee_code` VARCHAR(20) NOT NULL UNIQUE COMMENT 'e.g., EMP001',
    `first_name` VARCHAR(100) NOT NULL,
    `last_name` VARCHAR(100) NOT NULL,
    `gender` ENUM('male', 'female') NOT NULL,
    `date_of_birth` DATE NULL,
    `national_id` VARCHAR(50) NULL,
    `phone` VARCHAR(20) NULL,
    `email` VARCHAR(255) NULL,
    `address` TEXT NULL,
    `photo` VARCHAR(255) NULL COMMENT 'Path to photo file',
    
    -- Employment Info
    `department_id` INT UNSIGNED NULL,
    `job_title` VARCHAR(100) NULL,
    `employment_type` ENUM('permanent', 'contract', 'daily') NOT NULL DEFAULT 'permanent',
    `hire_date` DATE NOT NULL,
    `end_date` DATE NULL COMMENT 'For contract/daily employees',
    `salary` DECIMAL(12,2) NULL,
    `salary_type` ENUM('monthly', 'daily', 'hourly') DEFAULT 'monthly',
    
    -- Status
    `status` ENUM('active', 'inactive', 'terminated', 'on_leave') DEFAULT 'active',
    `termination_date` DATE NULL,
    `termination_reason` TEXT NULL,
    
    -- Metadata
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_employees_code` (`employee_code`),
    INDEX `idx_employees_department` (`department_id`),
    INDEX `idx_employees_type` (`employment_type`),
    INDEX `idx_employees_status` (`status`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 3. ATTENDANCE TABLE
-- =====================================================
DROP TABLE IF EXISTS `attendance`;
CREATE TABLE `attendance` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `date` DATE NOT NULL,
    `check_in` TIME NULL,
    `check_out` TIME NULL,
    `check_in_ip` VARCHAR(45) NULL,
    `check_out_ip` VARCHAR(45) NULL,
    `status` ENUM('present', 'absent', 'late', 'half_day', 'on_leave', 'holiday') DEFAULT 'present',
    `late_minutes` INT UNSIGNED DEFAULT 0,
    `overtime_minutes` INT UNSIGNED DEFAULT 0,
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_attendance_employee_date` (`employee_id`, `date`),
    INDEX `idx_attendance_date` (`date`),
    INDEX `idx_attendance_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 4. WORK SCHEDULE TABLE (Optional - for attendance rules)
-- =====================================================
DROP TABLE IF EXISTS `work_schedules`;
CREATE TABLE `work_schedules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `start_time` TIME NOT NULL DEFAULT '08:00:00',
    `end_time` TIME NOT NULL DEFAULT '16:00:00',
    `late_threshold_minutes` INT UNSIGNED DEFAULT 15 COMMENT 'Minutes after start to mark as late',
    `working_days` VARCHAR(20) DEFAULT '1,2,3,4,5' COMMENT 'Days of week (1=Mon, 7=Sun)',
    `is_default` TINYINT(1) DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- INSERT DEFAULT DATA
-- =====================================================

-- Default Work Schedule
INSERT INTO `work_schedules` (`id`, `name`, `start_time`, `end_time`, `late_threshold_minutes`, `working_days`, `is_default`) VALUES
(1, 'Standard Schedule', '08:00:00', '16:00:00', 15, '0,1,2,3,4', 1);

-- Sample Departments
INSERT INTO `departments` (`id`, `name`, `description`, `status`) VALUES
(1, 'Administration', 'Administrative and management department', 'active'),
(2, 'Human Resources', 'HR and employee management', 'active'),
(3, 'Finance', 'Financial and accounting department', 'active'),
(4, 'IT', 'Information technology department', 'active'),
(5, 'Operations', 'Operations and logistics', 'active');

-- Link superadmin to Administration department as employee
INSERT INTO `employees` (`id`, `user_id`, `employee_code`, `first_name`, `last_name`, `gender`, `department_id`, `job_title`, `employment_type`, `hire_date`, `status`, `created_by`) VALUES
(1, 1, 'EMP001', 'Super', 'Admin', 'male', 1, 'System Administrator', 'permanent', CURDATE(), 'active', 1);

-- Sample attendance for today (for dashboard testing)
INSERT INTO `attendance` (`employee_id`, `date`, `check_in`, `status`) VALUES
(1, CURDATE(), '08:00:00', 'present');

-- =====================================================
-- VIEWS FOR DASHBOARD STATISTICS
-- =====================================================

-- View: Today's Attendance Summary
CREATE OR REPLACE VIEW `vw_today_attendance` AS
SELECT 
    e.employment_type,
    COUNT(DISTINCT e.id) as total_employees,
    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count,
    SUM(CASE WHEN a.status = 'absent' OR a.id IS NULL THEN 1 ELSE 0 END) as absent_count,
    SUM(CASE WHEN a.status = 'on_leave' THEN 1 ELSE 0 END) as on_leave_count,
    SUM(CASE WHEN a.check_out IS NOT NULL THEN 1 ELSE 0 END) as checked_out_count
FROM employees e
LEFT JOIN attendance a ON e.id = a.employee_id AND a.date = CURDATE()
WHERE e.status = 'active'
GROUP BY e.employment_type;

-- View: Employees with Today's Attendance
CREATE OR REPLACE VIEW `vw_employees_attendance_today` AS
SELECT 
    e.id,
    e.employee_code,
    e.first_name,
    e.last_name,
    CONCAT(e.first_name, ' ', e.last_name) as full_name,
    e.employment_type,
    e.job_title,
    d.name as department_name,
    a.check_in,
    a.check_out,
    a.status as attendance_status,
    a.late_minutes,
    CASE 
        WHEN a.id IS NULL THEN 'not_checked_in'
        WHEN a.check_out IS NULL THEN 'working'
        ELSE 'completed'
    END as work_status
FROM employees e
LEFT JOIN departments d ON e.department_id = d.id
LEFT JOIN attendance a ON e.id = a.employee_id AND a.date = CURDATE()
WHERE e.status = 'active';

-- View: Department Employee Count
CREATE OR REPLACE VIEW `vw_department_stats` AS
SELECT 
    d.id,
    d.name,
    COUNT(e.id) as total_employees,
    SUM(CASE WHEN e.employment_type = 'permanent' THEN 1 ELSE 0 END) as permanent_count,
    SUM(CASE WHEN e.employment_type = 'contract' THEN 1 ELSE 0 END) as contract_count,
    SUM(CASE WHEN e.employment_type = 'daily' THEN 1 ELSE 0 END) as daily_count
FROM departments d
LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'active'
WHERE d.status = 'active'
GROUP BY d.id, d.name;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================
-- END OF STEP 3
-- =====================================================
-- New Tables: departments, employees, attendance, work_schedules
-- New Views: vw_today_attendance, vw_employees_attendance_today, vw_department_stats
-- =====================================================
