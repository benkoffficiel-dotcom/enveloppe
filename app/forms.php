<?php
declare(strict_types=1);

function activity_options(array $acts, bool $placeholder = true): array
{
    $o = $placeholder ? ['' => 'Choisir une activité'] : [];
    foreach ($acts as $a) {
        $o[$a['id']] = ['label' => $a['name'], 'data' => ['currency' => $a['currency'], 'account' => (string) $a['default_account_id']]];
    }
    return $o;
}

function account_options(array $accounts): array
{
    $o = ['' => 'Non précisé'];
    foreach ($accounts as $a) {
        $o[$a['id']] = ['label' => $a['name'] . ' (' . (ACCOUNT_TYPES[$a['type']]['label'] ?? '') . ', ' . $a['currency'] . ')', 'data' => ['currency' => $a['currency']]];
    }
    return $o;
}

/** Valide et nettoie les champs communs. Retourne [données, erreur]. */
function validate_common(int $uid, array $acts): array
{
    $activityId = int_input('activity_id');
    $date = (string) input('op_date', today());
    $amount = parse_amount(input('amount'));
    if (!$activityId || !isset($acts[$activityId])) return [null, 'Choisissez une activité.'];
    if (!valid_date($date)) return [null, 'Date invalide.'];
    if ($date > date('Y-m-d', strtotime('+1 day'))) return [null, 'La date ne peut pas être dans le futur.'];
    if ($amount <= 0) return [null, 'Le montant doit être supérieur à zéro.'];
    $currency = currency_input();
    $accountId = int_input('account_id');
    $account = $accountId ? find_owned('accounts', $accountId, $uid) : null;
    if ($accountId && !$account) $accountId = null;
    if ($account && $account['currency'] !== $currency) {
        return [null, 'Le compte « ' . $account['name'] . ' » est en ' . $account['currency'] . ' : choisissez un compte en ' . $currency . ' ou « Non précisé ».'];
    }
    return [['activity_id' => $activityId, 'op_date' => $date, 'amount' => $amount, 'currency' => $currency, 'account_id' => $accountId], null];
}

/** Enregistre une photo de reçu ; retourne le chemin relatif ou null. */
function store_receipt(int $uid, ?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 8 * 1024 * 1024) {
        throw new RuntimeException('Photo du reçu trop lourde (8 Mo maximum) ou envoi échoué.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic', 'application/pdf' => 'pdf'][$mime] ?? null;
    if (!$ext) {
        throw new RuntimeException('Format de reçu non accepté (photo JPG, PNG, WEBP, HEIC ou PDF).');
    }
    $dir = STORAGE . '/receipts/' . $uid;
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    // Réduit les grandes photos JPEG pour économiser l'espace
    if ($ext === 'jpg' && function_exists('imagecreatefromjpeg') && ($img = @imagecreatefromjpeg($file['tmp_name']))) {
        if (function_exists('exif_read_data') && ($exif = @exif_read_data($file['tmp_name'])) && !empty($exif['Orientation'])) {
            $img = match ((int) $exif['Orientation']) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
        }
        if (imagesx($img) > 1600) $img = imagescale($img, 1600);
        imagejpeg($img, "$dir/$name", 80);
    } elseif (!move_uploaded_file($file['tmp_name'], "$dir/$name")) {
        throw new RuntimeException("Impossible d'enregistrer le reçu.");
    }
    return "$uid/$name";
}

/** Rend lisible un JSON du journal des corrections. */
function diff_text(?string $json): string
{
    $labels = ['amount' => 'montant', 'op_date' => 'date', 'currency' => 'devise', 'activity_id' => 'activité', 'account_id' => 'compte',
        'note' => 'note', 'envelope' => 'enveloppe', 'category_id' => 'catégorie', 'cancelled_at' => 'annulée le'];
    $data = json_decode((string) $json, true) ?: [];
    $parts = [];
    foreach ($data as $k => $v) {
        if (!isset($labels[$k])) continue;
        if ($k === 'activity_id' && $v) $v = scalar('SELECT name FROM activities WHERE id = ?', [$v]) ?? $v;
        if ($k === 'account_id' && $v) $v = scalar('SELECT name FROM accounts WHERE id = ?', [$v]) ?? $v;
        if ($k === 'category_id' && $v) $v = scalar('SELECT name FROM categories WHERE id = ?', [$v]) ?? $v;
        if ($k === 'envelope') $v = env_label((string) $v);
        if ($k === 'op_date') $v = date_fr((string) $v);
        if ($k === 'amount') $v = number_format((float) $v, 2, ',', ' ');
        $parts[] = $labels[$k] . ' : ' . ($v === null || $v === '' ? '—' : $v);
    }
    return implode(', ', $parts) ?: '—';
}
