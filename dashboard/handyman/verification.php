<?php
// dashboard/handyman/verification.php
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Verification Center');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/notification_functions.php';
require_once '../../includes/functions/verification_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);

// Initialize verification status
initializeVerificationStatus($user_id);

// ============== AVATAR FUNCTION ==============
if (!function_exists('getUserAvatar')) {
    function getUserAvatar($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT first_name, last_name, avatar FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                return [
                    'url' => null,
                    'initials' => '?',
                    'has_custom' => false
                ];
            }
            
            $first_name = $user['first_name'] ?? '';
            $last_name = $user['last_name'] ?? '';
            $avatar = $user['avatar'] ?? null;
            
            $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
            if (empty(trim($initials))) {
                $initials = '?';
            }
            
            $has_custom = !empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== null;
            
            if ($has_custom) {
                // Check if file exists
                $avatar_path = __DIR__ . '/../../uploads/profiles/' . $avatar;
                if (file_exists($avatar_path)) {
                    return [
                        'url' => url('uploads/profiles/' . $avatar),
                        'initials' => $initials,
                        'has_custom' => true
                    ];
                }
            }
            
            // Return UI Avatars URL
            $hash = md5($first_name . $last_name . $user_id);
            $color = substr($hash, 0, 6);
            $initials_url = "https://ui-avatars.com/api/?name=" . urlencode($initials) . 
                           "&size=100&background=" . $color . "&color=fff&length=2&font-size=0.5&bold=true";
            
            return [
                'url' => $initials_url,
                'initials' => $initials,
                'has_custom' => false
            ];
            
        } catch (Exception $e) {
            error_log("Error getting user avatar: " . $e->getMessage());
            return [
                'url' => null,
                'initials' => '?',
                'has_custom' => false
            ];
        }
    }
}

// Get user avatar
$avatar = getUserAvatar($user_id);

// Handle AJAX requests
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'get_verifications':
                    $verifications = getVerificationProgress($user_id);
                    $status = calculateVerificationStatus($verifications);
                    
                    $_SESSION['handyman_verifications'] = $verifications;
                    $_SESSION['verification_status'] = $status['overall_status'];
                    
                    echo json_encode([
                        'success' => true,
                        'verifications' => $verifications,
                        'status' => $status,
                        'timestamp' => time()
                    ]);
                    exit;
                    
                case 'submit_verification':
                    if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Please select a valid file to upload.'
                        ]);
                        exit;
                    }
                    
                    $document_type = $_POST['verification_type'] ?? '';
                    
                    // Collect metadata based on document type
                    $metadata = [];
                    if ($document_type === 'identity') {
                        $metadata = [
                            'full_name' => $_POST['full_name'] ?? ($user['first_name'] . ' ' . $user['last_name']),
                            'document_number' => $_POST['document_number'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? '',
                            'issued_by' => $_POST['issued_by'] ?? ''
                        ];
                    } elseif ($document_type === 'documents') {
                        $metadata = [
                            'document_subtype' => $_POST['document_type'] ?? '',
                            'description' => $_POST['description'] ?? '',
                            'issued_by' => $_POST['issued_by'] ?? '',
                            'issue_date' => $_POST['issue_date'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? ''
                        ];
                    } elseif ($document_type === 'insurance') {
                        $metadata = [
                            'insurance_type' => $_POST['insurance_type'] ?? '',
                            'policy_number' => $_POST['policy_number'] ?? '',
                            'coverage_amount' => $_POST['coverage_amount'] ?? '',
                            'effective_date' => $_POST['effective_date'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? '',
                            'provider' => $_POST['provider'] ?? ''
                        ];
                    }
                    
                    $result = submitVerificationDocument($user_id, $document_type, $_FILES['document'], $metadata);
                    
                    if ($result['success']) {
                        $verifications = getVerificationProgress($user_id);
                        $status = calculateVerificationStatus($verifications);
                        
                        $_SESSION['handyman_verifications'] = $verifications;
                        $_SESSION['verification_status'] = $status['overall_status'];
                        $_SESSION['verification_updated'] = time();
                        
                        echo json_encode([
                            'success' => true,
                            'message' => $result['message'],
                            'verifications' => $verifications,
                            'status' => $status
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => $result['message']
                        ]);
                    }
                    exit;
                    
                case 'update_verification':
                    if (!isset($_POST['doc_id']) || empty($_POST['doc_id'])) {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Document ID is required.'
                        ]);
                        exit;
                    }
                    
                    $doc_id = (int)$_POST['doc_id'];
                    $document_type = $_POST['verification_type'] ?? '';
                    
                    // Collect metadata
                    $metadata = [];
                    if ($document_type === 'identity') {
                        $metadata = [
                            'full_name' => $_POST['full_name'] ?? ($user['first_name'] . ' ' . $user['last_name']),
                            'document_number' => $_POST['document_number'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? '',
                            'issued_by' => $_POST['issued_by'] ?? ''
                        ];
                    } elseif ($document_type === 'documents') {
                        $metadata = [
                            'document_subtype' => $_POST['document_type'] ?? '',
                            'description' => $_POST['description'] ?? '',
                            'issued_by' => $_POST['issued_by'] ?? '',
                            'issue_date' => $_POST['issue_date'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? ''
                        ];
                    } elseif ($document_type === 'insurance') {
                        $metadata = [
                            'insurance_type' => $_POST['insurance_type'] ?? '',
                            'policy_number' => $_POST['policy_number'] ?? '',
                            'coverage_amount' => $_POST['coverage_amount'] ?? '',
                            'effective_date' => $_POST['effective_date'] ?? '',
                            'expiry_date' => $_POST['expiry_date'] ?? '',
                            'provider' => $_POST['provider'] ?? ''
                        ];
                    }
                    
                    $file = isset($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK ? $_FILES['document'] : null;
                    
                    $result = updateVerificationDocument($doc_id, $user_id, $document_type, $file, $metadata);
                    
                    if ($result['success']) {
                        $verifications = getVerificationProgress($user_id);
                        $status = calculateVerificationStatus($verifications);
                        
                        $_SESSION['handyman_verifications'] = $verifications;
                        $_SESSION['verification_status'] = $status['overall_status'];
                        $_SESSION['verification_updated'] = time();
                        
                        echo json_encode([
                            'success' => true,
                            'message' => $result['message'],
                            'verifications' => $verifications,
                            'status' => $status
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => $result['message']
                        ]);
                    }
                    exit;
                    
                case 'delete_verification':
                    if (!isset($_POST['doc_id']) || empty($_POST['doc_id'])) {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Document ID is required.'
                        ]);
                        exit;
                    }
                    
                    $doc_id = (int)$_POST['doc_id'];
                    $result = deleteVerificationDocument($doc_id, $user_id);
                    
                    if ($result['success']) {
                        $verifications = getVerificationProgress($user_id);
                        $status = calculateVerificationStatus($verifications);
                        
                        $_SESSION['handyman_verifications'] = $verifications;
                        $_SESSION['verification_status'] = $status['overall_status'];
                        $_SESSION['verification_updated'] = time();
                        
                        echo json_encode([
                            'success' => true,
                            'message' => $result['message'],
                            'verifications' => $verifications,
                            'status' => $status
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => $result['message']
                        ]);
                    }
                    exit;
                    
                case 'get_dashboard_status':
                    $verifications = getVerificationProgress($user_id);
                    $status = calculateVerificationStatus($verifications);
                    
                    echo json_encode([
                        'success' => true,
                        'overall_status' => $status['overall_status'],
                        'progress' => $status['progress'],
                        'completed' => $status['completed'],
                        'total' => $status['total'],
                        'verifications' => $verifications,
                        'status_details' => $status,
                        'badge_html' => getVerificationBadgeHtml($status['overall_status']),
                        'last_updated' => time()
                    ]);
                    exit;
            }
        }
    } catch (Exception $e) {
        error_log("AJAX Error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
        exit;
    }
}

