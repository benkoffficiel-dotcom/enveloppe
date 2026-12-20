<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$page = preg_replace('/[^a-z_-]/', '', (string) ($_GET['p'] ?? ''));

// Tâche planifiée par URL (si la tâche cron PHP n'est pas possible) : ?p=cron&cle=...
if ($page === 'cron') {
    $secret = (string) config('cron_secret', '');
    if ($secret === '' || !hash_equals($secret, (string) ($_GET['cle'] ?? ''))) {
        http_response_code(403);
        exit('Accès refusé');
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo implode("\n", run_scheduled()) ?: 'Rien à faire.';
    exit;
}

start_session();

$public = ['connexion', 'inscription', 'code', 'mot-de-passe', 'hors-ligne'];
if ($page === '') {
    $page = current_user() ? 'accueil' : 'connexion';
}
$file = __DIR__ . '/pages/' . $page . '.php';
if (!is_file($file)) {
    http_response_code(404);
    $page = 'introuvable';
    $file = __DIR__ . '/pages/introuvable.php';
}
if (!in_array($page, $public, true) && $page !== 'introuvable') {
    $user = require_user();
    $uid = (int) $user['id'];
    recalc_if_needed($uid, $user);
}
if (is_post()) {
    check_csrf();
    if (isset($uid)) {
        // Après l'enregistrement (même si la page redirige), les autres écrans ouverts se mettent à jour.
        register_shutdown_function(fn() => bump_data_rev($uid));
    }
}

ob_start();
$title = 'Mes enveloppes';
$nav = '';
$back = null;
require $file;
$body = (string) ob_get_clean();
render_page($title, $body, ['nav' => $nav, 'back' => $back, 'page' => $page]);
