<?php
// settings.php
ob_start();
define('PAGE_TITLE', 'Account Settings');

// Include required files with correct paths
require_once __DIR__ . '/includes/config/constants.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/config/session.php';
require_once __DIR__ . '/includes/functions/profile_functions.php';
require_once __DIR__ . '/includes/functions/admin_functions.php';

// Make $pdo global
global $pdo;

// Check if user is logged in
requireLogin();

$user_id = $_SESSION['user_id'];
$base_url = '/handyman_platform';

$success_message = '';
$error_message = '';

// Get user data
$user = getUserProfile($user_id);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                $first_name = trim($_POST['first_name'] ?? '');
                $last_name = trim($_POST['last_name'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                
                if (empty($first_name) || empty($last_name)) {
                    $error_message = 'First name and last name are required';
                } else {
                    try {
                        $stmt = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ? WHERE id = ?");
                        if ($stmt->execute([$first_name, $last_name, $phone, $user_id])) {
                            if (function_exists('logActivity')) {
                                logActivity($user_id, 'update_profile', 'Updated profile information');
                            }
                            $success_message = 'Profile updated successfully';
                            $user = getUserProfile($user_id); // Refresh user data
                        }
                    } catch (PDOException $e) {
                        $error_message = 'Failed to update profile';
                    }
                }
                break;
                
            case 'change_password':
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['new_password'] ?? '';
                $confirm_password = $_POST['confirm_password'] ?? '';
                
                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    $error_message = 'All password fields are required';
                } elseif ($new_password !== $confirm_password) {
                    $error_message = 'New passwords do not match';
                } elseif (strlen($new_password) < 6) {
                    $error_message = 'Password must be at least 6 characters';
                } else {
                    // Verify current password
                    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $db_user = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($db_user && password_verify($current_password, $db_user['password'])) {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                        if ($stmt->execute([$hashed_password, $user_id])) {
                            if (function_exists('logActivity')) {
                                logActivity($user_id, 'change_password', 'Changed password');
                            }
                            $success_message = 'Password changed successfully';
                        }
                    } else {
                        $error_message = 'Current password is incorrect';
                    }
                }
                break;
                
            case 'update_notifications':
                $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
                $sms_notifications = isset($_POST['sms_notifications']) ? 1 : 0;
                
                try {
                    // Check if columns exist
                    $columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                    
                    $updates = [];
                    $params = [];
                    
                    if (in_array('email_notifications', $columns)) {
                        $updates[] = "email_notifications = ?";
                        $params[] = $email_notifications;
                    }
                    if (in_array('sms_notifications', $columns)) {
                        $updates[] = "sms_notifications = ?";
                        $params[] = $sms_notifications;
                    }
                    
                    if (!empty($updates)) {
                        $params[] = $user_id;
                        $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
                        $stmt = $pdo->prepare($sql);
                        if ($stmt->execute($params)) {
                            $success_message = 'Notification settings updated';
                            $user = getUserProfile($user_id);
                        }
                    }
                } catch (PDOException $e) {
                    $error_message = 'Failed to update notification settings';
                }
                break;
                
            case 'update_privacy':
                $profile_public = isset($_POST['profile_public']) ? 1 : 0;
                $show_email = isset($_POST['show_email']) ? 1 : 0;
                $show_phone = isset($_POST['show_phone']) ? 1 : 0;
                
                try {
                    // Check if columns exist
                    $columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                    
                    $updates = [];
                    $params = [];
                    
                    if (in_array('profile_public', $columns)) {
                        $updates[] = "profile_public = ?";
                        $params[] = $profile_public;
                    }
                    if (in_array('show_email', $columns)) {
                        $updates[] = "show_email = ?";
                        $params[] = $show_email;
                    }
                    if (in_array('show_phone', $columns)) {
                        $updates[] = "show_phone = ?";
                        $params[] = $show_phone;
                    }
                    
                    if (!empty($updates)) {
                        $params[] = $user_id;
                        $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
                        $stmt = $pdo->prepare($sql);
                        if ($stmt->execute($params)) {
                            $success_message = 'Privacy settings updated';
                            $user = getUserProfile($user_id);
                        }
                    }
                } catch (PDOException $e) {
                    $error_message = 'Failed to update privacy settings';
                }
                break;
        }
    }
}

