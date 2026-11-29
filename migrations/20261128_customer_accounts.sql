CREATE TABLE customer_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_accounts_email (email)
) ENGINE=InnoDB;

ALTER TABLE orders
    ADD COLUMN customer_account_id BIGINT UNSIGNED NULL AFTER customer_email,
    ADD KEY idx_orders_customer_account_created (customer_account_id, created_at),
    ADD CONSTRAINT fk_orders_customer_account
        FOREIGN KEY (customer_account_id) REFERENCES customer_accounts (id)
        ON UPDATE CASCADE ON DELETE SET NULL;