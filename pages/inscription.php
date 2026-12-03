<?php
$title = 'Créer mon espace';
if (!config('allow_signup', true)) redirect(url('connexion'));
$error = null;
$name = (string) input('name');
$email = mb_strtolower((string) input('email'));
if (is_post()) {
    $pw = (string) ($_POST['password'] ?? '');
    $existing = one('SELECT * FROM users WHERE email = ?', [$email]);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Indiquez votre nom et une adresse e-mail valide.';
    } elseif (mb_strlen($pw) < 8) {
        $error = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($existing && $existing['verified_at']) {
        $error = 'Un compte existe déjà avec cette adresse. Connectez-vous.';
    } else {
        if ($existing) {
            update('users', ['name' => $name, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT)], (int) $existing['id']);
            $uidNew = (int) $existing['id'];
        } else {
            $uidNew = insert('users', ['email' => $email, 'name' => mb_substr($name, 0, 120), 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'report_email' => $email]);
        }
        $_SESSION['pending_uid'] = $uidNew;
        $_SESSION['pending_purpose'] = 'inscription';
        send_code(one('SELECT * FROM users WHERE id = ?', [$uidNew]), 'inscription');
        redirect(url('code'));
    }
}
?>
<div class="auth-logo"><span class="tile"><?= icon('wallet') ?></span><div><h1>Mes enveloppes</h1><p>Créez votre espace privé.</p></div></div>
<div class="card">
  <h2>Créer mon espace</h2>
  <?php if ($error): ?><div class="flash flash-err"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" action="<?= e(url('inscription')) ?>">
    <?= csrf_field() ?>
    <?= field_input('name', 'Votre nom', $name, 'text', ['required' => true, 'autocomplete' => 'name']) ?>
    <?= field_input('email', 'Adresse e-mail', $email, 'email', ['required' => true, 'autocomplete' => 'email']) ?>
    <?= field_input('password', 'Mot de passe (8 caractères minimum)', '', 'password', ['required' => true, 'minlength' => 8, 'autocomplete' => 'new-password']) ?>
    <button class="btn btn-primary btn-block">Continuer</button>
  </form>
</div>
<div class="links">Déjà inscrit ? <a href="<?= e(url('connexion')) ?>">Se connecter</a></div>
