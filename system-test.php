<?php
/**
 * Shingelbana EMS - Comprehensive System Test
 * Tests all modules, tables, views, and permissions
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/includes/config.php';

$results = [];
$totalTests = 0;
$passedTests = 0;

function test($name, $condition, $details = '') {
    global $results, $totalTests, $passedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        $results[] = ['name' => $name, 'status' => 'PASS', 'details' => $details];
    } else {
        $results[] = ['name' => $name, 'status' => 'FAIL', 'details' => $details];
    }
}

function tableExists($table) {
    try {
        $result = db()->query("SHOW TABLES LIKE '$table'");
        return $result->rowCount() > 0;
    } catch (Exception $e) {
        return false;
    }
}

function viewExists($view) {
    try {
        $result = db()->query("SHOW FULL TABLES WHERE Table_type = 'VIEW' AND Tables_in_" . DB_NAME . " LIKE '$view'");
        return $result->rowCount() > 0;
    } catch (Exception $e) {
        return false;
    }
}

function getCount($table) {
    try {
        $result = db()->query("SELECT COUNT(*) FROM $table");
        return $result->fetchColumn();
    } catch (Exception $e) {
        return -1;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shingelbana EMS - System Test</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        h1 { color: #1e40af; margin-bottom: 20px; }
        h2 { color: #374151; margin: 30px 0 15px; padding-bottom: 10px; border-bottom: 2px solid #e5e7eb; }
        .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .summary-card { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; }
        .summary-card.pass { border-left: 4px solid #22c55e; }
        .summary-card.fail { border-left: 4px solid #ef4444; }
        .summary-card.info { border-left: 4px solid #3b82f6; }
        .summary-value { font-size: 36px; font-weight: 700; }
        .summary-label { color: #6b7280; margin-top: 5px; }
        .test-group { background: #fff; border-radius: 12px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .test-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid #f3f4f6; }
        .test-item:last-child { border-bottom: none; }
        .test-name { font-weight: 500; }
        .test-details { color: #6b7280; font-size: 13px; }
        .badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-pass { background: #dcfce7; color: #166534; }
        .badge-fail { background: #fee2e2; color: #991b1b; }
        .progress-bar { height: 8px; background: #e5e7eb; border-radius: 4px; overflow: hidden; margin-top: 20px; }
        .progress-fill { height: 100%; background: linear-gradient(90deg, #22c55e, #16a34a); transition: width 0.3s; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; font-size: 12px; text-transform: uppercase; color: #6b7280; }
        .count { background: #f3f4f6; padding: 2px 8px; border-radius: 10px; font-size: 12px; }
    </style>
</head>
<body>
<div class="container">
    <h1>🔍 Shingelbana EMS - System Test</h1>
    <p style="color: #6b7280; margin-bottom: 30px;">Comprehensive test of all system components</p>

<?php
// =====================================================
// 1. DATABASE CONNECTION TEST
// =====================================================
echo '<h2>1️⃣ Database Connection</h2>';
echo '<div class="test-group">';

try {
    $pdo = db();
    test('Database Connection', true, 'Connected to ' . DB_NAME);
    
    $version = $pdo->query("SELECT VERSION()")->fetchColumn();
    test('MySQL Version', true, $version);
} catch (Exception $e) {
    test('Database Connection', false, $e->getMessage());
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 2. CORE TABLES TEST
// =====================================================
echo '<h2>2️⃣ Core Tables (Steps 1-3)</h2>';
echo '<div class="test-group">';

$coreTables = [
    'users' => 'User accounts',
    'roles' => 'System roles',
    'permissions' => 'Permission definitions',
    'role_permissions' => 'Role-permission mappings',
    'user_roles' => 'User-role assignments',
    'company_settings' => 'Company configuration',
    'password_resets' => 'Password reset tokens',
    'login_attempts' => 'Login security tracking',
];

foreach ($coreTables as $table => $desc) {
    $exists = tableExists($table);
    $count = $exists ? getCount($table) : 0;
    test($table, $exists, $desc . ($exists ? " ($count records)" : ''));
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 3. EMPLOYEE & HR TABLES TEST
// =====================================================
echo '<h2>3️⃣ Employee & HR Tables (Steps 4-5)</h2>';
echo '<div class="test-group">';

$hrTables = [
    'departments' => 'Department structure',
    'employees' => 'Employee records',
    'employee_work_history' => 'Work history tracking',
    'attendance' => 'Attendance records',
    'leave_types' => 'Leave type definitions',
    'leave_requests' => 'Leave requests',
    'leave_balances' => 'Employee leave balances',
];

foreach ($hrTables as $table => $desc) {
    $exists = tableExists($table);
    $count = $exists ? getCount($table) : 0;
    test($table, $exists, $desc . ($exists ? " ($count records)" : ''));
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 4. CONTRACTS & REWARDS TABLES (Step 6)
// =====================================================
echo '<h2>4️⃣ Contracts & Rewards Tables (Step 6)</h2>';
echo '<div class="test-group">';

$step6Tables = [
    'contract_types' => 'Contract type definitions',
    'contracts' => 'Employee contracts',
    'reward_penalty_types' => 'Reward/Penalty types',
    'rewards_penalties' => 'Rewards and penalties records',
];

foreach ($step6Tables as $table => $desc) {
    $exists = tableExists($table);
    $count = $exists ? getCount($table) : 0;
    test($table, $exists, $desc . ($exists ? " ($count records)" : ''));
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 5. REPORTS TABLES (Step 7)
// =====================================================
echo '<h2>5️⃣ Reports Tables & Views (Step 7)</h2>';
echo '<div class="test-group">';

$step7 = [
    'saved_reports' => 'Saved report configurations',
];

foreach ($step7 as $table => $desc) {
    $exists = tableExists($table);
    $count = $exists ? getCount($table) : 0;
    test($table, $exists, $desc . ($exists ? " ($count records)" : ''));
}

// Step 7 Views
$step7Views = [
    'vw_monthly_attendance_summary' => 'Monthly attendance aggregation',
    'vw_employee_attendance_rate' => 'Employee attendance rates',
    'vw_department_statistics' => 'Department statistics',
    'vw_leave_usage_by_type' => 'Leave usage analysis',
    'vw_contract_summary' => 'Contract summary',
];

foreach ($step7Views as $view => $desc) {
    $exists = viewExists($view);
    test($view . ' (VIEW)', $exists, $desc);
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 6. NOTIFICATIONS & MESSAGES (Step 8)
// =====================================================
echo '<h2>6️⃣ Notifications & Messages (Step 8)</h2>';
echo '<div class="test-group">';

$step8Tables = [
    'notifications' => 'User notifications',
    'messages' => 'Internal messages',
    'announcements' => 'Company announcements',
    'notification_preferences' => 'Notification settings',
    'email_queue' => 'Email queue',
];

foreach ($step8Tables as $table => $desc) {
    $exists = tableExists($table);
    $count = $exists ? getCount($table) : 0;
    test($table, $exists, $desc . ($exists ? " ($count records)" : ''));
}

// Step 8 Views
$step8Views = [
    'vw_unread_notifications' => 'Unread notification counts',
    'vw_unread_messages' => 'Unread message counts',
    'vw_active_announcements' => 'Active announcements',
];

foreach ($step8Views as $view => $desc) {
    $exists = viewExists($view);
    test($view . ' (VIEW)', $exists, $desc);
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';
$results = [];

// =====================================================
// 7. PERMISSIONS CHECK
// =====================================================
echo '<h2>7️⃣ Permissions by Module</h2>';
echo '<div class="test-group">';

$modules = ['users', 'departments', 'employees', 'attendance', 'leaves', 'contracts', 'rewards', 'reports', 'settings', 'notifications', 'messages', 'announcements'];

echo '<table>';
echo '<tr><th>Module</th><th>Permissions</th><th>Status</th></tr>';

foreach ($modules as $module) {
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM permissions WHERE module = ?");
        $stmt->execute([$module]);
        $count = $stmt->fetchColumn();
        $status = $count > 0 ? '✅' : '❌';
        echo "<tr><td><strong>$module</strong></td><td><span class='count'>$count permissions</span></td><td>$status</td></tr>";
        test("Permissions: $module", $count > 0, "$count permissions");
    } catch (Exception $e) {
        echo "<tr><td>$module</td><td>Error</td><td>❌</td></tr>";
    }
}

echo '</table>';
echo '</div>';
$results = [];

// =====================================================
// 8. ROLES CHECK
// =====================================================
echo '<h2>8️⃣ System Roles</h2>';
echo '<div class="test-group">';

try {
    $roles = db()->query("SELECT r.*, (SELECT COUNT(*) FROM role_permissions WHERE role_id = r.id) as perm_count FROM roles r ORDER BY r.level")->fetchAll();
    
    echo '<table>';
    echo '<tr><th>ID</th><th>Role Name</th><th>Level</th><th>Permissions</th></tr>';
    
    foreach ($roles as $role) {
        echo "<tr>";
        echo "<td>{$role['id']}</td>";
        echo "<td><strong>{$role['display_name']}</strong></td>";
        echo "<td>{$role['level']}</td>";
        echo "<td><span class='count'>{$role['perm_count']} permissions</span></td>";
        echo "</tr>";
        test("Role: {$role['display_name']}", true, "Level {$role['level']}, {$role['perm_count']} permissions");
    }
    
    echo '</table>';
} catch (Exception $e) {
    echo '<p style="color: red;">Error loading roles: ' . $e->getMessage() . '</p>';
}

echo '</div>';
$results = [];

// =====================================================
// 9. USERS CHECK
// =====================================================
echo '<h2>9️⃣ System Users</h2>';
echo '<div class="test-group">';

try {
    $users = db()->query("
        SELECT u.*, r.display_name as role_name 
        FROM users u 
        LEFT JOIN user_roles ur ON u.id = ur.user_id 
        LEFT JOIN roles r ON ur.role_id = r.id 
        ORDER BY u.id
    ")->fetchAll();
    
    echo '<table>';
    echo '<tr><th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th></tr>';
    
    foreach ($users as $user) {
        $status = $user['is_active'] ? '✅ Active' : '❌ Inactive';
        echo "<tr>";
        echo "<td>{$user['id']}</td>";
        echo "<td><strong>{$user['username']}</strong></td>";
        echo "<td>{$user['email']}</td>";
        echo "<td>{$user['role_name']}</td>";
        echo "<td>$status</td>";
        echo "</tr>";
    }
    
    echo '</table>';
    test("Users", count($users) > 0, count($users) . " users found");
} catch (Exception $e) {
    echo '<p style="color: red;">Error loading users: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// =====================================================
// 10. PHP FILES CHECK
// =====================================================
echo '<h2>🔟 PHP Files Check</h2>';
echo '<div class="test-group">';

$requiredFiles = [
    'index.php' => 'Login page',
    'forgot-password.php' => 'Password reset',
    'includes/config.php' => 'Configuration',
    'includes/layout-header.php' => 'Layout header',
    'includes/layout-footer.php' => 'Layout footer',
    'pages/dashboard.php' => 'Dashboard',
    'pages/users.php' => 'Users management',
    'pages/employees.php' => 'Employees management',
    'pages/departments.php' => 'Departments',
    'pages/attendance.php' => 'Attendance',
    'pages/leaves.php' => 'Leave management',
    'pages/contracts.php' => 'Contracts',
    'pages/rewards.php' => 'Rewards & Penalties',
    'pages/reports.php' => 'Reports',
    'pages/settings.php' => 'Settings',
    'pages/notifications.php' => 'Notifications',
    'pages/messages.php' => 'Messages',
    'pages/announcements.php' => 'Announcements',
    'pages/profile.php' => 'User profile',
    'languages/en.php' => 'English language',
    'languages/ku.php' => 'Kurdish language',
    'languages/ar.php' => 'Arabic language',
];

foreach ($requiredFiles as $file => $desc) {
    $exists = file_exists(__DIR__ . '/' . $file);
    test($file, $exists, $desc);
}

foreach ($results as $r) {
    echo '<div class="test-item">';
    echo '<div><span class="test-name">' . $r['name'] . '</span><div class="test-details">' . $r['details'] . '</div></div>';
    echo '<span class="badge badge-' . strtolower($r['status']) . '">' . $r['status'] . '</span>';
    echo '</div>';
}
echo '</div>';

// =====================================================
// SUMMARY
// =====================================================
$percentage = $totalTests > 0 ? round(($passedTests / $totalTests) * 100) : 0;
?>

<h2>📊 Test Summary</h2>
<div class="summary">
    <div class="summary-card pass">
        <div class="summary-value" style="color: #22c55e;"><?php echo $passedTests; ?></div>
        <div class="summary-label">Tests Passed</div>
    </div>
    <div class="summary-card fail">
        <div class="summary-value" style="color: #ef4444;"><?php echo $totalTests - $passedTests; ?></div>
        <div class="summary-label">Tests Failed</div>
    </div>
    <div class="summary-card info">
        <div class="summary-value" style="color: #3b82f6;"><?php echo $totalTests; ?></div>
        <div class="summary-label">Total Tests</div>
    </div>
    <div class="summary-card info">
        <div class="summary-value" style="color: #3b82f6;"><?php echo $percentage; ?>%</div>
        <div class="summary-label">Success Rate</div>
    </div>
</div>

<div class="progress-bar">
    <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
</div>

<div style="margin-top: 30px; padding: 20px; background: <?php echo $percentage == 100 ? '#dcfce7' : ($percentage >= 80 ? '#fef9c3' : '#fee2e2'); ?>; border-radius: 12px;">
    <?php if ($percentage == 100): ?>
        <h3 style="color: #166534;">✅ All Tests Passed!</h3>
        <p>Your Shingelbana EMS is fully configured and ready to use.</p>
    <?php elseif ($percentage >= 80): ?>
        <h3 style="color: #854d0e;">⚠️ Almost There!</h3>
        <p>Most components are working. Check the failed tests above and import any missing SQL files.</p>
    <?php else: ?>
        <h3 style="color: #991b1b;">❌ Setup Incomplete</h3>
        <p>Several components are missing. Please import the required SQL files:</p>
        <ul style="margin-top: 10px;">
            <li><code>ems_full_database.sql</code> - Complete database (recommended for fresh install)</li>
            <li>Or import individual step files as needed</li>
        </ul>
    <?php endif; ?>
</div>

<div style="margin-top: 30px; text-align: center; color: #6b7280;">
    <p>Test completed at <?php echo date('Y-m-d H:i:s'); ?></p>
    <p><a href="index.php" style="color: #3b82f6;">← Back to Login</a> | <a href="pages/dashboard.php" style="color: #3b82f6;">Go to Dashboard →</a></p>
</div>

</div>
</body>
</html>
