-- One-time migration: store member points with an auditable transaction ledger.
ALTER TABLE orders
    ADD COLUMN loyalty_points_redeemed INT UNSIGNED NOT NULL DEFAULT 0
        AFTER loyalty_points_earned;

ALTER TABLE loyalty_transactions
    DROP CONSTRAINT chk_loyalty_transactions_type,
    MODIFY COLUMN customer_id INT UNSIGNED NULL,
    ADD COLUMN member_id INT UNSIGNED NULL AFTER customer_id,
    ADD KEY idx_loyalty_transactions_member (member_id),
    ADD UNIQUE KEY uq_loyalty_member_order_type (member_id, order_id, transaction_type),
    ADD CONSTRAINT fk_loyalty_transactions_member
        FOREIGN KEY (member_id) REFERENCES members (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT chk_loyalty_transactions_type
        CHECK (transaction_type IN ('Earned', 'Redeemed', 'Reversed'));
