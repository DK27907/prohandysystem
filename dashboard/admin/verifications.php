<?php
// dashboard/admin/verifications.php
ob_start();
define('PAGE_TITLE', 'Document Verifications');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/verification_functions.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';

// ============== AVATAR HELPER FUNCTIONS ==============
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
            
            // Get initials
            $initials = '';
            if (!empty($first_name)) $initials .= strtoupper(substr($first_name, 0, 1));
            if (!empty($last_name)) $initials .= strtoupper(substr($last_name, 0, 1));
            if (empty($initials)) $initials = '?';
            
            $has_custom = !empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== null;
            
            if ($has_custom) {
                $avatar_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
                if (file_exists($avatar_path)) {
                    return [
                        'url' => '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time(),
                        'initials' => $initials,
                        'has_custom' => true
                    ];
                }
            }
            
            // Generate consistent color based on user_id
            $colors = ['4361ee', '3a56d4', '10b981', 'f59e0b', 'ef4444', '6366f1', '8b5cf6', 'ec4899'];
            $color_index = $user_id % count($colors);
            $color = $colors[$color_index];
            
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

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;

$success_message = '';
$error_message = '';

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['doc_id'])) {
        $doc_id = (int)$_POST['doc_id'];
        $notes = $_POST['notes'] ?? '';
        $rejection_reason = $_POST['rejection_reason'] ?? '';
        
        if ($_POST['action'] === 'approve') {
            $result = reviewDocument($doc_id, $_SESSION['user_id'], 'approved', $notes);
            if ($result['success']) {
                $success_message = $result['message'];
                if (isset($result['verification_result']['is_verified']) && $result['verification_result']['is_verified']) {
                    $success_message .= ' Handyman is now fully verified!';
                }
            } else {
                $error_message = $result['message'];
            }
        } elseif ($_POST['action'] === 'reject') {
            if (empty($rejection_reason)) {
                $error_message = 'Rejection reason is required';
            } else {
                $result = reviewDocument($doc_id, $_SESSION['user_id'], 'rejected', $notes, $rejection_reason);
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
            }
        }
        
        // Redirect to prevent form resubmission
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING']);
        exit();
    }
}

// Get filters
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'pending';
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get verifications
$documents = getVerifications([
    'status' => $status_filter !== 'all' ? $status_filter : null,
    'document_type' => $type_filter ?: null,
    'search' => $search_term ?: null
]);

