// Password rules, checked when the form is submitted (the server checks them again):
// the first letter must be uppercase, plus at least one number and one special character.
(function () {
    var MIN = 8;
    function problems(pw) {
        var p = [];
        if (pw.length < MIN) p.push('Use at least ' + MIN + ' characters.');
        if (!/^[A-Z]/.test(pw)) p.push('The first letter must be uppercase.');
        if (!/[0-9]/.test(pw)) p.push('Include at least one number.');
        if (!/[!-\/:-@\[-`{-~]/.test(pw)) p.push('Include at least one special character (for example ! @ # $ %).');
        return p;
    }
    function show(input, msg) {
        var id = 'pwerr_' + (input.id || input.name);
        var el = document.getElementById(id);
        if (!msg) {
            input.classList.remove('pw-invalid'); input.removeAttribute('aria-invalid');
            if (el) el.parentNode.removeChild(el);
            return;
        }
        if (!el) {
            el = document.createElement('small'); el.id = id; el.className = 'hint bad'; el.setAttribute('role', 'alert');
            input.insertAdjacentElement('afterend', el);
        }
        el.textContent = msg; input.classList.add('pw-invalid'); input.setAttribute('aria-invalid', 'true');
    }
    document.querySelectorAll('input[data-pwrule]').forEach(function (input) {
        input.addEventListener('input', function () { show(input, ''); });
        if (input.form) input.form.addEventListener('submit', function (e) {
            var p = problems(input.value);
            if (p.length) { e.preventDefault(); show(input, p.join(' ')); input.focus(); }
        });
    });
})();