<?php
/**
 * PAYMENTS PAGE
 * View payment history and manage transactions
 * UPDATED: Matches your actual database schema
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Payments');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$period = $_GET['period'] ?? 'all';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$success_message = '';
$error_message = '';

// Handle session messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Get payment statistics and history
try {
    global $pdo;
    
    // Get total count for pagination
    $countSql = "SELECT COUNT(*) as total FROM payments WHERE homeowner_id = ?";
    $countParams = [$user_id];
    
    if ($period !== 'all') {
        switch ($period) {
            case 'month':
                $countSql .= " AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())";
                break;
            case '3months':
                $countSql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)";
                break;
            case '6months':
                $countSql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
                break;
            case 'year':
                $countSql .= " AND YEAR(created_at) = YEAR(CURDATE())";
                break;
        }
    }
    
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($countParams);
    $total_records = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_records / $limit);
    
    // Payment statistics - Using your actual table structure
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_count,
            COALESCE(SUM(amount), 0) as total_amount,
            COALESCE(AVG(amount), 0) as avg_amount,
            COALESCE(MIN(amount), 0) as min_amount,
            COALESCE(MAX(amount), 0) as max_amount,
            COUNT(DISTINCT handyman_id) as unique_handymen,
            SUM(CASE WHEN MONTH(created_at) = MONTH(CURDATE()) 
                     AND YEAR(created_at) = YEAR(CURDATE()) THEN amount ELSE 0 END) as month_amount,
            SUM(CASE WHEN YEARWEEK(created_at) = YEARWEEK(CURDATE()) THEN 1 ELSE 0 END) as week_count
        FROM payments
        WHERE homeowner_id = ? AND status IN ('completed', 'pending', 'refunded')
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Payment history with filters and pagination - Using your actual table structure
    $sql = "
        SELECT 
            p.*,
            u.id as handyman_id,
            u.first_name as handyman_first_name,
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar,
            hp.business_name,
            b.id as booking_id,
            b.scheduled_date,
            b.description as booking_description,
            b.proposed_rate,
            b.duration_hours,
            b.status as booking_status
        FROM payments p
        LEFT JOIN users u ON p.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON p.handyman_id = hp.user_id
        LEFT JOIN bookings b ON p.booking_id = b.id
        WHERE p.homeowner_id = ?
    ";
    
    $params = [$user_id];
    
    if ($period !== 'all') {
        switch ($period) {
            case 'month':
                $sql .= " AND MONTH(p.created_at) = MONTH(CURDATE()) AND YEAR(p.created_at) = YEAR(CURDATE())";
                break;
            case '3months':
                $sql .= " AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)";
                break;
            case '6months':
                $sql .= " AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
                break;
            case 'year':
                $sql .= " AND YEAR(p.created_at) = YEAR(CURDATE())";
                break;
        }
    }
    
    $sql .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get payment methods distribution
    $stmt = $pdo->prepare("
        SELECT 
            payment_method, 
            COUNT(*) as count, 
            SUM(amount) as total
        FROM payments
        WHERE homeowner_id = ? AND status IN ('completed', 'pending', 'refunded')
        GROUP BY payment_method
        ORDER BY total DESC
    ");
    $stmt->execute([$user_id]);
    $payment_methods = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Monthly spending trend
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COUNT(*) as count,
            SUM(amount) as total
        FROM payments
        WHERE homeowner_id = ? AND status IN ('completed', 'pending', 'refunded')
        AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $stmt->execute([$user_id]);
    $trend = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error fetching payments: " . $e->getMessage());
    $payments = [];
    $stats = [
        'total_count' => 0,
        'total_amount' => 0,
        'avg_amount' => 0,
        'min_amount' => 0,
        'max_amount' => 0,
        'unique_handymen' => 0,
        'month_amount' => 0,
        'week_count' => 0
    ];
    $payment_methods = [];
    $trend = [];
    $total_pages = 1;
    $error_message = "Error loading payment data. Please try again.";
}

// Helper function to get payment method icon
function getPaymentMethodIcon($method) {
    $method = strtolower($method);
    if (strpos($method, 'mpesa') !== false) {
        return 'mobile-alt';
    } elseif (strpos($method, 'paypal') !== false) {
        return 'paypal';
    } elseif (strpos($method, 'card') !== false || strpos($method, 'credit') !== false) {
        return 'credit-card';
    } elseif (strpos($method, 'bank') !== false) {
        return 'university';
    } else {
        return 'wallet';
    }
}

// Helper function to format payment method name
function formatPaymentMethod($method) {
    return ucwords(str_replace(['_', '-'], ' ', $method));
}

require_once __DIR__ . '/../../includes/components/header.php';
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

.payments-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.page-header {
    background: var(--gradient);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(102,126,234,0.3);
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

/* Alert Messages */
.alert {
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    border: none;
    animation: slideDown 0.5s ease;
}

