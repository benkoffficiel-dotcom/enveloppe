<?php
$title = 'Plus';
$nav = 'plus';
?>
<div class="card" style="display:flex;gap:12px;align-items:center">
  <span class="tile" style="background:linear-gradient(135deg,#4338ca,#0ea5e9)"><?= icon('users') ?></span>
  <div><strong><?= e($user['name']) ?></strong><br><small><?= e($user['email']) ?></small></div>
</div>
<?= install_card('always') ?>
<?php $groups = [
    'Mon argent' => [['comptes', 'bank', 'Mes comptes', '#0369a1'], ['mouvement', 'cash', 'Déplacer', '#14b8a6'], ['operations', 'swap', 'Transferts', '#8b5cf6', ['t' => 'transfert']], ['operations', 'list', 'Opérations', '#475569']],
    'Budget et équipe' => [['engagements', 'pie', 'Budget du mois', '#6366f1'], ['engagements', 'users', 'Équipe', '#0ea5e9', [], 'equipe'], ['conseiller', 'sparkle', 'Conseiller', '#f59e0b'], ['entree', 'in', 'Encaisser', '#10b981']],
    'Suivi' => [['rapports', 'chart', 'Rapports', '#059669'], ['reglages', 'refresh', 'Recommencer', '#dc2626', [], 'reinitialiser'], ['alertes', 'alert', 'Alertes', '#e11d48'], ['journal', 'history', 'Journal', '#7c3aed']],
    'Paramètres' => [['activites', 'briefcase', 'Activités', '#334155'], ['reglages', 'percent', 'Pourcentages', '#4338ca', [], 'pourcentages'], ['reglages', 'gear', 'Réglages', '#64748b'], ['aide-connecteur', 'plug', 'Connecteurs', '#0284c7']],
];
foreach ($groups as $g => $items): ?>
<h2><?= e($g) ?></h2>
<?= action_grid($items, 'qa-grid qa-card') ?>
<?php endforeach; ?>
<form method="post" action="<?= e(url('deconnexion')) ?>" style="margin-top:14px"><?= csrf_field() ?><button class="btn btn-ghost btn-block"><?= icon('logout') ?>Se déconnecter</button></form>
