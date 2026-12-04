<?php
// REAL EMAIL (Gmail).  COPY this file to:  C:\xampp\secure\mail_config.php   (OUTSIDE htdocs)
// and fill in your own values. Never put the real password inside the project folder or in Git.
//
// How to get a Gmail App Password:
//   1. Google Account > Security > turn ON 2-Step Verification
//   2. Open https://myaccount.google.com/apppasswords , create an app password (16 characters)
//   3. Paste it below (spaces are fine)
return [
  'host'   => 'smtp.gmail.com',
  'port'   => 587,
  'secure' => 'tls',
  'auth'   => true,
  'user'   => 'ixokarl3@gmail.com',
  'pass'   => 'qnrvgwdmxapwfjfi',
  'from'   => 'ixokarl3@gmail.com',   // must be the same Gmail address
];