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
