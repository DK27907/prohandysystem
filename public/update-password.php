<?php
// public/update-password.php
ob_start();
define('PAGE_TITLE', 'Update Password');
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/config/database.php';

// Check if user is authorized
if (!isset($_SESSION['reset_email']) || !isset($_SESSION['otp_verified'])) {
    header('Location: forgot-password.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $email = $_SESSION['reset_email'];
    
    // Validate password
    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = 'Password must contain at least one uppercase letter';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = 'Password must contain at least one lowercase letter';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = 'Password must contain at least one number';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } else {
        try {
            // Hash password and update using PDO
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $update = $conn->prepare("UPDATE users SET password = ?, reset_otp = NULL, otp_expiry = NULL, reset_token = NULL, token_expiry = NULL WHERE email = ?");
            $update->execute([$hashed_password, $email]);
            
            if ($update->rowCount() > 0) {
                // Clear session
                unset($_SESSION['reset_email']);
                unset($_SESSION['otp_verified']);
                
                $_SESSION['reset_success'] = true;
                header('Location: password-reset-success.php');
                exit();
            } else {
                $error = 'Failed to update password. User not found.';
            }
        } catch (PDOException $e) {
            $error = 'Database error. Please try again.';
            error_log("Password update error: " . $e->getMessage());
        }
    }
}

require_once '../includes/components/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="auth-container">
                <div class="text-center mb-5">
                    <h2 class="mb-3">Update Password</h2>
                    <p class="text-muted">Enter your new password</p>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="" id="passwordForm">
                    <div class="mb-4">
                        <label for="password" class="form-label">New Password *</label>
                        <div class="input-group">
                            <input type="password" class="form-control form-control-lg" 
                                   id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="form-text">
                            Password must be at least 8 characters with uppercase, lowercase, and numbers
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Confirm Password *</label>
                        <div class="input-group">
                            <input type="password" class="form-control form-control-lg" 
                                   id="confirm_password" name="confirm_password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Password strength meter -->
                    <div class="mb-4">
                        <div class="progress" style="height: 5px;">
                            <div id="password-strength" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <small class="text-muted">Weak</small>
                            <small class="text-muted">Strong</small>
                        </div>
                    </div>
                    
                    <div class="d-grid mb-4">
                        <button type="submit" class="btn btn-primary btn-lg py-3">
                            <i class="fas fa-key me-2"></i> Update Password
                        </button>
                    </div>
                    
                    <div class="text-center">
                        <a href="forgot-password.php" class="text-decoration-none">
                            <i class="fas fa-arrow-left me-2"></i> Back to Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword(fieldId) {
    const field = document.getElementById(fieldId);
    const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
    field.setAttribute('type', type);
}

// Password strength meter
document.getElementById('password').addEventListener('input', function() {
    const password = this.value;
    let strength = 0;
    
    if (password.length >= 8) strength += 25;
    if (password.match(/[A-Z]/)) strength += 25;
    if (password.match(/[a-z]/)) strength += 25;
    if (password.match(/[0-9]/)) strength += 25;
    
    const strengthBar = document.getElementById('password-strength');
    strengthBar.style.width = strength + '%';
    
    if (strength <= 25) {
        strengthBar.className = 'progress-bar bg-danger';
    } else if (strength <= 50) {
        strengthBar.className = 'progress-bar bg-warning';
    } else if (strength <= 75) {
        strengthBar.className = 'progress-bar bg-info';
    } else {
        strengthBar.className = 'progress-bar bg-success';
    }
});

// Password match validation
document.getElementById('confirm_password').addEventListener('input', function() {
    const password = document.getElementById('password').value;
    const confirm = this.value;
    
    if (password !== confirm) {
        this.setCustomValidity('Passwords do not match');
        this.classList.add('is-invalid');
    } else {
        this.setCustomValidity('');
        this.classList.remove('is-invalid');
        this.classList.add('is-valid');
    }
});

// Prevent form submission if passwords don't match
document.getElementById('passwordForm').addEventListener('submit', function(e) {
    const password = document.getElementById('password').value;
    const confirm = document.getElementById('confirm_password').value;
    
    if (password !== confirm) {
        e.preventDefault();
        alert('Passwords do not match!');
    }
});
</script>

<style>
.auth-container {
    background: white;
    border-radius: 20px;
    padding: 40px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
}

.form-control-lg {
    border-radius: 12px;
    border: 2px solid #e5e7eb;
    padding: 15px 20px;
    font-size: 1rem;
    transition: all 0.3s;
}

.form-control-lg:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
}

.input-group .btn-outline-secondary {
    border: 2px solid #e5e7eb;
    border-radius: 12px;
    padding: 0 20px;
}

.input-group .btn-outline-secondary:hover {
    background: #f3f4f6;
    border-color: #2563eb;
}

.progress {
    border-radius: 10px;
    background: #e5e7eb;
    overflow: hidden;
}

.progress-bar {
    transition: width 0.3s ease;
}

.is-valid {
    border-color: #10b981 !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%2310b981' d='M2.3 6.73L.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1z'/%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right 15px center;
    background-size: 20px;
    padding-right: 50px;
}

.is-invalid {
    border-color: #ef4444 !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23ef4444'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23ef4444' stroke='none'/%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right 15px center;
    background-size: 20px;
    padding-right: 50px;
}

.btn-primary {
    background: linear-gradient(145deg, #2563eb, #1d4ed8);
    border: none;
    border-radius: 12px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(37, 99, 235, 0.3);
}

.btn-primary:active {
    transform: translateY(0);
}

.form-text {
    color: #6b7280;
    font-size: 0.85rem;
    margin-top: 8px;
}

@media (max-width: 768px) {
    .auth-container {
        padding: 30px 20px;
    }
}
</style>

<?php require_once '../includes/components/footer.php'; ob_end_flush(); ?>