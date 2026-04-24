<?php
// public/verify-otp.php
ob_start();
define('PAGE_TITLE', 'Email Verification - ProHandyman Business');

require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/functions/auth_functions.php';

// Check if email exists in session - for either registration or password reset
if (isset($_SESSION['registration_email'])) {
    $email = $_SESSION['registration_email'];
    $type = 'registration';
} elseif (isset($_SESSION['reset_email'])) {
    $email = $_SESSION['reset_email'];
    $type = 'password_reset';
} else {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

// Use your singleton pattern from auth_functions.php
$auth = getAuthInstance();
$errors = [];
$success = false;

// Mail configuration
if (!defined('MAIL_DEV_MODE')) {
    define('MAIL_DEV_MODE', true); // Keep true for debugging
}

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        // Resend OTP
        if ($_POST['action'] === 'resend') {
            // Generate new OTP directly
            $otp = generateOTP();
            
            if ($type === 'registration') {
                $_SESSION['registration_otp'] = $otp;
                $_SESSION['otp_expiry'] = time() + 600; // 10 minutes
                $name = $_SESSION['registration_data']['first_name'] ?? 'User';
                $mail_result = sendOTPEmail($email, $otp, $name);
            } else {
                $_SESSION['reset_otp'] = $otp;
                $_SESSION['reset_otp_expiry'] = time() + 600; // 10 minutes
                $name = 'User';
                $mail_result = sendPasswordResetOTPEmail($email, $otp, $name);
            }
            
            if ($mail_result) {
                $success = '✅ A new verification code has been sent to your email.';
                if (MAIL_DEV_MODE) {
                    $success .= " <strong>(Debug: $otp)</strong>";
                }
            } else {
                $errors[] = 'Unable to send email. Please try again.';
                if (MAIL_DEV_MODE) {
                    $success = "🔧 Development Mode - Your code is: <strong>$otp</strong>";
                }
            }
        }
        
        // Verify OTP
        if ($_POST['action'] === 'verify') {
            $entered_otp = trim($_POST['otp'] ?? '');
            
            if ($type === 'registration') {
                $stored_otp = $_SESSION['registration_otp'] ?? '';
                $expiry = $_SESSION['otp_expiry'] ?? 0;
            } else {
                $stored_otp = $_SESSION['reset_otp'] ?? '';
                $expiry = $_SESSION['reset_otp_expiry'] ?? 0;
            }
            
            if (empty($entered_otp)) {
                $errors[] = 'Please enter the verification code.';
            } elseif (strlen($entered_otp) !== 6) {
                $errors[] = 'Please enter a valid 6-digit code.';
            } elseif (empty($stored_otp)) {
                $errors[] = 'No verification code found. Please request a new one.';
            } elseif (time() > $expiry) {
                $errors[] = 'Verification code has expired. Please request a new one.';
                if ($type === 'registration') {
                    unset($_SESSION['registration_otp']);
                    unset($_SESSION['otp_expiry']);
                } else {
                    unset($_SESSION['reset_otp']);
                    unset($_SESSION['reset_otp_expiry']);
                }
            } elseif ($entered_otp != $stored_otp) {
                $errors[] = 'Invalid verification code. Please try again.';
                if (MAIL_DEV_MODE) {
                    $errors[] = "Debug: Entered '$entered_otp' vs Stored '$stored_otp'";
                }
            } else {
                // OTP verified successfully
                if ($type === 'registration') {
                    $user_data = $_SESSION['registration_data'] ?? [];
                    
                    if (empty($user_data)) {
                        $errors[] = 'Registration data not found. Please register again.';
                    } else {
                        // Debug: Show what data we have
                        if (MAIL_DEV_MODE) {
                            error_log("Attempting to complete registration with data: " . print_r($user_data, true));
                        }
                        
                        // Try to complete registration
                        $reg_result = $auth->completeRegistration($user_data);
                        
                        if (MAIL_DEV_MODE) {
                            error_log("Registration result: " . print_r($reg_result, true));
                        }
                        
                        if ($reg_result['success']) {
                            // Clear session data
                            unset($_SESSION['registration_email']);
                            unset($_SESSION['registration_otp']);
                            unset($_SESSION['otp_expiry']);
                            unset($_SESSION['registration_data']);
                            
                            // Redirect to login with success message
                            header('Location: ' . SITE_URL . 'login.php?verified=success');
                            exit();
                        } else {
                            // Show the actual error from the auth class
                            if (isset($reg_result['errors']) && !empty($reg_result['errors'])) {
                                $errors = $reg_result['errors'];
                            } else {
                                $errors[] = 'Registration failed. Database error. Please try again.';
                            }
                        }
                    }
                } else {
                    // Password reset - mark as verified
                    $_SESSION['otp_verified'] = true;
                    
                    // Clear session OTP
                    unset($_SESSION['reset_otp']);
                    unset($_SESSION['reset_otp_expiry']);
                    
                    // Redirect to update password page
                    header('Location: ' . SITE_URL . 'update-password.php');
                    exit();
                }
            }
        }
    }
}

