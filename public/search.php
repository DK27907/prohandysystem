<?php
/**
 * SEARCH HANDYMEN PAGE WITH SMART MATCH ALGORITHM
 * FINAL VERSION - Clean, modern, properly spaced
 */

ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Define page title
define('PAGE_TITLE', 'Find Handymen');

// Required includes
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/homeowner_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';

// Check login
requireLogin();

// Get user data
$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$is_homeowner = ($user['user_type'] ?? '') === 'homeowner';

// Get search parameters
$search = $_GET['search'] ?? '';
$location = $_GET['location'] ?? '';
$skill_id = $_GET['skill'] ?? '';
$min_rating = $_GET['min_rating'] ?? '';
$max_hourly_rate = $_GET['max_hourly_rate'] ?? '';
$verified_only = isset($_GET['verified_only']) ? 1 : 0;
$available_only = isset($_GET['available_only']) ? 1 : 0;
$sort_by = $_GET['sort_by'] ?? 'smart_match';
$job_description = $_GET['job_description'] ?? '';

// Get all skills for filter
try {
    global $pdo;
    $skills = $pdo->query("SELECT * FROM skills ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching skills: " . $e->getMessage());
    $skills = [];
}

// Helper function to get clean avatar URL
function getCleanAvatarUrl($avatar, $first_name, $last_name) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size=100&background=4361ee&color=fff&bold=true&length=2";
}

// ============== SMART MATCH ALGORITHM FUNCTIONS ==============

function calculateRelevanceScore($handyman, $job_description, $search_terms) {
    $score = 0;
    $weights = [
        'skill_match' => 40,
        'rating' => 20,
        'experience' => 15,
        'location' => 10,
        'verification' => 10,
        'availability' => 5
    ];
    
    if (!empty($job_description) && !empty($handyman['skills_list'])) {
        $job_keywords = array_unique(preg_split('/\s+/', strtolower($job_description)));
        $handyman_skills = array_map('strtolower', explode(', ', $handyman['skills_list'] ?? ''));
        
        $matched_skills = array_intersect($job_keywords, $handyman_skills);
        $skill_match_percentage = count($handyman_skills) > 0 ? 
            (count($matched_skills) / count($handyman_skills)) * 100 : 0;
        
        $score += min($skill_match_percentage, 100) * ($weights['skill_match'] / 100);
    }
    
    if (!empty($search_terms)) {
        $profile_text = strtolower(
            ($handyman['first_name'] ?? '') . ' ' . 
            ($handyman['last_name'] ?? '') . ' ' . 
            ($handyman['business_name'] ?? '') . ' ' . 
            ($handyman['bio'] ?? '') . ' ' . 
            ($handyman['skills_list'] ?? '')
        );
        
        foreach ($search_terms as $term) {
            if (strpos($profile_text, strtolower($term)) !== false) {
                $score += 5;
            }
        }
    }
    
    $rating = $handyman['rating_avg'] ?? 0;
    $score += ($rating / 5) * $weights['rating'];
    
    $experience = min($handyman['years_experience'] ?? 0, 30);
    $score += ($experience / 30) * $weights['experience'];
    
    if (!empty($_GET['location']) && !empty($handyman['location'])) {
        if (stripos($handyman['location'], $_GET['location']) !== false) {
            $score += $weights['location'];
        }
    }
    
    if (($handyman['is_verified'] ?? 0) == 1) {
        $score += $weights['verification'];
    }
    
    if (($handyman['available'] ?? 0) > 0) {
        $score += $weights['availability'];
    }
    
    return min($score, 100);
}

function getKeywordSuggestions($job_description) {
    global $pdo;
    
    $suggestions = [];
    
    if (empty($job_description)) {
        return $suggestions;
    }
    
    try {
        $words = str_word_count(strtolower($job_description), 1);
        $stop_words = ['the', 'and', 'for', 'with', 'that', 'this', 'have', 'will', 'need', 'want', 'looking', 'someone', 'help', 'fix', 'repair', 'install', 'paint', 'plumbing', 'electrical'];
        $keywords = array_diff($words, $stop_words);
        
        if (empty($keywords)) {
            return $suggestions;
        }
        
        $like_conditions = [];
        $params = [];
        foreach ($keywords as $keyword) {
            $like_conditions[] = "LOWER(name) LIKE ?";
            $params[] = '%' . strtolower($keyword) . '%';
        }
        
        $stmt = $pdo->prepare("
            SELECT DISTINCT name, category 
            FROM skills 
            WHERE " . implode(' OR ', $like_conditions) . "
            LIMIT 5
        ");
        $stmt->execute($params);
        $suggestions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting keyword suggestions: " . $e->getMessage());
    }
    
    return $suggestions;
}

function getRecommendedHandymen($user_id, $limit = 3) {
    global $pdo;
    
    $recommended = [];
    
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT 
                h.id,
                h.first_name,
                h.last_name,
                COALESCE(hp.rating_avg, 0) as rating_avg
            FROM users h
            LEFT JOIN handyman_profiles hp ON h.id = hp.user_id
            LEFT JOIN bookings b ON h.id = b.handyman_id
            WHERE h.user_type = 'handyman'
            AND h.account_status = 'active'
            AND h.id NOT IN (
                SELECT handyman_id FROM bookings WHERE homeowner_id = ?
            )
            GROUP BY h.id
            ORDER BY COUNT(b.id) DESC, hp.rating_avg DESC
            LIMIT ?
        ");
        $stmt->execute([$user_id, $limit]);
        $recommended = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Error getting recommendations: " . $e->getMessage());
    }
    
    return $recommended;
}

