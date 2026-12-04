<?php
require 'student_partials.php';
$uid = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $eid = (int)$_POST['equipment_id']; $qty = (int)$_POST['quantity']; $purpose = trim($_POST['purpose'] ?? '');
  $e = $conn->query("SELECT quantity_available FROM equipment WHERE id=$eid")->fetch_assoc();
  if (!$e) flash('Please choose a valid equipment item.', 'err');
  elseif ($purpose === '') flash('Please enter the purpose of borrowing.', 'err');
  elseif ($qty < 1 || $qty > $e['quantity_available']) flash('Quantity must be between 1 and ' . (int)$e['quantity_available'] . '.', 'err');
  else {
    $st = $conn->prepare("INSERT INTO borrowings (user_id, equipment_id, quantity, purpose, status) VALUES (?,?,?,?,'pending')");
    $st->bind_param('iiis', $uid, $eid, $qty, $purpose); $st->execute();
    flash('Request submitted. Please wait for the admin to approve it.');
    header('Location: my_borrowings.php'); exit;
  }
  header('Location: borrow.php?id=' . $eid); exit;
}
$sel = (int)($_GET['id'] ?? 0);
$list = $conn->query("SELECT id, name, quantity_available FROM equipment WHERE quantity_available > 0 ORDER BY name");
student_header('Borrow Equipment', 'borrow.php'); ?>
<section class="panel"><form method="post" class="row"><?= csrf_field() ?>
<div><label for="equipment_id">Equipment</label><select id="equipment_id" name="equipment_id" required style="width:100%;padding:10px;border:1.5px solid var(--ink);border-radius:4px">
<?php while ($e = $list->fetch_assoc()): ?><option value="<?= (int)$e['id'] ?>" <?= $sel === (int)$e['id'] ? 'selected' : '' ?>><?= h($e['name']) ?> (<?= (int)$e['quantity_available'] ?> available)</option><?php endwhile; ?>
</select></div>
<div><label for="quantity">Quantity</label><input id="quantity" type="number" min="1" name="quantity" value="1" required></div>
<div style="flex-basis:100%"><label for="purpose">Purpose (subject, experiment, or activity)</label><input id="purpose" name="purpose" maxlength="255" required></div>
<button class="sbtn" type="submit">Submit request</button></form></section>
<?php student_footer();