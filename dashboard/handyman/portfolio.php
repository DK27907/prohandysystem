<?php
/**
 * HANDYMAN DASHBOARD - PORTFOLIO MANAGEMENT
 * Premium Portfolio Gallery with Image Management and Real-time Updates
 */

ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'My Portfolio');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/upload_functions.php';
require_once '../../includes/functions/profile_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$success_message = '';
$error_message = '';

/**
 * Helper function to get clean portfolio image URL
 */
function getPortfolioImageUrl($image_path) {
    if (empty($image_path)) {
        return 'https://via.placeholder.com/600x400?text=No+Image';
    }
    return '/handyman_platform/uploads/portfolio/' . $image_path;
}

/**
 * Get portfolio images for handyman - FIXED query
 */
function getPortfolioImages($user_id) {
    global $pdo;
    
    try {
        // Check if table exists
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'handyman_portfolio'");
        if ($tableCheck->rowCount() == 0) {
            error_log("handyman_portfolio table does not exist");
            return [];
        }
        
        // Simple query without is_featured since it might not exist
        $stmt = $pdo->prepare("
            SELECT * FROM handyman_portfolio 
            WHERE user_id = ? 
            ORDER BY id DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get portfolio error: " . $e->getMessage());
        return [];
    }
}

/**
 * Upload portfolio image - FIXED to match your table structure
 */
function uploadPortfolioImageWrapper($user_id, $file, $title, $description = '', $category = '', $project_date = '') {
    // Create upload directory if it doesn't exist
    $upload_dir = __DIR__ . '/../../uploads/portfolio/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    // Validate file
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
    $file_type = mime_content_type($file['tmp_name']);
    
    if (!in_array($file_type, $allowed_types)) {
        return ['success' => false, 'message' => 'Invalid file type. Only JPG, PNG and GIF are allowed.'];
    }
    
    if ($file['size'] > 10 * 1024 * 1024) {
        return ['success' => false, 'message' => 'File too large. Maximum size is 10MB.'];
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = time() . '_' . uniqid() . '.' . $extension;
    $filepath = $upload_dir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        global $pdo;
        
        // SIMPLE INSERT - only using columns that definitely exist
        $sql = "INSERT INTO handyman_portfolio (user_id, title, description, image_path, created_at) VALUES (?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        
        $result = $stmt->execute([
            $user_id, 
            $title, 
            $description, 
            $filename
        ]);
        
        if ($result) {
            error_log("Portfolio upload successful for user $user_id: $filename");
            return ['success' => true, 'message' => 'Upload successful', 'id' => $pdo->lastInsertId()];
        } else {
            error_log("Portfolio upload failed - database error: " . print_r($stmt->errorInfo(), true));
        }
    } else {
        error_log("Portfolio upload failed - move_uploaded_file error");
    }
    
    return ['success' => false, 'message' => 'Upload failed. Please try again.'];
}

/**
 * Delete portfolio image and file
 */
function deletePortfolioImageItem($user_id, $image_id) {
    global $pdo;
    
    try {
        // Get image info to delete file
        $stmt = $pdo->prepare("SELECT image_path FROM handyman_portfolio WHERE id = ? AND user_id = ?");
        $stmt->execute([$image_id, $user_id]);
        $image = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($image && !empty($image['image_path'])) {
            // Delete physical file
            $upload_dir = __DIR__ . '/../../uploads/portfolio/';
            $filepath = $upload_dir . $image['image_path'];
            if (file_exists($filepath)) {
                unlink($filepath);
            }
        }
        
        // Delete from database
        $stmt = $pdo->prepare("DELETE FROM handyman_portfolio WHERE id = ? AND user_id = ?");
        return $stmt->execute([$image_id, $user_id]);
    } catch (PDOException $e) {
        error_log("Delete error: " . $e->getMessage());
        return false;
    }
}

// Get portfolio images
$portfolio = getPortfolioImages($user_id);

// Debug: Log what we got
error_log("Portfolio for user $user_id: " . count($portfolio) . " images found");

// Calculate statistics
$total_images = count($portfolio);
$categories = [];
$total_views = 0;
foreach ($portfolio as $img) {
    if (!empty($img['category'])) {
        $categories[] = $img['category'];
    }
    $total_views += (int)($img['view_count'] ?? 0);
}
$categories = array_unique($categories);

// Handle portfolio actions with AJAX support
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => '', 'data' => []];
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'upload':
                if (!isset($_FILES['portfolio_image']) || $_FILES['portfolio_image']['error'] !== UPLOAD_ERR_OK) {
                    $error_code = $_FILES['portfolio_image']['error'] ?? 'No file';
                    error_log("Upload error code: " . $error_code);
                    $response['message'] = 'Please select a valid image to upload';
                } else {
                    $title = trim($_POST['title'] ?? '');
                    if (empty($title)) {
                        $response['message'] = 'Please enter a title for your work';
                        break;
                    }
                    
                    $description = $_POST['description'] ?? '';
                    
                    $result = uploadPortfolioImageWrapper($user_id, $_FILES['portfolio_image'], $title, $description);
                    
                    if ($result['success']) {
                        $portfolio = getPortfolioImages($user_id);
                        
                        // Recalculate stats
                        $total_images = count($portfolio);
                        $categories = [];
                        $total_views = 0;
                        foreach ($portfolio as $img) {
                            if (!empty($img['category'])) {
                                $categories[] = $img['category'];
                            }
                            $total_views += (int)($img['view_count'] ?? 0);
                        }
                        $categories = array_unique($categories);
                        
                        $response['success'] = true;
                        $response['message'] = 'Portfolio image uploaded successfully!';
                        $response['data'] = [
                            'portfolio' => $portfolio,
                            'stats' => [
                                'total_images' => $total_images,
                                'categories' => array_values($categories),
                                'total_views' => $total_views
                            ]
                        ];
                    } else {
                        $response['message'] = $result['message'] ?? 'Upload failed. Please try again.';
                    }
                }
                break;
                
            case 'delete':
                $image_id = (int)($_POST['image_id'] ?? 0);
                if ($image_id) {
                    $result = deletePortfolioImageItem($user_id, $image_id);
                    
                    if ($result) {
                        $portfolio = getPortfolioImages($user_id);
                        
                        // Recalculate stats
                        $total_images = count($portfolio);
                        $categories = [];
                        $total_views = 0;
                        foreach ($portfolio as $img) {
                            if (!empty($img['category'])) {
                                $categories[] = $img['category'];
                            }
                            $total_views += (int)($img['view_count'] ?? 0);
                        }
                        $categories = array_unique($categories);
                        
                        $response['success'] = true;
                        $response['message'] = 'Image removed from portfolio';
                        $response['data'] = [
                            'portfolio' => $portfolio,
                            'stats' => [
                                'total_images' => $total_images,
                                'categories' => array_values($categories),
                                'total_views' => $total_views
                            ]
                        ];
                    } else {
                        $response['message'] = 'Failed to delete image';
                    }
                }
                break;
                
            case 'get_image':
                $image_id = (int)($_POST['image_id'] ?? 0);
                if ($image_id) {
                    global $pdo;
                    $stmt = $pdo->prepare("SELECT * FROM handyman_portfolio WHERE id = ? AND user_id = ?");
                    $stmt->execute([$image_id, $user_id]);
                    $image = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($image) {
                        // Increment view count
                        $updateStmt = $pdo->prepare("UPDATE handyman_portfolio SET view_count = view_count + 1 WHERE id = ?");
                        $updateStmt->execute([$image_id]);
                        
                        $response['success'] = true;
                        $response['data'] = $image;
                    } else {
                        $response['message'] = 'Image not found';
                    }
                }
                break;
        }
    }
    
    // If it's an AJAX request, return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
    } else {
        // Regular form submission
        if (isset($response['success']) && $response['success']) {
            $success_message = $response['message'];
            if (isset($response['data']['portfolio'])) {
                $portfolio = $response['data']['portfolio'];
                // Recalculate stats
                $total_images = count($portfolio);
                $categories = [];
                $total_views = 0;
                foreach ($portfolio as $img) {
                    if (!empty($img['category'])) {
                        $categories[] = $img['category'];
                    }
                    $total_views += (int)($img['view_count'] ?? 0);
                }
                $categories = array_unique($categories);
            }
        } elseif (isset($response['message']) && !empty($response['message'])) {
            $error_message = $response['message'];
        }
    }
}

