<?php
declare(strict_types=1);

const ENVELOPES = [
    'benefice' => ['label' => 'Bénéfice', 'icon' => 'piggy', 'color' => '#10b981', 'pct' => 10,
        'hint' => "On n'y touche jamais : seuls des dépôts."],
    'remuneration' => ['label' => 'Rémunération', 'icon' => 'wallet', 'color' => '#6366f1', 'pct' => 50,
        'hint' => 'Ce que vous vous versez (et vos associés), dépenses personnelles.'],
    'impots' => ['label' => 'Impôts et charges', 'icon' => 'landmark', 'color' => '#f59e0b', 'pct' => 18,
        'hint' => "Cet argent n'est pas à vous : taxes, vignettes, frais bancaires et Mobile Money..."],
    'fonctionnement' => ['label' => 'Fonctionnement', 'icon' => 'gear', 'color' => '#0ea5e9', 'pct' => 22,
        'hint' => 'Tout ce qui fait tourner : carburant, réparations, salaires des gestionnaires...'],
];

const DEFAULT_CATEGORIES = [
    'remuneration' => ['Salaire personnel', 'Part associé', 'Dépenses personnelles'],
    'impots' => ['Taxes', 'Vignettes', 'Impôts', 'Cotisations', 'Frais bancaires', 'Frais Mobile Money', 'Amendes officielles'],
    'fonctionnement' => ['Carburant', 'Réparations', 'Contrôle technique', 'Assurance', 'Salaires gestionnaires', 'Primes gestionnaires',
        'Crédit téléphone', 'Hébergement', 'Logiciels', 'Locaux'],
];

const CURRENCIES = ['FC' => 'Franc congolais', 'USD' => 'Dollar américain'];

const ACCOUNT_TYPES = [
    'caisse' => ['label' => 'Caisse', 'icon' => 'cash'],
    'banque' => ['label' => 'Banque', 'icon' => 'bank'],
    'mobile_money' => ['label' => 'Mobile Money', 'icon' => 'phone'],
    'autre' => ['label' => 'Autre', 'icon' => 'box'],
];

const MONTHS_FR = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const DAYS_FR = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function env_label(string $code): string
{
    return ENVELOPES[$code]['label'] ?? $code;
}

/** 150000 -> « 150 000 FC », 12.5 -> « 12,50 $ » */
function money(float|string|null $amount, string $currency = 'FC', bool $sign = false): string
{
    $amount = (float) $amount;
    $decimals = $currency === 'USD' ? 2 : 0;
    $txt = number_format(abs($amount), $decimals, ',', "\u{202F}");
    $prefix = $amount < 0 ? '−' : ($sign && $amount > 0 ? '+' : '');
    return $prefix . $txt . "\u{00A0}" . ($currency === 'USD' ? '$' : 'FC');
}

function parse_amount(mixed $raw): float
{
    $s = str_replace(["\u{202F}", "\u{00A0}", ' ', 'FC', '$'], '', trim((string) $raw));
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
        $s = str_replace('.', '', $s);
    }
    $s = str_replace(',', '.', $s);
    return is_numeric($s) ? round((float) $s, 2) : 0.0;
}

function date_fr(?string $date, bool $long = false): string
{
    if (!$date) {
        return '';
    }
    $t = strtotime($date);
    if ($long) {
        return DAYS_FR[(int) date('N', $t)] . ' ' . (int) date('j', $t) . ' ' . MONTHS_FR[(int) date('n', $t)] . ' ' . date('Y', $t);
    }
    return date('d/m/Y', $t);
}

function month_fr(string $ym): string
{
    [$y, $m] = explode('-', $ym);
    return ucfirst(MONTHS_FR[(int) $m]) . ' ' . $y;
}

function valid_date(?string $d): bool
{
    if (!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}

function today(): string
{
    return date('Y-m-d');
}

function url(string $page, array $params = []): string
{
    $params = ['p' => $page] + $params;
    return '?' . http_build_query($params);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Formulaire expiré, revenez en arrière et réessayez.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function int_input(string $key): ?int
{
    $v = input($key, '');
    return ($v === '' || $v === null || !ctype_digit((string) $v)) ? null : (int) $v;
}

function currency_input(string $key = 'currency', string $default = 'FC'): string
{
    $c = input($key, $default);
    return isset(CURRENCIES[$c]) ? $c : $default;
}

function log_line(string $file, string $msg): void
{
    @file_put_contents(STORAGE . '/logs/' . $file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
}

/** Liste des activités de l'utilisateur, indexée par id. */
function user_activities(int $uid, bool $withArchived = false): array
{
    $rows = all('SELECT * FROM activities WHERE user_id = ? ' . ($withArchived ? '' : 'AND archived = 0') . ' ORDER BY name', [$uid]);
    return array_column($rows, null, 'id');
}

function user_accounts(int $uid, bool $withArchived = false): array
{
    $rows = all('SELECT * FROM accounts WHERE user_id = ? ' . ($withArchived ? '' : 'AND archived = 0') . ' ORDER BY name', [$uid]);
    return array_column($rows, null, 'id');
}

function find_owned(string $table, ?int $id, int $uid): ?array
{
    if (!$id) {
        return null;
    }
    return one("SELECT * FROM $table WHERE id = ? AND user_id = ?", [$id, $uid]);
}

/** « 12,5 % » */
function pct_txt(float $p): string
{
    return rtrim(rtrim(number_format($p, 2, ',', ' '), '0'), ',') . ' %';
}

/** Signale qu'une donnée de cet utilisateur a changé : les écrans ouverts se rafraîchissent. */
function bump_data_rev(int $uid): void
{
    try {
        q('UPDATE users SET data_rev = data_rev + 1 WHERE id = ?', [$uid]);
    } catch (Throwable $e) {
        // Avant la migration 007 : sans effet.
    }
}

function data_rev(int $uid): int
{
    try {
        return (int) scalar('SELECT data_rev FROM users WHERE id = ?', [$uid]);
    } catch (Throwable $e) {
        return 0;
    }
}

/** Version du code déployé : la date du fichier le plus récent. */
function app_version(): string
{
    static $v = null;
    if ($v === null) {
        $max = 0;
        foreach (array_merge(glob(ROOT . '/app/*.php'), glob(ROOT . '/pages/*.php'), glob(ROOT . '/assets/*.*'), [ROOT . '/sw.js', ROOT . '/index.php']) as $f) {
            $max = max($max, (int) @filemtime($f));
        }
        $v = (string) $max;
    }
    return $v;
}
