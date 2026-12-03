-- Engagements : part ou montant mensuel prévu pour une personne ou une charge, dans une enveloppe
ALTER TABLE beneficiaries
  ADD COLUMN share_mode VARCHAR(12) NOT NULL DEFAULT 'aucune',
  ADD COLUMN share_value DECIMAL(15,2) NULL,
  ADD COLUMN share_currency CHAR(3) NOT NULL DEFAULT 'FC',
  ADD COLUMN activity_id INT UNSIGNED NULL,
  ADD COLUMN share_since DATE NULL,
  ADD COLUMN envelope VARCHAR(20) NOT NULL DEFAULT 'remuneration',
  ADD COLUMN account_id INT UNSIGNED NULL
