<?php
// dashboard/admin/reports.php
ob_start();
define('PAGE_TITLE', 'Reports');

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
$base_url = '/handyman_platform';

// Get report data
$report_type = isset($_GET['type']) ? $_GET['type'] : 'users';
$date_range = isset($_GET['range']) ? $_GET['range'] : '30';

// User statistics
$user_stats = $pdo->query("
    SELECT 
        user_type,
        COUNT(*) as total,
        SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) as suspended,
        SUM(CASE WHEN DATE(created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as new_30d
    FROM users
    WHERE deleted_at IS NULL
    GROUP BY user_type
")->fetchAll(PDO::FETCH_ASSOC);

// Daily registrations
$daily_registrations = $pdo->query("
    SELECT 
        DATE(created_at) as date,
        COUNT(*) as count
    FROM users
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Verification statistics
$verification_stats = $pdo->query("
    SELECT 
        status,
        COUNT(*) as count,
        document_type
    FROM verification_documents
    GROUP BY status, document_type
")->fetchAll(PDO::FETCH_ASSOC);

// Job statistics (if jobs table exists)
$job_stats = [];
try {
    $job_stats = $pdo->query("
        SELECT 
            status,
            COUNT(*) as count,
            SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today
        FROM jobs
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $job_stats = [];
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.reports-container { padding: 30px; }
.report-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.stat-box {
    text-align: center;
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    color: white;
    margin-bottom: 20px;
}
.stat-box .value {
    font-size: 2.5rem;
    font-weight: 700;
}
.stat-box .label {
    font-size: 1rem;
    opacity: 0.9;
}
.nav-menu {
    background: white;
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.nav-menu-item {
    display: inline-block;
    padding: 10px 20px;
    margin: 0 5px;
    border-radius: 10px;
    color: #2c3e50;
    text-decoration: none;
    transition: all 0.3s;
}
.nav-menu-item:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}
.nav-menu-item.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}
.report-table {
    background: white;
    border-radius: 15px;
    overflow: hidden;
}
.report-table th {
    background: #f8f9fa;
    padding: 15px;
    font-weight: 600;
}
.report-table td {
    padding: 12px 15px;
}
</style>

<div class="reports-container">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/admin/dashboard.php" class="nav-menu-item">
            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/profile.php" class="nav-menu-item">
            <i class="fas fa-user me-2"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item">
            <i class="fas fa-cog me-2"></i>Settings
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/reports.php" class="nav-menu-item active">
            <i class="fas fa-chart-bar me-2"></i>Reports
        </a>
    </div>

    <h2 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Reports & Analytics</h2>

    <!-- Summary Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-box">
                <div class="value"><?php echo array_sum(array_column($user_stats, 'total')); ?></div>
                <div class="label">Total Users</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                <div class="value"><?php echo array_sum(array_column($user_stats, 'active')); ?></div>
                <div class="label">Active Users</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                <div class="value"><?php echo array_sum(array_column($user_stats, 'new_30d')); ?></div>
                <div class="label">New (30 days)</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #17a2b8 0%, #0dcaf0 100%);">
                <div class="value"><?php echo count($job_stats); ?></div>
                <div class="label">Total Jobs</div>
            </div>
        </div>
    </div>

    <!-- Report Type Tabs -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?php echo $report_type == 'users' ? 'active' : ''; ?>" href="?type=users&range=<?php echo $date_range; ?>">
                <i class="fas fa-users me-2"></i>User Reports
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $report_type == 'verifications' ? 'active' : ''; ?>" href="?type=verifications&range=<?php echo $date_range; ?>">
                <i class="fas fa-check-circle me-2"></i>Verification Reports
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $report_type == 'jobs' ? 'active' : ''; ?>" href="?type=jobs&range=<?php echo $date_range; ?>">
                <i class="fas fa-briefcase me-2"></i>Job Reports
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $report_type == 'activity' ? 'active' : ''; ?>" href="?type=activity&range=<?php echo $date_range; ?>">
                <i class="fas fa-history me-2"></i>Activity Reports
            </a>
        </li>
    </ul>

    <!-- Date Range Filter -->
    <div class="mb-4">
        <select class="form-select w-auto d-inline-block" onchange="window.location.href='?type=<?php echo $report_type; ?>&range='+this.value">
            <option value="7" <?php echo $date_range == '7' ? 'selected' : ''; ?>>Last 7 days</option>
            <option value="30" <?php echo $date_range == '30' ? 'selected' : ''; ?>>Last 30 days</option>
            <option value="90" <?php echo $date_range == '90' ? 'selected' : ''; ?>>Last 90 days</option>
            <option value="365" <?php echo $date_range == '365' ? 'selected' : ''; ?>>Last 365 days</option>
        </select>
    </div>

    <!-- Report Content -->
    <div class="report-card">
        <?php if ($report_type == 'users'): ?>
            <h5 class="mb-4">User Statistics</h5>
            <table class="table report-table">
                <thead>
                    <tr>
                        <th>User Type</th>
                        <th>Total</th>
                        <th>Active</th>
                        <th>Suspended</th>
                        <th>New (30 days)</th>
                        <th>% of Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total_users = array_sum(array_column($user_stats, 'total'));
                    foreach ($user_stats as $stat): 
                    ?>
                        <tr>
                            <td><strong><?php echo ucfirst($stat['user_type']); ?></strong></td>
                            <td><?php echo $stat['total']; ?></td>
                            <td><?php echo $stat['active']; ?></td>
                            <td><?php echo $stat['suspended']; ?></td>
                            <td><?php echo $stat['new_30d']; ?></td>
                            <td><?php echo round(($stat['total'] / $total_users) * 100, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h5 class="mb-4 mt-4">Daily Registrations (Last 30 Days)</h5>
            <table class="table report-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Registrations</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daily_registrations as $day): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($day['date'])); ?></td>
                            <td><?php echo $day['count']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php elseif ($report_type == 'verifications'): ?>
            <h5 class="mb-4">Verification Statistics</h5>
            <table class="table report-table">
                <thead>
                    <tr>
                        <th>Document Type</th>
                        <th>Pending</th>
                        <th>Approved</th>
                        <th>Rejected</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $doc_types = ['id_card', 'license', 'insurance', 'certificate', 'business_license'];
                    $doc_labels = [
                        'id_card' => 'ID Cards',
                        'license' => 'Licenses',
                        'insurance' => 'Insurance',
                        'certificate' => 'Certificates',
                        'business_license' => 'Business License'
                    ];
                    
                    foreach ($doc_types as $type):
                        $pending = 0; $approved = 0; $rejected = 0;
                        foreach ($verification_stats as $stat) {
                            if ($stat['document_type'] == $type) {
                                if ($stat['status'] == 'pending') $pending = $stat['count'];
                                elseif ($stat['status'] == 'approved') $approved = $stat['count'];
                                elseif ($stat['status'] == 'rejected') $rejected = $stat['count'];
                            }
                        }
                        $total = $pending + $approved + $rejected;
                    ?>
                        <tr>
                            <td><?php echo $doc_labels[$type] ?? ucfirst(str_replace('_', ' ', $type)); ?></td>
                            <td><span class="badge bg-warning"><?php echo $pending; ?></span></td>
                            <td><span class="badge bg-success"><?php echo $approved; ?></span></td>
                            <td><span class="badge bg-danger"><?php echo $rejected; ?></span></td>
                            <td><strong><?php echo $total; ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php elseif ($report_type == 'jobs' && !empty($job_stats)): ?>
            <h5 class="mb-4">Job Statistics</h5>
            <table class="table report-table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Total</th>
                        <th>Today</th>
                        <th>% of Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total_jobs = array_sum(array_column($job_stats, 'count'));
                    foreach ($job_stats as $stat): 
                    ?>
                        <tr>
                            <td><span class="badge bg-<?php 
                                echo $stat['status'] == 'completed' ? 'success' : 
                                    ($stat['status'] == 'pending' ? 'warning' : 
                                    ($stat['status'] == 'in_progress' ? 'info' : 'secondary')); 
                            ?>"><?php echo ucfirst(str_replace('_', ' ', $stat['status'])); ?></span></td>
                            <td><?php echo $stat['count']; ?></td>
                            <td><?php echo $stat['today']; ?></td>
                            <td><?php echo round(($stat['count'] / $total_jobs) * 100, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php elseif ($report_type == 'activity'): ?>
            <h5 class="mb-4">Activity Summary (Last 30 Days)</h5>
            <?php
            $activity_summary = $pdo->query("
                SELECT 
                    action,
                    COUNT(*) as count,
                    COUNT(DISTINCT user_id) as unique_users
                FROM activity_logs
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY action
                ORDER BY count DESC
            ")->fetchAll(PDO::FETCH_ASSOC);
            ?>
            <table class="table report-table">
                <thead>
                    <tr>
                        <th>Action</th>
                        <th>Total</th>
                        <th>Unique Users</th>
                        <th>Avg per Day</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activity_summary as $activity): ?>
                        <tr>
                            <td><?php echo ucfirst(str_replace('_', ' ', $activity['action'])); ?></td>
                            <td><?php echo $activity['count']; ?></td>
                            <td><?php echo $activity['unique_users']; ?></td>
                            <td><?php echo round($activity['count'] / 30, 1); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Export Buttons -->
        <div class="mt-4">
            <button class="btn btn-success me-2" onclick="exportReport('csv')">
                <i class="fas fa-file-csv me-2"></i>Export CSV
            </button>
            <button class="btn btn-danger me-2" onclick="exportReport('pdf')">
                <i class="fas fa-file-pdf me-2"></i>Export PDF
            </button>
            <button class="btn btn-primary" onclick="exportReport('print')">
                <i class="fas fa-print me-2"></i>Print
            </button>
        </div>
    </div>
</div>

<script>
function exportReport(format) {
    alert('Export as ' + format.toUpperCase() + ' functionality coming soon!');
}
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>