// ============== MAIN QUERY ==============

try {
    $sql = "
        SELECT 
            u.id,
            u.first_name,
            u.last_name,
            u.avatar,
            u.location,
            u.created_at,
            u.is_verified,
            COALESCE(hp.business_name, '') as business_name,
            COALESCE(hp.bio, '') as bio,
            COALESCE(hp.years_experience, 0) as years_experience,
            COALESCE(hp.hourly_rate, 0) as hourly_rate,
            COALESCE(hp.rating_avg, 0) as rating_avg,
            COALESCE(hp.jobs_completed, 0) as jobs_completed,
            (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = u.id) as review_count,
            (SELECT COUNT(*) FROM handyman_portfolio WHERE user_id = u.id AND status = 'active') as portfolio_count,
            (SELECT COUNT(*) FROM bookings WHERE handyman_id = u.id AND status = 'completed') as total_bookings,
            (SELECT COUNT(*) FROM handyman_availability WHERE handyman_id = u.id AND is_available = 1) as available,
            (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
             FROM handyman_skills hs 
             JOIN skills s ON hs.skill_id = s.id 
             WHERE hs.handyman_id = u.id) as skills_list,
            (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = u.id) as skills_count,
            (SELECT COUNT(*) FROM favorite_handymen WHERE handyman_id = u.id AND homeowner_id = :user_id) > 0 as is_favorite
        FROM users u
        LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
        WHERE u.user_type = 'handyman'
        AND u.account_status = 'active'
    ";
    
    $params = ['user_id' => $user_id];
    
    if (!empty($search)) {
        $sql .= " AND (
            u.first_name LIKE :search1 
            OR u.last_name LIKE :search2 
            OR hp.business_name LIKE :search3
            OR u.id IN (
                SELECT handyman_id 
                FROM handyman_skills hs 
                JOIN skills s ON hs.skill_id = s.id 
                WHERE s.name LIKE :search4
            )
        )";
        $search_term = '%' . $search . '%';
        $params['search1'] = $search_term;
        $params['search2'] = $search_term;
        $params['search3'] = $search_term;
        $params['search4'] = $search_term;
    }
    
    if (!empty($location)) {
        $sql .= " AND u.location LIKE :location";
        $params['location'] = '%' . $location . '%';
    }
    
    if (!empty($skill_id)) {
        $sql .= " AND u.id IN (SELECT handyman_id FROM handyman_skills WHERE skill_id = :skill_id)";
        $params['skill_id'] = $skill_id;
    }
    
    if (!empty($min_rating)) {
        $sql .= " AND hp.rating_avg >= :min_rating";
        $params['min_rating'] = $min_rating;
    }
    
    if (!empty($max_hourly_rate)) {
        $sql .= " AND hp.hourly_rate <= :max_hourly_rate";
        $params['max_hourly_rate'] = $max_hourly_rate;
    }
    
    if ($verified_only) {
        $sql .= " AND u.is_verified = 1";
    }
    
    if ($available_only) {
        $sql .= " AND u.id IN (SELECT handyman_id FROM handyman_availability WHERE is_available = 1)";
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $handymen = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Ensure unique IDs
    $unique_handymen = [];
    foreach ($handymen as $h) {
        $unique_handymen[$h['id']] = $h;
    }
    $handymen = array_values($unique_handymen);
    
    // Calculate relevance scores
    $search_terms = !empty($search) ? explode(' ', $search) : [];
    foreach ($handymen as &$handyman) {
        $handyman['relevance_score'] = calculateRelevanceScore($handyman, $job_description, $search_terms);
    }
    
    // Apply sorting
    if ($sort_by === 'smart_match') {
        usort($handymen, function($a, $b) {
            return ($b['relevance_score'] ?? 0) <=> ($a['relevance_score'] ?? 0);
        });
    } else {
        switch ($sort_by) {
            case 'rating_desc':
                usort($handymen, function($a, $b) {
                    return ($b['rating_avg'] ?? 0) <=> ($a['rating_avg'] ?? 0);
                });
                break;
            case 'rating_asc':
                usort($handymen, function($a, $b) {
                    return ($a['rating_avg'] ?? 0) <=> ($b['rating_avg'] ?? 0);
                });
                break;
            case 'price_desc':
                usort($handymen, function($a, $b) {
                    return ($b['hourly_rate'] ?? 0) <=> ($a['hourly_rate'] ?? 0);
                });
                break;
            case 'price_asc':
                usort($handymen, function($a, $b) {
                    return ($a['hourly_rate'] ?? 0) <=> ($b['hourly_rate'] ?? 0);
                });
                break;
            case 'experience_desc':
                usort($handymen, function($a, $b) {
                    return ($b['years_experience'] ?? 0) <=> ($a['years_experience'] ?? 0);
                });
                break;
            case 'newest':
                usort($handymen, function($a, $b) {
                    return strtotime($b['created_at']) <=> strtotime($a['created_at']);
                });
                break;
        }
    }
    
    // Set defaults
    foreach ($handymen as &$handyman) {
        $handyman['business_name'] = $handyman['business_name'] ?? '';
        $handyman['bio'] = $handyman['bio'] ?? '';
        $handyman['years_experience'] = $handyman['years_experience'] ?? 0;
        $handyman['hourly_rate'] = $handyman['hourly_rate'] ?? 0;
        $handyman['rating_avg'] = $handyman['rating_avg'] ?? 0;
        $handyman['jobs_completed'] = $handyman['jobs_completed'] ?? 0;
        $handyman['review_count'] = $handyman['review_count'] ?? 0;
        $handyman['portfolio_count'] = $handyman['portfolio_count'] ?? 0;
        $handyman['total_bookings'] = $handyman['total_bookings'] ?? 0;
        $handyman['available'] = $handyman['available'] ?? 0;
        $handyman['skills_list'] = $handyman['skills_list'] ?? '';
        $handyman['skills_count'] = $handyman['skills_count'] ?? 0;
        $handyman['is_favorite'] = $handyman['is_favorite'] ?? 0;
        $handyman['relevance_score'] = $handyman['relevance_score'] ?? 0;
    }
    
} catch (PDOException $e) {
    error_log("Error searching handymen: " . $e->getMessage());
    $handymen = [];
}