// Get statistics
$stats = getVerificationStats();

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
:root {
    --primary: #4361ee;
    --primary-dark: #3a56d4;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --gray-100: #f3f4f6;
    --gray-200: #e5e7eb;
    --gray-300: #d1d5db;
    --gray-600: #4b5563;
    --gray-800: #1f2937;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #f9fafb;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

.verifications-container {
    max-width: 1600px;
    margin: 2rem auto;
    padding: 0 2rem;
}

/* Header */
.page-header {
    background: white;
    border-radius: 20px;
    padding: 1.5rem 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
}

.header-title h1 {
    font-size: 1.8rem;
    font-weight: 600;
    color: var(--gray-800);
    margin-bottom: 0.25rem;
}

.header-title p {
    color: var(--gray-600);
    font-size: 0.95rem;
}

.header-actions {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.header-actions .btn {
    padding: 0.6rem 1.2rem;
    border-radius: 50px;
    font-size: 0.9rem;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.btn-outline-primary {
    border: 2px solid var(--primary);
    color: var(--primary);
    background: transparent;
}

.btn-outline-primary:hover {
    background: var(--primary);
    color: white;
}

.btn-outline-success {
    border: 2px solid var(--success);
    color: var(--success);
    background: transparent;
}

.btn-outline-success:hover {
    background: var(--success);
    color: white;
}

.btn-outline-danger {
    border: 2px solid var(--danger);
    color: var(--danger);
    background: transparent;
}

.btn-outline-danger:hover {
    background: var(--danger);
    color: white;
}

.btn-outline-secondary {
    border: 2px solid var(--gray-300);
    color: var(--gray-600);
    background: transparent;
}

.btn-outline-secondary:hover {
    background: var(--gray-100);
    color: var(--gray-800);
}

/* Stats Grid */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.stat-card {
    background: white;
    border-radius: 16px;
    padding: 1.5rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: center;
    gap: 1rem;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
}

.stat-icon {
    width: 54px;
    height: 54px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
}

.stat-icon.primary {
    background: rgba(67, 97, 238, 0.1);
    color: var(--primary);
}

.stat-icon.success {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
}

.stat-icon.warning {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
}

.stat-icon.info {
    background: rgba(99, 102, 241, 0.1);
    color: #6366f1;
}

.stat-content h3 {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--gray-800);
    line-height: 1.2;
    margin-bottom: 0.25rem;
}

.stat-content p {
    color: var(--gray-600);
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Filter Bar */
.filter-bar {
    background: white;
    border-radius: 16px;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    align-items: center;
}

.filter-group {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 0.5rem 1.2rem;
    border-radius: 50px;
    font-size: 0.9rem;
    font-weight: 500;
    border: 1px solid var(--gray-200);
    background: white;
    color: var(--gray-600);
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.2s;
}

.filter-btn:hover {
    background: var(--gray-100);
    border-color: var(--gray-300);
}

.filter-btn.active {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
}

.filter-btn .count {
    background: rgba(0, 0, 0, 0.1);
    padding: 0.15rem 0.5rem;
    border-radius: 20px;
    font-size: 0.8rem;
}

.filter-btn.active .count {
    background: rgba(255, 255, 255, 0.2);
}

.search-box {
    flex: 1;
    min-width: 280px;
    position: relative;
}

.search-box i {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--gray-400);
}

.search-box input {
    width: 100%;
    padding: 0.75rem 1rem 0.75rem 2.5rem;
    border: 1px solid var(--gray-200);
    border-radius: 50px;
    font-size: 0.95rem;
    transition: all 0.2s;
}

.search-box input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
}

/* Documents Grid */
.documents-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
    gap: 1.5rem;
}

.document-card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    transition: all 0.3s;
    border: 1px solid var(--gray-100);
    position: relative;
}

.document-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
}

.document-card.pending { border-left: 4px solid var(--warning); }
.document-card.approved { border-left: 4px solid var(--success); }
.document-card.rejected { border-left: 4px solid var(--danger); }

