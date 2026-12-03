<?php
declare(strict_types=1);

/**
 * Vues de devise : « FC », « USD » (séparées) ou « FC_tout » / « USD_tout » (tout converti au taux saisi).
 */
function view_options(array $user): array
{
    $opts = ['FC' => 'FC', 'USD' => 'USD'];
    if ((float) $user['usd_rate'] > 0) {
        $opts['FC_tout'] = 'Tout en FC';
        $opts['USD_tout'] = 'Tout en $';
    }
    return $opts;
}

function view_currency(string $view): string
{
    return str_starts_with($view, 'USD') ? 'USD' : 'FC';
}

/** Ramène un tableau [devise => montant] à un seul montant selon la vue. */
function in_view(array $byCur, string $view, array $user): float
{
    $rate = (float) $user['usd_rate'];
    return match ($view) {
        'USD' => (float) ($byCur['USD'] ?? 0),
        'FC_tout' => (float) ($byCur['FC'] ?? 0) + ($rate > 0 ? (float) ($byCur['USD'] ?? 0) * $rate : 0),
        'USD_tout' => (float) ($byCur['USD'] ?? 0) + ($rate > 0 ? (float) ($byCur['FC'] ?? 0) / $rate : 0),
        default => (float) ($byCur['FC'] ?? 0),
    };
}

function act_filter(?int $activityId, string $col = 'activity_id'): array
{
    return $activityId ? [" AND $col = ?", [$activityId]] : ['', []];
}

/** [envelope][currency] => somme des mouvements, filtrés. */
function movements_by_envelope(int $uid, ?int $activityId, ?string $from = null, ?string $to = null, ?array $kinds = null): array
{
    [$fa, $fp] = act_filter($activityId);
    $sql = "SELECT envelope, currency, SUM(amount) s FROM movements WHERE user_id = ?$fa";
    $p = [$uid, ...$fp];
    if ($from) { $sql .= ' AND op_date >= ?'; $p[] = $from; }
    if ($to) { $sql .= ' AND op_date <= ?'; $p[] = $to; }
    if ($kinds) { $sql .= ' AND kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')'; array_push($p, ...$kinds); }
    $out = array_fill_keys(array_keys(ENVELOPES), []);
    foreach (all($sql . ' GROUP BY envelope, currency', $p) as $r) {
        $out[$r['envelope']][$r['currency']] = (float) $r['s'];
    }
    return $out;
}

function sum_by_currency(string $table, int $uid, ?int $activityId, ?string $from, ?string $to, string $extra = '', array $extraP = []): array
{
    [$fa, $fp] = act_filter($activityId);
    $sql = "SELECT currency, SUM(amount) s FROM $table WHERE user_id = ? AND cancelled_at IS NULL$fa$extra";
    $p = [$uid, ...$fp, ...$extraP];
    if ($from) { $sql .= ' AND op_date >= ?'; $p[] = $from; }
    if ($to) { $sql .= ' AND op_date <= ?'; $p[] = $to; }
    $out = [];
    foreach (all($sql . ' GROUP BY currency', $p) as $r) {
        $out[$r['currency']] = (float) $r['s'];
    }
    return $out;
}

/**
 * Alertes calculées : enveloppe en négatif, ou dépense du mois supérieure à sa part du mois.
 * Règle de dépassement : on compare les dépenses du mois d'une enveloppe à ce que la méthode
 * lui a attribué sur les entrées du même mois (pour la même activité et la même devise).
 */
