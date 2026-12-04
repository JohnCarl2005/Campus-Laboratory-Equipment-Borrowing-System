<?php
require 'partials.php';
$valid = ['pending','borrowed','returned','rejected'];
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
$status = in_array($_GET['status'] ?? '', $valid, true) ? $_GET['status'] : 'all';
$w = [];
if ($from) $w[] = "DATE(b.date_requested) >= '$from'";
if ($to) $w[] = "DATE(b.date_requested) <= '$to'";
if ($status !== 'all') $w[] = "b.status = '$status'";
$where = $w ? 'WHERE ' . implode(' AND ', $w) : '';

$histSql = "SELECT u.student_id, u.full_name, e.name AS equipment, b.quantity, b.purpose, DATE(b.date_requested) AS requested, b.due_date, b.date_returned, b.status
  FROM borrowings b JOIN users u ON u.id=b.user_id JOIN equipment e ON e.id=b.equipment_id $where ORDER BY b.date_requested DESC";
$popSql = "SELECT e.name, e.category, COUNT(b.id) AS times_borrowed, COALESCE(SUM(b.quantity),0) AS total_items
  FROM equipment e LEFT JOIN borrowings b ON b.equipment_id=e.id AND b.status IN ('borrowed','returned')
  GROUP BY e.id ORDER BY times_borrowed DESC, e.name LIMIT 10";
$lateSql = "SELECT u.student_id, u.full_name, e.name AS equipment, b.quantity, b.due_date, DATEDIFF(CURDATE(), b.due_date) AS days_overdue
  FROM borrowings b JOIN users u ON u.id=b.user_id JOIN equipment e ON e.id=b.equipment_id
  WHERE b.status='borrowed' AND b.due_date < CURDATE() ORDER BY b.due_date";

if (isset($_GET['export'])) {
  $map = ['history' => [$histSql, 'borrowing_history'], 'popular' => [$popSql, 'most_borrowed'], 'overdue' => [$lateSql, 'overdue_items']];
  if (isset($map[$_GET['export']])) {
    [$sql, $name] = $map[$_GET['export']];
    $res = $conn->query($sql);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; $out = fopen('php://output', 'w');
    $first = true;
    while ($row = $res->fetch_assoc()) { if ($first) { fputcsv($out, array_keys($row)); $first = false; } fputcsv($out, $row); }
    if ($first) fputcsv($out, ['No records']);
    fclose($out); exit;
  }
}
function exp_link($type, $from, $to, $status) { return 'reports.php?' . http_build_query(['from'=>$from,'to'=>$to,'status'=>$status,'export'=>$type]); }
$hist = $conn->query($histSql); $pop = $conn->query($popSql); $late = $conn->query($lateSql);
admin_header('Reports', 'reports.php'); ?>
<section class="panel noprint"><h2>Filter borrowing history</h2>
<form method="get" class="row">
<div><label for="from">From</label><input id="from" type="date" name="from" value="<?= h($from) ?>"></div>
<div><label for="to">To</label><input id="to" type="date" name="to" value="<?= h($to) ?>"></div>
<div><label for="status">Status</label><select id="status" name="status" style="width:100%;padding:10px;border:1.5px solid var(--ink);border-radius:4px">
<?php foreach (array_merge(['all'], $valid) as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
<button class="sbtn" type="submit">Apply</button><a class="btn ghost sbtn" href="reports.php">Reset</a>
<button class="sbtn ghost" type="button" onclick="window.print()">Print report</button></form></section>

<section class="panel"><h2>Borrowing history (<?= $hist->num_rows ?>)</h2>
<p class="noprint"><a class="btn sbtn" style="display:inline-block" href="<?= h(exp_link('history', $from, $to, $status)) ?>">Export CSV</a></p>
<div class="scroll"><table>
<tr><th>Student</th><th>Equipment</th><th>Qty</th><th>Purpose</th><th>Requested</th><th>Due</th><th>Returned</th><th>Status</th></tr>
<?php if ($hist->num_rows === 0): ?><tr><td colspan="8" class="empty">No records match these filters.</td></tr><?php endif;
while ($r = $hist->fetch_assoc()): ?>
<tr><td><?= h($r['full_name']) ?> (<?= h($r['student_id']) ?>)</td><td><?= h($r['equipment']) ?></td><td><?= (int)$r['quantity'] ?></td><td><?= h($r['purpose'] ?: '-') ?></td>
<td><?= h($r['requested']) ?></td><td><?= h($r['due_date'] ?: '-') ?></td><td><?= h($r['date_returned'] ?: '-') ?></td>
<td><span class="badge <?= h($r['status']) ?>"><?= h(ucfirst($r['status'])) ?></span></td></tr>
<?php endwhile; ?></table></div></section>

<section class="panel"><h2>Most borrowed equipment (top 10)</h2>
<p class="noprint"><a class="btn sbtn" style="display:inline-block" href="<?= h(exp_link('popular', $from, $to, $status)) ?>">Export CSV</a></p>
<div class="scroll"><table><tr><th>Equipment</th><th>Category</th><th>Times borrowed</th><th>Total items</th></tr>
<?php while ($p = $pop->fetch_assoc()): ?>
<tr><td><?= h($p['name']) ?></td><td><?= h($p['category']) ?></td><td><?= (int)$p['times_borrowed'] ?></td><td><?= (int)$p['total_items'] ?></td></tr>
<?php endwhile; ?></table></div></section>

<section class="panel"><h2>Overdue items (<?= $late->num_rows ?>)</h2>
<p class="noprint"><a class="btn sbtn" style="display:inline-block" href="<?= h(exp_link('overdue', $from, $to, $status)) ?>">Export CSV</a></p>
<div class="scroll"><table><tr><th>Student</th><th>Equipment</th><th>Qty</th><th>Due</th><th>Days overdue</th></tr>
<?php if ($late->num_rows === 0): ?><tr><td colspan="5" class="empty">No overdue items.</td></tr><?php endif;
while ($l = $late->fetch_assoc()): ?>
<tr><td><?= h($l['full_name']) ?> (<?= h($l['student_id']) ?>)</td><td><?= h($l['equipment']) ?></td><td><?= (int)$l['quantity'] ?></td>
<td><?= h($l['due_date']) ?></td><td class="late"><?= (int)$l['days_overdue'] ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();