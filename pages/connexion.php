<?php
$title = 'Connexion';
if (current_user()) redirect(url('accueil'));
$error = null;
$email = mb_strtolower((string) input('email'));
if (is_post()) {
    $key = $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? '');
    $u = one('SELECT * FROM users WHERE email = ?', [$email]);
    if (too_many_attempts($key)) {
        $error = 'Trop de tentatives. Réessayez dans 15 minutes.';
    } elseif (!$u || !password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
        record_attempt($key);
        $error = 'E-mail ou mot de passe incorrect.';
    } elseif (!$u['verified_at']) {
        $_SESSION['pending_uid'] = $u['id'];
        $_SESSION['pending_purpose'] = 'inscription';
        send_code($u, 'inscription');
        redirect(url('code'));
    } elseif (device_trusted((int) $u['id'])) {
        login_user((int) $u['id']);
        redirect(url('accueil'));
    } else {
        $_SESSION['pending_uid'] = $u['id'];
        $_SESSION['pending_purpose'] = 'connexion';
        if (!send_code($u, 'connexion')) {
            $error = "L'e-mail avec le code n'a pas pu être envoyé. Réessayez dans un instant.";
        } else {
            redirect(url('code'));
        }
    }
}
?>
<div class="auth-logo"><span class="tile"><?= icon('wallet') ?></span><div><h1>Mes enveloppes</h1><p>Chaque franc à sa place.</p></div></div>
<div class="card">
  <h2>Connexion</h2>
  <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" action="<?= e(url('connexion')) ?>">
    <?= csrf_field() ?>
    <?= field_input('email', 'Adresse e-mail', $email, 'email', ['required' => true, 'autocomplete' => 'email', 'autofocus' => true]) ?>
    <?= field_input('password', 'Mot de passe', '', 'password', ['required' => true, 'autocomplete' => 'current-password']) ?>
    <button class="btn btn-primary btn-block"><?= icon('lock') ?>Recevoir mon code</button>
  </form>
  <p class="muted" style="font-size:13px;text-align:center;margin:14px 0 0">Un code de sécurité vous sera envoyé par e-mail.</p>
</div>
<?= install_card() ?>
<div class="links">
  <a href="<?= e(url('mot-de-passe')) ?>">Mot de passe oublié ?</a>
  <?php if (config('allow_signup', true)): ?><br><br>Pas encore de compte ? <a href="<?= e(url('inscription')) ?>">Créer mon espace</a><?php endif; ?>
</div>
