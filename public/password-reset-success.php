<?php
// public/password-reset-success.php
ob_start();
define('PAGE_TITLE', 'Password Reset Success');
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';

if (!isset($_SESSION['reset_success'])) {
    header('Location: login.php');
    exit();
}

// Clear the success flag
unset($_SESSION['reset_success']);

require_once '../includes/components/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="auth-container text-center">
                <div class="mb-4">
                    <div class="success-animation mb-4">
                        <i class="fas fa-check-circle text-success" style="font-size: 5rem;"></i>
                    </div>
                    
                    <h2 class="mb-3">Password Reset Successful!</h2>
                    <p class="text-muted mb-4">
                        Your password has been successfully updated. You can now login with your new password.
                    </p>
                    
                    <div class="d-grid gap-3">
                        <a href="login.php" class="btn btn-primary btn-lg py-3">
                            <i class="fas fa-sign-in-alt me-2"></i> Login Now
                        </a>
                        <a href="index.php" class="btn btn-outline-secondary btn-lg py-3">
                            <i class="fas fa-home me-2"></i> Go to Homepage
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.success-animation {
    animation: bounceIn 0.8s;
}

@keyframes bounceIn {
    0% {
        transform: scale(0.3);
        opacity: 0;
    }
    50% {
        transform: scale(1.05);
        opacity: 0.8;
    }
    70% {
        transform: scale(0.9);
        opacity: 0.9;
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>

<?php require_once '../includes/components/footer.php'; ob_end_flush(); ?>