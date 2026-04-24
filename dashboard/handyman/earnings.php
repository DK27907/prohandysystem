<?php
// dashboard/handyman/earnings.php
ob_start();
define('PAGE_TITLE', 'My Earnings');

require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/payment_functions.php';
require_once '../../includes/functions/avatar_functions.php';

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$timeframe = $_GET['timeframe'] ?? 'month'; // day, week, month, year, all

// Get earnings summary with proper database queries
try {
    global $pdo;
    
    // Check if tables exist
    $paymentsTable = $pdo->query("SHOW TABLES LIKE 'payments'")->rowCount() > 0;
    $payoutsTable = $pdo->query("SHOW TABLES LIKE 'payouts'")->rowCount() > 0;
    
    if (!$paymentsTable) {
        $earnings = [
            'total_earned' => 0,
            'pending_payout' => 0,
            'paid_out' => 0,
            'platform_fees' => 0,
            'this_month' => 0,
            'this_week' => 0,
            'today' => 0,
            'last_payout' => null,
            'available_for_withdrawal' => 0,
            'pending_payments' => 0,
            'total_jobs' => 0
        ];
        $payments = [];
        $chart_data = [];
    } else {
        // Get comprehensive earnings data
        $stmt = $pdo->prepare("
            SELECT 
                COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as total_earned,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as total_amount,
                COALESCE(COUNT(CASE WHEN status = 'completed' THEN 1 END), 0) as total_jobs,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_payments,
                COALESCE(SUM(CASE 
                    WHEN status = 'completed' 
                    AND DATE(created_at) = CURDATE() 
                    THEN amount ELSE 0 END), 0) as today,
                COALESCE(SUM(CASE 
                    WHEN status = 'completed' 
                    AND YEARWEEK(created_at) = YEARWEEK(CURDATE()) 
                    THEN amount ELSE 0 END), 0) as this_week,
                COALESCE(SUM(CASE 
                    WHEN status = 'completed' 
                    AND MONTH(created_at) = MONTH(CURDATE()) 
                    AND YEAR(created_at) = YEAR(CURDATE()) 
                    THEN amount ELSE 0 END), 0) as this_month,
                COALESCE(SUM(CASE 
                    WHEN status = 'completed' 
                    AND YEAR(created_at) = YEAR(CURDATE()) 
                    THEN amount ELSE 0 END), 0) as this_year
            FROM payments
            WHERE handyman_id = ?
        ");
        $stmt->execute([$user_id]);
        $earnings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Add platform fees calculation (if you store it somewhere)
        $earnings['platform_fees'] = 0; // You can calculate this if needed
        
        // Get pending payouts
        if ($payoutsTable) {
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0) as pending_payout,
                       COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as paid_out
                FROM payouts
                WHERE handyman_id = ?
            ");
            $stmt->execute([$user_id]);
            $payout_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $earnings['pending_payout'] = $payout_data['pending_payout'] ?? 0;
            $earnings['paid_out'] = $payout_data['paid_out'] ?? 0;
            
            // Get last payout
            $stmt = $pdo->prepare("
                SELECT created_at FROM payouts
                WHERE handyman_id = ? AND status = 'completed'
                ORDER BY created_at DESC
                LIMIT 1
            ");
            $stmt->execute([$user_id]);
            $earnings['last_payout'] = $stmt->fetchColumn();
        } else {
            $earnings['pending_payout'] = 0;
            $earnings['paid_out'] = 0;
            $earnings['last_payout'] = null;
        }
        
        // Available for withdrawal = total earned - paid out
        $earnings['available_for_withdrawal'] = max(0, $earnings['total_earned'] - $earnings['paid_out']);
        
        // Get payment history
        $stmt = $pdo->prepare("
            SELECT 
                p.*,
                b.id as booking_id,
                b.description as booking_description,
                b.scheduled_date,
                u.first_name as homeowner_first_name,
                u.last_name as homeowner_last_name,
                u.avatar as homeowner_avatar
            FROM payments p
            LEFT JOIN bookings b ON p.booking_id = b.id
            LEFT JOIN users u ON p.homeowner_id = u.id
            WHERE p.handyman_id = ?
            ORDER BY p.created_at DESC
            LIMIT 50
        ");
        $stmt->execute([$user_id]);
        $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get chart data based on timeframe
        switch ($timeframe) {
            case 'day':
                // Hourly data for today
                $stmt = $pdo->prepare("
                    SELECT 
                        HOUR(created_at) as period,
                        COALESCE(SUM(amount), 0) as amount,
                        COUNT(*) as count
                    FROM payments
                    WHERE handyman_id = ? 
                        AND status = 'completed'
                        AND DATE(created_at) = CURDATE()
                    GROUP BY HOUR(created_at)
                    ORDER BY period
                ");
                break;
            case 'week':
                // Daily data for this week
                $stmt = $pdo->prepare("
                    SELECT 
                        DAYNAME(created_at) as period,
                        DATE(created_at) as date,
                        COALESCE(SUM(amount), 0) as amount,
                        COUNT(*) as count
                    FROM payments
                    WHERE handyman_id = ? 
                        AND status = 'completed'
                        AND YEARWEEK(created_at) = YEARWEEK(CURDATE())
                    GROUP BY DATE(created_at)
                    ORDER BY date
                ");
                break;
            case 'month':
                // Daily data for this month
                $stmt = $pdo->prepare("
                    SELECT 
                        DAY(created_at) as period,
                        DATE(created_at) as date,
                        COALESCE(SUM(amount), 0) as amount,
                        COUNT(*) as count
                    FROM payments
                    WHERE handyman_id = ? 
                        AND status = 'completed'
                        AND MONTH(created_at) = MONTH(CURDATE())
                        AND YEAR(created_at) = YEAR(CURDATE())
                    GROUP BY DATE(created_at)
                    ORDER BY date
                ");
                break;
            case 'year':
                // Monthly data for this year
                $stmt = $pdo->prepare("
                    SELECT 
                        MONTHNAME(created_at) as period,
                        MONTH(created_at) as month_num,
                        COALESCE(SUM(amount), 0) as amount,
                        COUNT(*) as count
                    FROM payments
                    WHERE handyman_id = ? 
                        AND status = 'completed'
                        AND YEAR(created_at) = YEAR(CURDATE())
                    GROUP BY MONTH(created_at)
                    ORDER BY month_num
                ");
                break;
            case 'all':
                // Monthly data for all time
                $stmt = $pdo->prepare("
                    SELECT 
                        DATE_FORMAT(created_at, '%Y-%m') as period,
                        COALESCE(SUM(amount), 0) as amount,
                        COUNT(*) as count
                    FROM payments
                    WHERE handyman_id = ? AND status = 'completed'
                    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                    ORDER BY created_at
                    LIMIT 12
                ");
                break;
        }
        
        if (isset($stmt)) {
            $stmt->execute([$user_id]);
            $chart_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $chart_data = [];
        }
    }
    
} catch (PDOException $e) {
    error_log("Error in earnings page: " . $e->getMessage());
    $earnings = [
        'total_earned' => 0,
        'pending_payout' => 0,
        'paid_out' => 0,
        'platform_fees' => 0,
        'this_month' => 0,
        'this_week' => 0,
        'today' => 0,
        'last_payout' => null,
        'available_for_withdrawal' => 0,
        'pending_payments' => 0,
        'total_jobs' => 0
    ];
    $payments = [];
    $chart_data = [];
}

// Helper function to format payment method
function formatPaymentMethod($method) {
    return ucwords(str_replace(['_', '-'], ' ', $method));
}

require_once '../../includes/components/header.php';
?>

<!-- Include Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns/dist/chartjs-adapter-date-fns.bundle.min.js"></script>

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

.earnings-wrapper {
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
    box-shadow: 0 10px 30px rgba(102,126,234,0.3);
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
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    transition: all 0.3s;
    border: 1px solid #e2e8f0;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(102,126,234,0.2);
    border-color: var(--primary);
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-bottom: 15px;
}

.stat-value {
    font-size: 2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
}

.stat-label {
    color: var(--gray);
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 5px;
}

.stat-note {
    font-size: 0.85rem;
    color: var(--gray);
    margin-top: 10px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.stat-change {
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 600;
}

.stat-change.positive {
    background: rgba(16,185,129,0.1);
    color: #10b981;
}

.stat-change.negative {
    background: rgba(239,68,68,0.1);
    color: #ef4444;
}

/* Chart Card */
.chart-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 15px;
}

.chart-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: var(--dark);
}

.chart-controls {
    display: flex;
    gap: 10px;
}

.timeframe-btn {
    padding: 8px 16px;
    border-radius: 20px;
    border: 2px solid #e2e8f0;
    background: white;
    color: var(--gray);
    font-weight: 600;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.3s;
}

.timeframe-btn:hover {
    border-color: var(--primary);
    color: var(--primary);
}

.timeframe-btn.active {
    background: var(--gradient);
    border-color: transparent;
    color: white;
}

.chart-container {
    position: relative;
    height: 300px;
    width: 100%;
}

/* Stats Summary */
.stats-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.summary-item {
    text-align: center;
    padding: 15px;
    background: var(--light);
    border-radius: 12px;
}

.summary-label {
    font-size: 0.85rem;
    color: var(--gray);
    margin-bottom: 5px;
}

.summary-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

/* Withdraw Card */
.withdraw-card {
    background: linear-gradient(135deg, #667eea10 0%, #764ba210 100%);
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 30px;
    border: 2px dashed var(--primary);
    position: relative;
    overflow: hidden;
}

.withdraw-card::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.withdraw-form {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 20px;
    align-items: end;
    position: relative;
    z-index: 1;
}

.form-group {
    margin-bottom: 0;
}

.form-label {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 8px;
    display: block;
}

.form-control, .form-select {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 1rem;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    outline: none;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.btn-withdraw {
    background: var(--gradient);
    color: white;
    border: none;
    padding: 12px 35px;
    border-radius: 12px;
    font-weight: 600;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s;
    height: 50px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    white-space: nowrap;
}

.btn-withdraw:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.btn-withdraw:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Transactions Table */
.transactions-table {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.table-header {
    padding: 20px;
    background: var(--light);
    border-bottom: 2px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.table-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--dark);
}

.table-search {
    display: flex;
    gap: 10px;
}

.table-search input {
    padding: 8px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 20px;
    width: 250px;
}

.table-responsive {
    overflow-x: auto;
}

.table {
    margin-bottom: 0;
    width: 100%;
}

.table th {
    background: var(--light);
    padding: 15px;
    font-weight: 600;
    color: var(--dark);
    border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}

.table td {
    padding: 15px;
    vertical-align: middle;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.table tbody tr:hover {
    background: #f8fafc;
}

.status-badge {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: capitalize;
    display: inline-block;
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

.payment-method-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    background: #f1f5f9;
    border-radius: 12px;
    font-size: 0.8rem;
    color: var(--dark);
}

.payment-method-badge i {
    color: var(--primary);
    font-size: 0.8rem;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h6 {
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--gray);
    max-width: 300px;
    margin: 0 auto;
}

/* Loading Overlay */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255,255,255,0.9);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.loading-spinner {
    width: 50px;
    height: 50px;
    border: 3px solid #f3f3f3;
    border-top: 3px solid var(--primary);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Responsive */
@media (max-width: 768px) {
    .earnings-wrapper {
        padding: 20px;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .stats-summary {
        grid-template-columns: 1fr;
    }
    
    .withdraw-form {
        grid-template-columns: 1fr;
    }
    
    .chart-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .table-search input {
        width: 100%;
    }
}
</style>

<div class="earnings-wrapper">
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1 class="mb-0"><i class="fas fa-dollar-sign me-3"></i>My Earnings</h1>
                <p class="mb-0 mt-2">Track your earnings and request payouts in real-time</p>
            </div>
            <div>
                <span class="badge bg-white text-primary px-4 py-2 rounded-pill">
                    <i class="fas fa-clock me-2"></i>Last updated: <span id="lastUpdated"><?php echo date('h:i:s A'); ?></span>
                </span>
            </div>
        </div>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-dollar-sign"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($earnings['total_earned'], 2); ?></div>
            <div class="stat-label">Total Earned</div>
            <div class="stat-note">
                <i class="fas fa-briefcase me-1"></i>
                <?php echo $earnings['total_jobs']; ?> completed jobs
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($earnings['available_for_withdrawal'], 2); ?></div>
            <div class="stat-label">Available for Withdrawal</div>
            <div class="stat-note">
                <i class="fas fa-clock me-1"></i>
                Min. withdrawal: $10
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-calendar-month"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($earnings['this_month'], 2); ?></div>
            <div class="stat-label">This Month</div>
            <div class="stat-note">
                <i class="fas fa-calendar-week me-1"></i>
                $<?php echo number_format($earnings['this_week'], 2); ?> this week
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="stat-value">$<?php echo number_format($earnings['pending_payments'], 2); ?></div>
            <div class="stat-label">Pending Payments</div>
            <div class="stat-note">
                <i class="fas fa-spinner fa-spin me-1"></i>
                Awaiting processing
            </div>
        </div>
    </div>

    <!-- Real-time Income Chart -->
    <div class="chart-card">
        <div class="chart-header">
            <div class="chart-title">
                <i class="fas fa-chart-line me-2" style="color: var(--primary);"></i>
                Income Overview
            </div>
            <div class="chart-controls">
                <button class="timeframe-btn <?php echo $timeframe == 'day' ? 'active' : ''; ?>" onclick="changeTimeframe('day')">Day</button>
                <button class="timeframe-btn <?php echo $timeframe == 'week' ? 'active' : ''; ?>" onclick="changeTimeframe('week')">Week</button>
                <button class="timeframe-btn <?php echo $timeframe == 'month' ? 'active' : ''; ?>" onclick="changeTimeframe('month')">Month</button>
                <button class="timeframe-btn <?php echo $timeframe == 'year' ? 'active' : ''; ?>" onclick="changeTimeframe('year')">Year</button>
                <button class="timeframe-btn <?php echo $timeframe == 'all' ? 'active' : ''; ?>" onclick="changeTimeframe('all')">All</button>
            </div>
        </div>
        
        <div class="stats-summary">
            <div class="summary-item">
                <div class="summary-label">Average</div>
                <div class="summary-value" id="avgIncome">$<?php 
                    if (!empty($chart_data)) {
                        $avg = array_sum(array_column($chart_data, 'amount')) / count($chart_data);
                        echo number_format($avg, 2);
                    } else {
                        echo '0.00';
                    }
                ?></div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Highest</div>
                <div class="summary-value" id="maxIncome">$<?php 
                    if (!empty($chart_data)) {
                        $max = max(array_column($chart_data, 'amount'));
                        echo number_format($max, 2);
                    } else {
                        echo '0.00';
                    }
                ?></div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Total Jobs</div>
                <div class="summary-value" id="totalJobs"><?php 
                    echo !empty($chart_data) ? array_sum(array_column($chart_data, 'count')) : 0;
                ?></div>
            </div>
        </div>
        
        <div class="chart-container">
            <canvas id="earningsChart"></canvas>
        </div>
    </div>

    <!-- Withdrawal Form -->
    <?php if ($earnings['available_for_withdrawal'] >= 10): ?>
    <div class="withdraw-card">
        <h5 class="fw-bold mb-4">
            <i class="fas fa-hand-holding-usd me-2" style="color: var(--primary);"></i>
            Request Payout
        </h5>
        
        <form class="withdraw-form" id="withdrawForm">
            <div class="form-group">
                <label class="form-label">Amount ($)</label>
                <input type="number" class="form-control" id="withdraw_amount" 
                       min="10" max="<?php echo $earnings['available_for_withdrawal']; ?>" 
                       step="0.01" value="<?php echo min(100, $earnings['available_for_withdrawal']); ?>" required>
                <small class="text-muted">Available: $<?php echo number_format($earnings['available_for_withdrawal'], 2); ?></small>
            </div>
            
            <div class="form-group">
                <label class="form-label">Payment Method</label>
                <select class="form-select" id="payment_method" required>
                    <option value="">Select method</option>
                    <option value="mpesa">M-PESA</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="paypal">PayPal</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">Account Details</label>
                <input type="text" class="form-control" id="account_details" 
                       placeholder="Phone number / Account number / Email" required>
            </div>
            
            <button type="submit" class="btn-withdraw" id="withdrawBtn">
                <i class="fas fa-paper-plane me-2"></i>Request Payout
            </button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Payment History -->
    <div class="transactions-table">
        <div class="table-header">
            <div class="table-title">
                <i class="fas fa-history me-2" style="color: var(--primary);"></i>
                Payment History
            </div>
            <div class="table-search">
                <input type="text" id="searchPayments" placeholder="Search transactions...">
                <button class="btn btn-outline-primary" onclick="exportData()">
                    <i class="fas fa-download"></i>
                </button>
            </div>
        </div>
        
        <?php if (empty($payments)): ?>
            <div class="empty-state">
                <i class="fas fa-wallet"></i>
                <h6>No payment history yet</h6>
                <p class="text-muted">Your earnings will appear here after completing jobs</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table" id="paymentsTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Transaction ID</th>
                            <th>Booking</th>
                            <th>Customer</th>
                            <th>Method</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td>
                                    <div><?php echo date('M d, Y', strtotime($payment['created_at'])); ?></div>
                                    <small class="text-muted"><?php echo date('h:i A', strtotime($payment['created_at'])); ?></small>
                                </td>
                                <td>
                                    <small class="text-muted"><?php echo htmlspecialchars(substr($payment['transaction_id'] ?? 'N/A', 0, 12)); ?>...</small>
                                </td>
                                <td>
                                    <a href="<?php echo url('dashboard/handyman/booking-details.php?id=' . $payment['booking_id']); ?>" class="text-decoration-none">
                                        #<?php echo str_pad($payment['booking_id'], 6, '0', STR_PAD_LEFT); ?>
                                    </a>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <img src="<?php echo getAvatarUrl($payment['homeowner_avatar'] ?? null, $payment['homeowner_first_name'] ?? '', $payment['homeowner_last_name'] ?? '', 30); ?>" 
                                             class="rounded-circle me-2" style="width: 30px; height: 30px; object-fit: cover;">
                                        <span><?php echo htmlspecialchars(($payment['homeowner_first_name'] ?? '') . ' ' . ($payment['homeowner_last_name'] ?? '')); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="payment-method-badge">
                                        <i class="fas fa-<?php 
                                            $method = strtolower($payment['payment_method'] ?? '');
                                            echo strpos($method, 'mpesa') !== false ? 'mobile-alt' : 
                                                (strpos($method, 'paypal') !== false ? 'paypal' : 
                                                (strpos($method, 'bank') !== false ? 'university' : 'credit-card'));
                                        ?>"></i>
                                        <?php echo formatPaymentMethod($payment['payment_method'] ?? 'card'); ?>
                                    </span>
                                </td>
                                <td class="fw-bold text-success">$<?php echo number_format($payment['amount'], 2); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $payment['status']; ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $payment['status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" onclick="viewPayment(<?php echo $payment['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if (!empty($payment['mpesa_receipt_number'])): ?>
                                        <button class="btn btn-sm btn-outline-success" onclick="viewReceipt('<?php echo $payment['mpesa_receipt_number']; ?>')">
                                            <i class="fas fa-receipt"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Payout Modal -->
<div class="modal fade" id="payoutModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Payout Requested</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center py-4">
                    <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                    <h5>Your payout request has been submitted!</h5>
                    <p class="text-muted">We'll process your request within 2-3 business days.</p>
                    <hr>
                    <div class="text-start">
                        <p><strong>Request ID:</strong> <span id="requestId"></span></p>
                        <p><strong>Amount:</strong> $<span id="requestAmount"></span></p>
                        <p><strong>Payment Method:</strong> <span id="requestMethod"></span></p>
                        <p><strong>Account:</strong> <span id="requestAccount"></span></p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<!-- Payment Details Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Payment Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="paymentDetails">
                Loading...
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="printDetails()">Print</button>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize chart
let earningsChart;

// Prepare chart data
const chartLabels = <?php echo json_encode(array_column($chart_data, 'period')); ?>;
const chartAmounts = <?php echo json_encode(array_column($chart_data, 'amount')); ?>;
const chartCounts = <?php echo json_encode(array_column($chart_data, 'count')); ?>;

function initChart() {
    const ctx = document.getElementById('earningsChart').getContext('2d');
    
    if (earningsChart) {
        earningsChart.destroy();
    }
    
    earningsChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartLabels,
            datasets: [
                {
                    label: 'Income ($)',
                    data: chartAmounts,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102,126,234,0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#667eea',
                    pointBorderColor: 'white',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 8,
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                },
                {
                    label: 'Jobs Completed',
                    data: chartCounts,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16,185,129,0.1)',
                    borderWidth: 2,
                    borderDash: [5, 5],
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    tension: 0.4,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                },
                tooltip: {
                    backgroundColor: 'rgba(0,0,0,0.8)',
                    titleColor: 'white',
                    bodyColor: 'white',
                    borderColor: '#667eea',
                    borderWidth: 2,
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            if (context.dataset.label.includes('Income')) {
                                label += '$' + context.raw.toFixed(2);
                            } else {
                                label += context.raw + ' jobs';
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    title: {
                        display: true,
                        text: 'Income ($)'
                    },
                    grid: {
                        color: 'rgba(0,0,0,0.05)'
                    }
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    title: {
                        display: true,
                        text: 'Jobs Completed'
                    },
                    grid: {
                        drawOnChartArea: false
                    }
                }
            }
        }
    });
}

// Change timeframe
function changeTimeframe(timeframe) {
    window.location.href = '?timeframe=' + timeframe;
}

// Real-time updates
let updateInterval = setInterval(fetchLatestEarnings, 30000); // Update every 30 seconds

function fetchLatestEarnings() {
    document.getElementById('loadingOverlay').style.display = 'flex';
    
    fetch('<?php echo url("ajax/get-latest-earnings.php"); ?>')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateStats(data.stats);
                document.getElementById('lastUpdated').textContent = new Date().toLocaleTimeString();
            }
        })
        .catch(error => console.error('Error fetching updates:', error))
        .finally(() => {
            document.getElementById('loadingOverlay').style.display = 'none';
        });
}

function updateStats(stats) {
    // Update stat cards
    document.querySelectorAll('.stat-value').forEach((el, index) => {
        switch(index) {
            case 0: el.textContent = '$' + stats.total_earned.toFixed(2); break;
            case 1: el.textContent = '$' + stats.available.toFixed(2); break;
            case 2: el.textContent = '$' + stats.this_month.toFixed(2); break;
            case 3: el.textContent = '$' + stats.pending.toFixed(2); break;
        }
    });
}

// Request payout
document.getElementById('withdrawForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const amount = document.getElementById('withdraw_amount').value;
    const method = document.getElementById('payment_method').value;
    const account = document.getElementById('account_details').value;
    
    if (!amount || amount < 10) {
        showNotification('Please enter a valid amount (minimum $10)', 'error');
        return;
    }
    
    if (!method) {
        showNotification('Please select a payment method', 'error');
        return;
    }
    
    if (!account) {
        showNotification('Please enter account details', 'error');
        return;
    }
    
    // Show loading
    const btn = document.getElementById('withdrawBtn');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
    btn.disabled = true;
    
    // Send request
    const formData = new FormData();
    formData.append('action', 'request_payout');
    formData.append('amount', amount);
    formData.append('method', method);
    formData.append('account', account);
    
    fetch('<?php echo url("ajax/process-payout.php"); ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Show success modal
            document.getElementById('requestId').textContent = data.request_id;
            document.getElementById('requestAmount').textContent = amount;
            document.getElementById('requestMethod').textContent = 
                method === 'mpesa' ? 'M-PESA' : 
                method === 'paypal' ? 'PayPal' : 'Bank Transfer';
            document.getElementById('requestAccount').textContent = account;
            
            const modal = new bootstrap.Modal(document.getElementById('payoutModal'));
            modal.show();
            
            // Reset form
            this.reset();
            
            // Refresh data after 2 seconds
            setTimeout(fetchLatestEarnings, 2000);
        } else {
            showNotification(data.message || 'Failed to request payout', 'error');
        }
    })
    .catch(error => {
        showNotification('An error occurred. Please try again.', 'error');
    })
    .finally(() => {
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
});

// View payment details
function viewPayment(paymentId) {
    const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
    document.getElementById('paymentDetails').innerHTML = 'Loading...';
    modal.show();
    
    fetch('<?php echo url("ajax/get-payment-details.php"); ?>?id=' + paymentId)
        .then(response => response.text())
        .then(html => {
            document.getElementById('paymentDetails').innerHTML = html;
        })
        .catch(error => {
            document.getElementById('paymentDetails').innerHTML = 'Error loading details';
        });
}

// View M-PESA receipt
function viewReceipt(receiptNumber) {
    window.open('https://www.safaricom.co.ke/paymentservices/receipt/' + receiptNumber, '_blank');
}

// Search payments
document.getElementById('searchPayments')?.addEventListener('input', function(e) {
    const search = e.target.value.toLowerCase();
    const rows = document.querySelectorAll('#paymentsTable tbody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(search) ? '' : 'none';
    });
});

// Export data
function exportData() {
    const timeframe = '<?php echo $timeframe; ?>';
    window.location.href = '<?php echo url("ajax/export-earnings.php"); ?>?timeframe=' + timeframe;
}

// Print details
function printDetails() {
    const content = document.getElementById('paymentDetails').innerHTML;
    const originalContent = document.body.innerHTML;
    
    document.body.innerHTML = `
        <div style="padding: 40px;">
            ${content}
        </div>
    `;
    
    window.print();
    document.body.innerHTML = originalContent;
    location.reload();
}

// Show notification
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type} alert-dismissible fade show position-fixed top-0 end-0 m-3`;
    notification.style.zIndex = '9999';
    notification.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(notification);
    
    setTimeout(() => notification.remove(), 5000);
}

// Initialize chart on load
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('earningsChart')) {
        initChart();
    }
});

// Cleanup on page unload
window.addEventListener('beforeunload', function() {
    clearInterval(updateInterval);
});
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>