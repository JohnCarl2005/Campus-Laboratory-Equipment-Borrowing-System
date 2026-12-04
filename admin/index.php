<?php
require 'partials.php';
function one($conn, $sql) { return (int)$conn->query($sql)->fetch_row()[0]; }
$stats = [
  'Equipment types'    => one($conn, "SELECT COUNT(*) FROM equipment"),
  'Items available'    => one($conn, "SELECT COALESCE(SUM(quantity_available),0) FROM equipment"),
  'Currently borrowed' => one($conn, "SELECT COALESCE(SUM(quantity),0) FROM borrowings WHERE status='borrowed'"),
  'Pending requests'   => one($conn, "SELECT COUNT(*) FROM borrowings WHERE status='pending'"),
  'Overdue'            => one($conn, "SELECT COUNT(*) FROM borrowings WHERE status='borrowed' AND due_date < CURDATE()"),
  'Registered students'=> one($conn, "SELECT COUNT(*) FROM users WHERE role='student'"),
];
$rows = $conn->query("SELECT b.*, e.name AS equipment, u.full_name, u.student_id FROM borrowings b
  JOIN equipment e ON e.id=b.equipment_id JOIN users u ON u.id=b.user_id ORDER BY b.date_requested DESC LIMIT 8");
$low = $conn->query("SELECT name, quantity_available, quantity_total FROM equipment WHERE quantity_available <= 2 ORDER BY quantity_available");
admin_header('Dashboard', 'index.php'); ?>
<div class="stats">
<?php foreach ($stats as $label => $n): ?>
  <div class="stat<?= ($label === 'Overdue' && $n > 0) ? ' warn' : '' ?>"><span class="num"><?= $n ?></span><span class="lbl"><?= h($label) ?></span></div>
<?php endforeach; ?>
</div>
<section class="panel"><h2>Recent borrow requests</h2><div class="scroll"><table>
<tr><th>Student</th><th>Equipment</th><th>Qty</th><th>Requested</th><th>Due</th><th>Status</th></tr>
<?php if ($rows->num_rows === 0): ?><tr><td colspan="6" class="empty">No borrow requests yet.</td></tr><?php endif;
while ($r = $rows->fetch_assoc()): ?>
<tr><td><?= h($r['full_name']) ?> (<?= h($r['student_id']) ?>)</td><td><?= h($r['equipment']) ?></td><td><?= (int)$r['quantity'] ?></td>
<td><?= h(substr($r['date_requested'],0,10)) ?></td><td><?= h($r['due_date'] ?: '-') ?></td>
<td><span class="badge <?= h($r['status']) ?>"><?= h(ucfirst($r['status'])) ?></span></td></tr>
<?php endwhile; ?></table></div></section>
<section class="panel"><h2>Low stock (2 or fewer available)</h2><div class="scroll"><table>
<tr><th>Equipment</th><th>Available</th><th>Total</th></tr>
<?php if ($low->num_rows === 0): ?><tr><td colspan="3" class="empty">All equipment is well stocked.</td></tr><?php endif;
while ($l = $low->fetch_assoc()): ?>
<tr><td><?= h($l['name']) ?></td><td class="<?= $l['quantity_available'] == 0 ? 'late' : '' ?>"><?= (int)$l['quantity_available'] ?></td><td><?= (int)$l['quantity_total'] ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();
