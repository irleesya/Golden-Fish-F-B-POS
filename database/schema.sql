-- Canonical Golden Fish POS schema. Structure only; no sample or member data.
CREATE DATABASE IF NOT EXISTS goldenfish_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_general_ci;

USE goldenfish_db;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'staff') NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role (role),
    KEY idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NULL,
    phone_number VARCHAR(20) NOT NULL,
    email VARCHAR(254) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    registered_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_members_phone_number (phone_number),
    KEY idx_members_phone (phone_number),
    KEY idx_members_status (status),
    KEY idx_members_registered_by (registered_by),
    CONSTRAINT fk_members_registered_by
        FOREIGN KEY (registered_by) REFERENCES users (id)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
    customer_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_name VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    loyalty_points INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id),
    UNIQUE KEY uq_customers_phone_number (phone_number),
    CONSTRAINT chk_customers_loyalty_points CHECK (loyalty_points >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE products (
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
    UNIQUE KEY uq_products_name (product_name),
    CONSTRAINT chk_products_price CHECK (price >= 0),
    CONSTRAINT chk_products_status CHECK (status IN ('Available', 'Unavailable'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE orders (
    order_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NULL,
    member_id INT UNSIGNED NULL,
    staff_user_id INT UNSIGNED NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    loyalty_points_earned INT UNSIGNED NOT NULL DEFAULT 0,
    loyalty_points_redeemed INT UNSIGNED NOT NULL DEFAULT 0,
    order_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    void_reason TEXT NULL,
    voided_at DATETIME NULL,
    PRIMARY KEY (order_id),
    KEY fk_orders_customer (customer_id),
    KEY idx_orders_member_id (member_id),
    KEY idx_orders_staff_user_id (staff_user_id),
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_orders_member
        FOREIGN KEY (member_id) REFERENCES members (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_orders_staff_user
        FOREIGN KEY (staff_user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_orders_subtotal CHECK (subtotal >= 0),
    CONSTRAINT chk_orders_discount CHECK (discount_amount >= 0),
    CONSTRAINT chk_orders_total CHECK (total_amount >= 0),
    CONSTRAINT chk_orders_status CHECK (order_status IN ('Pending', 'Paid', 'Void'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE order_items (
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
    KEY fk_order_items_order (order_id),
    KEY fk_order_items_product (product_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE,
    CONSTRAINT chk_order_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_order_items_unit_price CHECK (unit_price >= 0),
    CONSTRAINT chk_order_items_line_total CHECK (line_total >= 0),
    CONSTRAINT chk_order_items_status CHECK (item_status IN ('Active', 'Void'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
        ON UPDATE CASCADE,
    CONSTRAINT chk_order_payments_method
        CHECK (payment_method IN ('Cash', 'Card', 'Touch ''n Go', 'DuitNow')),
    CONSTRAINT chk_order_payments_amount CHECK (payment_amount > 0),
    CONSTRAINT chk_order_payments_cash CHECK (cash_received >= 0),
    CONSTRAINT chk_order_payments_change CHECK (change_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE product_option_groups (
    product_option_group_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    group_name VARCHAR(80) NOT NULL,
    selection_type VARCHAR(20) NOT NULL DEFAULT 'single',
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (product_option_group_id),
    KEY fk_product_option_groups_product (product_id),
    CONSTRAINT fk_product_option_groups_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_product_option_groups_type CHECK (selection_type IN ('single', 'multiple'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE product_option_values (
    product_option_value_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_option_group_id INT UNSIGNED NOT NULL,
    option_value VARCHAR(100) NOT NULL,
    price_adjustment DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (product_option_value_id),
    KEY fk_product_option_values_group (product_option_group_id),
    CONSTRAINT fk_product_option_values_group
        FOREIGN KEY (product_option_group_id)
        REFERENCES product_option_groups (product_option_group_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_product_option_values_price CHECK (price_adjustment >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE order_item_options (
    order_item_option_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_item_id INT UNSIGNED NOT NULL,
    option_group_name VARCHAR(80) NOT NULL,
    option_value VARCHAR(100) NOT NULL,
    price_adjustment DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (order_item_option_id),
    KEY fk_order_item_options_item (order_item_id),
    CONSTRAINT fk_order_item_options_item
        FOREIGN KEY (order_item_id) REFERENCES order_items (order_item_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_order_item_options_price CHECK (price_adjustment >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE loyalty_transactions (
    loyalty_transaction_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NULL,
    member_id INT UNSIGNED NULL,
    order_id INT UNSIGNED NULL,
    points_changed INT NOT NULL,
    transaction_type VARCHAR(30) NOT NULL,
    transaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (loyalty_transaction_id),
    KEY fk_loyalty_transactions_customer (customer_id),
    KEY fk_loyalty_transactions_order (order_id),
    KEY idx_loyalty_transactions_member (member_id),
    UNIQUE KEY uq_loyalty_member_order_type (member_id, order_id, transaction_type),
    CONSTRAINT fk_loyalty_transactions_customer
        FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_loyalty_transactions_member
        FOREIGN KEY (member_id) REFERENCES members (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_loyalty_transactions_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_loyalty_transactions_type CHECK (transaction_type IN ('Earned', 'Redeemed', 'Reversed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE inventory_items (
    inventory_item_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_name VARCHAR(100) NOT NULL,
    category VARCHAR(60) NOT NULL,
    unit VARCHAR(20) NOT NULL,
    reorder_level DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (inventory_item_id),
    UNIQUE KEY uq_inventory_item_name_unit (item_name, unit),
    KEY idx_inventory_items_active (is_active),
    KEY idx_inventory_items_category (category),
    CONSTRAINT fk_inventory_items_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_inventory_items_reorder_level CHECK (reorder_level >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE inventory_batches (
    inventory_batch_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventory_item_id INT UNSIGNED NOT NULL,
    batch_code VARCHAR(80) NULL,
    expiry_date DATE NULL,
    quantity DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
    unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (inventory_batch_id),
    KEY idx_inventory_batches_item_expiry (inventory_item_id, expiry_date, received_at),
    CONSTRAINT fk_inventory_batches_item
        FOREIGN KEY (inventory_item_id) REFERENCES inventory_items (inventory_item_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_inventory_batches_quantity CHECK (quantity >= 0),
    CONSTRAINT chk_inventory_batches_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE product_inventory_recipes (
    product_id INT UNSIGNED NOT NULL,
    inventory_item_id INT UNSIGNED NOT NULL,
    quantity_per_product DECIMAL(12,4) NOT NULL,
    PRIMARY KEY (product_id, inventory_item_id),
    KEY idx_product_inventory_recipes_item (inventory_item_id),
    CONSTRAINT fk_product_inventory_recipes_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_product_inventory_recipes_item
        FOREIGN KEY (inventory_item_id) REFERENCES inventory_items (inventory_item_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_product_inventory_recipes_quantity CHECK (quantity_per_product > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE inventory_movements (
    inventory_movement_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventory_item_id INT UNSIGNED NOT NULL,
    inventory_batch_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NULL,
    movement_type VARCHAR(30) NOT NULL,
    wastage_type VARCHAR(30) NULL,
    quantity_change DECIMAL(12,4) NOT NULL,
    unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    reason VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (inventory_movement_id),
    KEY idx_inventory_movements_item_date (inventory_item_id, created_at),
    KEY idx_inventory_movements_order (order_id),
    KEY idx_inventory_movements_user (user_id),
    CONSTRAINT fk_inventory_movements_item
        FOREIGN KEY (inventory_item_id) REFERENCES inventory_items (inventory_item_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_inventory_movements_batch
        FOREIGN KEY (inventory_batch_id) REFERENCES inventory_batches (inventory_batch_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_inventory_movements_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_inventory_movements_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_inventory_movements_type
        CHECK (movement_type IN ('Restock', 'Wastage', 'Sale', 'Sale Reversal')),
    CONSTRAINT chk_inventory_movements_wastage_type
        CHECK (wastage_type IS NULL OR wastage_type IN ('Expired', 'Spoiled', 'Damaged', 'Spillage')),
    CONSTRAINT chk_inventory_movements_quantity CHECK (quantity_change <> 0),
    CONSTRAINT chk_inventory_movements_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
