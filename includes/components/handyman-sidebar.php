<?php
/**
 * HANDYMAN SIDEBAR COMPONENT
 * Navigation sidebar for handyman dashboard
 */

// Ensure these functions exist
if (!function_exists('getUserDocuments')) {
    function getUserDocuments($user_id) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                SELECT document_type, status, uploaded_at 
                FROM handyman_documents 
                WHERE handyman_id = ?
                ORDER BY uploaded_at DESC
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get user documents error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getVerificationStatus')) {
    function getVerificationStatus($user_id) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    is_verified,
                    verification_level,
                    verified_at
                FROM handyman_profiles 
                WHERE user_id = ?
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get verification status error: " . $e->getMessage());
            return ['is_verified' => false, 'verification_level' => 'none'];
        }
    }
}

if (!function_exists('getHandymanStats')) {
    function getHandymanStats($user_id) {
        global $pdo;
        try {
            $stats = [];
            
            // Get jobs count
            $jobs = $pdo->prepare("
                SELECT 
                    COUNT(*) as total_jobs,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_jobs
                FROM jobs 
                WHERE handyman_id = ?
            ");
            $jobs->execute([$user_id]);
            $stats['jobs'] = $jobs->fetch(PDO::FETCH_ASSOC);
            
            // Get portfolio count
            $portfolio = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM handyman_portfolio 
                WHERE user_id = ? AND status = 'active'
            ");
            $portfolio->execute([$user_id]);
            $stats['portfolio'] = $portfolio->fetchColumn();
            
            // Get unread messages
            $messages = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM messages 
                WHERE receiver_id = ? AND is_read = 0
            ");
            $messages->execute([$user_id]);
            $stats['unread_messages'] = $messages->fetchColumn();
            
            return $stats;
        } catch (PDOException $e) {
            error_log("Get handyman stats error: " . $e->getMessage());
            return ['jobs' => ['total_jobs' => 0, 'completed_jobs' => 0, 'pending_jobs' => 0], 'portfolio' => 0, 'unread_messages' => 0];
        }
    }
}

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
$user_id = $_SESSION['user_id'] ?? 0;

// Get verification status
$verification = getVerificationStatus($user_id);
$documents = getUserDocuments($user_id);
$stats = getHandymanStats($user_id);

// Count pending documents
$pending_docs = 0;
foreach ($documents as $doc) {
    if ($doc['status'] === 'pending') {
        $pending_docs++;
    }
}
?>

<style>
:root {
    --sidebar-width: 280px;
    --sidebar-bg: linear-gradient(180deg, #2c3e50 0%, #1a252f 100%);
    --sidebar-hover: rgba(255,255,255,0.1);
    --sidebar-active: #3498db;
    --text-primary: #ecf0f1;
    --text-secondary: #bdc3c7;
}

.handyman-sidebar {
    position: sticky;
    top: 20px;
    background: var(--sidebar-bg);
    border-radius: 25px;
    padding: 25px 15px;
    color: var(--text-primary);
    box-shadow: 0 20px 40px rgba(0,0,0,0.2);
    transition: all 0.3s ease;
    margin-bottom: 30px;
}

/* Profile Summary Section */
.sidebar-profile {
    text-align: center;
    padding-bottom: 20px;
    border-bottom: 2px solid rgba(255,255,255,0.1);
    margin-bottom: 20px;
}

.sidebar-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    border: 4px solid var(--sidebar-active);
    object-fit: cover;
    margin: 0 auto 15px;
    box-shadow: 0 10px 20px rgba(0,0,0,0.2);
    transition: transform 0.3s ease;
}

.sidebar-avatar:hover {
    transform: scale(1.05);
}

.sidebar-name {
    font-size: 1.3rem;
    font-weight: 600;
    margin-bottom: 5px;
    color: white;
}

.sidebar-role {
    display: inline-flex;
    align-items: center;
    padding: 5px 15px;
    background: rgba(255,255,255,0.1);
    border-radius: 50px;
    font-size: 0.85rem;
    color: var(--text-secondary);
    margin-bottom: 10px;
}

.sidebar-role i {
    margin-right: 5px;
    color: var(--sidebar-active);
}

/* Verification Badge */
.verification-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 500;
    margin-top: 5px;
}

.verification-badge.verified {
    background: rgba(46, 204, 113, 0.2);
    color: #2ecc71;
}

.verification-badge.pending {
    background: rgba(241, 196, 15, 0.2);
    color: #f1c40f;
}

.verification-badge.unverified {
    background: rgba(231, 76, 60, 0.2);
    color: #e74c3c;
}

/* Stats Cards */
.sidebar-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 25px;
}

.stat-item {
    background: rgba(255,255,255,0.05);
    border-radius: 12px;
    padding: 12px;
    text-align: center;
    transition: all 0.3s ease;
}

