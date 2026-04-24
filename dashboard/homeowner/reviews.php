<?php
/**
 * REVIEWS PAGE
 * Write and manage reviews for handymen
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Reviews');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$handyman_id = $_GET['handyman'] ?? null;
$booking_id = $_GET['booking'] ?? null;
$job_id = $_GET['job'] ?? null;
$success_message = '';
$error_message = '';

// Handle review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'submit_review') {
        $handyman_id = $_POST['handyman_id'] ?? 0;
        $booking_id = $_POST['booking_id'] ?? null;
        $job_id = $_POST['job_id'] ?? null;
        $rating = $_POST['rating'] ?? 0;
        $title = $_POST['title'] ?? '';
        $review = $_POST['review'] ?? '';
        $recommend = isset($_POST['recommend']) ? 1 : 0;
        
        // Validate
        $errors = [];
        if ($rating < 1 || $rating > 5) {
            $errors[] = 'Please select a rating';
        }
        if (empty($review)) {
            $errors[] = 'Please write a review';
        }
        
        if (empty($errors)) {
            try {
                global $pdo;
                
                // Check if already reviewed
                $stmt = $pdo->prepare("
                    SELECT id FROM handyman_reviews 
                    WHERE homeowner_id = ? AND handyman_id = ? 
                    AND (booking_id = ? OR (booking_id IS NULL AND ? IS NULL))
                ");
                $stmt->execute([$user_id, $handyman_id, $booking_id, $booking_id]);
                
                if ($stmt->fetch()) {
                    $error_message = 'You have already reviewed this handyman for this booking';
                } else {
                    // Insert review
                    $stmt = $pdo->prepare("
                        INSERT INTO handyman_reviews 
                        (handyman_id, homeowner_id, booking_id, job_id, rating, title, review, recommend, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$handyman_id, $user_id, $booking_id, $job_id, $rating, $title, $review, $recommend]);
                    
                    // Update handyman's average rating
                    $stmt = $pdo->prepare("
                        UPDATE handyman_profiles 
                        SET rating_avg = (
                            SELECT AVG(rating) 
                            FROM handyman_reviews 
                            WHERE handyman_id = ?
                        ),
                        total_reviews = (
                            SELECT COUNT(*) 
                            FROM handyman_reviews 
                            WHERE handyman_id = ?
                        ),
                        updated_at = NOW()
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$handyman_id, $handyman_id, $handyman_id]);
                    
                    $success_message = 'Review submitted successfully!';
                    
                    // Clear parameters
                    $handyman_id = null;
                    $booking_id = null;
                    $job_id = null;
                }
            } catch (PDOException $e) {
                error_log("Error submitting review: " . $e->getMessage());
                $error_message = 'Failed to submit review';
            }
        } else {
            $error_message = implode('<br>', $errors);
        }
    }
    
    if ($_POST['action'] === 'update_review') {
        $review_id = $_POST['review_id'] ?? 0;
        $rating = $_POST['rating'] ?? 0;
        $title = $_POST['title'] ?? '';
        $review = $_POST['review'] ?? '';
        $recommend = isset($_POST['recommend']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE handyman_reviews 
                SET rating = ?, title = ?, review = ?, recommend = ?, updated_at = NOW()
                WHERE id = ? AND homeowner_id = ?
            ");
            $stmt->execute([$rating, $title, $review, $recommend, $review_id, $user_id]);
            
            $success_message = 'Review updated successfully';
        } catch (PDOException $e) {
            $error_message = 'Failed to update review';
        }
    }
    
    if ($_POST['action'] === 'delete_review') {
        $review_id = $_POST['review_id'] ?? 0;
        
        try {
            // Get handyman_id before deleting
            $stmt = $pdo->prepare("SELECT handyman_id FROM handyman_reviews WHERE id = ? AND homeowner_id = ?");
            $stmt->execute([$review_id, $user_id]);
            $handyman_id = $stmt->fetchColumn();
            
            if ($handyman_id) {
                $stmt = $pdo->prepare("DELETE FROM handyman_reviews WHERE id = ? AND homeowner_id = ?");
                $stmt->execute([$review_id, $user_id]);
                
                // Update handyman's average rating
                $stmt = $pdo->prepare("
                    UPDATE handyman_profiles 
                    SET rating_avg = (
                        SELECT COALESCE(AVG(rating), 0) 
                        FROM handyman_reviews 
                        WHERE handyman_id = ?
                    ),
                    total_reviews = (
                        SELECT COUNT(*) 
                        FROM handyman_reviews 
                        WHERE handyman_id = ?
                    ),
                    updated_at = NOW()
                    WHERE user_id = ?
                ");
                $stmt->execute([$handyman_id, $handyman_id, $handyman_id]);
                
                $success_message = 'Review deleted successfully';
            }
        } catch (PDOException $e) {
            $error_message = 'Failed to delete review';
        }
    }
}

// Get completed bookings for review
try {
    global $pdo;
    
    // Get handyman info if specified
    if ($handyman_id) {
        $stmt = $pdo->prepare("
            SELECT u.id, u.first_name, u.last_name, u.avatar, hp.business_name
            FROM users u
            LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
            WHERE u.id = ? AND u.user_type = 'handyman'
        ");
        $stmt->execute([$handyman_id]);
        $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Get booking/job info if specified
    if ($booking_id) {
        $stmt = $pdo->prepare("
            SELECT b.*, j.title as job_title, j.description as job_description,
                   u.first_name, u.last_name, u.avatar, hp.business_name
            FROM bookings b
            JOIN users u ON b.handyman_id = u.id
            LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
            LEFT JOIN jobs j ON b.job_id = j.id
            WHERE b.id = ? AND b.homeowner_id = ? AND b.status = 'completed'
        ");
        $stmt->execute([$booking_id, $user_id]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($booking) {
            $handyman = [
                'id' => $booking['handyman_id'],
                'first_name' => $booking['first_name'],
                'last_name' => $booking['last_name'],
                'avatar' => $booking['avatar'],
                'business_name' => $booking['business_name']
            ];
        }
    }
    
    if ($job_id) {
        $stmt = $pdo->prepare("
            SELECT j.*, u.id as handyman_id, u.first_name, u.last_name, u.avatar, hp.business_name
            FROM jobs j
            JOIN users u ON j.handyman_id = u.id
            LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
            WHERE j.id = ? AND j.homeowner_id = ? AND j.status = 'completed'
        ");
        $stmt->execute([$job_id, $user_id]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($job) {
            $handyman = [
                'id' => $job['handyman_id'],
                'first_name' => $job['first_name'],
                'last_name' => $job['last_name'],
                'avatar' => $job['avatar'],
                'business_name' => $job['business_name']
            ];
        }
    }
    
    // Get all reviews by this homeowner
    $stmt = $pdo->prepare("
        SELECT 
            r.*,
            u.id as handyman_id,
            u.first_name,
            u.last_name,
            u.avatar,
            hp.business_name,
            j.title as job_title
        FROM handyman_reviews r
        JOIN users u ON r.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON r.handyman_id = hp.user_id
        LEFT JOIN jobs j ON r.job_id = j.id
        WHERE r.homeowner_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $my_reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get pending reviews (completed bookings without reviews)
    $stmt = $pdo->prepare("
        SELECT 
            b.id as booking_id,
            j.id as job_id,
            j.title as job_title,
            u.id as handyman_id,
            u.first_name,
            u.last_name,
            u.avatar,
            hp.business_name,
            b.completed_at,
            j.completed_at as job_completed_at
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.homeowner_id = ? 
        AND b.status = 'completed'
        AND NOT EXISTS (
            SELECT 1 FROM handyman_reviews r 
            WHERE r.booking_id = b.id OR (r.job_id = j.id AND j.id IS NOT NULL)
        )
        ORDER BY b.completed_at DESC
    ");
    $stmt->execute([$user_id]);
    $pending_reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get review statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_reviews,
            AVG(rating) as avg_rating,
            SUM(CASE WHEN recommend = 1 THEN 1 ELSE 0 END) as recommended,
            SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
            SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
            SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
            SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
            SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
        FROM handyman_reviews
        WHERE homeowner_id = ?
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error loading reviews: " . $e->getMessage());
    $my_reviews = [];
    $pending_reviews = [];
    $stats = [];
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.reviews-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.page-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    text-align: center;
}

.stat-value {
    font-size: 2.5rem;
    font-weight: 700;
    color: #667eea;
    line-height: 1;
    margin-bottom: 5px;
}

.stat-label {
    color: #718096;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.rating-distribution {
    margin-top: 20px;
}

.rating-bar {
    display: flex;
    align-items: center;
    margin-bottom: 8px;
}

.rating-label {
    width: 60px;
    font-size: 0.9rem;
}

.rating-progress {
    flex: 1;
    height: 8px;
    background: #e2e8f0;
    border-radius: 4px;
    margin: 0 10px;
    overflow: hidden;
}

.rating-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #667eea, #764ba2);
    border-radius: 4px;
}

.rating-count {
    width: 40px;
    font-size: 0.9rem;
    color: #718096;
}

.pending-card {
    background: linear-gradient(135deg, #f6ad55 0%, #ed8936 100%);
    border-radius: 20px;
    padding: 25px;
    color: white;
    margin-bottom: 30px;
}

.pending-title {
    font-size: 1.3rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.pending-subtitle {
    opacity: 0.9;
    margin-bottom: 20px;
}

.pending-item {
    background: rgba(255,255,255,0.1);
    backdrop-filter: blur(10px);
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.pending-item:last-child {
    margin-bottom: 0;
}

.pending-item-avatar {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    object-fit: cover;
    margin-right: 15px;
}

.review-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    border: 1px solid #e2e8f0;
    transition: all 0.3s;
}

.review-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.1);
    border-color: #667eea;
}

.review-header {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e2e8f0;
}

.review-avatar {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    object-fit: cover;
    margin-right: 15px;
}

.review-info h5 {
    font-weight: 700;
    margin-bottom: 3px;
}

.review-meta {
    font-size: 0.85rem;
    color: #718096;
}

.review-rating {
    color: #f6ad55;
    font-size: 1.1rem;
    margin-bottom: 10px;
}

.review-title {
    font-size: 1.2rem;
    font-weight: 600;
    margin-bottom: 10px;
}

.review-content {
    color: #4a5568;
    line-height: 1.6;
    margin-bottom: 15px;
}

.review-recommend {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    margin-bottom: 15px;
}

.recommend-yes {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.recommend-no {
    background: rgba(245,101,101,0.1);
    color: #f56565;
}

.review-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    padding-top: 15px;
    border-top: 1px solid #e2e8f0;
}

.review-form {
    background: white;
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.rating-selector {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.rating-star {
    font-size: 2rem;
    color: #cbd5e0;
    cursor: pointer;
    transition: all 0.3s;
}

.rating-star:hover,
.rating-star.active {
    color: #f6ad55;
    transform: scale(1.1);
}

.form-label {
    font-weight: 600;
    color: #4a5568;
    margin-bottom: 8px;
}

.form-control {
    border-radius: 12px;
    border: 2px solid #e2e8f0;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus {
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
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.btn-outline-primary {
    border: 2px solid #667eea;
    color: #667eea;
    border-radius: 12px;
    padding: 8px 20px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-outline-primary:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-color: transparent;
    color: white;
}

.btn-outline-danger {
    border: 2px solid #f56565;
    color: #f56565;
    border-radius: 12px;
    padding: 8px 20px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-outline-danger:hover {
    background: #f56565;
    color: white;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 20px;
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 10px;
}

.empty-state p {
    color: #718096;
    margin-bottom: 30px;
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

<div class="reviews-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-star me-3"></i>
                    My Reviews
                </h1>
                <p class="lead mb-0">
                    Share your experience and help others make informed decisions
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('dashboard/homeowner/bookings.php?status=completed'); ?>" class="btn btn-light btn-lg rounded-pill px-4">
                    <i class="fas fa-check-circle me-2"></i>Completed Jobs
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

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-value"><?php echo $stats['total_reviews'] ?? 0; ?></div>
            <div class="stat-label">Total Reviews</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></div>
            <div class="stat-label">Average Rating</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?php echo $stats['recommended'] ?? 0; ?></div>
            <div class="stat-label">Recommended</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?php echo count($pending_reviews); ?></div>
            <div class="stat-label">Pending Reviews</div>
        </div>
    </div>

    <!-- Rating Distribution -->
    <?php if (($stats['total_reviews'] ?? 0) > 0): ?>
        <div class="review-card">
            <h5 class="mb-3">Rating Distribution</h5>
            <div class="rating-distribution">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <?php 
                    $count = $stats[$i . '_star'] ?? 0;
                    $percentage = $stats['total_reviews'] > 0 ? ($count / $stats['total_reviews'] * 100) : 0;
                    ?>
                    <div class="rating-bar">
                        <span class="rating-label"><?php echo $i; ?> star</span>
                        <div class="rating-progress">
                            <div class="rating-progress-fill" style="width: <?php echo $percentage; ?>%"></div>
                        </div>
                        <span class="rating-count"><?php echo $count; ?></span>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Pending Reviews -->
    <?php if (!empty($pending_reviews)): ?>
        <div class="pending-card">
            <h5 class="pending-title">
                <i class="fas fa-clock me-2"></i>
                Pending Reviews (<?php echo count($pending_reviews); ?>)
            </h5>
            <p class="pending-subtitle">Share your feedback for these completed jobs</p>
            
            <?php foreach ($pending_reviews as $pending): ?>
                <div class="pending-item">
                    <div class="d-flex align-items-center">
                        <img src="<?php echo getFileUrl($pending['avatar'] ?? 'default-avatar.png'); ?>" 
                             alt="" class="pending-item-avatar">
                        <div>
                            <strong><?php echo htmlspecialchars($pending['first_name'] . ' ' . $pending['last_name']); ?></strong>
                            <?php if (!empty($pending['business_name'])): ?>
                                <br><small><?php echo htmlspecialchars($pending['business_name']); ?></small>
                            <?php endif; ?>
                            <?php if (!empty($pending['job_title'])): ?>
                                <br><small class="text-white-50">Job: <?php echo htmlspecialchars($pending['job_title']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a href="<?php echo url('dashboard/homeowner/reviews.php?handyman=' . $pending['handyman_id'] . '&booking=' . $pending['booking_id']); ?>" 
                       class="btn btn-light">
                        <i class="fas fa-star me-2"></i>Write Review
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Write Review Form -->
    <?php if ($handyman_id && isset($handyman)): ?>
        <div class="review-form">
            <h4 class="mb-4">
                <i class="fas fa-pen me-2" style="color: #667eea;"></i>
                Write a Review for <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
            </h4>
            
            <?php if (!empty($handyman['business_name'])): ?>
                <p class="text-muted mb-4"><?php echo htmlspecialchars($handyman['business_name']); ?></p>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="action" value="submit_review">
                <input type="hidden" name="handyman_id" value="<?php echo $handyman_id; ?>">
                <input type="hidden" name="booking_id" value="<?php echo $booking_id; ?>">
                <input type="hidden" name="job_id" value="<?php echo $job_id; ?>">
                
                <div class="mb-4">
                    <label class="form-label">Rating <span class="text-danger">*</span></label>
                    <div class="rating-selector" id="ratingSelector">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star rating-star" data-rating="<?php echo $i; ?>"></i>
                        <?php endfor; ?>
                    </div>
                    <input type="hidden" name="rating" id="ratingValue" required>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Review Title</label>
                    <input type="text" class="form-control" name="title" 
                           placeholder="Summarize your experience">
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Your Review <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="review" rows="5" required
                              placeholder="Share your experience working with this handyman..."></textarea>
                </div>
                
                <div class="mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="recommend" id="recommend" checked>
                        <label class="form-check-label" for="recommend">
                            I would recommend this handyman to others
                        </label>
                    </div>
                </div>
                
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-2"></i>Submit Review
                    </button>
                    <a href="<?php echo url('dashboard/homeowner/reviews.php'); ?>" class="btn btn-outline-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- My Reviews List -->
    <?php if (empty($my_reviews)): ?>
        <div class="empty-state">
            <i class="fas fa-star-half-alt"></i>
            <h3>No Reviews Yet</h3>
            <p>You haven't written any reviews. Share your feedback after completing jobs.</p>
            <?php if (!empty($pending_reviews)): ?>
                <a href="#pending" class="btn btn-primary btn-lg rounded-pill px-5">
                    Write Your First Review
                </a>
            <?php else: ?>
                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary btn-lg rounded-pill px-5">
                    Find Handymen
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <h4 class="mb-4">Your Reviews (<?php echo count($my_reviews); ?>)</h4>
        
        <?php foreach ($my_reviews as $review): ?>
            <div class="review-card" id="review-<?php echo $review['id']; ?>">
                <div class="review-header">
                    <img src="<?php echo getFileUrl($review['avatar'] ?? 'default-avatar.png'); ?>" 
                         alt="" class="review-avatar">
                    <div class="review-info">
                        <h5><?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?></h5>
                        <?php if (!empty($review['business_name'])): ?>
                            <div class="review-meta"><?php echo htmlspecialchars($review['business_name']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($review['job_title'])): ?>
                            <div class="review-meta">Job: <?php echo htmlspecialchars($review['job_title']); ?></div>
                        <?php endif; ?>
                        <div class="review-meta">
                            Reviewed on <?php echo date('M d, Y', strtotime($review['created_at'])); ?>
                        </div>
                    </div>
                </div>
                
                <div class="review-rating">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <i class="fas fa-star <?php echo $i <= $review['rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                    <?php endfor; ?>
                </div>
                
                <?php if (!empty($review['title'])): ?>
                    <h5 class="review-title"><?php echo htmlspecialchars($review['title']); ?></h5>
                <?php endif; ?>
                
                <div class="review-content">
                    <?php echo nl2br(htmlspecialchars($review['review'])); ?>
                </div>
                
                <div class="review-recommend <?php echo $review['recommend'] ? 'recommend-yes' : 'recommend-no'; ?>">
                    <i class="fas fa-<?php echo $review['recommend'] ? 'thumbs-up' : 'thumbs-down'; ?> me-2"></i>
                    <?php echo $review['recommend'] ? 'Recommended' : 'Not Recommended'; ?>
                </div>
                
                <div class="review-actions">
                    <button class="btn-outline-primary btn-sm" onclick="editReview(<?php echo $review['id']; ?>)">
                        <i class="fas fa-edit me-2"></i>Edit
                    </button>
                    <button class="btn-outline-danger btn-sm" onclick="deleteReview(<?php echo $review['id']; ?>)">
                        <i class="fas fa-trash-alt me-2"></i>Delete
                    </button>
                    <a href="<?php echo url('public/handyman-profile.php?id=' . $review['handyman_id']); ?>" 
                       class="btn-outline-primary btn-sm">
                        <i class="fas fa-external-link-alt me-2"></i>View Profile
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Edit Review Modal -->
<div class="modal fade" id="editReviewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="editReviewForm">
                <input type="hidden" name="action" value="update_review">
                <input type="hidden" name="review_id" id="edit_review_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Review</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Rating</label>
                        <div class="rating-selector" id="editRatingSelector">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star rating-star" data-rating="<?php echo $i; ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="rating" id="edit_rating" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Review Title</label>
                        <input type="text" class="form-control" name="title" id="edit_title">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Your Review</label>
                        <textarea class="form-control" name="review" id="edit_review" rows="5" required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="recommend" id="edit_recommend">
                            <label class="form-check-label" for="edit_recommend">
                                I would recommend this handyman to others
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Review Modal -->
<div class="modal fade" id="deleteReviewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="delete_review">
                <input type="hidden" name="review_id" id="delete_review_id">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Delete Review</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this review?</p>
                    <p class="text-muted">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Rating selector for new review
    $('.rating-star').on('click', function() {
        var rating = $(this).data('rating');
        $('#ratingValue').val(rating);
        
        $(this).parent().find('.rating-star').removeClass('active');
        $(this).parent().find('.rating-star').each(function(index) {
            if (index < rating) {
                $(this).addClass('active');
            }
        });
    });
    
    // Rating selector for edit modal
    $('#editRatingSelector .rating-star').on('click', function() {
        var rating = $(this).data('rating');
        $('#edit_rating').val(rating);
        
        $('#editRatingSelector .rating-star').removeClass('active');
        $('#editRatingSelector .rating-star').each(function(index) {
            if (index < rating) {
                $(this).addClass('active');
            }
        });
    });
});

function editReview(reviewId) {
    // In a real application, you would fetch the review data via AJAX
    // For demo purposes, we'll simulate with sample data
    $('#edit_review_id').val(reviewId);
    $('#edit_title').val('Sample Review Title');
    $('#edit_review').val('This is a sample review text that would be loaded from the database.');
    $('#edit_rating').val(5);
    $('#edit_recommend').prop('checked', true);
    
    // Set rating stars
    $('#editRatingSelector .rating-star').removeClass('active');
    $('#editRatingSelector .rating-star').each(function(index) {
        if (index < 5) {
            $(this).addClass('active');
        }
    });
    
    new bootstrap.Modal(document.getElementById('editReviewModal')).show();
}

function deleteReview(reviewId) {
    $('#delete_review_id').val(reviewId);
    new bootstrap.Modal(document.getElementById('deleteReviewModal')).show();
}
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>