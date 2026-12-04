<?php
require 'config.php';
require 'otp.php';
if (isset($_SESSION['user_id'])) { header('Location: ' . home_for_role($_SESSION['role'])); exit; }
if (isset($_GET['cancel'])) { unset($_SESSION['otp_flow']); header('Location: login.php'); exit; }

// The OTP step cannot be skipped: without a started flow, send the user back
$flow = $_SESSION['otp_flow'] ?? null;
if (!$flow || time() - (int)$flow['at'] > 900 || !array_key_exists($flow['purpose'], OTP_PURPOSES)) {
  unset($_SESSION['otp_flow']);
  header('Location: login.php'); exit;
}
$uid = (int)$flow['uid']; $purpose = $flow['purpose'];
$u = $conn->query('SELECT id, full_name, email, role, is_verified FROM users WHERE id=' . $uid)->fetch_assoc();
if (!$u) { unset($_SESSION['otp_flow']); header('Location: login.php'); exit; }

$error = $_SESSION['otp_error'] ?? ''; $notice = $_SESSION['otp_notice'] ?? '';
unset($_SESSION['otp_error'], $_SESSION['otp_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'resend') {
    [$ok, $msg] = otp_resend($conn, $uid, $purpose, $u['email']);
    if ($ok) $notice = 'A new code was sent. The previous code no longer works.'; else $error = $msg;
  } else {
    [$ok, $msg] = otp_verify($conn, $uid, $purpose, $_POST['code'] ?? '');
    if (!$ok) { $error = $msg; }
    elseif ($purpose === 'register') {
      $conn->query('UPDATE users SET is_verified=1 WHERE id=' . $uid);
      unset($_SESSION['otp_flow']);
      $_SESSION['flash'] = 'Your account is verified. You can now log in.';
      header('Location: login.php'); exit;
    } elseif ($purpose === 'login') {
      if (!$u['is_verified']) { unset($_SESSION['otp_flow']); header('Location: login.php'); exit; }
      $conn->query('UPDATE users SET failed_attempts=0, last_failed_at=NULL, locked_until=NULL WHERE id=' . $uid);
      log_event($conn, 'LOGIN_SUCCESS', $uid, null, '');
      unset($_SESSION['otp_flow'], $_SESSION['login_fails'], $_SESSION['lock_until_ts'], $_SESSION['reset_fails']);
      session_regenerate_id(true);
      $_SESSION['user_id'] = $u['id']; $_SESSION['name'] = $u['full_name']; $_SESSION['role'] = $u['role'];
      $_SESSION['last_activity'] = time();
      $_SESSION['login_at'] = time();
      header('Location: ' . home_for_role($u['role'])); exit;
    } else {   // reset: the server now remembers that the OTP was accepted
      unset($_SESSION['otp_flow']);
      $_SESSION['reset_ok'] = ['uid' => $uid, 'at' => time()];
      header('Location: forgot_password.php'); exit;
    }
  }
}

$s = otp_status($conn, $uid, $purpose);
$st = $conn->prepare('SELECT expires_at FROM otp_codes WHERE user_id=? AND purpose=? AND used=0 AND cancelled=0 ORDER BY id DESC LIMIT 1');
$st->bind_param('is', $uid, $purpose); $st->execute();
$act = $st->get_result()->fetch_assoc();
$expText = $act ? date('g:i A', strtotime($act['expires_at'])) : '';
$titles = ['register' => 'Verify your account', 'login' => 'Enter your log-in code', 'reset' => 'Enter your reset code'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($titles[$purpose]) ?> | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css"></head>
<body><div class="wrap"><div class="card">
<h1><?= h($titles[$purpose]) ?></h1>
<p class="sub">We sent a 6-digit code to <b><?= h(mask_email($u['email'])) ?></b>.
<?= $expText ? 'It expires at <b>' . h($expText) . '</b>.' : 'There is no active code right now. Request a new one below.' ?></p>
<?php if ($notice): ?><div class="msg okmsg"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
<form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="verify">
<label for="code">6-digit code</label>
<input id="code" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="123456" required autofocus>
<button type="submit">Verify</button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
<button type="submit" id="resendBtn" class="ghostbtn" disabled>Resend code</button>
<span id="resendInfo" class="hint"></span></form>
<p class="alt"><a href="verify_otp.php?cancel=1">Cancel and go back to log in</a></p>
<script>
(function () {
  var wait = <?= (int)$s['wait'] ?>, left = <?= (int)$s['left'] ?>;
  var btn = document.getElementById('resendBtn'), info = document.getElementById('resendInfo');
  function paint() {
    if (left <= 0) { btn.disabled = true; info.textContent = 'No resends left. Try again later.'; return; }
    if (wait > 0) { btn.disabled = true; info.textContent = 'You can resend in ' + wait + ' second(s). ' + left + ' resend(s) left.'; return; }
    btn.disabled = false; info.textContent = left + ' resend(s) left.';
  }
  paint();
  if (left > 0 && wait > 0) {
    var t = setInterval(function () { wait--; paint(); if (wait <= 0) clearInterval(t); }, 1000);
  }
})();
</script>
</div></div></body></html>