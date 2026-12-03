<?php
$title = 'Réglages';
$back = url('plus');
$error = null;
if (is_post()) {
    $form = (string) input('form');
    if ($form === 'rapport') {
        $email = trim((string) input('report_email'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse e-mail du rapport invalide.';
        } else {
            $day = max(1, min(7, (int) input('report_day', 1)));
            $hour = max(0, min(23, (int) input('report_hour', 7)));
            q('UPDATE users SET report_email = ?, report_day = ?, report_hour = ? WHERE id = ?', [$email ?: null, $day, $hour, $uid]);
            if (input('test')) {
                $fresh = one('SELECT * FROM users WHERE id = ?', [$uid]);
                flash($email && send_weekly_report($fresh) ? "Rapport d'essai envoyé à $email." : "Envoi impossible : vérifiez l'adresse et la configuration e-mail du serveur.", $email ? 'ok' : 'err');
            } else {
                flash('Rapport hebdomadaire enregistré.');
            }
            redirect(url('reglages'));
        }
    } elseif ($form === 'reinitialiser') {
        if (mb_strtoupper(trim((string) input('confirm'))) !== 'RECOMMENCER') {
            $error = 'Pour réinitialiser, écrivez RECOMMENCER dans la case.';
        } elseif (!password_verify((string) input('reset_password'), $user['password_hash'])) {
            $error = 'Mot de passe incorrect : rien n\'a été effacé.';
        } else {
            $acts = user_activities($uid, true);
            $chosen = array_values(array_filter(array_map('intval', (array) ($_POST['reset_acts'] ?? [])), fn($i) => isset($acts[$i])));
            if (input('cible') === 'activites' && !$chosen) {
                flash('Cochez au moins une activité à recommencer : rien n\'a été effacé.', 'err');
            } elseif (input('cible') === 'activites') {
                $del = input('supprimer_activite') === '1';
                foreach ($chosen as $aid) reset_activity($uid, $aid, $del);
                $names = implode(', ', array_map(fn($i) => '« ' . $acts[$i]['name'] . ' »', $chosen));
                flash($names . ($del ? ' : supprimée(s) avec toutes leurs opérations.' : ' : remise(s) à zéro, les opérations sont effacées, les activités et leurs réglages restent.') . ' Les autres activités ne changent pas.');
            } else {
                reset_user_space($uid, $user['name']);
                flash('Votre espace a été réinitialisé : tout est effacé et les réglages sont revenus par défaut. Vous pouvez recommencer.');
            }
            redirect(url('accueil'));
        }
    } elseif ($form === 'taux') {
        $rate = parse_amount(input('usd_rate'));
        q('UPDATE users SET usd_rate = ? WHERE id = ?', [$rate > 0 ? $rate : null, $uid]);
        flash($rate > 0 ? 'Taux enregistré : 1 $ = ' . money($rate, 'FC') : 'Taux supprimé : FC et USD restent séparés.');
        redirect(url('reglages'));
    } elseif ($form === 'pourcentages') {
        $vals = [];
        foreach (array_keys(ENVELOPES) as $k) $vals[$k] = parse_amount(input('pct_' . $k));
        $from = (string) input('valid_from');
        if (abs(array_sum($vals) - 100) > 0.001) {
            $error = 'Le total doit faire exactement 100 % (actuellement ' . array_sum($vals) . ' %).';
        } elseif (!valid_date($from)) {
            $error = "Date d'effet invalide.";
        } elseif (min($vals) < 0) {
            $error = 'Pas de pourcentage négatif.';
        } else {
            q('INSERT INTO allocation_rates (user_id, valid_from, pct_benefice, pct_remuneration, pct_impots, pct_fonctionnement) VALUES (?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE pct_benefice = VALUES(pct_benefice), pct_remuneration = VALUES(pct_remuneration), pct_impots = VALUES(pct_impots), pct_fonctionnement = VALUES(pct_fonctionnement)',
                [$uid, $from, $vals['benefice'], $vals['remuneration'], $vals['impots'], $vals['fonctionnement']]);
            flash('Nouveaux pourcentages appliqués à partir du ' . date_fr($from) . '. Les entrées déjà enregistrées ne sont pas recalculées.');
            redirect(url('reglages'));
        }
    } elseif ($form === 'categorie') {
        $env = (string) input('envelope');
        if (input('delete') && ($cid = int_input('delete'))) {
            $used = scalar('SELECT COUNT(*) FROM expenses WHERE category_id = ?', [$cid]);
            if ($used) flash('Catégorie utilisée par des dépenses : elle est conservée.', 'err');
            else q('DELETE FROM categories WHERE id = ? AND user_id = ?', [$cid, $uid]);
        } elseif (ensure_category($uid, $env, (string) input('name')) && $env !== 'benefice') {
            flash('Catégorie ajoutée.');
        }
        redirect(url('reglages') . '#categories');
    } elseif ($form === 'beneficiaire') {
        if ($bid = int_input('archive')) {
            q('UPDATE beneficiaries SET archived = 1 - archived WHERE id = ? AND user_id = ?', [$bid, $uid]);
        } elseif (($n = trim((string) input('name'))) !== '') {
            insert('beneficiaries', ['user_id' => $uid, 'name' => mb_substr($n, 0, 120)]);
            flash('Bénéficiaire ajouté.');
        }
        redirect(url('reglages') . '#beneficiaires');
    } elseif ($form === 'profil') {
        $name = trim((string) input('name'));
        $pw = (string) ($_POST['password'] ?? '');
        $cur = (string) ($_POST['current_password'] ?? '');
        if ($name !== '') q('UPDATE users SET name = ? WHERE id = ?', [mb_substr($name, 0, 120), $uid]);
        if ($pw !== '') {
            if (!password_verify($cur, $user['password_hash'])) { flash('Mot de passe actuel incorrect.', 'err'); redirect(url('reglages')); }
            if (mb_strlen($pw) < 8) { flash('Nouveau mot de passe trop court (8 caractères minimum).', 'err'); redirect(url('reglages')); }
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $uid]);
            q('DELETE FROM trusted_devices WHERE user_id = ?', [$uid]);
        }
        flash('Profil mis à jour.');
        redirect(url('reglages'));
    }
}
$user = one('SELECT * FROM users WHERE id = ?', [$uid]);
$rates = all('SELECT * FROM allocation_rates WHERE user_id = ? ORDER BY valid_from DESC', [$uid]);
$current = rate_for($uid, today());
$cats = all('SELECT * FROM categories WHERE user_id = ? ORDER BY envelope, name', [$uid]);
$bens = all('SELECT * FROM beneficiaries WHERE user_id = ? ORDER BY archived, id', [$uid]);
$days = array_slice(DAYS_FR, 1, null, true);
?>
<?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<h2 id="pourcentages"><?= icon('percent') ?> Pourcentages de répartition</h2>
<form method="post" class="card" id="pct-form">
  <?= csrf_field() ?><input type="hidden" name="form" value="pourcentages">
  <div class="row2">
  <?php foreach (ENVELOPES as $k => $env): ?>
    <?= field_input('pct_' . $k, $env['label'] . ' (%)', (float) $current['pct_' . $k] + 0, 'text', ['inputmode' => 'decimal', 'data-pct' => true, 'required' => true]) ?>
  <?php endforeach; ?>
  </div>
  <p style="margin:0 0 12px">Total : <b id="pct-total">100 %</b></p>
  <?= field_input('valid_from', "S'applique à partir du", today(), 'date', ['required' => true]) ?>
  <button class="btn btn-primary btn-block">Enregistrer les pourcentages</button>
  <?php if (count($rates) > 0): ?>
  <h3>Historique</h3>
  <div class="scroll-x"><table class="t"><tr><th>Depuis</th><?php foreach (ENVELOPES as $env) echo '<th class="r">' . e($env['label']) . '</th>'; ?></tr>
  <?php foreach ($rates as $r): ?><tr><td><?= $r['valid_from'] === '2000-01-01' ? 'Début' : e(date_fr($r['valid_from'])) ?></td><?php foreach (ENVELOPES as $k => $_) echo '<td class="r">' . ((float) $r['pct_' . $k] + 0) . ' %</td>'; ?></tr><?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</form>

