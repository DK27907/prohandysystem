<?php
// dashboard/handyman/reviews.php
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Helper function to format time ago
function getTimeAgo($datetime) {
    if (empty($datetime)) return 'N/A';
    
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 2592000) {
        $weeks = floor($diff / 604800);
        return $weeks . ' week' . ($weeks > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 31536000) {
        $months = floor($diff / 2592000);
        return $months . ' month' . ($months > 1 ? 's' : '') . ' ago';
    } else {
        return date('M j, Y', $time);
    }
}

// Helper function for clean avatar URL
function getReviewAvatarUrl($avatar, $first_name, $last_name, $size = 60) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
}

define('PAGE_TITLE', 'My Reviews');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/upload_functions.php';
require_once '../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$filter_rating = $_GET['rating'] ?? 'all';
$sort_by = $_GET['sort'] ?? 'newest';

try {
    global $pdo;
    
    // Get handyman profile for stats
    $stmt = $pdo->prepare("
        SELECT rating_avg, total_ratings, jobs_completed
        FROM handyman_profiles
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get all reviews with pagination
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;
    
    $query = "
        SELECT 
            r.*,
            u.id as reviewer_id,
            u.first_name,
            u.last_name,
            CONCAT(u.first_name, ' ', u.last_name) as reviewer_name,
            u.avatar as reviewer_avatar,
            u.email as reviewer_email,
            j.title as job_title,
            j.id as job_id
        FROM handyman_reviews r
        JOIN users u ON r.homeowner_id = u.id
        LEFT JOIN jobs j ON r.job_id = j.id
        WHERE r.handyman_id = ?
    ";
    
    $count_query = "SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = ?";
    $params = [$user_id];
    
    // Apply rating filter
    if ($filter_rating !== 'all') {
        $query .= " AND r.rating = ?";
        $count_query .= " AND rating = ?";
        $params[] = $filter_rating;
    }
    
    // Apply sorting
    switch ($sort_by) {
        case 'highest':
            $query .= " ORDER BY r.rating DESC, r.created_at DESC";
            break;
        case 'lowest':
            $query .= " ORDER BY r.rating ASC, r.created_at DESC";
            break;
        case 'oldest':
            $query .= " ORDER BY r.created_at ASC";
            break;
        default: // newest
            $query .= " ORDER BY r.created_at DESC";
    }
    
    $query .= " LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    // Get total count
    $stmt = $pdo->prepare($count_query);
    if ($filter_rating !== 'all') {
        $stmt->execute([$user_id, $filter_rating]);
    } else {
        $stmt->execute([$user_id]);
    }
    $total_reviews = $stmt->fetchColumn();
    
    // Get reviews
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get rating distribution
    $stmt = $pdo->prepare("
        SELECT 
            rating,
            COUNT(*) as count,
            ROUND(COUNT(*) * 100.0 / NULLIF((SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = ?), 0), 1) as percentage
        FROM handyman_reviews
        WHERE handyman_id = ?
        GROUP BY rating
        ORDER BY rating DESC
    ");
    $stmt->execute([$user_id, $user_id]);
    $distribution = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate average rating
    $avg_rating = 0;
    $total_count = 0;
    $rating_counts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    
    foreach ($distribution as $dist) {
        $avg_rating += $dist['rating'] * $dist['count'];
        $total_count += $dist['count'];
        $rating_counts[$dist['rating']] = $dist['count'];
    }
    
    if ($total_count > 0) {
        $avg_rating = round($avg_rating / $total_count, 1);
    }
    
    // Fill in missing ratings with zero
    for ($i = 5; $i >= 1; $i--) {
        if (!isset($rating_counts[$i])) {
            $distribution[] = [
                'rating' => $i,
                'count' => 0,
                'percentage' => 0
            ];
        }
    }
    
    // Sort distribution by rating descending
    usort($distribution, function($a, $b) {
        return $b['rating'] <=> $a['rating'];
    });
    
} catch (PDOException $e) {
    error_log("Reviews error: " . $e->getMessage());
    $reviews = [];
    $distribution = [
        ['rating' => 5, 'count' => 0, 'percentage' => 0],
        ['rating' => 4, 'count' => 0, 'percentage' => 0],
        ['rating' => 3, 'count' => 0, 'percentage' => 0],
        ['rating' => 2, 'count' => 0, 'percentage' => 0],
        ['rating' => 1, 'count' => 0, 'percentage' => 0]
    ];
    $avg_rating = 0;
    $total_reviews = 0;
}

require_once '../../includes/components/header.php';
?>

<style>
/* Premium Modern Design */
:root {
    --primary: #667eea;
    --primary-dark: #5a67d8;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --gradient-hover: linear-gradient(135deg, #5a67d8 0%, #6b46a1 100%);
    --success: #48bb78;
    --warning: #f6ad55;
    --danger: #f56565;
    --info: #4299e1;
    --dark: #1a202c;
    --darker: #0f172a;
    --light: #f7fafc;
    --lighter: #ffffff;
    --gray: #718096;
    --gray-light: #e2e8f0;
    --gray-lighter: #edf2f7;
    
    --shadow-sm: 0 2px 4px rgba(0,0,0,0.05);
    --shadow-md: 0 4px 6px rgba(0,0,0,0.07);
    --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px rgba(0,0,0,0.15);
    --shadow-2xl: 0 25px 50px rgba(102,126,234,0.25);
    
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
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

/* Main Wrapper */
.reviews-wrapper {
    min-height: 100vh;
    padding: 20px;
}

/* Premium Container */
.reviews-container {
    max-width: 1200px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(10px);
    border-radius: var(--radius-3xl);
    padding: 40px;
    box-shadow: var(--shadow-2xl);
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Premium Header */
.page-header {
    margin-bottom: 40px;
    padding-bottom: 20px;
    border-bottom: 2px solid var(--gray-lighter);
}

.page-title {
    font-size: 2.5rem;
    font-weight: 800;
    color: var(--dark);
    margin: 0;
    letter-spacing: -0.5px;
}

.page-title i {
    background: var(--gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-right: 15px;
}

/* Premium Rating Overview Card */
.rating-overview {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--gray-lighter);
    transition: all 0.3s ease;
}

.rating-overview:hover {
    box-shadow: var(--shadow-2xl);
    border-color: var(--primary);
}

/* Premium Rating Circle */
.rating-circle {
    width: 160px;
    height: 160px;
    border-radius: 50%;
    background: var(--gradient);
    color: white;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    box-shadow: var(--shadow-xl);
    position: relative;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(102, 126, 234, 0.4);
    }
    70% {
        box-shadow: 0 0 0 15px rgba(102, 126, 234, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(102, 126, 234, 0);
    }
}

.rating-number {
    font-size: 3.5rem;
    font-weight: 800;
    line-height: 1;
    margin-bottom: 5px;
}

.rating-stars {
    font-size: 1.2rem;
    margin-bottom: 5px;
    color: #fbbf24;
}

.rating-stars i {
    margin: 0 2px;
    filter: drop-shadow(0 2px 2px rgba(0,0,0,0.1));
}

.rating-label {
    font-size: 0.9rem;
    opacity: 0.9;
    font-weight: 500;
}

/* Premium Rating Bars */
.rating-bars {
    margin-top: 10px;
}

.rating-bar-item {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    transition: all 0.3s ease;
}

.rating-bar-item:hover {
    transform: translateX(5px);
}

.rating-bar-label {
    width: 45px;
    font-weight: 600;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 4px;
}

.rating-bar-label i {
    color: #fbbf24;
    font-size: 0.9rem;
}

.rating-bar-container {
    flex: 1;
    height: 10px;
    background: var(--gray-lighter);
    border-radius: var(--radius-full);
    overflow: hidden;
    cursor: pointer;
}

.rating-bar-fill {
    height: 100%;
    background: var(--gradient);
    border-radius: var(--radius-full);
    transition: width 1s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
}

.rating-bar-fill::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(90deg, rgba(255,255,255,0.3), transparent);
    animation: shimmer 2s infinite;
}

@keyframes shimmer {
    0% {
        transform: translateX(-100%);
    }
    100% {
        transform: translateX(100%);
    }
}

.rating-bar-count {
    width: 50px;
    text-align: right;
    color: var(--gray);
    font-weight: 600;
    font-size: 0.9rem;
}

/* Premium Filter Section */
.filter-section {
    background: white;
    border-radius: var(--radius-xl);
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--gray-lighter);
}

.filter-label {
    font-weight: 600;
    color: var(--dark);
    margin-right: 15px;
    font-size: 0.95rem;
}

.filter-select {
    border: 2px solid var(--gray-lighter);
    border-radius: var(--radius-full);
    padding: 10px 25px;
    color: var(--dark);
    font-weight: 500;
    transition: all 0.3s;
    cursor: pointer;
    background: white;
    min-width: 180px;
}

.filter-select:hover {
    border-color: var(--primary);
}

.filter-select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
}

/* Premium Review Card */
.review-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: var(--shadow-md);
    border: 1px solid var(--gray-lighter);
    transition: all 0.3s ease;
    animation: slideIn 0.5s ease;
    position: relative;
    overflow: hidden;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(-20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

.review-card:hover {
    transform: translateY(-5px) scale(1.01);
    box-shadow: var(--shadow-2xl);
    border-color: var(--primary);
}

.review-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient);
    transform: scaleX(0);
    transition: transform 0.3s ease;
}

