<?php
/**
 * Leave Types Management - Employee Management System
 * Configure leave types (Admin only)
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!hasPermission('leaves.configure_types')) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('leaves.php');
}

define('PAGE_TITLE', __('leave_types'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $name_ku = trim($_POST['name_ku'] ?? '');
    $name_ar = trim($_POST['name_ar'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $days_per_year = (int)($_POST['days_per_year'] ?? 0);
    $is_paid = isset($_POST['is_paid']) ? 1 : 0;
    $requires_approval = isset($_POST['requires_approval']) ? 1 : 0;
    $requires_document = isset($_POST['requires_document']) ? 1 : 0;
    $min_days_notice = (int)($_POST['min_days_notice'] ?? 0);
    $max_consecutive_days = (int)($_POST['max_consecutive_days'] ?? 0);
    $color = $_POST['color'] ?? '#3b82f6';
    $status = $_POST['status'] ?? 'active';
    
    if (empty($name)) {
        $error = __('leave_type') . ' ' . __('required');
    } else {
        try {
            if (isset($_POST['id']) && $_POST['id']) {
                // Update
                $stmt = db()->prepare("UPDATE leave_types SET name = ?, name_ku = ?, name_ar = ?, description = ?, days_per_year = ?, is_paid = ?, requires_approval = ?, requires_document = ?, min_days_notice = ?, max_consecutive_days = ?, color = ?, status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $name_ku, $name_ar, $description, $days_per_year, $is_paid, $requires_approval, $requires_document, $min_days_notice, $max_consecutive_days, $color, $status, $_POST['id']]);
            } else {
                // Create
                $stmt = db()->prepare("INSERT INTO leave_types (name, name_ku, name_ar, description, days_per_year, is_paid, requires_approval, requires_document, min_days_notice, max_consecutive_days, color, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$name, $name_ku, $name_ar, $description, $days_per_year, $is_paid, $requires_approval, $requires_document, $min_days_notice, $max_consecutive_days, $color, $status]);
            }
            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
            redirect('leave-types.php');
        } catch (Exception $e) {
            $error = __('msg_error') . ': ' . $e->getMessage();
        }
    }
}

// Handle delete
if ($action === 'delete' && $id) {
    try {
        // Check if type is in use
        $stmt = db()->prepare("SELECT COUNT(*) FROM leave_requests WHERE leave_type_id = ?");
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() > 0) {
            $_SESSION['flash'] = ['message' => 'Cannot delete leave type that has requests', 'type' => 'error'];
        } else {
            $stmt = db()->prepare("DELETE FROM leave_types WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
        }
    } catch (Exception $e) {
        $_SESSION['flash'] = ['message' => __('msg_error'), 'type' => 'error'];
    }
    redirect('leave-types.php');
}

// Get leave type for edit
$leaveType = null;
if ($action === 'edit' && $id) {
    $stmt = db()->prepare("SELECT * FROM leave_types WHERE id = ?");
    $stmt->execute([$id]);
    $leaveType = $stmt->fetch();
    if (!$leaveType) redirect('leave-types.php');
}

// Get all leave types
$leaveTypes = [];
if ($action === 'list') {
    $leaveTypes = db()->query("SELECT * FROM leave_types ORDER BY sort_order, name")->fetchAll();
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<?php if ($action === 'list'): ?>
<!-- List View -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('leave_types'); ?></h2>
        <div style="display: flex; gap: 8px;">
            <a href="leaves.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
            <a href="?action=add" class="btn btn-primary btn-sm">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:18px;height:18px;">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <?php echo __('action_add'); ?>
            </a>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($leaveTypes)): ?>
        <p style="text-align: center; color: var(--gray-500); padding: 40px;"><?php echo __('msg_no_data'); ?></p>
        <?php else: ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 40px;"></th>
                        <th><?php echo __('leave_type'); ?></th>
                        <th><?php echo __('leave_days'); ?>/Year</th>
                        <th>Paid</th>
                        <th>Approval</th>
                        <th>Document</th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($leaveTypes as $lt): ?>
                    <tr>
                        <td><span style="width: 20px; height: 20px; border-radius: 4px; background: <?php echo $lt['color']; ?>; display: inline-block;"></span></td>
                        <td>
                            <strong><?php echo e($lt['name']); ?></strong>
                            <?php if ($lt['name_ku']): ?>
                            <div style="font-size: 12px; color: var(--gray-500);"><?php echo e($lt['name_ku']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $lt['days_per_year'] ?: 'Unlimited'; ?></td>
                        <td><?php echo $lt['is_paid'] ? '✓' : '✗'; ?></td>
                        <td><?php echo $lt['requires_approval'] ? '✓' : '✗'; ?></td>
                        <td><?php echo $lt['requires_document'] ? '✓' : '✗'; ?></td>
                        <td>
                            <span class="badge badge-<?php echo $lt['status'] === 'active' ? 'success' : 'danger'; ?>">
                                <?php echo __('status_' . $lt['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px;">
                                <a href="?action=edit&id=<?php echo $lt['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
                                <a href="?action=delete&id=<?php echo $lt['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete()"><?php echo __('action_delete'); ?></a>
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
        <h2 class="card-title"><?php echo $action === 'edit' ? __('action_edit') : __('action_add'); ?> <?php echo __('leave_type'); ?></h2>
        <a href="leave-types.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <?php if ($error): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" style="max-width: 700px;">
            <?php if ($leaveType): ?>
            <input type="hidden" name="id" value="<?php echo $leaveType['id']; ?>">
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Name (English) *</label>
                    <input type="text" name="name" class="form-input" value="<?php echo e($leaveType['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">ناو (کوردی)</label>
                    <input type="text" name="name_ku" class="form-input" value="<?php echo e($leaveType['name_ku'] ?? ''); ?>" dir="rtl">
                </div>
                <div class="form-group">
                    <label class="form-label">الاسم (عربي)</label>
                    <input type="text" name="name_ar" class="form-input" value="<?php echo e($leaveType['name_ar'] ?? ''); ?>" dir="rtl">
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-input" rows="2"><?php echo e($leaveType['description'] ?? ''); ?></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Days per Year</label>
                    <input type="number" name="days_per_year" class="form-input" value="<?php echo $leaveType['days_per_year'] ?? 0; ?>" min="0">
                    <small style="color: var(--gray-500);">0 = Unlimited</small>
                </div>
                <div class="form-group">
                    <label class="form-label">Min Days Notice</label>
                    <input type="number" name="min_days_notice" class="form-input" value="<?php echo $leaveType['min_days_notice'] ?? 0; ?>" min="0">
                </div>
                <div class="form-group">
                    <label class="form-label">Max Consecutive</label>
                    <input type="number" name="max_consecutive_days" class="form-input" value="<?php echo $leaveType['max_consecutive_days'] ?? 0; ?>" min="0">
                    <small style="color: var(--gray-500);">0 = No limit</small>
                </div>
                <div class="form-group">
                    <label class="form-label">Color</label>
                    <input type="color" name="color" class="form-input" value="<?php echo e($leaveType['color'] ?? '#3b82f6'); ?>" style="height: 42px; padding: 4px;">
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 20px;">
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="is_paid" value="1" <?php echo ($leaveType['is_paid'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Paid Leave</span>
                    </label>
                </div>
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="requires_approval" value="1" <?php echo ($leaveType['requires_approval'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Requires Approval</span>
                    </label>
                </div>
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="requires_document" value="1" <?php echo ($leaveType['requires_document'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Requires Document</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('status'); ?></label>
                    <select name="status" class="form-select">
                        <option value="active" <?php echo ($leaveType['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>><?php echo __('status_active'); ?></option>
                        <option value="inactive" <?php echo ($leaveType['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>><?php echo __('status_inactive'); ?></option>
                    </select>
                </div>
            </div>
            
            <div style="display: flex; gap: 12px;">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="leave-types.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