// Handle regular form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['ajax'])) {
    if (isset($_POST['action']) && $_POST['action'] === 'submit_verification') {
        $verification_type = $_POST['verification_type'] ?? '';
        
        if (isset($_FILES['document']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
            $metadata = [
                'full_name' => $_POST['full_name'] ?? ($user['first_name'] . ' ' . $user['last_name']),
                'document_number' => $_POST['document_number'] ?? '',
                'expiry_date' => $_POST['expiry_date'] ?? '',
                'issued_by' => $_POST['issued_by'] ?? ''
            ];
            
            $result = submitVerificationDocument($user_id, $verification_type, $_FILES['document'], $metadata);
            
            $_SESSION['verification_message'] = $result['message'];
            $_SESSION['verification_message_type'] = $result['success'] ? 'success' : 'danger';
        } else {
            $_SESSION['verification_message'] = 'Please select a file to upload.';
            $_SESSION['verification_message_type'] = 'warning';
        }
        
        header('Location: ' . url('dashboard/handyman/verification.php'));
        exit();
    }
}

// Get session messages
$message = $_SESSION['verification_message'] ?? '';
$message_type = $_SESSION['verification_message_type'] ?? '';
unset($_SESSION['verification_message']);
unset($_SESSION['verification_message_type']);

// Get current verifications
$verifications = getVerificationProgress($user_id);
$status = calculateVerificationStatus($verifications);

// Store in session for dashboard to access
$_SESSION['handyman_verifications'] = $verifications;
$_SESSION['verification_status'] = $status['overall_status'];
$_SESSION['verification_progress'] = $status['progress'];

// Helper function for badge HTML
if (!function_exists('getVerificationBadgeHtml')) {
    function getVerificationBadgeHtml($status) {
        if ($status === 'verified') {
            return '<span class="verification-badge premium"><i class="fas fa-crown me-1"></i> Fully Verified</span>';
        } elseif ($status === 'pending') {
            return '<span class="verification-badge standard"><i class="fas fa-clock me-1"></i> Pending Review</span>';
        } else {
            return '<span class="verification-badge basic"><i class="fas fa-shield-alt me-1"></i> Not Verified</span>';
        }
    }
}

require_once '../../includes/components/header.php';
?>

<!-- Keep all your existing CSS styles exactly as they are -->
<style>
:root {
    --verification-primary: #667eea;
    --verification-success: #27ae60;
    --verification-warning: #f39c12;
    --verification-danger: #e74c3c;
    --verification-info: #3498db;
    --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success-gradient: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%);
    --warning-gradient: linear-gradient(135deg, #f39c12 0%, #f1c40f 100%);
    --danger-gradient: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
}

/* Keep all your existing CSS classes exactly as they were */
.verification-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.verification-header {
    background: var(--primary-gradient);
    border-radius: 20px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(102,126,234,0.3);
}

.verification-header::before {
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

.verification-badge-large {
    width: 80px;
    height: 80px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    margin-bottom: 15px;
    backdrop-filter: blur(10px);
    border: 2px solid rgba(255,255,255,0.3);
}

.verification-progress-circle {
    width: 120px;
    height: 120px;
    margin: 0 auto 20px;
}

.progress-circle-bg {
    stroke: rgba(255,255,255,0.2);
    stroke-width: 8;
    fill: none;
}

.progress-circle-fill {
    stroke: white;
    stroke-width: 8;
    fill: none;
    stroke-linecap: round;
    transition: stroke-dashoffset 0.5s ease;
}

.verification-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s ease;
    border: 1px solid rgba(0,0,0,0.03);
    height: 100%;
    position: relative;
    overflow: hidden;
}

