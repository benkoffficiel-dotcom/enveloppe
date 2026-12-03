<?php
$title = 'Mes enveloppes';
$nav = 'accueil';
$acts = user_activities($uid);
$activityId = int_input('a');
if ($activityId && !isset($acts[$activityId])) $activityId = null;
$views = view_options($user);
$view = (string) input('vue', $_SESSION['vue'] ?? 'FC');
if (!isset($views[$view])) $view = 'FC';
$_SESSION['vue'] = $view;
$vc = view_currency($view);
$month = date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t');

if (!$acts) {
    echo '<div class="hero"><small>Bienvenue</small><div class="big">Bonjour ' . e(explode(' ', $user['name'])[0]) . ' 👋</div><p style="margin:0">Créez votre première activité (Suivi Motos, coopérative, marché…) pour commencer à répartir votre argent.</p></div>';
    echo '<a class="btn btn-primary btn-block" href="' . e(url('activites', ['nouveau' => 1])) . '">' . icon('plus') . 'Créer une activité</a>';
    return;
}

// Soldes par enveloppe
$balances = movements_by_envelope($uid, $activityId);
$envBal = array_map(fn($byCur) => in_view($byCur, $view, $user), $balances);
$totalBal = array_sum($envBal);
$rate = rate_for($uid, today());

// Mois en cours
$monthIn = in_view(sum_by_currency('entries', $uid, $activityId, $from, $to), $view, $user);
$monthOut = in_view(sum_by_currency('expenses', $uid, $activityId, $from, $to), $view, $user);
$planned = movements_by_envelope($uid, $activityId, $from, $to, ['entree']);
$spent = movements_by_envelope($uid, $activityId, $from, $to, ['depense', 'retrait_benefice']);

$alerts = array_merge(computed_alerts($uid, $activityId), array_map(fn($a) => $a + ['stored' => true],
    all('SELECT level, message FROM alerts WHERE user_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT 5', [$uid])));

$qs = fn(array $p) => url('accueil', array_filter(['a' => $activityId, 'vue' => $view] + $p, fn($v) => $v !== null));
?>
<div class="filters">
  <a class="pill <?= !$activityId ? 'on' : '' ?>" href="<?= e($qs(['a' => null])) ?>">Toutes les activités</a>
  <?php foreach ($acts as $a): ?><a class="pill <?= $activityId == $a['id'] ? 'on' : '' ?>" href="<?= e($qs(['a' => $a['id']])) ?>"><?= e($a['name']) ?></a><?php endforeach; ?>
</div>

<section class="hero">
  <small><?= $activityId ? e($acts[$activityId]['name']) : 'Total de toutes les enveloppes' ?> · <?= e($views[$view]) ?></small>
  <div class="big"><?= money($totalBal, $vc) ?></div>
  <div class="hero-row">
    <div><small>Entrées de <?= e(MONTHS_FR[(int) date('n')]) ?></small><strong>+<?= money($monthIn, $vc) ?></strong></div>
    <div><small>Sorties de <?= e(MONTHS_FR[(int) date('n')]) ?></small><strong>−<?= money($monthOut, $vc) ?></strong></div>
  </div>
</section>

<?= action_grid(MAIN_ACTIONS, 'qa-grid qa-main') ?>

<div class="filters">
  <?php foreach ($views as $k => $label): ?><a class="pill <?= $view === $k ? 'on' : '' ?>" href="<?= e($qs(['vue' => $k])) ?>"><?= e($label) ?></a><?php endforeach; ?>
  <?php if (count($views) === 2): ?><a class="pill" href="<?= e(url('reglages')) ?>#taux">+ Taux de change</a><?php endif; ?>
</div>

<div class="env-grid">
<?php foreach (ENVELOPES as $code => $env): ?>
  <a class="env" style="--c:<?= $env['color'] ?>;color:inherit" href="<?= e(url('operations', ['env' => $code, 'a' => $activityId])) ?>">
    <span class="tile"><?= icon($env['icon']) ?></span>
    <span class="pct"><?= rtrim(rtrim(number_format((float) $rate['pct_' . $code], 2, ',', ''), '0'), ',') ?> %</span>
    <div class="name"><?= e($env['label']) ?></div>
    <div class="bal <?= $envBal[$code] < 0 ? 'neg' : '' ?>"><?= money($envBal[$code], $vc) ?></div>
  </a>
<?php endforeach; ?>
</div>

<h2>Services</h2>
<?= action_grid(SERVICE_ACTIONS, 'qa-grid qa-card') ?>

