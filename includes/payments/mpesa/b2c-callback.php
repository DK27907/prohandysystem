<?php
/**
 * M-PESA B2C Callback Handler
 * File: /includes/payments/mpesa/b2c-callback.php
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/mpesa.php';
require_once __DIR__ . '/../../functions/notification_functions.php';

// Log the callback
$callbackData = file_get_contents('php://input');
file_put_contents(
    __DIR__ . '/../../../logs/mpesa/b2c-' . date('Y-m-d') . '.log',
    date('Y-m-d H:i:s') . " - B2C Callback: " . $callbackData . "\n",
    FILE_APPEND
);

$data = json_decode($callbackData, true);

if (!isset($data['Result'])) {
    http_response_code(400);
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback data']);
    exit();
}

$result = $data['Result'];
$transactionID = $result['TransactionID'];
$resultCode = $result['ResultCode'];
$resultDesc = $result['ResultDesc'];

try {
    global $pdo;
    
    // Find payout by transaction ID or amount/phone combination
    if ($resultCode == 0) {
        // Success
        $stmt = $pdo->prepare("
            UPDATE mpesa_payouts 
            SET status = 'completed',
                result_code = ?,
                result_desc = ?,
                completed_at = NOW()
            WHERE transaction_id = ?
        ");
        $stmt->execute([$resultCode, $resultDesc, $transactionID]);
        
        // Update payout
        $stmt = $pdo->prepare("
            UPDATE payouts p
            JOIN mpesa_payouts mp ON p.id = mp.payout_id
            SET p.status = 'completed',
                p.completed_at = NOW()
            WHERE mp.transaction_id = ?
        ");
        $stmt->execute([$transactionID]);
        
    } else {
        // Failed
        $stmt = $pdo->prepare("
            UPDATE mpesa_payouts 
            SET status = 'failed',
                result_code = ?,
                result_desc = ?
            WHERE transaction_id = ?
        ");
        $stmt->execute([$resultCode, $resultDesc, $transactionID]);
    }
    
} catch (Exception $e) {
    file_put_contents(
        __DIR__ . '/../../../logs/mpesa/error.log',
        date('Y-m-d H:i:s') . " - B2C Callback Error: " . $e->getMessage() . "\n",
        FILE_APPEND
    );
}

header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>