require_once '../../includes/components/header.php';
?>

<style>
:root {
    --portfolio-primary: #667eea;
    --portfolio-secondary: #764ba2;
    --portfolio-success: #27ae60;
    --portfolio-warning: #f39c12;
    --portfolio-danger: #e74c3c;
    --portfolio-info: #3498db;
    --portfolio-light: #f8f9fa;
    --portfolio-dark: #2c3e50;
    --portfolio-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.portfolio-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

/* Header Styles */
.portfolio-header {
    background: var(--portfolio-gradient);
    border-radius: 20px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 20px 40px rgba(102,126,234,0.3);
}

.portfolio-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.header-icon {
    width: 80px;
    height: 80px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    margin-bottom: 15px;
}

/* Stats Cards */
.stat-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s ease;
    height: 100%;
    position: relative;
    overflow: hidden;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.15);
}

.stat-card::after {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(102,126,234,0.05) 0%, transparent 70%);
    animation: rotate 30s linear infinite;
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
}

.stat-icon.primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.stat-icon.success {
    background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%);
    color: white;
}

.stat-icon.warning {
    background: linear-gradient(135deg, #f39c12 0%, #f1c40f 100%);
    color: white;
}

.stat-icon.info {
    background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
    color: white;
}

.stat-value {
    font-size: 2.2rem;
    font-weight: 700;
    margin-bottom: 5px;
    color: var(--portfolio-dark);
}

.stat-label {
    color: #7f8c8d;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Upload Card */
.upload-card {
    background: white;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.05);
    margin-bottom: 30px;
}

.upload-area {
    border: 2px dashed #cbd5e0;
    border-radius: 15px;
    padding: 40px;
    text-align: center;
    background: #f8fafc;
    cursor: pointer;
    transition: all 0.3s ease;
}

.upload-area:hover {
    border-color: var(--portfolio-primary);
    background: #f0f4ff;
}

.upload-area i {
    font-size: 3rem;
    color: var(--portfolio-primary);
    margin-bottom: 15px;
}

.upload-area h6 {
    font-size: 1.1rem;
    margin-bottom: 5px;
    color: var(--portfolio-dark);
}

.upload-area p {
    color: #7f8c8d;
    margin-bottom: 0;
}

/* Filter Bar */
.filter-bar {
    background: white;
    border-radius: 50px;
    padding: 10px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    justify-content: center;
}

.filter-btn {
    padding: 8px 20px;
    border-radius: 50px;
    background: transparent;
    color: var(--portfolio-dark);
    border: none;
    font-weight: 500;
    transition: all 0.3s ease;
    cursor: pointer;
}

.filter-btn:hover {
    background: rgba(102,126,234,0.1);
    color: var(--portfolio-primary);
}

.filter-btn.active {
    background: var(--portfolio-gradient);
    color: white;
}

/* Portfolio Grid */
.portfolio-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 25px;
    margin-bottom: 30px;
}

