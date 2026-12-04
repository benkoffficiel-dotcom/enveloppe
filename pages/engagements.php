<?php
$title = 'Budget du mois';
$back = url('plus');
$acts = user_activities($uid);
$accounts = user_accounts($uid);
$error = null;
$spendable = array_filter(ENVELOPES, fn($k) => $k !== 'benefice', ARRAY_FILTER_USE_KEY);

if (is_post()) {
    $bid = int_input('id');
    $b = $bid ? find_owned('beneficiaries', $bid, $uid) : null;
    if (input('action') === 'supprimer' && $b) {
        tx(function () use ($bid, $uid) {
            q('UPDATE expenses SET beneficiary_id = NULL WHERE beneficiary_id = ? AND user_id = ?', [$bid, $uid]);
            q("UPDATE beneficiaries SET share_mode = 'aucune', parent_id = NULL WHERE parent_id = ? AND user_id = ?", [$bid, $uid]);   // ses sous-parts restent, sans montant
            q('DELETE FROM beneficiaries WHERE id = ? AND user_id = ?', [$bid, $uid]);
        });
        flash('Ligne supprimée. Les dépenses déjà payées restent enregistrées.');
        redirect(url('engagements'));
    }
    if (input('action') === 'copier' && $b && $b['share_mode'] !== 'part_de') {
        $to = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['copy_acts'] ?? [])), fn($i) => isset($acts[$i]))));
        if (!$to) {
            flash('Cochez au moins une activité où copier « ' . $b['name'] . ' ».', 'error');
            redirect(url('engagements'));
        }
        $newId = tx(fn() => copy_line($uid, $b, null, $to));
        flash('« ' . $b['name'] . ' » et ses prélèvements sont copiés vers ' . implode(', ', array_map(fn($i) => $acts[$i]['name'], $to)) . '. Modifiez la copie si besoin.');
        redirect(url('engagements', ['modifier' => $newId]) . '#form');
    }
    if (input('action') === 'archive' && $b) {
        update('beneficiaries', ['archived' => $b['archived'] ? 0 : 1], $bid);
        redirect(url('engagements'));
    }
    $first = mb_substr(trim((string) input('first_name')), 0, 60);
    $last = mb_substr(trim((string) input('last_name')), 0, 80);
    $role = mb_substr(trim((string) input('role')), 0, 80);
    if (input('kind') === 'depense') {
        $first = '';
        $role = '';
        $last = mb_substr(trim((string) input('charge_name')), 0, 80);
    }
    $name = trim($first . ' ' . $last);
    $env = (string) input('envelope', 'remuneration');
    $mode = (string) input('share_mode', 'aucune');
    $value = parse_amount(input('share_value'));
    $aids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['activity_ids'] ?? [])), fn($i) => isset($acts[$i]))));
    $since = (string) input('share_since');
    $cur = currency_input('share_currency');
    $parent = null;
    if ($mode === 'part_de') {
        $parent = ($pid = int_input('parent_id')) && $pid !== $bid ? find_owned('beneficiaries', $pid, $uid) : null;
        if ($parent && in_array($parent['share_mode'], PARENT_MODES, true) && !$parent['archived']) {
            $env = $parent['envelope'];
            $cur = $parent['share_currency'] ?: 'FC';
            $aids = [];
            $taken = (float) scalar("SELECT COALESCE(SUM(share_value), 0) FROM beneficiaries WHERE parent_id = ? AND user_id = ? AND share_mode = 'part_de' AND archived = 0 AND id <> ?", [$parent['id'], $uid, (int) $bid]);
        } else {
            $parent = null;
        }
    }
    if ($name === '') $error = 'Indiquez le nom de la personne, ou de la charge (loyer, réparation…).';
    elseif (!isset($spendable[$env])) $error = "Choisissez l'enveloppe d'où sort l'argent (jamais le Bénéfice).";
    elseif (!isset(SHARE_MODES[$mode])) $error = 'Type de montant invalide.';
    elseif (in_array($mode, ['pourcentage', 'part_de'], true) && ($value <= 0 || $value > 100)) $error = 'Le pourcentage doit être entre 0 et 100.';
    elseif ($mode === 'part_de' && !$parent) $error = 'Choisissez la ligne dans laquelle prendre ce pourcentage (une part en % ou un montant régulier).';
    elseif ($mode === 'part_de' && $b && line_is_above($b, $parent)) $error = 'Impossible : « ' . $parent['name'] . ' » est déjà prélevé dans cette ligne.';
    elseif ($mode === 'part_de' && line_depth($parent) >= MAX_SUB_LEVELS) $error = 'Trop de niveaux : on peut prélever au plus ' . MAX_SUB_LEVELS . ' fois l\'une dans l\'autre.';
    elseif ($mode === 'part_de' && $taken + $value > 100.004) $error = 'Impossible de dépasser 100 % : il ne reste que ' . pct_txt(100 - $taken) . ' à répartir dans la part de « ' . $parent['name'] . ' ».';
    elseif ($mode === 'pourcentage' && $value > ($left = envelope_pct_left($uid, $env, $cur, $aids ?: null, $acts, (int) $bid))[0] + 0.004)
        $error = 'Impossible de dépasser 100 % de « ' . env_label($env) . ' »' . ($left[1] ? ' pour ' . $left[1] : '') . ' : il ne reste que ' . pct_txt($left[0]) . ' à répartir.';
    elseif (isset(FIXED_MODES[$mode]) && $value <= 0) $error = 'Indiquez le montant à payer ' . FIXED_MODES[$mode] . '.';
    elseif ($mode === 'ponctuel' && $value <= 0) $error = 'Indiquez le montant prévu.';
    elseif ($mode === 'ponctuel' && $since === '') $error = 'Indiquez la date prévue.';
    elseif ($since !== '' && !valid_date($since)) $error = 'Date de début invalide.';
    else {
        $_POST['account_id'] = input('account_id');
        $acc = account_from_input($uid, $cur);
        if ($acc && (!($a = find_owned('accounts', $acc, $uid)) || $a['currency'] !== $cur)) $acc = null;
        $data = ['name' => mb_substr($name, 0, 120), 'first_name' => $first ?: null, 'last_name' => $last ?: null, 'role' => $role ?: null, 'is_person' => input('kind') === 'depense' ? 0 : 1, 'envelope' => $env, 'share_mode' => $mode, 'share_value' => $mode === 'aucune' ? null : $value,
            'share_currency' => $cur, 'activity_id' => count($aids) === 1 ? $aids[0] : null, 'activity_ids' => $aids ? implode(',', $aids) : null, 'per_activity' => count($aids) > 1 && input('per_activity') === '1' ? 1 : 0, 'account_id' => $acc,
            'share_since' => $mode === 'aucune' ? null : ($since ?: date('Y-m-01')), 'parent_id' => $parent['id'] ?? null];
        if ($b) update('beneficiaries', $data, $bid); else insert('beneficiaries', $data + ['user_id' => $uid]);
        flash('Ligne de budget enregistrée.');
        redirect(url('engagements'));
    }
}