.stat-item:hover {
    background: rgba(255,255,255,0.1);
    transform: translateY(-3px);
}

.stat-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: white;
    line-height: 1;
    margin-bottom: 5px;
}

.stat-label {
    font-size: 0.7rem;
    color: var(--text-secondary);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Navigation Menu */
.sidebar-nav {
    list-style: none;
    padding: 0;
    margin: 0;
}

.nav-item {
    margin-bottom: 5px;
}

.nav-link {
    display: flex;
    align-items: center;
    padding: 12px 15px;
    color: var(--text-secondary);
    text-decoration: none;
    border-radius: 12px;
    transition: all 0.3s ease;
    position: relative;
}

.nav-link:hover {
    background: var(--sidebar-hover);
    color: white;
    transform: translateX(5px);
}

.nav-link.active {
    background: linear-gradient(90deg, var(--sidebar-active), #2980b9);
    color: white;
    box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
}

.nav-link i {
    width: 24px;
    font-size: 1.2rem;
    margin-right: 12px;
    text-align: center;
}

.nav-link .badge {
    margin-left: auto;
    padding: 4px 8px;
    border-radius: 50px;
    font-size: 0.7rem;
    font-weight: 600;
}

.badge-danger {
    background: #e74c3c;
    color: white;
}

.badge-warning {
    background: #f39c12;
    color: white;
}

.badge-success {
    background: #27ae60;
    color: white;
}

/* Document Progress Section */
.document-progress {
    margin-top: 25px;
    padding-top: 20px;
    border-top: 2px solid rgba(255,255,255,0.1);
}

.progress-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
    font-size: 0.9rem;
    color: var(--text-secondary);
}

.progress-bar-container {
    background: rgba(255,255,255,0.1);
    border-radius: 10px;
    padding: 3px;
    margin-bottom: 15px;
}

.progress-fill {
    height: 8px;
    background: linear-gradient(90deg, #3498db, #2ecc71);
    border-radius: 5px;
    transition: width 0.5s ease;
}

.document-list {
    list-style: none;
    padding: 0;
    margin: 0;
}

.document-item {
    display: flex;
    align-items: center;
    padding: 8px 0;
    font-size: 0.85rem;
}

.document-status {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    margin-right: 10px;
}

.status-approved {
    background: #2ecc71;
    box-shadow: 0 0 10px #2ecc71;
}

.status-pending {
    background: #f39c12;
    box-shadow: 0 0 10px #f39c12;
}

.status-rejected {
    background: #e74c3c;
    box-shadow: 0 0 10px #e74c3c;
}

.document-name {
    flex: 1;
    color: var(--text-secondary);
}

.document-name i {
    margin-right: 5px;
    width: 16px;
}

/* Quick Actions */
.quick-actions {
    margin-top: 25px;
    padding-top: 20px;
    border-top: 2px solid rgba(255,255,255,0.1);
}

.quick-action-btn {
    display: block;
    width: 100%;
    padding: 12px;
    margin-bottom: 10px;
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 12px;
    color: white;
    text-align: left;
    transition: all 0.3s ease;
}

.quick-action-btn:hover {
    background: var(--sidebar-active);
    border-color: var(--sidebar-active);
    transform: translateX(5px);
}

.quick-action-btn i {
    margin-right: 10px;
    width: 20px;
}

/* Availability Toggle */
.availability-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 15px;
    background: rgba(255,255,255,0.05);
    border-radius: 12px;
    margin-bottom: 20px;
}

.availability-label {
    display: flex;
    align-items: center;
    gap: 10px;
}

.availability-label i {
    font-size: 1.2rem;
    color: #2ecc71;
}

.availability-status {
    font-size: 0.9rem;
    font-weight: 500;
}

.status-online {
    color: #2ecc71;
}

.status-offline {
    color: #e74c3c;
}

/* Toggle Switch */
.switch {
    position: relative;
    display: inline-block;
    width: 50px;
    height: 24px;
}

.switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .4s;
    border-radius: 24px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 20px;
    width: 20px;
    left: 2px;
    bottom: 2px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
}

input:checked + .slider {
    background-color: #2ecc71;
}

input:checked + .slider:before {
    transform: translateX(26px);
}

/* Responsive */
@media (max-width: 991px) {
    .handyman-sidebar {
        position: static;
        margin-bottom: 30px;
    }
    
    .nav-link:hover {
        transform: none;
    }
}

/* Animation */
@keyframes pulse {
    0% { opacity: 1; }
    50% { opacity: 0.5; }
    100% { opacity: 1; }
}

.pulse {
    animation: pulse 2s infinite;
}

/* Tooltip */
.custom-tooltip {
    position: relative;
}

