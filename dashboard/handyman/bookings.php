<?php
// dashboard/handyman/bookings.php
ob_start();
define('PAGE_TITLE', 'My Bookings');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/booking_functions.php';
require_once '../../includes/functions/upload_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$status_filter = $_GET['status'] ?? 'all';
$success_message = '';
$error_message = '';

// Handle booking actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'accept_booking':
            if (isset($_POST['booking_id'])) {
                if (updateBookingStatus($_POST['booking_id'], 'accepted', $user_id, 'handyman')) {
                    $success_message = 'Booking accepted successfully';
                } else {
                    $error_message = 'Failed to accept booking';
                }
            }
            break;
            
        case 'reject_booking':
            if (isset($_POST['booking_id'])) {
                $reason = $_POST['rejection_reason'] ?? '';
                if (updateBookingStatus($_POST['booking_id'], 'rejected', $user_id, 'handyman')) {
                    $success_message = 'Booking rejected';
                } else {
                    $error_message = 'Failed to reject booking';
                }
            }
            break;
            
        case 'start_booking':
            if (isset($_POST['booking_id'])) {
                if (updateBookingStatus($_POST['booking_id'], 'in_progress', $user_id, 'handyman')) {
                    $success_message = 'Booking started successfully';
                } else {
                    $error_message = 'Failed to start booking';
                }
            }
            break;
            
        case 'complete_booking':
            if (isset($_POST['booking_id'])) {
                if (updateBookingStatus($_POST['booking_id'], 'completed', $user_id, 'handyman')) {
                    $success_message = 'Booking marked as completed';
                } else {
                    $error_message = 'Failed to complete booking';
                }
            }
            break;
    }
}

try {
    global $pdo;
    
    $query = "SELECT b.*, 
                     u.id as homeowner_id,
                     u.first_name,
                     u.last_name,
                     u.avatar as homeowner_avatar,
                     u.phone as homeowner_phone,
                     u.email as homeowner_email,
                     u.location as homeowner_location,
                     j.title as job_title,
                     j.description as job_description,
                     j.budget as job_budget,
                     (SELECT COUNT(*) FROM notifications WHERE reference_id = b.id AND user_id = ? AND is_read = 0) as unread_notifications
              FROM bookings b
              JOIN users u ON b.homeowner_id = u.id
              LEFT JOIN jobs j ON b.job_id = j.id
              WHERE b.handyman_id = ?";
    
    $params = [$user_id, $user_id];
    
    if ($status_filter !== 'all') {
        $query .= " AND b.status = ?";
        $params[] = $status_filter;
    }
    
    $query .= " ORDER BY b.created_at DESC";
    
    $stmt = $pdo->prepare($query);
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
        WHERE handyman_id = ?
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Mark booking-related notifications as read
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = 1, read_at = NOW() 
        WHERE user_id = ? AND type IN ('new_booking', 'booking_cancelled', 'booking_completed')
    ");
    $stmt->execute([$user_id]);
    
} catch (PDOException $e) {
    error_log("Bookings error: " . $e->getMessage());
    $bookings = [];
    $stats = [];
}

require_once '../../includes/components/header.php';
?>

<style>
.bookings-wrapper {
    padding: 20px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s;
    cursor: pointer;
    border: 1px solid #e2e8f0;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(102,126,234,0.2);
    border-color: #667eea;
}

.stat-card.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.stat-value {
    font-size: 2rem;
    font-weight: 700;
    line-height: 1.2;
}

.stat-label {
    font-size: 0.9rem;
    text-transform: uppercase;
    opacity: 0.9;
}

.booking-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s;
    border: 1px solid #e2e8f0;
}

.booking-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.1);
    border-color: #667eea;
}

.homeowner-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    background: #f7fafc;
}

.homeowner-avatar[src*="data:image/svg+xml"] {
    object-fit: contain;
    background: transparent;
}

.booking-status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
}

