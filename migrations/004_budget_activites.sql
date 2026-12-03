-- Une ligne de budget peut porter sur plusieurs activités (ex. une moto, ou les deux)
ALTER TABLE beneficiaries ADD COLUMN activity_ids VARCHAR(255) NULL;
UPDATE beneficiaries SET activity_ids = CAST(activity_id AS CHAR) WHERE activity_id IS NOT NULL
;
-- Montant fixe : pour l'ensemble des activités cochées (0) ou pour chacune, additionné (1)
ALTER TABLE beneficiaries ADD COLUMN per_activity TINYINT(1) NOT NULL DEFAULT 0
