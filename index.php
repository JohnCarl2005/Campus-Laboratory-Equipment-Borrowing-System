<?php
require 'config.php';
if (isset($_SESSION['user_id'])) { header('Location: ' . home_for_role($_SESSION['role'])); exit; }
unset($_SESSION['login_fails']);   // going back to home resets the "Forgot password?" prompt
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Campus Laboratory Equipment Borrowing System</title><link rel="stylesheet" href="style.css">
<style>
.home{max-width:900px;margin:0 auto;padding:48px 20px;min-height:100vh;display:flex;flex-direction:column;justify-content:center}
.home h1{font-size:clamp(1.8rem,5vw,2.8rem);line-height:1.15;margin:0 0 12px}
.home .lead{font-size:1.1rem;color:#4a5a73;max-width:600px;margin:0 0 32px}
.choices{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:20px}
.choice{background:#fff;border:2px solid var(--ink);border-radius:6px;padding:24px;box-shadow:6px 6px 0 var(--signal)}
.choice h2{margin:0 0 6px;font-size:1.3rem}.choice p{margin:0 0 6px;color:#4a5a73}
.choice .btn{margin-top:16px}
.btn.alt2{background:#fff;color:var(--ink);border:2px solid var(--ink)}.btn.alt2:hover{background:var(--paper)}
</style></head>
<body><main class="home">
<h1>Campus Laboratory Equipment Borrowing System</h1>
<p class="lead">Browse available laboratory equipment, send borrow requests, and keep track of due dates and returns, all in one place.</p>
<div class="choices">
  <div class="choice"><h2>Log in</h2><p>Already have an account? Log in with your username.</p><a class="btn" href="login.php">Log in</a></div>
  <div class="choice"><h2>Register</h2><p>New student? Create an account to start borrowing equipment.</p><a class="btn alt2" href="register.php">Create an account</a></div>
</div>
</main></body></html>