/* User Header */
.user-header {
    padding: 1.25rem;
    background: linear-gradient(145deg, #f9fafb, #f3f4f6);
    display: flex;
    align-items: center;
    gap: 1rem;
    border-bottom: 1px solid var(--gray-200);
    position: relative;
}

.user-avatar {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 1.4rem;
    border: 3px solid white;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    object-fit: cover;
}

.user-avatar-image {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

/* Style for ui-avatars */
.user-avatar-image[src*="ui-avatars.com"] {
    object-fit: contain;
}

.user-info {
    flex: 1;
}

.user-info h4 {
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--gray-800);
    margin-bottom: 0.25rem;
}

.user-info .email {
    font-size: 0.85rem;
    color: var(--gray-600);
    display: flex;
    align-items: center;
    gap: 0.25rem;
    margin-bottom: 0.25rem;
    word-break: break-all;
}

.user-stats {
    display: flex;
    gap: 0.5rem;
    font-size: 0.75rem;
    flex-wrap: wrap;
    margin-top: 0.5rem;
}

.user-stats span {
    padding: 0.2rem 0.6rem;
    border-radius: 20px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.user-stats .approved {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
    border: 1px solid rgba(16, 185, 129, 0.2);
}

.user-stats .pending {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
    border: 1px solid rgba(245, 158, 11, 0.2);
}

.user-stats .rejected {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
    border: 1px solid rgba(239, 68, 68, 0.2);
}

/* Status Badge */
.status-badge {
    position: absolute;
    top: 1rem;
    right: 1rem;
    padding: 0.35rem 1rem;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 500;
    z-index: 1;
}

.status-badge.pending {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
    border: 1px solid rgba(245, 158, 11, 0.2);
}

.status-badge.approved {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
    border: 1px solid rgba(16, 185, 129, 0.2);
}

.status-badge.rejected {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
    border: 1px solid rgba(239, 68, 68, 0.2);
}

/* Document Preview */
.document-preview {
    padding: 1.5rem;
    background: var(--gray-100);
    min-height: 200px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    cursor: pointer;
    border-bottom: 1px solid var(--gray-200);
}

.document-preview:hover .preview-overlay {
    opacity: 1;
}

.preview-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s;
}

.preview-overlay span {
    background: white;
    padding: 0.75rem 1.5rem;
    border-radius: 50px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

.document-preview img {
    max-width: 100%;
    max-height: 180px;
    border-radius: 8px;
    object-fit: contain;
}

.pdf-icon {
    text-align: center;
}

.pdf-icon i {
    font-size: 3.5rem;
    color: var(--danger);
}

.pdf-icon span {
    display: block;
    font-size: 0.85rem;
    color: var(--gray-600);
    margin-top: 0.5rem;
}

/* Document Info */
.document-info {
    padding: 1.25rem;
}

.document-type {
    display: inline-block;
    padding: 0.35rem 1rem;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 500;
    margin-bottom: 1rem;
}

.document-type.identity {
    background: rgba(67, 97, 238, 0.1);
    color: var(--primary);
}

.document-type.documents {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
}

.document-type.insurance {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
}

.document-meta {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 0.75rem;
    margin-bottom: 1rem;
}

.meta-item .label {
    font-size: 0.7rem;
    text-transform: uppercase;
    color: var(--gray-600);
    letter-spacing: 0.5px;
    margin-bottom: 0.2rem;
}

.meta-item .value {
    font-weight: 500;
    color: var(--gray-800);
    font-size: 0.9rem;
}

/* Progress Bar */
.progress-section {
    background: var(--gray-100);
    border-radius: 10px;
    padding: 1rem;
    margin: 1rem 0;
}

.progress-header {
    display: flex;
    justify-content: space-between;
    font-size: 0.85rem;
    margin-bottom: 0.5rem;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.progress-header span:first-child {
    color: var(--gray-600);
}

.progress-header span:last-child {
    font-weight: 600;
    color: var(--gray-800);
}

.progress-bar-bg {
    height: 6px;
    background: var(--gray-200);
    border-radius: 3px;
    overflow: hidden;
}

.progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--primary), var(--primary-dark));
    border-radius: 3px;
    transition: width 0.3s ease;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 0.75rem;
    margin-top: 1rem;
    flex-wrap: wrap;
}

.btn-approve, .btn-reject {
    flex: 1;
    min-width: 120px;
    padding: 0.75rem;
    border: none;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
}

.btn-approve {
    background: var(--success);
    color: white;
}

.btn-approve:hover {
    background: #0f9e6e;
    transform: translateY(-2px);
    box-shadow: 0 4px 6px -1px rgba(16, 185, 129, 0.3);
}

.btn-reject {
    background: var(--danger);
    color: white;
}

.btn-reject:hover {
    background: #dc2626;
    transform: translateY(-2px);
    box-shadow: 0 4px 6px -1px rgba(239, 68, 68, 0.3);
}

.btn-download {
    display: block;
    width: 100%;
    padding: 0.75rem;
    background: var(--gray-100);
    border: 1px solid var(--gray-200);
    border-radius: 10px;
    color: var(--gray-700);
    text-decoration: none;
    text-align: center;
    transition: all 0.2s;
    margin-top: 0.75rem;
}

