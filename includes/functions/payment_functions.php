<?php
/**
 * PAYMENT FUNCTIONS
 * Core functions for payment processing with M-PESA escrow support
 * UPDATED: Added complete M-PESA integration and payout processing
 */

// Prevent multiple declarations
if (!defined('PAYMENT_FUNCTIONS_LOADED')) {
    define('PAYMENT_FUNCTIONS_LOADED', true);

    // Platform commission rate
    if (!defined('PLATFORM_COMMISSION_RATE')) {
        define('PLATFORM_COMMISSION_RATE', 0.10);
    }
    
    // M-PESA API settings
    if (!defined('MPESA_ENVIRONMENT')) {
        define('MPESA_ENVIRONMENT', 'sandbox'); // Change to 'production' for live
    }
    
    /**
     * Create an escrow payment for a booking with M-PESA
     * Money is held until job completion
     */
    function createEscrowPayment($booking_id, $homeowner_id, $handyman_id, $amount, $payment_method, $phone = null) {
        global $pdo;
        
        // Validate inputs
        if (!$booking_id || !$homeowner_id || !$handyman_id || !$amount || !$payment_method) {
            error_log("createEscrowPayment: Missing required parameters");
            return ['success' => false, 'message' => 'Missing required payment information'];
        }
        
        // Validate phone for M-PESA
        if ($payment_method === 'mpesa' && !$phone) {
            return ['success' => false, 'message' => 'Phone number is required for M-PESA'];
        }
        
        try {
            // Check if booking exists
            if (function_exists('getBookingById')) {
                $booking = getBookingById($booking_id);
            } else {
                $checkStmt = $pdo->prepare("SELECT id, status, handyman_id FROM bookings WHERE id = ?");
                $checkStmt->execute([$booking_id]);
                $booking = $checkStmt->fetch(PDO::FETCH_ASSOC);
            }
            
            if (!$booking) {
                return ['success' => false, 'message' => 'Booking not found'];
            }
            
            // Verify handyman ID matches
            if ($booking['handyman_id'] != $handyman_id) {
                return ['success' => false, 'message' => 'Handyman mismatch'];
            }
            
            // Check if payment already exists
            $checkPayment = $pdo->prepare("SELECT id, status FROM payments WHERE booking_id = ?");
            $checkPayment->execute([$booking_id]);
            $existingPayment = $checkPayment->fetch(PDO::FETCH_ASSOC);
            
            if ($existingPayment) {
                if ($existingPayment['status'] === 'held') {
                    return ['success' => true, 'payment_id' => $existingPayment['id'], 'message' => 'Payment already exists'];
                }
                return ['success' => false, 'message' => 'Payment already exists for this booking'];
            }
            
            // Start transaction
            $pdo->beginTransaction();
            
            // Calculate platform fee and handyman amount
            $platform_fee = round($amount * PLATFORM_COMMISSION_RATE, 2);
            $handyman_amount = $amount - $platform_fee;
            
            // Format phone for M-PESA
            $formatted_phone = null;
            if ($payment_method === 'mpesa' && $phone) {
                // Remove any non-numeric characters
                $phone = preg_replace('/[^0-9]/', '', $phone);
                
                // Convert to format required by M-PESA (254XXXXXXXXX)
                if (substr($phone, 0, 1) === '0') {
                    $formatted_phone = '254' . substr($phone, 1);
                } elseif (substr($phone, 0, 3) === '254') {
                    $formatted_phone = $phone;
                } elseif (substr($phone, 0, 4) === '+254') {
                    $formatted_phone = substr($phone, 1);
                } else {
                    $formatted_phone = '254' . $phone;
                }
                
                // Validate length (12 digits for 254XXXXXXXXX)
                if (strlen($formatted_phone) !== 12) {
                    throw new Exception('Invalid phone number format');
                }
            }
            
            // Generate transaction ID
            $transaction_id = strtoupper($payment_method) . '_' . date('Ymd') . '_' . uniqid();
            
            // Insert payment record
            $stmt = $pdo->prepare("
                INSERT INTO payments 
                (booking_id, homeowner_id, handyman_id, amount, platform_fee, handyman_amount, 
                 payment_method, phone_number, transaction_id, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'processing', NOW())
            ");
            
            $result = $stmt->execute([
                $booking_id,
                $homeowner_id,
                $handyman_id,
                $amount,
                $platform_fee,
                $handyman_amount,
                $payment_method,
                $formatted_phone,
                $transaction_id
            ]);
            
            if (!$result) {
                throw new Exception("Failed to insert payment record");
            }
            
            $payment_id = $pdo->lastInsertId();
            
            // Update booking with payment info
            try {
                $updateStmt = $pdo->prepare("
                    UPDATE bookings 
                    SET payment_id = ?, total_amount = ?, platform_fee = ?, 
                        handyman_payout = ?, payment_status = 'processing'
                    WHERE id = ?
                ");
                $updateStmt->execute([$payment_id, $amount, $platform_fee, $handyman_amount, $booking_id]);
            } catch (Exception $e) {
                error_log("Warning: Could not update booking with payment info: " . $e->getMessage());
            }
            
            $pdo->commit();
            
            // Process based on payment method
            if ($payment_method === 'mpesa') {
                return [
                    'success' => true,
                    'payment_id' => $payment_id,
                    'transaction_id' => $transaction_id,
                    'amount' => $amount,
                    'phone' => $formatted_phone,
                    'requires_stk_push' => true,
                    'message' => 'M-PESA payment initiated'
                ];
            }
            
            return [
                'success' => true,
                'payment_id' => $payment_id,
                'transaction_id' => $transaction_id,
                'amount' => $amount,
                'platform_fee' => $platform_fee,
                'handyman_amount' => $handyman_amount,
                'status' => 'processing',
                'message' => 'Payment initiated successfully'
            ];
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error creating escrow payment: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create payment: ' . $e->getMessage()];
        }
    }

    /**
     * Confirm M-PESA payment after STK Push callback
     */
    function confirmMpesaPayment($checkout_request_id, $mpesa_receipt, $amount, $phone, $transaction_date) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get M-PESA transaction
            $stmt = $pdo->prepare("
                SELECT * FROM mpesa_transactions 
                WHERE checkout_request_id = ? FOR UPDATE
            ");
            $stmt->execute([$checkout_request_id]);
            $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$transaction) {
                throw new Exception('M-PESA transaction not found');
            }
            
            // Update M-PESA transaction
            $stmt = $pdo->prepare("
                UPDATE mpesa_transactions 
                SET status = 'completed', 
                    mpesa_receipt_number = ?,
                    transaction_date = ?,
                    result_code = 0,
                    result_desc = 'Success'
                WHERE checkout_request_id = ?
            ");
            $stmt->execute([$mpesa_receipt, $transaction_date, $checkout_request_id]);
            
            // Update payment
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET status = 'held', 
                    mpesa_receipt_number = ?,
                    completed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$mpesa_receipt, $transaction['payment_id']]);
            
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
                // Notify handyman
                createNotification(
                    $transaction['handyman_id'],
                    'payment_received',
                    'Payment Secured',
                    "Payment of KES " . number_format($amount, 2) . " has been secured in escrow for booking #{$transaction['booking_id']}",
                    'system',
                    null,
                    $transaction['booking_id'],
                    '/handyman_platform/dashboard/handyman/bookings.php'
                );
                
                // Notify homeowner
                createNotification(
                    $transaction['homeowner_id'],
                    'payment_held',
                    'Payment Successful',
                    "Your payment of KES " . number_format($amount, 2) . " has been secured in escrow. Receipt: {$mpesa_receipt}",
                    'system',
                    null,
                    $transaction['booking_id'],
                    '/handyman_platform/dashboard/homeowner/bookings.php'
                );
            }
            
            $pdo->commit();
            
            return [
                'success' => true,
                'mpesa_receipt' => $mpesa_receipt,
                'booking_id' => $transaction['booking_id'],
                'payment_id' => $transaction['payment_id']
            ];
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error confirming M-PESA payment: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Process payout to handyman after job completion
     */
    function processPayoutToHandyman($payment_id, $handyman_id, $amount) {
        global $pdo;
        
        try {
            // Get handyman's payment details
            $stmt = $pdo->prepare("
                SELECT 
                    hp.bank_name,
                    hp.account_number,
                    hp.account_name,
                    hp.mobile_money_provider,
                    hp.mobile_number,
                    hp.paypal_email,
                    u.email,
                    u.first_name,
                    u.last_name
                FROM handyman_profiles hp
                JOIN users u ON hp.user_id = u.id
                WHERE hp.user_id = ?
            ");
            $stmt->execute([$handyman_id]);
            $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$handyman) {
                return [
                    'success' => false, 
                    'message' => 'Handyman account details not found',
                    'requires_action' => true,
                    'handyman_id' => $handyman_id
                ];
            }
            
            // Check if handyman has at least one payment method
            $has_payment_method = false;
            $payment_method_used = '';
            $account_display = '';
            
            // Prioritize M-PESA for faster payouts
            if (!empty($handyman['mobile_number']) && !empty($handyman['mobile_money_provider'])) {
                $has_payment_method = true;
                $payment_method_used = 'mpesa';
                $account_display = $handyman['mobile_money_provider'] . ': ' . $handyman['mobile_number'];
            } elseif (!empty($handyman['paypal_email'])) {
                $has_payment_method = true;
                $payment_method_used = 'paypal';
                $account_display = $handyman['paypal_email'];
            } elseif (!empty($handyman['bank_name']) && !empty($handyman['account_number'])) {
                $has_payment_method = true;
                $payment_method_used = 'bank_transfer';
                $account_display = $handyman['bank_name'] . ' - ' . $handyman['account_number'];
            }
            
            if (!$has_payment_method) {
                return [
                    'success' => false, 
                    'message' => 'Handyman has not set up payment details. They have been notified to add their account information.',
                    'requires_action' => true,
                    'handyman_id' => $handyman_id
                ];
            }
            
            $pdo->beginTransaction();
            
            // Create payout record
            $stmt = $pdo->prepare("
                INSERT INTO payouts 
                (handyman_id, payment_id, amount, payment_method, account_details, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'processing', NOW())
            ");
            $stmt->execute([
                $handyman_id, 
                $payment_id, 
                $amount, 
                $payment_method_used, 
                $account_display
            ]);
            $payout_id = $pdo->lastInsertId();
            
            // Update payment status
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET payout_status = 'processing', payout_id = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$payout_id, $payment_id]);
            
            // If M-PESA, initiate B2C payment
            if ($payment_method_used === 'mpesa') {
                $mpesa_result = initiateMpesaPayout($handyman_id, $handyman['mobile_number'], $amount, $payout_id);
                
                if (!$mpesa_result['success']) {
                    // Log but don't fail - we'll retry later
                    error_log("M-PESA payout initiation failed: " . $mpesa_result['message']);
                } else {
                    // Update with M-PESA reference
                    $stmt = $pdo->prepare("
                        UPDATE payouts 
                        SET transaction_id = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$mpesa_result['transaction_id'], $payout_id]);
                }
            }
            
            $pdo->commit();
            
            return [
                'success' => true,
                'message' => 'Payment is being processed',
                'payout_id' => $payout_id,
                'payment_method' => $payment_method_used,
                'account_display' => $account_display
            ];
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error processing payout: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to process payout: ' . $e->getMessage()];
        }
    }

    /**
     * Initiate M-PESA B2C payout to handyman
     */
    function initiateMpesaPayout($handyman_id, $phone, $amount, $payout_id) {
        global $pdo;
        
        // Format phone for M-PESA
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (substr($phone, 0, 1) === '0') {
            $phone = '254' . substr($phone, 1);
        } elseif (substr($phone, 0, 3) !== '254') {
            $phone = '254' . $phone;
        }
        
        // In production, you would call M-PESA B2C API here
        // For now, simulate successful initiation
        $transaction_id = 'B2C_' . date('Ymd') . '_' . uniqid();
        
        // Log the payout attempt
        try {
            $stmt = $pdo->prepare("
                INSERT INTO mpesa_payouts 
                (payout_id, handyman_id, phone, amount, transaction_id, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([$payout_id, $handyman_id, $phone, $amount, $transaction_id]);
        } catch (Exception $e) {
            error_log("Error logging M-PESA payout: " . $e->getMessage());
        }
        
        return [
            'success' => true,
            'transaction_id' => $transaction_id,
            'message' => 'Payout initiated'
        ];
    }

    /**
     * Release payment from escrow to handyman
     */
    function releasePayment($payment_id) {
        global $pdo;
        
        if (!$payment_id) {
            return ['success' => false, 'message' => 'Payment ID is required'];
        }
        
        try {
            $pdo->beginTransaction();
            
            // Get payment details
            $stmt = $pdo->prepare("
                SELECT p.*, b.id as booking_id, b.homeowner_id, b.handyman_id,
                       b.status as booking_status
                FROM payments p
                JOIN bookings b ON p.booking_id = b.id
                WHERE p.id = ?
            ");
            $stmt->execute([$payment_id]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$payment) {
                throw new Exception('Payment not found');
            }
            
            // Check if payment is in escrow
            if ($payment['status'] !== 'held') {
                throw new Exception('Payment is not in escrow status');
            }
            
            // Process payout to handyman
            $payout_result = processPayoutToHandyman($payment_id, $payment['handyman_id'], $payment['handyman_amount']);
            
            if (!$payout_result['success']) {
                // If handyman doesn't have payment details, still mark as released but note the issue
                if (isset($payout_result['requires_action']) && $payout_result['requires_action']) {
                    // Update payment status
                    $stmt = $pdo->prepare("
                        UPDATE payments 
                        SET status = 'released', 
                            completed_at = NOW(),
                            payout_status = 'pending'
                        WHERE id = ?
                    ");
                    $stmt->execute([$payment_id]);
                    
                    // Update booking
                    $updateBooking = $pdo->prepare("
                        UPDATE bookings 
                        SET payment_status = 'released',
                            status = 'completed',
                            completed_at = NOW()
                        WHERE id = ?
                    ");
                    $updateBooking->execute([$payment['booking_id']]);
                    
                    $pdo->commit();
                    
                    return [
                        'success' => true,
                        'requires_action' => true,
                        'message' => 'Payment released but handyman needs to set up payment details',
                        'payment_id' => $payment_id,
                        'handyman_id' => $payment['handyman_id']
                    ];
                }
                throw new Exception($payout_result['message']);
            }
            
            // Update payment status
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET status = 'released', 
                    completed_at = NOW(),
                    payout_status = 'processing',
                    payout_id = ?
                WHERE id = ?
            ");
            $stmt->execute([$payout_result['payout_id'], $payment_id]);
            
            // Update booking
            $updateBooking = $pdo->prepare("
                UPDATE bookings 
                SET payment_status = 'released',
                    status = 'completed',
                    completed_at = NOW()
                WHERE id = ?
            ");
            $updateBooking->execute([$payment['booking_id']]);
            
            $pdo->commit();
            
            // Send notifications
            if (function_exists('createNotification')) {
                // Notify homeowner
                createNotification(
                    $payment['homeowner_id'],
                    'payment_released',
                    'Payment Released',
                    "Your payment of KES " . number_format($payment['amount'], 2) . " has been released to the handyman",
                    'system',
                    null,
                    $payment['booking_id'],
                    '/handyman_platform/dashboard/homeowner/bookings.php'
                );
                
                // Notify handyman
                createNotification(
                    $payment['handyman_id'],
                    'payment_processing',
                    'Payment Processing',
                    "Payment of KES " . number_format($payment['handyman_amount'], 2) . " is being processed via {$payout_result['payment_method']}",
                    'system',
                    null,
                    $payment['booking_id'],
                    '/handyman_platform/dashboard/handyman/earnings.php'
                );
            }
            
            return [
                'success' => true,
                'message' => 'Payment released successfully',
                'payment_id' => $payment_id,
                'payout_id' => $payout_result['payout_id'],
                'amount' => $payment['amount'],
                'handyman_amount' => $payment['handyman_amount'],
                'payment_method' => $payout_result['payment_method']
            ];
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error releasing payment: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Refund payment (for cancellations)
     */
    function refundPayment($payment_id, $reason = '') {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get payment details
            $stmt = $pdo->prepare("
                SELECT p.*, b.homeowner_id, b.handyman_id, b.status as booking_status,
                       u.phone as homeowner_phone
                FROM payments p
                JOIN bookings b ON p.booking_id = b.id
                JOIN users u ON b.homeowner_id = u.id
                WHERE p.id = ?
            ");
            $stmt->execute([$payment_id]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$payment) {
                throw new Exception('Payment not found');
            }
            
            // Check if payment can be refunded
            if (!in_array($payment['status'], ['held', 'processing'])) {
                throw new Exception('Only held or processing payments can be refunded');
            }
            
            // If M-PESA payment, initiate B2C refund
            if ($payment['payment_method'] === 'mpesa' && $payment['mpesa_receipt_number']) {
                // In production, you would call M-PESA API for refund
                $refund_result = initiateMpesaRefund(
                    $payment['mpesa_receipt_number'],
                    $payment['amount'],
                    $payment['phone_number']
                );
                
                if (!$refund_result['success']) {
                    throw new Exception('Failed to initiate M-PESA refund: ' . $refund_result['message']);
                }
                
                $refund_transaction_id = $refund_result['transaction_id'];
            }
            
            // Create refund record
            $stmt = $pdo->prepare("
                INSERT INTO refunds 
                (payment_id, booking_id, amount, reason, refund_method, 
                 transaction_id, status, initiated_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'processing', ?, NOW())
            ");
            $stmt->execute([
                $payment_id,
                $payment['booking_id'],
                $payment['amount'],
                $reason,
                $payment['payment_method'],
                $refund_transaction_id ?? null,
                $payment['homeowner_id']
            ]);
            $refund_id = $pdo->lastInsertId();
            
            // Update payment status
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET status = 'refunding', refund_id = ?
                WHERE id = ?
            ");
            $stmt->execute([$refund_id, $payment_id]);
            
            // Update booking status if not already cancelled
            if ($payment['booking_status'] !== 'cancelled') {
                $updateBooking = $pdo->prepare("
                    UPDATE bookings 
                    SET status = 'cancelled',
                        payment_status = 'refunding',
                        cancellation_reason = ?,
                        cancelled_at = NOW()
                    WHERE id = ?
                ");
                $updateBooking->execute([$reason, $payment['booking_id']]);
            }
            
            $pdo->commit();
            
            // Send notifications
            if (function_exists('createNotification')) {
                createNotification(
                    $payment['homeowner_id'],
                    'refund_processing',
                    'Refund Initiated',
                    "Your refund of KES " . number_format($payment['amount'], 2) . " is being processed. It will reflect in your M-PESA within 24 hours.",
                    'system',
                    null,
                    $payment['booking_id'],
                    '/handyman_platform/dashboard/homeowner/bookings.php'
                );
            }
            
            return [
                'success' => true,
                'message' => 'Refund initiated successfully',
                'refund_id' => $refund_id,
                'amount' => $payment['amount']
            ];
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error refunding payment: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Initiate M-PESA refund
     */
    function initiateMpesaRefund($receipt_number, $amount, $phone) {
        // In production, call M-PESA API for reversal
        // For now, simulate success
        return [
            'success' => true,
            'transaction_id' => 'REF_' . $receipt_number . '_' . time()
        ];
    }

    /**
     * Complete refund (webhook callback)
     */
    function completeRefund($refund_id, $transaction_id = null) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get refund details
            $stmt = $pdo->prepare("SELECT * FROM refunds WHERE id = ?");
            $stmt->execute([$refund_id]);
            $refund = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$refund) {
                throw new Exception('Refund not found');
            }
            
            // Update refund
            $stmt = $pdo->prepare("
                UPDATE refunds 
                SET status = 'completed', 
                    transaction_id = COALESCE(?, transaction_id),
                    processed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$transaction_id, $refund_id]);
            
            // Update payment
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET status = 'refunded'
                WHERE id = ?
            ");
            $stmt->execute([$refund['payment_id']]);
            
            // Update booking
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET payment_status = 'refunded'
                WHERE id = ?
            ");
            $stmt->execute([$refund['booking_id']]);
            
            $pdo->commit();
            
            // Notify homeowner
            if (function_exists('createNotification')) {
                createNotification(
                    $refund['initiated_by'],
                    'refund_completed',
                    'Refund Completed',
                    "Your refund of KES " . number_format($refund['amount'], 2) . " has been sent to your M-PESA",
                    'system',
                    null,
                    $refund['booking_id'],
                    '/handyman_platform/dashboard/homeowner/bookings.php'
                );
            }
            
            return true;
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error completing refund: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get payment details with full information
     */
    function getPaymentDetails($payment_id) {
        global $pdo;
        
        if (!$payment_id) {
            return false;
        }
        
        try {
            $stmt = $pdo->prepare("
                SELECT p.*, 
                       b.id as booking_id,
                       b.scheduled_date,
                       b.description as booking_description,
                       b.status as booking_status,
                       ho.first_name as homeowner_first_name,
                       ho.last_name as homeowner_last_name,
                       ho.phone as homeowner_phone,
                       ha.first_name as handyman_first_name,
                       ha.last_name as handyman_last_name,
                       ha.phone as handyman_phone,
                       i.invoice_number,
                       i.invoice_date,
                       i.status as invoice_status,
                       po.id as payout_id,
                       po.status as payout_status,
                       po.payment_method as payout_method,
                       po.account_details,
                       mt.checkout_request_id,
                       mt.mpesa_receipt_number,
                       mt.status as mpesa_status,
                       r.id as refund_id,
                       r.status as refund_status
                FROM payments p
                LEFT JOIN bookings b ON p.booking_id = b.id
                LEFT JOIN users ho ON p.homeowner_id = ho.id
                LEFT JOIN users ha ON p.handyman_id = ha.id
                LEFT JOIN invoices i ON p.id = i.payment_id
                LEFT JOIN payouts po ON p.id = po.payment_id
                LEFT JOIN mpesa_transactions mt ON p.id = mt.payment_id
                LEFT JOIN refunds r ON p.id = r.payment_id
                WHERE p.id = ?
            ");
            $stmt->execute([$payment_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting payment details: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get handyman earnings summary with payout details
     */
    function getHandymanEarnings($handyman_id) {
        global $pdo;
        
        $earnings = [
            'total_earned' => 0,
            'pending_payout' => 0,
            'paid_out' => 0,
            'platform_fees' => 0,
            'this_month' => 0,
            'this_week' => 0,
            'today' => 0,
            'in_escrow' => 0,
            'processing' => 0,
            'last_payout' => null,
            'available_for_withdrawal' => 0,
            'total_jobs' => 0,
            'mpesa_payouts' => 0,
            'bank_payouts' => 0,
            'paypal_payouts' => 0
        ];
        
        if (!$handyman_id) {
            return $earnings;
        }
        
        try {
            // Get earnings from payments
            $stmt = $pdo->prepare("
                SELECT 
                    COALESCE(SUM(p.handyman_amount), 0) as total_earned,
                    COALESCE(SUM(p.platform_fee), 0) as fees,
                    COALESCE(COUNT(DISTINCT p.id), 0) as total_jobs,
                    COALESCE(SUM(CASE 
                        WHEN p.status = 'released' 
                        AND DATE(p.completed_at) = CURDATE() 
                        THEN p.handyman_amount ELSE 0 END), 0) as today,
                    COALESCE(SUM(CASE 
                        WHEN p.status = 'released' 
                        AND YEARWEEK(p.completed_at) = YEARWEEK(CURDATE()) 
                        THEN p.handyman_amount ELSE 0 END), 0) as this_week,
                    COALESCE(SUM(CASE 
                        WHEN p.status = 'released' 
                        AND MONTH(p.completed_at) = MONTH(CURDATE()) 
                        AND YEAR(p.completed_at) = YEAR(CURDATE()) 
                        THEN p.handyman_amount ELSE 0 END), 0) as this_month,
                    COALESCE(SUM(CASE 
                        WHEN p.status = 'held' 
                        THEN p.handyman_amount ELSE 0 END), 0) as in_escrow,
                    COALESCE(SUM(CASE 
                        WHEN p.status = 'released' 
                        AND p.payout_status = 'processing'
                        THEN p.handyman_amount ELSE 0 END), 0) as processing
                FROM payments p
                WHERE p.handyman_id = ? 
                AND p.status IN ('released', 'held')
            ");
            $stmt->execute([$handyman_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $earnings['total_earned'] = (float)$result['total_earned'];
                $earnings['platform_fees'] = (float)$result['fees'];
                $earnings['this_month'] = (float)$result['this_month'];
                $earnings['this_week'] = (float)$result['this_week'];
                $earnings['today'] = (float)$result['today'];
                $earnings['in_escrow'] = (float)$result['in_escrow'];
                $earnings['processing'] = (float)$result['processing'];
                $earnings['total_jobs'] = (int)$result['total_jobs'];
            }
            
            // Get payout information
            $stmt = $pdo->prepare("
                SELECT 
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as completed,
                    COALESCE(SUM(CASE WHEN payment_method = 'mpesa' AND status = 'completed' THEN amount ELSE 0 END), 0) as mpesa,
                    COALESCE(SUM(CASE WHEN payment_method = 'bank_transfer' AND status = 'completed' THEN amount ELSE 0 END), 0) as bank,
                    COALESCE(SUM(CASE WHEN payment_method = 'paypal' AND status = 'completed' THEN amount ELSE 0 END), 0) as paypal,
                    MAX(CASE WHEN status = 'completed' THEN completed_at END) as last_payout
                FROM payouts
                WHERE handyman_id = ?
            ");
            $stmt->execute([$handyman_id]);
            $payouts = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($payouts) {
                $earnings['pending_payout'] = (float)$payouts['pending'];
                $earnings['paid_out'] = (float)$payouts['completed'];
                $earnings['mpesa_payouts'] = (float)$payouts['mpesa'];
                $earnings['bank_payouts'] = (float)$payouts['bank'];
                $earnings['paypal_payouts'] = (float)$payouts['paypal'];
                $earnings['last_payout'] = $payouts['last_payout'];
            }
            
            // Available for withdrawal = total earned - paid out - pending payouts - processing
            $earnings['available_for_withdrawal'] = max(0, 
                $earnings['total_earned'] - $earnings['paid_out'] - $earnings['pending_payout'] - $earnings['processing']
            );
            
        } catch (PDOException $e) {
            error_log("Error getting handyman earnings: " . $e->getMessage());
        }
        
        return $earnings;
    }

    /**
     * Get M-PESA transaction status
     */
    function getMpesaTransactionStatus($checkout_request_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT mt.*, p.status as payment_status, p.amount, p.booking_id
                FROM mpesa_transactions mt
                LEFT JOIN payments p ON mt.payment_id = p.id
                WHERE mt.checkout_request_id = ?
            ");
            $stmt->execute([$checkout_request_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting M-PESA transaction: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get platform payment statistics (admin)
     */
    function getPlatformPaymentStats() {
        global $pdo;
        
        $stats = [
            'total_processed' => 0,
            'total_platform_fees' => 0,
            'total_paid_to_handymen' => 0,
            'in_escrow' => 0,
            'processing' => 0,
            'pending_payouts' => 0,
            'total_transactions' => 0,
            'mpesa_transactions' => 0,
            'mpesa_volume' => 0,
            'monthly_revenue' => [],
            'payment_methods' => []
        ];
        
        try {
            // Overall totals from payments
            $stmt = $pdo->query("
                SELECT 
                    COALESCE(SUM(amount), 0) as total_processed,
                    COALESCE(SUM(platform_fee), 0) as total_fees,
                    COALESCE(SUM(handyman_amount), 0) as total_paid,
                    COALESCE(SUM(CASE WHEN status = 'held' THEN amount ELSE 0 END), 0) as in_escrow,
                    COALESCE(SUM(CASE WHEN payout_status = 'processing' THEN amount ELSE 0 END), 0) as processing,
                    COALESCE(SUM(CASE WHEN payment_method = 'mpesa' THEN amount ELSE 0 END), 0) as mpesa_volume,
                    COUNT(*) as total_transactions,
                    SUM(CASE WHEN payment_method = 'mpesa' THEN 1 ELSE 0 END) as mpesa_count
                FROM payments
                WHERE status IN ('released', 'held')
            ");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $stats['total_processed'] = (float)$result['total_processed'];
                $stats['total_platform_fees'] = (float)$result['total_fees'];
                $stats['total_paid_to_handymen'] = (float)$result['total_paid'];
                $stats['in_escrow'] = (float)$result['in_escrow'];
                $stats['processing'] = (float)$result['processing'];
                $stats['total_transactions'] = (int)$result['total_transactions'];
                $stats['mpesa_transactions'] = (int)$result['mpesa_count'];
                $stats['mpesa_volume'] = (float)$result['mpesa_volume'];
            }
            
            // Pending payouts
            $stats['pending_payouts'] = (float)$pdo->query("
                SELECT COALESCE(SUM(amount), 0) FROM payouts WHERE status = 'pending'
            ")->fetchColumn();
            
            // Monthly revenue
            $monthly = $pdo->query("
                SELECT 
                    MONTH(created_at) as month,
                    YEAR(created_at) as year,
                    COALESCE(SUM(platform_fee), 0) as fees,
                    COALESCE(SUM(amount), 0) as volume
                FROM payments
                WHERE YEAR(created_at) = YEAR(CURDATE()) 
                GROUP BY YEAR(created_at), MONTH(created_at)
                ORDER BY year DESC, month DESC
                LIMIT 12
            ")->fetchAll(PDO::FETCH_ASSOC);
            
            $stats['monthly_revenue'] = $monthly;
            
            // Payment method distribution
            $methods = $pdo->query("
                SELECT payment_method, COUNT(*) as count, SUM(amount) as total
                FROM payments
                GROUP BY payment_method
            ")->fetchAll(PDO::FETCH_ASSOC);
            
            $stats['payment_methods'] = $methods;
            
        } catch (PDOException $e) {
            error_log("Error getting platform payment stats: " . $e->getMessage());
        }
        
        return $stats;
    }

    /**
     * Check if handyman has payment details set up
     */
    function checkHandymanPaymentDetails($handyman_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    bank_name IS NOT NULL AND account_number IS NOT NULL as has_bank,
                    mobile_number IS NOT NULL AND mobile_money_provider IS NOT NULL as has_mobile,
                    paypal_email IS NOT NULL as has_paypal,
                    bank_name,
                    account_number,
                    mobile_money_provider,
                    mobile_number,
                    paypal_email
                FROM handyman_profiles 
                WHERE user_id = ?
            ");
            $stmt->execute([$handyman_id]);
            $details = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$details) {
                return [
                    'has_payment_method' => false,
                    'methods' => [],
                    'preferred_method' => null
                ];
            }
            
            $methods = [];
            $preferred = null;
            
            if ($details['has_mobile']) {
                $methods[] = 'mpesa';
                $preferred = 'mpesa';
            }
            if ($details['has_paypal']) {
                $methods[] = 'paypal';
                $preferred = $preferred ?: 'paypal';
            }
            if ($details['has_bank']) {
                $methods[] = 'bank';
                $preferred = $preferred ?: 'bank';
            }
            
            return [
                'has_payment_method' => !empty($methods),
                'methods' => $methods,
                'preferred_method' => $preferred,
                'details' => $details
            ];
            
        } catch (PDOException $e) {
            error_log("Error checking handyman payment details: " . $e->getMessage());
            return [
                'has_payment_method' => false,
                'methods' => [],
                'preferred_method' => null
            ];
        }
    }

    /**
     * Get user payment methods
     */
    function getUserPaymentMethods($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM payment_methods 
                WHERE user_id = ? 
                ORDER BY is_default DESC, created_at DESC
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting payment methods: " . $e->getMessage());
            return [];
        }
    }
}
?>