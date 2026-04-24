<?php
require_once __DIR__ . '/../../../includes/config/session.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/functions/message_functions.php';

header('Content-Type: application/json');

if (!isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$conversation_id = $_POST['conversation_id'] ?? 0;
$message = trim($_POST['message'] ?? '');

if (!$conversation_id) {
    echo json_encode(['success' => false, 'message' => 'Conversation ID required']);
    exit();
}

// Handle file upload
$attachment = null;
if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
    $upload_result = uploadMessageAttachment($_FILES['attachment']);
    if ($upload_result['success']) {
        $attachment = $upload_result['filename'];
    } else {
        echo json_encode(['success' => false, 'message' => $upload_result['message']]);
        exit();
    }
}

// Send message
if (empty($message) && !$attachment) {
    echo json_encode(['success' => false, 'message' => 'Message or attachment required']);
    exit();
}

$message_id = sendMessage($conversation_id, $user_id, $message, $attachment);

if ($message_id) {
    echo json_encode([
        'success' => true,
        'message_id' => $message_id,
        'message' => 'Message sent'
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to send message']);
}
?>