<?php
/**
 * PUBLIC POST JOB PAGE
 * Allows homeowners to post jobs from public area
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Post a Job');

require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/job_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';
require_once __DIR__ . '/../includes/functions/activity_functions.php';
require_once __DIR__ . '/../includes/functions/notification_functions.php';
require_once __DIR__ . '/../includes/functions/avatar_functions.php';

// Require login
requireLogin();

// Check if user is homeowner
if (!isHomeowner()) {
    $_SESSION['error_message'] = 'Only homeowners can post jobs';
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$handyman_id = $_GET['handyman'] ?? null;
$success_message = '';
$error_message = '';

// Get all skills for selection
try {
    global $pdo;
    $skills = $pdo->query("SELECT * FROM skills ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    
    // If handyman specified, get their details and skills
    $handyman = null;
    if ($handyman_id) {
        $stmt = $pdo->prepare("
            SELECT u.id, u.first_name, u.last_name, u.avatar, hp.business_name
            FROM users u
            LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
            WHERE u.id = ? AND u.user_type = 'handyman' AND u.account_status = 'active'
        ");
        $stmt->execute([$handyman_id]);
        $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($handyman) {
            $stmt = $pdo->prepare("
                SELECT s.id 
                FROM handyman_skills hs
                JOIN skills s ON hs.skill_id = s.id
                WHERE hs.handyman_id = ?
            ");
            $stmt->execute([$handyman_id]);
            $handyman_skills = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching skills: " . $e->getMessage());
    $skills = [];
    $handyman_skills = [];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $category = $_POST['category'] ?? '';
    $location = $_POST['location'] ?? '';
    $budget = $_POST['budget'] ?? null;
    $budget_type = $_POST['budget_type'] ?? 'fixed';
    $urgency = $_POST['urgency'] ?? 'normal';
    $scheduled_date = $_POST['scheduled_date'] ?? null;
    $scheduled_time = $_POST['scheduled_time'] ?? null;
    $duration = $_POST['duration'] ?? null;
    $selected_skills = $_POST['skills'] ?? [];
    
    // Validate
    $errors = [];
    if (empty($title)) $errors[] = 'Job title is required';
    if (empty($description)) $errors[] = 'Job description is required';
    if (empty($category)) $errors[] = 'Category is required';
    if (empty($location)) $errors[] = 'Location is required';
    
    // Handle file uploads
    $photos = [];
    if (!empty($_FILES['photos']['name'][0])) {
        $upload_result = uploadJobPhotos($_FILES['photos'], $user_id);
        if ($upload_result['success']) {
            $photos = $upload_result['files'];
        } else {
            $errors[] = $upload_result['message'];
        }
    }
    
    if (empty($errors)) {
        $job_data = [
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'location' => $location,
            'budget' => $budget,
            'budget_type' => $budget_type,
            'urgency' => $urgency,
            'scheduled_date' => $scheduled_date,
            'scheduled_time' => $scheduled_time,
            'duration' => $duration,
            'photos' => $photos,
            'skills' => $selected_skills,
            'status' => 'open',
            'handyman_id' => $handyman_id // If specified, this is a targeted job
        ];
        
        $job_id = createJob($user_id, $job_data);
        
        if ($job_id) {
            // Log activity for admin dashboard
            $job_title_short = strlen($title) > 50 ? substr($title, 0, 47) . '...' : $title;
            $activity_details = [
                'job_id' => $job_id,
                'job_title' => $title,
                'category' => $category,
                'location' => $location,
                'budget' => $budget,
                'budget_type' => $budget_type,
                'urgency' => $urgency,
                'handyman_id' => $handyman_id
            ];
            
            logActivity(
                $user_id,
                'homeowner',
                'post_job',
                "Posted new job: {$job_title_short}",
                $job_id,
                'job',
                json_encode($activity_details)
            );
            
            $_SESSION['success_message'] = 'Job posted successfully!';
            
            // If targeted at specific handyman, create notification
            if ($handyman_id && $handyman) {
                // Create notification for handyman
                createNotification(
                    $handyman_id,
                    'job_offer',
                    'Job Offer',
                    "A homeowner has posted a job specifically for you: {$title}",
                    'homeowner',
                    $user_id,
                    $job_id,
                    '/handyman_platform/dashboard/handyman/jobs.php'
                );
                
                // Log targeted job activity
                logActivity(
                    $user_id,
                    'homeowner',
                    'targeted_job',
                    "Posted targeted job for handyman: {$handyman['first_name']} {$handyman['last_name']} - {$job_title_short}",
                    $job_id,
                    'job',
                    json_encode(['handyman_id' => $handyman_id, 'handyman_name' => $handyman['first_name'] . ' ' . $handyman['last_name']])
                );
            } else {
                // Log that job is available to all handymen
                logActivity(
                    $user_id,
                    'homeowner',
                    'public_job',
                    "Posted public job available to all handymen: {$job_title_short}",
                    $job_id,
                    'job'
                );
            }
            
            header('Location: ' . url('public/job-details.php?id=' . $job_id));
            exit();
        } else {
            $error_message = 'Failed to post job. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

require_once __DIR__ . '/../includes/components/header.php';
?>

<style>
.post-job-wrapper {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    padding: 40px 20px;
}

.post-job-container {
    max-width: 900px;
    margin: 0 auto;
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    border-radius: 40px;
    padding: 40px;
    box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
}

.page-header {
    text-align: center;
    margin-bottom: 40px;
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 10px;
}

.page-title i {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.page-subtitle {
    color: #718096;
    font-size: 1.1rem;
}

.form-section {
    background: white;
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.section-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
}

.section-title i {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
}

.form-label {
    font-weight: 600;
    color: #4a5568;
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

textarea.form-control {
    min-height: 120px;
}

.skill-checkbox {
    display: inline-block;
    margin-right: 10px;
    margin-bottom: 10px;
}

.skill-checkbox input[type="checkbox"] {
    display: none;
}

.skill-checkbox label {
    display: inline-block;
    padding: 8px 20px;
    background: #f7fafc;
    border: 2px solid #e2e8f0;
    border-radius: 50px;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.3s;
}

.skill-checkbox input[type="checkbox"]:checked + label {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-color: transparent;
    color: white;
}

.photo-upload-area {
    border: 2px dashed #e2e8f0;
    border-radius: 20px;
    padding: 40px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
    background: #f7fafc;
}

.photo-upload-area:hover {
    border-color: #667eea;
    background: rgba(102,126,234,0.05);
}

.photo-upload-area i {
    font-size: 3rem;
    color: #667eea;
    margin-bottom: 15px;
}

.photo-preview {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.preview-item {
    position: relative;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.preview-item img {
    width: 100%;
    height: 120px;
    object-fit: cover;
}

.preview-remove {
    position: absolute;
    top: 5px;
    right: 5px;
    width: 25px;
    height: 25px;
    border-radius: 50%;
    background: rgba(245,101,101,0.9);
    color: white;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
}

.preview-remove:hover {
    background: #f56565;
    transform: scale(1.1);
}

.budget-input-group {
    display: flex;
    gap: 10px;
}

.budget-input-group input {
    flex: 1;
}

.budget-input-group select {
    width: 150px;
}

.urgency-options {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
}

.urgency-option {
    flex: 1;
}

.urgency-option input[type="radio"] {
    display: none;
}

.urgency-option label {
    display: block;
    text-align: center;
    padding: 15px;
    background: #f7fafc;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s;
}

.urgency-option input[type="radio"]:checked + label {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-color: transparent;
    color: white;
}

.urgency-option label i {
    font-size: 1.5rem;
    display: block;
    margin-bottom: 5px;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 15px;
    padding: 15px 40px;
    font-weight: 600;
    font-size: 1.1rem;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.btn-outline-secondary {
    border: 2px solid #e2e8f0;
    border-radius: 15px;
    padding: 15px 30px;
    font-weight: 600;
    color: #718096;
}

.btn-outline-secondary:hover {
    background: #e2e8f0;
    color: #2d3748;
}

.target-badge {
    background: linear-gradient(135deg, #f6ad55 0%, #ed8936 100%);
    color: white;
    padding: 15px 25px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.target-handyman-info {
    display: flex;
    align-items: center;
    gap: 15px;
    background: rgba(255,255,255,0.2);
    padding: 10px 20px;
    border-radius: 50px;
    margin-left: auto;
}

.target-handyman-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid white;
    background: #f7fafc;
}

.target-handyman-avatar[src*="data:image/svg+xml"] {
    object-fit: contain;
    background: transparent;
}

.target-handyman-name {
    font-weight: 600;
    color: white;
}

.alert {
    border-radius: 15px;
    padding: 15px 20px;
    margin-bottom: 20px;
}

.alert-danger {
    background: rgba(245,101,101,0.1);
    border: 1px solid #f56565;
    color: #c53030;
}

.alert-success {
    background: rgba(72,187,120,0.1);
    border: 1px solid #48bb78;
    color: #276749;
}

.activity-indicator {
    background: #f7fafc;
    border-radius: 10px;
    padding: 10px 15px;
    font-size: 0.9rem;
    color: #718096;
    margin-top: 15px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.activity-indicator i {
    color: #48bb78;
}

/* Avatar styles */
.avatar-initials {
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    font-weight: 600;
    border-radius: 50%;
}
</style>

