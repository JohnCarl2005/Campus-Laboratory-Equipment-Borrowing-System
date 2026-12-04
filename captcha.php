<?php
// Image CAPTCHA (PHP GD): 6 random characters, wave distortion, noise lines and dots.
// The answer is kept only in the session. It is never sent to the browser.
ini_set('display_errors', '0');   // a stray PHP warning must never be mixed into the PNG
session_start();
if (!function_exists('imagecreatetruecolor')) { http_response_code(500); exit('The PHP GD extension is not enabled.'); }

$form = in_array($_GET['form'] ?? '', ['login', 'register', 'forgot'], true) ? $_GET['form'] : 'login';

$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // no 0/O or 1/I, which look alike
$len = 6; $code = '';
for ($i = 0; $i < $len; $i++) { $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
$_SESSION['captcha'][$form] = $code;             // a new code every time an image is requested

// 1) draw the characters on a small canvas
$cw = 16; $ch = 20; $scale = 3;
$small = imagecreatetruecolor($cw * $len + 6, $ch);
imagefilledrectangle($small, 0, 0, imagesx($small), $ch, imagecolorallocate($small, 255, 255, 255));
for ($i = 0; $i < $len; $i++) {
  $color = imagecolorallocate($small, random_int(0, 110), random_int(0, 110), random_int(0, 110));
  imagechar($small, 5, 4 + $i * $cw + random_int(0, 3), random_int(1, 4), $code[$i], $color);
}

// 2) enlarge it
$bigW = imagesx($small) * $scale; $bigH = $ch * $scale;
$big = imagecreatetruecolor($bigW, $bigH);
imagecopyresampled($big, $small, 0, 0, 0, 0, $bigW, $bigH, imagesx($small), $ch);

// 3) wave distortion, one pixel column at a time
$W = $bigW; $H = $bigH + 12;
$out = imagecreatetruecolor($W, $H);
imagefilledrectangle($out, 0, 0, $W, $H, imagecolorallocate($out, 244, 247, 250));
$phase = random_int(0, 628) / 100;
for ($x = 0; $x < $W; $x++) {
  $off = 6 + (int)round(sin($x / 11 + $phase) * 5);
  imagecopy($out, $big, $x, $off, $x, 0, 1, $bigH);
}

// 4) noise lines and dots
imagesetthickness($out, 2);
for ($i = 0; $i < 6; $i++) {
  $c = imagecolorallocate($out, random_int(60, 190), random_int(60, 190), random_int(60, 190));
  imageline($out, random_int(0, $W), random_int(0, $H), random_int(0, $W), random_int(0, $H), $c);
}
for ($i = 0; $i < 250; $i++) {
  $g = random_int(90, 200);
  imagesetpixel($out, random_int(0, $W - 1), random_int(0, $H - 1), imagecolorallocate($out, $g, $g, $g));
}

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
imagepng($out);