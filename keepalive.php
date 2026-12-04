<?php
// Called by idle.js while the user is active, so the server-side idle timer stays in sync.
require 'config.php';
http_response_code(isset($_SESSION['user_id']) ? 204 : 401);