// Get keyword suggestions
$keyword_suggestions = getKeywordSuggestions($job_description);

// Get recommendations
$recommended_handymen = $is_homeowner ? getRecommendedHandymen($user_id) : [];

// Handle add to favorite
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_favorite') {
    if ($is_homeowner && isset($_POST['handyman_id'])) {
        $result = addToFavorites($user_id, $_POST['handyman_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        header('Location: ' . url('public/search.php?' . $_SERVER['QUERY_STRING']));
        exit();
    }
}

// Include header
require_once __DIR__ . '/../includes/components/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #4361ee;
    --primary-dark: #3a56d4;
    --secondary: #7209b7;
    --accent: #f72585;
    --success: #06d6a0;
    --warning: #ffd166;
    --danger: #ef476f;
    --dark: #2b2d42;
    --light: #f8f9fa;
    --gradient: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
    --gradient-accent: linear-gradient(135deg, var(--accent) 0%, var(--secondary) 100%);
    --shadow-sm: 0 2px 4px rgba(0,0,0,0.1);
    --shadow-md: 0 4px 6px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px rgba(0,0,0,0.1);
    --border-radius: 12px;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    margin: 0;
    padding: 0;
}

.main-content {
    padding-top: 80px; /* Creates space below the fixed header */
}

.search-wrapper {
    background: rgba(255,255,255,0.97);
    backdrop-filter: blur(10px);
    min-height: calc(100vh - 80px);
    border-radius: 40px 40px 0 0;
    padding: 30px;
    box-shadow: 0 -10px 30px rgba(0,0,0,0.1);
    margin: 0 20px;
}

.search-header {
    background: white;
    border-radius: var(--border-radius);
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: var(--shadow-lg);
    border: 1px solid rgba(255,255,255,0.2);
}

