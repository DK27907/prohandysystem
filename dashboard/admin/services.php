<?php
// dashboard/admin/services.php
ob_start();
define('PAGE_TITLE', 'Service Management');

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

// Define base URL
$base_url = '/handyman_platform';

$success_message = '';
$error_message = '';

// First, let's check if the services table exists, if not create it
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `services` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `description` TEXT,
            `category` VARCHAR(50),
            `icon` VARCHAR(50) DEFAULT 'fas fa-tools',
            `status` ENUM('active', 'inactive') DEFAULT 'active',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_category` (`category`),
            INDEX `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    
    // Insert default services if table is empty
    $count = $pdo->query("SELECT COUNT(*) FROM services")->fetchColumn();
    if ($count == 0) {
        $pdo->exec("
            INSERT INTO `services` (`name`, `description`, `category`, `icon`) VALUES
            ('Plumbing', 'Pipe installation, repairs, and maintenance', 'Plumbing', 'fas fa-wrench'),
            ('Electrical', 'Electrical wiring, fixtures, and repairs', 'Electrical', 'fas fa-bolt'),
            ('Carpentry', 'Woodwork, furniture assembly, and repairs', 'Carpentry', 'fas fa-hammer'),
            ('Painting', 'Interior and exterior painting services', 'Painting', 'fas fa-paint-brush'),
            ('HVAC', 'Heating, ventilation, and air conditioning', 'HVAC', 'fas fa-wind'),
            ('Landscaping', 'Garden maintenance and landscaping', 'Gardening', 'fas fa-tree');
        ");
    }
} catch (PDOException $e) {
    error_log("Error creating services table: " . $e->getMessage());
}

// Check what columns exist in handyman_skills table
$skill_columns = [];
$handyman_skills_exists = false;
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('handyman_skills', $tables)) {
        $handyman_skills_exists = true;
        $columns = $pdo->query("SHOW COLUMNS FROM handyman_skills")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            $skill_columns[] = $col['Field'];
        }
    }
} catch (PDOException $e) {
    error_log("Error checking handyman_skills table: " . $e->getMessage());
}

// Determine the correct column name for service reference
$service_ref_column = 'service_id'; // default
if ($handyman_skills_exists) {
    if (in_array('service_id', $skill_columns)) {
        $service_ref_column = 'service_id';
    } elseif (in_array('serviceid', $skill_columns)) {
        $service_ref_column = 'serviceid';
    } elseif (in_array('skill_id', $skill_columns)) {
        $service_ref_column = 'skill_id';
    } elseif (in_array('skillid', $skill_columns)) {
        $service_ref_column = 'skillid';
    }
}

