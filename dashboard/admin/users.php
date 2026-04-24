<?php
// dashboard/admin/users.php
ob_start();
define('PAGE_TITLE', 'User Management');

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

$action_message = '';
$action_error = '';

/**
 * Helper function to get clean avatar URL
 */
function getCleanAvatarUrl($avatar, $first_name, $last_name) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size=60&background=4361ee&color=fff&bold=true&length=2";
}

// Handle add new user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $first_name = trim($_POST['first_name'] ?? '');
                $last_name = trim($_POST['last_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $user_type = $_POST['user_type'] ?? 'homeowner';
                $phone = trim($_POST['phone'] ?? '');
                
                // Validate
                $errors = [];
                if (empty($first_name)) $errors[] = 'First name is required';
                if (empty($last_name)) $errors[] = 'Last name is required';
                if (empty($email)) $errors[] = 'Email is required';
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format';
                if (empty($password)) $errors[] = 'Password is required';
                if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters';
                
                // Check if email exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $errors[] = 'Email already exists';
                }
                
                if (empty($errors)) {
                    try {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        
                        // Check table structure
                        $columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                        
                        // Build insert query
                        $insert_fields = ['first_name', 'last_name', 'email', 'password', 'user_type', 'created_at'];
                        $insert_values = [$first_name, $last_name, $email, $hashed_password, $user_type, date('Y-m-d H:i:s')];
                        $placeholders = ['?', '?', '?', '?', '?', '?'];
                        
                        if (in_array('phone', $columns)) {
                            $insert_fields[] = 'phone';
                            $insert_values[] = $phone;
                            $placeholders[] = '?';
                        }
                        
                        if (in_array('username', $columns)) {
                            $username = explode('@', $email)[0] . '_' . rand(100, 999);
                            $insert_fields[] = 'username';
                            $insert_values[] = $username;
                            $placeholders[] = '?';
                        }
                        
                        if (in_array('account_status', $columns)) {
                            $insert_fields[] = 'account_status';
                            $insert_values[] = 'active';
                            $placeholders[] = '?';
                        }
                        
                        $sql = "INSERT INTO users (" . implode(', ', $insert_fields) . ") 
                                VALUES (" . implode(', ', $placeholders) . ")";
                        
                        $stmt = $pdo->prepare($sql);
                        
                        if ($stmt->execute($insert_values)) {
                            $user_id = $pdo->lastInsertId();
                            
                            // Create handyman profile if needed
                            if ($user_type == 'handyman') {
                                $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                                if (in_array('handyman_profiles', $tables)) {
                                    $stmt = $pdo->prepare("INSERT INTO handyman_profiles (user_id) VALUES (?)");
                                    $stmt->execute([$user_id]);
                                }
                            }
                            
                            if (function_exists('logActivity')) {
                                logActivity($_SESSION['user_id'], 'create_user', "Created new {$user_type} user: {$first_name} {$last_name}");
                            }
                            
                            $action_message = 'User created successfully';
                        } else {
                            $action_error = 'Failed to create user';
                        }
                    } catch (PDOException $e) {
                        if ($e->errorInfo[1] == 1062) {
                            if (strpos($e->getMessage(), 'username') !== false) {
                                $action_error = 'Username already exists. Please try again.';
                            } else {
                                $action_error = 'Email already exists. Please use a different email.';
                            }
                        } else {
                            $action_error = 'Database error: ' . $e->getMessage();
                        }
                        error_log("Error creating user: " . $e->getMessage());
                    }
                } else {
                    $action_error = implode('<br>', $errors);
                }
                break;
                
            case 'edit':
                $user_id = (int)$_POST['user_id'];
                $first_name = trim($_POST['first_name'] ?? '');
                $last_name = trim($_POST['last_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $account_status = $_POST['account_status'] ?? 'active';
                
                try {
                    // Check if email exists for another user
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                    $stmt->execute([$email, $user_id]);
                    if ($stmt->fetch()) {
                        $action_error = 'Email already exists for another user';
                        break;
                    }
                    
                    $sql = "UPDATE users SET first_name = ?, last_name = ?, email = ?";
                    $params = [$first_name, $last_name, $email];
                    
                    $columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                    if (in_array('phone', $columns)) {
                        $sql .= ", phone = ?";
                        $params[] = $phone;
                    }
                    if (in_array('account_status', $columns)) {
                        $sql .= ", account_status = ?";
                        $params[] = $account_status;
                    }
                    
                    $sql .= " WHERE id = ?";
                    $params[] = $user_id;
                    
                    $stmt = $pdo->prepare($sql);
                    if ($stmt->execute($params)) {
                        if (function_exists('logActivity')) {
                            logActivity($_SESSION['user_id'], 'edit_user', "Edited user: {$first_name} {$last_name}");
                        }
                        $action_message = 'User updated successfully';
                    }
                } catch (PDOException $e) {
                    $action_error = 'Failed to update user: ' . $e->getMessage();
                }
                break;
                
            case 'delete':
                $user_id = (int)$_POST['user_id'];
                
                try {
                    $stmt = $pdo->prepare("UPDATE users SET deleted_at = NOW(), account_status = 'deleted' WHERE id = ?");
                    if ($stmt->execute([$user_id])) {
                        if (function_exists('logActivity')) {
                            logActivity($_SESSION['user_id'], 'delete_user', "Deleted user ID: {$user_id}");
                        }
                        $action_message = 'User deleted successfully';
                    }
                } catch (PDOException $e) {
                    $action_error = 'Failed to delete user: ' . $e->getMessage();
                }
                break;
                
            case 'suspend':
                $user_id = (int)$_POST['user_id'];
                
                try {
                    $stmt = $pdo->prepare("UPDATE users SET account_status = 'suspended' WHERE id = ?");
                    if ($stmt->execute([$user_id])) {
                        if (function_exists('logActivity')) {
                            logActivity($_SESSION['user_id'], 'suspend_user', "Suspended user ID: {$user_id}");
                        }
                        $action_message = 'User suspended successfully';
                    }
                } catch (PDOException $e) {
                    $action_error = 'Failed to suspend user';
                }
                break;
                
            case 'activate':
                $user_id = (int)$_POST['user_id'];
                
                try {
                    $stmt = $pdo->prepare("UPDATE users SET account_status = 'active' WHERE id = ?");
                    if ($stmt->execute([$user_id])) {
                        if (function_exists('logActivity')) {
                            logActivity($_SESSION['user_id'], 'activate_user', "Activated user ID: {$user_id}");
                        }
                        $action_message = 'User activated successfully';
                    }
                } catch (PDOException $e) {
                    $action_error = 'Failed to activate user';
                }
                break;
        }
    }
}

