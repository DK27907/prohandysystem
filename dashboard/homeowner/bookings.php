<?php
/**
 * BOOKINGS PAGE - SIMPLE VERSION
 * View and manage all bookings without payment integration
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Bookings');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/booking_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';
require_once __DIR__ . '/../../includes/functions/rating_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$status_filter = $_GET['status'] ?? 'all';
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

// Helper function to generate clean avatar URL for bookings
function getBookingAvatarUrl($avatar, $first_name, $last_name, $size = 100) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
}

// Handle booking actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'cancel_booking':
            if (isset($_POST['booking_id'])) {
                $booking_id = intval($_POST['booking_id']);
                $reason = trim($_POST['cancellation_reason'] ?? '');
                
                try {
                    global $pdo;
                    
                    // Get booking details
                    $stmt = $pdo->prepare("
                        SELECT b.* 
                        FROM bookings b
                        WHERE b.id = ? AND b.homeowner_id = ?
                    ");
                    $stmt->execute([$booking_id, $user_id]);
                    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$booking) {
                        throw new Exception('Booking not found');
                    }
                    
                    // Check if cancellable
                    if (!in_array($booking['status'], ['pending', 'accepted'])) {
                        throw new Exception('This booking cannot be cancelled');
                    }
                    
                    $pdo->beginTransaction();
                    
                    // Update booking status
                    $stmt = $pdo->prepare("
                        UPDATE bookings 
                        SET status = 'cancelled', 
                            cancellation_reason = ?,
                            cancelled_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$reason, $booking_id]);
                    
                    // Create notification for handyman
                    $stmt = $pdo->prepare("
                        INSERT INTO notifications (user_id, type, message, reference_id, created_at)
                        VALUES (?, 'booking_cancelled', ?, ?, NOW())
                    ");
                    $message = "Booking #{$booking_id} was cancelled" . ($reason ? ": {$reason}" : "");
                    $stmt->execute([$booking['handyman_id'], $message, $booking_id]);
                    
                    $pdo->commit();
                    
                    $_SESSION['success_message'] = 'Booking cancelled successfully';
                    
                } catch (Exception $e) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $_SESSION['error_message'] = 'Failed to cancel booking: ' . $e->getMessage();
                }
                
                header('Location: ' . url('dashboard/homeowner/bookings.php?status=' . $status_filter));
                exit();
            }
            break;
            
        case 'rate_handyman':
            if (isset($_POST['booking_id']) && isset($_POST['rating']) && isset($_POST['review'])) {
                $booking_id = intval($_POST['booking_id']);
                $rating = intval($_POST['rating']);
                $review = trim($_POST['review']);
                
                if ($rating < 1 || $rating > 5) {
                    $_SESSION['error_message'] = 'Please select a valid rating (1-5 stars)';
                } elseif (empty($review)) {
                    $_SESSION['error_message'] = 'Please provide a review comment';
                } else {
                    try {
                        global $pdo;
                        
                        // Get handyman_id from booking
                        $stmt = $pdo->prepare("SELECT handyman_id FROM bookings WHERE id = ?");
                        $stmt->execute([$booking_id]);
                        $handyman_id = $stmt->fetchColumn();
                        
                        if (!$handyman_id) {
                            throw new Exception('Booking not found');
                        }
                        
                        // Check if already rated
                        $stmt = $pdo->prepare("
                            SELECT id FROM handyman_ratings 
                            WHERE booking_id = ? AND homeowner_id = ?
                        ");
                        $stmt->execute([$booking_id, $user_id]);
                        
                        if ($stmt->fetch()) {
                            $_SESSION['error_message'] = 'You have already rated this booking';
                        } else {
                            $stmt = $pdo->prepare("
                                INSERT INTO handyman_ratings 
                                (booking_id, handyman_id, homeowner_id, rating, review, created_at)
                                VALUES (?, ?, ?, ?, ?, NOW())
                            ");
                            $stmt->execute([$booking_id, $handyman_id, $user_id, $rating, $review]);
                            
                            // Update handyman average rating
                            $stmt = $pdo->prepare("
                                UPDATE handyman_profiles 
                                SET rating_avg = (
                                    SELECT AVG(rating) 
                                    FROM handyman_ratings 
                                    WHERE handyman_id = ?
                                )
                                WHERE user_id = ?
                            ");
                            $stmt->execute([$handyman_id, $handyman_id]);
                            
                            $_SESSION['success_message'] = 'Thank you for your review!';
                        }
                    } catch (Exception $e) {
                        $_SESSION['error_message'] = 'Failed to submit review: ' . $e->getMessage();
                    }
                }
                header('Location: ' . url('dashboard/homeowner/bookings.php?status=' . $status_filter));
                exit();
            }
            break;
    }
}

// Get all bookings
try {
    global $pdo;
    
    // Check if necessary tables exist
    $tables_check = $pdo->query("SHOW TABLES");
    $existing_tables = $tables_check->fetchAll(PDO::FETCH_COLUMN);
    $ratings_table_exists = in_array('handyman_ratings', $existing_tables);
    
    $sql = "
        SELECT 
            b.*,
            u.id as handyman_id,
            u.first_name as handyman_first_name,
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar,
            u.phone as handyman_phone,
            u.email as handyman_email,
            hp.business_name,
            hp.hourly_rate,
            hp.rating_avg,
            hp.verification_status as handyman_verification_status,
            j.id as job_id,
            j.title as job_title,
            j.description as job_description,
            j.location as job_location,
            j.budget as job_budget,
            (SELECT COUNT(*) FROM notifications n WHERE n.user_id = ? AND n.is_read = 0) as unread_count
    ";
    
    $params = [$user_id];
    
    if ($ratings_table_exists) {
        $sql .= ", (SELECT COUNT(*) FROM handyman_ratings WHERE booking_id = b.id AND homeowner_id = ?) as has_rated ";
        $params[] = $user_id;
    } else {
        $sql .= ", 0 as has_rated ";
    }
    
    $sql .= "
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.homeowner_id = ?
    ";
    $params[] = $user_id;
    
    if ($status_filter !== 'all') {
        $sql .= " AND b.status = ?";
        $params[] = $status_filter;
    }
    
    $sql .= " ORDER BY b.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get booking statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
        FROM bookings 
        WHERE homeowner_id = ?
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$stats) {
        $stats = [
            'total' => 0, 'pending' => 0, 'accepted' => 0, 
            'in_progress' => 0, 'completed' => 0, 'cancelled' => 0, 'rejected' => 0
        ];
    }
    
    // Mark notifications as read
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = 1, read_at = NOW() 
        WHERE user_id = ? AND type IN ('booking_accepted', 'booking_rejected', 'booking_started', 'booking_completed', 'booking_cancelled')
    ");
    $stmt->execute([$user_id]);
    
} catch (PDOException $e) {
    error_log("Error fetching bookings: " . $e->getMessage());
    $bookings = [];
    $stats = [
        'total' => 0, 'pending' => 0, 'accepted' => 0, 'in_progress' => 0,
        'completed' => 0, 'cancelled' => 0, 'rejected' => 0
    ];
}

// Helper functions
function getStatusClass($status) {
    switch ($status) {
        case 'pending': return 'status-pending';
        case 'accepted': return 'status-accepted';
        case 'in_progress': return 'status-in_progress';
        case 'completed': return 'status-completed';
        case 'cancelled': 
        case 'rejected': return 'status-cancelled';
        default: return '';
    }
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --success: #48bb78;
    --danger: #f56565;
    --warning: #ed8936;
    --info: #4299e1;
    --dark: #2d3748;
    --light: #f7fafc;
    --gray: #718096;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --shadow-sm: 0 2px 4px rgba(0,0,0,0.05);
    --shadow-md: 0 4px 6px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px rgba(102,126,234,0.15);
}

body {
    background: var(--gradient);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

.bookings-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

/* Page Header */
.page-header {
    background: var(--gradient);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-xl);
}

