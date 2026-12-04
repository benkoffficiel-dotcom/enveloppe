<?php
declare(strict_types=1);

/*
 * Budget du mois (lignes prévues, appelées aussi engagements) : dans chacune des enveloppes (Rémunération, Impôts et charges, Fonctionnement),
 * une personne ou une charge peut recevoir
 *  - un pourcentage de l'enveloppe (ex. Justice : 10 % des 50 % de la Rémunération), ou
 *  - un montant fixe par mois (ex. loyer 300 000 FC), converti en montant par jour et en pourcentage équivalent, ou
 *  - un montant une seule fois, à une date (ex. réparation prévue le 15).
 * Une dépense reliée à la ligne la fait passer de « Prévu » à « Payé en partie » puis « Payé ».
 * L'engagement peut porter sur une seule activité (ex. une moto) ou sur toutes,
 * et précise le compte d'où sortir l'argent (caisse, banque, Mobile Money).
 */

const SHARE_MODES = ['jour' => 'Montant par jour', 'semaine' => 'Montant par semaine', 'mensuel' => 'Montant par mois', 'annuel' => 'Montant par an',
    'pourcentage' => "% de l'enveloppe", 'part_de' => "% de la part d'une autre ligne", 'ponctuel' => 'Une seule fois, à une date', 'aucune' => 'Pas de montant prévu'];
const BENEFICIARY_ROLES = ['Propriétaire', 'Associé', 'Manager', 'Gestionnaire', 'Chauffeur', "Apporteur d'affaires", 'Conseiller', 'Employé', 'Bailleur', 'Fournisseur'];
const FIXED_MODES = ['jour' => 'par jour', 'semaine' => 'par semaine', 'mensuel' => 'par mois', 'annuel' => 'par an'];
/** Lignes dans lesquelles on peut prendre une sous-part (une part qui revient régulièrement). */
const PARENT_MODES = ['pourcentage', 'jour', 'semaine', 'mensuel', 'annuel', 'part_de'];
/** Niveaux de sous-parts au plus (ex. part du propriétaire > Œuvre sociale > Famille). */
const MAX_SUB_LEVELS = 3;
const BUDGET_PERIODS = ['tout' => 'Tout', 'jour' => "Aujourd'hui", 'semaine' => 'Cette semaine', 'mois' => 'Mois', 'annee' => 'Année'];

/** Montant par jour d'une ligne à montant fixe, à une date donnée. */
function line_per_day(array $b, string $date): float
{
    $v = line_value($b);
    return match ($b['share_mode']) {
        'jour' => $v,
        'semaine' => $v / 7,
        'annuel' => $v / (date('L', strtotime($date)) ? 366 : 365),
        default => $v / (int) date('t', strtotime($date)),
    };
}

/** Équivalents [jour, semaine, mois, an] d'une ligne (exacts pour un montant fixe, estimés pour un %). */
function line_equivalents(array $b, array $s): array
{
    $v = line_value($b);
    return match ($b['share_mode']) {
        'jour' => [$v, $v * 7, $v * $s['days'], $v * 365],
        'semaine' => [$v / 7, $v, $v * 52 / 12, $v * 52],
        'mensuel' => [$v / $s['days'], $v * 12 / 52, $v, $v * 12],
        'annuel' => [$v / 365, $v / 52, $v / 12, $v],
        default => [$s['per_day'], $s['per_day'] * 7, $s['per_day'] * $s['days'], $s['per_day'] * 365],
    };
}

/** Bornes d'une période autour d'une date : jour, semaine (lundi-dimanche), mois, année. */
function period_bounds(string $period, string $date): array
{
    $t = strtotime($date);
    return match ($period) {
        'jour' => [$date, $date],
        'semaine' => [date('Y-m-d', strtotime('monday this week', $t)), date('Y-m-d', strtotime('sunday this week', $t))],
        'annee' => [date('Y-01-01', $t), date('Y-12-31', $t)],
        default => [date('Y-m-01', $t), date('Y-m-t', $t)],
    };
}

