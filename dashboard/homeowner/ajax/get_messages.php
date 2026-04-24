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
$conversation_id = $_GET['conversation_id'] ?? 0;
$last_message_id = $_GET['last_message_id'] ?? 0;

if (!$conversation_id) {
    echo json_encode(['success' => false, 'message' => 'Conversation ID required']);
    exit();
}

// Get new messages
$messages = getMessages($conversation_id, $user_id, $last_message_id, 50);

// Mark as read
markMessagesAsRead($conversation_id, $user_id);

// Get typing status
$typing_users = getTypingStatus($conversation_id, $user_id);

echo json_encode([
    'success' => true,
    'messages' => $messages,
    'typing' => $typing_users,
    'current_user' => $user_id
]);
?>