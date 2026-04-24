<?php
/**
 * HOMEOWNER EDIT JOB PAGE
 * Edit existing job posting
 */

// Start output buffering
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Define page title
define('PAGE_TITLE', 'Edit Job');

// Required includes
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/job_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';
require_once __DIR__ . '/../../includes/functions/activity_functions.php';

// Require login and homeowner role
requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$job_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$job_id) {
    header('Location: ' . url('dashboard/homeowner/jobs.php'));
    exit();
}

// Get job details
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT * FROM jobs 
        WHERE id = ? AND homeowner_id = ?
    ");
    $stmt->execute([$job_id, $user_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        header('Location: ' . url('dashboard/homeowner/jobs.php'));
        exit();
    }
    
    // Check if job can be edited
    if (!in_array($job['status'], ['open', 'pending'])) {
        $_SESSION['error_message'] = 'This job cannot be edited because it is ' . $job['status'];
        header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
        exit();
    }
    
    // Get job skills
    $stmt = $pdo->prepare("
        SELECT skill_id FROM job_skills WHERE job_id = ?
    ");
    $stmt->execute([$job_id]);
    $job_skills = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get all skills
    $stmt = $pdo->query("SELECT * FROM skills ORDER BY name");
    $all_skills = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error loading job: " . $e->getMessage());
    header('Location: ' . url('dashboard/homeowner/jobs.php'));
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $category = $_POST['category'] ?? '';
    $location = $_POST['location'] ?? '';
    $budget = $_POST['budget'] ?? null;
    $budget_type = $_POST['budget_type'] ?? 'fixed';
    $duration = $_POST['duration'] ?? null;
    $selected_skills = $_POST['skills'] ?? [];
    
    // Validate
    $errors = [];
    if (empty($title)) $errors[] = 'Job title is required';
    if (empty($description)) $errors[] = 'Job description is required';
    if (empty($category)) $errors[] = 'Category is required';
    if (empty($location)) $errors[] = 'Location is required';
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Update job
            $stmt = $pdo->prepare("
                UPDATE jobs 
                SET title = ?, description = ?, category = ?, location = ?, 
                    budget = ?, budget_type = ?, duration = ?, updated_at = NOW()
                WHERE id = ? AND homeowner_id = ?
            ");
            $stmt->execute([
                $title, $description, $category, $location,
                $budget, $budget_type, $duration,
                $job_id, $user_id
            ]);
            
            // Update skills
            $stmt = $pdo->prepare("DELETE FROM job_skills WHERE job_id = ?");
            $stmt->execute([$job_id]);
            
            if (!empty($selected_skills)) {
                $stmt = $pdo->prepare("INSERT INTO job_skills (job_id, skill_id) VALUES (?, ?)");
                foreach ($selected_skills as $skill_id) {
                    $stmt->execute([$job_id, $skill_id]);
                }
            }
            
            // Log activity
            logActivity(
                $user_id,
                'homeowner',
                'edit_job',
                "Updated job: {$title}",
                $job_id,
                'job'
            );
            
            $pdo->commit();
            
            $_SESSION['success_message'] = 'Job updated successfully';
            header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
            exit();
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error updating job: " . $e->getMessage());
            $error_message = 'Failed to update job. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// Include header
require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #3b82f6;
    --dark: #1f2937;
    --light: #f9fafb;
    --gray: #6b7280;
    --gray-light: #e5e7eb;
    
    --shadow-sm: 0 1px 2px 0 rgba(0,0,0,0.05);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --shadow-2xl: 0 25px 50px -12px rgba(0,0,0,0.25);
    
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

.edit-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

/* Page Header */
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

.page-header p {
    opacity: 0.9;
    margin: 0;
}

/* Form Container */
.form-container {
    max-width: 900px;
    margin: 0 auto;
}

.form-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 30px;
    margin-bottom: 25px;
    box-shadow: var(--shadow-xl);
    border: 1px solid transparent;
    transition: all 0.3s;
}

.form-card:hover {
    border-color: var(--primary);
}

.form-card-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px dashed var(--gray-light);
}

.form-card-header i {
    width: 50px;
    height: 50px;
    background: var(--gradient);
    color: white;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
}

.form-card-header h3 {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--dark);
    margin: 0;
}

/* Form Elements */
.form-label {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 8px;
}

.form-control, .form-select {
    border-radius: var(--radius-lg);
    border: 2px solid var(--gray-light);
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

/* Skill Checkboxes */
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
    padding: 10px 25px;
    background: var(--light);
    border: 2px solid var(--gray-light);
    border-radius: var(--radius-full);
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.3s;
    font-weight: 500;
}

.skill-checkbox input[type="checkbox"]:checked + label {
    background: var(--gradient);
    border-color: transparent;
    color: white;
    box-shadow: var(--shadow-lg);
}

/* Budget Input Group */
.budget-group {
    display: flex;
    gap: 10px;
}

.budget-group input {
    flex: 1;
}

.budget-group select {
    width: 150px;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 15px;
    margin-top: 30px;
}

.btn {
    padding: 15px 40px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 1rem;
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
    background: rgba(239,68,68,0.05);
}

