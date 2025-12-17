<?php
/**
 * Contracts Management - Employee Management System
 * Create, view, renew, terminate employee contracts
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasAnyPermission(['contracts.view_all', 'contracts.view_department', 'contracts.view_own'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_contracts'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Get current user's employee record
$myEmployee = null;
$stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$myEmployee = $stmt->fetch();

// Get contract types
$contractTypes = db()->query("SELECT * FROM contract_types WHERE status = 'active' ORDER BY name")->fetchAll();

// Get employees for dropdown
$employees = [];
if (hasAnyPermission(['contracts.create', 'contracts.edit'])) {
    if (hasPermission('contracts.view_all')) {
        $employees = db()->query("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status = 'active' ORDER BY first_name")->fetchAll();
    } elseif (hasPermission('contracts.view_department') && $myEmployee) {
        $stmt = db()->prepare("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE status = 'active' AND department_id = ? ORDER BY first_name");
        $stmt->execute([$myEmployee['department_id']]);
        $employees = $stmt->fetchAll();
    }
}

// Get departments for filter
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Generate contract number
function generateContractNumber() {
    $year = date('Y');
    $stmt = db()->query("SELECT MAX(CAST(SUBSTRING(contract_number, 9) AS UNSIGNED)) as max_num FROM contracts WHERE contract_number LIKE 'CON-{$year}-%'");
    $result = $stmt->fetch();
    $nextNum = ($result['max_num'] ?? 0) + 1;
    return 'CON-' . $year . '-' . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Create/Update contract
    if (isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'])) {
        if (!hasPermission('contracts.create') && !hasPermission('contracts.edit')) {
            $error = __('msg_permission_denied');
        } else {
            $employee_id = (int)$_POST['employee_id'];
            $contract_type_id = (int)$_POST['contract_type_id'];
            $contract_number = trim($_POST['contract_number'] ?? '');
            $start_date = $_POST['start_date'];
            $end_date = $_POST['end_date'] ?: null;
            $salary = !empty($_POST['salary']) ? (float)$_POST['salary'] : null;
            $salary_currency = $_POST['salary_currency'] ?? 'IQD';
            $salary_type = $_POST['salary_type'] ?? 'monthly';
            $working_hours = (float)($_POST['working_hours_per_day'] ?? 8);
            $working_days = (int)($_POST['working_days_per_week'] ?? 5);
            $terms = trim($_POST['terms'] ?? '');
            $status = $_POST['status'] ?? 'draft';
            
            // Calculate probation end date
            $probation_end_date = null;
            $stmt = db()->prepare("SELECT probation_days FROM contract_types WHERE id = ?");
            $stmt->execute([$contract_type_id]);
            $probationDays = $stmt->fetchColumn();
            if ($probationDays > 0) {
                $probation_end_date = date('Y-m-d', strtotime($start_date . ' + ' . $probationDays . ' days'));
            }
            
            // Handle document upload
            $documentPath = null;
            if (isset($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
                $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'contract_' . time() . '_' . uniqid() . '.' . $ext;
                    $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                    if (move_uploaded_file($_FILES['document']['tmp_name'], $uploadPath)) {
                        $documentPath = $filename;
                    }
                }
            }
            
            try {
                if ($_POST['action'] === 'create') {
                    if (empty($contract_number)) {
                        $contract_number = generateContractNumber();
                    }
                    
                    $sql = "INSERT INTO contracts (employee_id, contract_type_id, contract_number, start_date, end_date, probation_end_date, salary, salary_currency, salary_type, working_hours_per_day, working_days_per_week, terms, document_path, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                    $stmt = db()->prepare($sql);
                    $stmt->execute([$employee_id, $contract_type_id, $contract_number, $start_date, $end_date, $probation_end_date, $salary, $salary_currency, $salary_type, $working_hours, $working_days, $terms, $documentPath, $status, $_SESSION['user_id']]);
                    
                    $_SESSION['flash'] = ['message' => __('contract_created'), 'type' => 'success'];
                } else {
                    // Update
                    $contract_id = (int)$_POST['contract_id'];
                    $sql = "UPDATE contracts SET employee_id = ?, contract_type_id = ?, contract_number = ?, start_date = ?, end_date = ?, probation_end_date = ?, salary = ?, salary_currency = ?, salary_type = ?, working_hours_per_day = ?, working_days_per_week = ?, terms = ?, status = ?, updated_at = NOW()";
                    $params = [$employee_id, $contract_type_id, $contract_number, $start_date, $end_date, $probation_end_date, $salary, $salary_currency, $salary_type, $working_hours, $working_days, $terms, $status];
                    
                    if ($documentPath) {
                        $sql .= ", document_path = ?";
                        $params[] = $documentPath;
                    }
                    
                    $sql .= " WHERE id = ?";
                    $params[] = $contract_id;
                    
                    $stmt = db()->prepare($sql);
                    $stmt->execute($params);
                    
                    $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                }
                redirect('contracts.php');
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
    
    // Terminate contract
    if (isset($_POST['action']) && $_POST['action'] === 'terminate') {
        if (!hasPermission('contracts.terminate')) {
            $error = __('msg_permission_denied');
        } else {
            $contract_id = (int)$_POST['contract_id'];
            $termination_date = $_POST['termination_date'];
            $termination_reason = trim($_POST['termination_reason'] ?? '');
            
            try {
                $stmt = db()->prepare("UPDATE contracts SET status = 'terminated', termination_date = ?, termination_reason = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$termination_date, $termination_reason, $contract_id]);
                
                $_SESSION['flash'] = ['message' => __('contract_terminated'), 'type' => 'success'];
                redirect('contracts.php');
            } catch (Exception $e) {
                $error = __('msg_error');
            }
        }
    }
    
    // Renew contract
    if (isset($_POST['action']) && $_POST['action'] === 'renew') {
        if (!hasPermission('contracts.renew')) {
            $error = __('msg_permission_denied');
        } else {
            $contract_id = (int)$_POST['contract_id'];
            $new_start_date = $_POST['new_start_date'];
            $new_end_date = $_POST['new_end_date'] ?: null;
            $new_salary = !empty($_POST['new_salary']) ? (float)$_POST['new_salary'] : null;
            
            try {
                // Get original contract
                $stmt = db()->prepare("SELECT * FROM contracts WHERE id = ?");
                $stmt->execute([$contract_id]);
                $original = $stmt->fetch();
                
                if ($original) {
                    // Mark original as renewed
                    $stmt = db()->prepare("UPDATE contracts SET status = 'renewed', updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$contract_id]);
                    
                    // Create new contract
                    $newContractNumber = generateContractNumber();
                    $stmt = db()->prepare("INSERT INTO contracts (employee_id, contract_type_id, contract_number, start_date, end_date, salary, salary_currency, salary_type, working_hours_per_day, working_days_per_week, terms, status, renewed_from_id, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, NOW())");
                    $stmt->execute([
                        $original['employee_id'], $original['contract_type_id'], $newContractNumber,
                        $new_start_date, $new_end_date, $new_salary ?? $original['salary'],
                        $original['salary_currency'], $original['salary_type'],
                        $original['working_hours_per_day'], $original['working_days_per_week'],
                        $original['terms'], $contract_id, $_SESSION['user_id']
                    ]);
                    
                    $_SESSION['flash'] = ['message' => __('contract_renewed'), 'type' => 'success'];
                }
                redirect('contracts.php');
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
}

// Filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_dept = $_GET['dept'] ?? '';
$filter_expiring = isset($_GET['expiring']);

// Build query based on permissions
$contracts = [];
$canViewAll = hasPermission('contracts.view_all');
$canViewDept = hasPermission('contracts.view_department');

if ($action === 'list') {
    $sql = "SELECT c.*, 
                   e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, e.department_id,
                   d.name as department_name,
                   ct.name as contract_type_name
            FROM contracts c
            JOIN employees e ON c.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            JOIN contract_types ct ON c.contract_type_id = ct.id
            WHERE 1=1";
    $params = [];
    
    // Permission-based filtering
    if (!$canViewAll) {
        if ($canViewDept && $myEmployee) {
            $sql .= " AND e.department_id = ?";
            $params[] = $myEmployee['department_id'];
        } elseif ($myEmployee) {
            $sql .= " AND c.employee_id = ?";
            $params[] = $myEmployee['id'];
        } else {
            $sql .= " AND 1=0";
        }
    }
    
    // Apply filters
    if ($filter_status) {
        $sql .= " AND c.status = ?";
        $params[] = $filter_status;
    }
    if ($filter_type) {
        $sql .= " AND c.contract_type_id = ?";
        $params[] = $filter_type;
    }
    if ($filter_dept && $canViewAll) {
        $sql .= " AND e.department_id = ?";
        $params[] = $filter_dept;
    }
    if ($filter_expiring) {
        $sql .= " AND c.end_date IS NOT NULL AND c.end_date >= CURDATE() AND c.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND c.status = 'active'";
    }
    
    $sql .= " ORDER BY c.created_at DESC";
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $contracts = $stmt->fetchAll();
}

// Get contract for edit/view
$contract = null;
if (in_array($action, ['edit', 'view']) && $id) {
    $stmt = db()->prepare("
        SELECT c.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name, 
               d.name as department_name, ct.name as contract_type_name
        FROM contracts c
        JOIN employees e ON c.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        JOIN contract_types ct ON c.contract_type_id = ct.id
        WHERE c.id = ?
    ");
    $stmt->execute([$id]);
    $contract = $stmt->fetch();
    if (!$contract) redirect('contracts.php');
}

// Count expiring contracts
$expiringCount = 0;
if ($canViewAll || $canViewDept) {
    $sql = "SELECT COUNT(*) FROM contracts c JOIN employees e ON c.employee_id = e.id WHERE c.end_date IS NOT NULL AND c.end_date >= CURDATE() AND c.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND c.status = 'active'";
    if ($canViewDept && !$canViewAll && $myEmployee) {
        $sql .= " AND e.department_id = " . (int)$myEmployee['department_id'];
    }
    $expiringCount = db()->query($sql)->fetchColumn();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?php echo e($error); ?></div>
<?php endif; ?>

<?php if ($action === 'list'): ?>
<!-- Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('status'); ?></label>
                <select name="status" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <option value="draft" <?php echo $filter_status === 'draft' ? 'selected' : ''; ?>>Draft</option>
                    <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="expired" <?php echo $filter_status === 'expired' ? 'selected' : ''; ?>>Expired</option>
                    <option value="terminated" <?php echo $filter_status === 'terminated' ? 'selected' : ''; ?>>Terminated</option>
                    <option value="renewed" <?php echo $filter_status === 'renewed' ? 'selected' : ''; ?>>Renewed</option>
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('contract_type'); ?></label>
                <select name="type" class="form-select">
                    <option value=""><?php echo __('all'); ?></option>
                    <?php foreach ($contractTypes as $ct): ?>
                    <option value="<?php echo $ct['id']; ?>" <?php echo $filter_type == $ct['id'] ? 'selected' : ''; ?>><?php echo e($ct['name']); ?></option>
                    <?php endforeach; ?>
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
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            <a href="contracts.php" class="btn btn-secondary"><?php echo __('all'); ?></a>
            <?php if ($expiringCount > 0): ?>
            <a href="contracts.php?expiring=1" class="btn btn-warning">
                ⚠️ Expiring Soon (<?php echo $expiringCount; ?>)
            </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Contracts List -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('nav_contracts'); ?> (<?php echo count($contracts); ?>)</h2>
        <?php if (hasPermission('contracts.create')): ?>
        <a href="?action=add" class="btn btn-primary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('contract_add'); ?>
        </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($contracts)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('contract_number'); ?></th>
                        <th><?php echo __('employee'); ?></th>
                        <th><?php echo __('contract_type'); ?></th>
                        <th><?php echo __('contract_period'); ?></th>
                        <th><?php echo __('employee_salary'); ?></th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $c): 
                        $isExpiringSoon = $c['end_date'] && strtotime($c['end_date']) <= strtotime('+30 days') && $c['status'] === 'active';
                    ?>
                    <tr style="<?php echo $isExpiringSoon ? 'background: #fef3c7;' : ''; ?>">
                        <td><strong><?php echo e($c['contract_number']); ?></strong></td>
                        <td>
                            <div style="font-weight: 500;"><?php echo e($c['employee_name']); ?></div>
                            <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($c['employee_code']); ?></div>
                        </td>
                        <td><?php echo e($c['contract_type_name']); ?></td>
                        <td>
                            <div><?php echo date('M j, Y', strtotime($c['start_date'])); ?></div>
                            <div style="font-size: 12px; color: var(--gray-500);">
                                <?php if ($c['end_date']): ?>
                                to <?php echo date('M j, Y', strtotime($c['end_date'])); ?>
                                <?php if ($isExpiringSoon): ?>
                                <span style="color: var(--warning);">⚠️</span>
                                <?php endif; ?>
                                <?php else: ?>
                                <span style="color: var(--success);">Permanent</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($c['salary']): ?>
                            <strong><?php echo number_format($c['salary'], 0); ?></strong> <?php echo $c['salary_currency']; ?>
                            <div style="font-size: 11px; color: var(--gray-500);">/<?php echo $c['salary_type']; ?></div>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $c['status'] === 'active' ? 'success' : 
                                    ($c['status'] === 'draft' ? 'secondary' : 
                                    ($c['status'] === 'expired' || $c['status'] === 'terminated' ? 'danger' : 'info')); 
                            ?>">
                                <?php echo ucfirst($c['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <a href="?action=view&id=<?php echo $c['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_view'); ?></a>
                                <?php if ($c['status'] === 'active' || $c['status'] === 'draft'): ?>
                                    <?php if (hasPermission('contracts.edit')): ?>
                                    <a href="?action=edit&id=<?php echo $c['id']; ?>" class="btn btn-info btn-sm"><?php echo __('action_edit'); ?></a>
                                    <?php endif; ?>
                                    <?php if ($c['status'] === 'active' && hasPermission('contracts.terminate')): ?>
                                    <button class="btn btn-danger btn-sm" onclick="terminateContract(<?php echo $c['id']; ?>)"><?php echo __('contract_terminate'); ?></button>
                                    <?php endif; ?>
                                    <?php if ($c['status'] === 'active' && $c['end_date'] && hasPermission('contracts.renew')): ?>
                                    <button class="btn btn-success btn-sm" onclick="renewContract(<?php echo $c['id']; ?>, '<?php echo $c['end_date']; ?>', '<?php echo $c['salary']; ?>')"><?php echo __('contract_renew'); ?></button>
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

<!-- Terminate Modal -->
<div id="terminateModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;"><?php echo __('contract_terminate'); ?></h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="terminate">
            <input type="hidden" name="contract_id" id="terminateContractId">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('contract_termination_date'); ?> *</label>
                <input type="date" name="termination_date" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('contract_termination_reason'); ?> *</label>
                <textarea name="termination_reason" class="form-input" rows="3" required></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('terminateModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-danger"><?php echo __('contract_terminate'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Renew Modal -->
<div id="renewModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000;">
    <div style="background: #fff; border-radius: 12px; width: 90%; max-width: 400px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--gray-200);">
            <h3 style="margin: 0;"><?php echo __('contract_renew'); ?></h3>
        </div>
        <form method="POST" style="padding: 20px;">
            <input type="hidden" name="action" value="renew">
            <input type="hidden" name="contract_id" id="renewContractId">
            
            <div class="form-group">
                <label class="form-label"><?php echo __('contract_new_start_date'); ?> *</label>
                <input type="date" name="new_start_date" class="form-input" id="renewStartDate" required>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('contract_new_end_date'); ?></label>
                <input type="date" name="new_end_date" class="form-input" id="renewEndDate">
                <small style="color: var(--gray-500);">Leave empty for permanent contract</small>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('contract_new_salary'); ?></label>
                <input type="number" name="new_salary" class="form-input" id="renewSalary" step="0.01">
                <small style="color: var(--gray-500);">Leave empty to keep current salary</small>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('renewModal').style.display='none'"><?php echo __('action_cancel'); ?></button>
                <button type="submit" class="btn btn-success"><?php echo __('contract_renew'); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function terminateContract(id) {
    document.getElementById('terminateContractId').value = id;
    document.getElementById('terminateModal').style.display = 'flex';
}

function renewContract(id, endDate, salary) {
    document.getElementById('renewContractId').value = id;
    // Set new start date as day after current end date
    let newStart = new Date(endDate);
    newStart.setDate(newStart.getDate() + 1);
    document.getElementById('renewStartDate').value = newStart.toISOString().split('T')[0];
    document.getElementById('renewSalary').value = salary;
    document.getElementById('renewModal').style.display = 'flex';
}

// Close modals on outside click
document.querySelectorAll('#terminateModal, #renewModal').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
    });
});
</script>

<?php elseif ($action === 'view' && $contract): ?>
<!-- View Contract -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('contract_details'); ?>: <?php echo e($contract['contract_number']); ?></h2>
        <div style="display: flex; gap: 8px;">
            <a href="contracts.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
            <?php if (($contract['status'] === 'active' || $contract['status'] === 'draft') && hasPermission('contracts.edit')): ?>
            <a href="?action=edit&id=<?php echo $contract['id']; ?>" class="btn btn-primary btn-sm"><?php echo __('action_edit'); ?></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px;">
            <!-- Contract Info -->
            <div>
                <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase;">Contract Information</h4>
                <table style="width: 100%;">
                    <tr><td style="color: var(--gray-500); padding: 8px 0; width: 40%;"><?php echo __('contract_number'); ?></td><td style="padding: 8px 0;"><strong><?php echo e($contract['contract_number']); ?></strong></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('contract_type'); ?></td><td style="padding: 8px 0;"><?php echo e($contract['contract_type_name']); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('status'); ?></td><td style="padding: 8px 0;"><span class="badge badge-<?php echo $contract['status'] === 'active' ? 'success' : ($contract['status'] === 'draft' ? 'secondary' : 'danger'); ?>"><?php echo ucfirst($contract['status']); ?></span></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;">Start Date</td><td style="padding: 8px 0;"><?php echo date('M j, Y', strtotime($contract['start_date'])); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;">End Date</td><td style="padding: 8px 0;"><?php echo $contract['end_date'] ? date('M j, Y', strtotime($contract['end_date'])) : '<span style="color:var(--success);">Permanent</span>'; ?></td></tr>
                    <?php if ($contract['probation_end_date']): ?>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;">Probation Until</td><td style="padding: 8px 0;"><?php echo date('M j, Y', strtotime($contract['probation_end_date'])); ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
            
            <!-- Employee & Salary Info -->
            <div>
                <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase;">Employee & Compensation</h4>
                <table style="width: 100%;">
                    <tr><td style="color: var(--gray-500); padding: 8px 0; width: 40%;"><?php echo __('employee'); ?></td><td style="padding: 8px 0;"><strong><?php echo e($contract['employee_name']); ?></strong> (<?php echo e($contract['employee_code']); ?>)</td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('department'); ?></td><td style="padding: 8px 0;"><?php echo e($contract['department_name'] ?? '-'); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_salary'); ?></td><td style="padding: 8px 0;"><strong><?php echo $contract['salary'] ? number_format($contract['salary'], 0) . ' ' . $contract['salary_currency'] : '-'; ?></strong></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;">Salary Type</td><td style="padding: 8px 0;"><?php echo ucfirst($contract['salary_type']); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;">Working Hours</td><td style="padding: 8px 0;"><?php echo $contract['working_hours_per_day']; ?>h/day, <?php echo $contract['working_days_per_week']; ?> days/week</td></tr>
                </table>
            </div>
        </div>
        
        <?php if ($contract['terms']): ?>
        <div style="margin-top: 24px;">
            <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 12px; text-transform: uppercase;">Terms & Conditions</h4>
            <div style="background: var(--gray-50); padding: 16px; border-radius: 8px; white-space: pre-wrap;"><?php echo e($contract['terms']); ?></div>
        </div>
        <?php endif; ?>
        
        <?php if ($contract['document_path']): ?>
        <div style="margin-top: 24px;">
            <a href="../assets/uploads/<?php echo e($contract['document_path']); ?>" target="_blank" class="btn btn-secondary">📄 View Contract Document</a>
        </div>
        <?php endif; ?>
        
        <?php if ($contract['termination_date']): ?>
        <div style="margin-top: 24px; padding: 16px; background: #fee2e2; border-radius: 8px;">
            <h4 style="color: var(--danger); margin-bottom: 8px;">Termination Information</h4>
            <p><strong>Date:</strong> <?php echo date('M j, Y', strtotime($contract['termination_date'])); ?></p>
            <p><strong>Reason:</strong> <?php echo e($contract['termination_reason']); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- Add/Edit Form -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo $contract ? __('contract_edit') : __('contract_add'); ?></h2>
        <a href="contracts.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" style="max-width: 800px;">
            <input type="hidden" name="action" value="<?php echo $contract ? 'update' : 'create'; ?>">
            <?php if ($contract): ?>
            <input type="hidden" name="contract_id" value="<?php echo $contract['id']; ?>">
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('employee'); ?> *</label>
                    <select name="employee_id" class="form-select" required>
                        <option value="">-- <?php echo __('select'); ?> --</option>
                        <?php foreach ($employees as $emp): ?>
                        <option value="<?php echo $emp['id']; ?>" <?php echo ($contract['employee_id'] ?? '') == $emp['id'] ? 'selected' : ''; ?>>
                            <?php echo e($emp['employee_code'] . ' - ' . $emp['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('contract_type'); ?> *</label>
                    <select name="contract_type_id" class="form-select" required>
                        <option value="">-- <?php echo __('select'); ?> --</option>
                        <?php foreach ($contractTypes as $ct): ?>
                        <option value="<?php echo $ct['id']; ?>" <?php echo ($contract['contract_type_id'] ?? '') == $ct['id'] ? 'selected' : ''; ?>>
                            <?php echo e($ct['name']); ?> (<?php echo $ct['default_duration_months'] ?: 'Permanent'; ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('contract_number'); ?></label>
                    <input type="text" name="contract_number" class="form-input" value="<?php echo e($contract['contract_number'] ?? ''); ?>" placeholder="Auto-generated if empty">
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('status'); ?></label>
                    <select name="status" class="form-select">
                        <option value="draft" <?php echo ($contract['status'] ?? 'draft') === 'draft' ? 'selected' : ''; ?>>Draft</option>
                        <option value="active" <?php echo ($contract['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Active</option>
                    </select>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 16px;">
                <div class="form-group">
                    <label class="form-label">Start Date *</label>
                    <input type="date" name="start_date" class="form-input" value="<?php echo e($contract['start_date'] ?? date('Y-m-d')); ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-input" value="<?php echo e($contract['end_date'] ?? ''); ?>">
                    <small style="color: var(--gray-500);">Leave empty for permanent</small>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('employee_salary'); ?></label>
                    <input type="number" name="salary" class="form-input" value="<?php echo e($contract['salary'] ?? ''); ?>" step="0.01">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Currency</label>
                    <select name="salary_currency" class="form-select">
                        <option value="IQD" <?php echo ($contract['salary_currency'] ?? 'IQD') === 'IQD' ? 'selected' : ''; ?>>IQD</option>
                        <option value="USD" <?php echo ($contract['salary_currency'] ?? '') === 'USD' ? 'selected' : ''; ?>>USD</option>
                    </select>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 20px; margin-top: 16px;">
                <div class="form-group">
                    <label class="form-label">Salary Type</label>
                    <select name="salary_type" class="form-select">
                        <option value="monthly" <?php echo ($contract['salary_type'] ?? 'monthly') === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                        <option value="daily" <?php echo ($contract['salary_type'] ?? '') === 'daily' ? 'selected' : ''; ?>>Daily</option>
                        <option value="hourly" <?php echo ($contract['salary_type'] ?? '') === 'hourly' ? 'selected' : ''; ?>>Hourly</option>
                        <option value="project" <?php echo ($contract['salary_type'] ?? '') === 'project' ? 'selected' : ''; ?>>Per Project</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Hours/Day</label>
                    <input type="number" name="working_hours_per_day" class="form-input" value="<?php echo e($contract['working_hours_per_day'] ?? 8); ?>" step="0.5" min="1" max="24">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Days/Week</label>
                    <input type="number" name="working_days_per_week" class="form-input" value="<?php echo e($contract['working_days_per_week'] ?? 5); ?>" min="1" max="7">
                </div>
            </div>
            
            <div class="form-group" style="margin-top: 16px;">
                <label class="form-label">Terms & Conditions</label>
                <textarea name="terms" class="form-input" rows="4"><?php echo e($contract['terms'] ?? ''); ?></textarea>
            </div>
            
            <div class="form-group">
                <label class="form-label">Contract Document</label>
                <input type="file" name="document" class="form-input" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                <?php if (!empty($contract['document_path'])): ?>
                <p style="margin-top: 8px;"><a href="../assets/uploads/<?php echo e($contract['document_path']); ?>" target="_blank">📄 Current document</a></p>
                <?php endif; ?>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--gray-200);">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="contracts.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
