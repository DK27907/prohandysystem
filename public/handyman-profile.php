<?php
/**
 * HANDYMAN PROFILE PAGE
 * Public view of handyman profile for homeowners
 */

ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Define page title
define('PAGE_TITLE', 'Handyman Profile');

// Required includes
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/homeowner_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';
require_once __DIR__ . '/../includes/functions/avatar_functions.php';

// Check login
requireLogin();

// Get handyman ID
$handyman_id = $_GET['id'] ?? 0;
if (!$handyman_id) {
    header('Location: ' . url('public/search.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$is_homeowner = ($_SESSION['user_type'] ?? '') === 'homeowner';

// Get handyman data
try {
    global $pdo;
    
    // Get handyman profile with payment details
    $stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.first_name,
            u.last_name,
            u.avatar,
            u.email,
            u.phone,
            u.location,
            u.created_at,
            hp.business_name,
            hp.bio,
            hp.years_experience,
            hp.hourly_rate,
            hp.rating_avg,
            hp.jobs_completed,
            hp.verification_status,
            hp.insurance_info,
            hp.license_number,
            hp.mpesa_number,
            hp.accept_mpesa,
            hp.bank_name,
            hp.account_number,
            hp.account_name,
            hp.paypal_email,
            (SELECT COUNT(*) FROM handyman_availability WHERE handyman_id = u.id AND is_available = 1) as has_availability
        FROM users u
        LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
        WHERE u.id = ? AND u.user_type = 'handyman' AND u.account_status = 'active'
    ");
    $stmt->execute([$handyman_id]);
    $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$handyman) {
        header('Location: ' . url('public/search.php'));
        exit();
    }
    
    // Get skills
    $stmt = $pdo->prepare("
        SELECT s.id, s.name, s.category
        FROM handyman_skills hs
        JOIN skills s ON hs.skill_id = s.id
        WHERE hs.handyman_id = ?
        ORDER BY s.name
    ");
    $stmt->execute([$handyman_id]);
    $skills = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get portfolio
    $stmt = $pdo->prepare("
        SELECT * FROM handyman_portfolio
        WHERE user_id = ? AND status = 'active'
        ORDER BY created_at DESC
    ");
    $stmt->execute([$handyman_id]);
    $portfolio = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get reviews
    $stmt = $pdo->prepare("
        SELECT 
            r.*,
            u.first_name as reviewer_first_name,
            u.last_name as reviewer_last_name,
            u.avatar as reviewer_avatar,
            j.title as job_title
        FROM handyman_reviews r
        JOIN users u ON r.homeowner_id = u.id
        LEFT JOIN jobs j ON r.job_id = j.id
        WHERE r.handyman_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$handyman_id]);
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get availability
    $stmt = $pdo->prepare("
        SELECT * FROM handyman_availability
        WHERE handyman_id = ? AND is_available = 1
        ORDER BY day_of_week
    ");
    $stmt->execute([$handyman_id]);
    $availability = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check if favorite
    $is_favorite = false;
    if ($is_homeowner) {
        $stmt = $pdo->prepare("SELECT id FROM favorite_handymen WHERE homeowner_id = ? AND handyman_id = ?");
        $stmt->execute([$user_id, $handyman_id]);
        $is_favorite = $stmt->fetch() ? true : false;
    }
    
    // Increment profile views
    $stmt = $pdo->prepare("UPDATE handyman_profiles SET profile_views = profile_views + 1 WHERE user_id = ?");
    $stmt->execute([$handyman_id]);
    
} catch (PDOException $e) {
    error_log("Error loading handyman profile: " . $e->getMessage());
    header('Location: ' . url('public/search.php'));
    exit();
}

// Handle add to favorite
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_favorite' && $is_homeowner) {
        $result = addToFavorites($user_id, $handyman_id);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            $is_favorite = true;
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        header('Location: ' . url('public/handyman-profile.php?id=' . $handyman_id));
        exit();
    }
    
    if ($_POST['action'] === 'remove_favorite' && $is_homeowner) {
        if (removeFromFavorites($user_id, $handyman_id)) {
            $_SESSION['success_message'] = 'Removed from favorites';
            $is_favorite = false;
        } else {
            $_SESSION['error_message'] = 'Failed to remove from favorites';
        }
        header('Location: ' . url('public/handyman-profile.php?id=' . $handyman_id));
        exit();
    }
}

// Helper function to format phone display
function formatPhoneDisplay($phone) {
    if (empty($phone)) return '';
    $formatted = preg_replace('/[^0-9]/', '', $phone);
    if (substr($formatted, 0, 3) === '254') {
        return '0' . substr($formatted, 3);
    }
    return $formatted;
}

// Helper function to generate avatar URL with proper path
function getHandymanAvatarUrl($avatar, $first_name, $last_name, $size = 200) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return 'http://localhost/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    return getInitialsAvatar($first_name, $last_name, $size);
}

// Include header
require_once __DIR__ . '/../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --success: #48bb78;
    --danger: #f56565;
    --warning: #ed8936;
    --info: #4299e1;
    --dark: #2d3748;
    --light: #f7fafc;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --mpesa: #4CAF50;
    --mpesa-light: rgba(76, 175, 80, 0.1);
    --paypal: #003087;
    --paypal-light: rgba(0, 48, 135, 0.1);
    --bank: #2c3e50;
    --bank-light: rgba(44, 62, 80, 0.1);
}

