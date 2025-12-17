<?php
/**
 * Notifications - Employee Management System
 * View and manage notifications
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

define('PAGE_TITLE', __('nav_notifications'));

// Check if notifications table exists FIRST
$tableExists = false;
try {
    $check = db()->query("SHOW TABLES LIKE 'notifications'");
    $tableExists = $check->rowCount() > 0;
} catch (Exception $e) {
    $tableExists = false;
}

if (!$tableExists) {
    require_once __DIR__ . '/../includes/layout-header.php';
    echo '<div class="alert alert-warning">';
    echo '<h3>⚠️ Database Setup Required</h3>';
    echo '<p>The notifications table has not been created yet. Please import the <strong>step8_notifications.sql</strong> file into your database.</p>';
    echo '<p>You can find this file in the <code>database/</code> folder of your installation.</p>';
    echo '</div>';
    require_once __DIR__ . '/../includes/layout-footer.php';
    exit;
}

// Now check permission (after we know the table exists)
if (!hasPermission('notifications.view_own')) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

$action = $_GET['action'] ?? 'list';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            switch ($_POST['action']) {
                case 'mark_read':
                    $id = (int)$_POST['notification_id'];
                    $stmt = db()->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?");
                    $stmt->execute([$id, $_SESSION['user_id']]);
                    break;
                    
                case 'mark_all_read':
                    $stmt = db()->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0");
                    $stmt->execute([$_SESSION['user_id']]);
                    $_SESSION['flash'] = ['message' => __('notifications_marked_read'), 'type' => 'success'];
                    break;
                    
                case 'delete':
                    $id = (int)$_POST['notification_id'];
                    $stmt = db()->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
                    $stmt->execute([$id, $_SESSION['user_id']]);
                    break;
                    
                case 'delete_all_read':
                    $stmt = db()->prepare("DELETE FROM notifications WHERE user_id = ? AND is_read = 1");
                    $stmt->execute([$_SESSION['user_id']]);
                    $_SESSION['flash'] = ['message' => __('notifications_deleted'), 'type' => 'success'];
                    break;
            }
        } catch (Exception $e) {
            // Handle error silently
        }
        
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        redirect('notifications.php');
    }
}

// Get filter
$filter = $_GET['filter'] ?? 'all';

// Build query
$sql = "SELECT * FROM notifications WHERE user_id = ?";
$params = [$_SESSION['user_id']];

if ($filter === 'unread') {
    $sql .= " AND is_read = 0";
} elseif ($filter === 'read') {
    $sql .= " AND is_read = 1";
}

$sql .= " ORDER BY created_at DESC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$notifications = $stmt->fetchAll();

// Count unread
$unreadCount = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$unreadCount->execute([$_SESSION['user_id']]);
$unreadCount = $unreadCount->fetchColumn();

require_once __DIR__ . '/../includes/layout-header.php';
?>

<style>
.notification-item {
    display: flex;
    gap: 16px;
    padding: 16px;
    border-bottom: 1px solid var(--gray-100);
    transition: background 0.2s;
}
.notification-item:hover {
    background: var(--gray-50);
}
.notification-item.unread {
    background: #eff6ff;
    border-left: 3px solid var(--primary);
}
.notification-icon {
    font-size: 24px;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--gray-100);
    border-radius: 50%;
    flex-shrink: 0;
}
.notification-content {
    flex: 1;
    min-width: 0;
}
.notification-title {
    font-weight: 600;
    margin-bottom: 4px;
}
.notification-message {
    color: var(--gray-600);
    font-size: 14px;
    margin-bottom: 8px;
}
.notification-meta {
    font-size: 12px;
    color: var(--gray-500);
}
.notification-actions {
    display: flex;
    gap: 8px;
    align-items: flex-start;
}
.priority-urgent { border-left-color: var(--danger) !important; }
.priority-high { border-left-color: var(--warning) !important; }
</style>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">
            <?php echo __('nav_notifications'); ?>
            <?php if ($unreadCount > 0): ?>
            <span class="badge badge-primary" style="margin-left: 8px;"><?php echo $unreadCount; ?> <?php echo __('notification_unread'); ?></span>
            <?php endif; ?>
        </h2>
        <div style="display: flex; gap: 8px;">
            <?php if ($unreadCount > 0): ?>
            <form method="POST" style="display: inline;">
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-secondary btn-sm">✓ <?php echo __('notification_mark_all_read'); ?></button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Filters -->
    <div style="padding: 12px 20px; border-bottom: 1px solid var(--gray-200); display: flex; gap: 8px;">
        <a href="?filter=all" class="btn btn-sm <?php echo $filter === 'all' ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo __('all'); ?> (<?php echo count($notifications); ?>)</a>
        <a href="?filter=unread" class="btn btn-sm <?php echo $filter === 'unread' ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo __('notification_unread'); ?></a>
        <a href="?filter=read" class="btn btn-sm <?php echo $filter === 'read' ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo __('notification_read'); ?></a>
    </div>
    
    <div class="card-body" style="padding: 0;">
        <?php if (empty($notifications)): ?>
        <div style="padding: 60px 20px; text-align: center; color: var(--gray-500);">
            <div style="font-size: 48px; margin-bottom: 16px;">🔔</div>
            <p><?php echo __('notification_none'); ?></p>
        </div>
        <?php else: ?>
        <?php foreach ($notifications as $notif): ?>
        <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?> priority-<?php echo $notif['priority']; ?>" id="notif-<?php echo $notif['id']; ?>">
            <div class="notification-icon"><?php echo $notif['icon']; ?></div>
            <div class="notification-content">
                <div class="notification-title"><?php echo e($notif['title']); ?></div>
                <div class="notification-message"><?php echo e($notif['message']); ?></div>
                <div class="notification-meta">
                    <?php echo timeAgo($notif['created_at']); ?>
                    <?php if ($notif['priority'] !== 'normal'): ?>
                    <span class="badge badge-<?php echo $notif['priority'] === 'urgent' ? 'danger' : ($notif['priority'] === 'high' ? 'warning' : 'secondary'); ?>" style="margin-left: 8px;">
                        <?php echo ucfirst($notif['priority']); ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="notification-actions">
                <?php if ($notif['link']): ?>
                <a href="<?php echo e($notif['link']); ?>" class="btn btn-primary btn-sm"><?php echo __('action_view'); ?></a>
                <?php endif; ?>
                <?php if (!$notif['is_read']): ?>
                <button class="btn btn-secondary btn-sm" onclick="markRead(<?php echo $notif['id']; ?>)">✓</button>
                <?php endif; ?>
                <button class="btn btn-danger btn-sm" onclick="deleteNotification(<?php echo $notif['id']; ?>)">×</button>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
function markRead(id) {
    fetch('notifications.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=mark_read&notification_id=' + id + '&ajax=1'
    }).then(() => {
        document.getElementById('notif-' + id).classList.remove('unread');
    });
}

function deleteNotification(id) {
    if (confirm('<?php echo __('msg_confirm_delete'); ?>')) {
        fetch('notifications.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=delete&notification_id=' + id + '&ajax=1'
        }).then(() => {
            document.getElementById('notif-' + id).remove();
        });
    }
}
</script>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
