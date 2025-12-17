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
