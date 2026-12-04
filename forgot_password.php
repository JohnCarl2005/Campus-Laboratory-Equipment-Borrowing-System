<?php
require 'config.php';
require 'otp.php';
if (isset($_SESSION['user_id'])) { header('Location: ' . home_for_role($_SESSION['role'])); exit; }

function clear_reset_session() { unset($_SESSION['reset_sid'], $_SESSION['reset_uid'], $_SESSION['reset_ok'], $_SESSION['otp_flow']); }
// For a username that does not exist we show believable questions, so nobody can tell whether it exists
function fake_question_ids($sid) {
  $h = crc32(strtolower($sid)); $ids = array_keys(QUESTION_BANK); $out = [];
  for ($i = 0; $i < AUTH_QUESTIONS_REQUIRED; $i++) {
    $k = $h % count($ids); $out[] = $ids[$k]; array_splice($ids, $k, 1); $h = intdiv($h, 7) + 13;
  }
  return $out;
}
if (isset($_GET['restart'])) { clear_reset_session(); header('Location: forgot_password.php'); exit; }

$error = '';
$ipLeft = ip_block_seconds_left($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($ipLeft > 0) {
    $error = 'Too many failed attempts from your network. Please wait ' . $ipLeft . ' second(s) and try again.';
  } elseif ($action === 'lookup' && !captcha_check('forgot', $_POST['captcha'] ?? '')) {
    clear_reset_session();
    $error = 'The CAPTCHA was incorrect. Please try again.';
    log_event($conn, 'CAPTCHA_FAILED', null, trim($_POST['student_id'] ?? ''), 'forgot password');
  } elseif ($action === 'lookup') {
    clear_reset_session();
    $sid = trim($_POST['student_id'] ?? '');
    if ($sid === '') { $error = 'Enter your username.'; }
    else {
      $st = $conn->prepare("SELECT id FROM users WHERE username=? AND role='student' AND is_verified=1");
      $st->bind_param('s', $sid); $st->execute();
      $u = $st->get_result()->fetch_assoc();
      $real = $u && count(get_security_questions($conn, (int)$u['id'])) === AUTH_QUESTIONS_REQUIRED;
      $_SESSION['reset_sid'] = $sid;
      $_SESSION['reset_uid'] = $real ? (int)$u['id'] : 0;   // 0 = pretend it exists
    }
  } elseif ($action === 'answer' && isset($_SESSION['reset_sid'])) {
    $sid = $_SESSION['reset_sid']; $uid = (int)($_SESSION['reset_uid'] ?? 0);
    $slot = (int)($_POST['slot'] ?? 0); $a1 = (string)($_POST['a1'] ?? ''); $a2 = (string)($_POST['a2'] ?? '');
    if ($slot < 1 || $slot > AUTH_QUESTIONS_REQUIRED) $error = 'Choose one of the questions.';
    elseif (trim($a1) === '' || trim($a2) === '') $error = 'Enter your answer in both fields.';
    elseif (norm_answer($a1) !== norm_answer($a2)) $error = 'The two answers do not match.';   // checked before anything else
    else {
      $lockLeft = $uid ? account_lock_seconds($conn, $uid) : 0;
      if ($lockLeft > 0) {
        $error = 'This account is temporarily locked. Please wait ' . $lockLeft . ' second(s).';
      } else {
        $correct = false;
        if ($uid) {
          foreach (get_security_questions($conn, $uid) as $r) {
            if ((int)$r['slot'] === $slot) $correct = password_verify(norm_answer($a1), $r['answer_hash']);
          }
        }
        if ($correct) {
          $email = $conn->query('SELECT email FROM users WHERE id=' . $uid)->fetch_assoc()['email'];
          [$sent, $mailErr] = otp_issue($conn, $uid, 'reset', $email);
          $_SESSION['otp_flow'] = ['uid' => $uid, 'purpose' => 'reset', 'at' => time()];
          if (!$sent) $_SESSION['otp_error'] = $mailErr;
          unset($_SESSION['reset_sid'], $_SESSION['reset_uid']);
          header('Location: verify_otp.php'); exit;
        }
        // A wrong answer counts toward the same lockout as log-in
        record_failed_login($conn, $sid);
        $rowF = $uid ? $conn->query('SELECT id, failed_attempts, (last_failed_at IS NULL OR last_failed_at < DATE_SUB(NOW(), INTERVAL ' . (int)FAIL_RESET_MINUTES . ' MINUTE)) AS stale FROM users WHERE id=' . $uid)->fetch_assoc() : null;
        $prevR = (int)($_SESSION['reset_fails'] ?? 0);
        $_SESSION['reset_fails'] = $rowF ? attempt_round(effective_failures($rowF) + 1) : ($prevR >= LOCKOUT_EVERY ? 1 : $prevR + 1);
        log_event($conn, 'RESET_ANSWER_FAILED', $uid ?: null, $sid, '');
        $error = 'The answer is incorrect.';
        if ($uid) {
          $row = $rowF;
          $secs = register_account_failure($conn, $row);
          if ($secs > 0) { $error .= ' Lockout tier ' . lockout_tier_for(effective_failures($row) + 1) . ': this account is locked for ' . $secs . ' seconds.'; log_event($conn, 'ACCOUNT_LOCKED', $uid, $sid, 'tier ' . lockout_tier_for(effective_failures($row) + 1) . ': ' . $secs . ' seconds (password reset)'); alert_lockout($conn, $uid, effective_failures($row) + 1, lockout_tier_for(effective_failures($row) + 1), $secs); }
        }
      }
    }
  } elseif ($action === 'newpass') {
    $ok = $_SESSION['reset_ok'] ?? null;
    $new = $_POST['new'] ?? ''; $confirm = $_POST['confirm'] ?? '';
    if (!$ok || time() - (int)$ok['at'] > 600) {
      clear_reset_session();
      $error = 'Your reset session has expired. Please start again.';
    } elseif ($e = password_error($new)) { $error = $e; }
    elseif ($new !== $confirm) { $error = 'Passwords do not match.'; }
    else {
      $uid = (int)$ok['uid'];
      $hash = password_hash($new, PASSWORD_DEFAULT);
      $up = $conn->prepare('UPDATE users SET password=?, failed_attempts=0, last_failed_at=NULL, locked_until=NULL WHERE id=?');
      $up->bind_param('si', $hash, $uid); $up->execute();
      log_event($conn, 'PASSWORD_RESET', $uid, null, '');
      send_security_alert($conn, $uid, 'PASSWORD_CHANGED');
      clear_reset_session();
      unset($_SESSION['login_fails'], $_SESSION['lock_until_ts'], $_SESSION['reset_fails']);
      $_SESSION['flash'] = 'Password reset successfully. You can now log in.';
      header('Location: login.php'); exit;
    }
  }
}

