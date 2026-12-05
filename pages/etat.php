<?php
// Petit point d'état interrogé par l'app : version des données et du code, pour se mettre à jour toute seule.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Suivi Motos & autres connecteurs : import en direct (au plus une fois par minute).
try {
    sync_connectors($uid);
} catch (Throwable $e) {
    // L'état doit toujours répondre.
}
echo json_encode(['rev' => data_rev($uid), 'ver' => app_version()]);
exit;
