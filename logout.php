<?php
require 'config.php';   // starts the session (and may already have ended it if it expired)
$msg = $_SESSION['flash'] ?? '';
if (isset($_GET['expired'])) { $msg = 'Your session has expired. Please log in again.'; }
elseif (isset($_GET['timeout']) && $msg === '') { $msg = 'You were logged out due to inactivity.'; }
if (!empty($_SESSION['user_id'])) {
  log_event($conn, isset($_GET['expired']) ? 'SESSION_EXPIRED' : 'LOGOUT', (int)$_SESSION['user_id'], null,
    isset($_GET['expired']) ? 'session expired (maximum session time)' : (isset($_GET['timeout']) ? 'idle timeout' : ''));
}
$_SESSION = [];
session_regenerate_id(true);
if ($msg !== '') { $_SESSION['flash'] = $msg; }
header('Location: login.php');