<?php
declare(strict_types=1);

/*
 * Engagements : dans chacune des enveloppes (Rémunération, Impôts et charges, Fonctionnement),
 * une personne ou une charge peut recevoir
 *  - un pourcentage de l'enveloppe (ex. Justice : 10 % des 50 % de la Rémunération), ou
 *  - un montant fixe par mois (ex. loyer 300 000 FC), converti en montant par jour et en pourcentage équivalent.
 * L'engagement peut porter sur une seule activité (ex. une moto) ou sur toutes,
 * et précise le compte d'où sortir l'argent (caisse, banque, Mobile Money).
 */

const SHARE_MODES = ['aucune' => 'Pas de montant prévu', 'pourcentage' => "% de l'enveloppe", 'mensuel' => 'Montant fixe par mois'];

/** Montant attribué à une enveloppe par les entrées d'une période, pour une activité ou toutes. */
function envelope_allocated(int $uid, string $envelope, ?int $activityId, string $currency, string $from, string $to): float
{
    $sql = "SELECT COALESCE(SUM(amount), 0) FROM movements WHERE user_id = ? AND envelope = ? AND kind = 'entree' AND currency = ? AND op_date BETWEEN ? AND ?";
    $p = [$uid, $envelope, $currency, $from, $to];
    if ($activityId) { $sql .= ' AND activity_id = ?'; $p[] = $activityId; }
    return (float) scalar($sql, $p);
}

/** Rémunération attribuée (raccourci). */
function remuneration_allocated(int $uid, ?int $activityId, string $currency, string $from, string $to): float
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
    $aid = $b['activity_id'] ? (int) $b['activity_id'] : null;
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

/** Reste à payer des mois précédents (depuis la date de début de la part). */
function share_arrears(int $uid, array $b, string $beforeMonth): float
{
    if ($b['share_mode'] === 'aucune' || !$b['share_since']) {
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
        $s = share_for_month($uid, $b, $month);
        $s['arrears'] = share_arrears($uid, $b, $month);
        $s['remaining'] = $s['due'] + $s['arrears'] - $s['paid'];
        $out[] = ['b' => $b, 's' => $s];
    }
    return $out;
}
