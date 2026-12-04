<?php
require 'student_partials.php';
$q = trim($_GET['q'] ?? ''); $like = "%$q%";
$st = $conn->prepare('SELECT * FROM equipment WHERE name LIKE ? OR category LIKE ? ORDER BY category, name');
$st->bind_param('ss', $like, $like); $st->execute(); $list = $st->get_result();
student_header('Equipment', 'equipment.php'); ?>
<form method="get" class="row"><div><label for="q">Search by name or category</label><input id="q" name="q" value="<?= h($q) ?>"></div><button class="sbtn" type="submit">Search</button></form>
<section class="panel"><div class="scroll"><table>
<tr><th>Name</th><th>Category</th><th>Available</th><th>Total</th><th></th></tr>
<?php if ($list->num_rows === 0): ?><tr><td colspan="5" class="empty">No equipment found.</td></tr><?php endif;
while ($e = $list->fetch_assoc()): ?>
<tr><td><?= h($e['name']) ?></td><td><?= h($e['category']) ?></td><td><?= (int)$e['quantity_available'] ?></td><td><?= (int)$e['quantity_total'] ?></td>
<td><?php if ($e['quantity_available'] > 0): ?><a class="btn small" href="borrow.php?id=<?= (int)$e['id'] ?>">Borrow</a><?php else: ?>Unavailable<?php endif; ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php student_footer();