.review-card:hover::before {
    transform: scaleX(1);
}

/* Premium Avatar */
.reviewer-avatar {
    width: 70px;
    height: 70px;
    border-radius: var(--radius-xl);
    object-fit: cover;
    border: 3px solid white;
    box-shadow: var(--shadow-lg);
    background: var(--primary);
    transition: all 0.3s ease;
}

.reviewer-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.review-card:hover .reviewer-avatar {
    transform: scale(1.05) rotate(5deg);
    border-color: var(--primary);
}

/* Premium Review Content */
.reviewer-name {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
}

.review-rating {
    color: #fbbf24;
    font-size: 0.95rem;
    margin-bottom: 5px;
}

.review-rating i {
    margin-right: 2px;
    filter: drop-shadow(0 2px 2px rgba(0,0,0,0.05));
}

/* FIXED: Time display with both relative and absolute */
.review-time {
    font-size: 0.85rem;
    color: var(--gray);
    display: flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
}

.review-time i {
    color: var(--primary);
}

.review-time-absolute {
    font-size: 0.75rem;
    color: var(--gray-light);
    margin-left: 5px;
    display: none;
}

.review-card:hover .review-time-absolute {
    display: inline-block;
}

.review-content {
    color: var(--dark);
    line-height: 1.7;
    margin: 15px 0 10px 0;
    padding: 20px;
    background: var(--light);
    border-radius: var(--radius-lg);
    border-left: 4px solid var(--primary);
    font-size: 0.95rem;
    position: relative;
}

