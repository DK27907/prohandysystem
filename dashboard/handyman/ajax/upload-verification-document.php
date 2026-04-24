<?php
/**
 * AJAX endpoint to upload verification documents
 */
session_start();
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/verification_functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isHandyman()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$document_type = $_POST['document_type'] ?? '';

if (empty($document_type) || empty($_FILES['document'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

// Call the verification function
$result = submitVerificationDocument($user_id, $document_type, $_FILES['document'], $_POST);

echo json_encode($result);