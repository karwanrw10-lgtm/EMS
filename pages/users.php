<?php
/**
 * Users Management - Employee Management System
 * System users with login accounts
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasPermission('users.view_all')) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_users'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Get all roles for dropdown
$roles = db()->query("SELECT * FROM roles ORDER BY level")->fetchAll();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Create/Update user
    if (isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'])) {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $role_id = (int)($_POST['role_id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        $employee_id = !empty($_POST['employee_id']) ? (int)$_POST['employee_id'] : null;
        
        // Validation
        if (empty($username)) {
            $error = __('username') . ' ' . __('required');
        } elseif (empty($email)) {
            $error = __('email') . ' ' . __('required');
        } elseif ($_POST['action'] === 'create' && empty($password)) {
            $error = __('password') . ' ' . __('required');
        } elseif (!empty($password) && strlen($password) < 6) {
            $error = 'Password must be at least 6 characters';
        } elseif ($role_id == 0) {
            $error = __('role') . ' ' . __('required');
        } else {
            try {
                // Check role permission
                $targetRole = null;
                foreach ($roles as $r) {
                    if ($r['id'] == $role_id) $targetRole = $r;
                }
                
                // Check if user can create this role level
                $canCreate = false;
                if (isSuperAdmin()) {
                    $canCreate = true;
                } elseif (hasPermission('users.manage_admins') && $targetRole['level'] >= 2) {
                    $canCreate = true;
                } elseif (hasPermission('users.create_manager') && $targetRole['level'] >= 3) {
                    $canCreate = true;
                } elseif (hasPermission('users.create_employee') && $targetRole['level'] >= 4) {
                    $canCreate = true;
                }
                
                if (!$canCreate) {
                    $error = __('msg_permission_denied');
                } else {
                    if ($_POST['action'] === 'create') {
                        // Check username/email uniqueness
                        $stmt = db()->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                        $stmt->execute([$username, $email]);
                        if ($stmt->fetch()) {
                            $error = 'Username or email already exists';
                        } else {
                            // Create user
                            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                            $stmt = db()->prepare("INSERT INTO users (username, email, phone, password, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                            $stmt->execute([$username, $email, $phone, $hashedPassword, $status]);
                            $newUserId = db()->lastInsertId();
                            
                            // Assign role
                            $stmt = db()->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                            $stmt->execute([$newUserId, $role_id]);
                            
                            // Link to employee if selected
                            if ($employee_id) {
                                $stmt = db()->prepare("UPDATE employees SET user_id = ? WHERE id = ?");
                                $stmt->execute([$newUserId, $employee_id]);
                            }
                            
                            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                            redirect('users.php');
                        }
                    } else {
                        // Update user
                        $userId = (int)$_POST['user_id'];
                        
                        // Check uniqueness excluding current user
                        $stmt = db()->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
                        $stmt->execute([$username, $email, $userId]);
                        if ($stmt->fetch()) {
                            $error = 'Username or email already exists';
                        } else {
                            // Update user
                            if (!empty($password)) {
                                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                                $stmt = db()->prepare("UPDATE users SET username = ?, email = ?, phone = ?, password = ?, status = ?, updated_at = NOW() WHERE id = ?");
                                $stmt->execute([$username, $email, $phone, $hashedPassword, $status, $userId]);
                            } else {
                                $stmt = db()->prepare("UPDATE users SET username = ?, email = ?, phone = ?, status = ?, updated_at = NOW() WHERE id = ?");
                                $stmt->execute([$username, $email, $phone, $status, $userId]);
                            }
                            
                            // Update role
                            $stmt = db()->prepare("DELETE FROM user_roles WHERE user_id = ?");
                            $stmt->execute([$userId]);
                            $stmt = db()->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                            $stmt->execute([$userId, $role_id]);
                            
                            // Update employee link
                            // First remove any existing link to this user
                            $stmt = db()->prepare("UPDATE employees SET user_id = NULL WHERE user_id = ?");
                            $stmt->execute([$userId]);
                            // Then set new link if provided
                            if ($employee_id) {
                                $stmt = db()->prepare("UPDATE employees SET user_id = ? WHERE id = ?");
                                $stmt->execute([$userId, $employee_id]);
                            }
                            
                            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                            redirect('users.php');
                        }
                    }
                }
            } catch (Exception $e) {
                $error = __('msg_error') . ': ' . $e->getMessage();
            }
        }
    }
    
    // Toggle status
    if (isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
        $userId = (int)$_POST['user_id'];
        $newStatus = $_POST['new_status'];
        
        if (!hasPermission('users.deactivate')) {
            $error = __('msg_permission_denied');
        } else {
            try {
                $stmt = db()->prepare("UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$newStatus, $userId]);
                $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
            } catch (Exception $e) {
                $_SESSION['flash'] = ['message' => __('msg_error'), 'type' => 'error'];
            }
            redirect('users.php');
        }
    }
}

// Handle delete
if ($action === 'delete' && $id) {
    if (!hasPermission('users.deactivate')) {
        $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    } else {
        try {
            // Don't allow deleting yourself
            if ($id == $_SESSION['user_id']) {
                $_SESSION['flash'] = ['message' => 'Cannot delete your own account', 'type' => 'error'];
            } else {
                // Remove role assignments first
                $stmt = db()->prepare("DELETE FROM user_roles WHERE user_id = ?");
                $stmt->execute([$id]);
                // Delete user
                $stmt = db()->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
            }
        } catch (Exception $e) {
            $_SESSION['flash'] = ['message' => __('msg_error'), 'type' => 'error'];
        }
    }
    redirect('users.php');
}

// Get user for edit
$user = null;
$userRole = null;
$userEmployee = null;
if ($action === 'edit' && $id) {
    $stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) redirect('users.php');
    
    // Get user's role
    $stmt = db()->prepare("SELECT role_id FROM user_roles WHERE user_id = ?");
    $stmt->execute([$id]);
    $userRole = $stmt->fetchColumn();
    
    // Get linked employee
    $stmt = db()->prepare("SELECT id FROM employees WHERE user_id = ?");
    $stmt->execute([$id]);
    $userEmployee = $stmt->fetchColumn();
}

// Get all users for list
$users = [];
if ($action === 'list') {
    $users = db()->query("
        SELECT u.*, r.display_name as role_name, r.level as role_level,
               e.id as employee_id, CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM users u
        LEFT JOIN user_roles ur ON u.id = ur.user_id
        LEFT JOIN roles r ON ur.role_id = r.id
        LEFT JOIN employees e ON u.id = e.user_id
        ORDER BY r.level, u.username
    ")->fetchAll();
}

// Get unlinked employees for dropdown
$unlinkedEmployees = db()->query("
    SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name 
    FROM employees 
    WHERE user_id IS NULL AND status = 'active'
    ORDER BY first_name
")->fetchAll();

// If editing, also include the currently linked employee
if ($userEmployee) {
    $stmt = db()->prepare("SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name FROM employees WHERE id = ?");
    $stmt->execute([$userEmployee]);
    $currentEmployee = $stmt->fetch();
    if ($currentEmployee) {
        array_unshift($unlinkedEmployees, $currentEmployee);
    }
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($action === 'list'): ?>
<!-- List View -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('nav_users'); ?> (<?php echo count($users); ?>)</h2>
        <?php if (hasAnyPermission(['users.create_super_admin', 'users.manage_admins', 'users.create_manager', 'users.create_employee'])): ?>
        <a href="?action=add" class="btn btn-primary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('action_add'); ?>
        </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($users)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('username'); ?></th>
                        <th><?php echo __('email'); ?></th>
                        <th><?php echo __('role'); ?></th>
                        <th><?php echo __('employee'); ?></th>
                        <th><?php echo __('last_login'); ?></th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="width: 36px; height: 36px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 600;">
                                    <?php echo strtoupper(substr($u['username'], 0, 1)); ?>
                                </div>
                                <div>
                                    <strong><?php echo e($u['username']); ?></strong>
                                    <?php if ($u['id'] == $_SESSION['user_id']): ?>
                                    <span style="font-size: 11px; color: var(--primary);">(You)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><?php echo e($u['email']); ?></td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $u['role_level'] == 1 ? 'danger' : 
                                    ($u['role_level'] == 2 ? 'warning' : 
                                    ($u['role_level'] == 3 ? 'info' : 'secondary')); 
                            ?>">
                                <?php echo e($u['role_name'] ?? 'No Role'); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($u['employee_id']): ?>
                            <a href="employees.php?action=view&id=<?php echo $u['employee_id']; ?>" style="color: var(--primary);">
                                <?php echo e($u['employee_name']); ?>
                            </a>
                            <?php else: ?>
                            <span style="color: var(--gray-400);">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($u['last_login_at']): ?>
                            <div style="font-size: 13px;"><?php echo date('M j, Y', strtotime($u['last_login_at'])); ?></div>
                            <div style="font-size: 11px; color: var(--gray-500);"><?php echo date('H:i', strtotime($u['last_login_at'])); ?></div>
                            <?php else: ?>
                            <span style="color: var(--gray-400);">Never</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $u['status'] === 'active' ? 'success' : 'danger'; ?>">
                                <?php echo __('status_' . $u['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px;">
                                <a href="?action=edit&id=<?php echo $u['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
                                <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                    <?php if (hasPermission('users.deactivate')): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $u['status'] === 'active' ? 'inactive' : 'active'; ?>">
                                        <button type="submit" class="btn btn-<?php echo $u['status'] === 'active' ? 'warning' : 'success'; ?> btn-sm">
                                            <?php echo $u['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                        </button>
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

<?php else: ?>
<!-- Add/Edit Form -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo $action === 'edit' ? __('action_edit') : __('action_add'); ?> <?php echo __('user'); ?></h2>
        <a href="users.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <?php if ($error): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" style="max-width: 600px;">
            <input type="hidden" name="action" value="<?php echo $user ? 'update' : 'create'; ?>">
            <?php if ($user): ?>
            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('username'); ?> *</label>
                    <input type="text" name="username" class="form-input" value="<?php echo e($user['username'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('email'); ?> *</label>
                    <input type="email" name="email" class="form-input" value="<?php echo e($user['email'] ?? ''); ?>" required>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('phone'); ?></label>
                    <input type="tel" name="phone" class="form-input" value="<?php echo e($user['phone'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('password'); ?> <?php echo $user ? '(leave blank to keep)' : '*'; ?></label>
                    <input type="password" name="password" class="form-input" <?php echo $user ? '' : 'required'; ?> minlength="6">
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('role'); ?> *</label>
                    <select name="role_id" class="form-select" required>
                        <option value="">-- <?php echo __('select'); ?> --</option>
                        <?php foreach ($roles as $role): ?>
                            <?php 
                            // Check if user can assign this role
                            $canAssign = false;
                            if (isSuperAdmin()) $canAssign = true;
                            elseif (hasPermission('users.manage_admins') && $role['level'] >= 2) $canAssign = true;
                            elseif (hasPermission('users.create_manager') && $role['level'] >= 3) $canAssign = true;
                            elseif (hasPermission('users.create_employee') && $role['level'] >= 4) $canAssign = true;
                            
                            if ($canAssign):
                            ?>
                            <option value="<?php echo $role['id']; ?>" <?php echo $userRole == $role['id'] ? 'selected' : ''; ?>>
                                <?php echo e($role['display_name']); ?>
                            </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('status'); ?></label>
                    <select name="status" class="form-select">
                        <option value="active" <?php echo ($user['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>><?php echo __('status_active'); ?></option>
                        <option value="inactive" <?php echo ($user['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>><?php echo __('status_inactive'); ?></option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('employee'); ?> (Link to employee record)</label>
                <select name="employee_id" class="form-select">
                    <option value="">-- No link --</option>
                    <?php foreach ($unlinkedEmployees as $emp): ?>
                    <option value="<?php echo $emp['id']; ?>" <?php echo $userEmployee == $emp['id'] ? 'selected' : ''; ?>>
                        <?php echo e($emp['employee_code'] . ' - ' . $emp['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <small style="color: var(--gray-500);">Link this user account to an employee record for attendance and leave management</small>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="users.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
