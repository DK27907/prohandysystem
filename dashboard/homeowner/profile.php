<?php
/**
 * HOMEOWNER PROFILE MANAGEMENT - FINAL FIXED VERSION
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Profile');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/homeowner_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$success_message = '';
$error_message = '';

// Get homeowner preferences
try {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $preferences = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching preferences: " . $e->getMessage());
    $preferences = [];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            $first_name = $_POST['first_name'] ?? '';
            $last_name = $_POST['last_name'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $address = $_POST['address'] ?? '';
            $city = $_POST['city'] ?? '';
            $state = $_POST['state'] ?? '';
            $zip = $_POST['zip'] ?? '';
            
            try {
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET first_name = ?, last_name = ?, phone = ?, 
                        address = ?, city = ?, state = ?, zip = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$first_name, $last_name, $phone, $address, $city, $state, $zip, $user_id]);
                
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                $_SESSION['user_updated'] = time();
                $_SESSION['user_phone'] = $phone;
                $_SESSION['user_address'] = $address;
                $_SESSION['user_city'] = $city;
                $_SESSION['user_state'] = $state;
                $_SESSION['user_zip'] = $zip;
                
                $success_message = 'Profile updated successfully';
                $user = getUserProfile($user_id);
                
                // Return JSON for AJAX
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => true,
                        'message' => 'Profile updated successfully',
                        'data' => [
                            'first_name' => $first_name,
                            'last_name' => $last_name,
                            'phone' => $phone,
                            'address' => $address,
                            'city' => $city,
                            'state' => $state,
                            'zip' => $zip
                        ]
                    ]);
                    exit();
                }
            } catch (PDOException $e) {
                $error_message = 'Failed to update profile';
                error_log("Profile update error: " . $e->getMessage());
                
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => $error_message
                    ]);
                    exit();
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
            } elseif (strlen($new_password) < 8) {
                $error_message = 'Password must be at least 8 characters';
            } else {
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $hash = $stmt->fetchColumn();
                
                if (password_verify($current_password, $hash)) {
                    $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$new_hash, $user_id]);
                    $success_message = 'Password changed successfully';
                } else {
                    $error_message = 'Current password is incorrect';
                }
            }
            break;
            
        case 'update_preferences':
            $pref_data = [
                'property_type' => $_POST['property_type'] ?? 'house',
                'preferred_contact' => $_POST['preferred_contact'] ?? 'email',
                'pet_owned' => isset($_POST['pet_owned']) ? 1 : 0,
                'service_radius' => $_POST['service_radius'] ?? 25,
                'notify_email' => isset($_POST['notify_email']) ? 1 : 0,
                'notify_sms' => isset($_POST['notify_sms']) ? 1 : 0,
                'notify_push' => isset($_POST['notify_push']) ? 1 : 0,
                'emergency_contact' => $_POST['emergency_contact'] ?? '',
                'preferred_time' => $_POST['preferred_time'] ?? 'anytime'
            ];
            
            if (updateHomeownerPreferences($user_id, $pref_data)) {
                $success_message = 'Preferences updated successfully';
                $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $preferences = $stmt->fetch(PDO::FETCH_ASSOC);
                $_SESSION['preferences_updated'] = time();
            } else {
                $error_message = 'Failed to update preferences';
            }
            break;
            
        case 'upload_avatar':
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $result = uploadAvatar($user_id, $_FILES['avatar']);
                if ($result['success']) {
                    $success_message = 'Profile picture updated successfully';
                    $user = getUserProfile($user_id);
                    $_SESSION['avatar_updated'] = time();
                    $_SESSION['user_avatar'] = $user['avatar'];
                    
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        $new_avatar_url = 'http://localhost/handyman_platform/uploads/profiles/' . $user['avatar'] . '?t=' . time();
                        echo json_encode([
                            'success' => true,
                            'message' => 'Profile picture updated successfully',
                            'avatar_url' => $new_avatar_url,
                            'avatar_filename' => $user['avatar']
                        ]);
                        exit();
                    }
                } else {
                    $error_message = $result['message'];
                    
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode([
                            'success' => false,
                            'message' => $result['message']
                        ]);
                        exit();
                    }
                }
            }
            break;
            
        case 'remove_avatar':
            $result = deleteAvatar($user_id);
            if ($result) {
                $success_message = 'Profile picture removed';
                $user = getUserProfile($user_id);
                $_SESSION['avatar_updated'] = time();
                $_SESSION['user_avatar'] = null;
                
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    $initials_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                    echo json_encode([
                        'success' => true,
                        'message' => 'Profile picture removed',
                        'avatar_url' => $initials_url,
                        'avatar_filename' => null
                    ]);
                    exit();
                }
            } else {
                $error_message = 'Failed to remove profile picture';
            }
            break;
    }
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.profile-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.profile-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.profile-avatar-section {
    position: relative;
    display: inline-block;
}

.profile-avatar {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    border: 5px solid white;
    object-fit: cover;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    background: #f7fafc;
    transition: opacity 0.3s ease;
}

.profile-avatar.loading {
    opacity: 0.5;
}

.avatar-upload-btn {
    position: absolute;
    bottom: 10px;
    right: 10px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #667eea;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    border: 3px solid white;
    transition: all 0.3s ease;
}

.avatar-upload-btn:hover {
    transform: scale(1.1);
}

/* Removed avatar-remove-btn styles */