// Generate new OTP if not exists (first visit)
if (($type === 'registration' && !isset($_SESSION['registration_otp']) && empty($_POST)) || 
    ($type === 'password_reset' && !isset($_SESSION['reset_otp']) && empty($_POST))) {
    $otp = generateOTP();
    
    if ($type === 'registration') {
        $_SESSION['registration_otp'] = $otp;
        $_SESSION['otp_expiry'] = time() + 600; // 10 minutes
        $name = $_SESSION['registration_data']['first_name'] ?? 'User';
        $mail_result = sendOTPEmail($email, $otp, $name);
    } else {
        $_SESSION['reset_otp'] = $otp;
        $_SESSION['reset_otp_expiry'] = time() + 600; // 10 minutes
        $name = 'User';
        $mail_result = sendPasswordResetOTPEmail($email, $otp, $name);
    }
    
    if (!$mail_result) {
        $errors[] = 'Unable to send verification email. Please check your email address or try again.';
        if (MAIL_DEV_MODE) {
            $success = "🔧 Development Mode - Your verification code is: <strong>$otp</strong>";
        }
    } else {
        $success = "📧 Verification code sent to your email!";
        if (MAIL_DEV_MODE) {
            $success .= " <strong>(Debug: $otp)</strong>";
        }
    }
}

require_once '../includes/components/header.php';
?>

<!-- Google Fonts & Icons -->
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

