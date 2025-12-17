<?php
/**
 * Database Connection & Setup Test
 * Employee Management System
 * Run this after importing the SQL files
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration - UPDATE THESE VALUES
$config = [
    'host' => 'localhost',
    'name' => 'shingelbana_ems',
    'user' => 'root',
    'pass' => '',
];

$tests = [];
$allPassed = true;

function test($name, $condition, $details = '') {
    global $tests, $allPassed;
    $tests[] = [
        'name' => $name,
        'passed' => $condition,
        'details' => $details
    ];
    if (!$condition) $allPassed = false;
    return $condition;
}

// Test 1: PHP Version
test('PHP Version', version_compare(PHP_VERSION, '7.4.0', '>='), 'Version: ' . PHP_VERSION);

// Test 2: PDO Extension
test('PDO Extension', extension_loaded('pdo_mysql'), class_exists('PDO') ? 'Loaded' : 'Not loaded');

// Test 3: Database Connection
$pdo = null;
try {
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['name']};charset=utf8mb4",
        $config['user'],
        $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    test('Database Connection', true, "Connected to {$config['name']}");
} catch (PDOException $e) {
    test('Database Connection', false, $e->getMessage());
}

if ($pdo) {
    // Test required tables
    $requiredTables = [
        'company_settings' => 'Company settings storage',
        'users' => 'User accounts',
        'password_resets' => 'Password reset requests',
        'login_logs' => 'Login history',
        'roles' => 'Role definitions',
        'permissions' => 'Permission definitions',
        'role_permissions' => 'Role-permission mappings',
        'user_roles' => 'User-role assignments',
        'departments' => 'Department records',
        'employees' => 'Employee records',
        'attendance' => 'Attendance records',
        'work_schedules' => 'Work schedule definitions',
        'leave_types' => 'Leave type definitions',
        'leave_balances' => 'Employee leave balances',
        'leave_requests' => 'Leave requests',
        'holidays' => 'Public holidays',
        'contract_types' => 'Contract type definitions',
        'contracts' => 'Employee contracts',
        'reward_penalty_types' => 'Reward/Penalty type definitions',
        'rewards_penalties' => 'Rewards and penalties records',
        'notifications' => 'User notifications',
        'messages' => 'Internal messages',
        'announcements' => 'Company announcements',
    ];
    
    foreach ($requiredTables as $table => $desc) {
        try {
            $stmt = $pdo->query("SELECT COUNT(*) FROM `$table`");
            $count = $stmt->fetchColumn();
            test("Table: $table", true, "$count records - $desc");
        } catch (PDOException $e) {
            test("Table: $table", false, "Missing or error");
        }
    }
    
    // Test views
    $views = ['vw_users_with_roles', 'vw_role_permissions_list', 'vw_today_attendance', 'vw_employees_attendance_today', 'vw_department_stats', 'vw_leave_requests', 'vw_leave_balances', 'vw_contracts', 'vw_rewards_penalties', 'vw_monthly_attendance_summary', 'vw_employee_attendance_rate', 'vw_department_statistics', 'vw_leave_usage_by_type', 'vw_contract_summary'];
    foreach ($views as $view) {
        try {
            $pdo->query("SELECT 1 FROM `$view` LIMIT 1");
            test("View: $view", true, 'Available');
        } catch (PDOException $e) {
            test("View: $view", false, 'Missing');
        }
    }
    
    // Test role count
    $stmt = $pdo->query("SELECT COUNT(*) FROM roles");
    $roleCount = $stmt->fetchColumn();
    test('Roles Count', $roleCount >= 6, "$roleCount roles (need 6)");
    
    // Test permission count
    $stmt = $pdo->query("SELECT COUNT(*) FROM permissions");
    $permCount = $stmt->fetchColumn();
    test('Permissions Count', $permCount >= 71, "$permCount permissions (need 71)");
    
    // Test superadmin role assignment
    $stmt = $pdo->query("SELECT u.username, r.name as role_name FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE u.id = 1");
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    test('Superadmin Role', $admin && $admin['role_name'] === 'super_admin', $admin ? "{$admin['username']} = {$admin['role_name']}" : 'Not assigned');
    
    // Test departments
    $stmt = $pdo->query("SELECT COUNT(*) FROM departments WHERE status = 'active'");
    $deptCount = $stmt->fetchColumn();
    test('Departments', $deptCount >= 1, "$deptCount active departments");
    
    // Test employees
    $stmt = $pdo->query("SELECT COUNT(*) FROM employees");
    $empCount = $stmt->fetchColumn();
    test('Employees', $empCount >= 1, "$empCount employees");
    
    // Test login function
    $stmt = $pdo->prepare("SELECT id, password FROM users WHERE username = ?");
    $stmt->execute(['superadmin']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $loginWorks = $user && password_verify('Admin@123', $user['password']);
    test('Login Test', $loginWorks, $loginWorks ? 'superadmin/Admin@123 works' : 'Failed');
    
    // Test upload directory
    $uploadDir = __DIR__ . '/assets/uploads';
    test('Upload Directory', is_dir($uploadDir) && is_writable($uploadDir), is_dir($uploadDir) ? 'Writable' : 'Not found');
    
    // Test language files
    $langFiles = ['en', 'ku', 'ar'];
    foreach ($langFiles as $lang) {
        $file = __DIR__ . "/languages/{$lang}.php";
        test("Language: $lang", file_exists($file), file_exists($file) ? 'Found' : 'Missing');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS Database Test</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #f3f4f6; padding: 20px; min-height: 100vh; }
        .container { max-width: 800px; margin: 0 auto; }
        h1 { color: #1f2937; margin-bottom: 8px; }
        .subtitle { color: #6b7280; margin-bottom: 24px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); overflow: hidden; margin-bottom: 20px; }
        .card-header { padding: 16px 20px; background: #f9fafb; border-bottom: 1px solid #e5e7eb; }
        .card-title { font-size: 16px; font-weight: 600; color: #374151; }
        .test-item { display: flex; align-items: center; padding: 12px 20px; border-bottom: 1px solid #f3f4f6; }
        .test-item:last-child { border-bottom: none; }
        .test-icon { width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 12px; font-size: 14px; }
        .test-icon.pass { background: #dcfce7; color: #16a34a; }
        .test-icon.fail { background: #fee2e2; color: #dc2626; }
        .test-name { flex: 1; font-weight: 500; color: #374151; }
        .test-details { color: #6b7280; font-size: 13px; }
        .summary { padding: 20px; text-align: center; }
        .summary.pass { background: linear-gradient(135deg, #16a34a, #15803d); color: #fff; }
        .summary.fail { background: linear-gradient(135deg, #dc2626, #b91c1c); color: #fff; }
        .summary h2 { font-size: 24px; margin-bottom: 8px; }
        .info-box { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 16px; margin-top: 20px; }
        .info-box h4 { color: #1d4ed8; margin-bottom: 8px; }
        .info-box p, .info-box li { color: #1e40af; font-size: 14px; margin-bottom: 4px; }
        .info-box code { background: #dbeafe; padding: 2px 6px; border-radius: 4px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 500; margin-top: 16px; }
        .btn:hover { background: #1d4ed8; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 EMS Database Test</h1>
        <p class="subtitle">Employee Management System - Step 4</p>
        
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Test Results</h3>
            </div>
            <?php foreach ($tests as $test): ?>
            <div class="test-item">
                <div class="test-icon <?php echo $test['passed'] ? 'pass' : 'fail'; ?>">
                    <?php echo $test['passed'] ? '✓' : '✗'; ?>
                </div>
                <span class="test-name"><?php echo htmlspecialchars($test['name']); ?></span>
                <span class="test-details"><?php echo htmlspecialchars($test['details']); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        
        <div class="card">
            <div class="summary <?php echo $allPassed ? 'pass' : 'fail'; ?>">
                <h2><?php echo $allPassed ? '✅ All Tests Passed!' : '❌ Some Tests Failed'; ?></h2>
                <p><?php echo $allPassed ? 'Your system is ready to use.' : 'Please fix the failed tests above.'; ?></p>
                <?php if ($allPassed): ?>
                <a href="index.php" class="btn">Go to Login</a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="info-box">
            <h4>📋 Setup Instructions</h4>
            <ol style="padding-left: 20px;">
                <li>Create database: <code>shingelbana_ems</code></li>
                <li>Import: <code>database/ems_full_database.sql</code></li>
                <li>Edit <code>includes/config.php</code> with your database credentials</li>
                <li>Default login: <code>superadmin</code> / <code>Admin@123</code></li>
                <li>Delete this file (<code>db-test.php</code>) after setup!</li>
            </ol>
        </div>
        
        <div class="info-box">
            <h4>🌍 Multi-Language Support</h4>
            <p>The system supports 3 languages: English, Kurdish (کوردی), Arabic (العربية)</p>
            <p>Switch languages from the login page or dashboard header.</p>
        </div>
        
        <div class="info-box">
            <h4>💾 cPanel Compatible</h4>
            <p>This version uses pure PHP without triggers, stored procedures, or functions.</p>
            <p>All business logic is handled in PHP code for maximum hosting compatibility.</p>
        </div>
    </div>
</body>
</html>