@keyframes slideDown {
    from {
        transform: translateY(-20px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

.alert-success {
    background: rgba(16,185,129,0.1);
    color: #10b981;
    border-left: 4px solid #10b981;
}

.alert-danger {
    background: rgba(239,68,68,0.1);
    color: #ef4444;
    border-left: 4px solid #ef4444;
}

/* Stats Grid */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s;
    border: 1px solid #e2e8f0;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.1);
    border-color: var(--primary);
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    margin-bottom: 20px;
}

.stat-value {
    font-size: 2.2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
    line-height: 1.2;
}

.stat-label {
    color: var(--gray);
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 5px;
}

.stat-sub {
    font-size: 0.85rem;
    color: #a0aec0;
}

/* Filter Tabs */
.filter-tabs {
    background: white;
    border-radius: 15px;
    padding: 10px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    border: 1px solid #e2e8f0;
}

.filter-tabs .btn {
    border-radius: 10px;
    padding: 10px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.filter-tabs .btn.active {
    background: var(--gradient);
    color: white;
    border: none;
}

.filter-tabs .btn-outline-secondary {
    border: 2px solid #e2e8f0;
    color: var(--gray);
}

.filter-tabs .btn-outline-secondary:hover {
    background: #e2e8f0;
    color: var(--dark);
}

/* Payment Cards */
.payment-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s;
    border: 1px solid #e2e8f0;
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.payment-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.1);
    border-color: var(--primary);
}

.payment-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f4f8;
}

.payment-id {
    font-size: 0.9rem;
    color: var(--gray);
    font-family: monospace;
    background: #f7fafc;
    padding: 5px 12px;
    border-radius: 20px;
}

.payment-status {
    padding: 6px 16px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-completed {
    background: rgba(16,185,129,0.1);
    color: #10b981;
}

.status-pending {
    background: rgba(245,158,11,0.1);
    color: #f59e0b;
}

.status-refunded {
    background: rgba(239,68,68,0.1);
    color: #ef4444;
}

.status-failed {
    background: rgba(239,68,68,0.1);
    color: #ef4444;
}

.status-refund_requested {
    background: rgba(245,158,11,0.1);
    color: #f59e0b;
}

.payment-details {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
}

.handyman-avatar {
    width: 80px;
    height: 80px;
    border-radius: 20px;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.payment-info {
    flex: 1;
}

.payment-amount {
    font-size: 2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 8px;
    line-height: 1.2;
}

.payment-amount small {
    font-size: 1rem;
    font-weight: normal;
    color: var(--gray);
    margin-left: 10px;
}

.payment-meta {
    display: flex;
    gap: 20px;
    color: var(--gray);
    font-size: 0.9rem;
    margin-top: 10px;
    flex-wrap: wrap;
}

.payment-meta i {
    margin-right: 8px;
    color: var(--primary);
    width: 16px;
}

.transaction-details {
    display: flex;
    gap: 15px;
    margin-top: 10px;
    padding: 10px;
    background: #f8fafc;
    border-radius: 10px;
    font-size: 0.85rem;
}

.transaction-item {
    display: flex;
    align-items: center;
    gap: 5px;
}

.transaction-label {
    color: var(--gray);
    font-weight: 500;
}

.transaction-value {
    color: var(--dark);
    font-family: monospace;
}

.payment-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    margin-top: 20px;
    padding-top: 20px;
    border-top: 2px solid #f0f4f8;
}

.btn-action {
    padding: 10px 20px;
    border-radius: 12px;
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    cursor: pointer;
    text-decoration: none;
}

.btn-primary-action {
    background: var(--gradient);
    color: white;
}

.btn-primary-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
    color: white;
}

