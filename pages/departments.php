<?php
/**
 * Departments Management - Employee Management System
 * Full CRUD with multi-language support
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

// Check permission
if (!hasAnyPermission(['departments.view_all', 'departments.create', 'departments.edit', 'departments.delete'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_departments'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $manager_id = !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null;
    $status = $_POST['status'] ?? 'active';
    
    if (empty($name)) {
        $error = __('department_name') . ' ' . __('required');
    } else {
        try {
            if (isset($_POST['id']) && $_POST['id']) {
                // Update
                if (!hasPermission('departments.edit')) {
                    $error = __('msg_permission_denied');
                } else {
                    $stmt = db()->prepare("UPDATE departments SET name = ?, description = ?, manager_id = ?, status = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$name, $description, $manager_id, $status, $_POST['id']]);
                    $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                    redirect('departments.php');
                }
            } else {
                // Create
                if (!hasPermission('departments.create')) {
                    $error = __('msg_permission_denied');
                } else {
                    $stmt = db()->prepare("INSERT INTO departments (name, description, manager_id, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$name, $description, $manager_id, $status, $_SESSION['user_id']]);
                    $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                    redirect('departments.php');
                }
            }
        } catch (Exception $e) {
            $error = __('msg_error') . ': ' . $e->getMessage();
        }
    }
}

// Handle delete
if ($action === 'delete' && $id) {
    if (!hasPermission('departments.delete')) {
        $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    } else {
        try {
            // Check if department has employees
            $stmt = db()->prepare("SELECT COUNT(*) FROM employees WHERE department_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) {
                $_SESSION['flash'] = ['message' => 'Cannot delete department with employees', 'type' => 'error'];
            } else {
                $stmt = db()->prepare("DELETE FROM departments WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
            }
        } catch (Exception $e) {
            $_SESSION['flash'] = ['message' => __('msg_error'), 'type' => 'error'];
        }
    }
    redirect('departments.php');
}

// Get department for edit
$department = null;
if ($action === 'edit' && $id) {
    $stmt = db()->prepare("SELECT * FROM departments WHERE id = ?");
    $stmt->execute([$id]);
    $department = $stmt->fetch();
    if (!$department) {
        redirect('departments.php');
    }
}

// Get all departments with employee count
$departments = [];
if ($action === 'list') {
    $stmt = db()->query("
        SELECT d.*, 
            COUNT(e.id) as employee_count,
            u.username as manager_name
        FROM departments d
        LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'active'
        LEFT JOIN users u ON d.manager_id = u.id
        GROUP BY d.id
        ORDER BY d.name
    ");
    $departments = $stmt->fetchAll();
}

// Get users for manager dropdown
$users = db()->query("SELECT id, username FROM users WHERE status = 'active' ORDER BY username")->fetchAll();

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($action === 'list'): ?>
<!-- List View -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('departments'); ?></h2>
        <?php if (hasPermission('departments.create')): ?>
        <a href="?action=add" class="btn btn-primary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            <?php echo __('department_add'); ?>
        </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($departments)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th><?php echo __('department_name'); ?></th>
                        <th><?php echo __('department_description'); ?></th>
                        <th><?php echo __('department_manager'); ?></th>
                        <th><?php echo __('department_employees'); ?></th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($departments as $i => $dept): ?>
                    <tr>
                        <td><?php echo $i + 1; ?></td>
                        <td><strong><?php echo e($dept['name']); ?></strong></td>
                        <td><?php echo e($dept['description'] ?? '-'); ?></td>
                        <td><?php echo e($dept['manager_name'] ?? '-'); ?></td>
                        <td><span class="badge badge-info"><?php echo $dept['employee_count']; ?></span></td>
                        <td>
                            <span class="badge badge-<?php echo $dept['status'] === 'active' ? 'success' : 'danger'; ?>">
                                <?php echo __('status_' . $dept['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 8px;">
                                <?php if (hasPermission('departments.edit')): ?>
                                <a href="?action=edit&id=<?php echo $dept['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
                                <?php endif; ?>
                                <?php if (hasPermission('departments.delete')): ?>
                                <a href="?action=delete&id=<?php echo $dept['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete()"><?php echo __('action_delete'); ?></a>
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
        <h2 class="card-title"><?php echo $action === 'edit' ? __('department_edit') : __('department_add'); ?></h2>
        <a href="departments.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <?php if ($error): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" style="max-width: 600px;">
            <?php if ($department): ?>
            <input type="hidden" name="id" value="<?php echo $department['id']; ?>">
            <?php endif; ?>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('department_name'); ?> *</label>
                <input type="text" name="name" class="form-input" value="<?php echo e($department['name'] ?? $_POST['name'] ?? ''); ?>" required>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('department_description'); ?></label>
                <textarea name="description" class="form-input" rows="3"><?php echo e($department['description'] ?? $_POST['description'] ?? ''); ?></textarea>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('department_manager'); ?></label>
                <select name="manager_id" class="form-select">
                    <option value="">-- <?php echo __('select'); ?> --</option>
                    <?php foreach ($users as $user): ?>
                    <option value="<?php echo $user['id']; ?>" <?php echo ($department['manager_id'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                        <?php echo e($user['username']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('status'); ?></label>
                <select name="status" class="form-select">
                    <option value="active" <?php echo ($department['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>><?php echo __('status_active'); ?></option>
                    <option value="inactive" <?php echo ($department['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>><?php echo __('status_inactive'); ?></option>
                </select>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="departments.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
