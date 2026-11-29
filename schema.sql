-- Clothes Online Ordering and Management System
-- Import this file into MySQL (for example, through phpMyAdmin).

CREATE DATABASE IF NOT EXISTS clothes_online_ordering
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE clothes_online_ordering;

CREATE TABLE IF NOT EXISTS admins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name),
    UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    image_path VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_slug (slug),
    KEY idx_products_category_active (category_id, is_active),
    KEY idx_products_name (name),
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_products_price CHECK (price >= 0)
) ENGINE=InnoDB;

-- Each product size has its own stock count so checkout can reserve only
-- the selected size when a manual-payment order is placed.
CREATE TABLE IF NOT EXISTS product_variants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    size_label VARCHAR(40) NOT NULL,
    stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_variant_product_size (product_id, size_label),
    KEY idx_variants_stock (stock_quantity),
    CONSTRAINT fk_variants_product
        FOREIGN KEY (product_id) REFERENCES products (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_accounts_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_number VARCHAR(32) NOT NULL,
    customer_name VARCHAR(160) NOT NULL,
    customer_phone VARCHAR(40) NOT NULL,
    customer_email VARCHAR(190) NOT NULL,
    customer_account_id BIGINT UNSIGNED NULL,
    delivery_address TEXT NOT NULL,
    status ENUM(
        'Pending',
        'Paid',
        'Processing',
        'Shipped',
        'Completed',
        'Cancelled'
    ) NOT NULL DEFAULT 'Pending',
    currency CHAR(3) NOT NULL DEFAULT 'PHP',
    total_amount DECIMAL(10, 2) NOT NULL,
    paid_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_order_number (order_number),
    KEY idx_orders_status_created (status, created_at),
    KEY idx_orders_customer_email (customer_email),
    KEY idx_orders_customer_account_created (customer_account_id, created_at),
    CONSTRAINT fk_orders_customer_account
        FOREIGN KEY (customer_account_id) REFERENCES customer_accounts (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_orders_total CHECK (total_amount >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL,
    variant_id BIGINT UNSIGNED NULL,
    product_name VARCHAR(160) NOT NULL,
    size_label VARCHAR(40) NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    line_total DECIMAL(10, 2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_product (product_id),
    KEY idx_order_items_variant (variant_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_order_items_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_order_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_order_items_unit_price CHECK (unit_price >= 0),
    CONSTRAINT chk_order_items_line_total CHECK (line_total >= 0)
) ENGINE=InnoDB;

-- GCash and COD payments are manually verified; PayMongo payments use a signed webhook.
CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(40) NOT NULL DEFAULT 'GCash QR',
    checkout_session_id VARCHAR(120) NULL,
    payment_intent_id VARCHAR(120) NULL,
    payment_reference VARCHAR(120) NULL,
    checkout_url TEXT NULL,
    status ENUM('Pending', 'Paid', 'Failed', 'Cancelled') NOT NULL DEFAULT 'Pending',
    amount DECIMAL(10, 2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'PHP',
    paid_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_order (order_id),
    UNIQUE KEY uq_payments_checkout_session (checkout_session_id),
    KEY idx_payments_intent (payment_intent_id),
    KEY idx_payments_status_created (status, created_at),
    CONSTRAINT fk_payments_order
        FOREIGN KEY (order_id) REFERENCES orders (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_payments_amount CHECK (amount >= 0)
) ENGINE=InnoDB;

-- Seed administrator account with no usable password.
-- Generate a secure password hash and replace the placeholder before deployment.
INSERT INTO admins (name, email, password_hash)
VALUES (
    'Store Administrator',
    'admin@example.com',
    '*'
)
ON DUPLICATE KEY UPDATE email = VALUES(email);

INSERT INTO categories (id, name, slug, description) VALUES
    (1, 'T-Shirts', 't-shirts', 'Everyday tees and graphic shirts.'),
    (2, 'Shirts', 'shirts', 'Smart casual shirts for any occasion.'),
    (3, 'Bottoms', 'bottoms', 'Comfortable pants and shorts.'),
    (4, 'Outerwear', 'outerwear', 'Light layers and jackets.'),
    (5, 'Accessories', 'accessories', 'Finishing touches for your outfit.')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description);

INSERT INTO products (id, category_id, name, slug, description, price, image_path) VALUES
    (1, 1, 'Classic Cotton Tee', 'classic-cotton-tee', 'A soft, breathable cotton tee for daily wear.', 499.00, 'uploads/products/classic-cotton-tee.jpg'),
    (2, 1, 'Campus Graphic Tee', 'campus-graphic-tee', 'A relaxed-fit graphic tee inspired by campus life.', 599.00, 'uploads/products/campus-graphic-tee.jpg'),
    (3, 1, 'Essential Pocket Tee', 'essential-pocket-tee', 'A versatile crew-neck shirt with a chest pocket.', 549.00, 'uploads/products/essential-pocket-tee.jpg'),
    (4, 2, 'Oxford Button-Down', 'oxford-button-down', 'A crisp button-down shirt for smart casual outfits.', 899.00, 'uploads/products/oxford-button-down.jpg'),
    (5, 2, 'Linen Blend Shirt', 'linen-blend-shirt', 'A lightweight linen-blend shirt for warm days.', 999.00, 'uploads/products/linen-blend-shirt.jpg'),
    (6, 2, 'Everyday Plain T-Shirt', 'everyday-plaid-shirt', 'A comfortable plain T-shirt for everyday wear.', 849.00, 'uploads/products/everyday-plaid-shirt.jpg'),
    (7, 3, 'Straight-Fit Chinos', 'straight-fit-chinos', 'Classic straight-fit chinos with an easy everyday feel.', 1199.00, 'uploads/products/straight-fit-chinos.jpg'),
    (8, 3, 'Relaxed Denim Jeans', 'relaxed-denim-jeans', 'Relaxed denim jeans made for all-day comfort.', 1499.00, 'uploads/products/relaxed-denim-jeans.jpg'),
    (9, 3, 'Casual Cotton Shorts', 'casual-cotton-shorts', 'Lightweight cotton shorts with practical pockets.', 699.00, 'uploads/products/casual-cotton-shorts.jpg'),
    (10, 4, 'Lightweight Zip Hoodie', 'lightweight-zip-hoodie', 'A soft zip hoodie for cool mornings and evenings.', 1399.00, 'uploads/products/lightweight-zip-hoodie.jpg'),
    (11, 4, 'Everyday Denim Jacket', 'everyday-denim-jacket', 'A timeless denim layer with a comfortable fit.', 1899.00, 'uploads/products/everyday-denim-jacket.jpg'),
    (12, 4, 'Coach Jacket', 'coach-jacket', 'A simple snap-front jacket for changing weather.', 1599.00, 'uploads/products/coach-jacket.jpg'),
    (13, 5, 'Canvas Tote Bag', 'canvas-tote-bag', 'A reusable canvas tote for books and everyday essentials.', 399.00, 'uploads/products/canvas-tote-bag.jpg'),
    (14, 5, 'Classic Baseball Cap', 'classic-baseball-cap', 'An adjustable cap with a clean, classic shape.', 349.00, 'uploads/products/classic-baseball-cap.jpg'),
    (15, 5, 'Ribbed Crew Socks', 'ribbed-crew-socks', 'A soft ribbed cotton-blend crew sock pair.', 199.00, 'uploads/products/ribbed-crew-socks.jpg')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Create size variants for apparel and one-size variants for accessories.
INSERT INTO product_variants (product_id, size_label, stock_quantity)
SELECT p.id, sizes.size_label, 12
FROM products AS p
JOIN (
    SELECT 'XS' AS size_label
    UNION ALL SELECT 'S'
    UNION ALL SELECT 'M'
    UNION ALL SELECT 'L'
    UNION ALL SELECT 'XL'
) AS sizes
WHERE p.category_id <> 5
ON DUPLICATE KEY UPDATE product_id = VALUES(product_id);

INSERT INTO product_variants (product_id, size_label, stock_quantity)
SELECT p.id, 'One Size', 20
FROM products AS p
WHERE p.category_id = 5
ON DUPLICATE KEY UPDATE product_id = VALUES(product_id);
