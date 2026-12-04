(() => {
    'use strict';
    if (window.top !== window.self || window.__streepSessionWatch) return;
    window.__streepSessionWatch = true;
    let pending = false;
    let ended = false;
    async function check() {
        if (pending || ended) return;
        pending = true;
        try {
            const r = await fetch('/streepsoft/sesion/estado', {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json' }
            });
            if (r.status === 401) {
                ended = true;
                window.location.replace('/streepsoft/?timeout=1');
            }
        } catch (_) { /* Offline: retry; no false logout. */ }
        finally { pending = false; }
    }
    setInterval(check, 10000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) check();
    });
    window.addEventListener('pageshow', check);
    check();
})();
