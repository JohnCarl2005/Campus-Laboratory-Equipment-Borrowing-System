<?php
require 'partials.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = $_POST['action'] ?? '';
  if ($act === 'save') {
    $id = (int)($_POST['id'] ?? 0); $name = trim($_POST['name']); $cat = trim($_POST['category']); $total = (int)$_POST['quantity_total'];
    if (!$name || !$cat || $total < 0) { flash('Enter a name, a category, and a quantity of 0 or more.', 'err'); }
    elseif ($id) {
      $old = $conn->query("SELECT quantity_total, quantity_available FROM equipment WHERE id=$id")->fetch_assoc();
      $avail = max(0, min($total, $old['quantity_available'] + ($total - $old['quantity_total'])));
      $st = $conn->prepare('UPDATE equipment SET name=?, category=?, quantity_total=?, quantity_available=? WHERE id=?');
      $st->bind_param('ssiii', $name, $cat, $total, $avail, $id); $st->execute();
      flash('Equipment updated.');
    } else {
      $st = $conn->prepare('INSERT INTO equipment (name, category, quantity_total, quantity_available) VALUES (?,?,?,?)');
      $st->bind_param('ssii', $name, $cat, $total, $total); $st->execute();
      flash('Equipment added.');
    }
  } elseif ($act === 'delete') {
    $id = (int)$_POST['id'];
    if ((int)$conn->query("SELECT COUNT(*) FROM borrowings WHERE equipment_id=$id")->fetch_row()[0] > 0)
      flash('This equipment has borrowing records and cannot be deleted.', 'err');
    else { $conn->query("DELETE FROM equipment WHERE id=$id"); flash('Equipment deleted.'); }
  }
  header('Location: equipment.php'); exit;
}
$edit = null;
if (isset($_GET['edit'])) { $eid = (int)$_GET['edit']; $edit = $conn->query("SELECT * FROM equipment WHERE id=$eid")->fetch_assoc(); }
$list = $conn->query("SELECT * FROM equipment ORDER BY category, name");
admin_header('Manage Equipment', 'equipment.php'); ?>
<section class="panel"><h2><?= $edit ? 'Edit equipment' : 'Add equipment' ?></h2>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
<div><label for="name">Name</label><input id="name" name="name" value="<?= h($edit['name'] ?? '') ?>" required></div>
<div><label for="category">Category</label><input id="category" name="category" value="<?= h($edit['category'] ?? '') ?>" required></div>
<div><label for="qty">Total quantity</label><input id="qty" type="number" min="0" name="quantity_total" value="<?= (int)($edit['quantity_total'] ?? 1) ?>" required></div>
<button class="sbtn" type="submit"><?= $edit ? 'Save changes' : 'Add equipment' ?></button>
<?php if ($edit): ?><a class="btn ghost sbtn" href="equipment.php">Cancel</a><?php endif; ?>
</form></section>
<section class="panel"><h2>Equipment inventory</h2><div class="scroll"><table>
<tr><th>Name</th><th>Category</th><th>Available</th><th>Total</th><th>Actions</th></tr>
<?php if ($list->num_rows === 0): ?><tr><td colspan="5" class="empty">No equipment yet. Add the first item above.</td></tr><?php endif;
while ($e = $list->fetch_assoc()): ?>
<tr><td><?= h($e['name']) ?></td><td><?= h($e['category']) ?></td><td><?= (int)$e['quantity_available'] ?></td><td><?= (int)$e['quantity_total'] ?></td>
<td><a class="btn ghost" style="margin:0;padding:6px 12px;width:auto;font-size:.88rem" href="equipment.php?edit=<?= (int)$e['id'] ?>">Edit</a>
<form method="post" class="inline" onsubmit="return confirm('Delete this equipment?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><button class="danger" type="submit">Delete</button></form></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();