.search-title {
    font-size: 2rem;
    font-weight: 700;
    background: var(--gradient);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.smart-match-badge {
    background: var(--gradient-accent);
    color: white;
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    box-shadow: var(--shadow-sm);
}

.search-form {
    background: var(--light);
    border-radius: var(--border-radius);
    padding: 25px;
    border: 1px solid rgba(0,0,0,0.05);
}

.relevance-score {
    display: inline-block;
    padding: 4px 10px;
    background: rgba(67,97,238,0.1);
    color: var(--primary);
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 600;
}

.filter-section {
    background: white;
    border-radius: var(--border-radius);
    padding: 20px;
    box-shadow: var(--shadow-md);
    margin-bottom: 20px;
    border: 1px solid rgba(0,0,0,0.05);
    transition: transform 0.2s;
}

.filter-section:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.filter-title {
    font-weight: 600;
    margin-bottom: 15px;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 8px;
}

.handyman-card {
    background: white;
    border-radius: var(--border-radius);
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: var(--shadow-md);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    border: 1px solid rgba(0,0,0,0.05);
    overflow: hidden;
}

.handyman-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient);
    opacity: 0;
    transition: opacity 0.3s;
}

.handyman-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-xl);
}

.handyman-card:hover::before {
    opacity: 1;
}

.handyman-card.smart-match {
    border-left: 4px solid var(--accent);
}

.handyman-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: var(--shadow-md);
    background: var(--gradient);
    transition: transform 0.3s;
}

.handyman-avatar:hover {
    transform: scale(1.05);
}

.handyman-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
    padding: 5px;
}

.rating-stars {
    color: #ffb703;
    font-size: 0.9rem;
}

.skill-tag {
    display: inline-block;
    padding: 4px 12px;
    background: rgba(67,97,238,0.1);
    color: var(--primary);
    border-radius: 50px;
    font-size: 0.8rem;
    margin-right: 6px;
    margin-bottom: 6px;
    transition: all 0.2s;
}

.skill-tag:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-1px);
}

.favorite-btn {
    position: absolute;
    top: 20px;
    right: 20px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: white;
    border: 1px solid rgba(0,0,0,0.1);
    color: #cbd5e0;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
    z-index: 10;
    box-shadow: var(--shadow-sm);
}

.favorite-btn.active {
    background: var(--danger);
    color: white;
    border-color: var(--danger);
}

.favorite-btn:hover {
    transform: scale(1.1);
    box-shadow: var(--shadow-md);
}

.favorite-btn.active:hover {
    background: #d64161;
}

.verified-badge {
    background: rgba(6,214,160,0.1);
    color: var(--success);
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    border: 1px solid rgba(6,214,160,0.2);
}

.unverified-badge {
    background: rgba(114,9,183,0.1);
    color: var(--secondary);
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    border: 1px solid rgba(114,9,183,0.2);
}

.availability-badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 500;
    gap: 4px;
}

.availability-badge.available {
    background: rgba(6,214,160,0.1);
    color: var(--success);
    border: 1px solid rgba(6,214,160,0.2);
}

.availability-badge.unavailable {
    background: rgba(239,71,111,0.1);
    color: var(--danger);
    border: 1px solid rgba(239,71,111,0.2);
}

.availability-count {
    display: inline-block;
    padding: 2px 8px;
    background: white;
    color: var(--primary);
    border-radius: 50px;
    font-size: 0.7rem;
    font-weight: 600;
    margin-left: 4px;
}

.suggestion-chip {
    display: inline-block;
    padding: 6px 16px;
    background: white;
    color: var(--primary);
    border-radius: 50px;
    font-size: 0.9rem;
    margin-right: 8px;
    margin-bottom: 8px;
    border: 1px solid rgba(67,97,238,0.2);
    cursor: pointer;
    transition: all 0.2s;
}

.suggestion-chip:hover {
    background: var(--gradient);
    color: white;
    border-color: transparent;
    transform: translateY(-1px);
}

.recommendation-section {
    background: var(--gradient-accent);
    border-radius: var(--border-radius);
    padding: 25px;
    margin-bottom: 25px;
    color: white;
    box-shadow: var(--shadow-lg);
}

.recommendation-item {
    background: rgba(255,255,255,0.2);
    border-radius: 10px;
    padding: 15px;
    text-align: center;
    backdrop-filter: blur(5px);
    transition: transform 0.2s;
}

.recommendation-item:hover {
    transform: translateY(-2px);
    background: rgba(255,255,255,0.25);
}

.recommendation-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    margin-bottom: 8px;
    border: 2px solid white;
    background: var(--gradient);
}

