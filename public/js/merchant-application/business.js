/*
 * Merchant application, Step 1 "Your business".
 * Google search through our server (the API key never reaches the browser), the four
 * search states, the locked selection with "Change", the live checks, and the Continue
 * button that only works once everything passes. The server runs every check again.
 */
(function () {
    const form = document.getElementById('businessForm');
    if (!form) return;

    const $ = id => document.getElementById(id);
    const minRating = parseFloat(form.dataset.minRating);
    const eligibleTypes = JSON.parse(form.dataset.eligibleTypes || '[]');
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    const searchBlock = $('searchBlock');
    const input = $('businessSearch');
    const panel = $('searchPanel');
    const list = $('searchResults');
    const message = $('searchMessage');
    const status = $('searchStatus');
    const selectedBlock = $('selectedBlock');
    const typeSelect = $('establishmentType');
    const continueBtn = $('continueBtn');
    const hint = $('continueHint');

    let results = [];
    let active = -1;
    let timer = null;
    let controller = null;
    let lastQuery = '';

    // ---------- Search ----------

    function setState(state) {
        searchBlock.dataset.state = state;
        const open = state !== 'empty' && state !== 'loading-first';
        panel.hidden = !open;
        input.setAttribute('aria-expanded', open && results.length ? 'true' : 'false');
    }

    function showMessage(html, isError) {
        message.innerHTML = html;
        message.hidden = false;
        message.classList.toggle('is-error', !!isError);
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function renderResults() {
        list.innerHTML = '';
        message.hidden = true;
        active = -1;

        results.forEach(function (place, i) {
            const li = document.createElement('li');
            li.className = 'ma-result';
            li.id = 'place-option-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');

            const meta = [place.type_label, place.rating != null ? place.rating.toFixed(1) + '★' : 'No rating']
                .filter(Boolean).join(' · ');

            li.innerHTML =
                '<span class="ma-result-pin"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"></path><circle cx="12" cy="9" r="2.5"></circle></svg></span>' +
                '<span class="ma-result-main"><span class="ma-result-name">' + escapeHtml(place.name) + '</span>' +
                '<span class="ma-result-address">' + escapeHtml(place.address) + '</span></span>' +
                '<span class="ma-result-meta">' + escapeHtml(meta) + '</span>';

            // mousedown keeps focus in the input until the pick is made
            li.addEventListener('mousedown', function (e) {
                e.preventDefault();
                pick(place);
            });
            list.appendChild(li);
        });

        setState('results');
        status.textContent = results.length + (results.length === 1 ? ' business found.' : ' businesses found.') + ' Use the arrow keys to choose.';
    }

    async function search(query) {
        if (controller) controller.abort();
        controller = new AbortController();
        lastQuery = query;
        setState(results.length ? 'loading' : 'loading-first');
        status.textContent = 'Searching…';

        try {
            const res = await fetch(form.dataset.searchUrl + '?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' },
                signal: controller.signal,
            });

            if (res.status === 429) throw new Error('slow-down');
            if (!res.ok) throw new Error('failed');

            results = (await res.json()).results || [];

            if (results.length) {
                renderResults();
            } else {
                list.innerHTML = '';
                showMessage('No restaurants, bars or cafés in the USA match “' + escapeHtml(query) + '”. Try the name with the city, or the street address.');
                setState('none');
                status.textContent = 'No businesses found.';
            }
        } catch (err) {
            if (err.name === 'AbortError') return;
            results = [];
            list.innerHTML = '';
            showMessage(
                (err.message === 'slow-down' ? 'Too many searches. Wait a moment, then try again.' : "Search isn't working right now.") +
                ' <button type="button" class="ma-link-btn" data-retry>Try again</button>', true);
            setState('error');
            status.textContent = 'Search failed.';
        }
    }

    message.addEventListener('click', function (e) {
        if (e.target.closest('[data-retry]')) {
            input.focus();
            search(lastQuery || input.value.trim());
        }
    });

    input.addEventListener('input', function () {
        clearTimeout(timer);
        const query = input.value.trim();

        if (query.length < 2) {
            if (controller) controller.abort();
            results = [];
            list.innerHTML = '';
            setState('empty');
            return;
        }

        timer = setTimeout(() => search(query), 300);
    });

    input.addEventListener('keydown', function (e) {
        const items = list.querySelectorAll('[role="option"]');

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!items.length) return;
            e.preventDefault();
            active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            items.forEach((el, i) => el.setAttribute('aria-selected', i === active ? 'true' : 'false'));
            input.setAttribute('aria-activedescendant', items[active].id);
            items[active].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            // Never submit the form from the search box
            e.preventDefault();
            if (active >= 0 && results[active]) pick(results[active]);
        } else if (e.key === 'Escape') {
            setState('empty');
        }
    });

    input.addEventListener('blur', function () {
        // Keep error and no-result messages; close the list of results
        setTimeout(() => {
            if (searchBlock.dataset.state === 'results') setState('empty');
        }, 150);
    });

    input.addEventListener('focus', function () {
        if (results.length && input.value.trim() === lastQuery) renderResults();
    });

    // ---------- Selection ----------

    function pick(place) {
        $('placeId').value = place.place_id;
        $('placeName').value = place.name;
        $('placeAddress').value = place.address;
        $('placeRating').value = place.rating == null ? '' : place.rating;
        $('selectedName').textContent = place.name;
        $('selectedAddress').textContent = place.address;

        searchBlock.hidden = true;
        selectedBlock.hidden = false;
        input.removeAttribute('aria-activedescendant');
        setState('empty');
        status.textContent = place.name + ' selected.';
        $('changeBusiness').focus();
        checkExisting(place.place_id);
        update();
    }

    $('changeBusiness').addEventListener('click', function () {
        ['placeId', 'placeName', 'placeAddress', 'placeRating'].forEach(id => $(id).value = '');
        selectedBlock.hidden = true;
        searchBlock.hidden = false;
        input.value = '';
        results = [];
        list.innerHTML = '';
        setState('empty');
        input.focus();
        existing = { placeId: '', state: 'idle', message: '' };
        update();
    });

    // ---------- Checks ----------

    function setCheck(id, state, title, text) {
        const el = $(id);
        el.dataset.state = state;
        if (title) el.querySelector('[data-title]').textContent = title;
        if (text) el.querySelector('[data-text]').textContent = text;
    }

    function ratingCheck() {
        const min = minRating.toFixed(1);

        if (!$('placeId').value) {
            setCheck('checkRating', 'waiting', min + '+ Google rating', 'We check its Google rating.');
            $('ratingHelp').hidden = true;
            return false;
        }

        const raw = $('placeRating').value;
        const rating = raw === '' ? null : parseFloat(raw);

        if (rating === null) {
            setCheck('checkRating', 'fail', 'No Google rating found', "We couldn't find a Google rating for this business. We need " + min + ' or higher to continue.');
            $('ratingHelp').hidden = false;
            return false;
        }

        if (rating < minRating) {
            setCheck('checkRating', 'fail', 'Google rating is below ' + min, 'This establishment has a ' + rating.toFixed(1) + ' Google rating. We need ' + min + ' or higher to continue.');
            $('ratingHelp').hidden = false;
            return false;
        }

        setCheck('checkRating', 'ok', min + '+ Google rating', 'This establishment has a ' + rating.toFixed(1) + ' Google rating.');
        $('ratingHelp').hidden = true;
        return true;
    }

    function typeCheck() {
        const type = typeSelect.value;

        if (!type) {
            setCheck('checkType', 'waiting', 'Eligible type', 'We check it matches the businesses we fund.');
            return false;
        }

        if (eligibleTypes.indexOf(type) === -1) {
            setCheck('checkType', 'fail', 'Not an eligible type', "We don't fund catering-only businesses, ghost kitchens, food trucks or other types.");
            return false;
        }

        setCheck('checkType', 'ok', 'Eligible type', 'Matches the businesses we fund.');
        return true;
    }

    // Already in our system: asked of the server as soon as a business is picked
    let existing = { placeId: '', state: 'idle', message: '' };

    async function checkExisting(placeId) {
        existing = { placeId: placeId, state: 'checking', message: '' };
        update();

        let state = 'error';
        let message = "We couldn't finish our checks just now. Please try again in a minute.";

        try {
            const res = await fetch(form.dataset.checkUrl + '?place_id=' + encodeURIComponent(placeId), { headers: { 'Accept': 'application/json' } });
            const body = await res.json().catch(() => ({}));
            if (res.ok) {
                state = body.ok ? 'ok' : 'fail';
                message = body.message || '';
            } else if (body.message) {
                message = body.message;
            }
        } catch (e) { /* network: keep the error state */ }

        // A newer pick wins
        if (existing.placeId !== placeId) return;
        existing = { placeId: placeId, state: state, message: message };
        update();
    }

    function existingCheck() {
        const placeId = $('placeId').value;

        if (!placeId) {
            setCheck('checkExisting', 'waiting', 'Not already in our system', 'We check this business is not already with us.');
            return false;
        }

        if (existing.placeId !== placeId || existing.state === 'idle') {
            checkExisting(placeId);
            return false;
        }

        if (existing.state === 'checking') {
            setCheck('checkExisting', 'waiting', 'Not already in our system', 'Checking…');
            return false;
        }

        if (existing.state === 'ok') {
            setCheck('checkExisting', 'ok', 'Not already in our system', 'This business is not in our system yet.');
            return true;
        }

        setCheck('checkExisting', 'fail', existing.state === 'fail' ? 'Already in our system' : 'Not already in our system', existing.message);
        return false;
    }

    // ---------- Owner fields ----------

    function phoneDigits() {
        let digits = $('ownerPhone').value.replace(/\D/g, '');
        if (digits.length === 11 && digits[0] === '1') digits = digits.slice(1);
        return digits;
    }

    function missing() {
        const out = [];
        if (!$('placeId').value) out.push('your business');
        if (!typeSelect.value) out.push('the establishment type');
        const locations = parseInt($('locations').value, 10);
        if (!(locations >= 1 && locations <= 1000)) out.push('the number of locations');
        if (!$('ownerFirstName').value.trim()) out.push('first name');
        if (!$('ownerLastName').value.trim()) out.push('last name');
        if (!/^[2-9]\d{9}$/.test(phoneDigits())) out.push('a 10-digit cell');
        if (!emailRegex.test($('ownerEmail').value.trim())) out.push('a valid email');
        const amount = parseInt($('amountRequested').value.replace(/\D/g, ''), 10);
        if (!(amount >= 1 && amount <= 100000000)) out.push('the amount requested');
        return out;
    }

    function update() {
        const ratingOk = ratingCheck();
        const existingOk = existingCheck();
        const typeOk = typeCheck();
        const todo = missing();

        const ready = ratingOk && existingOk && typeOk && !todo.length;
        continueBtn.disabled = !ready;

        if (ready) {
            hint.textContent = '';
        } else if ($('placeId').value && !ratingOk) {
            hint.textContent = "This business doesn't meet the Google rating check above.";
        } else if ($('placeId').value && existing.state === 'checking') {
            hint.textContent = 'Checking this business…';
        } else if ($('placeId').value && !existingOk) {
            hint.textContent = existing.state === 'fail' ? 'This business is already in our system.' : "We couldn't finish our checks. Pick the business again to retry.";
        } else if (typeSelect.value && !typeOk) {
            hint.textContent = 'Choose an eligible establishment type.';
        } else {
            hint.textContent = 'Still needed: ' + todo.join(', ') + '.';
        }
    }

    // Format the phone as (646) 555-0199 while typing
    $('ownerPhone').addEventListener('input', function () {
        const d = phoneDigits().slice(0, 10);
        this.value = d.length > 6 ? '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6)
            : d.length > 3 ? '(' + d.slice(0, 3) + ') ' + d.slice(3) : d;
    });

    // Format the amount as 50,000 while typing (whole dollars)
    $('amountRequested').addEventListener('input', function () {
        // Up to $100,000,000 (9 digits)
        const d = this.value.split('.')[0].replace(/\D/g, '').replace(/^0+/, '').slice(0, 9);
        this.value = d ? Number(d).toLocaleString('en-US') : '';
    });

    form.addEventListener('input', update);
    form.addEventListener('change', update);

    // Editing a field clears its server error
    form.addEventListener('input', function (e) {
        if (e.target.getAttribute('aria-invalid') === 'true') e.target.removeAttribute('aria-invalid');
    });

    form.addEventListener('submit', function (e) {
        update();
        if (continueBtn.disabled) {
            e.preventDefault();
            return;
        }
        // Creating the contact and the agreement in GHL takes a few seconds
        continueBtn.disabled = true;
        continueBtn.classList.add('is-loading');
        continueBtn.querySelector('[data-label]').textContent = 'Preparing your agreement…';
    });

    // Back/forward cache: restore the button
    window.addEventListener('pageshow', function () {
        continueBtn.classList.remove('is-loading');
        continueBtn.querySelector('[data-label]').textContent = 'Continue to review & sign →';
        update();
    });

    update();

    const errors = $('formErrors');
    if (errors) errors.focus();
})();
