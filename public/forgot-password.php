<?php
// public/forgot-password.php
ob_start();
define('PAGE_TITLE', 'Reset Password - ProHandyman Business');
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/config/database.php';
require_once '../includes/functions/mail_functions.php';

if (isLoggedIn()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$error = '';
$success = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_otp'])) {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } else {
        try {
            // Check if email exists using PDO
            $stmt = $conn->prepare("SELECT id, first_name FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // Generate OTP
                $otp = sprintf("%06d", mt_rand(1, 999999));
                $expiry = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                // Save OTP to database using PDO
                $update = $conn->prepare("UPDATE users SET reset_otp = ?, otp_expiry = ? WHERE email = ?");
                $update->execute([$otp, $expiry, $email]);
                
                // Prepare email content
                $name = $user['first_name'] ?? 'User';
                $subject = "Password Reset OTP - " . SITE_NAME;
                
                // Create HTML email body
                $message = "
                <!DOCTYPE html>
                <html>
                <head>
                    <style>
                        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; line-height: 1.6; color: #1f2937; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background: linear-gradient(145deg, #2563eb, #1d4ed8); color: white; padding: 30px; text-align: center; border-radius: 16px 16px 0 0; }
                        .header h2 { margin: 0; font-size: 24px; font-weight: 600; }
                        .content { background: #ffffff; padding: 40px; border: 1px solid #e5e7eb; border-radius: 0 0 16px 16px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1); }
                        .otp-code { font-size: 48px; font-weight: 700; color: #2563eb; text-align: center; padding: 20px; background: #f0f5ff; border-radius: 12px; margin: 20px 0; letter-spacing: 8px; font-family: monospace; }
                        .footer { text-align: center; margin-top: 30px; color: #6b7280; font-size: 14px; }
                        .warning { background: #fef2f2; border: 1px solid #fee2e2; color: #991b1b; padding: 20px; border-radius: 12px; margin: 20px 0; }
                        .warning ul { margin: 10px 0 0 0; padding-left: 20px; }
                        .button { display: inline-block; background: linear-gradient(145deg, #2563eb, #1d4ed8); color: white; text-decoration: none; padding: 12px 30px; border-radius: 50px; font-weight: 500; margin: 20px 0; }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>🔐 Password Reset Request</h2>
                        </div>
                        <div class='content'>
                            <p style='font-size: 18px; margin-bottom: 20px;'>Hello " . htmlspecialchars($name) . ",</p>
                            <p style='color: #4b5563;'>We received a request to reset your password for your <strong>" . SITE_NAME . "</strong> account. Use the following OTP code to proceed:</p>
                            
                            <div class='otp-code'>" . $otp . "</div>
                            
                            <div style='text-align: center; margin: 30px 0;'>
                                <a href='" . SITE_URL . "verify-otp.php' class='button'>Verify OTP</a>
                            </div>
                            
                            <div class='warning'>
                                <strong>⚠️ Security Notice:</strong>
                                <ul>
                                    <li>This code will expire in 15 minutes</li>
                                    <li>Never share this code with anyone</li>
                                    <li>If you didn't request this, please ignore this email</li>
                                </ul>
                            </div>
                            
                            <p style='color: #4b5563; border-top: 1px solid #e5e7eb; padding-top: 20px; margin-top: 20px;'>
                                If you're having trouble, please contact our support team at <a href='mailto:support@" . $_SERVER['HTTP_HOST'] . "' style='color: #2563eb; text-decoration: none;'>support@" . $_SERVER['HTTP_HOST'] . "</a>
                            </p>
                            
                            <p style='color: #4b5563;'>Best regards,<br><strong>" . SITE_NAME . " Team</strong></p>
                        </div>
                        <div class='footer'>
                            <p>&copy; " . date('Y') . " " . SITE_NAME . ". All rights reserved.</p>
                            <p style='margin-top: 10px; font-size: 12px;'>This is an automated message, please do not reply to this email.</p>
                        </div>
                    </div>
                </body>
                </html>
                ";
                
                // Send email using your working PHPMailer function
                $mail_result = sendMailPHPMailer($email, $subject, $message);
                
                if ($mail_result['success']) {
                    $_SESSION['reset_email'] = $email;
                    $_SESSION['reset_otp'] = $otp;
                    $_SESSION['reset_otp_expiry'] = time() + 900; // 15 minutes
                    
                    header('Location: verify-otp.php');
                    exit();
                } else {
                    // If email fails, log error and show message
                    error_log("Failed to send password reset email: " . ($mail_result['debug_message'] ?? 'Unknown error'));
                    
                    // For development, still allow access with OTP displayed
                    if (MAIL_DEV_MODE) {
                        $_SESSION['reset_email'] = $email;
                        $_SESSION['reset_otp'] = $otp;
                        $_SESSION['reset_otp_expiry'] = time() + 900;
                        $success = "🔧 Development Mode - Your OTP is: <strong>$otp</strong><br>
                                   <a href='verify-otp.php' class='btn btn-primary mt-3'>Click here to verify</a>";
                    } else {
                        $error = 'Failed to send email. Please try again.';
                    }
                }
            } else {
                $error = 'Email address not found in our records';
            }
        } catch (PDOException $e) {
            $error = 'Database error. Please try again.';
            error_log("Password reset error: " . $e->getMessage());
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
    --gradient-success: linear-gradient(145deg, #22c55e, #16a34a);
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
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

.reset-container {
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
    backdrop-filter: blur(10px);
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
    width: 80px;
    height: 80px;
    background: var(--gradient-primary);
    border-radius: var(--radius-2xl);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1.5rem;
    box-shadow: var(--shadow-lg);
    position: relative;
    transform: rotate(-5deg);
    transition: transform 0.3s ease;
}

.brand-mark:hover {
    transform: rotate(0deg);
}

.brand-mark i {
    font-size: 2.5rem;
    color: white;
    filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
}

.brand-mark::after {
    content: '';
    position: absolute;
    top: -2px;
    left: -2px;
    right: -2px;
    bottom: -2px;
    background: var(--gradient-primary);
    border-radius: calc(var(--radius-2xl) + 2px);
    opacity: 0.3;
    z-index: -1;
}

.business-header h1 {
    font-size: 2.2rem;
    font-weight: 700;
    color: #1f2937; /* Dark gray solid color */
    margin-bottom: 0.75rem;
    letter-spacing: -0.02em;
}

.business-header .subtitle {
    color: var(--neutral-600);
    font-size: 1rem;
    font-weight: 500;
    max-width: 320px;
    margin: 0 auto;
}

.alert {
    padding: 1.25rem 1.5rem;
    border-radius: var(--radius-xl);
    margin-bottom: 2rem;
    display: flex;
    align-items: flex-start;
    gap: 1rem;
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
    font-size: 1.5rem;
    flex-shrink: 0;
}

.alert-error i { color: var(--error-600); }
.alert-success i { color: var(--success-600); }

.alert-content {
    flex: 1;
}

.alert-title {
    font-weight: 700;
    font-size: 1rem;
    margin-bottom: 0.25rem;
}

.alert-error .alert-title { color: var(--error-700); }
.alert-success .alert-title { color: var(--success-700); }

.alert-text {
    color: var(--neutral-600);
    font-size: 0.95rem;
    line-height: 1.5;
}

.alert-text strong {
    font-size: 1.2rem;
    letter-spacing: 0.1em;
    color: var(--primary-700);
    background: white;
    padding: 0.25rem 1rem;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-sm);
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

.form-group {
    margin-bottom: 2rem;
}

.form-label {
    display: block;
    color: var(--neutral-700);
    font-weight: 600;
    font-size: 0.95rem;
    margin-bottom: 0.75rem;
    letter-spacing: 0.02em;
}

.input-wrapper {
    position: relative;
}

.input-icon {
    position: absolute;
    left: 1.25rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--neutral-400);
    font-size: 1.2rem;
    transition: color 0.3s ease;
    z-index: 1;
}

.form-control {
    width: 100%;
    padding: 1.25rem 1.25rem 1.25rem 3.5rem;
    border: 2px solid var(--neutral-200);
    border-radius: var(--radius-xl);
    font-size: 1rem;
    font-weight: 500;
    color: var(--neutral-900);
    background: var(--neutral-50);
    transition: all 0.3s ease;
    font-family: 'Inter', sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: var(--primary-500);
    background: white;
    box-shadow: 0 0 0 4px var(--primary-100);
}

.form-control:focus + .input-icon {
    color: var(--primary-600);
}

.form-control::placeholder {
    color: var(--neutral-400);
    font-weight: 400;
}

.form-hint {
    margin-top: 0.75rem;
    color: var(--neutral-500);
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-hint i {
    color: var(--primary-500);
    font-size: 0.9rem;
}

.btn-submit {
    width: 100%;
    padding: 1.25rem;
    background: var(--gradient-primary);
    color: white;
    border: none;
    border-radius: var(--radius-full);
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    box-shadow: var(--shadow-lg);
    position: relative;
    overflow: hidden;
}

.btn-submit::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: left 0.5s ease;
}

.btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-submit:hover::before {
    left: 100%;
}

.btn-submit:active {
    transform: translateY(0);
}

.btn-submit i {
    font-size: 1.2rem;
    transition: transform 0.3s ease;
}

.btn-submit:hover i {
    transform: translateX(5px);
}

.btn-submit.loading {
    opacity: 0.8;
    cursor: not-allowed;
    background: linear-gradient(145deg, #4b5563, #374151);
}

.btn-submit.loading i {
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.security-badge {
    margin: 2rem 0 1.5rem;
    padding: 1.25rem;
    background: var(--neutral-50);
    border-radius: var(--radius-xl);
    border: 1px solid var(--neutral-200);
    display: flex;
    align-items: center;
    gap: 1rem;
}

.security-icon {
    width: 48px;
    height: 48px;
    background: var(--primary-100);
    border-radius: var(--radius-lg);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.security-icon i {
    font-size: 1.5rem;
    color: var(--primary-700);
}

.security-content {
    flex: 1;
}

.security-title {
    font-weight: 700;
    color: var(--neutral-800);
    margin-bottom: 0.25rem;
    font-size: 0.95rem;
}

.security-text {
    color: var(--neutral-600);
    font-size: 0.85rem;
    line-height: 1.5;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--neutral-600);
    text-decoration: none;
    font-weight: 500;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    padding: 0.75rem 1.5rem;
    border-radius: var(--radius-full);
    background: var(--neutral-50);
    border: 1px solid var(--neutral-200);
}

.back-link:hover {
    color: var(--primary-700);
    background: white;
    border-color: var(--primary-300);
    transform: translateX(-5px);
}

.back-link i {
    font-size: 0.9rem;
    transition: transform 0.3s ease;
}

.back-link:hover i {
    transform: translateX(-3px);
}

.testing-badge {
    margin-top: 1.5rem;
    padding: 1rem 1.25rem;
    background: linear-gradient(145deg, #fef3c7, #fde68a);
    border-radius: var(--radius-xl);
    border: 1px solid #fcd34d;
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
}

.testing-badge i {
    color: #d97706;
    font-size: 1.25rem;
    flex-shrink: 0;
}

.testing-badge p {
    color: #92400e;
    font-size: 0.9rem;
    line-height: 1.5;
    margin: 0;
}

@media (max-width: 640px) {
    .premium-card {
        padding: 2rem 1.5rem;
    }

    .business-header h1 {
        font-size: 1.8rem;
    }

    .brand-mark {
        width: 70px;
        height: 70px;
    }

    .brand-mark i {
        font-size: 2rem;
    }

    .security-badge {
        flex-direction: column;
        text-align: center;
        padding: 1.5rem;
    }

    .security-icon {
        margin: 0 auto;
    }
}

@media (max-width: 480px) {
    .premium-card {
        padding: 1.5rem 1.25rem;
    }

    .form-control {
        padding: 1rem 1rem 1rem 3rem;
    }

    .input-icon {
        left: 1rem;
    }
}
</style>

<div class="main-content">
    <div class="reset-container">
        <div class="premium-card">
            <!-- Business Badge -->
            <div class="business-badge">
                <i class="fas fa-shield-alt"></i>
                <span>Secure Reset</span>
            </div>

            <!-- Header -->
            <div class="business-header">
                <div class="brand-mark">
                    <i class="fas fa-lock"></i>
                </div>
                <h1>Forgot Password?</h1>
                <p class="subtitle">No worries, we'll send you reset instructions</p>
            </div>

            <!-- Error Display -->
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Reset failed</div>
                        <div class="alert-text"><?php echo htmlspecialchars($error); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Success Message -->
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Development Mode</div>
                        <div class="alert-text"><?php echo $success; ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Reset Form -->
            <form method="POST" action="" id="resetForm">
                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-wrapper">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" 
                               class="form-control" 
                               id="email" 
                               name="email" 
                               value="<?php echo htmlspecialchars($email); ?>" 
                               placeholder="Enter your email address"
                               required>
                    </div>
                    <div class="form-hint">
                        <i class="fas fa-info-circle"></i>
                        <span>We'll send a 6-digit verification code to this email</span>
                    </div>
                </div>

                <!-- Security Badge -->
                <div class="security-badge">
                    <div class="security-icon">
                        <i class="fas fa-shield-halved"></i>
                    </div>
                    <div class="security-content">
                        <div class="security-title">Secure & Encrypted</div>
                        <div class="security-text">Your information is protected with 256-bit encryption. We'll never share your email.</div>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" name="send_otp" class="btn-submit" id="submitBtn">
                    <span>Send Reset Instructions</span>
                    <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <!-- Testing Badge (only shows in dev mode) -->
            <?php if (MAIL_DEV_MODE && !$success && !$error): ?>
            <div class="testing-badge">
                <i class="fas fa-flask"></i>
                <p>
                    <strong>Development Mode:</strong> No emails will be sent. The OTP will be displayed on the next screen for testing purposes.
                </p>
            </div>
            <?php endif; ?>

            <!-- Back Link -->
            <div class="text-center mt-4">
                <a href="<?php echo SITE_URL; ?>login.php" class="back-link">
                    <i class="fas fa-arrow-left"></i>
                    <span>Back to Login</span>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('resetForm');
    const submitBtn = document.getElementById('submitBtn');
    const emailInput = document.getElementById('email');
    
    // Email validation
    emailInput.addEventListener('input', function() {
        if (this.validity.valid) {
            this.style.borderColor = '#22c55e';
        } else {
            this.style.borderColor = '#e5e7eb';
        }
    });
    
    // Form submission
    form.addEventListener('submit', function(e) {
        const email = emailInput.value.trim();
        
        if (!email) {
            e.preventDefault();
            showError('Please enter your email address');
            return;
        }
        
        if (!isValidEmail(email)) {
            e.preventDefault();
            showError('Please enter a valid email address');
            return;
        }
        
        // Show loading state
        submitBtn.classList.add('loading');
        submitBtn.innerHTML = '<span>Sending...</span> <i class="fas fa-spinner fa-spin"></i>';
    });
    
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }
    
    function showError(message) {
        // Remove existing error
        const existingError = document.querySelector('.alert-error');
        if (existingError) {
            existingError.remove();
        }
        
        // Create new error
        const error = document.createElement('div');
        error.className = 'alert alert-error';
        error.innerHTML = `
            <i class="fas fa-exclamation-circle"></i>
            <div class="alert-content">
                <div class="alert-title">Invalid Input</div>
                <div class="alert-text">${message}</div>
            </div>
        `;
        
        // Insert after header
        const header = document.querySelector('.business-header');
        header.insertAdjacentElement('afterend', error);
        
        // Auto remove after 3 seconds
        setTimeout(() => {
            error.style.animation = 'alertSlide 0.3s ease reverse';
            setTimeout(() => error.remove(), 300);
        }, 3000);
    }
    
    // Keyboard shortcut (Ctrl+Enter to submit)
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 'Enter') {
            e.preventDefault();
            form.dispatchEvent(new Event('submit'));
        }
    });
    
    // Focus email input
    emailInput.focus();
});
</script>

<?php require_once '../includes/components/footer.php'; ob_end_flush(); ?>