.page-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
    position: relative;
}

.page-title i {
    background: rgba(255,255,255,0.2);
    padding: 10px;
    border-radius: 20px;
    margin-right: 15px;
}

/* Statistics Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    text-align: center;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    cursor: pointer;
    border: 2px solid transparent;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary);
}

.stat-card.active {
    background: var(--gradient);
    color: white;
    border-color: white;
}

.stat-card.active .stat-value,
.stat-card.active .stat-label {
    color: white;
}

.stat-value {
    font-size: 2.2rem;
    font-weight: 700;
    color: var(--dark);
    line-height: 1.2;
}

.stat-label {
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--gray);
    font-weight: 600;
}

/* Filter Tabs */
.filter-tabs {
    background: white;
    border-radius: 15px;
    padding: 10px;
    margin-bottom: 30px;
    box-shadow: var(--shadow-md);
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.filter-tabs .btn {
    border-radius: 10px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.3s;
    flex: 1;
    min-width: 100px;
}

.filter-tabs .btn.active {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-lg);
    border: none;
}

.filter-tabs .btn-outline-secondary {
    border: 2px solid #e2e8f0;
    color: var(--gray);
    background: white;
}

.filter-tabs .btn-outline-secondary:hover {
    background: #e2e8f0;
    color: var(--dark);
}