.custom-tooltip:hover:after {
    content: attr(data-tooltip);
    position: absolute;
    left: 100%;
    top: 50%;
    transform: translateY(-50%);
    background: rgba(0,0,0,0.8);
    color: white;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 0.8rem;
    white-space: nowrap;
    margin-left: 10px;
    z-index: 1000;
}
</style>

<!-- Handyman Sidebar -->
<div class="handyman-sidebar">
    <!-- Profile Summary -->
    <div class="sidebar-profile">
        <?php
        $avatar = $_SESSION['avatar'] ?? 'default-avatar.png';
        $first_name = $_SESSION['first_name'] ?? 'Handyman';
        $last_name = $_SESSION['last_name'] ?? '';
        $full_name = trim($first_name . ' ' . $last_name);
        ?>
        <img src="<?php echo url('uploads/profiles/' . $avatar); ?>" 
             alt="Profile" 
             class="sidebar-avatar"
             onerror="this.src='<?php echo url('assets/images/default-avatar.png'); ?>'">
        
        <h3 class="sidebar-name"><?php echo htmlspecialchars($full_name); ?></h3>
        
        <div class="sidebar-role">
            <i class="fas fa-tools"></i>
            Professional Handyman
        </div>
        
        <!-- Verification Status -->
        <?php if ($verification['is_verified'] ?? false): ?>
            <div class="verification-badge verified">
                <i class="fas fa-check-circle me-2"></i>
                Level <?php echo $verification['verification_level'] ?? '1'; ?> Verified
            </div>
        <?php elseif ($pending_docs > 0): ?>
            <div class="verification-badge pending">
                <i class="fas fa-clock me-2"></i>
                Verification Pending
            </div>
        <?php else: ?>
            <div class="verification-badge unverified">
                <i class="fas fa-exclamation-circle me-2"></i>
                Not Verified
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Quick Stats -->
    <div class="sidebar-stats">
        <div class="stat-item">
            <div class="stat-value"><?php echo $stats['jobs']['total_jobs'] ?? 0; ?></div>
            <div class="stat-label">Total Jobs</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?php echo $stats['jobs']['completed_jobs'] ?? 0; ?></div>
            <div class="stat-label">Completed</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?php echo $stats['portfolio'] ?? 0; ?></div>
            <div class="stat-label">Portfolio</div>
        </div>
        <div class="stat-item">
            <div class="stat-value">
                <?php echo $stats['unread_messages'] ?? 0; ?>
                <?php if (($stats['unread_messages'] ?? 0) > 0): ?>
                    <span class="pulse" style="color: #e74c3c;">●</span>
                <?php endif; ?>
            </div>
            <div class="stat-label">Messages</div>
        </div>
    </div>
    
    <!-- Availability Toggle -->
    <div class="availability-toggle">
        <div class="availability-label">
            <i class="fas fa-circle <?php echo ($_SESSION['is_available'] ?? false) ? 'status-online' : 'status-offline'; ?>"></i>
            <span class="availability-status <?php echo ($_SESSION['is_available'] ?? false) ? 'status-online' : 'status-offline'; ?>">
                <?php echo ($_SESSION['is_available'] ?? false) ? 'Available' : 'Unavailable'; ?>
            </span>
        </div>
        <label class="switch">
            <input type="checkbox" id="availabilitySwitch" <?php echo ($_SESSION['is_available'] ?? false) ? 'checked' : ''; ?>>
            <span class="slider"></span>
        </label>
    </div>
    
    <!-- Navigation Menu -->
    <ul class="sidebar-nav">
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/dashboard.php'); ?>" 
               class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
                <?php if (($stats['unread_messages'] ?? 0) > 0): ?>
                    <span class="badge badge-danger"><?php echo $stats['unread_messages']; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/profile.php'); ?>" 
               class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>">
                <i class="fas fa-user-cog"></i>
                <span>Professional Profile</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/jobs.php'); ?>" 
               class="nav-link <?php echo strpos($current_page, 'jobs') !== false ? 'active' : ''; ?>">
                <i class="fas fa-briefcase"></i>
                <span>My Jobs</span>
                <?php if (($stats['jobs']['pending_jobs'] ?? 0) > 0): ?>
                    <span class="badge badge-warning"><?php echo $stats['jobs']['pending_jobs']; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/earnings.php'); ?>" 
               class="nav-link <?php echo $current_page == 'earnings.php' ? 'active' : ''; ?>">
                <i class="fas fa-dollar-sign"></i>
                <span>Earnings</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/portfolio.php'); ?>" 
               class="nav-link <?php echo $current_page == 'portfolio.php' ? 'active' : ''; ?>">
                <i class="fas fa-images"></i>
                <span>Portfolio</span>
                <?php if (($stats['portfolio'] ?? 0) > 0): ?>
                    <span class="badge badge-success"><?php echo $stats['portfolio']; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/verification.php'); ?>" 
               class="nav-link <?php echo $current_page == 'verification.php' ? 'active' : ''; ?>">
                <i class="fas fa-check-circle"></i>
                <span>Verification</span>
                <?php if ($pending_docs > 0): ?>
                    <span class="badge badge-warning"><?php echo $pending_docs; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" 
               class="nav-link <?php echo $current_page == 'availability.php' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i>
                <span>Availability</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/services.php'); ?>" 
               class="nav-link <?php echo $current_page == 'services.php' ? 'active' : ''; ?>">
                <i class="fas fa-tools"></i>
                <span>Services & Skills</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/messages.php'); ?>" 
               class="nav-link <?php echo $current_page == 'messages.php' ? 'active' : ''; ?>">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
                <?php if (($stats['unread_messages'] ?? 0) > 0): ?>
                    <span class="badge badge-danger"><?php echo $stats['unread_messages']; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a href="<?php echo url('dashboard/handyman/settings.php'); ?>" 
               class="nav-link <?php echo $current_page == 'settings.php' ? 'active' : ''; ?>">
                <i class="fas fa-cog"></i>
                <span>Settings</span>
            </a>
        </li>
    </ul>
    
    <!-- Document Progress -->
    <?php if (!empty($documents)): ?>
    <div class="document-progress">
        <div class="progress-title">
            <span>Document Verification</span>
            <span><?php echo count(array_filter($documents, function($d) { return $d['status'] === 'approved'; })); ?>/<?php echo count($documents); ?></span>
        </div>
        <div class="progress-bar-container">
            <?php
            $approved_count = count(array_filter($documents, function($d) { return $d['status'] === 'approved'; }));
            $progress = count($documents) > 0 ? ($approved_count / count($documents)) * 100 : 0;
            ?>
            <div class="progress-fill" style="width: <?php echo $progress; ?>%;"></div>
        </div>
        
        <ul class="document-list">
            <?php foreach ($documents as $doc): ?>
                <li class="document-item">
                    <span class="document-status status-<?php echo $doc['status']; ?>"></span>
                    <span class="document-name">
                        <i class="fas fa-file-alt"></i>
                        <?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?>
                    </span>
                    <?php if ($doc['status'] === 'approved'): ?>
                        <i class="fas fa-check-circle text-success"></i>
                    <?php elseif ($doc['status'] === 'pending'): ?>
                        <i class="fas fa-clock text-warning"></i>
                    <?php elseif ($doc['status'] === 'rejected'): ?>
                        <i class="fas fa-times-circle text-danger"></i>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    
    <!-- Quick Actions -->
    <div class="quick-actions">
        <a href="<?php echo url('dashboard/handyman/portfolio.php'); ?>" class="quick-action-btn">
            <i class="fas fa-plus-circle"></i>
            Add Portfolio Image
        </a>
        <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="quick-action-btn">
            <i class="fas fa-clock"></i>
            Update Availability
        </a>
        <a href="<?php echo url('dashboard/handyman/jobs.php?status=pending'); ?>" class="quick-action-btn">
            <i class="fas fa-bell"></i>
            View Pending Jobs
        </a>
    </div>
    
    <!-- Support Section -->
    <div class="text-center mt-4 pt-3" style="border-top: 2px solid rgba(255,255,255,0.1);">
        <small class="text-secondary">
            <i class="fas fa-headset me-1"></i>
            Need help? <a href="<?php echo url('support.php'); ?>" class="text-info">Contact Support</a>
        </small>
    </div>
