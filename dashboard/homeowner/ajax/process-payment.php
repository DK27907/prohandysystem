<?php
// dashboard/homeowner/ajax/process-payment.php
require_once __DIR__ . '/../../../includes/config/constants.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';
require_once __DIR__ . '/../../../includes/functions/payment_functions.php';
require_once __DIR__ . '/../../../includes/functions/booking_functions.php';
require_once __DIR__ . '/../../../includes/functions/notification_functions.php';

header('Content-Type: application/json');

// Check if user is logged in and is a homeowner
if (!isset($_SESSION['user_id']) || !isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$booking_id = intval($_POST['booking_id'] ?? 0);
$amount = floatval($_POST['amount'] ?? 0);
$payment_method = $_POST['payment_method'] ?? '';

// Validate inputs
if (!$booking_id || !$amount || !$payment_method) {
    echo json_encode(['success' => false, 'message' => 'Missing required payment information']);
    exit();
}

try {
    global $pdo;
    
    // Get booking details and verify ownership
    $stmt = $pdo->prepare("
        SELECT b.*, u.first_name, u.last_name 
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        WHERE b.id = ? AND b.homeowner_id = ?
    ");
    $stmt->execute([$booking_id, $user_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$booking) {
        echo json_encode(['success' => false, 'message' => 'Booking not found']);
        exit();
    }
    
    // Check if payment already exists
    $stmt = $pdo->prepare("SELECT id FROM payments WHERE booking_id = ?");
    $stmt->execute([$booking_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Payment already exists for this booking']);
        exit();
    }
    
    // Calculate platform fee (10%)
    $platform_fee = round($amount * 0.10, 2);
    $handyman_amount = $amount - $platform_fee;
    
    // Generate transaction ID based on payment method
    $transaction_id = '';
    switch ($payment_method) {
        case 'mpesa':
            $transaction_id = 'MPESA_' . date('Ymd') . '_' . uniqid();
            break;
        case 'paypal':
            $transaction_id = 'PAYPAL_' . date('Ymd') . '_' . uniqid();
            break;
        case 'card':
            $transaction_id = 'CARD_' . date('Ymd') . '_' . uniqid();
            break;
        case 'bank_transfer':
            $transaction_id = 'BANK_' . date('Ymd') . '_' . uniqid();
            break;
        default:
            $transaction_id = 'TXN_' . uniqid() . '_' . time();
    }
    
    // Start transaction
    $pdo->beginTransaction();
    
    // Insert payment record
    $stmt = $pdo->prepare("
        INSERT INTO payments 
        (booking_id, homeowner_id, handyman_id, amount, platform_fee, handyman_amount, 
         payment_method, transaction_id, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'held', NOW())
    ");
    
    $result = $stmt->execute([
        $booking_id,
        $user_id,
        $booking['handyman_id'],
        $amount,
        $platform_fee,
        $handyman_amount,
        $payment_method,
        $transaction_id
    ]);
    
    if (!$result) {
        throw new Exception("Failed to insert payment record");
    }
    
    $payment_id = $pdo->lastInsertId();
    
    // Update booking with payment info
    $stmt = $pdo->prepare("
        UPDATE bookings 
        SET payment_id = ?, total_amount = ?, platform_fee = ?, 
            handyman_payout = ?, payment_status = 'held'
        WHERE id = ?
    ");
    $stmt->execute([$payment_id, $amount, $platform_fee, $handyman_amount, $booking_id]);
    
    // Update booking status to accepted if pending
    if ($booking['status'] === 'pending') {
        $stmt = $pdo->prepare("UPDATE bookings SET status = 'accepted' WHERE id = ?");
        $stmt->execute([$booking_id]);
    }
    
    $pdo->commit();
    
    // Create notification for handyman
    if (function_exists('createNotification')) {
        createNotification(
            $booking['handyman_id'],
            'payment_held',
            'Payment Secured',
            "Payment of $" . number_format($amount, 2) . " has been secured in escrow for booking #{$booking_id}",
            'system',
            null,
            $booking_id
        );
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Payment initiated successfully. Funds are held in escrow.',
        'payment_id' => $payment_id,
        'redirect' => '/handyman_platform/dashboard/homeowner/bookings.php'
    ]);
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Payment processing error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Payment failed: ' . $e->getMessage()]);
}
?>