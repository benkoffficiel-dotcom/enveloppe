-- Prénom, nom et rôle des personnes payées (le champ name reste le nom affiché)
ALTER TABLE beneficiaries ADD COLUMN first_name VARCHAR(60) NULL, ADD COLUMN last_name VARCHAR(80) NULL, ADD COLUMN role VARCHAR(80) NULL, ADD COLUMN is_person TINYINT(1) NOT NULL DEFAULT 1
;
-- Lignes déjà créées hors Rémunération : considérées comme des dépenses (modifiable)
UPDATE beneficiaries SET is_person = 0 WHERE envelope <> 'remuneration'
