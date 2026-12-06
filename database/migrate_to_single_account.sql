-- =====================================================================
-- AgriHarvest Analytics - upgrade an EXISTING database
-- Run this in phpMyAdmin (Import tab, or paste in the SQL tab) ONCE.
-- It is safe to run again; it will not duplicate your messages.
--
--  1. Merges the old farmer/buyer/user roles into one "user" account
--  2. Creates the new conversations + messages tables
--  3. Copies old inquiries into the new messages (buyer message and
--     the seller's reply) and keeps the old table as inquiries_old_backup
-- =====================================================================
USE agriharvest_analytics;

-- 1. ONE ACCOUNT TYPE ---------------------------------------------------
ALTER TABLE users MODIFY role ENUM('admin','farmer','buyer','user') NOT NULL DEFAULT 'user';
UPDATE users SET role = 'user' WHERE role IN ('farmer','buyer','');
ALTER TABLE users MODIFY role ENUM('admin','user') NOT NULL DEFAULT 'user';

-- 2. NEW MESSAGING TABLES -----------------------------------------------
CREATE TABLE IF NOT EXISTS conversations (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id INT UNSIGNED NULL,
 product_name VARCHAR(150) NOT NULL DEFAULT '',
 buyer_id INT UNSIGNED NOT NULL,
 seller_id INT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_conv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
 CONSTRAINT fk_conv_buyer FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_conv_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
 UNIQUE KEY uq_conv_product_buyer (product_id, buyer_id),
 INDEX idx_conv_buyer(buyer_id), INDEX idx_conv_seller(seller_id), INDEX idx_conv_updated(updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS messages (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 conversation_id INT UNSIGNED NOT NULL,
 sender_id INT UNSIGNED NOT NULL,
 body TEXT NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
 CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_msg_conv(conversation_id), INDEX idx_msg_unread(conversation_id, is_read, sender_id)
) ENGINE=InnoDB;

-- 3. COPY OLD INQUIRIES (only if the old table still exists) -------------
SET @has_inq := (SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'inquiries');

SET @sql := IF(@has_inq > 0,
 'INSERT IGNORE INTO conversations (product_id, product_name, buyer_id, seller_id, created_at, updated_at)
  SELECT i.product_id, p.name, i.buyer_id, p.user_id, MIN(i.created_at), MAX(i.updated_at)
  FROM inquiries i
  JOIN products p ON p.id = i.product_id
  WHERE i.buyer_id IS NOT NULL AND p.user_id IS NOT NULL AND p.user_id <> i.buyer_id
  GROUP BY i.product_id, i.buyer_id, p.name, p.user_id',
 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_inq > 0,
 'INSERT INTO messages (conversation_id, sender_id, body, is_read, created_at)
  SELECT c.id, i.buyer_id, i.message, 1, i.created_at
  FROM inquiries i
  JOIN conversations c ON c.product_id = i.product_id AND c.buyer_id = i.buyer_id',
 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_inq > 0,
 'INSERT INTO messages (conversation_id, sender_id, body, is_read, created_at)
  SELECT c.id, c.seller_id, i.admin_reply, 1, i.updated_at
  FROM inquiries i
  JOIN conversations c ON c.product_id = i.product_id AND c.buyer_id = i.buyer_id
  WHERE i.admin_reply IS NOT NULL AND i.admin_reply <> ''''',
 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_inq > 0, 'RENAME TABLE inquiries TO inquiries_old_backup', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
