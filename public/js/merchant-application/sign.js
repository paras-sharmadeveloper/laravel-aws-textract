/*
 * Merchant application, Step 2 "Review and Sign".
 * Asks the server for the agreement's state until GHL reports it signed, then reloads
 * into Step 3. The server limits how often it really asks GHL, and the GHL webhook can
 * mark it signed first; either way this page only follows what the server says.
 */
(function () {
    const root = document.getElementById('signStep');
    if (!root) return;

    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const link = root.querySelector('[data-sign-link]');
    const startedAt = Date.now();
    let timer = null;
    let busy = false;

    function show(state) {
        root.dataset.state = state;
        root.querySelectorAll('[data-when]').forEach(function (el) {
            el.hidden = el.dataset.when.split(' ').indexOf(state) === -1;
        });
    }

    function apply(data) {
        if (data.signed) {
            // Step 3 is rendered by the server
            window.location.replace(root.dataset.showUrl);
            return true;
        }

        // PandaDoc agreements are signed from the email: no button, so never the "ready" panel
        const button = root.dataset.signButton !== '0';
        if (data.sign_url && link) link.href = data.sign_url;

        show(data.error ? 'error' : !data.agreement_sent ? 'preparing' : data.sign_url && button ? 'ready' : 'emailed');
        return false;
    }

    // Every 4 seconds for the first 10 minutes, then every 15; slower while the tab is hidden
    function delay() {
        const base = Date.now() - startedAt > 10 * 60 * 1000 ? 15000 : 4000;
        return document.hidden ? Math.max(base, 15000) : base;
    }

    function schedule(ms) {
        clearTimeout(timer);
        timer = setTimeout(check, ms == null ? delay() : ms);
    }

    async function check() {
        if (busy) return;
        busy = true;

        try {
            const res = await fetch(root.dataset.statusUrl, { headers: { 'Accept': 'application/json' } });

            if (res.status === 403 || res.status === 404) {
                window.location.reload();
                return;
            }

            if (res.ok && apply(await res.json())) return;
        } catch (e) {
            // Offline for a moment: keep trying
        } finally {
            busy = false;
        }

        if (root.dataset.state !== 'error') schedule();
    }

    // "Try again" without leaving the page
    const retryForm = root.querySelector('[data-retry-form]');
    retryForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const button = retryForm.querySelector('button');
        button.disabled = true;
        button.textContent = 'Trying again…';
        show('preparing');

        try {
            const res = await fetch(root.dataset.retryUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });

            if (res.status === 419) {
                window.location.reload();
                return;
            }
            if (!res.ok) throw new Error('retry ' + res.status);
            if (apply(await res.json())) return;
        } catch (err) {
            show('error');
        } finally {
            button.disabled = false;
            button.textContent = 'Try again';
        }

        if (root.dataset.state !== 'error') schedule();
    });

    root.querySelector('[data-check-now]').addEventListener('click', function () {
        schedule(0);
    });

    // Coming back from the signing tab: check straight away
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && root.dataset.state !== 'error') schedule(500);
    });

    show(root.dataset.state);
    if (root.dataset.state !== 'error') schedule(root.dataset.state === 'preparing' ? 1500 : 4000);
})();
