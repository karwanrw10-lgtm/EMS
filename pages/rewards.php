<?php
/**
 * Rewards & Penalties Management - Employee Management System
 * Issue, approve, track rewards and penalties
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasAnyPermission(['rewards.view_all', 'rewards.view_department', 'rewards.view_own'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_rewards'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Get current user's employee record
$myEmployee = null;
$stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$myEmployee = $stmt->fetch();

// Get reward/penalty types
$rewardTypes = db()->query("SELECT * FROM reward_penalty_types WHERE type = 'reward' AND status = 'active' ORDER BY name")->fetchAll();
$penaltyTypes = db()->query("SELECT * FROM reward_penalty_types WHERE type = 'penalty' AND status = 'active' ORDER BY name")->fetchAll();
$allTypes = db()->query("SELECT * FROM reward_penalty_types WHERE status = 'active' ORDER BY type, name")->fetchAll();

// Get employees for dropdown
$employees = [];
if (hasPermission('rewards.create')) {
    if (hasPermission('rewards.view_all')) {
        $employees = db()->query("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status = 'active' ORDER BY first_name")->fetchAll();
    } elseif (hasPermission('rewards.view_department') && $myEmployee) {
        $stmt = db()->prepare("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status = 'active' AND department_id = ? ORDER BY first_name");
        $stmt->execute([$myEmployee['department_id']]);
        $employees = $stmt->fetchAll();
    }
}

// Get departments for filter
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Create reward/penalty
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        if (!hasPermission('rewards.create')) {
            $error = __('msg_permission_denied');
        } else {
            $employee_id = (int)$_POST['employee_id'];
            $type_id = (int)$_POST['type_id'];
            $date = $_POST['date'];
            $amount = (float)$_POST['amount'];
            $reason = trim($_POST['reason'] ?? '');
            $reference_number = trim($_POST['reference_number'] ?? '');
            
            // Handle document upload
            $documentPath = null;
            if (isset($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
                $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'rp_' . time() . '_' . uniqid() . '.' . $ext;
                    $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                    if (move_uploaded_file($_FILES['document']['tmp_name'], $uploadPath)) {
                        $documentPath = $filename;
                    }
                }
            }
            
            try {
                $stmt = db()->prepare("INSERT INTO rewards_penalties (employee_id, type_id, date, amount, reason, reference_number, document_path, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())");
                $stmt->execute([$employee_id, $type_id, $date, $amount, $reason, $reference_number, $documentPath, $_SESSION['user_id']]);
                
                $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                redirect('rewards.php');
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
    
    // Approve/Pay
    if (isset($_POST['action']) && in_array($_POST['action'], ['approve', 'pay', 'cancel'])) {
        $record_id = (int)$_POST['record_id'];
        $notes = trim($_POST['notes'] ?? '');
        
        if ($_POST['action'] === 'approve' && !hasPermission('rewards.approve')) {
            $error = __('msg_permission_denied');
        } else {
            try {
                if ($_POST['action'] === 'approve') {
                    $stmt = db()->prepare("UPDATE rewards_penalties SET status = 'approved', approved_by = ?, approved_at = NOW(), notes = ? WHERE id = ? AND status = 'pending'");
                    $stmt->execute([$_SESSION['user_id'], $notes, $record_id]);
                } elseif ($_POST['action'] === 'pay') {
                    $paid_date = $_POST['paid_date'] ?? date('Y-m-d');
                    $stmt = db()->prepare("UPDATE rewards_penalties SET status = 'paid', paid_date = ?, notes = ? WHERE id = ? AND status = 'approved'");
                    $stmt->execute([$paid_date, $notes, $record_id]);
                } elseif ($_POST['action'] === 'cancel') {
                    $stmt = db()->prepare("UPDATE rewards_penalties SET status = 'cancelled', notes = ? WHERE id = ? AND status = 'pending'");
                    $stmt->execute([$notes, $record_id]);
                }
                
                $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                redirect('rewards.php');
            } catch (Exception $e) {
                $error = __('msg_error');
            }
        }
    }
}

// Filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_type = $_GET['type'] ?? ''; // 'reward' or 'penalty'
$filter_category = $_GET['cat'] ?? '';
$filter_dept = $_GET['dept'] ?? '';
$filter_month = $_GET['month'] ?? '';

// Build query based on permissions
$records = [];
$canViewAll = hasPermission('rewards.view_all');
$canViewDept = hasPermission('rewards.view_department');

if ($action === 'list') {
    $sql = "SELECT rp.*, 
                   e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, e.department_id,
                   d.name as department_name,
                   rpt.name as type_name, rpt.type as reward_or_penalty, rpt.category,
                   u.username as approved_by_name
            FROM rewards_penalties rp
            JOIN employees e ON rp.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            JOIN reward_penalty_types rpt ON rp.type_id = rpt.id
            LEFT JOIN users u ON rp.approved_by = u.id
            WHERE 1=1";
    $params = [];
    
    // Permission-based filtering
    if (!$canViewAll) {
        if ($canViewDept && $myEmployee) {
            $sql .= " AND e.department_id = ?";
            $params[] = $myEmployee['department_id'];
        } elseif ($myEmployee) {
            $sql .= " AND rp.employee_id = ?";
            $params[] = $myEmployee['id'];
        } else {
            $sql .= " AND 1=0";
        }
    }
    
    // Apply filters
    if ($filter_status) {
        $sql .= " AND rp.status = ?";
        $params[] = $filter_status;
    }
    if ($filter_type) {
        $sql .= " AND rpt.type = ?";
        $params[] = $filter_type;
    }
    if ($filter_category) {
        $sql .= " AND rpt.category = ?";
        $params[] = $filter_category;
    }
    if ($filter_dept && $canViewAll) {
        $sql .= " AND e.department_id = ?";
        $params[] = $filter_dept;
    }
    if ($filter_month) {
        $sql .= " AND DATE_FORMAT(rp.date, '%Y-%m') = ?";
        $params[] = $filter_month;
    }
    
    $sql .= " ORDER BY rp.created_at DESC";
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
}

// Calculate totals
$totalRewards = 0;
$totalPenalties = 0;
foreach ($records as $r) {
    if ($r['reward_or_penalty'] === 'reward' && in_array($r['status'], ['approved', 'paid'])) {
        $totalRewards += $r['amount'];
    } elseif ($r['reward_or_penalty'] === 'penalty' && in_array($r['status'], ['approved', 'paid'])) {
        $totalPenalties += $r['amount'];
    }
}

// Count pending
$pendingCount = 0;
if (hasPermission('rewards.approve')) {
    $sql = "SELECT COUNT(*) FROM rewards_penalties rp JOIN employees e ON rp.employee_id = e.id WHERE rp.status = 'pending'";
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

<?php if ($action === 'list'): ?>
<!-- Summary Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 20px; border-radius: 12px;">
        <div style="font-size: 14px; opacity: 0.9;">Total Rewards</div>
        <div style="font-size: 28px; font-weight: 700;"><?php echo number_format($totalRewards, 0); ?> IQD</div>
    </div>
    <div style="background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; padding: 20px; border-radius: 12px;">
        <div style="font-size: 14px; opacity: 0.9;">Total Penalties</div>
        <div style="font-size: 28px; font-weight: 700;"><?php echo number_format($totalPenalties, 0); ?> IQD</div>
    </div>
    <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff; padding: 20px; border-radius: 12px;">
        <div style="font-size: 14px; opacity: 0.9;">Net Balance</div>
        <div style="font-size: 28px; font-weight: 700;"><?php echo number_format($totalRewards - $totalPenalties, 0); ?> IQD</div>
    </div>
</div>

<!-- Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="min-width: 120px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">Type</label>
                <select name="type" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="reward" <?php echo $filter_type === 'reward' ? 'selected' : ''; ?>>🎁 Rewards</option>
                    <option value="penalty" <?php echo $filter_type === 'penalty' ? 'selected' : ''; ?>>⚠️ Penalties</option>
                </select>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('status'); ?></label>
                <select name="status" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $filter_status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="paid" <?php echo $filter_status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                    <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">Category</label>
                <select name="cat" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="performance" <?php echo $filter_category === 'performance' ? 'selected' : ''; ?>>Performance</option>
                    <option value="attendance" <?php echo $filter_category === 'attendance' ? 'selected' : ''; ?>>Attendance</option>
                    <option value="behavior" <?php echo $filter_category === 'behavior' ? 'selected' : ''; ?>>Behavior</option>
                    <option value="safety" <?php echo $filter_category === 'safety' ? 'selected' : ''; ?>>Safety</option>
                    <option value="achievement" <?php echo $filter_category === 'achievement' ? 'selected' : ''; ?>>Achievement</option>
                    <option value="violation" <?php echo $filter_category === 'violation' ? 'selected' : ''; ?>>Violation</option>
                </select>
            </div>
            <?php if ($canViewAll): ?>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('department'); ?></label>
                <select name="dept" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo $dept['id']; ?>" <?php echo $filter_dept == $dept['id'] ? 'selected' : ''; ?>><?php echo e($dept['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">Month</label>
                <input type="month" name="month" class="form-input" value="<?php echo e($filter_month); ?>">
            </div>
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            <a href="rewards.php" class="btn btn-secondary"><?php echo __('all'); ?></a>
            <?php if ($pendingCount > 0): ?>
            <a href="rewards.php?status=pending" class="btn btn-warning">
                Pending (<?php echo $pendingCount; ?>)
            </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Records List -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('nav_rewards'); ?> (<?php echo count($records); ?>)</h2>
        <?php if (hasPermission('rewards.create')): ?>
        <div style="display: flex; gap: 8px;">
            <button class="btn btn-success btn-sm" onclick="openAddModal('reward')">
                🎁 <?php echo __('reward_add'); ?>
            </button>
            <button class="btn btn-warning btn-sm" onclick="openAddModal('penalty')">
                ⚠️ <?php echo __('penalty_add'); ?>
            </button>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($records)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th><?php echo __('employee'); ?></th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                    <tr>
                        <td><?php echo date('M j, Y', strtotime($r['date'])); ?></td>
                        <td>
                            <div style="font-weight: 500;"><?php echo e($r['employee_name']); ?></div>
                            <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($r['department_name'] ?? '-'); ?></div>
                        </td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 6px;">
                                <?php echo $r['reward_or_penalty'] === 'reward' ? '🎁' : '⚠️'; ?>
                                <?php echo e($r['type_name']); ?>
                            </span>
                        </td>
                        <td><span class="badge badge-secondary"><?php echo ucfirst($r['category']); ?></span></td>
                        <td>
                            <strong style="color: <?php echo $r['reward_or_penalty'] === 'reward' ? 'var(--success)' : 'var(--danger)'; ?>;">
                                <?php echo $r['reward_or_penalty'] === 'reward' ? '+' : '-'; ?><?php echo number_format($r['amount'], 0); ?>
                            </strong>
                            <span style="font-size: 11px; color: var(--gray-500);">IQD</span>
                        </td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $r['status'] === 'paid' ? 'success' : 
                                    ($r['status'] === 'approved' ? 'info' : 
                                    ($r['status'] === 'pending' ? 'warning' : 'secondary')); 
                            ?>">
                                <?php echo ucfirst($r['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button class="btn btn-secondary btn-sm" onclick="viewRecord(<?php echo htmlspecialchars(json_encode($r)); ?>)"><?php echo __('action_view'); ?></button>
                                <?php if ($r['status'] === 'pending' && hasPermission('rewards.approve')): ?>
                                <button class="btn btn-success btn-sm" onclick="approveRecord(<?php echo $r['id']; ?>)">Approve</button>
                                <button class="btn btn-danger btn-sm" onclick="cancelRecord(<?php echo $r['id']; ?>)">Cancel</button>
                                <?php endif; ?>
                                <?php if ($r['status'] === 'approved' && hasPermission('rewards.approve')): ?>
                                <button class="btn btn-primary btn-sm" onclick="markPaid(<?php echo $r['id']; ?>)">Mark Paid</button>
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

<!-- Add Modal -->
<?php if (hasPermission('rewards.create')): ?>
<div id="addModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;" id="addModalTitle">Add Reward</h3>
            <button onclick="document.getElementById('addModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--gray-500);">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" style="padding: 20px;">
            <input type="hidden" name="action" value="create">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('employee'); ?> *</label>
                <select name="employee_id" class="form-select" required>
                    <option value="">-- <?php echo __('select'); ?> --</option>
                    <?php foreach ($employees as $emp): ?>
                    <option value="<?php echo $emp['id']; ?>"><?php echo e($emp['employee_code'] . ' - ' . $emp['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">Type *</label>
                <select name="type_id" class="form-select" id="typeSelect" required onchange="updateDefaultAmount()">
                    <option value="">-- <?php echo __('select'); ?> --</option>
                    <optgroup label="🎁 Rewards" id="rewardOptions">
                        <?php foreach ($rewardTypes as $rt): ?>
                        <option value="<?php echo $rt['id']; ?>" data-amount="<?php echo $rt['default_amount']; ?>"><?php echo e($rt['name']); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="⚠️ Penalties" id="penaltyOptions">
                        <?php foreach ($penaltyTypes as $pt): ?>
                        <option value="<?php echo $pt['id']; ?>" data-amount="<?php echo $pt['default_amount']; ?>"><?php echo e($pt['name']); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Date *</label>
                    <input type="date" name="date" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Amount (IQD) *</label>
                    <input type="number" name="amount" id="amountInput" class="form-input" required min="0" step="1000">
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label">Reference Number</label>
                <input type="text" name="reference_number" class="form-input" placeholder="e.g., HR-2025-001">
            </div>
            
            <div class="form-group">
                <label class="form-label">Reason *</label>
                <textarea name="reason" class="form-input" rows="3" required></textarea>
            </div>
            
            <div class="form-group">
                <label class="form-label">Supporting Document</label>
                <input type="file" name="document" class="form-input" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('addModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- View Modal -->
<div id="viewModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><?php echo __('details'); ?></h3>
            <button onclick="document.getElementById('viewModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--gray-500);">&times;</button>
        </div>
        <div id="viewContent" style="padding: 20px;"></div>
    </div>
</div>

<!-- Approve Modal -->
<div id="approveModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;">Approve</h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="approve">
            <input type="hidden" name="record_id" id="approveRecordId">
            
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="3"></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('approveModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-success">Approve</button>
            </div>
        </form>
    </div>
</div>

<!-- Cancel Modal -->
<div id="cancelModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;">Cancel</h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="record_id" id="cancelRecordId">
            
            <div class="form-group">
                <label class="form-label">Cancellation Reason *</label>
                <textarea name="notes" class="form-input" rows="3" required></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('cancelModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-danger">Cancel Record</button>
            </div>
        </form>
    </div>
</div>

<!-- Mark Paid Modal -->
<div id="paidModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;">Mark as Paid</h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="pay">
            <input type="hidden" name="record_id" id="paidRecordId">
            
            <div class="form-group">
                <label class="form-label">Payment Date *</label>
                <input type="date" name="paid_date" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2"></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('paidModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-primary">Mark Paid</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal(type) {
    document.getElementById('addModalTitle').textContent = type === 'reward' ? 'Add Reward 🎁' : 'Add Penalty ⚠️';
    
    // Show/hide optgroups based on type
    const rewardOpts = document.getElementById('rewardOptions');
    const penaltyOpts = document.getElementById('penaltyOptions');
    
    if (type === 'reward') {
        rewardOpts.style.display = '';
        penaltyOpts.style.display = 'none';
    } else {
        rewardOpts.style.display = 'none';
        penaltyOpts.style.display = '';
    }
    
    document.getElementById('typeSelect').value = '';
    document.getElementById('amountInput').value = '';
    document.getElementById('addModal').style.display = 'flex';
}

function updateDefaultAmount() {
    const select = document.getElementById('typeSelect');
    const option = select.options[select.selectedIndex];
    const defaultAmount = option.getAttribute('data-amount');
    if (defaultAmount) {
        document.getElementById('amountInput').value = defaultAmount;
    }
}

function viewRecord(record) {
    let html = `
        <table style="width: 100%;">
            <tr><td style="padding: 8px 0; color: var(--gray-500); width: 40%;">Employee</td><td style="padding: 8px 0;"><strong>${record.employee_name}</strong></td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Department</td><td style="padding: 8px 0;">${record.department_name || '-'}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Type</td><td style="padding: 8px 0;">${record.reward_or_penalty === 'reward' ? '🎁' : '⚠️'} ${record.type_name}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Category</td><td style="padding: 8px 0;">${record.category}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Date</td><td style="padding: 8px 0;">${record.date}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Amount</td><td style="padding: 8px 0;"><strong style="color: ${record.reward_or_penalty === 'reward' ? 'var(--success)' : 'var(--danger)'};">${record.reward_or_penalty === 'reward' ? '+' : '-'}${Number(record.amount).toLocaleString()} IQD</strong></td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Status</td><td style="padding: 8px 0;">${record.status}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Reference</td><td style="padding: 8px 0;">${record.reference_number || '-'}</td></tr>
            <tr><td style="padding: 8px 0; color: var(--gray-500);">Reason</td><td style="padding: 8px 0;">${record.reason || '-'}</td></tr>
        </table>
    `;
    
    if (record.approved_by) {
        html += `
            <hr style="margin: 16px 0; border: none; border-top: 1px solid var(--gray-200);">
            <table style="width: 100%;">
                <tr><td style="padding: 8px 0; color: var(--gray-500); width: 40%;">Approved By</td><td style="padding: 8px 0;">${record.approved_by_name}</td></tr>
                <tr><td style="padding: 8px 0; color: var(--gray-500);">Approved At</td><td style="padding: 8px 0;">${record.approved_at}</td></tr>
                ${record.paid_date ? '<tr><td style="padding: 8px 0; color: var(--gray-500);">Paid Date</td><td style="padding: 8px 0;">' + record.paid_date + '</td></tr>' : ''}
                ${record.notes ? '<tr><td style="padding: 8px 0; color: var(--gray-500);">Notes</td><td style="padding: 8px 0;">' + record.notes + '</td></tr>' : ''}
            </table>
        `;
    }
    
    document.getElementById('viewContent').innerHTML = html;
    document.getElementById('viewModal').style.display = 'flex';
}

function approveRecord(id) {
    document.getElementById('approveRecordId').value = id;
    document.getElementById('approveModal').style.display = 'flex';
}

function cancelRecord(id) {
    document.getElementById('cancelRecordId').value = id;
    document.getElementById('cancelModal').style.display = 'flex';
}

function markPaid(id) {
    document.getElementById('paidRecordId').value = id;
    document.getElementById('paidModal').style.display = 'flex';
}

// Close modals on outside click
document.querySelectorAll('#addModal, #viewModal, #approveModal, #cancelModal, #paidModal').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
    });
});
</script>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
