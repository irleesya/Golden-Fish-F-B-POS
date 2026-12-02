USE GoldenFish_db;

-- Run once on an existing database after making a backup.
-- Existing Completed orders become Paid; no payment method is invented for historical orders.
ALTER TABLE orders
    DROP CONSTRAINT chk_orders_status,
    ADD COLUMN void_reason TEXT NULL AFTER order_date,
    ADD COLUMN voided_at DATETIME NULL AFTER void_reason;

UPDATE orders SET order_status = 'Paid' WHERE order_status = 'Completed';
UPDATE orders
SET order_status = 'Void',
    void_reason = 'Legacy cancelled order',
    voided_at = order_date
WHERE order_status = 'Cancelled';

ALTER TABLE orders
    MODIFY order_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    ADD CONSTRAINT chk_orders_status
        CHECK (order_status IN ('Pending', 'Paid', 'Void'));

ALTER TABLE order_items
    ADD COLUMN item_status VARCHAR(20) NOT NULL DEFAULT 'Active' AFTER line_total,
    ADD COLUMN void_reason TEXT NULL AFTER item_status,
    ADD COLUMN voided_at DATETIME NULL AFTER void_reason,
    ADD CONSTRAINT chk_order_items_status
        CHECK (item_status IN ('Active', 'Void'));

CREATE TABLE order_payments (
    order_payment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    payment_method VARCHAR(30) NOT NULL,
    payment_amount DECIMAL(10,2) NOT NULL,
    cash_received DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    change_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (order_payment_id),
    UNIQUE KEY uq_order_payments_method (order_id, payment_method),
    CONSTRAINT fk_order_payments_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_order_payments_method
        CHECK (payment_method IN ('Cash', 'Card', 'Touch ''n Go', 'DuitNow')),
    CONSTRAINT chk_order_payments_amount CHECK (payment_amount > 0),
    CONSTRAINT chk_order_payments_cash CHECK (cash_received >= 0),
    CONSTRAINT chk_order_payments_change CHECK (change_amount >= 0)
) ENGINE=InnoDB;

CREATE TABLE product_option_groups (
    product_option_group_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    group_name VARCHAR(80) NOT NULL,
    selection_type VARCHAR(20) NOT NULL DEFAULT 'single',
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (product_option_group_id),
    CONSTRAINT fk_product_option_groups_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_product_option_groups_type
        CHECK (selection_type IN ('single', 'multiple'))
) ENGINE=InnoDB;

CREATE TABLE product_option_values (
    product_option_value_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_option_group_id INT UNSIGNED NOT NULL,
    option_value VARCHAR(100) NOT NULL,
    price_adjustment DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (product_option_value_id),
    CONSTRAINT fk_product_option_values_group
        FOREIGN KEY (product_option_group_id)
        REFERENCES product_option_groups (product_option_group_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_product_option_values_price CHECK (price_adjustment >= 0)
) ENGINE=InnoDB;

CREATE TABLE order_item_options (
    order_item_option_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_item_id INT UNSIGNED NOT NULL,
    option_group_name VARCHAR(80) NOT NULL,
    option_value VARCHAR(100) NOT NULL,
    price_adjustment DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (order_item_option_id),
    CONSTRAINT fk_order_item_options_item
        FOREIGN KEY (order_item_id) REFERENCES order_items (order_item_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_order_item_options_price CHECK (price_adjustment >= 0)
) ENGINE=InnoDB;
