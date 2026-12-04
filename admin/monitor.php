<?php
require 'partials.php';

function m_one($conn, $sql) { return (int)$conn->query($sql)->fetch_row()[0]; }

// ---- period filter (whitelisted, so it is safe to put in the SQL) ----
$ranges = ['24h' => ['Last 24 hours', 'INTERVAL 24 HOUR'], '7d' => ['Last 7 days', 'INTERVAL 7 DAY'],
           '30d' => ['Last 30 days', 'INTERVAL 30 DAY'], 'all' => ['All time', null]];
$range = array_key_exists($_GET['range'] ?? '', $ranges) ? $_GET['range'] : '7d';
$since = $ranges[$range][1] ? 'created_at >= DATE_SUB(NOW(), ' . $ranges[$range][1] . ')' : '1=1';

// ---- summary cards ----
$ev = [];
$res = $conn->query("SELECT event_type, COUNT(*) AS c FROM activity_log WHERE $since GROUP BY event_type");
while ($r = $res->fetch_assoc()) $ev[$r['event_type']] = (int)$r['c'];
$g = function ($k) use ($ev) { return $ev[$k] ?? 0; };
$cards = [
  'Log-in attempts'   => $g('LOGIN_FAILED') + $g('LOGIN_PASSWORD_OK'),
  'Failed log-ins'    => $g('LOGIN_FAILED'),
  'Successful log-ins'=> $g('LOGIN_SUCCESS'),
  'Account lockouts'  => $g('ACCOUNT_LOCKED'),
  'IP blocks'         => $g('IP_BLOCKED'),
  'CAPTCHA failures'  => $g('CAPTCHA_FAILED'),
  'OTP failures'      => $g('OTP_FAILED'),
  'Alert emails sent' => $g('ALERT_EMAIL_SENT'),
];
// ---- what is happening right now ----
$lockedNow = m_one($conn, 'SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()');
$blockedIps = [];
$res = $conn->query('SELECT ip FROM failed_logins WHERE attempted_at > DATE_SUB(NOW(), INTERVAL ' . (int)IP_BLOCK_WINDOW_MINUTES . ' MINUTE) GROUP BY ip HAVING COUNT(*) >= ' . (int)IP_BLOCK_THRESHOLD);
while ($r = $res->fetch_assoc()) $blockedIps[] = $r['ip'];

// ---- chart: log-ins per day, last 7 days ----
$days = [];
for ($i = 6; $i >= 0; $i--) { $days[date('Y-m-d', strtotime("-$i day"))] = ['ok' => 0, 'bad' => 0]; }
$res = $conn->query("SELECT DATE(created_at) AS d, SUM(event_type='LOGIN_SUCCESS') AS ok, SUM(event_type='LOGIN_FAILED') AS bad
  FROM activity_log WHERE event_type IN ('LOGIN_SUCCESS','LOGIN_FAILED') AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at)");
while ($r = $res->fetch_assoc()) { if (isset($days[$r['d']])) $days[$r['d']] = ['ok' => (int)$r['ok'], 'bad' => (int)$r['bad']]; }
$maxV = 1; foreach ($days as $d) { $maxV = max($maxV, $d['ok'], $d['bad']); }

