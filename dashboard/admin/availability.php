<?php
// dashboard/admin/availability.php
ob_start();
define('PAGE_TITLE', 'Handyman Availability');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;

// Get availability overview
$stmt = $pdo->query("
    SELECT 
        ha.*,
        u.first_name, u.last_name, u.email,
        hp.business_name, hp.is_verified,
        (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = u.id) as skill_count
    FROM handyman_availability ha
    JOIN users u ON ha.handyman_id = u.id
    LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
    WHERE u.deleted_at IS NULL
    ORDER BY ha.is_available DESC, ha.updated_at DESC
");
$availability = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get availability stats
$stats = [
    'total' => count($availability),
    'available' => count(array_filter($availability, fn($a) => $a['is_available'] == 1)),
    'unavailable' => count(array_filter($availability, fn($a) => $a['is_available'] == 0)),
    'verified' => count(array_filter($availability, fn($a) => $a['is_verified'] == 1))
];

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.availability-container {
    padding: 30px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}

.stat-value {
    font-size: 2.5rem;
    font-weight: 700;
    color: #667eea;
    margin-bottom: 5px;
}

.stat-label {
    color: #6c757d;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.availability-table {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.availability-table th {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    font-weight: 600;
    border: none;
    padding: 15px;
}

.availability-table td {
    padding: 15px;
    vertical-align: middle;
}

.handyman-info {
    display: flex;
    align-items: center;
}

.handyman-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    margin-right: 12px;
}

.status-badge {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
}

.status-available {
    background: #d4edda;
    color: #155724;
}

.status-unavailable {
    background: #f8d7da;
    color: #721c24;
}

.status-busy {
    background: #fff3cd;
    color: #856404;
}

.schedule-preview {
    max-width: 200px;
    font-size: 0.85rem;
}

.schedule-item {
    padding: 2px 0;
}

.view-btn {
    background: none;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 6px 12px;
    color: #667eea;
    transition: all 0.3s;
}

.view-btn:hover {
    background: #667eea;
    color: white;
    border-color: #667eea;
}

.filter-section {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.heatmap {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 5px;
    margin-top: 20px;
}

.heatmap-day {
    text-align: center;
    padding: 10px;
    border-radius: 8px;
    font-size: 0.85rem;
}

.heatmap-day.high {
    background: #28a745;
    color: white;
}

.heatmap-day.medium {
    background: #ffc107;
    color: #212529;
}

.heatmap-day.low {
    background: #dc3545;
    color: white;
}
</style>

<div class="availability-container">
    <h2 class="mb-4">
        <i class="fas fa-calendar-check me-2"></i>
        Handyman Availability
    </h2>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-value"><?php echo $stats['total']; ?></div>
            <div class="stat-label">Total Handymen</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="color: #28a745;"><?php echo $stats['available']; ?></div>
            <div class="stat-label">Available Now</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="color: #dc3545;"><?php echo $stats['unavailable']; ?></div>
            <div class="stat-label">Unavailable</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="color: #17a2b8;"><?php echo $stats['verified']; ?></div>
            <div class="stat-label">Verified</div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>
                    <option value="busy">Busy</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="verification" class="form-select">
                    <option value="">All Handymen</option>
                    <option value="verified">Verified Only</option>
                    <option value="unverified">Unverified Only</option>
                </select>
            </div>
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search handyman...">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-filter me-2"></i>Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Availability Heatmap -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="mb-0">
                <i class="fas fa-fire text-danger me-2"></i>
                Availability Heatmap
            </h5>
        </div>
        <div class="card-body">
            <div class="heatmap">
                <div class="heatmap-day high">Mon<br>12</div>
                <div class="heatmap-day high">Tue<br>11</div>
                <div class="heatmap-day medium">Wed<br>8</div>
                <div class="heatmap-day low">Thu<br>4</div>
                <div class="heatmap-day medium">Fri<br>7</div>
                <div class="heatmap-day high">Sat<br>15</div>
                <div class="heatmap-day high">Sun<br>10</div>
            </div>
            <div class="text-center mt-3">
                <span class="badge bg-success me-2">High Availability </span>
                <span class="badge bg-warning me-2">Medium Availability</span>
                <span class="badge bg-danger">Low Availability</span>
        
            </div>
        </div>
    </div>

    <!-- Availability Table -->
    <div class="availability-table">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Handyman</th>
                    <th>Status</th>
                    <th>Schedule</th>
                    <th>Skills</th>
                    <th>Last Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($availability)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No availability data found</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($availability as $handyman): ?>
                        <tr>
                            <td>
                                <div class="handyman-info">
                                    <div class="handyman-avatar">
                                        <?php echo strtoupper(substr($handyman['first_name'], 0, 1) . substr($handyman['last_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?></strong>
                                        <?php if ($handyman['is_verified']): ?>
                                            <i class="fas fa-check-circle text-success ms-1" title="Verified"></i>
                                        <?php endif; ?>
                                        <br>
                                        <small class="text-muted"><?php echo htmlspecialchars($handyman['email']); ?></small>
                                        <?php if (!empty($handyman['business_name'])): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($handyman['business_name']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($handyman['is_available']): ?>
                                    <span class="status-badge status-available">
                                        <i class="fas fa-check-circle me-1"></i>Available
                                    </span>
                                <?php else: ?>
                                    <span class="status-badge status-unavailable">
                                        <i class="fas fa-times-circle me-1"></i>Unavailable
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="schedule-preview">
                                    <?php if (!empty($handyman['schedule'])): ?>
                                        <?php 
                                        $schedule = json_decode($handyman['schedule'], true);
                                        if ($schedule && is_array($schedule)):
                                            $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                                            foreach ($days as $day):
                                                if (isset($schedule[$day])):
                                        ?>
                                            <div class="schedule-item">
                                                <strong><?php echo $day; ?>:</strong> 
                                                <?php echo $schedule[$day]['start'] ?? '9:00'; ?> - 
                                                <?php echo $schedule[$day]['end'] ?? '17:00'; ?>
                                            </div>
                                        <?php 
                                                endif;
                                            endforeach;
                                        else:
                                        ?>
                                            <span class="text-muted">No schedule set</span>
                                        <?php 
                                        endif;
                                    else:
                                        ?>
                                        <span class="text-muted">No schedule set</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-primary rounded-pill"><?php echo $handyman['skill_count']; ?> skills</span>
                            </td>
                            <td>
                                <?php echo date('M d, H:i', strtotime($handyman['updated_at'])); ?>
                            </td>
                            <td>
                                <a href="view-handyman.php?id=<?php echo $handyman['handyman_id']; ?>" class="view-btn">
                                    <i class="fas fa-eye me-1"></i>View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Bulk Actions -->
    <div class="mt-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h5 class="mb-3">Bulk Actions</h5>
                <button class="btn btn-outline-success me-2" onclick="alert('Coming soon!')">
                    <i class="fas fa-envelope me-2"></i>Notify Available
                </button>
                <button class="btn btn-outline-warning me-2" onclick="alert('Coming soon!')">
                    <i class="fas fa-clock me-2"></i>Remind Unavailable
                </button>
                <button class="btn btn-outline-primary" onclick="alert('Coming soon!')">
                    <i class="fas fa-download me-2"></i>Export Report
                </button>
            </div>
        </div>
    </div>
</div>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>