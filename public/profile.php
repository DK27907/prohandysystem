<?php
/**
 * User Profile Page
 * View and edit user profile
 * Version: 1.0.0
 */

// Start session
require_once __DIR__ . '/../includes/config/session.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['error'] = 'Please login to view your profile';
    header('Location: login.php');
    exit();
}

// Include required files
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';
require_once __DIR__ . '/../includes/components/header.php';

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$message = '';
$error = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                $data = [
                    'first_name' => $_POST['first_name'] ?? '',
                    'last_name' => $_POST['last_name'] ?? '',
                    'phone' => $_POST['phone'] ?? '',
                    'bio' => $_POST['bio'] ?? '',
                    'location' => $_POST['location'] ?? '',
                    'latitude' => $_POST['latitude'] ?? null,
                    'longitude' => $_POST['longitude'] ?? null,
                    'email_notifications' => isset($_POST['email_notifications']) ? 1 : 0,
                    'sms_notifications' => isset($_POST['sms_notifications']) ? 1 : 0
                ];
                
                // Validate data
                $errors = validateProfileData($data);
                
                if (empty($errors)) {
                    if (updateUserProfile($user_id, $data)) {
                        $message = 'Profile updated successfully!';
                    } else {
                        $error = 'Failed to update profile. Please try again.';
                    }
                } else {
                    $error = implode('<br>', $errors);
                }
                break;
                
            case 'change_password':
                $result = changePassword(
                    $user_id,
                    $_POST['current_password'] ?? '',
                    $_POST['new_password'] ?? ''
                );
                
                if ($result['success']) {
                    $message = $result['message'];
                } else {
                    $error = $result['message'];
                }
                break;
        }
    }
}

// Get user profile
$user = getUserProfile($user_id);

// Get user stats
$stats = getUserStats($user_id);

// Get user type specific data
$handyman_profile = null;
$homeowner_prefs = null;
$skills = [];

