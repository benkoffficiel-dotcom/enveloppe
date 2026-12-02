<?php
$title = 'Alertes';
$back = url('accueil');
if (is_post()) {
    q('UPDATE alerts SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$uid]);
    redirect(url('alertes'));
}
$live = computed_alerts($uid);
$stored = all('SELECT * FROM alerts WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$uid]);
?>
<h2 style="margin-top:6px">En ce moment</h2>
<?php if (!$live): ?><div class="alert" style="background:#ecfdf5;color:#065f46"><?= icon('check') ?><span>Aucune enveloppe en négatif ni en dépassement ce mois-ci.</span></div><?php endif; ?>
<?php foreach ($live as $a): ?><div class="alert alert-<?= e($a['level']) ?>"><?= icon('alert') ?><span><?= e($a['message']) ?></span></div><?php endforeach; ?>
<h2>Historique</h2>
<?php if ($stored): ?>
<form method="post"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" style="margin-bottom:10px"><?= icon('check') ?>Tout marquer comme lu</button></form>
<?php foreach ($stored as $a): ?>
  <div class="alert alert-<?= e($a['level']) ?>" style="<?= $a['read_at'] ? 'opacity:.6' : '' ?>"><?= icon('alert') ?><span><?= e($a['message']) ?><br><small><?= e(date('d/m/Y H:i', strtotime($a['created_at']))) ?></small></span></div>
<?php endforeach; ?>
<?php else: echo empty_state('check', 'Aucune alerte enregistrée.'); endif;
