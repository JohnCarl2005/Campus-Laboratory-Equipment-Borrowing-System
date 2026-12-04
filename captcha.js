// Refresh button for the image CAPTCHA
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('.cap-refresh') : null;
  if (!b) return;
  var f = b.dataset.form;
  var img = document.getElementById('captchaImg_' + f);
  if (img) img.src = 'captcha.php?form=' + encodeURIComponent(f) + '&t=' + Date.now();
  var inp = document.getElementById('captcha_' + f);
  if (inp) { inp.value = ''; inp.focus(); }
});