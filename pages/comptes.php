<?php
$title = 'Où est mon argent';
$back = url('plus');
$error = null;
if (is_post()) {
    $id = int_input('id');
    $acc = $id ? find_owned('accounts', $id, $uid) : null;
    if (input('action') === 'archive' && $acc) {
        update('accounts', ['archived' => $acc['archived'] ? 0 : 1], $id);
        redirect(url('comptes'));
    }
    $name = trim((string) input('name'));
    $type = (string) input('type');
    if ($name === '' || !isset(ACCOUNT_TYPES[$type])) {
        $error = 'Nom et type obligatoires.';
    } else {
        $data = ['name' => mb_substr($name, 0, 120), 'type' => $type, 'currency' => currency_input()];
        if ($acc) update('accounts', $data, $id); else insert('accounts', $data + ['user_id' => $uid]);
        flash('Compte enregistré.');
        redirect(url('comptes'));
    }
}
$accounts = user_accounts($uid, true);
$bal = account_balances($uid);
$un = unassigned_money($uid);
$tot = [];
foreach ($accounts as $a) $tot[$a['currency']] = ($tot[$a['currency']] ?? 0) + ($bal[$a['id']] ?? 0);
foreach ($un as $c => $v) $tot[$c] = ($tot[$c] ?? 0) + $v;
$moves = all('SELECT * FROM account_moves WHERE user_id = ? ORDER BY op_date DESC, id DESC LIMIT 20', [$uid]);
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<section class="hero"><small>Argent disponible, tous comptes</small>
<?php foreach ($tot ?: ['FC' => 0] as $c => $v): ?><div class="big" style="margin:2px 0"><?= money($v, $c) ?></div><?php endforeach; ?>
<small>Doit correspondre au total des enveloppes de la même devise.</small></section>
<div class="list">
<?php foreach ($accounts as $a): $t = ACCOUNT_TYPES[$a['type']] ?? ACCOUNT_TYPES['autre']; ?>
  <div style="<?= $a['archived'] ? 'opacity:.55' : '' ?>"><span class="tile tile-acc"><?= icon($t['icon']) ?></span><span class="grow"><strong><?= e($a['name']) ?></strong><br><small><?= e($t['label'] . ' · ' . $a['currency']) ?><?= $a['archived'] ? ' · archivé' : '' ?></small></span>
    <b><?= money($bal[$a['id']] ?? 0, $a['currency']) ?></b>
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="archive"><?= $a['archived'] ? 'Réactiver' : 'Archiver' ?></button></form>
  </div>
<?php endforeach; ?>
<?php foreach ($un as $c => $v): ?>
  <div><span class="tile tile-neutral"><?= icon('box') ?></span><span class="grow"><strong>Non affecté</strong><br><small>Opérations sans compte précisé</small></span><b><?= money($v, $c) ?></b></div>
<?php endforeach; ?>
</div>
<p><a class="btn btn-primary btn-block" href="<?= e(url('mouvement')) ?>"><?= icon('swap') ?>Déplacer de l'argent entre comptes</a></p>

<h2>Ajouter un compte</h2>
<form method="post" class="card">
  <?= csrf_field() ?>
  <?= field_input('name', 'Nom', '', 'text', ['required' => true, 'placeholder' => 'Ex. : M-Pesa, Equity BCDC, Caisse bureau']) ?>
  <div class="row2">
    <?= field_select('type', 'Type', array_map(fn($t) => $t['label'], ACCOUNT_TYPES), 'mobile_money') ?>
    <?= field_select('currency', 'Devise', CURRENCIES, 'FC') ?>
  </div>
  <button class="btn btn-primary btn-block"><?= icon('plus') ?>Ajouter</button>
</form>

<?php if ($moves): ?>
<h2>Derniers mouvements entre comptes</h2>
<div class="list">
<?php foreach ($moves as $m): ?>
  <div style="<?= $m['cancelled_at'] ? 'opacity:.5;text-decoration:line-through' : '' ?>"><span class="tile tile-swap"><?= icon('swap') ?></span>
    <span class="grow"><strong><?= e(($accounts[$m['from_account_id']]['name'] ?? '?') . ' → ' . ($accounts[$m['to_account_id']]['name'] ?? '?')) ?></strong><br><small><?= e(date_fr($m['op_date']) . ($m['note'] ? ' · ' . $m['note'] : '')) ?></small></span>
    <b><?= money($m['amount'], $accounts[$m['from_account_id']]['currency'] ?? 'FC') ?></b>
  </div>
<?php endforeach; ?>
</div>
<?php endif;
