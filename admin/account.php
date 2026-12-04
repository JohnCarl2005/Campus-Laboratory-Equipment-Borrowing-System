<?php
require 'partials.php';
$uid = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $err = change_password($conn, $uid, $_POST['current'], $_POST['new'], $_POST['confirm']);
  if ($err) flash($err, 'err'); else flash('Password changed successfully.');
  header('Location: account.php'); exit;
}
$me = $conn->query("SELECT username, full_name, email FROM users WHERE id=$uid")->fetch_assoc();
admin_header('Account', 'account.php'); ?>
<section class="panel"><h2>My profile</h2>
<p><b>Name:</b> <?= h($me['full_name']) ?><br><b>Username:</b> <?= h($me['username']) ?><br><b>Email:</b> <?= h($me['email']) ?></p></section>
<section class="panel"><h2>Change password</h2>
<form method="post" class="row"><?= csrf_field() ?>
<div><label for="current">Current password</label><input id="current" type="password" name="current" required></div>
<div><label for="new">New password (<?= PASSWORD_MIN ?>+ characters, starts with an uppercase letter, with a number and a special character)</label><input id="new" type="password" name="new" data-pwrule="1" required></div>
<div><label for="confirm">Confirm new password</label><input id="confirm" type="password" name="confirm" required></div>
<button class="sbtn" type="submit">Change password</button></form></section>
<script src="../password-rules.js"></script>
<?php admin_footer();