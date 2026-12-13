-- Additive structure only. Back up the database before applying.
-- Inventory quantities are initialised separately after historical-size policy is chosen.
CREATE TABLE IF NOT EXISTS product_details (
  product_id INT NOT NULL PRIMARY KEY,
  style_name VARCHAR(80) NOT NULL DEFAULT 'Minimal',
  display_type VARCHAR(50) NOT NULL DEFAULT 'tee',
  audience VARCHAR(20) NOT NULL DEFAULT 'Women',
  primary_colour VARCHAR(50) NOT NULL DEFAULT 'Ink black',
  sizes_json TEXT NOT NULL,
  colours_json TEXT NOT NULL,
  image_path VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_details_product FOREIGN KEY (product_id) REFERENCES products(product_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_clearance (
  product_id INT NOT NULL PRIMARY KEY,
  discount_percent DECIMAL(5,2) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_clearance_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CHECK (discount_percent > 0 AND discount_percent < 100),
  CHECK (end_date >= start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventory_initializations (
  initialization_id INT PRIMARY KEY,
  initialized_at DATETIME NOT NULL,
  allocation_method VARCHAR(60) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS legacy_order_items (
  order_item_id INT PRIMARY KEY,
  CONSTRAINT fk_legacy_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(order_item_id)
) ENGINE=InnoDB;