.verification-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.15);
}

.verification-card::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 100px;
    height: 100px;
    background: linear-gradient(135deg, transparent 50%, rgba(102,126,234,0.05) 50%);
    border-radius: 0 0 0 100px;
}

.verification-icon {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    margin-bottom: 15px;
    color: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.verification-icon.identity { background: linear-gradient(135deg, #3498db, #2980b9); }
.verification-icon.documents { background: linear-gradient(135deg, #27ae60, #2ecc71); }
.verification-icon.insurance { background: linear-gradient(135deg, #f39c12, #f1c40f); }

.verification-status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 500;
}

.status-approved {
    background: rgba(39, 174, 96, 0.1);
    color: #27ae60;
    border: 1px solid #27ae60;
}

.status-pending {
    background: rgba(243, 156, 18, 0.1);
    color: #f39c12;
    border: 1px solid #f39c12;
}

.status-rejected {
    background: rgba(231, 76, 60, 0.1);
    color: #e74c3c;
    border: 1px solid #e74c3c;
}

.status-not_submitted {
    background: rgba(160, 174, 192, 0.1);
    color: #718096;
    border: 1px solid #a0aec0;
}

.info-box {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    border-left: 4px solid #667eea;
}

.info-box.warning {
    border-left-color: #f39c12;
    background: #fff9e6;
}

.info-box.success {
    border-left-color: #27ae60;
    background: #f0fff4;
}

.info-box.danger {
    border-left-color: #e74c3c;
    background: #fff5f5;
}

.btn-verify {
    background: var(--primary-gradient);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 50px;
    font-weight: 600;
    transition: all 0.3s ease;
    width: 100%;
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.btn-verify:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(102,126,234,0.4);
    color: white;
}

.btn-verify:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}

.btn-view-document {
    background: #f8fafc;
    color: #667eea;
    border: 1px solid #667eea;
    padding: 8px 20px;
    border-radius: 50px;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
}

.btn-view-document:hover {
    background: #667eea;
    color: white;
    text-decoration: none;
}

.btn-outline-secondary {
    border: 1px solid #dee2e6;
    color: #6c757d;
    transition: all 0.3s ease;
}

.btn-outline-secondary:hover {
    background: #f8f9fa;
    color: #495057;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.btn-edit {
    background: #6c757d;
    color: white;
    border: none;
    padding: 8px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    transition: all 0.3s ease;
    margin-right: 5px;
}

.btn-edit:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

.btn-delete {
    background: #dc3545;
    color: white;
    border: none;
    padding: 8px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
    transition: all 0.3s ease;
}

.btn-delete:hover {
    background: #c82333;
    transform: translateY(-2px);
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 10px;
}

.verification-timeline {
    position: relative;
    padding-left: 30px;
}

.verification-timeline::before {
    content: '';
    position: absolute;
    left: 10px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--primary-gradient);
}

.timeline-item {
    position: relative;
    padding-bottom: 25px;
}

.timeline-item:last-child {
    padding-bottom: 0;
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -24px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #667eea;
    border: 2px solid white;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
}

.benefits-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.benefit-item {
    text-align: center;
    padding: 20px;
    background: #f8fafc;
    border-radius: 10px;
    transition: all 0.3s ease;
}

.benefit-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 20px rgba(0,0,0,0.05);
}

.benefit-item i {
    font-size: 2rem;
    color: #667eea;
    margin-bottom: 10px;
}

.benefit-item h6 {
    margin-bottom: 5px;
    font-weight: 600;
    color: #2c3e50;
}

.benefit-item p {
    font-size: 0.9rem;
    color: #718096;
    margin: 0;
}

.upload-area {
    border: 2px dashed #cbd5e0;
    border-radius: 10px;
    padding: 30px;
    text-align: center;
    background: #f8fafc;
    cursor: pointer;
    transition: all 0.3s ease;
}

.upload-area:hover {
    border-color: #667eea;
    background: #f0f4ff;
}

.upload-area i {
    font-size: 3rem;
    color: #667eea;
    margin-bottom: 10px;
}

.document-preview {
    max-width: 100%;
    max-height: 200px;
    border-radius: 10px;
    margin-top: 10px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.toast-notification {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
    min-width: 300px;
    background: white;
    border-radius: 10px;
    padding: 15px 20px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.15);
    display: none;
    animation: slideIn 0.3s ease;
}

.toast-notification.show {
    display: block;
}

.toast-notification.success {
    border-left: 4px solid #27ae60;
}

.toast-notification.error {
    border-left: 4px solid #e74c3c;
}

.toast-notification.warning {
    border-left: 4px solid #f39c12;
}

@keyframes slideIn {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255,255,255,0.9);
    z-index: 10000;
    display: none;
    justify-content: center;
    align-items: center;
}

.loading-overlay.show {
    display: flex;
}

.loading-spinner {
    width: 50px;
    height: 50px;
    border: 4px solid #f3f3f3;
    border-top: 4px solid #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.verification-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    margin-left: 10px;
}

.verification-badge.premium {
    background: linear-gradient(135deg, #f7b731, #f39c12);
    color: white;
}

.verification-badge.standard {
    background: linear-gradient(135deg, #3498db, #2980b9);
    color: white;
}

.verification-badge.basic {
    background: linear-gradient(135deg, #95a5a6, #7f8c8d);
    color: white;
}

@media (max-width: 768px) {
    .verification-container {
        padding: 15px;
    }
    
    .verification-header {
        padding: 20px;
    }
    
    .verification-badge-large {
        width: 60px;
        height: 60px;
        font-size: 2rem;
    }
    
    .benefits-grid {
        grid-template-columns: 1fr;
    }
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

.verification-card {
    animation: fadeIn 0.5s ease;
}
</style>

<!-- Toast Notification Container -->
<div id="toastNotification" class="toast-notification">
    <div class="d-flex align-items-center">
        <i class="fas fa-check-circle me-2" id="toastIcon"></i>
        <div id="toastMessage" class="flex-grow-1"></div>
        <button type="button" class="btn-close" onclick="hideToast()"></button>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="loading-overlay">
    <div class="loading-spinner"></div>
</div>

<div class="verification-container">
    <!-- Navigation -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center">
            <?php if ($avatar['url'] && $avatar['has_custom']): ?>
                <img src="<?php echo $avatar['url']; ?>" alt="Profile" class="rounded-circle me-3" style="width: 50px; height: 50px; object-fit: cover; border: 2px solid #667eea;">
            <?php else: ?>
                <div class="rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: var(--primary-gradient); color: white; font-weight: 600; font-size: 1.2rem;">
                    <?php echo $avatar['initials']; ?>
                </div>
            <?php endif; ?>
            <div>
                <h2 class="mb-0">
                    <i class="fas fa-check-circle me-2" style="color: #667eea;"></i>
                    Verification Center
                </h2>
                <p class="text-muted mb-0">Welcome, <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></p>
            </div>
        </div>
        <a href="<?php echo url('dashboard/handyman/dashboard.php'); ?>" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
        </a>
    </div>

    <!-- Header -->
    <div class="verification-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="verification-badge-large">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h1 class="display-6 mb-2">Verify Your Identity</h1>
                <p class="lead mb-0">Complete the verification process to unlock more jobs and build trust with homeowners.</p>
                <?php if ($status['overall_status'] === 'verified'): ?>
                    <div class="mt-3" id="verificationBadge">
                        <span class="verification-badge premium">
                            <i class="fas fa-crown me-1"></i> Fully Verified
                        </span>
                    </div>
                <?php elseif ($status['overall_status'] === 'pending'): ?>
                    <div class="mt-3" id="verificationBadge">
                        <span class="verification-badge standard">
                            <i class="fas fa-clock me-1"></i> Pending Review
                        </span>
                    </div>
                <?php else: ?>
                    <div class="mt-3" id="verificationBadge">
                        <span class="verification-badge basic">
                            <i class="fas fa-shield-alt me-1"></i> Not Verified
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="verification-progress-circle">
                    <svg viewBox="0 0 120 120" class="w-100 h-100">
                        <circle cx="60" cy="60" r="54" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="8" class="progress-circle-bg"/>
                        <circle cx="60" cy="60" r="54" fill="none" stroke="white" stroke-width="8" 
                                stroke-dasharray="339.292" 
                                stroke-dashoffset="<?php echo 339.292 - (339.292 * $status['progress'] / 100); ?>" 
                                stroke-linecap="round" class="progress-circle-fill" id="progressCircleFill"/>
                        <text x="60" y="60" text-anchor="middle" dy="0.3em" fill="white" font-size="16" font-weight="bold" id="progressText">
                            <?php echo $status['progress']; ?>%
                        </text>
                    </svg>
                </div>
                <p class="mt-2 mb-0" id="progressStatus">
                    <?php echo $status['completed']; ?>/<?php echo $status['total']; ?> Completed
                </p>
            </div>
        </div>
    </div>

    <!-- Display Messages -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show animate__animated animate__fadeIn" role="alert">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'danger' ? 'exclamation-circle' : 'info-circle'); ?> me-2"></i>
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Benefits Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="verification-card">
                <h5 class="mb-3">
                    <i class="fas fa-star text-warning me-2"></i>
                    Benefits of Verification
                </h5>
                <div class="benefits-grid">
                    <div class="benefit-item">
                        <i class="fas fa-check-circle"></i>
                        <h6>Verified Badge</h6>
                        <p>Get a verified badge on your profile</p>
                    </div>
                    <div class="benefit-item">
                        <i class="fas fa-chart-line"></i>
                        <h6>More Jobs</h6>
                        <p>Access to premium job listings</p>
                    </div>
                    <div class="benefit-item">
                        <i class="fas fa-star"></i>
                        <h6>Higher Ranking</h6>
                        <p>Appear higher in search results</p>
                    </div>
                    <div class="benefit-item">
                        <i class="fas fa-shield-alt"></i>
                        <h6>Trust Badge</h6>
                        <p>Build trust with homeowners</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Verification Cards -->
    <div class="row" id="verificationCards">
        <?php
        $verification_types = [
            'identity' => ['icon' => 'fa-id-card', 'title' => 'Identity Verification'],
            'documents' => ['icon' => 'fa-file-alt', 'title' => 'Business Documents'],
            'insurance' => ['icon' => 'fa-shield-alt', 'title' => 'Insurance Verification']
        ];
        
        foreach ($verification_types as $type => $info):
            $type_status = isset($verifications[$type]) ? $verifications[$type]['status'] : 'not_started';
            $status_class = $type_status === 'approved' ? 'status-approved' : 
                           ($type_status === 'rejected' ? 'status-rejected' : 
                           ($type_status === 'pending' ? 'status-pending' : 'status-not_submitted'));
            
            $document = $verifications[$type] ?? null;
            $document_path = $document ? $document['document_path'] : '';
            $submitted_date = $document && $document['submitted_at'] ? date('M d, Y', strtotime($document['submitted_at'])) : '';
            $admin_notes = $document ? $document['admin_notes'] : '';
            $rejection_reason = $document ? ($document['rejection_reason'] ?? '') : '';
            $doc_id = $document ? $document['id'] : 0;
            $metadata = $document ? ($document['metadata'] ?? []) : [];
        ?>
        <div class="col-lg-4 mb-4">
            <div class="verification-card h-100" id="<?php echo $type; ?>Card" data-doc-id="<?php echo $doc_id; ?>" data-status="<?php echo $type_status; ?>">
                <div class="verification-icon <?php echo $type; ?>">
                    <i class="fas <?php echo $info['icon']; ?>"></i>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0"><?php echo $info['title']; ?></h5>
                    <span class="verification-status <?php echo $status_class; ?>" id="<?php echo $type; ?>Status">
                        <?php echo ucfirst(str_replace('_', ' ', $type_status)); ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    <?php echo $type === 'identity' ? 'Upload a valid government-issued ID.' : 
                        ($type === 'documents' ? 'Upload your business licenses and certifications.' : 
                        'Upload your liability insurance certificates.'); ?>
                </p>
                
                <div id="<?php echo $type; ?>Content">
                    <?php if ($document && $document['id']): ?>
                        <?php if ($type_status === 'approved'): ?>
                            <div class="info-box success">
                                <div class="d-flex align-items-center mb-2">
                                    <i class="fas fa-check-circle text-success me-2"></i>
                                    <strong>Verified</strong>
                                    <?php if ($submitted_date): ?>
                                        <small class="ms-auto text-muted"><?php echo $submitted_date; ?></small>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($document_path)): ?>
                                    <button class="btn-view-document w-100 text-center mt-2" onclick="viewDocument('<?php echo $document_path; ?>')">
                                        <i class="fas fa-eye me-2"></i>View Document
                                    </button>
                                <?php endif; ?>
                            </div>
                            
                        <?php elseif ($type_status === 'rejected'): ?>
                            <div class="info-box danger">
                                <div class="d-flex align-items-center mb-2">
                                    <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                                    <strong>Rejected</strong>
                                    <?php if ($submitted_date): ?>
                                        <small class="ms-auto text-muted"><?php echo $submitted_date; ?></small>
                                    <?php endif; ?>
                                </div>
                                <p class="small mb-2"><?php echo $rejection_reason ?: $admin_notes ?: 'Document could not be verified. Please resubmit.'; ?></p>
                                <?php if (!empty($document_path)): ?>
                                    <button class="btn-view-document w-100 text-center mb-2" onclick="viewDocument('<?php echo $document_path; ?>')">
                                        <i class="fas fa-eye me-2"></i>View Document
                                    </button>
                                <?php endif; ?>
                                <button class="btn btn-verify btn-sm w-100 mt-2" onclick="openSubmitModal('<?php echo $type; ?>')">
                                    <i class="fas fa-redo me-2"></i>Resubmit
                                </button>
                            </div>
                            
                        <?php elseif ($type_status === 'pending'): ?>
                            <div class="info-box warning">
                                <div class="d-flex align-items-center mb-2">
                                    <i class="fas fa-clock text-warning me-2"></i>
                                    <strong>Pending Review</strong>
                                    <?php if ($submitted_date): ?>
                                        <small class="ms-auto text-muted"><?php echo $submitted_date; ?></small>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($document_path)): ?>
                                    <button class="btn-view-document w-100 text-center mb-2" onclick="viewDocument('<?php echo $document_path; ?>')">
                                        <i class="fas fa-eye me-2"></i>View Document
                                    </button>
                                <?php endif; ?>
                                <div class="action-buttons">
                                    <button class="btn-edit" onclick="openEditModal(<?php echo $doc_id; ?>, '<?php echo $type; ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button class="btn-delete" onclick="deleteDocument(<?php echo $doc_id; ?>, '<?php echo $type; ?>')">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                
                <?php if (!isset($verifications[$type]['id']) || $type_status === 'rejected' || $type_status === 'not_started'): ?>
                    <button class="btn btn-verify mt-3" onclick="openSubmitModal('<?php echo $type; ?>')">
                        <i class="fas fa-upload me-2"></i>
                        <?php echo (isset($verifications[$type]['id']) && $type_status === 'rejected') ? 'Resubmit' : 'Submit'; ?> 
                        <?php echo $type === 'identity' ? 'Identity' : ($type === 'documents' ? 'Documents' : 'Insurance'); ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Verification Timeline -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="verification-card">
                <h5 class="mb-3">
                    <i class="fas fa-history me-2" style="color: #667eea;"></i>
                    Verification Timeline
                </h5>
                <div class="verification-timeline" id="timeline">
                    <?php 
                    if (!empty($verifications) && is_array($verifications)):
                        // Filter out items without submission date
                        $timeline_items = array_filter($verifications, function($v) {
                            return !empty($v['submitted_at']);
                        });
                        
                        if (!empty($timeline_items)):
                            // Sort by date (most recent first)
                            uasort($timeline_items, function($a, $b) {
                                return strtotime($b['submitted_at']) - strtotime($a['submitted_at']);
                            });
                            
                            foreach ($timeline_items as $type => $verification): 
                    ?>
                                <div class="timeline-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo ucfirst(str_replace('_', ' ', $type)); ?> Verification</h6>
                                            <p class="small text-muted mb-2">
                                                Status: 
                                                <span class="badge <?php 
                                                    echo $verification['status'] === 'approved' ? 'bg-success' : 
                                                        ($verification['status'] === 'rejected' ? 'bg-danger' : 'bg-warning'); 
                                                ?>">
                                                    <?php echo ucfirst($verification['status']); ?>
                                                </span>
                                            </p>
                                            <?php if (!empty($verification['admin_notes'])): ?>
                                                <p class="small mb-1">
                                                    <i class="fas fa-comment me-1"></i>
                                                    Admin note: <?php echo htmlspecialchars($verification['admin_notes']); ?>
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end small">
                                            <div><i class="far fa-calendar-alt me-1"></i> Submitted: <?php echo date('M d, Y', strtotime($verification['submitted_at'])); ?></div>
                                            <?php if (!empty($verification['reviewed_at'])): ?>
                                                <div><i class="far fa-check-circle me-1"></i> Reviewed: <?php echo date('M d, Y', strtotime($verification['reviewed_at'])); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php 
                            endforeach;
                        else:
                            ?>
                            <p class="text-muted text-center py-3">No verification history yet. Submit your first verification to get started.</p>
                        <?php 
                        endif;
                    else: 
                    ?>
                        <p class="text-muted text-center py-3">No verification history yet. Submit your first verification to get started.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Submit Modal -->
<div class="modal fade" id="submitModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="submitForm" enctype="multipart/form-data">
                <input type="hidden" name="ajax" value="1">
                <input type="hidden" name="action" value="submit_verification">
                <input type="hidden" name="verification_type" id="submitType" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="submitTitle">
                        <i class="fas fa-upload me-2"></i>
                        Upload Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="upload-area" onclick="document.getElementById('submitFile').click();">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <h6>Click to upload or drag and drop</h6>
                        <p class="small text-muted">Supported formats: JPG, PNG, PDF (Max 10MB)</p>
                        <input type="file" id="submitFile" name="document" class="d-none" accept=".jpg,.jpeg,.png,.pdf" required>
                    </div>
                    
                    <div id="submitPreview" class="text-center mt-3 d-none">
                        <img src="" alt="Preview" class="img-fluid document-preview">
                        <p class="small text-muted mt-2" id="submitFileName"></p>
                    </div>
                    
                    <!-- Identity Fields -->
                    <div id="identityFields" class="document-fields d-none mt-3">
                        <h6 class="mb-2">Identity Document Details</h6>
                        <div class="mb-2">
                            <input type="text" class="form-control" name="full_name" placeholder="Full Name" value="<?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?>">
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="text" class="form-control" name="document_number" placeholder="Document Number">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                        <div>
                            <input type="text" class="form-control" name="issued_by" placeholder="Issued By">
                        </div>
                    </div>
                    
                    <!-- Documents Fields -->
                    <div id="documentsFields" class="document-fields d-none mt-3">
                        <h6 class="mb-2">Business Document Details</h6>
                        <div class="mb-2">
                            <select class="form-select" name="document_type">
                                <option value="">Select document type</option>
                                <option value="business_license">Business License</option>
                                <option value="certification">Professional Certification</option>
                                <option value="qualification">Trade Qualification</option>
                                <option value="diploma">Diploma/Degree</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <textarea class="form-control" name="description" rows="2" placeholder="Description"></textarea>
                        </div>
                        <div class="mb-2">
                            <input type="text" class="form-control" name="issued_by" placeholder="Issued By">
                        </div>
                        <div class="row">
                            <div class="col">
                                <input type="date" class="form-control" name="issue_date" placeholder="Issue Date">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Insurance Fields -->
                    <div id="insuranceFields" class="document-fields d-none mt-3">
                        <h6 class="mb-2">Insurance Details</h6>
                        <div class="mb-2">
                            <select class="form-select" name="insurance_type">
                                <option value="">Select insurance type</option>
                                <option value="liability">Liability Insurance</option>
                                <option value="workers_comp">Workers' Compensation</option>
                                <option value="bond">Bond</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="text" class="form-control" name="policy_number" placeholder="Policy Number">
                            </div>
                            <div class="col">
                                <input type="text" class="form-control" name="coverage_amount" placeholder="Coverage Amount">
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="date" class="form-control" name="effective_date" placeholder="Effective Date">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                        <div>
                            <input type="text" class="form-control" name="provider" placeholder="Insurance Provider">
                        </div>
                    </div>
                    
                    <div class="info-box mt-3">
                        <i class="fas fa-info-circle me-2 text-info"></i>
                        <span id="infoText">Please ensure the document is clearly visible and all information is readable.</span>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-verify" id="submitBtn">
                        <i class="fas fa-upload me-2"></i>Submit
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editForm" enctype="multipart/form-data">
                <input type="hidden" name="ajax" value="1">
                <input type="hidden" name="action" value="update_verification">
                <input type="hidden" name="verification_type" id="editType" value="">
                <input type="hidden" name="doc_id" id="editDocId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="editTitle">
                        <i class="fas fa-edit me-2"></i>
                        Edit Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="upload-area" onclick="document.getElementById('editFile').click();">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <h6>Click to upload new file (optional)</h6>
                        <p class="small text-muted">Leave empty to keep current document</p>
                        <input type="file" id="editFile" name="document" class="d-none" accept=".jpg,.jpeg,.png,.pdf">
                    </div>
                    
                    <div id="editPreview" class="text-center mt-3 d-none">
                        <img src="" alt="Preview" class="img-fluid document-preview">
                        <p class="small text-muted mt-2" id="editFileName"></p>
                    </div>
                    
                    <!-- Edit Identity Fields -->
                    <div id="editIdentityFields" class="edit-fields d-none mt-3">
                        <h6 class="mb-2">Identity Document Details</h6>
                        <div class="mb-2">
                            <input type="text" class="form-control" name="full_name" placeholder="Full Name">
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="text" class="form-control" name="document_number" placeholder="Document Number">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                        <div>
                            <input type="text" class="form-control" name="issued_by" placeholder="Issued By">
                        </div>
                    </div>
                    
                    <!-- Edit Documents Fields -->
                    <div id="editDocumentsFields" class="edit-fields d-none mt-3">
                        <h6 class="mb-2">Business Document Details</h6>
                        <div class="mb-2">
                            <select class="form-select" name="document_type">
                                <option value="">Select document type</option>
                                <option value="business_license">Business License</option>
                                <option value="certification">Professional Certification</option>
                                <option value="qualification">Trade Qualification</option>
                                <option value="diploma">Diploma/Degree</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <textarea class="form-control" name="description" rows="2" placeholder="Description"></textarea>
                        </div>
                        <div class="mb-2">
                            <input type="text" class="form-control" name="issued_by" placeholder="Issued By">
                        </div>
                        <div class="row">
                            <div class="col">
                                <input type="date" class="form-control" name="issue_date" placeholder="Issue Date">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Edit Insurance Fields -->
                    <div id="editInsuranceFields" class="edit-fields d-none mt-3">
                        <h6 class="mb-2">Insurance Details</h6>
                        <div class="mb-2">
                            <select class="form-select" name="insurance_type">
                                <option value="">Select insurance type</option>
                                <option value="liability">Liability Insurance</option>
                                <option value="workers_comp">Workers' Compensation</option>
                                <option value="bond">Bond</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="text" class="form-control" name="policy_number" placeholder="Policy Number">
                            </div>
                            <div class="col">
                                <input type="text" class="form-control" name="coverage_amount" placeholder="Coverage Amount">
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <input type="date" class="form-control" name="effective_date" placeholder="Effective Date">
                            </div>
                            <div class="col">
                                <input type="date" class="form-control" name="expiry_date" placeholder="Expiry Date">
                            </div>
                        </div>
                        <div>
                            <input type="text" class="form-control" name="provider" placeholder="Insurance Provider">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-verify" id="editBtn">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Document View Modal -->
<div class="modal fade" id="documentViewModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-file-alt me-2"></i>
                    Document Viewer
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="document-viewer" id="documentViewer" style="background: #2c3e50; padding: 20px; min-height: 500px; display: flex; align-items: center; justify-content: center;"></div>
            </div>
            <div class="modal-footer">
                <a href="#" id="downloadDocumentBtn" class="btn btn-primary" download>
                    <i class="fas fa-download me-2"></i>Download
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Add animation CSS -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Global variables
let currentType = '';
let currentDocId = 0;
let verifications = <?php echo json_encode($verifications); ?>;
let statusData = <?php echo json_encode($status); ?>;
let lastUpdate = Date.now();

// Toast functions
function showToast(message, type = 'success') {
    const toast = document.getElementById('toastNotification');
    const icon = document.getElementById('toastIcon');
    const messageEl = document.getElementById('toastMessage');
    
    toast.className = 'toast-notification show ' + type;
    
    const icons = {
        'success': 'fa-check-circle text-success',
        'error': 'fa-exclamation-circle text-danger',
        'warning': 'fa-exclamation-triangle text-warning',
        'info': 'fa-info-circle text-info'
    };
    
    icon.className = `fas ${icons[type] || icons.info} me-2`;
    messageEl.textContent = message;
    
    setTimeout(() => toast.classList.remove('show'), 5000);
}

function hideToast() {
    document.getElementById('toastNotification').classList.remove('show');
}

// Loading
function showLoading() {
    document.getElementById('loadingOverlay').classList.add('show');
}

function hideLoading() {
    document.getElementById('loadingOverlay').classList.remove('show');
}

// View document
function viewDocument(filePath) {
    const viewer = document.getElementById('documentViewer');
    const downloadBtn = document.getElementById('downloadDocumentBtn');
    const fileExt = filePath.split('.').pop().toLowerCase();
    
    downloadBtn.href = '<?php echo url('uploads/verifications/'); ?>' + filePath;
    
    if (fileExt === 'pdf') {
        viewer.innerHTML = '<iframe src="<?php echo url('uploads/verifications/'); ?>' + filePath + '" style="width:100%; height:70vh; border:none;"></iframe>';
    } else if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExt)) {
        viewer.innerHTML = '<img src="<?php echo url('uploads/verifications/'); ?>' + filePath + '" alt="Document" style="max-width:100%; max-height:70vh;">';
    } else {
        viewer.innerHTML = `
            <div class="text-center p-5">
                <i class="fas fa-file-alt fa-5x mb-3" style="color: #dc3545;"></i>
                <h4 class="text-white mb-3">Cannot preview this file</h4>
                <a href="<?php echo url('uploads/verifications/'); ?>${filePath}" class="btn btn-light" download>Download</a>
            </div>
        `;
    }
    
    new bootstrap.Modal(document.getElementById('documentViewModal')).show();
}

// Open submit modal
function openSubmitModal(type) {
    currentType = type;
    document.getElementById('submitType').value = type;
    
    const titles = {
        'identity': 'Upload Identity Document',
        'documents': 'Upload Business Documents',
        'insurance': 'Upload Insurance Documents'
    };
    
    document.getElementById('submitTitle').innerHTML = `<i class="fas fa-upload me-2"></i>${titles[type]}`;
    
    document.querySelectorAll('#submitModal .document-fields').forEach(f => f.classList.add('d-none'));
    document.getElementById(type + 'Fields').classList.remove('d-none');
    
    document.getElementById('submitForm').reset();
    document.getElementById('submitPreview').classList.add('d-none');
    
    new bootstrap.Modal(document.getElementById('submitModal')).show();
}

// Open edit modal
function openEditModal(docId, type) {
    // Check if document is in pending or rejected state
    const card = document.getElementById(type + 'Card');
    const status = card ? card.dataset.status : '';
    
    if (status !== 'pending' && status !== 'rejected') {
        showToast('This document cannot be edited in its current state.', 'warning');
        return;
    }
    
    currentDocId = docId;
    currentType = type;
    
    document.getElementById('editDocId').value = docId;
    document.getElementById('editType').value = type;
    
    const titles = {
        'identity': 'Edit Identity Document',
        'documents': 'Edit Business Documents',
        'insurance': 'Edit Insurance Documents'
    };
    
    document.getElementById('editTitle').innerHTML = `<i class="fas fa-edit me-2"></i>${titles[type]}`;
    
    document.querySelectorAll('#editModal .edit-fields').forEach(f => f.classList.add('d-none'));
    document.getElementById('edit' + type.charAt(0).toUpperCase() + type.slice(1) + 'Fields').classList.remove('d-none');
    
    document.getElementById('editForm').reset();
    document.getElementById('editPreview').classList.add('d-none');
    
    // Load existing data if available
    if (verifications[type] && verifications[type].metadata) {
        const metadata = verifications[type].metadata;
        const details = metadata.document_details || {};
        const form = document.getElementById('editForm');
        
        if (type === 'identity') {
            form.full_name.value = details.full_name || '';
            form.document_number.value = details.document_number || '';
            form.expiry_date.value = details.expiry_date || '';
            form.issued_by.value = details.issued_by || '';
        } else if (type === 'documents') {
            if (form.document_type) form.document_type.value = details.document_subtype || '';
            if (form.description) form.description.value = details.description || '';
            if (form.issued_by) form.issued_by.value = details.issued_by || '';
            if (form.issue_date) form.issue_date.value = details.issue_date || '';
            if (form.expiry_date) form.expiry_date.value = details.expiry_date || '';
        } else if (type === 'insurance') {
            if (form.insurance_type) form.insurance_type.value = details.insurance_type || '';
            if (form.policy_number) form.policy_number.value = details.policy_number || '';
            if (form.coverage_amount) form.coverage_amount.value = details.coverage_amount || '';
            if (form.effective_date) form.effective_date.value = details.effective_date || '';
            if (form.expiry_date) form.expiry_date.value = details.expiry_date || '';
            if (form.provider) form.provider.value = details.provider || '';
        }
    }
    
    new bootstrap.Modal(document.getElementById('editModal')).show();
}

// Delete document
function deleteDocument(docId, type) {
    // Check if document is in pending or rejected state
    const card = document.getElementById(type + 'Card');
    const status = card ? card.dataset.status : '';
    
    if (status !== 'pending' && status !== 'rejected') {
        showToast('This document cannot be deleted in its current state.', 'warning');
        return;
    }
    
    if (!confirm('Are you sure you want to delete this document? This action cannot be undone.')) return;
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'delete_verification');
    formData.append('doc_id', docId);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        if (data.success) {
            showToast(data.message, 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        hideLoading();
        showToast('Error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
}

// File preview for submit
document.getElementById('submitFile')?.addEventListener('change', function(e) {
    if (this.files && this.files[0]) {
        const file = this.files[0];
        document.getElementById('submitFileName').textContent = file.name;
        
        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = e => {
                document.querySelector('#submitPreview img').src = e.target.result;
                document.getElementById('submitPreview').classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        } else {
            document.querySelector('#submitPreview img').src = 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/icons/file-pdf.svg';
            document.getElementById('submitPreview').classList.remove('d-none');
        }
    }
});

// File preview for edit
document.getElementById('editFile')?.addEventListener('change', function(e) {
    if (this.files && this.files[0]) {
        const file = this.files[0];
        document.getElementById('editFileName').textContent = file.name;
        
        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = e => {
                document.querySelector('#editPreview img').src = e.target.result;
                document.getElementById('editPreview').classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        } else {
            document.querySelector('#editPreview img').src = 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/icons/file-pdf.svg';
            document.getElementById('editPreview').classList.remove('d-none');
        }
    }
});

// Submit form
document.getElementById('submitForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    showLoading();
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        if (data.success) {
            showToast(data.message, 'success');
            bootstrap.Modal.getInstance(document.getElementById('submitModal')).hide();
            setTimeout(() => location.reload(), 1500);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        hideLoading();
        showToast('Error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
});

// Edit form
document.getElementById('editForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    showLoading();
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        if (data.success) {
            showToast(data.message, 'success');
            bootstrap.Modal.getInstance(document.getElementById('editModal')).hide();
            setTimeout(() => location.reload(), 1500);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        hideLoading();
        showToast('Error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
});

// Update progress
function updateProgress(progress) {
    const circle = document.getElementById('progressCircleFill');
    const text = document.getElementById('progressText');
    const status = document.getElementById('progressStatus');
    
    if (circle) {
        const circumference = 2 * Math.PI * 54;
        const offset = circumference - (progress / 100) * circumference;
        circle.style.strokeDashoffset = offset;
    }
    
    if (text) text.textContent = Math.round(progress) + '%';
    if (status) status.textContent = statusData.completed + '/' + statusData.total + ' Completed';
}

// Update verification UI
function updateVerificationUI(newVerifications, newStatus) {
    if (newVerifications) verifications = newVerifications;
    if (newStatus) statusData = newStatus;
    
    updateProgress(statusData.progress);
}

// Check for updates (silent, no indicators)
function checkForUpdates() {
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'get_verifications');
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            let hasChanges = false;
            
            for (let type in data.verifications) {
                if (!verifications[type] || 
                    verifications[type].status !== data.verifications[type].status) {
                    hasChanges = true;
                    break;
                }
            }
            
            if (hasChanges) {
                verifications = data.verifications;
                statusData = data.status;
                showToast('Your verification status has been updated!', 'info');
                setTimeout(() => location.reload(), 2000);
            }
        }
    })
    .catch(error => console.error('Update check error:', error));
}

// Auto-hide alerts
setTimeout(() => {
    document.querySelectorAll('.alert').forEach(a => a.remove());
}, 5000);

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    // Check for updates every 30 seconds
    setInterval(checkForUpdates, 30000);
});
</script>

<?php
// Create verification upload directories
$upload_dir = __DIR__ . '/../../uploads/verifications/';
if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);

$user_upload_dir = __DIR__ . '/../../uploads/verifications/' . $user_id . '/';
if (!file_exists($user_upload_dir)) mkdir($user_upload_dir, 0777, true);

require_once '../../includes/components/footer.php';
ob_end_flush();
?>