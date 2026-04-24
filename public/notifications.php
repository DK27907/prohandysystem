<?php
/**
 * NOTIFICATIONS PAGE
 * Displays all user notifications with read/unread status
 * Allows marking as read and clearing notifications
 */

// Start output buffering
ob_start();

// Define page title
define('PAGE_TITLE', 'Notifications');

// Required includes - Fix paths
require_once __DIR__ . '/includes/config/constants.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/config/session.php';
require_once __DIR__ . '/includes/functions/profile_functions.php';

// Require login
requireLogin();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? '';

// Debug - Remove after testing
error_log("Current user role from session: " . $user_role);

// If role is not set or empty, try to determine from database
if (empty($user_role)) {
    try {
        global $pdo;
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_role = $stmt->fetchColumn();
        $_SESSION['user_role'] = $user_role; // Store it back in session
        error_log("User role from database: " . $user_role);
    } catch (PDOException $e) {
        error_log("Error fetching user role: " . $e->getMessage());
    }
}

// Handle POST actions
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        global $pdo;
        
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'mark_read':
                    if (isset($_POST['notification_id'])) {
                        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?");
                        $stmt->execute([$_POST['notification_id'], $user_id]);
                        
                        if ($stmt->rowCount() > 0) {
                            $success_message = 'Notification marked as read';
                        }
                    }
                    break;
                    
                case 'mark_all_read':
                    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0");
                    $stmt->execute([$user_id]);
                    $success_message = 'All notifications marked as read';
                    break;
                    
                case 'delete':
                    if (isset($_POST['notification_id'])) {
                        $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
                        $stmt->execute([$_POST['notification_id'], $user_id]);
                        
                        if ($stmt->rowCount() > 0) {
                            $success_message = 'Notification deleted';
                        }
                    }
                    break;
                    
                case 'delete_all':
                    $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    $success_message = 'All notifications cleared';
                    break;
                    
                case 'delete_all_read':
                    $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND is_read = 1");
                    $stmt->execute([$user_id]);
                    $success_message = 'All read notifications cleared';
                    break;
            }
        }
    } catch (PDOException $e) {
        $error_message = 'Database error: ' . $e->getMessage();
        error_log("Notifications error: " . $e->getMessage());
    }
}

// Get notifications with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$per_page = 20;
$offset = ($page - 1) * $per_page;

try {
    global $pdo;
    
    // Build query based on filter
    $count_sql = "SELECT COUNT(*) as total FROM notifications WHERE user_id = ?";
    $sql = "SELECT * FROM notifications WHERE user_id = ?";
    $params = [$user_id];
    
    if ($filter === 'unread') {
        $count_sql .= " AND is_read = 0";
        $sql .= " AND is_read = 0";
    } elseif ($filter === 'read') {
        $count_sql .= " AND is_read = 1";
        $sql .= " AND is_read = 1";
    }
    
    // Get total count
    $countStmt = $pdo->prepare($count_sql);
    $countStmt->execute($params);
    $total_notifications = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_notifications / $per_page);
    
    // Get notifications with pagination
    $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($params, [$per_page, $offset]));
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unread count for header
    $unreadStmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $unreadStmt->execute([$user_id]);
    $unread_count = $unreadStmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Get counts for tabs
    $totalStmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ?");
    $totalStmt->execute([$user_id]);
    $total_count = $totalStmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $readStmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 1");
    $readStmt->execute([$user_id]);
    $read_count = $readStmt->fetch(PDO::FETCH_ASSOC)['count'];
    
} catch (PDOException $e) {
    error_log("Error fetching notifications: " . $e->getMessage());
    $notifications = [];
    $total_notifications = 0;
    $total_pages = 0;
    $unread_count = 0;
    $total_count = 0;
    $read_count = 0;
}

// Get user data for header
$user = getUserProfile($user_id);

// FIXED: Determine dashboard URL based on ACTUAL user role
error_log("Final user role for dashboard URL: " . $user_role);