$month = (string) input('m', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));
$overview = shares_overview($uid, $month);
$ovById = [];
foreach ($overview as $o) $ovById[(int) $o['b']['id']] = $o;

/** Lien « Payer » prérempli pour une ligne du budget. */
function pay_url(array $b, array $s, string $month): string
{
    $c = $s['currency'];
    $amt = $c === 'USD' ? number_format(ceil($s['remaining'] * 100) / 100, 2, ',', '') : (string) ceil($s['remaining']);
    $aids = line_activities($b) ?? [];
    return url('depense', array_filter(['envelope' => $b['envelope'], 'beneficiary_id' => $b['id'], 'activity_id' => count($aids) === 1 ? $aids[0] : null,
        'account_id' => $b['account_id'], 'amount' => $amt, 'currency' => $c, 'note' => $b['name'] . ($b['share_mode'] === 'ponctuel' ? '' : ' · ' . month_fr($month))]));
}

/**
 * Répartition d'une ligne dans sa carte : cercle de couleurs (ce qui reste à la ligne + chaque subdivision, total 100 %)
 * et la liste des subdivisions, chacune dépliable si elle est elle-même subdivisée.
 */
function render_split(array $b, array $ovById, string $month, int $depth = 0): string
{
    $kids = line_children($b);
    if (!$kids) return '';
    $palette = ['#6366f1', '#f59e0b', '#10b981', '#ec4899', '#0ea5e9', '#8b5cf6', '#ef4444', '#14b8a6'];
    $keep = max(0.0, 100 - children_pct($b));
    $total = array_sum(array_map(fn($k) => (float) $k['share_value'], $kids));
    $segs = [];
    $at = 0.0;
    foreach ($kids as $i => $k) {
        $w = (float) $k['share_value'];
        $segs[] = $palette[$i % count($palette)] . ' ' . round($at, 2) . '% ' . round($at + $w, 2) . '%';
        $at += $w;
    }
    if ($keep > 0.004) $segs[] = 'var(--line) ' . round($at, 2) . '% 100%';
    $c = $ovById[(int) $b['id']]['s']['currency'] ?? 'FC';
    $h = '<div class="rep' . ($depth ? ' rep-sub' : '') . '">';
    $h .= '<div class="rep-head"><div class="rep-donut" style="background:conic-gradient(' . implode(',', $segs) . ')"><span><b>' . e(number_format(min(100, $total), 0, ',', ' ')) . ' %</b><small>réparti</small></span></div>';
    $h .= '<div class="rep-title"><b>' . ($depth ? 'Subdivisé en' : 'Répartition de cette part') . '</b><small class="muted">'
        . ($total > 100.004 ? '<span class="neg">Attention : plus de 100 %</span>' : ($keep > 0.004 ? e(number_format($keep, 1, ',', ' ')) . ' % reste à « ' . e($b['name']) . ' »' : 'Tout est réparti'))
        . '</small></div></div><ul class="rep-list">';
    foreach ($kids as $i => $k) {
        $o = $ovById[(int) $k['id']] ?? null;
        $sk = $o['s'] ?? null;
        $sub = render_split($k, $ovById, $month, $depth + 1);
        $row = '<span class="dot" style="background:' . $palette[$i % count($palette)] . '"></span><span class="grow"><b>' . e($k['name']) . '</b> <small class="muted">' . e((string) ((float) $k['share_value'] + 0)) . ' %</small>'
            . ($sk ? '<br><small class="muted">' . money($sk['base'] ?? $sk['due'], $sk['currency']) . (!empty($sk['by_pct']) ? ' à ce jour' : ' ce mois') . ($sk['status'] === 'reparti' ? ' · réparti' : ' · reste ' . money(max(0, $sk['remaining']), $sk['currency'])) . '</small>' : '') . '</span>';
        $acts = '<a class="btn btn-ghost btn-xs" href="' . e(url('engagements', ['modifier' => $k['id']])) . '#form" aria-label="Modifier">' . icon('edit') . '</a>';
        if ($sk && $sk['remaining'] > 0.004 && $sk['status'] !== 'reparti') $acts .= '<a class="btn btn-primary btn-xs" href="' . e(pay_url($k, $sk, $month)) . '">Payer</a>';
        $more = $sub . (line_depth($k) < MAX_SUB_LEVELS ? '<a class="btn btn-ghost btn-xs" href="' . e(url('engagements', ['type' => 'depense', 'share_mode' => 'part_de', 'parent_id' => $k['id']])) . '#form">' . icon('plus') . 'Subdiviser « ' . e($k['name']) . ' »</a>' : '');
        $h .= '<li><details' . ($sub ? ' open' : '') . '><summary>' . $row . '<span class="rep-acts">' . $acts . '</span></summary>' . $more . '</details></li>';
    }
    return $h . '</ul></div>';
}
/**
 * Carte compacte d'une ligne subdivisée : sa part totale, puis une ligne par prélèvement (dîme, œuvre sociale et sa répartition…)
 * et ce que la personne garde, chacun avec son montant et son bouton « Payer ».
 */
