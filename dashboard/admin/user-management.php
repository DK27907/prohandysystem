<?php
/**
 * ADMIN DASHBOARD - USER MANAGEMENT
 * Manage all user accounts
 * Phase 2 - Handyman Platform
 */

require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/components/dashboard-header.php';

// Check admin access
if ($_SESSION['user_type'] !== 'admin') {
    header('Location: /dashboard.php');
    exit;
}

$admin_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Get filter parameters
$filter_type = $_GET['type'] ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

/**
 * Get all users with filters
 */
function getUsers($filter_type = 'all', $filter_status = 'all', $search = '') {
    global $pdo;
    
    try {
        $sql = "
            SELECT 
                u.*,
                hp.business_name,
                hp.is_verified,
                hp.rating_avg,
                hp.jobs_completed,
                (SELECT COUNT(*) FROM verification_documents vd WHERE vd.user_id = u.id AND vd.status = 'pending') as pending_docs
            FROM users u
            LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
            WHERE u.deleted_at IS NULL
        ";
        
        $params = [];
        
        if ($filter_type !== 'all') {
            $sql .= " AND u.user_type = ?";
            $params[] = $filter_type;
        }
        
        if ($filter_status !== 'all') {
            $sql .= " AND u.account_status = ?";
            $params[] = $filter_status;
        }
        
        if (!empty($search)) {
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
            $search_term = "%$search%";
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $sql .= " ORDER BY u.created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get users error: " . $e->getMessage());
        return [];
    }
}

/**
 * Update user status
 */
function updateUserStatus($user_id, $status) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE users SET account_status = ? WHERE id = ?");
        return $stmt->execute([$status, $user_id]);
    } catch (PDOException $e) {
        error_log("Update user status error: " . $e->getMessage());
        return false;
    }
}

/**
 * Delete user (soft delete)
 */
function deleteUser($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE users SET deleted_at = NOW(), account_status = 'deleted' WHERE id = ?");
        return $stmt->execute([$user_id]);
    } catch (PDOException $e) {
        error_log("Delete user error: " . $e->getMessage());
        return false;
    }
}

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        
        switch ($_POST['action']) {
            case 'activate':
                if (updateUserStatus($target_user_id, 'active')) {
                    $success_message = 'User activated';
                    logAudit($admin_id, 'user_activated', 'users', $target_user_id);
                } else {
                    $error_message = 'Failed to activate user';
                }
                break;
                
            case 'suspend':
                if (updateUserStatus($target_user_id, 'suspended')) {
                    $success_message = 'User suspended';
                    logAudit($admin_id, 'user_suspended', 'users', $target_user_id);
                } else {
                    $error_message = 'Failed to suspend user';
                }
                break;
                
            case 'delete':
                if (deleteUser($target_user_id)) {
                    $success_message = 'User deleted';
                    logAudit($admin_id, 'user_deleted', 'users', $target_user_id);
                } else {
                    $error_message = 'Failed to delete user';
                }
                break;
        }
    }
}

$users = getUsers($filter_type, $filter_status, $search);
?>

<div class="container-fluid py-4">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-lg-2">
            <?php include __DIR__ . '/../../includes/components/admin-sidebar.php'; ?>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-10">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Filters -->
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label for="type" class="form-label">User Type</label>
                            <select class="form-select" id="type" name="type">
                                <option value="all" <?php echo $filter_type === 'all' ? 'selected' : ''; ?>>All Types</option>
                                <option value="homeowner" <?php echo $filter_type === 'homeowner' ? 'selected' : ''; ?>>Homeowners</option>
                                <option value="handyman" <?php echo $filter_type === 'handyman' ? 'selected' : ''; ?>>Handymen</option>
                                <option value="admin" <?php echo $filter_type === 'admin' ? 'selected' : ''; ?>>Admins</option>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="status" class="form-label">Account Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="suspended" <?php echo $filter_status === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="search" class="form-label">Search</label>
                            <input type="text" class="form-control" id="search" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Name or email...">
                        </div>
                        
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-filter me-2"></i>Filter
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Users Table -->
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-users me-2"></i>User Management</h5>
                    <span class="badge bg-primary"><?php echo count($users); ?> Users</span>
                </div>
                <div class="card-body">
                    <?php if (empty($users)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-users-slash fa-4x text-muted mb-3"></i>
                            <h5>No Users Found</h5>
                            <p class="text-muted">Try adjusting your filters</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>User</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Joined</th>
                                        <th>Last Login</th>
                                        <th>Details</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td>#<?php echo $user['id']; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <img src="<?php echo getFileUrl($user['avatar']); ?>" 
                                                         alt="Avatar"
                                                         class="rounded-circle me-2"
                                                         style="width: 40px; height: 40px; object-fit: cover;">
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $user['user_type'] === 'admin' ? 'danger' : 
                                                        ($user['user_type'] === 'handyman' ? 'warning' : 'info'); 
                                                ?>">
                                                    <?php echo ucfirst($user['user_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($user['account_status'] === 'active'): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php elseif ($user['account_status'] === 'suspended'): ?>
                                                    <span class="badge bg-warning">Suspended</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary"><?php echo ucfirst($user['account_status']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                            <td>
                                                <?php echo $user['last_login'] ? date('M d, Y', strtotime($user['last_login'])) : 'Never'; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['user_type'] === 'handyman'): ?>
                                                    <div>
                                                        <small>
                                                            <i class="fas fa-star text-warning"></i> 
                                                            <?php echo number_format($user['rating_avg'] ?? 0, 1); ?>
                                                        </small>
                                                        <br>
                                                        <small>
                                                            <i class="fas fa-briefcase"></i> 
                                                            <?php echo $user['jobs_completed'] ?? 0; ?> jobs
                                                        </small>
                                                        <?php if ($user['pending_docs'] > 0): ?>
                                                            <br>
                                                            <span class="badge bg-warning">
                                                                <?php echo $user['pending_docs']; ?> docs pending
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <?php if ($user['account_status'] === 'active'): ?>
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#suspendModal<?php echo $user['id']; ?>">
                                                            <i class="fas fa-pause"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="action" value="activate">
                                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-success">
                                                                <i class="fas fa-play"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#deleteModal<?php echo $user['id']; ?>">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        
                                        <!-- Suspend Modal -->
                                        <div class="modal fade" id="suspendModal<?php echo $user['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Suspend User</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <input type="hidden" name="action" value="suspend">
                                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                        <div class="modal-body">
                                                            <p>Are you sure you want to suspend <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>?</p>
                                                            <p class="text-warning">The user will not be able to log in or use the platform.</p>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-warning">Suspend</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Delete Modal -->
                                        <div class="modal fade" id="deleteModal<?php echo $user['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Delete User</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                        <div class="modal-body">
                                                            <p>Are you sure you want to delete <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>?</p>
                                                            <p class="text-danger">This action cannot be undone. All user data will be soft-deleted.</p>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-danger">Delete</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/components/dashboard-footer.php'; ?>