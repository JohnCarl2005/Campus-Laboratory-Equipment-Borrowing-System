<?php
require 'config.php';
require 'otp.php';
if (isset($_SESSION['user_id'])) { header('Location: ' . home_for_role($_SESSION['role'])); exit; }
$error = '';
$qsel = [(int)($_POST['q1'] ?? 0), (int)($_POST['q2'] ?? 0), (int)($_POST['q3'] ?? 0)];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $idn = trim($_POST['id_number'] ?? ''); $uname = trim($_POST['username'] ?? '');
  $name = trim($_POST['full_name'] ?? ''); $email = trim($_POST['email'] ?? '');
  $pw = $_POST['password'] ?? ''; $pw2 = $_POST['confirm'] ?? '';
  $answers = [$_POST['a1'] ?? '', $_POST['a2'] ?? '', $_POST['a3'] ?? ''];
  $nameLen = mb_strlen($name);
  if (!captcha_check('register', $_POST['captcha'] ?? '')) $error = 'The CAPTCHA was incorrect. Please try again.';
  elseif (!$idn || !$uname || !$name || !$email || $pw === '') $error = 'Fill in all fields.';
  elseif (!preg_match(ID_NUMBER_PATTERN, $idn)) $error = 'Student ID must follow the format xxxx-xxxx.';
  elseif ($e = username_error($uname)) $error = $e;
  elseif ($nameLen < 2 || $nameLen > NAME_MAX) $error = 'Full name must be between 2 and ' . NAME_MAX . ' characters.';
  elseif (!preg_match('/^\p{L}+(?: \p{L}+)*$/u', $name)) $error = 'Full name may contain letters and spaces only (no numbers or special characters).';
  elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
  elseif (function_exists('checkdnsrr') && !checkdnsrr(substr(strrchr($email, '@'), 1), 'MX')) $error = 'That email domain cannot receive email. Please use a real email address.';
  elseif ($e = password_error($pw)) $error = $e;
  elseif ($pw !== $pw2) $error = 'Passwords do not match.';
  elseif ($e = validate_security_input($qsel, $answers)) $error = $e;
  else {
    $exists = function ($col, $val) use ($conn) {
      $st = $conn->prepare("SELECT 1 FROM users WHERE $col=?"); $st->bind_param('s', $val); $st->execute(); $st->store_result();
      return $st->num_rows > 0;
    };
    if ($exists('student_id', $idn)) $error = 'This Student ID is already registered.';
    elseif ($exists('username', $uname)) $error = 'That username is already taken.';
    elseif ($exists('email', $email)) $error = 'That email is already registered.';
    else {
      try {
        $conn->begin_transaction();
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $ins = $conn->prepare('INSERT INTO users (student_id, username, full_name, email, password) VALUES (?,?,?,?,?)');
        $ins->bind_param('sssss', $idn, $uname, $name, $email, $hash); $ins->execute();
        $newId = (int)$conn->insert_id;
        save_security_answers($conn, $newId, $qsel, $answers);
        $conn->commit();
        log_event($conn, 'REGISTERED', $newId, $uname, '');
        // The account stays inactive until the emailed code is entered
        [$sent, $mailErr] = otp_issue($conn, $newId, 'register', $email);
        $_SESSION['otp_flow'] = ['uid' => $newId, 'purpose' => 'register', 'at' => time()];
        if (!$sent) $_SESSION['otp_error'] = $mailErr;
        header('Location: verify_otp.php'); exit;
      } catch (Throwable $ex) {
        $conn->rollback();
        $error = 'The account could not be created. Please try again.';
      }
    }
  }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Register | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css"></head>
