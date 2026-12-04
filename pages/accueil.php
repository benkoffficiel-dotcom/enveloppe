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

// Entrées / sorties : ce mois ou depuis le début
$all = input('per') === 'tout';
$monthIn = in_view(sum_by_currency('entries', $uid, $activityId, $all ? null : $from, $all ? null : $to), $view, $user);
$monthOut = in_view(sum_by_currency('expenses', $uid, $activityId, $all ? null : $from, $all ? null : $to), $view, $user);
$perLbl = $all ? 'depuis le début' : 'de ' . MONTHS_FR[(int) date('n')];
$planned = movements_by_envelope($uid, $activityId, $from, $to, ['entree']);
$spent = movements_by_envelope($uid, $activityId, $from, $to, ['depense', 'retrait_benefice']);

$alerts = array_merge(computed_alerts($uid, $activityId), array_map(fn($a) => $a + ['stored' => true],
    all('SELECT level, message FROM alerts WHERE user_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT 5', [$uid])));

$qs = fn(array $p) => url('accueil', array_filter(['a' => $activityId, 'vue' => $view, 'per' => $all ? 'tout' : null] + $p, fn($v) => $v !== null));
?>
<div class="home-grid"><div class="home-main">
<div class="filters">
  <a class="pill <?= !$activityId ? 'on' : '' ?>" href="<?= e($qs(['a' => null])) ?>">Toutes les activités</a>
  <?php foreach ($acts as $a): ?><a class="pill <?= $activityId == $a['id'] ? 'on' : '' ?>" href="<?= e($qs(['a' => $a['id']])) ?>"><?= e($a['name']) ?></a><?php endforeach; ?>
</div>

<section class="hero">
  <small><?= $activityId ? e($acts[$activityId]['name']) : 'Total de toutes les enveloppes' ?> · <?= e($views[$view]) ?></small>
  <div class="big"><?= money($totalBal, $vc) ?></div>
  <div class="hero-row">
    <div><small>Entrées <?= e($perLbl) ?></small><strong>+<?= money($monthIn, $vc) ?></strong></div>
    <div><small>Sorties <?= e($perLbl) ?></small><strong>−<?= money($monthOut, $vc) ?></strong></div>
  </div>
  <div class="hero-per"><a class="<?= $all ? '' : 'on' ?>" href="<?= e($qs(['per' => null])) ?>">Ce mois</a><a class="<?= $all ? 'on' : '' ?>" href="<?= e($qs(['per' => 'tout'])) ?>">Tout</a></div>
</section>

<?= action_grid(MAIN_ACTIONS, 'qa-grid qa-main') ?>
<?= install_card() ?>

<?php $hasUsd = $view !== 'FC' || (bool) scalar("SELECT 1 FROM movements WHERE user_id = ? AND currency = 'USD' LIMIT 1", [$uid]); if ($hasUsd): ?>
<div class="filters">
  <?php foreach ($views as $k => $label): ?><a class="pill <?= $view === $k ? 'on' : '' ?>" href="<?= e($qs(['vue' => $k])) ?>"><?= e($label) ?></a><?php endforeach; ?>
  <?php if (count($views) === 2): ?><a class="pill" href="<?= e(url('reglages')) ?>#taux">+ Taux de change</a><?php endif; ?>
</div>
<?php endif; ?>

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

<?php $pos = array_map(fn($v) => max(0.0, $v), $envBal); $posTot = array_sum($pos); if ($posTot > 0): ?>
<div class="card home-donut">
  <?= donut(array_map(fn($code) => ['label' => ENVELOPES[$code]['label'], 'pct' => $pos[$code] / $posTot * 100, 'color' => ENVELOPES[$code]['color'],
      'note' => money($envBal[$code], $vc) . ' · prévu ' . pct_txt((float) $rate['pct_' . $code]), 'href' => url('engagements', array_filter(['env' => $code === 'benefice' ? null : $code])) . '#cercles'], array_keys(ENVELOPES)),
      money($totalBal, $vc), 'en tout', null) ?>
  <p class="muted" style="font-size:12px;margin:8px 0 0">Touchez une enveloppe pour voir qui prend quoi.</p>
