<?php
/**
 * Layout Header - Employee Management System
 * Multi-language support with RTL
 */

if (!defined('PAGE_TITLE')) {
    define('PAGE_TITLE', __('nav_dashboard'));
}

$settings = getSettings();
$companyName = $settings['company_name'] ?? __('company_name');
$logoUrl = getLogoUrl() ? '../' . getLogoUrl() : null;
$currentUser = getCurrentUser();
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$direction = getDirection();
$isRTL = isRTL();
$languages = getLanguageInfo();
$currentLang = getCurrentLanguage();

// Define menu items with required permissions
$menuItems = [
    ['id' => 'dashboard', 'label' => __('nav_dashboard'), 'icon' => 'home', 'url' => 'dashboard.php', 'permission' => null],
    ['id' => 'users', 'label' => __('nav_users'), 'icon' => 'users', 'url' => 'users.php', 'permission' => 'users.view_all'],
    ['id' => 'employees', 'label' => __('nav_employees'), 'icon' => 'user-group', 'url' => 'employees.php', 'permission' => ['users.view_all', 'users.view_department']],
    ['id' => 'departments', 'label' => __('nav_departments'), 'icon' => 'building', 'url' => 'departments.php', 'permission' => 'departments.view_all'],
    ['id' => 'attendance', 'label' => __('nav_attendance'), 'icon' => 'clock', 'url' => 'attendance.php', 'permission' => ['attendance.view_all', 'attendance.view_department', 'attendance.view_own']],
    ['id' => 'leaves', 'label' => __('nav_leaves'), 'icon' => 'calendar', 'url' => 'leaves.php', 'permission' => ['leaves.view_all', 'leaves.view_department', 'leaves.view_own']],
    ['id' => 'contracts', 'label' => __('nav_contracts'), 'icon' => 'document', 'url' => 'contracts.php', 'permission' => ['contracts.view_all', 'contracts.view_own']],
    ['id' => 'rewards', 'label' => __('nav_rewards'), 'icon' => 'star', 'url' => 'rewards.php', 'permission' => ['rewards.view_all', 'rewards.view_department', 'rewards.view_own']],
    ['id' => 'announcements', 'label' => __('nav_announcements'), 'icon' => 'megaphone', 'url' => 'announcements.php', 'permission' => null],
    ['id' => 'reports', 'label' => __('nav_reports'), 'icon' => 'chart', 'url' => 'reports.php', 'permission' => ['reports.view_all', 'reports.view_department']],
    ['id' => 'settings', 'label' => __('nav_settings'), 'icon' => 'settings', 'url' => 'settings.php', 'permission' => ['settings.modify_company', 'settings.configure_system']],
];

function canSeeMenuItem($permission) {
    // Super admin can see everything
    if (isset($_SESSION['role_id']) && $_SESSION['role_id'] == 1) {
        return true;
    }
    if ($permission === null) return true;
    if (is_array($permission)) return hasAnyPermission($permission);
    return hasPermission($permission);
}

// SVG Icons
$icons = [
    'home' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>',
    'users' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>',
    'user-group' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>',
    'building' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>',
    'clock' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    'calendar' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>',
    'document' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>',
    'star' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>',
    'chart' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>',
    'settings' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'logout' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>',
    'user' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>',
    'menu' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>',
    'globe' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>',
    'megaphone' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>',
    'bell' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>',
    'mail' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>',
];

