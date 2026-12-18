CREATE TABLE IF NOT EXISTS chat_conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL UNIQUE,
    guest_key CHAR(64) NULL UNIQUE,
    state ENUM('bot','waiting','staff') NOT NULL DEFAULT 'bot',
    bot_turn_id INT UNSIGNED NULL,
    bot_started_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX chat_queue (state, updated_at, id),
    CONSTRAINT chat_customer_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender ENUM('customer','bot','staff','system') NOT NULL,
    body TEXT NOT NULL,
    products TEXT NULL,
    ai_context TINYINT(1) NOT NULL DEFAULT 0,
    client_key CHAR(32) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY chat_client_message (conversation_id, client_key),
    INDEX chat_timeline (conversation_id, id),
    CONSTRAINT chat_conversation_fk FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE chat_conversations ADD COLUMN IF NOT EXISTS timeline_version INT UNSIGNED NOT NULL DEFAULT 1;
