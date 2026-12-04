<?php
session_start();
date_default_timezone_set('Asia/Manila');

// ================= SECURITY SETTINGS (fixed values) =================
const USERNAME_MIN = 6;                 // Student ID (username) length
const USERNAME_MAX = 20;
const PASSWORD_MIN = 8;
const NAME_MAX = 50;                    // max length of each name field
const FORGOT_AFTER_FAILURES = 2;        // "Forgot Password?" appears after this many failed log-ins
const FAIL_RESET_MINUTES = 10;          // failed log-ins are forgotten after this many minutes without a new failure
const LOCKOUT_EVERY = 3;                // a lockout starts after every 3 failed log-ins
const LOCKOUT_SECONDS = [1 => 15, 2 => 30, 3 => 60];   // tier 1, 2, 3 (tier 3 repeats after that)
const OTP_EXPIRY_MINUTES = 5;           // reserved - this system does not send OTPs yet
const SESSION_MAX_SECONDS = 10;         // absolute session lifetime from log-in, even if the user is active (0 = off)
const IDLE_SECONDS = 10;                // idle session timeout: 10 seconds (use 900 for 15 minutes)
const IP_BLOCK_THRESHOLD = 10;          // failed log-ins from one IP (any account) ...
const IP_BLOCK_WINDOW_MINUTES = 10;     // ... within this many minutes
const AUTH_QUESTIONS_REQUIRED = 3;      // the user picks 3 DIFFERENT questions from the bank
const QUESTION_BANK = [
  1 => 'What was the name of your first pet?',
  2 => 'Who was your best friend in elementary school?',
  3 => 'Who was your favorite teacher in high school?',
  4 => 'What is your mother\'s maiden first name?',
  5 => 'What street did you live on in Grade 1?',
  6 => 'What was the first song you learned by heart?',
  7 => 'What was the name of your elementary school?',
  8 => 'What dish did you cook for the first time?',
];
// =====================================================================

// Server-side session limits.
//  1) Absolute lifetime: the session ends SESSION_MAX_SECONDS after log-in, even if the user is active.
//  2) Idle timeout: the session ends after IDLE_SECONDS without activity (idle.js also pings keepalive.php while the user is active).
$endedUid = null; $endedWhy = '';
if (isset($_SESSION['user_id'])) {
  if (SESSION_MAX_SECONDS > 0 && time() - ($_SESSION['login_at'] ?? time()) >= SESSION_MAX_SECONDS) {
    $endedUid = (int)$_SESSION['user_id']; $endedWhy = 'session expired (maximum session time)';
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['flash'] = 'Your session has expired. Please log in again.';
  } elseif (time() - ($_SESSION['last_activity'] ?? time()) > IDLE_SECONDS + 30) {
    $endedUid = (int)$_SESSION['user_id']; $endedWhy = 'session expired (idle timeout)';
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['flash'] = 'You were logged out due to inactivity.';
  } else {
    $_SESSION['last_activity'] = time();
  }
}

$conn = new mysqli('localhost', 'root', '', 'lab_borrowing');
if ($conn->connect_error) { die('Could not connect to the database.'); }

