-- One-time migration: live stock batches, recipes, and an auditable movement ledger.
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
