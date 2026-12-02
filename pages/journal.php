<?php
$title = 'Journal des corrections';
$back = url('plus');
$rows = all('SELECT * FROM corrections WHERE user_id = ? ORDER BY id DESC LIMIT 300', [$uid]);
$labels = ['modification' => 'Modification', 'annulation' => 'Annulation', 'import_maj' => 'Mise à jour par import'];
$types = ['entree' => 'Entrée', 'depense' => 'Dépense', 'transfert' => 'Transfert', 'mouvement' => 'Mouvement'];
?>
<?php if (!$rows): echo empty_state('history', "Aucune correction. Les opérations enregistrées sont verrouillées : toute modification demande une raison et apparaît ici."); else: ?>
<div class="list">
<?php foreach ($rows as $r): ?>
  <a href="<?= e(url('operation', ['t' => $r['ref_type'], 'id' => $r['ref_id']])) ?>" style="display:block">
    <strong><?= e(($labels[$r['action']] ?? $r['action']) . ' · ' . ($types[$r['ref_type']] ?? '') . ' n° ' . $r['ref_id']) ?></strong>
    <small style="float:right"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></small>
    <div><?= e($r['reason']) ?></div>
    <?php if ($r['action'] !== 'annulation'): ?><small>Avant : <?= e(diff_text($r['old_json'])) ?><br>Après : <?= e(diff_text($r['new_json'])) ?></small><?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
<?php endif;