if ($endedUid) { log_event($conn, 'SESSION_EXPIRED', $endedUid, null, $endedWhy); }

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function require_login() {
  if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
}
function home_for_role($role) { return $role === 'admin' ? 'admin/index.php' : 'dashboard.php'; }
function require_admin() {
  if (!isset($_SESSION['user_id'])) { header('Location: ../login.php'); exit; }
  if ($_SESSION['role'] !== 'admin') { header('Location: ../dashboard.php'); exit; }
}
function csrf_field() {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function csrf_check() {
  if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { die('Invalid request.'); }
}
function flash($msg, $type = 'okmsg') { $_SESSION['aflash'] = [$msg, $type]; }

// ---------- passwords ----------
function password_error($pw) {
  $m = [];
  if (strlen($pw) < PASSWORD_MIN) $m[] = 'Use at least ' . PASSWORD_MIN . ' characters.';
  if (!preg_match('/^[A-Z]/', $pw)) $m[] = 'The first letter must be uppercase.';
  if (!preg_match('/[0-9]/', $pw)) $m[] = 'Include at least one number.';
  if (!preg_match('/[!-\/:-@\[-`{-~]/', $pw)) $m[] = 'Include at least one special character (for example ! @ # $ %).';
  return implode(' ', $m);
}
function change_password($conn, $uid, $cur, $new, $confirm) {
  $st = $conn->prepare('SELECT password FROM users WHERE id=?'); $st->bind_param('i', $uid); $st->execute();
  $row = $st->get_result()->fetch_assoc();
  if (!$row || !password_verify($cur, $row['password'])) return 'Current password is incorrect.';
  if ($e = password_error($new)) return $e;
  if ($new !== $confirm) return 'New passwords do not match.';
  if ($new === $cur) return 'New password must be different from the current one.';
  $hash = password_hash($new, PASSWORD_DEFAULT);
  $up = $conn->prepare('UPDATE users SET password=? WHERE id=?'); $up->bind_param('si', $hash, $uid); $up->execute();
  log_event($conn, 'PASSWORD_CHANGED', $uid, null, '');
  send_security_alert($conn, $uid, 'PASSWORD_CHANGED');
  return '';
}

// ---------- lockout and IP blocking ----------
function client_ip() { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

// $failures = consecutive failed log-ins for the account, including the one that just happened
function lockout_seconds_for($failures) {
  if ($failures % LOCKOUT_EVERY !== 0) return 0;
  $tier = min(count(LOCKOUT_SECONDS), intdiv($failures, LOCKOUT_EVERY));
  return LOCKOUT_SECONDS[$tier];
}
function lockout_tier_for($failures) { return min(count(LOCKOUT_SECONDS), intdiv($failures, LOCKOUT_EVERY)); }
function lockout_rule_text() {
  $parts = []; $last = count(LOCKOUT_SECONDS);
  foreach (LOCKOUT_SECONDS as $tier => $secs) {
    $parts[] = ($tier * LOCKOUT_EVERY) . ($tier === $last ? ' or more' : '') . ' failed = ' . $secs . ' seconds';
  }
  return implode(', ', $parts);
}
function record_failed_login($conn, $sid) {
  $ip = client_ip(); $sid = mb_substr((string)$sid, 0, 30);
  $st = $conn->prepare('INSERT INTO failed_logins (ip, student_id) VALUES (?, ?)');
  $st->bind_param('ss', $ip, $sid); $st->execute();
  $conn->query('DELETE FROM failed_logins WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
}
// Seconds left until this IP is allowed again (0 = not blocked)
function ip_block_seconds_left($conn) {
  $ip = client_ip(); $w = (int)IP_BLOCK_WINDOW_MINUTES; $n = (int)IP_BLOCK_THRESHOLD;
  $st = $conn->prepare("SELECT COUNT(*) AS c,
      TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(attempted_at), INTERVAL $w MINUTE)) AS secs
    FROM (SELECT attempted_at FROM failed_logins
          WHERE ip=? AND attempted_at > DATE_SUB(NOW(), INTERVAL $w MINUTE)
          ORDER BY attempted_at DESC LIMIT $n) t");
  $st->bind_param('s', $ip); $st->execute();
  $row = $st->get_result()->fetch_assoc();
  return ((int)$row['c'] >= $n) ? max(1, (int)$row['secs']) : 0;
}

// ---------- security questions ----------
function norm_answer($a) { return mb_strtolower(preg_replace('/\s+/', ' ', trim((string)$a))); }
function validate_security_input($qids, $answers) {
  if (count($qids) !== AUTH_QUESTIONS_REQUIRED || count($answers) !== AUTH_QUESTIONS_REQUIRED) return 'Choose ' . AUTH_QUESTIONS_REQUIRED . ' security questions and answer each one.';
  foreach ($qids as $q) { if (!array_key_exists($q, QUESTION_BANK)) return 'Please choose valid security questions.'; }
  if (count(array_unique($qids)) !== count($qids)) return 'Please choose ' . AUTH_QUESTIONS_REQUIRED . ' different security questions.';
  foreach ($answers as $a) { $l = mb_strlen(trim((string)$a)); if ($l < 2 || $l > 50) return 'Each security answer must be between 2 and 50 characters.'; }
  return '';
}
function save_security_answers($conn, $uid, $qids, $answers) {
  $del = $conn->prepare('DELETE FROM security_answers WHERE user_id=?'); $del->bind_param('i', $uid); $del->execute();
  $ins = $conn->prepare('INSERT INTO security_answers (user_id, slot, question_id, answer_hash) VALUES (?,?,?,?)');
  foreach (array_values($qids) as $i => $qid) {
    $slot = $i + 1; $hash = password_hash(norm_answer($answers[$i]), PASSWORD_DEFAULT);
    $ins->bind_param('iiis', $uid, $slot, $qid, $hash); $ins->execute();
  }
}
function get_security_questions($conn, $uid) {   // rows: slot, question_id, answer_hash (ordered)
  $st = $conn->prepare('SELECT slot, question_id, answer_hash FROM security_answers WHERE user_id=? ORDER BY slot');
  $st->bind_param('i', $uid); $st->execute();
  return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}
function verify_security_answers($rows, $answers) {
  if (count($rows) !== AUTH_QUESTIONS_REQUIRED) return false;
  $ok = true;
  foreach (array_values($rows) as $i => $r) {
    if (!password_verify(norm_answer($answers[$i] ?? ''), $r['answer_hash'])) $ok = false;
  }
  return $ok;
}
function question_options($selected) {
  $out = '<option value="">Choose a question</option>';
  foreach (QUESTION_BANK as $id => $text) {
    $out .= '<option value="' . $id . '"' . ((int)$selected === $id ? ' selected' : '') . '>' . h($text) . '</option>';
  }
  return $out;
}

function due_info($due, $status) {
  if ($status !== 'borrowed' || !$due) return ['', ''];
  $d = (int)round((strtotime($due) - strtotime(date('Y-m-d'))) / 86400);
  if ($d < 0)  return ['Overdue by ' . abs($d) . ' day(s)', 'overdue'];
  if ($d === 0) return ['Due today', 'today'];
  if ($d === 1) return ['Due tomorrow', 'soon'];
  if ($d === 2) return ['Due in 2 days', 'soon'];
  return ['', ''];
}

// ---------- ID Number and username rules ----------
const ID_NUMBER_PATTERN = '/^\d{4}-\d{4}$/';   // xxxx-xxxx
function username_error($u) {
  $l = strlen($u);
  if ($l < USERNAME_MIN || $l > USERNAME_MAX) return 'Username must be between ' . USERNAME_MIN . ' and ' . USERNAME_MAX . ' characters.';
  if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $u)) return 'Username may contain letters and digits only, and must start with a letter.';
  return '';
}

