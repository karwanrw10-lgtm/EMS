<?php
/**
 * Login Page - Employee Management System
 * Multi-language support with show/hide password
 */

require_once __DIR__ . '/includes/config.php';
requireGuest();

$error = '';
$login = '';

// Handle login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    
    if (empty($login) || empty($password)) {
        $error = __('msg_invalid_credentials');
    } else {
        $result = authenticateUser($login, $password);
        
        if ($result['success']) {
            loginUser($result['user']);
            
            // Handle remember me
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/');
                db()->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$token, $result['user']['id']]);
            }
            
            redirect('pages/dashboard.php');
        } else {
            $error = $result['message'];
        }
    }
}

$settings = getSettings();
$companyName = $settings['company_name'] ?? __('company_name');
$logoPath = !empty($settings['logo_path']) ? 'assets/uploads/' . $settings['logo_path'] : null;
$direction = getDirection();
$isRTL = isRTL();
$languages = getLanguageInfo();
$currentLang = getCurrentLanguage();

// Get flash message
$flash = flash();
?>
<!DOCTYPE html>
<html lang="<?php echo $currentLang; ?>" dir="<?php echo $direction; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('login_title'); ?> - <?php echo e($companyName); ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: <?php echo $isRTL ? "'Noto Sans Arabic', 'Segoe UI'" : "'Segoe UI', Tahoma"; ?>, sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            direction: <?php echo $direction; ?>;
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
        }
        
        /* Language Switcher */
        .lang-switcher {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-bottom: 20px;
        }
        
        .lang-btn {
            padding: 8px 16px;
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 20px;
            color: #fff;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .lang-btn:hover, .lang-btn.active {
            background: rgba(255,255,255,0.3);
            border-color: rgba(255,255,255,0.5);
        }
        
        .lang-btn.active {
            background: #fff;
            color: #1e40af;
        }
        
        .login-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .login-header {
            padding: 32px 32px 24px;
            text-align: center;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border-bottom: 1px solid #e5e7eb;
        }
        
        .logo-container {
            width: 80px;
            height: 80px;
            background: #fff;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .logo-container img {
            max-width: 60px;
            max-height: 60px;
            object-fit: contain;
        }
        
        .logo-icon {
            width: 48px;
            height: 48px;
            color: #2563eb;
        }
        
        .login-header h1 {
            font-size: 22px;
            color: #1f2937;
            margin-bottom: 6px;
        }
        
        .login-header p {
            color: #6b7280;
            font-size: 14px;
        }
        
        .login-body {
            padding: 32px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #374151;
            margin-bottom: 8px;
        }
        
        .input-wrapper {
            position: relative;
        }
        
        .input-icon {
            position: absolute;
            <?php echo $isRTL ? 'right' : 'left'; ?>: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 20px;
            height: 20px;
            color: #9ca3af;
            pointer-events: none;
        }
        
        .form-input {
            width: 100%;
            padding: 12px 14px;
            padding-<?php echo $isRTL ? 'right' : 'left'; ?>: 44px;
            font-size: 15px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            transition: all 0.3s;
            direction: <?php echo $direction; ?>;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .password-wrapper {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            <?php echo $isRTL ? 'left' : 'right'; ?>: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            color: #9ca3af;
            transition: color 0.2s;
        }
        
        .password-toggle:hover {
            color: #4b5563;
        }
        
        .password-toggle svg {
            width: 20px;
            height: 20px;
        }
        
        .form-input.password-input {
            padding-<?php echo $isRTL ? 'left' : 'right'; ?>: 44px;
        }
        
        .form-check {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
        }
        
        .form-check input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #2563eb;
        }
        
        .form-check label {
            font-size: 14px;
            color: #4b5563;
            cursor: pointer;
        }
        
        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-login:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
        }
        
        .forgot-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #2563eb;
            text-decoration: none;
            font-size: 14px;
        }
        
        .forgot-link:hover {
            text-decoration: underline;
        }
        
        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        
        .alert-success {
            background: #dcfce7;
            color: #16a34a;
            border: 1px solid #bbf7d0;
        }
        
        .alert-warning {
            background: #fef3c7;
            color: #d97706;
            border: 1px solid #fde68a;
        }
        
        .credentials-hint {
            margin-top: 20px;
            padding: 12px;
            background: #f0f9ff;
            border-radius: 8px;
            border: 1px solid #bae6fd;
        }
        
        .credentials-hint p {
            font-size: 12px;
            color: #0369a1;
            margin: 0;
        }
        
        .credentials-hint strong {
            color: #0c4a6e;
        }
        
        @media (max-width: 480px) {
            .login-header, .login-body {
                padding: 24px;
            }
            
            .lang-switcher {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Language Switcher -->
        <div class="lang-switcher">
            <?php foreach ($languages as $code => $lang): ?>
            <a href="?lang=<?php echo $code; ?>" class="lang-btn <?php echo $currentLang === $code ? 'active' : ''; ?>">
                <span><?php echo $lang['flag']; ?></span>
                <span><?php echo $lang['native']; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        
        <div class="login-card">
            <!-- Header -->
            <div class="login-header">
                <div class="logo-container">
                    <?php if ($logoPath && file_exists($logoPath)): ?>
                        <img src="<?php echo e($logoPath); ?>" alt="<?php echo e($companyName); ?>">
                    <?php else: ?>
                        <svg class="logo-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <h1><?php echo e($companyName); ?></h1>
                <p><?php echo __('login_subtitle'); ?></p>
            </div>
            
            <!-- Body -->
            <div class="login-body">
                <?php if ($flash): ?>
                <div class="alert alert-<?php echo $flash['type']; ?>">
                    <?php echo e($flash['message']); ?>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-error">
                    <?php echo e($error); ?>
                </div>
                <?php endif; ?>
                
                <form method="POST" autocomplete="off">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('login_username'); ?></label>
                        <div class="input-wrapper">
                            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                            <input type="text" name="login" class="form-input" value="<?php echo e($login); ?>" required autofocus>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('login_password'); ?></label>
                        <div class="input-wrapper password-wrapper">
                            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            <input type="password" name="password" id="password" class="form-input password-input" required>
                            <button type="button" class="password-toggle" onclick="togglePassword()" title="<?php echo __('login_show_password'); ?>">
                                <svg id="eye-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg id="eye-off-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display:none;">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-check">
                        <input type="checkbox" name="remember" id="remember">
                        <label for="remember"><?php echo __('login_remember'); ?></label>
                    </div>
                    
                    <button type="submit" class="btn-login"><?php echo __('login_button'); ?></button>
                </form>
                
                <a href="forgot-password.php" class="forgot-link"><?php echo __('login_forgot'); ?></a>
                
                <!-- Default Credentials Hint (Remove in production) -->
                <div class="credentials-hint">
                    <p><strong>Default:</strong> superadmin / Admin@123</p>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            const eyeOffIcon = document.getElementById('eye-off-icon');
            const toggleBtn = document.querySelector('.password-toggle');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.style.display = 'none';
                eyeOffIcon.style.display = 'block';
                toggleBtn.title = '<?php echo __('login_hide_password'); ?>';
            } else {
                passwordInput.type = 'password';
                eyeIcon.style.display = 'block';
                eyeOffIcon.style.display = 'none';
                toggleBtn.title = '<?php echo __('login_show_password'); ?>';
            }
        }
    </script>
</body>
</html>
