<?php
declare(strict_types=1);

const CODE_TTL_MIN = 10;
const CODE_MAX_ATTEMPTS = 5;
const TRUST_DAYS = 30;

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('enveloppes');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    $dir = STORAGE . '/sessions';
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
    }
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 12));
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $id = $_SESSION['uid'] ?? null;
        $user = $id ? one('SELECT * FROM users WHERE id = ?', [$id]) : null;
    }
    return $user;
}

function require_user(): array
{
    $u = current_user();
    if (!$u) {
        redirect(url('connexion'));
    }
    return $u;
}

function login_user(int $uid): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    unset($_SESSION['pending_uid'], $_SESSION['pending_purpose']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (isset($_COOKIE['env_device'])) {
        q('DELETE FROM trusted_devices WHERE token_hash = ?', [hash('sha256', (string) $_COOKIE['env_device'])]);
        setcookie('env_device', '', ['expires' => time() - 3600, 'path' => '/']);
    }
    session_destroy();
}

/** Crée un code à 6 chiffres, l'enregistre (haché) et l'envoie par e-mail. */
function send_code(array $user, string $purpose): bool
{
    // Anti-abus : si un code valide de même usage a été envoyé il y a moins d'une minute, on ne renvoie rien.
    $recent = scalar('SELECT COUNT(*) FROM login_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND created_at > NOW() - INTERVAL 1 MINUTE', [$user['id'], $purpose]);
    if ($recent > 0) {
        return true;
    }
    q('UPDATE login_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$user['id'], $purpose]);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    insert('login_codes', [
        'user_id' => $user['id'],
        'purpose' => $purpose,
        'code_hash' => password_hash($code, PASSWORD_DEFAULT),
        'expires_at' => date('Y-m-d H:i:s', time() + CODE_TTL_MIN * 60),
    ]);
    $titles = ['connexion' => 'Votre code de connexion', 'inscription' => 'Confirmez votre adresse', 'mot_de_passe' => 'Réinitialiser votre mot de passe'];
    $html = mail_layout($titles[$purpose] ?? 'Votre code', '<p>Bonjour ' . e($user['name']) . ',</p><p>Voici votre code :</p>'
        . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:20px 0">' . $code . '</p>'
        . '<p style="color:#64748b">Il est valable ' . CODE_TTL_MIN . ' minutes. Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message.</p>');
    return send_mail($user['email'], $code . ' est votre code Mes enveloppes', $html);
}

