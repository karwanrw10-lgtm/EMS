<?php
/**
 * Leaves Management - Employee Management System
 * Submit, approve, reject leave requests
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasAnyPermission(['leaves.view_all', 'leaves.view_department', 'leaves.view_own', 'leaves.submit'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_leaves'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Get current user's employee record
$myEmployee = null;
$stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ? AND status = 'active'");
$stmt->execute([$_SESSION['user_id']]);
$myEmployee = $stmt->fetch();

// Get leave types
$leaveTypes = db()->query("SELECT * FROM leave_types WHERE status = 'active' ORDER BY sort_order")->fetchAll();

// Get departments for filter
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Submit new leave request
    if (isset($_POST['action']) && $_POST['action'] === 'submit') {
        if (!hasPermission('leaves.submit') || !$myEmployee) {
            $error = __('msg_permission_denied');
        } else {
            $leave_type_id = (int)$_POST['leave_type_id'];
            $leave_unit = $_POST['leave_unit'] ?? 'days';
            $reason = trim($_POST['reason'] ?? '');
            
            // Calculate based on unit type
            $total_days = 0;
            $total_hours = 0;
            $start_date = null;
            $end_date = null;
            $start_time = null;
            $end_time = null;
            
            if ($leave_unit === 'hours') {
                // Hours-based leave
                $start_date = $_POST['hours_date'];
                $end_date = $_POST['hours_date'];
                $start_time = $_POST['start_time'];
                $end_time = $_POST['end_time'];
                $total_hours = (float)$_POST['total_hours'];
                $total_days = $total_hours / 8; // Convert to days for display
            } else {
                // Days-based leave
                $start_date = $_POST['start_date'];
                $end_date = $_POST['end_date'];
                $start = new DateTime($start_date);
                $end = new DateTime($end_date);
                $interval = $start->diff($end);
                $total_days = $interval->days + 1;
                $total_hours = $total_days * 8; // Convert to hours for tracking
            }
            
            // Handle document upload
            $documentPath = null;
            if (isset($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
                $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'leave_' . time() . '_' . uniqid() . '.' . $ext;
                    $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                    if (move_uploaded_file($_FILES['document']['tmp_name'], $uploadPath)) {
                        $documentPath = $filename;
                    }
                }
            }
            
            try {
                $stmt = db()->prepare("
                    INSERT INTO leave_requests (employee_id, leave_type_id, leave_unit, start_date, end_date, start_time, end_time, total_days, total_hours, reason, document_path, status, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())
                ");
                $stmt->execute([$myEmployee['id'], $leave_type_id, $leave_unit, $start_date, $end_date, $start_time, $end_time, $total_days, $total_hours, $reason, $documentPath, $_SESSION['user_id']]);
                
                // Update pending hours in balance
                $stmt = db()->prepare("
                    UPDATE leave_balances 
                    SET pending_hours = COALESCE(pending_hours, 0) + ?,
                        pending_days = COALESCE(pending_days, 0) + ?
                    WHERE employee_id = ? AND leave_type_id = ? AND year = YEAR(CURDATE())
                ");
                $stmt->execute([$total_hours, $total_days, $myEmployee['id'], $leave_type_id]);
                
                $_SESSION['flash'] = ['message' => __('leave_submitted'), 'type' => 'success'];
                redirect('leaves.php');
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
    
    // Approve/Reject leave request
    if (isset($_POST['action']) && in_array($_POST['action'], ['approve', 'reject'])) {
        $request_id = (int)$_POST['request_id'];
        $review_notes = trim($_POST['review_notes'] ?? '');
        $newStatus = $_POST['action'] === 'approve' ? 'approved' : 'rejected';
        
        // Check permission
        $canApprove = hasAnyPermission(['leaves.approve_all', 'leaves.approve_manager', 'leaves.approve_department']);
        
        if (!$canApprove) {
            $error = __('msg_permission_denied');
        } else {
            try {
                // Get leave request details
                $stmt = db()->prepare("SELECT * FROM leave_requests WHERE id = ? AND status = 'pending'");
                $stmt->execute([$request_id]);
                $request = $stmt->fetch();
                
                if ($request) {
                    // Update request status
                    $stmt = db()->prepare("
                        UPDATE leave_requests 
                        SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_notes = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$newStatus, $_SESSION['user_id'], $review_notes, $request_id]);
                    
                    // Update balance
                    if ($newStatus === 'approved') {
                        // Move from pending to used
                        $stmt = db()->prepare("
                            UPDATE leave_balances 
                            SET pending_days = pending_days - ?, used_days = used_days + ?
                            WHERE employee_id = ? AND leave_type_id = ? AND year = YEAR(CURDATE())
                        ");
                        $stmt->execute([$request['total_days'], $request['total_days'], $request['employee_id'], $request['leave_type_id']]);
                    } else {
                        // Remove from pending
                        $stmt = db()->prepare("
                            UPDATE leave_balances 
                            SET pending_days = pending_days - ?
                            WHERE employee_id = ? AND leave_type_id = ? AND year = YEAR(CURDATE())
                        ");
                        $stmt->execute([$request['total_days'], $request['employee_id'], $request['leave_type_id']]);
                    }
                    
                    $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                }
                redirect('leaves.php');
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
    
    // Cancel own request
    if (isset($_POST['action']) && $_POST['action'] === 'cancel') {
        $request_id = (int)$_POST['request_id'];
        
        if (!hasPermission('leaves.cancel_own')) {
            $error = __('msg_permission_denied');
        } else {
            try {
                // Get and verify ownership
                $stmt = db()->prepare("SELECT * FROM leave_requests WHERE id = ? AND employee_id = ? AND status = 'pending'");
                $stmt->execute([$request_id, $myEmployee['id'] ?? 0]);
                $request = $stmt->fetch();
                
                if ($request) {
                    $stmt = db()->prepare("UPDATE leave_requests SET status = 'cancelled' WHERE id = ?");
                    $stmt->execute([$request_id]);
                    
                    // Remove from pending
                    $stmt = db()->prepare("
                        UPDATE leave_balances 
                        SET pending_days = pending_days - ?
                        WHERE employee_id = ? AND leave_type_id = ? AND year = YEAR(CURDATE())
                    ");
                    $stmt->execute([$request['total_days'], $request['employee_id'], $request['leave_type_id']]);
                    
                    $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
                }
                redirect('leaves.php');
            } catch (Exception $e) {
                $error = __('msg_error');
            }
        }
    }
}

// Filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_dept = $_GET['dept'] ?? '';
$filter_employee = $_GET['emp'] ?? '';

// Build query based on permissions
$leaves = [];
$canViewAll = hasPermission('leaves.view_all');
$canViewDept = hasPermission('leaves.view_department');

if ($action === 'list') {
    $sql = "SELECT lr.*, 
                   e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, e.department_id,
                   d.name as department_name,
                   lt.name as leave_type_name, lt.color as leave_type_color,
                   u.username as reviewer_name
            FROM leave_requests lr
            JOIN employees e ON lr.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            JOIN leave_types lt ON lr.leave_type_id = lt.id
            LEFT JOIN users u ON lr.reviewed_by = u.id
            WHERE 1=1";
    $params = [];
    
    // Permission-based filtering
    if (!$canViewAll) {
        if ($canViewDept && $myEmployee) {
            $sql .= " AND e.department_id = ?";
            $params[] = $myEmployee['department_id'];
        } elseif ($myEmployee) {
            $sql .= " AND lr.employee_id = ?";
            $params[] = $myEmployee['id'];
        } else {
            $sql .= " AND 1=0"; // No access
        }
    }
    
    // Apply filters
    if ($filter_status) {
        $sql .= " AND lr.status = ?";
        $params[] = $filter_status;
    }
    if ($filter_type) {
        $sql .= " AND lr.leave_type_id = ?";
        $params[] = $filter_type;
    }
    if ($filter_dept && $canViewAll) {
        $sql .= " AND e.department_id = ?";
        $params[] = $filter_dept;
    }
    
    $sql .= " ORDER BY lr.created_at DESC";
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $leaves = $stmt->fetchAll();
}

// Get my leave balances
$myBalances = [];
if ($myEmployee) {
    $stmt = db()->prepare("
        SELECT lb.*, lt.name as leave_type_name, lt.color, lt.hours_per_year,
               COALESCE(lb.total_hours, lb.total_days * 8) as total_hours,
               COALESCE(lb.used_hours, lb.used_days * 8) as used_hours,
               COALESCE(lb.pending_hours, lb.pending_days * 8) as pending_hours,
               COALESCE(lb.carried_over_hours, lb.carried_over * 8) as carried_over_hours,
               (COALESCE(lb.total_hours, lb.total_days * 8) + COALESCE(lb.carried_over_hours, lb.carried_over * 8) 
                - COALESCE(lb.used_hours, lb.used_days * 8) - COALESCE(lb.pending_hours, lb.pending_days * 8)) as available_hours
        FROM leave_balances lb
        JOIN leave_types lt ON lb.leave_type_id = lt.id
        WHERE lb.employee_id = ? AND lb.year = YEAR(CURDATE())
        ORDER BY lt.sort_order
    ");
    $stmt->execute([$myEmployee['id']]);
    $myBalances = $stmt->fetchAll();
}

// Get pending count for badge
$pendingCount = 0;
if ($canViewAll || $canViewDept) {
    $sql = "SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON lr.employee_id = e.id WHERE lr.status = 'pending'";
    if ($canViewDept && !$canViewAll && $myEmployee) {
        $sql .= " AND e.department_id = " . (int)$myEmployee['department_id'];
    }
    $pendingCount = db()->query($sql)->fetchColumn();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?php echo e($error); ?></div>
<?php endif; ?>

<!-- My Leave Balance -->
<?php if ($myEmployee && !empty($myBalances)): ?>
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('leave_my_balance'); ?> - <?php echo date('Y'); ?></h2>
        <?php if (hasPermission('leaves.submit')): ?>
        <button class="btn btn-primary btn-sm" onclick="document.getElementById('requestModal').style.display='flex'">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('leave_request'); ?>
        </button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px;">
            <?php foreach ($myBalances as $bal): 
                $availableHours = $bal['available_hours'] ?? 0;
                $availableDays = round($availableHours / 8, 1);
                $usedHours = $bal['used_hours'] ?? 0;
                $totalHours = $bal['total_hours'] ?? 0;
                $pendingHours = $bal['pending_hours'] ?? 0;
            ?>
            <div style="background: <?php echo $bal['color']; ?>15; border-left: 4px solid <?php echo $bal['color']; ?>; padding: 16px; border-radius: 8px;">
                <div style="font-size: 13px; color: var(--gray-600); margin-bottom: 8px;"><?php echo e($bal['leave_type_name']); ?></div>
                <div style="display: flex; align-items: baseline; gap: 8px;">
                    <div style="font-size: 28px; font-weight: 700; color: <?php echo $bal['color']; ?>;"><?php echo number_format($availableDays, 1); ?></div>
                    <div style="font-size: 14px; color: var(--gray-500);">days</div>
                </div>
                <div style="font-size: 13px; color: <?php echo $bal['color']; ?>; margin-top: 4px;">
                    (<?php echo number_format($availableHours, 0); ?> hours)
                </div>
                <div style="font-size: 12px; color: var(--gray-500); margin-top: 8px;">
                    <?php echo __('leave_used'); ?>: <?php echo number_format($usedHours / 8, 1); ?> days (<?php echo number_format($usedHours, 0); ?>h)
                    <br>Total: <?php echo number_format($totalHours / 8, 1); ?> days (<?php echo number_format($totalHours, 0); ?>h)
                    <?php if ($pendingHours > 0): ?>
                    <br><span style="color: var(--warning);"><?php echo __('status_pending'); ?>: <?php echo number_format($pendingHours / 8, 1); ?> days</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('status'); ?></label>
                <select name="status" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>><?php echo __('status_pending'); ?></option>
                    <option value="approved" <?php echo $filter_status === 'approved' ? 'selected' : ''; ?>><?php echo __('status_approved'); ?></option>
                    <option value="rejected" <?php echo $filter_status === 'rejected' ? 'selected' : ''; ?>><?php echo __('status_rejected'); ?></option>
                    <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>><?php echo __('leave_cancelled'); ?></option>
                </select>
            </div>
            <div style="min-width: 150px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('leave_type'); ?></label>
                <select name="type" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($leaveTypes as $lt): ?>
                    <option value="<?php echo $lt['id']; ?>" <?php echo $filter_type == $lt['id'] ? 'selected' : ''; ?>><?php echo e($lt['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($canViewAll): ?>
            <div style="min-width: 150px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('department'); ?></label>
                <select name="dept" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo $dept['id']; ?>" <?php echo $filter_dept == $dept['id'] ? 'selected' : ''; ?>><?php echo e($dept['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            <a href="leaves.php" class="btn btn-secondary"><?php echo __('all'); ?></a>
            <?php if ($pendingCount > 0): ?>
            <a href="leaves.php?status=pending" class="btn btn-warning">
                <?php echo __('status_pending'); ?> (<?php echo $pendingCount; ?>)
            </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Leave Requests List -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('leave_requests'); ?> (<?php echo count($leaves); ?>)</h2>
    </div>
    <div class="card-body">
        <?php if (empty($leaves)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('employee'); ?></th>
                        <th><?php echo __('leave_type'); ?></th>
                        <th><?php echo __('leave_dates'); ?></th>
                        <th><?php echo __('leave_days'); ?></th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('leave_reviewed_by'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($leaves as $leave): ?>
                    <tr>
                        <td>
                            <div style="font-weight: 500;"><?php echo e($leave['employee_name']); ?></div>
                            <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($leave['employee_code']); ?></div>
                        </td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 6px;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background: <?php echo $leave['leave_type_color']; ?>;"></span>
                                <?php echo e($leave['leave_type_name']); ?>
                            </span>
                        </td>
                        <td>
                            <div><?php echo date('M j', strtotime($leave['start_date'])); ?> - <?php echo date('M j, Y', strtotime($leave['end_date'])); ?></div>
                        </td>
                        <td><strong><?php echo number_format($leave['total_days'], 1); ?></strong></td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $leave['status'] === 'approved' ? 'success' : 
                                    ($leave['status'] === 'pending' ? 'warning' : 
                                    ($leave['status'] === 'rejected' ? 'danger' : 'secondary')); 
                            ?>">
                                <?php echo __('status_' . $leave['status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($leave['reviewed_by']): ?>
                            <div style="font-size: 13px;"><?php echo e($leave['reviewer_name']); ?></div>
                            <div style="font-size: 11px; color: var(--gray-500);"><?php echo date('M j, H:i', strtotime($leave['reviewed_at'])); ?></div>
                            <?php else: ?>
                            <span style="color: var(--gray-400);">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <!-- View details -->
                                <button class="btn btn-secondary btn-sm" onclick="viewLeave(<?php echo htmlspecialchars(json_encode($leave)); ?>)">
                                    <?php echo __('action_view'); ?>
                                </button>
                                
                                <?php if ($leave['status'] === 'pending'): ?>
                                    <!-- Approve/Reject for managers -->
                                    <?php if (hasAnyPermission(['leaves.approve_all', 'leaves.approve_department'])): ?>
                                    <button class="btn btn-success btn-sm" onclick="approveLeave(<?php echo $leave['id']; ?>)">
                                        <?php echo __('leave_approve'); ?>
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="rejectLeave(<?php echo $leave['id']; ?>)">
                                        <?php echo __('leave_reject'); ?>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- Cancel own request -->
                                    <?php if ($myEmployee && $leave['employee_id'] == $myEmployee['id'] && hasPermission('leaves.cancel_own')): ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('<?php echo __('msg_confirm_delete'); ?>')">
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="request_id" value="<?php echo $leave['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><?php echo __('leave_cancel'); ?></button>
                                    </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Submit Request Modal -->
<?php if ($myEmployee && hasPermission('leaves.submit')): ?>
<div id="requestModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><?php echo __('leave_request'); ?></h3>
            <button onclick="document.getElementById('requestModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--gray-500);">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" style="padding: 20px;">
            <input type="hidden" name="action" value="submit">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('leave_type'); ?> *</label>
                <select name="leave_type_id" class="form-select" required>
                    <option value="">-- <?php echo __('select'); ?> --</option>
                    <?php foreach ($leaveTypes as $lt): 
                        $hoursPerYear = $lt['hours_per_year'] ?? ($lt['days_per_year'] * 8);
                        $daysPerYear = round($hoursPerYear / 8, 1);
                    ?>
                    <option value="<?php echo $lt['id']; ?>"><?php echo e($lt['name']); ?> (<?php echo $daysPerYear; ?> days / <?php echo $hoursPerYear; ?>h per year)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <!-- Leave Unit Selection -->
            <div class="form-group">
                <label class="form-label">Leave Duration Type *</label>
                <div style="display: flex; gap: 16px;">
                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
                        <input type="radio" name="leave_unit" value="days" checked onchange="toggleLeaveUnit(this.value)">
                        <span>Full Days</span>
                    </label>
                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
                        <input type="radio" name="leave_unit" value="hours" onchange="toggleLeaveUnit(this.value)">
                        <span>Hours (8 hours = 1 day)</span>
                    </label>
                </div>
            </div>
            
            <!-- Days-based inputs -->
            <div id="daysInputs">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('leave_start_date'); ?> *</label>
                        <input type="date" name="start_date" class="form-input" min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('leave_end_date'); ?> *</label>
                        <input type="date" name="end_date" class="form-input" min="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Hours-based inputs -->
            <div id="hoursInputs" style="display: none;">
                <div class="form-group">
                    <label class="form-label">Date *</label>
                    <input type="date" name="hours_date" class="form-input" min="<?php echo date('Y-m-d'); ?>">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label class="form-label">Start Time *</label>
                        <input type="time" name="start_time" class="form-input" value="09:00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">End Time *</label>
                        <input type="time" name="end_time" class="form-input" value="17:00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hours</label>
                        <input type="number" name="total_hours" class="form-input" id="totalHoursInput" readonly value="8" style="background: var(--gray-100);">
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('leave_reason'); ?></label>
                <textarea name="reason" class="form-input" rows="3" placeholder="<?php echo __('leave_reason_placeholder'); ?>"></textarea>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('leave_document'); ?></label>
                <input type="file" name="document" class="form-input" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                <small style="color: var(--gray-500);">PDF, JPG, PNG, DOC (max 5MB)</small>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('requestModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo __('leave_submit'); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleLeaveUnit(unit) {
    document.getElementById('daysInputs').style.display = unit === 'days' ? 'block' : 'none';
    document.getElementById('hoursInputs').style.display = unit === 'hours' ? 'block' : 'none';
    
    // Toggle required attributes
    const daysInputs = document.querySelectorAll('#daysInputs input');
    const hoursInputs = document.querySelectorAll('#hoursInputs input');
    
    daysInputs.forEach(input => input.required = (unit === 'days'));
    hoursInputs.forEach(input => {
        if (input.type !== 'number') input.required = (unit === 'hours');
    });
}

// Calculate hours from time inputs
document.querySelectorAll('input[name="start_time"], input[name="end_time"]').forEach(input => {
    input.addEventListener('change', function() {
        const startTime = document.querySelector('input[name="start_time"]').value;
        const endTime = document.querySelector('input[name="end_time"]').value;
        if (startTime && endTime) {
            const start = new Date('2000-01-01 ' + startTime);
            const end = new Date('2000-01-01 ' + endTime);
            let hours = (end - start) / (1000 * 60 * 60);
            if (hours < 0) hours += 24;
            document.getElementById('totalHoursInput').value = hours.toFixed(1);
        }
    });
});
</script>
<?php endif; ?>

<!-- View Details Modal -->
<div id="viewModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><?php echo __('leave_details'); ?></h3>
            <button onclick="document.getElementById('viewModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--gray-500);">&times;</button>
        </div>
        <div id="viewContent" style="padding: 20px;"></div>
    </div>
</div>

<!-- Approve Modal -->
<div id="approveModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;"><?php echo __('leave_approve'); ?></h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="approve">
            <input type="hidden" name="request_id" id="approveRequestId">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('leave_notes'); ?></label>
                <textarea name="review_notes" class="form-input" rows="3"></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('approveModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-success"><?php echo __('leave_approve'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;"><?php echo __('leave_reject'); ?></h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="request_id" id="rejectRequestId">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('leave_reject_reason'); ?> *</label>
                <textarea name="review_notes" class="form-input" rows="3" required></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('rejectModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-danger"><?php echo __('leave_reject'); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function viewLeave(leave) {
    let html = `
        <table style="width: 100%;">
            <tr><td style="padding: 8px 0; color: var(--gray-500); width: 40%;"><?php echo __('employee'); ?></td><td style="padding: 8px 0;"><strong>${leave.employee_name}</strong> (${leave.employee_code})</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('department'); ?></td><td style="padding: 8px 0;">${leave.department_name || '-'}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_type'); ?></td><td style="padding: 8px 0;"><span style="display: inline-flex; align-items: center; gap: 6px;"><span style="width: 10px; height: 10px; border-radius: 50%; background: ${leave.leave_type_color};"></span>${leave.leave_type_name}</span></td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_dates'); ?></td><td style="padding: 8px 0;">${leave.start_date} - ${leave.end_date}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_days'); ?></td><td style="padding: 8px 0;"><strong>${leave.total_days}</strong></td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_reason'); ?></td><td style="padding: 8px 0;">${leave.reason || '-'}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('status'); ?></td><td style="padding: 8px 0;"><span class="badge badge-${leave.status === 'approved' ? 'success' : (leave.status === 'pending' ? 'warning' : 'danger')}">${leave.status}</span></td></tr>
        </table>
    `;
    
    if (leave.reviewed_by) {
        html += `
            <hr style="margin: 16px 0; border: none; border-top: 1px solid var(--gray-200);">
            <h4 style="margin-bottom: 12px; color: var(--gray-600);"><?php echo __('leave_review_info'); ?></h4>
            <table style="width: 100%;">
                <tr><td style="padding: 8px 0; color: var(--gray-500); width: 40%;"><?php echo __('leave_reviewed_by'); ?></td><td style="padding: 8px 0;">${leave.reviewer_name}</td></tr>
                <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_reviewed_at'); ?></td><td style="padding: 8px 0;">${leave.reviewed_at}</td></tr>
                <tr><td style="padding: 8px 0; color: var(--gray-500);"><?php echo __('leave_notes'); ?></td><td style="padding: 8px 0;">${leave.review_notes || '-'}</td></tr>
            </table>
        `;
    }
    
    if (leave.document_path) {
        html += `<p style="margin-top: 16px;"><a href="../assets/uploads/${leave.document_path}" target="_blank" class="btn btn-secondary btn-sm"><?php echo __('leave_view_document'); ?></a></p>`;
    }
    
    document.getElementById('viewContent').innerHTML = html;
    document.getElementById('viewModal').style.display = 'flex';
}

function approveLeave(id) {
    document.getElementById('approveRequestId').value = id;
    document.getElementById('approveModal').style.display = 'flex';
}

function rejectLeave(id) {
    document.getElementById('rejectRequestId').value = id;
    document.getElementById('rejectModal').style.display = 'flex';
}

// Close modals on outside click
document.querySelectorAll('#requestModal, #viewModal, #approveModal, #rejectModal').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
    });
});
</script>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
