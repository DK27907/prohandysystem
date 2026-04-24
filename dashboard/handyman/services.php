<?php
// dashboard/handyman/services.php
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Services');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add_service':
                    // Add new service - either existing or custom
                    $service_type = $_POST['service_type'] ?? 'existing';
                    
                    if ($service_type === 'existing') {
                        // Add existing service
                        $skill_id = $_POST['skill_id'] ?? 0;
                        $experience_level = $_POST['experience_level'] ?? 'intermediate';
                        
                        if ($skill_id > 0) {
                            // Check if handyman already has this skill
                            $checkStmt = $pdo->prepare("SELECT id FROM handyman_skills WHERE handyman_id = ? AND skill_id = ?");
                            $checkStmt->execute([$user_id, $skill_id]);
                            
                            if ($checkStmt->rowCount() == 0) {
                                $stmt = $pdo->prepare("
                                    INSERT INTO handyman_skills (handyman_id, skill_id, experience_level, created_at)
                                    VALUES (?, ?, ?, NOW())
                                ");
                                $result = $stmt->execute([$user_id, $skill_id, $experience_level]);
                                
                                if ($result) {
                                    $message = 'Service added successfully!';
                                    $message_type = 'success';
                                } else {
                                    $message = 'Failed to add service.';
                                    $message_type = 'danger';
                                }
                            } else {
                                $message = 'You already offer this service.';
                                $message_type = 'warning';
                            }
                        } else {
                            $message = 'Please select a service.';
                            $message_type = 'warning';
                        }
                    } else {
                        // Add custom service
                        $custom_service_name = $_POST['custom_service_name'] ?? '';
                        $custom_category = $_POST['custom_category'] ?? 'Other';
                        $custom_description = $_POST['custom_description'] ?? '';
                        $custom_icon = $_POST['custom_icon'] ?? 'fas fa-tools';
                        $experience_level = $_POST['experience_level_custom'] ?? 'intermediate';
                        
                        if (!empty($custom_service_name)) {
                            // First, insert the new service into services table
                            $insertServiceStmt = $pdo->prepare("
                                INSERT INTO services (name, description, category, icon, status, created_at)
                                VALUES (?, ?, ?, ?, 'active', NOW())
                            ");
                            $serviceResult = $insertServiceStmt->execute([
                                $custom_service_name, 
                                $custom_description, 
                                $custom_category, 
                                $custom_icon
                            ]);
                            
                            if ($serviceResult) {
                                $new_skill_id = $pdo->lastInsertId();
                                
                                // Now add to handyman_skills
                                $stmt = $pdo->prepare("
                                    INSERT INTO handyman_skills (handyman_id, skill_id, experience_level, created_at)
                                    VALUES (?, ?, ?, NOW())
                                ");
                                $result = $stmt->execute([$user_id, $new_skill_id, $experience_level]);
                                
                                if ($result) {
                                    $message = 'Custom service added successfully!';
                                    $message_type = 'success';
                                } else {
                                    $message = 'Failed to add custom service.';
                                    $message_type = 'danger';
                                }
                            } else {
                                $message = 'Failed to create custom service.';
                                $message_type = 'danger';
                            }
                        } else {
                            $message = 'Please enter a service name.';
                            $message_type = 'warning';
                        }
                    }
                    break;
                    
                case 'update_service':
                    // Update existing service
                    $id = $_POST['id'] ?? 0;
                    $skill_id = $_POST['skill_id'] ?? 0;
                    $experience_level = $_POST['experience_level'] ?? 'intermediate';
                    
                    if ($id > 0 && $skill_id > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE handyman_skills 
                            SET skill_id = ?, experience_level = ?
                            WHERE id = ? AND handyman_id = ?
                        ");
                        $result = $stmt->execute([$skill_id, $experience_level, $id, $user_id]);
                        
                        if ($result) {
                            $message = 'Service updated successfully!';
                            $message_type = 'success';
                        } else {
                            $message = 'Failed to update service.';
                            $message_type = 'danger';
                        }
                    }
                    break;
                    
                case 'delete_service':
                    // Delete service
                    $id = $_POST['id'] ?? 0;
                    
                    if ($id > 0) {
                        $stmt = $pdo->prepare("DELETE FROM handyman_skills WHERE id = ? AND handyman_id = ?");
                        $result = $stmt->execute([$id, $user_id]);
                        
                        if ($result) {
                            $message = 'Service deleted successfully!';
                            $message_type = 'success';
                        } else {
                            $message = 'Failed to delete service.';
                            $message_type = 'danger';
                        }
                    }
                    break;
                    
                case 'add_multiple_services':
                    // Add multiple services at once
                    $service_ids = $_POST['service_ids'] ?? [];
                    $experience_level = $_POST['experience_level_multiple'] ?? 'intermediate';
                    
                    if (!empty($service_ids)) {
                        $success_count = 0;
                        $existing_count = 0;
                        
                        foreach ($service_ids as $skill_id) {
                            // Check if handyman already has this skill
                            $checkStmt = $pdo->prepare("SELECT id FROM handyman_skills WHERE handyman_id = ? AND skill_id = ?");
                            $checkStmt->execute([$user_id, $skill_id]);
                            
                            if ($checkStmt->rowCount() == 0) {
                                $stmt = $pdo->prepare("
                                    INSERT INTO handyman_skills (handyman_id, skill_id, experience_level, created_at)
                                    VALUES (?, ?, ?, NOW())
                                ");
                                $result = $stmt->execute([$user_id, $skill_id, $experience_level]);
                                
                                if ($result) {
                                    $success_count++;
                                }
                            } else {
                                $existing_count++;
                            }
                        }
                        
                        if ($success_count > 0) {
                            $message = "$success_count service(s) added successfully.";
                            if ($existing_count > 0) {
                                $message .= " $existing_count service(s) were already in your list.";
                            }
                            $message_type = 'success';
                        } else {
                            $message = 'No new services were added. They might already exist in your list.';
                            $message_type = 'warning';
                        }
                    } else {
                        $message = 'Please select at least one service.';
                        $message_type = 'warning';
                    }
                    break;
            }
        }
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'danger';
        error_log("Services error: " . $e->getMessage());
    }
}