/* Warning Message */
.edit-warning {
    background: rgba(245,158,11,0.1);
    border-left: 4px solid var(--warning);
    border-radius: var(--radius-lg);
    padding: 15px 20px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.edit-warning i {
    font-size: 1.5rem;
    color: var(--warning);
}

.edit-warning p {
    margin: 0;
    color: #92400e;
}

/* Responsive */
@media (max-width: 768px) {
    .edit-wrapper { padding: 20px; }
    .page-header h1 { font-size: 1.8rem; }
    .action-buttons { flex-direction: column; }
    .btn { width: 100%; }
}
</style>

<div class="edit-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1>
                    <i class="fas fa-edit"></i>
                    Edit Job
                </h1>
                <p>Update your job posting details</p>
            </div>
            <a href="<?php echo url('dashboard/homeowner/job-details.php?id=' . $job_id); ?>" class="btn btn-light rounded-pill px-4 hover-lift">
                <i class="fas fa-arrow-left me-2"></i>Back to Job
            </a>
        </div>
    </div>

    <!-- Warning Message -->
    <div class="edit-warning">
        <i class="fas fa-exclamation-triangle"></i>
        <p>
            <strong>Note:</strong> Editing this job will notify interested handymen. 
            Changes may affect existing applications.
        </p>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $error_message; ?>
        </div>
    <?php endif; ?>

    <!-- Edit Form -->
    <form method="POST" class="form-container">
        <!-- Basic Information -->
        <div class="form-card">
            <div class="form-card-header">
                <i class="fas fa-info-circle"></i>
                <h3>Basic Information</h3>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Job Title <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="title" 
                       value="<?php echo htmlspecialchars($job['title']); ?>" 
                       placeholder="e.g., Need kitchen faucet repair" required>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Category <span class="text-danger">*</span></label>
                    <select class="form-select" name="category" required>
                        <option value="">Select Category</option>
                        <option value="plumbing" <?php echo $job['category'] == 'plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                        <option value="electrical" <?php echo $job['category'] == 'electrical' ? 'selected' : ''; ?>>Electrical</option>
                        <option value="carpentry" <?php echo $job['category'] == 'carpentry' ? 'selected' : ''; ?>>Carpentry</option>
                        <option value="painting" <?php echo $job['category'] == 'painting' ? 'selected' : ''; ?>>Painting</option>
                        <option value="hvac" <?php echo $job['category'] == 'hvac' ? 'selected' : ''; ?>>HVAC</option>
                        <option value="appliance" <?php echo $job['category'] == 'appliance' ? 'selected' : ''; ?>>Appliance Repair</option>
                        <option value="landscaping" <?php echo $job['category'] == 'landscaping' ? 'selected' : ''; ?>>Landscaping</option>
                        <option value="cleaning" <?php echo $job['category'] == 'cleaning' ? 'selected' : ''; ?>>Cleaning</option>
                        <option value="moving" <?php echo $job['category'] == 'moving' ? 'selected' : ''; ?>>Moving</option>
                        <option value="other" <?php echo $job['category'] == 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label class="form-label">Location <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="location" 
                           value="<?php echo htmlspecialchars($job['location']); ?>" 
                           placeholder="City, State or Full address" required>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Detailed Description <span class="text-danger">*</span></label>
                <textarea class="form-control" name="description" rows="6" 
                          placeholder="Describe your project in detail..." required><?php echo htmlspecialchars($job['description']); ?></textarea>
            </div>
        </div>

        <!-- Skills Required -->
        <div class="form-card">
            <div class="form-card-header">
                <i class="fas fa-tools"></i>
                <h3>Skills Required</h3>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Select the skills needed for this job</label>
                <div>
                    <?php foreach ($all_skills as $skill): ?>
                        <div class="skill-checkbox">
                            <input type="checkbox" name="skills[]" 
                                   value="<?php echo $skill['id']; ?>" 
                                   id="skill_<?php echo $skill['id']; ?>"
                                   <?php echo in_array($skill['id'], $job_skills) ? 'checked' : ''; ?>>
                            <label for="skill_<?php echo $skill['id']; ?>">
                                <?php echo htmlspecialchars($skill['name']); ?>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Budget & Schedule -->
        <div class="form-card">
            <div class="form-card-header">
                <i class="fas fa-dollar-sign"></i>
                <h3>Budget & Schedule</h3>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Budget</label>
                    <div class="budget-group">
                        <input type="number" class="form-control" name="budget" 
                               value="<?php echo $job['budget']; ?>" 
                               placeholder="Enter amount" min="0" step="0.01">
                        <select class="form-select" name="budget_type">
                            <option value="fixed" <?php echo $job['budget_type'] == 'fixed' ? 'selected' : ''; ?>>Fixed Price</option>
                            <option value="hourly" <?php echo $job['budget_type'] == 'hourly' ? 'selected' : ''; ?>>Hourly Rate</option>
                            <option value="negotiable" <?php echo $job['budget_type'] == 'negotiable' ? 'selected' : ''; ?>>Negotiable</option>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label class="form-label">Estimated Duration</label>
                    <input type="text" class="form-control" name="duration" 
                           value="<?php echo htmlspecialchars($job['duration'] ?? ''); ?>" 
                           placeholder="e.g., 2-3 hours, Full day, Multiple days">
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i>
                Save Changes
            </button>
            <a href="<?php echo url('dashboard/homeowner/job-details.php?id=' . $job_id); ?>" class="btn btn-outline">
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
document.querySelector('form').addEventListener('submit', function(e) {
    const title = document.querySelector('input[name="title"]').value.trim();
    const description = document.querySelector('textarea[name="description"]').value.trim();
    const category = document.querySelector('select[name="category"]').value;
    const location = document.querySelector('input[name="location"]').value.trim();
    
    if (!title || !description || !category || !location) {
        e.preventDefault();
        alert('Please fill in all required fields');
        return false;
    }
    
    // Show loading state
    const submitBtn = this.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Saving...';
    submitBtn.disabled = true;
});
</script>

<?php
// Include footer
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>