<?php
require 'partials.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $id = (int)$_POST['id']; $act = $_POST['action'] ?? '';
  $b = $conn->query("SELECT * FROM borrowings WHERE id=$id")->fetch_assoc();
  if (!$b) { flash('Request not found.', 'err'); }
  elseif ($act === 'approve' && $b['status'] === 'pending') {
    $due = $_POST['due_date'] ?: date('Y-m-d', strtotime('+7 days'));
    $conn->begin_transaction();
    $q = (int)$b['quantity'];
    $ok = $conn->query("UPDATE equipment SET quantity_available = quantity_available - $q WHERE id={$b['equipment_id']} AND quantity_available >= $q");
    if ($ok && $conn->affected_rows === 1) {
      $st = $conn->prepare("UPDATE borrowings SET status='borrowed', due_date=? WHERE id=?"); $st->bind_param('si', $due, $id); $st->execute();
      $conn->commit(); flash('Request approved. The equipment is now marked as borrowed.');
    } else { $conn->rollback(); flash('Not enough items available to approve this request.', 'err'); }
  } elseif ($act === 'reject' && $b['status'] === 'pending') {
    $conn->query("UPDATE borrowings SET status='rejected' WHERE id=$id"); flash('Request rejected.');
  } elseif ($act === 'return' && $b['status'] === 'borrowed') {
    $conn->begin_transaction();
    $conn->query("UPDATE borrowings SET status='returned', date_returned=CURDATE() WHERE id=$id");
    $conn->query("UPDATE equipment SET quantity_available = quantity_available + {$b['quantity']} WHERE id={$b['equipment_id']}");
    $conn->commit(); flash('Equipment marked as returned.');
  }
  header('Location: requests.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : '')); exit;
}
$filter = $_GET['status'] ?? 'all';
$valid = ['pending','borrowed','returned','rejected'];
$where = in_array($filter, $valid, true) ? "WHERE b.status='$filter'" : '';
$rows = $conn->query("SELECT b.*, e.name AS equipment, u.full_name, u.student_id FROM borrowings b
  JOIN equipment e ON e.id=b.equipment_id JOIN users u ON u.id=b.user_id $where ORDER BY b.date_requested DESC");
admin_header('Borrow Requests', 'requests.php'); ?>
<div class="tabs">
<?php foreach (array_merge(['all'], $valid) as $t): ?><a class="<?= $filter === $t ? 'on' : '' ?>" href="requests.php?status=<?= $t ?>"><?= ucfirst($t) ?></a><?php endforeach; ?>
</div>
<section class="panel"><div class="scroll"><table>
<tr><th>Student</th><th>Equipment</th><th>Qty</th><th>Requested</th><th>Due</th><th>Status</th><th>Actions</th></tr>
<?php if ($rows->num_rows === 0): ?><tr><td colspan="7" class="empty">No requests found.</td></tr><?php endif;
while ($r = $rows->fetch_assoc()): $late = $r['status'] === 'borrowed' && $r['due_date'] && $r['due_date'] < date('Y-m-d'); ?>
<tr><td><?= h($r['full_name']) ?> (<?= h($r['student_id']) ?>)</td><td><?= h($r['equipment']) ?></td><td><?= (int)$r['quantity'] ?></td>
<td><?= h(substr($r['date_requested'],0,10)) ?></td><td class="<?= $late ? 'late' : '' ?>"><?= h($r['due_date'] ?: '-') ?><?= $late ? ' (overdue)' : '' ?></td>
<td><span class="badge <?= h($r['status']) ?>"><?= h(ucfirst($r['status'])) ?></span></td>
<td>
<?php if ($r['status'] === 'pending'): ?>
<form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" aria-label="Due date">
<button class="good" name="action" value="approve">Approve</button><button class="danger" name="action" value="reject">Reject</button></form>
<?php elseif ($r['status'] === 'borrowed'): ?>
<form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="good" name="action" value="return">Mark returned</button></form>
<?php else: ?>-<?php endif; ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();
