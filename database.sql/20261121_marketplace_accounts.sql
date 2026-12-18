CREATE TABLE IF NOT EXISTS shop_migrations (name VARCHAR(100) PRIMARY KEY);
UPDATE users u SET role='seller'
WHERE role='customer' AND EXISTS (SELECT 1 FROM resale_listings l WHERE l.seller_id=u.id)
AND NOT EXISTS (SELECT 1 FROM shop_migrations WHERE name='marketplace_seller_roles_v1');
INSERT IGNORE INTO shop_migrations VALUES ('marketplace_seller_roles_v1');

ALTER TABLE chat_conversations
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS guest_name VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS guest_phone VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS guest_email VARCHAR(100) NULL;
ALTER TABLE support_requests ADD COLUMN IF NOT EXISTS chat_conversation_id INT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS marketplace_threads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    buyer_id INT NOT NULL,
    seller_id INT NOT NULL,
    buyer_hidden TINYINT(1) NOT NULL DEFAULT 0,
    seller_hidden TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY market_participants (listing_id,buyer_id),
    FOREIGN KEY (listing_id) REFERENCES resale_listings(id),
    FOREIGN KEY (buyer_id) REFERENCES users(id),
    FOREIGN KEY (seller_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS marketplace_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    thread_id INT UNSIGNED NOT NULL,
    sender_id INT NOT NULL,
    body TEXT NOT NULL,
    client_key CHAR(32) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY market_message_key (thread_id,client_key),
    FOREIGN KEY (thread_id) REFERENCES marketplace_threads(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS seller_bank_accounts (
    user_id INT PRIMARY KEY,
    bank_name VARCHAR(100) NOT NULL,
    account_number VARCHAR(34) NOT NULL,
    account_holder VARCHAR(100) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS seller_payout_requests (
    sale_id INT PRIMARY KEY,
    seller_id INT NOT NULL,
    bank_name VARCHAR(100) NOT NULL,
    account_number VARCHAR(34) NOT NULL,
    account_holder VARCHAR(100) NOT NULL,
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sale_id) REFERENCES resale_sales(id),
    FOREIGN KEY (seller_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