<?php if ($alerts): ?>
<h2>Alertes</h2>
<?php foreach (array_slice($alerts, 0, 6) as $al): ?>
  <div class="alert alert-<?= e($al['level']) ?>"><?= icon('alert') ?><span><?= e($al['message']) ?></span></div>
<?php endforeach; ?>
<?php if (count($alerts) > 6): ?><a href="<?= e(url('alertes')) ?>">Voir toutes les alertes</a><?php endif; ?>
<?php endif; ?>

<?php $eng = array_filter(shares_overview($uid, $month), fn($o) => line_covers($o['b'], $activityId) && $o['s']['remaining'] > 0.004);
if ($eng): ?>
<h2>Budget : reste à payer ce mois</h2>
<div class="list">
<?php foreach (array_slice($eng, 0, 5) as $o): $env = ENVELOPES[$o['b']['envelope']]; ?>
  <a href="<?= e(url('engagements')) ?>"><span class="tile" style="background:<?= $env['color'] ?>"><?= icon($env['icon']) ?></span>
    <span class="grow"><strong><?= e($o['b']['name']) ?></strong><?= $o['b']['role'] ? ' <small class="muted">· ' . e($o['b']['role']) . '</small>' : '' ?><br><small><?= e($env['label']) ?> · <?= $o['b']['share_mode'] === 'ponctuel' ? 'prévu le ' . e(date_fr($o['s']['due_date'])) : money($o['s']['per_day'], $o['s']['currency']) . ' par jour' ?></small></span>
    <b><?= money($o['s']['remaining'], $o['s']['currency']) ?></b></a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<h2>Prévu par la méthode / dépensé · <?= e(month_fr($month)) ?></h2>
<div class="card plan">
<?php foreach (ENVELOPES as $code => $env): if ($code === 'benefice') continue;
    $p = in_view($planned[$code], $view, $user); $s = -in_view($spent[$code], $view, $user);
    $pct = $p > 0 ? min(100, $s / $p * 100) : ($s > 0 ? 100 : 0); ?>
  <div class="plan-row" style="--c:<?= $env['color'] ?>">
    <div class="top"><b><?= e($env['label']) ?></b><span><?= money($s, $vc) ?> / <?= money($p, $vc) ?></span></div>
    <div class="bar <?= $s > $p + 0.004 ? 'over' : '' ?>"><i style="width:<?= round($pct, 1) ?>%"></i></div>
  </div>
<?php endforeach;
  $pb = in_view($planned['benefice'], $view, $user); ?>
  <div class="plan-row" style="--c:<?= ENVELOPES['benefice']['color'] ?>">
    <div class="top"><b>Bénéfice mis de côté ce mois</b><span class="pos">+<?= money($pb, $vc) ?></span></div>
  </div>
</div>

<h2>Bénéfice accumulé</h2>
<div class="card chart"><?= line_chart(profit_curve($uid, $activityId, $view, $user), $vc) ?></div>

<?php
// Où est l'argent
$accounts = user_accounts($uid);
$accBal = account_balances($uid);
$un = unassigned_money($uid);
?>
<h2>Où est mon argent</h2>
<div class="list">
<?php foreach ($accounts as $acc): $t = ACCOUNT_TYPES[$acc['type']] ?? ACCOUNT_TYPES['autre']; ?>
  <a href="<?= e(url('comptes')) ?>"><span class="tile tile-acc"><?= icon($t['icon']) ?></span><span class="grow"><strong><?= e($acc['name']) ?></strong><br><small><?= e($t['label']) ?></small></span><b><?= money($accBal[$acc['id']] ?? 0, $acc['currency']) ?></b></a>
<?php endforeach; ?>
<?php foreach ($un as $cur => $v): ?>
  <a href="<?= e(url('comptes')) ?>"><span class="tile tile-neutral"><?= icon('box') ?></span><span class="grow"><strong>Non affecté</strong><br><small>Entrées et dépenses sans compte</small></span><b><?= money($v, $cur) ?></b></a>
<?php endforeach; ?>
</div>

<h2>Dernières opérations</h2>
<?php $ops = operations($uid, ['activity' => $activityId], 8); ?>
<?php if ($ops): ?><div class="ops"><?php foreach ($ops as $op) echo op_row($op); ?></div>
<p style="text-align:center"><a href="<?= e(url('operations', ['a' => $activityId])) ?>">Toutes les opérations</a></p>
<?php else: echo empty_state('list', 'Aucune opération pour le moment.', url('entree'), 'Saisir une entrée'); endif; ?>
