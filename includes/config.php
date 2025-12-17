<?php
/**
 * Configuration File - Employee Management System
 * Step 1: Authentication
 */

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =====================================================
// LANGUAGE CONFIGURATION
// =====================================================
define('DEFAULT_LANGUAGE', 'en');
define('AVAILABLE_LANGUAGES', ['en', 'ku', 'ar']);

/**
 * Get current language
 */
function getCurrentLanguage() {
    return $_SESSION['language'] ?? DEFAULT_LANGUAGE;
}

/**
 * Set current language
 */
function setLanguage($lang) {
    if (in_array($lang, AVAILABLE_LANGUAGES)) {
        $_SESSION['language'] = $lang;
        return true;
    }
    return false;
}

/**
 * Load language file
 */
function loadLanguage($lang = null) {
    static $translations = [];
    
    $lang = $lang ?? getCurrentLanguage();
    
    if (!isset($translations[$lang])) {
        $file = __DIR__ . '/../languages/' . $lang . '.php';
        if (file_exists($file)) {
            $translations[$lang] = require $file;
        } else {
            // Fallback to English
            $translations[$lang] = require __DIR__ . '/../languages/en.php';
        }
    }
    
    return $translations[$lang];
}

/**
 * Translate a key
 */
function __($key, $replacements = []) {
    $translations = loadLanguage();
    $text = $translations[$key] ?? $key;
    
    // Handle replacements
    foreach ($replacements as $search => $replace) {
        $text = str_replace(':' . $search, $replace, $text);
    }
    
    return $text;
}

/**
 * Get text direction (ltr or rtl)
 */
function getDirection() {
    $translations = loadLanguage();
    return $translations['direction'] ?? 'ltr';
}

/**
 * Check if current language is RTL
 */
function isRTL() {
    return getDirection() === 'rtl';
}

/**
 * Get language info for display
 */
function getLanguageInfo() {
    return [
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr', 'flag' => '🇬🇧'],
        'ku' => ['name' => 'Kurdish', 'native' => 'کوردی', 'dir' => 'rtl', 'flag' => '🇮🇶'],
        'ar' => ['name' => 'Arabic', 'native' => 'العربية', 'dir' => 'rtl', 'flag' => '🇸🇦'],
    ];
}

// Handle language switch
if (isset($_GET['lang']) && in_array($_GET['lang'], AVAILABLE_LANGUAGES)) {
    setLanguage($_GET['lang']);
    // Redirect to remove ?lang from URL
    $url = strtok($_SERVER['REQUEST_URI'], '?');
    header("Location: $url");
    exit;
}

// =====================================================
// DATABASE CONFIGURATION - CHANGE THESE!
// =====================================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'shingelbana_ems');  // Your database name
define('DB_USER', 'root');              // Your database username
define('DB_PASS', '');                  // Your database password - CHANGE THIS!
define('DB_CHARSET', 'utf8mb4');

// =====================================================
// APPLICATION SETTINGS
// =====================================================
define('APP_NAME', 'Shingel Bana EMS');
define('APP_URL', 'http://localhost/Shingelbana_EMS');

// Security settings
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_MINUTES', 30);

// =====================================================
// DATABASE CONNECTION (Singleton)
// =====================================================
function db() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }
    
    return $pdo;
}

// =====================================================
// HELPER FUNCTIONS
// =====================================================

/**
 * Escape HTML output
 */
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect with flash message
 */
function redirect($url, $message = null, $type = 'info') {
    if ($message) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    }
    header("Location: $url");
    exit;
}

/**
 * Get and clear flash message
 */
function flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Get company settings (cached)
 */
function getSettings() {
    static $settings = null;
    
    if ($settings === null) {
        try {
            $stmt = db()->query("SELECT * FROM company_settings WHERE id = 1");
            $settings = $stmt->fetch() ?: [];
        } catch (Exception $e) {
            $settings = [];
        }
    }
    
    return $settings;
}

/**
 * Get company logo URL
 */
function getLogoUrl() {
    $settings = getSettings();
    if (!empty($settings['logo_path'])) {
        return 'assets/uploads/' . $settings['logo_path'];
    }
    return null;
}

/**
 * Format time ago (e.g., "2 hours ago", "3 days ago")
 */