// ---------- CAPTCHA (image made by captcha.php) ----------
// Checked on the SERVER. The stored code is used only once, so every attempt needs a new image.
function captcha_check($form, $input) {
  $code = $_SESSION['captcha'][$form] ?? '';
  unset($_SESSION['captcha'][$form]);
  return $code !== '' && hash_equals($code, strtoupper(trim((string)$input)));
}
function captcha_field($form) {
  return '<label for="captcha_' . $form . '">Type the characters you see</label>'
    . '<div class="captcha-row"><img id="captchaImg_' . $form . '" src="captcha.php?form=' . $form . '&amp;t=' . time() . '" alt="CAPTCHA image">'
    . '<button type="button" class="cap-refresh" data-form="' . $form . '" aria-label="Get a new image">Refresh</button></div>'
    . '<input id="captcha_' . $form . '" name="captcha" maxlength="6" autocomplete="off" placeholder="6 characters" required>';
}

// ---------- EMAIL AND OTP ----------
const SYSTEM_NAME = 'Campus Laboratory Equipment Borrowing System';
// Email settings = REAL email (Gmail SMTP). Create C:\xampp\secure\mail_config.php (OUTSIDE htdocs) - see mail_config.sample.php.
// The SMTP password therefore never sits inside the project folder or in Git.
$mailCfg = ['host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls', 'auth' => true, 'user' => '', 'pass' => '', 'from' => ''];
$mailFile = dirname(__DIR__, 2) . '/secure/mail_config.php';
if (is_file($mailFile)) { $mailCfg = array_merge($mailCfg, (array)require $mailFile); }
define('MAIL_HOST', $mailCfg['host']);
define('MAIL_PORT', (int)$mailCfg['port']);
define('MAIL_SECURE', $mailCfg['secure']);
define('MAIL_AUTH', (bool)$mailCfg['auth']);
define('MAIL_USER', $mailCfg['user']);
define('MAIL_PASS', $mailCfg['pass']);
define('MAIL_FROM', $mailCfg['from']);
unset($mailCfg, $mailFile);
const OTP_MAX_ATTEMPTS = 3;      // three wrong entries cancel the code
const OTP_RESEND_COOLDOWN = 60;  // seconds between resends
const OTP_RESEND_MAX = 3;        // resends allowed ...
const OTP_RESEND_WINDOW_MIN = 15; // ... per this many minutes

