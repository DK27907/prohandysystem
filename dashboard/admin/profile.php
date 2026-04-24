<?php
// dashboard/admin/profile.php
ob_start();
define('PAGE_TITLE', 'Admin Profile');

// Include required files
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';

// Make $pdo global
global $pdo;

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$base_url = '/handyman_platform';
$success_message = '';
$error_message = '';

// Helper function to get clean avatar URL
function getCleanAvatarUrl($avatar, $first_name, $last_name) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size=150&background=667eea&color=fff&bold=true&length=2";
}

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
                            if (function_exists('logAudit')) {
                                logAudit($user_id, 'update_profile', 'users', $user_id, null, ['name' => $first_name . ' ' . $last_name]);
                            }
                            $success_message = 'Profile updated successfully';
                            
                            // Update session variables
                            $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                            $_SESSION['user_first_name'] = $first_name;
                            $_SESSION['user_last_name'] = $last_name;
                            
                            // Refresh user data
                            $user = getUserProfile($user_id);
                        }
                    } catch (PDOException $e) {
                        $error_message = 'Failed to update profile: ' . $e->getMessage();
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
                            if (function_exists('logAudit')) {
                                logAudit($user_id, 'change_password', 'users', $user_id);
                            }
                            $success_message = 'Password changed successfully';
                        }
                    } else {
                        $error_message = 'Current password is incorrect';
                    }
                }
                break;
                
            case 'update_avatar':
                if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                    $result = uploadAvatar($user_id, $_FILES['avatar']);
                    if ($result['success']) {
                        $success_message = 'Profile picture updated successfully';
                        
                        // Update session avatar if exists
                        if (!empty($result['avatar'])) {
                            $_SESSION['user_avatar'] = $result['avatar'];
                        }
                        
                        // Refresh user data
                        $user = getUserProfile($user_id);
                    } else {
                        $error_message = $result['message'];
                    }
                } else {
                    $error_message = 'Please select an image to upload';
                }
                break;
                
            case 'remove_avatar':
                if (function_exists('deleteAvatar')) {
                    if (deleteAvatar($user_id)) {
                        $success_message = 'Profile picture removed successfully';
                        
                        // Clear session avatar
                        $_SESSION['user_avatar'] = null;
                        
                        // Refresh user data
                        $user = getUserProfile($user_id);
                    } else {
                        $error_message = 'Failed to remove profile picture';
                    }
                } else {
                    $error_message = 'Delete avatar function not available';
                }
                break;
        }
    }
}

// Get fresh user data after any updates
$user = getUserProfile($user_id);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.profile-container { padding: 30px; }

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

.profile-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}
.profile-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}
@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.avatar-container {
    position: relative;
    width: 150px;
    height: 150px;
    margin: 0 auto 20px;
}

.profile-avatar-large {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 64px;
    font-weight: 700;
    color: #667eea;
    border: 4px solid rgba(255,255,255,0.3);
    overflow: hidden;
    transition: all 0.3s;
}
.profile-avatar-large img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-upload-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(0,0,0,0.6);
    color: white;
    text-align: center;
    padding: 8px;
    border-radius: 0 0 75px 75px;
    opacity: 0;
    transition: opacity 0.3s;
    cursor: pointer;
    font-size: 14px;
}
.avatar-container:hover .avatar-upload-overlay {
    opacity: 1;
}

.avatar-upload-input {
    display: none;
}

.avatar-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    margin-top: 10px;
}
.avatar-btn {
    background: rgba(255,255,255,0.2);
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 20px;
    cursor: pointer;
    transition: all 0.3s;
    font-size: 14px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.avatar-btn:hover {
    background: rgba(255,255,255,0.3);
    transform: translateY(-2px);
    color: white;
}

.profile-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.profile-card h5 {
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
    color: #495057;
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

.btn-save {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s;
    cursor: pointer;
}
.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.4);
}

.form-control {
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 12px 15px;
    transition: all 0.3s;
    width: 100%;
}
.form-control:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
    outline: none;
}

.upload-progress {
    display: none;
    margin-top: 10px;
}
.progress {
    height: 5px;
    background: rgba(255,255,255,0.2);
    border-radius: 3px;
    overflow: hidden;
}
.progress-bar {
    height: 100%;
    background: white;
    transition: width 0.3s;
}

.form-label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 600;
    color: #495057;
}
</style>

