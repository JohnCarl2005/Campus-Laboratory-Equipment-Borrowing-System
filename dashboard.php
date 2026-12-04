<?php
require 'config.php';
require_login();
if ($_SESSION['role'] === 'admin') { header('Location: admin/index.php'); exit; }
$uid = (int)$_SESSION['user_id'];
function one($conn, $sql) { return (int)$conn->query($sql)->fetch_row()[0]; }
$stats = [
  'Equipment available' => one($conn, "SELECT COALESCE(SUM(quantity_available),0) FROM equipment WHERE archived=0"),
  'My active borrowings'=> one($conn, "SELECT COUNT(*) FROM borrowings WHERE user_id=$uid AND status='borrowed'"),
  'My pending requests' => one($conn, "SELECT COUNT(*) FROM borrowings WHERE user_id=$uid AND status='pending'"),
  'Overdue'             => one($conn, "SELECT COUNT(*) FROM borrowings WHERE user_id=$uid AND status='borrowed' AND due_date < CURDATE()"),
];
$rows = $conn->query("SELECT b.*, e.name AS equipment FROM borrowings b
  JOIN equipment e ON e.id=b.equipment_id WHERE b.user_id=$uid
  ORDER BY b.date_requested DESC LIMIT 8");
$alerts = $conn->query("SELECT e.name, b.quantity, DATEDIFF(b.due_date, CURDATE()) AS days_left FROM borrowings b
  JOIN equipment e ON e.id=b.equipment_id WHERE b.user_id=$uid AND b.status='borrowed' AND b.due_date <= DATE_ADD(CURDATE(), INTERVAL 2 DAY) ORDER BY b.due_date");
$equipment = $conn->query("SELECT * FROM equipment WHERE archived=0 ORDER BY name LIMIT 8");
$due = $conn->query("SELECT b.due_date, b.quantity, e.name AS equipment FROM borrowings b JOIN equipment e ON e.id=b.equipment_id
  WHERE b.user_id=$uid AND b.status='borrowed' AND b.due_date IS NOT NULL ORDER BY b.due_date");
$reminders = [];
while ($x = $due->fetch_assoc()) { [$t, $cl] = due_info($x['due_date'], 'borrowed'); if ($t) $reminders[] = $x + ['text' => $t, 'cls' => $cl]; }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard | Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css"></head>
<body>
<nav><b>Campus Lab Equipment Borrowing</b>
<span class="links"><a href="dashboard.php">Dashboard</a><a href="equipment.php">Equipment</a><a href="borrow.php">Borrow</a><a href="my_borrowings.php">My Borrowings</a><a href="account.php">Account</a>
<span class="user"><?= h($_SESSION['name']) ?></span><a href="logout.php">Log out</a></span></nav>
<main>
<h1>Dashboard</h1>
<p class="sub">Welcome back, <?= h($_SESSION['name']) ?>.</p>
<section aria-label="Due date reminders">
<?php foreach ($reminders as $r): ?>
<div class="remind <?= h($r['cls']) ?>"><span class="rtag"><?= h($r['text']) ?></span>
<span><b><?= h($r['equipment']) ?></b> &times; <?= (int)$r['quantity'] ?> &mdash; due on <?= h($r['due_date']) ?><?= $r['cls'] === 'overdue' ? '. Please return it as soon as possible.' : '.' ?></span></div>
<?php endforeach; ?>
<?php if (!$reminders): ?><div class="remind none">You have no items due soon.</div><?php endif; ?>
</section>
<?php while ($a = $alerts->fetch_assoc()):
  $d = (int)$a['days_left'];
  if ($d < 0) { $cls = 'err'; $txt = 'Overdue by ' . abs($d) . ' day(s)'; }
  elseif ($d === 0) { $cls = 'warnmsg'; $txt = 'Due today'; }
  elseif ($d === 1) { $cls = 'warnmsg'; $txt = 'Due tomorrow'; }
  else { $cls = 'warnmsg'; $txt = 'Due in ' . $d . ' days'; } ?>
<div class="msg <?= $cls ?>"><b><?= $txt ?>:</b> <?= h($a['name']) ?> (qty <?= (int)$a['quantity'] ?>). Please return it to the laboratory.</div>
<?php endwhile; ?>
<div class="stats">
<?php foreach ($stats as $label => $n): ?>
  <div class="stat<?= ($label === 'Overdue' && $n > 0) ? ' warn' : '' ?>"><span class="num"><?= $n ?></span><span class="lbl"><?= h($label) ?></span></div>
<?php endforeach; ?>
</div>
<section class="panel"><h2>My recent borrowings</h2>
<div class="scroll"><table>
<tr><th>Equipment</th><th>Qty</th><th>Requested</th><th>Due</th><th>Status</th></tr>
<?php if ($rows->num_rows === 0): ?><tr><td colspan="5" class="empty">No borrowing records yet.</td></tr><?php endif;
while ($r = $rows->fetch_assoc()): ?>
<tr><td><?= h($r['equipment']) ?></td><td><?= (int)$r['quantity'] ?></td>
<td><?= h(substr($r['date_requested'],0,10)) ?></td><td><?= h($r['due_date'] ?: '-') ?></td>
<td><span class="badge <?= h($r['status']) ?>"><?= h(ucfirst($r['status'])) ?></span></td></tr>
<?php endwhile; ?>
</table></div></section>
<section class="panel"><h2>Equipment availability</h2>
<div class="scroll"><table>
<tr><th>Name</th><th>Category</th><th>Available</th><th>Total</th></tr>
<?php if ($equipment->num_rows === 0): ?><tr><td colspan="4" class="empty">No equipment has been added yet.</td></tr><?php endif;
while ($e = $equipment->fetch_assoc()): ?>
<tr><td><?= h($e['name']) ?></td><td><?= h($e['category']) ?></td>
<td><?= (int)$e['quantity_available'] ?></td><td><?= (int)$e['quantity_total'] ?></td></tr>
<?php endwhile; ?>
</table></div></section>
<script src="idle.js" data-seconds="<?= IDLE_SECONDS ?>" data-logout="logout.php" data-keepalive="keepalive.php" data-expires="<?= session_seconds_left() ?>"></script></main></body></html>