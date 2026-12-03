<?php
$title = 'Engagements à payer';
$back = url('plus');
$acts = user_activities($uid);
$accounts = user_accounts($uid);
$error = null;
$spendable = array_filter(ENVELOPES, fn($k) => $k !== 'benefice', ARRAY_FILTER_USE_KEY);

if (is_post()) {
    $bid = int_input('id');
    $b = $bid ? find_owned('beneficiaries', $bid, $uid) : null;
    if (input('action') === 'archive' && $b) {
        update('beneficiaries', ['archived' => $b['archived'] ? 0 : 1], $bid);
        redirect(url('engagements'));
    }
    $name = trim((string) input('name'));
    $env = (string) input('envelope', 'remuneration');
    $mode = (string) input('share_mode', 'aucune');
    $value = parse_amount(input('share_value'));
    $aid = int_input('activity_id');
    $since = (string) input('share_since');
    $cur = currency_input('share_currency');
    if ($name === '') $error = 'Indiquez le nom (personne ou charge).';
    elseif (!isset($spendable[$env])) $error = "Choisissez l'enveloppe d'où sort l'argent (jamais le Bénéfice).";
    elseif (!isset(SHARE_MODES[$mode])) $error = 'Type de montant invalide.';
    elseif ($mode === 'pourcentage' && ($value <= 0 || $value > 100)) $error = 'Le pourcentage doit être entre 0 et 100.';
    elseif ($mode === 'mensuel' && $value <= 0) $error = 'Indiquez le montant à payer par mois.';
    elseif ($since !== '' && !valid_date($since)) $error = 'Date de début invalide.';
    else {
        $_POST['account_id'] = input('account_id');
        $acc = account_from_input($uid, $cur);
        if ($acc && (!($a = find_owned('accounts', $acc, $uid)) || $a['currency'] !== $cur)) $acc = null;
        $data = ['name' => mb_substr($name, 0, 120), 'envelope' => $env, 'share_mode' => $mode, 'share_value' => $mode === 'aucune' ? null : $value,
            'share_currency' => $cur, 'activity_id' => $aid && isset($acts[$aid]) ? $aid : null, 'account_id' => $acc,
            'share_since' => $mode === 'aucune' ? null : ($since ?: date('Y-m-01'))];
        if ($b) update('beneficiaries', $data, $bid); else insert('beneficiaries', $data + ['user_id' => $uid]);
        flash('Engagement enregistré.');
        redirect(url('engagements'));
    }
}

$month = (string) input('m', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));
$overview = shares_overview($uid, $month);
$filter = (string) input('env', '');
if ($filter !== '' && !isset($spendable[$filter])) $filter = '';
$editId = int_input('modifier');
$isNew = isset($_GET['nouveau']);
$allAccounts = user_accounts($uid, true);

// Par enveloppe : attribué ce mois, engagé (prévu), reste libre — en FC et en USD séparément
$byEnv = [];
foreach ($spendable as $k => $_) {
    foreach (array_keys(CURRENCIES) as $c) {
        $byEnv[$k][$c] = ['alloc' => envelope_allocated($uid, $k, null, $c, $from, $to), 'engaged' => 0.0];
    }
}
foreach ($overview as $o) $byEnv[$o['b']['envelope']][$o['s']['currency']]['engaged'] += $o['s']['due'];
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<form method="get" style="margin-bottom:8px">
  <input type="hidden" name="p" value="engagements"><input type="hidden" name="env" value="<?= e($filter) ?>">
  <input type="month" name="m" value="<?= e($month) ?>" onchange="this.form.submit()" style="max-width:200px">
</form>

<p class="muted" style="margin:0 0 10px;font-size:14px">Ce que chaque enveloppe doit payer ce mois : salaires, parts, loyers, taxes… Pour chacun, l'application indique le montant par jour, ce qui est déjà payé, le reste, et <b>d'où prendre l'argent</b>.</p>

<div class="card card-flat scroll-x"><table class="t" style="font-size:13px">
  <tr><th><?= e(month_fr($month)) ?></th><th class="r">Reçu</th><th class="r">Engagé</th><th class="r">Libre</th></tr>
  <?php foreach ($byEnv as $k => $byCur): foreach ($byCur as $c => $v): if ($c === 'USD' && $v['alloc'] == 0 && $v['engaged'] == 0) continue; ?>
  <tr><td><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= ENVELOPES[$k]['color'] ?>;margin-right:6px"></span><?= e(ENVELOPES[$k]['label']) ?></td><td class="r"><?= money($v['alloc'], $c) ?></td><td class="r"><?= money($v['engaged'], $c) ?></td>
    <td class="r"><b class="<?= $v['alloc'] - $v['engaged'] < 0 ? 'neg' : '' ?>"><?= money($v['alloc'] - $v['engaged'], $c) ?></b></td></tr>
  <?php endforeach; endforeach; ?>
