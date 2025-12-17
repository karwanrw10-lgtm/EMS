-- =====================================================
-- SHINGELBANA EMPLOYEE MANAGEMENT SYSTEM
-- Complete Database Schema (Steps 1 & 2)
-- 100% cPanel/Shared Hosting Compatible
-- NO Triggers, NO Functions, NO Stored Procedures
-- =====================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================
-- STEP 1: AUTHENTICATION TABLES
-- =====================================================

-- 1. Company Settings
DROP TABLE IF EXISTS `company_settings`;
CREATE TABLE `company_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_name` VARCHAR(255) NOT NULL DEFAULT 'Shingel Bana',
    `company_email` VARCHAR(255) NULL,
    `company_phone` VARCHAR(50) NULL,
    `company_address` TEXT NULL,
    `logo_path` VARCHAR(255) NULL COMMENT 'Path relative to assets/uploads/',
    `timezone` VARCHAR(50) DEFAULT 'Asia/Baghdad',
    `currency` VARCHAR(10) DEFAULT 'IQD',
    `date_format` VARCHAR(20) DEFAULT 'Y-m-d',
    `time_format` VARCHAR(20) DEFAULT 'H:i',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users Table (Authentication)
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(255) NOT NULL UNIQUE,
    `phone` VARCHAR(20) NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    `last_login_at` DATETIME NULL,
    `last_login_ip` VARCHAR(45) NULL,
    `failed_login_attempts` INT UNSIGNED DEFAULT 0,
    `locked_until` DATETIME NULL,
    `remember_token` VARCHAR(100) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_users_email` (`email`),
    INDEX `idx_users_phone` (`phone`),
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Password Resets
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token` VARCHAR(100) NOT NULL,
    `reason` TEXT NULL COMMENT 'Why user needs reset',
    `status` ENUM('pending', 'approved', 'rejected', 'expired', 'used') DEFAULT 'pending',
    `temp_password` VARCHAR(255) NULL COMMENT 'Temporary password set by admin',
    `processed_by` INT UNSIGNED NULL,
    `processed_at` DATETIME NULL,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_password_resets_token` (`token`),
    INDEX `idx_password_resets_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Login Logs
DROP TABLE IF EXISTS `login_logs`;
CREATE TABLE `login_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `username_attempted` VARCHAR(255) NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` TEXT NULL,
    `status` ENUM('success', 'failed', 'locked') NOT NULL,
    `failure_reason` VARCHAR(255) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_login_logs_user` (`user_id`),
    INDEX `idx_login_logs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- STEP 2: ROLES & PERMISSIONS TABLES
-- =====================================================

