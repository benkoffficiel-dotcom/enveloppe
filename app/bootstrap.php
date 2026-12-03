<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Kinshasa');
mb_internal_encoding('UTF-8');

define('ROOT', dirname(__DIR__));
define('STORAGE', ROOT . '/storage');

/** Cherche le fichier de configuration hors du dépôt. */
function load_config(): array
{
    $candidates = [];
    if ($env = getenv('ENVELOPPES_CONFIG')) {
        $candidates[] = $env;
    }
    $dir = ROOT;
    for ($i = 0; $i < 4; $i++) {
        $dir = dirname($dir);
        $candidates[] = $dir . '/enveloppes-config.php';
    }
    $candidates[] = ROOT . '/config.php';
    foreach ($candidates as $file) {
        if (is_file($file)) {
            return require $file;
        }
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Configuration introuvable : ouvrez le site une première fois pour l'installer.\n");
        exit(1);
    }
    require __DIR__ . '/installer.php';
    exit;
}

foreach (['logs', 'receipts', 'sessions'] as $dir) {
    if (!is_dir(STORAGE . '/' . $dir)) {
        @mkdir(STORAGE . '/' . $dir, 0775, true);
    }
}

$GLOBALS['config'] = load_config();
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

if (config('debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', STORAGE . '/logs/php-errors.log');
}

require __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/ledger.php';
require __DIR__ . '/stats.php';
require __DIR__ . '/connector.php';
require __DIR__ . '/report.php';
require __DIR__ . '/export.php';
require __DIR__ . '/chart.php';
require __DIR__ . '/forms.php';
require __DIR__ . '/shares.php';
require __DIR__ . '/advisor.php';
require __DIR__ . '/layout.php';

migrate();
