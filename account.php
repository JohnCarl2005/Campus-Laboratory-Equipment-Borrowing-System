<?php
require 'student_partials.php';
$uid = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if (($_POST['action'] ?? '') === 'questions') {
    $st = $conn->prepare('SELECT password FROM users WHERE id=?'); $st->bind_param('i', $uid); $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $qids = [(int)($_POST['q1'] ?? 0), (int)($_POST['q2'] ?? 0), (int)($_POST['q3'] ?? 0)];
    $answers = [$_POST['a1'] ?? '', $_POST['a2'] ?? '', $_POST['a3'] ?? ''];
    if (!$row || !password_verify($_POST['current'] ?? '', $row['password'])) flash('Current password is incorrect.', 'err');
    elseif ($e = validate_security_input($qids, $answers)) flash($e, 'err');
    else { save_security_answers($conn, $uid, $qids, $answers); flash('Security questions saved.'); }
  } else {
    $err = change_password($conn, $uid, $_POST['current'], $_POST['new'], $_POST['confirm']);
    if ($err) flash($err, 'err'); else flash('Password changed successfully.');
  }
  header('Location: account.php'); exit;
}
$me = $conn->query("SELECT student_id, username, full_name, email FROM users WHERE id=$uid")->fetch_assoc();
$hasQ = count(get_security_questions($conn, $uid)) === AUTH_QUESTIONS_REQUIRED;
student_header('Account', 'account.php'); ?>
<section class="panel"><h2>My profile</h2>
<p><b>Name:</b> <?= h($me['full_name']) ?><br><b>Student ID:</b> <?= h($me['student_id']) ?><br><b>Username:</b> <?= h($me['username']) ?><br><b>Email:</b> <?= h($me['email']) ?></p></section>
<section class="panel"><h2>Change password</h2>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="password">
<div><label for="current">Current password</label><input id="current" type="password" name="current" required></div>
<div><label for="new">New password (<?= PASSWORD_MIN ?>+ characters, starts with an uppercase letter, with a number and a special character)</label><input id="new" type="password" name="new" data-pwrule="1" required></div>
<div><label for="confirm">Confirm new password</label><input id="confirm" type="password" name="confirm" required></div>
<button class="sbtn" type="submit">Change password</button></form></section>
<section class="panel"><h2>Security questions</h2>
<p><?= $hasQ ? 'Your security questions are set. You can change them below.' : '<b>Not set yet.</b> You need them to reset a forgotten password.' ?></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="questions">
<?php for ($i = 1; $i <= 3; $i++): ?>
<label for="q<?= $i ?>">Question <?= $i ?></label><select id="q<?= $i ?>" name="q<?= $i ?>" class="qsel" required><?= question_options(0) ?></select>
<input name="a<?= $i ?>" aria-label="Answer <?= $i ?>" placeholder="Your answer" maxlength="50" autocomplete="off" style="margin-top:6px" required>
<?php endfor; ?>
<label for="qcur">Current password</label><input id="qcur" type="password" name="current" required>
<button type="submit" style="width:auto;padding:10px 18px">Save security questions</button></form>
<script>
(function () {
  var sels = document.querySelectorAll('.qsel');
  function sync() {
    var used = Array.prototype.map.call(sels, function (s) { return s.value; });
    sels.forEach(function (s) { Array.prototype.forEach.call(s.options, function (o) { o.disabled = o.value !== '' && o.value !== s.value && used.indexOf(o.value) !== -1; }); });
  }
  sels.forEach(function (s) { s.addEventListener('change', sync); }); sync();
})();
</script></section>
<script src="password-rules.js"></script>
<?php student_footer();