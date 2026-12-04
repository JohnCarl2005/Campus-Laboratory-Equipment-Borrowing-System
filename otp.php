<?php
// One-time passwords: 6 digits, hashed, single use, expiring, 3 tries, resend limits.
require_once __DIR__ . '/mailer.php';

const OTP_PURPOSES = ['register' => 'Verify your account', 'login' => 'Your log-in code', 'reset' => 'Password reset code'];

// Resend state for a user + purpose: seconds to wait, and resends left in the window
function otp_status($conn, $uid, $purpose) {
  $st = $conn->prepare('SELECT COUNT(*) AS c, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS since
    FROM otp_codes WHERE user_id=? AND purpose=? AND created_at > DATE_SUB(NOW(), INTERVAL ' . (int)OTP_RESEND_WINDOW_MIN . ' MINUTE)');
  $st->bind_param('is', $uid, $purpose); $st->execute();
  $r = $st->get_result()->fetch_assoc();
  $c = (int)$r['c'];
  return [
    'wait' => $c > 0 ? max(0, OTP_RESEND_COOLDOWN - (int)$r['since']) : 0,
    'left' => max(0, OTP_RESEND_MAX - max(0, $c - 1)),
  ];
}

// Cancel older codes, create a new one, and email it. Returns [sent, error message].
function otp_issue($conn, $uid, $purpose, $email) {
  $cancel = $conn->prepare('UPDATE otp_codes SET cancelled=1 WHERE user_id=? AND purpose=? AND used=0 AND cancelled=0');
  $cancel->bind_param('is', $uid, $purpose); $cancel->execute();

  $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $hash = password_hash($code, PASSWORD_DEFAULT);
  $ins = $conn->prepare('INSERT INTO otp_codes (user_id, purpose, code_hash, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL ' . (int)OTP_EXPIRY_MINUTES . ' MINUTE))');
  $ins->bind_param('iss', $uid, $purpose, $hash); $ins->execute();
  $otpId = (int)$conn->insert_id;
  $exp = $conn->query('SELECT expires_at FROM otp_codes WHERE id=' . $otpId)->fetch_assoc()['expires_at'];
  $expText = date('g:i A', strtotime($exp));
  $title = OTP_PURPOSES[$purpose];

  $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#14213d">'
    . '<h2 style="margin:0 0 4px">' . htmlspecialchars(SYSTEM_NAME) . '</h2>'
    . '<p style="margin:0 0 16px"><b>' . htmlspecialchars($title) . '</b></p>'
    . '<p style="font-size:30px;letter-spacing:8px;margin:0 0 16px"><b>' . $code . '</b></p>'
    . '<p>This code expires at <b>' . $expText . '</b> (in ' . (int)OTP_EXPIRY_MINUTES . ' minutes).</p>'
    . '<p>If you did not request this code, ignore this email and consider changing your password.</p></div>';
  $text = SYSTEM_NAME . "\n" . $title . "\n\nCode: $code\nThis code expires at $expText (in " . OTP_EXPIRY_MINUTES . " minutes).\n\n"
    . 'If you did not request this code, ignore this email and consider changing your password.';

  [$ok, $err] = send_mail($email, SYSTEM_NAME . ' - ' . $title, $html, $text);
  if (!$ok) { $conn->query('UPDATE otp_codes SET cancelled=1 WHERE id=' . $otpId); }
  $conn->query('DELETE FROM otp_codes WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
  return [$ok, $ok ? '' : $err];
}

function otp_resend($conn, $uid, $purpose, $email) {
  $s = otp_status($conn, $uid, $purpose);
  if ($s['left'] <= 0) return [false, 'You have reached the resend limit. Please try again later.'];
  if ($s['wait'] > 0) return [false, 'Please wait ' . $s['wait'] . ' second(s) before requesting a new code.'];
  return otp_issue($conn, $uid, $purpose, $email);
}

// Check a typed code. Returns [ok, message].
function otp_verify($conn, $uid, $purpose, $input) {
  $input = trim((string)$input);
  if (!preg_match('/^\d{6}$/', $input)) return [false, 'Enter the 6-digit code.'];
  $st = $conn->prepare('SELECT id, code_hash, attempts, (expires_at <= NOW()) AS expired FROM otp_codes
    WHERE user_id=? AND purpose=? AND used=0 AND cancelled=0 ORDER BY id DESC LIMIT 1');
  $st->bind_param('is', $uid, $purpose); $st->execute();
  $row = $st->get_result()->fetch_assoc();
  if (!$row) return [false, 'There is no active code. Please request a new one.'];
  $id = (int)$row['id'];
  if ($row['expired']) {
    $conn->query("UPDATE otp_codes SET cancelled=1 WHERE id=$id");
    return [false, 'This code has expired. Please request a new one.'];
  }
  if (password_verify($input, $row['code_hash'])) {
    $conn->query("UPDATE otp_codes SET used=1 WHERE id=$id AND used=0");
    return [true, ''];
  }
  $a = (int)$row['attempts'] + 1;
  if ($a >= OTP_MAX_ATTEMPTS) {
    $conn->query("UPDATE otp_codes SET attempts=$a, cancelled=1 WHERE id=$id");
    return [false, 'Incorrect code. This code has been cancelled. Please request a new one.'];
  }
  $conn->query("UPDATE otp_codes SET attempts=$a WHERE id=$id");
  return [false, 'Incorrect code. ' . (OTP_MAX_ATTEMPTS - $a) . ' attempt(s) left.'];
}