<style>
:root {
    --primary-50: #eff6ff;
    --primary-100: #dbeafe;
    --primary-200: #bfdbfe;
    --primary-300: #93c5fd;
    --primary-400: #60a5fa;
    --primary-500: #3b82f6;
    --primary-600: #2563eb;
    --primary-700: #1d4ed8;
    --primary-800: #1e40af;
    --primary-900: #1e3a8a;
    
    --neutral-50: #f9fafb;
    --neutral-100: #f3f4f6;
    --neutral-200: #e5e7eb;
    --neutral-300: #d1d5db;
    --neutral-400: #9ca3af;
    --neutral-500: #6b7280;
    --neutral-600: #4b5563;
    --neutral-700: #374151;
    --neutral-800: #1f2937;
    --neutral-900: #111827;
    
    --success-50: #f0fdf4;
    --success-500: #22c55e;
    --success-600: #16a34a;
    
    --error-50: #fef2f2;
    --error-500: #ef4444;
    --error-600: #dc2626;
    
    --gradient-primary: linear-gradient(145deg, #2563eb, #1d4ed8);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1);
    
    --radius-lg: 12px;
    --radius-xl: 16px;
    --radius-2xl: 20px;
    --radius-3xl: 24px;
    --radius-full: 9999px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: linear-gradient(145deg, #f0f5ff, #e6edfe);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    color: var(--neutral-900);
    line-height: 1.5;
}

.main-content {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1.5rem;
}

.verify-container {
    width: 100%;
    max-width: 520px;
    margin: 0 auto;
}

.premium-card {
    background: white;
    border-radius: var(--radius-3xl);
    padding: 2.5rem 2rem;
    box-shadow: var(--shadow-xl);
    border: 1px solid rgba(255, 255, 255, 0.5);
    position: relative;
    animation: cardEntrance 0.6s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes cardEntrance {
    from {
        opacity: 0;
        transform: translateY(20px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.premium-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient-primary);
    border-radius: var(--radius-3xl) var(--radius-3xl) 0 0;
}

.business-header {
    text-align: center;
    margin-bottom: 2rem;
}

.brand-mark {
    width: 72px;
    height: 72px;
    background: var(--gradient-primary);
    border-radius: var(--radius-xl);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1.5rem;
    box-shadow: var(--shadow-lg);
    position: relative;
}

.brand-mark i {
    font-size: 2.25rem;
    color: white;
}

.brand-mark::after {
    content: '';
    position: absolute;
    top: -2px;
    left: -2px;
    right: -2px;
    bottom: -2px;
    background: var(--gradient-primary);
    border-radius: calc(var(--radius-xl) + 2px);
    opacity: 0.3;
    z-index: -1;
}

.business-header h1 {
    font-size: 2rem;
    font-weight: 700;
    color: var(--neutral-900);
    margin-bottom: 0.5rem;
    letter-spacing: -0.02em;
}

.business-header .subtitle {
    color: var(--neutral-600);
    font-size: 0.95rem;
    font-weight: 500;
    margin-bottom: 1.25rem;
}

.email-display {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1.5rem;
    background: var(--neutral-50);
    border: 1px solid var(--neutral-200);
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-sm);
    transition: all 0.2s ease;
}

.email-display:hover {
    border-color: var(--primary-300);
    box-shadow: var(--shadow-md);
}

.email-display i {
    color: var(--primary-600);
    font-size: 1rem;
}

.email-display span {
    color: var(--neutral-800);
    font-weight: 600;
    font-size: 0.95rem;
}

.alert {
    padding: 1rem 1.25rem;
    border-radius: var(--radius-lg);
    margin-bottom: 1.5rem;
    display: flex;
    align-items: flex-start;
    gap: 0.875rem;
    animation: alertSlide 0.3s ease;
    border: 1px solid transparent;
}

.alert-error {
    background: var(--error-50);
    border-color: var(--error-100);
}

.alert-success {
    background: var(--success-50);
    border-color: var(--success-100);
}

.alert i {
    font-size: 1.25rem;
    flex-shrink: 0;
}

.alert-error i { color: var(--error-600); }
.alert-success i { color: var(--success-600); }

.alert-content {
    flex: 1;
}

.alert-title {
    font-weight: 600;
    font-size: 0.95rem;
    margin-bottom: 0.25rem;
}

.alert-error .alert-title { color: var(--error-700); }
.alert-success .alert-title { color: var(--success-700); }

.alert-text {
    color: var(--neutral-600);
    font-size: 0.9rem;
    line-height: 1.5;
}

.alert-text strong {
    font-size: 1.2rem;
    letter-spacing: 0.1em;
    color: var(--primary-700);
    background: white;
    padding: 0.2rem 0.75rem;
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-xs);
    margin-left: 0.5rem;
}

@keyframes alertSlide {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.otp-section {
    margin: 2rem 0;
}

.section-label {
    text-align: center;
    color: var(--neutral-500);
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 1.25rem;
}

.otp-grid {
    display: flex;
    gap: 0.75rem;
    justify-content: center;
    margin-bottom: 1.5rem;
}

.otp-field {
    position: relative;
}

.otp-input {
    width: 60px;
    height: 70px;
    border: 2px solid var(--neutral-200);
    border-radius: var(--radius-lg);
    font-size: 1.75rem;
    font-weight: 600;
    text-align: center;
    color: var(--neutral-900);
    background: white;
    transition: all 0.2s;
    font-family: 'Inter', monospace;
}

.otp-input:focus {
    outline: none;
    border-color: var(--primary-500);
    box-shadow: 0 0 0 4px var(--primary-100);
}

.otp-input:not(:placeholder-shown) {
    border-color: var(--primary-400);
    background: var(--primary-50);
}

.otp-input.error {
    border-color: var(--error-500);
    animation: shake 0.3s ease;
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}

.timer-container {
    background: var(--neutral-50);
    border-radius: var(--radius-full);
    padding: 0.75rem 1.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin: 1.5rem 0;
    border: 1px solid var(--neutral-200);
}

.timer-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--neutral-600);
    font-size: 0.9rem;
    font-weight: 500;
}

.timer-label i {
    color: var(--primary-600);
    font-size: 1rem;
}

.timer-display {
    font-size: 1.5rem;
    font-weight: 700;
    font-family: 'Inter', monospace;
    color: var(--primary-700);
    background: white;
    padding: 0.25rem 1rem;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-sm);
    letter-spacing: 0.05em;
}

