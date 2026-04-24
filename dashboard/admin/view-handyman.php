<?php
// dashboard/admin/view-handyman.php
ob_start();
define('PAGE_TITLE', 'View Handyman');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$handyman_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$handyman_id) {
    header('Location: users.php');
    exit();
}

global $pdo;

// Get handyman details
$stmt = $pdo->prepare("
    SELECT u.*, 
           hp.business_name, hp.is_verified, hp.verification_level,
           hp.years_experience, hp.hourly_rate, hp.bio,
           hp.address, hp.city, hp.state, hp.zip_code,
           hp.latitude, hp.longitude, hp.service_area
    FROM users u
    LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
    WHERE u.id = ? AND u.user_type = 'handyman' AND u.deleted_at IS NULL
");
$stmt->execute([$handyman_id]);
$handyman = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$handyman) {
    header('Location: users.php');
    exit();
}

// Get skills
$stmt = $pdo->prepare("
    SELECT s.* 
    FROM handyman_skills hs
    JOIN services s ON hs.service_id = s.id
    WHERE hs.handyman_id = ?
");
$stmt->execute([$handyman_id]);
$skills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get portfolio
$stmt = $pdo->prepare("
    SELECT * FROM handyman_portfolio 
    WHERE user_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$handyman_id]);
$portfolio = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get availability
$stmt = $pdo->prepare("SELECT * FROM handyman_availability WHERE handyman_id = ?");
$stmt->execute([$handyman_id]);
$availability = $stmt->fetch(PDO::FETCH_ASSOC);

// Get documents
$stmt = $pdo->prepare("
    SELECT * FROM verification_documents 
    WHERE user_id = ? 
    ORDER BY uploaded_at DESC
");
$stmt->execute([$handyman_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3>Handyman Profile: <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?></h3>
                </div>
                <div class="card-body">
                    <!-- Add your profile view HTML here -->
                    <p>Profile view coming soon...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>