</div>

<script>
// Availability toggle functionality
document.addEventListener('DOMContentLoaded', function() {
    const availabilitySwitch = document.getElementById('availabilitySwitch');
    
    if (availabilitySwitch) {
        availabilitySwitch.addEventListener('change', function() {
            const isAvailable = this.checked ? 1 : 0;
            
            // Send AJAX request to update availability
            fetch('<?php echo url('ajax/update-availability.php'); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ is_available: isAvailable })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update UI
                    const statusLabel = document.querySelector('.availability-status');
                    const statusIcon = document.querySelector('.availability-label i');
                    
                    if (isAvailable) {
                        statusLabel.textContent = 'Available';
                        statusLabel.className = 'availability-status status-online';
                        statusIcon.className = 'fas fa-circle status-online';
                    } else {
                        statusLabel.textContent = 'Unavailable';
                        statusLabel.className = 'availability-status status-offline';
                        statusIcon.className = 'fas fa-circle status-offline';
                    }
                    
                    // Show success message (you can implement a toast notification)
                    console.log('Availability updated successfully');
                } else {
                    // Revert switch if update failed
                    this.checked = !isAvailable;
                    console.error('Failed to update availability');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                this.checked = !isAvailable;
            });
        });
    }
});

// Tooltip initialization
document.querySelectorAll('[data-tooltip]').forEach(element => {
    element.classList.add('custom-tooltip');
});
</script>