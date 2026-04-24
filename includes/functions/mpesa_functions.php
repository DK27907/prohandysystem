<?php
/**
 * M-PESA Helper Functions
 * Complete file with STK Push and B2C Payout functionality
 * File: /includes/functions/mpesa_functions.php
 */

require_once __DIR__ . '/../config/mpesa.php';
require_once __DIR__ . '/notification_functions.php';

/**
 * Initiate STK Push payment (Customer pays)
 */
function initiateMpesaPayment($booking_id, $phone, $amount, $reference = null) {
    global $pdo;
    
    try {
        // Get access token
        $access_token = MpesaConfig::generateAccessToken();
        
        if (!$access_token) {
            throw new Exception('Failed to get M-PESA access token');
        }
        
        // Format phone
        $phone_formatted = MpesaConfig::formatPhoneNumber($phone);
        $reference = $reference ?: 'BOOK' . $booking_id;
        
        // Prepare STK Push data
        $stk_data = MpesaConfig::getStkPushData(
            $phone_formatted,
            $amount,
            $reference,
            'Payment for booking #' . $booking_id
        );
        
        // Make API call
        $ch = curl_init(MpesaConfig::getBaseUrl() . '/mpesa/stkpush/v1/processrequest');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($stk_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception('CURL Error: ' . $error);
        }
        
        $result = json_decode($response, true);
        
        // Log the transaction
        MpesaConfig::logMpesaTransaction('STK_PUSH', $stk_data, $result);
        
        if ($http_code !== 200) {
            throw new Exception('HTTP Error: ' . $http_code . ' - ' . ($result['errorMessage'] ?? 'Unknown error'));
        }
        
        if (($result['ResponseCode'] ?? '1') != '0') {
            throw new Exception($result['errorMessage'] ?? $result['ResponseDescription'] ?? 'M-PESA request failed');
        }
        
        return [
            'success' => true,
            'checkout_request_id' => $result['CheckoutRequestID'],
            'merchant_request_id' => $result['MerchantRequestID'],
            'response_code' => $result['ResponseCode'],
            'response_description' => $result['ResponseDescription'],
            'customer_message' => $result['CustomerMessage'] ?? 'Please enter your M-PESA PIN'
        ];
        
    } catch (Exception $e) {
        error_log("M-PESA Payment Error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

/**
 * Check STK Push status
 */
function checkMpesaPaymentStatus($checkout_request_id) {
    try {
        $access_token = MpesaConfig::generateAccessToken();
        
        if (!$access_token) {
            throw new Exception('Failed to get access token');
        }
        
        $shortcode = MpesaConfig::getShortcode();
        $password_data = MpesaConfig::generatePassword();
        
        $query_data = [
            'BusinessShortCode' => $shortcode,
            'Password' => $password_data['password'],
            'Timestamp' => $password_data['timestamp'],
            'CheckoutRequestID' => $checkout_request_id
        ];
        
        $ch = curl_init(MpesaConfig::getBaseUrl() . '/mpesa/stkpushquery/v1/query');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($query_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        MpesaConfig::logMpesaTransaction('QUERY_STATUS', $query_data, $result);
        
        return [
            'success' => true,
            'data' => $result
        ];
        
    } catch (Exception $e) {
        error_log("M-PESA Status Check Error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

/**
 * Initiate B2C payment (payout to handyman)
 * This sends money from business account to handyman's M-PESA
 */
function initiateMpesaPayout($handyman_id, $phone, $amount, $payout_id, $booking_id = null) {
    global $pdo;
    
    try {
        // Validate inputs
        if (!$handyman_id || !$phone || !$amount || !$payout_id) {
            throw new Exception('Missing required payout information');
        }
        
        // Get access token
        $access_token = MpesaConfig::generateAccessToken();
        
        if (!$access_token) {
            throw new Exception('Failed to get M-PESA access token');
        }
        
        // Format phone number
        $phone_formatted = MpesaConfig::formatPhoneNumber($phone);
        
        // Validate phone format
        if (!preg_match('/^254[0-9]{9}$/', $phone_formatted)) {
            throw new Exception('Invalid phone number format');
        }
        
        // Prepare B2C data using the config method
        $b2c_data = MpesaConfig::getB2CData(
            $phone_formatted,
            $amount,
            'PYT' . $payout_id,
            'business' // Command: BusinessPayment
        );
        
        // Make API call to M-PESA
        $ch = curl_init(MpesaConfig::getBaseUrl() . '/mpesa/b2c/v1/paymentrequest');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($b2c_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            throw new Exception('CURL Error: ' . $curl_error);
        }
        
        $result = json_decode($response, true);
        
        // Log the transaction
        MpesaConfig::logMpesaTransaction('B2C', $b2c_data, $result, $http_code == 200 ? 'success' : 'failed');
        
        // Check if request was successful
        if ($http_code == 200 && isset($result['ResponseCode']) && $result['ResponseCode'] == '0') {
            
            // Begin transaction
            $pdo->beginTransaction();
            
            // Update payout record with conversation ID
            $stmt = $pdo->prepare("
                UPDATE payouts 
                SET conversation_id = ?,
                    status = 'processing'
                WHERE id = ?
            ");
            $stmt->execute([$result['ConversationID'] ?? null, $payout_id]);
            
            // Store M-PESA payout details
            $stmt = $pdo->prepare("
                INSERT INTO mpesa_payouts 
                (payout_id, handyman_id, booking_id, phone, amount, 
                 conversation_id, transaction_id, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'processing', NOW())
            ");
            $stmt->execute([
                $payout_id,
                $handyman_id,
                $booking_id,
                $phone_formatted,
                $amount,
                $result['ConversationID'] ?? null,
                $result['TransactionID'] ?? null
            ]);
            
            $pdo->commit();
            
            // Create notification for handyman
            if (function_exists('createNotification')) {
                createNotification(
                    $handyman_id,
                    'payout_processing',
                    'Payment Sent',
                    "KES " . number_format($amount, 2) . " has been sent to your M-PESA (" . formatPhoneDisplay($phone) . "). It will reflect shortly.",
                    'system',
                    null,
                    $booking_id,
                    '/handyman_platform/dashboard/handyman/earnings.php'
                );
            }
            
            return [
                'success' => true,
                'transaction_id' => $result['TransactionID'] ?? null,
                'conversation_id' => $result['ConversationID'] ?? null,
                'originator_conversation_id' => $result['OriginatorConversationID'] ?? null,
                'message' => 'Payout initiated successfully'
            ];
            
        } else {
            // Failed - extract error message
            $error_msg = $result['errorMessage'] ?? 
                        $result['ResponseDescription'] ?? 
                        $result['error'] ?? 
                        'B2C request failed';
            
            // Update payout status to failed
            $stmt = $pdo->prepare("
                UPDATE payouts 
                SET status = 'failed', 
                    error_message = ? 
                WHERE id = ?
            ");
            $stmt->execute([$error_msg, $payout_id]);
            
            throw new Exception($error_msg);
        }
        
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        error_log("M-PESA B2C Error: " . $e->getMessage());
        
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

/**
 * Process B2C callback (M-PESA sends this after payout)
 */
function processMpesaPayoutCallback($callback_data) {
    global $pdo;
    
    try {
        if (!isset($callback_data['Result'])) {
            throw new Exception('Invalid callback data');
        }
        
        $result = $callback_data['Result'];
        $conversation_id = $result['ConversationID'] ?? null;
        $transaction_id = $result['TransactionID'] ?? null;
        $result_code = $result['ResultCode'] ?? 1;
        $result_desc = $result['ResultDesc'] ?? 'Unknown error';
        
        $pdo->beginTransaction();
        
        // Find the payout by conversation ID
        $stmt = $pdo->prepare("
            SELECT mp.*, p.handyman_id, p.amount 
            FROM mpesa_payouts mp
            JOIN payouts p ON mp.payout_id = p.id
            WHERE mp.conversation_id = ? OR mp.transaction_id = ?
        ");
        $stmt->execute([$conversation_id, $transaction_id]);
        $payout = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$payout) {
            throw new Exception('Payout not found');
        }
        
        if ($result_code == 0) {
            // Success - payment sent
            $stmt = $pdo->prepare("
                UPDATE mpesa_payouts 
                SET status = 'completed',
                    result_code = ?,
                    result_desc = ?,
                    transaction_id = COALESCE(?, transaction_id),
                    completed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$result_code, $result_desc, $transaction_id, $payout['id']]);
            
            // Update main payout record
            $stmt = $pdo->prepare("
                UPDATE payouts 
                SET status = 'completed',
                    completed_at = NOW(),
                    transaction_id = ?
                WHERE id = ?
            ");
            $stmt->execute([$transaction_id, $payout['payout_id']]);
            
            // Create success notification
            if (function_exists('createNotification')) {
                createNotification(
                    $payout['handyman_id'],
                    'payout_completed',
                    'Payment Received',
                    "KES " . number_format($payout['amount'], 2) . " has been sent to your M-PESA. Transaction: " . $transaction_id,
                    'system',
                    null,
                    $payout['booking_id'],
                    '/handyman_platform/dashboard/handyman/earnings.php'
                );
            }
            
        } else {
            // Failed
            $stmt = $pdo->prepare("
                UPDATE mpesa_payouts 
                SET status = 'failed',
                    result_code = ?,
                    result_desc = ?
                WHERE id = ?
            ");
            $stmt->execute([$result_code, $result_desc, $payout['id']]);
            
            $stmt = $pdo->prepare("
                UPDATE payouts 
                SET status = 'failed',
                    error_message = ?
                WHERE id = ?
            ");
            $stmt->execute([$result_desc, $payout['payout_id']]);
            
            // Create failure notification
            if (function_exists('createNotification')) {
                createNotification(
                    $payout['handyman_id'],
                    'payout_failed',
                    'Payment Failed',
                    "Your payment of KES " . number_format($payout['amount'], 2) . " failed. Please update your M-PESA number and try again. Reason: " . $result_desc,
                    'system',
                    null,
                    $payout['booking_id'],
                    '/handyman_platform/dashboard/handyman/earnings.php'
                );
            }
        }
        
        $pdo->commit();
        return true;
        
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("M-PESA Payout Callback Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get handyman's M-PESA number from profile
 * Uses mpesa_number column (not mobile_number)
 */
function getHandymanMpesaNumber($handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT mpesa_number, 'mpesa' as provider 
            FROM handyman_profiles 
            WHERE user_id = ? AND mpesa_number IS NOT NULL AND mpesa_number != ''
        ");
        $stmt->execute([$handyman_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['mpesa_number'])) {
            return [
                'success' => true,
                'phone' => $result['mpesa_number'],
                'provider' => $result['provider'] ?? 'mpesa'
            ];
        }
        
        return [
            'success' => false,
            'message' => 'Handyman has not set up M-PESA number'
        ];
        
    } catch (Exception $e) {
        error_log("Error getting handyman M-PESA: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Database error'
        ];
    }
}

/**
 * Update handyman's M-PESA number
 * Uses mpesa_number column (not mobile_number)
 */
function updateHandymanMpesaNumber($handyman_id, $phone, $provider = 'mpesa') {
    global $pdo;
    
    try {
        // Validate phone using our custom function
        if (!validateMpesaPhone($phone)) {
            return [
                'success' => false,
                'message' => 'Invalid phone number format. Please use a valid Safaricom number.'
            ];
        }
        
        // Format phone using our custom function
        $phone_formatted = formatMpesaPhone($phone);
        
        $stmt = $pdo->prepare("
            UPDATE handyman_profiles 
            SET mpesa_number = ?,
                updated_at = NOW()
            WHERE user_id = ?
        ");
        $stmt->execute([$phone_formatted, $handyman_id]);
        
        return [
            'success' => true,
            'message' => 'M-PESA number updated successfully',
            'phone' => $phone_formatted
        ];
        
    } catch (Exception $e) {
        error_log("Error updating handyman M-PESA: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to update M-PESA number: ' . $e->getMessage()
        ];
    }
}

/**
 * Get account balance
 */
function getMpesaAccountBalance() {
    try {
        $access_token = MpesaConfig::generateAccessToken();
        
        if (!$access_token) {
            throw new Exception('Failed to get access token');
        }
        
        $balance_data = MpesaConfig::getAccountBalanceData();
        
        $ch = curl_init(MpesaConfig::getBaseUrl() . '/mpesa/accountbalance/v1/query');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($balance_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            throw new Exception('Failed to get account balance');
        }
        
        $result = json_decode($response, true);
        
        MpesaConfig::logMpesaTransaction('ACCOUNT_BALANCE', $balance_data, $result);
        
        return [
            'success' => true,
            'data' => $result
        ];
        
    } catch (Exception $e) {
        error_log("M-PESA Balance Error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// ============================================
// CUSTOM M-PESA HELPER FUNCTIONS
// These are used by the application
// ============================================

/**
 * Validate M-PESA phone number - Returns boolean true/false
 * This is the function used by the profile page
 */
if (!function_exists('validateMpesaPhone')) {
    function validateMpesaPhone($phone) {
        // Remove any non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Check if it's a valid Safaricom number (starts with 07, 01, or 254)
        // Safaricom prefixes: 070x, 071x, 072x, 073x, 074x, 075x, 076x, 077x, 078x, 079x, 010x, 011x
        if (preg_match('/^(?:254|0)?(7[0-9]|1[01])[0-9]{7}$/', $phone)) {
            return true;
        }
        return false;
    }
}

/**
 * Format M-PESA phone number for storage (to 254XXXXXXXXX format)
 * This is the function used by the profile page
 */
if (!function_exists('formatMpesaPhone')) {
    function formatMpesaPhone($phone) {
        // Remove any non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Convert to 254 format
        if (substr($phone, 0, 1) === '0') {
            return '254' . substr($phone, 1);
        } elseif (substr($phone, 0, 4) === '254') {
            return $phone;
        } else {
            return '254' . $phone;
        }
    }
}

/**
 * Format phone for display (masked) - e.g., 07****1234
 */
if (!function_exists('formatPhoneDisplay')) {
    function formatPhoneDisplay($phone) {
        if (empty($phone)) return '';
        $formatted = preg_replace('/[^0-9]/', '', $phone);
        
        // If it's in 254 format, convert to 0 format for display
        if (substr($formatted, 0, 3) === '254') {
            $formatted = '0' . substr($formatted, 3);
        }
        
        if (strlen($formatted) >= 10) {
            return substr($formatted, 0, 4) . '****' . substr($formatted, -4);
        } elseif (strlen($formatted) >= 8) {
            return substr($formatted, 0, 4) . '****';
        }
        return $formatted;
    }
}

/**
 * Get payout status by ID
 */
function getMpesaPayoutStatus($payout_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT mp.*, p.status as payout_status
            FROM mpesa_payouts mp
            JOIN payouts p ON mp.payout_id = p.id
            WHERE mp.payout_id = ?
        ");
        $stmt->execute([$payout_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting payout status: " . $e->getMessage());
        return null;
    }
}

/**
 * Get all payouts for a handyman
 */
function getHandymanPayouts($handyman_id, $limit = 50, $offset = 0) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, mp.phone, mp.transaction_id, mp.completed_at as mpesa_completed_at
            FROM payouts p
            LEFT JOIN mpesa_payouts mp ON p.id = mp.payout_id
            WHERE p.handyman_id = ?
            ORDER BY p.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$handyman_id, $limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting handyman payouts: " . $e->getMessage());
        return [];
    }
}

/**
 * Check if handyman has M-PESA number set
 */
function handymanHasMpesaNumber($handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM handyman_profiles 
            WHERE user_id = ? AND mpesa_number IS NOT NULL AND mpesa_number != ''
        ");
        $stmt->execute([$handyman_id]);
        return $stmt->fetchColumn() > 0;
        
    } catch (Exception $e) {
        error_log("Error checking handyman M-PESA: " . $e->getMessage());
        return false;
    }
}

/**
 * Retry failed payout
 */
function retryMpesaPayout($payout_id) {
    global $pdo;
    
    try {
        // Get failed payout details
        $stmt = $pdo->prepare("
            SELECT p.*, hp.mpesa_number 
            FROM payouts p
            JOIN handyman_profiles hp ON p.handyman_id = hp.user_id
            WHERE p.id = ? AND p.status = 'failed'
        ");
        $stmt->execute([$payout_id]);
        $payout = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$payout) {
            throw new Exception('Failed payout not found');
        }
        
        if (empty($payout['mpesa_number'])) {
            throw new Exception('Handyman has no M-PESA number set');
        }
        
        // Reset payout status
        $stmt = $pdo->prepare("UPDATE payouts SET status = 'pending', error_message = NULL WHERE id = ?");
        $stmt->execute([$payout_id]);
        
        // Retry the payout
        return initiateMpesaPayout(
            $payout['handyman_id'],
            $payout['mpesa_number'],
            $payout['amount'],
            $payout_id,
            $payout['booking_id']
        );
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

/**
 * Get M-PESA transaction by checkout request ID
 */
function getMpesaTransactionByCheckoutId($checkout_request_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM mpesa_transactions 
            WHERE checkout_request_id = ?
        ");
        $stmt->execute([$checkout_request_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting M-PESA transaction: " . $e->getMessage());
        return null;
    }
}

/**
 * Update M-PESA transaction after callback
 */
function updateMpesaTransaction($checkout_request_id, $data) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            UPDATE mpesa_transactions 
            SET status = ?,
                mpesa_receipt_number = ?,
                result_code = ?,
                result_desc = ?,
                transaction_date = ?
            WHERE checkout_request_id = ?
        ");
        $stmt->execute([
            $data['status'] ?? 'completed',
            $data['receipt_number'] ?? null,
            $data['result_code'] ?? 0,
            $data['result_desc'] ?? 'Success',
            $data['transaction_date'] ?? null,
            $checkout_request_id
        ]);
        
        return true;
        
    } catch (Exception $e) {
        error_log("Error updating M-PESA transaction: " . $e->getMessage());
        return false;
    }
}
?>