.status-pending { background: rgba(246,173,85,0.1); color: #ed8936; }
.status-accepted { background: rgba(66,153,225,0.1); color: #4299e1; }
.status-in_progress { background: rgba(102,126,234,0.1); color: #667eea; }
.status-completed { background: rgba(72,187,120,0.1); color: #48bb78; }
.status-cancelled { background: rgba(245,101,101,0.1); color: #f56565; }
.status-rejected { background: rgba(245,101,101,0.1); color: #f56565; }

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.btn-action {
    flex: 1;
    padding: 10px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s;
    border: none;
}

.btn-accept {
    background: linear-gradient(135deg, #48bb78, #38a169);
    color: white;
}

.btn-accept:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(72,187,120,0.3);
}

.btn-decline {
    background: #f7fafc;
    color: #f56565;
    border: 2px solid #f56565;
}

.btn-decline:hover {
    background: #f56565;
    color: white;
}

.btn-start {
    background: linear-gradient(135deg, #4299e1, #3182ce);
    color: white;
}

.btn-start:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(66,153,225,0.3);
}

.btn-complete {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.btn-complete:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 20px;
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.filter-tabs {
    background: white;
    border-radius: 15px;
    padding: 10px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.filter-tabs .btn {
    border-radius: 10px;
    padding: 8px 20px;
    margin: 0 5px;
}

.filter-tabs .btn.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.notification-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: #f56565;
    color: white;
    font-size: 0.7rem;
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>

<div class="bookings-wrapper">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="display-5 fw-bold">
            <i class="fas fa-calendar-check me-3 text-primary"></i>
            My Bookings
        </h1>
        <a href="dashboard.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
        </a>
    </div>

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
    <div class="filter-tabs text-center">
        <a href="?status=all" class="btn <?php echo $status_filter === 'all' ? 'active' : 'btn-outline-secondary'; ?>">All</a>
        <a href="?status=pending" class="btn <?php echo $status_filter === 'pending' ? 'active' : 'btn-outline-secondary'; ?>">Pending</a>
        <a href="?status=accepted" class="btn <?php echo $status_filter === 'accepted' ? 'active' : 'btn-outline-secondary'; ?>">Accepted</a>
        <a href="?status=in_progress" class="btn <?php echo $status_filter === 'in_progress' ? 'active' : 'btn-outline-secondary'; ?>">In Progress</a>
        <a href="?status=completed" class="btn <?php echo $status_filter === 'completed' ? 'active' : 'btn-outline-secondary'; ?>">Completed</a>
        <a href="?status=cancelled" class="btn <?php echo $status_filter === 'cancelled' ? 'active' : 'btn-outline-secondary'; ?>">Cancelled</a>
    </div>

    <!-- Bookings List -->
    <?php if (empty($bookings)): ?>
        <div class="empty-state">
            <i class="fas fa-calendar-times"></i>
            <h3>No Bookings Found</h3>
            <p class="text-muted">You don't have any bookings in this category yet.</p>
            <?php if ($status_filter !== 'all'): ?>
                <a href="?status=all" class="btn btn-primary">View All Bookings</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($bookings as $booking): ?>
                <div class="col-md-6">
                    <div class="booking-card position-relative">
                        <?php if ($booking['unread_notifications'] > 0): ?>
                            <span class="notification-badge"><?php echo $booking['unread_notifications']; ?></span>
                        <?php endif; ?>
                        
                        <div class="row">
                            <div class="col-3">
                                <?php
                                $homeowner_avatar_url = getAvatarUrl(
                                    $booking['homeowner_avatar'] ?? null,
                                    $booking['first_name'] ?? '',
                                    $booking['last_name'] ?? '',
                                    80
                                );
                                ?>
                                <img src="<?php echo $homeowner_avatar_url; ?>" 
                                     alt="<?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?>" 
                                     class="homeowner-avatar"
                                     onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($booking['first_name'] ?? '', $booking['last_name'] ?? '', 80); ?>'">
                            </div>
                            <div class="col-9">
                                <h5 class="mb-1"><?php echo htmlspecialchars($booking['job_title'] ?? 'Direct Booking'); ?></h5>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-user me-1"></i>
                                    <?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?>
                                </p>
                                <span class="booking-status status-<?php echo $booking['status']; ?> mb-2">
                                    <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                                </span>
                            </div>
                        </div>

                        <div class="mt-3">
                            <p class="small mb-2">
                                <i class="fas fa-calendar me-2 text-primary"></i>
                                <?php echo date('M d, Y', strtotime($booking['scheduled_date'])); ?> at 
                                <?php echo date('h:i A', strtotime($booking['scheduled_time'])); ?>
                            </p>
                            <p class="small mb-2">
                                <i class="fas fa-clock me-2 text-primary"></i>
                                Duration: <?php echo $booking['duration_hours']; ?> hour(s)
                            </p>
                            <?php if (!empty($booking['location'])): ?>
                                <p class="small mb-2">
                                    <i class="fas fa-map-marker-alt me-2 text-primary"></i>
                                    <?php echo htmlspecialchars($booking['location']); ?>
                                </p>
                            <?php endif; ?>
                            <p class="small mb-0">
                                <i class="fas fa-dollar-sign me-2 text-primary"></i>
                                <?php echo isset($booking['proposed_rate']) ? '$' . number_format($booking['proposed_rate'], 2) . '/hr' : 'Rate not specified'; ?>
                            </p>
                        </div>

                        <?php if (!empty($booking['description'])): ?>
                            <div class="mt-2 p-2 bg-light rounded">
                                <small class="text-muted"><?php echo htmlspecialchars(substr($booking['description'], 0, 100)) . '...'; ?></small>
                            </div>
                        <?php endif; ?>

                        <!-- Action Buttons based on status -->
                        <?php if ($booking['status'] === 'pending'): ?>
                            <div class="action-buttons">
                                <form method="POST" class="d-inline w-100">
                                    <input type="hidden" name="action" value="accept_booking">
                                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                    <button type="submit" class="btn-action btn-accept w-100" onclick="return confirm('Accept this booking?')">
                                        <i class="fas fa-check me-2"></i>Accept
                                    </button>
                                </form>
                                <button class="btn-action btn-decline w-100" onclick="showRejectModal(<?php echo $booking['id']; ?>)">
                                    <i class="fas fa-times me-2"></i>Decline
                                </button>
                            </div>
                            
                        <?php elseif ($booking['status'] === 'accepted'): ?>
                            <div class="action-buttons">
                                <form method="POST" class="d-inline w-100">
                                    <input type="hidden" name="action" value="start_booking">
                                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                    <button type="submit" class="btn-action btn-start w-100" onclick="return confirm('Start this job?')">
                                        <i class="fas fa-play me-2"></i>Start Job
                                    </button>
                                </form>
                            </div>
                            
                        <?php elseif ($booking['status'] === 'in_progress'): ?>
                            <div class="action-buttons">
                                <form method="POST" class="d-inline w-100">
                                    <input type="hidden" name="action" value="complete_booking">
                                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                    <button type="submit" class="btn-action btn-complete w-100" onclick="return confirm('Mark as completed?')">
                                        <i class="fas fa-check-circle me-2"></i>Complete Job
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>

                        <div class="mt-2 text-center">
                            <small class="text-muted">
                                <i class="fas fa-clock me-1"></i>
                                Booked: <?php echo date('M d, Y', strtotime($booking['created_at'])); ?>
                            </small>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="reject_booking">
                <input type="hidden" name="booking_id" id="rejectBookingId">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Booking</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to reject this booking?</p>
                    <div class="mb-3">
                        <label class="form-label">Reason (optional)</label>
                        <textarea class="form-control" name="rejection_reason" rows="3" 
                                  placeholder="Please let the homeowner know why you're declining..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showRejectModal(bookingId) {
    document.getElementById('rejectBookingId').value = bookingId;
    new bootstrap.Modal(document.getElementById('rejectModal')).show();
}

// Auto-refresh for real-time updates (every 30 seconds)
setTimeout(function() {
    location.reload();
}, 30000);
</script>

<?php require_once '../../includes/components/footer.php'; ob_end_flush(); ?>