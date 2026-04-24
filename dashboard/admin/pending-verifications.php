<?php
/**
 * ADMIN DASHBOARD - PENDING VERIFICATIONS
 * Review and manage document verifications
 * Phase 2 - Handyman Platform
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include required files with error checking
$base_path = __DIR__ . '/../../';
$required_files = [
    'includes/config/session.php',
    'includes/functions/verification_functions.php',
    'includes/components/dashboard-header.php'
];

foreach ($required_files as $file) {
    $full_path = $base_path . $file;
    if (file_exists($full_path)) {
        require_once $full_path;
    } else {
        error_log("Required file not found: " . $full_path);
    }
}

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    header('Location: /login.php');
    exit;
}

// Check admin access
if ($_SESSION['user_type'] !== 'admin') {
    header('Location: /dashboard.php');
    exit;
}

$admin_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

/**
 * Fallback function to approve document
 */
if (!function_exists('approveDocument')) {
    function approveDocument($document_id, $admin_id, $notes = '') {
        global $pdo;
        
        $result = [
            'success' => false,
            'message' => 'Failed to approve document'
        ];
        
        if (!isset($pdo)) {
            $result['message'] = 'Database connection not available';
            return $result;
        }
        
        try {
            $pdo->beginTransaction();
            
            // Get document info
            $stmt = $pdo->prepare("
                SELECT user_id, document_type FROM verification_documents WHERE id = ?
            ");
            $stmt->execute([$document_id]);
            $document = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$document) {
                $pdo->rollBack();
                $result['message'] = 'Document not found';
                return $result;
            }
            
            // Update document status
            $stmt = $pdo->prepare("
                UPDATE verification_documents 
                SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(), admin_notes = ? 
                WHERE id = ?
            ");
            
            if ($stmt->execute([$admin_id, $notes, $document_id])) {
                // Check if all required documents are approved
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved
                    FROM verification_documents 
                    WHERE user_id = ?
                ");
                $stmt->execute([$document['user_id']]);
                $counts = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($counts && $counts['total'] > 0 && $counts['total'] == $counts['approved']) {
                    // Update handyman profile verification
                    $stmt = $pdo->prepare("
                        UPDATE handyman_profiles 
                        SET is_verified = 1, verification_level = 'documented' 
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$document['user_id']]);
                    
                    // Send approval email if function exists
                    if (function_exists('sendVerificationApprovedEmail')) {
                        sendVerificationApprovedEmail($document['user_id']);
                    }
                }
                
                $pdo->commit();
                $result['success'] = true;
                $result['message'] = 'Document approved successfully';
            } else {
                $pdo->rollBack();
                $result['message'] = 'Failed to update document status';
            }
            
            return $result;
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error in approveDocument fallback: " . $e->getMessage());
            $result['message'] = 'Database error: ' . $e->getMessage();
            return $result;
        }
    }
}

/**
 * Fallback function to reject document
 */
if (!function_exists('rejectDocument')) {
    function rejectDocument($document_id, $admin_id, $reason) {
        global $pdo;
        
        $result = [
            'success' => false,
            'message' => 'Failed to reject document'
        ];
        
        if (!isset($pdo)) {
            $result['message'] = 'Database connection not available';
            return $result;
        }
        
        try {
            // Get document info
            $stmt = $pdo->prepare("
                SELECT user_id, document_type FROM verification_documents WHERE id = ?
            ");
            $stmt->execute([$document_id]);
            $document = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$document) {
                $result['message'] = 'Document not found';
                return $result;
            }
            
            // Update document status
            $stmt = $pdo->prepare("
                UPDATE verification_documents 
                SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), rejection_reason = ? 
                WHERE id = ?
            ");
            
            if ($stmt->execute([$admin_id, $reason, $document_id])) {
                // Send rejection email if function exists
                if (function_exists('sendVerificationRejectedEmail')) {
                    sendVerificationRejectedEmail($document['user_id'], $reason);
                }
                
                $result['success'] = true;
                $result['message'] = 'Document rejected successfully';
            } else {
                $result['message'] = 'Failed to update document status';
            }
            
            return $result;
        } catch (PDOException $e) {
            error_log("Error in rejectDocument fallback: " . $e->getMessage());
            $result['message'] = 'Database error: ' . $e->getMessage();
            return $result;
        }
    }
}

