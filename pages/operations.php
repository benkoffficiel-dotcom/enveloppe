<?php
$title = 'Opérations';
$nav = 'operations';
$acts = user_activities($uid, true);
$type = (string) input('t', '');
$env = (string) input('env', '');
$activityId = int_input('a');
$month = (string) input('m', '');
if ($month !== '' && !preg_match('/^\d{4}-\d{2}$/', $month)) $month = '';
$f = ['activity' => $activityId, 'with_cancelled' => true];
if ($month) { $f['from'] = $month . '-01'; $f['to'] = date('Y-m-t', strtotime($month . '-01')); }
if (in_array($type, ['entree', 'depense', 'transfert'], true)) $f['types'] = [$type];
if ($env && isset(ENVELOPES[$env])) {
    $f['envelope'] = $env;
    $f['types'] = ['depense'];
}
$ops = operations($uid, $f, 300);
$qs = fn(array $p) => url('operations', array_filter(['t' => $type, 'a' => $activityId, 'env' => $env, 'm' => $month] + $p, fn($v) => $v !== null && $v !== ''));
?>
<div class="filters">
  <?php foreach (['' => 'Tout', 'entree' => 'Entrées', 'depense' => 'Dépenses', 'transfert' => 'Transferts'] as $k => $l): ?>
  <a class="pill <?= $type === $k && !$env ? 'on' : '' ?>" href="<?= e($qs(['t' => $k, 'env' => null])) ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
  <?php foreach (ENVELOPES as $code => $e): if ($code === 'benefice') continue; ?>
  <a class="pill <?= $env === $code ? 'on' : '' ?>" href="<?= e($qs(['env' => $code, 't' => null])) ?>"><?= e($e['label']) ?></a>
  <?php endforeach; ?>
</div>
<form class="row2" method="get" style="margin-bottom:10px">
  <input type="hidden" name="p" value="operations"><input type="hidden" name="t" value="<?= e($type) ?>"><input type="hidden" name="env" value="<?= e($env) ?>">
  <select name="a" onchange="this.form.submit()"><option value="">Toutes les activités</option><?php foreach ($acts as $a): ?><option value="<?= $a['id'] ?>" <?= $activityId == $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select>
  <input type="month" name="m" value="<?= e($month) ?>" onchange="this.form.submit()">
</form>
<p class="muted" style="margin:-4px 0 10px;font-size:13px"><?php if ($month): ?><?= e(month_fr($month)) ?> · <a href="<?= e($qs(['m' => null])) ?>">Voir toutes les dates</a><?php else: ?>Toutes les dates (choisissez un mois pour filtrer).<?php endif; ?></p>
<?php if ($env === 'benefice'): ?><div class="alert alert-warn"><?= icon('piggy') ?><span>Le Bénéfice ne reçoit que des dépôts automatiques.</span></div><?php endif; ?>
<?php if ($ops): ?>
<div class="ops"><?php foreach ($ops as $op) echo op_row($op); ?></div>
<?php else: echo empty_state('list', 'Aucune opération ne correspond.'); endif; ?>
