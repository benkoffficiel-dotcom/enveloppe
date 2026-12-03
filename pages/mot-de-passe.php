<?php
$title = 'Mot de passe oublié';
$error = null;
if (($_GET['etape'] ?? '') === 'nouveau') {
    $rid = $_SESSION['reset_uid'] ?? null;
    if (!$rid) redirect(url('connexion'));
    if (is_post()) {
        $pw = (string) ($_POST['password'] ?? '');
        if (mb_strlen($pw) < 8) {
            $error = 'Au moins 8 caractères.';
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $rid]);
            q('DELETE FROM trusted_devices WHERE user_id = ?', [$rid]);
            unset($_SESSION['reset_uid']);
            flash('Mot de passe modifié. Connectez-vous.');
            redirect(url('connexion'));
        }
    }
    ?>
    <div class="auth-logo"><span class="tile"><?= icon('lock') ?></span><div><h1>Nouveau mot de passe</h1></div></div>
    <div class="card">
      <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?>
        <?= field_input('password', 'Nouveau mot de passe', '', 'password', ['required' => true, 'minlength' => 8, 'autocomplete' => 'new-password']) ?>
        <button class="btn btn-primary btn-block">Enregistrer</button>
      </form>
    </div>
    <?php
    return;
}
if (is_post()) {
    $u = one('SELECT * FROM users WHERE email = ? AND verified_at IS NOT NULL', [mb_strtolower((string) input('email'))]);
    if ($u) {
        $_SESSION['pending_uid'] = $u['id'];
        $_SESSION['pending_purpose'] = 'mot_de_passe';
        send_code($u, 'mot_de_passe');
        redirect(url('code'));
    }
    $error = 'Aucun compte vérifié avec cette adresse.';
}
?>
<div class="auth-logo"><span class="tile"><?= icon('lock') ?></span><div><h1>Mot de passe oublié</h1><p>Recevez un code par e-mail.</p></div></div>
<div class="card">
  <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <?= field_input('email', 'Adresse e-mail', '', 'email', ['required' => true]) ?>
    <button class="btn btn-primary btn-block">Recevoir un code</button>
  </form>
</div>
<div class="links"><a href="<?= e(url('connexion')) ?>">Retour</a></div>