if ($user_role === 'admin') {
    $dashboard_url = '/handyman_platform/dashboard/admin/dashboard.php';
    $dashboard_text = 'Admin Dashboard';
} elseif ($user_role === 'handyman') {
    $dashboard_url = '/handyman_platform/dashboard/handyman/dashboard.php';
    $dashboard_text = 'Handyman Dashboard';
} else {
    // Default to homeowner if role is empty or anything else
    $dashboard_url = '/handyman_platform/dashboard/homeowner/dashboard.php';
    $dashboard_text = 'Homeowner Dashboard';
}

// Also fix the "Go to Dashboard" button in empty state
$empty_state_dashboard_url = $dashboard_url;

// Include header
require_once __DIR__ . '/includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #27ae60;
    --warning: #f39c12;
    --danger: #e74c3c;
    --info: #3498db;
    --dark: #2c3e50;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
}

.notifications-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

/* Page Header */
.page-header {
    background: white;
    border-radius: 2rem;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
    position: relative;
}

.page-header::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient);
}

.page-title {
    font-size: 2rem;
    font-weight: 800;
    color: var(--dark);
    margin: 0;
}

/* Stats Cards */
.stat-card {
    background: white;
    border-radius: 1.5rem;
    padding: 20px;
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 15px;
    height: 100%;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: white;
}