/** Première date connue du compte (entrée, dépense ou début d'une ligne), sinon aujourd'hui. */
function first_activity_date(int $uid): string
{
    $d = scalar('SELECT MIN(d) FROM (SELECT MIN(op_date) d FROM entries WHERE user_id = ? AND cancelled_at IS NULL
        UNION ALL SELECT MIN(op_date) FROM expenses WHERE user_id = ? AND cancelled_at IS NULL
        UNION ALL SELECT MIN(share_since) FROM beneficiaries WHERE user_id = ? AND archived = 0) t', [$uid, $uid, $uid]);
    return $d && $d < today() ? (string) $d : today();
}

function days_between(string $from, string $to): int
{
    return $to < $from ? 0 : (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
}

/**
 * Budget sur une période quelconque : [envelope][currency] => reçu, prévu, payé, à payer.
 * Prévu : montant par jour × jours couverts ; % × entrées de la période ; ponctuel si sa date tombe dedans.
 */
function budget_period(int $uid, string $from, string $to): array
{
    $out = [];
    foreach (ENVELOPES as $k => $_) {
        if ($k === 'benefice') continue;
        foreach (array_keys(CURRENCIES) as $c) {
            $out[$k][$c] = ['alloc' => envelope_allocated($uid, $k, null, $c, $from, $to), 'engaged' => 0.0, 'paid' => 0.0, 'left' => 0.0];
        }
    }
    foreach (all("SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 AND share_mode <> 'aucune'", [$uid]) as $b) {
        if (!isset($out[$b['envelope']])) continue;
        $c = $b['share_currency'] ?: 'FC';
        $since = $b['share_since'] ?: $from;
        $f = max($from, $since);
        if ($b['share_mode'] === 'ponctuel') {
            $due = ($since >= $from && $since <= $to) ? line_value($b) : 0.0;
        } else {
            $chain = line_root($b);
            $due = $chain ? line_gross_due($uid, $chain[0], $from, $to) * $chain[1] * (1 - children_pct($b) / 100) : 0.0;
        }
        $paid = beneficiary_paid($uid, (int) $b['id'], $c, $from, $to);
        $out[$b['envelope']][$c]['engaged'] += $due;
        $out[$b['envelope']][$c]['paid'] += $paid;
        $out[$b['envelope']][$c]['left'] += max(0, $due - $paid);
    }
    return $out;
}

/** Montant prévu d'une ligne (pourcentage ou montant fixe) sur une période, avant les sous-parts. */
function line_gross_due(int $uid, array $b, string $from, string $to): float
{
    $c = $b['share_currency'] ?: 'FC';
    $f = max($from, $b['share_since'] ?: $from);
    if ($f > $to) return 0.0;
    if ($b['share_mode'] === 'pourcentage') {
        return envelope_allocated($uid, $b['envelope'], line_activities($b), $c, $f, $to) * line_value($b) / 100;
    }
    $due = 0.0;
    for ($d = $f; $d <= $to; $d = date('Y-m-01', strtotime($d . ' +1 month'))) {   // mois par mois (jours différents)
        $end = min($to, date('Y-m-t', strtotime($d)));
        $due += line_per_day($b, $d) * days_between($d, $end);
    }
    return $due;
}

/** Ligne dont une sous-part est prise (ex. la part du propriétaire pour la dîme). */
function line_parent(array $b): ?array
{
    static $cache = [];
    $pid = (int) ($b['parent_id'] ?? 0);
    if (($b['share_mode'] ?? '') !== 'part_de' || !$pid) return null;
    if (!array_key_exists($pid, $cache)) {
        $p = one("SELECT * FROM beneficiaries WHERE id = ? AND user_id = ? AND archived = 0", [$pid, $b['user_id']]);
        $cache[$pid] = $p && in_array($p['share_mode'], PARENT_MODES, true) ? $p : null;   // ligne retirée ou sans part : sous-part en pause
    }
    return $cache[$pid];
}

/**
 * Ligne de départ d'une sous-part (part en % ou montant régulier) et coefficient cumulé :
 * Famille = 40 % de Œuvre sociale = 5 % de la part du propriétaire → [propriétaire, 0,02]. Null si la chaîne est rompue.
 */
function line_root(array $b): ?array
{
    $k = 1.0;
    for ($i = 0; $b['share_mode'] === 'part_de'; $i++) {
        if ($i > MAX_SUB_LEVELS + 1) return null;   // garde-fou contre une boucle
        $k *= (float) $b['share_value'] / 100;
        $b = line_parent($b);
        if (!$b) return null;
    }
    return [$b, $k];
}

/** Nombre de lignes au-dessus d'une ligne (0 pour une part de départ). */
function line_depth(array $b): int
{
    for ($d = 0; $d <= MAX_SUB_LEVELS + 1 && ($b = line_parent($b)); $d++);
    return $d;
}

/** Sous-parts actives prises dans une ligne : [lignes]. */
function line_children(array $b): array
{
    if (empty($b['id']) || !in_array($b['share_mode'], PARENT_MODES, true)) return [];
    return all("SELECT * FROM beneficiaries WHERE parent_id = ? AND user_id = ? AND share_mode = 'part_de' AND archived = 0 ORDER BY name", [$b['id'], $b['user_id']]);
}

/** Total des pourcentages pris dans une ligne par ses sous-parts (plafonné à 100). */
function children_pct(array $b): float
{
    return min(100.0, array_sum(array_map(fn($k) => (float) $k['share_value'], line_children($b))));
}

/**
 * Copie une ligne et toutes ses sous-parts, par exemple la part du propriétaire et sa dîme vers une autre activité.
 * Retourne l'id de la copie.
 */
function copy_line(int $uid, array $b, ?int $parentId, ?array $activityIds): int
{
    $data = $b;
    unset($data['id']);
    $data['parent_id'] = $parentId;
    if ($activityIds !== null) {
        $data['activity_ids'] = $activityIds ? implode(',', $activityIds) : null;
        $data['activity_id'] = count($activityIds) === 1 ? $activityIds[0] : null;
    }
    $newId = insert('beneficiaries', $data);
    foreach (all("SELECT * FROM beneficiaries WHERE parent_id = ? AND user_id = ? AND share_mode = 'part_de'", [$b['id'], $uid]) as $kid) {
        copy_line($uid, $kid, $newId, null);
    }
    return $newId;
}

/** Activités d'une ligne de budget (null = toutes). */
function line_activities(array $b): ?array
{
    if (($b['share_mode'] ?? '') === 'part_de') {
        $chain = line_root($b);
        return $chain ? line_activities($chain[0]) : null;
    }
    $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($b['activity_ids'] ?? $b['activity_id'] ?? '')))));
    return $ids ?: null;
}

