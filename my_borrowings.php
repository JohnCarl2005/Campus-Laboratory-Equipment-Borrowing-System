<?php
require 'student_partials.php';
$uid = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $id = (int)$_POST['id'];
  $conn->query("DELETE FROM borrowings WHERE id=$id AND user_id=$uid AND status='pending'");
  flash('Request cancelled.'); header('Location: my_borrowings.php'); exit;
}
$valid = ['pending','borrowed','returned','rejected'];
$f = in_array($_GET['status'] ?? '', $valid, true) ? $_GET['status'] : 'all';
$statusSql = $f === 'all' ? '' : "AND b.status='$f'";
$rows = $conn->query("SELECT b.*, e.name AS equipment FROM borrowings b JOIN equipment e ON e.id=b.equipment_id
  WHERE b.user_id=$uid $statusSql ORDER BY b.date_requested DESC");
student_header('My Borrowings', 'my_borrowings.php'); ?>
<div class="tabs"><?php foreach (array_merge(['all'], $valid) as $t): ?><a class="<?= $f === $t ? 'on' : '' ?>" href="my_borrowings.php?status=<?= $t ?>"><?= ucfirst($t) ?></a><?php endforeach; ?></div>
<section class="panel"><div class="scroll"><table>
<tr><th>Equipment</th><th>Qty</th><th>Purpose</th><th>Requested</th><th>Due</th><th>Returned</th><th>Status</th><th></th></tr>
<?php if ($rows->num_rows === 0): ?><tr><td colspan="8" class="empty">You have no borrowing records yet.</td></tr><?php endif;
while ($r = $rows->fetch_assoc()): $late = $r['status'] === 'borrowed' && $r['due_date'] < date('Y-m-d'); ?>
<tr><td><?= h($r['equipment']) ?></td><td><?= (int)$r['quantity'] ?></td><td><?= h($r['purpose'] ?: '-') ?></td><td><?= h(substr($r['date_requested'],0,10)) ?></td><td><?= h($r['due_date'] ?: '-') ?><?php [$dt, $dc] = due_info($r['due_date'], $r['status']); if ($dt): ?> <span class="dchip <?= $dc ?>"><?= h($dt) ?></span><?php endif; ?></td><td><?= h($r['date_returned'] ?: '-') ?></td>
<td><span class="badge <?= h($r['status']) ?>"><?= h(ucfirst($r['status'])) ?></span></td>
<td><?php if ($r['status'] === 'pending'): ?><form method="post" onsubmit="return confirm('Cancel this request?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="small danger" style="margin:0" type="submit">Cancel</button></form><?php endif; ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php student_footer();