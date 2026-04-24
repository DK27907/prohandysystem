<?php
// public/register.php

// Start output buffering
ob_start();

define('PAGE_TITLE', 'Create Account - ProHandyman');

// Include configuration
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/functions/auth_functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

// Check if auth functions exist before using them
$auth = function_exists('getAuthInstance') ? getAuthInstance() : null;
$errors = [];
$formData = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'email' => trim($_POST['email'] ?? ''),
        'password' => $_POST['password'] ?? '',
        'confirm_password' => $_POST['confirm_password'] ?? '',
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'user_type' => $_POST['user_type'] ?? 'homeowner',
        'phone' => trim($_POST['phone'] ?? ''),
        'terms' => isset($_POST['terms'])
    ];
    
    // Only attempt registration if auth exists
    if ($auth && method_exists($auth, 'register')) {
        $result = $auth->register($formData);
        
        if ($result['success']) {
            // Redirect to OTP verification page
            header('Location: ' . SITE_URL . 'verify-otp.php');
            exit();
        } else {
            $errors = $result['errors'] ?? ['Registration failed'];
        }
    } else {
        $errors[] = 'Authentication service unavailable';
    }
}

// Include header with error checking
if (file_exists('../includes/components/header.php')) {
    require_once '../includes/components/header.php';
} else {
    // Fallback header if file doesn't exist
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo defined('PAGE_TITLE') ? PAGE_TITLE : 'Register'; ?></title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    </head>
    <body>
    <?php
}
?>

<style>
/* Reset and Base Styles */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #2563eb;
    --primary-dark: #1d4ed8;
    --primary-light: #3b82f6;
    --primary-soft: #dbeafe;
    --secondary: #64748b;
    --success: #10b981;
    --danger: #ef4444;
    --warning: #f59e0b;
    --dark: #1e293b;
    --light: #f8fafc;
    --border: #e2e8f0;
    --text-primary: #0f172a;
    --text-secondary: #475569;
    --text-muted: #64748b;
    --gradient-1: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    --gradient-2: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 40px -12px rgba(37,99,235,0.25);
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 20px;
    --radius-xl: 30px;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: linear-gradient(145deg, #f1f5f9, #e2e8f0);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

/* Main Content Wrapper */
.main-content {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1rem;
    min-height: calc(100vh - 200px);
}

.register-container {
    width: 100%;
    max-width: 900px;
    margin: 0 auto;
}

/* Main Card */
.register-card {
    background: white;
    border-radius: var(--radius-xl);
    box-shadow: var(--shadow-xl);
    overflow: hidden;
    position: relative;
    animation: cardEntrance 0.5s ease-out;
    width: 100%;
}

@keyframes cardEntrance {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.register-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient-1);
    z-index: 1;
}

.card-header {
    padding: 2rem 2.5rem 1rem;
    text-align: center;
    background: white;
    position: relative;
}

/* Brand */
.brand {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem 1.5rem;
    background: var(--primary-soft);
    border-radius: 50px;
    margin-bottom: 1.5rem;
}

.brand i {
    font-size: 1.25rem;
    color: var(--primary);
}

.brand span {
    font-weight: 600;
    color: var(--primary-dark);
}

.card-header h1 {
    font-size: 2rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 0.5rem;
}

.card-header .subtitle {
    color: var(--text-secondary);
    font-size: 1rem;
}

/* Progress Steps */
.progress-steps {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 2rem;
    margin: 2rem 0 1.5rem;
    padding: 0 2.5rem;
    background: white;
}

.step-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    position: relative;
}

.step-item:not(:last-child)::after {
    content: '';
    position: absolute;
    left: 40px;
    right: -40px;
    top: 16px;
    height: 2px;
    background: var(--border);
}

.step-number {
    width: 32px;
    height: 32px;
    background: var(--border);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    color: var(--text-secondary);
    transition: all 0.3s ease;
    position: relative;
    z-index: 2;
}

.step-item.active .step-number {
    background: var(--gradient-1);
    color: white;
    box-shadow: 0 0 0 4px var(--primary-soft);
}

