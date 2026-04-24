<?php
// dashboard/handyman/account-details.php
ob_start();
define('PAGE_TITLE', 'Account Details');

require_once '../../includes/config/constants.php';
require_once '../../includes/config/database.php';
require_once '../../includes/config/session.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        global $pdo;
        
        // Update account details
        $stmt = $pdo->prepare("
            UPDATE handyman_profiles 
            SET 
                bank_name = ?,
                account_number = ?,
                account_name = ?,
                mobile_money_provider = ?,
                mobile_number = ?,
                paypal_email = ?,
                updated_at = NOW()
            WHERE user_id = ?
        ");
        
        $stmt->execute([
            $_POST['bank_name'] ?? null,
            $_POST['account_number'] ?? null,
            $_POST['account_name'] ?? null,
            $_POST['mobile_money_provider'] ?? null,
            $_POST['mobile_number'] ?? null,
            $_POST['paypal_email'] ?? null,
            $user_id
        ]);
        
        $success_message = 'Account details updated successfully';
        
    } catch (PDOException $e) {
        error_log("Error updating account details: " . $e->getMessage());
        $error_message = 'Failed to update account details';
    }
}

// Get current account details
try {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT * FROM handyman_profiles 
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get user email
    $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error loading account details: " . $e->getMessage());
    $profile = [];
}

require_once '../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --danger: #ef4444;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
}

.account-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.page-header {
    background: var(--gradient);
    border-radius: 20px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
}

.info-box {
    background: #e0f2fe;
    border-left: 4px solid #0284c7;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.info-box i {
    color: #0284c7;
    margin-right: 10px;
}

.payment-method-section {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.section-title {
    font-size: 1.2rem;
    font-weight: 600;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #e5e7eb;
}

.section-title i {
    color: var(--primary);
    margin-right: 10px;
}

.form-group {
    margin-bottom: 20px;
}

.form-label {
    font-weight: 600;
    color: #374151;
    margin-bottom: 5px;
    display: block;
}

.form-control, .form-select {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e5e7eb;
    border-radius: 10px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    outline: none;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.btn-save {
    background: var(--gradient);
    color: white;
    border: none;
    padding: 15px 30px;
    border-radius: 10px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
    width: 100%;
    font-size: 1.1rem;
}

.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.alert {
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border-left: 4px solid #10b981;
}

.alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border-left: 4px solid #ef4444;
}

/* Responsive */
@media (max-width: 768px) {
    .account-wrapper { padding: 20px; }
}
</style>

<div class="account-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <h1 class="mb-0"><i class="fas fa-wallet me-3"></i>Payment Account Details</h1>
        <p class="mb-0 mt-2">Set up your payment accounts to receive money when jobs are completed</p>
    </div>

    <?php if ($success_message): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
        </div>
    <?php endif; ?>

    <!-- Info Box -->
    <div class="info-box">
        <i class="fas fa-info-circle"></i>
        <strong>How payments work:</strong> When a homeowner marks a job as completed, the money held in escrow will be sent to your account. Please provide accurate details below.
    </div>

    <form method="POST" id="accountForm">
        <!-- Mobile Money Section -->
        <div class="payment-method-section">
            <h3 class="section-title">
                <i class="fas fa-mobile-alt"></i>
                Mobile Money (Fastest Payout)
            </h3>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">Mobile Money Provider</label>
                        <select name="mobile_money_provider" class="form-select">
                            <option value="">Select Provider</option>
                            <option value="mpesa" <?php echo ($profile['mobile_money_provider'] ?? '') == 'mpesa' ? 'selected' : ''; ?>>M-PESA</option>
                            <option value="airtel" <?php echo ($profile['mobile_money_provider'] ?? '') == 'airtel' ? 'selected' : ''; ?>>Airtel Money</option>
                            <option value="tigo" <?php echo ($profile['mobile_money_provider'] ?? '') == 'tigo' ? 'selected' : ''; ?>>Tigo Pesa</option>
                            <option value="other" <?php echo ($profile['mobile_money_provider'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">Mobile Number</label>
                        <input type="tel" name="mobile_number" class="form-control" 
                               value="<?php echo htmlspecialchars($profile['mobile_number'] ?? ''); ?>"
                               placeholder="e.g., 0712345678">
                        <small class="text-muted">Include country code if applicable</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bank Account Section -->
        <div class="payment-method-section">
            <h3 class="section-title">
                <i class="fas fa-university"></i>
                Bank Account
            </h3>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">Bank Name</label>
                        <input type="text" name="bank_name" class="form-control" 
                               value="<?php echo htmlspecialchars($profile['bank_name'] ?? ''); ?>"
                               placeholder="e.g., Equity Bank">
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">Account Number</label>
                        <input type="text" name="account_number" class="form-control" 
                               value="<?php echo htmlspecialchars($profile['account_number'] ?? ''); ?>"
                               placeholder="Your account number">
                    </div>
                </div>
                
                <div class="col-md-12">
                    <div class="form-group">
                        <label class="form-label">Account Name</label>
                        <input type="text" name="account_name" class="form-control" 
                               value="<?php echo htmlspecialchars($profile['account_name'] ?? ''); ?>"
                               placeholder="Name on the account">
                    </div>
                </div>
            </div>
        </div>

        <!-- PayPal Section -->
        <div class="payment-method-section">
            <h3 class="section-title">
                <i class="fab fa-paypal"></i>
                PayPal
            </h3>
            
            <div class="form-group">
                <label class="form-label">PayPal Email</label>
                <input type="email" name="paypal_email" class="form-control" 
                       value="<?php echo htmlspecialchars($profile['paypal_email'] ?? ''); ?>"
                       placeholder="your-email@example.com">
                <small class="text-muted">The email associated with your PayPal account</small>
            </div>
        </div>

        <!-- Email Notice (from user account) -->
        <div class="payment-method-section">
            <h3 class="section-title">
                <i class="fas fa-envelope"></i>
                Account Email
            </h3>
            
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>
                Your registered email: <strong><?php echo htmlspecialchars($user['email'] ?? ''); ?></strong>
                <br><small>This email will be used for payment notifications</small>
            </div>
        </div>

        <button type="submit" class="btn-save">
            <i class="fas fa-save me-2"></i>Save Account Details
        </button>
    </form>
</div>

<script>
// Add confirmation before leaving if form is dirty
let formChanged = false;

document.getElementById('accountForm').addEventListener('input', function() {
    formChanged = true;
});

window.addEventListener('beforeunload', function(e) {
    if (formChanged) {
        e.preventDefault();
        e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
    }
});
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>