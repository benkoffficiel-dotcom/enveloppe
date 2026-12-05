<?php
declare(strict_types=1);

function http_get_json(string $url, array $headers, int $timeout = 30): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'User-Agent: MesEnveloppes/1.0'], $headers),
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new RuntimeException('Connexion impossible : ' . $err);
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true,
            'header' => implode("\r\n", array_merge(['Accept: application/json', 'User-Agent: MesEnveloppes/1.0'], $headers))]]);
        $body = @file_get_contents($url, false, $ctx);
        $code = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m) ? (int) $m[1] : 0;
        if ($body === false) {
            throw new RuntimeException('Connexion impossible.');
        }
    }
    if ($code !== 200) {
        throw new RuntimeException("Réponse HTTP $code");
    }
    $json = json_decode((string) $body, true);
    if (!is_array($json)) {
        throw new RuntimeException('Réponse invalide (JSON attendu).');
    }
    return $json;
}

function normalize_currency(?string $c, string $default): string
{
    $c = strtoupper(trim((string) $c));
    return match ($c) {
        'FC', 'CDF', 'FRANC', 'FRANCS' => 'FC',
        'USD', '$', 'US$', 'DOLLAR' => 'USD',
        default => $default,
    };
}

/**
 * Importe les lignes d'un connecteur. Sans doublon (identifiant unique par activité).
 * Une ligne déjà importée et corrigée à la source est mise à jour, avec trace au journal.
 * Les dimanches (entretien des motos) sont ignorés si l'option est active.
 */
function run_connector(array $activity, ?callable $fetch = null, int $timeout = 30): array
{
    $uid = (int) $activity['user_id'];
    $result = ['ok' => false, 'new' => 0, 'updated' => 0, 'skipped' => 0, 'message' => ''];
    try {
        if (!$activity['connector_url'] || !preg_match('#^https?://#i', $activity['connector_url'])) {
            throw new RuntimeException('URL du connecteur absente ou invalide.');
        }
        // On relit 7 jours en arrière pour attraper les corrections faites à la source.
        $since = $activity['connector_last_ok']
            ? date('Y-m-d', strtotime($activity['connector_last_ok'] . ' -7 days'))
            : ($activity['connector_since'] ?: date('Y-m-d', strtotime('-30 days')));
        $url = $activity['connector_url'] . (str_contains($activity['connector_url'], '?') ? '&' : '?') . 'depuis=' . $since;
        $headers = ['X-Cle: ' . $activity['connector_key']];
        $json = $fetch ? $fetch($url, $headers) : http_get_json($url, $headers, $timeout);
        $lines = $json['lignes'] ?? null;
        if (!is_array($lines)) {
            throw new RuntimeException('Champ « lignes » manquant dans la réponse.');
        }
        $currencyDefault = normalize_currency($json['devise'] ?? null, $activity['currency']);
        foreach ($lines as $line) {
            $ref = trim((string) ($line['id'] ?? ''));
            $date = (string) ($line['date'] ?? '');
            $amount = round((float) ($line['montant'] ?? 0), 2);
            if ($ref === '' || !valid_date($date) || $amount < 0) {
                $result['skipped']++;
                continue;
            }
            if ($activity['connector_skip_sundays'] && date('N', strtotime($date)) === '7') {
                $result['skipped']++;
                continue;
            }
            $currency = normalize_currency($line['devise'] ?? null, $currencyDefault);
            $note = mb_substr(trim((string) ($line['libelle'] ?? '')), 0, 500) ?: null;
            $existing = one('SELECT * FROM entries WHERE activity_id = ? AND source_ref = ?', [$activity['id'], $ref]);
            if (!$existing) {
                if ($amount == 0.0) {
                    $result['skipped']++;
                    continue;
                }
                $accCur = $activity['default_account_id'] ? scalar('SELECT currency FROM accounts WHERE id = ?', [$activity['default_account_id']]) : null;
                create_entry($uid, ['activity_id' => $activity['id'], 'account_id' => $accCur === $currency ? $activity['default_account_id'] : null, 'op_date' => $date,
                    'amount' => $amount, 'currency' => $currency, 'note' => $note, 'source' => 'connecteur', 'source_ref' => $ref]);
                $result['new']++;
            } elseif ($existing['cancelled_at'] === null
                && ((float) $existing['amount'] != $amount || $existing['op_date'] !== $date || $existing['currency'] !== $currency || (string) $existing['note'] !== (string) $note)) {
                correct_operation($uid, 'entree', (int) $existing['id'], ['amount' => $amount, 'op_date' => $date, 'currency' => $currency, 'note' => $note],
                    'Corrigé à la source (' . $activity['name'] . ')', 'import_maj');
                $result['updated']++;
            }
        }
        $result['ok'] = true;
        $result['message'] = sprintf('%d nouvelle(s), %d mise(s) à jour, %d ignorée(s)', $result['new'], $result['updated'], $result['skipped']);
        q('UPDATE activities SET connector_last_run = NOW(), connector_last_ok = CURDATE(), connector_last_status = ? WHERE id = ?', [$result['message'], $activity['id']]);
    } catch (Throwable $e) {
        $result['message'] = 'Échec : ' . $e->getMessage();
        q('UPDATE activities SET connector_last_run = NOW(), connector_last_status = ? WHERE id = ?', [mb_substr($result['message'], 0, 500), $activity['id']]);
        add_alert($uid, 'Import « ' . $activity['name'] . ' » : ' . $result['message']);
    }
    insert('import_runs', ['activity_id' => $activity['id'], 'ok' => $result['ok'] ? 1 : 0, 'n_new' => $result['new'],
        'n_updated' => $result['updated'], 'n_skipped' => $result['skipped'], 'message' => mb_substr($result['message'], 0, 500)]);
    return $result;
}

/**
 * Rapport en temps réel : relance l'import des connecteurs de l'utilisateur
 * dès qu'il ouvre un écran de soldes, si le dernier passage date de plus de $maxAge secondes.
 * Délai court pour ne pas bloquer la page si l'application source ne répond pas.
 */
function refresh_connectors(int $uid, int $maxAge = 120): void
{
    $acts = all("SELECT * FROM activities WHERE user_id = ? AND archived = 0 AND connector_url IS NOT NULL AND connector_url <> ''
        AND (connector_last_run IS NULL OR connector_last_run < NOW() - INTERVAL ? SECOND)", [$uid, $maxAge]);
    foreach ($acts as $a) {
        run_connector($a, null, 8);
    }
}