// Which step to show. Change Password opens ONLY when the server has recorded a correct OTP.
$ok = $_SESSION['reset_ok'] ?? null;
if ($ok && time() - (int)$ok['at'] <= 600) $mode = 'newpass';
elseif (isset($_SESSION['reset_sid'])) $mode = 'answers';
else $mode = 'lookup';

$qs = [];
if ($mode === 'answers') {
  $bank = QUESTION_BANK;
  if (!empty($_SESSION['reset_uid'])) {
    foreach (get_security_questions($conn, (int)$_SESSION['reset_uid']) as $r) { $qs[(int)$r['slot']] = $bank[(int)$r['question_id']] ?? 'Security question'; }
  } else {
    foreach (fake_question_ids($_SESSION['reset_sid']) as $i => $qid) { $qs[$i + 1] = $bank[$qid]; }
  }
}
$subs = [
  'lookup'  => 'Enter your username to start.',
  'answers' => 'Choose one of your security questions and answer it.',
  'newpass' => 'Your code was accepted. Choose a new password.',
];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Forgot password | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css"></head>
<body><div class="wrap"><div class="card">
<h1><?= $mode === 'newpass' ? 'Change password' : 'Forgot password' ?></h1>
<p class="sub"><?= h($subs[$mode]) ?></p>
<?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>

<?php if (!empty($_SESSION['reset_fails'])): ?><p class="attempts" style="color:var(--bad);font-weight:600">Failed attempts: <b><?= (int)$_SESSION['reset_fails'] ?> of <?= (int)LOCKOUT_EVERY ?></b></p><?php endif; ?>
<?php if ($mode === 'lookup'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="lookup">
<label for="student_id">Username</label><input id="student_id" name="student_id" maxlength="<?= USERNAME_MAX ?>" value="<?= h($_POST['student_id'] ?? '') ?>" required autofocus>
<?= captcha_field('forgot') ?>
<button type="submit">Continue</button></form>

<?php elseif ($mode === 'answers'): ?>
<form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="answer">
<label for="slot">Choose the following question</label>
<select id="slot" name="slot" required><option value="">Choose a question</option>
<?php foreach ($qs as $slot => $text): ?><option value="<?= (int)$slot ?>"><?= h($text) ?></option><?php endforeach; ?></select>
<label for="a1">Your answer</label><input id="a1" name="a1" maxlength="50" autocomplete="off" required>
<label for="a2">Re-enter answer</label><input id="a2" name="a2" maxlength="50" autocomplete="off" required>
<button type="submit">Continue</button></form>

<?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="newpass">
<label for="new">New password (<?= PASSWORD_MIN ?>+ characters, starts with an uppercase letter, with a number and a special character)</label><input id="new" type="password" name="new" data-pwrule="1" required autofocus>
<label for="confirm">Confirm new password</label><input id="confirm" type="password" name="confirm" required>
<button type="submit">Change password</button></form>
<?php endif; ?>
<p class="alt"><?= $mode === 'lookup' ? '' : '<a href="forgot_password.php?restart=1">Start over</a> &nbsp;|&nbsp; ' ?><a href="login.php">Back to log in</a></p>
<script src="password-rules.js"></script>
<script src="captcha.js"></script>
</div></div></body></html>