function render_tree(array $b, array $ovById, string $month): string
{
    $palette = ['#6366f1', '#f59e0b', '#10b981', '#ec4899', '#0ea5e9', '#8b5cf6', '#ef4444', '#14b8a6'];
    $s = $ovById[(int) $b['id']]['s'];
    $c = $s['currency'];
    $keepPct = max(0.0, 100 - children_pct($b));
    $gross = $keepPct > 0.004 ? $s['base'] / ($keepPct / 100) : 0.0;
    $rows = [];
    $sorted = function (array $line): array { $k = array_values(line_children($line)); usort($k, fn($x, $y) => (float) $y['share_value'] <=> (float) $x['share_value']); return $k; };
    if ($gross <= 0) {   // tout est réparti : la part totale est la somme des prélèvements directs
        foreach (line_children($b) as $k) {
            $sk = $ovById[(int) $k['id']]['s'] ?? null;
            $kk = max(0.0, 100 - children_pct($k));
            if ($sk) $gross += $kk > 0.004 ? $sk['base'] / ($kk / 100) : 0;
        }
    }
    // De haut en bas : chaque prélèvement vaut son % de la part de la ligne au-dessus.
    $walk = function (array $line, float $lineGross, int $depth, ?string $color) use (&$walk, &$rows, $palette, $sorted) {
        foreach ($sorted($line) as $i => $k) {
            $g = $lineGross * (float) $k['share_value'] / 100;
            $col = $depth === 0 ? $palette[$i % count($palette)] : $color;
            $rows[] = [$k, $depth, $col, $g];
            $walk($k, $g, $depth + 1, $col);
        }
    };
    $walk($b, $gross, 0, null);
    $segs = []; $at = 0.0;
    foreach ($sorted($b) as $i => $k) { $w = (float) $k['share_value']; $segs[] = $palette[$i % count($palette)] . ' ' . round($at, 2) . '% ' . round($at + $w, 2) . '%'; $at += $w; }
    if ($at < 99.995) $segs[] = 'var(--primary) ' . round($at, 2) . '% 100%';
    $label = !empty($s['by_pct']) ? ($month === date('Y-m') ? 'Sa part à ce jour' : 'Sa part du mois') : 'Sa part du mois';
    $h = '<div class="tree-head"><div class="rep-donut" style="background:conic-gradient(' . implode(',', $segs) . ')"><span><b>' . e(pct_txt($keepPct)) . '</b><small>gardé</small></span></div>'
        . '<div><small class="muted">' . e($label) . '</small><div class="tree-total">' . money($gross, $c) . '</div>'
        . (!empty($s['by_pct']) && $month === date('Y-m') && $s['due'] > 0 ? '<small class="muted">Estimation du mois : environ ' . money($keepPct > 0.004 ? $s['due'] / ($keepPct / 100) : 0, $c) . '</small>' : '') . '</div></div>';
    $row = function (array $line, array $sl, int $depth, string $color, string $name, float $pct, float $amt) use ($month): string {
        $isKeep = $color === 'var(--primary)';
        $split = $sl['status'] === 'reparti';
        $acts = '';
        if (!$isKeep) $acts .= '<a class="btn btn-ghost btn-xs" href="' . e(url('engagements', ['modifier' => $line['id']])) . '#form" aria-label="Modifier « ' . e($line['name']) . ' »">' . icon('edit') . '</a>';
        if ($sl['remaining'] > 0.004 && $sl['status'] !== 'reparti') $acts .= '<a class="btn btn-primary btn-xs" href="' . e(pay_url($line, $sl, $month)) . '">Payer</a>';
        elseif ($sl['status'] === 'paye') $acts .= '<span class="chip" style="--c:#10b981">Payé</span>';
        $sub = $split ? '<small class="muted">réparti ci-dessous</small>'
            : (line_children($line) && !$isKeep ? '<small class="muted">dont ' . money($sl['base'], $sl['currency']) . ' pour la ligne</small>'
            : ($sl['paid'] > 0.004 && $sl['remaining'] > 0.004 ? '<small class="muted">payé ' . money($sl['paid'], $sl['currency']) . ' · reste ' . money($sl['remaining'], $sl['currency']) . '</small>' : ''));
        return '<li class="tree-row d' . $depth . ($isKeep ? ' keep' : '') . '"><span class="dot" style="background:' . e($color) . '"></span>'
            . '<span class="grow"><b>' . e($name) . '</b> <small class="muted">' . e(pct_txt($pct)) . '</small>' . ($sub ? '<br>' . $sub : '') . '</span>'
            . '<span class="tree-amt">' . money($amt, $sl['currency']) . '</span><span class="rep-acts">' . $acts . '</span></li>';
    };
    $h .= '<ul class="tree">';
    if ($keepPct > 0.004) $h .= $row($b, $s, 0, 'var(--primary)', 'Garde pour ' . ($b['first_name'] ?: $b['name']), $keepPct, $s['base']);
    foreach ($rows as [$k, $depth, $col, $g]) {
        $sk = $ovById[(int) $k['id']]['s'] ?? null;
        if (!$sk) continue;
        $h .= $row($k, $sk, $depth, $col, $k['name'], (float) $k['share_value'], $g);
    }
    return $h . '</ul><p class="muted" style="font-size:12px;margin:8px 0 0">Les % des lignes décalées sont pris dans la ligne au-dessus. Chaque montant se paie séparément.</p>';
}
$filter = (string) input('env', '');
if ($filter !== '' && !isset($spendable[$filter])) $filter = '';
$editId = int_input('modifier');
$isNew = isset($_GET['nouveau']);
$allAccounts = user_accounts($uid, true);

