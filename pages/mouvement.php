<?php
$title = "Déplacer de l'argent";
$back = url('comptes');
$accounts = user_accounts($uid);
$error = null;
if (count($accounts) < 2) {
    echo empty_state('bank', "Ajoutez au moins deux comptes (caisse, banque, Mobile Money) pour déplacer de l'argent entre eux.", url('comptes'), 'Gérer mes comptes');
    return;
}
if (is_post()) {
    $f = int_input('from_account_id'); $t = int_input('to_account_id');
    $amount = parse_amount(input('amount')); $date = (string) input('op_date', today());
    if (!isset($accounts[$f], $accounts[$t]) || $f === $t) $error = 'Choisissez deux comptes différents.';
    elseif ($amount <= 0) $error = 'Le montant doit être supérieur à zéro.';
    elseif (!valid_date($date)) $error = 'Date invalide.';
    else {
        $amountTo = $amount;
        if ($accounts[$f]['currency'] !== $accounts[$t]['currency']) {
            $amountTo = parse_amount(input('amount_to'));
            if ($amountTo <= 0) $error = "Les deux comptes n'ont pas la même devise : indiquez le montant reçu.";
        }
        if (!$error) {
            insert('account_moves', ['user_id' => $uid, 'from_account_id' => $f, 'to_account_id' => $t, 'op_date' => $date,
                'amount' => $amount, 'amount_to' => $amountTo, 'note' => mb_substr((string) input('note'), 0, 500) ?: null]);
            flash('Mouvement enregistré.');
            redirect(url('comptes'));
        }
    }
}
$opts = []; foreach ($accounts as $a) $opts[$a['id']] = $a['name'] . ' (' . $a['currency'] . ')';
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" class="card" action="<?= e(url('mouvement')) ?>">
  <?= csrf_field() ?>
  <p class="muted" style="margin-top:0">Exemple : dépôt de la caisse à la banque, retrait Mobile Money. Les enveloppes ne changent pas : seul l'endroit où se trouve l'argent change.</p>
  <?= field_input('amount', 'Montant envoyé', input('amount'), 'text', ['class' => 'amount', 'inputmode' => 'decimal', 'required' => true]) ?>
  <div class="row2">
    <?= field_select('from_account_id', 'Depuis', $opts, int_input('from_account_id')) ?>
    <?= field_select('to_account_id', 'Vers', $opts, int_input('to_account_id') ?? array_keys($accounts)[1]) ?>
  </div>
  <?= field_input('amount_to', 'Montant reçu (seulement si les devises diffèrent)', input('amount_to'), 'text', ['class' => 'amount', 'inputmode' => 'decimal']) ?>
  <?= field_input('op_date', 'Date', input('op_date', today()), 'date', ['required' => true]) ?>
  <?= field_input('note', 'Note (facultatif)', input('note')) ?>
  <p class="muted" style="font-size:13px">Les frais (banque, Mobile Money) s'enregistrent comme une dépense dans « Impôts et charges ».</p>
  <button class="btn btn-primary btn-block"><?= icon('swap') ?>Enregistrer</button>
</form>