// Get all services/skills for this handyman
try {
    // Check if services table exists
    $checkServicesTable = $pdo->query("SHOW TABLES LIKE 'services'");
    if ($checkServicesTable->rowCount() == 0) {
        // Create services table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS services (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                description TEXT,
                category VARCHAR(50),
                icon VARCHAR(50) DEFAULT 'fas fa-tools',
                status ENUM('active','inactive') DEFAULT 'active',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY category (category),
                KEY status (status)
            )
        ");
        
        // Insert some default services
        $defaultServices = [
            ['Plumbing Repair', 'Fix leaks, unclog drains, install fixtures', 'Plumbing', 'fas fa-wrench'],
            ['Electrical Work', 'Install lights, fix outlets, wiring', 'Electrical', 'fas fa-bolt'],
            ['Carpentry', 'Custom furniture, repairs, installations', 'Carpentry', 'fas fa-hammer'],
            ['Painting', 'Interior and exterior painting', 'Painting', 'fas fa-paint-brush'],
            ['HVAC Service', 'AC and heating repair', 'HVAC', 'fas fa-wind'],
            ['Landscaping', 'Garden maintenance, lawn care', 'Landscaping', 'fas fa-tree'],
            ['General Cleaning', 'House cleaning, deep cleaning', 'Cleaning', 'fas fa-broom'],
            ['Appliance Repair', 'Fix refrigerators, washers, dryers', 'Appliance Repair', 'fas fa-tools'],
            ['Moving Help', 'Loading, unloading, packing', 'Moving', 'fas fa-truck'],
            ['General Maintenance', 'Odd jobs and repairs', 'General Maintenance', 'fas fa-tools']
        ];
        
        $insertStmt = $pdo->prepare("INSERT INTO services (name, description, category, icon) VALUES (?, ?, ?, ?)");
        foreach ($defaultServices as $service) {
            $insertStmt->execute($service);
        }
    }
    
    // Get handyman services with joined service data
    $stmt = $pdo->prepare("
        SELECT 
            hs.id,
            hs.handyman_id,
            hs.skill_id,
            hs.experience_level,
            hs.created_at,
            s.name as service_name,
            s.description as service_description,
            s.category,
            s.icon,
            s.status as service_status
        FROM handyman_skills hs
        INNER JOIN services s ON hs.skill_id = s.id
        WHERE hs.handyman_id = ?
        ORDER BY s.category ASC, s.name ASC
    ");
    $stmt->execute([$user_id]);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all available services from services table (active only)
    $availStmt = $pdo->prepare("
        SELECT id, name, description, category, icon 
        FROM services 
        WHERE status = 'active'
        ORDER BY category, name
    ");
    $availStmt->execute();
    $availableServices = $availStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group available services by category
    $servicesByCategory = [];
    foreach ($availableServices as $service) {
        $category = $service['category'] ?? 'Uncategorized';
        if (!isset($servicesByCategory[$category])) {
            $servicesByCategory[$category] = [];
        }
        $servicesByCategory[$category][] = $service;
    }
    
    // Get unique categories from user's services for filter
    $unique_categories = [];
    foreach ($services as $service) {
        if (!empty($service['category']) && !in_array($service['category'], $unique_categories)) {
            $unique_categories[] = $service['category'];
        }
    }
    sort($unique_categories);
    
    // Get popular icon options
    $iconOptions = [
        'fas fa-wrench' => 'Wrench',
        'fas fa-bolt' => 'Bolt',
        'fas fa-hammer' => 'Hammer',
        'fas fa-paint-brush' => 'Paint Brush',
        'fas fa-wind' => 'Wind',
        'fas fa-tree' => 'Tree',
        'fas fa-broom' => 'Broom',
        'fas fa-tools' => 'Tools',
        'fas fa-truck' => 'Truck',
        'fas fa-cog' => 'Cog',
        'fas fa-water' => 'Water',
        'fas fa-fire' => 'Fire',
        'fas fa-snowflake' => 'Snowflake',
        'fas fa-plug' => 'Plug',
        'fas fa-lightbulb' => 'Lightbulb'
    ];
    
} catch (PDOException $e) {
    error_log("Services query error: " . $e->getMessage());
    $services = [];
    $availableServices = [];
    $servicesByCategory = [];
    $unique_categories = [];
    $iconOptions = [];
}

require_once '../../includes/components/header.php';
?>

<style>
:root {
    --services-primary: #4361ee;
    --services-success: #06d6a0;
    --services-warning: #ffb703;
    --services-danger: #ef476f;
    --services-info: #4cc9f0;
    --services-light: #f8f9fa;
    --services-dark: #2b2d42;
    --services-darker: #1e1e2e;
    --services-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --services-shadow: 0 10px 40px rgba(0,0,0,0.08);
    --services-shadow-hover: 0 20px 50px rgba(102,126,234,0.2);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: #f5f7fb;
    color: var(--services-dark);
}

.services-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

/* Header Styles */
.services-header {
    background: var(--services-gradient);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 20px 40px rgba(102,126,234,0.3);
}

.services-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

.services-header::after {
    content: '';
    position: absolute;
    bottom: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: rotate 25s linear infinite reverse;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.header-icon {
    width: 90px;
    height: 90px;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(10px);
    border-radius: 25px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.8rem;
    margin-bottom: 20px;
    border: 2px solid rgba(255,255,255,0.3);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

/* Stats Cards */
.stat-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: var(--services-shadow);
    transition: all 0.3s ease;
    height: 100%;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(0,0,0,0.03);
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--services-gradient);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--services-shadow-hover);
}

