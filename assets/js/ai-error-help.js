(function () {
    'use strict';
    var cfg = window.citekitAIHelpConfig;
    if (!cfg) return;
    function url(area, message) {
        if (/ambiguous contributor/i.test(String(message || ''))) area = 'contributor';
        return cfg.urls[area] || cfg.urls.reference;
    }
    function action(area, message) {
        var href = url(area, message);
        return { label: cfg.label, url: href, variant: 'link', onClick: function (event) {
            if (event && event.preventDefault) event.preventDefault();
            window.open(href, '_blank', 'noopener,noreferrer');
        } };
    }
    function append(node, area, message) {
        if (!node || node.querySelector('.ck-ai-error-help')) return;
        var a = document.createElement('a');
        a.className = 'ck-ai-error-help';
        a.href = url(area, message);
        a.target = '_blank'; a.rel = 'noopener noreferrer'; a.title = cfg.hint;
        a.textContent = cfg.label;
        a.style.display = 'block'; a.style.marginTop = '4px';
        node.appendChild(a);
    }
    function notice(message, area) {
        var root = document.querySelector('#wpbody-content .wrap') || document.getElementById('wpbody-content');
        if (!root) { window.alert(message); return; }
        var n = document.createElement('div');
        n.className = 'notice notice-error is-dismissible'; n.setAttribute('role', 'alert');
        var p = document.createElement('p'); p.textContent = 'CiteKit: ' + message; n.appendChild(p);
        var help = document.createElement('p'); append(help, area, message); n.appendChild(help);
        var close = document.createElement('button'); close.type = 'button'; close.className = 'notice-dismiss';
        close.setAttribute('aria-label', 'Dismiss notice'); close.addEventListener('click', function () { n.remove(); }); n.appendChild(close);
        var heading = root.querySelector('h1');
        if (heading) heading.insertAdjacentElement('afterend', n); else root.prepend(n);
        n.scrollIntoView({ block: 'nearest' });
    }
    window.CiteKitAIHelp = { action: action, append: append, notice: notice };
})();
