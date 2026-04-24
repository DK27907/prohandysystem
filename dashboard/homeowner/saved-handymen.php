<?php
/**
 * SAVED HANDYMEN PAGE
 * View and manage favorite handymen
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Saved Handymen');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/homeowner_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Handle remove favorite
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_favorite') {
    if (isset($_POST['handyman_id'])) {
        if (removeFromFavorites($user_id, $_POST['handyman_id'])) {
            $success_message = 'Handyman removed from favorites';
        } else {
            $error_message = 'Failed to remove from favorites';
        }
    }
}

// Get all favorite handymen with full details
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            f.*, 
            u.id as handyman_id,
            u.first_name, 
            u.last_name, 
            u.avatar, 
            u.location,
            u.email,
            u.phone,
            hp.business_name,
            hp.bio,
            hp.years_experience,
            hp.hourly_rate,
            hp.rating_avg,
            hp.jobs_completed,
            hp.verification_status,
            (SELECT AVG(rating) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as avg_rating,
            (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as review_count,
            (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = f.handyman_id) as skills_count,
            (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
             FROM handyman_skills hs 
             JOIN skills s ON hs.skill_id = s.id 
             WHERE hs.handyman_id = f.handyman_id) as skills_list,
            (SELECT COUNT(*) FROM handyman_portfolio WHERE user_id = f.handyman_id) as portfolio_count,
            (SELECT COUNT(*) FROM handyman_availability WHERE handyman_id = f.handyman_id AND is_available = 1) as is_available
        FROM favorite_handymen f
        JOIN users u ON f.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON f.handyman_id = hp.user_id
        WHERE f.homeowner_id = ?
        ORDER BY f.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $favorites = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error fetching favorites: " . $e->getMessage());
    $favorites = [];
}

// Helper function to generate clean avatar URL
function getFavoriteAvatarUrl($avatar, $first_name, $last_name, $size = 120) {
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

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.favorites-wrapper {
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

.favorite-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.05);
    transition: all 0.3s ease;
    border: 1px solid #e2e8f0;
    position: relative;
}

.favorite-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.15);
    border-color: #667eea;
}

.favorite-avatar {
    width: 120px;
    height: 120px;
    border-radius: 20px;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    background: #667eea;
}

/* Style for ui-avatars */
.favorite-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.favorite-badge {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    margin-right: 10px;
    margin-bottom: 10px;
}

.badge-verified {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.badge-available {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.badge-skill {
    background: rgba(102,126,234,0.1);
    color: #667eea;
    padding: 3px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    display: inline-block;
    margin-right: 5px;
    margin-bottom: 5px;
}

.remove-favorite {
    position: absolute;
    top: 20px;
    right: 20px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: white;
    border: 1px solid #e2e8f0;
    color: #f56565;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
    z-index: 10;
}

.remove-favorite:hover {
    background: #f56565;
    color: white;
    transform: scale(1.1);
    border-color: #f56565;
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-top: 15px;
    margin-bottom: 15px;
}

.stat-item {
    text-align: center;
    padding: 10px;
    background: #f7fafc;
    border-radius: 12px;
}

.stat-value {
    font-size: 1.2rem;
    font-weight: 700;
    color: #667eea;
}

.stat-label {
    font-size: 0.75rem;
    color: #718096;
    text-transform: uppercase;
}

/* Avatar container */
.avatar-wrapper {
    display: flex;
    align-items: flex-start;
    margin-right: 1.5rem;
}
</style>

<div class="favorites-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-heart me-3"></i>
                    Saved Handymen
                </h1>
                <p class="lead mb-0">
                    You have <?php echo count($favorites); ?> saved handyman<?php echo count($favorites) !== 1 ? 's' : ''; ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-light btn-lg rounded-pill px-4">
                    <i class="fas fa-search me-2"></i>Find More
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

    <!-- Favorites List -->
    <?php if (empty($favorites)): ?>
        <div class="empty-state">
            <i class="fas fa-heart-broken"></i>
            <h3>No Saved Handymen Yet</h3>
            <p>Start saving handymen you're interested in for quick access</p>
            <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary btn-lg rounded-pill px-5">
                Browse Handymen
            </a>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($favorites as $handyman): ?>
                <div class="col-lg-6">
                    <div class="favorite-card">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="remove_favorite">
                            <input type="hidden" name="handyman_id" value="<?php echo $handyman['handyman_id']; ?>">
                            <button type="submit" class="remove-favorite" onclick="return confirm('Remove from favorites?')">
                                <i class="fas fa-times"></i>
                            </button>
                        </form>
                        
                        <div class="d-flex">
                            <div class="avatar-wrapper">
                                <?php
                                // Generate clean avatar URL
                                $handyman_avatar_url = getFavoriteAvatarUrl(
                                    $handyman['avatar'] ?? null,
                                    $handyman['first_name'] ?? '',
                                    $handyman['last_name'] ?? '',
                                    120
                                );
                                ?>
                                <img src="<?php echo $handyman_avatar_url; ?>" 
                                     alt="<?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>" 
                                     class="favorite-avatar">
                            </div>
                            
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h4 class="fw-bold mb-1">
                                            <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
                                        </h4>
                                        <?php if (!empty($handyman['business_name'])): ?>
                                            <p class="text-primary mb-2">
                                                <i class="fas fa-store me-1"></i>
                                                <?php echo htmlspecialchars($handyman['business_name']); ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="mb-2">
                                    <?php if ($handyman['verification_status'] === 'verified'): ?>
                                        <span class="favorite-badge badge-verified">
                                            <i class="fas fa-check-circle me-1"></i>Verified
                                        </span>
                                    <?php endif; ?>
                                    
                                    <?php if ($handyman['is_available'] > 0): ?>
                                        <span class="favorite-badge badge-available">
                                            <i class="fas fa-clock me-1"></i>Available
                                        </span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="stats-grid">
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $handyman['rating_avg'] ? number_format($handyman['rating_avg'], 1) : '0.0'; ?></div>
                                        <div class="stat-label">Rating</div>
                                    </div>
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $handyman['jobs_completed'] ?? 0; ?></div>
                                        <div class="stat-label">Jobs</div>
                                    </div>
                                    <div class="stat-item">
                                        <div class="stat-value">$<?php echo $handyman['hourly_rate'] ?? 0; ?></div>
                                        <div class="stat-label">Hourly</div>
                                    </div>
                                </div>
                                
                                <?php if (!empty($handyman['skills_list'])): ?>
                                    <div class="mb-3">
                                        <?php 
                                        $skills = explode(', ', $handyman['skills_list']);
                                        foreach (array_slice($skills, 0, 4) as $skill): ?>
                                            <span class="badge-skill"><?php echo htmlspecialchars($skill); ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($skills) > 4): ?>
                                            <span class="badge-skill">+<?php echo count($skills) - 4; ?> more</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="d-flex gap-2 mt-3">
                                    <a href="<?php echo url('public/handyman-profile.php?id=' . $handyman['handyman_id']); ?>" 
                                       class="btn btn-outline-primary flex-fill">
                                        <i class="fas fa-user me-2"></i>View Profile
                                    </a>
                                    <a href="<?php echo url('public/book-handyman.php?id=' . $handyman['handyman_id']); ?>" 
                                       class="btn btn-primary flex-fill">
                                        <i class="fas fa-calendar-check me-2"></i>Book Now
                                    </a>
                                    <a href="<?php echo url('dashboard/homeowner/messages.php?new=' . $handyman['handyman_id']); ?>" 
                                       class="btn btn-outline-secondary">
                                        <i class="fas fa-envelope"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>