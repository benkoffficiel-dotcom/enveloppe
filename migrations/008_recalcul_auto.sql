-- Les pourcentages valent désormais pour tout, passé compris : on garde seulement les plus récents de chaque compte
DELETE r FROM allocation_rates r JOIN allocation_rates n ON n.user_id = r.user_id AND (n.valid_from > r.valid_from OR (n.valid_from = r.valid_from AND n.id > r.id));
UPDATE allocation_rates SET valid_from = '2000-01-01';
-- Chaque compte recalcule une fois toutes ses entrées avec ces pourcentages (à la prochaine visite ou au prochain passage du cron)
ALTER TABLE users ADD COLUMN recalc_needed TINYINT(1) NOT NULL DEFAULT 1
