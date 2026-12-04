-- Import de catalogue : adresse de l'image à récupérer (téléchargée par lots puis effacée)
SET NAMES utf8mb4;
ALTER TABLE products ADD COLUMN image_source_url VARCHAR(500) NULL AFTER image;
