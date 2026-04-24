<?php
// dashboard/homeowner/payment.php
ob_start();
define('PAGE_TITLE', 'Make Payment');

require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/payment_functions.php';
require_once '../../includes/functions/notification_functions.php';
require_once '../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : 0;

if (!$booking_id) {
    header('Location: ' . url('dashboard/homeowner/bookings.php'));
    exit();
}

// Get booking details
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT b.*, 
               u.first_name as handyman_first_name,
               u.last_name as handyman_last_name,
               u.avatar as handyman_avatar,
               j.title as job_title
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.id = ? AND b.homeowner_id = ? AND b.status = 'completed'
    ");
    $stmt->execute([$booking_id, $user_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$booking) {
        $_SESSION['error_message'] = 'Booking not found or not eligible for payment';
        header('Location: ' . url('dashboard/homeowner/bookings.php'));
        exit();
    }
    
    // Check if already paid
    if ($booking['payment_status'] === 'paid') {
        $_SESSION['error_message'] = 'This booking has already been paid';
        header('Location: ' . url('dashboard/homeowner/bookings.php'));
        exit();
    }
    
    // Get saved payment methods
    $payment_methods = getUserPaymentMethods($user_id);
    
} catch (PDOException $e) {
    error_log("Error loading payment page: " . $e->getMessage());
    header('Location: ' . url('dashboard/homeowner/bookings.php'));
    exit();
}

// Calculate amounts
$total_amount = $booking['total_amount'] ?? ($booking['proposed_rate'] * $booking['duration_hours']);
$platform_fee = round($total_amount * PLATFORM_COMMISSION_RATE, 2);
$handyman_amount = $total_amount - $platform_fee;

require_once '../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --dark: #1f2937;
    --light: #f9fafb;
    --gray: #6b7280;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
}

.payment-wrapper {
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

.payment-container {
    display: grid;
    grid-template-columns: 1fr 1.5fr;
    gap: 30px;
}

/* Summary Card */
.summary-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    height: fit-content;
}

.handyman-info {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px;
    background: var(--light);
    border-radius: 15px;
    margin-bottom: 20px;
}

.handyman-avatar {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid var(--primary);
}

.booking-details {
    margin-bottom: 20px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px dashed #e2e8f0;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    color: var(--gray);
    font-weight: 500;
}

.detail-value {
    font-weight: 600;
    color: var(--dark);
}

.price-breakdown {
    background: var(--light);
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
}

.price-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
}

.price-row.total {
    border-top: 2px solid #e2e8f0;
    margin-top: 10px;
    padding-top: 15px;
    font-weight: 700;
    font-size: 1.2rem;
    color: var(--primary);
}

.fee-note {
    font-size: 0.85rem;
    color: var(--gray);
    margin-top: 10px;
    text-align: center;
}

