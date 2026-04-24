<?php
// ajax/process-payment.php
require_once '../includes/config/constants.php';
require_once '../includes/config/database.php';
require_once '../includes/config/session.php';
require_once '../includes/functions/payment_functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$booking_id = $_POST['booking_id'] ?? 0;
$payment_method = $_POST['payment_method'] ?? '';
$amount = $_POST['amount'] ?? 0;

if (!$booking_id || !$payment_method || !$amount) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    global $pdo;
    
    // Verify booking belongs to user
    $stmt = $pdo->prepare("
        SELECT b.*, u.id as handyman_id 
        FROM bookings b
        WHERE b.id = ? AND b.homeowner_id = ?
    ");
    $stmt->execute([$booking_id, $user_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$booking) {
        echo json_encode(['success' => false, 'message' => 'Booking not found']);
        exit();
    }
    
    // Create payment
    $result = createPayment($booking_id, $user_id, $booking['handyman_id'], $amount, $payment_method);
    
    if (!$result['success']) {
        echo json_encode(['success' => false, 'message' => $result['message']]);
        exit();
    }
    
    // Process payment (simulated)
    $process_result = processPayment($result['payment_id']);
    
    echo json_encode($process_result);
    
} catch (Exception $e) {
    error_log("Payment processing error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Payment processing failed']);
}