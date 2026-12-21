-- Änderungswunsch 14: eigenes Bild pro Kategorie (statt Symbol)
ALTER TABLE categories ADD COLUMN image_id INT UNSIGNED NULL AFTER icon,
  ADD CONSTRAINT fk_categories_image FOREIGN KEY (image_id) REFERENCES media(id);
