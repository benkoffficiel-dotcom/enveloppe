<?php
/**
 * Installation guidée : affichée seulement tant qu'aucun fichier de configuration n'existe.
 * Elle vérifie la connexion à la base, puis écrit enveloppes-config.php HORS du dossier public.
 */
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

// Dossier cible : de préférence au-dessus de public_html (non accessible depuis le web).
$targets = [dirname(ROOT, 2), dirname(ROOT)];
$target = null;
foreach ($targets as $dir) {
    if (is_dir($dir) && is_writable($dir)) {
        $target = $dir . '/enveloppes-config.php';
        break;
    }
}
$prefix = preg_match('#^/home/(u\d+)/#', ROOT, $m) ? $m[1] . '_' : '';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$v = [
    'db_name' => $_POST['db_name'] ?? $prefix . 'enveloppes',
    'db_user' => $_POST['db_user'] ?? $prefix . 'enveloppes',
    'db_host' => $_POST['db_host'] ?? 'localhost',
    'mail_driver' => $_POST['mail_driver'] ?? 'mail',
    'mail_from' => $_POST['mail_from'] ?? 'noreply@' . preg_replace('/^[^.]+\.(?=[^.]+\.[^.]+$)/', '', $host),
    'mail_user' => $_POST['mail_user'] ?? '',
];
$error = null;
$done = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!$target) {
            throw new RuntimeException("Le serveur n'autorise pas l'écriture du fichier de configuration. Créez-le à la main (docs/INSTALLATION.md).");
        }
        $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $v['db_host'], $v['db_name']), $v['db_user'], (string) ($_POST['db_pass'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        $pdo->query('SELECT 1');
        $config = [
            'app_url' => ($https ? 'https://' : 'http://') . $host,
            'db' => ['host' => $v['db_host'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => (string) $_POST['db_pass']],
            'mail' => [
                'driver' => $v['mail_driver'] === 'smtp' ? 'smtp' : 'mail',
                'host' => 'smtp.hostinger.com',
                'port' => 465,
                'user' => $v['mail_user'] ?: $v['mail_from'],
                'pass' => (string) ($_POST['mail_pass'] ?? ''),
                'from' => $v['mail_from'],
                'from_name' => 'Mes enveloppes',
            ],
            'cron_secret' => bin2hex(random_bytes(24)),
            'allow_signup' => true,
            'debug' => false,
        ];
        $php = "<?php\n// Configuration secrète de Mes enveloppes (créée par l'installation guidée le " . date('d/m/Y H:i') . ").\nreturn " . var_export($config, true) . ";\n";
        if (file_put_contents($target, $php, LOCK_EX) === false) {
            throw new RuntimeException("Impossible d'écrire $target.");
        }
        @chmod($target, 0600);
        $done = true;
    } catch (PDOException $e) {
        $error = 'Connexion à la base impossible : vérifiez le nom, l\'utilisateur et le mot de passe.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installation · Mes enveloppes</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body class="guest"><main class="auth">
<div class="auth-logo"><span class="tile"><?= icon('wallet') ?></span><div><h1>Mes enveloppes</h1><p>Installation (une seule fois)</p></div></div>
<div class="card">
<?php if ($done): ?>
  <h2>C'est prêt !</h2>
  <p>La configuration est enregistrée en lieu sûr. Créez maintenant votre espace.</p>
  <a class="btn btn-primary btn-block" href="./?p=inscription">Créer mon espace</a>
<?php else: ?>
  <h2>Connexion à la base</h2>
  <?php if ($error): ?><div class="flash flash-err"><span><?= $h($error) ?></span></div><?php endif; ?>
  <form method="post">
    <label class="field"><span>Nom de la base</span><input name="db_name" value="<?= $h($v['db_name']) ?>" required></label>
    <label class="field"><span>Utilisateur</span><input name="db_user" value="<?= $h($v['db_user']) ?>" required></label>
    <label class="field"><span>Mot de passe de la base (défini dans hPanel)</span><input type="password" name="db_pass" required autocomplete="off"></label>
    <input type="hidden" name="db_host" value="<?= $h($v['db_host']) ?>">
    <label class="field"><span>Envoi des e-mails</span><select name="mail_driver">
      <option value="mail" <?= $v['mail_driver'] !== 'smtp' ? 'selected' : '' ?>>Par le serveur (simple)</option>
      <option value="smtp" <?= $v['mail_driver'] === 'smtp' ? 'selected' : '' ?>>Par une boîte e-mail Hostinger (SMTP, plus fiable)</option>
    </select></label>
    <label class="field"><span>Adresse d'envoi</span><input type="email" name="mail_from" value="<?= $h($v['mail_from']) ?>" required></label>
    <label class="field"><span>Mot de passe de la boîte (seulement pour SMTP)</span><input type="password" name="mail_pass" autocomplete="off"></label>
    <button class="btn btn-primary btn-block">Vérifier et installer</button>
  </form>
<?php endif; ?>
</div>
</main></body></html>
