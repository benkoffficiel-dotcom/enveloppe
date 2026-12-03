-- Mes enveloppes : schéma initial
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  verified_at DATETIME NULL,
  report_email VARCHAR(190) NULL,
  report_day TINYINT NOT NULL DEFAULT 1,      -- 1 = lundi ... 7 = dimanche
  report_hour TINYINT NOT NULL DEFAULT 7,
  report_last_sent DATE NULL,
  usd_rate DECIMAL(15,4) NULL,                -- FC pour 1 USD, saisi par l'utilisateur
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  purpose VARCHAR(20) NOT NULL,               -- connexion, inscription, mot_de_passe
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, purpose),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE trusted_devices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pourcentages de répartition, avec date d'effet (le passé n'est jamais recalculé)
CREATE TABLE allocation_rates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  valid_from DATE NOT NULL,
  pct_benefice DECIMAL(5,2) NOT NULL,
  pct_remuneration DECIMAL(5,2) NOT NULL,
  pct_impots DECIMAL(5,2) NOT NULL,
  pct_fonctionnement DECIMAL(5,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (user_id, valid_from),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Où se trouve l'argent : caisse, banque, Mobile Money...
CREATE TABLE accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'caisse', -- caisse, banque, mobile_money, autre
  currency CHAR(3) NOT NULL DEFAULT 'FC',
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'FC',     -- devise par défaut des saisies
  color VARCHAR(7) NOT NULL DEFAULT '#4f46e5',
  default_account_id INT UNSIGNED NULL,
  connector_url VARCHAR(500) NULL,
  connector_key VARCHAR(255) NULL,
  connector_skip_sundays TINYINT(1) NOT NULL DEFAULT 1,
  connector_since DATE NULL,                  -- date de début du premier import
  connector_last_run DATETIME NULL,
  connector_last_ok DATE NULL,
  connector_last_status VARCHAR(500) NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  envelope VARCHAR(20) NOT NULL,
  name VARCHAR(120) NOT NULL,
  UNIQUE KEY (user_id, envelope, name),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bénéficiaires de la rémunération (moi, associés...)
CREATE TABLE beneficiaries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Entrées d'argent (chiffre d'affaires)
CREATE TABLE entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  activity_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NULL,
  op_date DATE NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  note VARCHAR(500) NULL,
  source VARCHAR(20) NOT NULL DEFAULT 'manuel', -- manuel, connecteur
  source_ref VARCHAR(190) NULL,
  rate_id INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_source (activity_id, source_ref),
  INDEX (user_id, op_date),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (activity_id) REFERENCES activities(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dépenses (et retraits exceptionnels du Bénéfice, kind = retrait_benefice)
CREATE TABLE expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  activity_id INT UNSIGNED NOT NULL,
  envelope VARCHAR(20) NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'depense',
  category_id INT UNSIGNED NULL,
  beneficiary_id INT UNSIGNED NULL,
  account_id INT UNSIGNED NULL,
  op_date DATE NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  note VARCHAR(500) NULL,
  reason VARCHAR(500) NULL,
  receipt_path VARCHAR(255) NULL,
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, op_date),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (activity_id) REFERENCES activities(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Transferts entre enveloppes (raison obligatoire)
CREATE TABLE transfers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  from_activity_id INT UNSIGNED NOT NULL,
  from_envelope VARCHAR(20) NOT NULL,
  to_activity_id INT UNSIGNED NOT NULL,
  to_envelope VARCHAR(20) NOT NULL,
  op_date DATE NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  reason VARCHAR(500) NOT NULL,
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mouvements d'argent entre comptes (caisse -> banque, retrait Mobile Money...)
CREATE TABLE account_moves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  from_account_id INT UNSIGNED NOT NULL,
  to_account_id INT UNSIGNED NOT NULL,
  op_date DATE NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  amount_to DECIMAL(15,2) NOT NULL,           -- différent si conversion FC <-> USD
  note VARCHAR(500) NULL,
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Grand livre des enveloppes : régénéré pour chaque opération
CREATE TABLE movements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  activity_id INT UNSIGNED NOT NULL,
  envelope VARCHAR(20) NOT NULL,
  currency CHAR(3) NOT NULL,
  op_date DATE NOT NULL,
  amount DECIMAL(15,2) NOT NULL,              -- positif = entrée, négatif = sortie
  kind VARCHAR(20) NOT NULL,                  -- entree, depense, retrait_benefice, transfert
  ref_type VARCHAR(20) NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  INDEX (user_id, op_date),
  INDEX (ref_type, ref_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des corrections : ancienne et nouvelle valeur
CREATE TABLE corrections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  ref_type VARCHAR(20) NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  action VARCHAR(20) NOT NULL,                -- modification, annulation, import_maj
  reason VARCHAR(500) NOT NULL,
  old_json TEXT NULL,
  new_json TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alertes enregistrées (retrait du bénéfice, échec d'import...)
CREATE TABLE alerts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  level VARCHAR(10) NOT NULL DEFAULT 'warn',
  message VARCHAR(500) NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE import_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ok TINYINT(1) NOT NULL,
  n_new INT NOT NULL DEFAULT 0,
  n_updated INT NOT NULL DEFAULT 0,
  n_skipped INT NOT NULL DEFAULT 0,
  message VARCHAR(500) NULL,
  FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