function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;
    
    if ($diff < 60) {
        return __('time_just_now') ?: 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' ' . ($mins == 1 ? (__('time_minute') ?: 'minute') : (__('time_minutes') ?: 'minutes')) . ' ' . (__('time_ago') ?: 'ago');
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' ' . ($hours == 1 ? (__('time_hour') ?: 'hour') : (__('time_hours') ?: 'hours')) . ' ' . (__('time_ago') ?: 'ago');
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' ' . ($days == 1 ? (__('time_day') ?: 'day') : (__('time_days') ?: 'days')) . ' ' . (__('time_ago') ?: 'ago');
    } elseif ($diff < 2592000) {
        $weeks = floor($diff / 604800);
        return $weeks . ' ' . ($weeks == 1 ? (__('time_week') ?: 'week') : (__('time_weeks') ?: 'weeks')) . ' ' . (__('time_ago') ?: 'ago');
    } else {
        return date('M j, Y', $timestamp);
    }
}

/**
 * Get unread notification count for current user
 */
function getUnreadNotificationCount() {
    static $count = null;
    if ($count === null && isset($_SESSION['user_id'])) {
        try {
            $stmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$_SESSION['user_id']]);
            $count = $stmt->fetchColumn();
        } catch (Exception $e) {
            $count = 0;
        }
    }
    return $count ?: 0;
}

/**
 * Get unread message count for current user
 */
function getUnreadMessageCount() {
    static $count = null;
    if ($count === null && isset($_SESSION['user_id'])) {
        try {
            $stmt = db()->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND is_read = 0 AND deleted_by_recipient = 0");
            $stmt->execute([$_SESSION['user_id']]);
            $count = $stmt->fetchColumn();
        } catch (Exception $e) {
            $count = 0;
        }
    }
    return $count ?: 0;
}

/**
 * Get company name
 */
function getCompanyName() {
    $settings = getSettings();
    return $settings['company_name'] ?? APP_NAME;
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Require login - redirect if not logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        // Determine correct path based on current location
        $path = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false) ? '../index.php' : 'index.php';
        redirect($path, 'Please login to continue', 'warning');
    }
    
    // Auto-reload permissions if missing (fixes session from before database update)
    if (!isset($_SESSION['role_id']) || empty($_SESSION['permissions'])) {
        loadUserPermissions($_SESSION['user_id']);
    }
}

/**
 * Require guest - redirect if already logged in
 */
function requireGuest() {
    if (isLoggedIn()) {
        // Determine correct path based on current location
        $path = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false) ? 'dashboard.php' : 'pages/dashboard.php';
        redirect($path);
    }
}

/**
 * Get client IP address
 */
function getClientIP() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    }
    return trim($ip);
}

/**
 * Get user agent
 */
function getUserAgent() {
    return substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 500);
}

// =====================================================
// AUTHENTICATION FUNCTIONS
// =====================================================

/**
 * Authenticate user - Pure PHP (no stored procedures)
 * Returns: ['success' => bool, 'message' => string, 'user' => array|null]
 */
