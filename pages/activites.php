<?php
$title = 'Activités';
$back = url('plus');
$accounts = user_accounts($uid);
$editId = int_input('id');
$edit = $editId ? find_owned('activities', $editId, $uid) : null;
$isNew = isset($_GET['nouveau']) || ($_POST['form'] ?? '') === 'nouveau';
$error = null;

if (is_post()) {
    $action = (string) input('action', 'save');
    if ($action === 'import' && $edit) {
        $r = run_connector($edit);
        flash('Import : ' . $r['message'], $r['ok'] ? 'ok' : 'err');
        redirect(url('activites', ['id' => $edit['id']]));
    }
    if ($action === 'archive' && $edit) {
        update('activities', ['archived' => $edit['archived'] ? 0 : 1], (int) $edit['id']);
        flash($edit['archived'] ? 'Activité réactivée.' : 'Activité archivée (son historique est conservé).');
        redirect(url('activites'));
    }
    $name = trim((string) input('name'));
    $url = trim((string) input('connector_url'));
    $since = (string) input('connector_since');
    if ($name === '') {
        $error = "Donnez un nom à l'activité.";
    } elseif ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
        $error = "L'adresse du connecteur n'est pas valide.";
    } elseif ($since !== '' && !valid_date($since)) {
        $error = 'Date de début invalide.';
    } else {
        $acc = int_input('default_account_id');
        if (input('default_account_id') === '__new' && trim((string) input('new_account')) !== '') {
            $_POST['account_id'] = '__new';
            $acc = account_from_input($uid, currency_input());
            $accounts = user_accounts($uid);
        }
        if ($acc && isset($accounts[$acc]) && $accounts[$acc]['currency'] !== currency_input()) {
            $acc = null;
            flash("Le compte par défaut n'a pas la même devise que l'activité : il a été retiré.", 'err');
        }
        $data = [
            'name' => mb_substr($name, 0, 120),
            'currency' => currency_input(),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) input('color')) ? input('color') : '#4f46e5',
            'default_account_id' => $acc && isset($accounts[$acc]) ? $acc : null,
            'connector_url' => $url ?: null,
            'connector_skip_sundays' => input('connector_skip_sundays') ? 1 : 0,
            'connector_since' => $since ?: null,
        ];
        $key = (string) input('connector_key');
        if ($key !== '') $data['connector_key'] = $key;
        if ($url === '') $data['connector_key'] = null;
        if ($edit) {
            update('activities', $data, (int) $edit['id']);
            if (!isset($_SESSION['flash'])) flash('Activité mise à jour.');
        } else {
            $data['user_id'] = $uid;
            $editId = insert('activities', $data);
            if (!isset($_SESSION['flash'])) flash('Activité créée.');
        }
        redirect(url('activites'));
    }
}

