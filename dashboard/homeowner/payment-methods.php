<?php
/**
 * HOMEOWNER DASHBOARD - PAYMENT METHODS
 * Manage saved payment methods
 * Phase 2 - Handyman Platform
 */

require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/components/dashboard-header.php';

// Check user type
if ($_SESSION['user_type'] !== 'homeowner') {
    header('Location: /dashboard.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Create payment_methods table if not exists
try {
    global $pdo;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_methods (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            method_type ENUM('card', 'bank', 'paypal') NOT NULL,
            card_last_four VARCHAR(4),
            card_brand VARCHAR(50),
            card_expiry_month INT,
            card_expiry_year INT,
            bank_name VARCHAR(100),
            account_last_four VARCHAR(4),
            paypal_email VARCHAR(100),
            is_default BOOLEAN DEFAULT FALSE,
            billing_address TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_default (user_id, is_default)
        )
    ");
} catch (PDOException $e) {
    // Table might already exist
}

/**
 * Get user payment methods
 */
function getPaymentMethods($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM payment_methods 
            WHERE user_id = ? 
            ORDER BY is_default DESC, created_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get payment methods error: " . $e->getMessage());
        return [];
    }
}

$payment_methods = getPaymentMethods($user_id);
?>

<div class="container-fluid py-4">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-lg-3">
            <div class="card shadow-sm mb-4">
                <div class="card-body text-center">
                    <i class="fas fa-credit-card fa-3x text-primary mb-3"></i>
                    <h5>Payment Methods</h5>
                    <p class="text-muted"><?php echo count($payment_methods); ?> saved</p>
                </div>
            </div>
            
            <!-- Navigation -->
            <div class="list-group shadow-sm">
                <a href="/dashboard/homeowner/dashboard.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                </a>
                <a href="/dashboard/homeowner/profile.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-user me-2"></i>My Profile
                </a>
                <a href="/dashboard/homeowner/saved-handymen.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-heart me-2"></i>Saved Handymen
                </a>
                <a href="/dashboard/homeowner/payment-methods.php" class="list-group-item list-group-item-action active">
                    <i class="fas fa-credit-card me-2"></i>Payment Methods
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-9">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Add Payment Method -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add Payment Method</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="card h-100 border-0 bg-light">
                                <div class="card-body text-center">
                                    <i class="fas fa-credit-card fa-3x text-primary mb-3"></i>
                                    <h6>Credit / Debit Card</h6>
                                    <p class="small text-muted">Visa, Mastercard, American Express</p>
                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                            data-bs-toggle="modal" data-bs-target="#addCardModal">
                                        Add Card
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <div class="card h-100 border-0 bg-light">
                                <div class="card-body text-center">
                                    <i class="fas fa-university fa-3x text-primary mb-3"></i>
                                    <h6>Bank Account</h6>
                                    <p class="small text-muted">Direct transfer from bank</p>
                                    <button type="button" class="btn btn-sm btn-outline-primary" disabled>
                                        Coming Soon
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <div class="card h-100 border-0 bg-light">
                                <div class="card-body text-center">
                                    <i class="fab fa-paypal fa-3x text-primary mb-3"></i>
                                    <h6>PayPal</h6>
                                    <p class="small text-muted">Fast and secure payments</p>
                                    <button type="button" class="btn btn-sm btn-outline-primary" disabled>
                                        Coming Soon
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Saved Payment Methods -->
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-credit-card me-2"></i>Saved Payment Methods</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($payment_methods)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-credit-card fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No payment methods saved yet</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach ($payment_methods as $method): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center">
                                            <?php if ($method['method_type'] === 'card'): ?>
                                                <i class="fab fa-cc-<?php echo strtolower($method['card_brand']); ?> fa-2x me-3"></i>
                                                <div>
                                                    <strong><?php echo ucfirst($method['card_brand']); ?> ending in <?php echo $method['card_last_four']; ?></strong>
                                                    <br>
                                                    <small class="text-muted">
                                                        Expires <?php echo str_pad($method['card_expiry_month'], 2, '0', STR_PAD_LEFT); ?>/<?php echo $method['card_expiry_year']; ?>
                                                    </small>
                                                </div>
                                            <?php elseif ($method['method_type'] === 'bank'): ?>
                                                <i class="fas fa-university fa-2x me-3"></i>
                                                <div>
                                                    <strong><?php echo $method['bank_name']; ?> account ending in <?php echo $method['account_last_four']; ?></strong>
                                                </div>
                                            <?php else: ?>
                                                <i class="fab fa-paypal fa-2x me-3"></i>
                                                <div>
                                                    <strong>PayPal</strong>
                                                    <br>
                                                    <small class="text-muted"><?php echo $method['paypal_email']; ?></small>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($method['is_default']): ?>
                                                <span class="badge bg-success ms-3">Default</span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div>
                                            <button class="btn btn-sm btn-outline-secondary me-2" 
                                                    onclick="alert('Edit feature coming soon')">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger" 
                                                    onclick="alert('Delete feature coming soon')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Card Modal -->
<div class="modal fade" id="addCardModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Credit / Debit Card</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <img src="https://cdn.jsdelivr.net/npm/payment-icons@1.0.0/min/flat/visa.svg" height="30" class="me-2">
                    <img src="https://cdn.jsdelivr.net/npm/payment-icons@1.0.0/min/flat/mastercard.svg" height="30" class="me-2">
                    <img src="https://cdn.jsdelivr.net/npm/payment-icons@1.0.0/min/flat/amex.svg" height="30">
                </div>
                
                <form id="cardForm" onsubmit="event.preventDefault(); alert('Payment processing coming soon!');">
                    <div class="mb-3">
                        <label for="card_number" class="form-label">Card Number</label>
                        <input type="text" class="form-control" id="card_number" 
                               placeholder="1234 5678 9012 3456" maxlength="19">
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="expiry" class="form-label">Expiry Date</label>
                            <input type="text" class="form-control" id="expiry" placeholder="MM/YY" maxlength="5">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="cvv" class="form-label">CVV</label>
                            <input type="text" class="form-control" id="cvv" placeholder="123" maxlength="4">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="card_name" class="form-label">Name on Card</label>
                        <input type="text" class="form-control" id="card_name" placeholder="John Doe">
                    </div>
                    
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="set_default">
                        <label class="form-check-label" for="set_default">Set as default payment method</label>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-lock me-2"></i>
                        Your payment information is secure and encrypted
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="cardForm" class="btn btn-primary" disabled>
                    <i class="fas fa-lock me-2"></i>Add Card (Coming Soon)
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Simple card number formatting
document.getElementById('card_number').addEventListener('input', function(e) {
    var value = e.target.value.replace(/\D/g, '');
    var formatted = value.replace(/(\d{4})(?=\d)/g, '$1 ');
    e.target.value = formatted.substring(0, 19);
});

// Expiry date formatting
document.getElementById('expiry').addEventListener('input', function(e) {
    var value = e.target.value.replace(/\D/g, '');
    if (value.length >= 2) {
        value = value.substring(0, 2) + '/' + value.substring(2, 4);
    }
    e.target.value = value;
});
</script>

<?php include __DIR__ . '/../../includes/components/dashboard-footer.php'; ?>