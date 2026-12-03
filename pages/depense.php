<?php
$title = 'Dépense';
$back = url('accueil');
$acts = user_activities($uid);
if (!$acts) { flash("Créez d'abord une activité.", 'err'); redirect(url('activites', ['nouveau' => 1])); }
$accounts = user_accounts($uid);
$isWithdrawal = ($_GET['retrait'] ?? '') === '1' || input('kind') === 'retrait_benefice';
$cats = all('SELECT * FROM categories WHERE user_id = ? ORDER BY name', [$uid]);
$bens = all('SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0 ORDER BY id', [$uid]);
$error = null;
$envelope = (string) input('envelope', $isWithdrawal ? 'benefice' : 'fonctionnement');
if (is_post()) {
    [$d, $error] = validate_common($uid, $acts);
    $reason = trim((string) input('reason'));
    if (!$error) {
        if ($isWithdrawal) {
            $envelope = 'benefice';
            if (mb_strlen($reason) < 5) $error = 'Un retrait du Bénéfice exige une raison écrite.';
        } elseif (!isset(ENVELOPES[$envelope]) || $envelope === 'benefice') {
            $error = 'Une dépense ne peut pas être enregistrée dans « Bénéfice ».';
        }
    }
    if (!$error) {
        try {
            $catId = int_input('category_id');
            if (input('new_category') !== '') {
                $catId = ensure_category($uid, $envelope, (string) input('new_category'));
            } elseif ($catId && !one('SELECT id FROM categories WHERE id = ? AND user_id = ? AND envelope = ?', [$catId, $uid, $envelope])) {
                $catId = null;
            }
            $benId = int_input('beneficiary_id');
            $ben = $benId ? find_owned('beneficiaries', $benId, $uid) : null;
            if (!$ben || $ben['envelope'] !== $envelope) $benId = null;
            $receipt = store_receipt($uid, $_FILES['receipt'] ?? null);
            create_expense($uid, $d + [
                'envelope' => $envelope, 'kind' => $isWithdrawal ? 'retrait_benefice' : 'depense', 'category_id' => $catId,
                'beneficiary_id' => $benId, 'note' => mb_substr((string) input('note'), 0, 500) ?: null,
                'reason' => $isWithdrawal ? mb_substr($reason, 0, 500) : null, 'receipt_path' => $receipt,
            ]);
            flash($isWithdrawal ? 'Retrait du Bénéfice enregistré. Une alerte a été créée.' : 'Dépense enregistrée.');
            redirect(url('accueil', ['a' => $d['activity_id']]));
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
    }
}
$selAct = int_input('activity_id') ?? (count($acts) === 1 ? array_key_first($acts) : null);
$catOptions = ['' => 'Choisir une catégorie'];
foreach ($cats as $c) $catOptions[$c['id']] = ['label' => $c['name'], 'data' => ['env' => $c['envelope']]];
if ($isWithdrawal) $title = 'Retrait du Bénéfice';
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($isWithdrawal): ?>
<div class="alert alert-danger"><?= icon('alert') ?><span>Le Bénéfice ne se dépense pas. Un retrait exceptionnel exige une raison écrite et déclenche une alerte visible dans le tableau de bord et le rapport.</span></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card" action="<?= e(url('depense', $isWithdrawal ? ['retrait' => 1] : [])) ?>">
  <?= csrf_field() ?>
  <?php if ($isWithdrawal): ?><input type="hidden" name="kind" value="retrait_benefice"><input type="hidden" name="envelope" value="benefice"><?php endif; ?>
  <?= field_amount('amount', 'Montant', input('amount'), 'currency', currency_input('currency', $selAct ? $acts[$selAct]['currency'] : 'FC')) ?>
  <?php if (!$isWithdrawal): ?>
  <div class="field"><span>Enveloppe</span></div>
  <div class="env-pick">
    <?php foreach (ENVELOPES as $code => $env): if ($code === 'benefice') continue; ?>
    <label style="--c:<?= $env['color'] ?>"><input type="radio" name="envelope" value="<?= $code ?>" <?= $envelope === $code ? 'checked' : '' ?>><span class="tile"><?= icon($env['icon']) ?></span><?= e($env['label']) ?></label>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?= field_select('activity_id', 'Activité', activity_options($acts), $selAct, ['required' => true, 'data-activity' => true]) ?>
  <?php if (!$isWithdrawal): ?>
  <div class="row2">
    <?= field_select('category_id', 'Catégorie', $catOptions, int_input('category_id')) ?>
    <?= field_input('new_category', 'Ou nouvelle catégorie', input('new_category'), 'text', ['placeholder' => 'Ex. : Pneus']) ?>
  </div>
  <div id="beneficiary-field">
    <?php $bo = ['' => 'Non précisé'];
    foreach ($bens as $b) $bo[$b['id']] = ['label' => $b['name'] . ($b['role'] ? ' · ' . $b['role'] : '') . ($b['share_mode'] !== 'aucune' ? ' (budget)' : ''), 'data' => ['env' => $b['envelope'], 'account' => (string) $b['account_id']]]; ?>
    <?= field_select('beneficiary_id', 'Ligne du budget ou personne (facultatif)', $bo, int_input('beneficiary_id')) ?>
  </div>
  <?php else: ?>
  <label class="field"><span>Raison du retrait (obligatoire)</span><textarea name="reason" required minlength="5" maxlength="500"><?= e(input('reason')) ?></textarea></label>
  <?php endif; ?>
  <?= field_input('op_date', 'Date', input('op_date', today()), 'date', ['required' => true, 'max' => today()]) ?>
  <?= account_field("Payé depuis", $accounts, int_input('account_id') ?? ($selAct ? $acts[$selAct]['default_account_id'] : null)) ?>
  <?= field_input('note', 'Note (facultatif)', input('note'), 'text', ['maxlength' => 500]) ?>
  <label class="field"><span><?= icon('camera') ?> Photo du reçu (facultatif)</span><input type="file" name="receipt" accept="image/*,application/pdf" capture="environment"></label>
  <button class="btn <?= $isWithdrawal ? 'btn-danger' : 'btn-primary' ?> btn-block"><?= icon('check') ?>Enregistrer</button>
</form>
<?php if (!$isWithdrawal): ?><p style="text-align:center"><a href="<?= e(url('depense', ['retrait' => 1])) ?>" class="muted">Retrait exceptionnel du Bénéfice</a></p><?php endif; ?>