/** La ligne concerne-t-elle cette activité ? */
function line_covers(array $b, ?int $activityId): bool
{
    $ids = line_activities($b);
    return !$activityId || !$ids || in_array($activityId, $ids, true);
}

/** Ligne de paie d'une personne (prénom ou rôle connus), par opposition à une autre dépense prévue. */
function is_person_line(array $b): bool
{
    return (bool) ($b['is_person'] ?? 1);
}

/** Description courte : « 10 % de Rémunération », « 25 000 FC par moto par semaine (total 50 000 FC) », « 150 000 FC une fois, le 15/12 ». */
function line_label(array $b): string
{
    $c = $b['share_currency'] ?: 'FC';
    $kids = line_children($b);
    $minus = $kids ? ', dont ' . (children_pct($b) + 0) . ' % subdivisé' : '';
    if ($b['share_mode'] === 'part_de') {
        $p = line_parent($b);
        return ((float) $b['share_value'] + 0) . ' % de la part de « ' . ($p['name'] ?? '?') . ' »' . $minus;
    }
    if ($b['share_mode'] === 'pourcentage') return ((float) $b['share_value'] + 0) . ' % de « ' . env_label($b['envelope']) . ' »' . $minus;
    $txt = money($b['share_value'], $c);
    if (!empty($b['per_activity']) && count(line_activities($b) ?? []) > 1) $txt .= ' par activité (total ' . money(line_value($b), $c) . ')';
    return $txt . ($b['share_mode'] === 'ponctuel' ? ' une fois, le ' . date_fr($b['share_since']) : ' ' . (FIXED_MODES[$b['share_mode']] ?? '')) . $minus;
}

