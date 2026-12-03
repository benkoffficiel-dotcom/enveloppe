<?php
$title = 'Plus';
$nav = 'plus';
$items = [
    ['activites', 'briefcase', 'Activités', 'Sources de revenus et connecteurs'],
    ['comptes', 'bank', 'Où est mon argent', 'Caisse, banque, Mobile Money'],
    ['conseiller', 'sparkle', 'Conseiller', 'Où prendre l\'argent ? Est-ce raisonnable ?'],
    ['engagements', 'users', 'Engagements à payer', 'Parts, salaires, loyers : par jour, par mois, reste à payer'],
    ['operations', 'swap', 'Transferts', 'Entre enveloppes, avec raison', ['t' => 'transfert']],
    ['journal', 'history', 'Journal des corrections', 'Toutes les modifications et annulations'],
    ['alertes', 'alert', 'Alertes', 'Retraits, dépassements, imports'],
    ['rapports', 'download', 'Rapports et exports', 'Excel et PDF'],
    ['reglages', 'gear', 'Réglages', 'Pourcentages, rapport par e-mail, taux, catégories'],
];
?>
<div class="card" style="display:flex;gap:12px;align-items:center">
  <span class="tile" style="background:linear-gradient(135deg,#4338ca,#0ea5e9)"><?= icon('users') ?></span>
  <div><strong><?= e($user['name']) ?></strong><br><small><?= e($user['email']) ?></small></div>
</div>
<div class="list">
<?php foreach ($items as $it): ?>
  <a href="<?= e(url($it[0], $it[4] ?? [])) ?>"><span class="tile tile-neutral"><?= icon($it[1]) ?></span><span class="grow"><strong><?= e($it[2]) ?></strong><br><small><?= e($it[3]) ?></small></span><span class="chev"><?= icon('chevron') ?></span></a>
<?php endforeach; ?>
</div>
<form method="post" action="<?= e(url('deconnexion')) ?>" style="margin-top:14px"><?= csrf_field() ?><button class="btn btn-ghost btn-block"><?= icon('logout') ?>Se déconnecter</button></form>