function authenticateUser($login, $password) {
    $ip = getClientIP();
    $userAgent = getUserAgent();
    
    try {
        // Find user by username, email, or phone
        $stmt = db()->prepare("
            SELECT id, username, email, phone, password, status, 
                   failed_login_attempts, locked_until
            FROM users 
            WHERE username = ? OR email = ? OR phone = ?
            LIMIT 1
        ");
        $stmt->execute([$login, $login, $login]);
        $user = $stmt->fetch();
        
        // User not found
        if (!$user) {
            // Log failed attempt
            db()->prepare("
                INSERT INTO login_logs (user_id, username_attempted, ip_address, user_agent, status, failure_reason, created_at)
                VALUES (NULL, ?, ?, ?, 'failed', 'User not found', NOW())
            ")->execute([$login, $ip, $userAgent]);
            
            return ['success' => false, 'message' => 'Invalid username or password', 'user' => null];
        }
        
        // Check if account is locked
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            $minutesLeft = ceil((strtotime($user['locked_until']) - time()) / 60);
            return ['success' => false, 'message' => "Account is locked. Try again in $minutesLeft minutes.", 'user' => null];
        }
        
        // Check if account is active
        if ($user['status'] !== 'active') {
            return ['success' => false, 'message' => 'Your account is not active. Please contact admin.', 'user' => null];
        }
        
        // Verify password
        if (!password_verify($password, $user['password'])) {
            // Increment failed attempts
            $newAttempts = $user['failed_login_attempts'] + 1;
            $lockUntil = null;
            
            if ($newAttempts >= MAX_LOGIN_ATTEMPTS) {
                $lockUntil = date('Y-m-d H:i:s', strtotime('+' . LOCKOUT_MINUTES . ' minutes'));
            }
            
            // Update user record
            db()->prepare("
                UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?
            ")->execute([$newAttempts, $lockUntil, $user['id']]);
            
            // Log failed attempt
            db()->prepare("
                INSERT INTO login_logs (user_id, username_attempted, ip_address, user_agent, status, failure_reason, created_at)
                VALUES (?, ?, ?, ?, 'failed', 'Invalid password', NOW())
            ")->execute([$user['id'], $login, $ip, $userAgent]);
            
            $remaining = MAX_LOGIN_ATTEMPTS - $newAttempts;
            if ($remaining > 0) {
                return ['success' => false, 'message' => "Invalid password. $remaining attempts remaining.", 'user' => null];
            } else {
                return ['success' => false, 'message' => 'Account locked due to too many failed attempts.', 'user' => null];
            }
        }
        
        // Success! Update login info
        db()->prepare("
            UPDATE users SET 
                last_login_at = NOW(), 
                last_login_ip = ?, 
                failed_login_attempts = 0, 
                locked_until = NULL 
            WHERE id = ?
        ")->execute([$ip, $user['id']]);
        
        // Log successful login
        db()->prepare("
            INSERT INTO login_logs (user_id, username_attempted, ip_address, user_agent, status, created_at)
            VALUES (?, ?, ?, ?, 'success', NOW())
        ")->execute([$user['id'], $login, $ip, $userAgent]);
        
        // Return user data (without password)
        unset($user['password']);
        return ['success' => true, 'message' => 'Login successful', 'user' => $user];
        
    } catch (Exception $e) {
        error_log("Authentication error: " . $e->getMessage());
        return ['success' => false, 'message' => 'An error occurred. Please try again.', 'user' => null];
    }
}

/**
 * Create password reset request - Pure PHP (no stored procedures)
 */
function createPasswordReset($login, $reason) {
    try {
        // Find user
        $stmt = db()->prepare("
            SELECT id, username, email FROM users 
            WHERE username = ? OR email = ? OR phone = ?
            LIMIT 1
        ");
        $stmt->execute([$login, $login, $login]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'No account found with this username, email, or phone.'];
        }
        
        // Check for existing pending request
        $stmt = db()->prepare("
            SELECT id FROM password_resets 
            WHERE user_id = ? AND status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$user['id']]);
        
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'You already have a pending password reset request.'];
        }
        
        // Create new reset request
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        db()->prepare("
            INSERT INTO password_resets (user_id, token, reason, status, expires_at, created_at)
            VALUES (?, ?, ?, 'pending', ?, NOW())
        ")->execute([$user['id'], $token, $reason, $expiresAt]);
        
        return ['success' => true, 'message' => 'Password reset request submitted. Please wait for admin approval.'];
        
    } catch (Exception $e) {
        error_log("Password reset error: " . $e->getMessage());
        return ['success' => false, 'message' => 'An error occurred. Please try again.'];
    }
}

/**
 * Login user (set session)
 */
function loginUser($user) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['logged_in_at'] = time();
    
    // Load roles and permissions
    loadUserPermissions($user['id']);
}

/**
 * Logout user
 */
function logoutUser() {
    $_SESSION = [];
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    session_destroy();
}

// =====================================================
// ROLE & PERMISSION FUNCTIONS
// =====================================================

/**
 * Load user roles and permissions into session
 */
function loadUserPermissions($userId) {
    try {
        // Get user's primary role (lowest level = highest priority)
        $stmt = db()->prepare("
            SELECT r.id, r.name, r.display_name, r.level
            FROM roles r
            JOIN user_roles ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
            ORDER BY r.level ASC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $role = $stmt->fetch();
        
        if ($role) {
            $_SESSION['role_id'] = $role['id'];
            $_SESSION['role_name'] = $role['name'];
            $_SESSION['role_display'] = $role['display_name'];
            $_SESSION['role_level'] = $role['level'];
        }
        
        // Get all permissions for this user (direct SQL, no stored procedure)
        $stmt = db()->prepare("
            SELECT DISTINCT p.name as permission
            FROM permissions p
            JOIN role_permissions rp ON p.id = rp.permission_id
            JOIN user_roles ur ON rp.role_id = ur.role_id
            WHERE ur.user_id = ?
            ORDER BY p.module, p.sort_order
        ");
        $stmt->execute([$userId]);
        $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $_SESSION['permissions'] = $permissions;
        
        return true;
    } catch (Exception $e) {
        error_log("Error loading permissions: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if current user has a specific permission
 */
function hasPermission($permission) {
    // Super Admin (role_id = 1) has all permissions
    if (isset($_SESSION['role_id']) && $_SESSION['role_id'] == 1) {
        return true;
    }
    
    // Check in session permissions array
    if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
        return in_array($permission, $_SESSION['permissions']);
    }
    
    return false;
}

/**
 * Check if current user has any of the specified permissions
 */
function hasAnyPermission(array $permissions) {
    foreach ($permissions as $permission) {
        if (hasPermission($permission)) {
            return true;
        }
    }
    return false;
}

/**
 * Check if current user has all specified permissions
 */
function hasAllPermissions(array $permissions) {
    foreach ($permissions as $permission) {
        if (!hasPermission($permission)) {
            return false;
        }
    }
    return true;
}

/**
 * Check if user is Super Admin
 */
function isSuperAdmin() {
    return isset($_SESSION['role_id']) && $_SESSION['role_id'] == 1;
}

/**
 * Check if user is Admin or higher
 */
function isAdmin() {
    return isset($_SESSION['role_level']) && $_SESSION['role_level'] <= 2;
}

/**
 * Check if user is Manager or higher
 */
function isManager() {
    return isset($_SESSION['role_level']) && $_SESSION['role_level'] <= 3;
}

/**
 * Get current user's role name
 */
function getUserRole() {
    return $_SESSION['role_name'] ?? 'unknown';
}

/**
 * Get current user's role display name
 */
function getUserRoleDisplay() {
    return $_SESSION['role_display'] ?? 'Unknown';
}

/**
 * Get current user's role level
 */
function getUserRoleLevel() {
    return $_SESSION['role_level'] ?? 99;
}

/**
 * Require specific permission - redirect if not authorized
 */
function requirePermission($permission, $redirectUrl = 'dashboard.php') {
    if (!hasPermission($permission)) {
        redirect($redirectUrl, 'You do not have permission to access this page', 'error');
    }
}

/**
 * Get all roles for dropdown
 */
function getAllRoles($maxLevel = null) {
    try {
        $sql = "SELECT id, name, display_name, level, description FROM roles";
        if ($maxLevel !== null) {
            $sql .= " WHERE level >= ?";
        }
        $sql .= " ORDER BY level ASC";
        
        $stmt = db()->prepare($sql);
        if ($maxLevel !== null) {
            $stmt->execute([$maxLevel]);
        } else {
            $stmt->execute();
        }
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Get roles that current user can assign
 * Users can only assign roles at or below their level
 */
function getAssignableRoles() {
    $userLevel = getUserRoleLevel();
    
    // Super Admin can assign all roles
    if ($userLevel == 1) {
        return getAllRoles();
    }
    
    // Others can only assign roles at lower levels (higher number)
    return getAllRoles($userLevel + 1);
}

/**
 * Get current user's full info including role
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    static $user = null;
    
    if ($user === null) {
        try {
            $stmt = db()->prepare("
                SELECT u.*, r.name as role_name, r.display_name as role_display, r.level as role_level
                FROM users u
                LEFT JOIN user_roles ur ON u.id = ur.user_id
                LEFT JOIN roles r ON ur.role_id = r.id
                WHERE u.id = ?
                ORDER BY r.level ASC
                LIMIT 1
            ");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
        } catch (Exception $e) {
            $user = false;
        }
    }
    
    return $user ?: null;
}

// =====================================================
// WORK EXPERIENCE FUNCTIONS
// =====================================================

/**
 * Calculate work experience from a date
 * Returns array with years, months, days
 */
function calculateWorkExperience($startDate, $endDate = null) {
    if (!$startDate) return null;
    
    $start = new DateTime($startDate);
    $end = $endDate ? new DateTime($endDate) : new DateTime();
    
    $interval = $start->diff($end);
    
    return [
        'years' => $interval->y,
        'months' => $interval->m,
        'days' => $interval->d,
        'total_days' => $interval->days,
        'formatted' => formatExperience($interval->y, $interval->m, $interval->d)
    ];
}

/**
 * Format experience as string
 */
function formatExperience($years, $months, $days) {
    $parts = [];
    if ($years > 0) $parts[] = $years . ' ' . ($years == 1 ? 'year' : 'years');
    if ($months > 0) $parts[] = $months . ' ' . ($months == 1 ? 'month' : 'months');
    if ($days > 0 || empty($parts)) $parts[] = $days . ' ' . ($days == 1 ? 'day' : 'days');
    return implode(', ', $parts);
}

/**
 * Get employee total work experience (all periods)
 */
function getEmployeeTotalExperience($employeeId) {
    try {
        $stmt = db()->prepare("
            SELECT SUM(DATEDIFF(COALESCE(end_date, CURDATE()), start_date)) as total_days,
                   COUNT(*) as periods
            FROM employee_work_history 
            WHERE employee_id = ?
        ");
        $stmt->execute([$employeeId]);
        $result = $stmt->fetch();
        
        if ($result && $result['total_days'] > 0) {
            $years = floor($result['total_days'] / 365);
            $remaining = $result['total_days'] % 365;
            $months = floor($remaining / 30);
            $days = $remaining % 30;
            
            return [
                'years' => $years,
                'months' => $months,
                'days' => $days,
                'total_days' => $result['total_days'],
                'periods' => $result['periods'],
                'formatted' => formatExperience($years, $months, $days)
            ];
        }
    } catch (Exception $e) {
        // Table might not exist yet
    }
    
    return null;
}

/**
 * Get employee work history periods
 */
function getEmployeeWorkHistory($employeeId) {
    try {
        $stmt = db()->prepare("
            SELECT * FROM employee_work_history 
            WHERE employee_id = ? 
            ORDER BY period_number DESC
        ");
        $stmt->execute([$employeeId]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

// =====================================================
// IMAGE MERGE FUNCTIONS
// =====================================================

/**
 * Merge two images horizontally
 * @param string $image1Path Path to first image
 * @param string $image2Path Path to second image
 * @param string $outputPath Path to save merged image
 * @return bool Success status
 */
function mergeImagesHorizontally($image1Path, $image2Path, $outputPath) {
    if (!extension_loaded('gd')) {
        error_log("GD extension not loaded");
        return false;
    }
    
    // Load images
    $img1 = loadImage($image1Path);
    $img2 = loadImage($image2Path);
    
    if (!$img1 || !$img2) {
        return false;
    }
    
    // Get dimensions
    $w1 = imagesx($img1);
    $h1 = imagesy($img1);
    $w2 = imagesx($img2);
    $h2 = imagesy($img2);
    
    // Resize to same height (use max height)
    $maxHeight = max($h1, $h2);
    $newW1 = round($w1 * ($maxHeight / $h1));
    $newW2 = round($w2 * ($maxHeight / $h2));
    
    // Create merged image
    $mergedWidth = $newW1 + $newW2;
    $merged = imagecreatetruecolor($mergedWidth, $maxHeight);
    
    // White background
    $white = imagecolorallocate($merged, 255, 255, 255);
    imagefill($merged, 0, 0, $white);
    
    // Copy images
    imagecopyresampled($merged, $img1, 0, 0, 0, 0, $newW1, $maxHeight, $w1, $h1);
    imagecopyresampled($merged, $img2, $newW1, 0, 0, 0, $newW2, $maxHeight, $w2, $h2);
    
    // Save merged image
    $ext = strtolower(pathinfo($outputPath, PATHINFO_EXTENSION));
    $result = false;
    
    switch ($ext) {
        case 'jpg':
        case 'jpeg':
            $result = imagejpeg($merged, $outputPath, 90);
            break;
        case 'png':
            $result = imagepng($merged, $outputPath, 9);
            break;
        default:
            $result = imagejpeg($merged, $outputPath, 90);
    }
    
    // Free memory
    imagedestroy($img1);
    imagedestroy($img2);
    imagedestroy($merged);
    
    return $result;
}

/**
 * Load image from file
 */
function loadImage($path) {
    if (!file_exists($path)) return false;
    
    $info = getimagesize($path);
    if (!$info) return false;
    
    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            return imagecreatefromjpeg($path);
        case IMAGETYPE_PNG:
            return imagecreatefrompng($path);
        case IMAGETYPE_GIF:
            return imagecreatefromgif($path);
        default:
            return false;
    }
}
