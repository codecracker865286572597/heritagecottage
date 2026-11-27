-- Heritage Cottage Hotel
-- File: 03_payment_management_updates.sql
-- Module 3: Payment Management Updates

USE heritage_cottage;

-- 1. Add recorded_by to track which administrator or staff member recorded the payment
ALTER TABLE payments 
ADD COLUMN IF NOT EXISTS recorded_by INT UNSIGNED NULL AFTER verified_by;

-- 2. Add payment_method_id to link payment to configured payment methods
ALTER TABLE payments 
ADD COLUMN IF NOT EXISTS payment_method_id INT UNSIGNED NULL AFTER payment_method;

-- 3. Ensure payment_status enum supports cancelled/voided payments for audit trail immutability
ALTER TABLE payments 
MODIFY COLUMN payment_status ENUM('pending', 'verified', 'failed', 'refunded', 'cancelled') 
NOT NULL DEFAULT 'pending';

-- 4. Add foreign keys and indexes if not already present
-- Note: Check if foreign key exists before adding
SET @dbname = DATABASE();
SET @tablename = 'payments';

-- Add fk_payments_recorded_by if not exists
SET @fk_rec_exists = (
    SELECT COUNT(*) 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE CONSTRAINT_SCHEMA = @dbname 
      AND TABLE_NAME = @tablename 
      AND CONSTRAINT_NAME = 'fk_payments_recorded_by'
);

SET @sql_fk_rec = IF(@fk_rec_exists = 0, 
    'ALTER TABLE payments ADD CONSTRAINT fk_payments_recorded_by FOREIGN KEY (recorded_by) REFERENCES admin_users(admin_id) ON UPDATE CASCADE ON DELETE SET NULL;', 
    'SELECT "fk_payments_recorded_by already exists";'
);
PREPARE stmt_fk_rec FROM @sql_fk_rec;
EXECUTE stmt_fk_rec;
DEALLOCATE PREPARE stmt_fk_rec;

-- Add fk_payments_method_id if not exists
SET @fk_pm_exists = (
    SELECT COUNT(*) 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE CONSTRAINT_SCHEMA = @dbname 
      AND TABLE_NAME = @tablename 
      AND CONSTRAINT_NAME = 'fk_payments_method_id'
);

SET @sql_fk_pm = IF(@fk_pm_exists = 0, 
    'ALTER TABLE payments ADD CONSTRAINT fk_payments_method_id FOREIGN KEY (payment_method_id) REFERENCES payment_methods(payment_method_id) ON UPDATE CASCADE ON DELETE SET NULL;', 
    'SELECT "fk_payments_method_id already exists";'
);
PREPARE stmt_fk_pm FROM @sql_fk_pm;
EXECUTE stmt_fk_pm;
DEALLOCATE PREPARE stmt_fk_pm;

-- Add index on payment_status if not exists
SET @idx_status_exists = (
    SELECT COUNT(*) 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = @dbname 
      AND TABLE_NAME = @tablename 
      AND INDEX_NAME = 'idx_payments_status'
);

SET @sql_idx_status = IF(@idx_status_exists = 0,
    'ALTER TABLE payments ADD INDEX idx_payments_status (payment_status);',
    'SELECT "idx_payments_status already exists";'
);
PREPARE stmt_idx_status FROM @sql_idx_status;
EXECUTE stmt_idx_status;
DEALLOCATE PREPARE stmt_idx_status;

-- 4. Seed initial default payment templates if payment_methods is empty
-- Note: Mobile money and bank transfer are seeded as INACTIVE (is_active = 0) with clear placeholder indicators
-- until hotel management provides verified till/account numbers.
INSERT INTO payment_methods (method_name, method_type, account_name, account_number, instructions, display_order, is_active)
SELECT * FROM (
    SELECT 
        'Lipa na M-Pesa (Pending Verification)' AS method_name,
        'mobile_money' AS method_type,
        'Heritage Cottage Hotel' AS account_name,
        '5544332' AS account_number,
        '[DEMO / AWAITING HOTEL VERIFICATION] Dial *150*00# > Select Lipa na M-Pesa > Enter Till Number 5544332 > Enter stay amount > Enter PIN to confirm. Please keep the M-Pesa transaction SMS code for confirmation.' AS instructions,
        1 AS display_order,
        0 AS is_active
    UNION ALL
    SELECT 
        'CRDB Bank Wire Transfer (Pending Verification)' AS method_name,
        'bank_transfer' AS method_type,
        'Heritage Cottage Hotel Ltd' AS account_name,
        '0150244433300' AS account_number,
        '[DEMO / AWAITING HOTEL VERIFICATION] Transfer funds to CRDB Bank. Account: 0150244433300, Branch: Arusha. Please include your Booking Reference in the transfer narration/memo.' AS instructions,
        2 AS display_order,
        0 AS is_active
    UNION ALL
    SELECT 
        'Pay at Hotel Reception' AS method_name,
        'cash' AS method_type,
        'Heritage Cottage Front Desk' AS account_name,
        'Front Desk Cash / POS' AS account_number,
        'You can pay in cash or via card terminal at the front desk upon check-in. Present your booking reference code to the receptionist.' AS instructions,
        3 AS display_order,
        1 AS is_active
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM payment_methods);
