<?php
require_once __DIR__ . '/../config.php';
require_admin();

function admin_header($title, $active) {
  global $conn;
  $pending = (int)$conn->query("SELECT COUNT(*) FROM borrowings WHERE status='pending'")->fetch_row()[0];
  $items = ['index.php' => 'Dashboard', 'equipment.php' => 'Manage Equipment',
            'requests.php' => 'Borrow Requests', 'students.php' => 'Students', 'reports.php' => 'Reports', 'monitor.php' => 'Security Monitor', 'account.php' => 'Account'];
  $flash = $_SESSION['aflash'] ?? null; unset($_SESSION['aflash']);
  ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> | Admin</title><link rel="stylesheet" href="../style.css"><link rel="stylesheet" href="admin.css"></head>
<body class="admin"><div class="shell">
<aside class="side">
  <div class="brand">Lab Equipment<br>Borrowing<small>Admin panel</small></div>
  <nav class="menu">
  <?php foreach ($items as $file => $label): ?>
    <a href="<?= $file ?>" class="<?= $active === $file ? 'on' : '' ?>"><?= $label ?>
    <?php if ($file === 'requests.php' && $pending > 0): ?><span class="pill"><?= $pending ?></span><?php endif; ?></a>
  <?php endforeach; ?>
  </nav>
  <div class="me"><span><?= h($_SESSION['name']) ?></span><small>Administrator</small>
    <a class="out" href="../logout.php">Log out</a></div>
</aside>
<section class="content">
<h1><?= h($title) ?></h1>
<?php if ($flash): ?><div class="msg <?= h($flash[1]) ?>"><?= h($flash[0]) ?></div><?php endif; ?>
<?php }
function admin_footer() { echo '</section></div><script src="../idle.js" data-seconds="' . IDLE_SECONDS . '" data-logout="../logout.php" data-keepalive="../keepalive.php" data-expires="' . session_seconds_left() . '"></script></body></html>'; }