<?php
declare(strict_types=1);

/** Contenu HTML du rapport hebdomadaire (7 derniers jours + soldes actuels). */
function weekly_report_html(array $user): string
{
    $uid = (int) $user['id'];
    $from = date('Y-m-d', strtotime('-7 days'));
    $to = date('Y-m-d', strtotime('-1 day'));
    $balances = envelope_balances($uid);
    $acts = user_activities($uid, true);
    $th = 'style="text-align:left;padding:6px 8px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b"';
    $td = 'style="padding:6px 8px;border-bottom:1px solid #f1f5f9;font-size:14px"';
    $tdr = 'style="padding:6px 8px;border-bottom:1px solid #f1f5f9;font-size:14px;text-align:right;white-space:nowrap"';

    $h = '<p>Bonjour ' . e($user['name']) . ', voici votre résumé du ' . date_fr($from) . ' au ' . date_fr($to) . '.</p>';

    // Soldes totaux par enveloppe
    $tot = [];
    foreach ($balances as $byCur) {
        foreach ($byCur as $cur => $envs) {
            foreach ($envs as $env => $v) {
                $tot[$cur][$env] = ($tot[$cur][$env] ?? 0) + $v;
            }
        }
    }
    $h .= '<h3 style="margin:20px 0 6px">Soldes des enveloppes (toutes activités)</h3><table style="width:100%;border-collapse:collapse"><tr><th ' . $th . '>Enveloppe</th>';
    $curs = array_keys($tot) ?: ['FC'];
    foreach ($curs as $c) $h .= '<th ' . $th . ' align="right">' . e($c) . '</th>';
    $h .= '</tr>';
    foreach (ENVELOPES as $code => $env) {
        $h .= '<tr><td ' . $td . '>' . e($env['label']) . '</td>';
        foreach ($curs as $c) $h .= '<td ' . $tdr . '>' . money($tot[$c][$code] ?? 0, $c) . '</td>';
        $h .= '</tr>';
    }
    $h .= '</table>';

    // La semaine
    $s = period_summary($uid, null, $from, $to);
    $h .= '<h3 style="margin:20px 0 6px">Cette semaine</h3><table style="width:100%;border-collapse:collapse">';
    foreach (array_unique(array_merge(array_keys($s['revenue']), array_keys($s['expenses_total']))) ?: ['FC'] as $c) {
        $h .= '<tr><td ' . $td . '>Entrées (' . $c . ')</td><td ' . $tdr . '>' . money($s['revenue'][$c] ?? 0, $c) . '</td></tr>';
        $h .= '<tr><td ' . $td . '>Dépenses (' . $c . ')</td><td ' . $tdr . '>' . money($s['expenses_total'][$c] ?? 0, $c) . '</td></tr>';
    }
    $h .= '</table>';

    // Par activité
    if ($s['activities']) {
        $h .= '<h3 style="margin:20px 0 6px">Par activité</h3><table style="width:100%;border-collapse:collapse"><tr><th ' . $th . '>Activité</th><th ' . $th . ' align="right">Entrées</th><th ' . $th . ' align="right">Bénéfice mis de côté</th></tr>';
        foreach ($s['activities'] as $a) {
            foreach ($a['ca'] ?? [] as $c => $v) {
                $h .= '<tr><td ' . $td . '>' . e($a['name']) . '</td><td ' . $tdr . '>' . money($v, $c) . '</td><td ' . $tdr . '>' . money($a['alloc']['benefice'][$c] ?? 0, $c) . '</td></tr>';
            }
        }
        $h .= '</table>';
    }

    // Dépenses principales
    $top = all("SELECT e.*, c.name cat, a.name act FROM expenses e LEFT JOIN categories c ON c.id = e.category_id JOIN activities a ON a.id = e.activity_id
        WHERE e.user_id = ? AND e.cancelled_at IS NULL AND e.op_date BETWEEN ? AND ? ORDER BY e.amount DESC LIMIT 8", [$uid, $from, $to]);
    if ($top) {
        $h .= '<h3 style="margin:20px 0 6px">Dépenses principales</h3><table style="width:100%;border-collapse:collapse">';
        foreach ($top as $t) {
            $h .= '<tr><td ' . $td . '>' . date_fr($t['op_date']) . '<br><span style="color:#64748b;font-size:12px">' . e($t['act'] . ' · ' . env_label($t['envelope']) . ' · ' . ($t['cat'] ?? '')) . '</span></td><td ' . $tdr . '>' . money($t['amount'], $t['currency']) . '</td></tr>';
        }
        $h .= '</table>';
    }

    // Alertes
    $alerts = array_merge(
        computed_alerts($uid),
        all('SELECT level, message FROM alerts WHERE user_id = ? AND created_at >= ? ORDER BY id DESC LIMIT 20', [$uid, $from . ' 00:00:00'])
    );
    $h .= '<h3 style="margin:20px 0 6px">Alertes</h3>';
    if (!$alerts) {
        $h .= '<p style="color:#059669">Aucune alerte. Bravo !</p>';
    } else {
        foreach ($alerts as $a) {
            $color = $a['level'] === 'danger' ? '#dc2626' : '#d97706';
            $h .= '<p style="margin:6px 0;padding:8px 10px;border-left:4px solid ' . $color . ';background:#fff7ed">' . e($a['message']) . '</p>';
        }
    }
    $h .= '<p style="margin-top:20px"><a href="' . e((string) config('app_url')) . '" style="background:#047857;color:#fff;padding:10px 16px;border-radius:10px;text-decoration:none">Ouvrir Mes enveloppes</a></p>';
    return mail_layout('Rapport hebdomadaire', $h);
}

function send_weekly_report(array $user): bool
{
    $to = $user['report_email'] ?: null;
    if (!$to) {
        return false;
    }
    $ok = send_mail($to, 'Mes enveloppes : votre rapport de la semaine', weekly_report_html($user));
    if ($ok) {
        q('UPDATE users SET report_last_sent = CURDATE() WHERE id = ?', [$user['id']]);
    }
    return $ok;
}

/**
 * Tâche planifiée (à lancer toutes les heures) :
 * - import quotidien des connecteurs (une fois par jour, à partir de 6 h) ;
 * - rapport hebdomadaire le jour et à l'heure choisis par chaque utilisateur.
 */
function run_scheduled(bool $force = false): array
{
    $log = [];
    $hour = (int) date('G');
    foreach (all('SELECT * FROM users WHERE recalc_needed = 1') as $u) {
        recalc_if_needed((int) $u['id'], $u);
        $log[] = 'Recalcul des entrées du compte #' . $u['id'];
    }
    // Import à chaque passage (toutes les heures), en plus de l'import en direct quand l'app est ouverte.
    $acts = all("SELECT * FROM activities WHERE archived = 0 AND connector_url IS NOT NULL AND connector_url <> ''
        AND (connector_last_run IS NULL OR connector_last_run < NOW() - INTERVAL 5 MINUTE" . ($force ? ' OR 1' : '') . ')');
    foreach ($acts as $a) {
        $r = run_connector($a);
        if ($r['new'] || $r['updated'] || !$r['ok']) {
            $log[] = "Import {$a['name']} (#{$a['id']}) : {$r['message']}";
        }
    }
    $dow = (int) date('N');
    foreach (all("SELECT * FROM users WHERE verified_at IS NOT NULL AND report_email IS NOT NULL AND report_email <> ''
        AND report_day = ? AND report_hour <= ? AND (report_last_sent IS NULL OR report_last_sent < CURDATE())", [$dow, $hour]) as $u) {
        $log[] = 'Rapport à ' . $u['report_email'] . ' : ' . (send_weekly_report($u) ? 'envoyé' : 'échec');
    }
    return $log;
}
