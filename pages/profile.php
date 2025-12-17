<?php
/**
 * Profile Page - Employee Management System
 * Multi-language support
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

define('PAGE_TITLE', __('nav_profile'));

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        
        $stmt = db()->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($current, $user['password'])) {
            $_SESSION['flash'] = ['message' => __('msg_invalid_credentials'), 'type' => 'error'];
        } elseif (strlen($new) < 6) {
            $_SESSION['flash'] = ['message' => 'Password must be at least 6 characters', 'type' => 'error'];
        } elseif ($new !== $confirm) {
            $_SESSION['flash'] = ['message' => 'Passwords do not match', 'type' => 'error'];
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?")->execute([$hash, $_SESSION['user_id']]);
            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
        }
        
        header('Location: profile.php');
        exit;
    }
}

// Get user data
$stmt = db()->prepare("SELECT u.*, r.name as role_name, r.display_name as role_display, r.level as role_level, r.description as role_description
    FROM users u
    LEFT JOIN user_roles ur ON u.id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.id
    WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

require_once __DIR__ . '/../includes/layout-header.php';
?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
    <!-- Profile Info -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?php echo __('info'); ?></h2>
        </div>
        <div class="card-body">
            <div style="text-align: center; margin-bottom: 24px;">
                <div style="width: 100px; height: 100px; background: var(--primary); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 40px; font-weight: 600; margin: 0 auto 16px;">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
                <h3 style="font-size: 20px; color: var(--gray-800);"><?php echo e($user['username']); ?></h3>
                <span class="badge badge-info" style="margin-top: 8px;"><?php echo e($user['role_display'] ?? 'No Role'); ?></span>
            </div>
            
            <div style="border-top: 1px solid var(--gray-200); padding-top: 20px;">
                <div style="display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--gray-100);">
                    <span style="color: var(--gray-500);"><?php echo __('login_username'); ?></span>
                    <strong><?php echo e($user['username']); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--gray-100);">
                    <span style="color: var(--gray-500);"><?php echo __('employee_email'); ?></span>
                    <strong><?php echo e($user['email']); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--gray-100);">
                    <span style="color: var(--gray-500);"><?php echo __('employee_phone'); ?></span>
                    <strong><?php echo e($user['phone'] ?? '-'); ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 12px 0;">
                    <span style="color: var(--gray-500);"><?php echo __('status'); ?></span>
                    <span class="badge badge-<?php echo $user['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo __('status_' . $user['status']); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Change Password -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?php echo __('login_password'); ?></h2>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                
                <div class="form-group">
                    <label class="form-label">Current Password *</label>
                    <input type="password" name="current_password" class="form-input" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">New Password *</label>
                    <input type="password" name="new_password" class="form-input" required minlength="6">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Confirm New Password *</label>
                    <input type="password" name="confirm_password" class="form-input" required>
                </div>
                
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
