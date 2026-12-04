<?php
// Used by the register page to show whether a username is free while the user types.
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
$u = trim($_GET['u'] ?? '');
if ($e = username_error($u)) { echo json_encode(['ok' => false, 'message' => $e]); exit; }
$st = $conn->prepare('SELECT 1 FROM users WHERE username=?');
$st->bind_param('s', $u); $st->execute(); $st->store_result();
$taken = $st->num_rows > 0;
echo json_encode(['ok' => !$taken, 'message' => $taken ? 'That username is already taken.' : 'Username is available.']);