// Count one failed password/answer against an account and apply the tiered lockout. Returns lock seconds (0 = none).
function effective_failures($u) { return !empty($u['stale']) ? 0 : (int)$u['failed_attempts']; }
// Which attempt of the current round (1, 2 or 3) a total failure count is
function attempt_round($n) { $r = $n % LOCKOUT_EVERY; return $r === 0 ? LOCKOUT_EVERY : $r; }
function register_account_failure($conn, $u) {
  $n = effective_failures($u) + 1; $id = (int)$u['id'];
  $secs = lockout_seconds_for($n);
  if ($secs > 0) $conn->query("UPDATE users SET failed_attempts=$n, last_failed_at=NOW(), locked_until=DATE_ADD(NOW(), INTERVAL $secs SECOND) WHERE id=$id");
  else $conn->query("UPDATE users SET failed_attempts=$n, last_failed_at=NOW() WHERE id=$id");
  return $secs;
}
function account_lock_seconds($conn, $uid) {
  $r = $conn->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS s FROM users WHERE id=' . (int)$uid . ' AND locked_until IS NOT NULL AND locked_until > NOW()')->fetch_assoc();
  return $r ? max(1, (int)$r['s']) : 0;
}
function mask_email($e) {
  $p = explode('@', (string)$e, 2);
  return count($p) === 2 ? mb_substr($p[0], 0, 1) . '***@' . $p[1] : '***';
}

// ---------- ACTIVITY LOG (append-only: the application only ever INSERTs into this table) ----------
// Never put passwords, OTP codes or answers in $details.
function log_event($conn, $type, $userId = null, $username = null, $details = '') {
  try {
    if ($username === null && $userId) {
      $r = $conn->query('SELECT username FROM users WHERE id=' . (int)$userId)->fetch_assoc();
      $username = $r['username'] ?? null;
    }
    $ip = client_ip();
    $username = $username !== null ? mb_substr((string)$username, 0, 30) : null;
    $details = mb_substr((string)$details, 0, 255);
    $st = $conn->prepare('INSERT INTO activity_log (event_type, user_id, username, ip, details) VALUES (?,?,?,?,?)');
    $st->bind_param('sisss', $type, $userId, $username, $ip, $details);
    $st->execute();
  } catch (Throwable $e) {
    error_log('log_event failed: ' . $e->getMessage());   // logging must never break the page
  }
}

// Seconds left of the absolute session lifetime (0 = not limited). idle.js uses this to end the session in the browser too.
function session_seconds_left() {
  if (SESSION_MAX_SECONDS <= 0 || empty($_SESSION['login_at'])) return 0;
  return max(0, SESSION_MAX_SECONDS - (time() - (int)$_SESSION['login_at']));
}

require_once __DIR__ . '/alerts.php';