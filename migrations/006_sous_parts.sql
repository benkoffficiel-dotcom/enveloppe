-- Une ligne peut être un pourcentage de la part d'une autre ligne (ex. dîme : 10 % de la part du propriétaire)
ALTER TABLE beneficiaries ADD COLUMN parent_id INT UNSIGNED NULL
