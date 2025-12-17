<?php
/**
 * Announcements - Employee Management System
 * Company-wide announcements
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

define('PAGE_TITLE', __('nav_announcements'));

// Check if announcements table exists FIRST
$tableExists = false;
try {
    $check = db()->query("SHOW TABLES LIKE 'announcements'");
    $tableExists = $check->rowCount() > 0;
} catch (Exception $e) {
    $tableExists = false;
}

if (!$tableExists) {
    require_once __DIR__ . '/../includes/layout-header.php';
    echo '<div class="alert alert-warning">';
    echo '<h3>⚠️ Database Setup Required</h3>';
    echo '<p>The announcements table has not been created yet. Please import the <strong>step8_notifications.sql</strong> file into your database.</p>';
    echo '<p>You can find this file in the <code>database/</code> folder of your installation.</p>';
    echo '</div>';
    require_once __DIR__ . '/../includes/layout-footer.php';
    exit;
}

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$error = '';

$canCreate = hasPermission('announcements.create');
$canManage = hasPermission('announcements.manage');

// Get departments and roles for targeting
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$roles = db()->query("SELECT id, display_name FROM roles ORDER BY level")->fetchAll();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
            case 'update':
                if (!$canCreate) {
                    $error = __('msg_permission_denied');
                    break;
                }
                
                $title = trim($_POST['title']);
                $content = trim($_POST['content']);
                $type = $_POST['type'];
                $target_audience = $_POST['target_audience'];
                $target_id = !empty($_POST['target_id']) ? (int)$_POST['target_id'] : null;
                $start_date = $_POST['start_date'] ?: null;
                $end_date = $_POST['end_date'] ?: null;
                $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if ($title && $content) {
                    try {
                        if ($_POST['action'] === 'create') {
                            $stmt = db()->prepare("INSERT INTO announcements (title, content, type, target_audience, target_id, start_date, end_date, is_pinned, is_active, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                            $stmt->execute([$title, $content, $type, $target_audience, $target_id, $start_date, $end_date, $is_pinned, $is_active, $_SESSION['user_id']]);
                            
                            // Create notifications for all users (or targeted users)
                            $userSql = "SELECT id FROM users WHERE is_active = 1";
                            if ($target_audience === 'department' && $target_id) {
                                $userSql .= " AND employee_id IN (SELECT id FROM employees WHERE department_id = $target_id)";
                            } elseif ($target_audience === 'role' && $target_id) {
                                $userSql .= " AND id IN (SELECT user_id FROM user_roles WHERE role_id = $target_id)";
                            }
                            
                            $targetUsers = db()->query($userSql)->fetchAll();
                            $notifStmt = db()->prepare("INSERT INTO notifications (user_id, type, title, message, link, icon, priority, created_at) VALUES (?, 'announcement', ?, ?, 'announcements.php', '📢', 'normal', NOW())");
                            foreach ($targetUsers as $u) {
                                $notifStmt->execute([$u['id'], $title, substr($content, 0, 100)]);
                            }
                            
                            $_SESSION['flash'] = ['message' => __('announcement_created'), 'type' => 'success'];
                        } else {
                            $announcement_id = (int)$_POST['announcement_id'];
                            $stmt = db()->prepare("UPDATE announcements SET title = ?, content = ?, type = ?, target_audience = ?, target_id = ?, start_date = ?, end_date = ?, is_pinned = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
                            $stmt->execute([$title, $content, $type, $target_audience, $target_id, $start_date, $end_date, $is_pinned, $is_active, $announcement_id]);
                            $_SESSION['flash'] = ['message' => __('msg_saved'), 'type' => 'success'];
                        }
                        redirect('announcements.php');
                    } catch (Exception $e) {
                        $error = __('msg_error') . ': ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete':
                if (!$canManage) {
                    $error = __('msg_permission_denied');
                    break;
                }
                $announcement_id = (int)$_POST['announcement_id'];
                $stmt = db()->prepare("DELETE FROM announcements WHERE id = ?");
                $stmt->execute([$announcement_id]);
                $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
                redirect('announcements.php');
                break;
        }
    }
}

// Get current user's info for filtering
$myEmployee = null;
$myRoles = [];
$myDeptId = 0;

try {
    $stmt = db()->prepare("SELECT * FROM employees WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $myEmployee = $stmt->fetch();
    $myDeptId = $myEmployee['department_id'] ?? 0;
} catch (Exception $e) {
    // Employee table might not have user_id column in some setups
}

try {
    $stmt = db()->prepare("SELECT role_id FROM user_roles WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $myRoles = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $myRoles = [];
}

// Build role filter safely
$roleFilter = count($myRoles) ? implode(',', array_map('intval', $myRoles)) : '0';

// Get announcements
$announcements = [];
try {
    $sql = "SELECT a.*, u.username as created_by_name, 
                   CONCAT(e.first_name, ' ', e.last_name) as created_by_full_name,
                   d.name as target_dept_name, r.display_name as target_role_name
            FROM announcements a
            JOIN users u ON a.created_by = u.id
            LEFT JOIN employees e ON u.employee_id = e.id
            LEFT JOIN departments d ON a.target_audience = 'department' AND a.target_id = d.id
            LEFT JOIN roles r ON a.target_audience = 'role' AND a.target_id = r.id
            WHERE a.is_active = 1
              AND (a.start_date IS NULL OR a.start_date <= CURDATE())
              AND (a.end_date IS NULL OR a.end_date >= CURDATE())
              AND (
                  a.target_audience = 'all'
                  OR (a.target_audience = 'department' AND a.target_id = ?)
                  OR (a.target_audience = 'role' AND a.target_id IN ($roleFilter))
              )
            ORDER BY a.is_pinned DESC, a.created_at DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute([$myDeptId]);
    $announcements = $stmt->fetchAll();
} catch (Exception $e) {
    $error = 'Error loading announcements: ' . $e->getMessage();
}

// Get all announcements for admin
$allAnnouncements = [];
if ($canManage) {
    try {
        $stmt = db()->query("
            SELECT a.*, u.username as created_by_name
            FROM announcements a
            JOIN users u ON a.created_by = u.id
            ORDER BY a.created_at DESC
        ");
        $allAnnouncements = $stmt->fetchAll();
    } catch (Exception $e) {
        // Ignore error for admin list
    }
}

// Get announcement for edit
$announcement = null;
if ($action === 'edit' && $id) {
    try {
        $stmt = db()->prepare("SELECT * FROM announcements WHERE id = ?");
        $stmt->execute([$id]);
        $announcement = $stmt->fetch();
        if (!$announcement) redirect('announcements.php');
    } catch (Exception $e) {
        redirect('announcements.php');
    }
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<style>
.announcement-card {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    border-left: 4px solid var(--info);
}
.announcement-card.type-warning { border-left-color: var(--warning); background: #fffbeb; }
.announcement-card.type-success { border-left-color: var(--success); background: #f0fdf4; }
.announcement-card.type-danger { border-left-color: var(--danger); background: #fef2f2; }
.announcement-card.pinned { border-left-width: 6px; }
.announcement-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 12px;
}
.announcement-title {
    font-size: 18px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}
.announcement-meta {
    font-size: 12px;
    color: var(--gray-500);
}
.announcement-content {
    line-height: 1.7;
    white-space: pre-wrap;
}
</style>

<?php if ($error): ?>
<div class="alert alert-error"><?php echo e($error); ?></div>
<?php endif; ?>

<?php if ($action === 'list'): ?>
<!-- Announcements List -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <h2 style="margin: 0;">📢 <?php echo __('nav_announcements'); ?></h2>
    <?php if ($canCreate): ?>
    <a href="?action=add" class="btn btn-primary">➕ <?php echo __('announcement_add'); ?></a>
    <?php endif; ?>
</div>

<?php if (empty($announcements)): ?>
<div class="card">
    <div class="card-body" style="text-align: center; padding: 60px;">
        <div style="font-size: 48px; margin-bottom: 16px;">📢</div>
        <p style="color: var(--gray-500);"><?php echo __('announcement_none'); ?></p>
    </div>
</div>
<?php else: ?>
<?php foreach ($announcements as $ann): ?>
<div class="announcement-card type-<?php echo $ann['type']; ?> <?php echo $ann['is_pinned'] ? 'pinned' : ''; ?>">
    <div class="announcement-header">
        <div class="announcement-title">
            <?php if ($ann['is_pinned']): ?>📌<?php endif; ?>
            <?php echo e($ann['title']); ?>
            <?php if ($ann['target_audience'] !== 'all'): ?>
            <span class="badge badge-secondary" style="font-size: 11px;">
                <?php echo $ann['target_audience'] === 'department' ? '🏢 ' . e($ann['target_dept_name']) : '👥 ' . e($ann['target_role_name']); ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="announcement-meta">
            <?php echo e($ann['created_by_full_name'] ?: $ann['created_by_name']); ?> • <?php echo timeAgo($ann['created_at']); ?>
        </div>
    </div>
    <div class="announcement-content"><?php echo nl2br(e($ann['content'])); ?></div>
    
    <?php if ($canManage || $ann['created_by'] == $_SESSION['user_id']): ?>
    <div style="margin-top: 16px; padding-top: 12px; border-top: 1px solid var(--gray-200);">
        <a href="?action=edit&id=<?php echo $ann['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="announcement_id" value="<?php echo $ann['id']; ?>">
            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('<?php echo __('msg_confirm_delete'); ?>')"><?php echo __('action_delete'); ?></button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($canManage && !empty($allAnnouncements)): ?>
<!-- Admin: All Announcements -->
<div class="card" style="margin-top: 32px;">
    <div class="card-header">
        <h3 class="card-title"><?php echo __('announcement_manage'); ?></h3>
    </div>
    <div class="card-body">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><?php echo __('title'); ?></th>
                        <th>Target</th>
                        <th>Dates</th>
                        <th><?php echo __('status'); ?></th>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allAnnouncements as $ann): ?>
                    <tr>
                        <td>
                            <strong><?php echo e($ann['title']); ?></strong>
                            <?php if ($ann['is_pinned']): ?><span class="badge badge-warning">📌</span><?php endif; ?>
                        </td>
                        <td><?php echo ucfirst($ann['target_audience']); ?></td>
                        <td>
                            <?php echo $ann['start_date'] ? $ann['start_date'] : 'Always'; ?>
                            <?php if ($ann['end_date']): ?> - <?php echo $ann['end_date']; ?><?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?php echo $ann['is_active'] ? 'success' : 'secondary'; ?>"><?php echo $ann['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                        <td>
                            <a href="?action=edit&id=<?php echo $ann['id']; ?>" class="btn btn-secondary btn-sm"><?php echo __('action_edit'); ?></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php else: ?>
<!-- Add/Edit Form -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title"><?php echo $announcement ? __('announcement_edit') : __('announcement_add'); ?></h2>
        <a href="announcements.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
    </div>
    <div class="card-body">
        <form method="POST" style="max-width: 700px;">
            <input type="hidden" name="action" value="<?php echo $announcement ? 'update' : 'create'; ?>">
            <?php if ($announcement): ?>
            <input type="hidden" name="announcement_id" value="<?php echo $announcement['id']; ?>">
            <?php endif; ?>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('title'); ?> *</label>
                <input type="text" name="title" class="form-input" required value="<?php echo e($announcement['title'] ?? ''); ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label"><?php echo __('content'); ?> *</label>
                <textarea name="content" class="form-input" rows="6" required><?php echo e($announcement['content'] ?? ''); ?></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                <div class="form-group">
                    <label class="form-label"><?php echo __('type'); ?></label>
                    <select name="type" class="form-select">
                        <option value="info" <?php echo ($announcement['type'] ?? '') === 'info' ? 'selected' : ''; ?>>ℹ️ Info</option>
                        <option value="success" <?php echo ($announcement['type'] ?? '') === 'success' ? 'selected' : ''; ?>>✅ Success</option>
                        <option value="warning" <?php echo ($announcement['type'] ?? '') === 'warning' ? 'selected' : ''; ?>>⚠️ Warning</option>
                        <option value="danger" <?php echo ($announcement['type'] ?? '') === 'danger' ? 'selected' : ''; ?>>🚨 Urgent</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Target Audience</label>
                    <select name="target_audience" class="form-select" id="targetAudience" onchange="updateTargetOptions()">
                        <option value="all" <?php echo ($announcement['target_audience'] ?? 'all') === 'all' ? 'selected' : ''; ?>>👥 All Users</option>
                        <option value="department" <?php echo ($announcement['target_audience'] ?? '') === 'department' ? 'selected' : ''; ?>>🏢 Department</option>
                        <option value="role" <?php echo ($announcement['target_audience'] ?? '') === 'role' ? 'selected' : ''; ?>>🔑 Role</option>
                    </select>
                </div>
                
                <div class="form-group" id="targetIdGroup" style="display: none;">
                    <label class="form-label">Target</label>
                    <select name="target_id" class="form-select" id="targetId">
                        <option value="">-- Select --</option>
                    </select>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px;">
                <div class="form-group">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-input" value="<?php echo e($announcement['start_date'] ?? ''); ?>">
                    <small style="color: var(--gray-500);">Leave empty for immediate</small>
                </div>
                
                <div class="form-group">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-input" value="<?php echo e($announcement['end_date'] ?? ''); ?>">
                    <small style="color: var(--gray-500);">Leave empty for no expiry</small>
                </div>
            </div>
            
            <div style="display: flex; gap: 20px; margin-bottom: 20px;">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="is_pinned" value="1" <?php echo ($announcement['is_pinned'] ?? 0) ? 'checked' : ''; ?>>
                    📌 Pin to top
                </label>
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" <?php echo ($announcement['is_active'] ?? 1) ? 'checked' : ''; ?>>
                    ✅ Active
                </label>
            </div>
            
            <div style="display: flex; gap: 12px;">
                <button type="submit" class="btn btn-primary"><?php echo __('action_save'); ?></button>
                <a href="announcements.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
            </div>
        </form>
    </div>
</div>

<script>
const departments = <?php echo json_encode($departments); ?>;
const roles = <?php echo json_encode($roles); ?>;
const currentTargetId = <?php echo json_encode($announcement['target_id'] ?? null); ?>;

function updateTargetOptions() {
    const audience = document.getElementById('targetAudience').value;
    const targetGroup = document.getElementById('targetIdGroup');
    const targetSelect = document.getElementById('targetId');
    
    targetSelect.innerHTML = '<option value="">-- Select --</option>';
    
    if (audience === 'all') {
        targetGroup.style.display = 'none';
    } else {
        targetGroup.style.display = 'block';
        const items = audience === 'department' ? departments : roles;
        items.forEach(item => {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = item.name || item.display_name;
            if (item.id == currentTargetId) opt.selected = true;
            targetSelect.appendChild(opt);
        });
    }
}

// Initialize
updateTargetOptions();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