// ---- attempts per user ----
$users = $conn->query("SELECT x.*, (SELECT (locked_until IS NOT NULL AND locked_until > NOW()) FROM users WHERE username = x.username LIMIT 1) AS locked
  FROM (SELECT username, SUM(event_type='LOGIN_FAILED') AS failed, SUM(event_type='LOGIN_PASSWORD_OK') AS pwok, SUM(event_type='LOGIN_SUCCESS') AS success,
          MAX(created_at) AS last_at, SUBSTRING_INDEX(GROUP_CONCAT(ip ORDER BY created_at DESC SEPARATOR ','), ',', 1) AS last_ip
        FROM activity_log
        WHERE event_type IN ('LOGIN_FAILED','LOGIN_PASSWORD_OK','LOGIN_SUCCESS') AND username IS NOT NULL AND username <> '' AND $since
        GROUP BY username) x
  ORDER BY x.last_at DESC LIMIT 50");

// ---- attempts per IP address ----
$ips = $conn->query("SELECT ip, SUM(event_type='LOGIN_FAILED') AS failed, SUM(event_type='LOGIN_PASSWORD_OK') AS pwok, SUM(event_type='LOGIN_SUCCESS') AS success,
    COUNT(DISTINCT NULLIF(username, '')) AS users_tried, MAX(created_at) AS last_at
  FROM activity_log WHERE event_type IN ('LOGIN_FAILED','LOGIN_PASSWORD_OK','LOGIN_SUCCESS') AND $since
  GROUP BY ip ORDER BY failed DESC, last_at DESC LIMIT 20");

// ---- recent activity (with filters) ----
$types = ['REGISTERED','LOGIN_PASSWORD_OK','LOGIN_SUCCESS','LOGIN_FAILED','LOGIN_BLOCKED','ACCOUNT_LOCKED','IP_BLOCKED','CAPTCHA_FAILED',
          'OTP_SENT','OTP_SEND_FAILED','OTP_VERIFIED','OTP_FAILED','RESET_ANSWER_FAILED','PASSWORD_RESET','PASSWORD_CHANGED','LOGOUT','SESSION_EXPIRED','ALERT_EMAIL_SENT'];
$type = in_array($_GET['type'] ?? '', $types, true) ? $_GET['type'] : '';
$uq = trim($_GET['user'] ?? '');
$where = [$since]; $params = []; $bind = '';
if ($type !== '') { $where[] = 'event_type = ?'; $params[] = $type; $bind .= 's'; }
if ($uq !== '')   { $where[] = 'username LIKE ?'; $params[] = '%' . $uq . '%'; $bind .= 's'; }
$st = $conn->prepare('SELECT created_at, event_type, username, ip, details FROM activity_log WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 50');
if ($params) $st->bind_param($bind, ...$params);
$st->execute(); $recent = $st->get_result();
function ev_class($t) {
  if (in_array($t, ['LOGIN_FAILED','CAPTCHA_FAILED','OTP_FAILED','RESET_ANSWER_FAILED','OTP_SEND_FAILED'], true)) return 'rejected';
  if (in_array($t, ['ACCOUNT_LOCKED','IP_BLOCKED','LOGIN_BLOCKED','SESSION_EXPIRED'], true)) return 'pending';
  if (in_array($t, ['LOGIN_SUCCESS','OTP_VERIFIED','REGISTERED','PASSWORD_RESET','PASSWORD_CHANGED','ALERT_EMAIL_SENT'], true)) return 'returned';
  return '';
}

admin_header('Security Monitor', 'monitor.php'); ?>
<div class="tabs">
<?php foreach ($ranges as $k => $r): ?><a class="<?= $range === $k ? 'on' : '' ?>" href="monitor.php?range=<?= h($k) ?>"><?= h($r[0]) ?></a><?php endforeach; ?>
</div>
<p class="sub" style="margin-top:0">Showing: <b><?= h($ranges[$range][0]) ?></b>. A <b>log-in attempt</b> is a failed log-in plus a log-in with a correct password (before the OTP step). Data starts from when the activity log was turned on.</p>

<div class="stats">
<?php foreach ($cards as $label => $n): ?><div class="stat"><span class="num"><?= $n ?></span><span class="lbl"><?= h($label) ?></span></div><?php endforeach; ?>
<div class="stat<?= $lockedNow ? ' warn' : '' ?>"><span class="num"><?= $lockedNow ?></span><span class="lbl">Accounts locked right now</span></div>
<div class="stat<?= $blockedIps ? ' warn' : '' ?>"><span class="num"><?= count($blockedIps) ?></span><span class="lbl">IPs blocked right now</span></div>
</div>

<section class="panel"><h2>Log-ins per day (last 7 days)</h2>
<?php
$W = 700; $H = 230; $pl = 36; $pb = 28; $pt = 14; $plotH = $H - $pb - $pt; $plotW = $W - $pl - 8; $slot = $plotW / 7; $bw = $slot * 0.30;
?>
<div class="scroll"><svg class="chart" viewBox="0 0 <?= $W ?> <?= $H ?>" width="100%" style="min-width:520px;max-width:<?= $W ?>px" role="img" aria-label="Successful and failed log-ins for each of the last 7 days">
<?php foreach ([0, 0.5, 1] as $f): $y = $pt + $plotH - $plotH * $f; ?>
  <line class="grid" x1="<?= $pl ?>" x2="<?= $W - 8 ?>" y1="<?= $y ?>" y2="<?= $y ?>"/>
  <text x="<?= $pl - 6 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= (int)round($maxV * $f) ?></text>
<?php endforeach; $i = 0; foreach ($days as $date => $d): $x0 = $pl + $i * $slot + $slot * 0.16; ?>
  <?php $hOk = $d['ok'] / $maxV * $plotH; $hBad = $d['bad'] / $maxV * $plotH; ?>
  <rect class="bar-ok" x="<?= $x0 ?>" y="<?= $pt + $plotH - $hOk ?>" width="<?= $bw ?>" height="<?= $hOk ?>"><title><?= h($date) ?>: <?= $d['ok'] ?> successful</title></rect>
  <rect class="bar-bad" x="<?= $x0 + $bw + 4 ?>" y="<?= $pt + $plotH - $hBad ?>" width="<?= $bw ?>" height="<?= $hBad ?>"><title><?= h($date) ?>: <?= $d['bad'] ?> failed</title></rect>
  <?php if ($d['ok']): ?><text x="<?= $x0 + $bw / 2 ?>" y="<?= $pt + $plotH - $hOk - 4 ?>" text-anchor="middle"><?= $d['ok'] ?></text><?php endif; ?>
  <?php if ($d['bad']): ?><text x="<?= $x0 + $bw + 4 + $bw / 2 ?>" y="<?= $pt + $plotH - $hBad - 4 ?>" text-anchor="middle"><?= $d['bad'] ?></text><?php endif; ?>
  <text x="<?= $x0 + $bw + 2 ?>" y="<?= $H - 8 ?>" text-anchor="middle"><?= h(date('M j', strtotime($date))) ?></text>
<?php $i++; endforeach; ?>
</svg></div>
<p><span class="lg"><i class="bar-ok"></i>Successful</span><span class="lg"><i class="bar-bad"></i>Failed</span></p>
</section>

<section class="panel"><h2>Log-in attempts per user</h2>
<div class="scroll"><table>
<tr><th>Username</th><th>Attempts</th><th>Failed</th><th>Successful</th><th>Last attempt</th><th>Last IP</th><th>Status</th></tr>
<?php if ($users->num_rows === 0): ?><tr><td colspan="7" class="empty">No log-in activity in this period.</td></tr><?php endif;
while ($u = $users->fetch_assoc()): $att = (int)$u['failed'] + (int)$u['pwok']; ?>
<tr><td><?= h($u['username']) ?></td><td><b><?= $att ?></b></td><td class="<?= (int)$u['failed'] >= 3 ? 'late' : '' ?>"><?= (int)$u['failed'] ?></td><td><?= (int)$u['success'] ?></td>
<td><?= h($u['last_at']) ?></td><td><?= h($u['last_ip']) ?></td>
<td><?php if ($u['locked']): ?><span class="badge pending">Locked now</span><?php elseif ((int)$u['failed'] >= 3): ?><span class="badge rejected">Many failures</span><?php else: ?><span class="badge returned">Normal</span><?php endif; ?></td></tr>
<?php endwhile; ?></table></div></section>

<section class="panel"><h2>Log-in attempts per IP address</h2>
<div class="scroll"><table>
<tr><th>IP address</th><th>Attempts</th><th>Failed</th><th>Successful</th><th>Usernames tried</th><th>Last attempt</th><th>Status</th></tr>
<?php if ($ips->num_rows === 0): ?><tr><td colspan="7" class="empty">No log-in activity in this period.</td></tr><?php endif;
while ($p = $ips->fetch_assoc()): $att = (int)$p['failed'] + (int)$p['pwok']; ?>
<tr><td><?= h($p['ip']) ?></td><td><b><?= $att ?></b></td><td class="<?= (int)$p['failed'] >= IP_BLOCK_THRESHOLD ? 'late' : '' ?>"><?= (int)$p['failed'] ?></td><td><?= (int)$p['success'] ?></td>
<td><?= (int)$p['users_tried'] ?></td><td><?= h($p['last_at']) ?></td>
<td><?php if (in_array($p['ip'], $blockedIps, true)): ?><span class="badge pending">Blocked now</span><?php elseif ((int)$p['users_tried'] >= 3): ?><span class="badge rejected">Many usernames</span><?php else: ?><span class="badge returned">Normal</span><?php endif; ?></td></tr>
<?php endwhile; ?></table></div></section>

<section class="panel"><h2>Recent activity (latest 50)</h2>
<form method="get" class="row noprint"><input type="hidden" name="range" value="<?= h($range) ?>">
<div><label for="type">Event</label><select id="type" name="type" style="width:100%;padding:10px;border:1.5px solid var(--ink);border-radius:4px">
<option value="">All events</option><?php foreach ($types as $t): ?><option value="<?= h($t) ?>" <?= $type === $t ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
<div><label for="user">Username contains</label><input id="user" name="user" value="<?= h($uq) ?>" maxlength="30"></div>
<button class="sbtn" type="submit">Apply</button><a class="btn ghost sbtn" href="monitor.php?range=<?= h($range) ?>">Reset</a></form>
<div class="scroll"><table>
<tr><th>Time</th><th>Event</th><th>Username</th><th>IP address</th><th>Details</th></tr>
<?php if ($recent->num_rows === 0): ?><tr><td colspan="5" class="empty">No activity matches these filters.</td></tr><?php endif;
while ($a = $recent->fetch_assoc()): ?>
<tr><td><?= h($a['created_at']) ?></td><td><span class="badge <?= ev_class($a['event_type']) ?>"><?= h($a['event_type']) ?></span></td>
<td><?= h($a['username'] ?? '-') ?></td><td><?= h($a['ip']) ?></td><td><?= h($a['details'] ?: '-') ?></td></tr>
<?php endwhile; ?></table></div></section>
<?php admin_footer();