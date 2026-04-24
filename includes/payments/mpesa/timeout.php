<?php
/**
 * M-PESA Timeout Handler
 * File: /includes/payments/mpesa/timeout.php
 */

$callbackData = file_get_contents('php://input');

file_put_contents(
    __DIR__ . '/../../../logs/mpesa/timeout-' . date('Y-m-d') . '.log',
    date('Y-m-d H:i:s') . " - Timeout: " . $callbackData . "\n",
    FILE_APPEND
);

// Update transaction status to timeout
if (!empty($callbackData)) {
    $data = json_decode($callbackData, true);
    
    if (isset($data['Result']['ConversationID'])) {
        require_once __DIR__ . '/../../config/database.php';
        
        try {
            global $pdo;
            
            $stmt = $pdo->prepare("
                UPDATE mpesa_transactions 
                SET status = 'timeout',
                    result_desc = 'Transaction timeout'
                WHERE checkout_request_id = ?
            ");
            $stmt->execute([$data['Result']['ConversationID']]);
            
        } catch (Exception $e) {
            file_put_contents(
                __DIR__ . '/../../../logs/mpesa/error.log',
                date('Y-m-d H:i:s') . " - Timeout Error: " . $e->getMessage() . "\n",
                FILE_APPEND
            );
        }
    }
}

header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>