// Par enveloppe : attribué ce mois, engagé (prévu), reste libre — en FC et en USD séparément
$byEnv = [];
foreach ($spendable as $k => $_) {
    foreach (array_keys(CURRENCIES) as $c) {
        $byEnv[$k][$c] = ['alloc' => envelope_allocated($uid, $k, null, $c, $from, $to), 'engaged' => 0.0, 'paid' => 0.0, 'left' => 0.0];
    }
}
$period = (string) input('per', 'mois');
if (!isset(BUDGET_PERIODS[$period])) $period = 'mois';
$refDate = $month === date('Y-m') ? today() : $from;
[$pFrom, $pTo] = $period === 'tout' ? [first_activity_date($uid), today()] : period_bounds($period, $refDate);
if ($period !== 'mois') $byEnv = budget_period($uid, $pFrom, $pTo);
foreach ($period === 'mois' ? $overview : [] as $o) {
    $r = &$byEnv[$o['b']['envelope']][$o['s']['currency']];
    $r['engaged'] += ($o['s']['base'] ?? $o['s']['due']) + max(0, $o['s']['arrears']);
    $r['paid'] += $o['s']['paid'];
    $r['left'] += max(0, $o['s']['remaining']);
    unset($r);
}
const BUDGET_STATUS = ['prevu' => ['Prévu', '#64748b'], 'partiel' => ['Payé en partie', '#f59e0b'], 'paye' => ['Payé', '#10b981'], 'reparti' => ['Entièrement réparti', '#6366f1']];
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<form method="get" style="margin-bottom:8px">
  <input type="hidden" name="p" value="engagements"><input type="hidden" name="env" value="<?= e($filter) ?>">
  <input type="month" name="m" value="<?= e($month) ?>" onchange="this.form.submit()" style="max-width:200px">
</form>

<p class="muted" style="margin:0 0 10px;font-size:14px"><b>1. Reçu</b> : chaque entrée est répartie dans les enveloppes. <b>2. Prévu</b> : ce que vous avez prévu de payer (salaires, parts, loyer, réparation…), l'argent est mis de côté. <b>3. Payé</b> : le jour où vous payez, la dépense réelle est enregistrée et la ligne passe à « Payé ». <b>Libre</b> = reçu moins prévu.</p>

<div class="filters">
  <?php foreach (BUDGET_PERIODS as $k => $lbl): ?><a class="pill <?= $period === $k ? 'on' : '' ?>" href="<?= e(url('engagements', array_filter(['m' => $month, 'per' => $k, 'env' => $filter ?: null]))) ?>"><?= e($k === 'mois' ? month_fr($month) : ($k === 'annee' ? 'Année ' . substr($refDate, 0, 4) : $lbl)) ?></a><?php endforeach; ?>
</div>
<?php if ($period === 'tout'): ?><p class="muted" style="margin:-4px 0 8px;font-size:13px">Depuis le début (<?= e(date_fr($pFrom)) ?>) jusqu'à aujourd'hui : tout ce qui a été reçu, prévu et payé.</p>
<?php elseif ($period !== 'mois'): ?><p class="muted" style="margin:-4px 0 8px;font-size:13px">Du <?= e(date_fr($pFrom)) ?> au <?= e(date_fr($pTo)) ?> : prévu selon le montant par jour, semaine, mois ou an de chaque ligne.</p><?php endif; ?>
<div class="card budget">
  <?php foreach ($byEnv as $k => $byCur): foreach ($byCur as $c => $v): if ($c === 'USD' && $v['alloc'] == 0 && $v['engaged'] == 0) continue;
    $free = $v['alloc'] - $v['engaged']; $base = max($v['alloc'], $v['engaged'], 0.01);
    $wPaid = min(100, $v['paid'] / $base * 100); $wLeft = min(100 - $wPaid, $v['left'] / $base * 100); ?>
  <div class="budget-row" style="--c:<?= ENVELOPES[$k]['color'] ?>">
    <div class="top"><b><?= e(ENVELOPES[$k]['label']) ?><?= $c === 'USD' ? ' ($)' : '' ?></b><span>Reçu <?= money($v['alloc'], $c) ?></span></div>
    <div class="bar"><i class="paid" style="width:<?= round($wPaid, 1) ?>%"></i><i class="left" style="width:<?= round($wLeft, 1) ?>%"></i></div>
    <div class="legend">
      <span>Prévu <b><?= money($v['engaged'], $c) ?></b></span><span><i class="dot paid"></i>Payé <b><?= money($v['paid'], $c) ?></b></span>
      <span><i class="dot left"></i>À payer <b><?= money($v['left'], $c) ?></b></span><span>Libre <b class="<?= $free < 0 ? 'neg' : '' ?>"><?= money($free, $c) ?></b></span>
    </div>
  </div>
  <?php endforeach; endforeach; ?>
</div>

<h2 id="cercles">Qui prend quoi dans chaque enveloppe</h2>
<?php
$cerActs = array_filter($acts, fn($a) => empty($a['archived']));
$cer = isset($_GET['cer']) ? ((int) $_GET['cer'] ?: null) : null;
if (!isset($_GET['cer']) && $cerActs) {   // par défaut : l'activité qui a le plus de lignes
    $cnt = []; foreach ($overview as $o) foreach ($cerActs as $id => $_) if (line_covers($o['b'], (int) $id)) $cnt[$id] = ($cnt[$id] ?? 0) + 1;
    arsort($cnt); $cer = $cnt ? (int) array_key_first($cnt) : (int) array_key_first($cerActs);
}
if ($cer && !isset($cerActs[$cer])) $cer = null;
?>
<?php if (count($cerActs) > 1): ?>
<div class="filters">
  <?php foreach ($cerActs as $id => $a): ?><a class="pill <?= $cer === (int) $id ? 'on' : '' ?>" href="<?= e(url('engagements', array_filter(['m' => $month, 'per' => $period, 'env' => $filter ?: null, 'cer' => $id]))) ?>#cercles"><?= e($a['name']) ?></a><?php endforeach; ?>
  <a class="pill <?= $cer === null ? 'on' : '' ?>" href="<?= e(url('engagements', array_filter(['m' => $month, 'per' => $period, 'env' => $filter ?: null, 'cer' => '0'], fn($v) => $v !== null && $v !== ''))) ?>#cercles">Toutes (en montant)</a>