.timer-display.expired {
    color: var(--error-600);
}

.btn-verify {
    width: 100%;
    padding: 1rem;
    background: var(--gradient-primary);
    color: white;
    border: none;
    border-radius: var(--radius-full);
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    box-shadow: var(--shadow-md);
    position: relative;
    overflow: hidden;
}

.btn-verify::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.2);
    transform: translate(-50%, -50%);
    transition: width 0.3s, height 0.3s;
}

.btn-verify:hover::after {
    width: 300px;
    height: 300px;
}

.btn-verify:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-verify:active {
    transform: translateY(0);
}

.btn-verify.loading {
    opacity: 0.8;
    cursor: not-allowed;
    background: var(--gradient-dark);
}

.btn-verify.loading i {
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.resend-section {
    text-align: center;
    margin-top: 1.5rem;
    padding: 1.25rem;
    background: var(--neutral-50);
    border-radius: var(--radius-xl);
    border: 1px solid var(--neutral-200);
}

.resend-section p {
    color: var(--neutral-600);
    margin-bottom: 1rem;
    font-size: 0.9rem;
}

.btn-resend {
    background: transparent;
    border: 2px solid var(--primary-600);
    color: var(--primary-700);
    padding: 0.7rem 2rem;
    border-radius: var(--radius-full);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.btn-resend:hover:not(:disabled) {
    background: var(--primary-600);
    color: white;
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
}

.btn-resend:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    border-color: var(--neutral-400);
    color: var(--neutral-500);
}

.btn-resend i {
    transition: transform 0.2s;
}

.btn-resend:hover:not(:disabled) i {
    transform: rotate(180deg);
}

.info-box {
    margin-top: 1.5rem;
    padding: 1rem 1.25rem;
    background: var(--primary-50);
    border-radius: var(--radius-lg);
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    border: 1px solid var(--primary-100);
}

.info-box i {
    color: var(--primary-600);
    font-size: 1.25rem;
    flex-shrink: 0;
}

.info-box p {
    color: var(--neutral-700);
    font-size: 0.9rem;
    line-height: 1.5;
    margin: 0;
}

.info-box strong {
    color: var(--primary-700);
    font-weight: 600;
}

.help-footer {
    margin-top: 1.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--neutral-200);
    display: flex;
    justify-content: center;
    gap: 2rem;
}

.help-link {
    color: var(--neutral-600);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.25rem 0.5rem;
    border-radius: var(--radius-md);
}

.help-link:hover {
    color: var(--primary-700);
    background: var(--primary-50);
}

.help-link i {
    font-size: 0.9rem;
}

.progress-bar {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    margin-bottom: 2rem;
}

.progress-step {
    width: 8px;
    height: 8px;
    background: var(--neutral-300);
    border-radius: var(--radius-full);
    transition: all 0.3s ease;
}

.progress-step.active {
    width: 24px;
    background: var(--primary-600);
}

.progress-step.completed {
    background: var(--success-500);
}

