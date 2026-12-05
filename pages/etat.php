<?php
// Petit point d'état interrogé par l'app : version des données et du code, pour se mettre à jour toute seule.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['rev' => data_rev($uid), 'ver' => app_version()]);
exit;