body {
    background: var(--gradient);
    min-height: 100vh;
}

.profile-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.profile-header {
    background: white;
    border-radius: 30px;
    padding: 40px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    position: relative;
    overflow: hidden;
}

.profile-header::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 300px;
    height: 300px;
    background: var(--gradient);
    opacity: 0.1;
    border-radius: 50%;
    transform: translate(100px, -100px);
}

.profile-avatar {
    width: 200px;
    height: 200px;
    border-radius: 30px;
    object-fit: cover;
    border: 5px solid white;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    background: var(--light);
    transition: opacity 0.3s ease;
}

.profile-avatar.loading {
    opacity: 0.5;
}

/* Style for initials avatars */
.profile-avatar[src*="data:image/svg+xml"] {
    object-fit: contain;
    background: transparent;
    padding: 20px;
}

.verified-badge-large {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
    padding: 8px 20px;
    border-radius: 50px;
    font-weight: 600;
    display: inline-block;
}

.skill-tag {
    display: inline-block;
    padding: 8px 20px;
    background: rgba(102,126,234,0.1);
    color: var(--primary);
    border-radius: 50px;
    margin: 0 5px 10px 0;
    font-weight: 500;
    transition: all 0.3s ease;
}

.skill-tag:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
}

.portfolio-item {
    border-radius: 15px;
    overflow: hidden;
    position: relative;
    cursor: pointer;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    transition: all 0.3s;
}

.portfolio-item:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.3);
}

.portfolio-item img {
    width: 100%;
    height: 200px;
    object-fit: cover;
}

.portfolio-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(0,0,0,0.7);
    color: white;
    padding: 10px;
    transform: translateY(100%);
    transition: transform 0.3s;
}

.portfolio-item:hover .portfolio-overlay {
    transform: translateY(0);
}

.review-item {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
}

.review-item:last-child {
    border-bottom: none;
}

.review-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    background: var(--light);
    transition: opacity 0.3s ease;
}

.review-avatar.loading {
    opacity: 0.5;
}

/* Style for initials avatars in reviews */
.review-avatar[src*="data:image/svg+xml"] {
    object-fit: contain;
    background: transparent;
    padding: 5px;
}

.rating-stars {
    color: #f6ad55;
}

.availability-item {
    padding: 10px;
    background: var(--light);
    border-radius: 10px;
    margin-bottom: 10px;
    border-left: 3px solid var(--primary);
}

.stat-card {
    background: var(--light);
    border-radius: 15px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.2);
}

.stat-value {
    font-size: 2rem;
    font-weight: 700;
    color: var(--primary);
}

.stat-label {
    color: #718096;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.favorite-btn {
    position: absolute;
    top: 20px;
    right: 20px;
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: white;
    border: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    color: #cbd5e0;
    font-size: 1.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
    z-index: 10;
}

.favorite-btn.active {
    background: #f56565;
    color: white;
}

