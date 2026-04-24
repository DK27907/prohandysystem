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
$is_typing = $_POST['typing'] ?? 0;

if (!$conversation_id) {
    echo json_encode(['success' => false, 'message' => 'Conversation ID required']);
    exit();
}

$result = updateTypingStatus($conversation_id, $user_id, $is_typing);

echo json_encode(['success' => $result]);
?>