.business-badge {
    position: absolute;
    top: 1rem;
    right: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
    color: var(--neutral-500);
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.business-badge i {
    color: var(--primary-500);
    font-size: 0.875rem;
}

.delivery-status {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    margin-top: 1rem;
    padding: 0.5rem;
    background: var(--primary-50);
    border-radius: var(--radius-full);
    color: var(--primary-700);
    font-size: 0.85rem;
}

.delivery-status i {
    animation: pulse 1.5s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
}

@media (max-width: 640px) {
    .premium-card {
        padding: 2rem 1.5rem;
    }

    .otp-grid {
        gap: 0.5rem;
    }

    .otp-input {
        width: 50px;
        height: 60px;
        font-size: 1.5rem;
    }

    .business-header h1 {
        font-size: 1.75rem;
    }

    .timer-container {
        flex-direction: column;
        gap: 0.5rem;
        text-align: center;
    }

    .timer-display {
        font-size: 1.25rem;
    }

    .help-footer {
        flex-direction: column;
        gap: 0.5rem;
        align-items: center;
    }

    .business-badge {
        position: static;
        justify-content: center;
        margin-bottom: 1rem;
    }
}

@media (max-width: 480px) {
    .premium-card {
        padding: 1.5rem 1rem;
    }

    .otp-input {
        width: 45px;
        height: 55px;
        font-size: 1.25rem;
    }

    .brand-mark {
        width: 64px;
        height: 64px;
    }

    .brand-mark i {
        font-size: 2rem;
    }
}

@media print {
    .btn-verify,
    .btn-resend,
    .help-footer {
        display: none;
    }
    
    .premium-card {
        box-shadow: none;
        border: 1px solid #000;
    }
}
</style>

<div class="main-content">
    <div class="verify-container">
        <div class="premium-card">
            <!-- Business Badge -->
            <div class="business-badge">
                <i class="fas fa-shield-alt"></i>
                <span>Secure Verification</span>
            </div>

            <!-- Progress Bar -->
            <div class="progress-bar">
                <span class="progress-step <?php echo $type === 'registration' ? 'completed' : ''; ?>"></span>
                <span class="progress-step active"></span>
                <span class="progress-step"></span>
            </div>

            <!-- Header -->
            <div class="business-header">
                <div class="brand-mark">
                    <i class="fas <?php echo $type === 'registration' ? 'fa-envelope-open-text' : 'fa-key'; ?>"></i>
                </div>
                <h1><?php echo $type === 'registration' ? 'Verify your email' : 'Reset your password'; ?></h1>
                <p class="subtitle">Enter the 6-digit code sent to</p>
                <div class="email-display">
                    <i class="fas fa-envelope"></i>
                    <span><?php echo htmlspecialchars($email); ?></span>
                </div>
                
                <!-- Delivery Status -->
                <?php if (($type === 'registration' && !isset($_SESSION['registration_otp'])) || 
                          ($type === 'password_reset' && !isset($_SESSION['reset_otp'])) || 
                          (isset($_POST['action']) && $_POST['action'] === 'resend')): ?>
                <div class="delivery-status">
                    <i class="fas fa-paper-plane"></i>
                    <span>Sending code instantly...</span>
                </div>
                <?php endif; ?>
                
                <!-- Debug info in dev mode -->
                <?php if (MAIL_DEV_MODE): ?>
                    <?php if ($type === 'registration' && isset($_SESSION['registration_otp'])): ?>
                    <div style="margin-top: 1rem; padding: 0.5rem; background: #f3f4f6; border-radius: var(--radius-md); font-size: 0.9rem;">
                        <strong>Debug:</strong> Current OTP: <?php echo $_SESSION['registration_otp']; ?>
                    </div>
                    <?php elseif ($type === 'password_reset' && isset($_SESSION['reset_otp'])): ?>
                    <div style="margin-top: 1rem; padding: 0.5rem; background: #f3f4f6; border-radius: var(--radius-md); font-size: 0.9rem;">
                        <strong>Debug:</strong> Current OTP: <?php echo $_SESSION['reset_otp']; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Error Display -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Verification failed</div>
                        <div class="alert-text">
                            <?php foreach ($errors as $error): ?>
                                <?php echo htmlspecialchars($error); ?><br>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Success Message -->
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Success</div>
                        <div class="alert-text">
                            <?php echo $success; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- OTP Form -->
            <form method="POST" action="" id="otpForm">
                <input type="hidden" name="action" value="verify">
                
                <div class="otp-section">
                    <div class="section-label">Verification code</div>
                    <div class="otp-grid">
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp1" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0" autofocus>
                        </div>
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp2" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0">
                        </div>
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp3" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0">
                        </div>
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp4" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0">
                        </div>
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp5" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0">
                        </div>
                        <div class="otp-field">
                            <input type="text" class="otp-input" id="otp6" maxlength="1" pattern="[0-9]" inputmode="numeric" placeholder="0">
                        </div>
                    </div>
                    <input type="hidden" name="otp" id="otp-hidden">
                </div>

                <!-- Timer -->
                <div class="timer-container">
                    <div class="timer-label">
                        <i class="fas fa-hourglass-half"></i>
                        <span>Code expires in</span>
                    </div>
                    <span class="timer-display" id="time">
                        <?php 
                        if ($type === 'registration') {
                            $timeLeft = isset($_SESSION['otp_expiry']) ? max(0, $_SESSION['otp_expiry'] - time()) : 600;
                        } else {
                            $timeLeft = isset($_SESSION['reset_otp_expiry']) ? max(0, $_SESSION['reset_otp_expiry'] - time()) : 600;
                        }
                        $minutes = floor($timeLeft / 60);
                        $seconds = $timeLeft % 60;
                        echo sprintf("%02d:%02d", $minutes, $seconds);
                        ?>
                    </span>
                </div>

                <!-- Verify Button -->
                <button type="submit" class="btn-verify" id="verifyBtn">
                    <span><?php echo $type === 'registration' ? 'Verify email address' : 'Verify & Continue'; ?></span>
                    <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <!-- Resend Section -->
            <div class="resend-section">
                <p>Didn't receive the code? Check your spam folder or</p>
                <form method="POST" action="" style="display: inline;">
                    <input type="hidden" name="action" value="resend">
                    <button type="submit" class="btn-resend" id="resendBtn">
                        <i class="fas fa-redo-alt"></i>
                        Resend code instantly
                    </button>
                </form>
            </div>

            <!-- Info Box -->
            <div class="info-box">
                <i class="fas fa-lightbulb"></i>
                <p>
                    <strong>Business tip:</strong> The verification code expires in 10 minutes. 
                    For security, never share this code with anyone. Check your spam folder if you don't see the email.
                </p>
            </div>

            <!-- Help Footer -->
            <div class="help-footer">
                <a href="<?php echo SITE_URL . ($type === 'registration' ? 'register.php' : 'forgot-password.php'); ?>" class="help-link">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
                <a href="<?php echo SITE_URL; ?>support.php" class="help-link">
                    <i class="fas fa-headset"></i> Support
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const otpInputs = document.querySelectorAll('.otp-input');
    const otpHidden = document.getElementById('otp-hidden');
    const verifyBtn = document.getElementById('verifyBtn');
    const resendBtn = document.getElementById('resendBtn');
    const timerDisplay = document.getElementById('time');
    const form = document.getElementById('otpForm');
    
    let timeLeft = <?php 
        if ($type === 'registration') {
            echo isset($_SESSION['otp_expiry']) ? max(0, $_SESSION['otp_expiry'] - time()) : 600;
        } else {
            echo isset($_SESSION['reset_otp_expiry']) ? max(0, $_SESSION['reset_otp_expiry'] - time()) : 600;
        }
    ?>;
    let timerInterval;
    
    // OTP Input handling
    otpInputs.forEach((input, index) => {
        input.addEventListener('input', function(e) {
            this.classList.remove('error');
            
            if (this.value.length === 1) {
                if (index < otpInputs.length - 1) {
                    otpInputs[index + 1].focus();
                } else {
                    this.blur();
                }
            }
            updateOTPValue();
        });

        input.addEventListener('keydown', function(e) {
            if (e.key === 'Backspace' && !this.value && index > 0) {
                otpInputs[index - 1].focus();
            }
            
            if (e.key === 'ArrowLeft' && index > 0) {
                e.preventDefault();
                otpInputs[index - 1].focus();
            }
            
            if (e.key === 'ArrowRight' && index < otpInputs.length - 1) {
                e.preventDefault();
                otpInputs[index + 1].focus();
            }
        });

        input.addEventListener('keypress', function(e) {
            if (!/^\d$/.test(e.key)) {
                e.preventDefault();
            }
        });

        input.addEventListener('paste', function(e) {
            e.preventDefault();
            const paste = (e.clipboardData || window.clipboardData).getData('text');
            const digits = paste.replace(/\D/g, '').split('');
            
            digits.forEach((digit, i) => {
                if (i < otpInputs.length) {
                    otpInputs[i].value = digit;
                }
            });
            
            if (digits.length > 0) {
                const focusIndex = Math.min(digits.length, otpInputs.length - 1);
                otpInputs[focusIndex].focus();
            }
            updateOTPValue();
        });

        input.addEventListener('focus', function() {
            this.select();
        });
    });

    function updateOTPValue() {
        let otp = '';
        otpInputs.forEach(input => {
            otp += input.value;
        });
        otpHidden.value = otp;
        console.log('Current OTP:', otp);
        
        // Auto-submit when all 6 digits entered
        if (otp.length === 6) {
            console.log('Auto-submitting OTP:', otp);
            verifyBtn.classList.add('loading');
            verifyBtn.innerHTML = '<span>Verifying...</span> <i class="fas fa-spinner fa-spin"></i>';
            setTimeout(() => form.submit(), 300);
        }
    }

    // Timer functionality
    function updateTimer() {
        if (timeLeft <= 0) {
            timerDisplay.textContent = '00:00';
            timerDisplay.classList.add('expired');
            resendBtn.disabled = false;
            otpInputs.forEach(input => input.disabled = true);
            clearInterval(timerInterval);
            return;
        }
        
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        timerDisplay.textContent = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        timerDisplay.classList.remove('expired');
        timeLeft--;
    }
    
    updateTimer();
    timerInterval = setInterval(updateTimer, 1000);

    // Form validation
    form.addEventListener('submit', function(e) {
        const otp = otpHidden.value;
        console.log('Form submitted with OTP:', otp);
        
        if (otp.length !== 6) {
            e.preventDefault();
            
            otpInputs.forEach(input => {
                if (!input.value) {
                    input.classList.add('error');
                }
            });
            
            const errorAlert = document.querySelector('.alert-error');
            if (!errorAlert) {
                const alert = document.createElement('div');
                alert.className = 'alert alert-error';
                alert.innerHTML = `
                    <i class="fas fa-exclamation-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Invalid code</div>
                        <div class="alert-text">Please enter all 6 digits of your verification code.</div>
                    </div>
                `;
                form.insertAdjacentElement('beforebegin', alert);
                
                setTimeout(() => alert.remove(), 3000);
            }
            
            setTimeout(() => {
                otpInputs.forEach(input => input.classList.remove('error'));
            }, 2000);
            
            return;
        }
        
        verifyBtn.classList.add('loading');
        verifyBtn.innerHTML = '<span>Verifying...</span> <i class="fas fa-spinner fa-spin"></i>';
    });

    // Resend button
    resendBtn.addEventListener('click', function(e) {
        this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        
        const deliveryStatus = document.createElement('div');
        deliveryStatus.className = 'delivery-status';
        deliveryStatus.innerHTML = '<i class="fas fa-paper-plane"></i><span>Sending code instantly...</span>';
        document.querySelector('.business-header').appendChild(deliveryStatus);
        
        setTimeout(() => {
            if (deliveryStatus) deliveryStatus.remove();
        }, 3000);
    });

    // Keyboard shortcut
    document.addEventListener('keydown', function(e) {
        if (e.key === 'r' && !e.target.matches('input, textarea') && !resendBtn.disabled) {
            resendBtn.click();
        }
        
        if (e.key === 'Enter' && !e.target.matches('button')) {
            const otp = otpHidden.value;
            if (otp.length === 6) {
                form.dispatchEvent(new Event('submit'));
            }
        }
    });

    otpInputs[0].focus();
});
</script>

<?php
require_once '../includes/components/footer.php';
ob_end_flush();
?>