.stat-icon.total { background: var(--gradient); }
.stat-icon.unread { background: linear-gradient(135deg, #f39c12, #e67e22); }
.stat-icon.read { background: linear-gradient(135deg, #27ae60, #2ecc71); }

.stat-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--dark);
    line-height: 1.2;
}

.stat-label {
    color: #7f8c8d;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.btn-action {
    padding: 10px 20px;
    border-radius: 9999px;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
}

.btn-mark-read {
    background: rgba(52,152,219,0.1);
    color: var(--info);
}

.btn-mark-read:hover {
    background: var(--info);
    color: white;
}

.btn-delete-all {
    background: rgba(231,76,60,0.1);
    color: var(--danger);
}

.btn-delete-all:hover {
    background: var(--danger);
    color: white;
}

/* Filter Tabs */
.filter-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.filter-tab {
    padding: 8px 20px;
    border-radius: 9999px;
    background: white;
    color: var(--dark);
    text-decoration: none;
    font-weight: 500;
    border: 1px solid #e2e8f0;
    transition: all 0.3s ease;
}

.filter-tab:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
}

.filter-tab.active {
    background: var(--gradient);
    color: white;
    border-color: transparent;
}

.filter-tab .badge {
    margin-left: 8px;
}

/* Notification Items */
.notification-item {
    background: white;
    border-radius: 1.5rem;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
    display: flex;
    gap: 15px;
    border-left: 4px solid transparent;
    transition: all 0.3s ease;
}

.notification-item:hover {
    transform: translateX(5px);
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
}

.notification-item.unread {
    border-left-color: var(--primary);
    background: linear-gradient(to right, rgba(102,126,234,0.02), white);
}

.notification-icon {
    width: 50px;
    height: 50px;
    border-radius: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: white;
    flex-shrink: 0;
}

.notification-icon.primary { background: var(--gradient); }
.notification-icon.success { background: linear-gradient(135deg, #27ae60, #2ecc71); }
.notification-icon.warning { background: linear-gradient(135deg, #f39c12, #e67e22); }
.notification-icon.danger { background: linear-gradient(135deg, #e74c3c, #c0392b); }
.notification-icon.info { background: linear-gradient(135deg, #3498db, #2980b9); }

.notification-content {
    flex: 1;
}

.notification-title {
    font-weight: 700;
    color: var(--dark);
    font-size: 1.1rem;
    margin-bottom: 5px;
}

.notification-time {
    font-size: 0.85rem;
    color: #95a5a6;
    display: flex;
    align-items: center;
    gap: 5px;
}

.notification-message {
    color: #7f8c8d;
    margin: 10px 0;
    line-height: 1.6;
}

.notification-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 10px;
}

.notification-type {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
}

.notification-type.booking {
    background: rgba(52,152,219,0.1);
    color: var(--info);
}

.notification-type.message {
    background: rgba(155,89,182,0.1);
    color: #9b59b6;
}

.notification-type.payment {
    background: rgba(46,204,113,0.1);
    color: var(--success);
}

.notification-actions {
    display: flex;
    gap: 8px;
}

.btn-notification {
    width: 32px;
    height: 32px;
    border-radius: 0.5rem;
    border: none;
    background: transparent;
    color: #95a5a6;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-notification:hover {
    background: rgba(52,152,219,0.1);
    color: var(--info);
    transform: scale(1.1);
}

.btn-notification.delete:hover {
    background: rgba(231,76,60,0.1);
    color: var(--danger);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 2rem;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: #95a5a6;
    margin-bottom: 20px;
}

/* Pagination */
.pagination {
    margin-top: 30px;
    justify-content: center;
}

.page-link {
    border: none;
    padding: 10px 15px;
    margin: 0 5px;
    border-radius: 0.5rem;
    color: var(--dark);
    font-weight: 500;
    transition: all 0.3s ease;
}

.page-link:hover {
    background: var(--gradient);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
}

.page-item.active .page-link {
    background: var(--gradient);
    color: white;
}

/* Alerts */
.alert {
    border-radius: 1rem;
    padding: 1rem 1.5rem;
    margin-bottom: 20px;
    border-left: 4px solid transparent;
}

.alert-success {
    border-left-color: var(--success);
    background: rgba(39,174,96,0.1);
    color: var(--success);
}

.alert-danger {
    border-left-color: var(--danger);
    background: rgba(231,76,60,0.1);
    color: var(--danger);
}

/* Back Link */
.back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--dark);
    text-decoration: none;
    font-weight: 500;
    margin-bottom: 20px;
    padding: 8px 16px;
    background: white;
    border-radius: 9999px;
    transition: all 0.3s ease;
}

.back-link:hover {
    background: var(--gradient);
    color: white;
    transform: translateX(-5px);
}

/* Responsive */
@media (max-width: 768px) {
    .notifications-wrapper { padding: 20px; }
    .page-title { font-size: 1.5rem; }
    .notification-item { flex-direction: column; }
    .action-buttons { justify-content: flex-start; }
    .stat-card { padding: 15px; }
    .stat-value { font-size: 1.5rem; }
}
</style>

<div class="notifications-wrapper">
    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Back to Dashboard Link - FIXED with correct role -->
    <a href="<?php echo $dashboard_url; ?>" class="back-link">
        <i class="fas fa-arrow-left"></i> Back to <?php echo $dashboard_text; ?>
    </a>

    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-6">
                <h1 class="page-title">
                    <i class="fas fa-bell me-3" style="color: var(--primary);"></i>
                    Notifications
                </h1>
            </div>
            <div class="col-md-6">
                <?php if (!empty($notifications)): ?>
                <div class="action-buttons">
                    <?php if ($unread_count > 0): ?>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="btn-action btn-mark-read" onclick="return confirm('Mark all notifications as read?')">
                            <i class="fas fa-check-double me-2"></i>Mark All Read
                        </button>
                    </form>
                    <?php endif; ?>
                    
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="delete_all">
                        <button type="submit" class="btn-action btn-delete-all" onclick="return confirm('Are you sure you want to delete ALL notifications? This action cannot be undone.')">
                            <i class="fas fa-trash me-2"></i>Clear All
                        </button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-bell"></i>
                </div>
                <div>
                    <div class="stat-value"><?php echo number_format($total_count); ?></div>
                    <div class="stat-label">Total Notifications</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon unread">
                    <i class="fas fa-circle"></i>
                </div>
                <div>
                    <div class="stat-value"><?php echo number_format($unread_count); ?></div>
                    <div class="stat-label">Unread</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon read">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div>
                    <div class="stat-value"><?php echo number_format($read_count); ?></div>
                    <div class="stat-label">Read</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="?filter=all" class="filter-tab <?php echo ($filter === 'all') ? 'active' : ''; ?>">
            All <span class="badge bg-secondary"><?php echo $total_count; ?></span>
        </a>
        <a href="?filter=unread" class="filter-tab <?php echo ($filter === 'unread') ? 'active' : ''; ?>">
            Unread <span class="badge bg-warning text-white"><?php echo $unread_count; ?></span>
        </a>
        <a href="?filter=read" class="filter-tab <?php echo ($filter === 'read') ? 'active' : ''; ?>">
            Read <span class="badge bg-success"><?php echo $read_count; ?></span>
        </a>
    </div>

    <!-- Notifications List -->
    <div class="notifications-list">
        <?php if (empty($notifications)): ?>
            <div class="empty-state">
                <i class="fas fa-bell-slash"></i>
                <h3>No Notifications</h3>
                <p>You're all caught up! Check back later for updates.</p>
                <a href="<?php echo $empty_state_dashboard_url; ?>" class="btn btn-primary rounded-pill px-4">
                    <i class="fas fa-home me-2"></i>Go to <?php echo $dashboard_text; ?>
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $notification): 
                // Simple type detection
                $type_class = 'primary';
                $icon = 'fa-bell';
                
                if (strpos(strtolower($notification['title'] ?? ''), 'booking') !== false || 
                    strpos(strtolower($notification['type'] ?? ''), 'booking') !== false) {
                    $type_class = 'info';
                    $icon = 'fa-calendar-check';
                } elseif (strpos(strtolower($notification['title'] ?? ''), 'payment') !== false || 
                          strpos(strtolower($notification['type'] ?? ''), 'payment') !== false) {
                    $type_class = 'success';
                    $icon = 'fa-dollar-sign';
                } elseif (strpos(strtolower($notification['title'] ?? ''), 'message') !== false || 
                          strpos(strtolower($notification['type'] ?? ''), 'message') !== false) {
                    $type_class = 'warning';
                    $icon = 'fa-envelope';
                }
            ?>
                <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>">
                    <div class="notification-icon <?php echo $type_class; ?>">
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    
                    <div class="notification-content">
                        <div class="d-flex justify-content-between align-items-start">
                            <h5 class="notification-title"><?php echo htmlspecialchars($notification['title'] ?? 'Notification'); ?></h5>
                            <span class="notification-time">
                                <i class="far fa-clock"></i>
                                <?php echo date('M d, H:i', strtotime($notification['created_at'])); ?>
                            </span>
                        </div>
                        
                        <div class="notification-message">
                            <?php echo nl2br(htmlspecialchars($notification['message'] ?? '')); ?>
                        </div>
                        
                        <div class="notification-footer">
                            <span class="notification-type <?php echo $type_class; ?>">
                                <?php echo ucfirst($notification['type'] ?? 'general'); ?>
                            </span>
                            
                            <div class="notification-actions">
                                <?php if (!$notification['is_read']): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                        <button type="submit" class="btn-notification" title="Mark as read">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                
                                <?php if (!empty($notification['link'])): ?>
                                    <a href="<?php echo $notification['link']; ?>" class="btn-notification" title="View details">
                                        <i class="fas fa-external-link-alt"></i>
                                    </a>
                                <?php endif; ?>
                                
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                    <button type="submit" class="btn-notification delete" title="Delete" onclick="return confirm('Delete this notification?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Notifications pagination" class="mt-4">
                    <ul class="pagination">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>&filter=<?php echo $filter; ?>" <?php echo $page <= 1 ? 'tabindex="-1"' : ''; ?>>
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&filter=<?php echo $filter; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>&filter=<?php echo $filter; ?>" <?php echo $page >= $total_pages ? 'tabindex="-1"' : ''; ?>>
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Footer -->
<?php require_once __DIR__ . '/includes/components/footer.php'; ?>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
$(document).ready(function() {
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        $('.alert').fadeOut('slow');
    }, 5000);
    
    // Confirm before deleting all notifications
    $('form:has(input[value="delete_all"])').submit(function() {
        return confirm('Are you sure you want to delete ALL notifications? This action cannot be undone.');
    });
});
</script>

</body>
</html>
<?php ob_end_flush(); ?>