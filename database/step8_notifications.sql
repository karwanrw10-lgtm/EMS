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
