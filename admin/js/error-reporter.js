(() => {
    'use strict';
    const token = document.currentScript?.dataset.csrf;
    if (!token || window.adminReportError) return;
    const sent = new Set();
    let count = 0;
    window.adminReportError = (message, filename = location.pathname, line = 0) => {
        try {
            if (count >= 10) return;
            let file = '/admin/';
            try {
                const url = new URL(filename || location.pathname, location.href);
                file = url.origin === location.origin && url.pathname.startsWith('/admin/') ? url.pathname : 'external-script';
            } catch (_) { file = 'external-script'; }
            const text = typeof message === 'string' ? message.slice(0, 1500) : 'Unhandled JavaScript error';
            const key = JSON.stringify([text, file, line]);
            if (sent.has(key)) return;
            sent.add(key);
            count++;
            void fetch('/admin/api/report-client-error.php', {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: {'Content-Type': 'application/json', 'X-Admin-Error-CSRF': token},
                body: JSON.stringify({message: text, file, line: Number.isInteger(line) ? Math.max(0, line) : 0})
            }).catch(() => {});
        } catch (_) { /* Error reporting must not create a browser error loop. */ }
    };
    window.addEventListener('error', event => {
        if (event.message) window.adminReportError(event.message, event.filename, event.lineno);
    });
    window.addEventListener('unhandledrejection', event => {
        const reason = event.reason;
        const frame = typeof reason?.stack === 'string' ? reason.stack.match(/((?:https?:\/\/|\/admin\/)[^\s)]+):(\d+):\d+/) : null;
        window.adminReportError(typeof reason === 'string' ? reason : reason?.message || 'Unhandled promise rejection',
            frame ? frame[1] : location.pathname, frame ? Number(frame[2]) : 0);
    });
})();
