<?php
// dashboard/admin/view-user.php
ob_start();
define('PAGE_TITLE', 'View User');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;
$base_url = '/handyman_platform';

$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$user_id) {
    header('Location: users.php');
    exit();
}

// First, get the user data without the handyman_profiles join to avoid column errors
$stmt = $pdo->prepare("
    SELECT u.* 
    FROM users u
    WHERE u.id = ? AND u.deleted_at IS NULL
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: users.php');
    exit();
}

// If user is handyman, get handyman profile data with dynamic column selection
if ($user['user_type'] == 'handyman') {
    // Get columns from handyman_profiles table
    $columns = [];
    try {
        $col_stmt = $pdo->query("SHOW COLUMNS FROM handyman_profiles");
        $columns = $col_stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // Table might not exist
        $columns = [];
    }
    
    // Build dynamic query based on existing columns
    if (!empty($columns)) {
        $select_fields = ['user_id'];
        foreach ($columns as $col) {
            if ($col != 'id' && $col != 'user_id') {
                $select_fields[] = "hp.$col";
            }
        }
        
        $sql = "SELECT " . implode(', ', $select_fields) . " 
                FROM handyman_profiles hp 
                WHERE hp.user_id = ?";
        
        $hp_stmt = $pdo->prepare($sql);
        $hp_stmt->execute([$user_id]);
        $handyman_data = $hp_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($handyman_data) {
            $user = array_merge($user, $handyman_data);
        }
    }
}