if ($edit || $isNew):
    $a = $edit ?? ['name' => '', 'currency' => 'FC', 'color' => '#4f46e5', 'default_account_id' => array_key_first(array_filter($accounts, fn($x) => $x['type'] === 'caisse' && $x['currency'] === 'FC')) ?? array_key_first($accounts), 'connector_url' => '', 'connector_key' => '', 'connector_skip_sundays' => 0, 'connector_since' => '', 'archived' => 0];
    $title = $edit ? $a['name'] : 'Nouvelle activité';
    $back = url('activites');
    $accOpts = account_options($accounts);
    ?>
    <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" class="card" action="<?= e(url('activites', $edit ? ['id' => $edit['id']] : [])) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="form" value="<?= $edit ? 'edit' : 'nouveau' ?>">
      <?= field_input('name', "Nom de l'activité", input('name', $a['name']), 'text', ['required' => true, 'placeholder' => 'Ex. : Suivi Motos, Coopérative, Marché…']) ?>
      <div class="row2">
        <?= field_select('currency', 'Devise habituelle', CURRENCIES, $a['currency']) ?>
        <?= field_input('color', 'Couleur', $a['color'], 'color') ?>
      </div>
      <div class="account-field">
        <?= field_select('default_account_id', "Où arrive l'argent par défaut ?", $accOpts, $a['default_account_id']) ?>
        <div class="new-account" hidden><?= field_input('new_account', 'Nom du nouvel endroit', '', 'text', ['placeholder' => 'Ex. : M-Pesa, Rawbank, Caisse bureau', 'maxlength' => 120]) ?></div>
      </div>

      <h3><?= icon('plug') ?> Connecteur (import automatique, facultatif)</h3>
      <p class="muted" style="font-size:13px;margin-top:0">Si une autre application fournit le chiffre d'affaires, indiquez son adresse et sa clé secrète. L'import se fait chaque jour automatiquement. <a href="<?= e(url('aide-connecteur')) ?>">Format attendu</a></p>
      <?= field_input('connector_url', 'Adresse (URL) du connecteur', $a['connector_url'], 'url', ['placeholder' => 'https://motos.mumbongo.com/api/enveloppes']) ?>
      <?= field_input('connector_key', 'Clé secrète' . ($edit && $a['connector_key'] ? ' (laisser vide pour garder la clé actuelle)' : ''), '', 'password', ['autocomplete' => 'off']) ?>
      <?= field_input('connector_since', 'Importer à partir du (premier import)', $a['connector_since'], 'date') ?>
      <label class="check"><input type="checkbox" name="connector_skip_sundays" value="1" <?= $a['connector_skip_sundays'] ? 'checked' : '' ?>> Ignorer les dimanches (jours d'entretien : l'argent reste dans la caisse d'entretien)</label>
      <button class="btn btn-primary btn-block"><?= icon('check') ?>Enregistrer</button>
    </form>
    <?php if ($edit): ?>
      <?php foreach ((envelope_balances($uid)[$edit['id']] ?? []) as $cc => $envs): $pos = array_map(fn($v) => max(0.0, $v), $envs); $tot = array_sum($pos); if ($tot <= 0) continue; ?>
      <div class="card">
        <h3 style="margin-top:0">Ses 4 enveloppes<?= $cc === 'USD' ? ' ($)' : '' ?></h3>
        <?= donut(array_map(fn($code) => ['label' => ENVELOPES[$code]['label'], 'pct' => ($pos[$code] ?? 0) / $tot * 100, 'color' => ENVELOPES[$code]['color'], 'note' => money($envs[$code] ?? 0, $cc)], array_keys(ENVELOPES)), money(array_sum($envs), $cc), 'en caisse', null) ?>
      </div>
      <?php endforeach; ?>
      <?php if ($edit['connector_url']): ?>
      <div class="card">
        <h3 style="margin-top:0">État du connecteur</h3>
        <p class="muted" style="margin:0 0 10px"><?= $edit['connector_last_run'] ? 'Dernier passage : ' . e(date('d/m/Y H:i', strtotime($edit['connector_last_run']))) . '<br>' . e($edit['connector_last_status']) : 'Jamais lancé.' ?></p>
        <form method="post" action="<?= e(url('activites', ['id' => $edit['id']])) ?>"><?= csrf_field() ?><button class="btn btn-ghost" name="action" value="import"><?= icon('refresh') ?>Importer maintenant</button></form>
        <?php $runs = all('SELECT * FROM import_runs WHERE activity_id = ? ORDER BY id DESC LIMIT 5', [$edit['id']]); if ($runs): ?>
        <table class="t" style="margin-top:10px"><tr><th>Date</th><th>Résultat</th></tr>
        <?php foreach ($runs as $r): ?><tr><td><?= e(date('d/m H:i', strtotime($r['ran_at']))) ?></td><td class="<?= $r['ok'] ? '' : 'neg' ?>"><?= e($r['message']) ?></td></tr><?php endforeach; ?></table>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('activites', ['id' => $edit['id']])) ?>"><?= csrf_field() ?>
        <button class="btn btn-ghost btn-block" name="action" value="archive"><?= $edit['archived'] ? 'Réactiver cette activité' : 'Archiver cette activité' ?></button>
      </form>
    <?php endif; ?>
    <?php
    return;
endif;

$acts = user_activities($uid, true);
$bal = envelope_balances($uid);
?>
<a class="btn btn-primary btn-block" href="<?= e(url('activites', ['nouveau' => 1])) ?>" style="margin-bottom:14px"><?= icon('plus') ?>Nouvelle activité</a>
<?php if (!$acts): echo empty_state('briefcase', 'Aucune activité. Créez-en une pour chaque source de revenus.'); else: ?>
<div class="list">
<?php foreach ($acts as $a):
    $parts = [];
    foreach ($bal[$a['id']] ?? [] as $cur => $envs) $parts[] = money(array_sum($envs), $cur); ?>
  <a href="<?= e(url('activites', ['id' => $a['id']])) ?>" style="<?= $a['archived'] ? 'opacity:.55' : '' ?>">
    <span class="tile" style="background:<?= e($a['color']) ?>"><?= icon('briefcase') ?></span>
    <span class="grow"><strong><?= e($a['name']) ?></strong><br><small><?= $a['connector_url'] ? icon('plug') . ' Import automatique' : 'Saisie manuelle' ?><?= $a['archived'] ? ' · archivée' : '' ?></small></span>
    <b><?= implode('<br>', $parts) ?: money(0, $a['currency']) ?></b>
    <span class="chev"><?= icon('chevron') ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php endif;