.step-item.completed .step-number {
    background: var(--success);
    color: white;
}

.step-label {
    font-size: 0.9rem;
    font-weight: 500;
    color: var(--text-secondary);
}

.step-item.active .step-label {
    color: var(--primary);
    font-weight: 600;
}

/* Alert Messages */
.alert {
    margin: 0 2.5rem 1.5rem;
    padding: 1rem 1.5rem;
    border-radius: var(--radius-md);
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    animation: slideIn 0.3s ease;
    background: white;
}

.alert-error {
    background: #fef2f2;
    border-left: 4px solid var(--danger);
}

.alert i {
    font-size: 1.25rem;
    color: var(--danger);
}

.alert-content {
    flex: 1;
}

.alert-title {
    font-weight: 600;
    color: #991b1b;
    margin-bottom: 0.25rem;
}

.alert-text {
    color: #b91c1c;
    font-size: 0.9rem;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(-10px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Form Container */
.form-container {
    padding: 0 2.5rem 2.5rem;
    background: white;
}

/* Form Row Layout */
.form-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.form-group label {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-group label i {
    color: var(--primary);
    font-size: 1rem;
}

.input-wrapper {
    position: relative;
    display: flex;
    align-items: center;
}

.input-wrapper input,
.input-wrapper select {
    width: 100%;
    padding: 0.85rem 3rem 0.85rem 1.25rem;
    border: 2px solid var(--border);
    border-radius: var(--radius-md);
    font-size: 0.95rem;
    transition: all 0.2s ease;
    background: white;
    font-family: inherit;
}

.input-wrapper input:focus,
.input-wrapper select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 4px var(--primary-soft);
}

.input-wrapper input.invalid {
    border-color: var(--danger);
}

.input-wrapper .toggle-password {
    position: absolute;
    right: 1rem;
    background: none;
    border: none;
    color: var(--text-muted);
    cursor: pointer;
    padding: 0.5rem;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10;
    font-size: 1.1rem;
}

.input-wrapper .toggle-password:hover {
    color: var(--primary);
    transform: scale(1.1);
}

.input-wrapper .toggle-password:focus {
    outline: none;
    color: var(--primary);
}

.input-wrapper .toggle-password:active {
    transform: scale(0.95);
}

/* Helper Text */
.helper-text {
    font-size: 0.8rem;
    color: var(--text-muted);
    margin-top: 0.25rem;
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.helper-text i {
    font-size: 0.8rem;
}

/* Account Type Selection */
.type-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1rem;
    margin-bottom: 2rem;
}

.type-card {
    position: relative;
}

.type-card input[type="radio"] {
    display: none;
}

.type-card label {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 1.5rem 1rem;
    background: var(--light);
    border: 2px solid var(--border);
    border-radius: var(--radius-lg);
    cursor: pointer;
    transition: all 0.2s ease;
}

.type-card input[type="radio"]:checked + label {
    border-color: var(--primary);
    background: linear-gradient(145deg, #f0f9ff, white);
    box-shadow: var(--shadow-md);
}

.type-card label i {
    font-size: 2rem;
    margin-bottom: 0.75rem;
    color: var(--primary);
    transition: transform 0.2s;
}

.type-card input[type="radio"]:checked + label i {
    transform: scale(1.1);
}

.type-card label span {
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 0.25rem;
}

.type-card label small {
    font-size: 0.8rem;
    color: var(--text-muted);
}

/* Password Strength */
.password-strength {
    margin-top: 0.5rem;
}

.strength-bar {
    height: 4px;
    background: var(--border);
    border-radius: 2px;
    overflow: hidden;
    margin-bottom: 0.25rem;
}

.strength-progress {
    height: 100%;
    width: 0;
    transition: all 0.3s ease;
}

.strength-progress.weak { 
    background: var(--danger); 
    width: 33.33%; 
}
.strength-progress.medium { 
    background: var(--warning); 
    width: 66.66%; 
}
.strength-progress.strong { 
    background: var(--success); 
    width: 100%; 
}

.strength-text {
    font-size: 0.8rem;
    color: var(--text-muted);
}

/* Password Match */
.match-indicator {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-top: 0.5rem;
    font-size: 0.85rem;
}

.match-indicator.match-success {
    color: var(--success);
}

.match-indicator.match-error {
    color: var(--danger);
}

/* Terms */
.terms-wrapper {
    margin: 2rem 0 1.5rem;
    padding: 1rem;
    background: var(--light);
    border-radius: var(--radius-md);
}

.checkbox-group {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
}

.checkbox-group input[type="checkbox"] {
    width: 1.2rem;
    height: 1.2rem;
    margin-top: 0.1rem;
    border: 2px solid var(--border);
    border-radius: 4px;
    cursor: pointer;
    accent-color: var(--primary);
}

.checkbox-group label {
    font-size: 0.95rem;
    color: var(--text-secondary);
    line-height: 1.5;
}

.checkbox-group a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
}

.checkbox-group a:hover {
    text-decoration: underline;
}

/* Submit Button */
.btn-submit {
    width: 100%;
    padding: 1rem;
    background: var(--gradient-1);
    color: white;
    border: none;
    border-radius: var(--radius-md);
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

.btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.btn-submit:active {
    transform: translateY(0);
}

.btn-submit::after {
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

.btn-submit:hover::after {
    width: 300px;
    height: 300px;
}

.btn-submit.loading {
    opacity: 0.8;
    cursor: not-allowed;
    background: var(--gradient-2);
}

.btn-submit.loading i:first-child {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

/* Divider */
.divider {
    margin: 2rem 0 1.5rem;
    position: relative;
    text-align: center;
}

.divider::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 0;
    right: 0;
    height: 1px;
    background: var(--border);
}

.divider span {
    position: relative;
    background: white;
    padding: 0 1rem;
    color: var(--text-muted);
    font-size: 0.9rem;
}

/* Social Login */
.social-login {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.social-btn {
    padding: 0.75rem;
    border: 2px solid var(--border);
    border-radius: var(--radius-md);
    background: white;
    color: var(--text-primary);
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
}

.social-btn:hover {
    border-color: var(--primary);
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
}

.social-btn.google:hover { color: #db4437; }
.social-btn.facebook:hover { color: #4267b2; }
.social-btn.apple:hover { color: #000; }

/* Login Link */
.login-link {
    text-align: center;
}

.login-link p {
    color: var(--text-secondary);
    font-size: 0.95rem;
}

.login-link a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
}

.login-link a:hover {
    text-decoration: underline;
}

/* Security Badge */
.security-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    margin-top: 2rem;
    padding: 1rem;
    background: var(--light);
    border-radius: 50px;
    font-size: 0.85rem;
    color: var(--text-secondary);
    border: 1px solid var(--border);
}

.security-badge i {
    color: var(--primary);
    font-size: 1.1rem;
}

/* Responsive */
@media (max-width: 768px) {
    .main-content {
        padding: 1rem;
    }
    
    .card-header,
    .form-container {
        padding-left: 1.5rem;
        padding-right: 1.5rem;
    }
    
    .progress-steps {
        padding: 0 1.5rem;
        gap: 1rem;
    }
    
    .step-label {
        display: none;
    }
    
    .step-item:not(:last-child)::after {
        left: 32px;
        right: -20px;
    }
    
    .form-row {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .type-grid {
        grid-template-columns: 1fr;
    }
    
    .social-login {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .main-content {
        padding: 0.5rem;
    }
    
    .card-header h1 {
        font-size: 1.75rem;
    }
    
    .brand {
        padding: 0.4rem 1rem;
    }
    
    .brand i {
        font-size: 1rem;
    }
    
    .brand span {
        font-size: 0.9rem;
    }
    
    .progress-steps {
        margin: 1.5rem 0;
    }
    
    .alert {
        margin: 0 1rem 1rem;
        padding: 0.75rem 1rem;
    }
    
    .checkbox-group {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
    }
    
    .security-badge {
        flex-direction: column;
        text-align: center;
        padding: 0.75rem;
    }
}

/* Ensure footer stays at bottom */
footer {
    margin-top: auto;
    width: 100%;
    background: white;
    border-top: 1px solid var(--border);
    padding: 1.5rem 0;
}
</style>

<div class="main-content">
    <div class="register-container">
        <div class="register-card">
            <!-- Header -->
            <div class="card-header">
                <div class="brand">
                    <i class="fas fa-tools"></i>
                    <span>ProHandyman</span>
                </div>
                <h1>Create your account</h1>
                <p class="subtitle">Join thousands of professionals and homeowners</p>
            </div>

            <!-- Progress Steps -->
            <div class="progress-steps">
                <div class="step-item active">
                    <div class="step-number">1</div>
                    <div class="step-label">Account</div>
                </div>
                <div class="step-item">
                    <div class="step-number">2</div>
                    <div class="step-label">Verify</div>
                </div>
                <div class="step-item">
                    <div class="step-number">3</div>
                    <div class="step-label">Complete</div>
                </div>
            </div>

            <!-- Error Display -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div class="alert-content">
                        <div class="alert-title">Please fix the following errors:</div>
                        <div class="alert-text">
                            <?php foreach ($errors as $error): ?>
                                • <?php echo htmlspecialchars($error); ?><br>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Form -->
            <div class="form-container">
                <form method="POST" action="" id="registrationForm" novalidate>
                    <!-- Account Type Selection -->
                    <div class="type-grid">
                        <div class="type-card">
                            <input type="radio" name="user_type" id="homeowner" value="homeowner" 
                                   <?php echo ($formData['user_type'] ?? 'homeowner') === 'homeowner' ? 'checked' : ''; ?>>
                            <label for="homeowner">
                                <i class="fas fa-home"></i>
                                <span>Homeowner</span>
                                <small>I need services</small>
                            </label>
                        </div>
                        <div class="type-card">
                            <input type="radio" name="user_type" id="handyman" value="handyman"
                                   <?php echo ($formData['user_type'] ?? '') === 'handyman' ? 'checked' : ''; ?>>
                            <label for="handyman">
                                <i class="fas fa-tools"></i>
                                <span>Handyman</span>
                                <small>I offer services</small>
                            </label>
                        </div>
                    </div>

                    <!-- Name Row -->
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> First Name *</label>
                            <div class="input-wrapper">
                                <input type="text" name="first_name" id="first_name" 
                                       value="<?php echo htmlspecialchars($formData['first_name'] ?? ''); ?>" 
                                       placeholder="John" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Last Name *</label>
                            <div class="input-wrapper">
                                <input type="text" name="last_name" id="last_name" 
                                       value="<?php echo htmlspecialchars($formData['last_name'] ?? ''); ?>" 
                                       placeholder="Doe" required>
                            </div>
                        </div>
                    </div>

                    <!-- Email -->
                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label><i class="fas fa-envelope"></i> Email Address *</label>
                        <div class="input-wrapper">
                            <input type="email" name="email" id="email" 
                                   value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" 
                                   placeholder="john.doe@example.com" required>
                        </div>
                        <span class="helper-text">
                            <i class="fas fa-shield-alt"></i>
                            We'll send a verification code to this email
                        </span>
                    </div>

                    <!-- Phone (Optional) -->
                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label><i class="fas fa-phone"></i> Phone Number (Optional)</label>
                        <div class="input-wrapper">
                            <input type="tel" name="phone" id="phone" 
                                   value="<?php echo htmlspecialchars($formData['phone'] ?? ''); ?>" 
                                   placeholder="(123) 456-7890">
                        </div>
                    </div>

                    <!-- Password Row -->
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-lock"></i> Password *</label>
                            <div class="input-wrapper">
                                <input type="password" name="password" id="password" 
                                       placeholder="Create a password" required minlength="8">
                                <button type="button" class="toggle-password" tabindex="-1" aria-label="Toggle password visibility" onclick="togglePasswordVisibility(this)">
                                    <i class="fas fa-eye" id="toggleIcon"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="strength-bar">
                                    <div class="strength-progress" id="strengthProgress"></div>
                                </div>
                                <span class="strength-text" id="strengthText">
                                    Minimum 8 characters
                                </span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-lock"></i> Confirm Password *</label>
                            <div class="input-wrapper">
                                <input type="password" name="confirm_password" id="confirm_password" 
                                       placeholder="Confirm password" required minlength="8">
                                <button type="button" class="toggle-password" tabindex="-1" aria-label="Toggle password visibility" onclick="togglePasswordVisibility(this)">
                                    <i class="fas fa-eye" id="toggleIcon"></i>
                                </button>
                            </div>
                            <div class="match-indicator" id="matchIndicator">
                                <i class="fas fa-info-circle"></i>
                                <span>Re-enter your password</span>
                            </div>
                        </div>
                    </div>

                    <!-- Terms -->
                    <div class="terms-wrapper">
                        <div class="checkbox-group">
                            <input type="checkbox" name="terms" id="terms" required>
                            <label for="terms">
                                I agree to the <a href="#">Terms of Service</a> and 
                                <a href="#">Privacy Policy</a>. I confirm I am at least 18 years old.
                            </label>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="btn-submit" id="submitBtn">
                        <i class="fas fa-user-plus"></i>
                        Create Account
                        <i class="fas fa-arrow-right"></i>
                    </button>

                    <!-- Divider -->
                    <div class="divider">
                     <!-- Login Link -->
                    <div class="login-link">
                        <p>Already have an account? <a href="<?php echo defined('SITE_URL') ? SITE_URL : ''; ?>login.php">Sign in</a></p>
                    </div>

                    <!-- Security Badge -->
                    <div class="security-badge">
                        <i class="fas fa-shield-alt"></i>
                        <span>256-bit SSL Encrypted • Secure Storage</span>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Global function for password toggle - this will work 100%
function togglePasswordVisibility(button) {
    console.log('Toggle password clicked'); // Debug log
    
    // Find the input in the same wrapper
    const wrapper = button.closest('.input-wrapper');
    if (!wrapper) {
        console.error('Wrapper not found');
        return;
    }
    
    const input = wrapper.querySelector('input');
    const icon = button.querySelector('i');
    
    if (!input || !icon) {
        console.error('Input or icon not found');
        return;
    }
    
    console.log('Current input type:', input.type); // Debug log
    
    // Toggle input type
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
        console.log('Changed to text');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
        console.log('Changed to password');
    }
    
    // Focus back on input
    input.focus();
}

document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded - registration form initialized');
    
    const form = document.getElementById('registrationForm');
    const password = document.getElementById('password');
    const confirm = document.getElementById('confirm_password');
    const submitBtn = document.getElementById('submitBtn');

    // Keep the event listener as backup
    document.querySelectorAll('.toggle-password').forEach(btn => {
        // Remove any existing listeners to avoid duplicates
        btn.removeEventListener('click', btn._handler);
        
        // Create new handler
        btn._handler = function(e) {
            e.preventDefault();
            e.stopPropagation();
            togglePasswordVisibility(this);
        };
        
        // Add the listener
        btn.addEventListener('click', btn._handler);
    });

    // Password strength checker
    function checkPasswordStrength() {
        const val = password.value;
        const progress = document.getElementById('strengthProgress');
        const text = document.getElementById('strengthText');
        
        if (!progress || !text) return;
        
        if (!val) {
            progress.className = 'strength-progress';
            text.textContent = 'Minimum 8 characters';
            return;
        }
        
        let strength = 0;
        if (val.length >= 8) strength++;
        if (/[a-z]/.test(val)) strength++;
        if (/[A-Z]/.test(val)) strength++;
        if (/[0-9]/.test(val)) strength++;
        if (/[^a-zA-Z0-9]/.test(val)) strength++;
        
        // Remove existing strength classes
        progress.className = 'strength-progress';
        
        if (strength <= 2) {
            progress.classList.add('weak');
            text.textContent = 'Weak password';
        } else if (strength <= 4) {
            progress.classList.add('medium');
            text.textContent = 'Medium password';
        } else {
            progress.classList.add('strong');
            text.textContent = 'Strong password';
        }
    }

    // Password match checker
    function checkPasswordMatch() {
        const indicator = document.getElementById('matchIndicator');
        if (!indicator) return;
        
        if (!confirm.value) {
            indicator.innerHTML = '<i class="fas fa-info-circle"></i> <span>Re-enter your password</span>';
            indicator.className = 'match-indicator';
        } else if (password.value === confirm.value) {
            indicator.innerHTML = '<i class="fas fa-check-circle"></i> <span>Passwords match</span>';
            indicator.className = 'match-indicator match-success';
        } else {
            indicator.innerHTML = '<i class="fas fa-exclamation-circle"></i> <span>Passwords do not match</span>';
            indicator.className = 'match-indicator match-error';
        }
    }

    if (password) {
        password.addEventListener('input', checkPasswordStrength);
        password.addEventListener('input', checkPasswordMatch);
    }
    
    if (confirm) {
        confirm.addEventListener('input', checkPasswordMatch);
    }

    // Form validation
    if (form) {
        form.addEventListener('submit', function(e) {
            const termsChecked = document.getElementById('terms')?.checked || false;
            
            // Custom validation
            let isValid = true;
            const requiredFields = form.querySelectorAll('[required]');
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.classList.add('invalid');
                } else {
                    field.classList.remove('invalid');
                }
            });
            
            // Check password match
            if (password && confirm && password.value !== confirm.value) {
                isValid = false;
            }
            
            // Check terms
            if (!termsChecked) {
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                
                // Remove any existing error alerts
                const existingAlert = document.querySelector('.alert-error');
                if (existingAlert) {
                    existingAlert.remove();
                }
                
                // Show error alert
                const alert = document.createElement('div');
                alert.className = 'alert alert-error';
                
                let errorMessages = '<i class="fas fa-exclamation-circle"></i><div class="alert-content"><div class="alert-title">Please check the form:</div><div class="alert-text">';
                
                if (!form.checkValidity()) {
                    errorMessages += '• All required fields must be filled<br>';
                }
                if (password && confirm && password.value !== confirm.value) {
                    errorMessages += '• Passwords must match<br>';
                }
                if (!termsChecked) {
                    errorMessages += '• You must agree to the Terms and Privacy Policy';
                }
                
                errorMessages += '</div></div>';
                alert.innerHTML = errorMessages;
                
                form.prepend(alert);
                
                // Scroll to error
                alert.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                // Auto remove after 5 seconds
                setTimeout(() => {
                    if (alert.parentNode) {
                        alert.remove();
                    }
                }, 5000);
            } else if (submitBtn) {
                // Show loading state
                submitBtn.classList.add('loading');
                submitBtn.innerHTML = '<i class="fas fa-spinner"></i> Creating Account...';
                submitBtn.disabled = true;
            }
        });
    }

    // Phone formatting
    const phone = document.getElementById('phone');
    if (phone) {
        phone.addEventListener('input', function(e) {
            let x = this.value.replace(/\D/g, '').match(/(\d{0,3})(\d{0,3})(\d{0,4})/);
            if (x) {
                this.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : '');
            }
        });
    }

    // Auto-focus first input
    const firstName = document.getElementById('first_name');
    if (firstName) {
        firstName.focus();
    }

    // Add smooth scroll behavior for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });
    
    // Remove invalid class on input
    document.querySelectorAll('input').forEach(input => {
        input.addEventListener('input', function() {
            this.classList.remove('invalid');
        });
    });
});
</script>

<?php
// Include footer with error checking
if (file_exists('../includes/components/footer.php')) {
    require_once '../includes/components/footer.php';
} else {
    echo '</body></html>';
}
ob_end_flush();
?>