</div>
<?php endif; ?>
<div class="donut-cards">
<?php foreach (ENVELOPES as $k => $env): if ($filter !== '' && $filter !== $k) continue;
  foreach (array_keys(CURRENCIES) as $cc):
    if ($k === 'benefice') {
        $bb = []; foreach (envelope_balances($uid) as $aid => $byCur) if (isset($acts[$aid]) && (!$cer || $cer === (int) $aid) && ($byCur[$cc]['benefice'] ?? 0) > 0) $bb[$aid] = $byCur[$cc]['benefice'];
        if (!$bb && $cc !== 'FC') continue;
        $tot = array_sum($bb);
        $parts = []; foreach ($bb as $aid => $v) $parts[] = ['label' => $acts[$aid]['name'], 'pct' => $v / $tot * 100, 'color' => $acts[$aid]['color'], 'note' => money($v, $cc)];
        $html = $bb ? donut($parts, money($tot, $cc), 'épargné', null) : '<p class="muted" style="margin:0">Pas encore d\'épargne.</p>';
        $hint = $cer ? 'Épargne de ' . $acts[$cer]['name'] . '. On n\'y dépense jamais.' : 'Ton épargne, par activité. On n\'y dépense jamais.';
    } else {
        [$parts, $exp] = envelope_split($uid, $k, $cc, $month, $overview, $cer);
        if (!$parts && $cc !== 'FC') continue;
        $used = array_sum(array_column($parts, 'pct'));
        $html = donut($parts, pct_txt(min(999, $used)), 'prévu', 'Libre');
        $hint = ($exp > 0 ? 'Sur environ ' . money($exp, $cc) . ' attendus ce mois' : 'Pas encore d\'entrées ce mois') . ($cer ? ' dans ' . $acts[$cer]['name'] : ', toutes activités') . '.';
    } ?>
  <div class="card" style="--c:<?= $env['color'] ?>">
    <h3><span class="tile" style="background:<?= $env['color'] ?>"><?= icon($env['icon']) ?></span><?= e($env['label']) ?><?= $cc === 'USD' ? ' ($)' : '' ?></h3>
    <?= $html ?>
    <p class="muted" style="font-size:12px;margin:8px 0 0"><?= e($hint) ?></p>
  </div>
<?php endforeach; endforeach; ?>
</div>

<div class="filters">
  <a class="pill <?= $filter === '' ? 'on' : '' ?>" href="<?= e(url('engagements', ['m' => $month, 'per' => $period])) ?>">Toutes les enveloppes</a>
  <?php foreach ($spendable as $k => $env): ?><a class="pill <?= $filter === $k ? 'on' : '' ?>" href="<?= e(url('engagements', ['m' => $month, 'per' => $period, 'env' => $k])) ?>"><?= e($env['label']) ?></a><?php endforeach; ?>
</div>

<?php $shown = array_filter($overview, fn($o) => ($filter === '' || $o['b']['envelope'] === $filter) && !($o['b']['share_mode'] === 'part_de' && line_root($o['b']))); ?>
<?php if (!$shown): ?>
  <div class="card"><?= empty_state('users', "Rien de prévu ici. Exemples : Justice, 10 % de la Rémunération de sa moto ; un loyer de 300 000 FC par mois ; une réparation de 150 000 FC le 15.") ?></div>
<?php endif; ?>

<div class="row2" style="margin-bottom:6px">
  <a class="btn btn-primary btn-sm" href="<?= e(url('engagements', ['type' => 'personne'])) ?>#form"><?= icon('users') ?>Ajouter une personne</a>
  <a class="btn btn-ghost btn-sm" href="<?= e(url('engagements', ['type' => 'depense'])) ?>#form"><?= icon('plus') ?>Autre dépense prévue</a>
</div>
<?php usort($shown, fn($x, $y) => [(bool) line_children($y['b']), $y['s']['base'] ?? $y['s']['due']] <=> [(bool) line_children($x['b']), $x['s']['base'] ?? $x['s']['due']]);
$groups = ['Équipe : paie de chacun' => array_filter($shown, fn($o) => is_person_line($o['b'])),
    'Autres dépenses prévues' => array_filter($shown, fn($o) => !is_person_line($o['b']))];