.btn-secondary-action {
    background: var(--light);
    color: var(--dark);
    border: 2px solid #e2e8f0;
}

.btn-secondary-action:hover {
    background: #e2e8f0;
    color: var(--dark);
    text-decoration: none;
}

/* Payment Methods Chart */
.method-chart {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-top: 30px;
    border: 1px solid #e2e8f0;
}

.method-item {
    display: flex;
    align-items: center;
    padding: 15px;
    border-bottom: 1px solid #e2e8f0;
    transition: all 0.3s;
}

.method-item:last-child {
    border-bottom: none;
}

.method-item:hover {
    background: var(--light);
    border-radius: 12px;
}

.method-icon {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    background: var(--gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    color: white;
    font-size: 1.5rem;
}

.method-info {
    flex: 1;
}

.method-name {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 3px;
    text-transform: capitalize;
}

.method-stats {
    font-size: 0.85rem;
    color: var(--gray);
}

.method-progress {
    width: 200px;
    height: 8px;
    background: #e2e8f0;
    border-radius: 4px;
    overflow: hidden;
}

.method-progress-bar {
    height: 100%;
    background: var(--gradient);
    border-radius: 4px;
    transition: width 1s ease;
}

/* Pagination */
.pagination {
    margin-top: 30px;
    justify-content: center;
}

.page-link {
    border: none;
    padding: 12px 20px;
    margin: 0 5px;
    border-radius: 12px;
    color: var(--dark);
    font-weight: 600;
    transition: all 0.3s;
}

.page-link:hover {
    background: var(--gradient);
    color: white;
    transform: translateY(-2px);
}

.page-item.active .page-link {
    background: var(--gradient);
    color: white;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 80px 20px;
    background: white;
    border-radius: 30px;
    border: 2px dashed #e2e8f0;
}

.empty-state i {
    font-size: 5rem;
    color: #cbd5e0;
    margin-bottom: 25px;
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 30px;
    max-width: 400px;
    margin-left: auto;
    margin-right: auto;
}

/* Responsive */
@media (max-width: 768px) {
    .payments-wrapper {
        padding: 20px;
    }
    
    .page-header {
        padding: 25px;
    }
    
    .page-title {
        font-size: 2rem;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .payment-details {
        flex-direction: column;
        align-items: center;
        text-align: center;
    }
    
    .payment-meta {
        justify-content: center;
    }
    
    .transaction-details {
        flex-direction: column;
        align-items: center;
    }
    
    .payment-actions {
        flex-direction: column;
    }
    
    .btn-action {
        width: 100%;
        justify-content: center;
    }
    
    .method-item {
        flex-direction: column;
        text-align: center;
        gap: 10px;
    }
    
    .method-progress {
        width: 100%;
    }
}
</style>

<div class="payments-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-credit-card me-3"></i>
                    Payments
                </h1>
                <p class="lead mb-0">
                    Track your spending and payment history
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <button class="btn btn-light btn-lg rounded-pill px-4" onclick="exportStatement()">
                    <i class="fas fa-download me-2"></i>Export Statement
                </button>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-dollar-sign"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($stats['total_amount'] ?? 0, 2); ?></div>
            <div class="stat-label">Total Spent</div>
            <div class="stat-sub"><?php echo $stats['total_count'] ?? 0; ?> transactions</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($stats['month_amount'] ?? 0, 2); ?></div>
            <div class="stat-label">This Month</div>
            <div class="stat-sub"><?php echo $stats['week_count'] ?? 0; ?> this week</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($stats['avg_amount'] ?? 0, 2); ?></div>
            <div class="stat-label">Average Payment</div>
            <div class="stat-sub">Range: $<?php echo number_format($stats['min_amount'] ?? 0, 2); ?> - $<?php echo number_format($stats['max_amount'] ?? 0, 2); ?></div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-value"><?php echo $stats['unique_handymen'] ?? 0; ?></div>
            <div class="stat-label">Handymen Paid</div>
            <div class="stat-sub">Different professionals</div>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="?period=all&page=1" class="btn <?php echo $period === 'all' ? 'active' : 'btn-outline-secondary'; ?>">
            All Time
        </a>
        <a href="?period=month&page=1" class="btn <?php echo $period === 'month' ? 'active' : 'btn-outline-secondary'; ?>">
            This Month
        </a>
        <a href="?period=3months&page=1" class="btn <?php echo $period === '3months' ? 'active' : 'btn-outline-secondary'; ?>">
            Last 3 Months
        </a>
        <a href="?period=6months&page=1" class="btn <?php echo $period === '6months' ? 'active' : 'btn-outline-secondary'; ?>">
            Last 6 Months
        </a>
        <a href="?period=year&page=1" class="btn <?php echo $period === 'year' ? 'active' : 'btn-outline-secondary'; ?>">
            This Year
        </a>
    </div>

    <!-- Payment Methods Summary -->
    <?php if (!empty($payment_methods)): ?>
        <div class="method-chart mb-4">
            <h5 class="mb-3">
                <i class="fas fa-chart-pie me-2" style="color: var(--primary);"></i>
                Payment Methods
            </h5>
            <div class="row">
                <?php 
                $total_method = array_sum(array_column($payment_methods, 'total'));
                if ($total_method > 0):
                    foreach ($payment_methods as $method): 
                        $percentage = ($method['total'] / $total_method) * 100;
                ?>
                    <div class="col-md-6">
                        <div class="method-item">
                            <div class="method-icon">
                                <i class="fas fa-<?php echo getPaymentMethodIcon($method['payment_method']); ?>"></i>
                            </div>
                            <div class="method-info">
                                <div class="method-name"><?php echo formatPaymentMethod($method['payment_method']); ?></div>
                                <div class="method-stats">
                                    $<?php echo number_format($method['total'], 2); ?> (<?php echo $method['count']; ?> payments)
                                </div>
                            </div>
                            <div class="method-progress">
                                <div class="method-progress-bar" style="width: <?php echo $percentage; ?>%"></div>
                            </div>
                        </div>
                    </div>
                <?php 
                    endforeach;
                endif; 
                ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Payments List -->
    <?php if (empty($payments)): ?>
        <div class="empty-state">
            <i class="fas fa-receipt"></i>
            <h3>No Payment History</h3>
            <p>You haven't made any payments yet. Payments will appear here once you complete jobs.</p>
            <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary btn-lg rounded-pill px-5 py-3">
                <i class="fas fa-search me-2"></i>Find Handymen
            </a>
        </div>
    <?php else: ?>
        <?php foreach ($payments as $payment): ?>
            <div class="payment-card">
                <div class="payment-header">
                    <span class="payment-id">
                        <i class="fas fa-hashtag me-1"></i>
                        #<?php echo str_pad($payment['id'], 8, '0', STR_PAD_LEFT); ?>
                    </span>
                    <span class="payment-status status-<?php echo $payment['status']; ?>">
                        <?php echo ucwords(str_replace('_', ' ', $payment['status'])); ?>
                    </span>
                </div>
                
                <div class="payment-details">
                    <?php 
                    $avatar_url = getAvatarUrl(
                        $payment['handyman_avatar'] ?? null,
                        $payment['handyman_first_name'] ?? '',
                        $payment['handyman_last_name'] ?? '',
                        80
                    );
                    ?>
                    <img src="<?php echo $avatar_url; ?>" 
                         alt="<?php echo htmlspecialchars($payment['handyman_first_name'] ?? ''); ?>" 
                         class="handyman-avatar">
                    
                    <div class="payment-info">
                        <div class="payment-amount">
                            $<?php echo number_format($payment['amount'], 2); ?>
                            <small><?php echo formatPaymentMethod($payment['payment_method'] ?? 'card'); ?></small>
                        </div>
                        
                        <div class="d-flex align-items-center mb-2 flex-wrap">
                            <strong class="fs-5"><?php echo htmlspecialchars(($payment['handyman_first_name'] ?? '') . ' ' . ($payment['handyman_last_name'] ?? '')); ?></strong>
                            <?php if (!empty($payment['business_name'])): ?>
                                <span class="badge bg-primary ms-2 px-3 py-2"><?php echo htmlspecialchars($payment['business_name']); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (!empty($payment['booking_description'])): ?>
                            <div class="mb-2 text-muted">
                                <i class="fas fa-briefcase me-2 text-primary"></i>
                                <?php echo htmlspecialchars(substr($payment['booking_description'], 0, 100)) . (strlen($payment['booking_description']) > 100 ? '...' : ''); ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="payment-meta">
                            <span><i class="far fa-calendar-alt"></i> <?php echo date('M d, Y h:i A', strtotime($payment['created_at'])); ?></span>
                            <?php if (!empty($payment['scheduled_date'])): ?>
                                <span><i class="far fa-clock"></i> Job: <?php echo date('M d, Y', strtotime($payment['scheduled_date'])); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Transaction Details -->
                        <div class="transaction-details">
                            <?php if (!empty($payment['transaction_id'])): ?>
                                <div class="transaction-item">
                                    <span class="transaction-label">Transaction ID:</span>
                                    <span class="transaction-value"><?php echo htmlspecialchars($payment['transaction_id']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($payment['mpesa_receipt_number'])): ?>
                                <div class="transaction-item">
                                    <span class="transaction-label">M-PESA Receipt:</span>
                                    <span class="transaction-value"><?php echo htmlspecialchars($payment['mpesa_receipt_number']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($payment['mpesa_phone'])): ?>
                                <div class="transaction-item">
                                    <span class="transaction-label">Phone:</span>
                                    <span class="transaction-value"><?php echo htmlspecialchars($payment['mpesa_phone']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($payment['paypal_payment_id'])): ?>
                                <div class="transaction-item">
                                    <span class="transaction-label">PayPal ID:</span>
                                    <span class="transaction-value"><?php echo htmlspecialchars($payment['paypal_payment_id']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($payment['completed_at'])): ?>
                                <div class="transaction-item">
                                    <span class="transaction-label">Completed:</span>
                                    <span class="transaction-value"><?php echo date('M d, Y', strtotime($payment['completed_at'])); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (!empty($payment['notes'])): ?>
                            <div class="mt-2 p-2 bg-light rounded">
                                <small class="text-muted">
                                    <i class="fas fa-sticky-note me-1"></i>
                                    <?php echo nl2br(htmlspecialchars($payment['notes'])); ?>
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="payment-actions">
                    <button class="btn-action btn-primary-action" onclick="viewInvoice(<?php echo $payment['id']; ?>)">
                        <i class="fas fa-file-invoice"></i>
                        View Details
                    </button>
                    
                    <?php if (!empty($payment['handyman_id'])): ?>
                        <a href="<?php echo url('public/handyman-profile.php?id=' . $payment['handyman_id']); ?>" class="btn-action btn-secondary-action">
                            <i class="fas fa-user"></i>
                            View Handyman
                        </a>
                    <?php endif; ?>
                    
                    <?php if (!empty($payment['booking_id'])): ?>
                        <a href="<?php echo url('dashboard/homeowner/booking-details.php?id=' . $payment['booking_id']); ?>" class="btn-action btn-secondary-action">
                            <i class="fas fa-calendar-check"></i>
                            View Booking
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($payment['status'] === 'completed'): ?>
                        <button class="btn-action btn-secondary-action" onclick="requestRefund(<?php echo $payment['id']; ?>)">
                            <i class="fas fa-undo-alt"></i>
                            Request Refund
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <nav>
                <ul class="pagination">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?period=<?php echo $period; ?>&page=<?php echo $page - 1; ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?period=<?php echo $period; ?>&page=<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?period=<?php echo $period; ?>&page=<?php echo $page + 1; ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
        
        <!-- Monthly Trend Table -->
        <?php if (!empty($trend)): ?>
            <div class="method-chart mt-4">
                <h5 class="mb-3">
                    <i class="fas fa-chart-line me-2" style="color: var(--primary);"></i>
                    Spending Trend (Last 12 Months)
                </h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Month</th>
                                <th>Transactions</th>
                                <th>Total Spent</th>
                                <th>Average</th>
                                <th>Trend</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $prev_total = null;
                            foreach ($trend as $month): 
                                $trend_percentage = null;
                                if ($prev_total !== null && $prev_total > 0) {
                                    $trend_percentage = (($month['total'] - $prev_total) / $prev_total) * 100;
                                }
                                $prev_total = $month['total'];
                            ?>
                                <tr>
                                    <td><strong><?php echo date('F Y', strtotime($month['month'] . '-01')); ?></strong></td>
                                    <td><?php echo $month['count']; ?></td>
                                    <td>$<?php echo number_format($month['total'], 2); ?></td>
                                    <td>$<?php echo number_format($month['total'] / $month['count'], 2); ?></td>
                                    <td>
                                        <?php if ($trend_percentage !== null): ?>
                                            <?php if ($trend_percentage > 0): ?>
                                                <span class="text-danger">
                                                    <i class="fas fa-arrow-up me-1"></i>
                                                    <?php echo number_format($trend_percentage, 1); ?>%
                                                </span>
                                            <?php elseif ($trend_percentage < 0): ?>
                                                <span class="text-success">
                                                    <i class="fas fa-arrow-down me-1"></i>
                                                    <?php echo number_format(abs($trend_percentage), 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">
                                                    <i class="fas fa-minus me-1"></i>
                                                    0%
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Payment Details Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-invoice me-2"></i>
                    Payment Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="paymentDetailsContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3">Loading payment details...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-2"></i>Close
                </button>
                <button type="button" class="btn btn-primary" onclick="printPaymentDetails()">
                    <i class="fas fa-print me-2"></i>Print
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Refund Request Modal -->
<div class="modal fade" id="refundModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title">
                    <i class="fas fa-undo-alt me-2"></i>
                    Request Refund
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="refundForm" onsubmit="submitRefundRequest(event)">
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="refund_payment_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Reason for Refund</label>
                        <select class="form-control" name="reason" required>
                            <option value="">Select reason</option>
                            <option value="service_not_completed">Service not completed</option>
                            <option value="poor_quality">Poor quality work</option>
                            <option value="handyman_no_show">Handyman didn't show up</option>
                            <option value="overcharged">Overcharged</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Additional Details</label>
                        <textarea class="form-control" name="details" rows="3" placeholder="Please provide more details..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Submit Refund Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentPaymentId = null;

function viewInvoice(paymentId) {
    currentPaymentId = paymentId;
    const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
    
    // Show loading
    document.getElementById('paymentDetailsContent').innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-3">Loading payment details...</p>
        </div>
    `;
    
    modal.show();
    
    // Load payment details
    fetch('<?php echo url("ajax/get-payment-details.php"); ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'payment_id=' + paymentId
    })
    .then(response => response.text())
    .then(html => {
        document.getElementById('paymentDetailsContent').innerHTML = html;
    })
    .catch(error => {
        document.getElementById('paymentDetailsContent').innerHTML = `
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                Failed to load payment details. Please try again.
            </div>
        `;
    });
}

function printPaymentDetails() {
    const printContent = document.getElementById('paymentDetailsContent').innerHTML;
    const originalContent = document.body.innerHTML;
    
    document.body.innerHTML = `
        <div style="padding: 40px;">
            ${printContent}
        </div>
    `;
    
    window.print();
    document.body.innerHTML = originalContent;
    location.reload();
}

function requestRefund(paymentId) {
    document.getElementById('refund_payment_id').value = paymentId;
    new bootstrap.Modal(document.getElementById('refundModal')).show();
}

function submitRefundRequest(event) {
    event.preventDefault();
    
    const formData = new FormData(event.target);
    
    fetch('<?php echo url("ajax/request-refund.php"); ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Refund request submitted successfully');
            location.reload();
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        alert('Failed to submit refund request');
    });
}

function exportStatement() {
    const period = '<?php echo $period; ?>';
    window.location.href = '<?php echo url("ajax/export-statement.php"); ?>?period=' + period;
}

// Auto-hide alerts after 5 seconds
setTimeout(() => {
    document.querySelectorAll('.alert').forEach(alert => {
        alert.style.transition = 'opacity 0.5s ease';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>