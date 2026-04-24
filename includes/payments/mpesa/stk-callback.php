<?php
/**
 * M-PESA STK Push Callback Handler
 * File: /includes/payments/mpesa/stk-callback.php
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/mpesa.php';
require_once __DIR__ . '/../../functions/notification_functions.php';

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../../../logs/mpesa/error.log');

// Log the callback for debugging
$callbackData = file_get_contents('php://input');
file_put_contents(
    __DIR__ . '/../../../logs/mpesa/callback-' . date('Y-m-d') . '.log',
    date('Y-m-d H:i:s') . " - STK Callback: " . $callbackData . "\n",
    FILE_APPEND
);

// Parse callback data
$data = json_decode($callbackData, true);

if (!isset($data['Body']['stkCallback'])) {
    http_response_code(400);
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback data']);
    exit();
}

$callback = $data['Body']['stkCallback'];
$checkoutRequestID = $callback['CheckoutRequestID'];
$resultCode = $callback['ResultCode'];
$resultDesc = $callback['ResultDesc'];

try {
    global $pdo;
    
    // Start transaction
    $pdo->beginTransaction();
    
    // Get the transaction from database
    $stmt = $pdo->prepare("
        SELECT mt.*, p.id as payment_id, p.booking_id, p.homeowner_id, p.handyman_id, p.amount
        FROM mpesa_transactions mt
        JOIN payments p ON mt.payment_id = p.id
        WHERE mt.checkout_request_id = ? FOR UPDATE
    ");
    $stmt->execute([$checkoutRequestID]);
    $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$transaction) {
        throw new Exception('Transaction not found: ' . $checkoutRequestID);
    }
    
    if ($resultCode == 0) {
        // Success - Payment completed
        $metadata = $callback['CallbackMetadata']['Item'];
        $mpesaReceipt = '';
        $transactionDate = '';
        $phoneNumber = '';
        
        foreach ($metadata as $item) {
            switch ($item['Name']) {
                case 'MpesaReceiptNumber':
                    $mpesaReceipt = $item['Value'];
                    break;
                case 'TransactionDate':
                    $transactionDate = $item['Value'];
                    break;
                case 'PhoneNumber':
                    $phoneNumber = $item['Value'];
                    break;
                case 'Amount':
                    $amount = $item['Value'];
                    break;
            }
        }
        
        // Update M-PESA transaction
        $stmt = $pdo->prepare("
            UPDATE mpesa_transactions 
            SET status = 'completed', 
                mpesa_receipt_number = ?,
                transaction_date = ?,
                result_code = ?,
                result_desc = ?
            WHERE checkout_request_id = ?
        ");
        $stmt->execute([$mpesaReceipt, $transactionDate, $resultCode, $resultDesc, $checkoutRequestID]);
        
        // Update payment
        $stmt = $pdo->prepare("
            UPDATE payments 
            SET status = 'held', 
                mpesa_receipt_number = ?,
                completed_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$mpesaReceipt, $transaction['payment_id']]);
        
        // Update booking
        $stmt = $pdo->prepare("
            UPDATE bookings 
            SET status = 'accepted',
                payment_status = 'held',
                updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$transaction['booking_id']]);
        
        // Create notifications
        if (function_exists('createNotification')) {
            // Notify homeowner
            createNotification(
                $transaction['homeowner_id'],
                'payment_success',
                'Payment Successful',
                "Your payment of KES " . number_format($transaction['amount'], 2) . " has been received. Receipt: {$mpesaReceipt}",
                'system',
                null,
                $transaction['booking_id'],
                '/handyman_platform/dashboard/homeowner/bookings.php'
            );
            
            // Notify handyman
            createNotification(
                $transaction['handyman_id'],
                'payment_received',
                'Payment Secured',
                "Payment of KES " . number_format($transaction['amount'], 2) . " has been secured in escrow for booking #{$transaction['booking_id']}",
                'system',
                null,
                $transaction['booking_id'],
                '/handyman_platform/dashboard/handyman/bookings.php'
            );
        }
        
    } else {
        // Failed or cancelled
        $stmt = $pdo->prepare("
            UPDATE mpesa_transactions 
            SET status = 'failed',
                result_code = ?,
                result_desc = ?
            WHERE checkout_request_id = ?
        ");
        $stmt->execute([$resultCode, $resultDesc, $checkoutRequestID]);
        
        $stmt = $pdo->prepare("
            UPDATE payments 
            SET status = 'failed'
            WHERE id = ?
        ");
        $stmt->execute([$transaction['payment_id']]);
    }
    
    $pdo->commit();
    
    // Log success
    file_put_contents(
        __DIR__ . '/../../../logs/mpesa/callback-' . date('Y-m-d') . '.log',
        date('Y-m-d H:i:s') . " - Processed successfully\n",
        FILE_APPEND
    );
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // Log error
    file_put_contents(
        __DIR__ . '/../../../logs/mpesa/error.log',
        date('Y-m-d H:i:s') . " - STK Callback Error: " . $e->getMessage() . "\n",
        FILE_APPEND
    );
}

// Always respond with success to M-PESA
header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>