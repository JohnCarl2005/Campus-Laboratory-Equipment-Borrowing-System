<?php
require 'partials.php';
$rows = $conn->query("SELECT u.student_id, u.username, u.full_name, u.email, u.created_at,
  (SELECT COUNT(*) FROM borrowings b WHERE b.user_id=u.id AND b.status='borrowed') AS active,
  (SELECT COUNT(*) FROM borrowings b WHERE b.user_id=u.id) AS total
  FROM users u WHERE u.role='student' ORDER BY u.created_at DESC");
admin_header('Students', 'students.php'); ?>
<section class="panel"><div class="scroll"><table>
<tr><th>Student ID</th><th>Username</th><th>Name</th><th>Email</th><th>Registered</th><th>Active borrowings</th><th>Total requests</th></tr>
<?php if ($rows->num_rows === 0): ?><tr><td colspan="7" class="empty">No students have registered yet.</td></tr><?php endif;
while ($s = $rows->fetch_assoc()): ?>
<tr><td><?= h($s['student_id']) ?></td><td><?= h($s['username']) ?></td><td><?= h($s['full_name']) ?></td><td><?= h($s['email']) ?></td>
<td><?= h(substr($s['created_at'],0,10)) ?></td><td><?= (int)$s['active'] ?></td><td><?= (int)$s['total'] ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();