.btn-download:hover {
    background: var(--gray-200);
    color: var(--gray-900);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 4rem 2rem;
    background: white;
    border-radius: 20px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

.empty-state i {
    font-size: 4rem;
    color: var(--gray-300);
    margin-bottom: 1rem;
}

.empty-state h3 {
    color: var(--gray-800);
    margin-bottom: 0.5rem;
}

.empty-state p {
    color: var(--gray-600);
}

/* Alerts */
.alert {
    padding: 1rem 1.5rem;
    border-radius: 12px;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.alert-success {
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(16, 185, 129, 0.2);
    color: var(--success);
}

.alert-danger {
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.2);
    color: var(--danger);
}

/* Modal */
.modal-content {
    border-radius: 20px;
    border: none;
}

.modal-header {
    background: linear-gradient(145deg, var(--primary), var(--primary-dark));
    color: white;
    padding: 1.5rem;
    border: none;
}

.modal-header .btn-close {
    filter: brightness(0) invert(1);
}

.modal-body {
    padding: 1.5rem;
}

.modal-footer {
    padding: 1.5rem;
    border-top: 1px solid var(--gray-200);
    flex-wrap: wrap;
    gap: 0.5rem;
}

/* Responsive Breakpoints */
@media (max-width: 1400px) {
    .documents-grid {
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    }
}

@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 992px) {
    .verifications-container {
        padding: 0 1.5rem;
    }
    
    .page-header {
        padding: 1.25rem;
    }
    
    .header-title h1 {
        font-size: 1.6rem;
    }
}

