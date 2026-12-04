<?php
// Command line only:  C:\xampp\php\php.exe send_test_mail.php you@example.com
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Page Not Found'); }
require __DIR__ . '/config.php';
require __DIR__ . '/mailer.php';
$to = $argv[1] ?? '';
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Usage: php send_test_mail.php you@example.com\n"); exit(1); }
[$ok, $err] = send_mail($to, SYSTEM_NAME . ' - test email', '<p>Test email from <b>' . htmlspecialchars(SYSTEM_NAME) . '</b>.</p>');
echo $ok ? "Test email sent to $to\n" : "FAILED: $err\n";