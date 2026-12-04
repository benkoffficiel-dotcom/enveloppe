<?php
$acts = user_activities($uid, true);
$activityId = int_input('a');
if ($activityId && !isset($acts[$activityId])) $activityId = null;
$views = view_options($user);
$view = (string) input('vue', 'FC');
if (!isset($views[$view])) $view = 'FC';
$vc = view_currency($view);
$per = period_from_request();
$s = period_summary($uid, $activityId, $per['from'], $per['to']);
$ops = operations($uid, ['activity' => $activityId, 'from' => $per['from'], 'to' => $per['to']], 5000);
$scope = $activityId ? $acts[$activityId]['name'] : 'Toutes les activités';
$fname = 'enveloppes-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $per['label'] . '-' . $scope))) . '-' . date('Ymd');
$curs = array_keys(CURRENCIES);
$isConv = str_ends_with($view, '_tout');

if (input('format') === 'xlsx') {
    $head = ['Indicateur (' . $per['label'] . ' · ' . $scope . ')'];
    foreach ($curs as $c) $head[] = $c;
    if ($isConv) $head[] = $views[$view];
    $synth = [$head];
    foreach (summary_lines($s) as $label => $byCur) {
        $row = [$label];
        foreach ($curs as $c) $row[] = round((float) ($byCur[$c] ?? 0), 2);
        if ($isConv) $row[] = round(in_view($byCur, $view, $user), 2);
        $synth[] = $row;
    }
    $opRows = [['Date', 'Type', 'Activité', 'Enveloppe', 'Catégorie', 'Libellé / raison', 'Compte', 'Montant', 'Devise']];
    foreach ($ops as $o) {
        $opRows[] = [date_fr($o['date']), ['entree' => 'Entrée', 'depense' => 'Dépense', 'transfert' => 'Transfert'][$o['type']], $o['activity'], $o['envelope'], $o['category'], $o['label'], $o['account'], $o['amount'], $o['currency']];
    }
    $actRows = [['Activité', 'Devise', 'Entrées', 'Bénéfice', 'Rémunération prévue', 'Rémunération versée', 'Impôts prévus', 'Impôts payés', 'Fonctionnement prévu', 'Fonctionnement dépensé']];
    foreach ($s['activities'] as $a) {
        foreach ($curs as $c) {
            if (empty($a['ca'][$c]) && empty(array_filter(array_map(fn($x) => $x[$c] ?? 0, $a['spent'] ?? [])))) continue;
            $actRows[] = [$a['name'], $c, (float) ($a['ca'][$c] ?? 0), (float) ($a['alloc']['benefice'][$c] ?? 0),
                (float) ($a['alloc']['remuneration'][$c] ?? 0), (float) ($a['spent']['remuneration'][$c] ?? 0),
                (float) ($a['alloc']['impots'][$c] ?? 0), (float) ($a['spent']['impots'][$c] ?? 0),
                (float) ($a['alloc']['fonctionnement'][$c] ?? 0), (float) ($a['spent']['fonctionnement'][$c] ?? 0)];
        }
    }
    $benRows = [['Bénéficiaire', 'Devise', 'Rémunération versée']];
    foreach ($s['beneficiaries'] as $b) $benRows[] = [$b['name'], $b['currency'], (float) $b['s']];
    $data = xlsx_build(['Synthèse' => $synth, 'Opérations' => $opRows, 'Par activité' => $actRows, 'Rémunérations' => $benRows]);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fname . '.xlsx"');
    header('Content-Length: ' . strlen($data));
    echo $data;
    exit;
}