.review-content i.fa-quote-left {
    position: absolute;
    top: 10px;
    left: 10px;
    color: var(--primary);
    opacity: 0.2;
    font-size: 1.5rem;
}

.review-content i.fa-quote-right {
    position: absolute;
    bottom: 10px;
    right: 10px;
    color: var(--primary);
    opacity: 0.2;
    font-size: 1.5rem;
}

.review-job {
    font-size: 0.85rem;
    color: var(--primary);
    background: rgba(102,126,234,0.1);
    padding: 6px 15px;
    border-radius: var(--radius-full);
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
}

.review-job i {
    font-size: 0.8rem;
}

/* Premium Reply Section */
.review-reply {
    margin-top: 15px;
    padding: 15px 20px;
    background: linear-gradient(135deg, rgba(102,126,234,0.05), rgba(118,75,162,0.05));
    border-radius: var(--radius-lg);
    border-left: 4px solid var(--secondary);
}

.reply-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
    color: var(--secondary);
    font-weight: 600;
    font-size: 0.9rem;
}

.reply-content {
    color: var(--dark);
    font-size: 0.95rem;
    line-height: 1.6;
    margin-left: 24px;
}

/* Premium Empty State */
.empty-state {
    text-align: center;
    padding: 80px 40px;
    background: white;
    border-radius: var(--radius-2xl);
    box-shadow: var(--shadow-xl);
    border: 1px solid var(--gray-lighter);
}

.empty-state i {
    font-size: 5rem;
    color: var(--gray-light);
    margin-bottom: 25px;
    animation: float 3s ease-in-out infinite;
}

@keyframes float {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-10px);
    }
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
    font-size: 1.8rem;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 30px;
    font-size: 1rem;
    max-width: 400px;
    margin-left: auto;
    margin-right: auto;
}

/* Premium Pagination */
.pagination {
    margin-top: 40px;
    display: flex;
    justify-content: center;
    gap: 8px;
}

.page-link {
    border: none;
    padding: 12px 20px;
    border-radius: var(--radius-lg);
    color: var(--dark);
    font-weight: 600;
    transition: all 0.3s;
    background: white;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--gray-lighter);
}

.page-link:hover {
    background: var(--gradient);
    color: white;
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
    border-color: transparent;
}

.page-item.active .page-link {
    background: var(--gradient);
    color: white;
    border-color: transparent;
    box-shadow: var(--shadow-lg);
}

/* Premium Button */
.btn-premium {
    background: var(--gradient);
    color: white;
    padding: 14px 32px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 1rem;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    border: none;
    cursor: pointer;
    box-shadow: var(--shadow-lg);
}

