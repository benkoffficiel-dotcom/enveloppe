<?php
$title = 'Rapports';
$nav = 'rapports';
$acts = user_activities($uid, true);
$activityId = int_input('a');
if ($activityId && !isset($acts[$activityId])) $activityId = null;
$views = view_options($user);
$view = (string) input('vue', $_SESSION['vue'] ?? 'FC');
if (!isset($views[$view])) $view = 'FC';
$vc = view_currency($view);
$per = period_from_request();
$s = period_summary($uid, $activityId, $per['from'], $per['to']);
$lines = summary_lines($s);
$params = array_filter(['a' => $activityId, 'vue' => $view, 'periode' => $per['key'], 'du' => input('du'), 'au' => input('au')], fn($v) => $v !== null && $v !== '');
$qs = fn(array $p) => url('rapports', array_filter($p + $params, fn($v) => $v !== null && $v !== ''));
$benefitTotal = in_view(movements_by_envelope($uid, $activityId, null, $per['to'])['benefice'], $view, $user);
?>
<div class="filters">
<?php foreach (['mois' => 'Ce mois', 'mois_prec' => 'Mois dernier', 'annee' => 'Cette année', 'tout' => 'Tout'] as $k => $l): ?>
  <a class="pill <?= $per['key'] === $k ? 'on' : '' ?>" href="<?= e($qs(['periode' => $k, 'du' => null, 'au' => null])) ?>"><?= e($l) ?></a>
<?php endforeach; ?>
</div>
<form method="get" class="card" style="padding:12px">
  <input type="hidden" name="p" value="rapports"><input type="hidden" name="periode" value="perso"><input type="hidden" name="vue" value="<?= e($view) ?>">
  <div class="row2">
    <select name="a"><option value="">Toutes les activités</option><?php foreach ($acts as $a): ?><option value="<?= $a['id'] ?>" <?= $activityId == $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select>
    <select name="vue"><?php foreach ($views as $k => $l): ?><option value="<?= e($k) ?>" <?= $view === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  </div>
  <div class="row2" style="margin-top:8px"><input type="date" name="du" value="<?= e($per['from'] ?? '') ?>"><input type="date" name="au" value="<?= e($per['to'] ?? '') ?>"></div>
  <button class="btn btn-ghost btn-block" style="margin-top:8px">Afficher</button>
</form>

<section class="hero">
  <small><?= e($per['label']) ?> · <?= $activityId ? e($acts[$activityId]['name']) : 'Toutes les activités' ?></small>
  <div class="big"><?= money(in_view($s['revenue'], $view, $user), $vc) ?></div>
  <div class="hero-row">
    <div><small>Bénéfice de la période</small><strong><?= money(in_view($s['allocated']['benefice'], $view, $user), $vc) ?></strong></div>
    <div><small>Bénéfice accumulé total</small><strong><?= money($benefitTotal, $vc) ?></strong></div>
  </div>
</section>

<?php $alloc = array_map(fn($bc) => max(0.0, in_view($bc, $view, $user)), $s['allocated']); $allocTot = array_sum($alloc); if ($allocTot > 0): ?>
<div class="card">
  <h3 style="margin-top:0">Répartition des entrées</h3>
  <?= donut(array_map(fn($code) => ['label' => ENVELOPES[$code]['label'], 'pct' => ($alloc[$code] ?? 0) / $allocTot * 100, 'color' => ENVELOPES[$code]['color'], 'note' => money($alloc[$code] ?? 0, $vc)], array_keys(ENVELOPES)), money($allocTot, $vc), 'réparti', null) ?>
</div>
<?php endif; ?>

<div class="actions" style="margin-bottom:6px">
  <a class="btn btn-primary" style="flex:1" href="<?= e(url('export', $params + ['format' => 'xlsx'])) ?>"><?= icon('download') ?>Excel</a>
  <a class="btn btn-primary" style="flex:1" href="<?= e(url('export', $params + ['format' => 'pdf'])) ?>"><?= icon('file') ?>PDF</a>
</div>

<h2>Synthèse</h2>
<div class="card card-flat"><table class="t">
<?php foreach ($lines as $label => $byCur): ?>
  <tr><td><?= e($label) ?></td><td class="r"><b><?= money(in_view($byCur, $view, $user), $vc) ?></b></td></tr>
<?php endforeach; ?>
</table></div>

<?php if ($s['beneficiaries']): ?>
<h2>Rémunérations versées par personne</h2>
<div class="card card-flat"><table class="t">
<?php $byName = []; foreach ($s['beneficiaries'] as $b) $byName[$b['name']][$b['currency']] = (float) $b['s'];
foreach ($byName as $n => $byCur): ?><tr><td><?= e($n) ?></td><td class="r"><b><?= money(in_view($byCur, $view, $user), $vc) ?></b></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>

<?php if (!$activityId && $s['activities']): ?>
<h2>Par activité</h2>
<div class="card card-flat scroll-x"><table class="t">
<tr><th>Activité</th><th class="r">Entrées</th><th class="r">Bénéfice</th><th class="r">Rémun. versée</th><th class="r">Dépenses</th></tr>
<?php foreach ($s['activities'] as $a):
    $dep = []; foreach ($a['spent'] ?? [] as $env => $bc) foreach ($bc as $c => $v) $dep[$c] = ($dep[$c] ?? 0) + $v; ?>
<tr><td><?= e($a['name']) ?></td><td class="r"><?= money(in_view($a['ca'] ?? [], $view, $user), $vc) ?></td><td class="r"><?= money(in_view($a['alloc']['benefice'] ?? [], $view, $user), $vc) ?></td>
<td class="r"><?= money(in_view($a['spent']['remuneration'] ?? [], $view, $user), $vc) ?></td><td class="r"><?= money(in_view($dep, $view, $user), $vc) ?></td></tr>
<?php endforeach; ?>
</table></div>
<?php endif; ?>

<?php if ($s['categories']): ?>
<h2>Dépenses par catégorie</h2>
<div class="card card-flat"><table class="t">
<?php $byCat = []; foreach ($s['categories'] as $c) { $byCat[$c['envelope'] . '|' . $c['name']][$c['currency']] = (float) $c['s']; }
uasort($byCat, fn($x, $y) => in_view($y, $view, $user) <=> in_view($x, $view, $user));
foreach (array_slice($byCat, 0, 15, true) as $k => $byCur): [$env, $name] = explode('|', $k, 2); ?>
<tr><td><?= e($name) ?><br><?= envelope_chip($env) ?></td><td class="r"><b><?= money(in_view($byCur, $view, $user), $vc) ?></b></td></tr>
<?php endforeach; ?>
</table></div>
<?php endif;