function getIcon($name) {
    global $icons;
    return $icons[$name] ?? '';
}
?>
<!DOCTYPE html>
<html lang="<?php echo $currentLang; ?>" dir="<?php echo $direction; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e(PAGE_TITLE); ?> - <?php echo e($companyName); ?></title>
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #dbeafe;
            --sidebar-bg: #1e293b;
            --sidebar-hover: #334155;
            --sidebar-active: #2563eb;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --success: #16a34a;
            --success-bg: #dcfce7;
            --danger: #dc2626;
            --danger-bg: #fee2e2;
            --warning: #d97706;
            --warning-bg: #fef3c7;
            --info: #0284c7;
            --info-bg: #e0f2fe;
        }
        
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: <?php echo $isRTL ? "'Noto Sans Arabic', 'Segoe UI'" : "'Segoe UI', Tahoma"; ?>, Geneva, Verdana, sans-serif;
            background: var(--gray-100);
            min-height: 100vh;
        }
        
        .layout { display: flex; min-height: 100vh; }
        
        /* Sidebar */
        .sidebar {
            width: 260px;
            background: var(--sidebar-bg);
            position: fixed;
            top: 0;
            <?php echo $isRTL ? 'right' : 'left'; ?>: 0;
            bottom: 0;
            z-index: 100;
            display: flex;
            flex-direction: column;
            transition: transform 0.3s ease;
        }
        
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .sidebar-logo {
            width: 44px;
            height: 44px;
            background: #fff;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .sidebar-logo img { max-width: 36px; max-height: 36px; object-fit: contain; }
        .sidebar-logo svg { width: 28px; height: 28px; color: var(--primary); }
        
        .sidebar-brand { flex: 1; min-width: 0; }
        .sidebar-brand h1 { color: #fff; font-size: 16px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-brand span { color: var(--gray-400); font-size: 12px; }
        
        .sidebar-nav { flex: 1; padding: 16px 0; overflow-y: auto; }
        .nav-section { padding: 0 12px; margin-bottom: 8px; }
        .nav-section-title { color: var(--gray-500); font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; padding: 8px 12px; }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 16px;
            margin: 2px 8px;
            border-radius: 8px;
            color: var(--gray-300);
            text-decoration: none;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .nav-item:hover { background: var(--sidebar-hover); color: #fff; }
        .nav-item.active { background: var(--sidebar-active); color: #fff; }
        .nav-item svg { width: 20px; height: 20px; flex-shrink: 0; }
        
        .sidebar-footer { padding: 16px; border-top: 1px solid rgba(255,255,255,0.1); }
        
        .sidebar-user {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 8px;
            background: rgba(255,255,255,0.05);
            margin-bottom: 12px;
        }
        
        .sidebar-user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 600;
            font-size: 16px;
        }
        
        .sidebar-user-info { flex: 1; min-width: 0; }
        .sidebar-user-name { color: #fff; font-size: 14px; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-user-role { color: var(--gray-400); font-size: 12px; }
        
        /* Main Content */
        .main {
            flex: 1;
            <?php echo $isRTL ? 'margin-right' : 'margin-left'; ?>: 260px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        /* Header */
        .header {
            background: #fff;
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 50;
        }
        
        .header-left { display: flex; align-items: center; gap: 16px; }
        
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            padding: 8px;
            cursor: pointer;
            border-radius: 8px;
        }
        
        .menu-toggle:hover { background: var(--gray-100); }
        .menu-toggle svg { width: 24px; height: 24px; color: var(--gray-600); }
        
        .page-title { font-size: 20px; font-weight: 600; color: var(--gray-800); }
        
        .header-right { display: flex; align-items: center; gap: 12px; }
        
        /* Language Dropdown */
        .lang-dropdown { position: relative; }
        
        .lang-toggle {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 8px 12px;
            background: var(--gray-100);
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            color: var(--gray-700);
        }
        
        .lang-toggle:hover { background: var(--gray-200); }
        .lang-toggle svg { width: 18px; height: 18px; }
        
        .lang-menu {
            display: none;
            position: absolute;
            top: 100%;
            <?php echo $isRTL ? 'left' : 'right'; ?>: 0;
            margin-top: 8px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            min-width: 150px;
            z-index: 100;
            overflow: hidden;
        }
        
        .lang-menu.show { display: block; }
        
        .lang-menu a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            color: var(--gray-700);
            text-decoration: none;
            font-size: 14px;
        }
        
        .lang-menu a:hover { background: var(--gray-50); }
        .lang-menu a.active { background: var(--primary-light); color: var(--primary); }
        
        .header-user {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px 6px 6px;
            background: var(--gray-50);
            border-radius: 24px;
            cursor: pointer;
            border: none;
            text-decoration: none;
            color: inherit;
        }
        
        .header-user:hover { background: var(--gray-100); }
        
        .header-user-avatar {
            width: 32px;
            height: 32px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 600;
            font-size: 14px;
        }
        
        .header-user-name { font-size: 14px; font-weight: 500; color: var(--gray-700); }
        
        .content { flex: 1; padding: 24px; }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: var(--success-bg); color: var(--success); border: 1px solid #bbf7d0; }
        .alert-error { background: var(--danger-bg); color: var(--danger); border: 1px solid #fecaca; }
        .alert-warning { background: var(--warning-bg); color: var(--warning); border: 1px solid #fde68a; }
        .alert-info { background: var(--info-bg); color: var(--info); border: 1px solid #7dd3fc; }
        
        /* Cards */
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px; }
        .card-header { padding: 16px 20px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center; }
        .card-title { font-size: 16px; font-weight: 600; color: var(--gray-800); }
        .card-body { padding: 20px; }
        
        /* Buttons */
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; font-size: 14px; font-weight: 500; border-radius: 8px; border: none; cursor: pointer; text-decoration: none; transition: all 0.2s; }
        .btn svg { width: 18px; height: 18px; }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-secondary { background: var(--gray-200); color: var(--gray-700); }
        .btn-secondary:hover { background: var(--gray-300); }
        .btn-success { background: var(--success); color: #fff; }
        .btn-danger { background: var(--danger); color: #fff; }
        .btn-sm { padding: 6px 12px; font-size: 13px; }
        
        /* Badges */
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 500; }
        .badge-success { background: var(--success-bg); color: var(--success); }
        .badge-danger { background: var(--danger-bg); color: var(--danger); }
        .badge-warning { background: var(--warning-bg); color: var(--warning); }
        .badge-info { background: var(--info-bg); color: var(--info); }
        .badge-secondary { background: var(--gray-200); color: var(--gray-600); }
        
        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 24px; }
        .stat-card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .stat-card.primary { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: #fff; }
        .stat-card.success { background: linear-gradient(135deg, var(--success), #15803d); color: #fff; }
        .stat-card.warning { background: linear-gradient(135deg, var(--warning), #b45309); color: #fff; }
        .stat-card.danger { background: linear-gradient(135deg, var(--danger), #b91c1c); color: #fff; }
        .stat-label { font-size: 13px; color: var(--gray-500); margin-bottom: 4px; }
        .stat-card.primary .stat-label, .stat-card.success .stat-label, .stat-card.warning .stat-label, .stat-card.danger .stat-label { color: rgba(255,255,255,0.8); }
        .stat-value { font-size: 28px; font-weight: 600; color: var(--gray-800); }
        .stat-card.primary .stat-value, .stat-card.success .stat-value, .stat-card.warning .stat-value, .stat-card.danger .stat-value { color: #fff; }
        
        /* Tables */
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 16px; text-align: <?php echo $isRTL ? 'right' : 'left'; ?>; border-bottom: 1px solid var(--gray-200); }
        th { background: var(--gray-50); font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--gray-600); letter-spacing: 0.5px; }
        tr:hover { background: var(--gray-50); }
        
        /* Forms */
        .form-group { margin-bottom: 20px; }
        .form-label { display: block; font-size: 14px; font-weight: 500; color: var(--gray-700); margin-bottom: 6px; }
        .form-input, .form-select, .form-textarea { width: 100%; padding: 10px 14px; font-size: 14px; border: 1px solid var(--gray-300); border-radius: 8px; transition: all 0.2s; background: #fff; }
        .form-input:focus, .form-select:focus, .form-textarea:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
        
        /* Mobile Overlay */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 99; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar { transform: translateX(<?php echo $isRTL ? '100%' : '-100%'; ?>); }
            .sidebar.open { transform: translateX(0); }
            .sidebar-overlay.open { display: block; }
            .main { <?php echo $isRTL ? 'margin-right' : 'margin-left'; ?>: 0; }
            .menu-toggle { display: block; }
            .header-user-name { display: none; }
            .content { padding: 16px; }
            .page-title { font-size: 18px; }
        }
    </style>
</head>
<body>
    <div class="layout">
        <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
        
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-logo">
                    <?php if ($logoUrl): ?>
                        <img src="<?php echo e($logoUrl); ?>" alt="Logo">
                    <?php else: ?>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon('building'); ?></svg>
                    <?php endif; ?>
                </div>
                <div class="sidebar-brand">
                    <h1><?php echo e($companyName); ?></h1>
                    <span><?php echo __('app_name'); ?></span>
                </div>
            </div>
            
            <nav class="sidebar-nav">
                <div class="nav-section">
                    <?php foreach ($menuItems as $item): ?>
                        <?php if (canSeeMenuItem($item['permission'])): ?>
                        <a href="<?php echo $item['url']; ?>" class="nav-item <?php echo $currentPage === $item['id'] ? 'active' : ''; ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon($item['icon']); ?></svg>
                            <span><?php echo $item['label']; ?></span>
                        </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </nav>
            
            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <div class="sidebar-user-avatar"><?php echo strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)); ?></div>
                    <div class="sidebar-user-info">
                        <div class="sidebar-user-name"><?php echo e($_SESSION['username'] ?? 'User'); ?></div>
                        <div class="sidebar-user-role"><?php echo e(getUserRoleDisplay()); ?></div>
                    </div>
                </div>
                <a href="profile.php" class="nav-item <?php echo $currentPage === 'profile' ? 'active' : ''; ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon('user'); ?></svg>
                    <span><?php echo __('nav_profile'); ?></span>
                </a>
                <a href="logout.php" class="nav-item">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon('logout'); ?></svg>
                    <span><?php echo __('nav_logout'); ?></span>
                </a>
            </div>
        </aside>
        
        <div class="main">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle" onclick="toggleSidebar()">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon('menu'); ?></svg>
                    </button>
                    <h1 class="page-title"><?php echo e(PAGE_TITLE); ?></h1>
                </div>
                
                <div class="header-right">
                    <!-- Notifications -->
                    <?php 
                    $notifCount = 0;
                    $msgCount = 0;
                    try {
                        $notifCount = getUnreadNotificationCount();
                        $msgCount = getUnreadMessageCount();
                    } catch (Exception $e) {}
                    ?>
                    <a href="notifications.php" class="header-icon" title="<?php echo __('nav_notifications'); ?>" style="position: relative; padding: 8px; border-radius: 8px; background: var(--gray-100); color: var(--gray-600);">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width: 20px; height: 20px;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <?php if ($notifCount > 0): ?>
                        <span style="position: absolute; top: 2px; right: 2px; background: var(--danger); color: #fff; font-size: 10px; font-weight: 600; padding: 2px 5px; border-radius: 10px; min-width: 16px; text-align: center;"><?php echo $notifCount > 99 ? '99+' : $notifCount; ?></span>
                        <?php endif; ?>
                    </a>
                    
                    <!-- Messages -->
                    <a href="messages.php" class="header-icon" title="<?php echo __('nav_messages'); ?>" style="position: relative; padding: 8px; border-radius: 8px; background: var(--gray-100); color: var(--gray-600);">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width: 20px; height: 20px;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        <?php if ($msgCount > 0): ?>
                        <span style="position: absolute; top: 2px; right: 2px; background: var(--primary); color: #fff; font-size: 10px; font-weight: 600; padding: 2px 5px; border-radius: 10px; min-width: 16px; text-align: center;"><?php echo $msgCount > 99 ? '99+' : $msgCount; ?></span>
                        <?php endif; ?>
                    </a>
                    
                    <!-- Language Dropdown -->
                    <div class="lang-dropdown">
                        <button class="lang-toggle" onclick="toggleLangMenu()">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><?php echo getIcon('globe'); ?></svg>
                            <span><?php echo $languages[$currentLang]['flag'] . ' ' . $languages[$currentLang]['native']; ?></span>
                        </button>
                        <div class="lang-menu" id="langMenu">
                            <?php foreach ($languages as $code => $lang): ?>
                            <a href="?lang=<?php echo $code; ?>" class="<?php echo $currentLang === $code ? 'active' : ''; ?>">
                                <span><?php echo $lang['flag']; ?></span>
                                <span><?php echo $lang['native']; ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <a href="profile.php" class="header-user">
                        <div class="header-user-avatar"><?php echo strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)); ?></div>
                        <span class="header-user-name"><?php echo e($_SESSION['username'] ?? 'User'); ?></span>
                    </a>
                </div>
            </header>
            
            <main class="content">
                <?php $flash = flash(); if ($flash): ?>
                <div class="alert alert-<?php echo $flash['type']; ?>"><?php echo e($flash['message']); ?></div>
                <?php endif; ?>