require_once __DIR__ . '/includes/components/header.php';
?>

<style>
.settings-container { padding: 30px; }
.nav-menu {
    background: white;
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.nav-menu-item {
    display: inline-flex;
    align-items: center;
    padding: 12px 24px;
    margin: 0 2px;
    border-radius: 12px;
    color: #2c3e50;
    text-decoration: none;
    transition: all 0.3s;
    font-weight: 500;
}
.nav-menu-item i { margin-right: 8px; font-size: 1.1rem; }
.nav-menu-item:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}
.nav-menu-item.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}
.settings-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.settings-card h5 {
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}
.form-group { margin-bottom: 20px; }
.form-group label {
    font-weight: 600;
    margin-bottom: 8px;
    display: block;
    color: #495057;
}
.form-control {
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 12px 15px;
    transition: all 0.3s;
}
.form-control:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
}
.btn-save {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s;
}
.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.4);
}
.form-check-input {
    width: 20px;
    height: 20px;
    margin-right: 10px;
    cursor: pointer;
}
.form-check-input:checked {
    background-color: #667eea;
    border-color: #667eea;
}
.form-check-label { cursor: pointer; }
.info-box {
    background: #e7f3ff;
    border-left: 4px solid #667eea;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}
</style>

<div class="settings-container">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/<?php echo $_SESSION['user_type']; ?>/dashboard.php" class="nav-menu-item">
            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/profile.php" class="nav-menu-item">
            <i class="fas fa-user me-2"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item active">
            <i class="fas fa-cog me-2"></i>Settings
        </a>
        <?php if ($_SESSION['user_type'] == 'admin'): ?>
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users me-2"></i>Users
        </a>
        <?php endif; ?>
    </div>

    <h2 class="mb-4"><i class="fas fa-cog me-2"></i>Account Settings</h2>

    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-6">
            <!-- Profile Information -->
            <div class="settings-card">
                <h5><i class="fas fa-user-circle me-2 text-primary"></i>Profile Information</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>First Name</label>
                            <input type="text" name="first_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" readonly disabled>
                        <small class="text-muted">Email cannot be changed</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="tel" name="phone" class="form-control" 
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save me-2"></i>Update Profile
                    </button>
                </form>
            </div>

            <!-- Notification Settings -->
            <div class="settings-card">
                <h5><i class="fas fa-bell me-2 text-primary"></i>Notification Settings</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="update_notifications">
                    
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="email_notifications" 
                               name="email_notifications" <?php echo !empty($user['email_notifications']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="email_notifications">
                            <strong>Email Notifications</strong>
                            <p class="text-muted small mb-0">Receive updates via email</p>
                        </label>
                    </div>
                    
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="sms_notifications" 
                               name="sms_notifications" <?php echo !empty($user['sms_notifications']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="sms_notifications">
                            <strong>SMS Notifications</strong>
                            <p class="text-muted small mb-0">Receive text messages</p>
                        </label>
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save me-2"></i>Save Notification Settings
                    </button>
                </form>
            </div>
        </div>

        <div class="col-md-6">
            <!-- Change Password -->
            <div class="settings-card">
                <h5><i class="fas fa-lock me-2 text-primary"></i>Change Password</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                        <small class="text-muted">Minimum 6 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-key me-2"></i>Change Password
                    </button>
                </form>
            </div>

            <!-- Privacy Settings -->
            <div class="settings-card">
                <h5><i class="fas fa-shield-alt me-2 text-primary"></i>Privacy Settings</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="update_privacy">
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="profile_public" 
                               name="profile_public" <?php echo !empty($user['profile_public']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="profile_public">
                            <strong>Public Profile</strong>
                            <p class="text-muted small mb-0">Allow others to view your profile</p>
                        </label>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="show_email" 
                               name="show_email" <?php echo !empty($user['show_email']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="show_email">
                            <strong>Show Email</strong>
                            <p class="text-muted small mb-0">Display your email on your profile</p>
                        </label>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="show_phone" 
                               name="show_phone" <?php echo !empty($user['show_phone']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="show_phone">
                            <strong>Show Phone</strong>
                            <p class="text-muted small mb-0">Display your phone on your profile</p>
                        </label>
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save me-2"></i>Save Privacy Settings
                    </button>
                </form>
            </div>

            <!-- Danger Zone (for admins only) -->
           <!-- Danger Zone (for admins only) -->
<?php if ($_SESSION['user_type'] == 'admin'): ?>
<div class="settings-card border-danger">
    <h5 class="text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Danger Zone</h5>
    <div class="info-box">
        <i class="fas fa-info-circle me-2"></i>
        These actions are irreversible. Please be careful.
    </div>
    
    <button class="btn btn-outline-danger w-100 mb-2" data-bs-toggle="modal" data-bs-target="#deactivateModal">
        <i class="fas fa-power-off me-2"></i>Deactivate Account
    </button>
    
    <button class="btn btn-outline-danger w-100 mb-2" data-bs-toggle="modal" data-bs-target="#deleteModal">
        <i class="fas fa-trash me-2"></i>Delete Account
    </button>
    
    <button class="btn btn-outline-warning w-100" data-bs-toggle="modal" data-bs-target="#logoutAllModal">
        <i class="fas fa-sign-out-alt me-2"></i>Logout All Sessions
    </button>
</div>
<?php endif; ?>

<!-- Deactivate Account Modal -->
<div class="modal fade" id="deactivateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Deactivate Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="deactivate-account.php">
                <div class="modal-body">
                    <p>Are you sure you want to deactivate your account?</p>
                    <p class="text-warning">You will not be able to access your account until you reactivate it.</p>
                    
                    <div class="mb-3">
                        <label class="form-label">Enter your password to confirm:</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Deactivate Account</button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Deactivate Account Modal -->
<div class="modal fade" id="deactivateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Deactivate Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to deactivate your account?</p>
                <div class="alert alert-warning">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>What happens when you deactivate:</strong>
                    <ul class="mb-0 mt-2">
                        <li>Your profile will be hidden from public view</li>
                        <li>You won't receive any notifications</li>
                        <li>You can reactivate by logging in again within 30 days</li>
                        <li>All your data will be preserved</li>
                    </ul>
                </div>
                <p class="mb-0">Click "Continue" to proceed to the deactivation page.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <a href="<?php echo $base_url; ?>/deactivate-account.php" class="btn btn-warning">
                    <i class="fas fa-power-off me-2"></i>Continue
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Delete Account Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Delete Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to permanently delete your account?</p>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <strong>This action CANNOT be undone!</strong>
                    <ul class="mb-0 mt-2">
                        <li>All your personal information will be permanently deleted</li>
                        <li>All your activity logs will be removed</li>
                        <li>You will lose access to all platform features</li>
                        <li>This action is irreversible</li>
                    </ul>
                </div>
                <div class="form-group mt-3">
                    <label>Type "DELETE" to confirm:</label>
                    <input type="text" id="deleteConfirm" class="form-control" placeholder="DELETE">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="deleteAccountBtn" disabled onclick="deleteAccount()">
                    <i class="fas fa-trash me-2"></i>Permanently Delete Account
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Logout All Sessions Modal -->
<div class="modal fade" id="logoutAllModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-sign-out-alt me-2"></i>Logout All Sessions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>This will log you out from all devices where you're currently logged in.</p>
                <p>You'll need to log in again on all your devices.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="logout-all.php">
                    <button type="submit" class="btn btn-info">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout All Sessions
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Enable delete button when user types DELETE
document.getElementById('deleteConfirm')?.addEventListener('input', function() {
    document.getElementById('deleteAccountBtn').disabled = this.value !== 'DELETE';
});

function deleteAccount() {
    if (confirm('FINAL WARNING: This will permanently delete your account and all associated data. Are you absolutely sure?')) {
        window.location.href = '<?php echo $base_url; ?>/delete-account.php';
    }
}
</script>

<?php 
require_once __DIR__ . '/includes/components/footer.php'; 
ob_end_flush();
?>