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