// Get filters
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query - Use verification from users table, not handyman_profiles
$sql = "SELECT u.*, 
        hp.business_name,
        (SELECT COUNT(*) FROM verification_documents WHERE user_id = u.id AND status = 'pending') as pending_docs
        FROM users u
        LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
        WHERE u.deleted_at IS NULL";

$params = [];

if (!empty($type_filter)) {
    $sql .= " AND u.user_type = ?";
    $params[] = $type_filter;
}

if (!empty($status_filter)) {
    $sql .= " AND u.account_status = ?";
    $params[] = $status_filter;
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
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.users-container { padding: 30px; }
.user-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}
.user-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}
.user-avatar-img {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: 2px solid #fff;
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
}
.user-avatar-fallback {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    font-weight: 600;
    border: 2px solid #fff;
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
}
.user-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
    margin-right: 5px;
}
.badge-admin { background: #dc3545; color: white; }
.badge-handyman { background: #28a745; color: white; }
.badge-homeowner { background: #17a2b8; color: white; }
.badge-verified { background: #28a745; color: white; }
.badge-pending { background: #ffc107; color: #212529; }
.badge-rejected { background: #dc3545; color: white; }
.badge-active { background: #28a745; color: white; }
.badge-suspended { background: #ffc107; color: #212529; }
.badge-deleted { background: #6c757d; color: white; }
.action-btn {
    padding: 8px 15px;
    border-radius: 8px;
    border: none;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
    margin-right: 5px;
}
.action-btn:hover { transform: translateY(-2px); }
.action-btn.suspend { background: #ffc107; color: #212529; }
.action-btn.activate { background: #28a745; color: white; }
.action-btn.delete { background: #dc3545; color: white; }
.action-btn.view { background: #17a2b8; color: white; }
.action-btn.edit { background: #6c757d; color: white; }
.filter-section {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    padding: 20px;
    color: white;
    margin-bottom: 20px;
}
.stats-card .value { font-size: 2rem; font-weight: 700; }
.stats-card .label { font-size: 0.9rem; opacity: 0.9; text-transform: uppercase; }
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

<div class="users-container">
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
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item active">
            <i class="fas fa-users me-2"></i>Users
        </a>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-users me-2"></i>User Management</h2>
        <button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="fas fa-user-plus me-2"></i>Add New User
        </button>
    </div>

    <?php if ($action_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($action_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($action_error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $action_error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stats-card">
                <div class="value"><?php echo count($users); ?></div>
                <div class="label">Total Users</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                <div class="value">
                    <?php 
                    $active_count = 0;
                    foreach ($users as $u) {
                        if (isset($u['account_status']) && $u['account_status'] == 'active') $active_count++;
                    }
                    echo $active_count;
                    ?>
                </div>
                <div class="label">Active</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                <div class="value">
                    <?php 
                    $pending_count = 0;
                    foreach ($users as $u) {
                        if (isset($u['pending_docs']) && $u['pending_docs'] > 0) $pending_count++;
                    }
                    echo $pending_count;
                    ?>
                </div>
                <div class="label">Pending Docs</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #17a2b8 0%, #0dcaf0 100%);">
                <div class="value">
                    <?php 
                    $handyman_count = 0;
                    foreach ($users as $u) {
                        if (isset($u['user_type']) && $u['user_type'] == 'handyman') $handyman_count++;
                    }
                    echo $handyman_count;
                    ?>
                </div>
                <div class="label">Handymen</div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="admin" <?php echo $type_filter == 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="handyman" <?php echo $type_filter == 'handyman' ? 'selected' : ''; ?>>Handyman</option>
                    <option value="homeowner" <?php echo $type_filter == 'homeowner' ? 'selected' : ''; ?>>Homeowner</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="suspended" <?php echo $status_filter == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                </select>
            </div>
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search name or email..." 
                       value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Filter</button>
            </div>
        </form>
    </div>

    <!-- Users List -->
    <?php if (empty($users)): ?>
        <div class="text-center py-5">
            <i class="fas fa-users-slash fa-4x text-muted mb-3"></i>
            <h5>No users found</h5>
            <p class="text-muted">Try adjusting your filters</p>
        </div>
    <?php else: ?>
        <?php foreach ($users as $user): ?>
            <div class="user-card">
                <div class="row align-items-center">
                    <div class="col-md-1">
                        <?php
                        $avatar_url = '';
                        if (!empty($user['avatar']) && $user['avatar'] !== 'default-avatar.png' && $user['avatar'] !== 'null') {
                            $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $user['avatar'];
                            if (file_exists($file_path)) {
                                $avatar_url = '/handyman_platform/uploads/profiles/' . $user['avatar'] . '?t=' . time();
                            }
                        }
                        
                        if (!empty($avatar_url)): ?>
                            <img src="<?php echo $avatar_url; ?>" alt="Avatar" class="user-avatar-img">
                        <?php else: ?>
                            <div class="user-avatar-fallback">
                                <?php echo strtoupper(substr($user['first_name'] ?? 'U', 0, 1) . substr($user['last_name'] ?? 'S', 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <h5 class="mb-1"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h5>
                        <div class="text-muted small"><?php echo htmlspecialchars($user['email']); ?></div>
                        <?php if (!empty($user['phone'])): ?>
                            <div class="text-muted small"><i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($user['phone']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-2">
                        <span class="user-badge badge-<?php echo $user['user_type']; ?>">
                            <?php echo ucfirst($user['user_type']); ?>
                        </span>
                    </div>
                    <div class="col-md-1">
                        <?php if ($user['user_type'] == 'handyman'): ?>
                            <?php 
                            // Use verification from users table (applies to all users)
                            $is_verified = !empty($user['is_verified']) ? (bool)$user['is_verified'] : false;
                            $verification_status = $user['verification_status'] ?? 'pending';
                            
                            if ($is_verified || $verification_status === 'verified'): 
                            ?>
                                <span class="user-badge badge-verified"><i class="fas fa-check-circle me-1"></i></span>
                            <?php elseif ($verification_status === 'rejected'): ?>
                                <span class="user-badge badge-rejected"><i class="fas fa-times-circle me-1"></i></span>
                            <?php else: ?>
                                <span class="user-badge badge-pending"><i class="fas fa-clock me-1"></i></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="user-badge badge-secondary">N/A</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-1">
                        <?php if (!empty($user['account_status'])): ?>
                            <span class="user-badge badge-<?php echo $user['account_status']; ?>">
                                <?php echo ucfirst($user['account_status']); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-1">
                        <?php if (!empty($user['pending_docs']) && $user['pending_docs'] > 0): ?>
                            <span class="user-badge badge-pending"><i class="fas fa-file me-1"></i> <?php echo $user['pending_docs']; ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-1">
                        <i class="far fa-calendar me-1"></i><?php echo date('M d', strtotime($user['created_at'])); ?>
                    </div>
                    <div class="col-md-2 text-end">
                        <a href="view-user.php?id=<?php echo $user['id']; ?>" class="action-btn view" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <button onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)" class="action-btn edit" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <?php if (isset($user['account_status'])): ?>
                            <?php if ($user['account_status'] == 'active'): ?>
                                <button onclick="suspendUser(<?php echo $user['id']; ?>)" class="action-btn suspend" title="Suspend">
                                    <i class="fas fa-ban"></i>
                                </button>
                            <?php elseif ($user['account_status'] == 'suspended'): ?>
                                <button onclick="activateUser(<?php echo $user['id']; ?>)" class="action-btn activate" title="Activate">
                                    <i class="fas fa-check"></i>
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                        <button onclick="deleteUser(<?php echo $user['id']; ?>)" class="action-btn delete" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">First Name *</label>
                            <input type="text" name="first_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Name *</label>
                            <input type="text" name="last_name" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required>
                        <small class="text-muted">This will be used as username</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" required>
                        <small class="text-muted">Minimum 6 characters</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">User Type *</label>
                        <select name="user_type" class="form-select" required>
                            <option value="homeowner">Homeowner</option>
                            <option value="handyman">Handyman</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">First Name *</label>
                            <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Name *</label>
                            <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" id="edit_email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="phone" id="edit_phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Account Status</label>
                        <select name="account_status" id="edit_status" class="form-select">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Action Forms -->
<form id="suspendForm" method="POST" style="display:none;">
    <input type="hidden" name="action" value="suspend">
    <input type="hidden" name="user_id" id="suspendUserId">
</form>
<form id="activateForm" method="POST" style="display:none;">
    <input type="hidden" name="action" value="activate">
    <input type="hidden" name="user_id" id="activateUserId">
</form>
<form id="deleteForm" method="POST" style="display:none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="user_id" id="deleteUserId">
</form>

<script>
function editUser(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_first_name').value = user.first_name || '';
    document.getElementById('edit_last_name').value = user.last_name || '';
    document.getElementById('edit_email').value = user.email || '';
    document.getElementById('edit_phone').value = user.phone || '';
    document.getElementById('edit_status').value = user.account_status || 'active';
    
    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

function suspendUser(userId) {
    if (confirm('Are you sure you want to suspend this user?')) {
        document.getElementById('suspendUserId').value = userId;
        document.getElementById('suspendForm').submit();
    }
}

function activateUser(userId) {
    if (confirm('Are you sure you want to activate this user?')) {
        document.getElementById('activateUserId').value = userId;
        document.getElementById('activateForm').submit();
    }
}

function deleteUser(userId) {
    if (confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
        document.getElementById('deleteUserId').value = userId;
        document.getElementById('deleteForm').submit();
    }
}
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>