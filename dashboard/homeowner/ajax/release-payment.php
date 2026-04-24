<?php
// dashboard/homeowner/ajax/release-payment.php
require_once __DIR__ . '/../../../includes/config/constants.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';
require_once __DIR__ . '/../../../includes/functions/payment_functions.php';
require_once __DIR__ . '/../../../includes/functions/notification_functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$payment_id = $_POST['payment_id'] ?? 0;

if (!$payment_id) {
    echo json_encode(['success' => false, 'message' => 'Payment ID required']);
    exit();
}

try {
    global $pdo;
    
    // Verify the payment belongs to this homeowner
    $stmt = $pdo->prepare("
        SELECT p.*, b.id as booking_id, b.handyman_id, b.homeowner_id
        FROM payments p
        JOIN bookings b ON p.booking_id = b.id
        WHERE p.id = ? AND b.homeowner_id = ?
    ");
    $stmt->execute([$payment_id, $_SESSION['user_id']]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$payment) {
        echo json_encode(['success' => false, 'message' => 'Payment not found']);
        exit();
    }
    
    if ($payment['status'] !== 'held') {
        echo json_encode(['success' => false, 'message' => 'Payment is not in escrow']);
        exit();
    }
    
    // Process payout to handyman
    $payout_result = processPayoutToHandyman($payment_id, $payment['handyman_id'], $payment['handyman_amount']);
    
    if (!$payout_result['success']) {
        echo json_encode($payout_result);
        exit();
    }
    
    // Update payment status
    $stmt = $pdo->prepare("
        UPDATE payments 
        SET status = 'released', 
            completed_at = NOW(),
            payout_id = ?
        WHERE id = ?
    ");
    $stmt->execute([$payout_result['payout_id'], $payment_id]);
    
    // Update booking payment status
    $stmt = $pdo->prepare("
        UPDATE bookings 
        SET payment_status = 'released' 
        WHERE id = ?
    ");
    $stmt->execute([$payment['booking_id']]);
    
    // Create notification for handyman
    createNotification(
        $payment['handyman_id'],
        'payment_released',
        'Payment Released',
        "Your payment of $" . number_format($payment['handyman_amount'], 2) . " is being processed and will be sent to your account.",
        'system',
        null,
        $payment_id,
        '/handyman_platform/dashboard/handyman/earnings.php'
    );
    
    // Create notification for homeowner
    createNotification(
        $payment['homeowner_id'],
        'payment_sent',
        'Payment Sent',
        "Your payment of $" . number_format($payment['amount'], 2) . " has been released to the handyman.",
        'system',
        null,
        $payment_id,
        '/handyman_platform/dashboard/homeowner/bookings.php'
    );
    
    echo json_encode([
        'success' => true,
        'message' => 'Payment released successfully',
        'payment_id' => $payment_id,
        'payout_id' => $payout_result['payout_id'],
        'payment_method' => $payout_result['payment_method']
    ]);
    
} catch (Exception $e) {
    error_log("Error releasing payment: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>