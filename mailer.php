<?php
// Sends email with PHPMailer. Settings are the MAIL_* constants in config.php.
function send_mail($to, $subject, $htmlBody, $textBody = '') {
  if (MAIL_HOST === '' || (MAIL_AUTH && (MAIL_USER === '' || MAIL_PASS === ''))) {
    error_log('Email is not configured: create C:/xampp/secure/mail_config.php (see mail_config.sample.php).');
    return [false, 'Email is not set up yet. Please contact the administrator.'];
  }
  $autoload = __DIR__ . '/vendor/autoload.php';
  $src = __DIR__ . '/vendor/phpmailer/phpmailer/src/';
  if (is_file($autoload)) {
    require_once $autoload;
  } elseif (is_file($src . 'PHPMailer.php')) {
    require_once $src . 'Exception.php'; require_once $src . 'PHPMailer.php'; require_once $src . 'SMTP.php';
  } else {
    error_log('PHPMailer is not installed (vendor/phpmailer/phpmailer/src).');
    return [false, 'Email is not set up yet. Please contact the administrator.'];
  }
  try {
    $m = new \PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host = MAIL_HOST; $m->Port = MAIL_PORT;
    $m->SMTPAuth = MAIL_AUTH;
    if (MAIL_AUTH) { $m->Username = MAIL_USER; $m->Password = MAIL_PASS; }
    if (MAIL_SECURE !== '') { $m->SMTPSecure = MAIL_SECURE; } else { $m->SMTPAutoTLS = false; }
    $m->CharSet = 'UTF-8';
    $m->setFrom(MAIL_FROM, SYSTEM_NAME);
    $m->addAddress($to);
    $m->isHTML(true);
    $m->Subject = $subject;
    $m->Body = $htmlBody;
    $m->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);
    $m->send();
    return [true, ''];
  } catch (Throwable $e) {
    error_log('Mail error: ' . $e->getMessage());   // the real reason goes to the log, not to the user
    return [false, 'We could not send the email. Please try again.'];
  }
}