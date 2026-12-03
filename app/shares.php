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

const SHARE_MODES = ['mensuel' => 'Montant fixe chaque mois', 'pourcentage' => "% de l'enveloppe chaque mois", 'ponctuel' => 'Une seule fois, à une date', 'aucune' => 'Pas de montant prévu'];

/** Activités d'une ligne de budget (null = toutes). */
function line_activities(array $b): ?array
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($b['activity_ids'] ?? $b['activity_id'] ?? '')))));
    return $ids ?: null;
}

/** La ligne concerne-t-elle cette activité ? */
function line_covers(array $b, ?int $activityId): bool
{
    $ids = line_activities($b);
    return !$activityId || !$ids || in_array($activityId, $ids, true);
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

/** Calcule la part d'un bénéficiaire pour un mois « AAAA-MM ». */
function share_for_month(int $uid, array $b, string $month): array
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
    $value = (float) $b['share_value'];
    $activeDays = $daysInMonth - ((int) date('j', strtotime($effFrom)) - 1);
    if ($b['share_mode'] === 'pourcentage') {
        $r['pct'] = $value;
        $r['earned'] = $remEff * $value / 100;                          // acquis à ce jour
        $r['due'] = $isCurrent ? ($projected * $value / 100) * $activeDays / $daysInMonth : $r['earned'];
        $r['per_day'] = $elapsed > 0 ? $r['earned'] / max(1, min($elapsed, $activeDays)) : $projected * $value / 100 / $daysInMonth;
    } else {
        $r['per_day'] = $value / $daysInMonth;
        $r['due'] = $r['per_day'] * $activeDays;                       // dû pour le mois (au prorata si début en cours de mois)
        $daysEarned = max(0, min($elapsed, $daysInMonth) - ((int) date('j', strtotime($effFrom)) - 1));
        $r['earned'] = $r['per_day'] * $daysEarned;
        $r['pct'] = $projected > 0 ? $value / $projected * 100 : null;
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
    $value = (float) $b['share_value'];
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
        $total += $s['due'] - $s['paid'];
        $m = date('Y-m', strtotime($m . '-01 +1 month'));
    }
    return $total;
}

/** Résumé du mois pour tous les engagements actifs. */
function shares_overview(int $uid, string $month): array
{
    $out = [];
    foreach (all("SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 AND share_mode <> 'aucune'
        ORDER BY FIELD(envelope, 'remuneration', 'impots', 'fonctionnement'), name", [$uid]) as $b) {
        if ($b['share_mode'] === 'ponctuel') {
            $s = one_off_for_month($uid, $b, $month);
            if (!$s) continue;
        } else {
            $s = share_for_month($uid, $b, $month);
            $s['arrears'] = share_arrears($uid, $b, $month);
            $s['remaining'] = $s['due'] + $s['arrears'] - $s['paid'];
        }
        $s['status'] = $s['remaining'] <= 0.004 ? 'paye' : ($s['paid'] > 0.004 ? 'partiel' : 'prevu');
        $out[] = ['b' => $b, 's' => $s];
    }
    return $out;
}
