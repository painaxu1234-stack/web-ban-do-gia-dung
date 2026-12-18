ALTER TABLE marketplace_threads
    ADD COLUMN IF NOT EXISTS buyer_read_id INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS seller_read_id INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS chat_message_reads (
    message_id INT UNSIGNED NOT NULL,
    reader_key VARCHAR(70) NOT NULL,
    read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id,reader_key),
    INDEX chat_reader (reader_key,message_id),
    FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Start notifications at installation, preserving subsequent unread messages on reruns.
UPDATE marketplace_threads t SET
    buyer_read_id=(SELECT COALESCE(MAX(m.id),0) FROM marketplace_messages m WHERE m.thread_id=t.id),
    seller_read_id=(SELECT COALESCE(MAX(m.id),0) FROM marketplace_messages m WHERE m.thread_id=t.id)
WHERE NOT EXISTS (SELECT 1 FROM shop_migrations WHERE name='message_notifications_v1');
INSERT IGNORE INTO chat_message_reads(message_id,reader_key)
SELECT m.id,CONCAT('u:',c.user_id) FROM chat_messages m JOIN chat_conversations c ON c.id=m.conversation_id
WHERE c.user_id IS NOT NULL AND m.sender='staff'
AND NOT EXISTS (SELECT 1 FROM shop_migrations WHERE name='message_notifications_v1');
INSERT IGNORE INTO chat_message_reads(message_id,reader_key)
SELECT m.id,CONCAT('g:',c.guest_key) FROM chat_messages m JOIN chat_conversations c ON c.id=m.conversation_id
WHERE c.user_id IS NULL AND c.guest_key IS NOT NULL AND m.sender='staff'
AND NOT EXISTS (SELECT 1 FROM shop_migrations WHERE name='message_notifications_v1');
INSERT IGNORE INTO chat_message_reads(message_id,reader_key)
SELECT m.id,CONCAT('u:',u.id) FROM chat_messages m CROSS JOIN users u
WHERE u.role='admin' AND m.sender='customer'
AND NOT EXISTS (SELECT 1 FROM shop_migrations WHERE name='message_notifications_v1');
INSERT IGNORE INTO shop_migrations VALUES ('message_notifications_v1');