-- 5. Roles Table
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `display_name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `level` INT UNSIGNED NOT NULL COMMENT 'Hierarchy: 1=highest, 6=lowest',
    `is_system` TINYINT(1) DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_roles_level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Permissions Table
DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `display_name` VARCHAR(150) NOT NULL,
    `module` VARCHAR(50) NOT NULL,
    `description` TEXT NULL,
    `sort_order` INT UNSIGNED DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_permissions_module` (`module`),
    INDEX `idx_permissions_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Role-Permission Pivot
DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE `role_permissions` (
    `role_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    PRIMARY KEY (`role_id`, `permission_id`),
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. User-Role Pivot
DROP TABLE IF EXISTS `user_roles`;
CREATE TABLE `user_roles` (
    `user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NULL,
    `assigned_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    PRIMARY KEY (`user_id`, `role_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
    
    INDEX `idx_user_roles_user` (`user_id`),
    INDEX `idx_user_roles_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- INSERT DEFAULT DATA
-- =====================================================

-- Company Settings
INSERT INTO `company_settings` (`id`, `company_name`, `company_email`) VALUES
(1, 'Shingel Bana', 'info@shingelbana.com');

-- Super Admin User (Password: Admin@123)
INSERT INTO `users` (`id`, `username`, `email`, `phone`, `password`, `status`) VALUES
(1, 'superadmin', 'admin@shingelbana.com', '07501234567', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active');

-- 6 Roles (Explicit IDs to avoid auto-increment issues)
INSERT INTO `roles` (`id`, `name`, `display_name`, `description`, `level`, `is_system`) VALUES
(1, 'super_admin', 'Super Admin', 'Full system access', 1, 1),
(2, 'admin', 'Admin', 'User and system management', 2, 1),
(3, 'manager', 'Manager', 'Department management', 3, 1),
(4, 'employee', 'Employee', 'Personal access', 4, 1),
(5, 'contract_employee', 'Contract Employee', 'Limited access', 5, 1),
(6, 'daily_employee', 'Daily Employee', 'Minimal access', 6, 1);

-- 63 Permissions (Explicit IDs)
INSERT INTO `permissions` (`id`, `name`, `display_name`, `module`, `sort_order`) VALUES
-- Users Module (1-11)
(1, 'users.create_super_admin', 'Create Super Admin', 'users', 1),
(2, 'users.manage_admins', 'Manage Admin Accounts', 'users', 2),
(3, 'users.create_manager', 'Create Manager Account', 'users', 3),
(4, 'users.create_employee', 'Create Employee Account', 'users', 4),
(5, 'users.create_contract_daily', 'Create Contract/Daily Employee', 'users', 5),
(6, 'users.reset_password', 'Reset User Password', 'users', 6),
(7, 'users.approve_password_reset', 'Approve Password Reset', 'users', 7),
(8, 'users.submit_password_reset', 'Submit Password Reset', 'users', 8),
(9, 'users.deactivate', 'Deactivate User Account', 'users', 9),
(10, 'users.view_all', 'View All Users', 'users', 10),
(11, 'users.view_department', 'View Department Users', 'users', 11),

-- Settings Module (12-18)
(12, 'settings.modify_company', 'Modify Company Info', 'settings', 1),
(13, 'settings.update_logo', 'Update Company Logo', 'settings', 2),
(14, 'settings.configure_system', 'Configure System', 'settings', 3),
(15, 'settings.manage_language', 'Manage Languages', 'settings', 4),
(16, 'settings.switch_language', 'Switch Language', 'settings', 5),
(17, 'settings.backup_restore', 'Backup/Restore', 'settings', 6),
(18, 'settings.view_audit_logs', 'View Audit Logs', 'settings', 7),

-- Departments Module (19-25)
(19, 'departments.create', 'Create Department', 'departments', 1),
(20, 'departments.edit', 'Edit Department', 'departments', 2),
(21, 'departments.delete', 'Delete Department', 'departments', 3),
(22, 'departments.assign_manager', 'Assign Manager', 'departments', 4),
(23, 'departments.transfer_employee', 'Transfer Employee', 'departments', 5),
(24, 'departments.view_all', 'View All Departments', 'departments', 6),
(25, 'departments.view_own', 'View Own Department', 'departments', 7),

-- Attendance Module (26-32)
(26, 'attendance.view_all', 'View All Attendance', 'attendance', 1),
(27, 'attendance.view_department', 'View Dept Attendance', 'attendance', 2),
(28, 'attendance.view_own', 'View Own Attendance', 'attendance', 3),
(29, 'attendance.checkin', 'Check In/Out', 'attendance', 4),
(30, 'attendance.edit', 'Edit Attendance', 'attendance', 5),
(31, 'attendance.reports', 'Attendance Reports', 'attendance', 6),
(32, 'attendance.export', 'Export Attendance', 'attendance', 7),

-- Leaves Module (33-41)
(33, 'leaves.submit', 'Submit Leave Request', 'leaves', 1),
(34, 'leaves.approve_all', 'Approve All Requests', 'leaves', 2),
(35, 'leaves.approve_manager', 'Approve Manager Requests', 'leaves', 3),
(36, 'leaves.approve_department', 'Approve Dept Requests', 'leaves', 4),
(37, 'leaves.view_all', 'View All Leaves', 'leaves', 5),
(38, 'leaves.view_department', 'View Dept Leaves', 'leaves', 6),
(39, 'leaves.view_own', 'View Own Leaves', 'leaves', 7),
(40, 'leaves.cancel_own', 'Cancel Own Leave', 'leaves', 8),
(41, 'leaves.configure_types', 'Configure Leave Types', 'leaves', 9),

-- Rewards Module (42-49)
(42, 'rewards.issue_system', 'Issue System Reward', 'rewards', 1),
(43, 'rewards.issue_department', 'Issue Dept Reward', 'rewards', 2),
(44, 'rewards.edit_delete', 'Edit/Delete Reward', 'rewards', 3),
(45, 'rewards.view_all', 'View All Rewards', 'rewards', 4),
(46, 'rewards.view_department', 'View Dept Rewards', 'rewards', 5),
(47, 'rewards.view_own', 'View Own Rewards', 'rewards', 6),
(48, 'rewards.upload_documents', 'Upload Documents', 'rewards', 7),
(49, 'rewards.download_documents', 'Download Documents', 'rewards', 8),

-- Messages Module (50-57)
(50, 'messages.send_system', 'Send System Message', 'messages', 1),
(51, 'messages.send_department', 'Send Dept Message', 'messages', 2),
(52, 'messages.send_any_user', 'Message Any User', 'messages', 3),
(53, 'messages.send_manager', 'Message Manager', 'messages', 4),
(54, 'messages.send_admin', 'Message Admin', 'messages', 5),
(55, 'messages.view_all', 'View All Messages', 'messages', 6),
(56, 'messages.view_own', 'View Own Messages', 'messages', 7),
(57, 'messages.delete', 'Delete Messages', 'messages', 8),

-- Contracts Module (58-65)
(58, 'contracts.create', 'Create Contract', 'contracts', 1),
(59, 'contracts.edit', 'Edit Contract', 'contracts', 2),
(60, 'contracts.terminate', 'Terminate Contract', 'contracts', 3),
(61, 'contracts.renew', 'Renew Contract', 'contracts', 4),
(62, 'contracts.view_all', 'View All Contracts', 'contracts', 5),
(63, 'contracts.view_own', 'View Own Contract', 'contracts', 6),
(64, 'contracts.upload_documents', 'Upload Contract Docs', 'contracts', 7),
(65, 'contracts.renewal_notifications', 'Renewal Notifications', 'contracts', 8),

-- Reports Module (66-71)
(66, 'reports.system_wide', 'System-wide Reports', 'reports', 1),
(67, 'reports.department', 'Department Reports', 'reports', 2),
(68, 'reports.personal', 'Personal Reports', 'reports', 3),
(69, 'reports.export', 'Export Reports', 'reports', 4),
(70, 'reports.analytics_dashboard', 'Analytics Dashboard', 'reports', 5),
(71, 'reports.schedule_automated', 'Schedule Reports', 'reports', 6),

-- Additional Permissions (72-76)
(72, 'users.edit_any', 'Edit Any User', 'users', 12),
(73, 'users.edit_department', 'Edit Department Users', 'users', 13),
(74, 'users.delete', 'Delete User', 'users', 14),
(75, 'attendance.modify', 'Modify Attendance', 'attendance', 8),
(76, 'attendance.checkin', 'Self Check-in', 'attendance', 9);

-- =====================================================
-- ROLE PERMISSIONS ASSIGNMENT
-- =====================================================

-- Super Admin (Role 1) - ALL permissions (1-76)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(1,1),(1,2),(1,3),(1,4),(1,5),(1,6),(1,7),(1,8),(1,9),(1,10),(1,11),
(1,12),(1,13),(1,14),(1,15),(1,16),(1,17),(1,18),
(1,19),(1,20),(1,21),(1,22),(1,23),(1,24),(1,25),
(1,26),(1,27),(1,28),(1,29),(1,30),(1,31),(1,32),
(1,33),(1,34),(1,35),(1,36),(1,37),(1,38),(1,39),(1,40),(1,41),
(1,42),(1,43),(1,44),(1,45),(1,46),(1,47),(1,48),(1,49),
(1,50),(1,51),(1,52),(1,53),(1,54),(1,55),(1,56),(1,57),
(1,58),(1,59),(1,60),(1,61),(1,62),(1,63),(1,64),(1,65),
(1,66),(1,67),(1,68),(1,69),(1,70),(1,71),(1,72),(1,73),(1,74),(1,75),(1,76);

-- Admin (Role 2) - All except: 1,2,12,13,17
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(2,3),(2,4),(2,5),(2,6),(2,7),(2,8),(2,9),(2,10),(2,11),
(2,14),(2,15),(2,16),(2,18),
(2,19),(2,20),(2,21),(2,22),(2,23),(2,24),(2,25),
(2,26),(2,27),(2,28),(2,29),(2,30),(2,31),(2,32),
(2,33),(2,34),(2,35),(2,36),(2,37),(2,38),(2,39),(2,40),(2,41),
(2,42),(2,43),(2,44),(2,45),(2,46),(2,47),(2,48),(2,49),
(2,50),(2,51),(2,52),(2,53),(2,54),(2,55),(2,56),(2,57),
(2,58),(2,59),(2,60),(2,61),(2,62),(2,63),(2,64),(2,65),
(2,66),(2,67),(2,68),(2,69),(2,70),(2,71),(2,72),(2,73),(2,74),(2,75),(2,76);

-- Manager (Role 3)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(3,5),(3,8),(3,11),(3,16),(3,20),(3,24),(3,25),
(3,27),(3,28),(3,29),(3,30),(3,31),(3,32),
(3,33),(3,36),(3,38),(3,39),(3,40),
(3,43),(3,46),(3,47),(3,48),(3,49),
(3,51),(3,53),(3,54),(3,56),
(3,62),(3,63),(3,65),
(3,67),(3,68),(3,69),(3,70),(3,73),(3,76);

-- Employee (Role 4)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(4,8),(4,16),(4,24),(4,25),(4,28),(4,29),(4,31),
(4,33),(4,39),(4,40),(4,47),(4,49),(4,53),(4,54),(4,56),
(4,68),(4,69),(4,76);

-- Contract Employee (Role 5)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(5,8),(5,16),(5,25),(5,28),(5,29),(5,33),(5,39),(5,40),
(5,47),(5,49),(5,63),(5,65),(5,68),(5,76);

-- Daily Employee (Role 6)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(6,16),(6,25),(6,28),(6,29),(6,47),(6,49),(6,76);

-- Assign Super Admin role to user 1
INSERT INTO `user_roles` (`user_id`, `role_id`) VALUES (1, 1);

-- =====================================================
-- VIEWS (These work on shared hosting)
-- =====================================================

CREATE OR REPLACE VIEW `vw_users_with_roles` AS
SELECT 
    u.id, u.username, u.email, u.phone, u.status, u.last_login_at,
    r.id as role_id, r.name as role_name, r.display_name as role_display_name, r.level as role_level
FROM users u
LEFT JOIN user_roles ur ON u.id = ur.user_id
LEFT JOIN roles r ON ur.role_id = r.id;

CREATE OR REPLACE VIEW `vw_role_permissions_list` AS
SELECT 
    r.id as role_id, r.name as role_name, r.display_name as role_display_name, r.level as role_level,
    p.id as permission_id, p.name as permission_name, p.display_name as permission_display_name, p.module
FROM roles r
JOIN role_permissions rp ON r.id = rp.role_id
JOIN permissions p ON rp.permission_id = p.id
ORDER BY r.level, p.module, p.sort_order;

CREATE OR REPLACE VIEW `vw_pending_password_resets` AS
SELECT 
    pr.*, u.username, u.email,
    TIMESTAMPDIFF(HOUR, pr.created_at, NOW()) as hours_ago
FROM password_resets pr
JOIN users u ON pr.user_id = u.id
WHERE pr.status = 'pending'
ORDER BY pr.created_at DESC;

CREATE OR REPLACE VIEW `vw_recent_logins` AS
SELECT 
    ll.*, u.username as user_username
FROM login_logs ll
LEFT JOIN users u ON ll.user_id = u.id
ORDER BY ll.created_at DESC
LIMIT 100;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================
-- COMPLETE! 
-- =====================================================
-- Tables: 8 (company_settings, users, password_resets, login_logs, roles, permissions, role_permissions, user_roles)
-- Views: 4
-- Roles: 6
-- Permissions: 71
-- Default User: superadmin / Admin@123
-- 
-- NO Triggers, NO Functions, NO Stored Procedures
-- 100% cPanel Compatible
-- =====================================================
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
-- =====================================================
-- SHINGELBANA EMS - STEP 5: LEAVES MODULE
-- Run this AFTER ems_full_database.sql
-- =====================================================

-- =====================================================
-- LEAVE TYPES TABLE
-- =====================================================
DROP TABLE IF EXISTS `leave_types`;
CREATE TABLE `leave_types` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `name_ku` VARCHAR(100) DEFAULT NULL,
    `name_ar` VARCHAR(100) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `days_per_year` INT DEFAULT 0 COMMENT 'Annual allowance (0 = unlimited)',
    `is_paid` TINYINT(1) DEFAULT 1,
    `requires_approval` TINYINT(1) DEFAULT 1,
    `requires_document` TINYINT(1) DEFAULT 0,
    `min_days_notice` INT DEFAULT 0 COMMENT 'Minimum days before leave starts',
    `max_consecutive_days` INT DEFAULT 0 COMMENT '0 = no limit',
    `color` VARCHAR(20) DEFAULT '#3b82f6' COMMENT 'For calendar display',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `sort_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default leave types
INSERT INTO `leave_types` (`name`, `name_ku`, `name_ar`, `days_per_year`, `is_paid`, `requires_approval`, `requires_document`, `min_days_notice`, `color`, `sort_order`) VALUES
('Annual Leave', 'مۆڵەتی ساڵانە', 'إجازة سنوية', 30, 1, 1, 0, 3, '#3b82f6', 1),
('Sick Leave', 'مۆڵەتی نەخۆشی', 'إجازة مرضية', 15, 1, 1, 1, 0, '#ef4444', 2),
('Maternity Leave', 'مۆڵەتی منداڵبوون', 'إجازة أمومة', 90, 1, 1, 1, 30, '#ec4899', 3),
('Paternity Leave', 'مۆڵەتی باوکایەتی', 'إجازة أبوة', 5, 1, 1, 1, 7, '#8b5cf6', 4),
('Unpaid Leave', 'مۆڵەتی بێ مووچە', 'إجازة بدون راتب', 0, 0, 1, 0, 7, '#6b7280', 5),
('Marriage Leave', 'مۆڵەتی هاوسەرگیری', 'إجازة زواج', 7, 1, 1, 1, 14, '#f59e0b', 6),
('Bereavement Leave', 'مۆڵەتی سۆزداری', 'إجازة وفاة', 5, 1, 1, 0, 0, '#1f2937', 7),
('Study Leave', 'مۆڵەتی خوێندن', 'إجازة دراسية', 10, 1, 1, 1, 14, '#06b6d4', 8);

-- =====================================================
-- LEAVE BALANCES TABLE
-- =====================================================
DROP TABLE IF EXISTS `leave_balances`;
CREATE TABLE `leave_balances` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `leave_type_id` INT NOT NULL,
    `year` YEAR NOT NULL,
    `total_days` DECIMAL(5,1) DEFAULT 0 COMMENT 'Total allocated days',
    `used_days` DECIMAL(5,1) DEFAULT 0 COMMENT 'Days used',
    `pending_days` DECIMAL(5,1) DEFAULT 0 COMMENT 'Days in pending requests',
    `carried_over` DECIMAL(5,1) DEFAULT 0 COMMENT 'Carried from previous year',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_employee_type_year` (`employee_id`, `leave_type_id`, `year`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- LEAVE REQUESTS TABLE
-- =====================================================
DROP TABLE IF EXISTS `leave_requests`;
CREATE TABLE `leave_requests` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `leave_type_id` INT NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `total_days` DECIMAL(5,1) NOT NULL,
    `reason` TEXT DEFAULT NULL,
    `document_path` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
    `reviewed_by` INT DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `review_notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee` (`employee_id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_dates` (`start_date`, `end_date`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types`(`id`),
    FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- HOLIDAYS TABLE (Public holidays)
-- =====================================================
DROP TABLE IF EXISTS `holidays`;
CREATE TABLE `holidays` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `name_ku` VARCHAR(100) DEFAULT NULL,
    `name_ar` VARCHAR(100) DEFAULT NULL,
    `date` DATE NOT NULL,
    `is_recurring` TINYINT(1) DEFAULT 0 COMMENT 'Repeats every year',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample holidays for Kurdistan Region
INSERT INTO `holidays` (`name`, `name_ku`, `name_ar`, `date`, `is_recurring`) VALUES
('New Year', 'ساڵی نوێ', 'رأس السنة', '2025-01-01', 1),
('Newroz', 'نەورۆز', 'نوروز', '2025-03-21', 1),
('Labour Day', 'ڕۆژی کرێکاران', 'عيد العمال', '2025-05-01', 1),
('Eid al-Fitr', 'جەژنی ڕەمەزان', 'عيد الفطر', '2025-03-30', 0),
('Eid al-Adha', 'جەژنی قوربان', 'عيد الأضحى', '2025-06-06', 0);

-- =====================================================
-- VIEWS FOR LEAVE MANAGEMENT
-- =====================================================

-- View: Leave requests with employee and type info
CREATE OR REPLACE VIEW `vw_leave_requests` AS
SELECT 
    lr.id,
    lr.employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    e.department_id,
    d.name as department_name,
    lr.leave_type_id,
    lt.name as leave_type_name,
    lt.name_ku as leave_type_name_ku,
    lt.name_ar as leave_type_name_ar,
    lt.color as leave_type_color,
    lt.is_paid,
    lr.start_date,
    lr.end_date,
    lr.total_days,
    lr.reason,
    lr.document_path,
    lr.status,
    lr.reviewed_by,
    u.username as reviewer_name,
    lr.reviewed_at,
    lr.review_notes,
    lr.created_at
FROM leave_requests lr
JOIN employees e ON lr.employee_id = e.id
LEFT JOIN departments d ON e.department_id = d.id
JOIN leave_types lt ON lr.leave_type_id = lt.id
LEFT JOIN users u ON lr.reviewed_by = u.id;

-- View: Leave balances with employee and type info
CREATE OR REPLACE VIEW `vw_leave_balances` AS
SELECT 
    lb.id,
    lb.employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    lb.leave_type_id,
    lt.name as leave_type_name,
    lt.name_ku as leave_type_name_ku,
    lt.name_ar as leave_type_name_ar,
    lb.year,
    lb.total_days,
    lb.used_days,
    lb.pending_days,
    lb.carried_over,
    (lb.total_days + lb.carried_over - lb.used_days - lb.pending_days) as available_days
FROM leave_balances lb
JOIN employees e ON lb.employee_id = e.id
JOIN leave_types lt ON lb.leave_type_id = lt.id;

-- View: Pending leave requests count by department
CREATE OR REPLACE VIEW `vw_pending_leaves_by_dept` AS
SELECT 
    d.id as department_id,
    d.name as department_name,
    COUNT(lr.id) as pending_count
FROM departments d
LEFT JOIN employees e ON d.id = e.department_id
LEFT JOIN leave_requests lr ON e.id = lr.employee_id AND lr.status = 'pending'
GROUP BY d.id, d.name;

-- =====================================================
-- INITIALIZE LEAVE BALANCES FOR EXISTING EMPLOYEES
-- =====================================================
-- This creates leave balances for the current year
INSERT INTO `leave_balances` (`employee_id`, `leave_type_id`, `year`, `total_days`)
SELECT 
    e.id,
    lt.id,
    YEAR(CURDATE()),
    lt.days_per_year
FROM employees e
CROSS JOIN leave_types lt
WHERE e.status = 'active' AND lt.status = 'active' AND lt.days_per_year > 0
ON DUPLICATE KEY UPDATE total_days = VALUES(total_days);

-- =====================================================
-- SUMMARY
-- =====================================================
-- Tables created: leave_types, leave_balances, leave_requests, holidays
-- Views created: vw_leave_requests, vw_leave_balances, vw_pending_leaves_by_dept
-- Default data: 8 leave types, 5 holidays, balances for existing employees
-- =====================================================
-- SHINGELBANA EMS - STEP 5 IMPROVEMENTS
-- Employee work history, National ID, Leave hours
-- =====================================================

-- =====================================================
-- 1. EMPLOYEE WORK HISTORY (for re-joining employees)
-- =====================================================
DROP TABLE IF EXISTS `employee_work_history`;
CREATE TABLE `employee_work_history` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `period_number` INT DEFAULT 1 COMMENT 'Employment period (1st, 2nd, 3rd time, etc.)',
    `start_date` DATE NOT NULL,
    `end_date` DATE DEFAULT NULL COMMENT 'NULL if currently employed',
    `reason_for_leaving` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `is_current` TINYINT(1) DEFAULT 1 COMMENT '1 = Current employment',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee` (`employee_id`),
    INDEX `idx_current` (`is_current`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 2. ADD NATIONAL ID COLUMNS TO EMPLOYEES
-- =====================================================
ALTER TABLE `employees` 
    ADD COLUMN `national_id_front` VARCHAR(255) DEFAULT NULL AFTER `photo`,
    ADD COLUMN `national_id_back` VARCHAR(255) DEFAULT NULL AFTER `national_id_front`,
    ADD COLUMN `national_id_merged` VARCHAR(255) DEFAULT NULL AFTER `national_id_back`;

-- =====================================================
-- 3. UPDATE LEAVE SYSTEM FOR HOURS TRACKING
-- =====================================================

-- Update leave_types to use hours instead of days
ALTER TABLE `leave_types`
    ADD COLUMN `hours_per_year` INT DEFAULT 0 COMMENT 'Annual allowance in hours (0 = unlimited)' AFTER `days_per_year`;

-- Update default leave types to use hours (18 days = 144 hours)
UPDATE `leave_types` SET `hours_per_year` = 144 WHERE `name` = 'Annual Leave';
UPDATE `leave_types` SET `hours_per_year` = 120 WHERE `name` = 'Sick Leave'; -- 15 days
UPDATE `leave_types` SET `hours_per_year` = 720 WHERE `name` = 'Maternity Leave'; -- 90 days
UPDATE `leave_types` SET `hours_per_year` = 40 WHERE `name` = 'Paternity Leave'; -- 5 days
UPDATE `leave_types` SET `hours_per_year` = 0 WHERE `name` = 'Unpaid Leave'; -- unlimited
UPDATE `leave_types` SET `hours_per_year` = 56 WHERE `name` = 'Marriage Leave'; -- 7 days
UPDATE `leave_types` SET `hours_per_year` = 40 WHERE `name` = 'Bereavement Leave'; -- 5 days
UPDATE `leave_types` SET `hours_per_year` = 80 WHERE `name` = 'Study Leave'; -- 10 days

-- Update leave_balances to use hours
ALTER TABLE `leave_balances`
    ADD COLUMN `total_hours` DECIMAL(7,2) DEFAULT 0 COMMENT 'Total allocated hours' AFTER `year`,
    ADD COLUMN `used_hours` DECIMAL(7,2) DEFAULT 0 COMMENT 'Hours used' AFTER `total_hours`,
    ADD COLUMN `pending_hours` DECIMAL(7,2) DEFAULT 0 COMMENT 'Hours in pending requests' AFTER `used_hours`,
    ADD COLUMN `carried_over_hours` DECIMAL(7,2) DEFAULT 0 COMMENT 'Hours carried from previous year' AFTER `pending_hours`;

-- Update leave_requests to support hours
ALTER TABLE `leave_requests`
    ADD COLUMN `leave_unit` ENUM('days', 'hours') DEFAULT 'days' AFTER `leave_type_id`,
    ADD COLUMN `total_hours` DECIMAL(7,2) DEFAULT 0 COMMENT 'Total hours (if hours unit)' AFTER `total_days`,
    ADD COLUMN `start_time` TIME DEFAULT NULL COMMENT 'For hour-based leave' AFTER `start_date`,
    ADD COLUMN `end_time` TIME DEFAULT NULL COMMENT 'For hour-based leave' AFTER `end_date`;

-- =====================================================
-- 4. VIEW FOR EMPLOYEE TOTAL EXPERIENCE
-- =====================================================
CREATE OR REPLACE VIEW `vw_employee_experience` AS
SELECT 
    e.id as employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    e.hire_date as current_hire_date,
    (SELECT COUNT(*) FROM employee_work_history WHERE employee_id = e.id) as employment_periods,
    (SELECT SUM(DATEDIFF(COALESCE(end_date, CURDATE()), start_date)) 
     FROM employee_work_history WHERE employee_id = e.id) as total_days_worked,
    DATEDIFF(CURDATE(), e.hire_date) as current_period_days
FROM employees e;

-- =====================================================
-- 5. VIEW FOR LEAVE BALANCES WITH HOURS
-- =====================================================
CREATE OR REPLACE VIEW `vw_leave_balances` AS
SELECT 
    lb.id,
    lb.employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    lb.leave_type_id,
    lt.name as leave_type_name,
    lt.name_ku as leave_type_name_ku,
    lt.name_ar as leave_type_name_ar,
    lb.year,
    lb.total_hours,
    lb.used_hours,
    lb.pending_hours,
    lb.carried_over_hours,
    (lb.total_hours + lb.carried_over_hours - lb.used_hours - lb.pending_hours) as available_hours,
    -- Convert to days (8 hours = 1 day)
    ROUND((lb.total_hours + lb.carried_over_hours - lb.used_hours - lb.pending_hours) / 8, 1) as available_days,
    ROUND(lb.used_hours / 8, 1) as used_days,
    ROUND(lb.total_hours / 8, 1) as total_days
FROM leave_balances lb
JOIN employees e ON lb.employee_id = e.id
JOIN leave_types lt ON lb.leave_type_id = lt.id;

-- =====================================================
-- 6. INITIALIZE WORK HISTORY FOR EXISTING EMPLOYEES
-- =====================================================
INSERT INTO `employee_work_history` (`employee_id`, `period_number`, `start_date`, `is_current`)
SELECT id, 1, hire_date, 1 FROM employees WHERE hire_date IS NOT NULL
ON DUPLICATE KEY UPDATE start_date = VALUES(start_date);

-- =====================================================
-- 7. UPDATE LEAVE BALANCES TO HOURS (144 hours = 18 days)
-- =====================================================
UPDATE `leave_balances` lb
JOIN `leave_types` lt ON lb.leave_type_id = lt.id
SET lb.total_hours = lt.hours_per_year,
    lb.used_hours = lb.used_days * 8,
    lb.pending_hours = lb.pending_days * 8,
    lb.carried_over_hours = lb.carried_over * 8;

-- =====================================================
-- SUMMARY
-- =====================================================
-- New table: employee_work_history
-- Modified: employees (added national_id columns)
-- Modified: leave_types (added hours_per_year)
-- Modified: leave_balances (added hours columns)
-- Modified: leave_requests (added hours support)
-- New view: vw_employee_experience
-- Updated view: vw_leave_balances
-- =====================================================
-- SHINGELBANA EMS - STEP 6: CONTRACTS & REWARDS/PENALTIES
-- Run this AFTER previous SQL files
-- =====================================================

-- =====================================================
-- 1. CONTRACT TYPES TABLE
-- =====================================================
DROP TABLE IF EXISTS `contract_types`;
CREATE TABLE `contract_types` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `name_ku` VARCHAR(100) DEFAULT NULL,
    `name_ar` VARCHAR(100) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `default_duration_months` INT DEFAULT 12,
    `is_renewable` TINYINT(1) DEFAULT 1,
    `probation_days` INT DEFAULT 90 COMMENT 'Probation period in days',
    `notice_period_days` INT DEFAULT 30 COMMENT 'Notice period for termination',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default contract types
INSERT INTO `contract_types` (`name`, `name_ku`, `name_ar`, `default_duration_months`, `probation_days`, `notice_period_days`) VALUES
('Permanent', 'هەمیشەیی', 'دائم', 0, 90, 30),
('Fixed Term', 'کاتی دیاریکراو', 'محدد المدة', 12, 60, 30),
('Temporary', 'کاتی', 'مؤقت', 6, 30, 15),
('Probationary', 'تاقیکردنەوە', 'تجريبي', 3, 0, 7),
('Internship', 'ڕاهێنان', 'تدريب', 3, 0, 7),
('Consultancy', 'ڕاوێژکاری', 'استشاري', 12, 0, 30);

-- =====================================================
-- 2. CONTRACTS TABLE
-- =====================================================
DROP TABLE IF EXISTS `contracts`;
CREATE TABLE `contracts` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `contract_type_id` INT NOT NULL,
    `contract_number` VARCHAR(50) DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE DEFAULT NULL COMMENT 'NULL for permanent contracts',
    `probation_end_date` DATE DEFAULT NULL,
    `salary` DECIMAL(12,2) DEFAULT NULL,
    `salary_currency` VARCHAR(10) DEFAULT 'IQD',
    `salary_type` ENUM('monthly', 'daily', 'hourly', 'project') DEFAULT 'monthly',
    `working_hours_per_day` DECIMAL(4,2) DEFAULT 8.00,
    `working_days_per_week` INT DEFAULT 5,
    `terms` TEXT DEFAULT NULL COMMENT 'Contract terms and conditions',
    `benefits` TEXT DEFAULT NULL COMMENT 'JSON array of benefits',
    `document_path` VARCHAR(255) DEFAULT NULL COMMENT 'Scanned contract file',
    `status` ENUM('draft', 'active', 'expired', 'terminated', 'renewed') DEFAULT 'draft',
    `termination_reason` TEXT DEFAULT NULL,
    `termination_date` DATE DEFAULT NULL,
    `renewed_from_id` INT DEFAULT NULL COMMENT 'Previous contract if renewed',
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee` (`employee_id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_dates` (`start_date`, `end_date`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`contract_type_id`) REFERENCES `contract_types`(`id`),
    FOREIGN KEY (`renewed_from_id`) REFERENCES `contracts`(`id`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 3. REWARD/PENALTY TYPES TABLE
-- =====================================================
DROP TABLE IF EXISTS `reward_penalty_types`;
CREATE TABLE `reward_penalty_types` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `name_ku` VARCHAR(100) DEFAULT NULL,
    `name_ar` VARCHAR(100) DEFAULT NULL,
    `type` ENUM('reward', 'penalty') NOT NULL,
    `category` ENUM('performance', 'attendance', 'behavior', 'safety', 'achievement', 'violation', 'other') DEFAULT 'other',
    `default_amount` DECIMAL(12,2) DEFAULT NULL,
    `amount_type` ENUM('fixed', 'percentage') DEFAULT 'fixed' COMMENT 'percentage = % of salary',
    `description` TEXT DEFAULT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default reward types
INSERT INTO `reward_penalty_types` (`name`, `name_ku`, `name_ar`, `type`, `category`, `default_amount`, `amount_type`) VALUES
('Performance Bonus', 'پاداشتی کارکردن', 'مكافأة الأداء', 'reward', 'performance', NULL, 'percentage'),
('Attendance Bonus', 'پاداشتی ئامادەبوون', 'مكافأة الحضور', 'reward', 'attendance', 50000, 'fixed'),
('Employee of Month', 'کارمەندی مانگ', 'موظف الشهر', 'reward', 'achievement', 100000, 'fixed'),
('Safety Award', 'خەڵاتی سەلامەتی', 'جائزة السلامة', 'reward', 'safety', 75000, 'fixed'),
('Project Completion', 'تەواوکردنی پڕۆژە', 'إنجاز المشروع', 'reward', 'achievement', NULL, 'fixed'),
('Referral Bonus', 'پاداشتی ناساندن', 'مكافأة الإحالة', 'reward', 'other', 200000, 'fixed'),
('Late Arrival', 'دواکەوتن', 'التأخير', 'penalty', 'attendance', 5000, 'fixed'),
('Absence Without Notice', 'نەهاتن بێ ئاگاداری', 'غياب بدون إذن', 'penalty', 'attendance', 25000, 'fixed'),
('Policy Violation', 'پێشێلکردنی یاسا', 'مخالفة السياسة', 'penalty', 'violation', NULL, 'fixed'),
('Safety Violation', 'پێشێلکردنی سەلامەتی', 'مخالفة السلامة', 'penalty', 'safety', 50000, 'fixed'),
('Damage to Property', 'زیان بە موڵک', 'إتلاف الممتلكات', 'penalty', 'violation', NULL, 'fixed'),
('Misconduct', 'هەڵسوکەوتی خراپ', 'سوء السلوك', 'penalty', 'behavior', NULL, 'fixed');

-- =====================================================
-- 4. REWARDS/PENALTIES TABLE
-- =====================================================
DROP TABLE IF EXISTS `rewards_penalties`;
CREATE TABLE `rewards_penalties` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `type_id` INT NOT NULL,
    `date` DATE NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `currency` VARCHAR(10) DEFAULT 'IQD',
    `reason` TEXT DEFAULT NULL,
    `reference_number` VARCHAR(50) DEFAULT NULL,
    `document_path` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'paid', 'cancelled') DEFAULT 'pending',
    `approved_by` INT DEFAULT NULL,
    `approved_at` DATETIME DEFAULT NULL,
    `paid_date` DATE DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee` (`employee_id`),
    INDEX `idx_type` (`type_id`),
    INDEX `idx_date` (`date`),
    INDEX `idx_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`type_id`) REFERENCES `reward_penalty_types`(`id`),
    FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 5. VIEWS
-- =====================================================

-- View: Contracts with employee and type info
CREATE OR REPLACE VIEW `vw_contracts` AS
SELECT 
    c.id,
    c.contract_number,
    c.employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    e.department_id,
    d.name as department_name,
    c.contract_type_id,
    ct.name as contract_type_name,
    ct.name_ku as contract_type_name_ku,
    c.start_date,
    c.end_date,
    c.probation_end_date,
    c.salary,
    c.salary_currency,
    c.salary_type,
    c.status,
    c.termination_date,
    c.renewed_from_id,
    DATEDIFF(COALESCE(c.end_date, CURDATE()), c.start_date) as contract_days,
    CASE 
        WHEN c.end_date IS NOT NULL AND c.end_date < CURDATE() AND c.status = 'active' THEN 'expired'
        WHEN c.end_date IS NOT NULL AND DATEDIFF(c.end_date, CURDATE()) <= 30 AND c.status = 'active' THEN 'expiring_soon'
        ELSE c.status
    END as calculated_status,
    c.created_at
FROM contracts c
JOIN employees e ON c.employee_id = e.id
LEFT JOIN departments d ON e.department_id = d.id
JOIN contract_types ct ON c.contract_type_id = ct.id;

-- View: Rewards/Penalties with employee and type info
CREATE OR REPLACE VIEW `vw_rewards_penalties` AS
SELECT 
    rp.id,
    rp.employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    e.department_id,
    d.name as department_name,
    rp.type_id,
    rpt.name as type_name,
    rpt.name_ku as type_name_ku,
    rpt.name_ar as type_name_ar,
    rpt.type as reward_or_penalty,
    rpt.category,
    rp.date,
    rp.amount,
    rp.currency,
    rp.reason,
    rp.reference_number,
    rp.status,
    rp.approved_by,
    u.username as approved_by_name,
    rp.approved_at,
    rp.paid_date,
    rp.created_at
FROM rewards_penalties rp
JOIN employees e ON rp.employee_id = e.id
LEFT JOIN departments d ON e.department_id = d.id
JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
LEFT JOIN users u ON rp.approved_by = u.id;

-- View: Employee rewards/penalties summary
CREATE OR REPLACE VIEW `vw_employee_rewards_summary` AS
SELECT 
    e.id as employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    COALESCE(SUM(CASE WHEN rpt.type = 'reward' AND rp.status IN ('approved', 'paid') THEN rp.amount ELSE 0 END), 0) as total_rewards,
    COALESCE(SUM(CASE WHEN rpt.type = 'penalty' AND rp.status IN ('approved', 'paid') THEN rp.amount ELSE 0 END), 0) as total_penalties,
    COUNT(CASE WHEN rpt.type = 'reward' THEN 1 END) as reward_count,
    COUNT(CASE WHEN rpt.type = 'penalty' THEN 1 END) as penalty_count
FROM employees e
LEFT JOIN rewards_penalties rp ON e.id = rp.employee_id
LEFT JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
GROUP BY e.id, e.employee_code, e.first_name, e.last_name;

-- View: Contracts expiring soon (within 30 days)
CREATE OR REPLACE VIEW `vw_contracts_expiring` AS
SELECT * FROM vw_contracts 
WHERE end_date IS NOT NULL 
  AND end_date >= CURDATE() 
  AND end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
  AND status = 'active';

-- =====================================================
-- 6. ADD PERMISSIONS FOR CONTRACTS & REWARDS
-- =====================================================
INSERT INTO `permissions` (`name`, `display_name`, `description`, `module`, `sort_order`) VALUES
('contracts.view_all', 'View All Contracts', 'View all employee contracts', 'contracts', 601),
('contracts.view_department', 'View Department Contracts', 'View contracts in own department', 'contracts', 602),
('contracts.view_own', 'View Own Contract', 'View own contract details', 'contracts', 603),
('contracts.create', 'Create Contract', 'Create new contracts', 'contracts', 604),
('contracts.edit', 'Edit Contract', 'Edit contract details', 'contracts', 605),
('contracts.terminate', 'Terminate Contract', 'Terminate employee contracts', 'contracts', 606),
('contracts.renew', 'Renew Contract', 'Renew expiring contracts', 'contracts', 607),
('rewards.view_all', 'View All Rewards/Penalties', 'View all rewards and penalties', 'rewards', 701),
('rewards.view_department', 'View Department Rewards', 'View rewards in own department', 'rewards', 702),
('rewards.view_own', 'View Own Rewards', 'View own rewards and penalties', 'rewards', 703),
('rewards.create', 'Create Reward/Penalty', 'Issue rewards or penalties', 'rewards', 704),
('rewards.approve', 'Approve Rewards/Penalties', 'Approve pending rewards/penalties', 'rewards', 705),
('rewards.configure_types', 'Configure Types', 'Manage reward/penalty types', 'rewards', 706);

-- Assign permissions to roles
-- Super Admin (role 1) - all permissions
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, id FROM permissions WHERE name LIKE 'contracts.%' OR name LIKE 'rewards.%';

-- Admin (role 2) - all except configure
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, id FROM permissions WHERE (name LIKE 'contracts.%' OR name LIKE 'rewards.%') AND name NOT LIKE '%.configure%';

-- Manager (role 3) - view department, create, approve
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, id FROM permissions WHERE name IN ('contracts.view_department', 'contracts.view_own', 'rewards.view_department', 'rewards.view_own', 'rewards.create', 'rewards.approve');

-- Employee (role 4) - view own only
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 4, id FROM permissions WHERE name IN ('contracts.view_own', 'rewards.view_own');

-- =====================================================
-- SUMMARY
-- =====================================================
-- Tables: contract_types, contracts, reward_penalty_types, rewards_penalties
-- Views: vw_contracts, vw_rewards_penalties, vw_employee_rewards_summary, vw_contracts_expiring
-- Permissions: 14 new permissions for contracts and rewards modules
-- =====================================================
-- SHINGELBANA EMS - STEP 7: REPORTS & ANALYTICS
-- Configuration and saved reports
-- =====================================================

-- =====================================================
-- 1. SAVED REPORTS TABLE (for scheduled/favorite reports)
-- =====================================================
DROP TABLE IF EXISTS `saved_reports`;
CREATE TABLE `saved_reports` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `report_type` VARCHAR(50) NOT NULL COMMENT 'employees, attendance, leaves, contracts, rewards',
    `parameters` TEXT DEFAULT NULL COMMENT 'JSON parameters',
    `created_by` INT NOT NULL,
    `is_public` TINYINT(1) DEFAULT 0 COMMENT '1 = visible to all with permission',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_type` (`report_type`),
    INDEX `idx_user` (`created_by`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 2. REPORT PERMISSIONS
-- =====================================================
INSERT INTO `permissions` (`name`, `display_name`, `description`, `module`, `sort_order`) VALUES
('reports.view_all', 'View All Reports', 'Access all report types', 'reports', 801),
('reports.view_department', 'View Department Reports', 'View reports for own department', 'reports', 802),
('reports.export_pdf', 'Export PDF', 'Export reports to PDF', 'reports', 803),
('reports.export_excel', 'Export Excel', 'Export reports to Excel/CSV', 'reports', 804),
('reports.save_reports', 'Save Reports', 'Save report configurations', 'reports', 805);

-- Assign to roles
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, id FROM permissions WHERE name LIKE 'reports.%';

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, id FROM permissions WHERE name LIKE 'reports.%';

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, id FROM permissions WHERE name IN ('reports.view_department', 'reports.export_pdf', 'reports.export_excel');

-- =====================================================
-- 3. ANALYTICS VIEWS
-- =====================================================

-- Monthly attendance summary
CREATE OR REPLACE VIEW `vw_monthly_attendance_summary` AS
SELECT 
    DATE_FORMAT(date, '%Y-%m') as month,
    COUNT(DISTINCT employee_id) as total_employees,
    COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
    COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_count,
    COUNT(CASE WHEN status = 'late' THEN 1 END) as late_count,
    COUNT(CASE WHEN status = 'on_leave' THEN 1 END) as on_leave_count,
    ROUND(AVG(CASE WHEN work_hours > 0 THEN work_hours END), 2) as avg_work_hours
FROM attendance
GROUP BY DATE_FORMAT(date, '%Y-%m');

-- Employee attendance rate
CREATE OR REPLACE VIEW `vw_employee_attendance_rate` AS
SELECT 
    e.id as employee_id,
    e.employee_code,
    CONCAT(e.first_name, ' ', e.last_name) as employee_name,
    d.name as department_name,
    COUNT(a.id) as total_days,
    COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present_days,
    COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late_days,
    COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_days,
    ROUND(COUNT(CASE WHEN a.status IN ('present', 'late') THEN 1 END) * 100.0 / NULLIF(COUNT(a.id), 0), 1) as attendance_rate
FROM employees e
LEFT JOIN departments d ON e.department_id = d.id
LEFT JOIN attendance a ON e.id = a.employee_id
WHERE e.status = 'active'
GROUP BY e.id, e.employee_code, e.first_name, e.last_name, d.name;

-- Department statistics
CREATE OR REPLACE VIEW `vw_department_statistics` AS
SELECT 
    d.id as department_id,
    d.name as department_name,
    COUNT(DISTINCT e.id) as employee_count,
    COUNT(DISTINCT CASE WHEN e.status = 'active' THEN e.id END) as active_employees,
    COUNT(DISTINCT c.id) as active_contracts,
    COALESCE(SUM(CASE WHEN rpt.type = 'reward' AND rp.status IN ('approved', 'paid') THEN rp.amount END), 0) as total_rewards,
    COALESCE(SUM(CASE WHEN rpt.type = 'penalty' AND rp.status IN ('approved', 'paid') THEN rp.amount END), 0) as total_penalties
FROM departments d
LEFT JOIN employees e ON d.id = e.department_id
LEFT JOIN contracts c ON e.id = c.employee_id AND c.status = 'active'
LEFT JOIN rewards_penalties rp ON e.id = rp.employee_id
LEFT JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
WHERE d.status = 'active'
GROUP BY d.id, d.name;

-- Leave usage by type
CREATE OR REPLACE VIEW `vw_leave_usage_by_type` AS
SELECT 
    lt.id as leave_type_id,
    lt.name as leave_type_name,
    lt.color,
    COUNT(lr.id) as total_requests,
    COUNT(CASE WHEN lr.status = 'approved' THEN 1 END) as approved_requests,
    COUNT(CASE WHEN lr.status = 'rejected' THEN 1 END) as rejected_requests,
    COUNT(CASE WHEN lr.status = 'pending' THEN 1 END) as pending_requests,
    COALESCE(SUM(CASE WHEN lr.status = 'approved' THEN lr.total_hours END), 0) as total_hours_used
FROM leave_types lt
LEFT JOIN leave_requests lr ON lt.id = lr.leave_type_id
GROUP BY lt.id, lt.name, lt.color;

-- Contract status summary
CREATE OR REPLACE VIEW `vw_contract_summary` AS
SELECT 
    ct.name as contract_type,
    COUNT(c.id) as total_contracts,
    COUNT(CASE WHEN c.status = 'active' THEN 1 END) as active_count,
    COUNT(CASE WHEN c.status = 'draft' THEN 1 END) as draft_count,
    COUNT(CASE WHEN c.status = 'expired' THEN 1 END) as expired_count,
    COUNT(CASE WHEN c.status = 'terminated' THEN 1 END) as terminated_count,
    COUNT(CASE WHEN c.end_date IS NOT NULL AND c.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND c.status = 'active' THEN 1 END) as expiring_soon
FROM contract_types ct
LEFT JOIN contracts c ON ct.id = c.contract_type_id
GROUP BY ct.id, ct.name;

-- =====================================================
-- SUMMARY
-- =====================================================
-- Table: saved_reports
-- Permissions: 5 new permissions for reports module
-- Views: vw_monthly_attendance_summary, vw_employee_attendance_rate, 
--        vw_department_statistics, vw_leave_usage_by_type, vw_contract_summary
-- =====================================================
-- SHINGELBANA EMS - STEP 8: NOTIFICATIONS & MESSAGES
-- System alerts, internal messaging, notification preferences
-- =====================================================

-- =====================================================
-- 1. NOTIFICATIONS TABLE
-- =====================================================
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NOT NULL COMMENT 'Recipient user',
    `type` VARCHAR(50) NOT NULL COMMENT 'leave_request, contract_expiry, reward, announcement, etc.',
    `title` VARCHAR(255) NOT NULL,
    `message` TEXT NOT NULL,
    `link` VARCHAR(255) DEFAULT NULL COMMENT 'URL to related page',
    `icon` VARCHAR(50) DEFAULT '🔔',
    `priority` ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
    `is_read` TINYINT(1) DEFAULT 0,
    `read_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_type` (`type`),
    INDEX `idx_read` (`is_read`),
    INDEX `idx_created` (`created_at`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 2. MESSAGES TABLE (Internal Messaging)
-- =====================================================
DROP TABLE IF EXISTS `messages`;
CREATE TABLE `messages` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `sender_id` INT NOT NULL,
    `recipient_id` INT NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body` TEXT NOT NULL,
    `parent_id` INT DEFAULT NULL COMMENT 'For replies/threading',
    `is_read` TINYINT(1) DEFAULT 0,
    `read_at` DATETIME DEFAULT NULL,
    `is_starred` TINYINT(1) DEFAULT 0,
    `is_archived` TINYINT(1) DEFAULT 0,
    `deleted_by_sender` TINYINT(1) DEFAULT 0,
    `deleted_by_recipient` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sender` (`sender_id`),
    INDEX `idx_recipient` (`recipient_id`),
    INDEX `idx_parent` (`parent_id`),
    INDEX `idx_read` (`is_read`),
    FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`recipient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`parent_id`) REFERENCES `messages`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 3. ANNOUNCEMENTS TABLE (Company-wide)
-- =====================================================
DROP TABLE IF EXISTS `announcements`;
CREATE TABLE `announcements` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `title` VARCHAR(255) NOT NULL,
    `content` TEXT NOT NULL,
    `type` ENUM('info', 'warning', 'success', 'danger') DEFAULT 'info',
    `target_audience` ENUM('all', 'department', 'role') DEFAULT 'all',
    `target_id` INT DEFAULT NULL COMMENT 'department_id or role_id if targeted',
    `start_date` DATE DEFAULT NULL,
    `end_date` DATE DEFAULT NULL,
    `is_pinned` TINYINT(1) DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_active` (`is_active`),
    INDEX `idx_dates` (`start_date`, `end_date`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 4. NOTIFICATION PREFERENCES
-- =====================================================
DROP TABLE IF EXISTS `notification_preferences`;
CREATE TABLE `notification_preferences` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `notification_type` VARCHAR(50) NOT NULL,
    `email_enabled` TINYINT(1) DEFAULT 1,
    `push_enabled` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `user_type` (`user_id`, `notification_type`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 5. EMAIL QUEUE (For background email sending)
-- =====================================================
DROP TABLE IF EXISTS `email_queue`;
CREATE TABLE `email_queue` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `to_email` VARCHAR(255) NOT NULL,
    `to_name` VARCHAR(255) DEFAULT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body` TEXT NOT NULL,
    `status` ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    `attempts` INT DEFAULT 0,
    `error_message` TEXT DEFAULT NULL,
    `sent_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- 6. NOTIFICATION PERMISSIONS
-- =====================================================
INSERT INTO `permissions` (`name`, `display_name`, `description`, `module`, `sort_order`) VALUES
('notifications.view_own', 'View Own Notifications', 'View own notifications', 'notifications', 901),
('notifications.manage_all', 'Manage All Notifications', 'Manage system notifications', 'notifications', 902),
('messages.send', 'Send Messages', 'Send internal messages', 'messages', 903),
('messages.view_own', 'View Own Messages', 'View own messages', 'messages', 904),
('announcements.create', 'Create Announcements', 'Create company announcements', 'announcements', 905),
('announcements.manage', 'Manage Announcements', 'Edit and delete announcements', 'announcements', 906);

-- Assign to roles
-- Super Admin & Admin - all permissions
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, id FROM permissions WHERE name LIKE 'notifications.%' OR name LIKE 'messages.%' OR name LIKE 'announcements.%';

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, id FROM permissions WHERE name LIKE 'notifications.%' OR name LIKE 'messages.%' OR name LIKE 'announcements.%';

-- Manager - can send messages and create announcements for department
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, id FROM permissions WHERE name IN ('notifications.view_own', 'messages.send', 'messages.view_own', 'announcements.create');

-- Employee - view own notifications and messages
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 4, id FROM permissions WHERE name IN ('notifications.view_own', 'messages.send', 'messages.view_own');

-- =====================================================
-- 7. VIEWS
-- =====================================================

-- Unread notifications count per user
CREATE OR REPLACE VIEW `vw_unread_notifications` AS
SELECT 
    user_id,
    COUNT(*) as unread_count,
    COUNT(CASE WHEN priority = 'urgent' THEN 1 END) as urgent_count,
    COUNT(CASE WHEN priority = 'high' THEN 1 END) as high_count
FROM notifications
WHERE is_read = 0
GROUP BY user_id;

-- Unread messages count per user
CREATE OR REPLACE VIEW `vw_unread_messages` AS
SELECT 
    recipient_id as user_id,
    COUNT(*) as unread_count
FROM messages
WHERE is_read = 0 AND deleted_by_recipient = 0
GROUP BY recipient_id;

-- Active announcements
CREATE OR REPLACE VIEW `vw_active_announcements` AS
SELECT 
    a.*,
    u.username as created_by_name
FROM announcements a
JOIN users u ON a.created_by = u.id
WHERE a.is_active = 1
  AND (a.start_date IS NULL OR a.start_date <= CURDATE())
  AND (a.end_date IS NULL OR a.end_date >= CURDATE())
ORDER BY a.is_pinned DESC, a.created_at DESC;

-- =====================================================
-- 8. SAMPLE DATA
-- =====================================================

-- Sample announcement
INSERT INTO `announcements` (`title`, `content`, `type`, `is_pinned`, `created_by`) VALUES
('Welcome to Shingelbana EMS', 'Welcome to the new Employee Management System! Please explore the features and let us know if you have any questions.', 'success', 1, 1);

-- =====================================================
-- SUMMARY
-- =====================================================
-- Tables: notifications, messages, announcements, notification_preferences, email_queue
-- Permissions: 6 new permissions
-- Views: vw_unread_notifications, vw_unread_messages, vw_active_announcements
