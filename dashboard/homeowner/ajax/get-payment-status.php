<?php
// dashboard/homeowner/ajax/get-payment-status.php
require_once __DIR__ . '/../../../includes/config/constants.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$booking_id = $_GET['booking_id'] ?? 0;

if (!$booking_id) {
    echo json_encode(['success' => false, 'message' => 'Booking ID required']);
    exit();
}

try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            p.id,
            p.amount,
            p.status,
            p.payment_method,
            p.transaction_id,
            p.mpesa_receipt_number,
            p.created_at,
            p.completed_at
        FROM payments p
        JOIN bookings b ON p.booking_id = b.id
        WHERE p.booking_id = ? AND (b.homeowner_id = ? OR b.handyman_id = ?)
        ORDER BY p.created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$booking_id, $_SESSION['user_id'], $_SESSION['user_id']]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'payment' => $payment
    ]);
    
} catch (Exception $e) {
    error_log("Error getting payment status: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>