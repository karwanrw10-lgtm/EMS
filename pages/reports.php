<?php
/**
 * Reports & Analytics - Employee Management System
 * Generate, view, and export various reports
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasAnyPermission(['reports.view_all', 'reports.view_department'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_reports'));

$reportType = $_GET['type'] ?? 'overview';
$action = $_GET['action'] ?? 'view';
$format = $_GET['format'] ?? 'html';

// Get current user's employee/department
$myEmployee = null;
$stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$myEmployee = $stmt->fetch();

$canViewAll = hasPermission('reports.view_all');
$departmentFilter = '';
$departmentParams = [];

if (!$canViewAll && $myEmployee) {
    $departmentFilter = " AND e.department_id = ?";
    $departmentParams = [$myEmployee['department_id']];
}

// Date filters
$dateFrom = $_GET['from'] ?? date('Y-m-01'); // First day of current month
$dateTo = $_GET['to'] ?? date('Y-m-d');
$filterDept = $_GET['dept'] ?? '';
$filterEmployee = $_GET['emp'] ?? '';

// Get departments for filter
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Export to CSV
if ($format === 'csv' && hasPermission('reports.export_excel')) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="report_' . $reportType . '_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    // Generate CSV based on report type
    switch ($reportType) {
        case 'employees':
            fputcsv($output, ['Code', 'Name', 'Department', 'Job Title', 'Type', 'Hire Date', 'Status', 'Phone', 'Email']);
            $sql = "SELECT e.*, d.name as dept_name FROM employees e LEFT JOIN departments d ON e.department_id = d.id WHERE 1=1" . ($filterDept ? " AND e.department_id = ?" : "") . " ORDER BY e.first_name";
            $stmt = db()->prepare($sql);
            $stmt->execute($filterDept ? [$filterDept] : []);
            while ($row = $stmt->fetch()) {
                fputcsv($output, [$row['employee_code'], $row['first_name'] . ' ' . $row['last_name'], $row['dept_name'], $row['job_title'], $row['employment_type'], $row['hire_date'], $row['status'], $row['phone'], $row['email']]);
            }
            break;
            
        case 'attendance':
            fputcsv($output, ['Date', 'Employee Code', 'Employee Name', 'Department', 'Check In', 'Check Out', 'Work Hours', 'Status']);
            $sql = "SELECT a.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as emp_name, d.name as dept_name 
                    FROM attendance a 
                    JOIN employees e ON a.employee_id = e.id 
                    LEFT JOIN departments d ON e.department_id = d.id 
                    WHERE a.date BETWEEN ? AND ?" . ($filterDept ? " AND e.department_id = ?" : "") . " ORDER BY a.date DESC, e.first_name";
            $params = [$dateFrom, $dateTo];
            if ($filterDept) $params[] = $filterDept;
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch()) {
                fputcsv($output, [$row['date'], $row['employee_code'], $row['emp_name'], $row['dept_name'], $row['check_in'], $row['check_out'], $row['work_hours'], $row['status']]);
            }
            break;
            
        case 'leaves':
            fputcsv($output, ['Employee', 'Department', 'Leave Type', 'Start Date', 'End Date', 'Days/Hours', 'Status', 'Reason']);
            $sql = "SELECT lr.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as emp_name, d.name as dept_name, lt.name as leave_type
                    FROM leave_requests lr
                    JOIN employees e ON lr.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    JOIN leave_types lt ON lr.leave_type_id = lt.id
                    WHERE lr.start_date BETWEEN ? AND ?" . ($filterDept ? " AND e.department_id = ?" : "") . " ORDER BY lr.start_date DESC";
            $params = [$dateFrom, $dateTo];
            if ($filterDept) $params[] = $filterDept;
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch()) {
                fputcsv($output, [$row['emp_name'], $row['dept_name'], $row['leave_type'], $row['start_date'], $row['end_date'], $row['total_days'] . ' days', $row['status'], $row['reason']]);
            }
            break;
            
        case 'rewards':
            fputcsv($output, ['Date', 'Employee', 'Department', 'Type', 'Category', 'Amount', 'Status', 'Reason']);
            $sql = "SELECT rp.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as emp_name, d.name as dept_name, rpt.name as type_name, rpt.type as rp_type, rpt.category
                    FROM rewards_penalties rp
                    JOIN employees e ON rp.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
                    WHERE rp.date BETWEEN ? AND ?" . ($filterDept ? " AND e.department_id = ?" : "") . " ORDER BY rp.date DESC";
            $params = [$dateFrom, $dateTo];
            if ($filterDept) $params[] = $filterDept;
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch()) {
                fputcsv($output, [$row['date'], $row['emp_name'], $row['dept_name'], ($row['rp_type'] == 'reward' ? '🎁 ' : '⚠️ ') . $row['type_name'], $row['category'], $row['amount'], $row['status'], $row['reason']]);
            }
            break;
    }
    
    fclose($output);
    exit;
}

// Get report data
$reportData = [];

switch ($reportType) {
    case 'overview':
        // Dashboard-style overview
        $reportData['employees'] = db()->query("SELECT COUNT(*) as total, COUNT(CASE WHEN status='active' THEN 1 END) as active FROM employees")->fetch();
        $reportData['departments'] = db()->query("SELECT COUNT(*) as total FROM departments WHERE status='active'")->fetchColumn();
        $reportData['attendance_today'] = db()->query("SELECT COUNT(*) as total, COUNT(CASE WHEN status='present' THEN 1 END) as present, COUNT(CASE WHEN status='late' THEN 1 END) as late, COUNT(CASE WHEN status='absent' THEN 1 END) as absent FROM attendance WHERE date = CURDATE()")->fetch();
        $reportData['leaves_pending'] = db()->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn();
        $reportData['contracts_expiring'] = db()->query("SELECT COUNT(*) FROM contracts WHERE end_date IS NOT NULL AND end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND status='active'")->fetchColumn();
        
        // Monthly attendance trend (last 6 months)
        $reportData['attendance_trend'] = db()->query("
            SELECT DATE_FORMAT(date, '%Y-%m') as month,
                   COUNT(CASE WHEN status='present' THEN 1 END) as present,
                   COUNT(CASE WHEN status='late' THEN 1 END) as late,
                   COUNT(CASE WHEN status='absent' THEN 1 END) as absent
            FROM attendance 
            WHERE date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(date, '%Y-%m')
            ORDER BY month
        ")->fetchAll();
        
        // Department employee distribution
        $reportData['dept_distribution'] = db()->query("
            SELECT d.name, COUNT(e.id) as count 
            FROM departments d 
            LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'active'
            WHERE d.status = 'active'
            GROUP BY d.id, d.name
            ORDER BY count DESC
        ")->fetchAll();
        
        // Leave usage by type
        $reportData['leave_usage'] = db()->query("
            SELECT lt.name, lt.color, COUNT(lr.id) as count,
                   COALESCE(SUM(CASE WHEN lr.status='approved' THEN lr.total_hours END), 0) as hours_used
            FROM leave_types lt
            LEFT JOIN leave_requests lr ON lt.id = lr.leave_type_id AND YEAR(lr.start_date) = YEAR(CURDATE())
            GROUP BY lt.id, lt.name, lt.color
        ")->fetchAll();
        
        // Rewards vs Penalties (last 6 months)
        $reportData['rewards_trend'] = db()->query("
            SELECT DATE_FORMAT(rp.date, '%Y-%m') as month,
                   SUM(CASE WHEN rpt.type='reward' THEN rp.amount ELSE 0 END) as rewards,
                   SUM(CASE WHEN rpt.type='penalty' THEN rp.amount ELSE 0 END) as penalties
            FROM rewards_penalties rp
            JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
            WHERE rp.date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) AND rp.status IN ('approved', 'paid')
            GROUP BY DATE_FORMAT(rp.date, '%Y-%m')
            ORDER BY month
        ")->fetchAll();
        break;
        
    case 'employees':
        $sql = "SELECT e.*, d.name as department_name,
                       (SELECT COUNT(*) FROM attendance WHERE employee_id = e.id AND status IN ('present', 'late') AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) as attendance_30d,
                       (SELECT COUNT(*) FROM leave_requests WHERE employee_id = e.id AND status = 'approved' AND YEAR(start_date) = YEAR(CURDATE())) as leaves_this_year
                FROM employees e
                LEFT JOIN departments d ON e.department_id = d.id
                WHERE 1=1";
        $params = [];
        if ($filterDept) {
            $sql .= " AND e.department_id = ?";
            $params[] = $filterDept;
        }
        $sql .= " ORDER BY e.first_name";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $reportData['employees'] = $stmt->fetchAll();
        break;
        
    case 'attendance':
        $sql = "SELECT a.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, d.name as department_name
                FROM attendance a
                JOIN employees e ON a.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                WHERE a.date BETWEEN ? AND ?";
        $params = [$dateFrom, $dateTo];
        if ($filterDept) {
            $sql .= " AND e.department_id = ?";
            $params[] = $filterDept;
        }
        if ($filterEmployee) {
            $sql .= " AND a.employee_id = ?";
            $params[] = $filterEmployee;
        }
        $sql .= " ORDER BY a.date DESC, e.first_name";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $reportData['records'] = $stmt->fetchAll();
        
        // Summary stats
        $reportData['summary'] = [
            'total' => count($reportData['records']),
            'present' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'present')),
            'late' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'late')),
            'absent' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'absent')),
            'avg_hours' => $reportData['records'] ? round(array_sum(array_column($reportData['records'], 'work_hours')) / count($reportData['records']), 2) : 0
        ];
        break;
        
    case 'leaves':
        $sql = "SELECT lr.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, 
                       d.name as department_name, lt.name as leave_type_name, lt.color
                FROM leave_requests lr
                JOIN employees e ON lr.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                JOIN leave_types lt ON lr.leave_type_id = lt.id
                WHERE lr.start_date BETWEEN ? AND ?";
        $params = [$dateFrom, $dateTo];
        if ($filterDept) {
            $sql .= " AND e.department_id = ?";
            $params[] = $filterDept;
        }
        $sql .= " ORDER BY lr.start_date DESC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $reportData['records'] = $stmt->fetchAll();
        
        // Summary by status
        $reportData['by_status'] = [
            'pending' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'pending')),
            'approved' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'approved')),
            'rejected' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'rejected')),
        ];
        
        // Summary by type
        $reportData['by_type'] = [];
        foreach ($reportData['records'] as $r) {
            if (!isset($reportData['by_type'][$r['leave_type_name']])) {
                $reportData['by_type'][$r['leave_type_name']] = ['count' => 0, 'days' => 0, 'color' => $r['color']];
            }
            $reportData['by_type'][$r['leave_type_name']]['count']++;
            $reportData['by_type'][$r['leave_type_name']]['days'] += $r['total_days'];
        }
        break;
        
    case 'contracts':
        $sql = "SELECT c.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                       d.name as department_name, ct.name as contract_type_name
                FROM contracts c
                JOIN employees e ON c.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                JOIN contract_types ct ON c.contract_type_id = ct.id
                WHERE 1=1";
        $params = [];
        if ($filterDept) {
            $sql .= " AND e.department_id = ?";
            $params[] = $filterDept;
        }
        $sql .= " ORDER BY c.start_date DESC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $reportData['records'] = $stmt->fetchAll();
        
        // Summary by status
        $reportData['by_status'] = [
            'active' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'active')),
            'draft' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'draft')),
            'expired' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'expired')),
            'terminated' => count(array_filter($reportData['records'], fn($r) => $r['status'] === 'terminated')),
        ];
        
        // Expiring soon
        $reportData['expiring'] = array_filter($reportData['records'], function($r) {
            return $r['end_date'] && strtotime($r['end_date']) <= strtotime('+30 days') && $r['status'] === 'active';
        });
        break;
        
    case 'rewards':
        $sql = "SELECT rp.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                       d.name as department_name, rpt.name as type_name, rpt.type as reward_or_penalty, rpt.category
                FROM rewards_penalties rp
                JOIN employees e ON rp.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
                WHERE rp.date BETWEEN ? AND ?";
        $params = [$dateFrom, $dateTo];
        if ($filterDept) {
            $sql .= " AND e.department_id = ?";
            $params[] = $filterDept;
        }
        $sql .= " ORDER BY rp.date DESC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $reportData['records'] = $stmt->fetchAll();
        
        // Totals
        $reportData['totals'] = [
            'rewards' => array_sum(array_map(fn($r) => $r['reward_or_penalty'] === 'reward' && in_array($r['status'], ['approved', 'paid']) ? $r['amount'] : 0, $reportData['records'])),
            'penalties' => array_sum(array_map(fn($r) => $r['reward_or_penalty'] === 'penalty' && in_array($r['status'], ['approved', 'paid']) ? $r['amount'] : 0, $reportData['records'])),
            'reward_count' => count(array_filter($reportData['records'], fn($r) => $r['reward_or_penalty'] === 'reward')),
            'penalty_count' => count(array_filter($reportData['records'], fn($r) => $r['reward_or_penalty'] === 'penalty')),
        ];
        break;
}

// Get employees for filter dropdown
$employeesList = [];
if ($canViewAll) {
    $employeesList = db()->query("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status='active' ORDER BY first_name")->fetchAll();
} elseif ($myEmployee) {
    $stmt = db()->prepare("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status='active' AND department_id = ? ORDER BY first_name");
    $stmt->execute([$myEmployee['department_id']]);
    $employeesList = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<style>
.report-nav {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.report-nav a {
    padding: 10px 20px;
    background: var(--gray-100);
    border-radius: 8px;
    text-decoration: none;
    color: var(--gray-700);
    font-weight: 500;
    transition: all 0.2s;
}
.report-nav a:hover {
    background: var(--gray-200);
}
.report-nav a.active {
    background: var(--primary);
    color: #fff;
}
.stat-card {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
.stat-card .label {
    font-size: 13px;
    color: var(--gray-500);
    margin-bottom: 8px;
}
.stat-card .value {
    font-size: 28px;
    font-weight: 700;
}
.chart-container {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
</style>

<!-- Report Navigation -->
<div class="report-nav">
    <a href="?type=overview" class="<?php echo $reportType === 'overview' ? 'active' : ''; ?>">📊 Overview</a>
    <a href="?type=employees" class="<?php echo $reportType === 'employees' ? 'active' : ''; ?>">👥 Employees</a>
    <a href="?type=attendance" class="<?php echo $reportType === 'attendance' ? 'active' : ''; ?>">📅 Attendance</a>
    <a href="?type=leaves" class="<?php echo $reportType === 'leaves' ? 'active' : ''; ?>">🏖️ Leaves</a>
    <a href="?type=contracts" class="<?php echo $reportType === 'contracts' ? 'active' : ''; ?>">📝 Contracts</a>
    <a href="?type=rewards" class="<?php echo $reportType === 'rewards' ? 'active' : ''; ?>">🎁 Rewards</a>
</div>

<?php if ($reportType === 'overview'): ?>
<!-- OVERVIEW REPORT -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card">
        <div class="label">Total Employees</div>
        <div class="value" style="color: var(--primary);"><?php echo $reportData['employees']['total']; ?></div>
        <div style="font-size: 12px; color: var(--gray-500);"><?php echo $reportData['employees']['active']; ?> active</div>
    </div>
    <div class="stat-card">
        <div class="label">Departments</div>
        <div class="value" style="color: var(--info);"><?php echo $reportData['departments']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Today's Attendance</div>
        <div class="value" style="color: var(--success);"><?php echo $reportData['attendance_today']['present']; ?></div>
        <div style="font-size: 12px; color: var(--gray-500);"><?php echo $reportData['attendance_today']['late']; ?> late, <?php echo $reportData['attendance_today']['absent']; ?> absent</div>
    </div>
    <div class="stat-card">
        <div class="label">Pending Leaves</div>
        <div class="value" style="color: var(--warning);"><?php echo $reportData['leaves_pending']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Contracts Expiring</div>
        <div class="value" style="color: var(--danger);"><?php echo $reportData['contracts_expiring']; ?></div>
        <div style="font-size: 12px; color: var(--gray-500);">within 30 days</div>
    </div>
</div>

<!-- Charts -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 24px;">
    <!-- Attendance Trend Chart -->
    <div class="chart-container">
        <h3 style="margin-bottom: 20px; font-size: 16px;">Attendance Trend (Last 6 Months)</h3>
        <canvas id="attendanceChart" height="200"></canvas>
    </div>
    
    <!-- Department Distribution -->
    <div class="chart-container">
        <h3 style="margin-bottom: 20px; font-size: 16px;">Employees by Department</h3>
        <canvas id="deptChart" height="200"></canvas>
    </div>
    
    <!-- Leave Usage -->
    <div class="chart-container">
        <h3 style="margin-bottom: 20px; font-size: 16px;">Leave Usage by Type (This Year)</h3>
        <canvas id="leaveChart" height="200"></canvas>
    </div>
    
    <!-- Rewards vs Penalties -->
    <div class="chart-container">
        <h3 style="margin-bottom: 20px; font-size: 16px;">Rewards vs Penalties (Last 6 Months)</h3>
        <canvas id="rewardsChart" height="200"></canvas>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Attendance Trend
new Chart(document.getElementById('attendanceChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_column($reportData['attendance_trend'], 'month')); ?>,
        datasets: [
            { label: 'Present', data: <?php echo json_encode(array_column($reportData['attendance_trend'], 'present')); ?>, borderColor: '#10b981', backgroundColor: '#10b98133', fill: true },
            { label: 'Late', data: <?php echo json_encode(array_column($reportData['attendance_trend'], 'late')); ?>, borderColor: '#f59e0b', backgroundColor: '#f59e0b33', fill: true },
            { label: 'Absent', data: <?php echo json_encode(array_column($reportData['attendance_trend'], 'absent')); ?>, borderColor: '#ef4444', backgroundColor: '#ef444433', fill: true }
        ]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});

// Department Distribution
new Chart(document.getElementById('deptChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode(array_column($reportData['dept_distribution'], 'name')); ?>,
        datasets: [{ data: <?php echo json_encode(array_column($reportData['dept_distribution'], 'count')); ?>, backgroundColor: ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4', '#84cc16'] }]
    },
    options: { responsive: true, plugins: { legend: { position: 'right' } } }
});

// Leave Usage
new Chart(document.getElementById('leaveChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_column($reportData['leave_usage'], 'name')); ?>,
        datasets: [{ label: 'Hours Used', data: <?php echo json_encode(array_column($reportData['leave_usage'], 'hours_used')); ?>, backgroundColor: <?php echo json_encode(array_column($reportData['leave_usage'], 'color')); ?> }]
    },
    options: { responsive: true, plugins: { legend: { display: false } } }
});

// Rewards vs Penalties
new Chart(document.getElementById('rewardsChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_column($reportData['rewards_trend'], 'month')); ?>,
        datasets: [
            { label: 'Rewards', data: <?php echo json_encode(array_column($reportData['rewards_trend'], 'rewards')); ?>, backgroundColor: '#10b981' },
            { label: 'Penalties', data: <?php echo json_encode(array_column($reportData['rewards_trend'], 'penalties')); ?>, backgroundColor: '#ef4444' }
        ]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});
</script>

<?php else: ?>
<!-- DETAILED REPORTS -->

<!-- Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <input type="hidden" name="type" value="<?php echo e($reportType); ?>">
            
            <?php if (in_array($reportType, ['attendance', 'leaves', 'rewards'])): ?>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">From Date</label>
                <input type="date" name="from" class="form-input" value="<?php echo e($dateFrom); ?>">
            </div>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">To Date</label>
                <input type="date" name="to" class="form-input" value="<?php echo e($dateTo); ?>">
            </div>
            <?php endif; ?>
            
            <?php if ($canViewAll): ?>
            <div style="min-width: 160px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('department'); ?></label>
                <select name="dept" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($departments as $d): ?>
                    <option value="<?php echo $d['id']; ?>" <?php echo $filterDept == $d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <?php if ($reportType === 'attendance' && !empty($employeesList)): ?>
            <div style="min-width: 180px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('employee'); ?></label>
                <select name="emp" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($employeesList as $emp): ?>
                    <option value="<?php echo $emp['id']; ?>" <?php echo $filterEmployee == $emp['id'] ? 'selected' : ''; ?>><?php echo e($emp['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            
            <?php if (hasPermission('reports.export_excel')): ?>
            <a href="?type=<?php echo $reportType; ?>&from=<?php echo $dateFrom; ?>&to=<?php echo $dateTo; ?>&dept=<?php echo $filterDept; ?>&format=csv" class="btn btn-success">
                📥 Export CSV
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('reports.export_pdf')): ?>
            <button type="button" class="btn btn-danger" onclick="window.print()">
                🖨️ Print / PDF
            </button>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($reportType === 'employees'): ?>
<!-- Employees Report -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Employee Report (<?php echo count($reportData['employees']); ?> employees)</h2>
    </div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Job Title</th>
                        <th>Type</th>
                        <th>Hire Date</th>
                        <th>Attendance (30d)</th>
                        <th>Leaves (Year)</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData['employees'] as $emp): ?>
                    <tr>
                        <td><strong><?php echo e($emp['employee_code']); ?></strong></td>
                        <td><?php echo e($emp['first_name'] . ' ' . $emp['last_name']); ?></td>
                        <td><?php echo e($emp['department_name'] ?? '-'); ?></td>
                        <td><?php echo e($emp['job_title'] ?? '-'); ?></td>
                        <td><span class="badge badge-info"><?php echo ucfirst($emp['employment_type']); ?></span></td>
                        <td><?php echo $emp['hire_date']; ?></td>
                        <td><?php echo $emp['attendance_30d']; ?> days</td>
                        <td><?php echo $emp['leaves_this_year']; ?> requests</td>
                        <td><span class="badge badge-<?php echo $emp['status'] === 'active' ? 'success' : 'secondary'; ?>"><?php echo ucfirst($emp['status']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($reportType === 'attendance'): ?>
<!-- Attendance Report -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card">
        <div class="label">Total Records</div>
        <div class="value"><?php echo $reportData['summary']['total']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Present</div>
        <div class="value" style="color: var(--success);"><?php echo $reportData['summary']['present']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Late</div>
        <div class="value" style="color: var(--warning);"><?php echo $reportData['summary']['late']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Absent</div>
        <div class="value" style="color: var(--danger);"><?php echo $reportData['summary']['absent']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Avg Hours</div>
        <div class="value"><?php echo $reportData['summary']['avg_hours']; ?>h</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Attendance Records</h2>
    </div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Check In</th>
                        <th>Check Out</th>
                        <th>Hours</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData['records'] as $rec): ?>
                    <tr>
                        <td><?php echo $rec['date']; ?></td>
                        <td><strong><?php echo e($rec['employee_name']); ?></strong><br><small style="color:var(--gray-500);"><?php echo e($rec['employee_code']); ?></small></td>
                        <td><?php echo e($rec['department_name'] ?? '-'); ?></td>
                        <td><?php echo $rec['check_in'] ?? '-'; ?></td>
                        <td><?php echo $rec['check_out'] ?? '-'; ?></td>
                        <td><?php echo $rec['work_hours'] ? number_format($rec['work_hours'], 2) . 'h' : '-'; ?></td>
                        <td><span class="badge badge-<?php echo $rec['status'] === 'present' ? 'success' : ($rec['status'] === 'late' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($rec['status']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($reportType === 'leaves'): ?>
<!-- Leaves Report -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card">
        <div class="label">Total Requests</div>
        <div class="value"><?php echo count($reportData['records']); ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Pending</div>
        <div class="value" style="color: var(--warning);"><?php echo $reportData['by_status']['pending']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Approved</div>
        <div class="value" style="color: var(--success);"><?php echo $reportData['by_status']['approved']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Rejected</div>
        <div class="value" style="color: var(--danger);"><?php echo $reportData['by_status']['rejected']; ?></div>
    </div>
</div>

<!-- Leave by Type Summary -->
<?php if (!empty($reportData['by_type'])): ?>
<div class="card" style="margin-bottom: 20px;">
    <div class="card-header"><h3 class="card-title">By Leave Type</h3></div>
    <div class="card-body">
        <div style="display: flex; flex-wrap: wrap; gap: 16px;">
            <?php foreach ($reportData['by_type'] as $type => $data): ?>
            <div style="background: <?php echo $data['color']; ?>15; border-left: 4px solid <?php echo $data['color']; ?>; padding: 12px 16px; border-radius: 8px;">
                <div style="font-weight: 600;"><?php echo e($type); ?></div>
                <div style="font-size: 13px; color: var(--gray-600);"><?php echo $data['count']; ?> requests, <?php echo $data['days']; ?> days</div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h2 class="card-title">Leave Requests</h2></div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Type</th>
                        <th>Period</th>
                        <th>Days</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData['records'] as $rec): ?>
                    <tr>
                        <td><strong><?php echo e($rec['employee_name']); ?></strong></td>
                        <td><?php echo e($rec['department_name'] ?? '-'); ?></td>
                        <td><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?php echo $rec['color']; ?>;margin-right:6px;"></span><?php echo e($rec['leave_type_name']); ?></td>
                        <td><?php echo $rec['start_date']; ?> - <?php echo $rec['end_date']; ?></td>
                        <td><?php echo $rec['total_days']; ?></td>
                        <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;"><?php echo e($rec['reason'] ?? '-'); ?></td>
                        <td><span class="badge badge-<?php echo $rec['status'] === 'approved' ? 'success' : ($rec['status'] === 'pending' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($rec['status']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($reportType === 'contracts'): ?>
<!-- Contracts Report -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card">
        <div class="label">Total Contracts</div>
        <div class="value"><?php echo count($reportData['records']); ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Active</div>
        <div class="value" style="color: var(--success);"><?php echo $reportData['by_status']['active']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Draft</div>
        <div class="value" style="color: var(--info);"><?php echo $reportData['by_status']['draft']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Expired</div>
        <div class="value" style="color: var(--warning);"><?php echo $reportData['by_status']['expired']; ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Terminated</div>
        <div class="value" style="color: var(--danger);"><?php echo $reportData['by_status']['terminated']; ?></div>
    </div>
</div>

<?php if (!empty($reportData['expiring'])): ?>
<div class="alert alert-warning" style="margin-bottom: 20px;">
    ⚠️ <strong><?php echo count($reportData['expiring']); ?> contracts expiring within 30 days!</strong>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h2 class="card-title">Contract List</h2></div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Contract #</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Type</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Salary</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData['records'] as $rec): 
                        $isExpiring = $rec['end_date'] && strtotime($rec['end_date']) <= strtotime('+30 days') && $rec['status'] === 'active';
                    ?>
                    <tr style="<?php echo $isExpiring ? 'background:#fef3c7;' : ''; ?>">
                        <td><strong><?php echo e($rec['contract_number']); ?></strong></td>
                        <td><?php echo e($rec['employee_name']); ?></td>
                        <td><?php echo e($rec['department_name'] ?? '-'); ?></td>
                        <td><?php echo e($rec['contract_type_name']); ?></td>
                        <td><?php echo $rec['start_date']; ?></td>
                        <td><?php echo $rec['end_date'] ?? '<span style="color:var(--success);">Permanent</span>'; ?> <?php echo $isExpiring ? '⚠️' : ''; ?></td>
                        <td><?php echo $rec['salary'] ? number_format($rec['salary'], 0) . ' ' . $rec['salary_currency'] : '-'; ?></td>
                        <td><span class="badge badge-<?php echo $rec['status'] === 'active' ? 'success' : ($rec['status'] === 'draft' ? 'info' : 'danger'); ?>"><?php echo ucfirst($rec['status']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($reportType === 'rewards'): ?>
<!-- Rewards Report -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card" style="background: linear-gradient(135deg, #10b98115, #10b98105);">
        <div class="label">Total Rewards</div>
        <div class="value" style="color: var(--success);">+<?php echo number_format($reportData['totals']['rewards'], 0); ?></div>
        <div style="font-size:12px;color:var(--gray-500);"><?php echo $reportData['totals']['reward_count']; ?> entries</div>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #ef444415, #ef444405);">
        <div class="label">Total Penalties</div>
        <div class="value" style="color: var(--danger);">-<?php echo number_format($reportData['totals']['penalties'], 0); ?></div>
        <div style="font-size:12px;color:var(--gray-500);"><?php echo $reportData['totals']['penalty_count']; ?> entries</div>
    </div>
    <div class="stat-card">
        <div class="label">Net Balance</div>
        <div class="value" style="color: <?php echo ($reportData['totals']['rewards'] - $reportData['totals']['penalties']) >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
            <?php echo number_format($reportData['totals']['rewards'] - $reportData['totals']['penalties'], 0); ?>
        </div>
        <div style="font-size:12px;color:var(--gray-500);">IQD</div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Rewards & Penalties</h2></div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData['records'] as $rec): ?>
                    <tr>
                        <td><?php echo $rec['date']; ?></td>
                        <td><strong><?php echo e($rec['employee_name']); ?></strong></td>
                        <td><?php echo e($rec['department_name'] ?? '-'); ?></td>
                        <td><?php echo $rec['reward_or_penalty'] === 'reward' ? '🎁' : '⚠️'; ?> <?php echo e($rec['type_name']); ?></td>
                        <td><span class="badge badge-secondary"><?php echo ucfirst($rec['category']); ?></span></td>
                        <td><strong style="color:<?php echo $rec['reward_or_penalty'] === 'reward' ? 'var(--success)' : 'var(--danger)'; ?>;"><?php echo $rec['reward_or_penalty'] === 'reward' ? '+' : '-'; ?><?php echo number_format($rec['amount'], 0); ?></strong></td>
                        <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;"><?php echo e($rec['reason'] ?? '-'); ?></td>
                        <td><span class="badge badge-<?php echo $rec['status'] === 'paid' ? 'success' : ($rec['status'] === 'approved' ? 'info' : 'warning'); ?>"><?php echo ucfirst($rec['status']); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Print Styles -->
<style media="print">
    .report-nav, .card form, .btn, nav, .sidebar, header { display: none !important; }
    .main-content { margin: 0 !important; padding: 0 !important; }
    .card { box-shadow: none !important; border: 1px solid #ddd !important; }
    body { background: #fff !important; }
    @page { margin: 1cm; }
</style>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