</table></div>

<div class="filters">
  <a class="pill <?= $filter === '' ? 'on' : '' ?>" href="<?= e(url('engagements', ['m' => $month])) ?>">Tout</a>
  <?php foreach ($spendable as $k => $env): ?><a class="pill <?= $filter === $k ? 'on' : '' ?>" href="<?= e(url('engagements', ['m' => $month, 'env' => $k])) ?>"><?= e($env['label']) ?></a><?php endforeach; ?>
</div>

<?php $shown = array_filter($overview, fn($o) => $filter === '' || $o['b']['envelope'] === $filter); ?>
<?php if (!$shown): ?>
  <div class="card"><?= empty_state('users', "Aucun engagement ici. Exemple : Justice, 10 % de la Rémunération de sa moto, ou un loyer de 300 000 FC par mois dans Fonctionnement.") ?></div>
<?php endif; ?>

<?php foreach ($shown as $o): $b = $o['b']; $s = $o['s']; $c = $s['currency']; $envInfo = ENVELOPES[$b['envelope']]; ?>
<div class="card">
  <div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <span class="tile" style="background:<?= $envInfo['color'] ?>"><?= icon($envInfo['icon']) ?></span>
    <div style="flex:1;min-width:0"><strong style="font-size:16px"><?= e($b['name']) ?></strong><br>
      <small><?= $b['share_mode'] === 'pourcentage' ? e(((float) $b['share_value'] + 0) . ' % de « ' . $envInfo['label'] . ' »') : e(money($b['share_value'], $c) . ' par mois') ?>
      · <?= e($b['activity_id'] ? ($acts[$b['activity_id']]['name'] ?? '?') : 'toutes les activités') ?></small></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('engagements', ['modifier' => $b['id']])) ?>#form" aria-label="Modifier"><?= icon('edit') ?></a>
  </div>
  <div class="alert" style="background:var(--bg);color:var(--ink);margin-bottom:10px"><?= icon('wallet') ?><span>À prendre dans <b><?= e($envInfo['label']) ?></b><?= $b['activity_id'] ? ' de ' . e($acts[$b['activity_id']]['name'] ?? '') : '' ?>, depuis <b><?= e($allAccounts[$b['account_id']]['name'] ?? 'le compte de votre choix') ?></b>.</span></div>
  <div class="stats">
    <div class="stat"><small>Par jour</small><strong><?= money($s['per_day'], $c) ?></strong></div>
    <div class="stat"><small><?= $b['share_mode'] === 'pourcentage' ? 'Prévu sur le mois' : 'Par mois' ?></small><strong><?= money($s['due'], $c) ?></strong></div>
    <div class="stat"><small>Acquis à ce jour</small><strong><?= money($s['earned'], $c) ?></strong></div>
    <div class="stat"><small>Déjà payé</small><strong><?= money($s['paid'], $c) ?></strong></div>
  </div>
  <?php if ($b['share_mode'] === 'mensuel'): ?>
    <p class="muted" style="font-size:13px;margin:10px 0 0"><?= $s['pct'] !== null ? 'Équivaut à environ <b>' . e(number_format($s['pct'], 1, ',', ' ')) . ' %</b> de « ' . e($envInfo['label']) . ' »' . ($b['activity_id'] ? ' de cette activité' : '') . ' (d\'après les entrées du mois).' : "Pas encore d'entrées ce mois pour calculer le pourcentage équivalent." ?></p>
  <?php endif; ?>
  <?php if (abs($s['arrears']) > 0.004): ?><p class="muted" style="font-size:13px;margin:6px 0 0">Reste des mois précédents : <b><?= money($s['arrears'], $c) ?></b></p><?php endif; ?>
  <div style="display:flex;align-items:center;justify-content:space-between;margin-top:12px;gap:10px">
    <div><small class="muted">Reste à payer fin <?= e(MONTHS_FR[(int) substr($month, 5)]) ?></small><div style="font-size:20px;font-weight:750"><?= money(max(0, $s['remaining']), $c) ?></div></div>
    <?php if ($s['remaining'] > 0.004):
      $amt = $c === 'USD' ? number_format(ceil($s['remaining'] * 100) / 100, 2, ',', '') : (string) ceil($s['remaining']); ?>
    <a class="btn btn-primary" href="<?= e(url('depense', array_filter(['envelope' => $b['envelope'], 'beneficiary_id' => $b['id'], 'activity_id' => $b['activity_id'],
        'account_id' => $b['account_id'], 'amount' => $amt, 'currency' => $c, 'note' => $b['name'] . ' · ' . month_fr($month)]))) ?>"><?= icon('out') ?>Payer</a>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>