/**
 * Fallback function to get pending verifications
 */
if (!function_exists('getPendingVerifications')) {
    function getPendingVerifications($limit = 50) {
        global $pdo;
        
        if (!isset($pdo)) {
            return [];
        }
        
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    vd.*,
                    u.first_name as user_name,
                    u.email as user_email,
                    u.user_type,
                    hp.business_name,
                    DATEDIFF(NOW(), vd.uploaded_at) as days_pending
                FROM verification_documents vd
                JOIN users u ON vd.user_id = u.id
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                WHERE vd.status = 'pending'
                ORDER BY vd.uploaded_at ASC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error in getPendingVerifications fallback: " . $e->getMessage());
            return [];
        }
    }
}

/**
 * Fallback function to get verification statistics
 */
if (!function_exists('getVerificationStats')) {
    function getVerificationStats() {
        global $pdo;
        
        $stats = [
            'pending' => 0,
            'approved_today' => 0,
            'rejected_today' => 0,
            'by_type' => []
        ];
        
        if (!isset($pdo)) {
            return $stats;
        }
        
        try {
            // Total pending
            $stmt = $pdo->query("SELECT COUNT(*) FROM verification_documents WHERE status = 'pending'");
            $stats['pending'] = (int)$stmt->fetchColumn();
            
            // Approved today
            $stmt = $pdo->query("
                SELECT COUNT(*) FROM verification_documents 
                WHERE status = 'approved' AND DATE(reviewed_at) = CURDATE()
            ");
            $stats['approved_today'] = (int)$stmt->fetchColumn();
            
            // Rejected today
            $stmt = $pdo->query("
                SELECT COUNT(*) FROM verification_documents 
                WHERE status = 'rejected' AND DATE(reviewed_at) = CURDATE()
            ");
            $stats['rejected_today'] = (int)$stmt->fetchColumn();
            
            // By document type
            $stmt = $pdo->query("
                SELECT 
                    document_type, 
                    COUNT(*) as count
                FROM verification_documents 
                WHERE status = 'pending'
                GROUP BY document_type
            ");
            
            $by_type = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($by_type as $row) {
                $stats['by_type'][$row['document_type']] = $row['count'];
            }
            
            return $stats;
        } catch (PDOException $e) {
            error_log("Error in getVerificationStats fallback: " . $e->getMessage());
            return $stats;
        }
    }
}

// Get data using available functions
$pending = function_exists('getPendingVerifications') ? getPendingVerifications() : getPendingVerifications();
$stats = function_exists('getVerificationStats') ? getVerificationStats() : getVerificationStats();

// Handle verification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $document_id = isset($_POST['document_id']) ? (int)$_POST['document_id'] : 0;
        
        if ($document_id <= 0) {
            $error_message = 'Invalid document ID';
        } else {
            switch ($_POST['action']) {
                case 'approve':
                    $notes = $_POST['admin_notes'] ?? '';
                    
                    // Use the appropriate approve function
                    if (function_exists('approveDocument')) {
                        $result = approveDocument($document_id, $admin_id, $notes);
                    } else {
                        $result = approveDocument($document_id, $admin_id, $notes);
                    }
                    
                    if ($result['success']) {
                        $success_message = $result['message'];
                        // Refresh data
                        $pending = function_exists('getPendingVerifications') ? getPendingVerifications() : getPendingVerifications();
                        $stats = function_exists('getVerificationStats') ? getVerificationStats() : getVerificationStats();
                    } else {
                        $error_message = $result['message'];
                    }
                    break;
                    
                case 'reject':
                    $reason = $_POST['rejection_reason'] ?? '';
                    if (empty(trim($reason))) {
                        $error_message = 'Please provide a reason for rejection';
                    } else {
                        // Use the appropriate reject function
                        if (function_exists('rejectDocument')) {
                            $result = rejectDocument($document_id, $admin_id, $reason);
                        } else {
                            $result = rejectDocument($document_id, $admin_id, $reason);
                        }
                        
                        if ($result['success']) {
                            $success_message = $result['message'];
                            // Refresh data
                            $pending = function_exists('getPendingVerifications') ? getPendingVerifications() : getPendingVerifications();
                            $stats = function_exists('getVerificationStats') ? getVerificationStats() : getVerificationStats();
                        } else {
                            $error_message = $result['message'];
                        }
                    }
                    break;
            }
        }
    }
}
?>

<?php 
// Include header
if (file_exists($base_path . 'includes/components/dashboard-header.php')) {
    include $base_path . 'includes/components/dashboard-header.php';
} else {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Pending Verifications - Admin Dashboard</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
        <style>
            body { background-color: #f8f9fa; }
            .card { border-radius: 10px; border: none; }
            .card-header { background-color: white; border-bottom: 1px solid #eee; }
        </style>
    </head>
    <body>
        <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
            <div class="container-fluid">
                <a class="navbar-brand" href="/">Handyman Platform - Admin</a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto">
                        <li class="nav-item">
                            <a class="nav-link" href="/logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    <?php
}
?>

<div class="container-fluid py-4">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-lg-2">
            <?php
            $sidebar_path = __DIR__ . '/../../includes/components/admin-sidebar.php';
            if (file_exists($sidebar_path)) {
                include $sidebar_path;
            } else {
                echo '<div class="card shadow-sm p-3">';
                echo '<h5>Admin Menu</h5>';
                echo '<div class="list-group">';
                echo '<a href="/dashboard/admin/dashboard.php" class="list-group-item list-group-item-action">Dashboard</a>';
                echo '<a href="/dashboard/admin/verifications.php" class="list-group-item list-group-item-action active">Verifications</a>';
                echo '<a href="/dashboard/admin/users.php" class="list-group-item list-group-item-action">Users</a>';
                echo '<a href="/dashboard/admin/services.php" class="list-group-item list-group-item-action">Services</a>';
                echo '<a href="/dashboard/admin/settings.php" class="list-group-item list-group-item-action">Settings</a>';
                echo '</div>';
                echo '</div>';
            }
            ?>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-10">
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
            
            <!-- Stats Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card bg-warning text-white">
                        <div class="card-body">
                            <h6 class="card-title">Pending</h6>
                            <h3><?php echo (int)($stats['pending'] ?? 0); ?></h3>
                            <small>Documents awaiting review</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h6 class="card-title">Approved Today</h6>
                            <h3><?php echo (int)($stats['approved_today'] ?? 0); ?></h3>
                            <small>Documents approved</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-danger text-white">
                        <div class="card-body">
                            <h6 class="card-title">Rejected Today</h6>
                            <h3><?php echo (int)($stats['rejected_today'] ?? 0); ?></h3>
                            <small>Documents rejected</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <h6 class="card-title">By Type</h6>
                            <small>
                                <?php 
                                $by_type = $stats['by_type'] ?? [];
                                if (!empty($by_type) && is_array($by_type)): 
                                    foreach ($by_type as $type => $count): 
                                        $type_name = [
                                            'id_card' => 'ID',
                                            'license' => 'License',
                                            'certificate' => 'Cert',
                                            'insurance' => 'Insurance',
                                            'business_license' => 'Business'
                                        ][$type] ?? ucfirst($type);
                                ?>
                                        <div><?php echo $type_name; ?>: <?php echo (int)$count; ?></div>
                                <?php 
                                    endforeach; 
                                else:
                                ?>
                                    <div>No pending</div>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Pending Verifications Table -->
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Pending Verifications</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($pending)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                            <h5>No Pending Verifications</h5>
                            <p class="text-muted">All documents have been reviewed</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Handyman</th>
                                        <th>Document Type</th>
                                        <th>Uploaded</th>
                                        <th>Days Pending</th>
                                        <th>Preview</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pending as $doc): ?>
                                        <tr>
                                            <td>#<?php echo (int)($doc['id'] ?? 0); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($doc['user_name'] ?? 'Unknown'); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($doc['user_email'] ?? ''); ?></small>
                                                <?php if (!empty($doc['business_name'])): ?>
                                                    <br>
                                                    <small><?php echo htmlspecialchars($doc['business_name']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php 
                                                $types = [
                                                    'id_card' => 'Government ID',
                                                    'license' => 'Professional License',
                                                    'certificate' => 'Certificate',
                                                    'insurance' => 'Insurance Proof',
                                                    'business_license' => 'Business License'
                                                ];
                                                $doc_type = $doc['document_type'] ?? 'unknown';
                                                echo $types[$doc_type] ?? ucfirst(str_replace('_', ' ', $doc_type));
                                                ?>
                                            </td>
                                            <td>
                                                <?php 
                                                $uploaded_at = $doc['uploaded_at'] ?? '';
                                                echo !empty($uploaded_at) ? date('M d, Y', strtotime($uploaded_at)) : 'N/A'; 
                                                ?>
                                            </td>
                                            <td>
                                                <?php 
                                                $days = (int)($doc['days_pending'] ?? 0);
                                                $badge_color = $days > 3 ? 'danger' : 'warning';
                                                ?>
                                                <span class="badge bg-<?php echo $badge_color; ?>">
                                                    <?php echo $days; ?> day<?php echo $days != 1 ? 's' : ''; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php 
                                                $document_file = $doc['document_file'] ?? '';
                                                if (!empty($document_file)):
                                                    $file_ext = strtolower(pathinfo($document_file, PATHINFO_EXTENSION));
                                                    if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])): 
                                                ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                                            onclick="previewImage('<?php echo htmlspecialchars($document_file); ?>')">
                                                        <i class="fas fa-image"></i> Preview
                                                    </button>
                                                <?php else: ?>
                                                    <a href="/uploads/documents/<?php echo urlencode($document_file); ?>" 
                                                       target="_blank" class="btn btn-sm btn-outline-secondary">
                                                        <i class="fas fa-file-pdf"></i> View
                                                    </a>
                                                <?php 
                                                    endif;
                                                else:
                                                ?>
                                                    <span class="text-muted">No file</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <button type="button" class="btn btn-sm btn-success" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#approveModal<?php echo (int)($doc['id'] ?? 0); ?>">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#rejectModal<?php echo (int)($doc['id'] ?? 0); ?>">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        
                                        <!-- Approve Modal -->
                                        <div class="modal fade" id="approveModal<?php echo (int)($doc['id'] ?? 0); ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Approve Document</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <input type="hidden" name="action" value="approve">
                                                        <input type="hidden" name="document_id" value="<?php echo (int)($doc['id'] ?? 0); ?>">
                                                        <div class="modal-body">
                                                            <p>Approve this document for <strong><?php echo htmlspecialchars($doc['user_name'] ?? 'Unknown'); ?></strong></p>
                                                            <div class="mb-3">
                                                                <label for="notes_<?php echo (int)($doc['id'] ?? 0); ?>" class="form-label">Admin Notes (Optional)</label>
                                                                <textarea class="form-control" id="notes_<?php echo (int)($doc['id'] ?? 0); ?>" 
                                                                          name="admin_notes" rows="2"></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-success">Approve</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Reject Modal -->
                                        <div class="modal fade" id="rejectModal<?php echo (int)($doc['id'] ?? 0); ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Reject Document</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <input type="hidden" name="action" value="reject">
                                                        <input type="hidden" name="document_id" value="<?php echo (int)($doc['id'] ?? 0); ?>">
                                                        <div class="modal-body">
                                                            <p>Reject document for <strong><?php echo htmlspecialchars($doc['user_name'] ?? 'Unknown'); ?></strong></p>
                                                            <div class="mb-3">
                                                                <label for="reason_<?php echo (int)($doc['id'] ?? 0); ?>" class="form-label">Rejection Reason *</label>
                                                                <textarea class="form-control" id="reason_<?php echo (int)($doc['id'] ?? 0); ?>" 
                                                                          name="rejection_reason" rows="3" required></textarea>
                                                                <div class="form-text">This reason will be sent to the handyman.</div>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-danger">Reject</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Image Preview Modal -->
<div class="modal fade" id="imagePreviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Document Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="previewImage" src="" alt="Document Preview" class="img-fluid" style="max-height: 80vh;">
            </div>
        </div>
    </div>
</div>

<script>
function previewImage(filename) {
    if (filename) {
        document.getElementById('previewImage').src = '/uploads/documents/' + encodeURIComponent(filename);
        new bootstrap.Modal(document.getElementById('imagePreviewModal')).show();
    }
}
</script>

<?php
// Include footer
if (file_exists($base_path . 'includes/components/dashboard-footer.php')) {
    include $base_path . 'includes/components/dashboard-footer.php';
} else {
    echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>';
    echo '</body></html>';
}
?>