foreach ($groups as $gTitle => $gItems): if (!$gItems) continue; ?>
<h2 id="<?= str_starts_with($gTitle, 'Équipe') ? 'equipe' : 'autres' ?>"><?= e($gTitle) ?></h2>
<?php foreach ($gItems as $o): $b = $o['b']; $s = $o['s']; $c = $s['currency']; $envInfo = ENVELOPES[$b['envelope']]; $st = BUDGET_STATUS[$s['status']]; $once = $b['share_mode'] === 'ponctuel'; $split = $s['status'] === 'reparti'; ?>
<div class="card">
  <div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <span class="tile" style="background:<?= $envInfo['color'] ?>"><?= icon($envInfo['icon']) ?></span>
    <div style="flex:1;min-width:0"><strong style="font-size:16px"><?= e($b['name']) ?></strong><?= $b['role'] ? ' <small class="muted">· ' . e($b['role']) . '</small>' : '' ?><br>
      <span class="chip" style="--c:<?= $st[1] ?>;margin:2px 0"><?= e($st[0]) ?></span><br>
      <small><?= e(line_label($b)) ?>
      · <?= e(line_activity_names($b, $acts)) ?></small></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('engagements', ['modifier' => $b['id']])) ?>#form" aria-label="Modifier"><?= icon('edit') ?></a>
  </div>
  <div class="alert" style="background:var(--bg);color:var(--ink);margin-bottom:10px"><?= icon('wallet') ?><span>À prendre dans <b><?= e($envInfo['label']) ?></b><?= line_activities($b) ? ' de ' . e(line_activity_names($b, $acts)) : '' ?>, depuis <b><?= e($allAccounts[$b['account_id']]['name'] ?? 'le compte de votre choix') ?></b>.</span></div>
  <?php if (!$once && line_children($b)): ?>
  <?= render_tree($b, $ovById, $month) ?>
  <?php elseif ($split): ?>
  <p class="muted" style="font-size:14px;margin:4px 0 0">Toute cette part est répartie entre <?= e(implode(', ', array_column(line_children($b), 'name'))) ?> : chaque ligne se paie séparément, juste en dessous.</p>
  <?php else: ?>
  <?php if ($once): ?>
  <div class="stats">
    <div class="stat"><small>Prévu le</small><strong><?= e(date_fr($b['share_since'])) ?></strong></div>
    <div class="stat"><small>Montant prévu</small><strong><?= money(line_value($b), $c) ?></strong></div>
    <div class="stat"><small>Déjà payé</small><strong><?= money(line_value($b) - $s['remaining'], $c) ?></strong></div>
  </div>
  <?php else: ?>
  <div class="stats">
    <div class="stat"><small>Par jour</small><strong><?= money($s['per_day'], $c) ?></strong></div>
    <div class="stat"><small><?= !isset(FIXED_MODES[$b['share_mode']]) ? 'Estimation du mois' : 'Par mois' ?></small><strong><?= money($s['due'], $c) ?></strong></div>
    <div class="stat"><small>Acquis à ce jour</small><strong><?= money($s['earned'], $c) ?></strong></div>
    <div class="stat"><small>Déjà payé</small><strong><?= money($s['paid'], $c) ?></strong></div>
  </div>
  <p class="muted" style="font-size:13px;margin:10px 0 0"><?php $eq = line_equivalents($b, $s); ?><?= !isset(FIXED_MODES[$b['share_mode']]) ? 'Environ' : 'Soit' ?> <b><?= money($eq[0], $c) ?></b> par jour · <b><?= money($eq[1], $c) ?></b> par semaine · <b><?= money($eq[2], $c) ?></b> par mois · <b><?= money($eq[3], $c) ?></b> par an</p>
  <?php if (!empty($s['by_pct']) && $month === date('Y-m')): ?><p class="muted" style="font-size:13px;margin:6px 0 0">L'estimation suppose que les entrées continuent au même rythme jusqu'à la fin du mois. Vous ne devez que l'<b>acquis à ce jour</b>, calculé sur ce qui est vraiment entré<?= line_children($b) ? ', après les sous-parts' : '' ?>.</p><?php endif; ?>
  <?php endif; ?>
  <?php if (isset(FIXED_MODES[$b['share_mode']])): ?>
    <p class="muted" style="font-size:13px;margin:10px 0 0"><?= $s['pct'] !== null ? 'Équivaut à environ <b>' . e(number_format($s['pct'], 1, ',', ' ')) . ' %</b> de « ' . e($envInfo['label']) . ' »' . (line_activities($b) ? (count(line_activities($b)) > 1 ? ' de ces activités' : ' de cette activité') : '') . ' (d\'après les entrées du mois).' : "Pas encore d'entrées ce mois pour calculer le pourcentage équivalent." ?></p>
  <?php endif; ?>
  <?php if (!$once && abs($s['arrears']) > 0.004): ?><p class="muted" style="font-size:13px;margin:6px 0 0">Reste des mois précédents : <b><?= money($s['arrears'], $c) ?></b></p><?php endif; ?>
  <div style="display:flex;align-items:center;justify-content:space-between;margin-top:12px;gap:10px">
    <div><small class="muted"><?= $once ? 'Reste à payer' : (!empty($s['by_pct']) ? ($month === date('Y-m') ? 'À payer à ce jour' : 'Reste à payer') : 'Reste à payer fin ' . e(MONTHS_FR[(int) substr($month, 5)])) ?></small><div style="font-size:20px;font-weight:750"><?= money(max(0, $s['remaining']), $c) ?></div></div>
    <?php if ($s['remaining'] > 0.004):
      $amt = $c === 'USD' ? number_format(ceil($s['remaining'] * 100) / 100, 2, ',', '') : (string) ceil($s['remaining']); ?>
    <a class="btn btn-primary" href="<?= e(url('depense', array_filter(['envelope' => $b['envelope'], 'beneficiary_id' => $b['id'], 'activity_id' => count(line_activities($b) ?? []) === 1 ? line_activities($b)[0] : null,
        'account_id' => $b['account_id'], 'amount' => $amt, 'currency' => $c, 'note' => $b['name'] . ($once ? '' : ' · ' . month_fr($month))]))) ?>"><?= icon('out') ?>Payer</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?= ($once || !line_children($b)) ? render_split($b, $ovById, $month) : '' ?>
  <?php if (in_array($b['share_mode'], PARENT_MODES, true) && line_depth($b) < MAX_SUB_LEVELS): ?>
  <a class="btn btn-ghost btn-sm btn-block" style="margin-top:10px" href="<?= e(url('engagements', ['type' => 'depense', 'share_mode' => 'part_de', 'parent_id' => $b['id']])) ?>#form"><?= icon('pie') ?><?= line_children($b) ? 'Ajouter une subdivision' : 'Subdiviser cette part (dîme, dons…)' ?></a>
  <?php endif; ?>
  <?php if ($b['share_mode'] !== 'part_de' && count($acts) > 1): ?>
  <details class="copy-line"><summary class="btn btn-ghost btn-sm btn-block"><?= icon('plus') ?>Copier vers une autre activité</summary>
    <form method="post" action="<?= e(url('engagements')) ?>" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
      <p class="muted" style="font-size:13px;margin:0 0 8px">Copie cette ligne<?= line_children($b) ? ' et ses prélèvements' : '' ?> pour l'activité choisie ; vous pourrez ensuite la modifier.</p>
      <div class="checks"><?php foreach ($acts as $a): if (in_array((int) $a['id'], line_activities($b) ?? [], true)) continue; ?>
        <label class="check"><input type="checkbox" name="copy_acts[]" value="<?= $a['id'] ?>"> <?= e($a['name']) ?></label><?php endforeach; ?></div>
      <button class="btn btn-primary btn-sm btn-block" name="action" value="copier" style="margin-top:10px">Copier</button></form></details>
  <?php endif; ?>