@media (max-width: 768px) {
    .verifications-container {
        padding: 0 1rem;
        margin: 1rem auto;
    }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .header-actions {
        width: 100%;
        justify-content: flex-start;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .filter-bar {
        flex-direction: column;
        align-items: stretch;
    }
    
    .filter-group {
        justify-content: center;
    }
    
    .documents-grid {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .document-meta {
        grid-template-columns: 1fr;
    }
    
    .action-buttons {
        flex-direction: column;
    }
    
    .btn-approve, .btn-reject {
        width: 100%;
    }
    
    .user-header {
        flex-wrap: wrap;
    }
    
    .user-info {
        width: 100%;
    }
    
    .status-badge {
        position: static;
        display: inline-block;
        margin-bottom: 0.5rem;
    }
}

@media (max-width: 480px) {
    .verifications-container {
        padding: 0 0.75rem;
    }
    
    .page-header {
        padding: 1rem;
    }
    
    .header-title h1 {
        font-size: 1.4rem;
    }
    
    .header-actions {
        flex-direction: column;
        width: 100%;
    }
    
    .header-actions .btn {
        width: 100%;
        justify-content: center;
    }
    
    .filter-group {
        flex-direction: column;
        width: 100%;
    }
    
    .filter-btn {
        width: 100%;
        justify-content: center;
    }
    
    .search-box {
        width: 100%;
        min-width: auto;
    }
    
    .document-preview {
        min-height: 150px;
    }
    
    .progress-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .modal-footer {
        flex-direction: column;
    }
    
    .modal-footer .btn {
        width: 100%;
    }
}

/* Touch-friendly improvements */
@media (hover: none) {
    .document-card:hover {
        transform: none;
    }
    
    .btn-approve:hover, .btn-reject:hover {
        transform: none;
    }
    
    .preview-overlay {
        opacity: 1;
        background: rgba(0, 0, 0, 0.3);
    }
}

/* Animation for new items */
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

.document-card {
    animation: fadeIn 0.3s ease-out;
}

/* Loading state */
.loading {
    opacity: 0.6;
    pointer-events: none;
}
</style>

<div class="verifications-container">
    <!-- Page Header -->
    <div class="page-header">
        <div class="header-title">
            <h1>Document Verifications</h1>
            <p>Review and manage handyman verification documents</p>
        </div>
        <div class="header-actions">
            <a href="?status=pending" class="btn btn-outline-primary">
                <i class="fas fa-clock"></i>
                Pending <span class="badge bg-primary ms-1"><?php echo $stats['total_pending'] ?? 0; ?></span>
            </a>
            <a href="?status=approved" class="btn btn-outline-success">
                <i class="fas fa-check"></i> Approved
            </a>
            <a href="?status=rejected" class="btn btn-outline-danger">
                <i class="fas fa-times"></i> Rejected
            </a>
            <a href="verifications.php" class="btn btn-outline-secondary">
                <i class="fas fa-sync-alt"></i> All
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon primary">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <h3><?php echo number_format($stats['total_pending'] ?? 0); ?></h3>
                <p>Pending Documents</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <h3><?php echo number_format($stats['total_approved_today'] ?? 0); ?></h3>
                <p>Approved Today</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="stat-content">
                <h3><?php echo $stats['avg_review_time'] ?? 0; ?>h</h3>
                <p>Avg Review Time</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-file-alt"></i>
            </div>
            <div class="stat-content">
                <h3><?php echo count($documents); ?></h3>
                <p>Total Documents</p>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <div class="filter-group">
            <a href="?status=<?php echo $status_filter; ?>" class="filter-btn <?php echo empty($type_filter) ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> All Types
                <span class="count"><?php echo $stats['total_pending'] ?? 0; ?></span>
            </a>
            <a href="?type=identity&status=<?php echo $status_filter; ?>" class="filter-btn <?php echo $type_filter == 'identity' ? 'active' : ''; ?>">
                <i class="fas fa-id-card"></i> Identity
                <span class="count"><?php echo isset($stats['by_type']['identity']['pending']) ? $stats['by_type']['identity']['pending'] : 0; ?></span>
            </a>
            <a href="?type=documents&status=<?php echo $status_filter; ?>" class="filter-btn <?php echo $type_filter == 'documents' ? 'active' : ''; ?>">
                <i class="fas fa-file-alt"></i> Documents
                <span class="count"><?php echo isset($stats['by_type']['documents']['pending']) ? $stats['by_type']['documents']['pending'] : 0; ?></span>
            </a>
            <a href="?type=insurance&status=<?php echo $status_filter; ?>" class="filter-btn <?php echo $type_filter == 'insurance' ? 'active' : ''; ?>">
                <i class="fas fa-shield-alt"></i> Insurance
                <span class="count"><?php echo isset($stats['by_type']['insurance']['pending']) ? $stats['by_type']['insurance']['pending'] : 0; ?></span>
            </a>
        </div>
        <form class="search-box" method="GET">
            <i class="fas fa-search"></i>
            <input type="text" name="search" placeholder="Search by name or email..." value="<?php echo htmlspecialchars($search_term); ?>">
            <?php if (!empty($type_filter)): ?>
                <input type="hidden" name="type" value="<?php echo $type_filter; ?>">
            <?php endif; ?>
            <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
        </form>
    </div>

    <!-- Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo $success_message; ?>
            <button type="button" class="btn-close ms-auto" onclick="this.parentElement.remove()"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error_message; ?>
            <button type="button" class="btn-close ms-auto" onclick="this.parentElement.remove()"></button>
        </div>
    <?php endif; ?>

    <!-- Documents Grid -->
    <?php if (empty($documents)): ?>
        <div class="empty-state">
            <i class="fas fa-folder-open"></i>
            <h3>No Documents Found</h3>
            <p>There are no <?php echo $status_filter; ?> documents to display</p>
        </div>
    <?php else: ?>
        <div class="documents-grid">
            <?php foreach ($documents as $doc): 
                // FIXED: Calculate progress based on unique document types
                $handyman_id = $doc['handyman_id'];
                
                // Get unique document types and their latest status for this handyman
                $type_query = $pdo->prepare("
                    SELECT hd1.document_type, hd1.status
                    FROM handyman_documents hd1
                    INNER JOIN (
                        SELECT document_type, MAX(submitted_at) as max_submitted
                        FROM handyman_documents
                        WHERE handyman_id = ?
                        GROUP BY document_type
                    ) hd2 ON hd1.document_type = hd2.document_type AND hd1.submitted_at = hd2.max_submitted
                    WHERE hd1.handyman_id = ?
                ");
                $type_query->execute([$handyman_id, $handyman_id]);
                $user_docs = $type_query->fetchAll(PDO::FETCH_ASSOC);
                
                // Define required types
                $required_types = ['identity', 'documents', 'insurance'];
                $approved_count = 0;
                $pending_count = 0;
                $rejected_count = 0;
                $status_map = [];
                
                // Map document types to their status
                foreach ($user_docs as $user_doc) {
                    $status_map[$user_doc['document_type']] = $user_doc['status'];
                }
                
                // Count statuses for required types only
                foreach ($required_types as $type) {
                    if (isset($status_map[$type])) {
                        if ($status_map[$type] === 'approved') {
                            $approved_count++;
                        } elseif ($status_map[$type] === 'pending') {
                            $pending_count++;
                        } elseif ($status_map[$type] === 'rejected') {
                            $rejected_count++;
                        }
                    }
                }
                
                $approved = $approved_count;
                $pending = $pending_count;
                $rejected = $rejected_count;
                $percentage = $approved_count > 0 ? round(($approved_count / 3) * 100) : 0;
                
                $file_ext = strtolower(pathinfo($doc['document_path'] ?? '', PATHINFO_EXTENSION));
                $file_path = $doc['document_path'] ?? '';
                $is_image = in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif']);
                $is_pdf = $file_ext == 'pdf';
                
                // Get user avatar using our helper function
                $avatar = getUserAvatar($doc['handyman_id']);
            ?>
                <div class="document-card <?php echo $doc['status']; ?>" data-doc-id="<?php echo $doc['id']; ?>">
                    <!-- Status Badge -->
                    <div class="status-badge <?php echo $doc['status']; ?>">
                        <i class="fas fa-<?php echo $doc['status'] == 'approved' ? 'check' : ($doc['status'] == 'rejected' ? 'times' : 'clock'); ?>"></i>
                        <?php echo ucfirst($doc['status']); ?>
                    </div>

                    <!-- User Header -->
                    <div class="user-header">
                        <?php if ($avatar['url']): ?>
                            <img src="<?php echo $avatar['url']; ?>" 
                                 alt="Avatar" 
                                 class="user-avatar-image"
                                 onerror="this.onerror=null; this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($avatar['initials']); ?>&size=100&background=4361ee&color=fff&length=2'">
                        <?php else: ?>
                            <div class="user-avatar">
                                <?php echo $avatar['initials']; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="user-info">
                            <h4><?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?></h4>
                            <div class="email">
                                <i class="fas fa-envelope fa-xs"></i>
                                <?php echo htmlspecialchars($doc['email']); ?>
                            </div>
                            <?php if (!empty($doc['business_name'])): ?>
                                <div class="email">
                                    <i class="fas fa-briefcase fa-xs"></i>
                                    <?php echo htmlspecialchars($doc['business_name']); ?>
                                </div>
                            <?php endif; ?>
                            <div class="user-stats">
                                <span class="approved"><i class="fas fa-check-circle"></i> <?php echo $approved; ?> Approved</span>
                                <?php if ($pending > 0): ?>
                                    <span class="pending"><i class="fas fa-clock"></i> <?php echo $pending; ?> Pending</span>
                                <?php endif; ?>
                                <?php if ($rejected > 0): ?>
                                    <span class="rejected"><i class="fas fa-times-circle"></i> <?php echo $rejected; ?> Rejected</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Document Preview -->
                    <div class="document-preview" onclick="viewDocument('<?php echo $file_path; ?>', '<?php echo $file_ext; ?>')">
                        <?php if ($is_image && !empty($file_path)): ?>
                            <img src="/handyman_platform/uploads/verifications/<?php echo $file_path; ?>" alt="Document">
                        <?php elseif ($is_pdf && !empty($file_path)): ?>
                            <div class="pdf-icon">
                                <i class="fas fa-file-pdf"></i>
                                <span>PDF Document</span>
                            </div>
                        <?php else: ?>
                            <div class="pdf-icon">
                                <i class="fas fa-file-alt"></i>
                                <span>Document File</span>
                            </div>
                        <?php endif; ?>
                        <div class="preview-overlay">
                            <span><i class="fas fa-search-plus"></i> Click to preview</span>
                        </div>
                    </div>

                    <!-- Document Info -->
                    <div class="document-info">
                        <span class="document-type <?php echo $doc['document_type']; ?>">
                            <i class="fas fa-<?php echo $doc['document_type'] == 'identity' ? 'id-card' : ($doc['document_type'] == 'documents' ? 'file-alt' : 'shield-alt'); ?>"></i>
                            <?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?>
                        </span>

                        <div class="document-meta">
                            <div class="meta-item">
                                <div class="label">Uploaded</div>
                                <div class="value"><?php echo date('M d, Y', strtotime($doc['submitted_at'])); ?></div>
                            </div>
                            <?php if (!empty($doc['reviewed_at'])): ?>
                                <div class="meta-item">
                                    <div class="label">Reviewed</div>
                                    <div class="value"><?php echo date('M d, Y', strtotime($doc['reviewed_at'])); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Progress Bar -->
                        <div class="progress-section">
                            <div class="progress-header">
                                <span>Verification Progress</span>
                                <span><?php echo $percentage; ?>% (<?php echo $approved; ?>/3 documents)</span>
                            </div>
                            <div class="progress-bar-bg">
                                <div class="progress-bar-fill" style="width: <?php echo $percentage; ?>%;"></div>
                            </div>
                        </div>

                        <?php if ($doc['status'] == 'pending'): ?>
                            <div class="action-buttons">
                                <button class="btn-approve" onclick="showApproveModal(<?php echo $doc['id']; ?>, '<?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>')">
                                    <i class="fas fa-check"></i> Approve
                                </button>
                                <button class="btn-reject" onclick="showRejectModal(<?php echo $doc['id']; ?>, '<?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>')">
                                    <i class="fas fa-times"></i> Reject
                                </button>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($file_path)): ?>
                            <a href="/handyman_platform/uploads/verifications/<?php echo $file_path; ?>" 
                               target="_blank" class="btn-download" download>
                                <i class="fas fa-download"></i> Download Document
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($doc['rejection_reason'])): ?>
                            <div style="margin-top: 0.75rem; padding: 0.75rem; background: #fef2f2; border-left: 3px solid var(--danger); border-radius: 6px; font-size: 0.85rem;">
                                <strong style="color: var(--danger);">Rejection Reason:</strong>
                                <p class="mt-1 mb-0"><?php echo htmlspecialchars($doc['rejection_reason']); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($doc['admin_notes']) && empty($doc['rejection_reason'])): ?>
                            <div style="margin-top: 0.75rem; padding: 0.75rem; background: #f3f4f6; border-left: 3px solid var(--primary); border-radius: 6px; font-size: 0.85rem;">
                                <strong style="color: var(--primary);">Admin Notes:</strong>
                                <p class="mt-1 mb-0"><?php echo htmlspecialchars($doc['admin_notes']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Approve Modal -->
                <div class="modal fade" id="approveModal<?php echo $doc['id']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">
                                    <i class="fas fa-check-circle me-2"></i>
                                    Approve Document
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST">
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="doc_id" value="<?php echo $doc['id']; ?>">
                                <div class="modal-body">
                                    <p>Approve this document for <strong><?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?></strong></p>
                                    <div class="mb-3">
                                        <label class="form-label">Admin Notes (Optional)</label>
                                        <textarea name="notes" class="form-control" rows="3" placeholder="Add any notes..."></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-check me-2"></i>Approve
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Reject Modal -->
                <div class="modal fade" id="rejectModal<?php echo $doc['id']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">
                                    <i class="fas fa-times-circle text-danger me-2"></i>
                                    Reject Document
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST">
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="doc_id" value="<?php echo $doc['id']; ?>">
                                <div class="modal-body">
                                    <p>Reject document for <strong><?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?></strong></p>
                                    <div class="mb-3">
                                        <label class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                                        <textarea name="rejection_reason" class="form-control" rows="3" required
                                                  placeholder="Explain why this document is being rejected..."></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Internal Notes (Optional)</label>
                                        <textarea name="notes" class="form-control" rows="2" 
                                                  placeholder="Additional notes..."></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-danger">
                                        <i class="fas fa-times me-2"></i>Reject
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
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
                <div class="document-viewer" id="documentViewer" style="background: #1a1a1a; min-height: 500px; display: flex; align-items: center; justify-content: center;"></div>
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

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// View document function
function viewDocument(filePath, fileExt) {
    const viewer = document.getElementById('documentViewer');
    const downloadBtn = document.getElementById('downloadDocumentBtn');
    
    downloadBtn.href = '/handyman_platform/uploads/verifications/' + filePath;
    
    if (fileExt === 'pdf') {
        viewer.innerHTML = '<iframe src="/handyman_platform/uploads/verifications/' + filePath + '" style="width:100%; height:70vh; border:none;"></iframe>';
    } else if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExt)) {
        viewer.innerHTML = '<img src="/handyman_platform/uploads/verifications/' + filePath + '" alt="Document" style="max-width:100%; max-height:70vh;">';
    } else {
        viewer.innerHTML = `
            <div class="text-center p-5">
                <i class="fas fa-file-alt fa-5x mb-3" style="color: #dc3545;"></i>
                <h4 class="text-white mb-3">Cannot preview this file type</h4>
                <a href="/handyman_platform/uploads/verifications/${filePath}" class="btn btn-light" download>
                    <i class="fas fa-download me-2"></i>Download File
                </a>
            </div>
        `;
    }
    
    new bootstrap.Modal(document.getElementById('documentViewModal')).show();
}

