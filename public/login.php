<?php
// public/login.php

// Start output buffering
ob_start();

// Define page title
define('PAGE_TITLE', 'Sign In - ProHandyman Business Platform');

// Include required files - ADD ERROR CHECKING
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/auth_functions.php';

// Check if Auth class exists
if (!class_exists('Auth')) {
    die('Error: Auth class not found. Please check your includes.');
}

// Redirect if already logged in
if (function_exists('isLoggedIn') && isLoggedIn()) {
    // Remove /public from SITE_URL if present
    $base_url = str_replace('/public', '', SITE_URL);
    
    if (function_exists('isAdmin') && isAdmin()) {
        header('Location: ' . $base_url . 'dashboard/admin/dashboard.php');
    } elseif (function_exists('isHandyman') && isHandyman()) {
        header('Location: ' . $base_url . 'dashboard/handyman/dashboard.php');
    } elseif (function_exists('isHomeowner') && isHomeowner()) {
        header('Location: ' . $base_url . 'dashboard/homeowner/dashboard.php');
    } else {
        header('Location: ' . $base_url . 'index.php');
    }
    exit();
}

$auth = new Auth();
$errors = [];
$formData = [];
$registration_success = isset($_GET['registered']) && $_GET['registered'] === 'success';
$verified_success = isset($_GET['verified']) && $_GET['verified'] === 'success';
$new_email = isset($_SESSION['newly_registered_email']) ? $_SESSION['newly_registered_email'] : '';
$redirect_url = isset($_GET['redirect']) ? $_GET['redirect'] : '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'email' => trim($_POST['email'] ?? ''),
        'password' => $_POST['password'] ?? ''
    ];
    
    if (method_exists($auth, 'login')) {
        $result = $auth->login($formData['email'], $formData['password']);
        
        if ($result['success']) {
            // Clear session data
            unset($_SESSION['newly_registered_email']);
            
            // Get base URL without /public
            $base_url = str_replace('/public', '', SITE_URL);
            
            // Check for custom redirect first
            if (!empty($redirect_url) && $redirect_url !== 'login.php') {
                $redirect_path = ltrim($redirect_url, '/');
                $redirect_path = str_replace('public/', '', $redirect_path);
                header('Location: ' . $base_url . $redirect_path);
            } else {
                // Redirect based on user type
                switch ($result['user_type']) {
                    case 'admin':
                        header('Location: ' . $base_url . 'dashboard/admin/dashboard.php');
                        break;
                    case 'handyman':
                        header('Location: ' . $base_url . 'dashboard/handyman/dashboard.php');
                        break;
                    case 'homeowner':
                        header('Location: ' . $base_url . 'dashboard/homeowner/dashboard.php');
                        break;
                    default:
                        header('Location: ' . $base_url . 'index.php');
                }
            }
            exit();
        } else {
            $errors = isset($result['errors']) ? $result['errors'] : ['Login failed'];
        }
    } else {
        $errors = ['Login method not found'];
    }
}

// Pre-fill email if redirected from registration
if (!empty($new_email) && empty($formData['email'])) {
    $formData['email'] = $new_email;
}

// Include header
if (file_exists(__DIR__ . '/../includes/components/header.php')) {
    require_once __DIR__ . '/../includes/components/header.php';
} else {
    // Simple header if component not found
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
        <title><?php echo PAGE_TITLE; ?></title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    </head>
    <body>
    <?php
}
?>

<!-- Custom CSS - Just the form, minimal and clean -->
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #2563eb;
    --primary-dark: #1d4ed8;
    --primary-light: #3b82f6;
    --primary-soft: rgba(37, 99, 235, 0.08);
    --secondary: #7c3aed;
    --secondary-dark: #6d28d9;
    --gray-900: #111827;
    --gray-800: #1f2937;
    --gray-700: #374151;
    --gray-600: #4b5563;
    --gray-500: #6b7280;
    --gray-400: #9ca3af;
    --gray-300: #d1d5db;
    --gray-200: #e5e7eb;
    --gray-100: #f3f4f6;
    --white: #ffffff;
    --shadow-xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
}