.portfolio-item {
    position: relative;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    cursor: pointer;
}

.portfolio-item:hover {
    transform: translateY(-10px);
    box-shadow: 0 20px 40px rgba(102,126,234,0.3);
}

.portfolio-item:hover .portfolio-overlay {
    opacity: 1;
}

.portfolio-image {
    width: 100%;
    height: 300px;
    object-fit: cover;
    display: block;
    transition: all 0.5s ease;
    background: #f0f0f0;
}

.portfolio-item:hover .portfolio-image {
    transform: scale(1.1);
}

.portfolio-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(0deg, rgba(0,0,0,0.8) 0%, rgba(0,0,0,0.4) 50%, transparent 100%);
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    padding: 25px;
    opacity: 0;
    transition: all 0.3s ease;
    color: white;
}

.portfolio-badge {
    position: absolute;
    top: 15px;
    left: 15px;
    display: flex;
    gap: 10px;
    z-index: 2;
}

.badge-featured {
    background: linear-gradient(135deg, #f39c12, #f1c40f);
    color: white;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 600;
    box-shadow: 0 5px 15px rgba(243,156,18,0.3);
}

.badge-category {
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(5px);
    color: white;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 500;
}

.portfolio-stats {
    position: absolute;
    top: 15px;
    right: 15px;
    background: rgba(0,0,0,0.5);
    backdrop-filter: blur(5px);
    color: white;
    padding: 5px 12px;
    border-radius: 50px;
    font-size: 0.8rem;
    display: flex;
    align-items: center;
    gap: 5px;
    z-index: 2;
}

.portfolio-title {
    font-size: 1.3rem;
    font-weight: 600;
    margin-bottom: 8px;
    transform: translateY(20px);
    transition: all 0.3s ease;
}

.portfolio-item:hover .portfolio-title {
    transform: translateY(0);
}

.portfolio-meta {
    display: flex;
    gap: 15px;
    margin-bottom: 15px;
    font-size: 0.9rem;
    opacity: 0.8;
    transform: translateY(20px);
    transition: all 0.3s ease 0.1s;
}

.portfolio-item:hover .portfolio-meta {
    transform: translateY(0);
}

.portfolio-description {
    margin-bottom: 20px;
    font-size: 0.95rem;
    line-height: 1.6;
    opacity: 0;
    transform: translateY(20px);
    transition: all 0.3s ease 0.2s;
    max-height: 80px;
    overflow: hidden;
}

.portfolio-item:hover .portfolio-description {
    opacity: 0.9;
    transform: translateY(0);
}

.portfolio-actions {
    display: flex;
    gap: 10px;
    transform: translateY(20px);
    transition: all 0.3s ease 0.3s;
}

.portfolio-item:hover .portfolio-actions {
    transform: translateY(0);
}

.btn-portfolio {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(5px);
    border: 1px solid rgba(255,255,255,0.3);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
    cursor: pointer;
    border: none;
}

.btn-portfolio:hover {
    background: white;
    color: var(--portfolio-primary);
    transform: scale(1.1);
}

.btn-portfolio.delete:hover {
    background: #e74c3c;
    color: white;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 80px 20px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.05);
    margin-bottom: 30px;
}