.ai-badge {
    background: var(--gradient-accent);
    color: white;
    padding: 4px 10px;
    border-radius: 50px;
    font-size: 0.7rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.match-explanation {
    font-size: 0.8rem;
    color: var(--primary);
    background: rgba(67,97,238,0.1);
    padding: 4px 10px;
    border-radius: 50px;
    display: inline-block;
}

.form-control, .form-select, .input-group-text {
    border-radius: 50px;
    border: 1px solid rgba(0,0,0,0.1);
    padding: 10px 16px;
    width: 100%;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(67,97,238,0.2);
    outline: none;
}

.btn {
    border-radius: 50px;
    padding: 10px 24px;
    font-weight: 500;
    transition: all 0.2s;
    border: none;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    width: 100%;
    text-align: center;
}

.btn-primary {
    background: var(--gradient);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
}

.btn-outline-primary {
    border: 1px solid var(--primary);
    color: var(--primary);
    background: transparent;
}

.btn-outline-primary:hover {
    background: var(--gradient);
    border-color: transparent;
    color: white;
}

.btn-outline-secondary {
    border: 1px solid #6c757d;
    color: #6c757d;
    background: transparent;
}

.btn-outline-secondary:hover {
    background: #6c757d;
    color: white;
}

.btn-secondary.disabled {
    background: #6c757d;
    color: white;
    opacity: 0.5;
    cursor: not-allowed;
}

.form-range {
    height: 6px;
    width: 100%;
}

.form-range::-webkit-slider-thumb {
    background: var(--primary);
}

.empty-state {
    padding: 60px 20px;
    text-align: center;
}

.empty-state i {
    font-size: 4rem;
    color: var(--primary);
    opacity: 0.5;
    margin-bottom: 20px;
}

.empty-state h4 {
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: #6c757d;
    margin-bottom: 20px;
}

a, button {
    text-decoration: none;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .search-wrapper {
        padding: 15px;
        margin: 0 10px;
    }
    
    .handyman-avatar {
        width: 80px;
        height: 80px;
        margin-bottom: 15px;
    }
    
    .handyman-card .row {
        text-align: center;
    }
    
    .handyman-card .text-end {
        text-align: center !important;
        margin-top: 15px;
    }
    
    .favorite-btn {
        top: 10px;
        right: 10px;
    }
    
    .search-title {
        font-size: 1.5rem;
        justify-content: center;
    }
}

@media (min-width: 769px) and (max-width: 992px) {
    .search-title {
        font-size: 1.8rem;
    }
}
</style>

<div class="main-content">
    <div class="search-wrapper">
        <!-- Search Header with AI Matching -->
        <div class="search-header">
            <h1 class="search-title">
                <i class="fas fa-robot"></i>
                Find Your Perfect Handyman
                <span class="smart-match-badge">
                    <i class="fas fa-magic"></i>AI-Powered Matching
                </span>
            </h1>
            
            <form method="GET" action="" class="search-form" id="mainSearchForm">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-bold">Describe Your Job (For Better Matches)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white">
                                <i class="fas fa-pen text-primary"></i>
                            </span>
                            <textarea class="form-control" name="job_description" rows="2" 
                                      placeholder="e.g., Need a plumber to fix a leaking pipe in the kitchen. Also need electrical work for new light fixtures."><?php echo htmlspecialchars($job_description); ?></textarea>
                        </div>
                        
                        <?php if (!empty($keyword_suggestions)): ?>
                            <div class="mt-3">
                                <small class="text-muted me-2">Suggested skills:</small>
                                <?php foreach ($keyword_suggestions as $suggestion): ?>
                                    <span class="suggestion-chip" onclick="addSkill('<?php echo htmlspecialchars($suggestion['name']); ?>')">
                                        <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($suggestion['name']); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="fas fa-search text-primary"></i>
                            </span>
                            <input type="text" class="form-control border-start-0" 
                                   name="search" placeholder="Search by name, business, or skill" 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="fas fa-map-marker-alt text-primary"></i>
                            </span>
                            <input type="text" class="form-control border-start-0" 
                                   name="location" placeholder="Location" 
                                   value="<?php echo htmlspecialchars($location); ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-select" name="skill">
                            <option value="">All Skills</option>
                            <?php foreach ($skills as $skill): ?>
                                <option value="<?php echo $skill['id']; ?>" 
                                    <?php echo $skill_id == $skill['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($skill['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-robot me-2"></i>Find Matches
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="row">
            <!-- Filters Sidebar -->
            <div class="col-lg-3">
                <!-- Smart Match Info -->
                <div class="filter-section bg-light">
                    <h5 class="filter-title">
                        <i class="fas fa-magic" style="color: var(--accent);"></i>
                        Smart Match Active
                    </h5>
                    <p class="small text-muted mb-0">
                        Our AI analyzes your job description, search criteria, and handyman profiles to find the best matches.
                    </p>
                    <?php if (!empty($job_description)): ?>
                        <div class="mt-3 p-3 bg-white rounded">
                            <small class="text-muted d-block mb-1">Analyzing:</small>
                            <small class="text-primary">"<?php echo htmlspecialchars(substr($job_description, 0, 50)) . '...'; ?>"</small>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="filter-section">
                    <h5 class="filter-title">
                        <i class="fas fa-sliders-h"></i>Filters
                    </h5>
                    
                    <form method="GET" action="" id="filterForm">
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="location" value="<?php echo htmlspecialchars($location); ?>">
                        <input type="hidden" name="skill" value="<?php echo htmlspecialchars($skill_id); ?>">
                        <input type="hidden" name="job_description" value="<?php echo htmlspecialchars($job_description); ?>">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Minimum Rating</label>
                            <select class="form-select" name="min_rating">
                                <option value="">Any Rating</option>
                                <option value="4" <?php echo $min_rating == '4' ? 'selected' : ''; ?>>4+ Stars ⭐⭐⭐⭐</option>
                                <option value="3" <?php echo $min_rating == '3' ? 'selected' : ''; ?>>3+ Stars ⭐⭐⭐</option>
                                <option value="2" <?php echo $min_rating == '2' ? 'selected' : ''; ?>>2+ Stars ⭐⭐</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Max Hourly Rate ($)</label>
                            <input type="range" class="form-range" min="0" max="200" step="10" 
                                   name="max_hourly_rate" value="<?php echo $max_hourly_rate ?: 200; ?>"
                                   oninput="this.nextElementSibling.value = '$' + this.value">
                            <output class="d-block text-center fw-bold text-primary">$<?php echo $max_hourly_rate ?: 200; ?></output>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="verified_only" 
                                       id="verified_only" <?php echo $verified_only ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="verified_only">
                                    Verified Only <i class="fas fa-check-circle text-success"></i>
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="available_only" 
                                       id="available_only" <?php echo $available_only ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="available_only">
                                    Available Now <i class="fas fa-clock text-success"></i>
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Sort By</label>
                            <select class="form-select" name="sort_by">
                                <option value="smart_match" <?php echo $sort_by == 'smart_match' ? 'selected' : ''; ?>>
                                    <i class="fas fa-robot"></i> Smart Match (Recommended)
                                </option>
                                <option value="rating_desc" <?php echo $sort_by == 'rating_desc' ? 'selected' : ''; ?>>Highest Rated</option>
                                <option value="price_asc" <?php echo $sort_by == 'price_asc' ? 'selected' : ''; ?>>Price: Low to High</option>
                                <option value="price_desc" <?php echo $sort_by == 'price_desc' ? 'selected' : ''; ?>>Price: High to Low</option>
                                <option value="experience_desc" <?php echo $sort_by == 'experience_desc' ? 'selected' : ''; ?>>Most Experienced</option>
                                <option value="newest" <?php echo $sort_by == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100 mb-2">
                            <i class="fas fa-filter me-2"></i>Apply Filters
                        </button>
                        <a href="<?php echo url('public/search.php'); ?>" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-times me-2"></i>Clear Filters
                        </a>
                    </form>
                </div>
                
                <div class="filter-section bg-light">
                    <h5 class="filter-title">
                        <i class="fas fa-lightbulb" style="color: #ffb703;"></i>
                        Pro Tips
                    </h5>
                    <ul class="small text-muted ps-3 mb-0">
                        <li class="mb-2">✨ Describe your job in detail for better matches</li>
                        <li class="mb-2">✅ Check verified handymen for quality work</li>
                        <li class="mb-2">📸 Look at portfolios and reviews before booking</li>
                        <li>💰 Compare multiple handymen for the best fit</li>
                    </ul>
                </div>
            </div>
            
            <!-- Results -->
            <div class="col-lg-9">
                <!-- Recommendations Section (if available) -->
                <?php if (!empty($recommended_handymen) && $sort_by === 'smart_match' && empty($search) && empty($skill_id)): ?>
                    <div class="recommendation-section">
                        <div class="d-flex align-items-center mb-3">
                            <i class="fas fa-star fa-2x me-3"></i>
                            <div>
                                <h5 class="mb-1">Personalized Recommendations</h5>
                                <p class="mb-0 small opacity-75">Based on homeowners with similar booking history</p>
                            </div>
                        </div>
                        <div class="row g-3">
                            <?php foreach ($recommended_handymen as $rec): ?>
                                <div class="col-md-4">
                                    <div class="recommendation-item">
                                        <?php
                                        $rec_avatar_url = getCleanAvatarUrl(null, $rec['first_name'] ?? '', $rec['last_name'] ?? '');
                                        ?>
                                        <img src="<?php echo $rec_avatar_url; ?>" 
                                             alt="<?php echo htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']); ?>" 
                                             class="recommendation-avatar">
                                        <div class="fw-bold"><?php echo htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']); ?></div>
                                        <div class="small">
                                            <i class="fas fa-star text-warning"></i> 
                                            <?php echo number_format($rec['rating_avg'] ?? 0, 1); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="mb-0">
                            <?php echo count($handymen); ?> Handymen Found
                        </h5>
                        <?php if ($sort_by === 'smart_match' && !empty($job_description)): ?>
                            <small class="text-muted">
                                <i class="fas fa-robot me-1"></i>
                                Sorted by AI relevance score
                            </small>
                        <?php endif; ?>
                    </div>
                    <div class="text-muted small">
                        <i class="fas fa-info-circle me-1"></i>
                        <?php echo $sort_by === 'smart_match' ? 'Best matches first' : 'Sorted by your selection'; ?>
                    </div>
                </div>
                
                <?php if (empty($handymen)): ?>
                    <div class="empty-state">
                        <i class="fas fa-tools"></i>
                        <h4>No Handymen Found</h4>
                        <p class="text-muted">Try adjusting your search filters or describe your job differently</p>
                        <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary">
                            <i class="fas fa-redo-alt me-2"></i>Clear Filters
                        </a>
                    </div>
                <?php else: ?>
                    <?php $displayed_ids = []; ?>
                    <?php foreach ($handymen as $handyman): ?>
                        <?php 
                        if (in_array($handyman['id'], $displayed_ids)) {
                            continue;
                        }
                        $displayed_ids[] = $handyman['id'];
                        ?>
                        <div class="handyman-card <?php echo $sort_by === 'smart_match' && ($handyman['relevance_score'] ?? 0) > 70 ? 'smart-match' : ''; ?>" 
                             data-relevance="<?php echo $handyman['relevance_score'] ?? 0; ?>">
                            
                            <?php if ($is_homeowner): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="add_favorite">
                                    <input type="hidden" name="handyman_id" value="<?php echo $handyman['id']; ?>">
                                    <button type="submit" class="favorite-btn <?php echo ($handyman['is_favorite'] ?? 0) ? 'active' : ''; ?>">
                                        <i class="<?php echo ($handyman['is_favorite'] ?? 0) ? 'fas' : 'far'; ?> fa-heart"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <div class="row align-items-center">
                                <div class="col-md-2">
                                    <div class="text-center">
                                        <img src="<?php echo getCleanAvatarUrl($handyman['avatar'] ?? null, $handyman['first_name'] ?? '', $handyman['last_name'] ?? ''); ?>" 
                                             alt="<?php echo htmlspecialchars(($handyman['first_name'] ?? '') . ' ' . ($handyman['last_name'] ?? '')); ?>" 
                                             class="handyman-avatar">
                                        
                                        <?php if ($sort_by === 'smart_match'): ?>
                                            <div class="mt-2">
                                                <span class="relevance-score">
                                                    <i class="fas fa-chart-line me-1"></i>
                                                    <?php echo round($handyman['relevance_score'] ?? 0); ?>% match
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <div class="d-flex align-items-center mb-2 flex-wrap gap-2">
                                        <h5 class="mb-0 me-3">
                                            <?php echo htmlspecialchars(($handyman['first_name'] ?? '') . ' ' . ($handyman['last_name'] ?? '')); ?>
                                        </h5>
                                        
                                        <?php if ($handyman['is_verified'] ?? 0): ?>
                                            <span class="verified-badge">
                                                <i class="fas fa-check-circle"></i>Verified
                                            </span>
                                        <?php else: ?>
                                            <span class="unverified-badge">
                                                <i class="fas fa-clock"></i>Pending
                                            </span>
                                        <?php endif; ?>
                                        
                                        <?php if (($handyman['total_bookings'] ?? 0) > 50): ?>
                                            <span class="ai-badge">
                                                <i class="fas fa-crown"></i> Top Rated
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (!empty($handyman['business_name'])): ?>
                                        <p class="text-primary mb-2">
                                            <i class="fas fa-store me-2"></i>
                                            <?php echo htmlspecialchars($handyman['business_name']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <div class="d-flex flex-wrap gap-3 mb-2">
                                        <span class="text-muted">
                                            <i class="fas fa-map-marker-alt me-1"></i>
                                            <?php echo htmlspecialchars($handyman['location'] ?? 'Location not set'); ?>
                                        </span>
                                        <span class="text-muted">
                                            <i class="fas fa-briefcase me-1"></i>
                                            <?php echo $handyman['years_experience'] ?? 0; ?> years
                                        </span>
                                        <span class="text-success fw-bold">
                                            <i class="fas fa-tag me-1"></i>
                                            $<?php echo $handyman['hourly_rate'] ?? 0; ?>/hr
                                        </span>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <?php if (($handyman['available'] ?? 0) > 0): ?>
                                            <span class="availability-badge available">
                                                <i class="fas fa-check-circle"></i>
                                                Available Now
                                                <?php if (($handyman['available'] ?? 0) > 0): ?>
                                                    <span class="availability-count"><?php echo $handyman['available']; ?> slots</span>
                                                <?php endif; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="availability-badge unavailable">
                                                <i class="fas fa-times-circle"></i>
                                                Check Availability
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="rating-stars mb-2">
                                        <?php 
                                        $rating = round($handyman['rating_avg'] ?? 0);
                                        for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="<?php echo $i <= $rating ? 'fas' : 'far'; ?> fa-star"></i>
                                        <?php endfor; ?>
                                        <span class="ms-2 text-muted">
                                            (<?php echo $handyman['review_count'] ?? 0; ?> reviews)
                                        </span>
                                    </div>
                                    
                                    <?php if (!empty($handyman['skills_list'])): ?>
                                        <div class="mb-2">
                                            <?php 
                                            $skills = explode(', ', $handyman['skills_list']);
                                            foreach (array_slice($skills, 0, 5) as $skill): ?>
                                                <span class="skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                                            <?php endforeach; ?>
                                            <?php if (count($skills) > 5): ?>
                                                <span class="skill-tag">+<?php echo count($skills) - 5; ?> more</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($handyman['bio'])): ?>
                                        <p class="text-muted small">
                                            <?php echo htmlspecialchars(substr($handyman['bio'], 0, 120)) . '...'; ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if ($sort_by === 'smart_match' && ($handyman['relevance_score'] ?? 0) > 70): ?>
                                        <div class="match-explanation">
                                            <i class="fas fa-magic text-warning me-1"></i>
                                            Great match for your job description
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-3 text-end">
                                    <div class="mb-3">
                                        <div class="fw-bold h5"><?php echo $handyman['jobs_completed'] ?? 0; ?></div>
                                        <div class="small text-muted">Jobs Done</div>
                                    </div>
                                    <div class="mb-3">
                                        <div class="fw-bold"><?php echo $handyman['portfolio_count'] ?? 0; ?></div>
                                        <div class="small text-muted">Portfolio Items</div>
                                    </div>
                                    <div class="d-grid gap-2">
                                        <a href="<?php echo url('public/handyman-profile.php?id=' . $handyman['id']); ?>" 
                                           class="btn btn-outline-primary">
                                            <i class="fas fa-user me-2"></i>View Profile
                                        </a>
                                        <?php if ($is_homeowner): ?>
                                            <?php if ($handyman['is_verified'] ?? 0): ?>
                                                <a href="<?php echo url('public/book-handyman.php?id=' . $handyman['id']); ?>" 
                                                   class="btn btn-primary">
                                                    <i class="fas fa-calendar-check me-2"></i>Book Now
                                                </a>
                                            <?php else: ?>
                                                <button class="btn btn-secondary disabled" 
                                                        title="This handyman is not verified yet"
                                                        data-bs-toggle="tooltip">
                                                    <i class="fas fa-ban me-2"></i>Cannot Book
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
    
    $('input[name="max_hourly_rate"]').on('change', function() {
        $('#filterForm').submit();
    });
    
    $('#verified_only, #available_only').on('change', function() {
        $('#filterForm').submit();
    });
    
    $('select[name="sort_by"]').on('change', function() {
        $('#filterForm').submit();
    });
    
    highlightTopMatches();
});

function addSkill(skillName) {
    const select = $('select[name="skill"]');
    const options = select.find('option');
    
    for (let i = 0; i < options.length; i++) {
        if (options[i].text.toLowerCase().includes(skillName.toLowerCase())) {
            select.val(options[i].value);
            $('#filterForm').submit();
            return;
        }
    }
    
    $('input[name="search"]').val(skillName);
    $('#filterForm').submit();
}

function highlightTopMatches() {
    const cards = $('.handyman-card');
    if (cards.length > 0) {
        const scores = cards.map(function() {
            return $(this).data('relevance') || 0;
        }).get();
        
        const maxScore = Math.max(...scores);
        
        cards.each(function() {
            const score = $(this).data('relevance') || 0;
            if (score === maxScore && maxScore > 80) {
                $(this).addClass('smart-match');
            }
        });
    }
}

let typingTimer;
$('textarea[name="job_description"]').on('keyup', function() {
    clearTimeout(typingTimer);
    typingTimer = setTimeout(function() {
        $('#mainSearchForm').submit();
    }, 1500);
});
</script>

<?php
require_once __DIR__ . '/../includes/components/footer.php';
ob_end_flush();
?>
