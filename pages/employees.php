<?php
/**
 * Employees Management - Employee Management System
 * Full CRUD with multi-language support
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

// Check permission
if (!hasAnyPermission(['users.view_all', 'users.view_department', 'users.create_employee', 'users.create_contract_daily'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_employees'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Get departments for dropdown
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();

// Generate next employee code
function getNextEmployeeCode() {
    $stmt = db()->query("SELECT employee_code FROM employees ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    if ($last) {
        $num = (int)substr($last, 3) + 1;
        return 'EMP' . str_pad($num, 3, '0', STR_PAD_LEFT);
    }
    return 'EMP001';
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'employee_code' => trim($_POST['employee_code'] ?? ''),
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'gender' => $_POST['gender'] ?? 'male',
        'date_of_birth' => $_POST['date_of_birth'] ?: null,
        'national_id' => trim($_POST['national_id'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'address' => trim($_POST['address'] ?? ''),
        'department_id' => !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null,
        'job_title' => trim($_POST['job_title'] ?? ''),
        'employment_type' => $_POST['employment_type'] ?? 'permanent',
        'hire_date' => $_POST['hire_date'] ?? date('Y-m-d'),
        'end_date' => $_POST['end_date'] ?: null,
        'salary' => !empty($_POST['salary']) ? (float)$_POST['salary'] : null,
        'salary_type' => $_POST['salary_type'] ?? 'monthly',
        'status' => $_POST['status'] ?? 'active',
    ];
    
    // Validation
    if (empty($data['employee_code'])) {
        $error = __('employee_code') . ' ' . __('required');
    } elseif (empty($data['first_name'])) {
        $error = __('employee_first_name') . ' ' . __('required');
    } elseif (empty($data['last_name'])) {
        $error = __('employee_last_name') . ' ' . __('required');
    } elseif (empty($data['hire_date'])) {
        $error = __('employee_hire_date') . ' ' . __('required');
    } else {
        // Check permission based on employee type
        $canCreate = false;
        if ($data['employment_type'] === 'permanent' && hasPermission('users.create_employee')) {
            $canCreate = true;
        } elseif (in_array($data['employment_type'], ['contract', 'daily']) && hasAnyPermission(['users.create_employee', 'users.create_contract_daily'])) {
            $canCreate = true;
        }
        
        if (!$canCreate && !isset($_POST['id'])) {
            $error = __('msg_permission_denied');
        } else {
            try {
                // Handle photo upload
                $photoPath = null;
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                    $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = 'emp_' . time() . '_' . uniqid() . '.' . $ext;
                        $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                        if (move_uploaded_file($_FILES['photo']['tmp_name'], $uploadPath)) {
                            $photoPath = $filename;
                        }
                    }
                }
                
                // Handle National ID front photo
                $idFrontPath = null;
                if (!empty($_POST['national_id_front_base64'])) {
                    // Camera capture (base64)
                    $base64 = $_POST['national_id_front_base64'];
                    $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $base64);
                    $imageData = base64_decode($base64);
                    if ($imageData) {
                        $filename = 'id_front_' . time() . '_' . uniqid() . '.jpg';
                        file_put_contents(__DIR__ . '/../assets/uploads/' . $filename, $imageData);
                        $idFrontPath = $filename;
                    }
                } elseif (isset($_FILES['national_id_front']) && $_FILES['national_id_front']['error'] === UPLOAD_ERR_OK) {
                    $allowed = ['jpg', 'jpeg', 'png'];
                    $ext = strtolower(pathinfo($_FILES['national_id_front']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = 'id_front_' . time() . '_' . uniqid() . '.' . $ext;
                        $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                        if (move_uploaded_file($_FILES['national_id_front']['tmp_name'], $uploadPath)) {
                            $idFrontPath = $filename;
                        }
                    }
                }
                
                // Handle National ID back photo
                $idBackPath = null;
                if (!empty($_POST['national_id_back_base64'])) {
                    // Camera capture (base64)
                    $base64 = $_POST['national_id_back_base64'];
                    $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $base64);
                    $imageData = base64_decode($base64);
                    if ($imageData) {
                        $filename = 'id_back_' . time() . '_' . uniqid() . '.jpg';
                        file_put_contents(__DIR__ . '/../assets/uploads/' . $filename, $imageData);
                        $idBackPath = $filename;
                    }
                } elseif (isset($_FILES['national_id_back']) && $_FILES['national_id_back']['error'] === UPLOAD_ERR_OK) {
                    $allowed = ['jpg', 'jpeg', 'png'];
                    $ext = strtolower(pathinfo($_FILES['national_id_back']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = 'id_back_' . time() . '_' . uniqid() . '.' . $ext;
                        $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                        if (move_uploaded_file($_FILES['national_id_back']['tmp_name'], $uploadPath)) {
                            $idBackPath = $filename;
                        }
                    }
                }
                
                // Merge ID photos if both are uploaded
                $idMergedPath = null;
                if ($idFrontPath && $idBackPath) {
                    $frontFile = __DIR__ . '/../assets/uploads/' . $idFrontPath;
                    $backFile = __DIR__ . '/../assets/uploads/' . $idBackPath;
                    $mergedFilename = 'id_merged_' . time() . '_' . uniqid() . '.jpg';
                    $mergedFile = __DIR__ . '/../assets/uploads/' . $mergedFilename;
                    if (mergeImagesHorizontally($frontFile, $backFile, $mergedFile)) {
                        $idMergedPath = $mergedFilename;
                    }
                }
                
                if (isset($_POST['id']) && $_POST['id']) {
                    // Update
                    if (!hasAnyPermission(['users.edit_any', 'users.edit_department'])) {
                        $error = __('msg_permission_denied');
                    } else {
                        $sql = "UPDATE employees SET 
                            employee_code = ?, first_name = ?, last_name = ?, gender = ?,
                            date_of_birth = ?, national_id = ?, phone = ?, email = ?, address = ?,
                            department_id = ?, job_title = ?, employment_type = ?, hire_date = ?,
                            end_date = ?, salary = ?, salary_type = ?, status = ?, updated_at = NOW()";
                        $params = array_values($data);
                        
                        if ($photoPath) {
                            $sql .= ", photo = ?";
                            $params[] = $photoPath;
                        }
                        if ($idFrontPath) {
                            $sql .= ", national_id_front = ?";
                            $params[] = $idFrontPath;
                        }
                        if ($idBackPath) {
                            $sql .= ", national_id_back = ?";
                            $params[] = $idBackPath;
                        }
                        if ($idMergedPath) {
                            $sql .= ", national_id_merged = ?";
                            $params[] = $idMergedPath;
                        }
                        
                        $sql .= " WHERE id = ?";
                        $params[] = $_POST['id'];
                        
                        $stmt = db()->prepare($sql);
                        $stmt->execute($params);
                        $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                        redirect('employees.php');
                    }
                } else {
                    // Create
                    $sql = "INSERT INTO employees (
                        employee_code, first_name, last_name, gender, date_of_birth, national_id,
                        phone, email, address, department_id, job_title, employment_type,
                        hire_date, end_date, salary, salary_type, status, photo, 
                        national_id_front, national_id_back, national_id_merged,
                        created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                    
                    $stmt = db()->prepare($sql);
                    $stmt->execute([
                        $data['employee_code'], $data['first_name'], $data['last_name'], $data['gender'],
                        $data['date_of_birth'], $data['national_id'], $data['phone'], $data['email'],
                        $data['address'], $data['department_id'], $data['job_title'], $data['employment_type'],
                        $data['hire_date'], $data['end_date'], $data['salary'], $data['salary_type'],
                        $data['status'], $photoPath, $idFrontPath, $idBackPath, $idMergedPath, $_SESSION['user_id']
                    ]);
                    
                    // Create initial work history record
                    $newEmployeeId = db()->lastInsertId();
                    try {
                        $stmt = db()->prepare("INSERT INTO employee_work_history (employee_id, period_number, start_date, is_current) VALUES (?, 1, ?, 1)");
                        $stmt->execute([$newEmployeeId, $data['hire_date']]);
                    } catch (Exception $e) {
                        // Work history table might not exist yet
                    }
                    
                    $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                    redirect('employees.php');
                }
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
}

// Handle delete
if ($action === 'delete' && $id) {
    if (!hasPermission('users.delete')) {
        $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    } else {
        try {
            $stmt = db()->prepare("DELETE FROM employees WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
        } catch (Exception $e) {
            $_SESSION['flash'] = ['message' => __('msg_error'), 'type' => 'error'];
        }
    }
    redirect('employees.php');
}

// Get employee for edit/view
$employee = null;
if (in_array($action, ['edit', 'view']) && $id) {
    $stmt = db()->prepare("
        SELECT e.*, d.name as department_name 
        FROM employees e 
        LEFT JOIN departments d ON e.department_id = d.id 
        WHERE e.id = ?
    ");
    $stmt->execute([$id]);
    $employee = $stmt->fetch();
    if (!$employee) {
        redirect('employees.php');
    }
}

// Get employees list with filters
$employees = [];
$filter_type = $_GET['type'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_dept = $_GET['dept'] ?? '';
$search = $_GET['search'] ?? '';

if ($action === 'list') {
    $sql = "SELECT e.*, d.name as department_name 
            FROM employees e 
            LEFT JOIN departments d ON e.department_id = d.id 
            WHERE 1=1";
    $params = [];
    
    if ($filter_type) {
        $sql .= " AND e.employment_type = ?";
        $params[] = $filter_type;
    }
    if ($filter_status) {
        $sql .= " AND e.status = ?";
        $params[] = $filter_status;
    }
    if ($filter_dept) {
        $sql .= " AND e.department_id = ?";
        $params[] = $filter_dept;
    }
    if ($search) {
        $sql .= " AND (e.employee_code LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ? OR e.phone LIKE ?)";
        $searchTerm = "%$search%";
        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    }
    
    $sql .= " ORDER BY e.created_at DESC";
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $employees = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($action === 'list'): ?>
<!-- Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px;">
        <form method="GET" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="flex: 1; min-width: 150px;">
                <label class="form-label" style="font-size: 12px; margin-bottom: 4px;"><?php echo __('action_search'); ?></label>
                <input type="text" name="search" class="form-input" value="<?php echo e($search); ?>" placeholder="<?php echo __('employee_code'); ?>, <?php echo __('employee_name'); ?>...">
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
                    <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>><?php echo __('status_active'); ?></option>
                    <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>><?php echo __('status_inactive'); ?></option>
                    <option value="terminated" <?php echo $filter_status === 'terminated' ? 'selected' : ''; ?>>Terminated</option>
                    <option value="on_leave" <?php echo $filter_status === 'on_leave' ? 'selected' : ''; ?>><?php echo __('attendance_on_leave'); ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo __('action_filter'); ?></button>
            <a href="employees.php" class="btn btn-secondary"><?php echo __('all'); ?></a>
        </form>
    </div>
</div>

<!-- List View -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('employees'); ?> (<?php echo count($employees); ?>)</h2>
        <?php if (hasAnyPermission(['users.create_employee', 'users.create_contract_daily'])): ?>
        <a href="?action=add" class="btn btn-primary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('employee_add'); ?>
        </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($employees)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('employee_code'); ?></th>
                        <th><?php echo __('employee_name'); ?></th>
                        <th><?php echo __('employee_type'); ?></th>
                        <th><?php echo __('department'); ?></th>
                        <th><?php echo __('employee_job_title'); ?></th>
                        <th><?php echo __('employee_phone'); ?></th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $emp): ?>
                    <tr>
                        <td><strong><?php echo e($emp['employee_code']); ?></strong></td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <?php if ($emp['photo']): ?>
                                <img src="../assets/uploads/<?php echo e($emp['photo']); ?>" style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover;">
                                <?php else: ?>
                                <div style="width: 36px; height: 36px; background: var(--primary-light); color: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600;">
                                    <?php echo strtoupper(substr($emp['first_name'], 0, 1)); ?>
                                </div>
                                <?php endif; ?>
                                <div>
                                    <div style="font-weight: 500;"><?php echo e($emp['first_name'] . ' ' . $emp['last_name']); ?></div>
                                    <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($emp['email'] ?? ''); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $emp['employment_type'] === 'permanent' ? 'info' : ($emp['employment_type'] === 'contract' ? 'warning' : 'secondary'); ?>">
                                <?php echo __('employee_type_' . $emp['employment_type']); ?>
                            </span>
                        </td>
                        <td><?php echo e($emp['department_name'] ?? '-'); ?></td>
                        <td><?php echo e($emp['job_title'] ?? '-'); ?></td>
                        <td><?php echo e($emp['phone'] ?? '-'); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $emp['status'] === 'active' ? 'success' : ($emp['status'] === 'on_leave' ? 'warning' : 'danger'); ?>">
                                <?php echo __('status_' . $emp['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px;">
                                <a href="?action=view&id=<?php echo $emp['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_view'); ?></a>
                                <?php if (hasAnyPermission(['users.edit_any', 'users.edit_department'])): ?>
                                <a href="?action=edit&id=<?php echo $emp['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
                                <?php endif; ?>
                                <?php if (hasPermission('users.delete')): ?>
                                <a href="?action=delete&id=<?php echo $emp['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete()"><?php echo __('action_delete'); ?></a>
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

<?php elseif ($action === 'view'): ?>
<!-- View Details -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo e($employee['first_name'] . ' ' . $employee['last_name']); ?></h2>
        <div style="display: flex; gap: 8px;">
            <?php if (hasAnyPermission(['users.edit_any', 'users.edit_department'])): ?>
            <a href="?action=edit&id=<?php echo $employee['id']; ?>" class="btn btn-primary btn-sm"><?php echo __('action_edit'); ?></a>
            <?php endif; ?>
            <a href="employees.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
        </div>
    </div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px;">
            <!-- Personal Info -->
            <div>
                <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase;"><?php echo __('info'); ?></h4>
                <div style="text-align: center; margin-bottom: 20px;">
                    <?php if ($employee['photo']): ?>
                    <img src="../assets/uploads/<?php echo e($employee['photo']); ?>" style="width: 120px; height: 120px; border-radius: 50%; object-fit: cover;">
                    <?php else: ?>
                    <div style="width: 120px; height: 120px; background: var(--primary); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 48px; font-weight: 600; margin: 0 auto;">
                        <?php echo strtoupper(substr($employee['first_name'], 0, 1)); ?>
                    </div>
                    <?php endif; ?>
                </div>
                <table style="width: 100%;">
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_code'); ?></td><td style="padding: 8px 0;"><strong><?php echo e($employee['employee_code']); ?></strong></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_name'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['first_name'] . ' ' . $employee['last_name']); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_gender'); ?></td><td style="padding: 8px 0;"><?php echo __('employee_' . $employee['gender']); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_dob'); ?></td><td style="padding: 8px 0;"><?php echo $employee['date_of_birth'] ?? '-'; ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_phone'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['phone'] ?? '-'); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_email'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['email'] ?? '-'); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_address'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['address'] ?? '-'); ?></td></tr>
                </table>
            </div>
            
            <!-- Employment Info -->
            <div>
                <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase;">Employment Info</h4>
                <table style="width: 100%;">
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_type'); ?></td><td style="padding: 8px 0;"><span class="badge badge-info"><?php echo __('employee_type_' . $employee['employment_type']); ?></span></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('department'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['department_name'] ?? '-'); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_job_title'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['job_title'] ?? '-'); ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_hire_date'); ?></td><td style="padding: 8px 0;"><?php echo e($employee['hire_date']); ?></td></tr>
                    <?php 
                    // Calculate and display work experience
                    $experience = calculateWorkExperience($employee['hire_date']);
                    if ($experience):
                    ?>
                    <tr>
                        <td style="color: var(--gray-500); padding: 8px 0;">Work Experience</td>
                        <td style="padding: 8px 0;">
                            <strong style="color: var(--primary);"><?php echo $experience['formatted']; ?></strong>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('employee_salary'); ?></td><td style="padding: 8px 0;"><?php echo $employee['salary'] ? number_format($employee['salary'], 0) . ' (' . $employee['salary_type'] . ')' : '-'; ?></td></tr>
                    <tr><td style="color: var(--gray-500); padding: 8px 0;"><?php echo __('status'); ?></td><td style="padding: 8px 0;"><span class="badge badge-<?php echo $employee['status'] === 'active' ? 'success' : 'danger'; ?>"><?php echo __('status_' . $employee['status']); ?></span></td></tr>
                </table>
            </div>
        </div>
        
        <!-- Work History Section -->
        <?php 
        $workHistory = getEmployeeWorkHistory($employee['id']);
        $totalExperience = getEmployeeTotalExperience($employee['id']);
        if (!empty($workHistory) || $totalExperience): 
        ?>
        <div style="margin-top: 24px;">
            <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase; display: flex; justify-content: space-between; align-items: center;">
                <span>Work History</span>
                <?php if ($totalExperience && $totalExperience['periods'] > 1): ?>
                <span style="font-size: 12px; color: var(--primary); font-weight: normal;">
                    Total: <?php echo $totalExperience['formatted']; ?> (<?php echo $totalExperience['periods']; ?> periods)
                </span>
                <?php endif; ?>
            </h4>
            <?php if (!empty($workHistory)): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Period</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Duration</th>
                            <th>Status</th>
                            <th>Reason for Leaving</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workHistory as $period): 
                            $periodExp = calculateWorkExperience($period['start_date'], $period['end_date']);
                        ?>
                        <tr>
                            <td><strong>#<?php echo $period['period_number']; ?></strong></td>
                            <td><?php echo $period['start_date']; ?></td>
                            <td><?php echo $period['end_date'] ?? '<span style="color:var(--success);">Present</span>'; ?></td>
                            <td><?php echo $periodExp ? $periodExp['formatted'] : '-'; ?></td>
                            <td>
                                <span class="badge badge-<?php echo $period['is_current'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $period['is_current'] ? 'Current' : 'Ended'; ?>
                                </span>
                            </td>
                            <td><?php echo e($period['reason_for_leaving'] ?? '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p style="color: var(--gray-500);">No work history records found. Current period started: <?php echo $employee['hire_date']; ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- National ID Photos Section -->
        <?php if (!empty($employee['national_id_front']) || !empty($employee['national_id_back']) || !empty($employee['national_id_merged'])): ?>
        <div style="margin-top: 24px;">
            <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; text-transform: uppercase;">National ID Documents</h4>
            <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                <?php if (!empty($employee['national_id_merged'])): ?>
                <div style="text-align: center;">
                    <p style="font-size: 12px; color: var(--gray-500); margin-bottom: 8px;">Merged ID Card</p>
                    <img src="../assets/uploads/<?php echo e($employee['national_id_merged']); ?>" style="max-width: 400px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                </div>
                <?php else: ?>
                    <?php if (!empty($employee['national_id_front'])): ?>
                    <div style="text-align: center;">
                        <p style="font-size: 12px; color: var(--gray-500); margin-bottom: 8px;">Front Side</p>
                        <img src="../assets/uploads/<?php echo e($employee['national_id_front']); ?>" style="max-width: 200px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($employee['national_id_back'])): ?>
                    <div style="text-align: center;">
                        <p style="font-size: 12px; color: var(--gray-500); margin-bottom: 8px;">Back Side</p>
                        <img src="../assets/uploads/<?php echo e($employee['national_id_back']); ?>" style="max-width: 200px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- Add/Edit Form -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo $action === 'edit' ? __('employee_edit') : __('employee_add'); ?></h2>
        <a href="employees.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <?php if ($error): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" enctype="multipart/form-data">
            <?php if ($employee): ?>
            <input type="hidden" name="id" value="<?php echo $employee['id']; ?>">
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
                <!-- Personal Info -->
                <div>
                    <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; border-bottom: 1px solid var(--gray-200); padding-bottom: 8px;"><?php echo __('info'); ?></h4>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_code'); ?> *</label>
                        <input type="text" name="employee_code" class="form-input" value="<?php echo e($employee['employee_code'] ?? getNextEmployeeCode()); ?>" required>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_first_name'); ?> *</label>
                            <input type="text" name="first_name" class="form-input" value="<?php echo e($employee['first_name'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_last_name'); ?> *</label>
                            <input type="text" name="last_name" class="form-input" value="<?php echo e($employee['last_name'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_gender'); ?> *</label>
                            <select name="gender" class="form-select" required>
                                <option value="male" <?php echo ($employee['gender'] ?? 'male') === 'male' ? 'selected' : ''; ?>><?php echo __('employee_male'); ?></option>
                                <option value="female" <?php echo ($employee['gender'] ?? '') === 'female' ? 'selected' : ''; ?>><?php echo __('employee_female'); ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_dob'); ?></label>
                            <input type="date" name="date_of_birth" class="form-input" value="<?php echo e($employee['date_of_birth'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">National ID</label>
                        <input type="text" name="national_id" class="form-input" value="<?php echo e($employee['national_id'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_phone'); ?></label>
                        <input type="tel" name="phone" class="form-input" value="<?php echo e($employee['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_email'); ?></label>
                        <input type="email" name="email" class="form-input" value="<?php echo e($employee['email'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_address'); ?></label>
                        <textarea name="address" class="form-input" rows="2"><?php echo e($employee['address'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_photo'); ?></label>
                        <input type="file" name="photo" class="form-input" accept="image/*">
                        <?php if (!empty($employee['photo'])): ?>
                        <img src="../assets/uploads/<?php echo e($employee['photo']); ?>" style="width: 80px; height: 80px; border-radius: 8px; margin-top: 8px; object-fit: cover;">
                        <?php endif; ?>
                    </div>
                    
                    <!-- National ID Photos Section -->
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--gray-200);">
                        <label class="form-label" style="margin-bottom: 12px;">National ID Card Photos</label>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                            <!-- Front Side -->
                            <div>
                                <label style="font-size: 12px; color: var(--gray-600); display: block; margin-bottom: 4px;">Front Side</label>
                                <input type="file" name="national_id_front" class="form-input" accept="image/*" id="id_front_file" onchange="previewIdImage(this, 'front_preview')">
                                <input type="hidden" name="national_id_front_base64" id="id_front_base64">
                                <div id="front_preview" style="margin-top: 8px;">
                                    <?php if (!empty($employee['national_id_front'])): ?>
                                    <img src="../assets/uploads/<?php echo e($employee['national_id_front']); ?>" style="max-width: 100%; max-height: 100px; border-radius: 4px;">
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" style="margin-top: 8px; width: 100%;" onclick="openCamera('front')">
                                    📷 Use Camera
                                </button>
                            </div>
                            
                            <!-- Back Side -->
                            <div>
                                <label style="font-size: 12px; color: var(--gray-600); display: block; margin-bottom: 4px;">Back Side</label>
                                <input type="file" name="national_id_back" class="form-input" accept="image/*" id="id_back_file" onchange="previewIdImage(this, 'back_preview')">
                                <input type="hidden" name="national_id_back_base64" id="id_back_base64">
                                <div id="back_preview" style="margin-top: 8px;">
                                    <?php if (!empty($employee['national_id_back'])): ?>
                                    <img src="../assets/uploads/<?php echo e($employee['national_id_back']); ?>" style="max-width: 100%; max-height: 100px; border-radius: 4px;">
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" style="margin-top: 8px; width: 100%;" onclick="openCamera('back')">
                                    📷 Use Camera
                                </button>
                            </div>
                        </div>
                        
                        <?php if (!empty($employee['national_id_merged'])): ?>
                        <div style="margin-top: 12px;">
                            <label style="font-size: 12px; color: var(--gray-600); display: block; margin-bottom: 4px;">Merged ID Card</label>
                            <img src="../assets/uploads/<?php echo e($employee['national_id_merged']); ?>" style="max-width: 100%; max-height: 120px; border-radius: 4px;">
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Employment Info -->
                <div>
                    <h4 style="color: var(--gray-600); font-size: 14px; margin-bottom: 16px; border-bottom: 1px solid var(--gray-200); padding-bottom: 8px;">Employment Info</h4>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_type'); ?> *</label>
                        <select name="employment_type" class="form-select" required>
                            <option value="permanent" <?php echo ($employee['employment_type'] ?? 'permanent') === 'permanent' ? 'selected' : ''; ?>><?php echo __('employee_type_permanent'); ?></option>
                            <option value="contract" <?php echo ($employee['employment_type'] ?? '') === 'contract' ? 'selected' : ''; ?>><?php echo __('employee_type_contract'); ?></option>
                            <option value="daily" <?php echo ($employee['employment_type'] ?? '') === 'daily' ? 'selected' : ''; ?>><?php echo __('employee_type_daily'); ?></option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('department'); ?></label>
                        <select name="department_id" class="form-select">
                            <option value="">-- <?php echo __('select'); ?> --</option>
                            <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>" <?php echo ($employee['department_id'] ?? '') == $dept['id'] ? 'selected' : ''; ?>>
                                <?php echo e($dept['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('employee_job_title'); ?></label>
                        <input type="text" name="job_title" class="form-input" value="<?php echo e($employee['job_title'] ?? ''); ?>">
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_hire_date'); ?> *</label>
                            <input type="date" name="hire_date" class="form-input" value="<?php echo e($employee['hire_date'] ?? date('Y-m-d')); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-input" value="<?php echo e($employee['end_date'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label"><?php echo __('employee_salary'); ?></label>
                            <input type="number" name="salary" class="form-input" value="<?php echo e($employee['salary'] ?? ''); ?>" step="0.01">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Type</label>
                            <select name="salary_type" class="form-select">
                                <option value="monthly" <?php echo ($employee['salary_type'] ?? 'monthly') === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                <option value="daily" <?php echo ($employee['salary_type'] ?? '') === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                <option value="hourly" <?php echo ($employee['salary_type'] ?? '') === 'hourly' ? 'selected' : ''; ?>>Hourly</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('status'); ?></label>
                        <select name="status" class="form-select">
                            <option value="active" <?php echo ($employee['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>><?php echo __('status_active'); ?></option>
                            <option value="inactive" <?php echo ($employee['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>><?php echo __('status_inactive'); ?></option>
                            <option value="on_leave" <?php echo ($employee['status'] ?? '') === 'on_leave' ? 'selected' : ''; ?>><?php echo __('attendance_on_leave'); ?></option>
                            <option value="terminated" <?php echo ($employee['status'] ?? '') === 'terminated' ? 'selected' : ''; ?>>Terminated</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--gray-200);">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="employees.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Camera Modal -->
<div id="cameraModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.8); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: #fff; border-radius: 12px; padding: 20px; max-width: 500px; width: 90%;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0;">Capture ID Card (<span id="cameraSide">Front</span> Side)</h3>
            <button type="button" onclick="closeCamera()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
        </div>
        <div style="position: relative; background: #000; border-radius: 8px; overflow: hidden;">
            <video id="cameraVideo" autoplay playsinline style="width: 100%; display: block;"></video>
            <!-- Card overlay guide -->
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 80%; height: 60%; border: 2px dashed #fff; border-radius: 8px; pointer-events: none;"></div>
        </div>
        <canvas id="cameraCanvas" style="display: none;"></canvas>
        <div style="display: flex; gap: 12px; margin-top: 16px;">
            <button type="button" class="btn btn-primary" style="flex: 1;" onclick="capturePhoto()">📷 Capture</button>
            <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeCamera()">Cancel</button>
        </div>
    </div>
</div>

<script>
let currentCameraSide = 'front';
let cameraStream = null;

function previewIdImage(input, previewId) {
    const preview = document.getElementById(previewId);
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = '<img src="' + e.target.result + '" style="max-width: 100%; max-height: 100px; border-radius: 4px;">';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function openCamera(side) {
    currentCameraSide = side;
    document.getElementById('cameraSide').textContent = side.charAt(0).toUpperCase() + side.slice(1);
    document.getElementById('cameraModal').style.display = 'flex';
    
    navigator.mediaDevices.getUserMedia({ 
        video: { 
            facingMode: 'environment', // Use back camera on mobile
            width: { ideal: 1280 },
            height: { ideal: 720 }
        } 
    })
    .then(function(stream) {
        cameraStream = stream;
        const video = document.getElementById('cameraVideo');
        video.srcObject = stream;
    })
    .catch(function(err) {
        alert('Camera access denied or not available: ' + err.message);
        closeCamera();
    });
}

function closeCamera() {
    document.getElementById('cameraModal').style.display = 'none';
    if (cameraStream) {
        cameraStream.getTracks().forEach(track => track.stop());
        cameraStream = null;
    }
}

function capturePhoto() {
    const video = document.getElementById('cameraVideo');
    const canvas = document.getElementById('cameraCanvas');
    const ctx = canvas.getContext('2d');
    
    // Set canvas size to video size
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    
    // Draw video frame to canvas
    ctx.drawImage(video, 0, 0);
    
    // Get image data
    const imageData = canvas.toDataURL('image/jpeg', 0.9);
    
    // Set preview
    const previewId = currentCameraSide + '_preview';
    document.getElementById(previewId).innerHTML = '<img src="' + imageData + '" style="max-width: 100%; max-height: 100px; border-radius: 4px;">';
    
    // Set hidden field for base64 data
    document.getElementById('id_' + currentCameraSide + '_base64').value = imageData;
    
    // Clear the file input since we're using camera
    document.getElementById('id_' + currentCameraSide + '_file').value = '';
    
    closeCamera();
}

// Close modal on outside click
document.getElementById('cameraModal').addEventListener('click', function(e) {
    if (e.target === this) closeCamera();
});
</script>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
