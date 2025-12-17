<?php
/**
 * Forgot Password Page - Employee Management System
 * Multi-language support
 */

require_once __DIR__ . '/includes/config.php';
requireGuest();

$error = '';
$success = '';
$login = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    
    if (empty($login)) {
        $error = __('msg_invalid_credentials');
    } elseif (empty($reason) || strlen($reason) < 10) {
        $error = __('forgot_reason') . ' ' . __('required');
    } else {
        $result = createPasswordReset($login, $reason);
        
        if ($result['success']) {
            $success = $result['message'];
            $login = '';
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
?>
<!DOCTYPE html>
<html lang="<?php echo $currentLang; ?>" dir="<?php echo $direction; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('forgot_title'); ?> - <?php echo e($companyName); ?></title>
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
        
        .container {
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
        }
        
        .lang-btn.active {
            background: #fff;
            color: #1e40af;
        }
        
        .card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .card-header {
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
        
        .card-header h1 {
            font-size: 22px;
            color: #1f2937;
            margin-bottom: 6px;
        }
        
        .card-header p {
            color: #6b7280;
            font-size: 14px;
        }
        
        .card-body {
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
            top: 14px;
            width: 20px;
            height: 20px;
            color: #9ca3af;
            pointer-events: none;
        }
        
        .form-input, .form-textarea {
            width: 100%;
            padding: 12px 14px;
            padding-<?php echo $isRTL ? 'right' : 'left'; ?>: 44px;
            font-size: 15px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            transition: all 0.3s;
            direction: <?php echo $direction; ?>;
        }
        
        .form-textarea {
            min-height: 100px;
            resize: vertical;
            font-family: inherit;
        }
        
        .form-input:focus, .form-textarea:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .btn {
            display: inline-block;
            padding: 14px 24px;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            text-align: center;
            border: none;
        }
        
        .btn-primary {
            width: 100%;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
        }
        
        .back-link {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 20px;
            color: #2563eb;
            text-decoration: none;
            font-size: 14px;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        .back-link svg {
            width: 18px;
            height: 18px;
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
        
        .info-box {
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 10px;
            padding: 16px;
            margin-top: 20px;
        }
        
        .info-box h4 {
            color: #0369a1;
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .info-box ol {
            margin: 0;
            padding-<?php echo $isRTL ? 'right' : 'left'; ?>: 20px;
            color: #0c4a6e;
            font-size: 13px;
        }
        
        .info-box li {
            margin-bottom: 6px;
        }
        
        @media (max-width: 480px) {
            .card-header, .card-body {
                padding: 24px;
            }
            
            .lang-switcher {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Language Switcher -->
        <div class="lang-switcher">
            <?php foreach ($languages as $code => $lang): ?>
            <a href="?lang=<?php echo $code; ?>" class="lang-btn <?php echo $currentLang === $code ? 'active' : ''; ?>">
                <span><?php echo $lang['flag']; ?></span>
                <span><?php echo $lang['native']; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        
        <div class="card">
            <!-- Header -->
            <div class="card-header">
                <div class="logo-container">
                    <?php if ($logoPath && file_exists($logoPath)): ?>
                        <img src="<?php echo e($logoPath); ?>" alt="<?php echo e($companyName); ?>">
                    <?php else: ?>
                        <svg class="logo-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <h1><?php echo __('forgot_title'); ?></h1>
                <p><?php echo __('forgot_subtitle'); ?></p>
            </div>
            
            <!-- Body -->
            <div class="card-body">
                <?php if ($success): ?>
                <div class="alert alert-success">
                    <?php echo e($success); ?>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-error">
                    <?php echo e($error); ?>
                </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('forgot_username'); ?></label>
                        <div class="input-wrapper">
                            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                            <input type="text" name="login" class="form-input" value="<?php echo e($login); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?php echo __('forgot_reason'); ?> *</label>
                        <div class="input-wrapper">
                            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            <textarea name="reason" class="form-textarea" placeholder="<?php echo __('forgot_reason_placeholder'); ?>" required><?php echo e($_POST['reason'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><?php echo __('forgot_button'); ?></button>
                </form>
                
                <a href="index.php" class="back-link">
                    <?php if ($isRTL): ?>
                    <span><?php echo __('forgot_back'); ?></span>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                    <?php else: ?>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                    <span><?php echo __('forgot_back'); ?></span>
                    <?php endif; ?>
                </a>
                
                <!-- Info Box -->
                <div class="info-box">
                    <h4><?php echo __('forgot_info_title'); ?></h4>
                    <ol>
                        <li><?php echo __('forgot_info_1'); ?></li>
                        <li><?php echo __('forgot_info_2'); ?></li>
                        <li><?php echo __('forgot_info_3'); ?></li>
                        <li><?php echo __('forgot_info_4'); ?></li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
