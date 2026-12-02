CREATE DATABASE IF NOT EXISTS GoldenFish_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_general_ci;

USE GoldenFish_db;

CREATE TABLE IF NOT EXISTS products (
    product_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_name VARCHAR(100) NOT NULL,
    category VARCHAR(50) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    description TEXT NULL,
    image_path VARCHAR(255) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Available',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (product_id),
    CONSTRAINT chk_products_price CHECK (price >= 0),
    CONSTRAINT chk_products_status CHECK (status IN ('Available', 'Unavailable'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
    customer_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_name VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    loyalty_points INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id),
    UNIQUE KEY uq_customers_phone_number (phone_number),
    CONSTRAINT chk_customers_loyalty_points CHECK (loyalty_points >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
    order_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    loyalty_points_earned INT UNSIGNED NOT NULL DEFAULT 0,
    order_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    void_reason TEXT NULL,
    voided_at DATETIME NULL,
    PRIMARY KEY (order_id),
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_orders_subtotal CHECK (subtotal >= 0),
    CONSTRAINT chk_orders_discount CHECK (discount_amount >= 0),
    CONSTRAINT chk_orders_total CHECK (total_amount >= 0),
    CONSTRAINT chk_orders_status CHECK (order_status IN ('Pending', 'Paid', 'Void'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    order_item_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    line_total DECIMAL(10,2) NOT NULL,
    item_status VARCHAR(20) NOT NULL DEFAULT 'Active',
    void_reason TEXT NULL,
    voided_at DATETIME NULL,
    PRIMARY KEY (order_item_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_order_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_order_items_unit_price CHECK (unit_price >= 0),
    CONSTRAINT chk_order_items_line_total CHECK (line_total >= 0),
    CONSTRAINT chk_order_items_status CHECK (item_status IN ('Active', 'Void'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_payments (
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

CREATE TABLE IF NOT EXISTS product_option_groups (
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

CREATE TABLE IF NOT EXISTS product_option_values (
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

CREATE TABLE IF NOT EXISTS order_item_options (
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

CREATE TABLE IF NOT EXISTS loyalty_transactions (
    loyalty_transaction_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    points_changed INT NOT NULL,
    transaction_type VARCHAR(30) NOT NULL,
    transaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (loyalty_transaction_id),
    CONSTRAINT fk_loyalty_transactions_customer
        FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_loyalty_transactions_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_loyalty_transactions_type
        CHECK (transaction_type IN ('Earned', 'Redeemed'))
) ENGINE=InnoDB;