.stat-card:hover::before {
    opacity: 1;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    margin-bottom: 20px;
    background: var(--services-gradient);
    color: white;
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.stat-value {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 5px;
    color: var(--services-dark);
    line-height: 1.2;
}

.stat-label {
    color: #6c757d;
    font-size: 0.95rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-weight: 500;
}

/* Quick Action Buttons */
.quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.quick-action-btn {
    padding: 20px;
    border-radius: 20px;
    background: white;
    border: 2px solid transparent;
    box-shadow: var(--services-shadow);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 20px;
    width: 100%;
    cursor: pointer;
    text-align: left;
    border: none;
}

.quick-action-btn:hover {
    transform: translateY(-5px);
    border-color: var(--services-primary);
    box-shadow: var(--services-shadow-hover);
}

.quick-action-icon {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    background: var(--services-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.8rem;
    flex-shrink: 0;
}

.quick-action-content {
    flex: 1;
}

.quick-action-content h4 {
    font-size: 1.2rem;
    font-weight: 600;
    margin-bottom: 5px;
    color: var(--services-dark);
}

.quick-action-content p {
    font-size: 0.9rem;
    color: #6c757d;
    margin: 0;
    line-height: 1.4;
}

/* Service Cards */
.service-card {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: var(--services-shadow);
    transition: all 0.3s ease;
    border: 1px solid rgba(0,0,0,0.03);
    position: relative;
    overflow: hidden;
}

.service-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--services-gradient);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.service-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--services-shadow-hover);
}

.service-card:hover::before {
    opacity: 1;
}

.service-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 15px;
}

.service-title-wrapper {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.service-icon {
    width: 60px;
    height: 60px;
    background: var(--services-gradient);
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.8rem;
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
    flex-shrink: 0;
}

.service-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: var(--services-dark);
    margin-bottom: 5px;
}

.service-category {
    display: inline-block;
    padding: 5px 15px;
    background: rgba(102,126,234,0.1);
    color: var(--services-primary);
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    letter-spacing: 0.3px;
}

.experience-badge {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 600;
    letter-spacing: 0.3px;
}

.experience-badge.beginner {
    background: rgba(67, 97, 238, 0.1);
    color: #4361ee;
    border: 1px solid rgba(67, 97, 238, 0.2);
}

.experience-badge.intermediate {
    background: rgba(6, 214, 160, 0.1);
    color: #06d6a0;
    border: 1px solid rgba(6, 214, 160, 0.2);
}

.experience-badge.expert {
    background: rgba(155, 89, 182, 0.1);
    color: #8e44ad;
    border: 1px solid rgba(155, 89, 182, 0.2);
}

.service-description {
    color: #6c757d;
    margin-bottom: 20px;
    line-height: 1.7;
    font-size: 0.95rem;
    padding: 15px 0;
    border-top: 1px dashed #e9ecef;
    border-bottom: 1px dashed #e9ecef;
}

.service-meta {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
    font-size: 0.95rem;
    color: #6c757d;
    flex-wrap: wrap;
}

.service-meta i {
    margin-right: 8px;
    color: var(--services-primary);
    width: 18px;
}

.service-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    border-top: 1px solid #e9ecef;
    padding-top: 20px;
    margin-top: 5px;
}

.btn-service {
    padding: 12px 25px;
    border-radius: 12px;
    font-size: 0.95rem;
    font-weight: 600;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: none;
    cursor: pointer;
    letter-spacing: 0.3px;
    min-width: 120px;
}

.btn-service i {
    font-size: 1rem;
}

.btn-service.primary {
    background: var(--services-gradient);
    color: white;
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.btn-service.primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102,126,234,0.4);
}

.btn-service.outline {
    background: transparent;
    border: 2px solid var(--services-primary);
    color: var(--services-primary);
}

.btn-service.outline:hover {
    background: var(--services-primary);
    color: white;
    transform: translateY(-2px);
}

.btn-service.success {
    background: var(--services-success);
    color: white;
    box-shadow: 0 5px 15px rgba(6,214,160,0.3);
}

.btn-service.success:hover {
    background: #05c49a;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(6,214,160,0.4);
}

.btn-service.warning {
    background: var(--services-warning);
    color: white;
    box-shadow: 0 5px 15px rgba(255,183,3,0.3);
}

.btn-service.warning:hover {
    background: #f5aa00;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(255,183,3,0.4);
}

.btn-service.danger {
    background: var(--services-danger);
    color: white;
    box-shadow: 0 5px 15px rgba(239,71,111,0.3);
}

.btn-service.danger:hover {
    background: #d64161;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(239,71,111,0.4);
}

.btn-service:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
}

/* Category Filter */
.category-filter {
    background: white;
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: var(--services-shadow);
    border: 1px solid rgba(0,0,0,0.03);
}

.filter-title {
    font-weight: 600;
    margin-bottom: 20px;
    color: var(--services-dark);
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 10px;
}

.filter-title i {
    color: var(--services-primary);
}

.filter-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.filter-btn {
    padding: 12px 25px;
    border-radius: 12px;
    background: var(--services-light);
    color: var(--services-dark);
    text-decoration: none;
    font-size: 0.95rem;
    font-weight: 500;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
    letter-spacing: 0.3px;
    min-width: 120px;
}