// Modal functions
function showApproveModal(docId, userName) {
    new bootstrap.Modal(document.getElementById('approveModal' + docId)).show();
}

function showRejectModal(docId, userName) {
    new bootstrap.Modal(document.getElementById('rejectModal' + docId)).show();
}

// Auto-hide alerts after 5 seconds
setTimeout(() => {
    document.querySelectorAll('.alert').forEach(alert => alert.remove());
}, 5000);

// Debounced search
let searchTimeout;
document.querySelector('.search-box input').addEventListener('keyup', function(e) {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        this.form.submit();
    }, 500);
});

// Responsive modal adjustments
function adjustModalForMobile() {
    const isMobile = window.innerWidth <= 768;
    const modals = document.querySelectorAll('.modal-dialog');
    
    modals.forEach(modal => {
        if (isMobile) {
            modal.classList.add('modal-fullscreen-sm-down');
        } else {
            modal.classList.remove('modal-fullscreen-sm-down');
        }
    });
}

window.addEventListener('resize', adjustModalForMobile);
adjustModalForMobile();

// Touch-friendly improvements
if ('ontouchstart' in window) {
    document.querySelectorAll('.btn-approve, .btn-reject, .btn-download').forEach(btn => {
        btn.addEventListener('touchstart', function() {
            this.style.transform = 'scale(0.98)';
        });
        btn.addEventListener('touchend', function() {
            this.style.transform = '';
        });
    });
}
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>