<?php
$title = 'Conseiller';
$back = url('plus');
if (is_post()) {
    if (input('reset') === '1') {
        q('DELETE FROM advisor_messages WHERE user_id = ?', [$uid]);
    } else {
        advisor_talk($uid, $user, (string) input('message'));
    }
    redirect(url('conseiller') . '#fin');
}
$msgs = advisor_history($uid);
$last = $msgs ? end($msgs) : null;
$chips = $last && $last['role'] === 'assistant' ? ($last['data']['chips'] ?? []) : ['Combien il me reste ?', '50 000 pour le carburant', '200 000 pour le loyer de la maison'];
?>
<div class="chat">
  <div class="bubble bot"><?= advisor_format("Bonjour ! Écrivez ce que vous voulez payer et combien, par exemple « 300 000 pour le loyer » ou « payer Justice 150 000 ». Je vous dis dans quelle enveloppe et depuis quel compte prendre l'argent, si c'est raisonnable ou s'il n'y en a pas assez. Ensuite on en discute.") ?></div>
  <?php foreach ($msgs as $m): ?>
    <div class="bubble <?= $m['role'] === 'user' ? 'me' : 'bot' ?>"><?= advisor_format($m['content']) ?>
      <?php if ($m === $last && !empty($m['data']['action'])): ?>
        <a class="btn btn-primary btn-sm" href="<?= e($m['data']['action']['url']) ?>"><?= icon('check') ?><?= e($m['data']['action']['label']) ?></a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <span id="fin"></span>
</div>
<?php if ($chips): ?><form method="post" class="chat-chips"><?= csrf_field() ?><?php foreach ($chips as $c): ?><button class="pill" name="message" value="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?></form><?php endif; ?>
<form method="post" class="chat-form">
  <?= csrf_field() ?>
  <div class="chat-input">
    <input type="text" name="message" placeholder="Ex. : 300 000 pour le loyer" autocomplete="off" maxlength="800" <?= $msgs ? 'autofocus' : '' ?>>
    <button class="btn btn-primary" aria-label="Envoyer"><?= icon('chevron') ?></button>
  </div>
</form>
<?php if ($msgs): ?>
<form method="post" style="text-align:center;margin-top:8px"><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button class="btn btn-ghost btn-sm">Nouvelle discussion</button></form>
<?php endif; ?>
