-- TrendyPak orders database
-- Hostinger hPanel > Databases > phpMyAdmin mein ja kar ye poora SQL
-- "SQL" tab mein paste karke Go daba dein. Sirf ek dafa chalana hai.

CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(120) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    city VARCHAR(80) NOT NULL,
    area VARCHAR(120) NOT NULL DEFAULT '',
    address VARCHAR(500) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    subtotal INT NOT NULL DEFAULT 0,
    delivery INT NOT NULL DEFAULT 0,
    total INT NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'new',
    courier VARCHAR(80) NOT NULL DEFAULT '',
    tracking_no VARCHAR(120) NOT NULL DEFAULT '',
    tracking_url VARCHAR(500) NOT NULL DEFAULT '',
    markaz_order_no VARCHAR(120) NOT NULL DEFAULT '',
    updated_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_orders_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT NOT NULL DEFAULT 0,
    product_name VARCHAR(255) NOT NULL,
    category VARCHAR(50) NOT NULL DEFAULT '',
    qty INT NOT NULL DEFAULT 1,
    price INT NOT NULL DEFAULT 0,
    INDEX idx_items_order (order_id),
    INDEX idx_items_product (product_id),
    CONSTRAINT fk_items_order FOREIGN KEY (order_id)
        REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
