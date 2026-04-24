<?php
// dashboard/admin/messaging.php
ob_start();
define('PAGE_TITLE', 'Admin Messaging');

// Disable all output buffering for SSE
while (ob_get_level()) {
    ob_end_clean();
}

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/email_functions.php';

global $pdo;

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: /handyman_platform/login.php');
    exit();
}

$base_url = '/handyman_platform';
$message = '';
$error = '';

// Handle SSE streaming for real-time email sending
if (isset($_GET['stream']) && $_GET['stream'] == 'send') {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no'); // Disable nginx buffering
    header('Content-Encoding: none'); // Disable gzip compression
    
    $announcement_id = $_GET['id'] ?? 0;
    $batch_size = 10; // Send 10 emails per batch for better performance
    
    // Get announcement
    $stmt = $pdo->prepare("SELECT * FROM announcements WHERE id = ?");
    $stmt->execute([$announcement_id]);
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$announcement) {
        echo "event: error\n";
        echo "data: " . json_encode(['error' => 'Announcement not found']) . "\n\n";
        exit;
    }
    
    // Update status to processing
    if ($_GET['offset'] == 0) {
        $pdo->prepare("UPDATE announcements SET status = 'processing', sent_count = 0, failed_count = 0 WHERE id = ?")->execute([$announcement_id]);
    }
    
    $offset = intval($_GET['offset']);
    $total_sent = 0;
    $total_failed = 0;
    
    // Get next batch of recipients
    $sql = "SELECT id, email, first_name, last_name FROM users WHERE deleted_at IS NULL";
    
    switch ($announcement['recipient_type']) {
        case 'homeowners':
            $sql .= " AND user_type = 'homeowner'";
            break;
        case 'handymen':
            $sql .= " AND user_type = 'handyman'";
            break;
        case 'admins':
            $sql .= " AND user_type = 'admin'";
            break;
        case 'active':
            $sql .= " AND account_status = 'active'";
            break;
        case 'pending':
            $sql .= " AND account_status = 'pending'";
            break;
    }
    
    // Exclude already sent recipients
    $sql .= " AND id NOT IN (SELECT user_id FROM announcement_recipients WHERE announcement_id = $announcement_id)";
    $sql .= " ORDER BY id LIMIT $batch_size";
    
    $recipients = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($recipients)) {
        // All done - get final counts
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM announcement_recipients WHERE announcement_id = ? AND status = 'sent'");
        $stmt->execute([$announcement_id]);
        $sent_count = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM announcement_recipients WHERE announcement_id = ? AND status = 'failed'");
        $stmt->execute([$announcement_id]);
        $failed_count = $stmt->fetchColumn();
        
        $status = ($failed_count == 0) ? 'completed' : (($sent_count > 0) ? 'partial' : 'failed');
        $pdo->prepare("UPDATE announcements SET status = ?, sent_count = ?, failed_count = ?, completed_at = NOW() WHERE id = ?")
            ->execute([$status, $sent_count, $failed_count, $announcement_id]);
        
        echo "event: complete\n";
        echo "data: " . json_encode([
            'sent' => $sent_count,
            'failed' => $failed_count,
            'progress' => 100
        ]) . "\n\n";
        exit;
    }
    
    // Process this batch
    foreach ($recipients as $recipient) {
        try {
            // Personalize message
            $full_name = trim($recipient['first_name'] . ' ' . $recipient['last_name']);
            $first_name = $recipient['first_name'] ?: 'User';
            
            $personalized = str_replace(
                ['{first_name}', '{last_name}', '{full_name}'],
                [$first_name, $recipient['last_name'] ?: '', $full_name ?: 'User'],
                $announcement['message']
            );
            
            // Create email body
            $email_body = "
            <!DOCTYPE html>
            <html>
            <body style='font-family:Arial;line-height:1.6;color:#333;margin:0;padding:0'>
                <div style='max-width:600px;margin:20px auto;background:white;border-radius:10px;overflow:hidden;box-shadow:0 5px 15px rgba(0,0,0,0.1)'>
                    <div style='background:linear-gradient(135deg,#667eea,#764ba2);color:white;padding:30px;text-align:center'>
                        <h1 style='margin:0'>" . SITE_NAME . "</h1>
                    </div>
                    <div style='padding:30px;background:#f9f9f9'>
                        <h2 style='color:#333;margin-top:0'>{$announcement['subject']}</h2>
                        <p>Dear {$first_name},</p>
                        <div>" . nl2br($personalized) . "</div>
                        <p style='margin-top:30px'>
                            <a href='" . SITE_URL . "' style='display:inline-block;padding:10px 20px;background:#667eea;color:white;text-decoration:none;border-radius:5px'>Visit Our Platform</a>
                        </p>
                    </div>
                    <div style='padding:20px;text-align:center;font-size:12px;color:#666;background:#f0f0f0'>
                        <p style='margin:0'>&copy; " . date('Y') . " " . SITE_NAME . ". All rights reserved.</p>
                        <p style='margin:5px 0 0'>This email was sent to {$recipient['email']}</p>
                    </div>
                </div>
            </body>
            </html>";
            
            // Send email
            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type:text/html;charset=UTF-8\r\n";
            $headers .= "From: " . SITE_NAME . " <" . MAIL_FROM . ">\r\n";
            $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
            
            $sent = mail($recipient['email'], $announcement['subject'], $email_body, $headers);
            $status = $sent ? 'sent' : 'failed';
            
            // Log result
            $stmt = $pdo->prepare("INSERT INTO announcement_recipients (announcement_id, user_id, email, status, sent_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$announcement_id, $recipient['id'], $recipient['email'], $status]);
            
            if ($sent) {
                $total_sent++;
            } else {
                $total_failed++;
                error_log("Failed to send email to: " . $recipient['email']);
            }
            
            // Send progress update after each email
            $processed = $offset + $total_sent + $total_failed;
            $progress = round(($processed / $announcement['recipient_count']) * 100);
            
            echo "event: progress\n";
            echo "data: " . json_encode([
                'sent' => $total_sent,
                'failed' => $total_failed,
                'progress' => $progress,
                'current' => $recipient['email']
            ]) . "\n\n";
            
            ob_flush();
            flush();
            
            usleep(100000); // 0.1 sec delay
            
        } catch (Exception $e) {
            $total_failed++;
            error_log("Email error: " . $e->getMessage());
        }
    }
    
    // Update counts
    $pdo->prepare("UPDATE announcements SET sent_count = sent_count + ?, failed_count = failed_count + ? WHERE id = ?")
        ->execute([$total_sent, $total_failed, $announcement_id]);
    
    // Send next batch trigger
    echo "event: next\n";
    echo "data: " . json_encode(['offset' => $offset + count($recipients)]) . "\n\n";
    
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject'] ?? '');
    $message_content = trim($_POST['message'] ?? '');
    $recipient_type = $_POST['recipient_type'] ?? 'all';
    
    if (empty($subject) || empty($message_content)) {
        $error = 'Please fill in all fields.';
    } else {
        try {
            // Get recipient count
            $sql = "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL";
            switch ($recipient_type) {
                case 'homeowners':
                    $sql .= " AND user_type = 'homeowner'";
                    break;
                case 'handymen':
                    $sql .= " AND user_type = 'handyman'";
                    break;
                case 'admins':
                    $sql .= " AND user_type = 'admin'";
                    break;
                case 'active':
                    $sql .= " AND account_status = 'active'";
                    break;
                case 'pending':
                    $sql .= " AND account_status = 'pending'";
                    break;
            }
            $count = $pdo->query($sql)->fetchColumn();
            
            if ($count == 0) {
                $error = 'No recipients found.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO announcements (admin_id, subject, message, recipient_type, recipient_count, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
                $stmt->execute([$_SESSION['user_id'], $subject, $message_content, $recipient_type, $count]);
                $id = $pdo->lastInsertId();
                
                $message = "✓ Announcement created. Sending...";
                // Trigger SSE streaming
                echo "<script>startStreaming($id, 0);</script>";
            }
        } catch (Exception $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

// Get counts for dropdown
$count_all = $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL")->fetchColumn();
$count_homeowners = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'homeowner' AND deleted_at IS NULL")->fetchColumn();
$count_handymen = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'handyman' AND deleted_at IS NULL")->fetchColumn();
$count_admins = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'admin' AND deleted_at IS NULL")->fetchColumn();
$count_active = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'active' AND deleted_at IS NULL")->fetchColumn();
$count_pending = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'pending' AND deleted_at IS NULL")->fetchColumn();

// Get announcements with counts
$announcements = $pdo->query("
    SELECT a.*, u.first_name, u.last_name,
        (SELECT COUNT(*) FROM announcement_recipients WHERE announcement_id = a.id AND status = 'sent') as sent_count,
        (SELECT COUNT(*) FROM announcement_recipients WHERE announcement_id = a.id AND status = 'failed') as failed_count
    FROM announcements a
    LEFT JOIN users u ON a.admin_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
:root {
    --primary: #4361ee;
    --secondary: #3f37c9;
    --success: #4cc9f0;
    --danger: #f72585;
    --warning: #f8961e;
    --dark: #2b2d42;
    --light: #f8f9fa;
    --gradient: linear-gradient(135deg, #667eea, #764ba2);
}

body {
    background: #f4f7fb;
    font-family: 'Segoe UI', sans-serif;
}

/* Page Header */
.page-header {
    background: var(--gradient);
    color: white;
    padding: 25px 30px;
    border-radius: 15px;
    margin: 20px 0 25px;
    box-shadow: 0 5px 20px rgba(67,97,238,0.2);
}

.page-header h1 {
    font-size: 1.8rem;
    font-weight: 600;
    margin: 0;
}

.page-header p {
    margin: 5px 0 0;
    opacity: 0.9;
}

/* Main Container */
.messaging-container {
    background: white;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 5px 25px rgba(0,0,0,0.05);
    margin-bottom: 30px;
}

/* Form Elements */
.form-label {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 8px;
}

.form-label i {
    color: var(--primary);
    margin-right: 8px;
}

.form-control, .form-select {
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 12px 16px;
    transition: 0.2s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(67,97,238,0.1);
    outline: none;
}

/* Character Count */
.char-count {
    background: #f8f9fa;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    color: #6c757d;
}

/* Submit Button */
.btn-submit {
    background: var(--gradient);
    color: white;
    border: none;
    border-radius: 12px;
    padding: 14px 28px;
    font-weight: 600;
    font-size: 1.1rem;
    width: 100%;
    transition: 0.2s;
    cursor: pointer;
}

.btn-submit:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(67,97,238,0.3);
}

.btn-submit:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}

/* Preview Panel */
.preview-panel {
    background: #f8f9fa;
    border: 2px dashed #dee2e6;
    border-radius: 15px;
    padding: 20px;
    margin-top: 25px;
}

.preview-content {
    background: white;
    padding: 20px;
    border-radius: 12px;
    min-height: 150px;
}

/* Template Cards */
.template-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 15px;
    cursor: pointer;
    transition: 0.2s;
}

.template-card:hover {
    border-color: var(--primary);
    transform: translateX(5px);
    box-shadow: 0 5px 15px rgba(67,97,238,0.1);
}

.template-title {
    font-weight: 600;
    margin-bottom: 5px;
    color: var(--dark);
}

.template-title i {
    margin-right: 8px;
}

/* Badges */
.recipient-badge, .status-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 30px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
}

.recipient-all { background: #e3f2fd; color: #0d47a1; }
.recipient-homeowners { background: #e8f5e9; color: #1b5e20; }
.recipient-handymen { background: #fff3e0; color: #e65100; }
.recipient-active { background: #e0f2f1; color: #004d40; }
.recipient-pending { background: #f3e5f5; color: #4a148c; }

.status-draft { background: #e9ecef; color: #495057; }
.status-pending { background: #cff4fc; color: #055160; }
.status-processing { background: #cce5ff; color: #004085; }
.status-completed { background: #d4edda; color: #155724; }
.status-failed { background: #f8d7da; color: #721c24; }

/* Announcement Cards */
.announcement-card {
    background: #f8f9fa;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 15px;
    border-left: 4px solid var(--primary);
    transition: 0.2s;
}

.announcement-card:hover {
    background: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.announcement-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    flex-wrap: wrap;
    gap: 10px;
}

.announcement-subject {
    font-weight: 700;
    font-size: 1.1rem;
    color: var(--dark);
}

.announcement-meta {
    font-size: 0.85rem;
    color: #6c757d;
}

/* Progress Bar */
.progress-container {
    margin-top: 15px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 10px;
}

.progress {
    height: 20px;
    background: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
    margin: 10px 0;
}

.progress-bar {
    background: var(--gradient);
    color: white;
    line-height: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    transition: width 0.3s;
}

.progress-stats {
    display: flex;
    justify-content: space-between;
    font-size: 0.9rem;
    color: #6c757d;
    margin-bottom: 5px;
}

/* Stats Card */
.stats-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    border: 1px solid #e9ecef;
    margin-bottom: 20px;
}

.stat-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #e9ecef;
}

.stat-row:last-child {
    border-bottom: none;
}

.stat-value {
    font-weight: 700;
    color: var(--primary);
    font-size: 1.1rem;
}

/* Alert */
.alert {
    border-radius: 12px;
    padding: 15px 20px;
    border: none;
    margin-bottom: 20px;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: #f8f9fa;
    border-radius: 15px;
    color: #6c757d;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    color: #dee2e6;
}

.empty-state h3 {
    font-size: 1.5rem;
    margin-bottom: 10px;
    color: #495057;
}

/* Sending Status Panel */
.sending-status {
    position: fixed;
    bottom: 20px;
    right: 20px;
    width: 350px;
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
    display: none;
    z-index: 9999;
    border-left: 4px solid var(--primary);
}

.sending-status.show {
    display: block;
    animation: slideIn 0.3s;
}

@keyframes slideIn {
    from { transform: translateX(100%); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

.current-email {
    font-size: 0.85rem;
    color: #666;
    margin-top: 10px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Count Badge */
.count-badge {
    display: inline-block;
    background: var(--primary);
    color: white;
    padding: 2px 8px;
    border-radius: 30px;
    font-size: 0.75rem;
    font-weight: 600;
    margin-left: 8px;
}

/* Refresh Button */
.refresh-btn {
    cursor: pointer;
    padding: 5px 10px;
    border-radius: 20px;
    background: #f8f9fa;
    transition: 0.3s;
}

.refresh-btn:hover {
    background: var(--primary);
    color: white;
}

.refresh-btn i {
    transition: transform 0.3s;
}

.refresh-btn:hover i {
    transform: rotate(180deg);
}

@media (max-width: 768px) {
    .sending-status {
        width: 90%;
        left: 5%;
        right: 5%;
    }
}
</style>

<!-- Sending Status Panel -->
<div class="sending-status" id="sendingStatus">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0"><i class="fas fa-paper-plane text-primary me-2"></i>Sending Emails</h6>
        <span style="cursor:pointer" onclick="closeStatus()"><i class="fas fa-times"></i></span>
    </div>
    <div class="progress mb-2">
        <div class="progress-bar" id="progressBar" style="width:0%">0%</div>
    </div>
    <div class="d-flex justify-content-between mb-2">
        <span>Sent: <strong id="sentCount">0</strong></span>
        <span>Failed: <strong id="failedCount">0</strong></span>
    </div>
    <div class="current-email" id="currentEmail">
        <i class="fas fa-envelope me-1"></i> Starting...
    </div>
</div>

<div class="container-fluid px-4">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1><i class="fas fa-bullhorn me-2"></i>Messaging Center</h1>
                <p class="mb-0">Send announcements via email (10 emails per batch, real-time updates)</p>
            </div>
            <div class="bg-white bg-opacity-25 rounded-3 px-4 py-2">
                <i class="fas fa-users me-2"></i>
                Total: <strong><?php echo $count_all; ?></strong>
            </div>
        </div>
    </div>

    <div class="messaging-container">
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-8">
                <form method="POST" id="announcementForm">
                    <div class="mb-4">
                        <label class="form-label fw-bold">Recipients</label>
                        <select name="recipient_type" class="form-select" id="recipientType" required>
                            <option value="all">All Users (<?php echo $count_all; ?>)</option>
                            <option value="homeowners">Homeowners (<?php echo $count_homeowners; ?>)</option>
                            <option value="handymen">Handymen (<?php echo $count_handymen; ?>)</option>
                            <option value="admins">Admins (<?php echo $count_admins; ?>)</option>
                            <option value="active">Active Users (<?php echo $count_active; ?>)</option>
                            <option value="pending">Pending (<?php echo $count_pending; ?>)</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold">Subject</label>
                        <input type="text" name="subject" class="form-control" required id="subject" maxlength="255">
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold">Message</label>
                        <textarea name="message" class="form-control" rows="8" required id="message" placeholder="Use {first_name}, {last_name}, {full_name} for personalization"></textarea>
                        <div class="d-flex justify-content-between mt-2">
                            <span class="char-count" id="charCount">0 characters</span>
                            <span class="char-count" id="wordCount">0 words</span>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit" id="submitBtn">
                        <i class="fas fa-paper-plane me-2"></i>Send Announcement
                    </button>
                </form>

                <div class="preview-panel">
                    <h6><i class="fas fa-eye text-primary me-2"></i>Preview</h6>
                    <div class="preview-content" id="preview">
                        <div class="text-center text-muted py-4">Start typing to preview</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="stats-card">
                    <h6><i class="fas fa-bolt text-primary me-2"></i>Quick Templates</h6>
                    <?php
                    $templates = [
                        'welcome' => ['Welcome!', 'fa-hand-wave', 'success'],
                        'maintenance' => ['Maintenance', 'fa-tools', 'warning'],
                        'feature' => ['New Feature', 'fa-star', 'info'],
                        'policy' => ['Policy Update', 'fa-scale-balanced', 'danger']
                    ];
                    foreach ($templates as $key => $t): ?>
                    <div class="template-card" onclick="useTemplate('<?php echo $key; ?>')">
                        <div class="template-title">
                            <i class="fas <?php echo $t[1]; ?> text-<?php echo $t[2]; ?> me-2"></i>
                            <?php echo $t[0]; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="stats-card">
                    <h6><i class="fas fa-chart-pie text-primary me-2"></i>Stats</h6>
                    <div class="stat-row">
                        <span>Total Announcements:</span>
                        <span class="stat-value"><?php echo count($announcements); ?></span>
                    </div>
                    <div class="stat-row">
                        <span>Processing Now:</span>
                        <span class="stat-value"><?php echo array_reduce($announcements, function($carry, $a) { return $carry + ($a['status'] == 'processing' ? 1 : 0); }, 0); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($announcements)): ?>
        <div class="mt-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5><i class="fas fa-history text-primary me-2"></i>Recent Announcements</h5>
                <span class="refresh-btn" onclick="location.reload()"><i class="fas fa-sync-alt me-1"></i>Refresh</span>
            </div>
            
            <?php foreach ($announcements as $a): 
                $progress = $a['recipient_count'] > 0 ? round((($a['sent_count'] + $a['failed_count']) / $a['recipient_count']) * 100) : 0;
            ?>
            <div class="announcement-card" id="announcement-<?php echo $a['id']; ?>">
                <div class="announcement-header">
                    <div>
                        <span class="announcement-subject"><?php echo htmlspecialchars($a['subject']); ?></span>
                        <span class="recipient-badge recipient-<?php echo $a['recipient_type']; ?> ms-2">
                            <?php echo ucfirst($a['recipient_type']); ?>
                        </span>
                        <span class="status-badge status-<?php echo $a['status']; ?> ms-2">
                            <?php echo ucfirst($a['status']); ?>
                        </span>
                    </div>
                    <small class="text-muted"><?php echo date('M d, H:i', strtotime($a['created_at'])); ?></small>
                </div>
                
                <div class="mb-2">
                    <i class="fas fa-user text-muted me-1"></i>
                    <strong><?php echo htmlspecialchars($a['first_name'] . ' ' . $a['last_name']); ?></strong>
                </div>
                
                <div class="progress-container">
                    <div class="progress-stats">
                        <span>Sent: <strong><?php echo $a['sent_count']; ?></strong></span>
                        <span>Failed: <strong><?php echo $a['failed_count']; ?></strong></span>
                        <span>Total: <strong><?php echo $a['recipient_count']; ?></strong></span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar" style="width: <?php echo $progress; ?>%"><?php echo $progress; ?>%</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
let eventSource = null;
let currentId = null;

function startStreaming(id, offset) {
    currentId = id;
    $('#sendingStatus').addClass('show');
    
    if (eventSource) eventSource.close();
    
    eventSource = new EventSource(`?stream=send&id=${id}&offset=${offset}`);
    
    eventSource.addEventListener('progress', function(e) {
        let data = JSON.parse(e.data);
        updateProgress(data);
    });
    
    eventSource.addEventListener('next', function(e) {
        let data = JSON.parse(e.data);
        setTimeout(() => startStreaming(currentId, data.offset), 100);
    });
    
    eventSource.addEventListener('complete', function(e) {
        let data = JSON.parse(e.data);
        updateProgress(data);
        eventSource.close();
        setTimeout(() => location.reload(), 2000);
    });
    
    eventSource.addEventListener('error', function() {
        eventSource.close();
        setTimeout(() => location.reload(), 3000);
    });
}

function updateProgress(data) {
    let p = data.progress || 0;
    $('#progressBar').css('width', p + '%').text(p + '%');
    $('#sentCount').text(data.sent || 0);
    $('#failedCount').text(data.failed || 0);
    if (data.current) $('#currentEmail').html('<i class="fas fa-envelope me-1"></i> ' + data.current);
}

function closeStatus() {
    $('#sendingStatus').removeClass('show');
    if (eventSource) eventSource.close();
}

// Preview
function updatePreview() {
    let subject = $('#subject').val();
    let message = $('#message').val();
    let html = subject ? '<h4 style="color:#2b2d42;margin-bottom:15px">' + escapeHtml(subject) + '</h4>' : '';
    html += message ? '<div>' + nl2br(escapeHtml(message)) + '</div>' : '';
    $('#preview').html(html || '<div class="text-center text-muted py-4">Start typing...</div>');
    
    $('#charCount').text(message.length + ' characters');
    $('#wordCount').text((message.trim() ? message.trim().split(/\s+/).length : 0) + ' words');
}

$('#subject, #message').on('input', updatePreview);

function useTemplate(type) {
    let templates = {
        welcome: { 
            subject: 'Welcome to Our Platform!', 
            message: 'Dear {first_name},\n\nWelcome to our platform! We\'re excited to have you.\n\nBest regards,\nThe Team'
        },
        maintenance: { 
            subject: 'Scheduled Maintenance', 
            message: 'Dear {first_name},\n\nWe\'ll be performing maintenance on [DATE].\n\nThank you for your patience.'
        },
        feature: { 
            subject: 'New Features Available', 
            message: 'Dear {first_name},\n\nCheck out our new features!\n\nLog in to learn more.'
        },
        policy: { 
            subject: 'Policy Update', 
            message: 'Dear {first_name},\n\nWe\'ve updated our policies. Please review the changes.'
        }
    };
    
    if (templates[type]) {
        $('#subject').val(templates[type].subject);
        $('#message').val(templates[type].message);
        updatePreview();
    }
}

function escapeHtml(text) {
    let div = document.createElement('div');
    div.appendChild(document.createTextNode(text));
    return div.innerHTML;
}

function nl2br(str) {
    return str.replace(/\n/g, '<br>');
}

<?php if (isset($_GET['start'])): ?>
    startStreaming(<?php echo $_GET['start']; ?>, 0);
<?php endif; ?>
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>