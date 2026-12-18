ALTER TABLE users ADD COLUMN IF NOT EXISTS birth_date DATE NULL;
ALTER TABLE vouchers
    ADD COLUMN IF NOT EXISTS campaign_type ENUM('standard','event','birthday') NOT NULL DEFAULT 'standard',
    ADD COLUMN IF NOT EXISTS campaign_name VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS starts_at DATETIME NULL;
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS carrier VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS tracking_number VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS revenue_at DATETIME NULL;
CREATE INDEX IF NOT EXISTS orders_revenue_at ON orders(revenue_at);

CREATE TABLE IF NOT EXISTS support_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    order_id INT NULL,
    request_token CHAR(32) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(10) NOT NULL,
    email VARCHAR(100) NULL,
    message TEXT NOT NULL,
    reply TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at DATETIME NULL,
    INDEX support_owner (user_id, id),
    INDEX support_pending (answered_at, id),
    CONSTRAINT support_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT support_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS resale_listings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    product_id INT NULL UNIQUE,
    category_id INT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    price INT UNSIGNED NOT NULL,
    image VARCHAR(255) NOT NULL,
    state ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    review_note VARCHAR(500) NULL,
    commission_percent DECIMAL(5,2) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX resale_seller (seller_id, id),
    CONSTRAINT resale_seller_fk FOREIGN KEY (seller_id) REFERENCES users(id),
    CONSTRAINT resale_product_fk FOREIGN KEY (product_id) REFERENCES products(id),
    CONSTRAINT resale_category_fk FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE resale_listings ADD COLUMN IF NOT EXISTS max_commission_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00;

CREATE TABLE IF NOT EXISTS resale_sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    order_id INT NOT NULL,
    net_amount DECIMAL(12,2) NOT NULL,
    commission_amount DECIMAL(12,2) NOT NULL,
    seller_amount DECIMAL(12,2) NOT NULL,
    paid_out_at DATETIME NULL,
    payout_reference VARCHAR(100) NULL,
    UNIQUE (listing_id, order_id),
    INDEX resale_order (order_id),
    CONSTRAINT resale_sale_listing_fk FOREIGN KEY (listing_id) REFERENCES resale_listings(id),
    CONSTRAINT resale_sale_order_fk FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
