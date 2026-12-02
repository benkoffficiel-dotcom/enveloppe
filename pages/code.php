<?php
$title = 'Code de sécurité';
$pid = $_SESSION['pending_uid'] ?? null;
$purpose = $_SESSION['pending_purpose'] ?? 'connexion';
if (!$pid) redirect(url('connexion'));
$u = one('SELECT * FROM users WHERE id = ?', [$pid]);
if (!$u) redirect(url('connexion'));
$error = null;
if (is_post()) {
    if (isset($_POST['renvoyer'])) {
        send_code($u, $purpose);
        flash('Un nouveau code a été envoyé (attendez une minute entre deux envois).');
        redirect(url('code'));
    }
    if (verify_code((int) $u['id'], $purpose, (string) ($_POST['code'] ?? ''))) {
        if ($purpose === 'mot_de_passe') {
            $_SESSION['reset_uid'] = $u['id'];
            unset($_SESSION['pending_uid'], $_SESSION['pending_purpose']);
            redirect(url('mot-de-passe', ['etape' => 'nouveau']));
        }
        if ($purpose === 'inscription' && !$u['verified_at']) {
            tx(function () use ($u) {
                q('UPDATE users SET verified_at = NOW() WHERE id = ?', [$u['id']]);
                setup_new_space((int) $u['id'], $u['name']);
            });
            flash('Bienvenue ! Votre espace est prêt. Commencez par créer une activité.');
        }
        if (!empty($_POST['trust'])) {
            trust_device((int) $u['id']);
        }
        login_user((int) $u['id']);
        redirect($purpose === 'inscription' ? url('activites') : url('accueil'));
    }
    $error = 'Code incorrect ou expiré.';
}
?>
<div class="auth-logo"><span class="tile"><?= icon('shield') ?></span><div><h1>Vérification</h1><p>Code envoyé à <?= e($u['email']) ?></p></div></div>
<div class="card">
  <h2>Entrez le code reçu</h2>
  <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" action="<?= e(url('code')) ?>">
    <?= csrf_field() ?>
    <input class="code-input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="••••••" required autofocus>
    <?php if ($purpose !== 'mot_de_passe'): ?>
    <label class="check" style="margin-top:14px"><input type="checkbox" name="trust" value="1"> Faire confiance à cet appareil pendant 30 jours</label>
    <?php endif; ?>
    <button class="btn btn-primary btn-block" style="margin-top:6px">Valider</button>
  </form>
  <form method="post" action="<?= e(url('code')) ?>" style="margin-top:10px"><?= csrf_field() ?><button class="btn btn-ghost btn-block" name="renvoyer" value="1">Renvoyer un code</button></form>
</div>
<div class="links"><a href="<?= e(url('connexion')) ?>">Retour</a></div>