</div>
<?php endforeach; endforeach; ?>

<?php
$edit = $editId ? find_owned('beneficiaries', $editId, $uid) : null;
$f = $edit ?? ['id' => null, 'name' => '', 'first_name' => '', 'last_name' => '', 'role' => '', 'envelope' => $filter ?: 'remuneration', 'share_mode' => 'mensuel', 'share_value' => '', 'share_currency' => 'FC',
    'activity_id' => null, 'activity_ids' => null, 'per_activity' => 0, 'parent_id' => null, 'account_id' => null, 'share_since' => date('Y-m-01'), 'archived' => 0];
$kind = $edit ? (is_person_line($edit) ? 'personne' : 'depense') : ((string) input('type', input('kind', 'personne')) === 'depense' ? 'depense' : 'personne');
if (!$edit && !isset($_REQUEST['envelope'])) $f['envelope'] = $filter ?: ($kind === 'personne' ? 'remuneration' : 'fonctionnement');
$selEnv = (string) input('envelope', $f['envelope']);
?>
<?php $prefParent = !$edit && input('share_mode') === 'part_de' && ($ppid = int_input('parent_id')) && ($pp = find_owned('beneficiaries', $ppid, $uid)) ? $pp : null; ?>
<h2 id="form"><?= $edit ? 'Modifier « ' . e($edit['name']) . ' »' : ($prefParent ? 'Prélever dans la part de « ' . e($prefParent['name']) . ' »' : ($kind === 'personne' ? 'Ajouter une personne et sa paie' : 'Prévoir une dépense')) ?></h2>
<form method="post" class="card kind-form" action="<?= e(url('engagements')) ?>">
  <div class="checks">
    <label class="check"><input type="radio" name="kind" value="personne" <?= $kind === 'personne' ? 'checked' : '' ?>> Une personne à payer</label>
    <label class="check"><input type="radio" name="kind" value="depense" <?= $kind === 'depense' ? 'checked' : '' ?>> Une autre dépense</label>
  </div>
  <?= csrf_field() ?>
  <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
  <div class="only-person">
  <div class="row2">
    <?= field_input('first_name', 'Prénom', input('first_name', $f['first_name'] ?? ''), 'text', ['placeholder' => 'Ex. : Justice', 'maxlength' => 60]) ?>
    <?= field_input('last_name', 'Nom', input('last_name', $kind === 'personne' ? ($f['last_name'] ?? '') : ''), 'text', ['placeholder' => 'Ex. : Kabongo', 'maxlength' => 80]) ?>
  </div>
  <?= field_input('role', 'Rôle (facultatif)', input('role', $f['role'] ?? ''), 'text', ['list' => 'roles', 'placeholder' => 'Ex. : Manager, Apporteur d\'affaires…', 'maxlength' => 80]) ?>
  <datalist id="roles"><?php foreach (BENEFICIARY_ROLES as $r): ?><option value="<?= e($r) ?>"><?php endforeach; ?></datalist>
  <h3 style="margin:6px 0 10px;font-size:15px">Sa paie</h3>
  </div>
  <div class="only-charge">
  <?= field_input('charge_name', 'Quelle dépense ?', input('charge_name', $kind === 'depense' ? $f['name'] : ''), 'text', ['placeholder' => $prefParent ? 'Ex. : Dîme, Famille, Œuvres caritatives…' : 'Ex. : Loyer du dépôt, réparation moto, vignette…', 'maxlength' => 120]) ?>
  </div>
  <div class="not-part">
  <div class="field"><span>Dans quelle enveloppe ?</span></div>
  <div class="env-pick">
    <?php foreach ($spendable as $code => $env): ?>
    <label style="--c:<?= $env['color'] ?>"><input type="radio" name="envelope" value="<?= $code ?>" <?= $selEnv === $code ? 'checked' : '' ?>><span class="tile"><?= icon($env['icon']) ?></span><?= e($env['label']) ?></label>
    <?php endforeach; ?>
  </div>
  </div>
  <?= field_select('share_mode', 'Comment est-ce calculé ?', SHARE_MODES, input('share_mode', $f['share_mode'])) ?>
  <?php $parents = array_filter(all('SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 ORDER BY name', [$uid]),
      fn($p) => in_array($p['share_mode'], PARENT_MODES, true) && (int) $p['id'] !== (int) $f['id']);
  $po = ['' => 'Choisir la ligne'];
  foreach ($parents as $p) $po[$p['id']] = $p['name'] . ' (' . line_label($p) . ')'; ?>
  <div class="only-part"><?php if (!$parents): ?><p class="alert">Ajoutez d'abord la personne (ex. vous, Propriétaire, 45 % de la Rémunération) : vous pourrez ensuite prélever la dîme ou les dons dans sa part.</p><?php endif; ?><?= field_select('parent_id', 'Pris dans la part de…', $po, input('parent_id', $f['parent_id'] ?? '')) ?>
    <p class="muted" style="font-size:13px;margin-top:-6px">Ex. : la dîme, 10 % de la part du propriétaire. L'enveloppe, la devise et les activités sont celles de cette ligne, et sa part diminue d'autant.</p></div>
  <div class="row2">
    <?= field_input('share_value', 'Pourcentage ou montant', input('share_value', $f['share_value'] !== null && $f['share_value'] !== '' ? (float) $f['share_value'] + 0 : ''), 'text', ['inputmode' => 'decimal', 'placeholder' => 'Ex. : 10 ou 300 000']) ?>
    <div class="not-part"><?= field_select('share_currency', 'Devise', CURRENCIES, $f['share_currency']) ?></div>
  </div>
  <?php
  $leftData = ['env' => [], 'parent' => []];
  foreach ($spendable as $k => $_) foreach (array_keys(CURRENCIES) as $cc) $leftData['env'][$k][$cc] = array_map(fn($u) => round(100 - $u, 2), envelope_pct_used($uid, $k, $cc, $acts, (int) ($f['id'] ?? 0)));
  foreach ($parents as $p) $leftData['parent'][$p['id']] = round(100 - (float) scalar("SELECT COALESCE(SUM(share_value), 0) FROM beneficiaries WHERE parent_id = ? AND user_id = ? AND share_mode = 'part_de' AND archived = 0 AND id <> ?", [$p['id'], $uid, (int) ($f['id'] ?? 0)]), 2);
  ?>
  <p id="pct-left" class="pct-left" hidden></p>
  <script>
  (function () {
    var D = <?= json_encode($leftData) ?>, f = document.querySelector('.kind-form'), out = document.getElementById('pct-left');
    function fmt(x) { return (Math.round(x * 100) / 100).toString().replace('.', ',') + ' %'; }
    function upd() {
      var mode = f.share_mode.value, v = parseFloat((f.share_value.value || '0').replace(',', '.')) || 0, left = null, what = '';
      if (mode === 'part_de') { var pid = f.parent_id.value; if (pid && D.parent[pid] !== undefined) { left = D.parent[pid]; what = 'de cette part'; } }
      else if (mode === 'pourcentage') {
        var env = (f.querySelector('input[name=envelope]:checked') || {}).value, cur = f.share_currency.value, m = D.env[env] && D.env[env][cur];
        if (m) { var ids = [].map.call(f.querySelectorAll('input[name="activity_ids[]"]:checked'), function (c) { return c.value; }); if (!ids.length) ids = ['0'];
          left = Math.min.apply(null, ids.map(function (i) { return m[i] !== undefined ? m[i] : 100; })); what = 'de l\'enveloppe'; }
      }
      if (left === null) { out.hidden = true; return; }
      out.hidden = false; var after = left - v;
      out.className = 'pct-left ' + (after < -0.004 ? 'over' : (after < 0.004 ? 'full' : ''));
      out.textContent = after < -0.004 ? 'Trop : il ne reste que ' + fmt(left) + ' ' + what + ' (100 % au maximum).'
        : (v > 0 ? 'Après cette ligne, il restera ' + fmt(after) + ' ' + what + '.' : 'Il reste ' + fmt(left) + ' ' + what + ' à répartir.');
    }
    f.addEventListener('input', upd); f.addEventListener('change', upd); upd();
  })();
  </script>
  <div class="not-part">
  <?php $selActs = line_activities($f) ?? []; ?>
  <div class="field"><span>Sur quelle(s) activité(s) ? <small class="muted">(rien de coché = toutes)</small></span></div>
  <div class="checks">
    <?php foreach ($acts as $a): ?>
    <label class="check"><input type="checkbox" name="activity_ids[]" value="<?= $a['id'] ?>" <?= in_array((int) $a['id'], $selActs, true) ? 'checked' : '' ?>> <?= e($a['name']) ?></label>
    <?php endforeach; ?>
  </div>
  <?php if (count($acts) > 1): ?>
  <div class="field"><span>Si plusieurs activités sont cochées, le montant fixe est…</span></div>
  <div class="checks">
    <label class="check"><input type="radio" name="per_activity" value="0" <?= empty($f['per_activity']) ? 'checked' : '' ?>> pour l'ensemble</label>
    <label class="check"><input type="radio" name="per_activity" value="1" <?= !empty($f['per_activity']) ? 'checked' : '' ?>> pour chacune (additionné)</label>
  </div>
  <?php endif; ?>
  </div>
  <?= account_field("D'où prendre l'argent ?", $accounts, $f['account_id']) ?>
  <?= field_input('share_since', 'À partir du (ou date prévue si une seule fois)', $f['share_since'] ?: date('Y-m-01'), 'date') ?>
  <p class="muted" style="font-size:13px;margin-top:0">Pourcentage : part de l'enveloppe choisie (ex. Justice : 10 % des 50 % de la Rémunération de sa moto). % de la part d'une autre ligne : pris dans la part de quelqu'un (ex. dîme 10 % de la part du propriétaire), qui touche le reste. Montant par mois : l'application calcule le montant par jour et le pourcentage équivalent. Une seule fois : la ligne reste affichée jusqu'à ce qu'elle soit payée.</p>
  <button class="btn btn-primary btn-block"><?= icon('check') ?>Enregistrer</button>