</div>
<?php endif; ?>

<?php if ($alerts): $al = $alerts[0]; ?>
<a class="notice notice-<?= e($al['level']) ?>" href="<?= e(url('alertes')) ?>"><?= icon('alert') ?>
  <span class="grow"><strong><?= count($alerts) ?> point<?= count($alerts) > 1 ? 's' : '' ?> à surveiller</strong><br><small><?= e(mb_strimwidth($al['message'], 0, 90, '…')) ?></small></span><span class="chev"><?= icon('chevron') ?></span></a>
<?php endif; ?>

<?php $eng = array_filter(shares_overview($uid, $month), fn($o) => line_covers($o['b'], $activityId) && $o['s']['remaining'] > 0.004);
if ($eng): ?>
<div class="sec-head"><h2>À payer ce mois</h2><a href="<?= e(url('engagements')) ?>">Budget</a></div>
<div class="list">
<?php foreach (array_slice($eng, 0, 3) as $o): $env = ENVELOPES[$o['b']['envelope']]; ?>
  <a href="<?= e(url('engagements')) ?>"><span class="tile" style="background:<?= $env['color'] ?>"><?= icon($env['icon']) ?></span>
    <span class="grow"><strong><?= e($o['b']['name']) ?></strong><?= $o['b']['role'] ? ' <small class="muted">· ' . e($o['b']['role']) . '</small>' : '' ?><br><small><?= e($env['label']) ?> · <?= $o['b']['share_mode'] === 'ponctuel' ? 'prévu le ' . e(date_fr($o['s']['due_date'])) : money($o['s']['per_day'], $o['s']['currency']) . ' par jour' ?></small></span>
    <b><?= money($o['s']['remaining'], $o['s']['currency']) ?></b></a>
<?php endforeach; ?>
</div>
<?php endif; ?>

</div><div class="home-side">
<div class="sec-head"><h2>Bénéfice accumulé</h2><a href="<?= e(url('rapports')) ?>">Rapports</a></div>
<div class="card chart"><?= line_chart(profit_curve($uid, $activityId, $view, $user), $vc) ?></div>

<?php
// Où est l'argent
$accounts = user_accounts($uid);
$accBal = account_balances($uid);
$un = unassigned_money($uid);
?>
<div class="sec-head"><h2>Où est mon argent</h2><a href="<?= e(url('comptes')) ?>">Comptes</a></div>
<div class="acc-strip">
<?php foreach ($accounts as $acc): $t = ACCOUNT_TYPES[$acc['type']] ?? ACCOUNT_TYPES['autre']; $v = $accBal[$acc['id']] ?? 0; if (abs($v) < 0.005 && count($accounts) > 2) continue; ?>
  <a href="<?= e(url('comptes')) ?>"><span class="qa-ic" style="--c:#0369a1"><?= icon($t['icon']) ?></span><small><?= e($acc['name']) ?></small><b><?= money($v, $acc['currency']) ?></b></a>
<?php endforeach; ?>
<?php foreach ($un as $cur => $v): ?>
  <a href="<?= e(url('comptes')) ?>"><span class="qa-ic" style="--c:#64748b"><?= icon('box') ?></span><small>Non affecté</small><b><?= money($v, $cur) ?></b></a>
<?php endforeach; ?>
</div>

<div class="sec-head"><h2>Dernières opérations</h2><a href="<?= e(url('operations', ['a' => $activityId])) ?>">Tout voir</a></div>
<?php $ops = operations($uid, ['activity' => $activityId], 5); ?>
<?php if ($ops): ?><div class="ops"><?php foreach ($ops as $op) echo op_row($op); ?></div>
<?php else: echo empty_state('list', 'Aucune opération pour le moment.', url('entree'), 'Saisir une entrée'); endif; ?>
</div></div>