// Handle add/edit/delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $name = trim($_POST['name'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $icon = trim($_POST['icon'] ?? 'fas fa-tools');
                
                if (empty($name)) {
                    $error_message = 'Service name is required';
                } else {
                    try {
                        $stmt = $pdo->prepare("
                            INSERT INTO services (name, description, category, icon, created_at) 
                            VALUES (?, ?, ?, ?, NOW())
                        ");
                        if ($stmt->execute([$name, $description, $category, $icon])) {
                            $new_id = $pdo->lastInsertId();
                            if (function_exists('logActivity')) {
                                logActivity($_SESSION['user_id'], 'create_service', "Added service: {$name}");
                            }
                            $success_message = 'Service added successfully';
                        } else {
                            $error_message = 'Failed to add service';
                        }
                    } catch (PDOException $e) {
                        $error_message = 'Database error: ' . $e->getMessage();
                        error_log("Error adding service: " . $e->getMessage());
                    }
                }
                break;
                
            case 'edit':
                $id = (int)$_POST['id'];
                $name = trim($_POST['name'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $icon = trim($_POST['icon'] ?? 'fas fa-tools');
                $status = $_POST['status'] ?? 'active';
                
                if (empty($name)) {
                    $error_message = 'Service name is required';
                } else {
                    try {
                        $stmt = $pdo->prepare("
                            UPDATE services 
                            SET name = ?, description = ?, category = ?, icon = ?, status = ?
                            WHERE id = ?
                        ");
                        if ($stmt->execute([$name, $description, $category, $icon, $status, $id])) {
                            if (function_exists('logActivity')) {
                                logActivity($_SESSION['user_id'], 'update_service', "Updated service: {$name}");
                            }
                            $success_message = 'Service updated successfully';
                        } else {
                            $error_message = 'Failed to update service';
                        }
                    } catch (PDOException $e) {
                        $error_message = 'Database error: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                
                try {
                    // Check if service is in use
                    $in_use = false;
                    if ($handyman_skills_exists) {
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM handyman_skills WHERE {$service_ref_column} = ?");
                        $stmt->execute([$id]);
                        $in_use = $stmt->fetchColumn() > 0;
                    }
                    
                    if ($in_use) {
                        $error_message = 'Cannot delete service that is assigned to handymen';
                    } else {
                        $stmt = $pdo->prepare("DELETE FROM services WHERE id = ?");
                        if ($stmt->execute([$id])) {
                            if (function_exists('logActivity')) {
                                logActivity($_SESSION['user_id'], 'delete_service', 'Deleted service ID: ' . $id);
                            }
                            $success_message = 'Service deleted successfully';
                        } else {
                            $error_message = 'Failed to delete service';
                        }
                    }
                } catch (PDOException $e) {
                    $error_message = 'Database error: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get all services with handyman count
$services = [];
try {
    if ($handyman_skills_exists) {
        $sql = "SELECT s.*, 
                       (SELECT COUNT(*) FROM handyman_skills WHERE {$service_ref_column} = s.id) as handyman_count
                FROM services s
                ORDER BY s.category, s.name";
    } else {
        $sql = "SELECT s.*, 0 as handyman_count
                FROM services s
                ORDER BY s.category, s.name";
    }
    
    $stmt = $pdo->query($sql);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching services: " . $e->getMessage());
    $services = [];
    $error_message = 'Error loading services: ' . $e->getMessage();
}

// Get unique categories
$categories = [];
foreach ($services as $service) {
    if (!empty($service['category']) && !in_array($service['category'], $categories)) {
        $categories[] = $service['category'];
    }
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.services-container { padding: 30px; }

.nav-menu {
    background: white;
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.nav-menu-item {
    display: inline-flex;
    align-items: center;
    padding: 12px 24px;
    margin: 0 2px;
    border-radius: 12px;
    color: #2c3e50;
    text-decoration: none;
    transition: all 0.3s;
    font-weight: 500;
}
.nav-menu-item i { margin-right: 8px; font-size: 1.1rem; }
.nav-menu-item:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}
.nav-menu-item.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.service-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}
.service-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}
.service-card.active { border-left-color: #28a745; }
.service-card.inactive { border-left-color: #dc3545; opacity: 0.7; }

.service-icon {
    width: 60px;
    height: 60px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    margin-bottom: 15px;
}

.service-name { font-size: 1.2rem; font-weight: 600; margin-bottom: 5px; }
.service-category {
    display: inline-block;
    padding: 3px 10px;
    background: #e9ecef;
    border-radius: 20px;
    font-size: 12px;
    margin-bottom: 10px;
}
.service-description {
    color: #6c757d;
    font-size: 0.9rem;
    margin-bottom: 15px;
}

.service-stats {
    display: flex;
    gap: 15px;
    margin-bottom: 15px;
}
.service-stat {
    text-align: center;
    background: #f8f9fa;
    padding: 8px;
    border-radius: 10px;
    flex: 1;
}
.service-stat .value {
    font-size: 1.2rem;
    font-weight: 700;
    color: #667eea;
}
.service-stat .label {
    font-size: 0.7rem;
    color: #6c757d;
    text-transform: uppercase;
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}
.btn-edit {
    background: #17a2b8;
    color: white;
    border: none;
    padding: 8px 15px;
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.3s;
}
.btn-edit:hover {
    background: #138496;
    transform: translateY(-2px);
}
.btn-delete {
    background: #dc3545;
    color: white;
    border: none;
    padding: 8px 15px;
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.3s;
}
.btn-delete:hover {
    background: #c82333;
    transform: translateY(-2px);
}

.category-header {
    margin: 30px 0 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}
.category-header h3 {
    font-size: 1.5rem;
    font-weight: 600;
    color: #495057;
}

.icon-selector {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 10px;
    margin-top: 10px;
}
.icon-option {
    text-align: center;
    padding: 10px;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s;
}
.icon-option:hover {
    background: #667eea;
    color: white;
    border-color: #667eea;
}
.icon-option.selected {
    background: #667eea;
    color: white;
    border-color: #667eea;
}
.icon-option i { font-size: 1.5rem; margin-bottom: 5px; }
.icon-option span { font-size: 0.7rem; display: block; }
</style>

<div class="services-container">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/admin/dashboard.php" class="nav-menu-item">
            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/profile.php" class="nav-menu-item">
            <i class="fas fa-user me-2"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item">
            <i class="fas fa-cog me-2"></i>Settings
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users me-2"></i>Users
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/services.php" class="nav-menu-item active">
            <i class="fas fa-tools me-2"></i>Services
        </a>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-tools me-2"></i>Service Management</h2>
        <button class="btn btn-primary rounded-pill px-4" onclick="showAddModal()">
            <i class="fas fa-plus me-2"></i>Add New Service
        </button>
    </div>

    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($services)): ?>
        <div class="text-center py-5">
            <i class="fas fa-tools fa-4x text-muted mb-3"></i>
            <h5>No services found</h5>
            <p class="text-muted">Click "Add New Service" to get started</p>
            <button class="btn btn-primary mt-3" onclick="showAddModal()">
                <i class="fas fa-plus me-2"></i>Add Your First Service
            </button>
        </div>
    <?php else: ?>
        <?php 
        $current_category = '';
        foreach ($services as $service): 
            if ($service['category'] != $current_category):
                $current_category = $service['category'];
        ?>
            <div class="category-header">
                <h3><?php echo htmlspecialchars($current_category ?: 'Uncategorized'); ?></h3>
            </div>
        <?php endif; ?>
        
            <div class="service-card <?php echo $service['status'] ?? 'active'; ?>">
                <div class="row">
                    <div class="col-md-8">
                        <div class="service-icon">
                            <i class="<?php echo htmlspecialchars($service['icon'] ?: 'fas fa-tools'); ?>"></i>
                        </div>
                        <div class="service-name"><?php echo htmlspecialchars($service['name']); ?></div>
                        <div class="service-category"><?php echo htmlspecialchars($service['category'] ?: 'Uncategorized'); ?></div>
                        <div class="service-description">
                            <?php echo nl2br(htmlspecialchars($service['description'] ?: 'No description')); ?>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="service-stats">
                            <div class="service-stat">
                                <div class="value"><?php echo $service['handyman_count'] ?? 0; ?></div>
                                <div class="label">Handymen</div>
                            </div>
                            <div class="service-stat">
                                <div class="value"><?php echo ucfirst($service['status'] ?? 'active'); ?></div>
                                <div class="label">Status</div>
                            </div>
                        </div>
                        
                        <div class="action-buttons">
                            <button class="btn-edit" onclick="showEditModal(<?php echo htmlspecialchars(json_encode($service)); ?>)">
                                <i class="fas fa-edit me-1"></i> Edit
                            </button>
                            <?php if (($service['handyman_count'] ?? 0) == 0): ?>
                                <button class="btn-delete" onclick="deleteService(<?php echo $service['id']; ?>)">
                                    <i class="fas fa-trash me-1"></i> Delete
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Add Service Modal -->
<div class="modal fade" id="addServiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Service</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Service Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <input type="text" name="category" class="form-control" 
                               placeholder="e.g., Plumbing, Electrical, General">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Icon</label>
                        <input type="text" name="icon" class="form-control" id="iconInput" 
                               value="fas fa-tools" placeholder="fas fa-tools">
                        <small class="text-muted">Font Awesome icon class</small>
                    </div>
                    <div class="icon-selector">
                        <div class="icon-option" onclick="selectIcon('fas fa-tools')">
                            <i class="fas fa-tools"></i><span>Tools</span>
                        </div>
                        <div class="icon-option" onclick="selectIcon('fas fa-wrench')">
                            <i class="fas fa-wrench"></i><span>Wrench</span>
                        </div>
                        <div class="icon-option" onclick="selectIcon('fas fa-bolt')">
                            <i class="fas fa-bolt"></i><span>Electrical</span>
                        </div>
                        <div class="icon-option" onclick="selectIcon('fas fa-water')">
                            <i class="fas fa-water"></i><span>Plumbing</span>
                        </div>
                        <div class="icon-option" onclick="selectIcon('fas fa-paint-brush')">
                            <i class="fas fa-paint-brush"></i><span>Painting</span>
                        </div>
                        <div class="icon-option" onclick="selectIcon('fas fa-hammer')">
                            <i class="fas fa-hammer"></i><span>Hammer</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Service</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Service Modal -->
<div class="modal fade" id="editServiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Service</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Service Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <input type="text" name="category" id="edit_category" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Icon</label>
                        <input type="text" name="icon" id="edit_icon" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_status" class="form-control">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Service</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display:none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="deleteId">
</form>

<script>
function showAddModal() {
    new bootstrap.Modal(document.getElementById('addServiceModal')).show();
}

function showEditModal(service) {
    document.getElementById('edit_id').value = service.id;
    document.getElementById('edit_name').value = service.name || '';
    document.getElementById('edit_category').value = service.category || '';
    document.getElementById('edit_description').value = service.description || '';
    document.getElementById('edit_icon').value = service.icon || 'fas fa-tools';
    document.getElementById('edit_status').value = service.status || 'active';
    
    new bootstrap.Modal(document.getElementById('editServiceModal')).show();
}

function deleteService(id) {
    if (confirm('Are you sure you want to delete this service? This action cannot be undone.')) {
        document.getElementById('deleteId').value = id;
        document.getElementById('deleteForm').submit();
    }
}

function selectIcon(iconClass) {
    document.getElementById('iconInput').value = iconClass;
    
    // Update selected state
    document.querySelectorAll('.icon-option').forEach(opt => {
        opt.classList.remove('selected');
    });
    event.currentTarget.classList.add('selected');
}
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>