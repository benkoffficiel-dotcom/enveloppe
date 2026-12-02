<?php
$type = (string) input('t');
$id = int_input('id');
if (!isset(OP_TABLES[$type]) || $type === 'mouvement' || !$id) redirect(url('operations'));
$table = OP_TABLES[$type];
$op = find_owned($table, $id, $uid);
if (!$op) redirect(url('operations'));
$acts = user_activities($uid, true);
$accounts = user_accounts($uid, true);
$back = url('operations');
$title = ['entree' => "Entrée d'argent", 'depense' => ($op['kind'] ?? '') === 'retrait_benefice' ? 'Retrait du Bénéfice' : 'Dépense', 'transfert' => 'Transfert'][$type];
$error = null;

if (is_post()) {
    $reason = trim((string) input('reason'));
    if (mb_strlen($reason) < 5) {
        $error = 'Une raison écrite est obligatoire (5 caractères minimum).';
    } elseif ($op['cancelled_at']) {
        $error = 'Cette opération est déjà annulée.';
    } elseif (input('action') === 'annuler') {
        cancel_operation($uid, $type, $id, $reason);
        flash('Opération annulée. La trace est gardée dans le journal des corrections.');
        redirect(url('operation', ['t' => $type, 'id' => $id]));
    } else {
        $amount = parse_amount(input('amount'));
        $date = (string) input('op_date');
        if ($amount <= 0 || !valid_date($date)) {
            $error = 'Montant ou date invalide.';
        } else {
            $changes = ['amount' => $amount, 'op_date' => $date, 'currency' => currency_input('currency', $op['currency'])];
            if ($type !== 'transfert') {
                $aid = int_input('activity_id');
                if ($aid && isset($acts[$aid])) $changes['activity_id'] = $aid;
                $acc = int_input('account_id');
                $changes['account_id'] = $acc && isset($accounts[$acc]) && $accounts[$acc]['currency'] === $changes['currency'] ? $acc : null;
                $changes['note'] = mb_substr((string) input('note'), 0, 500) ?: null;
            }
            if ($type === 'depense' && $op['kind'] === 'depense') {
                $envNew = (string) input('envelope', $op['envelope']);
                if (isset(ENVELOPES[$envNew]) && $envNew !== 'benefice') $changes['envelope'] = $envNew;
                $cat = int_input('category_id');
                $changes['category_id'] = $cat && one('SELECT id FROM categories WHERE id = ? AND user_id = ? AND envelope = ?', [$cat, $uid, $changes['envelope']]) ? $cat : null;
            }
            correct_operation($uid, $type, $id, $changes, $reason);
            flash('Correction enregistrée. Ancienne et nouvelle valeur conservées au journal.');
            redirect(url('operation', ['t' => $type, 'id' => $id]));
        }
    }
}

$history = all('SELECT * FROM corrections WHERE user_id = ? AND ref_type = ? AND ref_id = ? ORDER BY id DESC', [$uid, $type, $id]);
$moves = all('SELECT envelope, activity_id, amount, currency FROM movements WHERE ref_type = ? AND ref_id = ?', [$type, $id]);
$cat = !empty($op['category_id']) ? scalar('SELECT name FROM categories WHERE id = ?', [$op['category_id']]) : null;
$ben = !empty($op['beneficiary_id']) ? scalar('SELECT name FROM beneficiaries WHERE id = ?', [$op['beneficiary_id']]) : null;
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<div class="card">
  <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px">
    <span class="tile <?= ['entree' => 'tile-in', 'depense' => 'tile-out', 'transfert' => 'tile-swap'][$type] ?>"><?= icon(['entree' => 'in', 'depense' => 'out', 'transfert' => 'swap'][$type]) ?></span>
    <div style="flex:1"><div style="font-size:24px;font-weight:750"><?= money($op['amount'], $op['currency']) ?></div><small><?= e(date_fr($op['op_date'], true)) ?></small></div>
    <?= $op['cancelled_at'] ? '<span class="chip" style="--c:#dc2626">Annulée</span>' : '<span class="chip" style="--c:#64748b">' . icon('lock') . 'Verrouillée</span>' ?>
  </div>
  <dl class="kv">
    <?php if ($type === 'transfert'): ?>
      <dt>De</dt><dd><?= e(($acts[$op['from_activity_id']]['name'] ?? '?') . ' · ' . env_label($op['from_envelope'])) ?></dd>
      <dt>Vers</dt><dd><?= e(($acts[$op['to_activity_id']]['name'] ?? '?') . ' · ' . env_label($op['to_envelope'])) ?></dd>
      <dt>Raison</dt><dd><?= e($op['reason']) ?></dd>
    <?php else: ?>
      <dt>Activité</dt><dd><?= e($acts[$op['activity_id']]['name'] ?? '?') ?></dd>
      <?php if ($type === 'depense'): ?><dt>Enveloppe</dt><dd><?= envelope_chip($op['envelope']) ?></dd><dt>Catégorie</dt><dd><?= e($cat ?? '—') ?></dd><?php endif; ?>
      <?php if ($ben): ?><dt>Versé à</dt><dd><?= e($ben) ?></dd><?php endif; ?>
      <?php if (!empty($op['reason'])): ?><dt>Raison</dt><dd><?= e($op['reason']) ?></dd><?php endif; ?>
      <dt>Compte</dt><dd><?= e($accounts[$op['account_id']]['name'] ?? 'Non précisé') ?></dd>
      <dt>Note</dt><dd><?= e($op['note'] ?: '—') ?></dd>
      <?php if ($type === 'entree'): ?><dt>Origine</dt><dd><?= $op['source'] === 'connecteur' ? 'Import automatique (' . e($op['source_ref']) . ')' : 'Saisie manuelle' ?></dd><?php endif; ?>
    <?php endif; ?>
  </dl>
  <?php if (!empty($op['receipt_path'])): ?>
    <p><a class="btn btn-ghost btn-sm" href="<?= e(url('recu', ['id' => $op['id']])) ?>" target="_blank"><?= icon('receipt') ?>Voir le reçu</a></p>
  <?php endif; ?>
