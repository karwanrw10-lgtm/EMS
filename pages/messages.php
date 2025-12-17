<?php
/**
 * Messages - Employee Management System
 * Internal messaging between users
 */

require_once __DIR__ . '/../includes/config.php';
requireLogin();

define('PAGE_TITLE', __('nav_messages'));

// Check if messages table exists FIRST
$tableExists = false;
try {
    $check = db()->query("SHOW TABLES LIKE 'messages'");
    $tableExists = $check->rowCount() > 0;
} catch (Exception $e) {
    $tableExists = false;
}

if (!$tableExists) {
    require_once __DIR__ . '/../includes/layout-header.php';
    echo '<div class="alert alert-warning">';
    echo '<h3>⚠️ Database Setup Required</h3>';
    echo '<p>The messages table has not been created yet. Please import the <strong>step8_notifications.sql</strong> file into your database.</p>';
    echo '<p>You can find this file in the <code>database/</code> folder of your installation.</p>';
    echo '</div>';
    require_once __DIR__ . '/../includes/layout-footer.php';
    exit;
}

// Now check permission (after we know the table exists)
if (!hasPermission('messages.view_own')) {
    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
    redirect('dashboard.php');
}

$action = $_GET['action'] ?? 'inbox';
$id = $_GET['id'] ?? null;

// Get users for composing
$users = db()->query("SELECT u.id, u.username, CONCAT(e.first_name, ' ', e.last_name) as name 
                       FROM users u 
                       LEFT JOIN employees e ON u.employee_id = e.id 
                       WHERE u.id != " . (int)$_SESSION['user_id'] . " AND u.is_active = 1 
                       ORDER BY COALESCE(e.first_name, u.username)")->fetchAll();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'send':
                if (!hasPermission('messages.send')) {
                    $_SESSION['flash'] = ['message' => __('msg_permission_denied'), 'type' => 'error'];
                    break;
                }
                
                $recipient_id = (int)$_POST['recipient_id'];
                $subject = trim($_POST['subject']);
                $body = trim($_POST['body']);
                $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
                
                if ($recipient_id && $subject && $body) {
                    $stmt = db()->prepare("INSERT INTO messages (sender_id, recipient_id, subject, body, parent_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$_SESSION['user_id'], $recipient_id, $subject, $body, $parent_id]);
                    
                    // Create notification for recipient
                    try {
                        $stmt = db()->prepare("INSERT INTO notifications (user_id, type, title, message, link, icon, created_at) VALUES (?, 'message', ?, ?, ?, '✉️', NOW())");
                        $stmt->execute([$recipient_id, __('notification_new_message'), substr($subject, 0, 100), 'messages.php?action=view&id=' . db()->lastInsertId()]);
                    } catch (Exception $e) {
                        // Notification table might not exist
                    }
                    
                    $_SESSION['flash'] = ['message' => __('message_sent'), 'type' => 'success'];
                    redirect('messages.php');
                }
                break;
                
            case 'mark_read':
                $msg_id = (int)$_POST['message_id'];
                $stmt = db()->prepare("UPDATE messages SET is_read = 1, read_at = NOW() WHERE id = ? AND recipient_id = ?");
                $stmt->execute([$msg_id, $_SESSION['user_id']]);
                break;
                
            case 'star':
                $msg_id = (int)$_POST['message_id'];
                $stmt = db()->prepare("UPDATE messages SET is_starred = NOT is_starred WHERE id = ? AND (sender_id = ? OR recipient_id = ?)");
                $stmt->execute([$msg_id, $_SESSION['user_id'], $_SESSION['user_id']]);
                if (isset($_POST['ajax'])) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true]);
                    exit;
                }
                break;
                
            case 'delete':
                $msg_id = (int)$_POST['message_id'];
                // Soft delete based on who's deleting
                $stmt = db()->prepare("SELECT sender_id, recipient_id FROM messages WHERE id = ?");
                $stmt->execute([$msg_id]);
                $msg = $stmt->fetch();
                
                if ($msg['sender_id'] == $_SESSION['user_id']) {
                    $stmt = db()->prepare("UPDATE messages SET deleted_by_sender = 1 WHERE id = ?");
                    $stmt->execute([$msg_id]);
                }
                if ($msg['recipient_id'] == $_SESSION['user_id']) {
                    $stmt = db()->prepare("UPDATE messages SET deleted_by_recipient = 1 WHERE id = ?");
                    $stmt->execute([$msg_id]);
                }
                
                $_SESSION['flash'] = ['message' => __('msg_deleted'), 'type' => 'success'];
                redirect('messages.php');
                break;
        }
    }
}

