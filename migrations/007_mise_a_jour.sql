-- Numéro de version des données : augmente à chaque modification, pour rafraîchir les écrans ouverts
ALTER TABLE users ADD COLUMN data_rev INT UNSIGNED NOT NULL DEFAULT 0