</div>

<?php if ($type === 'entree' && $moves): ?>
<h2>Répartition</h2>
<div class="list"><?php foreach ($moves as $m): ?><div><?= envelope_chip($m['envelope']) ?><span class="grow"></span><b><?= money($m['amount'], $m['currency']) ?></b></div><?php endforeach; ?></div>
<?php endif; ?>

<?php if (!$op['cancelled_at']): ?>
<h2>Corriger (raison obligatoire)</h2>
<form method="post" class="card" action="<?= e(url('operation', ['t' => $type, 'id' => $id])) ?>">
  <?= csrf_field() ?>
  <?= field_amount('amount', 'Montant', number_format((float) $op['amount'], $op['currency'] === 'USD' ? 2 : 0, ',', ' '), 'currency', $op['currency']) ?>
  <?= field_input('op_date', 'Date', $op['op_date'], 'date', ['required' => true]) ?>
  <?php if ($type !== 'transfert'): ?>
    <div class="row2">
      <?= field_select('activity_id', 'Activité', activity_options($acts, false), $op['activity_id']) ?>
      <?= field_select('account_id', 'Compte', account_options($accounts), $op['account_id']) ?>
    </div>
    <?php if ($type === 'depense' && $op['kind'] === 'depense'):
      $envOpts = []; foreach (ENVELOPES as $k => $v) if ($k !== 'benefice') $envOpts[$k] = $v['label'];
      $catOpts = ['' => 'Sans catégorie']; foreach (all('SELECT id, name FROM categories WHERE user_id = ? AND envelope = ? ORDER BY name', [$uid, $op['envelope']]) as $c) $catOpts[$c['id']] = $c['name']; ?>
      <div class="row2"><?= field_select('envelope', 'Enveloppe', $envOpts, $op['envelope']) ?><?= field_select('category_id', 'Catégorie', $catOpts, $op['category_id']) ?></div>
    <?php endif; ?>
    <?= field_input('note', 'Note', $op['note']) ?>
  <?php endif; ?>
  <label class="field"><span>Raison de la correction</span><textarea name="reason" required minlength="5" maxlength="500"></textarea></label>
  <div class="actions">
    <button class="btn btn-primary" name="action" value="corriger"><?= icon('edit') ?>Enregistrer la correction</button>
    <button class="btn btn-danger" name="action" value="annuler" formnovalidate onclick="var r=this.form.reason;if(r.value.trim().length<5){r.reportValidity();return false;}return confirm('Annuler cette opération ?');"><?= icon('x') ?>Annuler l'opération</button>
  </div>
</form>
<?php endif; ?>

<?php if ($history): ?>
<h2>Journal de cette opération</h2>
<div class="list">
<?php foreach ($history as $h): ?>
  <div style="display:block"><strong><?= e(ucfirst(str_replace('_', ' ', $h['action']))) ?></strong> · <small><?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?></small>
    <div><?= e($h['reason']) ?></div>
    <?php if ($h['action'] !== 'annulation'): ?><small>Avant : <?= e(diff_text($h['old_json'])) ?><br>Après : <?= e(diff_text($h['new_json'])) ?></small><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php endif;