body {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    font-family: 'Inter', sans-serif;
}

/* Center the form perfectly */
.main-content {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
    min-height: 100vh;
}

/* Simple centered container */
.login-container {
    width: 100%;
    max-width: 480px;
    margin: 0 auto;
}

/* Premium Card */
.premium-card {
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(20px);
    border-radius: 32px;
    padding: 2.5rem;
    box-shadow: 0 50px 100px -20px rgba(0, 0, 0, 0.4);
    position: relative;
    overflow: hidden;
}

.premium-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #2563eb, #7c3aed);
}

/* Logo */
.card-logo {
    text-align: center;
    margin-bottom: 2rem;
}

.logo-icon {
    width: 70px;
    height: 70px;
    background: linear-gradient(135deg, #2563eb, #7c3aed);
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1.25rem;
    box-shadow: 0 20px 30px -10px rgba(37, 99, 235, 0.4);
}

.logo-icon i {
    font-size: 2rem;
    color: white;
}

.card-title {
    text-align: center;
    font-weight: 700;
    font-size: 1.75rem;
    color: var(--gray-800);
    margin-bottom: 0.25rem;
}

.card-subtitle {
    text-align: center;
    color: var(--gray-500);
    font-size: 0.95rem;
}

/* Alerts */
.alert-premium {
    border-radius: 16px;
    padding: 1rem 1.25rem;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 1rem;
}

.alert-premium.success {
    background: linear-gradient(145deg, #f0fdf4, #dcfce7);
    border-left: 4px solid #059669;
}

.alert-premium.error {
    background: linear-gradient(145deg, #fef2f2, #fee2e2);
    border-left: 4px solid #dc2626;
}

.alert-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
}

.alert-premium.success .alert-icon {
    background: #059669;
    color: white;
}

.alert-premium.error .alert-icon {
    background: #dc2626;
    color: white;
}

.alert-content {
    flex: 1;
}

.alert-title {
    font-weight: 700;
    font-size: 0.95rem;
    margin-bottom: 0.25rem;
}

.alert-premium.success .alert-title {
    color: #166534;
}

.alert-premium.error .alert-title {
    color: #991b1b;
}

.alert-message {
    font-size: 0.9rem;
    color: var(--gray-600);
    margin: 0;
}

.error-list {
    margin: 0.25rem 0 0;
    padding-left: 1.25rem;
    font-size: 0.9rem;
    color: var(--gray-600);
}

/* Form */
.form-group {
    margin-bottom: 1.5rem;
}

.form-label {
    font-weight: 600;
    font-size: 0.95rem;
    color: var(--gray-700);
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-label i {
    color: var(--primary);
    font-size: 0.95rem;
}

.input-wrapper {
    position: relative;
}

.input-icon {
    position: absolute;
    left: 1.25rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--gray-400);
    font-size: 1rem;
    z-index: 2;
}

.form-control {
    width: 100%;
    height: 54px;
    padding: 0 3rem;
    border: 2px solid var(--gray-200);
    border-radius: 16px;
    font-size: 0.95rem;
    font-weight: 500;
    transition: all 0.3s;
    background: white;
    color: var(--gray-900);
}

.form-control:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
    outline: none;
}

.form-control:focus + .input-icon {
    color: var(--primary);
}

.toggle-password {
    position: absolute;
    right: 1.25rem;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: var(--gray-400);
    cursor: pointer;
    padding: 0.5rem;
    font-size: 1rem;
    z-index: 2;
    border-radius: 8px;
}

.toggle-password:hover {
    color: var(--primary);
    background: var(--gray-100);
}

/* Options */
.form-options {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 1.5rem 0 2rem;
}

.checkbox-wrapper {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.checkbox-wrapper input[type="checkbox"] {
    width: 16px;
    height: 16px;
    border-radius: 4px;
    border: 2px solid var(--gray-300);
    cursor: pointer;
}

.checkbox-wrapper span {
    color: var(--gray-600);
    font-size: 0.95rem;
    font-weight: 500;
}

.forgot-link {
    color: var(--primary);
    text-decoration: none;
    font-size: 0.95rem;
    font-weight: 600;
}

.forgot-link:hover {
    text-decoration: underline;
}

/* Login Button */
.btn-login {
    width: 100%;
    height: 54px;
    background: linear-gradient(135deg, #2563eb, #7c3aed);
    border: none;
    border-radius: 16px;
    color: white;
    font-weight: 700;
    font-size: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    cursor: pointer;
    transition: all 0.3s;
    box-shadow: 0 10px 20px -5px rgba(37, 99, 235, 0.4);
}

.btn-login:hover {
    transform: translateY(-2px);
    box-shadow: 0 20px 30px -5px rgba(37, 99, 235, 0.5);
}

.btn-login.loading {
    pointer-events: none;
    opacity: 0.9;
}

.btn-login.loading i {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

/* Register Link */
.register-link {
    text-align: center;
    margin-top: 2rem;
    padding-top: 1.5rem;
    border-top: 2px solid var(--gray-100);
}

.register-link p {
    color: var(--gray-500);
    font-size: 0.95rem;
    font-weight: 500;
}

.register-link a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 700;
    margin-left: 0.25rem;
}

.register-link a:hover {
    text-decoration: underline;
}

/* Trust Badge */
.trust-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    margin-top: 1.5rem;
    padding: 0.75rem;
    background: linear-gradient(145deg, #f9fafb, #f3f4f6);
    border-radius: 40px;
    font-size: 0.85rem;
    color: var(--gray-600);
    border: 1px solid rgba(37, 99, 235, 0.1);
    flex-wrap: wrap;
}

/* Mobile Responsive */
@media (max-width: 480px) {
    .main-content {
        padding: 1rem;
    }
    
    .premium-card {
        padding: 1.75rem;
        border-radius: 28px;
    }
    
    .logo-icon {
        width: 60px;
        height: 60px;
        border-radius: 16px;
        margin-bottom: 1rem;
    }
    
    .logo-icon i {
        font-size: 1.75rem;
    }
    
    .card-title {
        font-size: 1.5rem;
    }
    
    .card-subtitle {
        font-size: 0.9rem;
    }
    
    .form-control {
        height: 50px;
        font-size: 0.9rem;
    }
    
    .btn-login {
        height: 50px;
    }
    
    .form-options {
        flex-direction: column;
        gap: 0.75rem;
        align-items: flex-start;
    }
    
    .trust-badge {
        flex-direction: column;
        text-align: center;
        gap: 0.5rem;
        border-radius: 24px;
    }
}

@media (max-width: 360px) {
    .premium-card {
        padding: 1.5rem;
    }
    
    .card-title {
        font-size: 1.35rem;
    }
    
    .form-control {
        height: 46px;
    }
    
    .btn-login {
        height: 46px;
    }
}
</style>

<!-- Main Content - Just the form -->
<div class="main-content">
    <div class="login-container">
        <div class="premium-card">
            <!-- Logo -->
            <div class="card-logo">
                <div class="logo-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <h1 class="card-title">Welcome Back</h1>
                <p class="card-subtitle">
                    Sign in to your ProHandyman account
                </p>
            </div>

            <!-- Success Alerts -->
            <?php if ($registration_success): ?>
                <div class="alert-premium success">
                    <div class="alert-icon">
                        <i class="fas fa-check"></i>
                    </div>
                    <div class="alert-content">
                        <div class="alert-title">Registration Complete</div>
                        <div class="alert-message">Your account has been created. Please sign in.</div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($verified_success): ?>
                <div class="alert-premium success">
                    <div class="alert-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="alert-content">
                        <div class="alert-title">Email Verified</div>
                        <div class="alert-message">Your email has been confirmed. You can now sign in.</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Error Alert -->
            <?php if (!empty($errors)): ?>
                <div class="alert-premium error">
                    <div class="alert-icon">
                        <i class="fas fa-exclamation"></i>
                    </div>
                    <div class="alert-content">
                        <div class="alert-title">Authentication Failed</div>
                        <?php if (count($errors) === 1): ?>
                            <div class="alert-message"><?php echo htmlspecialchars($errors[0]); ?></div>
                        <?php else: ?>
                            <ul class="error-list">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" action="" id="loginForm">
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect_url); ?>">

                <!-- Email Field -->
                <div class="form-group">
                    <label for="email" class="form-label">
                        <i class="fas fa-envelope"></i>
                        Email Address
                    </label>
                    <div class="input-wrapper">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" 
                               class="form-control" 
                               id="email" 
                               name="email" 
                               value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" 
                               placeholder="name@company.com"
                               required
                               autofocus>
                    </div>
                </div>

                <!-- Password Field -->
                <div class="form-group">
                    <label for="password" class="form-label">
                        <i class="fas fa-lock"></i>
                        Password
                    </label>
                    <div class="input-wrapper">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" 
                               class="form-control" 
                               id="password" 
                               name="password" 
                               placeholder="Enter your password"
                               required>
                        <button type="button" class="toggle-password" id="togglePasswordBtn" onclick="togglePasswordVisibility()">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <!-- Options -->
                <div class="form-options">
                    <label class="checkbox-wrapper">
                        <input type="checkbox" name="remember" id="remember">
                        <span>Keep me signed in</span>
                    </label>
                    <a href="<?php echo SITE_URL; ?>forgot-password.php" class="forgot-link">
                        Forgot password?
                    </a>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn-login" id="loginBtn">
                    <span>Sign In to Dashboard</span>
                    <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <!-- Register Link -->
            <div class="register-link">
                <p>
                    New to ProHandyman?
                    <a href="<?php echo SITE_URL; ?>register.php">Create an account</a>
                </p>
            </div>

            <!-- Trust Badge -->
            <div class="trust-badge">
                <i class="fas fa-shield-alt"></i>
                <span>256-bit SSL encrypted</span>
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </div>
</div>

<!-- Simple JavaScript -->
<script>
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('password');
    const toggleIcon = document.getElementById('toggleIcon');
    
    if (!passwordInput || !toggleIcon) return;
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        toggleIcon.classList.remove('fa-eye');
        toggleIcon.classList.add('fa-eye-slash');
    } else {
        passwordInput.type = 'password';
        toggleIcon.classList.remove('fa-eye-slash');
        toggleIcon.classList.add('fa-eye');
    }
    
    passwordInput.focus();
}

document.addEventListener('DOMContentLoaded', function() {
    // Toggle button backup
    const toggleBtn = document.getElementById('togglePasswordBtn');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            togglePasswordVisibility();
        });
    }

    // Form submission
    const loginForm = document.getElementById('loginForm');
    const loginBtn = document.getElementById('loginBtn');
    
    if (loginForm && loginBtn) {
        loginForm.addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
                return;
            }
            
            loginBtn.classList.add('loading');
            loginBtn.innerHTML = '<span>Authenticating...</span> <i class="fas fa-spinner"></i>';
        });
    }

    // Auto-dismiss alerts after 5 seconds
    setTimeout(() => {
        document.querySelectorAll('.alert-premium').forEach(alert => {
            alert.style.transition = 'opacity 0.5s ease';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 5000);
});
</script>

<?php
// Include footer
if (file_exists(__DIR__ . '/../includes/components/footer.php')) {
    require_once __DIR__ . '/../includes/components/footer.php';
} else {
    echo '</body></html>';
}
ob_end_flush();
?>