// Get user's documents
try {
    $stmt = $pdo->prepare("
        SELECT * FROM verification_documents 
        WHERE user_id = ? 
        ORDER BY uploaded_at DESC
    ");
    $stmt->execute([$user_id]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $documents = [];
}

// Get user's activity if table exists
$activities = [];
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('activity_logs', $tables)) {
        $stmt = $pdo->prepare("
            SELECT * FROM activity_logs 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT 20
        ");
        $stmt->execute([$user_id]);
        $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $activities = [];
}

// Get user's sessions if table exists
$sessions = [];
try {
    if (in_array('user_sessions', $tables)) {
        $stmt = $pdo->prepare("
            SELECT * FROM user_sessions 
            WHERE user_id = ? 
            ORDER BY login_time DESC 
            LIMIT 10
        ");
        $stmt->execute([$user_id]);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $sessions = [];
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.view-user-container { padding: 30px; }
.profile-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}
.profile-avatar {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 48px;
    font-weight: 700;
    color: #667eea;
    border: 4px solid rgba(255,255,255,0.3);
}
.info-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.info-card h5 {
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}
.info-row {
    display: flex;
    margin-bottom: 15px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 10px;
}
.info-label {
    width: 150px;
    font-weight: 600;
    color: #495057;
}
.info-value {
    flex: 1;
    color: #2c3e50;
}
.document-item {
    display: flex;
    align-items: center;
    padding: 15px;
    border: 1px solid #e9ecef;
    border-radius: 10px;
    margin-bottom: 10px;
    transition: all 0.3s;
}
.document-item:hover {
    background: #f8f9fa;
    transform: translateX(5px);
}
.document-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: #e9ecef;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    color: #667eea;
}
.activity-item {
    padding: 15px;
    border-left: 3px solid #667eea;
    background: #f8f9fa;
    border-radius: 0 10px 10px 0;
    margin-bottom: 10px;
}
.session-item {
    display: flex;
    align-items: center;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 10px;
    margin-bottom: 10px;
}
.session-active {
    border-left: 4px solid #28a745;
}
.session-inactive {
    border-left: 4px solid #6c757d;
    opacity: 0.7;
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
</style>

<div class="view-user-container">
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
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users me-2"></i>Users
        </a>
        <a href="#" class="nav-menu-item active">
            <i class="fas fa-user me-2"></i>View User
        </a>
    </div>

    <!-- Profile Header -->
    <div class="profile-header">
        <div class="row align-items-center">
            <div class="col-md-2">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($user['first_name'] ?? 'U', 0, 1) . substr($user['last_name'] ?? 'S', 0, 1)); ?>
                </div>
            </div>
            <div class="col-md-6">
                <h2 class="mb-2"><?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?></h2>
                <p class="mb-2"><i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($user['email'] ?? ''); ?></p>
                <?php if (!empty($user['phone'])): ?>
                    <p class="mb-2"><i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($user['phone']); ?></p>
                <?php endif; ?>
                <p><i class="fas fa-calendar me-2"></i>Member since <?php echo isset($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : 'Unknown'; ?></p>
            </div>
            <div class="col-md-4 text-end">
                <span class="badge bg-light text-dark p-3 me-2">
                    <i class="fas fa-user-tag me-2"></i><?php echo ucfirst($user['user_type'] ?? 'Unknown'); ?>
                </span>
                <?php if (isset($user['account_status'])): ?>
                    <span class="badge bg-<?php echo $user['account_status'] == 'active' ? 'success' : ($user['account_status'] == 'suspended' ? 'danger' : 'warning'); ?> p-3">
                        <i class="fas fa-circle me-2"></i><?php echo ucfirst($user['account_status']); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Left Column -->
        <div class="col-md-6">
            <!-- Personal Information -->
            <div class="info-card">
                <h5><i class="fas fa-user-circle me-2 text-primary"></i>Personal Information</h5>
                <div class="info-row">
                    <span class="info-label">Full Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email Address:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['email'] ?? ''); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Phone Number:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['phone'] ?? 'Not provided'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">User Type:</span>
                    <span class="info-value"><?php echo ucfirst($user['user_type'] ?? 'Unknown'); ?></span>
                </div>
                <?php if (isset($user['account_status'])): ?>
                <div class="info-row">
                    <span class="info-label">Account Status:</span>
                    <span class="info-value">
                        <span class="badge bg-<?php echo $user['account_status'] == 'active' ? 'success' : 'danger'; ?>">
                            <?php echo ucfirst($user['account_status']); ?>
                        </span>
                    </span>
                </div>
                <?php endif; ?>
                <div class="info-row">
                    <span class="info-label">Last Login:</span>
                    <span class="info-value"><?php echo !empty($sessions[0]['login_time']) ? date('M d, Y H:i', strtotime($sessions[0]['login_time'])) : 'Never'; ?></span>
                </div>
            </div>

            <!-- Address Information (for handymen) -->
            <?php if (($user['user_type'] ?? '') == 'handyman'): ?>
            <div class="info-card">
                <h5><i class="fas fa-map-marker-alt me-2 text-primary"></i>Address & Location</h5>
                <?php if (!empty($user['address'])): ?>
                    <div class="info-row">
                        <span class="info-label">Address:</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['address']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['city']) || !empty($user['state'])): ?>
                    <div class="info-row">
                        <span class="info-label">City/State:</span>
                        <span class="info-value"><?php echo htmlspecialchars(($user['city'] ?? '') . ', ' . ($user['state'] ?? '') . ' ' . ($user['zip_code'] ?? '')); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['service_area'])): ?>
                    <div class="info-row">
                        <span class="info-label">Service Area:</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['service_area']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['latitude']) && !empty($user['longitude'])): ?>
                    <div class="info-row">
                        <span class="info-label">Coordinates:</span>
                        <span class="info-value"><?php echo $user['latitude']; ?>, <?php echo $user['longitude']; ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column -->
        <div class="col-md-6">
            <!-- Professional Information (for handymen) -->
            <?php if (($user['user_type'] ?? '') == 'handyman'): ?>
            <div class="info-card">
                <h5><i class="fas fa-briefcase me-2 text-primary"></i>Professional Information</h5>
                <?php if (!empty($user['business_name'])): ?>
                    <div class="info-row">
                        <span class="info-label">Business Name:</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['business_name']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (isset($user['is_verified'])): ?>
                <div class="info-row">
                    <span class="info-label">Verification Status:</span>
                    <span class="info-value">
                        <?php if ($user['is_verified']): ?>
                            <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Verified</span>
                            <?php if (!empty($user['verification_level'])): ?>
                                <small class="text-muted ms-2">Level: <?php echo ucfirst($user['verification_level']); ?></small>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="badge bg-warning"><i class="fas fa-clock me-1"></i>Pending Verification</span>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($user['years_experience'])): ?>
                    <div class="info-row">
                        <span class="info-label">Experience:</span>
                        <span class="info-value"><?php echo $user['years_experience']; ?> years</span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['hourly_rate'])): ?>
                    <div class="info-row">
                        <span class="info-label">Hourly Rate:</span>
                        <span class="info-value">$<?php echo number_format($user['hourly_rate'], 2); ?>/hour</span>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Recent Sessions -->
            <?php if (!empty($sessions)): ?>
            <div class="info-card">
                <h5><i class="fas fa-history me-2 text-primary"></i>Recent Sessions</h5>
                <?php foreach ($sessions as $session): ?>
                    <div class="session-item <?php echo !empty($session['is_active']) ? 'session-active' : 'session-inactive'; ?>">
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between">
                                <strong><?php echo date('M d, Y H:i', strtotime($session['login_time'])); ?></strong>
                                <?php if (!empty($session['is_active'])): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Ended</span>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted">
                                IP: <?php echo $session['ip_address'] ?? 'Unknown'; ?> | 
                                Last activity: <?php echo !empty($session['last_activity']) ? date('H:i', strtotime($session['last_activity'])) : 'N/A'; ?>
                            </small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Documents Section -->
    <?php if (!empty($documents)): ?>
    <div class="info-card">
        <h5><i class="fas fa-file-alt me-2 text-primary"></i>Verification Documents</h5>
        <div class="row">
            <?php foreach ($documents as $doc): ?>
                <div class="col-md-6">
                    <div class="document-item">
                        <div class="document-icon">
                            <i class="fas fa-<?php 
                                echo $doc['document_type'] == 'id_card' ? 'id-card' : 
                                    ($doc['document_type'] == 'license' ? 'certificate' : 
                                    ($doc['document_type'] == 'insurance' ? 'shield-alt' : 'file-alt')); 
                            ?>"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between">
                                <strong><?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?></strong>
                                <span class="badge bg-<?php 
                                    echo $doc['status'] == 'approved' ? 'success' : 
                                        ($doc['status'] == 'rejected' ? 'danger' : 'warning'); 
                                ?>">
                                    <?php echo ucfirst($doc['status']); ?>
                                </span>
                            </div>
                            <small class="text-muted">Uploaded: <?php echo date('M d, Y', strtotime($doc['uploaded_at'])); ?></small>
                            <?php if (!empty($doc['rejection_reason'])): ?>
                                <div class="text-danger small mt-1">
                                    <i class="fas fa-exclamation-circle me-1"></i><?php echo htmlspecialchars($doc['rejection_reason']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($doc['document_file'])): ?>
                            <a href="<?php echo $base_url; ?>/uploads/documents/<?php echo urlencode($doc['document_file']); ?>" target="_blank" class="btn btn-sm btn-outline-primary ms-2">
                                <i class="fas fa-eye"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Activity Log -->
    <?php if (!empty($activities)): ?>
    <div class="info-card">
        <h5><i class="fas fa-history me-2 text-primary"></i>Recent Activity</h5>
        <?php foreach ($activities as $activity): ?>
            <div class="activity-item">
                <div class="d-flex justify-content-between">
                    <strong><?php echo htmlspecialchars($activity['action'] ?? ''); ?></strong>
                    <small class="text-muted"><?php echo isset($activity['created_at']) ? date('M d, H:i', strtotime($activity['created_at'])) : ''; ?></small>
                </div>
                <?php if (!empty($activity['details'])): ?>
                    <p class="mb-0 small text-muted"><?php echo htmlspecialchars($activity['details']); ?></p>
                <?php endif; ?>
                <?php if (!empty($activity['ip_address'])): ?>
                    <small class="text-muted">IP: <?php echo $activity['ip_address']; ?></small>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Action Buttons -->
    <div class="text-end mt-4">
        <a href="users.php" class="btn btn-secondary me-2">
            <i class="fas fa-arrow-left me-2"></i>Back to Users
        </a>
        <button onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)" class="btn btn-primary">
            <i class="fas fa-edit me-2"></i>Edit User
        </button>
    </div>
</div>

<script>
function editUser(user) {
    // Redirect to users.php with edit action
    window.location.href = 'users.php?edit=' + user.id;
}
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>