.favorite-btn:hover {
    transform: scale(1.1);
    box-shadow: 0 10px 25px rgba(245,101,101,0.3);
}

/* Payment Method Cards */
.payment-section {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
}

.payment-method {
    display: flex;
    align-items: center;
    padding: 15px;
    border-radius: 12px;
    margin-bottom: 10px;
    border: 2px solid #e2e8f0;
    transition: all 0.3s ease;
}

.payment-method:hover {
    border-color: var(--primary);
    transform: translateX(5px);
}

.payment-method.mpesa {
    border-left: 4px solid var(--mpesa);
}

.payment-method.mpesa .payment-icon {
    background: var(--mpesa-light);
    color: var(--mpesa);
}

.payment-method.paypal {
    border-left: 4px solid var(--paypal);
}

.payment-method.paypal .payment-icon {
    background: var(--paypal-light);
    color: var(--paypal);
}

.payment-method.bank {
    border-left: 4px solid var(--bank);
}

.payment-method.bank .payment-icon {
    background: var(--bank-light);
    color: var(--bank);
}

.payment-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 15px;
}

.payment-details {
    flex: 1;
}

.payment-details h6 {
    margin: 0;
    font-weight: 600;
    color: var(--dark);
}

.payment-details p {
    margin: 5px 0 0;
    font-size: 0.9rem;
    color: #718096;
}

.payment-badge {
    padding: 5px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
    background: var(--success);
    color: white;
    margin-left: 10px;
}

/* M-PESA specific styling */
.mpesa-number {
    font-family: monospace;
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--mpesa);
    background: var(--mpesa-light);
    padding: 5px 10px;
    border-radius: 8px;
    display: inline-block;
}

/* Action Buttons */
.btn-book {
    background: var(--gradient);
    color: white;
    border: none;
    padding: 15px 30px;
    border-radius: 15px;
    font-weight: 600;
    font-size: 1.1rem;
    transition: all 0.3s ease;
    width: 100%;
    text-align: center;
    display: inline-block;
    text-decoration: none;
}

.btn-book:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.3);
    color: white;
}

.btn-message {
    background: white;
    color: var(--primary);
    border: 2px solid var(--primary);
    padding: 15px 30px;
    border-radius: 15px;
    font-weight: 600;
    font-size: 1.1rem;
    transition: all 0.3s ease;
    width: 100%;
    text-align: center;
    display: inline-block;
    text-decoration: none;
}

.btn-message:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-3px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.2);
}

/* Availability Badge */
.availability-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.9rem;
    font-weight: 600;
}

