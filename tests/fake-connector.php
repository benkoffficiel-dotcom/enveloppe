<?php
// Faux connecteur pour les tests locaux : php -S 127.0.0.1:8098 tests/fake-connector.php
header('Content-Type: application/json');
if (($_SERVER['HTTP_X_CLE'] ?? '') !== 'secret-test') { http_response_code(401); echo '{"erreur":"clé"}'; exit; }
$variant = is_file(__DIR__ . '/tmp/variant') ? trim(file_get_contents(__DIR__ . '/tmp/variant')) : 'a';
$lines = [
  ['id' => 'motos-2026-11-28', 'date' => '2026-11-28', 'montant' => 150000, 'libelle' => 'Versements du jour (12 motos)'],
  ['id' => 'motos-2026-11-29', 'date' => '2026-11-29', 'montant' => 90000, 'libelle' => 'Dimanche entretien'],
  ['id' => 'motos-2026-11-30', 'date' => '2026-11-30', 'montant' => $variant === 'b' ? 130000 : 120000, 'libelle' => 'Versements du jour (10 motos)'],
];
echo json_encode(['activite' => 'Suivi Motos', 'devise' => 'FC', 'depuis' => $_GET['depuis'] ?? null, 'lignes' => $lines]);