.filter-btn:hover {
    background: var(--services-primary);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.filter-btn.active {
    background: var(--services-gradient);
    color: white;
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 80px 20px;
    background: white;
    border-radius: 30px;
    box-shadow: var(--services-shadow);
    border: 1px solid rgba(0,0,0,0.03);
}

.empty-state i {
    font-size: 6rem;
    color: #dee2e6;
    margin-bottom: 25px;
}

.empty-state h3 {
    color: var(--services-dark);
    margin-bottom: 15px;
    font-size: 2rem;
    font-weight: 600;
}

.empty-state p {
    color: #6c757d;
    margin-bottom: 30px;
    max-width: 500px;
    margin-left: auto;
    margin-right: auto;
    font-size: 1.1rem;
    line-height: 1.6;
}

/* Modal Styles - Enhanced for better visibility */
.modal-content.service-modal {
    border: none;
    border-radius: 25px;
    overflow: hidden;
    box-shadow: 0 30px 60px rgba(0,0,0,0.3);
    max-height: 90vh;
    display: flex;
    flex-direction: column;
}

.service-modal .modal-header {
    background: var(--services-gradient);
    color: white;
    padding: 20px 25px;
    border: none;
    flex-shrink: 0;
}

.service-modal .modal-header .modal-title {
    font-size: 1.3rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
}

.service-modal .modal-header .btn-close {
    filter: brightness(0) invert(1);
    opacity: 0.8;
    transition: all 0.3s ease;
}

.service-modal .modal-header .btn-close:hover {
    opacity: 1;
    transform: rotate(90deg);
}

.service-modal .modal-body {
    padding: 25px;
    overflow-y: auto;
    flex: 1;
    background: #ffffff;
    max-height: calc(90vh - 130px);
}

.service-modal .modal-footer {
    padding: 15px 25px;
    background: var(--services-light);
    border-top: 1px solid #e9ecef;
    gap: 15px;
    flex-shrink: 0;
}

/* Form Styles - Improved for better visibility */
.form-group {
    margin-bottom: 20px;
}

.form-label {
    font-weight: 600;
    color: var(--services-dark);
    margin-bottom: 8px;
    display: block;
    font-size: 0.95rem;
}

.form-label i {
    margin-right: 8px;
    color: var(--services-primary);
    width: 20px;
}

.form-control-modern {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    transition: all 0.3s ease;
    font-size: 0.95rem;
    background: white;
    font-family: inherit;
}

.form-control-modern:focus {
    outline: none;
    border-color: var(--services-primary);
    box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
}

.form-control-modern.error {
    border-color: var(--services-danger);
}

.form-control-modern:disabled {
    background: var(--services-light);
    cursor: not-allowed;
}

.form-control-modern::placeholder {
    color: #adb5bd;
}

.form-text {
    font-size: 0.85rem;
    color: #6c757d;
    margin-top: 6px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.form-text i {
    color: var(--services-info);
}

/* Search Box */
.search-box {
    position: relative;
    margin-bottom: 20px;
}

.search-box i {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    color: #adb5bd;
    font-size: 1rem;
    transition: color 0.3s ease;
    z-index: 1;
}

.search-box input {
    padding-left: 45px;
}

.search-box input:focus + i {
    color: var(--services-primary);
}

/* Category Groups - Improved styling */
.category-group {
    margin-bottom: 20px;
    background: white;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #e9ecef;
}

.category-group-title {
    font-weight: 600;
    color: white;
    padding: 12px 16px;
    background: var(--services-gradient);
    margin: 0;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 8px;
}

.category-group-title i {
    font-size: 1rem;
}

.service-option {
    padding: 12px 16px;
    transition: all 0.3s ease;
    border-bottom: 1px solid #e9ecef;
}

.service-option:last-child {
    border-bottom: none;
}

.service-option:hover {
    background: rgba(102,126,234,0.05);
}

.service-option .form-check {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.service-option .form-check-input {
    width: 18px;
    height: 18px;
    margin-top: 2px;
    border: 2px solid #dee2e6;
    transition: all 0.3s ease;
    flex-shrink: 0;
}

.service-option .form-check-input:checked {
    background-color: var(--services-primary);
    border-color: var(--services-primary);
}

.service-option .form-check-label {
    font-weight: 500;
    color: var(--services-dark);
    flex: 1;
    cursor: pointer;
    font-size: 0.95rem;
    line-height: 1.4;
}

.service-option .form-check-label i {
    margin-right: 8px;
    color: var(--services-primary);
    width: 18px;
}

.service-option small {
    color: #6c757d;
    font-size: 0.8rem;
    margin-left: 28px;
    margin-top: 4px;
    display: block;
    line-height: 1.5;
}

/* Service List Container */
.service-list {
    max-height: 350px;
    overflow-y: auto;
    border: 1px solid #e9ecef;
    border-radius: 12px;
    background: white;
}

/* Selected Services List */
.selected-services {
    background: var(--services-light);
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 20px;
    border: 2px dashed var(--services-primary);
}

.selected-services h6 {
    font-size: 0.95rem;
    font-weight: 600;
    color: var(--services-dark);
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.selected-services h6 i {
    color: var(--services-primary);
}

.selected-services-list {
    max-height: 150px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.selected-service-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 12px;
    background: white;
    border-radius: 8px;
    border: 1px solid #e9ecef;
}

.selected-service-item span {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
    font-size: 0.9rem;
}

.selected-service-item i {
    color: var(--services-primary);
}

.selected-service-item .remove-service {
    color: var(--services-danger);
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 1.1rem;
}

.selected-service-item .remove-service:hover {
    transform: scale(1.2);
}

/* Info Box */
.info-box {
    background: var(--services-light);
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    border-left: 4px solid var(--services-primary);
    font-size: 0.9rem;
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.info-box i {
    color: var(--services-primary);
    font-size: 1.1rem;
    flex-shrink: 0;
    margin-top: 2px;
}

.info-box.success {
    border-left-color: var(--services-success);
    background: #f0fff4;
}

.info-box.success i {
    color: var(--services-success);
}

.info-box.warning {
    border-left-color: var(--services-warning);
    background: #fff9e6;
}

.info-box.warning i {
    color: var(--services-warning);
}

.info-box .btn-link {
    color: var(--services-primary);
    text-decoration: none;
    font-weight: 600;
    padding: 0;
    border: none;
    background: none;
    cursor: pointer;
    font-size: 0.9rem;
}

.info-box .btn-link:hover {
    text-decoration: underline;
}

/* Loading Spinner */
.spinner {
    display: inline-block;
    width: 18px;
    height: 18px;
    border: 3px solid rgba(255,255,255,.3);
    border-radius: 50%;
    border-top-color: white;
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Scrollbar Styling */
::-webkit-scrollbar {
    width: 6px;
    height: 6px;
}

::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

::-webkit-scrollbar-thumb {
    background: var(--services-primary);
    border-radius: 10px;
}

::-webkit-scrollbar-thumb:hover {
    background: #3451d1;
}

/* Responsive Design - Enhanced for forms */
@media (max-width: 992px) {
    .services-header {
        padding: 30px;
    }
    
    .modal-dialog {
        margin: 15px;
        max-width: calc(100% - 30px);
    }
    
    .service-list {
        max-height: 300px;
    }
}

@media (max-width: 768px) {
    .services-header {
        padding: 25px;
        text-align: center;
    }
    
    .header-icon {
        width: 70px;
        height: 70px;
        font-size: 2.2rem;
        margin-left: auto;
        margin-right: auto;
    }
    
    .services-header h1 {
        font-size: 1.8rem;
    }
    
    .services-header p {
        font-size: 1rem !important;
    }
    
    .modal-dialog {
        margin: 10px;
    }
    
    .modal-body {
        padding: 20px;
    }
    
    .service-option {
        padding: 10px 12px;
    }
    
    .service-option .form-check-label {
        font-size: 0.9rem;
    }
    
    .service-option small {
        margin-left: 28px;
        font-size: 0.75rem;
    }
    
    .category-group-title {
        padding: 10px 12px;
        font-size: 0.95rem;
    }
    
    .info-box {
        padding: 12px;
        font-size: 0.85rem;
    }
    
    .quick-actions {
        grid-template-columns: 1fr;
    }
    
    .form-control-modern {
        padding: 10px 14px;
        font-size: 0.9rem;
    }
    
    .service-list {
        max-height: 250px;
    }
    
    .selected-services {
        padding: 12px;
    }
    
    .selected-service-item {
        padding: 6px 10px;
        font-size: 0.85rem;
    }
    
    .modal-footer {
        padding: 12px 20px;
    }
    
    .btn-service {
        padding: 10px 20px;
        font-size: 0.9rem;
        min-width: 100px;
    }
}

@media (max-width: 480px) {
    .services-container {
        padding: 10px;
    }
    
    .services-header {
        padding: 20px;
        border-radius: 20px;
    }
    
    .header-icon {
        width: 60px;
        height: 60px;
        font-size: 1.8rem;
    }
    
    .services-header h1 {
        font-size: 1.5rem;
    }
    
    .modal-dialog {
        margin: 5px;
    }
    
    .modal-body {
        padding: 15px;
    }
    
    .form-label {
        font-size: 0.9rem;
        margin-bottom: 6px;
    }
    
    .form-control-modern {
        padding: 10px 12px;
        font-size: 0.85rem;
    }
    
    .service-option {
        padding: 8px 10px;
    }
    
    .service-option .form-check-label {
        font-size: 0.85rem;
    }
    
    .service-option small {
        margin-left: 26px;
        font-size: 0.7rem;
    }
    
    .category-group-title {
        padding: 8px 12px;
        font-size: 0.9rem;
    }
    
    .search-box input {
        padding-left: 40px;
        font-size: 0.85rem;
    }
    
    .search-box i {
        left: 12px;
        font-size: 0.9rem;
    }
    
    .service-list {
        max-height: 200px;
    }
    
    .info-box {
        padding: 10px;
        font-size: 0.8rem;
    }
    
    .selected-services h6 {
        font-size: 0.9rem;
    }
    
    .selected-service-item {
        padding: 6px 8px;
        font-size: 0.8rem;
    }
    
    .modal-footer {
        padding: 10px 15px;
    }
    
    .btn-service {
        padding: 8px 16px;
        font-size: 0.85rem;
        min-width: 80px;
    }
    
    .modal-header .modal-title {
        font-size: 1.1rem;
    }
}

/* Landscape Mode */
@media (max-height: 600px) and (orientation: landscape) {
    .modal-dialog {
        max-height: 95vh;
        margin: 5px auto;
    }
    
    .modal-body {
        max-height: calc(95vh - 120px);
    }
    
    .service-list {
        max-height: 200px;
    }
}
</style>

<div class="services-container">
    <!-- Header -->
    <div class="services-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="header-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <h1 class="display-5 mb-3 fw-bold">My Services</h1>
                <p class="lead mb-0 opacity-90">
                    Manage the services you offer to homeowners. Select from existing services or add your own custom services.
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="d-flex gap-3 justify-content-md-end justify-content-center flex-wrap">
                    <button class="btn btn-light btn-lg px-4 py-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                        <i class="fas fa-plus-circle me-2"></i>Add Service
                    </button>
                    <button class="btn btn-outline-light btn-lg px-4 py-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#addMultipleServicesModal">
                        <i class="fas fa-layer-group me-2"></i>Add Multiple
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Action Buttons -->
    <div class="quick-actions">
        <button class="quick-action-btn" data-bs-toggle="modal" data-bs-target="#addServiceModal">
            <div class="quick-action-icon">
                <i class="fas fa-plus"></i>
            </div>
            <div class="quick-action-content">
                <h4>Quick Add Service</h4>
                <p>Add a single service to your profile</p>
            </div>
        </button>
        <button class="quick-action-btn" data-bs-toggle="modal" data-bs-target="#addMultipleServicesModal">
            <div class="quick-action-icon">
                <i class="fas fa-layer-group"></i>
            </div>
            <div class="quick-action-content">
                <h4>Bulk Add Services</h4>
                <p>Select multiple services at once</p>
            </div>
        </button>
        <button class="quick-action-btn" data-bs-toggle="modal" data-bs-target="#addCustomServiceModal">
            <div class="quick-action-icon">
                <i class="fas fa-pen"></i>
            </div>
            <div class="quick-action-content">
                <h4>Add Custom Service</h4>
                <p>Create a service not in the list</p>
            </div>
        </button>
    </div>

    <!-- Display Messages -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'danger' ? 'exclamation-circle' : 'info-circle'); ?> me-2"></i>
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="row g-4 mb-5">
        <div class="col-sm-6 col-md-4">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="stat-value"><?php echo count($services); ?></div>
                <div class="stat-label">Total Services</div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div class="stat-value"><?php echo count($unique_categories); ?></div>
                <div class="stat-label">Categories</div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-value">
                    <?php
                    if (!empty($services)) {
                        $experience_counts = array_count_values(array_column($services, 'experience_level'));
                        if (!empty($experience_counts)) {
                            $top_experience = array_search(max($experience_counts), $experience_counts);
                            echo ucfirst($top_experience);
                        } else {
                            echo 'N/A';
                        }
                    } else {
                        echo 'N/A';
                    }
                    ?>
                </div>
                <div class="stat-label">Top Experience Level</div>
            </div>
        </div>
    </div>

    <!-- Category Filter -->
    <?php if (!empty($services)): ?>
    <div class="category-filter">
        <div class="filter-title">
            <i class="fas fa-filter"></i>
            Filter by Category
        </div>
        <div class="filter-buttons">
            <button class="filter-btn active" onclick="filterServices('all')">All Services</button>
            <?php foreach ($unique_categories as $category): ?>
            <button class="filter-btn" onclick="filterServices('<?php echo htmlspecialchars($category); ?>')">
                <?php echo htmlspecialchars($category); ?>
            </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Services Grid -->
    <div class="row g-4">
        <?php if (empty($services)): ?>
            <!-- Empty State -->
            <div class="col-12">
                <div class="empty-state">
                    <i class="fas fa-tools"></i>
                    <h3>No Services Added Yet</h3>
                    <p>Start by adding services you offer. Choose from existing services or create custom ones.</p>
                    <div class="d-flex gap-3 justify-content-center flex-wrap">
                        <button class="btn btn-primary btn-lg px-5 py-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                            <i class="fas fa-plus-circle me-2"></i>Add Your First Service
                        </button>
                        <button class="btn btn-outline-primary btn-lg px-5 py-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#addCustomServiceModal">
                            <i class="fas fa-pen me-2"></i>Add Custom Service
                        </button>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Service Cards -->
            <?php foreach ($services as $service): ?>
            <div class="col-xl-6 service-item" data-category="<?php echo htmlspecialchars($service['category'] ?? ''); ?>">
                <div class="service-card">
                    <div class="service-header">
                        <div class="service-title-wrapper">
                            <div class="service-icon">
                                <i class="<?php echo $service['icon'] ?? 'fas fa-tools'; ?>"></i>
                            </div>
                            <div>
                                <h4 class="service-title"><?php echo htmlspecialchars($service['service_name'] ?? 'Unnamed Service'); ?></h4>
                                <?php if (!empty($service['category'])): ?>
                                    <span class="service-category"><?php echo htmlspecialchars($service['category']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($service['service_description'])): ?>
                    <div class="service-description">
                        <i class="fas fa-quote-left me-2" style="color: var(--services-primary); opacity: 0.5;"></i>
                        <?php echo nl2br(htmlspecialchars($service['service_description'])); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="service-meta">
                        <span>
                            <i class="fas fa-signal"></i>
                            <span class="experience-badge <?php echo $service['experience_level'] ?? 'intermediate'; ?>">
                                <?php echo ucfirst($service['experience_level'] ?? 'intermediate'); ?>
                            </span>
                        </span>
                        <span>
                            <i class="fas fa-calendar-alt"></i>
                            Added <?php echo date('M j, Y', strtotime($service['created_at'] ?? 'now')); ?>
                        </span>
                    </div>
                    
                    <div class="service-actions">
                        <button class="btn-service outline" onclick='editService(<?php echo json_encode($service); ?>)'>
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        
                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to remove this service?');">
                            <input type="hidden" name="action" value="delete_service">
                            <input type="hidden" name="id" value="<?php echo $service['id']; ?>">
                            <button type="submit" class="btn-service danger">
                                <i class="fas fa-trash-alt"></i> Remove
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Add Single Service Modal - Improved Visibility -->
<div class="modal fade" id="addServiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content service-modal">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-plus-circle"></i>
                    Add New Service
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" id="addServiceForm">
                <input type="hidden" name="action" value="add_service">
                <input type="hidden" name="service_type" value="existing">
                <div class="modal-body">
                    <!-- Search Box -->
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" class="form-control-modern" id="serviceSearch" 
                               placeholder="Search for a service by name or category...">
                    </div>

                    <!-- Service Selection -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-tools"></i>
                            Select Service <span class="text-danger">*</span>
                        </label>
                        <div class="service-list">
                            <?php if (!empty($servicesByCategory)): ?>
                                <?php foreach ($servicesByCategory as $category => $categoryServices): ?>
                                <div class="category-group">
                                    <div class="category-group-title">
                                        <i class="fas fa-folder"></i>
                                        <?php echo htmlspecialchars($category); ?>
                                    </div>
                                    <?php foreach ($categoryServices as $service): ?>
                                    <div class="service-option">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="skill_id" 
                                                   id="service_<?php echo $service['id']; ?>" 
                                                   value="<?php echo $service['id']; ?>" required>
                                            <label class="form-check-label" for="service_<?php echo $service['id']; ?>">
                                                <i class="<?php echo $service['icon'] ?? 'fas fa-tools'; ?>"></i>
                                                <?php echo htmlspecialchars($service['name']); ?>
                                            </label>
                                        </div>
                                        <?php if (!empty($service['description'])): ?>
                                        <small class="text-muted">
                                            <?php echo htmlspecialchars(substr($service['description'], 0, 100)) . '...'; ?>
                                        </small>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-exclamation-circle fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No services available at the moment.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Experience Level -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-signal"></i>
                            Experience Level <span class="text-danger">*</span>
                        </label>
                        <select class="form-control-modern" name="experience_level" required>
                            <option value="">Select experience level</option>
                            <option value="beginner">Beginner (0-2 years)</option>
                            <option value="intermediate" selected>Intermediate (3-5 years)</option>
                            <option value="expert">Expert (5+ years)</option>
                        </select>
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i>
                            Choose the level that best matches your expertise
                        </div>
                    </div>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Pro Tip:</strong> Choose services that match your skills and experience level. You can always add more services later.
                        </div>
                    </div>
                    
                    <div class="info-box success">
                        <i class="fas fa-lightbulb"></i>
                        <div>
                            <strong>Don't see your service?</strong> 
                            <button type="button" class="btn-link" onclick="$('#addServiceModal').modal('hide'); $('#addCustomServiceModal').modal('show');">
                                Create a custom service
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-4 py-2 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-pill">
                        <i class="fas fa-save me-2"></i>Add Service
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Multiple Services Modal -->
<div class="modal fade" id="addMultipleServicesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content service-modal">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-layer-group"></i>
                    Add Multiple Services
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" id="addMultipleServicesForm">
                <input type="hidden" name="action" value="add_multiple_services">
                <div class="modal-body">
                    <!-- Search Box -->
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" class="form-control-modern" id="multipleServiceSearch" 
                               placeholder="Search for services...">
                    </div>

                    <!-- Selected Services Summary -->
                    <div class="selected-services" id="selectedServices" style="display: none;">
                        <h6>
                            <i class="fas fa-check-circle"></i>
                            Selected Services (<span id="selectedCount">0</span>)
                        </h6>
                        <div class="selected-services-list" id="selectedServicesList"></div>
                    </div>

                    <!-- Service Selection -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-tools"></i>
                            Select Services <span class="text-danger">*</span>
                        </label>
                        <div class="service-list">
                            <?php if (!empty($servicesByCategory)): ?>
                                <?php foreach ($servicesByCategory as $category => $categoryServices): ?>
                                <div class="category-group">
                                    <div class="category-group-title">
                                        <i class="fas fa-folder"></i>
                                        <?php echo htmlspecialchars($category); ?>
                                    </div>
                                    <?php foreach ($categoryServices as $service): ?>
                                    <div class="service-option">
                                        <div class="form-check">
                                            <input class="form-check-input service-checkbox" type="checkbox" 
                                                   name="service_ids[]" 
                                                   id="multi_service_<?php echo $service['id']; ?>" 
                                                   value="<?php echo $service['id']; ?>">
                                            <label class="form-check-label" for="multi_service_<?php echo $service['id']; ?>">
                                                <i class="<?php echo $service['icon'] ?? 'fas fa-tools'; ?>"></i>
                                                <?php echo htmlspecialchars($service['name']); ?>
                                            </label>
                                        </div>
                                        <?php if (!empty($service['description'])): ?>
                                        <small class="text-muted">
                                            <?php echo htmlspecialchars(substr($service['description'], 0, 100)) . '...'; ?>
                                        </small>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-exclamation-circle fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No services available at the moment.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Experience Level -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-signal"></i>
                            Experience Level (applies to all) <span class="text-danger">*</span>
                        </label>
                        <select class="form-control-modern" name="experience_level_multiple" required>
                            <option value="">Select experience level</option>
                            <option value="beginner">Beginner (0-2 years)</option>
                            <option value="intermediate" selected>Intermediate (3-5 years)</option>
                            <option value="expert">Expert (5+ years)</option>
                        </select>
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i>
                            This experience level will apply to all selected services
                        </div>
                    </div>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Pro Tip:</strong> Select multiple services at once to save time. All selected services will have the same experience level.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-4 py-2 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-pill" id="addMultipleBtn">
                        <i class="fas fa-save me-2"></i>Add Selected Services
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Custom Service Modal -->
<div class="modal fade" id="addCustomServiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content service-modal">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-pen"></i>
                    Add Custom Service
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" id="addCustomServiceForm">
                <input type="hidden" name="action" value="add_service">
                <input type="hidden" name="service_type" value="custom">
                <div class="modal-body">
                    <!-- Service Name -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-tag"></i>
                            Service Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control-modern" name="custom_service_name" 
                               placeholder="e.g., Smart Home Installation" required>
                    </div>
                    
                    <!-- Category -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-folder"></i>
                            Category <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control-modern" name="custom_category" 
                               placeholder="e.g., Technology, Home Improvement" value="Other" required>
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i>
                            You can use existing categories or create new ones
                        </div>
                    </div>
                    
                    <!-- Icon Selection -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-icons"></i>
                            Icon
                        </label>
                        <select class="form-control-modern" name="custom_icon">
                            <?php foreach ($iconOptions as $iconClass => $iconName): ?>
                            <option value="<?php echo $iconClass; ?>" <?php echo $iconClass === 'fas fa-tools' ? 'selected' : ''; ?>>
                                <?php echo $iconName; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i>
                            Choose an icon that represents your service
                        </div>
                    </div>
                    
                    <!-- Description -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-align-left"></i>
                            Description
                        </label>
                        <textarea class="form-control-modern" name="custom_description" rows="4" 
                                  placeholder="Describe what this service includes, any special requirements, tools needed, etc."></textarea>
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i>
                            A detailed description helps homeowners understand your service better
                        </div>
                    </div>
                    
                    <!-- Experience Level -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-signal"></i>
                            Your Experience Level <span class="text-danger">*</span>
                        </label>
                        <select class="form-control-modern" name="experience_level_custom" required>
                            <option value="">Select experience level</option>
                            <option value="beginner">Beginner (0-2 years)</option>
                            <option value="intermediate" selected>Intermediate (3-5 years)</option>
                            <option value="expert">Expert (5+ years)</option>
                        </select>
                    </div>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Note:</strong> Custom services will be added to the global services list and available for other handymen to use.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-4 py-2 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-pill">
                        <i class="fas fa-save me-2"></i>Create Custom Service
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Service Modal -->
<div class="modal fade" id="editServiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content service-modal">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit"></i>
                    Edit Service
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" id="editServiceForm">
                <input type="hidden" name="action" value="update_service">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-tools"></i>
                            Select Service <span class="text-danger">*</span>
                        </label>
                        <select class="form-control-modern" name="skill_id" id="edit_skill_id" required>
                            <option value="">Select a service</option>
                            <?php foreach ($servicesByCategory as $category => $categoryServices): ?>
                                <optgroup label="<?php echo htmlspecialchars($category); ?>">
                                    <?php foreach ($categoryServices as $service): ?>
                                    <option value="<?php echo $service['id']; ?>">
                                        <?php echo htmlspecialchars($service['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-signal"></i>
                            Experience Level <span class="text-danger">*</span>
                        </label>
                        <select class="form-control-modern" name="experience_level" id="edit_experience_level" required>
                            <option value="beginner">Beginner (0-2 years)</option>
                            <option value="intermediate">Intermediate (3-5 years)</option>
                            <option value="expert">Expert (5+ years)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-4 py-2 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-pill">
                        <i class="fas fa-save me-2"></i>Update Service
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    // Search functionality for single service modal
    $('#serviceSearch').on('keyup', function() {
        const searchTerm = $(this).val().toLowerCase();
        
        $('.category-group').each(function() {
            const category = $(this).find('.category-group-title').text().toLowerCase();
            let hasVisible = false;
            
            $(this).find('.service-option').each(function() {
                const serviceText = $(this).text().toLowerCase();
                if (serviceText.includes(searchTerm) || category.includes(searchTerm)) {
                    $(this).show();
                    hasVisible = true;
                } else {
                    $(this).hide();
                }
            });
            
            if (hasVisible) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });
    
    // Search functionality for multiple services modal
    $('#multipleServiceSearch').on('keyup', function() {
        const searchTerm = $(this).val().toLowerCase();
        
        $('.category-group').each(function() {
            const category = $(this).find('.category-group-title').text().toLowerCase();
            let hasVisible = false;
            
            $(this).find('.service-option').each(function() {
                const serviceText = $(this).text().toLowerCase();
                if (serviceText.includes(searchTerm) || category.includes(searchTerm)) {
                    $(this).show();
                    hasVisible = true;
                } else {
                    $(this).hide();
                }
            });
            
            if (hasVisible) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });
    
    // Handle checkbox selection for multiple services
    $('.service-checkbox').on('change', function() {
        updateSelectedServices();
    });
    
    function updateSelectedServices() {
        const selected = [];
        $('.service-checkbox:checked').each(function() {
            const id = $(this).val();
            const name = $(this).closest('.service-option').find('.form-check-label').text().trim();
            const icon = $(this).closest('.service-option').find('i').first().attr('class');
            selected.push({id, name, icon});
        });
        
        if (selected.length > 0) {
            $('#selectedServices').slideDown(300);
            $('#selectedCount').text(selected.length);
            
            let html = '';
            selected.forEach(service => {
                html += `
                    <div class="selected-service-item">
                        <span>
                            <i class="${service.icon}"></i>
                            ${service.name}
                        </span>
                        <i class="fas fa-times-circle remove-service" onclick="removeSelectedService(${service.id})"></i>
                    </div>
                `;
            });
            $('#selectedServicesList').html(html);
        } else {
            $('#selectedServices').slideUp(300);
        }
    }
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        $('.alert').fadeOut(500);
    }, 5000);
    
    // Form validation for single service
    $('#addServiceForm').submit(function(e) {
        const serviceSelected = $(this).find('[name="skill_id"]:checked').val();
        if (!serviceSelected) {
            e.preventDefault();
            alert('Please select a service.');
            return false;
        }
    });
    
    // Form validation for multiple services
    $('#addMultipleServicesForm').submit(function(e) {
        const servicesSelected = $(this).find('.service-checkbox:checked').length;
        if (servicesSelected === 0) {
            e.preventDefault();
            alert('Please select at least one service.');
            return false;
        }
    });
    
    // Form validation for custom service
    $('#addCustomServiceForm').submit(function(e) {
        const serviceName = $(this).find('[name="custom_service_name"]').val().trim();
        if (serviceName.length < 3) {
            e.preventDefault();
            alert('Service name must be at least 3 characters long.');
            return false;
        }
    });
    
    // Reset forms when modals are closed
    $('#addServiceModal').on('hidden.bs.modal', function() {
        $('#addServiceForm')[0].reset();
        $('#serviceSearch').val('');
        $('.category-group .service-option').show();
        $('.category-group').show();
    });
    
    $('#addMultipleServicesModal').on('hidden.bs.modal', function() {
        $('#addMultipleServicesForm')[0].reset();
        $('#multipleServiceSearch').val('');
        $('.category-group .service-option').show();
        $('.category-group').show();
        $('#selectedServices').hide();
    });
    
    $('#addCustomServiceModal').on('hidden.bs.modal', function() {
        $('#addCustomServiceForm')[0].reset();
    });
    
    $('#editServiceModal').on('hidden.bs.modal', function() {
        $('#editServiceForm')[0].reset();
    });
    
    // Focus search when modals open
    $('#addServiceModal').on('shown.bs.modal', function() {
        $('#serviceSearch').focus();
    });
    
    $('#addMultipleServicesModal').on('shown.bs.modal', function() {
        $('#multipleServiceSearch').focus();
    });
    
    // Handle responsive behavior
    function handleResponsive() {
        if ($(window).width() <= 768) {
            $('.service-actions').addClass('flex-column');
            $('.btn-service').addClass('w-100');
            $('.quick-actions').addClass('flex-column');
        } else {
            $('.service-actions').removeClass('flex-column');
            $('.btn-service').removeClass('w-100');
            $('.quick-actions').removeClass('flex-column');
        }
    }
    
    $(window).resize(handleResponsive);
    handleResponsive();
    
    // Smooth scroll to top when modal opens
    $('.modal').on('shown.bs.modal', function() {
        $(this).find('.modal-body').scrollTop(0);
    });
    
    // Fix for modal visibility on mobile
    $('.modal').on('show.bs.modal', function() {
        $('body').css('overflow', 'hidden');
    });
    
    $('.modal').on('hidden.bs.modal', function() {
        $('body').css('overflow', 'auto');
    });
});

// Filter services by category
function filterServices(category) {
    $('.filter-btn').removeClass('active');
    $(`.filter-btn`).each(function() {
        if ($(this).text().trim() === (category === 'all' ? 'All Services' : category)) {
            $(this).addClass('active');
        }
    });
    
    if (category === 'all') {
        $('.service-item').fadeIn(300);
    } else {
        $('.service-item').hide();
        $(`.service-item[data-category="${category}"]`).fadeIn(300);
    }
}

// Edit service function
function editService(service) {
    $('#edit_id').val(service.id);
    $('#edit_skill_id').val(service.skill_id);
    $('#edit_experience_level').val(service.experience_level);
    
    $('#editServiceModal').modal('show');
}

// Remove selected service from multiple selection
function removeSelectedService(id) {
    $(`#multi_service_${id}`).prop('checked', false).trigger('change');
}

// Keyboard shortcuts
$(document).keydown(function(e) {
    // Ctrl/Cmd + N - New service
    if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
        e.preventDefault();
        $('#addServiceModal').modal('show');
    }
    
    // Ctrl/Cmd + Shift + N - New custom service
    if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'N') {
        e.preventDefault();
        $('#addCustomServiceModal').modal('show');
    }
    
    // Ctrl/Cmd + M - Add multiple services
    if ((e.ctrlKey || e.metaKey) && e.key === 'm') {
        e.preventDefault();
        $('#addMultipleServicesModal').modal('show');
    }
});

// Add loading state to buttons on submit
$('form').submit(function() {
    const submitBtn = $(this).find('button[type="submit"]');
    if (submitBtn.length && !submitBtn.prop('disabled')) {
        submitBtn.prop('disabled', true);
        submitBtn.html('<span class="spinner me-2"></span>Processing...');
    }
});

// Prevent double submission
$('form').on('submit', function() {
    $(this).find('button[type="submit"]').prop('disabled', true);
});
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>