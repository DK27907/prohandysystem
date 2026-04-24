<?php
/**
 * M-PESA Validation Handler (C2B)
 * File: /includes/payments/mpesa/validation.php
 */

$callbackData = file_get_contents('php://input');

file_put_contents(
    __DIR__ . '/../../../logs/mpesa/validation-' . date('Y-m-d') . '.log',
    date('Y-m-d H:i:s') . " - Validation: " . $callbackData . "\n",
    FILE_APPEND
);

// Always accept transactions
header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>