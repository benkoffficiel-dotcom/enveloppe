<?php
$title = 'Transfert entre enveloppes';
$back = url('accueil');
$acts = user_activities($uid);
if (!$acts) { flash("Créez d'abord une activité.", 'err'); redirect(url('activites', ['nouveau' => 1])); }
$error = null;
$envOptions = array_map(fn($e) => $e['label'], ENVELOPES);
if (is_post()) {
    $fromA = int_input('from_activity_id'); $toA = int_input('to_activity_id') ?? $fromA;
    $fromE = (string) input('from_envelope'); $toE = (string) input('to_envelope');
    $amount = parse_amount(input('amount')); $date = (string) input('op_date', today());
    $reason = trim((string) input('reason'));
    if (!isset($acts[$fromA], $acts[$toA])) $error = 'Choisissez les activités.';
    elseif (!isset(ENVELOPES[$fromE], ENVELOPES[$toE])) $error = 'Choisissez les enveloppes.';
    elseif ($fromA === $toA && $fromE === $toE) $error = "L'enveloppe de départ et d'arrivée sont identiques.";
    elseif ($amount <= 0) $error = 'Le montant doit être supérieur à zéro.';
    elseif (!valid_date($date)) $error = 'Date invalide.';
    elseif (mb_strlen($reason) < 5) $error = 'Une raison écrite est obligatoire pour un transfert.';
    else {
        create_transfer($uid, ['from_activity_id' => $fromA, 'from_envelope' => $fromE, 'to_activity_id' => $toA, 'to_envelope' => $toE,
            'op_date' => $date, 'amount' => $amount, 'currency' => currency_input(), 'reason' => mb_substr($reason, 0, 500)]);
        flash('Transfert enregistré.');
        redirect(url('accueil'));
    }
}
$selAct = int_input('from_activity_id') ?? (count($acts) === 1 ? array_key_first($acts) : null);
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" class="card" action="<?= e(url('transfert')) ?>">
  <?= csrf_field() ?>
  <?= field_amount('amount', 'Montant', input('amount'), 'currency', currency_input()) ?>
  <h3>De</h3>
  <div class="row2">
    <?= field_select('from_activity_id', 'Activité', activity_options($acts), $selAct, ['required' => true]) ?>
    <?= field_select('from_envelope', 'Enveloppe', $envOptions, input('from_envelope', 'fonctionnement')) ?>
  </div>
  <h3>Vers</h3>
  <div class="row2">
    <?= field_select('to_activity_id', 'Activité', activity_options($acts), int_input('to_activity_id') ?? $selAct, ['required' => true]) ?>
    <?= field_select('to_envelope', 'Enveloppe', $envOptions, input('to_envelope', 'impots')) ?>
  </div>
  <?= field_input('op_date', 'Date', input('op_date', today()), 'date', ['required' => true]) ?>
  <label class="field"><span>Raison (obligatoire)</span><textarea name="reason" required minlength="5" maxlength="500" placeholder="Ex. : couvrir la vignette du mois"><?= e(input('reason')) ?></textarea></label>
  <button class="btn btn-primary btn-block"><?= icon('swap') ?>Transférer</button>
</form>