<h2 id="rapport"><?= icon('mail') ?> Rapport hebdomadaire par e-mail</h2>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="form" value="rapport">
  <?= field_input('report_email', 'Envoyer à', $user['report_email'], 'email', ['placeholder' => 'vous@exemple.com']) ?>
  <div class="row2">
    <?= field_select('report_day', 'Jour', $days, $user['report_day']) ?>
    <?php $hours = []; for ($h = 0; $h < 24; $h++) $hours[$h] = sprintf('%02d h 00', $h); ?>
    <?= field_select('report_hour', 'Heure (Kinshasa)', $hours, $user['report_hour']) ?>
  </div>
  <div class="actions"><button class="btn btn-primary">Enregistrer</button><button class="btn btn-ghost" name="test" value="1">Enregistrer et envoyer un essai</button></div>
  <p class="muted" style="font-size:13px;margin-bottom:0">Laissez l'adresse vide pour ne rien recevoir.</p>
</form>

<h2 id="taux"><?= icon('globe') ?> Taux de change (facultatif)</h2>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="form" value="taux">
  <p class="muted" style="margin-top:0">Les francs et les dollars restent toujours séparés. Ce taux sert seulement à afficher « tout converti » dans le tableau de bord et les rapports.</p>
  <?= field_input('usd_rate', '1 $ = … FC', $user['usd_rate'] ? (float) $user['usd_rate'] + 0 : '', 'text', ['inputmode' => 'decimal', 'placeholder' => 'Ex. : 2850']) ?>
  <button class="btn btn-primary btn-block">Enregistrer le taux</button>
</form>