// PDF
$pdf = new SimplePdf();
$pdf->addPage();
$pdf->rect(0, $pdf->h - 90, $pdf->w, 90, '0.024 0.373 0.275');
$pdf->text(40, $pdf->h - 45, 'Mes enveloppes', 20, true, '1 1 1');
$pdf->text(40, $pdf->h - 68, $per['label'] . ' · ' . $scope . ' · ' . $views[$view], 11, false, '0.88 0.9 1');
$pdf->text($pdf->w - 40, $pdf->h - 68, 'Édité le ' . date('d/m/Y H:i'), 9, false, '0.88 0.9 1', 'R');
$pdf->y = $pdf->h - 120;
$pdf->text(40, $pdf->y, 'Synthèse', 13, true);
$pdf->y -= 20;
$cols = [['Indicateur', 255, 'L']];
$showCurs = $isConv ? [] : $curs;
foreach ($showCurs as $c) $cols[] = [$c, 130, 'R'];
if ($isConv) $cols[] = [$views[$view], 260, 'R'];
$rows = [];
foreach (summary_lines($s) as $label => $byCur) {
    $r = [$label];
    foreach ($showCurs as $c) $r[] = money($byCur[$c] ?? 0, $c);
    if ($isConv) $r[] = money(in_view($byCur, $view, $user), $vc);
    $rows[] = $r;
}
$pdf->table($cols, $rows);
// Cercle : répartition des entrées de la période dans les 4 enveloppes
$alloc = array_map(fn($bc) => max(0.0, in_view($bc, $view, $user)), $s['allocated']);
$allocTot = array_sum($alloc);
if ($allocTot > 0) {
    if ($pdf->y < 190) $pdf->addPage();
    $pdf->text(40, $pdf->y, 'Répartition des entrées', 13, true);
    $cy = $pdf->y - 75;
    $rgb = fn(string $hex) => implode(' ', array_map(fn($i) => round(hexdec(substr($hex, $i, 2)) / 255, 3), [1, 3, 5]));
    $pdf->donut(110, $cy, 60, array_map(fn($k) => [$alloc[$k] / $allocTot, $rgb(ENVELOPES[$k]['color'])], array_keys(ENVELOPES)));
    $pdf->text(110, $cy - 4, money($allocTot, $vc), 9, true, '0 0 0', 'C');
    $ly = $cy + 40;
    foreach (ENVELOPES as $k => $env) {
        $pdf->rect(200, $ly - 2, 10, 10, $rgb($env['color']));
        $pdf->text(218, $ly, $env['label'] . ' : ' . pct_txt($alloc[$k] / $allocTot * 100) . ' · ' . money($alloc[$k], $vc), 10);
        $ly -= 22;
    }
    $pdf->y = $cy - 85;
}
if ($s['beneficiaries']) {
    $pdf->text(40, $pdf->y, 'Rémunérations versées', 13, true);
    $pdf->y -= 20;
    $pdf->table([['Bénéficiaire', 385, 'L'], ['Montant', 130, 'R']], array_map(fn($b) => [$b['name'], money($b['s'], $b['currency'])], $s['beneficiaries']));
}
if (!$activityId && $s['activities']) {
    if ($pdf->y < 150) $pdf->addPage();
    $pdf->text(40, $pdf->y, 'Par activité', 13, true);
    $pdf->y -= 20;
    $rows = [];
    foreach ($s['activities'] as $a) {
        foreach ($curs as $c) {
            if (empty($a['ca'][$c])) continue;
            $dep = 0; foreach ($a['spent'] ?? [] as $bc) $dep += $bc[$c] ?? 0;
            $rows[] = [$a['name'], money($a['ca'][$c], $c), money($a['alloc']['benefice'][$c] ?? 0, $c), money($a['spent']['remuneration'][$c] ?? 0, $c), money($dep, $c)];
        }
    }
    $pdf->table([['Activité', 155, 'L'], ['Entrées', 95, 'R'], ['Bénéfice', 90, 'R'], ['Rémun. versée', 90, 'R'], ['Dépenses', 85, 'R']], $rows);
}
if ($ops) {
    if ($pdf->y < 150) $pdf->addPage();
    $pdf->text(40, $pdf->y, 'Opérations', 13, true);
    $pdf->y -= 20;
    $rows = array_map(fn($o) => [date_fr($o['date']), $o['activity'], $o['type'] === 'entree' ? 'Entrée' : $o['envelope'], $o['label'], money($o['amount'], $o['currency'])], $ops);
    $pdf->table([['Date', 58, 'L'], ['Activité', 95, 'L'], ['Enveloppe', 95, 'L'], ['Libellé', 177, 'L'], ['Montant', 90, 'R']], $rows);
}
$data = $pdf->output();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $fname . '.pdf"');
header('Content-Length: ' . strlen($data));
echo $data;
exit;
