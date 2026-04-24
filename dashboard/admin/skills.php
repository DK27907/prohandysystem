<?php
// dashboard/admin/skills.php
ob_start();
define('PAGE_TITLE', 'Skills Management');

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

$success_message = '';
$error_message = '';

// Get all skills with handyman counts
$stmt = $pdo->query("
    SELECT s.*, 
           COUNT(hs.handyman_id) as handyman_count,
           GROUP_CONCAT(DISTINCT hs.handyman_id) as handyman_ids
    FROM services s
    LEFT JOIN handyman_skills hs ON s.id = hs.service_id
    GROUP BY s.id
    ORDER BY s.category, s.name
");
$skills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get top handymen by skills
$stmt = $pdo->query("
    SELECT u.id, u.first_name, u.last_name, u.email,
           COUNT(hs.service_id) as skill_count,
           hp.business_name, hp.is_verified
    FROM users u
    JOIN handyman_skills hs ON u.id = hs.handyman_id
    LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
    WHERE u.user_type = 'handyman' AND u.deleted_at IS NULL
    GROUP BY u.id
    ORDER BY skill_count DESC
    LIMIT 10
");
$top_handymen = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.skills-container {
    padding: 30px;
}

.skills-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.skill-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.skill-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}

.skill-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #667eea, #764ba2);
}

.skill-icon {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    margin-bottom: 15px;
}

.skill-name {
    font-size: 1.2rem;
    font-weight: 600;
    margin-bottom: 5px;
}

.skill-category {
    color: #667eea;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 10px;
}

.skill-stats {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 15px 0;
    padding: 15px 0;
    border-top: 1px solid #e9ecef;
    border-bottom: 1px solid #e9ecef;
}

.skill-stat {
    text-align: center;
    flex: 1;
}

.skill-stat .value {
    font-size: 1.5rem;
    font-weight: 700;
    color: #667eea;
}

.skill-stat .label {
    font-size: 0.8rem;
    color: #6c757d;
}

.skill-handymen {
    max-height: 150px;
    overflow-y: auto;
    margin: 10px 0;
}

.handyman-item {
    display: flex;
    align-items: center;
    padding: 8px;
    border-radius: 8px;
    transition: all 0.3s;
}

.handyman-item:hover {
    background: #f8f9fa;
}

.handyman-avatar {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 12px;
    font-weight: 600;
    margin-right: 10px;
}

.handyman-info {
    flex: 1;
    font-size: 0.9rem;
}

.handyman-info .name {
    font-weight: 600;
}

.handyman-info .email {
    font-size: 0.8rem;
    color: #6c757d;
}

.verified-badge {
    color: #28a745;
    font-size: 0.8rem;
}

.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    padding: 25px;
    color: white;
    margin-bottom: 20px;
}

.stats-card .value {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.stats-card .label {
    font-size: 1rem;
    opacity: 0.9;
}

.top-handyman-card {
    background: white;
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 10px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.05);
    transition: all 0.3s;
}