.empty-state i {
    font-size: 5rem;
    color: #cbd5e0;
    margin-bottom: 25px;
}

.empty-state h3 {
    color: var(--portfolio-dark);
    margin-bottom: 10px;
    font-size: 1.8rem;
}

.empty-state p {
    color: #7f8c8d;
    margin-bottom: 30px;
    font-size: 1.1rem;
}

/* Modal Styles */
.portfolio-modal .modal-content {
    border-radius: 20px;
    border: none;
    overflow: hidden;
}

.portfolio-modal .modal-header {
    background: var(--portfolio-gradient);
    color: white;
    padding: 20px 25px;
    border: none;
}

.portfolio-modal .modal-header .btn-close {
    filter: brightness(0) invert(1);
}

.portfolio-modal .modal-body {
    padding: 25px;
}

.portfolio-modal .modal-footer {
    padding: 15px 25px;
    border-top: 1px solid #ecf0f1;
}

.modal-image {
    width: 100%;
    max-height: 400px;
    object-fit: contain;
    border-radius: 15px;
    margin-bottom: 20px;
    background: #f0f0f0;
}

/* Form Styles */
.form-group {
    margin-bottom: 20px;
}

.form-label {
    font-weight: 600;
    color: var(--portfolio-dark);
    margin-bottom: 8px;
    display: block;
}

.form-label i {
    margin-right: 8px;
    color: var(--portfolio-primary);
}

