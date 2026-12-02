<?php
$title = "Entrée d'argent";
$back = url('accueil');
$acts = user_activities($uid);
if (!$acts) { flash("Créez d'abord une activité.", 'err'); redirect(url('activites', ['nouveau' => 1])); }
$accounts = user_accounts($uid);
$error = null;
if (is_post()) {
    [$d, $error] = validate_common($uid, $acts);
    if (!$error) {
        $d['note'] = mb_substr((string) input('note'), 0, 500) ?: null;
        create_entry($uid, $d);
        flash('Entrée enregistrée et répartie dans les 4 enveloppes.');
        redirect(url('accueil', ['a' => $d['activity_id']]));
    }
}
$selAct = int_input('activity_id') ?? (count($acts) === 1 ? array_key_first($acts) : null);
$rate = rate_for($uid, today());
$rates = []; foreach (ENVELOPES as $k => $_) $rates[$k] = (float) $rate['pct_' . $k];
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" class="card" action="<?= e(url('entree')) ?>">
  <?= csrf_field() ?>
  <?= field_amount('amount', 'Montant reçu', input('amount'), 'currency', currency_input('currency', $selAct ? $acts[$selAct]['currency'] : 'FC')) ?>
  <div id="rates" data-rates='<?= e(json_encode($rates)) ?>'></div>
  <div class="split">
    <?php foreach (ENVELOPES as $k => $env): ?><div><span style="color:<?= $env['color'] ?>"><?= e($env['label']) ?> <?= $rates[$k] + 0 ?> %</span><b data-split="<?= $k ?>">0</b></div><?php endforeach; ?>
  </div>
  <?= field_select('activity_id', 'Activité', activity_options($acts), $selAct, ['required' => true, 'data-activity' => true]) ?>
  <div class="row2">
    <?= field_input('op_date', 'Date', input('op_date', today()), 'date', ['required' => true, 'max' => today()]) ?>
    <?= field_select('account_id', "Où est l'argent ?", account_options($accounts), int_input('account_id') ?? ($selAct ? $acts[$selAct]['default_account_id'] : null)) ?>
  </div>
  <?= field_input('note', 'Note (facultatif)', input('note'), 'text', ['placeholder' => 'Ex. : paiement marché, coopérative…', 'maxlength' => 500]) ?>
  <button class="btn btn-primary btn-block"><?= icon('check') ?>Enregistrer et répartir</button>
</form>
