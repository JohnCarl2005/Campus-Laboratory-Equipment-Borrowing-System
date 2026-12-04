<?php
require_once __DIR__ . '/config.php';
require_login();
if ($_SESSION['role'] === 'admin') { header('Location: admin/index.php'); exit; }
function student_header($title, $active) {
  $items = ['dashboard.php' => 'Dashboard', 'equipment.php' => 'Equipment', 'borrow.php' => 'Borrow', 'my_borrowings.php' => 'My Borrowings', 'account.php' => 'Account'];
  $flash = $_SESSION['aflash'] ?? null; unset($_SESSION['aflash']); ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css">
<style>.row{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.row>div{flex:1;min-width:160px}.row label{margin-top:0}.sbtn{margin:0;width:auto;padding:10px 18px}
.small{margin:0;padding:6px 12px;width:auto;font-size:.88rem}.nav-on{border-bottom:3px solid var(--signal)}.danger{background:var(--bad)}</style></head>
<body><nav><b>Campus Lab Equipment Borrowing</b><span class="links">
<?php foreach ($items as $f => $l): ?><a href="<?= $f ?>" class="<?= $active === $f ? 'nav-on' : '' ?>"><?= $l ?></a><?php endforeach; ?>
<span class="user"><?= h($_SESSION['name']) ?></span><a href="logout.php">Log out</a></span></nav>
<main><h1><?= h($title) ?></h1>
<?php if ($flash): ?><div class="msg <?= h($flash[1]) ?>"><?= h($flash[0]) ?></div><?php endif; }
function student_footer() { echo '<script src="idle.js" data-seconds="' . IDLE_SECONDS . '" data-logout="logout.php" data-keepalive="keepalive.php" data-expires="' . session_seconds_left() . '"></script></main></body></html>'; }