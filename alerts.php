<?php
// Security alert emails: warn the real owner of an account when it is attacked or changed.
// Rules: never include any password; never tell the person on the log-in page that an alert was sent;
// an unknown username gets no alert (the caller only passes real accounts).
require_once __DIR__ . '/mailer.php';

function app_url($path) {
  $host = preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') ? $_SERVER['HTTP_HOST'] : 'localhost';
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
  $dir = preg_replace('#/admin$#', '', $dir);
  return $scheme . '://' . $host . $dir . '/' . $path;
}

// $kind: 'LOCKOUT' or 'PASSWORD_CHANGED'. Returns true if the email was sent.
function send_security_alert($conn, $userId, $kind, $failures = 0, $detail = '') {
  try {
    $u = $conn->query('SELECT id, username, email FROM users WHERE id=' . (int)$userId)->fetch_assoc();
    if (!$u || $u['email'] === '') return false;
    $ip = client_ip();
    $ua = mb_substr(preg_replace('/[\x00-\x1F\x7F]/', ' ', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown')), 0, 200);
    $when = date('F j, Y g:i A') . ' (Philippine time)';
    $link = app_url('forgot_password.php');

    if ($kind === 'LOCKOUT') {
      $subject = 'Security alert: ' . (int)$failures . ' failed sign-in attempts on your account | ' . SYSTEM_NAME;
      $title = 'Failed sign-in attempts on your account';
      $facts = ['Failed attempts' => (string)(int)$failures];
      if ($detail !== '') $facts['What happened'] = $detail;
      $advice = 'If this was not you, reset your password now:';
    } else {
      $subject = 'Security alert: your password was changed | ' . SYSTEM_NAME;
      $title = 'Your password was changed';
      $facts = [];
      $advice = 'If you did not change your password, reset it now:';
    }
    $facts['Account'] = $u['username'];
    $facts['Date and time'] = $when;
    $facts['IP address'] = $ip;
    $facts['Browser / device'] = $ua;

    $rows = ''; $text = SYSTEM_NAME . "\n" . $title . "\n\n";
    foreach ($facts as $k => $v) {
      $rows .= '<tr><td style="padding:4px 12px 4px 0;color:#4a5a73">' . htmlspecialchars($k) . '</td><td style="padding:4px 0"><b>' . htmlspecialchars($v) . '</b></td></tr>';
      $text .= $k . ': ' . $v . "\n";
    }
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#14213d">'
      . '<h2 style="margin:0 0 4px">' . htmlspecialchars(SYSTEM_NAME) . '</h2>'
      . '<p style="margin:0 0 14px"><b>' . htmlspecialchars($title) . '</b></p>'
      . '<table style="border-collapse:collapse">' . $rows . '</table>'
      . '<p>' . htmlspecialchars($advice) . ' <a href="' . htmlspecialchars($link) . '">Forgot password</a></p></div>';
    $text .= "\n" . $advice . "\n" . $link . "\n";

    [$ok, $err] = send_mail($u['email'], $subject, $html, $text);
    if ($ok) { log_event($conn, 'ALERT_EMAIL_SENT', (int)$u['id'], $u['username'], $kind); }
    return $ok;
  } catch (Throwable $e) {
    error_log('Security alert failed: ' . $e->getMessage());   // an alert problem must never break the page
    return false;
  }
}

// Called when an account reaches a lockout tier. One email per tier (3, 6 and 9 failures), never one per attempt.
function alert_lockout($conn, $userId, $failures, $tier, $secs) {
  if ($failures > LOCKOUT_EVERY * count(LOCKOUT_SECONDS)) return;
  send_security_alert($conn, $userId, 'LOCKOUT', $failures, 'Your account is locked for ' . (int)$secs . ' seconds (lockout tier ' . (int)$tier . ').');
}