.top-handyman-card:hover {
    transform: translateX(5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.top-handyman-card .rank {
    width: 30px;
    height: 30px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 700;
    font-size: 14px;
}
</style>

<div class="skills-container">
    <div class="row">
        <div class="col-md-8">
            <h2 class="mb-4">
                <i class="fas fa-tools me-2"></i>
                Skills Management
            </h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="services.php" class="btn btn-primary rounded-pill px-4">
                <i class="fas fa-cog me-2"></i>Manage Services
            </a>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="stats-card">
                <div class="value"><?php echo count($skills); ?></div>
                <div class="label">Total Skills</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                <div class="value">
                    <?php
                    $total_assignments = array_sum(array_column($skills, 'handyman_count'));
                    echo $total_assignments;
                    ?>
                </div>
                <div class="label">Total Assignments</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                <div class="value">
                    <?php
                    $avg_per_handyman = $total_assignments / max(count($top_handymen), 1);
                    echo number_format($avg_per_handyman, 1);
                    ?>
                </div>
                <div class="label">Avg per Handyman</div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <!-- Skills Grid -->
            <div class="skills-grid">
                <?php foreach ($skills as $skill): ?>
                    <div class="skill-card">
                        <div class="skill-icon">
                            <i class="<?php echo htmlspecialchars($skill['icon'] ?: 'fas fa-tools'); ?>"></i>
                        </div>
                        <div class="skill-name"><?php echo htmlspecialchars($skill['name']); ?></div>
                        <div class="skill-category"><?php echo htmlspecialchars($skill['category'] ?: 'General'); ?></div>
                        
                        <div class="skill-stats">
                            <div class="skill-stat">
                                <div class="value"><?php echo $skill['handyman_count']; ?></div>
                                <div class="label">Handymen</div>
                            </div>
                            <div class="skill-stat">
                                <div class="value"><?php echo $skill['id']; ?></div>
                                <div class="label">Skill ID</div>
                            </div>
                        </div>
                        
                        <?php if ($skill['handyman_count'] > 0): ?>
                            <div class="skill-handymen">
                                <?php
                                $handyman_ids = explode(',', $skill['handyman_ids']);
                                $limit = 3;
                                foreach (array_slice($handyman_ids, 0, $limit) as $hid):
                                    $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                                    $stmt->execute([$hid]);
                                    $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
                                    if ($handyman):
                                ?>
                                    <div class="handyman-item">
                                        <div class="handyman-avatar">
                                            <?php echo strtoupper(substr($handyman['first_name'], 0, 1) . substr($handyman['last_name'], 0, 1)); ?>
                                        </div>
                                        <div class="handyman-info">
                                            <span class="name"><?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?></span>
                                        </div>
                                    </div>
                                <?php 
                                    endif;
                                endforeach; 
                                ?>
                                <?php if (count($handyman_ids) > $limit): ?>
                                    <div class="text-center text-muted small">
                                        +<?php echo count($handyman_ids) - $limit; ?> more
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center text-muted py-3">
                                <i class="fas fa-info-circle"></i> No handymen assigned yet
                            </div>
                        <?php endif; ?>
                        
                        <div class="mt-3">
                            <a href="view-skill.php?id=<?php echo $skill['id']; ?>" class="btn btn-sm btn-outline-primary w-100">
                                View Details
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Top Handymen -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-crown text-warning me-2"></i>
                        Top Skilled Handymen
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($top_handymen)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-user-slash fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No handymen with skills yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($top_handymen as $index => $handyman): ?>
                            <div class="top-handyman-card">
                                <div class="d-flex align-items-center">
                                    <div class="rank me-3"><?php echo $index + 1; ?></div>
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?></strong>
                                                <?php if ($handyman['is_verified']): ?>
                                                    <i class="fas fa-check-circle verified-badge ms-1" title="Verified"></i>
                                                <?php endif; ?>
                                                <div class="small text-muted"><?php echo htmlspecialchars($handyman['email']); ?></div>
                                            </div>
                                            <div class="text-center">
                                                <span class="badge bg-primary rounded-pill"><?php echo $handyman['skill_count']; ?></span>
                                                <div class="small text-muted">skills</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-white border-0 py-3">
                    <a href="handymen.php" class="btn btn-outline-primary w-100">
                        View All Handymen
                    </a>
                </div>
            </div>
            
            <!-- Category Distribution -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie text-primary me-2"></i>
                        Skills by Category
                    </h5>
                </div>
                <div class="card-body">
                    <?php
                    $categories = [];
                    foreach ($skills as $skill) {
                        $cat = $skill['category'] ?: 'Uncategorized';
                        if (!isset($categories[$cat])) {
                            $categories[$cat] = 0;
                        }
                        $categories[$cat]++;
                    }
                    ?>
                    <?php foreach ($categories as $cat => $count): ?>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span><?php echo htmlspecialchars($cat); ?></span>
                            <span class="badge bg-primary rounded-pill"><?php echo $count; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>