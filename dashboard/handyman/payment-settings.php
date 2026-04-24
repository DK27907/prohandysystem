<?php
// dashboard/handyman/payment-settings.php
// Add form for handyman to enter their M-PESA number
?>
<form method="POST" action="update-payment-details.php">
    <div class="form-group">
        <label>M-PESA Phone Number</label>
        <div class="input-group">
            <span class="input-group-text">+254</span>
            <input type="tel" name="mobile_number" class="form-control" 
                   placeholder="712345678" value="<?php echo $handyman['mobile_number']; ?>" required>
        </div>
        <small class="text-muted">Enter the phone number registered with M-PESA</small>
    </div>
    <button type="submit" class="btn btn-primary">Save Payment Details</button>
</form>