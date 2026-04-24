<?php
/**
 * M-PESA Result Handler
 * File: /includes/payments/mpesa/result.php
 */

$callbackData = file_get_contents('php://input');

file_put_contents(
    __DIR__ . '/../../../logs/mpesa/result-' . date('Y-m-d') . '.log',
    date('Y-m-d H:i:s') . " - Result: " . $callbackData . "\n",
    FILE_APPEND
);

header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>