<div class="post-job-wrapper">
    <div class="post-job-container">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-briefcase me-3"></i>
                Post a Job
            </h1>
            <p class="page-subtitle">
                Describe your project and get quotes from qualified handymen
            </p>
        </div>

        <!-- Alert Messages -->
        <?php if ($error_message): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <!-- Targeted Job Badge -->
        <?php if ($handyman_id && $handyman): ?>
            <div class="target-badge">
                <i class="fas fa-bullseye fa-2x"></i>
                <div>
                    <strong>Targeted Job</strong>
                    <p class="mb-0 small">This job will be specifically offered to:</p>
                </div>
                <div class="target-handyman-info">
                    <?php
                    // Generate avatar URL for handyman
                    $handyman_avatar_url = getAvatarUrl(
                        $handyman['avatar'] ?? null,
                        $handyman['first_name'] ?? '',
                        $handyman['last_name'] ?? '',
                        40
                    );
                    ?>
                    <img src="<?php echo $handyman_avatar_url; ?>" 
                         alt="<?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>" 
                         class="target-handyman-avatar"
                         onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($handyman['first_name'] ?? '', $handyman['last_name'] ?? '', 40); ?>'">
                    <span class="target-handyman-name">
                        <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
                        <?php if (!empty($handyman['business_name'])): ?>
                            <small>(<?php echo htmlspecialchars($handyman['business_name']); ?>)</small>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Activity Info -->
        <div class="activity-indicator">
            <i class="fas fa-history"></i>
            <span>
                <strong>Note:</strong> This activity will be logged and visible in the admin dashboard and will be 
                <?php echo $handyman_id ? 'sent directly to the selected handyman' : 'available for all handymen to view'; ?>.
            </span>
        </div>

        <!-- Job Form -->
        <form method="POST" enctype="multipart/form-data" id="jobForm">
            <!-- Basic Information -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-info-circle"></i>
                    Basic Information
                </h3>
                
                <div class="mb-3">
                    <label class="form-label">Job Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="title" 
                           value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>" 
                           placeholder="e.g., Need kitchen faucet repair" required>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Category <span class="text-danger">*</span></label>
                        <select class="form-select" name="category" required>
                            <option value="">Select Category</option>
                            <option value="plumbing" <?php echo ($_POST['category'] ?? '') == 'plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                            <option value="electrical" <?php echo ($_POST['category'] ?? '') == 'electrical' ? 'selected' : ''; ?>>Electrical</option>
                            <option value="carpentry" <?php echo ($_POST['category'] ?? '') == 'carpentry' ? 'selected' : ''; ?>>Carpentry</option>
                            <option value="painting" <?php echo ($_POST['category'] ?? '') == 'painting' ? 'selected' : ''; ?>>Painting</option>
                            <option value="hvac" <?php echo ($_POST['category'] ?? '') == 'hvac' ? 'selected' : ''; ?>>HVAC</option>
                            <option value="appliance" <?php echo ($_POST['category'] ?? '') == 'appliance' ? 'selected' : ''; ?>>Appliance Repair</option>
                            <option value="landscaping" <?php echo ($_POST['category'] ?? '') == 'landscaping' ? 'selected' : ''; ?>>Landscaping</option>
                            <option value="cleaning" <?php echo ($_POST['category'] ?? '') == 'cleaning' ? 'selected' : ''; ?>>Cleaning</option>
                            <option value="moving" <?php echo ($_POST['category'] ?? '') == 'moving' ? 'selected' : ''; ?>>Moving</option>
                            <option value="other" <?php echo ($_POST['category'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Location <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="location" 
                               value="<?php echo htmlspecialchars($_POST['location'] ?? ($user['city'] ?? '')); ?>" 
                               placeholder="City, State or Full address" required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Detailed Description <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="description" rows="6" 
                              placeholder="Describe your project in detail. Include what needs to be done, materials you have, access instructions, etc." required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>
            </div>

            <!-- Skills Required -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-tools"></i>
                    Skills Required
                </h3>
                
                <div class="mb-3">
                    <label class="form-label">Select the skills needed for this job</label>
                    <div>
                        <?php foreach ($skills as $skill): ?>
                            <div class="skill-checkbox">
                                <input type="checkbox" name="skills[]" 
                                       value="<?php echo $skill['id']; ?>" 
                                       id="skill_<?php echo $skill['id']; ?>"
                                       <?php echo (isset($handyman_skills) && in_array($skill['id'], $handyman_skills)) ? 'checked' : ''; ?>
                                       <?php echo (isset($_POST['skills']) && in_array($skill['id'], $_POST['skills'])) ? 'checked' : ''; ?>>
                                <label for="skill_<?php echo $skill['id']; ?>">
                                    <?php echo htmlspecialchars($skill['name']); ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Budget & Schedule -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-dollar-sign"></i>
                    Budget & Schedule
                </h3>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Budget</label>
                        <div class="budget-input-group">
                            <input type="number" class="form-control" name="budget" 
                                   value="<?php echo htmlspecialchars($_POST['budget'] ?? ''); ?>" 
                                   placeholder="Enter amount" min="0" step="0.01">
                            <select class="form-select" name="budget_type">
                                <option value="fixed" <?php echo ($_POST['budget_type'] ?? 'fixed') == 'fixed' ? 'selected' : ''; ?>>Fixed Price</option>
                                <option value="hourly" <?php echo ($_POST['budget_type'] ?? '') == 'hourly' ? 'selected' : ''; ?>>Hourly Rate</option>
                                <option value="negotiable" <?php echo ($_POST['budget_type'] ?? '') == 'negotiable' ? 'selected' : ''; ?>>Negotiable</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Duration</label>
                        <input type="text" class="form-control" name="duration" 
                               value="<?php echo htmlspecialchars($_POST['duration'] ?? ''); ?>" 
                               placeholder="e.g., 2-3 hours, Full day, Multiple days">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Urgency</label>
                    <div class="urgency-options">
                        <div class="urgency-option">
                            <input type="radio" name="urgency" value="low" id="urgency_low"
                                   <?php echo ($_POST['urgency'] ?? 'normal') == 'low' ? 'checked' : ''; ?>>
                            <label for="urgency_low">
                                <i class="fas fa-clock"></i>
                                <span>Low</span>
                                <small>Within 2 weeks</small>
                            </label>
                        </div>
                        <div class="urgency-option">
                            <input type="radio" name="urgency" value="normal" id="urgency_normal"
                                   <?php echo ($_POST['urgency'] ?? 'normal') == 'normal' ? 'checked' : ''; ?>>
                            <label for="urgency_normal">
                                <i class="fas fa-calendar-week"></i>
                                <span>Normal</span>
                                <small>Within 1 week</small>
                            </label>
                        </div>
                        <div class="urgency-option">
                            <input type="radio" name="urgency" value="high" id="urgency_high"
                                   <?php echo ($_POST['urgency'] ?? '') == 'high' ? 'checked' : ''; ?>>
                            <label for="urgency_high">
                                <i class="fas fa-exclamation-triangle"></i>
                                <span>High</span>
                                <small>Within 2-3 days</small>
                            </label>
                        </div>
                        <div class="urgency-option">
                            <input type="radio" name="urgency" value="emergency" id="urgency_emergency"
                                   <?php echo ($_POST['urgency'] ?? '') == 'emergency' ? 'checked' : ''; ?>>
                            <label for="urgency_emergency">
                                <i class="fas fa-ambulance"></i>
                                <span>Emergency</span>
                                <small>Within 24 hours</small>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Preferred Start Date</label>
                        <input type="date" class="form-control" name="scheduled_date" 
                               value="<?php echo htmlspecialchars($_POST['scheduled_date'] ?? ''); ?>"
                               min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Preferred Start Time</label>
                        <input type="time" class="form-control" name="scheduled_time" 
                               value="<?php echo htmlspecialchars($_POST['scheduled_time'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- Photos -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-camera"></i>
                    Photos (Optional)
                </h3>
                
                <div class="photo-upload-area" id="photoUploadArea">
                    <input type="file" name="photos[]" id="photoInput" multiple accept="image/*" style="display: none;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <h5>Click or drag photos to upload</h5>
                    <p class="text-muted">Upload photos of the job area, materials, or reference images</p>
                    <p class="small text-muted">Max 5 photos, 5MB each. Supported: JPG, PNG, GIF</p>
                </div>
                
                <div class="photo-preview" id="photoPreview"></div>
            </div>

            <!-- Terms & Submit -->
            <div class="form-section">
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="terms" required>
                    <label class="form-check-label" for="terms">
                        I agree to the <a href="<?php echo url('terms.php'); ?>" target="_blank">Terms of Service</a> and 
                        <a href="<?php echo url('privacy.php'); ?>" target="_blank">Privacy Policy</a>
                    </label>
                </div>
                
                <div class="d-flex gap-3">
                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="fas fa-paper-plane me-2"></i>
                        Post Job
                    </button>
                    <a href="<?php echo url('index.php'); ?>" class="btn btn-outline-secondary">
                        Cancel
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    // Photo upload handling
    const photoInput = document.getElementById('photoInput');
    const photoArea = document.getElementById('photoUploadArea');
    const photoPreview = document.getElementById('photoPreview');
    const maxPhotos = 5;
    let files = [];
    
    photoArea.addEventListener('click', () => {
        photoInput.click();
    });
    
    photoArea.addEventListener('dragover', (e) => {
        e.preventDefault();
        photoArea.style.borderColor = '#667eea';
        photoArea.style.background = 'rgba(102,126,234,0.05)';
    });
    
    photoArea.addEventListener('dragleave', () => {
        photoArea.style.borderColor = '#e2e8f0';
        photoArea.style.background = '#f7fafc';
    });
    
    photoArea.addEventListener('drop', (e) => {
        e.preventDefault();
        photoArea.style.borderColor = '#e2e8f0';
        photoArea.style.background = '#f7fafc';
        
        const droppedFiles = Array.from(e.dataTransfer.files);
        handleFiles(droppedFiles);
    });
    
    photoInput.addEventListener('change', (e) => {
        handleFiles(Array.from(e.target.files));
    });
    
    function handleFiles(newFiles) {
        // Filter for images only
        newFiles = newFiles.filter(file => file.type.startsWith('image/'));
        
        if (files.length + newFiles.length > maxPhotos) {
            alert(`You can only upload up to ${maxPhotos} photos`);
            return;
        }
        
        files = [...files, ...newFiles];
        updatePreview();
        
        // Update the input's files
        const dataTransfer = new DataTransfer();
        files.forEach(file => dataTransfer.items.add(file));
        photoInput.files = dataTransfer.files;
    }
    
    function updatePreview() {
        photoPreview.innerHTML = '';
        files.forEach((file, index) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                const previewItem = document.createElement('div');
                previewItem.className = 'preview-item';
                previewItem.innerHTML = `
                    <img src="${e.target.result}" alt="Preview">
                    <button type="button" class="preview-remove" data-index="${index}">
                        <i class="fas fa-times"></i>
                    </button>
                `;
                photoPreview.appendChild(previewItem);
            };
            reader.readAsDataURL(file);
        });
    }
    
    photoPreview.addEventListener('click', (e) => {
        if (e.target.closest('.preview-remove')) {
            const index = e.target.closest('.preview-remove').dataset.index;
            files.splice(index, 1);
            updatePreview();
            
            // Update the input's files
            const dataTransfer = new DataTransfer();
            files.forEach(file => dataTransfer.items.add(file));
            photoInput.files = dataTransfer.files;
        }
    });
    
    // Form validation
    $('#jobForm').on('submit', function(e) {
        const title = $('input[name="title"]').val().trim();
        const description = $('textarea[name="description"]').val().trim();
        const category = $('select[name="category"]').val();
        const location = $('input[name="location"]').val().trim();
        
        if (!title || !description || !category || !location) {
            e.preventDefault();
            alert('Please fill in all required fields');
            return false;
        }
        
        if (!$('#terms').is(':checked')) {
            e.preventDefault();
            alert('Please agree to the Terms of Service');
            return false;
        }
        
        // Show loading state
        $(this).find('button[type="submit"]').prop('disabled', true).html(
            '<i class="fas fa-spinner fa-spin me-2"></i>Posting...'
        );
    });
});
</script>

<?php
require_once __DIR__ . '/../includes/components/footer.php';
ob_end_flush();
?>