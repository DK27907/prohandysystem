<?php
// dashboard/handyman/schedule.php
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Schedule');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/notification_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$message = '';
$message_type = '';

// Get session messages
if (isset($_SESSION['success_message'])) {
    $message = $_SESSION['success_message'];
    $message_type = 'success';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $message = $_SESSION['error_message'];
    $message_type = 'danger';
    unset($_SESSION['error_message']);
}

// Get view type
$view = $_GET['view'] ?? 'list';
$selected_date = $_GET['date'] ?? date('Y-m-d');

// Get ALL jobs and bookings for the handyman - SIMPLIFIED QUERY
try {
    global $pdo;
    
    // Get all jobs assigned to this handyman
    $jobsStmt = $pdo->prepare("
        SELECT 
            j.*, 
            'job' as item_type,
            u.id as client_id,
            u.first_name, 
            u.last_name, 
            u.phone, 
            u.email, 
            u.location as client_location,
            CONCAT(u.first_name, ' ', u.last_name) as client_name,
            NULL as booking_id
        FROM jobs j
        JOIN users u ON j.homeowner_id = u.id
        WHERE j.handyman_id = ? 
        ORDER BY j.scheduled_date ASC, j.scheduled_time ASC
    ");
    $jobsStmt->execute([$user_id]);
    $all_jobs = $jobsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all bookings for this handyman
    $bookingsStmt = $pdo->prepare("
        SELECT 
            b.*,
            'booking' as item_type,
            u.id as client_id,
            u.first_name, 
            u.last_name, 
            u.phone, 
            u.email, 
            u.location as client_location,
            CONCAT(u.first_name, ' ', u.last_name) as client_name,
            b.id as booking_id,
            b.description as title
        FROM bookings b
        JOIN users u ON b.homeowner_id = u.id
        WHERE b.handyman_id = ? 
        ORDER BY b.scheduled_date ASC, b.scheduled_time ASC
    ");
    $bookingsStmt->execute([$user_id]);
    $all_bookings = $bookingsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Merge all items
    $all_items = array_merge($all_jobs, $all_bookings);
    
    // Sort by date and time
    usort($all_items, function($a, $b) {
        $date_a = strtotime($a['scheduled_date'] . ' ' . ($a['scheduled_time'] ?? '00:00:00'));
        $date_b = strtotime($b['scheduled_date'] . ' ' . ($b['scheduled_time'] ?? '00:00:00'));
        return $date_a - $date_b;
    });
    
    // Debug: Log what we found
    error_log("Found " . count($all_jobs) . " jobs and " . count($all_bookings) . " bookings for handyman ID: " . $user_id);
    
    // Filter upcoming items (future dates + active statuses)
    $upcoming_items = array_filter($all_items, function($item) {
        $item_date = strtotime($item['scheduled_date']);
        $today = strtotime(date('Y-m-d'));
        
        // Include if date is today or future
        $is_future_or_today = $item_date >= $today;
        
        // Include active statuses
        $active_statuses = ['assigned', 'accepted', 'confirmed', 'in_progress', 'pending'];
        $is_active = in_array($item['status'], $active_statuses);
        
        return $is_future_or_today && $is_active;
    });
    
    // Filter past items
    $past_items = array_filter($all_items, function($item) {
        $item_date = strtotime($item['scheduled_date']);
        $today = strtotime(date('Y-m-d'));
        
        return $item_date < $today || in_array($item['status'], ['completed', 'cancelled']);
    });
    
    // Today's items
    $today_items = array_filter($all_items, function($item) {
        return $item['scheduled_date'] === date('Y-m-d');
    });
    
    // Get availability
    $availStmt = $pdo->prepare("
        SELECT * FROM handyman_availability 
        WHERE user_id = ? AND is_available = 1
        ORDER BY day_of_week
    ");
    $availStmt->execute([$user_id]);
    $availability = $availStmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Schedule error: " . $e->getMessage());
    $all_items = [];
    $upcoming_items = [];
    $past_items = [];
    $today_items = [];
    $availability = [];
}

require_once '../../includes/components/header.php';
?>

<style>
/* Modern Schedule Styling */
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #3b82f6;
    --dark: #1f2937;
    --light: #f9fafb;
    --gray: #6b7280;
    --gray-light: #e5e7eb;
}

body {
    background: var(--gradient);
    min-height: 100vh;
}

.schedule-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

/* Header */
.schedule-header {
    background: var(--gradient);
    border-radius: 30px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 20px 40px rgba(102,126,234,0.3);
}

.schedule-header::before {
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

.schedule-header h1 {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

.schedule-header h1 i {
    background: rgba(255,255,255,0.2);
    padding: 10px;
    border-radius: 20px;
    margin-right: 15px;
}

/* Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    transition: all 0.3s;
    cursor: pointer;
    border: 1px solid var(--gray-light);
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(102,126,234,0.2);
    border-color: var(--primary);
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-bottom: 15px;
    background: var(--gradient);
    color: white;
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
}

/* View Tabs */
.view-tabs {
    background: white;
    border-radius: 15px;
    padding: 10px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    display: flex;
    gap: 10px;
}

.view-tab {
    flex: 1;
    padding: 12px 20px;
    border-radius: 10px;
    text-decoration: none;
    color: var(--dark);
    font-weight: 600;
    text-align: center;
    transition: all 0.3s;
}

.view-tab:hover {
    background: var(--light);
    color: var(--primary);
}

.view-tab.active {
    background: var(--gradient);
    color: white;
}

.view-tab i {
    margin-right: 8px;
}

/* Item Cards */
.item-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    border-left: 4px solid var(--primary);
    transition: all 0.3s;
}

.item-card:hover {
    transform: translateX(5px);
    box-shadow: 0 10px 25px rgba(102,126,234,0.15);
}

.item-card.job { border-left-color: var(--primary); }
.item-card.booking { border-left-color: var(--success); }

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 10px;
}

.item-type {
    background: rgba(102,126,234,0.1);
    color: var(--primary);
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
}

.item-type.booking {
    background: rgba(16,185,129,0.1);
    color: var(--success);
}

.item-status {
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
}

.status-assigned { background: rgba(59,130,246,0.1); color: #1d4ed8; }
.status-accepted { background: rgba(59,130,246,0.1); color: #1d4ed8; }
.status-confirmed { background: rgba(59,130,246,0.1); color: #1d4ed8; }
.status-in_progress { background: rgba(16,185,129,0.1); color: #0b8e5e; }
.status-pending { background: rgba(245,158,11,0.1); color: #b45309; }
.status-completed { background: rgba(16,185,129,0.1); color: #0b8e5e; }
.status-cancelled { background: rgba(239,68,68,0.1); color: #b91c1c; }

.item-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 10px;
}

.item-details {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
    color: var(--gray);
    font-size: 0.95rem;
}

.item-detail {
    display: flex;
    align-items: center;
    gap: 8px;
}

.item-detail i {
    width: 16px;
    color: var(--primary);
}

.item-actions {
    display: flex;
    gap: 10px;
    padding-top: 15px;
    border-top: 1px solid var(--gray-light);
}

.btn-action {
    padding: 8px 20px;
    border-radius: 50px;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
    border: none;
    cursor: pointer;
}

.btn-primary {
    background: var(--gradient);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.btn-outline {
    background: transparent;
    border: 1px solid var(--primary);
    color: var(--primary);
}

.btn-outline:hover {
    background: var(--primary);
    color: white;
}

/* Contact Info */
.contact-info {
    background: var(--light);
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    display: none;
}

.contact-info.show {
    display: block;
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.contact-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid var(--gray-light);
}

.contact-item:last-child {
    border-bottom: none;
}

.contact-item i {
    width: 20px;
    color: var(--primary);
}

.contact-item a {
    color: var(--dark);
    text-decoration: none;
}

.contact-item a:hover {
    color: var(--primary);
}

/* Availability Card */
.availability-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.availability-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid var(--gray-light);
}

.availability-item:last-child {
    border-bottom: none;
}

.availability-day {
    font-weight: 600;
    text-transform: capitalize;
}

.availability-time {
    color: var(--primary);
}

.available-badge {
    background: rgba(16,185,129,0.1);
    color: var(--success);
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.empty-state i {
    font-size: 4rem;
    color: var(--gray-light);
    margin-bottom: 20px;
}

.empty-state h3 {
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 20px;
}

/* Day View Navigation */
.day-navigation {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    background: white;
    padding: 15px;
    border-radius: 15px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.nav-btn {
    background: var(--light);
    border: none;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    color: var(--dark);
    cursor: pointer;
    transition: all 0.3s;
}

.nav-btn:hover {
    background: var(--gradient);
    color: white;
}

.current-date {
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--dark);
}

/* Responsive */
@media (max-width: 768px) {
    .schedule-wrapper { padding: 20px; }
    .stats-grid { grid-template-columns: repeat(2, 1fr); }
    .view-tabs { flex-direction: column; }
    .item-details { flex-direction: column; gap: 8px; }
    .item-actions { flex-direction: column; }
    .btn-action { width: 100%; justify-content: center; }
}
</style>

<div class="schedule-wrapper">
    <!-- Header -->
    <div class="schedule-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1>
                    <i class="fas fa-calendar-alt"></i>
                    My Schedule
                </h1>
                <p class="lead mb-0">Manage your upcoming jobs and bookings</p>
            </div>
            <a href="dashboard.php" class="btn btn-light btn-lg rounded-pill px-4">
                <i class="fas fa-arrow-left me-2"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Messages -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card" onclick="window.location.href='?view=list'">
            <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
            <div class="stat-value"><?php echo count($upcoming_items); ?></div>
            <div class="stat-label">Upcoming</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?view=day&date=<?php echo date('Y-m-d'); ?>'">
            <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
            <div class="stat-value"><?php echo count($today_items); ?></div>
            <div class="stat-label">Today</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?view=list&filter=in_progress'">
            <div class="stat-icon"><i class="fas fa-spinner"></i></div>
            <div class="stat-value">
                <?php 
                $in_progress = array_filter($all_items, function($item) {
                    return $item['status'] === 'in_progress';
                });
                echo count($in_progress);
                ?>
            </div>
            <div class="stat-label">In Progress</div>
        </div>
        <div class="stat-card" onclick="window.location.href='<?php echo url('dashboard/handyman/availability.php'); ?>'">
            <div class="stat-icon"><i class="fas fa-clock"></i></div>
            <div class="stat-value"><?php echo count($availability); ?></div>
            <div class="stat-label">Available Days</div>
        </div>
    </div>

    <!-- View Tabs -->
    <div class="view-tabs">
        <a href="?view=list" class="view-tab <?php echo $view === 'list' ? 'active' : ''; ?>">
            <i class="fas fa-list"></i> List View
        </a>
        <a href="?view=day&date=<?php echo date('Y-m-d'); ?>" class="view-tab <?php echo $view === 'day' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-day"></i> Day View
        </a>
        <a href="?view=week" class="view-tab <?php echo $view === 'week' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-week"></i> Week View
        </a>
    </div>

    <?php if ($view === 'day'): ?>
        <!-- Day View -->
        <div class="day-navigation">
            <button class="nav-btn" onclick="changeDate(-1)"><i class="fas fa-chevron-left"></i></button>
            <span class="current-date"><?php echo date('F j, Y', strtotime($selected_date)); ?></span>
            <button class="nav-btn" onclick="changeDate(1)"><i class="fas fa-chevron-right"></i></button>
        </div>

        <?php
        $day_items = array_filter($all_items, function($item) use ($selected_date) {
            return $item['scheduled_date'] === $selected_date;
        });
        ?>

        <?php if (empty($day_items)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No items scheduled</h3>
                <p>You have no jobs or bookings scheduled for <?php echo date('F j, Y', strtotime($selected_date)); ?></p>
                <button class="btn btn-primary" onclick="changeDate(0, 'today')">
                    <i class="fas fa-calendar-day me-2"></i>Go to Today
                </button>
            </div>
        <?php else: ?>
            <?php foreach ($day_items as $item): ?>
                <div class="item-card <?php echo $item['item_type']; ?>">
                    <div class="item-header">
                        <span class="item-type <?php echo $item['item_type']; ?>">
                            <i class="fas fa-<?php echo $item['item_type'] === 'job' ? 'briefcase' : 'calendar-check'; ?> me-1"></i>
                            <?php echo ucfirst($item['item_type']); ?>
                        </span>
                        <span class="item-status status-<?php echo str_replace('_', '-', $item['status']); ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?>
                        </span>
                    </div>
                    
                    <h4 class="item-title"><?php echo htmlspecialchars($item['title'] ?? $item['description']); ?></h4>
                    
                    <div class="item-details">
                        <div class="item-detail">
                            <i class="fas fa-clock"></i>
                            <?php echo date('h:i A', strtotime($item['scheduled_time'])); ?>
                        </div>
                        <div class="item-detail">
                            <i class="fas fa-user"></i>
                            <?php echo htmlspecialchars($item['client_name']); ?>
                        </div>
                        <div class="item-detail">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo htmlspecialchars($item['client_location'] ?? 'Location not specified'); ?>
                        </div>
                    </div>

                    <div class="item-actions">
                        <button class="btn-action btn-outline" onclick="toggleContact('<?php echo $item['item_type']; ?>', <?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>)">
                            <i class="fas fa-phone"></i> Contact
                        </button>
                        <a href="<?php echo url($item['item_type'] === 'job' ? 'dashboard/handyman/job-details.php' : 'dashboard/handyman/booking-details.php'); ?>?id=<?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>" 
                           class="btn-action btn-primary">
                            <i class="fas fa-eye"></i> Details
                        </a>
                    </div>

                    <!-- Contact Info -->
                    <div id="contact-<?php echo $item['item_type']; ?>-<?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>" class="contact-info">
                        <div class="contact-item">
                            <i class="fas fa-phone"></i>
                            <a href="tel:<?php echo htmlspecialchars($item['phone']); ?>"><?php echo htmlspecialchars($item['phone']); ?></a>
                        </div>
                        <div class="contact-item">
                            <i class="fas fa-envelope"></i>
                            <a href="mailto:<?php echo htmlspecialchars($item['email']); ?>"><?php echo htmlspecialchars($item['email']); ?></a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php elseif ($view === 'week'): ?>
        <!-- Week View - Simplified -->
        <div class="row">
            <?php
            $start_of_week = strtotime('monday this week');
            for ($i = 0; $i < 7; $i++):
                $day = strtotime("+$i days", $start_of_week);
                $day_date = date('Y-m-d', $day);
                $day_name = date('l', $day);
                $day_items = array_filter($all_items, function($item) use ($day_date) {
                    return $item['scheduled_date'] === $day_date;
                });
            ?>
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card">
                        <div class="card-header bg-<?php echo $day_date === date('Y-m-d') ? 'primary' : 'light'; ?> text-<?php echo $day_date === date('Y-m-d') ? 'white' : 'dark'; ?>">
                            <strong><?php echo $day_name; ?></strong><br>
                            <small><?php echo date('M j, Y', $day); ?></small>
                        </div>
                        <div class="card-body">
                            <?php if (empty($day_items)): ?>
                                <p class="text-muted mb-0">No items scheduled</p>
                            <?php else: ?>
                                <?php foreach ($day_items as $item): ?>
                                    <div class="mb-2 pb-2 border-bottom">
                                        <strong><?php echo date('h:i A', strtotime($item['scheduled_time'])); ?></strong>
                                        <div><?php echo htmlspecialchars($item['title'] ?? $item['description']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($item['client_name']); ?></small>
                                        <span class="badge bg-<?php 
                                            echo $item['status'] === 'in_progress' ? 'success' : 
                                                (in_array($item['status'], ['assigned', 'accepted', 'confirmed']) ? 'primary' : 'warning'); 
                                        ?> ms-2">
                                            <?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endfor; ?>
        </div>

    <?php else: ?>
        <!-- List View - Show ALL upcoming items -->
        <div class="row">
            <div class="col-lg-8">
                <h4 class="mb-3">
                    <i class="fas fa-clock text-primary me-2"></i>
                    Upcoming Schedule (<?php echo count($upcoming_items); ?>)
                </h4>

                <?php if (empty($upcoming_items)): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-check"></i>
                        <h3>No upcoming items</h3>
                        <p>You don't have any scheduled jobs or bookings at the moment.</p>
                        <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="btn btn-primary">
                            <i class="fas fa-clock me-2"></i>Update Availability
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($upcoming_items as $item): ?>
                        <div class="item-card <?php echo $item['item_type']; ?>">
                            <div class="item-header">
                                <span class="item-type <?php echo $item['item_type']; ?>">
                                    <i class="fas fa-<?php echo $item['item_type'] === 'job' ? 'briefcase' : 'calendar-check'; ?> me-1"></i>
                                    <?php echo ucfirst($item['item_type']); ?>
                                </span>
                                <span class="item-status status-<?php echo str_replace('_', '-', $item['status']); ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?>
                                </span>
                            </div>
                            
                            <h4 class="item-title"><?php echo htmlspecialchars($item['title'] ?? $item['description']); ?></h4>
                            
                            <div class="item-details">
                                <div class="item-detail">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo date('D, M j, Y', strtotime($item['scheduled_date'])); ?>
                                </div>
                                <div class="item-detail">
                                    <i class="fas fa-clock"></i>
                                    <?php echo date('h:i A', strtotime($item['scheduled_time'])); ?>
                                </div>
                                <div class="item-detail">
                                    <i class="fas fa-user"></i>
                                    <?php echo htmlspecialchars($item['client_name']); ?>
                                </div>
                                <div class="item-detail">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($item['client_location'] ?? 'Location not specified'); ?>
                                </div>
                            </div>

                            <div class="item-actions">
                                <button class="btn-action btn-outline" onclick="toggleContact('<?php echo $item['item_type']; ?>', <?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>)">
                                    <i class="fas fa-phone"></i> Contact
                                </button>
                                <a href="<?php echo url($item['item_type'] === 'job' ? 'dashboard/handyman/job-details.php' : 'dashboard/handyman/booking-details.php'); ?>?id=<?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>" 
                                   class="btn-action btn-primary">
                                    <i class="fas fa-eye"></i> Details
                                </a>
                            </div>

                            <!-- Contact Info -->
                            <div id="contact-<?php echo $item['item_type']; ?>-<?php echo $item[$item['item_type'] === 'job' ? 'id' : 'booking_id']; ?>" class="contact-info">
                                <div class="contact-item">
                                    <i class="fas fa-phone"></i>
                                    <a href="tel:<?php echo htmlspecialchars($item['phone']); ?>"><?php echo htmlspecialchars($item['phone']); ?></a>
                                </div>
                                <div class="contact-item">
                                    <i class="fas fa-envelope"></i>
                                    <a href="mailto:<?php echo htmlspecialchars($item['email']); ?>"><?php echo htmlspecialchars($item['email']); ?></a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Right Sidebar -->
            <div class="col-lg-4">
                <!-- Today's Schedule -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-day text-primary me-2"></i>
                            Today (<?php echo count($today_items); ?>)
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($today_items)): ?>
                            <p class="text-muted mb-0">No items scheduled for today</p>
                        <?php else: ?>
                            <?php foreach ($today_items as $item): ?>
                                <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                                    <div class="flex-shrink-0 me-3">
                                        <strong><?php echo date('h:i A', strtotime($item['scheduled_time'])); ?></strong>
                                    </div>
                                    <div class="flex-grow-1">
                                        <strong><?php echo htmlspecialchars($item['title'] ?? $item['description']); ?></strong>
                                        <small class="d-block text-muted"><?php echo htmlspecialchars($item['client_name']); ?></small>
                                    </div>
                                    <div class="flex-shrink-0 ms-2">
                                        <span class="badge bg-<?php 
                                            echo $item['status'] === 'in_progress' ? 'success' : 
                                                (in_array($item['status'], ['assigned', 'accepted', 'confirmed']) ? 'primary' : 'warning'); 
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Availability -->
                <div class="availability-card">
                    <h5 class="mb-3">
                        <i class="fas fa-clock text-primary me-2"></i>
                        Weekly Availability
                    </h5>
                    
                    <?php
                    $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
                    $found = false;
                    
                    foreach ($days as $day):
                        $avail = null;
                        foreach ($availability as $a) {
                            if ($a['day_of_week'] === $day) {
                                $avail = $a;
                                break;
                            }
                        }
                        if ($avail):
                            $found = true;
                    ?>
                        <div class="availability-item">
                            <span class="availability-day"><?php echo ucfirst($day); ?></span>
                            <span class="availability-time">
                                <?php echo substr($avail['start_time'], 0, 5); ?> - <?php echo substr($avail['end_time'], 0, 5); ?>
                            </span>
                            <span class="available-badge">
                                <i class="fas fa-check-circle me-1"></i> Available
                            </span>
                        </div>
                    <?php endif; endforeach; ?>
                    
                    <?php if (!$found): ?>
                        <p class="text-muted text-center mb-3">No availability set</p>
                    <?php endif; ?>
                    
                    <div class="text-center mt-3">
                        <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-edit me-2"></i>Update Availability
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
// Date navigation
function changeDate(delta, type = '') {
    let currentDate = new Date('<?php echo $selected_date; ?>');
    
    if (type === 'today') {
        currentDate = new Date();
    } else {
        currentDate.setDate(currentDate.getDate() + delta);
    }
    
    const year = currentDate.getFullYear();
    const month = String(currentDate.getMonth() + 1).padStart(2, '0');
    const day = String(currentDate.getDate()).padStart(2, '0');
    
    window.location.href = `?view=day&date=${year}-${month}-${day}`;
}

// Toggle contact info
function toggleContact(type, id) {
    const element = document.getElementById(`contact-${type}-${id}`);
    if (element) {
        element.classList.toggle('show');
    }
}

// Auto-refresh every 30 seconds
setInterval(function() {
    location.reload();
}, 30000);
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>