/* Payment Form */
.payment-card {
    background: white;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.payment-methods {
    display: flex;
    gap: 15px;
    margin-bottom: 25px;
}

.payment-method {
    flex: 1;
    text-align: center;
    padding: 20px;
    border: 2px solid #e2e8f0;
    border-radius: 15px;
    cursor: pointer;
    transition: all 0.3s;
}

.payment-method:hover {
    border-color: var(--primary);
    transform: translateY(-2px);
}

.payment-method.active {
    border-color: var(--primary);
    background: rgba(102,126,234,0.05);
}

.payment-method i {
    font-size: 2rem;
    color: var(--primary);
    margin-bottom: 10px;
}

.payment-method span {
    display: block;
    font-weight: 600;
}

.saved-cards {
    margin-bottom: 25px;
}

.saved-card-item {
    display: flex;
    align-items: center;
    padding: 15px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    margin-bottom: 10px;
    cursor: pointer;
    transition: all 0.3s;
}

.saved-card-item:hover {
    border-color: var(--primary);
}

.saved-card-item.selected {
    border-color: var(--primary);
    background: rgba(102,126,234,0.05);
}

.saved-card-item input[type="radio"] {
    margin-right: 15px;
}

.card-details {
    flex: 1;
}

.card-brand {
    font-weight: 600;
    margin-bottom: 5px;
}

.card-number {
    color: var(--gray);
    font-size: 0.9rem;
}

.card-expiry {
    color: var(--gray);
    font-size: 0.9rem;
}

.new-card-form {
    margin-top: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: var(--dark);
}

.form-control {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    transition: all 0.3s;
}

.form-control:focus {
    border-color: var(--primary);
    outline: none;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.btn-pay {
    width: 100%;
    padding: 15px;
    background: var(--gradient);
    color: white;
    border: none;
    border-radius: 12px;
    font-weight: 600;
    font-size: 1.1rem;
    cursor: pointer;
    transition: all 0.3s;
    margin-top: 20px;
}

.btn-pay:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.secure-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 20px;
    margin-top: 20px;
    padding: 15px;
    background: var(--light);
    border-radius: 10px;
    color: var(--gray);
}

.secure-badge i {
    color: var(--success);
}

/* Loading overlay */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.loading-spinner {
    width: 60px;
    height: 60px;
    border: 5px solid #f3f3f3;
    border-top: 5px solid var(--primary);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Responsive */
@media (max-width: 768px) {
    .payment-container {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="payment-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <h1 class="mb-0"><i class="fas fa-credit-card me-3"></i>Make Payment</h1>
        <p class="mb-0 mt-2">Complete your payment for booking #<?php echo $booking_id; ?></p>
    </div>

    <!-- Payment Container -->
    <div class="payment-container">
        <!-- Left Column - Summary -->
        <div>
            <div class="summary-card">
                <h5 class="fw-bold mb-4">Payment Summary</h5>
                
                <div class="handyman-info">
                    <?php
                    $avatar_url = getAvatarUrl(
                        $booking['handyman_avatar'] ?? null,
                        $booking['handyman_first_name'] ?? '',
                        $booking['handyman_last_name'] ?? '',
                        60
                    );
                    ?>
                    <img src="<?php echo $avatar_url; ?>" alt="Handyman" class="handyman-avatar">
                    <div>
                        <h6 class="mb-1"><?php echo htmlspecialchars($booking['handyman_first_name'] . ' ' . $booking['handyman_last_name']); ?></h6>
                        <small class="text-muted">Handyman</small>
                    </div>
                </div>
                
                <div class="booking-details">
                    <div class="detail-row">
                        <span class="detail-label">Booking ID</span>
                        <span class="detail-value">#<?php echo str_pad($booking_id, 6, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Job</span>
                        <span class="detail-value"><?php echo htmlspecialchars($booking['job_title'] ?? 'Direct Booking'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Duration</span>
                        <span class="detail-value"><?php echo $booking['duration_hours']; ?> hours</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Rate</span>
                        <span class="detail-value">$<?php echo number_format($booking['proposed_rate'], 2); ?>/hr</span>
                    </div>
                </div>
                
                <div class="price-breakdown">
                    <div class="price-row">
                        <span>Subtotal</span>
                        <span class="fw-bold">$<?php echo number_format($total_amount, 2); ?></span>
                    </div>
                    <div class="price-row">
                        <span>Platform Fee (<?php echo PLATFORM_COMMISSION_RATE * 100; ?>%)</span>
                        <span class="text-muted">$<?php echo number_format($platform_fee, 2); ?></span>
                    </div>
                    <div class="price-row total">
                        <span>Total</span>
                        <span>$<?php echo number_format($total_amount, 2); ?></span>
                    </div>
                </div>
                
                <div class="fee-note">
                    <i class="fas fa-info-circle me-1"></i>
                    Handyman receives: $<?php echo number_format($handyman_amount, 2); ?>
                </div>
            </div>
        </div>

        <!-- Right Column - Payment Form -->
        <div>
            <div class="payment-card">
                <h5 class="fw-bold mb-4">Payment Method</h5>
                
                <!-- Payment Method Selection -->
                <div class="payment-methods">
                    <div class="payment-method active" onclick="selectPaymentMethod('card')" id="method-card">
                        <i class="fas fa-credit-card"></i>
                        <span>Card</span>
                    </div>
                    <div class="payment-method" onclick="selectPaymentMethod('mobile')" id="method-mobile">
                        <i class="fas fa-mobile-alt"></i>
                        <span>Mobile Money</span>
                    </div>
                    <div class="payment-method" onclick="selectPaymentMethod('bank')" id="method-bank">
                        <i class="fas fa-university"></i>
                        <span>Bank</span>
                    </div>
                </div>

                <!-- Payment Form -->
                <form id="paymentForm" onsubmit="processPayment(event)">
                    <input type="hidden" name="booking_id" value="<?php echo $booking_id; ?>">
                    <input type="hidden" name="amount" value="<?php echo $total_amount; ?>">
                    <input type="hidden" name="payment_method" id="selectedMethod" value="card">

                    <!-- Card Payment Form -->
                    <div id="card-form" class="payment-section">
                        <?php if (!empty($payment_methods)): ?>
                            <div class="saved-cards">
                                <h6 class="fw-bold mb-3">Saved Cards</h6>
                                <?php foreach ($payment_methods as $method): ?>
                                    <?php if ($method['payment_type'] === 'card'): ?>
                                        <label class="saved-card-item">
                                            <input type="radio" name="saved_card" value="<?php echo $method['id']; ?>" 
                                                   <?php echo $method['is_default'] ? 'checked' : ''; ?>>
                                            <i class="fab fa-cc-<?php echo strtolower($method['card_brand']); ?> fa-2x me-3"></i>
                                            <div class="card-details">
                                                <div class="card-brand"><?php echo $method['card_brand']; ?></div>
                                                <div class="card-number">•••• •••• •••• <?php echo $method['card_last4']; ?></div>
                                            </div>
                                            <div class="card-expiry"><?php echo $method['expiry_month'] . '/' . $method['expiry_year']; ?></div>
                                        </label>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="new-card-form">
                            <h6 class="fw-bold mb-3">Or use a new card</h6>
                            <div class="form-group">
                                <label class="form-label">Card Number</label>
                                <input type="text" class="form-control" id="card_number" placeholder="1234 5678 9012 3456">
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Expiry Date</label>
                                    <input type="text" class="form-control" id="expiry" placeholder="MM/YY">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">CVV</label>
                                    <input type="text" class="form-control" id="cvv" placeholder="123">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Cardholder Name</label>
                                <input type="text" class="form-control" id="card_name" placeholder="John Doe">
                            </div>
                        </div>
                    </div>

                    <!-- Mobile Money Form -->
                    <div id="mobile-form" class="payment-section" style="display: none;">
                        <div class="form-group">
                            <label class="form-label">Mobile Money Provider</label>
                            <select class="form-control" id="mobile_provider">
                                <option value="mtn">MTN Mobile Money</option>
                                <option value="airtel">Airtel Money</option>
                                <option value="orange">Orange Money</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" id="mobile_number" placeholder="+1234567890">
                        </div>
                    </div>

                    <!-- Bank Transfer Form -->
                    <div id="bank-form" class="payment-section" style="display: none;">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            You'll receive bank transfer details after submitting.
                        </div>
                        <div class="form-group">
                            <label class="form-label">Bank Name</label>
                            <input type="text" class="form-control" id="bank_name" placeholder="Enter your bank name">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Account Number</label>
                            <input type="text" class="form-control" id="account_number" placeholder="Enter account number">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Account Holder Name</label>
                            <input type="text" class="form-control" id="account_holder" placeholder="Enter account holder name">
                        </div>
                    </div>

                    <!-- Save Payment Method Checkbox -->
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="save_method">
                        <label class="form-check-label" for="save_method">
                            Save this payment method for future payments
                        </label>
                    </div>

                    <!-- Terms Checkbox -->
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="terms" required>
                        <label class="form-check-label" for="terms">
                            I agree to the <a href="#" target="_blank">Terms of Service</a> and 
                            <a href="#" target="_blank">Payment Terms</a>
                        </label>
                    </div>

                    <button type="submit" class="btn-pay" id="payButton">
                        <i class="fas fa-lock me-2"></i>Pay $<?php echo number_format($total_amount, 2); ?>
                    </button>

                    <div class="secure-badge">
                        <i class="fas fa-shield-alt"></i>
                        <span>Secure 256-bit SSL encrypted payment</span>
                        <i class="fas fa-lock"></i>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-spinner"></div>
</div>

<script>
function selectPaymentMethod(method) {
    // Update active state
    document.querySelectorAll('.payment-method').forEach(el => {
        el.classList.remove('active');
    });
    document.getElementById(`method-${method === 'card' ? 'card' : method === 'mobile' ? 'mobile' : 'bank'}`).classList.add('active');
    
    // Update hidden input
    document.getElementById('selectedMethod').value = method;
    
    // Show/hide relevant forms
    document.getElementById('card-form').style.display = method === 'card' ? 'block' : 'none';
    document.getElementById('mobile-form').style.display = method === 'mobile' ? 'block' : 'none';
    document.getElementById('bank-form').style.display = method === 'bank' ? 'block' : 'none';
}

function processPayment(event) {
    event.preventDefault();
    
    const method = document.getElementById('selectedMethod').value;
    
    // Validate based on payment method
    if (method === 'card') {
        const cardNumber = document.getElementById('card_number').value;
        const expiry = document.getElementById('expiry').value;
        const cvv = document.getElementById('cvv').value;
        const cardName = document.getElementById('card_name').value;
        
        if (!cardNumber || !expiry || !cvv || !cardName) {
            alert('Please fill in all card details');
            return;
        }
    } else if (method === 'mobile') {
        const mobileNumber = document.getElementById('mobile_number').value;
        if (!mobileNumber) {
            alert('Please enter your mobile number');
            return;
        }
    } else if (method === 'bank') {
        const bankName = document.getElementById('bank_name').value;
        const accountNumber = document.getElementById('account_number').value;
        const accountHolder = document.getElementById('account_holder').value;
        
        if (!bankName || !accountNumber || !accountHolder) {
            alert('Please fill in all bank details');
            return;
        }
    }
    
    if (!document.getElementById('terms').checked) {
        alert('Please agree to the terms and conditions');
        return;
    }
    
    // Show loading overlay
    document.getElementById('loadingOverlay').style.display = 'flex';
    document.getElementById('payButton').disabled = true;
    
    // Simulate payment processing
    setTimeout(() => {
        // Redirect to success page
        window.location.href = 'payment-success.php?booking_id=<?php echo $booking_id; ?>';
    }, 3000);
}

// Format card number input
document.getElementById('card_number')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    let formatted = '';
    for (let i = 0; i < value.length; i++) {
        if (i > 0 && i % 4 === 0) formatted += ' ';
        formatted += value[i];
    }
    e.target.value = formatted;
});

// Format expiry date
document.getElementById('expiry')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value.length >= 2) {
        e.target.value = value.slice(0,2) + '/' + value.slice(2,4);
    }
});

// Format CVV
document.getElementById('cvv')?.addEventListener('input', function(e) {
    e.target.value = e.target.value.replace(/\D/g, '').slice(0,3);
});
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>