/* Booking Cards */
.booking-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 2px solid transparent;
    position: relative;
    overflow: hidden;
}

.booking-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary);
}

.booking-card::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 100px;
    height: 100px;
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    border-radius: 50%;
    transform: translate(50px, -50px);
}

.booking-status {
    display: inline-block;
    padding: 6px 16px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    letter-spacing: 0.5px;
    box-shadow: var(--shadow-sm);
}

.status-pending { 
    background: rgba(237, 137, 54, 0.15); 
    color: #c05621; 
    border-left: 3px solid #ed8936;
}
.status-accepted { 
    background: rgba(66, 153, 225, 0.15); 
    color: #2b6cb0; 
    border-left: 3px solid #4299e1;
}
.status-in_progress { 
    background: rgba(102, 126, 234, 0.15); 
    color: #5a67d8; 
    border-left: 3px solid #667eea;
}
.status-completed { 
    background: rgba(72, 187, 120, 0.15); 
    color: #2f855a; 
    border-left: 3px solid #48bb78;
}
.status-cancelled, .status-rejected { 
    background: rgba(245, 101, 101, 0.15); 
    color: #c53030; 
    border-left: 3px solid #f56565;
}

/* Avatar Styles */
.handyman-avatar {
    width: 100px;
    height: 100px;
    border-radius: 20px;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: var(--shadow-lg);
    background: var(--light);
    transition: all 0.3s ease;
}

/* Style for ui-avatars */
.handyman-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.booking-card:hover .handyman-avatar {
    transform: scale(1.05);
    border-color: var(--primary);
}

/* Avatar wrapper */
.avatar-wrapper {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

/* Booking Details */
.booking-details {
    background: var(--light);
    border-radius: 15px;
    padding: 20px;
    margin-top: 15px;
    border: 1px solid #e2e8f0;
}

.detail-row {
    display: flex;
    margin-bottom: 12px;
    padding: 8px 0;
    border-bottom: 1px dashed #e2e8f0;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    width: 130px;
    font-weight: 600;
    color: var(--dark);
    font-size: 0.9rem;
}

.detail-value {
    flex: 1;
    color: #4a5568;
}

.detail-value a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 500;
}

.detail-value a:hover {
    text-decoration: underline;
}

/* Rate Card */
.rate-card {
    background: linear-gradient(135deg, #667eea10 0%, #764ba210 100%);
    border-radius: 15px;
    padding: 15px;
    margin-top: 15px;
    border: 2px dashed var(--primary);
    text-align: center;
}

.rate-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 5px;
}

.rate-label {
    font-size: 0.85rem;
    color: var(--gray);
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.btn-action {
    flex: 1;
    padding: 12px;
    border-radius: 12px;
    font-weight: 600;
    transition: all 0.3s;
    text-align: center;
    text-decoration: none;
    display: inline-block;
    cursor: pointer;
    border: none;
    font-size: 0.9rem;
    min-width: 120px;
}

.btn-cancel {
    background: white;
    color: var(--danger);
    border: 2px solid var(--danger);
}

.btn-cancel:hover {
    background: var(--danger);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(245,101,101,0.3);
}

.btn-message {
    background: var(--info);
    color: white;
}

.btn-message:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(66,153,225,0.3);
}