function verify_code(int $uid, string $purpose, string $code): bool
{
    $row = one('SELECT * FROM login_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$uid, $purpose]);
    if (!$row || $row['attempts'] >= CODE_MAX_ATTEMPTS) {
        return false;
    }
    q('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
    if (!password_verify(preg_replace('/\D/', '', $code), $row['code_hash'])) {
        return false;
    }
    q('UPDATE login_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    return true;
}

function trust_device(int $uid): void
{
    $token = bin2hex(random_bytes(32));
    insert('trusted_devices', ['user_id' => $uid, 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + TRUST_DAYS * 86400)]);
    setcookie('env_device', $token, ['expires' => time() + TRUST_DAYS * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
}

function device_trusted(int $uid): bool
{
    $token = (string) ($_COOKIE['env_device'] ?? '');
    if ($token === '') {
        return false;
    }
    return (bool) scalar('SELECT 1 FROM trusted_devices WHERE user_id = ? AND token_hash = ? AND expires_at > NOW()', [$uid, hash('sha256', $token)]);
}

/** Limite simple des tentatives de mot de passe par adresse e-mail et IP (fichier). */
function too_many_attempts(string $key): bool
{
    $file = STORAGE . '/logs/attempts.json';
    $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $now = time();
    $data = array_filter($data, fn($t) => max($t) > $now - 900);
    $list = array_filter($data[$key] ?? [], fn($t) => $t > $now - 900);
    return count($list) >= 8;
}

function record_attempt(string $key): void
{
    $file = STORAGE . '/logs/attempts.json';
    $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $data[$key][] = time();
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Réinitialise l'espace : efface toutes les données (activités, opérations, comptes, budget, conseiller…),
 * remet les réglages par défaut (10/50/18/22, catégories, caisse, pas de taux, pas de rapport),
 * puis recrée l'espace comme à l'inscription. Le compte (e-mail, mot de passe) est conservé.
 */
function reset_user_space(int $uid, string $name): void
{
    tx(function () use ($uid, $name) {
        foreach (['movements', 'corrections', 'alerts', 'account_moves', 'transfers', 'expenses', 'entries',
            'advisor_messages', 'beneficiaries', 'categories', 'activities', 'accounts', 'allocation_rates'] as $t) {
            q("DELETE FROM $t WHERE user_id = ?", [$uid]);   // import_runs suit les activités (ON DELETE CASCADE)
        }
        q('UPDATE users SET usd_rate = NULL, report_email = NULL, report_day = 1, report_hour = 7, report_last_sent = NULL WHERE id = ?', [$uid]);
        setup_new_space($uid, $name);
    });
    $dir = STORAGE . '/receipts/' . $uid;
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
    }
    unset($_SESSION['vue']);
}

/**
 * Recommence une seule activité : efface ses entrées, dépenses et transferts (avec le grand livre et le journal),
 * ses imports et les lignes de budget qui ne concernent qu'elle ; remet le connecteur à zéro pour réimporter.
 * Avec $deleteActivity, l'activité elle-même est supprimée. Les autres activités ne sont pas touchées.
 */
function reset_activity(int $uid, int $aid, bool $deleteActivity): void
{
    $receipts = [];
    tx(function () use ($uid, $aid, $deleteActivity, &$receipts) {
        $refs = [
            'entree' => array_column(all('SELECT id FROM entries WHERE user_id = ? AND activity_id = ?', [$uid, $aid]), 'id'),
            'depense' => array_column(all('SELECT id FROM expenses WHERE user_id = ? AND activity_id = ?', [$uid, $aid]), 'id'),
            'transfert' => array_column(all('SELECT id FROM transfers WHERE user_id = ? AND (from_activity_id = ? OR to_activity_id = ?)', [$uid, $aid, $aid]), 'id'),
        ];
        $receipts = array_column(all('SELECT receipt_path FROM expenses WHERE user_id = ? AND activity_id = ? AND receipt_path IS NOT NULL', [$uid, $aid]), 'receipt_path');
        foreach ($refs as $type => $ids) {
            if (!$ids) continue;
            $in = implode(',', array_map('intval', $ids));
            q("DELETE FROM movements WHERE user_id = ? AND ref_type = ? AND ref_id IN ($in)", [$uid, $type]);
            q("DELETE FROM corrections WHERE user_id = ? AND ref_type = ? AND ref_id IN ($in)", [$uid, $type]);
            $table = ['entree' => 'entries', 'depense' => 'expenses', 'transfert' => 'transfers'][$type];
            q("DELETE FROM $table WHERE user_id = ? AND id IN ($in)", [$uid]);
        }
        q('DELETE FROM import_runs WHERE activity_id = ?', [$aid]);
        foreach (all('SELECT * FROM beneficiaries WHERE user_id = ?', [$uid]) as $b) {
            $ids = line_activities($b);
            if (!$ids || !in_array($aid, $ids, true)) continue;
            $rest = array_values(array_diff($ids, [$aid]));
            if (!$rest) {
                q('UPDATE expenses SET beneficiary_id = NULL WHERE beneficiary_id = ?', [$b['id']]);
                q('DELETE FROM beneficiaries WHERE id = ?', [$b['id']]);
            } else {
                update('beneficiaries', ['activity_ids' => implode(',', $rest), 'activity_id' => count($rest) === 1 ? $rest[0] : null], (int) $b['id']);
            }
        }
        if ($deleteActivity) {
            q('DELETE FROM activities WHERE id = ? AND user_id = ?', [$aid, $uid]);
        } else {
            q('UPDATE activities SET connector_last_run = NULL, connector_last_ok = NULL, connector_last_status = NULL WHERE id = ? AND user_id = ?', [$aid, $uid]);
        }
    });
    foreach ($receipts as $r) {
        @unlink(STORAGE . '/receipts/' . basename(dirname($r)) . '/' . basename($r));
    }
}

/** Crée l'espace d'un nouvel utilisateur : pourcentages, catégories, compte caisse, bénéficiaire « Moi ». */
function setup_new_space(int $uid, string $name): void
{
    insert('allocation_rates', ['user_id' => $uid, 'valid_from' => '2000-01-01', 'pct_benefice' => 10, 'pct_remuneration' => 50, 'pct_impots' => 18, 'pct_fonctionnement' => 22]);
    foreach (DEFAULT_CATEGORIES as $env => $names) {
        foreach ($names as $n) {
            insert('categories', ['user_id' => $uid, 'envelope' => $env, 'name' => $n]);
        }
    }
    insert('accounts', ['user_id' => $uid, 'name' => 'Caisse', 'type' => 'caisse', 'currency' => 'FC']);
    insert('beneficiaries', ['user_id' => $uid, 'name' => 'Moi (' . $name . ')']);
}