<h2 id="categories"><?= icon('tag') ?> Catégories de dépenses</h2>
<div class="card">
<?php foreach (ENVELOPES as $k => $env): if ($k === 'benefice') continue; ?>
  <h3 style="margin-top:6px"><?= envelope_chip($k) ?></h3>
  <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
  <?php foreach ($cats as $c): if ($c['envelope'] !== $k) continue; ?>
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="form" value="categorie"><button class="pill" name="delete" value="<?= $c['id'] ?>" title="Supprimer" onclick="return confirm('Supprimer cette catégorie ?')"><?= e($c['name']) ?> ×</button></form>
  <?php endforeach; ?>
  </div>
  <form method="post" style="display:flex;gap:8px;margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="form" value="categorie"><input type="hidden" name="envelope" value="<?= $k ?>">
    <input name="name" placeholder="Nouvelle catégorie" required><button class="btn btn-ghost"><?= icon('plus') ?></button></form>
<?php endforeach; ?>
</div>

<h2 id="beneficiaires"><?= icon('users') ?> Bénéficiaires de la rémunération</h2>
<div class="card">
  <p class="muted" style="margin-top:0">La Rémunération (<?= (float) $current['pct_remuneration'] + 0 ?> %) se partage entre vous et vos associés. Pour donner à quelqu'un un pourcentage ou un montant par mois, utilisez <a href="<?= e(url('engagements')) ?>">Engagements à payer</a>.</p>
  <div class="list" style="box-shadow:none;margin-bottom:10px">
  <?php foreach ($bens as $b): ?>
    <div style="<?= $b['archived'] ? 'opacity:.5' : '' ?>"><span class="grow"><?= e($b['name']) ?></span>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="form" value="beneficiaire"><button class="btn btn-ghost btn-sm" name="archive" value="<?= $b['id'] ?>"><?= $b['archived'] ? 'Réactiver' : 'Retirer' ?></button></form></div>
  <?php endforeach; ?>
  </div>
  <form method="post" style="display:flex;gap:8px"><?= csrf_field() ?><input type="hidden" name="form" value="beneficiaire"><input name="name" placeholder="Nom de l'associé" required><button class="btn btn-ghost"><?= icon('plus') ?></button></form>
</div>

<h2><?= icon('lock') ?> Mon profil</h2>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="form" value="profil">
  <?= field_input('name', 'Nom', $user['name'], 'text', ['required' => true]) ?>
  <?= field_input('current_password', 'Mot de passe actuel (pour en changer)', '', 'password', ['autocomplete' => 'current-password']) ?>
  <?= field_input('password', 'Nouveau mot de passe', '', 'password', ['autocomplete' => 'new-password', 'minlength' => 8]) ?>
  <button class="btn btn-primary btn-block">Enregistrer</button>
</form>

<h2 id="reinitialiser" style="color:#dc2626"><?= icon('alert') ?> Recommencer à zéro</h2>
<form method="post" class="card reset-form" style="border:1px solid #fca5a5">
  <?= csrf_field() ?><input type="hidden" name="form" value="reinitialiser">
  <div class="field"><span>Que voulez-vous recommencer ?</span></div>
  <div class="checks">
    <label class="check"><input type="radio" name="cible" value="tout" checked> Tout mon espace</label>
    <label class="check"><input type="radio" name="cible" value="activites"> Une ou plusieurs activités</label>
  </div>
  <div class="checks reset-one">
    <?php foreach (user_activities($uid, true) as $a): ?><label class="check"><input type="checkbox" name="reset_acts[]" value="<?= $a['id'] ?>"> <?= e($a['name']) ?></label><?php endforeach; ?>
  </div>
  <label class="check reset-one"><input type="checkbox" name="supprimer_activite" value="1"> Supprimer aussi ces activités elles-mêmes</label>
  <p class="muted reset-one" style="margin-top:0;font-size:13px">Activités cochées : leurs entrées, dépenses, transferts, imports et les lignes de budget qui ne concernent qu'elles sont effacés. Les activités et leurs connecteurs restent (un connecteur réimporte depuis sa date de début), sauf si vous cochez la case. Les autres activités ne changent pas.</p>
  <p class="reset-all" style="margin-top:0">Tout mon espace : efface <b>toutes</b> vos données : activités, entrées, dépenses, transferts, comptes, budget, équipe, conseiller, alertes et reçus. Les pourcentages (10/50/18/22), les catégories, le taux et le rapport reviennent par défaut. Votre compte (e-mail et mot de passe) est conservé. <b>C'est définitif.</b></p>
  <?= field_input('confirm', 'Écrivez RECOMMENCER', '', 'text', ['required' => true, 'autocomplete' => 'off', 'placeholder' => 'RECOMMENCER']) ?>
  <?= field_input('reset_password', 'Votre mot de passe', '', 'password', ['required' => true, 'autocomplete' => 'current-password']) ?>
  <button class="btn btn-danger btn-block"><?= icon('x') ?>Tout effacer et recommencer</button>
</form>