</form>
<?php if ($edit): ?>
<form method="post" action="<?= e(url('engagements')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><button class="btn btn-ghost btn-block" name="action" value="archive"><?= $edit['archived'] ? 'Réactiver' : 'Retirer du budget (garder l\'historique)' ?></button>
  <button class="btn btn-ghost btn-block" style="color:#dc2626" name="action" value="supprimer" onclick="return confirm('Supprimer définitivement cette ligne ?')"><?= icon('x') ?>Supprimer cette ligne</button></form>
<?php endif; ?>

<?php $others = all("SELECT * FROM beneficiaries WHERE user_id = ? AND (share_mode = 'aucune' OR archived = 1) ORDER BY archived, name", [$uid]); if ($others): ?>
<h2>Sans montant prévu ou retirés</h2>
<div class="list">
<?php foreach ($others as $b): ?>
  <a href="<?= e(url('engagements', ['modifier' => $b['id']])) ?>#form" style="<?= $b['archived'] ? 'opacity:.5' : '' ?>"><span class="grow"><?= e($b['name']) ?><?= $b['role'] ? ' · ' . e($b['role']) : '' ?><br><small><?= e(env_label($b['envelope'])) ?><?= $b['archived'] ? ' · arrêté' : '' ?></small></span><span class="chev"><?= icon('chevron') ?></span></a>
<?php endforeach; ?>
</div>
<?php endif;