.btn-rate {
    background: var(--warning);
    color: white;
}

.btn-rate:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(237,137,54,0.3);
}

.btn-disabled {
    background: #e2e8f0;
    color: #a0aec0;
    cursor: not-allowed;
    pointer-events: none;
    opacity: 0.6;
}

/* Rating Stars */
.rating-stars {
    color: #f6ad55;
    font-size: 1rem;
}

.rating-stars i {
    cursor: pointer;
    transition: all 0.2s;
    margin: 0 2px;
}

.rating-stars i:hover {
    transform: scale(1.2);
}

/* Badges */
.verified-badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    background: rgba(72, 187, 120, 0.15);
    color: #2f855a;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
    margin-left: 10px;
    border-left: 2px solid #48bb78;
}

.verified-badge i {
    margin-right: 5px;
    font-size: 0.8rem;
}

.already-rated-badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    background: rgba(72, 187, 120, 0.15);
    color: #2f855a;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
    margin-left: 10px;
    border-left: 2px solid #48bb78;
}

.already-rated-badge i {
    margin-right: 5px;
    color: #48bb78;
}

/* Toast Notifications */
.toast-container {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
}

.toast {
    background: white;
    border-radius: 12px;
    padding: 15px 20px;
    margin-bottom: 10px;
    box-shadow: var(--shadow-xl);
    display: flex;
    align-items: center;
    transform: translateX(400px);
    animation: slideIn 0.3s forwards;
    border-left: 4px solid;
}

.toast.success { border-left-color: var(--success); }
.toast.error { border-left-color: var(--danger); }
.toast.info { border-left-color: var(--info); }
.toast.warning { border-left-color: var(--warning); }

.toast-icon {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
}

.toast.success .toast-icon { background: var(--success); color: white; }
.toast.error .toast-icon { background: var(--danger); color: white; }
.toast.info .toast-icon { background: var(--info); color: white; }
.toast.warning .toast-icon { background: var(--warning); color: white; }

@keyframes slideIn {
    to { transform: translateX(0); }
}

@keyframes slideOut {
    to { transform: translateX(400px); opacity: 0; }
}

/* Loading Spinner */
.spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(255,255,255,.3);
    border-radius: 50%;
    border-top-color: #fff;
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 80px 20px;
    background: white;
    border-radius: 30px;
    box-shadow: var(--shadow-lg);
}

.empty-state i {
    font-size: 5rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 30px;
}

/* Responsive Design */
@media (max-width: 768px) {
    .bookings-wrapper { padding: 20px; }
    .page-title { font-size: 2rem; }
    .handyman-avatar { width: 80px; height: 80px; }
    .detail-label { width: 100px; }
    .filter-tabs .btn { padding: 8px 12px; font-size: 0.9rem; }
    .action-buttons { flex-direction: column; }
    .btn-action { width: 100%; }
}
</style>