function computed_alerts(int $uid, ?int $activityId = null, ?string $month = null): array
{
    $month ??= date('Y-m');
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $acts = user_activities($uid, true);
    $alerts = [];
    foreach (envelope_balances($uid) as $aid => $byCur) {
        if ($activityId && $aid != $activityId) continue;
        foreach ($byCur as $cur => $envs) {
            foreach ($envs as $env => $bal) {
                if ($bal < -0.004) {
                    $alerts[] = ['level' => 'danger', 'message' => env_label($env) . ' de « ' . ($acts[$aid]['name'] ?? '?') . ' » est en négatif : ' . money($bal, $cur)];
                }
            }
        }
    }
    [$fa, $fp] = act_filter($activityId);
    $rows = all("SELECT activity_id, envelope, currency,
            SUM(CASE WHEN kind = 'entree' THEN amount ELSE 0 END) prevu,
            -SUM(CASE WHEN kind IN ('depense','retrait_benefice') THEN amount ELSE 0 END) depense
        FROM movements WHERE user_id = ? AND op_date BETWEEN ? AND ?$fa GROUP BY activity_id, envelope, currency", [$uid, $from, $to, ...$fp]);
    foreach ($rows as $r) {
        if ($r['envelope'] === 'benefice') continue;
        if ((float) $r['depense'] > (float) $r['prevu'] + 0.004) {
            $alerts[] = ['level' => 'warn', 'message' => env_label($r['envelope']) . ' de « ' . ($acts[$r['activity_id']]['name'] ?? '?') . ' » dépasse sa part du mois : '
                . money($r['depense'], $r['currency']) . ' dépensés pour ' . money($r['prevu'], $r['currency']) . ' prévus'];
        }
    }
    return $alerts;
}

/** Bénéfice accumulé à la fin de chacun des N derniers mois. */
function profit_curve(int $uid, ?int $activityId, string $view, array $user, int $months = 12): array
{
    $points = [];
    $start = new DateTimeImmutable(date('Y-m-01'));
    for ($i = $months - 1; $i >= 0; $i--) {
        $m = $start->modify("-$i month");
        $end = $m->format('Y-m-t');
        [$fa, $fp] = act_filter($activityId);
        $byCur = [];
        foreach (all("SELECT currency, SUM(amount) s FROM movements WHERE user_id = ? AND envelope = 'benefice' AND op_date <= ?$fa GROUP BY currency", [$uid, $end, ...$fp]) as $r) {
            $byCur[$r['currency']] = (float) $r['s'];
        }
        $points[] = ['label' => mb_substr(MONTHS_FR[(int) $m->format('n')], 0, 4) . '.', 'month' => $m->format('Y-m'), 'value' => in_view($byCur, $view, $user)];
    }
    return $points;
}

/** Totaux consolidés sur une période (toutes activités, ou une seule). */
function period_summary(int $uid, ?int $activityId, ?string $from, ?string $to): array
{
    $flows = movements_by_envelope($uid, $activityId, $from, $to, ['entree']);
    $spent = movements_by_envelope($uid, $activityId, $from, $to, ['depense', 'retrait_benefice']);
    $transfersNet = movements_by_envelope($uid, $activityId, $from, $to, ['transfert']);
    [$fa, $fp] = act_filter($activityId, 'e.activity_id');
    $p = [$uid, ...$fp];
    $period = '';
    if ($from) { $period .= ' AND e.op_date >= ?'; $p[] = $from; }
    if ($to) { $period .= ' AND e.op_date <= ?'; $p[] = $to; }
    $byBeneficiary = all("SELECT COALESCE(b.name, 'Non précisé') name, e.currency, SUM(e.amount) s FROM expenses e LEFT JOIN beneficiaries b ON b.id = e.beneficiary_id
        WHERE e.user_id = ? AND e.cancelled_at IS NULL AND e.envelope = 'remuneration'$fa$period GROUP BY name, e.currency ORDER BY s DESC", $p);
    $byCategory = all("SELECT e.envelope, COALESCE(c.name, 'Sans catégorie') name, e.currency, SUM(e.amount) s FROM expenses e LEFT JOIN categories c ON c.id = e.category_id
        WHERE e.user_id = ? AND e.cancelled_at IS NULL$fa$period GROUP BY e.envelope, name, e.currency ORDER BY s DESC", $p);
    $byActivity = all("SELECT a.id, a.name, m.envelope, m.kind, m.currency, SUM(m.amount) s FROM movements m JOIN activities a ON a.id = m.activity_id
        WHERE m.user_id = ?" . ($activityId ? ' AND m.activity_id = ?' : '') . ($from ? ' AND m.op_date >= ?' : '') . ($to ? ' AND m.op_date <= ?' : '') . '
        GROUP BY a.id, a.name, m.envelope, m.kind, m.currency ORDER BY a.name', array_values(array_filter([$uid, $activityId, $from, $to], fn($v) => $v !== null)));
    $acts = [];
    foreach ($byActivity as $r) {
        $a = &$acts[$r['id']];
        $a['name'] = $r['name'];
        if ($r['kind'] === 'entree') {
            $a['ca'][$r['currency']] = ($a['ca'][$r['currency']] ?? 0) + (float) $r['s'];
            $a['alloc'][$r['envelope']][$r['currency']] = (float) $r['s'];
        } elseif ($r['kind'] !== 'transfert') {
            $a['spent'][$r['envelope']][$r['currency']] = -(float) $r['s'];
        }
        unset($a);
    }
    $revenue = [];
    foreach ($flows as $env => $byCur) {
        foreach ($byCur as $c => $v) {
            $revenue[$c] = ($revenue[$c] ?? 0) + $v;
        }
    }
    $spentPos = array_map(fn($byCur) => array_map(fn($v) => -$v, $byCur), $spent);
    return [
        'revenue' => $revenue,
        'allocated' => $flows,
        'spent' => $spentPos,
        'transfers' => $transfersNet,
        'beneficiaries' => $byBeneficiary,
        'categories' => $byCategory,
        'activities' => $acts,
        'expenses_total' => sum_by_currency('expenses', $uid, $activityId, $from, $to),
    ];
}

/** Liste unifiée des opérations pour les historiques et les exports. */
function operations(int $uid, array $f = [], int $limit = 500): array
{
    $acts = user_activities($uid, true);
    $accounts = user_accounts($uid, true);
    $cats = array_column(all('SELECT id, name FROM categories WHERE user_id = ?', [$uid]), 'name', 'id');
    $bens = array_column(all('SELECT id, name FROM beneficiaries WHERE user_id = ?', [$uid]), 'name', 'id');
    $where = ' AND user_id = ?';
    $ops = [];
    $types = $f['types'] ?? ['entree', 'depense', 'transfert'];
    $date = function (string $sql, array &$p) use ($f): string {
        if (!empty($f['from'])) { $sql .= ' AND op_date >= ?'; $p[] = $f['from']; }
        if (!empty($f['to'])) { $sql .= ' AND op_date <= ?'; $p[] = $f['to']; }
        if (empty($f['with_cancelled'])) { $sql .= ' AND cancelled_at IS NULL'; }
        return $sql;
    };
    if (in_array('entree', $types, true)) {
        $p = [$uid];
        $sql = $date('SELECT * FROM entries WHERE 1' . $where, $p);
        if (!empty($f['activity'])) { $sql .= ' AND activity_id = ?'; $p[] = $f['activity']; }
        foreach (all($sql . ' ORDER BY op_date DESC, id DESC LIMIT ' . $limit, $p) as $r) {
            $ops[] = ['type' => 'entree', 'id' => $r['id'], 'date' => $r['op_date'], 'activity' => $acts[$r['activity_id']]['name'] ?? '?',
                'envelope' => 'Répartie', 'label' => $r['note'] ?: ($r['source'] === 'connecteur' ? 'Import automatique' : 'Entrée'),
                'category' => $r['source'] === 'connecteur' ? 'Connecteur' : 'Saisie', 'account' => $accounts[$r['account_id']]['name'] ?? '',
                'amount' => (float) $r['amount'], 'currency' => $r['currency'], 'cancelled' => (bool) $r['cancelled_at'], 'row' => $r];
        }
    }
    if (in_array('depense', $types, true)) {
        $p = [$uid];
        $sql = $date('SELECT * FROM expenses WHERE 1' . $where, $p);
        if (!empty($f['activity'])) { $sql .= ' AND activity_id = ?'; $p[] = $f['activity']; }
        if (!empty($f['envelope'])) { $sql .= ' AND envelope = ?'; $p[] = $f['envelope']; }
        foreach (all($sql . ' ORDER BY op_date DESC, id DESC LIMIT ' . $limit, $p) as $r) {
            $label = $r['note'] ?: ($cats[$r['category_id']] ?? 'Dépense');
            if ($r['beneficiary_id']) $label .= ' · ' . ($bens[$r['beneficiary_id']] ?? '');
            $ops[] = ['type' => 'depense', 'id' => $r['id'], 'date' => $r['op_date'], 'activity' => $acts[$r['activity_id']]['name'] ?? '?',
                'envelope' => env_label($r['envelope']), 'env_code' => $r['envelope'], 'label' => $label, 'category' => $cats[$r['category_id']] ?? '',
                'account' => $accounts[$r['account_id']]['name'] ?? '', 'amount' => -(float) $r['amount'], 'currency' => $r['currency'],
                'cancelled' => (bool) $r['cancelled_at'], 'row' => $r];
        }
    }
    if (in_array('transfert', $types, true)) {
        $p = [$uid];
        $sql = $date('SELECT * FROM transfers WHERE 1' . $where, $p);
        if (!empty($f['activity'])) { $sql .= ' AND (from_activity_id = ? OR to_activity_id = ?)'; $p[] = $f['activity']; $p[] = $f['activity']; }
        foreach (all($sql . ' ORDER BY op_date DESC, id DESC LIMIT ' . $limit, $p) as $r) {
            $ops[] = ['type' => 'transfert', 'id' => $r['id'], 'date' => $r['op_date'],
                'activity' => ($acts[$r['from_activity_id']]['name'] ?? '?') . ($r['from_activity_id'] != $r['to_activity_id'] ? ' → ' . ($acts[$r['to_activity_id']]['name'] ?? '?') : ''),
                'envelope' => env_label($r['from_envelope']) . ' → ' . env_label($r['to_envelope']), 'label' => $r['reason'], 'category' => 'Transfert',
                'account' => '', 'amount' => (float) $r['amount'], 'currency' => $r['currency'], 'cancelled' => (bool) $r['cancelled_at'], 'row' => $r];
        }
    }
    usort($ops, fn($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);
    return array_slice($ops, 0, $limit);
}

/** Lit la période demandée (?periode=mois|mois_prec|annee|tout|perso&du=&au=). */
function period_from_request(): array
{
    $p = (string) input('periode', 'mois');
    $from = $to = null;
    switch ($p) {
        case 'mois_prec': $from = date('Y-m-01', strtotime('first day of last month')); $to = date('Y-m-t', strtotime('first day of last month')); $label = month_fr(substr($from, 0, 7)); break;
        case 'annee': $from = date('Y-01-01'); $to = date('Y-12-31'); $label = 'Année ' . date('Y'); break;
        case 'tout': $label = 'Depuis le début'; break;
        case 'perso':
            $from = valid_date((string) input('du')) ? (string) input('du') : date('Y-m-01');
            $to = valid_date((string) input('au')) ? (string) input('au') : today();
            $label = 'Du ' . date_fr($from) . ' au ' . date_fr($to);
            break;
        default: $p = 'mois'; $from = date('Y-m-01'); $to = date('Y-m-t'); $label = month_fr(date('Y-m'));
    }
    return ['key' => $p, 'from' => $from, 'to' => $to, 'label' => $label];
}

/** Lignes de synthèse consolidée (libellé => [devise => montant]). */
function summary_lines(array $s): array
{
    $paidRem = [];
    foreach ($s['beneficiaries'] as $b) $paidRem[$b['currency']] = ($paidRem[$b['currency']] ?? 0) + (float) $b['s'];
    return [
        "Chiffre d'affaires (entrées)" => $s['revenue'],
        'Bénéfice mis de côté' => $s['allocated']['benefice'],
        'Retraits du Bénéfice' => $s['spent']['benefice'],
        'Rémunération prévue' => $s['allocated']['remuneration'],
        'Rémunérations versées' => $paidRem,
        'Impôts et charges prévus' => $s['allocated']['impots'],
        'Impôts et charges payés' => $s['spent']['impots'],
        'Fonctionnement prévu' => $s['allocated']['fonctionnement'],
        'Fonctionnement dépensé' => $s['spent']['fonctionnement'],
        'Total des dépenses' => $s['expenses_total'],
    ];
}