.profile-name {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

.profile-email {
    font-size: 1.1rem;
    opacity: 0.9;
}

.nav-tabs-custom {
    border: none;
    margin-bottom: 30px;
}

.nav-tabs-custom .nav-link {
    border: none;
    padding: 15px 25px;
    margin-right: 10px;
    border-radius: 15px;
    color: #4a5568;
    font-weight: 600;
    transition: all 0.3s;
}

.nav-tabs-custom .nav-link:hover {
    background: rgba(102,126,234,0.1);
    color: #667eea;
}

.nav-tabs-custom .nav-link.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.form-card {
    background: white;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.form-label {
    font-weight: 600;
    color: #2d3748;
    margin-bottom: 8px;
}

.form-control, .form-select {
    border-radius: 12px;
    border: 2px solid #e2e8f0;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 12px;
    padding: 12px 30px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.real-time-indicator {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: #48bb78;
    color: white;
    padding: 8px 16px;
    border-radius: 50px;
    font-size: 0.85rem;
    box-shadow: 0 5px 15px rgba(72,187,120,0.3);
    display: none;
    z-index: 9999;
}

.real-time-indicator i {
    margin-right: 8px;
}

.real-time-indicator.show {
    display: flex;
    align-items: center;
    animation: slideInRight 0.3s ease;
}

@keyframes slideInRight {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

@keyframes fadeIn {
    from { opacity: 0.5; }
    to { opacity: 1; }
}

.profile-avatar[src*="?t="] {
    animation: fadeIn 0.3s ease;
}

.profile-detail-item {
    margin-top: 10px;
    padding: 8px 15px;
    background: rgba(255,255,255,0.1);
    border-radius: 50px;
    display: inline-block;
    margin-right: 10px;
}

.profile-detail-item i {
    margin-right: 5px;
}
</style>

<!-- Real-time update indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>Profile updated!</span>
</div>

<div class="profile-wrapper">
    <!-- Profile Header -->
    <div class="profile-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <div class="profile-avatar-section me-4">
                        <?php
                        $avatar_filename = $user['avatar'] ?? null;
                        
                        if (!empty($avatar_filename) && $avatar_filename !== 'default-avatar.png' && $avatar_filename !== 'null') {
                            $file_path = dirname(dirname(__DIR__)) . '/uploads/profiles/' . $avatar_filename;
                            if (file_exists($file_path)) {
                                $avatar_url = 'http://localhost/handyman_platform/uploads/profiles/' . $avatar_filename . '?t=' . time();
                            } else {
                                $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                            }
                        } else {
                            $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                        }
                        ?>
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="<?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>" 
                             class="profile-avatar" 
                             id="profileAvatar"
                             onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150); ?>'"
                             data-avatar-updated="<?php echo $_SESSION['avatar_updated'] ?? 0; ?>">
                        <div class="avatar-upload-btn" data-bs-toggle="modal" data-bs-target="#uploadAvatarModal">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                    <div>
                        <h1 class="profile-name" id="profileName"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h1>
                        <p class="profile-email mb-0">
                            <i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($user['email']); ?>
                        </p>
                        <div class="mt-2">
                            <?php if (!empty($user['phone'])): ?>
                                <span class="profile-detail-item" id="profilePhoneDisplay">
                                    <i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?>
                                </span>
                            <?php endif; ?>
                            
                            <?php if (!empty($user['address']) || !empty($user['city']) || !empty($user['state'])): ?>
                                <span class="profile-detail-item" id="profileAddressDisplay">
                                    <i class="fas fa-map-marker-alt"></i> 
                                    <?php 
                                    $location_parts = [];
                                    if (!empty($user['address'])) $location_parts[] = $user['address'];
                                    if (!empty($user['city'])) $location_parts[] = $user['city'];
                                    if (!empty($user['state'])) $location_parts[] = $user['state'];
                                    if (!empty($user['zip'])) $location_parts[] = $user['zip'];
                                    echo htmlspecialchars(implode(', ', $location_parts));
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('dashboard/homeowner/dashboard.php'); ?>" class="btn btn-light btn-lg rounded-pill px-4">
                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs-custom" id="profileTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button">
                <i class="fas fa-user me-2"></i>Profile Information
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button">
                <i class="fas fa-lock me-2"></i>Change Password
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="preferences-tab" data-bs-toggle="tab" data-bs-target="#preferences" type="button">
                <i class="fas fa-sliders-h me-2"></i>Preferences
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="notifications-tab" data-bs-toggle="tab" data-bs-target="#notifications" type="button">
                <i class="fas fa-bell me-2"></i>Notifications
            </button>
        </li>
    </ul>

    <!-- Tab Content -->
    <div class="tab-content">
        <!-- Profile Information Tab -->
        <div class="tab-pane fade show active" id="profile" role="tabpanel">
            <div class="form-card">
                <h4 class="mb-4">Edit Profile Information</h4>
                <form method="POST" id="profileForm">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="first_name" id="firstName"
                                   value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="last_name" id="lastName"
                                   value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly disabled>
                        <small class="text-muted">Email cannot be changed</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" class="form-control" name="phone" id="phone"
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <input type="text" class="form-control" name="address" id="address"
                               value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>">
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control" name="city" id="city"
                                   value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">State</label>
                            <input type="text" class="form-control" name="state" id="state"
                                   value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">ZIP Code</label>
                            <input type="text" class="form-control" name="zip" id="zip"
                                   value="<?php echo htmlspecialchars($user['zip'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </form>
            </div>
        </div>

        <!-- Change Password Tab -->
        <div class="tab-pane fade" id="password" role="tabpanel">
            <div class="form-card">
                <h4 class="mb-4">Change Password</h4>
                <form method="POST" id="passwordForm">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" class="form-control" name="current_password" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" class="form-control" name="new_password" required>
                        <small class="text-muted">Minimum 8 characters</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" name="confirm_password" required>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-key me-2"></i>Change Password
                    </button>
                </form>
            </div>
        </div>

        <!-- Preferences Tab -->
        <div class="tab-pane fade" id="preferences" role="tabpanel">
            <div class="form-card">
                <h4 class="mb-4">Homeowner Preferences</h4>
                <form method="POST" id="preferencesForm">
                    <input type="hidden" name="action" value="update_preferences">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Property Type</label>
                            <select class="form-select" name="property_type" id="propertyType">
                                <option value="house" <?php echo ($preferences['property_type'] ?? 'house') == 'house' ? 'selected' : ''; ?>>House</option>
                                <option value="apartment" <?php echo ($preferences['property_type'] ?? '') == 'apartment' ? 'selected' : ''; ?>>Apartment</option>
                                <option value="condo" <?php echo ($preferences['property_type'] ?? '') == 'condo' ? 'selected' : ''; ?>>Condo</option>
                                <option value="townhouse" <?php echo ($preferences['property_type'] ?? '') == 'townhouse' ? 'selected' : ''; ?>>Townhouse</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Preferred Contact Method</label>
                            <select class="form-select" name="preferred_contact" id="preferredContact">
                                <option value="email" <?php echo ($preferences['preferred_contact'] ?? 'email') == 'email' ? 'selected' : ''; ?>>Email</option>
                                <option value="phone" <?php echo ($preferences['preferred_contact'] ?? '') == 'phone' ? 'selected' : ''; ?>>Phone</option>
                                <option value="both" <?php echo ($preferences['preferred_contact'] ?? '') == 'both' ? 'selected' : ''; ?>>Both</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Service Radius (miles)</label>
                        <input type="range" class="form-range" min="5" max="100" step="5" 
                               name="service_radius" id="serviceRadius" 
                               value="<?php echo $preferences['service_radius'] ?? 25; ?>" 
                               oninput="document.getElementById('radiusValue').textContent = this.value + ' miles'">
                        <div class="text-center mt-2">
                            <span class="badge bg-primary" id="radiusValue"><?php echo $preferences['service_radius'] ?? 25; ?> miles</span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Preferred Service Time</label>
                        <select class="form-select" name="preferred_time" id="preferredTime">
                            <option value="anytime" <?php echo ($preferences['preferred_time'] ?? 'anytime') == 'anytime' ? 'selected' : ''; ?>>Anytime</option>
                            <option value="morning" <?php echo ($preferences['preferred_time'] ?? '') == 'morning' ? 'selected' : ''; ?>>Morning (8AM - 12PM)</option>
                            <option value="afternoon" <?php echo ($preferences['preferred_time'] ?? '') == 'afternoon' ? 'selected' : ''; ?>>Afternoon (12PM - 5PM)</option>
                            <option value="evening" <?php echo ($preferences['preferred_time'] ?? '') == 'evening' ? 'selected' : ''; ?>>Evening (5PM - 9PM)</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Emergency Contact</label>
                        <input type="text" class="form-control" name="emergency_contact" id="emergencyContact"
                               value="<?php echo htmlspecialchars($preferences['emergency_contact'] ?? ''); ?>"
                               placeholder="Name and phone number">
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="pet_owned" name="pet_owned" 
                                   <?php echo ($preferences['pet_owned'] ?? 0) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="pet_owned">I have pets at home</label>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Save Preferences
                    </button>
                </form>
            </div>
        </div>

        <!-- Notifications Tab -->
        <div class="tab-pane fade" id="notifications" role="tabpanel">
            <div class="form-card">
                <h4 class="mb-4">Notification Settings</h4>
                <form method="POST" id="notificationForm">
                    <input type="hidden" name="action" value="update_preferences">
                    
                    <div class="preference-switch">
                        <div>
                            <strong>Email Notifications</strong>
                            <p class="text-muted small mb-0">Receive updates via email</p>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="notify_email" id="notify_email" 
                                   <?php echo ($preferences['notify_email'] ?? 1) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                    
                    <div class="preference-switch">
                        <div>
                            <strong>SMS Notifications</strong>
                            <p class="text-muted small mb-0">Receive text message alerts</p>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="notify_sms" id="notify_sms" 
                                   <?php echo ($preferences['notify_sms'] ?? 0) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                    
                    <div class="preference-switch">
                        <div>
                            <strong>Push Notifications</strong>
                            <p class="text-muted small mb-0">Browser push notifications</p>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="notify_push" id="notify_push" 
                                   <?php echo ($preferences['notify_push'] ?? 0) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary mt-3">
                        <i class="fas fa-save me-2"></i>Save Notification Settings
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Upload Avatar Modal -->
<div class="modal fade" id="uploadAvatarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="avatarUploadForm">
                <input type="hidden" name="action" value="upload_avatar">
                <div class="modal-header">
                    <h5 class="modal-title">Upload Profile Picture</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <?php
                        $preview_filename = $user['avatar'] ?? null;
                        if (!empty($preview_filename) && $preview_filename !== 'default-avatar.png') {
                            $preview_url = 'http://localhost/handyman_platform/uploads/profiles/' . $preview_filename . '?t=' . time();
                        } else {
                            $preview_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                        }
                        ?>
                        <img src="<?php echo $preview_url; ?>" 
                             alt="Current Profile" class="rounded-circle current-avatar-preview" 
                             style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Choose Image</label>
                        <input type="file" class="form-control" name="avatar" id="avatarInput" accept="image/*" required>
                        <small class="text-muted">Supported: JPG, PNG, GIF. Max size: 5MB</small>
                    </div>
                    <div id="imagePreview" class="text-center d-none">
                        <img src="" alt="Preview" class="rounded-circle preview-image" 
                             style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                    <div class="progress mt-3 d-none" id="uploadProgress">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" 
                             role="progressbar" style="width: 0%"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="uploadButton">Upload</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    // Image preview
    $('#avatarInput').change(function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#imagePreview img').attr('src', e.target.result);
                $('#imagePreview').removeClass('d-none');
                $('.current-avatar-preview').addClass('d-none');
            }
            reader.readAsDataURL(file);
        }
    });
    
    function showUpdateIndicator(message = 'Profile updated!') {
        const indicator = $('#realTimeIndicator');
        indicator.find('span').text(message);
        indicator.addClass('show');
        setTimeout(function() {
            indicator.removeClass('show');
        }, 3000);
    }
    
    function updateProfileDisplay(data) {
        // Update name
        $('#profileName').text(data.first_name + ' ' + data.last_name);
        
        // Update phone display
        if (data.phone) {
            if ($('#profilePhoneDisplay').length) {
                $('#profilePhoneDisplay').html('<i class="fas fa-phone"></i> ' + data.phone);
            } else {
                $('.profile-email').after(
                    '<span class="profile-detail-item" id="profilePhoneDisplay">' +
                    '<i class="fas fa-phone"></i> ' + data.phone +
                    '</span>'
                );
            }
        }
        
        // Update address display
        const location_parts = [];
        if (data.address) location_parts.push(data.address);
        if (data.city) location_parts.push(data.city);
        if (data.state) location_parts.push(data.state);
        if (data.zip) location_parts.push(data.zip);
        
        if (location_parts.length > 0) {
            const addressHtml = '<i class="fas fa-map-marker-alt"></i> ' + location_parts.join(', ');
            if ($('#profileAddressDisplay').length) {
                $('#profileAddressDisplay').html(addressHtml);
            } else {
                $('.profile-email').after(
                    '<span class="profile-detail-item" id="profileAddressDisplay">' + addressHtml + '</span>'
                );
            }
        }
    }
    
    // Handle avatar upload with AJAX
    $('#avatarUploadForm').on('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        const uploadButton = $('#uploadButton');
        const progressBar = $('#uploadProgress');
        const progressBarInner = progressBar.find('.progress-bar');
        
        uploadButton.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...');
        progressBar.removeClass('d-none');
        progressBarInner.css('width', '0%');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            xhr: function() {
                const xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        const percent = Math.round((e.loaded / e.total) * 100);
                        progressBarInner.css('width', percent + '%');
                        progressBarInner.text(percent + '%');
                    }
                }, false);
                return xhr;
            },
            success: function(response) {
                if (response.success) {
                    const avatarImg = $('#profileAvatar');
                    avatarImg.addClass('loading');
                    
                    let newAvatarUrl = response.avatar_url;
                    avatarImg.attr('src', newAvatarUrl);
                    
                    avatarImg.on('load', function() {
                        $(this).removeClass('loading');
                    });
                    
                    $('.current-avatar-preview').attr('src', newAvatarUrl).removeClass('d-none');
                    
                    $('#uploadAvatarModal').modal('hide');
                    showUpdateIndicator('Profile picture updated!');
                    
                    $('.alert-success').remove();
                    $('.profile-wrapper').prepend(
                        '<div class="alert alert-success alert-dismissible fade show">' +
                        '<i class="fas fa-check-circle me-2"></i>' + response.message +
                        '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
                        '</div>'
                    );
                    
                    avatarImg.data('avatar-updated', new Date().getTime());
                    
                    // Update session storage for dashboard sync
                    sessionStorage.setItem('avatar_updated', Date.now().toString());
                    sessionStorage.setItem('avatar_url', newAvatarUrl);
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function(xhr, status, error) {
                console.error('Upload error:', error);
                alert('Error uploading image. Please try again.');
            },
            complete: function() {
                uploadButton.prop('disabled', false).html('Upload');
                progressBar.addClass('d-none');
                progressBarInner.css('width', '0%');
                
                $('#avatarUploadForm')[0].reset();
                $('#imagePreview').addClass('d-none');
                $('.current-avatar-preview').removeClass('d-none');
            }
        });
    });
    
    // Handle profile form submission
    $('#profileForm').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();
        const submitButton = $(this).find('button[type="submit"]');
        
        submitButton.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // Update all displays with the new data
                    updateProfileDisplay(response.data);
                    
                    showUpdateIndicator('Profile updated!');
                    
                    $('.alert-success').remove();
                    $('.profile-wrapper').prepend(
                        '<div class="alert alert-success alert-dismissible fade show">' +
                        '<i class="fas fa-check-circle me-2"></i>' + response.message +
                        '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
                        '</div>'
                    );
                    
                    // Update session storage for dashboard sync
                    sessionStorage.setItem('user_updated', Date.now().toString());
                    sessionStorage.setItem('user_name', response.data.first_name + ' ' + response.data.last_name);
                    if (response.data.phone) sessionStorage.setItem('user_phone', response.data.phone);
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function() {
                alert('Error updating profile');
            },
            complete: function() {
                submitButton.prop('disabled', false).html('Save Changes');
            }
        });
    });
    
    // Handle password form submission
    $('#passwordForm').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();
        const submitButton = $(this).find('button[type="submit"]');
        
        submitButton.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Changing...');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            success: function(response) {
                showUpdateIndicator('Password changed!');
                
                $('.alert-success').remove();
                $('.profile-wrapper').prepend(
                    '<div class="alert alert-success alert-dismissible fade show">' +
                    '<i class="fas fa-check-circle me-2"></i>Password changed successfully' +
                    '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
                    '</div>'
                );
                
                // Clear password fields
                $('#passwordForm input[type="password"]').val('');
            },
            error: function() {
                alert('Error changing password');
            },
            complete: function() {
                submitButton.prop('disabled', false).html('Change Password');
            }
        });
    });
    
    // Handle preferences form submission
    $('#preferencesForm, #notificationForm').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();
        const submitButton = $(this).find('button[type="submit"]');
        
        submitButton.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            success: function() {
                showUpdateIndicator('Preferences updated!');
                
                $('.alert-success').remove();
                $('.profile-wrapper').prepend(
                    '<div class="alert alert-success alert-dismissible fade show">' +
                    '<i class="fas fa-check-circle me-2"></i>Preferences updated successfully' +
                    '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
                    '</div>'
                );
                
                // Update session storage for dashboard sync
                sessionStorage.setItem('preferences_updated', Date.now().toString());
            },
            error: function() {
                alert('Error updating preferences');
            },
            complete: function() {
                submitButton.prop('disabled', false).html('Save Preferences');
            }
        });
    });
    
    // Listen for storage events (sync with dashboard)
    window.addEventListener('storage', function(e) {
        if (e.key === 'avatar_updated' || e.key === 'user_updated' || e.key === 'preferences_updated') {
            // Update avatar if needed
            if (e.key === 'avatar_updated' && sessionStorage.getItem('avatar_url')) {
                const avatarImg = $('#profileAvatar');
                const newUrl = sessionStorage.getItem('avatar_url') + '&t=' + new Date().getTime();
                avatarImg.attr('src', newUrl);
            }
        }
    });
    
    // Check for updates from dashboard on page load
    const lastAvatarUpdate = sessionStorage.getItem('avatar_updated');
    if (lastAvatarUpdate) {
        const currentAvatarTime = $('#profileAvatar').data('avatar-updated');
        if (lastAvatarUpdate > currentAvatarTime) {
            const avatarUrl = sessionStorage.getItem('avatar_url');
            if (avatarUrl) {
                $('#profileAvatar').attr('src', avatarUrl + '&t=' + new Date().getTime());
            }
        }
    }
});
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>