// Get message counts
$inboxCount = db()->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND deleted_by_recipient = 0");
$inboxCount->execute([$_SESSION['user_id']]);
$inboxCount = $inboxCount->fetchColumn();

$unreadCount = db()->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND is_read = 0 AND deleted_by_recipient = 0");
$unreadCount->execute([$_SESSION['user_id']]);
$unreadCount = $unreadCount->fetchColumn();

$sentCount = db()->prepare("SELECT COUNT(*) FROM messages WHERE sender_id = ? AND deleted_by_sender = 0");
$sentCount->execute([$_SESSION['user_id']]);
$sentCount = $sentCount->fetchColumn();

$starredCount = db()->prepare("SELECT COUNT(*) FROM messages WHERE (sender_id = ? OR recipient_id = ?) AND is_starred = 1 AND ((sender_id = ? AND deleted_by_sender = 0) OR (recipient_id = ? AND deleted_by_recipient = 0))");
$starredCount->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
$starredCount = $starredCount->fetchColumn();

// Get messages based on action
$messages = [];
switch ($action) {
    case 'inbox':
        $stmt = db()->prepare("
            SELECT m.*, u.username as sender_name, CONCAT(e.first_name, ' ', e.last_name) as sender_full_name
            FROM messages m
            JOIN users u ON m.sender_id = u.id
            LEFT JOIN employees e ON u.employee_id = e.id
            WHERE m.recipient_id = ? AND m.deleted_by_recipient = 0
            ORDER BY m.created_at DESC
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $messages = $stmt->fetchAll();
        break;
        
    case 'sent':
        $stmt = db()->prepare("
            SELECT m.*, u.username as recipient_name, CONCAT(e.first_name, ' ', e.last_name) as recipient_full_name
            FROM messages m
            JOIN users u ON m.recipient_id = u.id
            LEFT JOIN employees e ON u.employee_id = e.id
            WHERE m.sender_id = ? AND m.deleted_by_sender = 0
            ORDER BY m.created_at DESC
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $messages = $stmt->fetchAll();
        break;
        
    case 'starred':
        $stmt = db()->prepare("
            SELECT m.*, 
                   su.username as sender_name, CONCAT(se.first_name, ' ', se.last_name) as sender_full_name,
                   ru.username as recipient_name, CONCAT(re.first_name, ' ', re.last_name) as recipient_full_name
            FROM messages m
            JOIN users su ON m.sender_id = su.id
            LEFT JOIN employees se ON su.employee_id = se.id
            JOIN users ru ON m.recipient_id = ru.id
            LEFT JOIN employees re ON ru.employee_id = re.id
            WHERE m.is_starred = 1 
              AND ((m.sender_id = ? AND m.deleted_by_sender = 0) OR (m.recipient_id = ? AND m.deleted_by_recipient = 0))
            ORDER BY m.created_at DESC
        ");
        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
        $messages = $stmt->fetchAll();
        break;
}

// View single message
$message = null;
if ($action === 'view' && $id) {
    $stmt = db()->prepare("
        SELECT m.*, 
               su.username as sender_name, CONCAT(se.first_name, ' ', se.last_name) as sender_full_name,
               ru.username as recipient_name, CONCAT(re.first_name, ' ', re.last_name) as recipient_full_name
        FROM messages m
        JOIN users su ON m.sender_id = su.id
        LEFT JOIN employees se ON su.employee_id = se.id
        JOIN users ru ON m.recipient_id = ru.id
        LEFT JOIN employees re ON ru.employee_id = re.id
        WHERE m.id = ? AND (m.sender_id = ? OR m.recipient_id = ?)
    ");
    $stmt->execute([$id, $_SESSION['user_id'], $_SESSION['user_id']]);
    $message = $stmt->fetch();
    
    if ($message && $message['recipient_id'] == $_SESSION['user_id'] && !$message['is_read']) {
        $stmt = db()->prepare("UPDATE messages SET is_read = 1, read_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
        $message['is_read'] = 1;
    }
    
    if (!$message) redirect('messages.php');
}

require_once __DIR__ . '/../includes/layout-header.php';
?>

<style>
.messages-layout {
    display: grid;
    grid-template-columns: 220px 1fr;
    gap: 20px;
}
@media (max-width: 768px) {
    .messages-layout { grid-template-columns: 1fr; }
}
.messages-sidebar {
    background: #fff;
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
.sidebar-nav a {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px;
    border-radius: 8px;
    text-decoration: none;
    color: var(--gray-700);
    margin-bottom: 4px;
}
.sidebar-nav a:hover { background: var(--gray-100); }
.sidebar-nav a.active { background: var(--primary); color: #fff; }
.sidebar-nav .badge { margin-left: auto; }
.message-item {
    display: flex;
    gap: 12px;
    padding: 16px;
    border-bottom: 1px solid var(--gray-100);
    cursor: pointer;
    transition: background 0.2s;
}
.message-item:hover { background: var(--gray-50); }
.message-item.unread { background: #eff6ff; font-weight: 500; }
.message-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--primary);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    flex-shrink: 0;
}
.message-content { flex: 1; min-width: 0; }
.message-header { display: flex; justify-content: space-between; margin-bottom: 4px; }
.message-sender { font-weight: 600; }
.message-time { font-size: 12px; color: var(--gray-500); }
.message-subject { color: var(--gray-800); margin-bottom: 4px; }
.message-preview { font-size: 13px; color: var(--gray-500); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.star-btn { background: none; border: none; font-size: 18px; cursor: pointer; opacity: 0.3; }
.star-btn.starred { opacity: 1; color: #f59e0b; }
</style>

<div class="messages-layout">
    <!-- Sidebar -->
    <div class="messages-sidebar">
        <?php if (hasPermission('messages.send')): ?>
        <a href="?action=compose" class="btn btn-primary" style="width: 100%; margin-bottom: 16px;">
            ✏️ <?php echo __('message_compose'); ?>
        </a>
        <?php endif; ?>
        
        <nav class="sidebar-nav">
            <a href="?action=inbox" class="<?php echo $action === 'inbox' ? 'active' : ''; ?>">
                📥 <?php echo __('message_inbox'); ?>
                <?php if ($unreadCount > 0): ?>
                <span class="badge badge-primary"><?php echo $unreadCount; ?></span>
                <?php endif; ?>
            </a>
            <a href="?action=sent" class="<?php echo $action === 'sent' ? 'active' : ''; ?>">
                📤 <?php echo __('message_sent'); ?>
                <span class="badge badge-secondary"><?php echo $sentCount; ?></span>
            </a>
            <a href="?action=starred" class="<?php echo $action === 'starred' ? 'active' : ''; ?>">
                ⭐ <?php echo __('message_starred'); ?>
                <span class="badge badge-secondary"><?php echo $starredCount; ?></span>
            </a>
        </nav>
    </div>
    
    <!-- Main Content -->
    <div class="card">
        <?php if ($action === 'compose' || $action === 'reply'): ?>
        <!-- Compose Form -->
        <div class="card-header">
            <h2 class="card-title"><?php echo $action === 'reply' ? __('message_reply') : __('message_compose'); ?></h2>
            <a href="messages.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
        </div>
        <div class="card-body">
            <form method="POST" style="max-width: 600px;">
                <input type="hidden" name="action" value="send">
                <?php if ($action === 'reply' && $message): ?>
                <input type="hidden" name="parent_id" value="<?php echo $message['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('message_to'); ?> *</label>
                    <select name="recipient_id" class="form-select" required>
                        <option value="">-- <?php echo __('select'); ?> --</option>
                        <?php foreach ($users as $u): ?>
                        <option value="<?php echo $u['id']; ?>" <?php echo (isset($message) && $message['sender_id'] == $u['id']) ? 'selected' : ''; ?>>
                            <?php echo e($u['name'] ?: $u['username']); ?> (@<?php echo e($u['username']); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('message_subject'); ?> *</label>
                    <input type="text" name="subject" class="form-input" required 
                           value="<?php echo $action === 'reply' && $message ? 'Re: ' . e($message['subject']) : ''; ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label"><?php echo __('message_body'); ?> *</label>
                    <textarea name="body" class="form-input" rows="8" required></textarea>
                </div>
                
                <div style="display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-primary">📤 <?php echo __('message_send'); ?></button>
                    <a href="messages.php" class="btn btn-secondary"><?php echo __('action_cancel'); ?></a>
                </div>
            </form>
        </div>
        
        <?php elseif ($action === 'view' && $message): ?>
        <!-- View Message -->
        <div class="card-header">
            <h2 class="card-title" style="display: flex; align-items: center; gap: 12px;">
                <button class="star-btn <?php echo $message['is_starred'] ? 'starred' : ''; ?>" onclick="toggleStar(<?php echo $message['id']; ?>)" id="star-<?php echo $message['id']; ?>">
                    <?php echo $message['is_starred'] ? '★' : '☆'; ?>
                </button>
                <?php echo e($message['subject']); ?>
            </h2>
            <div style="display: flex; gap: 8px;">
                <?php if ($message['sender_id'] != $_SESSION['user_id']): ?>
                <a href="?action=reply&id=<?php echo $message['id']; ?>" class="btn btn-primary btn-sm">↩️ <?php echo __('message_reply'); ?></a>
                <?php endif; ?>
                <a href="messages.php" class="btn btn-secondary btn-sm"><?php echo __('action_back'); ?></a>
            </div>
        </div>
        <div class="card-body">
            <div style="display: flex; gap: 16px; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid var(--gray-200);">
                <div class="message-avatar">
                    <?php echo strtoupper(substr($message['sender_full_name'] ?: $message['sender_name'], 0, 1)); ?>
                </div>
                <div style="flex: 1;">
                    <div style="font-weight: 600;"><?php echo e($message['sender_full_name'] ?: $message['sender_name']); ?></div>
                    <div style="font-size: 13px; color: var(--gray-500);">
                        <?php echo __('message_to'); ?>: <?php echo e($message['recipient_full_name'] ?: $message['recipient_name']); ?>
                    </div>
                    <div style="font-size: 12px; color: var(--gray-500);">
                        <?php echo date('F j, Y \a\t g:i A', strtotime($message['created_at'])); ?>
                    </div>
                </div>
            </div>
            
            <div style="white-space: pre-wrap; line-height: 1.7;">
<?php echo e($message['body']); ?>
            </div>
            
            <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--gray-200);">
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                    <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('<?php echo __('msg_confirm_delete'); ?>')">
                        🗑️ <?php echo __('action_delete'); ?>
                    </button>
                </form>
            </div>
        </div>
        
        <?php else: ?>
        <!-- Message List -->
        <div class="card-header">
            <h2 class="card-title">
                <?php 
                echo $action === 'inbox' ? __('message_inbox') : 
                    ($action === 'sent' ? __('message_sent') : __('message_starred')); 
                ?>
            </h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($messages)): ?>
            <div style="padding: 60px 20px; text-align: center; color: var(--gray-500);">
                <div style="font-size: 48px; margin-bottom: 16px;">✉️</div>
                <p><?php echo __('message_none'); ?></p>
            </div>
            <?php else: ?>
            <?php foreach ($messages as $msg): ?>
            <div class="message-item <?php echo ($action === 'inbox' && !$msg['is_read']) ? 'unread' : ''; ?>" 
                 onclick="window.location='?action=view&id=<?php echo $msg['id']; ?>'">
                <div class="message-avatar">
                    <?php 
                    $name = $action === 'sent' ? ($msg['recipient_full_name'] ?: $msg['recipient_name']) : ($msg['sender_full_name'] ?: $msg['sender_name']);
                    echo strtoupper(substr($name, 0, 1)); 
                    ?>
                </div>
                <div class="message-content">
                    <div class="message-header">
                        <span class="message-sender">
                            <?php echo e($name); ?>
                        </span>
                        <span class="message-time"><?php echo timeAgo($msg['created_at']); ?></span>
                    </div>
                    <div class="message-subject"><?php echo e($msg['subject']); ?></div>
                    <div class="message-preview"><?php echo e(substr($msg['body'], 0, 100)); ?></div>
                </div>
                <button class="star-btn <?php echo $msg['is_starred'] ? 'starred' : ''; ?>" 
                        onclick="event.stopPropagation(); toggleStar(<?php echo $msg['id']; ?>)" 
                        id="star-<?php echo $msg['id']; ?>">
                    <?php echo $msg['is_starred'] ? '★' : '☆'; ?>
                </button>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleStar(id) {
    fetch('messages.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=star&message_id=' + id + '&ajax=1'
    }).then(() => {
        const btn = document.getElementById('star-' + id);
        if (btn.classList.contains('starred')) {
            btn.classList.remove('starred');
            btn.innerHTML = '☆';
        } else {
            btn.classList.add('starred');
            btn.innerHTML = '★';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/layout-footer.php'; ?>