<div class="bookings-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-calendar-check"></i>
                    My Bookings
                </h1>
                <p class="lead mb-0">
                    View and manage all your bookings
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-light btn-lg rounded-pill px-4 hover-lift">
                    <i class="fas fa-search me-2"></i>Find Handymen
                </a>
            </div>
        </div>
    </div>

    <!-- Toast Notifications Container -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card <?php echo $status_filter === 'all' ? 'active' : ''; ?>" onclick="window.location.href='?status=all'">
            <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
            <div class="stat-label">Total</div>
        </div>
        <div class="stat-card <?php echo $status_filter === 'pending' ? 'active' : ''; ?>" onclick="window.location.href='?status=pending'">
            <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
            <div class="stat-label">Pending</div>
        </div>
        <div class="stat-card <?php echo $status_filter === 'accepted' ? 'active' : ''; ?>" onclick="window.location.href='?status=accepted'">
            <div class="stat-value"><?php echo $stats['accepted'] ?? 0; ?></div>
            <div class="stat-label">Accepted</div>
        </div>
        <div class="stat-card <?php echo $status_filter === 'in_progress' ? 'active' : ''; ?>" onclick="window.location.href='?status=in_progress'">
            <div class="stat-value"><?php echo $stats['in_progress'] ?? 0; ?></div>
            <div class="stat-label">In Progress</div>
        </div>
        <div class="stat-card <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" onclick="window.location.href='?status=completed'">
            <div class="stat-value"><?php echo $stats['completed'] ?? 0; ?></div>
            <div class="stat-label">Completed</div>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="?status=all" class="btn <?php echo $status_filter === 'all' ? 'active' : 'btn-outline-secondary'; ?>">
            All
        </a>
        <a href="?status=pending" class="btn <?php echo $status_filter === 'pending' ? 'active' : 'btn-outline-secondary'; ?>">
            Pending
        </a>
        <a href="?status=accepted" class="btn <?php echo $status_filter === 'accepted' ? 'active' : 'btn-outline-secondary'; ?>">
            Accepted
        </a>
        <a href="?status=in_progress" class="btn <?php echo $status_filter === 'in_progress' ? 'active' : 'btn-outline-secondary'; ?>">
            In Progress
        </a>
        <a href="?status=completed" class="btn <?php echo $status_filter === 'completed' ? 'active' : 'btn-outline-secondary'; ?>">
            Completed
        </a>
        <a href="?status=cancelled" class="btn <?php echo $status_filter === 'cancelled' ? 'active' : 'btn-outline-secondary'; ?>">
            Cancelled
        </a>
    </div>

    <!-- Bookings List -->
    <div id="bookingsList">
        <?php if (empty($bookings)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No Bookings Found</h3>
                <p>You don't have any bookings yet or no bookings match the selected filter</p>
                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary btn-lg rounded-pill px-5">
                    Find Handymen to Book
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($bookings as $booking): 
                // Calculate rate
                $hourly_rate = $booking['proposed_rate'] ?? $booking['hourly_rate'] ?? 0;
                $total_cost = $hourly_rate * ($booking['duration_hours'] ?? 1);
            ?>
                <div class="booking-card" id="booking-<?php echo $booking['id']; ?>" data-booking-id="<?php echo $booking['id']; ?>" data-status="<?php echo $booking['status']; ?>">
                    <div class="row">
                        <div class="col-md-2 text-center">
                            <div class="avatar-wrapper">
                                <?php
                                $handyman_avatar_url = getBookingAvatarUrl(
                                    $booking['handyman_avatar'] ?? null,
                                    $booking['handyman_first_name'] ?? '',
                                    $booking['handyman_last_name'] ?? '',
                                    100
                                );
                                ?>
                                <img src="<?php echo $handyman_avatar_url; ?>" 
                                     alt="<?php echo htmlspecialchars($booking['handyman_first_name'] . ' ' . $booking['handyman_last_name']); ?>" 
                                     class="handyman-avatar mb-3">
                            </div>
                            <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($booking['handyman_first_name'] . ' ' . $booking['handyman_last_name']); ?></h5>
                            <?php if (!empty($booking['business_name'])): ?>
                                <small class="text-primary d-block mb-2"><?php echo htmlspecialchars($booking['business_name']); ?></small>
                            <?php endif; ?>
                            
                            <?php if ($booking['handyman_verification_status'] === 'verified'): ?>
                                <span class="verified-badge">
                                    <i class="fas fa-check-circle"></i> Verified
                                </span>
                            <?php endif; ?>
                            
                            <div class="rating-stars mt-2" data-handyman-id="<?php echo $booking['handyman_id']; ?>">
                                <?php 
                                $rating = round($booking['rating_avg'] ?? 0);
                                for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="<?php echo $i <= $rating ? 'fas' : 'far'; ?> fa-star"></i>
                                <?php endfor; ?>
                                <span class="ms-1 text-muted small">(<?php echo number_format($booking['rating_avg'] ?? 0, 1); ?>)</span>
                            </div>
                        </div>
                        
                        <div class="col-md-7">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <div>
                                    <h4 class="fw-bold mb-2">
                                        <?php echo !empty($booking['job_title']) ? htmlspecialchars($booking['job_title']) : 'Direct Booking'; ?>
                                    </h4>
                                    <span class="booking-status <?php echo getStatusClass($booking['status']); ?>">
                                        <i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i>
                                        <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                                    </span>
                                    
                                    <?php if ($booking['status'] === 'completed' && isset($booking['has_rated']) && $booking['has_rated'] > 0): ?>
                                        <span class="already-rated-badge">
                                            <i class="fas fa-check-circle"></i> Rated
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="booking-details">
                                <div class="detail-row">
                                    <span class="detail-label">Booking ID:</span>
                                    <span class="detail-value">#<?php echo str_pad($booking['id'], 6, '0', STR_PAD_LEFT); ?></span>
                                </div>
                                
                                <?php if (!empty($booking['job_title'])): ?>
                                    <div class="detail-row">
                                        <span class="detail-label">Job:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($booking['job_title']); ?></span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="detail-row">
                                    <span class="detail-label">Schedule:</span>
                                    <span class="detail-value">
                                        <i class="far fa-calendar-alt me-1 text-primary"></i>
                                        <?php echo date('M d, Y', strtotime($booking['scheduled_date'])); ?>
                                        <i class="far fa-clock ms-3 me-1 text-primary"></i>
                                        <?php echo date('h:i A', strtotime($booking['scheduled_time'])); ?>
                                        (<?php echo $booking['duration_hours']; ?> hrs)
                                    </span>
                                </div>
                                
                                <div class="detail-row">
                                    <span class="detail-label">Location:</span>
                                    <span class="detail-value">
                                        <i class="fas fa-map-marker-alt me-1 text-primary"></i>
                                        <?php echo htmlspecialchars($booking['location'] ?: $booking['job_location'] ?: 'To be confirmed'); ?>
                                    </span>
                                </div>
                                
                                <div class="detail-row">
                                    <span class="detail-label">Contact:</span>
                                    <span class="detail-value">
                                        <a href="tel:<?php echo $booking['handyman_phone']; ?>">
                                            <i class="fas fa-phone me-1"></i><?php echo $booking['handyman_phone']; ?>
                                        </a>
                                        <span class="mx-2">|</span>
                                        <a href="mailto:<?php echo $booking['handyman_email']; ?>">
                                            <i class="fas fa-envelope me-1"></i>Email
                                        </a>
                                    </span>
                                </div>
                                
                                <?php if (!empty($booking['notes'])): ?>
                                    <div class="detail-row">
                                        <span class="detail-label">Notes:</span>
                                        <span class="detail-value"><?php echo nl2br(htmlspecialchars($booking['notes'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="detail-row">
                                    <span class="detail-label">Booked on:</span>
                                    <span class="detail-value">
                                        <i class="far fa-clock me-1"></i>
                                        <?php echo date('M d, Y h:i A', strtotime($booking['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-3">
                            <!-- Rate Card -->
                            <div class="rate-card">
                                <div class="rate-value">$<?php echo number_format($hourly_rate, 2); ?>/hr</div>
                                <div class="rate-label">Hourly Rate</div>
                                <div class="mt-2 pt-2 border-top">
                                    <small class="text-muted">Total estimated: $<?php echo number_format($total_cost, 2); ?></small>
                                </div>
                            </div>
                            
                            <!-- Action Buttons based on status -->
                            <?php if ($booking['status'] === 'pending'): ?>
                                <div class="action-buttons">
                                    <button class="btn-action btn-cancel" onclick="showCancelModal(<?php echo $booking['id']; ?>)">
                                        <i class="fas fa-ban me-2"></i>Cancel
                                    </button>
                                    <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $booking['handyman_id']); ?>" 
                                       class="btn-action btn-message">
                                        <i class="fas fa-comment me-2"></i>Message
                                    </a>
                                </div>
                                
                            <?php elseif ($booking['status'] === 'accepted'): ?>
                                <div class="alert alert-success mb-3">
                                    <i class="fas fa-check-circle me-2"></i>
                                    Booking confirmed! Waiting for job to start.
                                </div>
                                <div class="action-buttons">
                                    <button class="btn-action btn-cancel" onclick="showCancelModal(<?php echo $booking['id']; ?>)">
                                        <i class="fas fa-ban me-2"></i>Cancel
                                    </button>
                                    <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $booking['handyman_id']); ?>" 
                                       class="btn-action btn-message">
                                        <i class="fas fa-comment me-2"></i>Message
                                    </a>
                                </div>
                                
                            <?php elseif ($booking['status'] === 'in_progress'): ?>
                                <div class="alert alert-primary mb-3">
                                    <i class="fas fa-play me-2"></i>
                                    Job in progress
                                </div>
                                <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $booking['handyman_id']); ?>" 
                                   class="btn-action btn-message w-100">
                                    <i class="fas fa-comment me-2"></i>Message Handyman
                                </a>
                                
                            <?php elseif ($booking['status'] === 'completed'): ?>
                                <div class="alert alert-success mb-3">
                                    <i class="fas fa-check-circle me-2"></i>
                                    Job completed
                                </div>
                                
                                <?php 
                                $has_rated = isset($booking['has_rated']) ? $booking['has_rated'] : 0;
                                if ($has_rated == 0 && $booking['handyman_verification_status'] === 'verified'): 
                                ?>
                                    <button class="btn-action btn-rate w-100 mb-2" onclick="showRatingModal(<?php echo $booking['id']; ?>, <?php echo $booking['handyman_id']; ?>)">
                                        <i class="fas fa-star me-2"></i>Rate Handyman
                                    </button>
                                <?php elseif ($has_rated > 0): ?>
                                    <div class="alert alert-info mb-2">
                                        <i class="fas fa-check-circle me-2"></i> Thank you for rating!
                                    </div>
                                <?php endif; ?>
                                
                                <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $booking['handyman_id']); ?>" 
                                   class="btn-action btn-message w-100">
                                    <i class="fas fa-comment me-2"></i>Message
                                </a>
                                
                            <?php elseif ($booking['status'] === 'rejected'): ?>
                                <div class="alert alert-warning mb-3">
                                    <i class="fas fa-times-circle me-2"></i>
                                    Booking rejected
                                    <?php if (!empty($booking['cancellation_reason'])): ?>
                                        <br><small>Reason: <?php echo htmlspecialchars($booking['cancellation_reason']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-2"></i>Find Another
                                </a>
                                
                            <?php elseif ($booking['status'] === 'cancelled'): ?>
                                <div class="alert alert-secondary mb-3">
                                    <i class="fas fa-ban me-2"></i>
                                    Booking cancelled
                                    <?php if (!empty($booking['cancellation_reason'])): ?>
                                        <br><small>Reason: <?php echo htmlspecialchars($booking['cancellation_reason']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-2"></i>Find Another
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Cancellation Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="cancelForm">
                <input type="hidden" name="action" value="cancel_booking">
                <input type="hidden" name="booking_id" id="cancelBookingId">
                <div class="modal-header">
                    <h5 class="modal-title">Cancel Booking</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Are you sure you want to cancel this booking?
                    </div>
                    <p>This action cannot be undone.</p>
                    <div class="mb-3">
                        <label class="form-label">Reason for cancellation (optional)</label>
                        <textarea class="form-control" name="cancellation_reason" rows="3" 
                                  placeholder="Please let us know why you're cancelling..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Cancel Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Rating Modal -->
<div class="modal fade" id="ratingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="ratingForm" action="<?php echo url('dashboard/homeowner/bookings.php?status=' . $status_filter); ?>">
                <input type="hidden" name="action" value="rate_handyman">
                <input type="hidden" name="booking_id" id="ratingBookingId">
                <input type="hidden" name="handyman_id" id="ratingHandymanId">
                <div class="modal-header">
                    <h5 class="modal-title">Rate Your Experience</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <p class="mb-3 fw-bold">How would you rate this handyman?</p>
                        <div class="rating-stars mb-3" id="ratingStars" style="font-size: 2rem;">
                            <i class="far fa-star" data-rating="1"></i>
                            <i class="far fa-star" data-rating="2"></i>
                            <i class="far fa-star" data-rating="3"></i>
                            <i class="far fa-star" data-rating="4"></i>
                            <i class="far fa-star" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="rating" id="ratingValue" value="0">
                        <div id="ratingError" class="text-danger small mt-2" style="display:none;">Please select a rating</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Your Review</label>
                        <textarea class="form-control" name="review" id="review" rows="4" 
                                  placeholder="Share your experience with this handyman. What did they do well? How was their service?" required></textarea>
                        <div id="reviewError" class="text-danger small mt-2" style="display:none;">Please enter a review</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="submitRatingBtn">Submit Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Toast notification system
function showToast(title, message, type = 'info') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${type === 'success' ? 'fa-check' : type === 'error' ? 'fa-exclamation' : type === 'warning' ? 'fa-exclamation-triangle' : 'fa-info'}"></i>
        </div>
        <div class="toast-content">
            <div class="toast-title fw-bold">${title}</div>
            <div class="toast-message small">${message}</div>
        </div>
    `;
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOut 0.3s forwards';
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}

// Cancel booking
function showCancelModal(bookingId) {
    document.getElementById('cancelBookingId').value = bookingId;
    new bootstrap.Modal(document.getElementById('cancelModal')).show();
}

// Rating functionality
function showRatingModal(bookingId, handymanId) {
    document.getElementById('ratingBookingId').value = bookingId;
    document.getElementById('ratingHandymanId').value = handymanId;
    document.getElementById('ratingValue').value = 0;
    document.getElementById('review').value = '';
    
    const stars = document.querySelectorAll('#ratingStars i');
    stars.forEach(star => {
        star.className = 'far fa-star';
    });
    
    document.getElementById('ratingError').style.display = 'none';
    document.getElementById('reviewError').style.display = 'none';
    
    new bootstrap.Modal(document.getElementById('ratingModal')).show();
}

// Star rating system
document.addEventListener('DOMContentLoaded', function() {
    const ratingStars = document.getElementById('ratingStars');
    if (ratingStars) {
        const stars = ratingStars.querySelectorAll('i');
        const ratingInput = document.getElementById('ratingValue');
        
        stars.forEach(star => {
            star.addEventListener('mouseover', function() {
                const rating = this.dataset.rating;
                highlightStars(rating);
            });
            
            star.addEventListener('mouseout', function() {
                const currentRating = ratingInput.value;
                highlightStars(currentRating);
            });
            
            star.addEventListener('click', function() {
                const rating = this.dataset.rating;
                ratingInput.value = rating;
                highlightStars(rating);
                document.getElementById('ratingError').style.display = 'none';
            });
        });
        
        function highlightStars(rating) {
            stars.forEach((star, index) => {
                if (index < rating) {
                    star.className = 'fas fa-star';
                } else {
                    star.className = 'far fa-star';
                }
            });
        }
    }
});

// Form submission handling
document.getElementById('cancelForm')?.addEventListener('submit', function(e) {
    const submitBtn = this.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<span class="spinner"></span> Processing...';
    submitBtn.disabled = true;
});

document.getElementById('ratingForm')?.addEventListener('submit', function(e) {
    const rating = document.getElementById('ratingValue').value;
    const review = document.getElementById('review').value.trim();
    let isValid = true;
    
    document.getElementById('ratingError').style.display = 'none';
    document.getElementById('reviewError').style.display = 'none';
    
    if (rating === '0') {
        e.preventDefault();
        document.getElementById('ratingError').style.display = 'block';
        isValid = false;
    }
    
    if (review === '') {
        e.preventDefault();
        document.getElementById('reviewError').style.display = 'block';
        isValid = false;
    }
    
    if (isValid) {
        const submitBtn = document.getElementById('submitRatingBtn');
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Submitting...';
        submitBtn.disabled = true;
    }
});
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>