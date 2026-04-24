<?php
/**
 * JOB DETAILS PAGE
 * View job details and applications
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Job Details');

require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/job_functions.php';
require_once __DIR__ . '/../includes/functions/booking_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';

requireLogin();

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$job_id = $_GET['id'] ?? 0;

if (!$job_id) {
    header('Location: ' . url('index.php'));
    exit();
}

// Get job details
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            j.*,
            u.id as homeowner_id,
            u.first_name as homeowner_first_name,
            u.last_name as homeowner_last_name,
            u.avatar as homeowner_avatar,
            u.location as homeowner_location,
            u.phone as homeowner_phone,
            u.email as homeowner_email,
            (SELECT COUNT(*) FROM job_views WHERE job_id = j.id) as view_count
        FROM jobs j
        JOIN users u ON j.homeowner_id = u.id
        WHERE j.id = ?
    ");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        header('Location: ' . url('index.php'));
        exit();
    }
    
    // Check if user can view this job
    $can_view = false;
    $is_owner = ($job['homeowner_id'] == $user_id);
    $is_handyman = ($user_type == 'handyman');
    
    if ($is_owner || $is_handyman) {
        $can_view = true;
    }
    
    if (!$can_view) {
        $_SESSION['error_message'] = 'You do not have permission to view this job';
        header('Location: ' . url('index.php'));
        exit();
    }
    
    // Record view (if not owner)
    if (!$is_owner) {
        $stmt = $pdo->prepare("
            INSERT INTO job_views (job_id, user_id, ip_address, viewed_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$job_id, $user_id, $_SERVER['REMOTE_ADDR']]);
    }
    
    // Get job skills
    $stmt = $pdo->prepare("
        SELECT s.* 
        FROM job_skills js
        JOIN skills s ON js.skill_id = s.id
        WHERE js.job_id = ?
    ");
    $stmt->execute([$job_id]);
    $skills = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get job photos
    $stmt = $pdo->prepare("
        SELECT * FROM job_photos 
        WHERE job_id = ? 
        ORDER BY sort_order
    ");
    $stmt->execute([$job_id]);
    $photos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get applications/bookings
    if ($is_owner || $is_handyman) {
        $stmt = $pdo->prepare("
            SELECT 
                b.*,
                u.id as handyman_id,
                u.first_name,
                u.last_name,
                u.avatar,
                hp.business_name,
                hp.hourly_rate,
                hp.rating_avg,
                (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = u.id) as review_count
            FROM bookings b
            JOIN users u ON b.handyman_id = u.id
            LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
            WHERE b.job_id = ?
            ORDER BY b.created_at DESC
        ");
        $stmt->execute([$job_id]);
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Check if current handyman has applied
        if ($is_handyman) {
            $has_applied = false;
            foreach ($applications as $app) {
                if ($app['handyman_id'] == $user_id) {
                    $has_applied = true;
                    break;
                }
            }
        }
    }
    
} catch (PDOException $e) {
    error_log("Error loading job details: " . $e->getMessage());
    $_SESSION['error_message'] = 'Failed to load job details';
    header('Location: ' . url('index.php'));
    exit();
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'apply_job':
            if ($is_handyman && !$has_applied) {
                $cover_letter = $_POST['cover_letter'] ?? '';
                $proposed_rate = $_POST['proposed_rate'] ?? null;
                $available_date = $_POST['available_date'] ?? null;
                
                $booking_data = [
                    'handyman_id' => $user_id,
                    'homeowner_id' => $job['homeowner_id'],
                    'job_id' => $job_id,
                    'description' => $cover_letter,
                    'proposed_rate' => $proposed_rate,
                    'scheduled_date' => $available_date,
                    'status' => 'pending'
                ];
                
                $result = createBooking($booking_data);
                
                if ($result['success']) {
                    $_SESSION['success_message'] = 'Application submitted successfully!';
                    
                    // Notify homeowner
                    createNotification(
                        $job['homeowner_id'],
                        'job_application',
                        'New Job Application',
                        "A handyman has applied to your job: {$job['title']}",
                        $job_id
                    );
                } else {
                    $_SESSION['error_message'] = $result['message'];
                }
            }
            break;
            
        case 'accept_application':
            if ($is_owner && isset($_POST['booking_id'])) {
                if (acceptJobApplication($_POST['booking_id'], $user_id)) {
                    $_SESSION['success_message'] = 'Application accepted!';
                } else {
                    $_SESSION['error_message'] = 'Failed to accept application';
                }
            }
            break;
            
        case 'reject_application':
            if ($is_owner && isset($_POST['booking_id'])) {
                if (rejectJobApplication($_POST['booking_id'], $user_id)) {
                    $_SESSION['success_message'] = 'Application rejected';
                } else {
                    $_SESSION['error_message'] = 'Failed to reject application';
                }
            }
            break;
            
        case 'close_job':
            if ($is_owner) {
                if (closeJob($job_id, $user_id)) {
                    $_SESSION['success_message'] = 'Job closed successfully';
                } else {
                    $_SESSION['error_message'] = 'Failed to close job';
                }
            }
            break;
    }
    
    // Refresh page
    header('Location: ' . url('public/job-details.php?id=' . $job_id));
    exit();
}

require_once __DIR__ . '/../includes/components/header.php';
?>

<style>
.job-details-wrapper {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    padding: 40px 20px;
}

.job-details-container {
    max-width: 1200px;
    margin: 0 auto;
}

.job-header {
    background: white;
    border-radius: 30px;
    padding: 40px;
    margin-bottom: 30px;
    box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
}

.job-title {
    font-size: 2.5rem;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 15px;
}

.job-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 30px;
    margin-bottom: 20px;
    padding: 20px 0;
    border-top: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 10px;
}

.meta-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: rgba(102,126,234,0.1);
    color: #667eea;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}

.meta-content {
    font-weight: 500;
}

.meta-label {
    font-size: 0.85rem;
    color: #718096;
}

.meta-value {
    color: #2d3748;
    font-weight: 600;
}

.job-status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.9rem;
    font-weight: 600;
}

.status-open { background: rgba(72,187,120,0.1); color: #48bb78; }
.status-pending { background: rgba(246,173,85,0.1); color: #ed8936; }
.status-assigned { background: rgba(66,153,225,0.1); color: #4299e1; }
.status-in_progress { background: rgba(102,126,234,0.1); color: #667eea; }
.status-completed { background: rgba(72,187,120,0.1); color: #48bb78; }
.status-cancelled { background: rgba(245,101,101,0.1); color: #f56565; }

.job-section {
    background: white;
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.section-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
}

.section-title i {
    width: 35px;
    height: 35px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 12px;
}

.skill-tag {
    display: inline-block;
    padding: 8px 20px;
    background: rgba(102,126,234,0.1);
    color: #667eea;
    border-radius: 50px;
    margin: 0 5px 10px 0;
    font-weight: 500;
}

.photo-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.photo-item {
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    cursor: pointer;
    transition: all 0.3s;
}

.photo-item:hover {
    transform: scale(1.05);
    box-shadow: 0 15px 30px rgba(102,126,234,0.3);
}

.photo-item img {
    width: 100%;
    height: 150px;
    object-fit: cover;
}

.application-card {
    background: #f7fafc;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 15px;
    border: 1px solid #e2e8f0;
    transition: all 0.3s;
}

.application-card:hover {
    transform: translateX(5px);
    border-color: #667eea;
    box-shadow: 0 5px 15px rgba(102,126,234,0.1);
}

.application-header {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
}

.application-avatar {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    object-fit: cover;
    margin-right: 15px;
}

.application-info h5 {
    font-weight: 700;
    margin-bottom: 3px;
}

.application-meta {
    font-size: 0.85rem;
    color: #718096;
}

.application-status {
    padding: 3px 10px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
}

.application-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #e2e8f0;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 12px;
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.btn-outline-primary {
    border: 2px solid #667eea;
    color: #667eea;
    border-radius: 12px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-outline-primary:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-color: transparent;
    color: white;
}

.btn-outline-success {
    border: 2px solid #48bb78;
    color: #48bb78;
    border-radius: 12px;
    padding: 10px 20px;
    font-weight: 600;
}

.btn-outline-success:hover {
    background: #48bb78;
    color: white;
}

.btn-outline-danger {
    border: 2px solid #f56565;
    color: #f56565;
    border-radius: 12px;
    padding: 10px 20px;
    font-weight: 600;
}

.btn-outline-danger:hover {
    background: #f56565;
    color: white;
}

.owner-info {
    background: #f7fafc;
    border-radius: 15px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 20px;
}

.owner-avatar {
    width: 80px;
    height: 80px;
    border-radius: 20px;
    object-fit: cover;
}

.apply-form {
    background: #f7fafc;
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
}

.alert {
    border-radius: 15px;
    padding: 15px 20px;
    margin-bottom: 20px;
}

.modal-content {
    border-radius: 20px;
    border: none;
}

.modal-header {
    border-bottom: 2px solid #f0f0f0;
    padding: 20px 30px;
}

.modal-body {
    padding: 30px;
}

.modal-footer {
    border-top: 2px solid #f0f0f0;
    padding: 20px 30px;
}
</style>

<div class="job-details-wrapper">
    <div class="job-details-container">
        <!-- Job Header -->
        <div class="job-header">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <h1 class="job-title"><?php echo htmlspecialchars($job['title']); ?></h1>
                <span class="job-status status-<?php echo $job['status']; ?>">
                    <?php echo ucfirst(str_replace('_', ' ', $job['status'])); ?>
                </span>
            </div>
            
            <div class="job-meta">
                <div class="meta-item">
                    <div class="meta-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <div class="meta-content">
                        <div class="meta-label">Location</div>
                        <div class="meta-value"><?php echo htmlspecialchars($job['location']); ?></div>
                    </div>
                </div>
                
                <?php if ($job['budget']): ?>
                    <div class="meta-item">
                        <div class="meta-icon"><i class="fas fa-tag"></i></div>
                        <div class="meta-content">
                            <div class="meta-label">Budget</div>
                            <div class="meta-value">$<?php echo number_format($job['budget']); ?> (<?php echo $job['budget_type']; ?>)</div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="meta-item">
                    <div class="meta-icon"><i class="fas fa-calendar-alt"></i></div>
                    <div class="meta-content">
                        <div class="meta-label">Posted</div>
                        <div class="meta-value"><?php echo date('M d, Y', strtotime($job['created_at'])); ?></div>
                    </div>
                </div>
                
                <?php if ($job['scheduled_date']): ?>
                    <div class="meta-item">
                        <div class="meta-icon"><i class="fas fa-clock"></i></div>
                        <div class="meta-content">
                            <div class="meta-label">Preferred Date</div>
                            <div class="meta-value">
                                <?php echo date('M d, Y', strtotime($job['scheduled_date'])); ?>
                                <?php if ($job['scheduled_time']): ?>
                                    at <?php echo date('h:i A', strtotime($job['scheduled_time'])); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="meta-item">
                    <div class="meta-icon"><i class="fas fa-eye"></i></div>
                    <div class="meta-content">
                        <div class="meta-label">Views</div>
                        <div class="meta-value"><?php echo $job['view_count']; ?></div>
                    </div>
                </div>
            </div>
            
            <div class="owner-info">
                <img src="<?php echo getFileUrl($job['homeowner_avatar'] ?? 'default-avatar.png'); ?>" 
                     alt="" class="owner-avatar">
                <div>
                    <h5>Posted by: <?php echo htmlspecialchars($job['homeowner_first_name'] . ' ' . $job['homeowner_last_name']); ?></h5>
                    <?php if ($is_owner): ?>
                        <p class="text-muted mb-0">This is your job posting</p>
                    <?php else: ?>
                        <p class="text-muted mb-0">
                            <i class="fas fa-map-marker-alt me-2"></i><?php echo htmlspecialchars($job['homeowner_location']); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-8">
                <!-- Description -->
                <div class="job-section">
                    <h3 class="section-title">
                        <i class="fas fa-align-left"></i>
                        Description
                    </h3>
                    <div class="job-description">
                        <?php echo nl2br(htmlspecialchars($job['description'])); ?>
                    </div>
                </div>

                <!-- Skills -->
                <?php if (!empty($skills)): ?>
                    <div class="job-section">
                        <h3 class="section-title">
                            <i class="fas fa-tools"></i>
                            Required Skills
                        </h3>
                        <div>
                            <?php foreach ($skills as $skill): ?>
                                <span class="skill-tag">
                                    <i class="fas fa-check-circle me-1"></i>
                                    <?php echo htmlspecialchars($skill['name']); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Photos -->
                <?php if (!empty($photos)): ?>
                    <div class="job-section">
                        <h3 class="section-title">
                            <i class="fas fa-images"></i>
                            Job Photos
                        </h3>
                        <div class="photo-grid">
                            <?php foreach ($photos as $photo): ?>
                                <div class="photo-item" onclick="showPhoto('<?php echo url('uploads/jobs/' . $photo['photo_path']); ?>')">
                                    <img src="<?php echo url('uploads/jobs/' . $photo['photo_path']); ?>" 
                                         alt="Job photo">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Applications (for homeowner) -->
                <?php if ($is_owner && !empty($applications)): ?>
                    <div class="job-section">
                        <h3 class="section-title">
                            <i class="fas fa-users"></i>
                            Applications (<?php echo count($applications); ?>)
                        </h3>
                        
                        <?php foreach ($applications as $app): ?>
                            <div class="application-card" id="application-<?php echo $app['id']; ?>">
                                <div class="application-header">
                                    <img src="<?php echo getFileUrl($app['avatar'] ?? 'default-avatar.png'); ?>" 
                                         alt="" class="application-avatar">
                                    <div class="application-info">
                                        <h5><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></h5>
                                        <?php if (!empty($app['business_name'])): ?>
                                            <div class="application-meta"><?php echo htmlspecialchars($app['business_name']); ?></div>
                                        <?php endif; ?>
                                        <div class="application-meta">
                                            <span class="rating-stars me-2">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star <?php echo $i <= round($app['rating_avg'] ?? 0) ? 'text-warning' : 'text-muted'; ?>"></i>
                                                <?php endfor; ?>
                                            </span>
                                            (<?php echo $app['review_count']; ?> reviews)
                                        </div>
                                    </div>
                                    <div class="ms-auto">
                                        <span class="application-status status-<?php echo $app['status']; ?>">
                                            <?php echo ucfirst($app['status']); ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <strong>Cover Letter:</strong>
                                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($app['description'])); ?></p>
                                </div>
                                
                                <?php if ($app['proposed_rate']): ?>
                                    <p><strong>Proposed Rate:</strong> $<?php echo $app['proposed_rate']; ?>/hr</p>
                                <?php endif; ?>
                                
                                <?php if ($app['scheduled_date']): ?>
                                    <p><strong>Available from:</strong> <?php echo date('M d, Y', strtotime($app['scheduled_date'])); ?></p>
                                <?php endif; ?>
                                
                                <?php if ($app['status'] == 'pending'): ?>
                                    <div class="application-actions">
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="accept_application">
                                            <input type="hidden" name="booking_id" value="<?php echo $app['id']; ?>">
                                            <button type="submit" class="btn-outline-success btn-sm" 
                                                    onclick="return confirm('Accept this application?')">
                                                <i class="fas fa-check me-2"></i>Accept
                                            </button>
                                        </form>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="reject_application">
                                            <input type="hidden" name="booking_id" value="<?php echo $app['id']; ?>">
                                            <button type="submit" class="btn-outline-danger btn-sm" 
                                                    onclick="return confirm('Reject this application?')">
                                                <i class="fas fa-times me-2"></i>Reject
                                            </button>
                                        </form>
                                        <a href="<?php echo url('public/handyman-profile.php?id=' . $app['handyman_id']); ?>" 
                                           class="btn-outline-primary btn-sm">
                                            <i class="fas fa-user me-2"></i>View Profile
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-4">
                <!-- Action Panel -->
                <div class="job-section">
                    <h3 class="section-title">
                        <i class="fas fa-bolt"></i>
                        Actions
                    </h3>
                    
                    <?php if ($is_owner): ?>
                        <!-- Owner Actions -->
                        <div class="d-grid gap-2">
                            <a href="<?php echo url('dashboard/homeowner/jobs.php'); ?>" class="btn btn-primary">
                                <i class="fas fa-arrow-left me-2"></i>Back to My Jobs
                            </a>
                            
                            <?php if ($job['status'] == 'open'): ?>
                                <a href="<?php echo url('dashboard/homeowner/post-job.php?edit=' . $job_id); ?>" 
                                   class="btn btn-outline-primary">
                                    <i class="fas fa-edit me-2"></i>Edit Job
                                </a>
                                
                                <form method="POST">
                                    <input type="hidden" name="action" value="close_job">
                                    <button type="submit" class="btn btn-outline-danger w-100" 
                                            onclick="return confirm('Close this job? No more applications will be accepted.')">
                                        <i class="fas fa-ban me-2"></i>Close Job
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if (!empty($applications)): ?>
                                <div class="alert alert-info mt-3">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <?php echo count($applications); ?> handymen have applied
                                </div>
                            <?php endif; ?>
                        </div>
                        
                    <?php elseif ($is_handyman && $job['status'] == 'open'): ?>
                        <!-- Handyman Actions -->
                        <?php if ($has_applied): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                You have already applied to this job
                            </div>
                            <a href="<?php echo url('dashboard/handyman/jobs.php'); ?>" class="btn btn-primary w-100">
                                <i class="fas fa-arrow-left me-2"></i>Back to My Jobs
                            </a>
                        <?php else: ?>
                            <button class="btn btn-primary w-100 mb-3" onclick="showApplyModal()">
                                <i class="fas fa-paper-plane me-2"></i>Apply for this Job
                            </button>
                            
                            <a href="<?php echo url('public/search.php'); ?>" class="btn btn-outline-primary w-100">
                                <i class="fas fa-search me-2"></i>Find More Jobs
                            </a>
                        <?php endif; ?>
                        
                    <?php endif; ?>
                    
                    <!-- Share Job -->
                    <hr>
                    <h6 class="mb-3">Share this job</h6>
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-primary flex-fill" onclick="shareJob('facebook')">
                            <i class="fab fa-facebook-f"></i>
                        </button>
                        <button class="btn btn-outline-primary flex-fill" onclick="shareJob('twitter')">
                            <i class="fab fa-twitter"></i>
                        </button>
                        <button class="btn btn-outline-primary flex-fill" onclick="shareJob('linkedin')">
                            <i class="fab fa-linkedin-in"></i>
                        </button>
                        <button class="btn btn-outline-primary flex-fill" onclick="copyJobLink()">
                            <i class="fas fa-link"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Job Stats -->
                <div class="job-section">
                    <h3 class="section-title">
                        <i class="fas fa-chart-bar"></i>
                        Job Statistics
                    </h3>
                    
                    <div class="d-flex justify-content-between mb-2">
                        <span>Views:</span>
                        <span class="fw-bold"><?php echo $job['view_count']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Applications:</span>
                        <span class="fw-bold"><?php echo count($applications ?? []); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Status:</span>
                        <span class="badge bg-<?php 
                            echo $job['status'] == 'open' ? 'success' : 
                                ($job['status'] == 'completed' ? 'info' : 'secondary'); 
                        ?>"><?php echo ucfirst($job['status']); ?></span>
                    </div>
                    <?php if ($job['urgency']): ?>
                        <div class="d-flex justify-content-between">
                            <span>Urgency:</span>
                            <span class="fw-bold"><?php echo ucfirst($job['urgency']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Apply Modal -->
<div class="modal fade" id="applyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="apply_job">
                <div class="modal-header">
                    <h5 class="modal-title">Apply for this Job</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Cover Letter <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="cover_letter" rows="5" required
                                  placeholder="Introduce yourself and explain why you're a good fit for this job..."></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Proposed Rate ($/hr)</label>
                            <input type="number" class="form-control" name="proposed_rate" 
                                   placeholder="Your hourly rate" step="0.01">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Available From</label>
                            <input type="date" class="form-control" name="available_date" 
                                   min="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Application</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Photo Modal -->
<div class="modal fade" id="photoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Job Photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img src="" alt="Job photo" class="img-fluid rounded" id="modalPhoto">
            </div>
        </div>
    </div>
</div>

<script>
function showApplyModal() {
    new bootstrap.Modal(document.getElementById('applyModal')).show();
}

function showPhoto(photoUrl) {
    document.getElementById('modalPhoto').src = photoUrl;
    new bootstrap.Modal(document.getElementById('photoModal')).show();
}

function shareJob(platform) {
    const url = encodeURIComponent(window.location.href);
    const title = encodeURIComponent(document.title);
    
    let shareUrl = '';
    switch(platform) {
        case 'facebook':
            shareUrl = `https://www.facebook.com/sharer/sharer.php?u=${url}`;
            break;
        case 'twitter':
            shareUrl = `https://twitter.com/intent/tweet?url=${url}&text=${title}`;
            break;
        case 'linkedin':
            shareUrl = `https://www.linkedin.com/sharing/share-offsite/?url=${url}`;
            break;
    }
    
    window.open(shareUrl, '_blank', 'width=600,height=400');
}

function copyJobLink() {
    navigator.clipboard.writeText(window.location.href).then(() => {
        alert('Job link copied to clipboard!');
    });
}
</script>

<?php
require_once __DIR__ . '/../includes/components/footer.php';
ob_end_flush();
?>