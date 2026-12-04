<?php
require 'config.php';
require 'otp.php';
if (isset($_SESSION['user_id'])) { header('Location: ' . home_for_role($_SESSION['role'])); exit; }
// When a lock is over, reset the session counter so the "Forgot password?" prompt disappears
if (!empty($_SESSION['lock_until_ts']) && time() >= $_SESSION['lock_until_ts']) { unset($_SESSION['lock_until_ts'], $_SESSION['login_fails']); }
$error = ''; $flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$lockSecs = 0; $lockWhy = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $ipLeft = ip_block_seconds_left($conn);
  if ($ipLeft > 0) {
    $lockSecs = $ipLeft; $lockWhy = 'Too many failed log-ins from your network.';
  } elseif (!captcha_check('login', $_POST['captcha'] ?? '')) {
    // Decision: a wrong CAPTCHA is NOT counted as a failed log-in (the password is never checked)
    $error = 'The CAPTCHA was incorrect. Please try again.';
    log_event($conn, 'CAPTCHA_FAILED', null, trim($_POST['student_id'] ?? ''), 'login');
  } else {
    $sid = trim($_POST['student_id'] ?? ''); $pw = $_POST['password'] ?? '';
    $st = $conn->prepare('SELECT id, full_name, email, password, role, is_verified, failed_attempts,
      (last_failed_at IS NULL OR last_failed_at < DATE_SUB(NOW(), INTERVAL ' . (int)FAIL_RESET_MINUTES . ' MINUTE)) AS stale,
      (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
      TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS secs_left
      FROM users WHERE username=?');
    $st->bind_param('s', $sid); $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if ($u && $u['is_locked']) {
      $lockSecs = max(1, (int)$u['secs_left']); $lockWhy = 'This account is temporarily locked.';
      log_event($conn, 'LOGIN_BLOCKED', (int)$u['id'], $sid, 'account is locked');
    } elseif ($u && password_verify($pw, $u['password'])) {
      // Password is right: NO session yet. Send an OTP and go to the OTP page.
      $purpose = $u['is_verified'] ? 'login' : 'register';   // an unverified account must verify first
      [$sent, $err] = otp_issue($conn, (int)$u['id'], $purpose, $u['email']);
      log_event($conn, 'LOGIN_PASSWORD_OK', (int)$u['id'], $sid, $purpose);
      $_SESSION['otp_flow'] = ['uid' => (int)$u['id'], 'purpose' => $purpose, 'at' => time()];
      if (!$sent) $_SESSION['otp_error'] = $err;
      header('Location: verify_otp.php'); exit;
    } else {
      $error = 'Invalid username or password.';
      record_failed_login($conn, $sid);
      log_event($conn, 'LOGIN_FAILED', $u ? (int)$u['id'] : null, $sid, $u ? 'wrong password' : 'unknown username');
      // Show the attempt of the current round (1, 2, 3). For a real account it follows the account's own count,
      // for an unknown username it follows the same pattern, so nothing reveals whether the account exists.
      $prevFails = (int)($_SESSION['login_fails'] ?? 0);
      $_SESSION['login_fails'] = $u ? attempt_round(effective_failures($u) + 1) : ($prevFails >= LOCKOUT_EVERY ? 1 : $prevFails + 1);
      if ($u) {
        $secs = register_account_failure($conn, $u);
        if ($secs > 0) {
          $tier = lockout_tier_for(effective_failures($u) + 1);
          $lockSecs = $secs; $lockWhy = 'Too many failed log-ins. Lockout tier ' . $tier . ': this account is locked.';
          log_event($conn, 'ACCOUNT_LOCKED', (int)$u['id'], $sid, 'tier ' . $tier . ': ' . $secs . ' seconds');
          alert_lockout($conn, (int)$u['id'], effective_failures($u) + 1, $tier, $secs);   // email the owner (once per tier)
        }
      }
      $ipLeft = ip_block_seconds_left($conn);   // this failure may have reached the IP limit
      if ($ipLeft > 0) log_event($conn, 'IP_BLOCKED', null, $sid, IP_BLOCK_THRESHOLD . ' failures in ' . IP_BLOCK_WINDOW_MINUTES . ' minutes');
      if ($ipLeft > $lockSecs) { $lockSecs = $ipLeft; $lockWhy = 'Too many failed log-ins from your network.'; }
    }
  }
  if ($lockSecs > 0) { $_SESSION['lock_until_ts'] = time() + $lockSecs; }
}
if (!$lockSecs) {   // page opened or refreshed while a lock is still running
  $sessLeft = (!empty($_SESSION['lock_until_ts']) && $_SESSION['lock_until_ts'] > time()) ? $_SESSION['lock_until_ts'] - time() : 0;
  $lockSecs = max($sessLeft, ip_block_seconds_left($conn));
  if ($lockSecs) $lockWhy = 'Too many failed log-ins.';
}
$showForgot = ($_SESSION['login_fails'] ?? 0) >= FORGOT_AFTER_FAILURES;
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Log in | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css"></head>
<body><div class="wrap"><div class="card">
<h1>Log in</h1><p class="sub">Campus Laboratory Equipment Borrowing System</p>
<?php if ($flash): ?><div class="msg okmsg"><?= h($flash) ?></div><?php endif; ?>
<?php if ($lockSecs): ?><div class="msg err"><?= h($lockWhy) ?> Please wait <b id="cd"><?= (int)$lockSecs ?></b> second(s) before trying again.</div>
<?php elseif ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
<?php if (($_SESSION['login_fails'] ?? 0) > 0): ?><p class="attempts" style="color:var(--bad);font-weight:600">Failed log-in attempts: <b><?= (int)$_SESSION['login_fails'] ?> of <?= (int)LOCKOUT_EVERY ?></b></p><?php endif; ?>
<form method="post">
<label for="student_id">Username</label><input id="student_id" name="student_id" maxlength="<?= USERNAME_MAX ?>" required autofocus>
<label for="password">Password</label><input id="password" type="password" name="password" required>
<?php if ($showForgot): ?><p class="forgot">Having trouble logging in? <a href="forgot_password.php">Forgot password?</a></p><?php endif; ?>
<?= captcha_field('login') ?>
<button type="submit"<?= $lockSecs ? ' disabled' : '' ?>>Log in</button></form>
<p class="alt">No account yet? <a href="register.php">Register</a></p>
<div class="back-wrap"><a class="back" href="index.php"><span class="back-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg></span><span class="back-txt"><b>Back to home</b></span></a></div>
<?php if ($lockSecs): ?><script>
(function () {
  var n = <?= (int)$lockSecs ?>, el = document.getElementById('cd');
  var t = setInterval(function () { n--; if (n <= 0) { clearInterval(t); location.href = 'login.php'; return; } el.textContent = n; }, 1000);
})();
</script><?php endif; ?>
<script src="captcha.js"></script>
</div></div></body></html>