.form-control-modern {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 10px;
    transition: all 0.3s ease;
    font-size: 0.95rem;
}

.form-control-modern:focus {
    outline: none;
    border-color: var(--portfolio-primary);
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

/* Info Box */
.info-box {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    border-left: 4px solid var(--portfolio-primary);
}

/* Loading Overlay */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255,255,255,0.8);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.loading-spinner {
    width: 50px;
    height: 50px;
    border: 5px solid #f3f3f3;
    border-top: 5px solid var(--portfolio-primary);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Alert Styles */
.alert {
    border-radius: 15px;
    border: none;
    padding: 15px 20px;
    margin-bottom: 20px;
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-success {
    background: rgba(39, 174, 96, 0.1);
    color: #27ae60;
}

.alert-danger {
    background: rgba(231, 76, 60, 0.1);
    color: #e74c3c;
}

/* Image Preview */
.image-preview {
    margin-top: 15px;
    position: relative;
    display: inline-block;
}

.preview-img {
    max-width: 200px;
    max-height: 150px;
    border-radius: 10px;
    border: 3px solid var(--portfolio-primary);
    background: #f0f0f0;
}

.remove-preview {
    position: absolute;
    top: -10px;
    right: -10px;
    width: 25px;
    height: 25px;
    background: #e74c3c;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 0.8rem;
    border: 2px solid white;
}

/* Responsive */
@media (max-width: 768px) {
    .portfolio-container {
        padding: 15px;
    }
    
    .portfolio-header {
        padding: 20px;
    }
    
    .header-icon {
        width: 60px;
        height: 60px;
        font-size: 2rem;
    }
    
    .portfolio-grid {
        grid-template-columns: 1fr;
    }
    
    .filter-bar {
        border-radius: 20px;
        padding: 15px;
    }
    
    .filter-btn {
        flex: 1;
        text-align: center;
    }
}
</style>

<div class="portfolio-container">
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Header -->
    <div class="portfolio-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="header-icon">
                    <i class="fas fa-images"></i>
                </div>
                <h1 class="display-6 mb-2">My Portfolio</h1>
                <p class="lead mb-0">
                    Showcase your best work to attract more clients. Upload photos of your completed projects.
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <button class="btn btn-light btn-lg" data-bs-toggle="modal" data-bs-target="#uploadModal">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Upload New
                </button>
            </div>
        </div>
    </div>

    <!-- Display Messages -->
    <div id="messageContainer"></div>
    
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $success_message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $error_message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="row mb-4" id="statsRow">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon primary">
                    <i class="fas fa-images"></i>
                </div>
                <div class="stat-value" id="totalImages"><?php echo $total_images; ?></div>
                <div class="stat-label">Total Images</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon warning">
                    <i class="fas fa-tags"></i>
                </div>
                <div class="stat-value" id="categoryCount"><?php echo count($categories); ?></div>
                <div class="stat-label">Categories</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon info">
                    <i class="fas fa-eye"></i>
                </div>
                <div class="stat-value" id="totalViews"><?php echo number_format($total_views); ?></div>
                <div class="stat-label">Total Views</div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div id="filterBarContainer">
        <?php if (!empty($portfolio)): ?>
        <div class="filter-bar">
            <button class="filter-btn active" onclick="filterPortfolio('all')">All</button>
            <?php foreach ($categories as $category): ?>
                <?php if (!empty($category)): ?>
                <button class="filter-btn" onclick="filterPortfolio('<?php echo htmlspecialchars($category); ?>')">
                    <?php echo htmlspecialchars($category); ?>
                </button>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Portfolio Grid -->
    <div id="portfolioGrid">
        <?php if (empty($portfolio)): ?>
            <div class="empty-state">
                <i class="fas fa-images"></i>
                <h3>Your Portfolio is Empty</h3>
                <p>Start building your portfolio by uploading photos of your best work. This helps homeowners see the quality of your craftsmanship.</p>
                <button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#uploadModal">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Upload Your First Image
                </button>
            </div>
        <?php else: ?>
            <div class="portfolio-grid">
                <?php foreach ($portfolio as $image): ?>
                    <div class="portfolio-item" data-category="<?php echo htmlspecialchars($image['category'] ?? ''); ?>" 
                         data-id="<?php echo $image['id']; ?>">
                        <img src="<?php echo getPortfolioImageUrl($image['image_path']); ?>" 
                             alt="<?php echo htmlspecialchars($image['title']); ?>"
                             class="portfolio-image"
                             onerror="this.src='https://via.placeholder.com/600x400?text=Image+Not+Found'">
                        
                        <div class="portfolio-badge">
                            <?php if (!empty($image['category'])): ?>
                                <span class="badge-category"><?php echo htmlspecialchars($image['category']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="portfolio-stats">
                            <i class="fas fa-eye"></i>
                            <?php echo number_format($image['view_count'] ?? 0); ?>
                        </div>
                        
                        <div class="portfolio-overlay" onclick="viewImage(<?php echo $image['id']; ?>)">
                            <h4 class="portfolio-title"><?php echo htmlspecialchars($image['title']); ?></h4>
                            
                            <div class="portfolio-meta">
                                <span>
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    <?php echo date('M d, Y', strtotime($image['created_at'])); ?>
                                </span>
                            </div>
                            
                            <?php if (!empty($image['description'])): ?>
                                <p class="portfolio-description">
                                    <?php echo htmlspecialchars(substr($image['description'], 0, 100)) . (strlen($image['description']) > 100 ? '...' : ''); ?>
                                </p>
                            <?php endif; ?>
                            
                            <div class="portfolio-actions" onclick="event.stopPropagation()">
                                <button class="btn-portfolio" onclick='quickEdit(<?php echo $image['id']; ?>)' title="Quick edit" style="display:none;">
                                    <i class="fas fa-edit"></i>
                                </button>
                                
                                <button type="button" class="btn-portfolio delete" onclick="deleteImage(<?php echo $image['id']; ?>)" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tips Section -->
    <div class="row mt-5">
        <div class="col-12">
            <div class="upload-card">
                <h5 class="mb-4">
                    <i class="fas fa-lightbulb text-warning me-2"></i>
                    Tips for a Great Portfolio
                </h5>
                <div class="row">
                    <div class="col-md-4">
                        <div class="text-center">
                            <i class="fas fa-camera fa-2x text-primary mb-3"></i>
                            <h6>Quality Photos</h6>
                            <p class="small text-muted">Use well-lit, clear images that show your work in the best light</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <i class="fas fa-pen fa-2x text-warning mb-3"></i>
                            <h6>Describe Your Work</h6>
                            <p class="small text-muted">Add descriptions to explain the scope and challenges of each project</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <i class="fas fa-sync-alt fa-2x text-info mb-3"></i>
                            <h6>Keep It Fresh</h6>
                            <p class="small text-muted">Regularly update with your latest and best projects</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Upload Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content portfolio-modal">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-cloud-upload-alt me-2"></i>
                    Upload Portfolio Image
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="uploadForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">
                <div class="modal-body">
                    <div class="upload-area" onclick="document.getElementById('portfolio_image').click();" id="dropArea">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <h6>Click to upload or drag and drop</h6>
                        <p class="small text-muted">JPG, PNG, GIF up to 10MB</p>
                        <input type="file" id="portfolio_image" name="portfolio_image" class="d-none" 
                               accept="image/jpeg,image/png,image/gif" required onchange="previewImage(this)">
                    </div>
                    
                    <div id="imagePreview" class="text-center mt-3" style="display: none;">
                        <div class="image-preview">
                            <img src="" alt="Preview" class="preview-img" id="preview">
                            <div class="remove-preview" onclick="clearPreview()">
                                <i class="fas fa-times"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group mt-4">
                        <label class="form-label">
                            <i class="fas fa-heading"></i>
                            Title <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control-modern" name="title" required 
                               placeholder="e.g., Complete Kitchen Renovation">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-align-left"></i>
                            Description
                        </label>
                        <textarea class="form-control-modern" name="description" rows="3" 
                                  placeholder="Describe the project, challenges, and solutions..."></textarea>
                    </div>
                    
                    <div class="info-box mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Pro tip:</strong> High-quality images with good lighting get 3x more views from potential clients.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload me-2"></i>Upload to Portfolio
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Image Modal -->
<div class="modal fade" id="viewImageModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content portfolio-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="viewModalTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img src="" alt="" class="modal-image" id="viewModalImage">
                <div class="text-start mt-3" id="viewModalDescription"></div>
                <div class="mt-3" id="viewModalMeta"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Global functions
function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('preview').src = e.target.result;
            document.getElementById('imagePreview').style.display = 'block';
            document.getElementById('dropArea').style.display = 'none';
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function clearPreview() {
    document.getElementById('portfolio_image').value = '';
    document.getElementById('imagePreview').style.display = 'none';
    document.getElementById('dropArea').style.display = 'block';
}

function filterPortfolio(category) {
    const filterBtns = document.querySelectorAll('.filter-btn');
    filterBtns.forEach(btn => btn.classList.remove('active'));
    
    const activeBtn = Array.from(filterBtns).find(btn => btn.textContent.trim() === (category === 'all' ? 'All' : category));
    if (activeBtn) activeBtn.classList.add('active');
    
    const items = document.querySelectorAll('.portfolio-item');
    items.forEach(item => {
        if (category === 'all' || item.dataset.category === category) {
            item.style.display = 'block';
        } else {
            item.style.display = 'none';
        }
    });
}

function viewImage(imageId) {
    $.ajax({
        url: window.location.href,
        type: 'POST',
        data: {
            action: 'get_image',
            image_id: imageId
        },
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        success: function(response) {
            if (response.success) {
                const image = response.data;
                $('#viewModalTitle').text(image.title);
                $('#viewModalImage').attr('src', '<?php echo url('uploads/portfolio/'); ?>' + image.image_path);
                $('#viewModalDescription').html('<p>' + (image.description || 'No description provided') + '</p>');
                $('#viewModalMeta').html(`
                    <p><strong>Uploaded:</strong> ${new Date(image.created_at).toLocaleDateString()}</p>
                    <p><strong>Views:</strong> ${image.view_count || 0}</p>
                `);
                $('#viewImageModal').modal('show');
            }
        }
    });
}

function deleteImage(imageId) {
    if (!confirm('Are you sure you want to delete this image?')) return;
    
    $.ajax({
        url: window.location.href,
        type: 'POST',
        data: {
            action: 'delete',
            image_id: imageId
        },
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        beforeSend: function() {
            $('#loadingOverlay').css('display', 'flex');
        },
        success: function(response) {
            $('#loadingOverlay').hide();
            if (response.success) {
                showMessage(response.message, 'success');
                updatePortfolio(response.data);
            } else {
                showMessage(response.message, 'danger');
            }
        },
        error: function() {
            $('#loadingOverlay').hide();
            showMessage('An error occurred. Please try again.', 'danger');
        }
    });
}

function quickEdit(imageId) {
    alert('Edit feature coming soon');
}

function updatePortfolio(data) {
    // Update stats
    $('#totalImages').text(data.stats.total_images);
    $('#categoryCount').text(data.stats.categories.length);
    $('#totalViews').text(new Intl.NumberFormat().format(data.stats.total_views));
    
    // Update filter bar
    let filterBar = '';
    if (data.portfolio.length > 0) {
        filterBar = '<div class="filter-bar">' +
            '<button class="filter-btn active" onclick="filterPortfolio(\'all\')">All</button>';
        
        data.stats.categories.forEach(category => {
            if (category) {
                filterBar += `<button class="filter-btn" onclick="filterPortfolio('${category}')">${category}</button>`;
            }
        });
        
        filterBar += '</div>';
    }
    $('#filterBarContainer').html(filterBar);
    
    // Update portfolio grid
    let gridHtml = '';
    if (data.portfolio.length === 0) {
        gridHtml = `
            <div class="empty-state">
                <i class="fas fa-images"></i>
                <h3>Your Portfolio is Empty</h3>
                <p>Start building your portfolio by uploading photos of your best work.</p>
                <button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#uploadModal">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Upload Your First Image
                </button>
            </div>
        `;
    } else {
        gridHtml = '<div class="portfolio-grid">';
        
        data.portfolio.forEach(image => {
            gridHtml += `
                <div class="portfolio-item" data-category="${image.category || ''}" data-id="${image.id}">
                    <img src="<?php echo url('uploads/portfolio/'); ?>${image.image_path}" 
                         alt="${image.title}"
                         class="portfolio-image"
                         onerror="this.src='https://via.placeholder.com/600x400?text=Image+Not+Found'">
                    
                    <div class="portfolio-badge">
                        ${image.category ? `<span class="badge-category">${image.category}</span>` : ''}
                    </div>

                    <div class="portfolio-stats">
                        <i class="fas fa-eye"></i>
                        ${new Intl.NumberFormat().format(image.view_count || 0)}
                    </div>
                    
                    <div class="portfolio-overlay" onclick="viewImage(${image.id})">
                        <h4 class="portfolio-title">${image.title}</h4>
                        
                        <div class="portfolio-meta">
                            <span>
                                <i class="fas fa-calendar-alt me-1"></i>
                                ${new Date(image.created_at).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'})}
                            </span>
                        </div>
                        
                        ${image.description ? `<p class="portfolio-description">${image.description.substring(0, 100)}${image.description.length > 100 ? '...' : ''}</p>` : ''}
                        
                        <div class="portfolio-actions" onclick="event.stopPropagation()">
                            <button type="button" class="btn-portfolio delete" onclick="deleteImage(${image.id})" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });
        
        gridHtml += '</div>';
    }
    
    $('#portfolioGrid').html(gridHtml);
    
    // Trigger storage event for other tabs (public profile sync)
    sessionStorage.setItem('portfolio_updated', Date.now().toString());
}

function showMessage(message, type) {
    const alertHtml = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    $('#messageContainer').html(alertHtml);
    
    setTimeout(function() {
        $('.alert').fadeOut('slow');
    }, 5000);
}

// Document ready
$(document).ready(function() {
    // Drag and drop
    const dropArea = document.getElementById('dropArea');
    if (dropArea) {
        dropArea.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.style.borderColor = '#667eea';
            this.style.background = '#f0f4ff';
        });
        
        dropArea.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.style.borderColor = '#cbd5e0';
            this.style.background = '#f8fafc';
        });
        
        dropArea.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderColor = '#cbd5e0';
            this.style.background = '#f8fafc';
            
            const files = e.dataTransfer.files;
            document.getElementById('portfolio_image').files = files;
            previewImage(document.getElementById('portfolio_image'));
        });
    }
    
    // Upload form submission
    $('#uploadForm').on('submit', function(e) {
        e.preventDefault();
        
        const file = $('#portfolio_image')[0].files[0];
        if (!file) {
            showMessage('Please select an image to upload', 'danger');
            return;
        }
        
        const formData = new FormData(this);
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            beforeSend: function() { 
                $('#loadingOverlay').show(); 
            },
            success: function(response) {
                $('#loadingOverlay').hide();
                if (response.success) {
                    $('#uploadModal').modal('hide');
                    clearPreview();
                    $('#uploadForm')[0].reset();
                    showMessage(response.message, 'success');
                    updatePortfolio(response.data);
                } else {
                    showMessage(response.message, 'danger');
                }
            },
            error: function(xhr, status, error) {
                $('#loadingOverlay').hide();
                console.error('Upload error:', error);
                showMessage('An error occurred. Please try again.', 'danger');
            }
        });
    });
});
</script>

<?php
// Create upload directory if it doesn't exist
$upload_dir = __DIR__ . '/../../uploads/portfolio/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

require_once '../../includes/components/footer.php';
ob_end_flush();
?>