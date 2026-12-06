CREATE DATABASE IF NOT EXISTS agriharvest_analytics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE agriharvest_analytics;

CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','user') NOT NULL DEFAULT 'user',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 name VARCHAR(150) NOT NULL,
 category VARCHAR(100) NOT NULL,
 description TEXT NULL,
 unit VARCHAR(40) NOT NULL DEFAULT 'kg',
 quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
 price DECIMAL(12,2) NOT NULL DEFAULT 0,
 location VARCHAR(150) NOT NULL DEFAULT '',
 status ENUM('Available','Limited','Unavailable') NOT NULL DEFAULT 'Available',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_products_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_products_name(name), INDEX idx_products_category(category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS market_prices (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_name VARCHAR(150) NOT NULL,
 market_name VARCHAR(150) NOT NULL DEFAULT 'Local Market',
 location VARCHAR(150) NOT NULL DEFAULT '',
 price DECIMAL(12,2) NOT NULL,
 unit VARCHAR(40) NOT NULL DEFAULT 'kg',
 recorded_on DATE NOT NULL,
 notes VARCHAR(255) NULL,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_prices_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_price_date(recorded_on), INDEX idx_price_product(product_name)
) ENGINE=InnoDB;

-- One conversation per (product, buyer). Both the buyer and the seller can reply.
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

INSERT INTO products (name,category,description,unit,quantity,price,location,status) VALUES
('Rice','Grains','Locally harvested rice.','kg',250,52.00,'Davao Oriental','Available'),
('Corn','Grains','Fresh yellow corn.','kg',180,35.00,'Davao Oriental','Available'),
('Coconut','Coconut','Mature coconuts for local buyers.','piece',500,18.00,'Davao Oriental','Available'),
('Banana','Fruits','Fresh locally grown bananas.','kg',120,48.00,'Davao Oriental','Available'),
('Tomato','Vegetables','Fresh market tomatoes.','kg',75,65.00,'Davao Oriental','Limited'),
('Cassava','Root Crops','Fresh cassava root crops.','kg',140,30.00,'Davao Oriental','Available');

INSERT INTO market_prices (product_name,market_name,location,price,unit,recorded_on,notes) VALUES
('Rice','Mati Public Market','Mati, Davao Oriental',52.00,'kg',DATE_SUB(CURDATE(),INTERVAL 6 DAY),'Sample/demo data'),
('Rice','Mati Public Market','Mati, Davao Oriental',51.00,'kg',DATE_SUB(CURDATE(),INTERVAL 5 DAY),'Sample/demo data'),
('Rice','Mati Public Market','Mati, Davao Oriental',53.00,'kg',DATE_SUB(CURDATE(),INTERVAL 4 DAY),'Sample/demo data'),
('Rice','Mati Public Market','Mati, Davao Oriental',52.50,'kg',DATE_SUB(CURDATE(),INTERVAL 3 DAY),'Sample/demo data'),
('Rice','Mati Public Market','Mati, Davao Oriental',54.00,'kg',DATE_SUB(CURDATE(),INTERVAL 2 DAY),'Sample/demo data'),
('Rice','Mati Public Market','Mati, Davao Oriental',52.00,'kg',DATE_SUB(CURDATE(),INTERVAL 1 DAY),'Sample/demo data'),
('Corn','Mati Public Market','Mati, Davao Oriental',34.00,'kg',DATE_SUB(CURDATE(),INTERVAL 4 DAY),'Sample/demo data'),
('Corn','Mati Public Market','Mati, Davao Oriental',35.00,'kg',DATE_SUB(CURDATE(),INTERVAL 2 DAY),'Sample/demo data'),
('Corn','Mati Public Market','Mati, Davao Oriental',36.00,'kg',CURDATE(),'Sample/demo data'),
('Coconut','Mati Public Market','Mati, Davao Oriental',17.00,'piece',DATE_SUB(CURDATE(),INTERVAL 3 DAY),'Sample/demo data'),
('Coconut','Mati Public Market','Mati, Davao Oriental',18.00,'piece',CURDATE(),'Sample/demo data');
