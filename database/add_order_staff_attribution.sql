-- One-time, additive migration: attribute new orders to authenticated staff.
-- Existing orders retain NULL attribution because no reliable staff mapping exists.

ALTER TABLE goldenfish_db.orders
    ADD COLUMN staff_user_id INT UNSIGNED NULL AFTER customer_id,
    ADD INDEX idx_orders_staff_user_id (staff_user_id),
    ADD CONSTRAINT fk_orders_staff_user
        FOREIGN KEY (staff_user_id)
        REFERENCES goldenfish_db.users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
