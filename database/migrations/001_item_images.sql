-- Migration 001 (Session 3): photos for catalog items.
-- Optional: the catalog works without it (it falls back to uploads/items/<item_code>.jpg|png|webp,
-- then to a placeholder). Safe to run more than once.
-- file_path is relative to the project root and must start with uploads/ (for example
-- uploads/items/TER-CS-POLO.jpg). The first image by sort_order is the catalog card photo.
USE wmsu_garment_shop;

CREATE TABLE IF NOT EXISTS item_images (
  image_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id     INT UNSIGNED NOT NULL,
  file_path   VARCHAR(255) NOT NULL,
  alt_text    VARCHAR(150) NULL,
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (image_id),
  KEY idx_item_images_item (item_id, sort_order),
  CONSTRAINT fk_item_images_item FOREIGN KEY (item_id) REFERENCES items (item_id) ON DELETE CASCADE
) ENGINE=InnoDB;
