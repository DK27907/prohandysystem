<?php
// dashboard/handyman/apply-job.php
ob_start();
define('PAGE_TITLE', 'Apply for Job');

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/job_functions.php';
require_once '../../includes/functions/notification_functions.php';
require_once '../../includes/functions/activity_functions.php';
require_once '../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$job_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$job_id) {
    header('Location: ' . url('dashboard/handyman/jobs.php?view=available'));
    exit();
}

// Check if job_applications table exists, create if not
try {
    global $pdo;
    
    // Check if table exists
    $table_check = $pdo->query("SHOW TABLES LIKE 'job_applications'");
    if ($table_check->rowCount() == 0) {
        // Create job_applications table
        $sql = "
            CREATE TABLE IF NOT EXISTS `job_applications` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `job_id` int(11) NOT NULL,
                `handyman_id` int(11) NOT NULL,
                `proposal` text NOT NULL,
                `proposed_rate` decimal(10,2) NOT NULL DEFAULT 0.00,
                `status` enum('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
                `created_at` datetime NOT NULL,
                `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `job_id` (`job_id`),
                KEY `handyman_id` (`handyman_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        $pdo->exec($sql);
        error_log("Created job_applications table");
    }
} catch (PDOException $e) {
    error_log("Error checking/creating table: " . $e->getMessage());
}

// Get job details
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT j.*, 
               u.id as homeowner_id,
               u.first_name,
               u.last_name,
               u.avatar as homeowner_avatar,
               u.email as homeowner_email,
               (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as has_applied
        FROM jobs j
        JOIN users u ON j.homeowner_id = u.id
        WHERE j.id = ? AND j.status = 'open' AND (j.handyman_id IS NULL OR j.handyman_id != ?)
    ");
    $stmt->execute([$user_id, $job_id, $user_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        $_SESSION['error_message'] = 'Job not found or no longer available';
        header('Location: ' . url('dashboard/handyman/jobs.php?view=available'));
        exit();
    }
    
    if ($job['has_applied'] > 0) {
        $_SESSION['error_message'] = 'You have already applied for this job';
        header('Location: ' . url('dashboard/handyman/job-details.php?id=' . $job_id));
        exit();
    }
    
    // Get handyman profile for rate suggestion
    $stmt = $pdo->prepare("SELECT hourly_rate FROM handyman_profiles WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error loading job: " . $e->getMessage());
    $_SESSION['error_message'] = 'Error loading job details';
    header('Location: ' . url('dashboard/handyman/jobs.php?view=available'));
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $proposal = trim($_POST['proposal'] ?? '');
    $proposed_rate = floatval($_POST['proposed_rate'] ?? 0);
    
    $errors = [];
    
    if (empty($proposal)) {
        $errors[] = 'Please provide a proposal';
    }
    
    if ($proposed_rate <= 0) {
        $errors[] = 'Please enter a valid proposed rate';
    }
    
    if (strlen($proposal) < 20) {
        $errors[] = 'Proposal must be at least 20 characters long';
    }
    
    if (empty($errors)) {
        try {
            global $pdo;
            
            // Double-check if already applied (to prevent race conditions)
            $check_stmt = $pdo->prepare("
                SELECT COUNT(*) FROM job_applications 
                WHERE job_id = ? AND handyman_id = ?
            ");
            $check_stmt->execute([$job_id, $user_id]);
            if ($check_stmt->fetchColumn() > 0) {
                throw new Exception('You have already applied for this job');
            }
            
            // Create application - NO TRANSACTION NEEDED FOR SINGLE INSERT
            $stmt = $pdo->prepare("
                INSERT INTO job_applications (job_id, handyman_id, proposal, proposed_rate, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            
            $result = $stmt->execute([$job_id, $user_id, $proposal, $proposed_rate]);
            
            if (!$result) {
                $errorInfo = $stmt->errorInfo();
                throw new Exception('Failed to create application: ' . ($errorInfo[2] ?? 'Unknown error'));
            }
            
            $application_id = $pdo->lastInsertId();
            
            // Get handyman name for notification
            $name_stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $name_stmt->execute([$user_id]);
            $handyman = $name_stmt->fetch(PDO::FETCH_ASSOC);
            $handyman_name = $handyman['first_name'] . ' ' . $handyman['last_name'];
            
            // Create notification for homeowner
            if (function_exists('createNotification')) {
                createNotification(
                    $job['homeowner_id'],
                    'job_application',
                    'New Job Application',
                    "{$handyman_name} has applied for your job: {$job['title']}",
                    'handyman',
                    $user_id,
                    $job_id,
                    '/handyman_platform/dashboard/homeowner/job-details.php?id=' . $job_id . '#applications'
                );
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $user_id,
                    'handyman',
                    'apply_job',
                    "Applied for job: {$job['title']}",
                    $job_id,
                    'job',
                    json_encode(['proposed_rate' => $proposed_rate])
                );
            }
            
            $_SESSION['success_message'] = 'Application submitted successfully!';
            header('Location: ' . url('dashboard/handyman/job-details.php?id=' . $job_id));
            exit();
            
        } catch (Exception $e) {
            error_log("Application error: " . $e->getMessage());
            $error_message = 'Failed to submit application: ' . $e->getMessage();
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

require_once '../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --dark: #1f2937;
    --light: #f9fafb;
    --gray: #6b7280;
    
    --shadow-sm: 0 1px 2px 0 rgba(0,0,0,0.05);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --shadow-2xl: 0 25px 50px -12px rgba(102,126,234,0.25);
    
    --radius-sm: 0.375rem;
    --radius-md: 0.5rem;
    --radius-lg: 0.75rem;
    --radius-xl: 1rem;
    --radius-2xl: 1.5rem;
    --radius-3xl: 2rem;
    --radius-full: 9999px;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
}

.apply-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

.page-header {
    background: var(--gradient);
    border-radius: var(--radius-3xl);
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.page-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.page-header h1 {
    font-size: 2.2rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.page-header h1 i {
    background: rgba(255,255,255,0.2);
    padding: 10px;
    border-radius: 20px;
    margin-right: 15px;
}

.job-summary {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: var(--shadow-xl);
}

.job-summary-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
    padding-bottom: 20px;
    border-bottom: 2px dashed var(--gray-light);
}

.homeowner-avatar {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid var(--primary);
    background: var(--primary);
}

.homeowner-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.job-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
}

.job-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    color: var(--gray);
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.meta-item i {
    color: var(--primary);
}

.job-description {
    background: var(--light);
    padding: 20px;
    border-radius: var(--radius-lg);
    line-height: 1.7;
    color: #4b5563;
    max-height: 200px;
    overflow-y: auto;
}

.application-form {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 30px;
    box-shadow: var(--shadow-2xl);
}

.form-label {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 8px;
}

.form-control, .form-select {
    border-radius: var(--radius-lg);
    border: 2px solid #e5e7eb;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
}

textarea.form-control {
    min-height: 150px;
}

.rate-suggestion {
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    padding: 15px;
    border-radius: var(--radius-lg);
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.rate-suggestion i {
    font-size: 1.5rem;
    color: var(--primary);
}

.action-buttons {
    display: flex;
    gap: 15px;
    margin-top: 30px;
}

.btn {
    padding: 12px 30px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: none;
    cursor: pointer;
}

.btn-primary {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-md);
    flex: 2;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-2xl);
}

.btn-outline {
    background: transparent;
    border: 2px solid var(--gray-light);
    color: var(--gray);
    flex: 1;
}

.btn-outline:hover {
    border-color: var(--danger);
    color: var(--danger);
}

/* Character counter */
.char-counter {
    text-align: right;
    font-size: 0.8rem;
    margin-top: 5px;
}

.char-counter.valid {
    color: var(--success);
}

.char-counter.invalid {
    color: var(--danger);
}

.char-counter.warning {
    color: var(--warning);
}

/* Responsive */
@media (max-width: 768px) {
    .apply-wrapper { padding: 20px; }
    .job-summary-header { flex-direction: column; text-align: center; }
    .action-buttons { flex-direction: column; }
    .btn { width: 100%; }
}

/* Alert styles */
.alert {
    padding: 15px 20px;
    border-radius: var(--radius-lg);
    margin-bottom: 20px;
}

.alert-danger {
    background: rgba(239,68,68,0.1);
    border-left: 4px solid var(--danger);
    color: #b91c1c;
}

.alert-success {
    background: rgba(16,185,129,0.1);
    border-left: 4px solid var(--success);
    color: #0b8e5e;
}

.alert-info {
    background: rgba(59,130,246,0.1);
    border-left: 4px solid var(--info);
    color: #1d4ed8;
}
</style>

<div class="apply-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1>
                    <i class="fas fa-paper-plane"></i>
                    Apply for Job
                </h1>
                <p>Submit your application for this position</p>
            </div>
            <a href="job-details.php?id=<?php echo $job_id; ?>" class="btn btn-light rounded-pill px-4 hover-lift">
                <i class="fas fa-arrow-left me-2"></i>Back to Job
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $error_message; ?>
        </div>
    <?php endif; ?>

    <!-- Job Summary -->
    <div class="job-summary">
        <div class="job-summary-header">
            <?php
            $homeowner_avatar_url = getAvatarUrl(
                $job['homeowner_avatar'] ?? null,
                $job['first_name'] ?? '',
                $job['last_name'] ?? '',
                60
            );
            ?>
            <img src="<?php echo $homeowner_avatar_url; ?>" 
                 alt="Homeowner" 
                 class="homeowner-avatar">
            <div>
                <h2 class="job-title"><?php echo htmlspecialchars($job['title']); ?></h2>
                <div class="job-meta">
                    <span class="meta-item">
                        <i class="fas fa-user"></i>
                        <?php echo htmlspecialchars($job['first_name'] . ' ' . $job['last_name']); ?>
                    </span>
                    <span class="meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <?php echo htmlspecialchars($job['location']); ?>
                    </span>
                    <span class="meta-item">
                        <i class="fas fa-tag"></i>
                        <?php echo ucfirst($job['category']); ?>
                    </span>
                    <span class="meta-item">
                        <i class="fas fa-dollar-sign"></i>
                        <?php 
                        if ($job['budget_type'] === 'fixed' && $job['budget']) {
                            echo '$' . number_format($job['budget'], 2) . ' (Fixed)';
                        } elseif ($job['budget_type'] === 'hourly' && $job['budget']) {
                            echo '$' . number_format($job['budget'], 2) . '/hr';
                        } else {
                            echo 'Negotiable';
                        }
                        ?>
                    </span>
                </div>
            </div>
        </div>
        <div class="job-description">
            <?php echo nl2br(htmlspecialchars($job['description'])); ?>
        </div>
    </div>

    <!-- Application Form -->
    <form method="POST" class="application-form" id="applicationForm">
        <?php if (!empty($profile['hourly_rate'])): ?>
            <div class="rate-suggestion">
                <i class="fas fa-info-circle"></i>
                <div>
                    <strong>Your current hourly rate: $<?php echo number_format($profile['hourly_rate'], 2); ?>/hr</strong>
                    <p class="mb-0 small text-muted">You can adjust your proposed rate below</p>
                </div>
            </div>
        <?php endif; ?>

        <div class="mb-3">
            <label class="form-label">Proposed Rate ($/hour) <span class="text-danger">*</span></label>
            <input type="number" class="form-control" name="proposed_rate" 
                   value="<?php echo $profile['hourly_rate'] ?? 25; ?>" 
                   min="1" step="0.01" required>
            <small class="text-muted">Enter your proposed hourly rate for this job</small>
        </div>

        <div class="mb-3">
            <label class="form-label">Your Proposal <span class="text-danger">*</span></label>
            <textarea class="form-control" name="proposal" id="proposal" rows="6" 
                      placeholder="Introduce yourself and explain why you're the best candidate for this job...
                      
Include details about:
• Your relevant experience
• How you would approach this job
• Your availability
• Any questions you have about the job" required></textarea>
            <div class="char-counter" id="charCounter">Minimum 20 characters</div>
            <small class="text-muted">A well-written proposal increases your chances of getting hired</small>
        </div>

        <div class="action-buttons">
            <button type="submit" class="btn btn-primary" id="submitBtn">
                <i class="fas fa-paper-plane"></i>
                Submit Application
            </button>
            <a href="job-details.php?id=<?php echo $job_id; ?>" class="btn btn-outline">
                <i class="fas fa-times"></i>
                Cancel
            </a>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Form validation
document.getElementById('applicationForm').addEventListener('submit', function(e) {
    const rate = document.querySelector('input[name="proposed_rate"]').value;
    const proposal = document.querySelector('textarea[name="proposal"]').value.trim();
    
    if (!rate || rate <= 0) {
        e.preventDefault();
        alert('Please enter a valid proposed rate');
        return false;
    }
    
    if (!proposal || proposal.length < 20) {
        e.preventDefault();
        alert('Please enter a proposal with at least 20 characters');
        return false;
    }
    
    // Show loading state
    const submitBtn = document.getElementById('submitBtn');
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Submitting...';
    submitBtn.disabled = true;
});

// Character counter for proposal
const proposalTextarea = document.getElementById('proposal');
const charCounter = document.getElementById('charCounter');

if (proposalTextarea) {
    proposalTextarea.addEventListener('input', function() {
        const currentLength = this.value.length;
        const minLength = 20;
        
        charCounter.textContent = currentLength + '/' + minLength + ' characters';
        
        if (currentLength === 0) {
            charCounter.className = 'char-counter';
            charCounter.textContent = 'Minimum ' + minLength + ' characters';
        } else if (currentLength < minLength) {
            charCounter.className = 'char-counter warning';
        } else {
            charCounter.className = 'char-counter valid';
        }
    });
}

// Prevent double submission on page refresh
if (window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>