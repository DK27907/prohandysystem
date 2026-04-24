<?php
// dashboard/handyman/my-applications.php
ob_start();
define('PAGE_TITLE', 'My Applications');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/avatar_functions.php';
require_once '../../includes/functions/job_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$status_filter = $_GET['status'] ?? 'all';

// Get applications
$applications = getHandymanApplications($user_id, $status_filter);

require_once '../../includes/components/header.php';
?>

<style>
.applications-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.application-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s;
    border-left: 4px solid transparent;
}

.application-card.pending { border-left-color: #f59e0b; }
.application-card.accepted { border-left-color: #10b981; }
.application-card.rejected { border-left-color: #ef4444; }

.application-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
}

.application-status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
}

.status-pending { background: rgba(245,158,11,0.1); color: #b45309; }
.status-accepted { background: rgba(16,185,129,0.1); color: #0b8e5e; }
.status-rejected { background: rgba(239,68,68,0.1); color: #b91c1c; }
</style>

<div class="applications-wrapper">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="fas fa-file-alt me-3 text-primary"></i>My Applications</h1>
        <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
    </div>
    
    <!-- Filter tabs -->
    <div class="filter-tabs mb-4">
        <a href="?status=all" class="btn <?php echo $status_filter === 'all' ? 'active' : 'btn-outline-secondary'; ?>">All</a>
        <a href="?status=pending" class="btn <?php echo $status_filter === 'pending' ? 'active' : 'btn-outline-secondary'; ?>">Pending</a>
        <a href="?status=accepted" class="btn <?php echo $status_filter === 'accepted' ? 'active' : 'btn-outline-secondary'; ?>">Accepted</a>
        <a href="?status=rejected" class="btn <?php echo $status_filter === 'rejected' ? 'active' : 'btn-outline-secondary'; ?>">Rejected</a>
    </div>
    
    <?php if (empty($applications)): ?>
        <div class="empty-state">
            <i class="fas fa-file-alt fa-4x text-muted mb-3"></i>
            <h3>No Applications Found</h3>
            <p>You haven't applied for any jobs yet.</p>
            <a href="jobs.php?view=available" class="btn btn-primary">Browse Available Jobs</a>
        </div>
    <?php else: ?>
        <?php foreach ($applications as $app): ?>
        <div class="application-card <?php echo $app['status']; ?>">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <h4><?php echo htmlspecialchars($app['job_title']); ?></h4>
                    <p class="text-muted">
                        <i class="fas fa-user me-2"></i><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?>
                        <i class="fas fa-dollar-sign ms-3 me-1"></i>$<?php echo number_format($app['proposed_rate'], 2); ?>/hr
                    </p>
                </div>
                <span class="application-status status-<?php echo $app['status']; ?>">
                    <?php echo ucfirst($app['status']); ?>
                </span>
            </div>
            <p class="mt-3"><?php echo nl2br(htmlspecialchars(substr($app['proposal'], 0, 200))); ?>...</p>
            <div class="d-flex justify-content-between align-items-center mt-3">
                <small class="text-muted">Applied <?php echo getTimeAgo($app['created_at']); ?></small>
                <a href="job-details.php?id=<?php echo $app['job_id']; ?>" class="btn btn-sm btn-primary">View Job</a>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once '../../includes/components/footer.php'; ob_end_flush(); ?>