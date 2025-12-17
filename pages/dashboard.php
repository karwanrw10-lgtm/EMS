<?php
/**
 * Dashboard - Employee Management System
 * Role-specific dashboard views
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

define('PAGE_TITLE', __('nav_dashboard'));

// Get current user's role and employee info
$userRole = $_SESSION['role_id'] ?? 0;
$isAdmin = in_array($userRole, [1, 2]); // Super Admin or Admin
$isManager = $userRole == 3;
$isEmployee = in_array($userRole, [4, 5, 6]); // Employee, Contract, Daily

// Get user's employee record if exists
$myEmployee = null;
$myDepartment = null;
try {
    $stmt = db()->prepare("
        SELECT e.*, d.name as department_name 
        FROM employees e 
        LEFT JOIN departments d ON e.department_id = d.id 
        WHERE e.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $myEmployee = $stmt->fetch();
    
    if ($myEmployee) {
        $myDepartment = $myEmployee['department_id'];
    }
} catch (Exception $e) {}

// =====================================================
// ADMIN STATISTICS (System-wide)
// =====================================================
$adminStats = [];
if ($isAdmin) {
    try {
        // Total employees by type
        $stmt = db()->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN employment_type = 'permanent' THEN 1 ELSE 0 END) as permanent,
                SUM(CASE WHEN employment_type = 'contract' THEN 1 ELSE 0 END) as contract,
                SUM(CASE WHEN employment_type = 'daily' THEN 1 ELSE 0 END) as daily
            FROM employees WHERE status = 'active'
        ");
        $adminStats['employees'] = $stmt->fetch();
        
        // Today's attendance
        $stmt = db()->query("
            SELECT 
                COUNT(DISTINCT a.employee_id) as total_checked,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'on_leave' THEN 1 ELSE 0 END) as on_leave,
                SUM(CASE WHEN a.check_out IS NOT NULL THEN 1 ELSE 0 END) as checked_out
            FROM attendance a
            WHERE a.date = CURDATE()
        ");
        $adminStats['attendance'] = $stmt->fetch();
        
        // Department count
        $adminStats['departments'] = db()->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
        
        // Pending leave requests
        $adminStats['pending_leaves'] = db()->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
        
        // Expiring contracts (30 days)
        try {
            $adminStats['expiring_contracts'] = db()->query("
                SELECT COUNT(*) FROM contracts 
                WHERE status = 'active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            ")->fetchColumn();
        } catch (Exception $e) {
            $adminStats['expiring_contracts'] = 0;
        }
        
        // Recent check-ins
        $stmt = db()->query("
            SELECT e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as name, 
                   e.employment_type, a.check_in, a.check_out, a.status, d.name as dept
            FROM attendance a
            JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE a.date = CURDATE()
            ORDER BY a.check_in DESC LIMIT 10
        ");
        $adminStats['recent_checkins'] = $stmt->fetchAll();
        
    } catch (Exception $e) {}
}

// =====================================================
// MANAGER STATISTICS (Department-focused)
// =====================================================
$managerStats = [];
if ($isManager && $myDepartment) {
    try {
        // Department employees
        $stmt = db()->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN employment_type = 'permanent' THEN 1 ELSE 0 END) as permanent,
                SUM(CASE WHEN employment_type = 'contract' THEN 1 ELSE 0 END) as contract,
                SUM(CASE WHEN employment_type = 'daily' THEN 1 ELSE 0 END) as daily
            FROM employees WHERE status = 'active' AND department_id = ?
        ");
        $stmt->execute([$myDepartment]);
        $managerStats['employees'] = $stmt->fetch();
        
        // Today's attendance in department
        $stmt = db()->prepare("
            SELECT 
                COUNT(DISTINCT a.employee_id) as total_checked,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'on_leave' THEN 1 ELSE 0 END) as on_leave
            FROM attendance a
            JOIN employees e ON a.employee_id = e.id
            WHERE a.date = CURDATE() AND e.department_id = ?
        ");
        $stmt->execute([$myDepartment]);
        $managerStats['attendance'] = $stmt->fetch();
        
        // Pending leave requests in department
        $stmt = db()->prepare("
            SELECT COUNT(*) FROM leave_requests lr
            JOIN employees e ON lr.employee_id = e.id
            WHERE lr.status = 'pending' AND e.department_id = ?
        ");
        $stmt->execute([$myDepartment]);
        $managerStats['pending_leaves'] = $stmt->fetchColumn();
        
        // Department employee list with today's status
        $stmt = db()->prepare("
            SELECT e.id, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as name,
                   e.employment_type, a.check_in, a.check_out, a.status as attendance_status
            FROM employees e
            LEFT JOIN attendance a ON e.id = a.employee_id AND a.date = CURDATE()
            WHERE e.status = 'active' AND e.department_id = ?
            ORDER BY e.first_name
        ");
        $stmt->execute([$myDepartment]);
        $managerStats['employees_list'] = $stmt->fetchAll();
        
    } catch (Exception $e) {}
}

// =====================================================
// EMPLOYEE STATISTICS (Personal view)
// =====================================================
$employeeStats = [];
if ($myEmployee) {
    try {
        // Today's attendance
        $stmt = db()->prepare("SELECT * FROM attendance WHERE employee_id = ? AND date = CURDATE()");
        $stmt->execute([$myEmployee['id']]);
        $employeeStats['today_attendance'] = $stmt->fetch();
        
        // This month attendance summary
        $stmt = db()->prepare("
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'on_leave' THEN 1 ELSE 0 END) as on_leave
            FROM attendance 
            WHERE employee_id = ? AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())
        ");
        $stmt->execute([$myEmployee['id']]);
        $employeeStats['month_summary'] = $stmt->fetch();
        
        // Leave balance
        $stmt = db()->prepare("
            SELECT lt.name, lt.color, lb.balance_hours, lb.used_hours
            FROM leave_balances lb
            JOIN leave_types lt ON lb.leave_type_id = lt.id
            WHERE lb.employee_id = ? AND lb.year = YEAR(CURDATE())
        ");
        $stmt->execute([$myEmployee['id']]);
        $employeeStats['leave_balances'] = $stmt->fetchAll();
        
        // Pending leave requests
        $stmt = db()->prepare("SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND status = 'pending'");
        $stmt->execute([$myEmployee['id']]);
        $employeeStats['pending_leaves'] = $stmt->fetchColumn();
        
        // Recent attendance
        $stmt = db()->prepare("
            SELECT date, check_in, check_out, status, 
                   TIMEDIFF(check_out, check_in) as hours_worked
            FROM attendance 
            WHERE employee_id = ? 
            ORDER BY date DESC LIMIT 7
        ");
        $stmt->execute([$myEmployee['id']]);
        $employeeStats['recent_attendance'] = $stmt->fetchAll();
        
        // Contract info (for contract employees)
        if ($myEmployee['employment_type'] === 'contract') {
            try {
                $stmt = db()->prepare("
                    SELECT c.*, ct.name as contract_type_name
                    FROM contracts c
                    JOIN contract_types ct ON c.contract_type_id = ct.id
                    WHERE c.employee_id = ? AND c.status = 'active'
                    ORDER BY c.end_date DESC LIMIT 1
                ");
                $stmt->execute([$myEmployee['id']]);
                $employeeStats['contract'] = $stmt->fetch();
            } catch (Exception $e) {}
        }
        
        // Rewards/Penalties this year
        try {
            $stmt = db()->prepare("
                SELECT 
                    SUM(CASE WHEN reward_or_penalty = 'reward' AND status IN ('approved', 'paid') THEN amount ELSE 0 END) as total_rewards,
                    SUM(CASE WHEN reward_or_penalty = 'penalty' AND status IN ('approved', 'paid') THEN amount ELSE 0 END) as total_penalties
                FROM rewards_penalties 
                WHERE employee_id = ? AND YEAR(issue_date) = YEAR(CURDATE())
            ");
            $stmt->execute([$myEmployee['id']]);
            $employeeStats['rewards'] = $stmt->fetch();
        } catch (Exception $e) {
            $employeeStats['rewards'] = ['total_rewards' => 0, 'total_penalties' => 0];
        }
        
    } catch (Exception $e) {}
}

// =====================================================
// ANNOUNCEMENTS (For all users)
// =====================================================
$announcements = [];
try {
    $check = db()->query("SHOW TABLES LIKE 'announcements'");
    if ($check->rowCount() > 0) {
        $myRoleIds = [];
        $stmt = db()->prepare("SELECT role_id FROM user_roles WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $myRoleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $roleFilter = count($myRoleIds) ? implode(',', array_map('intval', $myRoleIds)) : '0';
        
        $sql = "SELECT a.*, u.username as author
                FROM announcements a
                JOIN users u ON a.created_by = u.id
                WHERE a.is_active = 1
                  AND (a.start_date IS NULL OR a.start_date <= CURDATE())
                  AND (a.end_date IS NULL OR a.end_date >= CURDATE())
                  AND (
                      a.target_audience = 'all'
                      OR (a.target_audience = 'department' AND a.target_id = ?)
                      OR (a.target_audience = 'role' AND a.target_id IN ($roleFilter))
                  )
                ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT 3";
        $stmt = db()->prepare($sql);
        $stmt->execute([$myDepartment ?? 0]);
        $announcements = $stmt->fetchAll();
    }
} catch (Exception $e) {}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<style>
.welcome-card {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: #fff;
    border-radius: 16px;
    padding: 32px;
    margin-bottom: 24px;
}
.welcome-card h2 { font-size: 28px; margin-bottom: 8px; }
.welcome-card .subtitle { opacity: 0.9; font-size: 16px; }
.welcome-meta { display: flex; gap: 32px; margin-top: 20px; flex-wrap: wrap; }
.welcome-meta-item span { display: block; opacity: 0.7; font-size: 12px; text-transform: uppercase; }
.welcome-meta-item strong { font-size: 18px; }

.quick-stat { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
.quick-stat-value { font-size: 32px; font-weight: 700; }
.quick-stat-label { color: var(--gray-500); font-size: 13px; margin-top: 4px; }
.quick-stat.primary .quick-stat-value { color: var(--primary); }
.quick-stat.success .quick-stat-value { color: var(--success); }
.quick-stat.warning .quick-stat-value { color: var(--warning); }
.quick-stat.danger .quick-stat-value { color: var(--danger); }

.announcement-item { 
    padding: 16px; 
    border-radius: 8px; 
    margin-bottom: 12px;
    border-left: 4px solid var(--info);
    background: #f8fafc;
}
.announcement-item.type-warning { border-color: var(--warning); background: #fffbeb; }
.announcement-item.type-success { border-color: var(--success); background: #f0fdf4; }
.announcement-item.type-danger { border-color: var(--danger); background: #fef2f2; }
.announcement-item.type-info { background: #eff6ff; }

.checkin-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 16px 32px;
    font-size: 18px;
    font-weight: 600;
    border-radius: 12px;
    text-decoration: none;
    transition: all 0.2s;
}
.checkin-btn.checkin { background: var(--success); color: #fff; }
.checkin-btn.checkout { background: var(--warning); color: #fff; }
.checkin-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.2); }

.status-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 8px; }
.status-dot.present { background: var(--success); }
.status-dot.late { background: var(--warning); }
.status-dot.absent { background: var(--danger); }
.status-dot.on_leave { background: var(--info); }

.leave-balance-bar { height: 8px; background: var(--gray-200); border-radius: 4px; overflow: hidden; margin-top: 8px; }
.leave-balance-fill { height: 100%; border-radius: 4px; }

.contract-alert { padding: 16px; border-radius: 12px; background: linear-gradient(135deg, #fef3c7, #fde68a); border: 1px solid #f59e0b; }
.contract-alert.expiring { background: linear-gradient(135deg, #fee2e2, #fecaca); border-color: #ef4444; }
</style>

<!-- Welcome Card -->
<div class="welcome-card">
    <h2><?php echo __('dashboard_welcome'); ?>, <?php echo e($_SESSION['username']); ?>! 👋</h2>
    <p class="subtitle"><?php echo date('l, F j, Y'); ?></p>
    <div class="welcome-meta">
        <div class="welcome-meta-item">
            <span><?php echo __('role'); ?></span>
            <strong><?php echo e(getUserRoleDisplay()); ?></strong>
        </div>
        <?php if ($myEmployee): ?>
        <div class="welcome-meta-item">
            <span><?php echo __('employee_code'); ?></span>
            <strong><?php echo e($myEmployee['employee_code']); ?></strong>
        </div>
        <div class="welcome-meta-item">
            <span><?php echo __('department'); ?></span>
            <strong><?php echo e($myEmployee['department_name'] ?? '-'); ?></strong>
        </div>
        <?php endif; ?>
        <div class="welcome-meta-item">
            <span><?php echo __('time'); ?></span>
            <strong id="current-time"><?php echo date('H:i:s'); ?></strong>
        </div>
    </div>
</div>

<?php 
// =====================================================
// ADMIN/SUPER ADMIN DASHBOARD
// =====================================================
if ($isAdmin): ?>

<!-- Admin Stats Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="quick-stat primary">
        <div class="quick-stat-value"><?php echo $adminStats['employees']['total'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_total_employees'); ?></div>
    </div>
    <div class="quick-stat success">
        <div class="quick-stat-value"><?php echo ($adminStats['attendance']['present'] ?? 0) + ($adminStats['attendance']['late'] ?? 0); ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_present_today'); ?></div>
    </div>
    <div class="quick-stat warning">
        <div class="quick-stat-value"><?php echo $adminStats['attendance']['late'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_late'); ?></div>
    </div>
    <div class="quick-stat danger">
        <div class="quick-stat-value"><?php echo $adminStats['pending_leaves'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('leaves_pending'); ?></div>
    </div>
    <div class="quick-stat">
        <div class="quick-stat-value"><?php echo $adminStats['expiring_contracts'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('contracts_expiring'); ?></div>
    </div>
    <div class="quick-stat">
        <div class="quick-stat-value"><?php echo $adminStats['departments'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_departments'); ?></div>
    </div>
</div>

<!-- Employee Type Breakdown -->
<div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 24px;">
    <div class="card" style="text-align: center; padding: 20px;">
        <div style="font-size: 48px;">👔</div>
        <div style="font-size: 28px; font-weight: 700; color: var(--primary);"><?php echo $adminStats['employees']['permanent'] ?? 0; ?></div>
        <div style="color: var(--gray-500);"><?php echo __('dashboard_permanent'); ?></div>
    </div>
    <div class="card" style="text-align: center; padding: 20px;">
        <div style="font-size: 48px;">📋</div>
        <div style="font-size: 28px; font-weight: 700; color: var(--warning);"><?php echo $adminStats['employees']['contract'] ?? 0; ?></div>
        <div style="color: var(--gray-500);"><?php echo __('dashboard_contract'); ?></div>
    </div>
    <div class="card" style="text-align: center; padding: 20px;">
        <div style="font-size: 48px;">🕐</div>
        <div style="font-size: 28px; font-weight: 700; color: var(--info);"><?php echo $adminStats['employees']['daily'] ?? 0; ?></div>
        <div style="color: var(--gray-500);"><?php echo __('dashboard_daily'); ?></div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
    <!-- Recent Check-ins -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('dashboard_recent_activity'); ?></h3>
            <a href="attendance.php" class="btn btn-secondary btn-sm"><?php echo __('action_view_all'); ?></a>
        </div>
        <div class="card-body">
            <?php if (!empty($adminStats['recent_checkins'])): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><?php echo __('employee'); ?></th>
                            <th><?php echo __('department'); ?></th>
                            <th><?php echo __('attendance_checkin'); ?></th>
                            <th><?php echo __('attendance_checkout'); ?></th>
                            <th><?php echo __('status'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($adminStats['recent_checkins'] as $row): ?>
                        <tr>
                            <td>
                                <strong><?php echo e($row['employee_code']); ?></strong><br>
                                <small><?php echo e($row['name']); ?></small>
                            </td>
                            <td><?php echo e($row['dept'] ?? '-'); ?></td>
                            <td><?php echo $row['check_in'] ? date('H:i', strtotime($row['check_in'])) : '-'; ?></td>
                            <td><?php echo $row['check_out'] ? date('H:i', strtotime($row['check_out'])) : '-'; ?></td>
                            <td>
                                <span class="status-dot <?php echo $row['status']; ?>"></span>
                                <?php echo __('attendance_' . $row['status']); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('no_data'); ?></p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Quick Actions -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('dashboard_quick_actions'); ?></h3>
        </div>
        <div class="card-body">
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <a href="employees.php?action=add" class="btn btn-primary">➕ <?php echo __('dashboard_add_employee'); ?></a>
                <a href="attendance.php" class="btn btn-secondary">🕐 <?php echo __('nav_attendance'); ?></a>
                <a href="leaves.php" class="btn btn-secondary">📅 <?php echo __('nav_leaves'); ?></a>
                <a href="contracts.php" class="btn btn-secondary">📋 <?php echo __('nav_contracts'); ?></a>
                <a href="reports.php" class="btn btn-secondary">📊 <?php echo __('nav_reports'); ?></a>
                <a href="settings.php" class="btn btn-secondary">⚙️ <?php echo __('nav_settings'); ?></a>
            </div>
        </div>
    </div>
</div>

<?php 
// =====================================================
// MANAGER DASHBOARD
// =====================================================
elseif ($isManager && $myDepartment): ?>

<!-- Manager Stats -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="quick-stat primary">
        <div class="quick-stat-value"><?php echo $managerStats['employees']['total'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('department'); ?> <?php echo __('employees'); ?></div>
    </div>
    <div class="quick-stat success">
        <div class="quick-stat-value"><?php echo ($managerStats['attendance']['present'] ?? 0) + ($managerStats['attendance']['late'] ?? 0); ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_present_today'); ?></div>
    </div>
    <div class="quick-stat warning">
        <div class="quick-stat-value"><?php echo $managerStats['attendance']['late'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_late'); ?></div>
    </div>
    <div class="quick-stat danger">
        <div class="quick-stat-value"><?php echo $managerStats['pending_leaves'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('leaves_pending'); ?></div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
    <!-- Department Employees Status -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('department'); ?> - <?php echo __('today'); ?></h3>
        </div>
        <div class="card-body">
            <?php if (!empty($managerStats['employees_list'])): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><?php echo __('employee'); ?></th>
                            <th><?php echo __('employee_type'); ?></th>
                            <th><?php echo __('attendance_checkin'); ?></th>
                            <th><?php echo __('attendance_checkout'); ?></th>
                            <th><?php echo __('status'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($managerStats['employees_list'] as $emp): ?>
                        <tr>
                            <td>
                                <strong><?php echo e($emp['employee_code']); ?></strong><br>
                                <small><?php echo e($emp['name']); ?></small>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $emp['employment_type'] === 'permanent' ? 'info' : ($emp['employment_type'] === 'contract' ? 'warning' : 'secondary'); ?>">
                                    <?php echo __('employee_type_' . $emp['employment_type']); ?>
                                </span>
                            </td>
                            <td><?php echo $emp['check_in'] ? date('H:i', strtotime($emp['check_in'])) : '-'; ?></td>
                            <td><?php echo $emp['check_out'] ? date('H:i', strtotime($emp['check_out'])) : '-'; ?></td>
                            <td>
                                <?php if ($emp['attendance_status']): ?>
                                <span class="status-dot <?php echo $emp['attendance_status']; ?>"></span>
                                <?php echo __('attendance_' . $emp['attendance_status']); ?>
                                <?php else: ?>
                                <span class="status-dot absent"></span>
                                <?php echo __('attendance_absent'); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('no_data'); ?></p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Manager Actions -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('dashboard_quick_actions'); ?></h3>
        </div>
        <div class="card-body">
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <a href="attendance.php" class="btn btn-primary">🕐 <?php echo __('nav_attendance'); ?></a>
                <a href="leaves.php" class="btn btn-secondary">📅 <?php echo __('nav_leaves'); ?></a>
                <a href="employees.php" class="btn btn-secondary">👥 <?php echo __('nav_employees'); ?></a>
                <a href="reports.php" class="btn btn-secondary">📊 <?php echo __('nav_reports'); ?></a>
            </div>
        </div>
    </div>
</div>

<?php 
// =====================================================
// EMPLOYEE DASHBOARD (Including Contract & Daily)
// =====================================================
elseif ($myEmployee): ?>

<!-- Employee Check-in/Check-out Section -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-body" style="text-align: center; padding: 40px;">
        <?php if (!$employeeStats['today_attendance']): ?>
            <p style="margin-bottom: 16px; color: var(--gray-600);"><?php echo __('attendance_not_checked_in'); ?></p>
            <a href="attendance.php?action=checkin" class="checkin-btn checkin">
                ✓ <?php echo __('dashboard_checkin'); ?>
            </a>
        <?php elseif (!$employeeStats['today_attendance']['check_out']): ?>
            <p style="margin-bottom: 8px; color: var(--gray-600);"><?php echo __('attendance_checked_in_at'); ?></p>
            <p style="font-size: 32px; font-weight: 700; color: var(--success); margin-bottom: 16px;">
                <?php echo date('H:i', strtotime($employeeStats['today_attendance']['check_in'])); ?>
            </p>
            <a href="attendance.php?action=checkout" class="checkin-btn checkout">
                ← <?php echo __('dashboard_checkout'); ?>
            </a>
        <?php else: ?>
            <p style="color: var(--success); font-size: 18px; margin-bottom: 16px;">✅ <?php echo __('attendance_completed_today'); ?></p>
            <div style="display: flex; justify-content: center; gap: 40px;">
                <div>
                    <span style="color: var(--gray-500); font-size: 13px;"><?php echo __('attendance_checkin'); ?></span>
                    <p style="font-size: 24px; font-weight: 700;"><?php echo date('H:i', strtotime($employeeStats['today_attendance']['check_in'])); ?></p>
                </div>
                <div>
                    <span style="color: var(--gray-500); font-size: 13px;"><?php echo __('attendance_checkout'); ?></span>
                    <p style="font-size: 24px; font-weight: 700;"><?php echo date('H:i', strtotime($employeeStats['today_attendance']['check_out'])); ?></p>
                </div>
                <div>
                    <span style="color: var(--gray-500); font-size: 13px;"><?php echo __('hours'); ?></span>
                    <p style="font-size: 24px; font-weight: 700;">
                        <?php 
                        $diff = strtotime($employeeStats['today_attendance']['check_out']) - strtotime($employeeStats['today_attendance']['check_in']);
                        echo floor($diff/3600) . 'h ' . floor(($diff%3600)/60) . 'm';
                        ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php 
// Contract Employee - Show Contract Info
if ($myEmployee['employment_type'] === 'contract' && !empty($employeeStats['contract'])): 
    $contract = $employeeStats['contract'];
    $daysLeft = (strtotime($contract['end_date']) - time()) / 86400;
    $isExpiring = $daysLeft <= 30 && $daysLeft > 0;
?>
<div class="contract-alert <?php echo $isExpiring ? 'expiring' : ''; ?>" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h3 style="margin-bottom: 8px;">📋 <?php echo __('contract_info'); ?></h3>
            <p><strong><?php echo e($contract['contract_type_name']); ?></strong> - <?php echo e($contract['contract_number']); ?></p>
        </div>
        <div style="text-align: right;">
            <span style="color: var(--gray-600);"><?php echo __('contract_end_date'); ?></span>
            <p style="font-size: 24px; font-weight: 700; <?php echo $isExpiring ? 'color: var(--danger);' : ''; ?>">
                <?php echo date('M j, Y', strtotime($contract['end_date'])); ?>
            </p>
            <?php if ($isExpiring): ?>
            <span style="color: var(--danger); font-weight: 600;">⚠️ <?php echo round($daysLeft); ?> <?php echo __('days_left'); ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Employee Stats Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="quick-stat success">
        <div class="quick-stat-value"><?php echo $employeeStats['month_summary']['present'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('attendance_present'); ?> (<?php echo __('this_month'); ?>)</div>
    </div>
    <div class="quick-stat warning">
        <div class="quick-stat-value"><?php echo $employeeStats['month_summary']['late'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_late'); ?></div>
    </div>
    <div class="quick-stat danger">
        <div class="quick-stat-value"><?php echo $employeeStats['month_summary']['absent'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('dashboard_absent'); ?></div>
    </div>
    <div class="quick-stat">
        <div class="quick-stat-value"><?php echo $employeeStats['pending_leaves'] ?? 0; ?></div>
        <div class="quick-stat-label"><?php echo __('leaves_pending'); ?></div>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
    <!-- Leave Balances -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('leave_balance'); ?></h3>
            <a href="leaves.php?action=add" class="btn btn-primary btn-sm">+ <?php echo __('leaves_request'); ?></a>
        </div>
        <div class="card-body">
            <?php if (!empty($employeeStats['leave_balances'])): ?>
            <?php foreach ($employeeStats['leave_balances'] as $lb): 
                $total = $lb['balance_hours'];
                $used = $lb['used_hours'];
                $remaining = $total - $used;
                $percent = $total > 0 ? ($used / $total) * 100 : 0;
            ?>
            <div style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="display: flex; align-items: center; gap: 8px;">
                        <span style="width: 12px; height: 12px; border-radius: 3px; background: <?php echo $lb['color']; ?>;"></span>
                        <?php echo e($lb['name']); ?>
                    </span>
                    <span><strong><?php echo $remaining / 8; ?></strong> / <?php echo $total / 8; ?> <?php echo __('days'); ?></span>
                </div>
                <div class="leave-balance-bar">
                    <div class="leave-balance-fill" style="width: <?php echo $percent; ?>%; background: <?php echo $lb['color']; ?>;"></div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php else: ?>
            <p style="color: var(--gray-500); text-align: center; padding: 20px;"><?php echo __('no_data'); ?></p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Recent Attendance -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo __('recent_attendance'); ?></h3>
            <a href="attendance.php" class="btn btn-secondary btn-sm"><?php echo __('action_view_all'); ?></a>
        </div>
        <div class="card-body">
            <?php if (!empty($employeeStats['recent_attendance'])): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><?php echo __('date'); ?></th>
                            <th><?php echo __('attendance_checkin'); ?></th>
                            <th><?php echo __('attendance_checkout'); ?></th>
                            <th><?php echo __('status'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employeeStats['recent_attendance'] as $att): ?>
                        <tr>
                            <td><?php echo date('M j', strtotime($att['date'])); ?></td>
                            <td><?php echo $att['check_in'] ? date('H:i', strtotime($att['check_in'])) : '-'; ?></td>
                            <td><?php echo $att['check_out'] ? date('H:i', strtotime($att['check_out'])) : '-'; ?></td>
                            <td>
                                <span class="status-dot <?php echo $att['status']; ?>"></span>
                                <?php echo __('attendance_' . $att['status']); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p style="color: var(--gray-500); text-align: center; padding: 20px;"><?php echo __('no_data'); ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php 
// Rewards/Penalties Summary
if (($employeeStats['rewards']['total_rewards'] ?? 0) > 0 || ($employeeStats['rewards']['total_penalties'] ?? 0) > 0): ?>
<div class="card" style="margin-top: 24px;">
    <div class="card-header">
        <h3 class="card-title"><?php echo __('rewards_penalties'); ?> (<?php echo date('Y'); ?>)</h3>
    </div>
    <div class="card-body">
        <div style="display: flex; gap: 40px; justify-content: center;">
            <div style="text-align: center;">
                <div style="font-size: 36px;">🎁</div>
                <div style="font-size: 24px; font-weight: 700; color: var(--success);">
                    +<?php echo number_format($employeeStats['rewards']['total_rewards'] ?? 0); ?>
                </div>
                <div style="color: var(--gray-500);"><?php echo __('rewards'); ?></div>
            </div>
            <div style="text-align: center;">
                <div style="font-size: 36px;">⚠️</div>
                <div style="font-size: 24px; font-weight: 700; color: var(--danger);">
                    -<?php echo number_format($employeeStats['rewards']['total_penalties'] ?? 0); ?>
                </div>
                <div style="color: var(--gray-500);"><?php echo __('penalties'); ?></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php endif; // End role-specific sections ?>

<!-- Announcements (For all users) -->
<?php if (!empty($announcements)): ?>
<div class="card" style="margin-top: 24px;">
    <div class="card-header">
        <h3 class="card-title">📢 <?php echo __('nav_announcements'); ?></h3>
        <a href="announcements.php" class="btn btn-secondary btn-sm"><?php echo __('action_view_all'); ?></a>
    </div>
    <div class="card-body">
        <?php foreach ($announcements as $ann): ?>
        <div class="announcement-item type-<?php echo $ann['type']; ?>">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <strong><?php echo $ann['is_pinned'] ? '📌 ' : ''; ?><?php echo e($ann['title']); ?></strong>
                    <p style="margin-top: 8px; color: var(--gray-600);"><?php echo e(substr($ann['content'], 0, 150)); ?><?php echo strlen($ann['content']) > 150 ? '...' : ''; ?></p>
                </div>
                <small style="color: var(--gray-500); white-space: nowrap;"><?php echo timeAgo($ann['created_at']); ?></small>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<script>
// Update time every second
setInterval(function() {
    document.getElementById('current-time').textContent = new Date().toLocaleTimeString('en-US', {hour12: false});
}, 1000);
</script>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
