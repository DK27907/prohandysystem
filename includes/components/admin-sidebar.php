<?php
/**
 * ADMIN SIDEBAR COMPONENT
 * Reusable sidebar for admin dashboard
 * Phase 2 - Handyman Platform
 */

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>

<div class="list-group shadow-sm mb-4">
    <a href="/dashboard/admin/dashboard.php" 
       class="list-group-item list-group-item-action <?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
    </a>
    <a href="/dashboard/admin/pending-verifications.php" 
       class="list-group-item list-group-item-action <?php echo $current_page === 'pending-verifications.php' ? 'active' : ''; ?>">
        <i class="fas fa-clock me-2"></i>Pending Verifications
        <?php 
        $stats = getVerificationStats();
        if (($stats['pending'] ?? 0) > 0): 
        ?>
            <span class="badge bg-warning float-end"><?php echo $stats['pending']; ?></span>
        <?php endif; ?>
    </a>
    <a href="/dashboard/admin/user-management.php" 
       class="list-group-item list-group-item-action <?php echo $current_page === 'user-management.php' ? 'active' : ''; ?>">
        <i class="fas fa-users me-2"></i>User Management
    </a>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h6 class="card-title"><i class="fas fa-shield-alt me-2"></i>Admin Tools</h6>
        <ul class="small mb-0">
            <li class="mb-2">Review pending documents daily</li>
            <li class="mb-2">Monitor user activity</li>
            <li class="mb-2">Handle user disputes</li>
            <li>Check system logs regularly</li>
        </ul>
    </div>
</div>