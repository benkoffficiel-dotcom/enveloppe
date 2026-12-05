<?php
// Tâche planifiée : à lancer toutes les 15 minutes depuis hPanel (Avancé > Tâches Cron).
// Commande : /usr/bin/php /home/<utilisateur>/domains/mumbongo.com/public_html/enveloppes/cron/run.php
// Option : « --force » relance tous les imports immédiatement.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$log = run_scheduled(in_array('--force', $argv, true));
$out = $log ? implode("\n", $log) : 'Rien à faire.';
log_line('cron.log', $out);
echo $out, "\n";