.availability-badge.available {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.availability-badge.unavailable {
    background: rgba(245,101,101,0.1);
    color: #f56565;
}
</style>

<div class="profile-wrapper">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Profile Header -->
    <div class="profile-header">
        <?php if ($is_homeowner): ?>
            <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="<?php echo $is_favorite ? 'remove_favorite' : 'add_favorite'; ?>">
                <button type="submit" class="favorite-btn <?php echo $is_favorite ? 'active' : ''; ?>">
                    <i class="<?php echo $is_favorite ? 'fas' : 'far'; ?> fa-heart"></i>
                </button>
            </form>
        <?php endif; ?>
        
        <div class="row align-items-center">
            <div class="col-md-3 text-center">
                <?php
                // Generate handyman avatar URL using the helper function
                $handyman_avatar_url = getHandymanAvatarUrl(
                    $handyman['avatar'] ?? null,
                    $handyman['first_name'] ?? '',
                    $handyman['last_name'] ?? '',
                    200
                );
                ?>
                <img src="<?php echo $handyman_avatar_url; ?>" 
                     alt="<?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>" 
                     class="profile-avatar" 
                     id="profileAvatar"
                     onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($handyman['first_name'] ?? '', $handyman['last_name'] ?? '', 200); ?>'"
                     loading="lazy">
            </div>
            <div class="col-md-6">
                <h1 class="display-4 fw-bold mb-2">
                    <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
                </h1>
                
                <?php if (!empty($handyman['business_name'])): ?>
                    <h4 class="text-primary mb-3">
                        <i class="fas fa-store me-2"></i>
                        <?php echo htmlspecialchars($handyman['business_name']); ?>
                    </h4>
                <?php endif; ?>
                
                <div class="d-flex flex-wrap gap-3 mb-3">
                    <span class="text-muted">
                        <i class="fas fa-map-marker-alt me-2 text-primary"></i>
                        <?php echo htmlspecialchars($handyman['location'] ?? 'Location not set'); ?>
                    </span>
                    <span class="text-muted">
                        <i class="fas fa-calendar-alt me-2 text-primary"></i>
                        Member since <?php echo date('M Y', strtotime($handyman['created_at'])); ?>
                    </span>
                    <span class="availability-badge <?php echo ($handyman['has_availability'] ?? 0) > 0 ? 'available' : 'unavailable'; ?>">
                        <i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i>
                        <?php echo ($handyman['has_availability'] ?? 0) > 0 ? 'Available' : 'Availability Not Set'; ?>
                    </span>
                </div>
                
                <div class="d-flex flex-wrap gap-3 mb-3 align-items-center">
                    <div class="rating-stars">
                        <?php 
                        $rating = round($handyman['rating_avg'] ?? 0);
                        for ($i = 1; $i <= 5; $i++): ?>
                            <i class="<?php echo $i <= $rating ? 'fas' : 'far'; ?> fa-star"></i>
                        <?php endfor; ?>
                        <span class="ms-2 fw-bold">(<?php echo count($reviews); ?> reviews)</span>
                    </div>
                    
                    <?php if ($handyman['verification_status'] === 'verified'): ?>
                        <span class="verified-badge-large">
                            <i class="fas fa-check-circle me-2"></i>Verified Professional
                        </span>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($handyman['bio'])): ?>
                    <p class="lead"><?php echo nl2br(htmlspecialchars($handyman['bio'])); ?></p>
                <?php endif; ?>
            </div>
            <div class="col-md-3">
                <div class="stat-card mb-3">
                    <div class="stat-value">KES <?php echo number_format($handyman['hourly_rate'] ?? 0, 2); ?></div>
                    <div class="stat-label">Hourly Rate</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $handyman['jobs_completed'] ?? 0; ?></div>
                    <div class="stat-label">Jobs Completed</div>
                </div>
                <div class="stat-card mt-3">
                    <div class="stat-value"><?php echo $handyman['years_experience'] ?? 0; ?></div>
                    <div class="stat-label">Years Experience</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Left Column - Main Content -->
        <div class="col-lg-8">
            <!-- Skills -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-tools text-primary me-2"></i>
                        Skills & Expertise
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($skills)): ?>
                        <p class="text-muted">No skills listed yet.</p>
                    <?php else: ?>
                        <?php foreach ($skills as $skill): ?>
                            <span class="skill-tag">
                                <i class="fas fa-check-circle me-1"></i>
                                <?php echo htmlspecialchars($skill['name']); ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Portfolio -->
            <?php if (!empty($portfolio)): ?>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white border-0 py-3">
                        <h5 class="mb-0">
                            <i class="fas fa-images text-primary me-2"></i>
                            Portfolio
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($portfolio as $item): ?>
                                <div class="col-md-4">
                                    <div class="portfolio-item" data-bs-toggle="modal" data-bs-target="#portfolioModal<?php echo $item['id']; ?>">
                                        <img src="<?php echo url('uploads/portfolio/' . $item['image_path']); ?>" 
                                             alt="<?php echo htmlspecialchars($item['title']); ?>"
                                             loading="lazy">
                                        <div class="portfolio-overlay">
                                            <h6 class="mb-0"><?php echo htmlspecialchars($item['title']); ?></h6>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Portfolio Modal -->
                                <div class="modal fade" id="portfolioModal<?php echo $item['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title"><?php echo htmlspecialchars($item['title']); ?></h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <img src="<?php echo url('uploads/portfolio/' . $item['image_path']); ?>" 
                                                     alt="<?php echo htmlspecialchars($item['title']); ?>" 
                                                     class="img-fluid rounded mb-3"
                                                     loading="lazy">
                                                <p><?php echo nl2br(htmlspecialchars($item['description'] ?? '')); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Reviews -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-star text-warning me-2"></i>
                        Reviews (<?php echo count($reviews); ?>)
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($reviews)): ?>
                        <p class="text-muted">No reviews yet.</p>
                    <?php else: ?>
                        <?php foreach ($reviews as $review): ?>
                            <div class="review-item">
                                <div class="d-flex mb-3">
                                    <?php
                                    $reviewer_avatar_url = getHandymanAvatarUrl(
                                        $review['reviewer_avatar'] ?? null,
                                        $review['reviewer_first_name'] ?? '',
                                        $review['reviewer_last_name'] ?? '',
                                        50
                                    );
                                    ?>
                                    <img src="<?php echo $reviewer_avatar_url; ?>" 
                                         alt="<?php echo htmlspecialchars($review['reviewer_first_name'] . ' ' . $review['reviewer_last_name']); ?>" 
                                         class="review-avatar me-3"
                                         onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($review['reviewer_first_name'] ?? '', $review['reviewer_last_name'] ?? '', 50); ?>'"
                                         loading="lazy">
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1">
                                                    <?php echo htmlspecialchars($review['reviewer_first_name'] . ' ' . $review['reviewer_last_name']); ?>
                                                </h6>
                                                <div class="rating-stars mb-2">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="<?php echo $i <= $review['rating'] ? 'fas' : 'far'; ?> fa-star"></i>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                            <small class="text-muted">
                                                <i class="far fa-clock me-1"></i>
                                                <?php echo date('M d, Y', strtotime($review['created_at'])); ?>
                                            </small>
                                        </div>
                                        <p><?php echo nl2br(htmlspecialchars($review['comment'])); ?></p>
                                        <?php if (!empty($review['job_title'])): ?>
                                            <small class="text-primary">
                                                <i class="fas fa-briefcase me-1"></i>
                                                Job: <?php echo htmlspecialchars($review['job_title']); ?>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column - Sidebar -->
        <div class="col-lg-4">
            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <?php if ($is_homeowner): ?>
                        <a href="<?php echo url('public/book-handyman.php?id=' . $handyman_id); ?>" 
                           class="btn-book mb-3">
                            <i class="fas fa-calendar-check me-2"></i>
                            Book This Handyman
                        </a>
                        
                        <a href="<?php echo url('dashboard/homeowner/messages.php?new=' . $handyman_id); ?>" 
                           class="btn-message mb-3">
                            <i class="fas fa-envelope me-2"></i>
                            Send Message
                        </a>
                        
                        <a href="<?php echo url('public/post-job.php?handyman=' . $handyman_id); ?>" 
                           class="btn btn-outline-secondary w-100 py-3 rounded-3">
                            <i class="fas fa-briefcase me-2"></i>
                            Post a Job for Them
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment Methods -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-credit-card text-primary me-2"></i>
                        Payment Methods
                    </h5>
                </div>
                <div class="card-body">
                    <!-- M-PESA -->
                    <?php if (!empty($handyman['mpesa_number']) && $handyman['accept_mpesa'] == 1): ?>
                        <div class="payment-method mpesa">
                            <div class="payment-icon">
                                <i class="fas fa-mobile-alt"></i>
                            </div>
                            <div class="payment-details">
                                <h6>M-PESA</h6>
                                <p class="mpesa-number">
                                    <?php echo formatPhoneDisplay($handyman['mpesa_number']); ?>
                                </p>
                            </div>
                            <span class="payment-badge">Active</span>
                        </div>
                    <?php endif; ?>

                    <!-- Bank Transfer -->
                    <?php if (!empty($handyman['bank_name']) && !empty($handyman['account_number'])): ?>
                        <div class="payment-method bank">
                            <div class="payment-icon">
                                <i class="fas fa-university"></i>
                            </div>
                            <div class="payment-details">
                                <h6>Bank Transfer</h6>
                                <p>
                                    <strong><?php echo htmlspecialchars($handyman['bank_name']); ?></strong><br>
                                    <?php echo htmlspecialchars($handyman['account_name'] ?: 'Account'); ?>: 
                                    <?php echo '****' . substr($handyman['account_number'], -4); ?>
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- PayPal -->
                    <?php if (!empty($handyman['paypal_email'])): ?>
                        <div class="payment-method paypal">
                            <div class="payment-icon">
                                <i class="fab fa-paypal"></i>
                            </div>
                            <div class="payment-details">
                                <h6>PayPal</h6>
                                <p><?php echo htmlspecialchars($handyman['paypal_email']); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- No payment methods -->
                    <?php if (empty($handyman['mpesa_number']) && empty($handyman['bank_name']) && empty($handyman['paypal_email'])): ?>
                        <p class="text-muted text-center mb-0">
                            <i class="fas fa-info-circle me-2"></i>
                            Payment methods not set up yet
                        </p>
                    <?php endif; ?>
                    
                    <!-- Payment Info Note -->
                    <?php if (!empty($handyman['mpesa_number'])): ?>
                        <div class="alert alert-success mt-3 mb-0">
                            <i class="fas fa-shield-alt me-2"></i>
                            <small>Payments are held in escrow and released after you confirm job completion. Funds sent directly to handyman's M-PESA.</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Contact Info -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-address-card text-primary me-2"></i>
                        Contact Information
                    </h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <small class="text-muted d-block">Email</small>
                        <div class="d-flex align-items-center">
                            <i class="fas fa-envelope me-2 text-primary"></i>
                            <a href="mailto:<?php echo htmlspecialchars($handyman['email']); ?>" class="text-decoration-none">
                                <?php echo htmlspecialchars($handyman['email']); ?>
                            </a>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <small class="text-muted d-block">Phone</small>
                        <div class="d-flex align-items-center">
                            <i class="fas fa-phone me-2 text-primary"></i>
                            <a href="tel:<?php echo htmlspecialchars($handyman['phone']); ?>" class="text-decoration-none">
                                <?php echo htmlspecialchars($handyman['phone'] ?? 'Not provided'); ?>
                            </a>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <small class="text-muted d-block">Location</small>
                        <div class="d-flex align-items-center">
                            <i class="fas fa-map-marker-alt me-2 text-primary"></i>
                            <span><?php echo htmlspecialchars($handyman['location'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Availability -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-clock text-primary me-2"></i>
                        Weekly Availability
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($availability)): ?>
                        <p class="text-muted text-center mb-0">
                            <i class="fas fa-calendar-times me-2"></i>
                            No availability set
                        </p>
                    <?php else: ?>
                        <?php 
                        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                        foreach ($availability as $avail): ?>
                            <div class="availability-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-bold"><?php echo $days[$avail['day_of_week']]; ?></span>
                                    <span class="badge bg-primary">
                                        <?php echo date('g:i A', strtotime($avail['start_time'])); ?> - 
                                        <?php echo date('g:i A', strtotime($avail['end_time'])); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Credentials -->
            <?php if ($handyman['verification_status'] === 'verified' || !empty($handyman['license_number']) || !empty($handyman['insurance_info'])): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 py-3">
                        <h5 class="mb-0">
                            <i class="fas fa-certificate text-primary me-2"></i>
                            Credentials
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($handyman['license_number'])): ?>
                            <div class="mb-3">
                                <small class="text-muted d-block">License Number</small>
                                <span class="fw-bold"><?php echo htmlspecialchars($handyman['license_number']); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($handyman['insurance_info'])): ?>
                            <div class="mb-3">
                                <small class="text-muted d-block">Insurance</small>
                                <span class="fw-bold"><?php echo htmlspecialchars($handyman['insurance_info']); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($handyman['verification_status'] === 'verified'): ?>
                            <div class="mt-2">
                                <span class="badge bg-success p-3 w-100">
                                    <i class="fas fa-check-circle me-2"></i>
                                    Verified Professional
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Enable Bootstrap tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
    
    // Add loading state for images
    const images = document.querySelectorAll('img.profile-avatar, img.review-avatar');
    images.forEach(img => {
        img.addEventListener('load', function() {
            this.classList.remove('loading');
        });
        img.addEventListener('error', function() {
            this.classList.remove('loading');
        });
    });
});
</script>

<?php
require_once __DIR__ . '/../includes/components/footer.php';
ob_end_flush();
?>