<body><div class="wrap"><div class="card wide">
<h1>Create an account</h1><p class="sub">Register to borrow laboratory equipment.</p>
<?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
<form method="post">
<div class="cols"><div class="col">
<label for="id_number">Student ID (format xxxx-xxxx)</label><input id="id_number" name="id_number" placeholder="Example: 2026-0123" pattern="\d{4}-\d{4}" maxlength="9" inputmode="numeric" value="<?= h($_POST['id_number'] ?? '') ?>" required>
<label for="username">Username (<?= USERNAME_MIN ?>-<?= USERNAME_MAX ?> letters and digits, starts with a letter)</label><input id="username" name="username" placeholder="Example: juandelacruz1" minlength="<?= USERNAME_MIN ?>" maxlength="<?= USERNAME_MAX ?>" autocomplete="username" value="<?= h($_POST['username'] ?? '') ?>" required>
<small id="uStatus" class="hint" aria-live="polite"></small>
<label for="full_name">Full name (letters only, up to <?= NAME_MAX ?> characters)</label><input id="full_name" name="full_name" placeholder="Example: Juan Dela Cruz" maxlength="<?= NAME_MAX ?>" value="<?= h($_POST['full_name'] ?? '') ?>" required>
<label for="email">Email</label><input id="email" type="email" name="email" placeholder="Example: juandelacruz@gmail.com" maxlength="100" value="<?= h($_POST['email'] ?? '') ?>" required>
<label for="password">Password (<?= PASSWORD_MIN ?>+ characters, starts with an uppercase letter, with a number and a special character)</label><input id="password" type="password" name="password" placeholder="Capital first letter, a number and a symbol" data-pwrule="1" required>
<label for="confirm">Confirm password</label><input id="confirm" type="password" name="confirm" placeholder="Type the same password again" required>
</div><div class="col">
<p class="sub" style="margin:14px 0 0"><b>Security questions.</b> Choose 3 different questions. You will need them if you forget your password.</p>
<?php for ($i = 1; $i <= 3; $i++): ?>
<label for="q<?= $i ?>">Question <?= $i ?></label><select id="q<?= $i ?>" name="q<?= $i ?>" class="qsel" required><?= question_options($qsel[$i - 1]) ?></select>
<input name="a<?= $i ?>" aria-label="Answer <?= $i ?>" placeholder="Your answer" maxlength="50" value="<?= h($_POST['a' . $i] ?? '') ?>" style="margin-top:6px" required>
<?php endfor; ?>
</div></div>
<?= captcha_field('register') ?>
<button type="submit">Create account</button></form>
<p class="alt">Already have an account? <a href="login.php">Log in</a></p>
<div class="back-wrap"><a class="back" href="index.php"><span class="back-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg></span><span class="back-txt"><b>Back to home</b></span></a></div>
<script>
(function () {
  // Student ID: digits only, hyphen added automatically (xxxx-xxxx)
  var idn = document.getElementById('id_number');
  idn.addEventListener('input', function () {
    var d = idn.value.replace(/\D/g, '').slice(0, 8);
    idn.value = d.length > 4 ? d.slice(0, 4) + '-' + d.slice(4) : d;
  });
  // Full name: letters and spaces only (numbers and special characters are removed as the user types)
  var fullName = document.getElementById('full_name');
  fullName.addEventListener('input', function () {
    var clean = fullName.value.replace(/[^\p{L} ]/gu, '').replace(/^ +/, '').replace(/ {2,}/g, ' ');
    if (clean !== fullName.value) fullName.value = clean;
  });
  // Username: live availability check
  var u = document.getElementById('username'), status = document.getElementById('uStatus'), timer;
  var MIN = <?= (int)USERNAME_MIN ?>, MAX = <?= (int)USERNAME_MAX ?>;
  function show(msg, ok) { status.textContent = msg; status.className = 'hint ' + (ok ? 'good' : 'bad'); }
  function check() {
    var v = u.value.trim();
    if (!v) { status.textContent = ''; status.className = 'hint'; return; }
    if (v.length < MIN || v.length > MAX) { show('Username must be between ' + MIN + ' and ' + MAX + ' characters.', false); return; }
    if (!/^[A-Za-z][A-Za-z0-9]*$/.test(v)) { show('Letters and digits only, and it must start with a letter.', false); return; }
    fetch('check_username.php?u=' + encodeURIComponent(v), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (u.value.trim() === v) show(d.message, d.ok); })
      .catch(function () { show('Could not check the username right now.', false); });
  }
  u.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 350); });
  if (u.value) check();
  // Security answers: the example in the box matches the chosen question
  var EXAMPLES = {1:'Example: Bantay', 2:'Example: Maria', 3:'Example: Mrs. Reyes', 4:'Example: Rosa', 5:'Example: Rizal Street',
                  6:'Example: Twinkle Twinkle Little Star', 7:'Example: Iligan Central School', 8:'Example: Adobo'};
  document.querySelectorAll('.qsel').forEach(function (s) {
    function ex() { var box = s.nextElementSibling; if (box) box.placeholder = EXAMPLES[s.value] || 'Your answer'; }
    s.addEventListener('change', ex); ex();
  });
  // Stop the same security question from being chosen twice
  var sels = document.querySelectorAll('.qsel');
  function sync() {
    var used = Array.prototype.map.call(sels, function (s) { return s.value; });
    sels.forEach(function (s) { Array.prototype.forEach.call(s.options, function (o) { o.disabled = o.value !== '' && o.value !== s.value && used.indexOf(o.value) !== -1; }); });
  }
  sels.forEach(function (s) { s.addEventListener('change', sync); });
  sync();
})();
</script>
<script src="password-rules.js"></script>
<script src="captcha.js"></script>
</div></div></body></html>