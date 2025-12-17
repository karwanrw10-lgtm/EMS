<?php
/**
 * Settings - Employee Management System
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

// Super Admin can always access settings
if (!isSuperAdmin() && !hasAnyPermission(['settings.modify_company', 'settings.configure_system'])) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

define('PAGE_TITLE', __('nav_settings'));

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'company') {
            $name = trim($_POST['company_name'] ?? '');
            $email = trim($_POST['company_email'] ?? '');
            $phone = trim($_POST['company_phone'] ?? '');
            $address = trim($_POST['company_address'] ?? '');
            
            // Handle logo upload
            $logoPath = null;
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'logo_' . time() . '.' . $ext;
                    $uploadPath = __DIR__ . '/../assets/uploads/' . $filename;
                    if (move_uploaded_file($_FILES['logo']['tmp_name'], $uploadPath)) {
                        $logoPath = $filename;
                    }
                }
            }
            
            try {
                // Check if row exists
                $check = db()->query("SELECT COUNT(*) FROM company_settings WHERE id = 1")->fetchColumn();
                
                if ($check == 0) {
                    // Insert new row
                    $sql = "INSERT INTO company_settings (id, company_name, company_email, company_phone, company_address, created_at, updated_at) VALUES (1, ?, ?, ?, ?, NOW(), NOW())";
                    db()->prepare($sql)->execute([$name, $email, $phone, $address]);
                } else {
                    // Update existing row
                    $sql = "UPDATE company_settings SET company_name = ?, company_email = ?, company_phone = ?, company_address = ?, updated_at = NOW()";
                    $params = [$name, $email, $phone, $address];
                    
                    if ($logoPath) {
                        $sql .= ", logo_path = ?";
                        $params[] = $logoPath;
                    }
                    
                    $sql .= " WHERE id = 1";
                    db()->prepare($sql)->execute($params);
                }
                
                $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
            } catch (Exception $e) {
                $_SESSION['flash'] = ['message' => __('msg_error') . ': ' . $e->getMessage(), 'type' => 'error'];
            }
            
            redirect('settings.php');
        }
    }
}

// Get current settings
$settings = getSettings();

require_once __DIR__ . '/../includes/layout-header.php';
?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
    <!-- Company Settings -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Company Information</h2>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="company">
                
                <div class="form-group" style="text-align: center; margin-bottom: 24px;">
                    <?php if (!empty($settings['logo_path'])): ?>
                    <img src="../assets/uploads/<?php echo e($settings['logo_path']); ?>" style="max-width: 150px; max-height: 150px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                    <?php else: ?>
                    <div style="width: 100px; height: 100px; background: var(--gray-200); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto;">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width: 48px; height: 48px; color: var(--gray-400);">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <?php endif; ?>
                    <div style="margin-top: 12px;">
                        <label class="btn btn-secondary btn-sm" style="cursor: pointer;">
                            Change Logo
                            <input type="file" name="logo" accept="image/*" style="display: none;" onchange="this.form.submit()">
                        </label>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Company Name *</label>
                    <input type="text" name="company_name" class="form-input" value="<?php echo e($settings['company_name'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="company_email" class="form-input" value="<?php echo e($settings['company_email'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="tel" name="company_phone" class="form-input" value="<?php echo e($settings['company_phone'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Address</label>
                    <textarea name="company_address" class="form-input" rows="3"><?php echo e($settings['company_address'] ?? ''); ?></textarea>
                </div>
                
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
            </form>
        </div>
    </div>
    
    <!-- System Info -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">System Information</h2>
        </div>
        <div class="card-body">
            <table style="width: 100%;">
                <tr>
                    <td style="padding: 12px 0; color: var(--gray-500);">PHP Version</td>
                    <td style="padding: 12px 0;"><strong><?php echo PHP_VERSION; ?></strong></td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; color: var(--gray-500);">MySQL Version</td>
                    <td style="padding: 12px 0;"><strong><?php echo db()->query("SELECT VERSION()")->fetchColumn(); ?></strong></td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; color: var(--gray-500);">Server Time</td>
                    <td style="padding: 12px 0;"><strong><?php echo date('Y-m-d H:i:s'); ?></strong></td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; color: var(--gray-500);">Current Language</td>
                    <td style="padding: 12px 0;"><strong><?php echo getCurrentLanguage(); ?></strong></td>
                </tr>
            </table>
            
            <hr style="margin: 20px 0; border: none; border-top: 1px solid var(--gray-200);">
            
            <h4 style="color: var(--gray-600); margin-bottom: 12px;">Quick Stats</h4>
            <?php
            $totalUsers = db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $totalEmployees = db()->query("SELECT COUNT(*) FROM employees")->fetchColumn();
            $totalDepts = db()->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
            ?>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; text-align: center;">
                <div style="background: var(--gray-50); padding: 16px; border-radius: 8px;">
                    <div style="font-size: 24px; font-weight: 600; color: var(--primary);"><?php echo $totalUsers; ?></div>
                    <div style="font-size: 12px; color: var(--gray-500);">Users</div>
                </div>
                <div style="background: var(--gray-50); padding: 16px; border-radius: 8px;">
                    <div style="font-size: 24px; font-weight: 600; color: var(--success);"><?php echo $totalEmployees; ?></div>
                    <div style="font-size: 12px; color: var(--gray-500);">Employees</div>
                </div>
                <div style="background: var(--gray-50); padding: 16px; border-radius: 8px;">
                    <div style="font-size: 24px; font-weight: 600; color: var(--info);"><?php echo $totalDepts; ?></div>
                    <div style="font-size: 12px; color: var(--gray-500);">Departments</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
