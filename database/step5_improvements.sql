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