.btn-premium:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-2xl);
}

.btn-outline {
    background: transparent;
    border: 2px solid var(--primary);
    color: var(--primary);
    padding: 12px 28px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-outline:hover {
    background: var(--gradient);
    color: white;
    border-color: transparent;
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

/* Responsive Design */
@media (max-width: 768px) {
    .reviews-container {
        padding: 25px;
    }
    
    .page-title {
        font-size: 2rem;
    }
    
    .rating-circle {
        width: 140px;
        height: 140px;
        margin-bottom: 20px;
    }
    
    .rating-number {
        font-size: 3rem;
    }
    
    .filter-section .row > div {
        margin-bottom: 15px;
    }
    
    .filter-select {
        width: 100% !important;
    }
    
    .reviewer-avatar {
        width: 60px;
        height: 60px;
        margin-bottom: 15px;
    }
    
    .review-time {
        white-space: normal;
    }
}

@media (max-width: 480px) {
    .reviews-container {
        padding: 20px;
    }
    
    .page-title {
        font-size: 1.8rem;
    }
    
    .rating-circle {
        width: 120px;
        height: 120px;
    }
    
    .rating-number {
        font-size: 2.5rem;
    }
    
    .review-content {
        padding: 15px;
    }
}
</style>

<div class="reviews-wrapper">
    <div class="reviews-container">
        <!-- Premium Header -->
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h1 class="page-title">
                <i class="fas fa-star"></i>
                My Reviews
            </h1>
            <a href="dashboard.php" class="btn-outline">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>

        <!-- Premium Rating Overview -->
        <div class="rating-overview">
            <div class="row align-items-center">
                <div class="col-md-4 text-center">
                    <div class="rating-circle">
                        <div class="rating-number"><?php echo number_format($avg_rating, 1); ?></div>
                        <div class="rating-stars">
                            <?php 
                            $rating = round($avg_rating);
                            for ($i = 1; $i <= 5; $i++): ?>
                                <i class="<?php echo $i <= $rating ? 'fas' : 'far'; ?> fa-star"></i>
                            <?php endfor; ?>
                        </div>
                        <div class="rating-label"><?php echo $total_reviews; ?> <?php echo $total_reviews === 1 ? 'Review' : 'Reviews'; ?></div>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="rating-bars">
                        <?php foreach ($distribution as $dist): ?>
                            <div class="rating-bar-item" onclick="window.location.href='?rating=<?php echo $dist['rating']; ?>&sort=<?php echo $sort_by; ?>'">
                                <span class="rating-bar-label">
                                    <?php echo $dist['rating']; ?> <i class="fas fa-star"></i>
                                </span>
                                <div class="rating-bar-container">
                                    <div class="rating-bar-fill" style="width: <?php echo $dist['percentage']; ?>%;"></div>
                                </div>
                                <span class="rating-bar-count"><?php echo $dist['count']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Premium Filter Section -->
        <div class="filter-section">
            <div class="row align-items-center">
                <div class="col-md-6 mb-3 mb-md-0">
                    <div class="d-flex align-items-center flex-wrap gap-3">
                        <span class="filter-label">
                            <i class="fas fa-filter me-2" style="color: var(--primary);"></i>
                            Filter by Rating:
                        </span>
                        <select class="filter-select" onchange="window.location.href='?rating='+this.value+'&sort=<?php echo $sort_by; ?>'">
                            <option value="all" <?php echo $filter_rating == 'all' ? 'selected' : ''; ?>>All Ratings</option>
                            <option value="5" <?php echo $filter_rating == '5' ? 'selected' : ''; ?>>5 Stars</option>
                            <option value="4" <?php echo $filter_rating == '4' ? 'selected' : ''; ?>>4 Stars</option>
                            <option value="3" <?php echo $filter_rating == '3' ? 'selected' : ''; ?>>3 Stars</option>
                            <option value="2" <?php echo $filter_rating == '2' ? 'selected' : ''; ?>>2 Stars</option>
                            <option value="1" <?php echo $filter_rating == '1' ? 'selected' : ''; ?>>1 Star</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-md-end flex-wrap gap-3">
                        <span class="filter-label">
                            <i class="fas fa-sort me-2" style="color: var(--primary);"></i>
                            Sort by:
                        </span>
                        <select class="filter-select" onchange="window.location.href='?rating=<?php echo $filter_rating; ?>&sort='+this.value">
                            <option value="newest" <?php echo $sort_by == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                            <option value="oldest" <?php echo $sort_by == 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                            <option value="highest" <?php echo $sort_by == 'highest' ? 'selected' : ''; ?>>Highest Rated</option>
                            <option value="lowest" <?php echo $sort_by == 'lowest' ? 'selected' : ''; ?>>Lowest Rated</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Premium Reviews List -->
        <?php if (empty($reviews)): ?>
            <div class="empty-state">
                <i class="fas fa-star-half-alt"></i>
                <h3>No Reviews Yet</h3>
                <p>You haven't received any reviews yet. Complete jobs and provide excellent service to get reviews from homeowners.</p>
                <a href="dashboard.php" class="btn-premium">
                    <i class="fas fa-tachometer-alt"></i>
                    Go to Dashboard
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($reviews as $index => $review): ?>
                <div class="review-card" style="animation-delay: <?php echo $index * 0.1; ?>s">
                    <div class="row">
                        <div class="col-md-1 col-sm-2 text-center">
                            <?php
                            $reviewer_avatar_url = getReviewAvatarUrl(
                                $review['reviewer_avatar'] ?? null,
                                $review['first_name'] ?? '',
                                $review['last_name'] ?? '',
                                70
                            );
                            ?>
                            <img src="<?php echo $reviewer_avatar_url; ?>" 
                                 alt="<?php echo htmlspecialchars($review['reviewer_name']); ?>" 
                                 class="reviewer-avatar">
                        </div>
                        <div class="col-md-11 col-sm-10">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                                <div>
                                    <h5 class="reviewer-name"><?php echo htmlspecialchars($review['reviewer_name']); ?></h5>
                                    <div class="review-rating">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="<?php echo $i <= ($review['rating'] ?? 0) ? 'fas' : 'far'; ?> fa-star"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <div class="text-md-end">
                                    <!-- FIXED: Display actual time with tooltip -->
                                    <div class="review-time" title="<?php echo date('F j, Y \a\t g:i a', strtotime($review['created_at'])); ?>">
                                        <i class="far fa-clock"></i>
                                        <?php echo getTimeAgo($review['created_at']); ?>
                                    </div>
                                    <?php if (!empty($review['job_title'])): ?>
                                        <div class="review-job">
                                            <i class="fas fa-briefcase"></i>
                                            <?php echo htmlspecialchars($review['job_title']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="review-content">
                                <i class="fas fa-quote-left"></i>
                                <?php echo nl2br(htmlspecialchars($review['comment'] ?? $review['review'] ?? 'No comment provided.')); ?>
                                <i class="fas fa-quote-right"></i>
                            </div>
                            
                            <?php if (!empty($review['homeowner_reply'])): ?>
                                <div class="review-reply">
                                    <div class="reply-header">
                                        <i class="fas fa-reply"></i>
                                        Your Response
                                    </div>
                                    <div class="reply-content">
                                        <?php echo nl2br(htmlspecialchars($review['homeowner_reply'])); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Premium Pagination -->
            <?php if ($total_reviews > $limit): ?>
                <nav>
                    <ul class="pagination">
                        <?php 
                        $total_pages = ceil($total_reviews / $limit);
                        for ($i = 1; $i <= $total_pages; $i++): 
                        ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&rating=<?php echo $filter_rating; ?>&sort=<?php echo $sort_by; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    // Animate rating bars on page load
    $('.rating-bar-fill').each(function() {
        const $this = $(this);
        const targetWidth = $this.width();
        $this.css('width', '0%');
        
        setTimeout(() => {
            $this.animate({ width: targetWidth }, 1000);
        }, 100);
    });
    
    // Add hover effect to review cards
    $('.review-card').hover(
        function() {
            $(this).find('.reviewer-avatar').css('transform', 'scale(1.1) rotate(5deg)');
        },
        function() {
            $(this).find('.reviewer-avatar').css('transform', 'scale(1) rotate(0)');
        }
    );
    
    // Smooth scroll to top when pagination clicked
    $('.page-link').click(function(e) {
        if (!$(this).parent().hasClass('active')) {
            $('html, body').animate({
                scrollTop: $('.reviews-container').offset().top - 50
            }, 500);
        }
    });
    
    // Add tooltips for exact time
    $('.review-time').each(function() {
        const exactTime = $(this).attr('title');
        $(this).attr('data-bs-toggle', 'tooltip');
        $(this).attr('data-bs-placement', 'top');
    });
    
    // Initialize Bootstrap tooltips if available
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    }
});

// Live time updates (optional - updates relative time every minute)
function updateTimes() {
    // This would require an AJAX call to get fresh time data
    // For now, we'll just rely on page load times
}

// Update times every minute if needed
// setInterval(updateTimes, 60000);
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>