// Ends the session in the browser, too:
//  - data-expires: seconds left of the absolute session lifetime (the session ends even if the user is active)
//  - data-seconds: idle timeout (no mouse, keyboard, scroll or touch)
// While the user is active it pings keepalive.php so the server's idle timer stays in sync.
(function () {
  var me = document.currentScript;
  var limit = (parseInt(me.dataset.seconds, 10) || 900) * 1000;
  var expires = (parseInt(me.dataset.expires, 10) || 0) * 1000;
  var logoutUrl = me.dataset.logout || 'logout.php';
  var keepaliveUrl = me.dataset.keepalive || '';
  var warnBefore = Math.min(30000, limit / 2);
  var pingEvery = Math.min(60000, limit / 2);
  var outTimer, warnTimer, box, lastPing = Date.now(), expiring = false;

  function show(msg) {
    if (!box) {
      box = document.createElement('div');
      box.setAttribute('role', 'alert');
      box.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:#14213d;color:#fff;' +
        'border:2px solid #f2b705;border-radius:6px;padding:12px 18px;font:600 15px Segoe UI,system-ui,sans-serif;z-index:9999;box-shadow:4px 4px 0 #f2b705';
    }
    box.textContent = msg;
    document.body.appendChild(box);
  }
  function hide() { if (!expiring && box && box.parentNode) box.parentNode.removeChild(box); }
  function idleLogout() { window.location.href = logoutUrl + '?timeout=1'; }
  function ping() {
    if (!keepaliveUrl || Date.now() - lastPing < pingEvery) return;
    lastPing = Date.now();
    fetch(keepaliveUrl, { credentials: 'same-origin', cache: 'no-store' }).catch(function () { });
  }
  function reset() {
    clearTimeout(outTimer); clearTimeout(warnTimer); hide();
    warnTimer = setTimeout(function () { show('You will be logged out soon due to inactivity. Move your mouse or press a key to stay logged in.'); }, limit - warnBefore);
    outTimer = setTimeout(idleLogout, limit);
    ping();
  }
  ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (ev) {
    document.addEventListener(ev, reset, { passive: true });
  });

  if (expires > 0) {   // the maximum session time cannot be extended by activity
    setTimeout(function () { window.location.href = logoutUrl + '?expired=1'; }, expires);
    setTimeout(function () { expiring = true; show('Your session is about to expire. You will need to log in again.'); }, Math.max(0, expires - 5000));
  }
  reset();
})();