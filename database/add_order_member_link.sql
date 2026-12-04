-- One-time migration: associate POS orders with registered members.
ALTER TABLE orders
    ADD COLUMN member_id INT UNSIGNED NULL AFTER customer_id,
    ADD KEY idx_orders_member_id (member_id),
    ADD CONSTRAINT fk_orders_member
        FOREIGN KEY (member_id) REFERENCES members (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