if ($user_type === 'handyman') {
    $handyman_profile = getHandymanProfile($user_id);
    $skills = getHandymanSkills($user_id);
} elseif ($user_type === 'homeowner') {
    $homeowner_prefs = getHomeownerPreferences($user_id);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Handyman Platform</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/profile.css">
</head>
<body>

<?php require_once __DIR__ . '/../includes/components/navbar.php'; ?>

<div class="container mt-4">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-md-3">
            <div class="card">
                <div class="card-body text-center">
                    <div class="profile-avatar mb-3">
                        <img src="/uploads/profiles/<?php echo htmlspecialchars($user['avatar'] ?? 'default-avatar.png'); ?>" 
                             alt="Profile Avatar" 
                             class="rounded-circle img-fluid" 
                             style="width: 150px; height: 150px; object-fit: cover;"
                             id="profileAvatar">
                        
                        <button type="button" class="btn btn-sm btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#uploadAvatarModal">
                            <i class="fas fa-camera"></i> Change Photo
                        </button>
                    </div>
                    
                    <h4><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h4>
                    <p class="text-muted">
                        <i class="fas fa-user-tag"></i> 
                        <?php echo ucfirst(htmlspecialchars($user['user_type'])); ?>
                    </p>
                    
                    <hr>
                    
                    <div class="text-start">
                        <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></p>
                        <?php if ($user['phone']): ?>
                            <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?></p>
                        <?php endif; ?>
                        
                        <?php if ($user['location']): ?>
                            <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($user['location']); ?></p>
                        <?php endif; ?>
                        
                        <p>
                            <i class="fas fa-calendar"></i> Member since: 
                            <?php echo date('M Y', strtotime($user['created_at'])); ?>
                        </p>
                        
                        <p>
                            <i class="fas fa-shield-alt"></i> Status: 
                            <?php if ($user['email_verified_at']): ?>
                                <span class="badge bg-success">Verified</span>
                            <?php else: ?>
                                <span class="badge bg-warning">Not Verified</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0">Quick Stats</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Documents:</span>
                        <span class="badge bg-info"><?php echo $stats['documents_uploaded']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Verification:</span>
                        <span class="badge bg-<?php 
                            echo $stats['verification_status'] === 'approved' ? 'success' : 
                                ($stats['verification_status'] === 'pending' ? 'warning' : 'secondary'); 
                        ?>">
                            <?php echo ucfirst($stats['verification_status']); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-md-9">
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Profile Information -->
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="profileTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" 
                                    data-bs-target="#profile" type="button" role="tab">
                                <i class="fas fa-user"></i> Profile Information
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="security-tab" data-bs-toggle="tab" 
                                    data-bs-target="#security" type="button" role="tab">
                                <i class="fas fa-lock"></i> Security
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="notifications-tab" data-bs-toggle="tab" 
                                    data-bs-target="#notifications" type="button" role="tab">
                                <i class="fas fa-bell"></i> Notifications
                            </button>
                        </li>
                        <?php if ($user_type === 'handyman'): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="professional-tab" data-bs-toggle="tab" 
                                    data-bs-target="#professional" type="button" role="tab">
                                <i class="fas fa-briefcase"></i> Professional
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="skills-tab" data-bs-toggle="tab" 
                                    data-bs-target="#skills" type="button" role="tab">
                                <i class="fas fa-tools"></i> Skills
                            </button>
                        </li>
                        <?php elseif ($user_type === 'homeowner'): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="preferences-tab" data-bs-toggle="tab" 
                                    data-bs-target="#preferences" type="button" role="tab">
                                <i class="fas fa-heart"></i> Preferences
                            </button>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <div class="card-body">
                    <div class="tab-content" id="profileTabsContent">
                        <!-- Basic Profile Tab -->
                        <div class="tab-pane fade show active" id="profile" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_profile">
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="first_name" class="form-label">First Name *</label>
                                        <input type="text" class="form-control" id="first_name" 
                                               name="first_name" value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="last_name" class="form-label">Last Name *</label>
                                        <input type="text" class="form-control" id="last_name" 
                                               name="last_name" value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                           placeholder="(123) 456-7890">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="location" class="form-label">Location</label>
                                    <input type="text" class="form-control" id="location" name="location" 
                                           value="<?php echo htmlspecialchars($user['location'] ?? ''); ?>"
                                           placeholder="City, State">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="bio" class="form-label">Bio</label>
                                    <textarea class="form-control" id="bio" name="bio" rows="4" 
                                              placeholder="Tell us a little about yourself..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                                    <small class="text-muted">Maximum 1000 characters</small>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="latitude" class="form-label">Latitude</label>
                                        <input type="number" step="any" class="form-control" id="latitude" 
                                               name="latitude" value="<?php echo htmlspecialchars($user['latitude'] ?? ''); ?>">
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="longitude" class="form-label">Longitude</label>
                                        <input type="number" step="any" class="form-control" id="longitude" 
                                               name="longitude" value="<?php echo htmlspecialchars($user['longitude'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                            </form>
                        </div>
                        
                        <!-- Security Tab -->
                        <div class="tab-pane fade" id="security" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Current Password</label>
                                    <input type="password" class="form-control" id="current_password" 
                                           name="current_password" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">New Password</label>
                                    <input type="password" class="form-control" id="new_password" 
                                           name="new_password" required
                                           pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}"
                                           title="Must contain at least one number, one uppercase and lowercase letter, and at least 8 characters">
                                    <small class="text-muted">
                                        Password must be at least 8 characters with 1 uppercase, 1 lowercase, and 1 number
                                    </small>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" id="confirm_password" 
                                           name="confirm_password" required>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-key"></i> Change Password
                                </button>
                            </form>
                            
                            <hr class="my-4">
                            
                            <h5>Two-Factor Authentication</h5>
                            <p class="text-muted">Add an extra layer of security to your account.</p>
                            
                            <?php if ($user['two_factor_enabled']): ?>
                                <button class="btn btn-danger" disabled>
                                    <i class="fas fa-times"></i> Disable 2FA
                                </button>
                                <small class="text-muted d-block mt-2">Coming soon</small>
                            <?php else: ?>
                                <button class="btn btn-success" disabled>
                                    <i class="fas fa-shield-alt"></i> Enable 2FA
                                </button>
                                <small class="text-muted d-block mt-2">Coming soon</small>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Notifications Tab -->
                        <div class="tab-pane fade" id="notifications" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_profile">
                                
                                <h5>Email Notifications</h5>
                                
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="email_notifications" 
                                           name="email_notifications" <?php echo $user['email_notifications'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="email_notifications">
                                        Receive email notifications
                                    </label>
                                </div>
                                
                                <h5 class="mt-4">SMS Notifications</h5>
                                
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="sms_notifications" 
                                           name="sms_notifications" <?php echo $user['sms_notifications'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="sms_notifications">
                                        Receive SMS notifications
                                    </label>
                                </div>
                                
                                <?php if (!$user['phone']): ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        Add a phone number to enable SMS notifications.
                                    </div>
                                <?php endif; ?>
                                
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Save Notification Settings
                                </button>
                            </form>
                        </div>
                        
                        <?php if ($user_type === 'handyman' && $handyman_profile): ?>
                        <!-- Professional Info Tab -->
                        <div class="tab-pane fade" id="professional" role="tabpanel">
                            <form method="POST" action="/dashboard/handyman/profile.php">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="business_name" class="form-label">Business Name</label>
                                        <input type="text" class="form-control" id="business_name" 
                                               name="business_name" 
                                               value="<?php echo htmlspecialchars($handyman_profile['business_name'] ?? ''); ?>">
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="years_experience" class="form-label">Years Experience</label>
                                        <input type="number" class="form-control" id="years_experience" 
                                               name="years_experience" min="0" max="50"
                                               value="<?php echo htmlspecialchars($handyman_profile['years_experience'] ?? 0); ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="hourly_rate" class="form-label">Hourly Rate ($)</label>
                                        <input type="number" class="form-control" id="hourly_rate" 
                                               name="hourly_rate" min="0" step="0.01"
                                               value="<?php echo htmlspecialchars($handyman_profile['hourly_rate'] ?? 0); ?>">
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="service_radius" class="form-label">Service Radius (miles)</label>
                                        <input type="number" class="form-control" id="service_radius" 
                                               name="service_radius" min="0" max="100"
                                               value="<?php echo htmlspecialchars($handyman_profile['service_radius'] ?? 25); ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="business_description" class="form-label">Business Description</label>
                                    <textarea class="form-control" id="business_description" 
                                              name="business_description" rows="4"><?php echo htmlspecialchars($handyman_profile['business_description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i>
                                    For complete professional profile management, including insurance and verification,
                                    please visit your <a href="/dashboard/handyman/profile.php" class="alert-link">Handyman Dashboard</a>.
                                </div>
                            </form>
                        </div>
                        
                        <!-- Skills Tab -->
                        <div class="tab-pane fade" id="skills" role="tabpanel">
                            <?php if (empty($skills)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-tools fa-3x text-muted mb-3"></i>
                                    <h5>No skills added yet</h5>
                                    <p class="text-muted">Add your skills to appear in search results</p>
                                    <a href="/dashboard/handyman/services.php" class="btn btn-primary">
                                        <i class="fas fa-plus"></i> Add Skills
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach ($skills as $skill): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="card">
                                                <div class="card-body">
                                                    <h6>
                                                        <i class="fas <?php echo htmlspecialchars($skill['icon'] ?? 'fa-tools'); ?>"></i>
                                                        <?php echo htmlspecialchars($skill['skill_name']); ?>
                                                    </h6>
                                                    <p class="mb-1">
                                                        <small class="text-muted">
                                                            Experience: <?php echo $skill['years_experience']; ?> years
                                                        </small>
                                                    </p>
                                                    <?php if ($skill['is_certified']): ?>
                                                        <span class="badge bg-success">
                                                            <i class="fas fa-certificate"></i> Certified
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($user_type === 'homeowner'): ?>
                        <!-- Preferences Tab -->
                        <div class="tab-pane fade" id="preferences" role="tabpanel">
                            <form method="POST" action="/dashboard/homeowner/profile.php">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="property_type" class="form-label">Property Type</label>
                                        <select class="form-control" id="property_type" name="property_type">
                                            <option value="house" <?php echo ($homeowner_prefs['property_type'] ?? '') == 'house' ? 'selected' : ''; ?>>House</option>
                                            <option value="apartment" <?php echo ($homeowner_prefs['property_type'] ?? '') == 'apartment' ? 'selected' : ''; ?>>Apartment</option>
                                            <option value="condo" <?php echo ($homeowner_prefs['property_type'] ?? '') == 'condo' ? 'selected' : ''; ?>>Condo</option>
                                            <option value="townhouse" <?php echo ($homeowner_prefs['property_type'] ?? '') == 'townhouse' ? 'selected' : ''; ?>>Townhouse</option>
                                            <option value="commercial" <?php echo ($homeowner_prefs['property_type'] ?? '') == 'commercial' ? 'selected' : ''; ?>>Commercial</option>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="property_size" class="form-label">Property Size (sq ft)</label>
                                        <input type="number" class="form-control" id="property_size" 
                                               name="property_size" 
                                               value="<?php echo htmlspecialchars($homeowner_prefs['property_size'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="preferred_contact" class="form-label">Preferred Contact Method</label>
                                        <select class="form-control" id="preferred_contact" name="preferred_contact">
                                            <option value="email" <?php echo ($homeowner_prefs['preferred_contact'] ?? '') == 'email' ? 'selected' : ''; ?>>Email</option>
                                            <option value="phone" <?php echo ($homeowner_prefs['preferred_contact'] ?? '') == 'phone' ? 'selected' : ''; ?>>Phone</option>
                                            <option value="both" <?php echo ($homeowner_prefs['preferred_contact'] ?? '') == 'both' ? 'selected' : ''; ?>>Both</option>
                                            <option value="sms" <?php echo ($homeowner_prefs['preferred_contact'] ?? '') == 'sms' ? 'selected' : ''; ?>>SMS</option>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="contact_time" class="form-label">Preferred Contact Time</label>
                                        <select class="form-control" id="contact_time" name="contact_time">
                                            <option value="any" <?php echo ($homeowner_prefs['contact_time'] ?? '') == 'any' ? 'selected' : ''; ?>>Any Time</option>
                                            <option value="morning" <?php echo ($homeowner_prefs['contact_time'] ?? '') == 'morning' ? 'selected' : ''; ?>>Morning</option>
                                            <option value="afternoon" <?php echo ($homeowner_prefs['contact_time'] ?? '') == 'afternoon' ? 'selected' : ''; ?>>Afternoon</option>
                                            <option value="evening" <?php echo ($homeowner_prefs['contact_time'] ?? '') == 'evening' ? 'selected' : ''; ?>>Evening</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="pet_owned" 
                                                   name="pet_owned" <?php echo ($homeowner_prefs['pet_owned'] ?? false) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="pet_owned">
                                                I have pets
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="parking_available" 
                                                   name="parking_available" <?php echo ($homeowner_prefs['parking_available'] ?? false) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="parking_available">
                                                Parking available
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="pet_details" class="form-label">Pet Details (if any)</label>
                                    <input type="text" class="form-control" id="pet_details" name="pet_details"
                                           value="<?php echo htmlspecialchars($homeowner_prefs['pet_details'] ?? ''); ?>"
                                           placeholder="Type of pets, behavior, etc.">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="parking_details" class="form-label">Parking Details</label>
                                    <input type="text" class="form-control" id="parking_details" name="parking_details"
                                           value="<?php echo htmlspecialchars($homeowner_prefs['parking_details'] ?? ''); ?>"
                                           placeholder="Street parking, driveway, garage, etc.">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="special_instructions" class="form-label">Special Instructions</label>
                                    <textarea class="form-control" id="special_instructions" 
                                              name="special_instructions" rows="3"><?php echo htmlspecialchars($homeowner_prefs['special_instructions'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i>
                                    For complete preferences management, please visit your 
                                    <a href="/dashboard/homeowner/profile.php" class="alert-link">Homeowner Dashboard</a>.
                                </div>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Upload Avatar Modal -->
<div class="modal fade" id="uploadAvatarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Upload Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="avatarUploadForm" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="avatar" class="form-label">Choose Image</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" 
                               accept="image/jpeg,image/png,image/gif">
                        <small class="text-muted">Max size: 2MB. Allowed: JPG, PNG, GIF</small>
                    </div>
                    
                    <div id="uploadPreview" class="text-center mb-3" style="display: none;">
                        <img src="" alt="Preview" class="img-fluid rounded-circle" style="max-width: 200px;">
                    </div>
                    
                    <div class="progress mb-3" style="display: none;">
                        <div class="progress-bar" role="progressbar" style="width: 0%"></div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100" id="uploadBtn">
                        <i class="fas fa-upload"></i> Upload
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Custom JS -->
<script src="/assets/js/upload.js"></script>
<script src="/assets/js/profile.js"></script>

<script>
$(document).ready(function() {
    // Password confirmation validation
    $('#confirm_password').on('keyup', function() {
        if ($('#new_password').val() != $(this).val()) {
            $(this).addClass('is-invalid');
            $(this).removeClass('is-valid');
        } else {
            $(this).removeClass('is-invalid');
            $(this).addClass('is-valid');
        }
    });
    
    // Image preview
    $('#avatar').on('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#uploadPreview img').attr('src', e.target.result);
                $('#uploadPreview').show();
            }
            reader.readAsDataURL(file);
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/components/footer.php'; ?>
</body>
</html>