<div class="profile-container">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/admin/dashboard.php" class="nav-menu-item">
            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/profile.php" class="nav-menu-item active">
            <i class="fas fa-user me-2"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item">
            <i class="fas fa-cog me-2"></i>Settings
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users me-2"></i>Users
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php" class="nav-menu-item">
            <i class="fas fa-check-circle me-2"></i>Verifications
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/services.php" class="nav-menu-item">
            <i class="fas fa-tools me-2"></i>Services
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/reports.php" class="nav-menu-item">
            <i class="fas fa-chart-bar me-2"></i>Reports
        </a>
    </div>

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

    <!-- Profile Header -->
    <div class="profile-header">
        <div class="row align-items-center">
            <div class="col-md-2 text-center">
                <div class="avatar-container">
                    <div class="profile-avatar-large" id="avatarDisplay">
                        <?php 
                        // Get clean avatar URL
                        $avatar_url = getCleanAvatarUrl($user['avatar'] ?? null, $user['first_name'] ?? 'A', $user['last_name'] ?? 'D');
                        ?>
                        <img src="<?php echo $avatar_url; ?>" alt="Profile Avatar" id="profileAvatar" 
                             style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    
                    <!-- Upload Overlay -->
                    <div class="avatar-upload-overlay" onclick="document.getElementById('avatarInput').click();">
                        <i class="fas fa-camera me-1"></i> Change Photo
                    </div>
                </div>
                
                <!-- Avatar Actions -->
                <div class="avatar-actions">
                    <form method="POST" enctype="multipart/form-data" id="avatarUploadForm">
                        <input type="hidden" name="action" value="update_avatar">
                        <input type="file" name="avatar" id="avatarInput" class="avatar-upload-input" 
                               accept="image/jpeg,image/jpg,image/png,image/gif" onchange="uploadAvatar()">
                        <button type="button" class="avatar-btn" onclick="document.getElementById('avatarInput').click();">
                            <i class="fas fa-upload"></i> Upload
                        </button>
                    </form>
                    
                    <?php if (!empty($user['avatar']) && $user['avatar'] !== 'default-avatar.png' && $user['avatar'] !== 'null'): ?>
                        <form method="POST" id="removeAvatarForm" style="display: inline;">
                            <input type="hidden" name="action" value="remove_avatar">
                            <button type="button" class="avatar-btn" onclick="confirmRemoveAvatar()">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                
                <!-- Upload Progress -->
                <div class="upload-progress" id="uploadProgress">
                    <div class="progress">
                        <div class="progress-bar" id="progressBar" style="width: 0%"></div>
                    </div>
                    <small class="text-white">Uploading...</small>
                </div>
            </div>
            
            <div class="col-md-6">
                <h1 class="display-4 mb-2" id="displayName"><?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?></h1>
                <p class="lead mb-2">
                    <i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($user['email'] ?? ''); ?>
                </p>
                <?php if (!empty($user['phone'])): ?>
                    <p class="lead mb-2">
                        <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($user['phone']); ?>
                    </p>
                <?php endif; ?>
                <p>
                    <i class="fas fa-calendar me-2"></i>Member since <?php echo isset($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : 'Unknown'; ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <span class="badge bg-light text-dark p-3">
                    <i class="fas fa-user-tag me-2"></i>Administrator
                </span>
                <br>
                <span class="badge bg-success p-2 mt-2">
                    <i class="fas fa-circle me-1"></i>Active
                </span>
            </div>
        </div>
    </div>

    <!-- Profile Information and Security -->
    <div class="row">
        <!-- Left Column - Profile Information -->
        <div class="col-md-6">
            <div class="profile-card">
                <h5><i class="fas fa-user-circle me-2 text-primary"></i>Personal Information</h5>
                <form method="POST" id="profileForm">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">First Name</label>
                            <input type="text" name="first_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required
                                   onchange="updatePreview()">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Name</label>
                            <input type="text" name="last_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required
                                   onchange="updatePreview()">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" readonly disabled>
                        <small class="text-muted">Email cannot be changed</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" name="phone" class="form-control" 
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save me-2"></i>Update Profile
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Right Column - Security -->
        <div class="col-md-6">
            <div class="profile-card">
                <h5><i class="fas fa-lock me-2 text-primary"></i>Security</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                        <small class="text-muted">Minimum 6 characters</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    
                    <button type="submit" class="btn-save">
                        <i class="fas fa-key me-2"></i>Change Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function uploadAvatar() {
    const input = document.getElementById('avatarInput');
    const form = document.getElementById('avatarUploadForm');
    const progress = document.getElementById('uploadProgress');
    const progressBar = document.getElementById('progressBar');
    
    if (input.files && input.files[0]) {
        const file = input.files[0];
        
        // Validate file type
        const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        if (!validTypes.includes(file.type)) {
            alert('Please select a valid image file (JPG, PNG, or GIF)');
            return;
        }
        
        // Validate file size (2MB)
        if (file.size > 2 * 1024 * 1024) {
            alert('File size must be less than 2MB');
            return;
        }
        
        // Show progress
        progress.style.display = 'block';
        progressBar.style.width = '0%';
        
        // Create FormData
        const formData = new FormData(form);
        
        // Use XMLHttpRequest for better reliability
        const xhr = new XMLHttpRequest();
        
        xhr.upload.addEventListener('progress', function(e) {
            if (e.lengthComputable) {
                const percentComplete = Math.round((e.loaded / e.total) * 100);
                progressBar.style.width = percentComplete + '%';
            }
        });
        
        xhr.addEventListener('load', function() {
            if (xhr.status === 200) {
                progressBar.style.width = '100%';
                setTimeout(() => {
                    window.location.reload();
                }, 500);
            } else {
                progress.style.display = 'none';
                alert('Upload failed. Please try again.');
            }
        });
        
        xhr.addEventListener('error', function() {
            progress.style.display = 'none';
            alert('Upload failed. Please check your connection.');
        });
        
        xhr.open('POST', window.location.href, true);
        xhr.send(formData);
    }
}

function confirmRemoveAvatar() {
    if (confirm('Are you sure you want to remove your profile picture?')) {
        document.getElementById('removeAvatarForm').submit();
    }
}

// Preview image before upload
document.getElementById('avatarInput')?.addEventListener('change', function(e) {
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const avatarImg = document.getElementById('profileAvatar');
            avatarImg.src = e.target.result;
        }
        reader.readAsDataURL(this.files[0]);
    }
});

// Update name preview in header
function updatePreview() {
    const firstName = document.querySelector('input[name="first_name"]').value;
    const lastName = document.querySelector('input[name="last_name"]').value;
    const displayName = document.getElementById('displayName');
    
    if (firstName && lastName) {
        displayName.textContent = firstName + ' ' + lastName;
    }
}

// Auto-refresh after profile update
document.getElementById('profileForm')?.addEventListener('submit', function(e) {
    // Let the form submit normally, but we'll reload after
    setTimeout(function() {
        window.location.reload();
    }, 1000);
});
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>