<?php
$edit = $editId ? find_owned('beneficiaries', $editId, $uid) : null;
$f = $edit ?? ['id' => null, 'name' => '', 'envelope' => $filter ?: 'remuneration', 'share_mode' => 'mensuel', 'share_value' => '', 'share_currency' => 'FC',
    'activity_id' => null, 'account_id' => null, 'share_since' => date('Y-m-01'), 'archived' => 0];
$actOpts = ['' => 'Toutes les activités'];
foreach ($acts as $a) $actOpts[$a['id']] = $a['name'];
$selEnv = (string) input('envelope', $f['envelope']);
?>
<h2 id="form"><?= $edit ? 'Modifier « ' . e($edit['name']) . ' »' : 'Ajouter un engagement' ?></h2>
<form method="post" class="card" action="<?= e(url('engagements')) ?>">
  <?= csrf_field() ?>
  <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
  <?= field_input('name', 'Pour qui ou pour quoi ?', input('name', $f['name']), 'text', ['required' => true, 'placeholder' => 'Ex. : Justice, loyer du dépôt, vignette…']) ?>
  <div class="field"><span>Dans quelle enveloppe ?</span></div>
  <div class="env-pick">
    <?php foreach ($spendable as $code => $env): ?>
    <label style="--c:<?= $env['color'] ?>"><input type="radio" name="envelope" value="<?= $code ?>" <?= $selEnv === $code ? 'checked' : '' ?>><span class="tile"><?= icon($env['icon']) ?></span><?= e($env['label']) ?></label>
    <?php endforeach; ?>
  </div>
  <?= field_select('share_mode', 'Comment est-ce calculé ?', SHARE_MODES, input('share_mode', $f['share_mode'])) ?>
  <div class="row2">
    <?= field_input('share_value', '% ou montant par mois', input('share_value', $f['share_value'] !== null && $f['share_value'] !== '' ? (float) $f['share_value'] + 0 : ''), 'text', ['inputmode' => 'decimal', 'placeholder' => 'Ex. : 10 ou 300 000']) ?>
    <?= field_select('share_currency', 'Devise', CURRENCIES, $f['share_currency']) ?>
  </div>
  <?= field_select('activity_id', 'Sur quelle activité ?', $actOpts, $f['activity_id']) ?>
  <?= account_field("D'où prendre l'argent ?", $accounts, $f['account_id']) ?>
  <?= field_input('share_since', 'À partir du', $f['share_since'] ?: date('Y-m-01'), 'date') ?>
  <p class="muted" style="font-size:13px;margin-top:0">Pourcentage : part de l'enveloppe choisie (ex. Justice : 10 % des 50 % de la Rémunération de sa moto). Montant par mois : l'application calcule le montant par jour et le pourcentage équivalent.</p>
  <button class="btn btn-primary btn-block"><?= icon('check') ?>Enregistrer</button>
</form>
<?php if ($edit): ?>
<form method="post" action="<?= e(url('engagements')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><button class="btn btn-ghost btn-block" name="action" value="archive"><?= $edit['archived'] ? 'Réactiver' : 'Arrêter cet engagement' ?></button></form>
<?php endif; ?>

<?php $others = all("SELECT * FROM beneficiaries WHERE user_id = ? AND (share_mode = 'aucune' OR archived = 1) ORDER BY archived, name", [$uid]); if ($others): ?>
<h2>Personnes sans montant prévu</h2>
<div class="list">
<?php foreach ($others as $b): ?>
  <a href="<?= e(url('engagements', ['modifier' => $b['id']])) ?>#form" style="<?= $b['archived'] ? 'opacity:.5' : '' ?>"><span class="grow"><?= e($b['name']) ?><br><small><?= e(env_label($b['envelope'])) ?><?= $b['archived'] ? ' · arrêté' : '' ?></small></span><span class="chev"><?= icon('chevron') ?></span></a>
<?php endforeach; ?>
</div>
<?php endif;
