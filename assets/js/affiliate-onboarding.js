/* Local badge preview and user-initiated test; no automatic requests. */
(function () {
    'use strict';
    document.querySelectorAll('[data-ck-affiliate-flow]').forEach(function (flow) {
        var toggle = document.getElementById(flow.dataset.checkbox), input = document.getElementById(flow.dataset.input);
        if (!toggle || !input) return;
        var credit = flow.querySelector('[data-ck-preview-credit]'), status = flow.querySelector('[data-ck-preview-state]'), linkState = flow.querySelector('[data-ck-link-state]'), test = flow.querySelector('[data-ck-test]');
        function update() {
            var raw = input.value.trim(), valid = /^[1-9][0-9]{0,19}$/.test(raw), on = toggle.checked;
            var saved = on && flow.dataset.savedEnabled === '1' && raw === flow.dataset.savedUrl && valid;
            var destination = raw ? (valid ? flow.dataset.redirect + raw + '/' : '') : flow.dataset.direct;
            credit.hidden = !on;
            status.textContent = on ? flow.dataset.on : flow.dataset.off;
            linkState.textContent = raw ? (!valid ? flow.dataset.invalid : saved ? flow.dataset.saved : flow.dataset.draft) : flow.dataset.basic;
            if (destination) { test.href = destination; test.removeAttribute('aria-disabled'); test.tabIndex = 0; }
            else { test.removeAttribute('href'); test.setAttribute('aria-disabled', 'true'); test.tabIndex = -1; }
        }
        toggle.addEventListener('change', update);
        input.addEventListener('input', update);
        update();
    });
}());