/** Noms des activités d'une ligne : « Moto 1 et Moto 2 », ou « toutes les activités ». */
function line_activity_names(array $b, array $acts): string
{
    $ids = line_activities($b);
    if (!$ids) return 'toutes les activités';
    $names = array_map(fn($id) => $acts[$id]['name'] ?? '?', $ids);
    $last = array_pop($names);
    return $names ? implode(', ', $names) . ' et ' . $last : $last;
}

/** Montant total de la ligne : un montant « pour chaque activité » est multiplié par le nombre d'activités cochées. */
function line_value(array $b): float
{
    $v = (float) $b['share_value'];
    $n = count(line_activities($b) ?? []);
    return isset(FIXED_MODES[$b['share_mode']]) || $b['share_mode'] === 'ponctuel' ? (!empty($b['per_activity']) && $n > 1 ? $v * $n : $v) : $v;
}

/** Montant attribué à une enveloppe par les entrées d'une période, pour une activité, plusieurs, ou toutes. */
function envelope_allocated(int $uid, string $envelope, int|array|null $activity, string $currency, string $from, string $to): float
{
    $sql = "SELECT COALESCE(SUM(amount), 0) FROM movements WHERE user_id = ? AND envelope = ? AND kind = 'entree' AND currency = ? AND op_date BETWEEN ? AND ?";
    $p = [$uid, $envelope, $currency, $from, $to];
    $ids = is_int($activity) ? [$activity] : ($activity ?: []);
    if ($ids) { $sql .= ' AND activity_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; array_push($p, ...$ids); }
    return (float) scalar($sql, $p);
}

/** Rémunération attribuée (raccourci). */
function remuneration_allocated(int $uid, int|array|null $activityId, string $currency, string $from, string $to): float
{
    return envelope_allocated($uid, 'remuneration', $activityId, $currency, $from, $to);
}

function beneficiary_paid(int $uid, int $benId, string $currency, string $from, string $to): float
{
    return (float) scalar("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE user_id = ? AND beneficiary_id = ?
        AND cancelled_at IS NULL AND currency = ? AND op_date BETWEEN ? AND ?", [$uid, $benId, $currency, $from, $to]);
}

/**
 * Part d'une ligne pour un mois « AAAA-MM », sous-parts comprises :
 * une sous-part (ex. dîme 10 %) vaut ce pourcentage de la part de sa ligne, et la ligne garde le reste.
 */
function share_for_month(int $uid, array $b, string $month): array
{
    $chain = line_root($b);
    $r = share_gross_for_month($uid, $chain ? $chain[0] : ['share_mode' => 'aucune'] + $b, $month);
    $k = ($chain ? $chain[1] : 0.0) * (1 - children_pct($b) / 100);
    if ($b['share_mode'] === 'part_de') {
        $since = $b['share_since'] ?: null;
        $r['active'] = $r['active'] && $chain && (!$since || $since <= date('Y-m-t', strtotime($month . '-01')));
    }
    if ($k !== 1.0) {
        foreach (['due', 'earned', 'per_day'] as $f) $r[$f] *= $k;
        if ($r['pct'] !== null) $r['pct'] *= $k;
    }
    $r['paid'] = beneficiary_paid($uid, (int) $b['id'], $r['currency'], $month . '-01', date('Y-m-t', strtotime($month . '-01')));
    // Part en % : on ne doit que ce qui est déjà entré (l'estimation du mois entier reste une indication).
    $r['by_pct'] = $chain && $chain[0]['share_mode'] === 'pourcentage';
    $r['base'] = $r['by_pct'] ? $r['earned'] : $r['due'];
    return $r;
}

/** Part d'une ligne pour un mois, avant les sous-parts. */
function share_gross_for_month(int $uid, array $b, string $month): array
{
    $from = $month . '-01';
    $daysInMonth = (int) date('t', strtotime($from));
    $isCurrent = $month === date('Y-m');
    $elapsed = $isCurrent ? (int) date('j') : ($month < date('Y-m') ? $daysInMonth : 0);
    $to = date('Y-m-t', strtotime($from));
    $cur = $b['share_currency'] ?: 'FC';
    $aid = line_activities($b);
    $since = $b['share_since'] ?: null;
    $effFrom = $since && $since > $from ? $since : $from;
    $active = $b['share_mode'] !== 'aucune' && (!$since || $since <= $to);

    $env = $b['envelope'] ?: 'remuneration';
    $rem = envelope_allocated($uid, $env, $aid, $cur, $from, $to);
    $remEff = $effFrom === $from ? $rem : envelope_allocated($uid, $env, $aid, $cur, $effFrom, $to);
    // Rémunération attendue sur le mois entier : projection du mois en cours, sinon le mois précédent.
    if ($isCurrent && $elapsed > 0 && $rem > 0) {
        $projected = $rem / $elapsed * $daysInMonth;
    } elseif ($isCurrent) {
        $pm = date('Y-m', strtotime($from . ' -1 month'));
        $projected = envelope_allocated($uid, $env, $aid, $cur, $pm . '-01', date('Y-m-t', strtotime($pm . '-01')));
    } else {
        $projected = $rem;
    }
    $paid = beneficiary_paid($uid, (int) $b['id'], $cur, $from, $to);
    $r = ['month' => $month, 'currency' => $cur, 'active' => $active, 'remuneration' => $rem, 'projected' => $projected,
        'paid' => $paid, 'due' => 0.0, 'earned' => 0.0, 'per_day' => 0.0, 'pct' => null, 'days' => $daysInMonth, 'elapsed' => $elapsed];
    if (!$active) {
        return $r;
    }
    $value = line_value($b);
    $activeDays = $daysInMonth - ((int) date('j', strtotime($effFrom)) - 1);
    if ($b['share_mode'] === 'pourcentage') {
        $r['pct'] = $value;
        $r['earned'] = $remEff * $value / 100;                          // acquis à ce jour
        $r['due'] = $isCurrent ? ($projected * $value / 100) * $activeDays / $daysInMonth : $r['earned'];
        $r['per_day'] = $elapsed > 0 && $r['earned'] > 0 ? $r['earned'] / max(1, min($elapsed, $activeDays)) : $projected * $value / 100 / $daysInMonth;
    } else {
        $r['per_day'] = line_per_day($b, $from);
        $r['due'] = $r['per_day'] * $activeDays;                       // dû pour le mois (au prorata si début en cours de mois)
        $daysEarned = max(0, min($elapsed, $daysInMonth) - ((int) date('j', strtotime($effFrom)) - 1));
        $r['earned'] = $r['per_day'] * $daysEarned;
        $r['pct'] = $projected > 0 ? $r['per_day'] * $daysInMonth / $projected * 100 : null;
    }
    return $r;
}

/** Ligne prévue une seule fois : affichée le mois prévu, puis les mois suivants tant qu'elle n'est pas payée. */
function one_off_for_month(int $uid, array $b, string $month): ?array
{
    $due = $b['share_since'] ?: date('Y-m-d');
    $dueMonth = substr($due, 0, 7);
    if ($month < $dueMonth) return null;
    $cur = $b['share_currency'] ?: 'FC';
    $to = date('Y-m-t', strtotime($month . '-01'));
    $value = line_value($b);
    $paidBefore = (float) scalar("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE user_id = ? AND beneficiary_id = ? AND cancelled_at IS NULL AND currency = ? AND op_date < ?",
        [$uid, $b['id'], $cur, $month . '-01']);
    if ($month > $dueMonth && $paidBefore >= $value - 0.004) return null;
    $paidAll = (float) scalar("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE user_id = ? AND beneficiary_id = ? AND cancelled_at IS NULL AND currency = ? AND op_date <= ?",
        [$uid, $b['id'], $cur, $to]);
    return ['month' => $month, 'currency' => $cur, 'active' => true, 'remuneration' => 0.0, 'projected' => 0.0, 'paid' => $paidAll - $paidBefore,
        'due' => $month === $dueMonth ? $value : 0.0, 'earned' => $value, 'per_day' => 0.0, 'pct' => null, 'days' => 0, 'elapsed' => 0,
        'arrears' => $month === $dueMonth ? 0.0 : $value - $paidBefore, 'due_date' => $due, 'remaining' => $value - $paidAll];
}

/** Reste à payer des mois précédents (depuis la date de début de la part). */
function share_arrears(int $uid, array $b, string $beforeMonth): float
{
    if (in_array($b['share_mode'], ['aucune', 'ponctuel'], true) || !$b['share_since']) {
        return 0.0;
    }
    $total = 0.0;
    $m = substr($b['share_since'], 0, 7);
    for ($i = 0; $m < $beforeMonth && $i < 36; $i++) {
        $s = share_for_month($uid, $b, $m);
        $total += $s['base'] - $s['paid'];
        $m = date('Y-m', strtotime($m . '-01 +1 month'));
    }
    return $total;
}

/** Résumé du mois pour tous les engagements actifs. */
function shares_overview(int $uid, string $month): array
{
    $out = [];
    foreach (lines_in_tree_order($uid) as $b) {
        if ($b['share_mode'] === 'ponctuel') {
            $s = one_off_for_month($uid, $b, $month);
            if (!$s) continue;
        } else {
            $s = share_for_month($uid, $b, $month);
            $s['arrears'] = share_arrears($uid, $b, $month);
            $s['remaining'] = $s['base'] + $s['arrears'] - $s['paid'];
        }
        $s['status'] = $s['remaining'] <= 0.004 ? 'paye' : ($s['paid'] > 0.004 ? 'partiel' : 'prevu');
        if (children_pct($b) >= 99.995 && $s['paid'] <= 0.004) $s['status'] = 'reparti';   // tout est prélevé par ses sous-parts
        $out[] = ['b' => $b, 's' => $s];
    }
    return $out;
}

/** $b est-elle au-dessus de $p (ou $p elle-même) ? Évite qu'une ligne soit prélevée dans sa propre sous-part. */
function line_is_above(array $b, array $p): bool
{
    for ($i = 0; $p && $i <= MAX_SUB_LEVELS + 1; $i++, $p = line_parent($p)) {
        if ((int) $p['id'] === (int) $b['id']) return true;
    }
    return false;
}

/** Lignes actives, chaque sous-part juste sous la ligne dont elle est prélevée. */
function lines_in_tree_order(int $uid): array
{
    $rows = all("SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 AND share_mode <> 'aucune'
        ORDER BY FIELD(envelope, 'remuneration', 'impots', 'fonctionnement'), name", [$uid]);
    $ids = array_column($rows, 'id');
    $kids = [];
    $roots = [];
    foreach ($rows as $r) {
        if ($r['share_mode'] === 'part_de' && $r['parent_id'] && in_array($r['parent_id'], $ids)) $kids[$r['parent_id']][] = $r;
        else $roots[] = $r;
    }
    $out = [];
    $walk = function (array $r, int $d) use (&$walk, &$out, $kids) {
        $out[] = $r;
        if ($d < MAX_SUB_LEVELS + 1) foreach ($kids[$r['id']] ?? [] as $k) $walk($k, $d + 1);
    };
    foreach ($roots as $r) $walk($r, 0);
    return $out;
}

/**
 * Pourcentages déjà prévus dans une enveloppe, activité par activité (lignes « % de l'enveloppe »), sans la ligne $exceptId.
 * Retourne [id activité => % pris] ; la clé 0 vaut pour une ligne sans activité précise (toutes).
 */
function envelope_pct_used(int $uid, string $env, string $cur, array $acts, int $exceptId = 0): array
{
    $lines = all("SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 AND share_mode = 'pourcentage' AND envelope = ? AND share_currency = ? AND id <> ?",
        [$uid, $env, $cur, $exceptId]);
    $used = [0 => 0.0];
    foreach ($acts as $id => $_) $used[(int) $id] = 0.0;
    foreach ($lines as $l) {
        foreach ($used as $a => $_) {
            if ($a === 0 ? true : line_covers($l, $a)) $used[$a] += (float) $l['share_value'];
        }
    }
    // Une ligne « toutes les activités » doit tenir dans chaque activité : la clé 0 prend le maximum.
    $used[0] = max($used);
    return $used;
}

/** Pourcentage encore libre pour une ligne sur ces activités (null = toutes) : [libre, nom de l'activité la plus chargée]. */
function envelope_pct_left(int $uid, string $env, string $cur, ?array $aids, array $acts, int $exceptId = 0): array
{
    $used = envelope_pct_used($uid, $env, $cur, $acts, $exceptId);
    $scope = $aids ?: [0];
    $worst = 0;
    $max = max(array_map(fn($a) => $used[$a] ?? 0.0, $scope));
    foreach ($scope as $a) if (($used[$a] ?? 0.0) === $max) { $worst = $a; break; }
    return [max(0.0, 100 - $max), $worst ? ($acts[$worst]['name'] ?? null) : null];
}

/** Montant attendu dans une enveloppe sur un mois entier (une activité ou toutes) : projection du mois en cours, sinon le mois lui-même. */
function envelope_month_expected(int $uid, string $env, string $cur, string $month, ?int $aid = null): float
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $got = envelope_allocated($uid, $env, $aid, $cur, $from, $to);
    if ($month !== date('Y-m')) return $got;
    $days = (int) date('t', strtotime($from));
    if ($got > 0) return $got / max(1, (int) date('j')) * $days;
    $pm = date('Y-m', strtotime($from . ' -1 month'));
    return envelope_allocated($uid, $env, $aid, $cur, $pm . '-01', date('Y-m-t', strtotime($pm . '-01')));
}

/**
 * Parts du mois dans une enveloppe, pour le cercle. Pour une activité : une ligne en % compte pour son pourcentage,
 * une ligne à montant fixe pour sa part du montant attendu dans cette activité. Pour toutes : en montant.
 * Retourne [parts, montant attendu].
 */
function envelope_split(int $uid, string $env, string $cur, string $month, array $overview, ?int $aid = null): array
{
    $expected = envelope_month_expected($uid, $env, $cur, $month, $aid);
    $parts = [];
    foreach ($overview as $o) {
        $b = $o['b'];
        if ($b['envelope'] !== $env || ($o['s']['currency'] ?? 'FC') !== $cur || $b['share_mode'] === 'part_de') continue;
        if ($aid && !line_covers($b, $aid)) continue;
        $gross = $b['share_mode'] === 'ponctuel' ? (float) $o['s']['due'] : (float) share_gross_for_month($uid, $b, $month)['due'];
        if ($aid && $b['share_mode'] === 'pourcentage') {
            $pct = (float) $b['share_value'];
            $amount = $expected * $pct / 100;
        } else {
            $n = count(line_activities($b) ?? []) ?: max(1, count(user_activities($uid)));
            $amount = $aid ? $gross / $n : $gross;
            if ($expected <= 0) continue;
            $pct = $amount / $expected * 100;
        }
        if ($pct <= 0.004) continue;
        $parts[] = ['label' => $b['name'], 'pct' => $pct, 'note' => 'environ ' . money($amount, $cur) . ' sur le mois' . (line_children($b) ? ' · subdivisé' : ''), 'href' => url('engagements', ['modifier' => $b['id']]) . '#form'];
    }
    usort($parts, fn($x, $y) => $y['pct'] <=> $x['pct']);
    return [$parts, $expected];
}
