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
