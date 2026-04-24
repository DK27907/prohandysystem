<?php
// dashboard/admin/portfolio.php
ob_start();
define('PAGE_TITLE', 'Portfolio Management');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;

// Handle deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $item_id = (int)$_POST['item_id'];
    
    $stmt = $pdo->prepare("SELECT image_path FROM handyman_portfolio WHERE id = ?");
    $stmt->execute([$item_id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($item) {
        // Delete file
        if (file_exists($_SERVER['DOCUMENT_ROOT'] . $item['image_path'])) {
            unlink($_SERVER['DOCUMENT_ROOT'] . $item['image_path']);
        }
        
        // Delete from database
        $stmt = $pdo->prepare("DELETE FROM handyman_portfolio WHERE id = ?");
        if ($stmt->execute([$item_id])) {
            logAdminAction('delete', 'portfolio', $item_id, 'Deleted portfolio item');
            $success_message = 'Portfolio item deleted successfully';
        }
    }
}

// Get all portfolio items with handyman info
$stmt = $pdo->query("
    SELECT p.*, 
           u.first_name, u.last_name, u.email,
           hp.business_name
    FROM handyman_portfolio p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
    ORDER BY p.created_at DESC
");
$portfolio_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.portfolio-container {
    padding: 30px;
}

.portfolio-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 25px;
    margin-top: 30px;
}

.portfolio-card {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}

.portfolio-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(0,0,0,0.15);
}

.portfolio-image {
    height: 200px;
    background-size: cover;
    background-position: center;
    position: relative;
}

.portfolio-image .overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(to top, rgba(0,0,0,0.5), transparent);
    opacity: 0;
    transition: opacity 0.3s;
    display: flex;
    align-items: flex-end;
    justify-content: flex-end;
    padding: 15px;
}

.portfolio-card:hover .overlay {
    opacity: 1;
}

.portfolio-content {
    padding: 20px;
}

.portfolio-title {
    font-size: 1.1rem;
    font-weight: 600;
    margin-bottom: 5px;
}

.portfolio-handyman {
    color: #667eea;
    font-size: 0.9rem;
    margin-bottom: 10px;
}

.portfolio-description {
    color: #6c757d;
    font-size: 0.9rem;
    margin-bottom: 15px;
    line-height: 1.5;
}

.portfolio-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 15px;
    border-top: 1px solid #e9ecef;
}

.portfolio-date {
    font-size: 0.8rem;
    color: #95a5a6;
}

.portfolio-actions {
    display: flex;
    gap: 10px;
}

.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    padding: 20px;
    color: white;
    margin-bottom: 20px;
}

.stats-card .value {
    font-size: 2rem;
    font-weight: 700;
}

.stats-card .label {
    font-size: 0.9rem;
    opacity: 0.9;
}
</style>

<div class="portfolio-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>
            <i class="fas fa-images me-2"></i>
            Portfolio Management
        </h2>
    </div>

    <?php if (isset($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stats-card">
                <div class="value"><?php echo count($portfolio_items); ?></div>
                <div class="label">Total Items</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                <div class="value">
                    <?php
                    $unique_handymen = array_unique(array_column($portfolio_items, 'user_id'));
                    echo count($unique_handymen);
                    ?>
                </div>
                <div class="label">Handymen</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                <div class="value">
                    <?php
                    $total_views = array_sum(array_column($portfolio_items, 'views_count'));
                    echo number_format($total_views);
                    ?>
                </div>
                <div class="label">Total Views</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card" style="background: linear-gradient(135deg, #17a2b8 0%, #0dcaf0 100%);">
                <div class="value">
                    <?php
                    $total_likes = array_sum(array_column($portfolio_items, 'likes_count'));
                    echo number_format($total_likes);
                    ?>
                </div>
                <div class="label">Total Likes</div>
            </div>
        </div>
    </div>

    <?php if (empty($portfolio_items)): ?>
        <div class="text-center py-5">
            <i class="fas fa-images fa-4x text-muted mb-3"></i>
            <h5>No portfolio items found</h5>
            <p class="text-muted">Handymen haven't uploaded any portfolio items yet</p>
        </div>
    <?php else: ?>
        <div class="portfolio-grid">
            <?php foreach ($portfolio_items as $item): ?>
                <div class="portfolio-card">
                    <div class="portfolio-image" style="background-image: url('<?php echo htmlspecialchars($item['image_path'] ?? '/assets/images/placeholder.jpg'); ?>')">
                        <div class="overlay">
                            <a href="<?php echo htmlspecialchars($item['image_path']); ?>" target="_blank" class="btn btn-sm btn-light">
                                <i class="fas fa-eye"></i>
                            </a>
                        </div>
                    </div>
                    <div class="portfolio-content">
                        <div class="portfolio-title">
                            <?php echo htmlspecialchars($item['title'] ?: 'Untitled'); ?>
                        </div>
                        <div class="portfolio-handyman">
                            <i class="fas fa-user me-1"></i>
                            <?php echo htmlspecialchars($item['first_name'] . ' ' . $item['last_name']); ?>
                            <?php if ($item['business_name']): ?>
                                <br><small><?php echo htmlspecialchars($item['business_name']); ?></small>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($item['description'])): ?>
                            <div class="portfolio-description">
                                <?php echo nl2br(htmlspecialchars(substr($item['description'], 0, 100))); ?>
                                <?php if (strlen($item['description']) > 100): ?>...<?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="portfolio-meta">
                            <div class="portfolio-date">
                                <i class="far fa-calendar me-1"></i>
                                <?php echo date('M d, Y', strtotime($item['created_at'])); ?>
                            </div>
                            <div class="portfolio-stats">
                                <span class="me-2" title="Views">
                                    <i class="far fa-eye"></i> <?php echo (int)$item['views_count']; ?>
                                </span>
                                <span title="Likes">
                                    <i class="far fa-heart"></i> <?php echo (int)$item['likes_count']; ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="portfolio-actions mt-3">
                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this item?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">
                                    <i class="fas fa-trash me-1"></i> Delete
                                </button>
                            </form>
                            <a href="view-handyman.php?id=<?php echo $item['user_id']; ?>" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-user me-1"></i> View Handyman
                            </a>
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