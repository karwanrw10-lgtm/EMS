<?php
/**
 * Attendance Management - Employee Management System
 * Check-in/Check-out with multi-language support
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

// Check permission
if (!hasAnyPermission(['attendance.view_all', 'attendance.view_department', 'attendance.view_own', 'attendance.checkin'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_attendance'));

$action = $_GET['action'] ?? 'list';
$success = '';
$error = '';

// Get current user's employee record
$myEmployee = null;
$stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ? AND status = 'active'");
$stmt->execute([$_SESSION['user_id']]);
$myEmployee = $stmt->fetch();

// Get today's attendance for current user
$myAttendance = null;
if ($myEmployee) {
    $stmt = db()->prepare("SELECT * FROM attendance WHERE employee_id = ? AND date = CURDATE()");
    $stmt->execute([$myEmployee['id']]);
    $myAttendance = $stmt->fetch();
}

// Handle Check-in
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'checkin' && $myEmployee) {
        if ($myAttendance) {
            $error = 'Already checked in today';
        } else {
            // Get work schedule
            $schedule = db()->query("SELECT * FROM work_schedules WHERE is_default = 1")->fetch();
            $startTime = $schedule['start_time'] ?? '08:00:00';
            $lateThreshold = $schedule['late_threshold_minutes'] ?? 15;
            
            $now = new DateTime();
            $workStart = new DateTime(date('Y-m-d') . ' ' . $startTime);
            $lateBy = 0;
            $status = 'present';
            
            if ($now > $workStart) {
                $diff = $now->diff($workStart);
                $lateBy = ($diff->h * 60) + $diff->i;
                if ($lateBy > $lateThreshold) {
                    $status = 'late';
                }
            }
            
            $stmt = db()->prepare("INSERT INTO attendance (employee_id, date, check_in, check_in_ip, status, late_minutes, created_by, created_at) VALUES (?, CURDATE(), CURTIME(), ?, ?, ?, ?, NOW())");
            $stmt->execute([$myEmployee['id'], $_SERVER['REMOTE_ADDR'], $status, $lateBy, $_SESSION['user_id']]);
            
            $_SESSION['flash'] = ['message' => __('attendance_checkin') . ' ' . __('msg_success'), 'type' => 'success'];
            redirect('attendance.php');
        }
    }
    
    if ($_POST['action'] === 'checkout' && $myEmployee && $myAttendance) {
        if ($myAttendance['check_out']) {
            $error = 'Already checked out today';
        } else {
            // Calculate overtime
            $schedule = db()->query("SELECT * FROM work_schedules WHERE is_default = 1")->fetch();
            $endTime = $schedule['end_time'] ?? '16:00:00';
            
            $now = new DateTime();
            $workEnd = new DateTime(date('Y-m-d') . ' ' . $endTime);
            $overtime = 0;
            
            if ($now > $workEnd) {
                $diff = $now->diff($workEnd);
                $overtime = ($diff->h * 60) + $diff->i;
            }
            
            $stmt = db()->prepare("UPDATE attendance SET check_out = CURTIME(), check_out_ip = ?, overtime_minutes = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$_SERVER['REMOTE_ADDR'], $overtime, $myAttendance['id']]);
            
            $_SESSION['flash'] = ['message' => __('attendance_checkout') . ' ' . __('msg_success'), 'type' => 'success'];
            redirect('attendance.php');
        }
    }
    
    // Manual attendance (admin only)
    if ($_POST['action'] === 'manual' && hasPermission('attendance.modify')) {
        $employee_id = (int)$_POST['employee_id'];
        $date = $_POST['date'];
        $check_in = $_POST['check_in'] ?: null;
        $check_out = $_POST['check_out'] ?: null;
        $status = $_POST['status'];
        $notes = trim($_POST['notes'] ?? '');
        
        try {
            // Check if record exists
            $stmt = db()->prepare("SELECT id FROM attendance WHERE employee_id = ? AND date = ?");
            $stmt->execute([$employee_id, $date]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $stmt = db()->prepare("UPDATE attendance SET check_in = ?, check_out = ?, status = ?, notes = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$check_in, $check_out, $status, $notes, $existing['id']]);
            } else {
                $stmt = db()->prepare("INSERT INTO attendance (employee_id, date, check_in, check_out, status, notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$employee_id, $date, $check_in, $check_out, $status, $notes, $_SESSION['user_id']]);
            }
            
            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
            redirect('attendance.php');
        } catch (Exception $e) {
            $error = __('msg_error') . ': ' . $e->getMessage();
        }
    }
}

// Filter parameters
$filter_date = $_GET['date'] ?? date('Y-m-d');
$filter_type = $_GET['type'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_dept = $_GET['dept'] ?? '';

// Get attendance records
$attendance = [];
if (hasAnyPermission(['attendance.view_all', 'attendance.view_department'])) {
    $sql = "SELECT a.*, e.employee_code, e.first_name, e.last_name, e.employment_type, e.photo,
                   d.name as department_name
            FROM attendance a
            JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE a.date = ?";
    $params = [$filter_date];
    
    if ($filter_type) {
        $sql .= " AND e.employment_type = ?";
        $params[] = $filter_type;
    }
    if ($filter_status) {
        $sql .= " AND a.status = ?";
        $params[] = $filter_status;
    }
    if ($filter_dept) {
        $sql .= " AND e.department_id = ?";
        $params[] = $filter_dept;
    }
    
    $sql .= " ORDER BY a.check_in DESC";
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $attendance = $stmt->fetchAll();
}

// Get departments
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Get employees for manual entry
$employees = [];
if (hasPermission('attendance.modify')) {
    $employees = db()->query("SELECT id, employee_code, first_name, last_name FROM employees WHERE status = 'active' ORDER BY first_name")->fetchAll();
}

// Re-fetch my attendance after any updates
if ($myEmployee) {
    $stmt = db()->prepare("SELECT * FROM attendance WHERE employee_id = ? AND date = CURDATE()");
    $stmt->execute([$myEmployee['id']]);
    $myAttendance = $stmt->fetch();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?php echo e($error); ?></div>
<?php endif; ?>

<!-- My Attendance (Check-in/Check-out) -->
<?php if ($myEmployee && hasPermission('attendance.checkin')): ?>
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('dashboard_checkin'); ?> - <?php echo __('today'); ?></h2>
    </div>
    <div class="card-body">
        <div style="display: flex; flex-wrap: wrap; gap: 24px; align-items: center;">
            <div style="flex: 1; min-width: 200px;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <?php if ($myEmployee['photo']): ?>
                    <img src="../assets/uploads/<?php echo e($myEmployee['photo']); ?>" style="width: 60px; height: 60px; border-radius: 50%; object-fit: cover;">
                    <?php else: ?>
                    <div style="width: 60px; height: 60px; background: var(--primary); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 24px; font-weight: 600;">
                        <?php echo strtoupper(substr($myEmployee['first_name'], 0, 1)); ?>
                    </div>
                    <?php endif; ?>
                    <div>
                        <h3 style="margin: 0; color: var(--gray-800);"><?php echo e($myEmployee['first_name'] . ' ' . $myEmployee['last_name']); ?></h3>
                        <p style="margin: 0; color: var(--gray-500); font-size: 14px;"><?php echo e($myEmployee['employee_code']); ?></p>
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 32px; flex-wrap: wrap;">
                <div style="text-align: center;">
                    <p style="color: var(--gray-500); font-size: 13px; margin-bottom: 4px;"><?php echo __('attendance_checkin'); ?></p>
                    <p style="font-size: 28px; font-weight: 600; color: var(--gray-800);">
                        <?php echo $myAttendance && $myAttendance['check_in'] ? date('H:i', strtotime($myAttendance['check_in'])) : '--:--'; ?>
                    </p>
                </div>
                <div style="text-align: center;">
                    <p style="color: var(--gray-500); font-size: 13px; margin-bottom: 4px;"><?php echo __('attendance_checkout'); ?></p>
                    <p style="font-size: 28px; font-weight: 600; color: var(--gray-800);">
                        <?php echo $myAttendance && $myAttendance['check_out'] ? date('H:i', strtotime($myAttendance['check_out'])) : '--:--'; ?>
                    </p>
                </div>
                <div style="text-align: center;">
                    <p style="color: var(--gray-500); font-size: 13px; margin-bottom: 4px;"><?php echo __('status'); ?></p>
                    <?php if ($myAttendance): ?>
                    <span class="badge badge-<?php echo $myAttendance['status'] === 'present' ? 'success' : ($myAttendance['status'] === 'late' ? 'warning' : 'secondary'); ?>" style="font-size: 16px; padding: 8px 16px;">
                        <?php echo __('attendance_' . $myAttendance['status']); ?>
                    </span>
                    <?php else: ?>
                    <span class="badge badge-secondary" style="font-size: 16px; padding: 8px 16px;"><?php echo __('attendance_not_checked'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="margin-<?php echo isRTL() ? 'right' : 'left'; ?>: auto;">
                <?php if (!$myAttendance): ?>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="checkin">
                    <button type="submit" class="btn btn-success" style="font-size: 18px; padding: 16px 32px;">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:24px;height:24px;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                        </svg>
                        <?php echo __('attendance_checkin'); ?>
                    </button>
                </form>
                <?php elseif (!$myAttendance['check_out']): ?>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="checkout">
                    <button type="submit" class="btn btn-danger" style="font-size: 18px; padding: 16px 32px;">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:24px;height:24px;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        <?php echo __('attendance_checkout'); ?>
                    </button>
                </form>
                <?php else: ?>
                <span class="badge badge-success" style="font-size: 16px; padding: 12px 24px;">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:20px;height:20px;vertical-align:middle;margin-<?php echo isRTL() ? 'left' : 'right'; ?>:8px;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <?php echo __('attendance_completed'); ?>
                </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<?php if (hasAnyPermission(['attendance.view_all', 'attendance.view_department'])): ?>
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="min-width: 150px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('attendance_date'); ?></label>
                <input type="date" name="date" class="form-input" value="<?php echo e($filter_date); ?>">
            </div>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('employee_type'); ?></label>
                <select name="type" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="permanent" <?php echo $filter_type === 'permanent' ? 'selected' : ''; ?>><?php echo __('employee_type_permanent'); ?></option>
                    <option value="contract" <?php echo $filter_type === 'contract' ? 'selected' : ''; ?>><?php echo __('employee_type_contract'); ?></option>
                    <option value="daily" <?php echo $filter_type === 'daily' ? 'selected' : ''; ?>><?php echo __('employee_type_daily'); ?></option>
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('department'); ?></label>
                <select name="dept" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo $dept['id']; ?>" <?php echo $filter_dept == $dept['id'] ? 'selected' : ''; ?>><?php echo e($dept['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('status'); ?></label>
                <select name="status" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="present" <?php echo $filter_status === 'present' ? 'selected' : ''; ?>><?php echo __('attendance_present'); ?></option>
                    <option value="late" <?php echo $filter_status === 'late' ? 'selected' : ''; ?>><?php echo __('attendance_late'); ?></option>
                    <option value="absent" <?php echo $filter_status === 'absent' ? 'selected' : ''; ?>><?php echo __('attendance_absent'); ?></option>
                    <option value="on_leave" <?php echo $filter_status === 'on_leave' ? 'selected' : ''; ?>><?php echo __('attendance_on_leave'); ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            <a href="attendance.php" class="btn btn-secondary"><?php echo __('today'); ?></a>
        </form>
    </div>
</div>

<!-- Attendance List -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('attendance'); ?> - <?php echo date('l, F j, Y', strtotime($filter_date)); ?> (<?php echo count($attendance); ?>)</h2>
        <?php if (hasPermission('attendance.modify')): ?>
        <button class="btn btn-primary btn-sm" onclick="document.getElementById('manualModal').style.display='flex'">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('action_add'); ?>
        </button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($attendance)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('employee'); ?></th>
                        <th><?php echo __('employee_type'); ?></th>
                        <th><?php echo __('department'); ?></th>
                        <th><?php echo __('attendance_checkin'); ?></th>
                        <th><?php echo __('attendance_checkout'); ?></th>
                        <th><?php echo __('dashboard_late'); ?></th>
                        <th><?php echo __('status'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendance as $att): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <?php if ($att['photo']): ?>
                                <img src="../assets/uploads/<?php echo e($att['photo']); ?>" style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover;">
                                <?php else: ?>
                                <div style="width: 36px; height: 36px; background: var(--primary-light); color: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600;">
                                    <?php echo strtoupper(substr($att['first_name'], 0, 1)); ?>
                                </div>
                                <?php endif; ?>
                                <div>
                                    <div style="font-weight: 500;"><?php echo e($att['first_name'] . ' ' . $att['last_name']); ?></div>
                                    <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($att['employee_code']); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $att['employment_type'] === 'permanent' ? 'info' : ($att['employment_type'] === 'contract' ? 'warning' : 'secondary'); ?>">
                                <?php echo __('employee_type_' . $att['employment_type']); ?>
                            </span>
                        </td>
                        <td><?php echo e($att['department_name'] ?? '-'); ?></td>
                        <td><strong><?php echo $att['check_in'] ? date('H:i', strtotime($att['check_in'])) : '-'; ?></strong></td>
                        <td><?php echo $att['check_out'] ? date('H:i', strtotime($att['check_out'])) : '-'; ?></td>
                        <td>
                            <?php if ($att['late_minutes'] > 0): ?>
                            <span style="color: var(--warning);"><?php echo $att['late_minutes']; ?> min</span>
                            <?php else: ?>
                            -
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $att['status'] === 'present' ? 'success' : 
                                    ($att['status'] === 'late' ? 'warning' : 
                                    ($att['status'] === 'absent' ? 'danger' : 'secondary')); 
                            ?>">
                                <?php echo __('attendance_' . $att['status']); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Manual Entry Modal -->
<?php if (hasPermission('attendance.modify')): ?>
<div id="manualModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><?php echo __('attendance'); ?> - Manual Entry</h3>
            <button onclick="document.getElementById('manualModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--gray-500);">&times;</button>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="manual">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('employee'); ?> *</label>
                <select name="employee_id" class="form-select" required>
                    <option value="">-- <?php echo __('select'); ?> --</option>
                    <?php foreach ($employees as $emp): ?>
                    <option value="<?php echo $emp['id']; ?>"><?php echo e($emp['employee_code'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('attendance_date'); ?> *</label>
                <input type="date" name="date" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('attendance_checkin'); ?></label>
                    <input type="time" name="check_in" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('attendance_checkout'); ?></label>
                    <input type="time" name="check_out" class="form-input">
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('status'); ?> *</label>
                <select name="status" class="form-select" required>
                    <option value="present"><?php echo __('attendance_present'); ?></option>
                    <option value="late"><?php echo __('attendance_late'); ?></option>
                    <option value="absent"><?php echo __('attendance_absent'); ?></option>
                    <option value="on_leave"><?php echo __('attendance_on_leave'); ?></option>
                    <option value="half_day">Half Day</option>
                    <option value="holiday">Holiday</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2"></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('manualModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
