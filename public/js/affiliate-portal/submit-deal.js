/*
 * Submit a deal, step 1: Google business search with the three automatic checks.
 * Picking a result locks the name and address to Google's; "Enter it yourself" unlocks them.
 * The server checks everything again on save.
 */
(function () {
    const form = document.getElementById('dealForm');
    if (!form) return;

    const query = document.getElementById('bizQuery');
    const list = document.getElementById('bizResults');
    const status = document.getElementById('bizStatus');
    const placeId = document.getElementById('placeId');
    const name = document.getElementById('businessName');
    const address = document.getElementById('address');
    const tip = document.getElementById('ratingTip');
    const button = document.getElementById('continueBtn');
    const hint = document.getElementById('continueHint');
    const minRating = parseFloat(form.dataset.minRating);
    const defaultHint = hint.textContent;
    const pending = {};
    let results = [];
    let active = -1;
    let timer = null;
    let controller = null;

    form.querySelectorAll('[data-check]').forEach(c => pending[c.dataset.check] = c.querySelector('[data-check-text]').textContent);

    function setMode(mode) {
        form.dataset.mode = mode;
        form.querySelectorAll('[data-show]').forEach(function (el) {
            el.hidden = el.dataset.show.split(' ').indexOf(mode) === -1;
        });
        const locked = mode === 'selected';
        name.readOnly = locked;
        address.readOnly = locked;
        if (mode !== 'selected') {
            placeId.value = '';
            form.dataset.rating = '';
        }
    }

    function setCheck(key, state, text) {
        const card = form.querySelector('[data-check="' + key + '"]');
        card.dataset.state = state;
        card.querySelector('[data-check-text]').textContent = text;
    }

    function resetChecks(state, text) {
        Object.keys(pending).forEach(k => setCheck(k, state, text || pending[k]));
        tip.hidden = true;
        blocked(false);
    }

    function blocked(isBlocked) {
        button.disabled = isBlocked;
        hint.textContent = isBlocked ? 'This business was already submitted to DPS, so it cannot be sent again.' : defaultHint;
        hint.classList.toggle('is-error', isBlocked);
    }

    // ---------- Search ----------

    function showStatus(text) {
        status.textContent = text;
    }

    function close() {
        list.hidden = true;
        query.setAttribute('aria-expanded', 'false');
        query.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function render() {
        list.innerHTML = '';
        results.forEach(function (r, i) {
            const option = document.createElement('button');
            option.type = 'button';
            option.id = 'bizOption' + i;
            option.className = 'biz-option';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.innerHTML = '<span class="pin" aria-hidden="true"></span><span class="biz-option-main"><strong></strong><span></span></span><span class="biz-option-meta"></span>';
            option.querySelector('strong').textContent = r.name;
            option.querySelector('.biz-option-main span').textContent = r.address;
            option.querySelector('.biz-option-meta').textContent = [r.type_label, r.rating ? r.rating.toFixed(1) + '★' : 'No rating'].filter(Boolean).join(' · ');
            option.addEventListener('mousedown', e => e.preventDefault());
            option.addEventListener('click', () => pick(r));
            list.appendChild(option);
        });

        const foot = document.createElement('div');
        foot.className = 'biz-results-foot';
        foot.innerHTML = '<button type="button" class="link-btn">Can\'t find it? Enter it yourself</button><span>Restaurants and bars only · Google Maps</span>';
        foot.querySelector('button').addEventListener('click', manual);
        list.appendChild(foot);

        list.hidden = false;
        query.setAttribute('aria-expanded', 'true');
    }

    async function search() {
        const q = query.value.trim();
        if (controller) controller.abort();
        if (q.length < 2) {
            close();
            showStatus('');
            return;
        }

        controller = new AbortController();
        showStatus('Searching…');

        try {
            const res = await fetch(form.dataset.searchUrl + '?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' },
                signal: controller.signal,
            });

            if (res.status === 401) {
                window.location.reload();
                return;
            }
            if (res.status === 429) {
                showStatus('Too many searches. Wait a moment and try again.');
                return;
            }
            if (!res.ok) {
                close();
                showStatus('Search is unavailable right now. Use "Enter it yourself" instead.');
                return;
            }

            results = (await res.json()).results || [];
            if (!results.length) {
                close();
                showStatus('No restaurants or bars match "' + q + '". Try the address, or enter it yourself.');
                return;
            }

            showStatus(results.length + (results.length === 1 ? ' match' : ' matches') + '. Use the arrow keys to choose.');
            render();
        } catch (e) {
            if (e.name !== 'AbortError') showStatus('Search failed. Check your connection and try again.');
        }
    }

    function highlight(i) {
        const options = list.querySelectorAll('.biz-option');
        if (!options.length) return;
        active = (i + options.length) % options.length;
        options.forEach((o, n) => o.setAttribute('aria-selected', String(n === active)));
        query.setAttribute('aria-activedescendant', options[active].id);
        options[active].scrollIntoView({ block: 'nearest' });
    }

    function pick(r) {
        close();
        showStatus('');
        setMode('selected');
        placeId.value = r.place_id;
        name.value = r.name;
        address.value = r.address;

        form.dataset.rating = r.rating === null ? '' : r.rating;

        const c = r.checks;
        setCheck('not_submitted', c.not_submitted ? 'ok' : 'fail',
            c.not_submitted ? 'No other affiliate has sent us this business.' : 'This business was already submitted to DPS.');
        setCheck('funded_type', c.funded_type ? 'ok' : 'warn',
            c.funded_type ? 'Matches the businesses we fund.' : 'Google lists it as ' + (r.type_label || 'another kind of business') + '. You can still submit.');
        if (r.rating === null) {
            setCheck('rating_ok', 'warn', 'Google shows no rating yet. You can still submit.');
        } else {
            setCheck('rating_ok', c.rating_ok ? 'ok' : 'warn', c.rating_ok
                ? 'This business has a ' + r.rating.toFixed(1) + ' Google rating.'
                : 'This business has a ' + r.rating.toFixed(1) + ' rating. You can still submit.');
        }
        form.querySelector('[data-check="rating_ok"] strong').textContent = c.rating_ok || r.rating === null
            ? minRating.toFixed(1) + '+ Google rating' : 'Google rating is below ' + minRating.toFixed(1);
        tip.hidden = c.rating_ok;
        blocked(!c.not_submitted);
        document.getElementById('businessType').focus();
    }

    function manual() {
        close();
        showStatus('');
        setMode('manual');
        name.value = name.value || query.value.trim();
        resetChecks('later', 'We check this after you submit.');
        form.querySelector('[data-check="rating_ok"] strong').textContent = minRating.toFixed(1) + '+ Google rating';
        name.focus();
    }

    function backToSearch() {
        setMode('search');
        name.value = '';
        address.value = '';
        resetChecks('waiting');
        form.querySelector('[data-check="rating_ok"] strong').textContent = minRating.toFixed(1) + '+ Google rating';
        query.focus();
        if (query.value.trim().length >= 2) search();
    }

    query.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(search, 300);
    });

    query.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) search(); else highlight(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); if (active >= 0) pick(results[active]); else search(); }
        else if (e.key === 'Escape') close();
    });

    query.addEventListener('blur', () => setTimeout(close, 150));

    form.querySelectorAll('[data-manual]').forEach(b => b.addEventListener('click', manual));
    form.querySelectorAll('[data-search]').forEach(b => b.addEventListener('click', backToSearch));

    // (646) 555-0199 as they type
    const phone = document.getElementById('ownerPhone');
    phone.addEventListener('input', function () {
        let d = phone.value.replace(/\D/g, '');
        if (d.length === 11 && d[0] === '1') d = d.slice(1);
        d = d.slice(0, 10);
        phone.value = d.length > 6 ? '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6)
            : d.length > 3 ? '(' + d.slice(0, 3) + ') ' + d.slice(3) : d;
    });

    // Below the rating we look for, or no rating known: the affiliate decides about the agreement
    const popup = document.getElementById('agreementPopup');
    const answer = document.getElementById('sendAgreement');
    let answered = false;

    function askAgreement() {
        const rating = parseFloat(form.dataset.rating);
        document.getElementById('agreementPopupText').textContent = (isNaN(rating)
            ? 'We have no Google rating for this business.'
            : 'This business has a ' + rating.toFixed(1) + ' Google rating, below the ' + minRating.toFixed(1) + ' we look for.')
            + ' Do you want us to email the agreement to the owner now? You can also send it later from My deals.';
        popup.showModal();
    }

    if (popup) {
        popup.querySelectorAll('[data-agreement]').forEach(b => b.addEventListener('click', function () {
            answer.value = b.dataset.agreement;
            answered = true;
            popup.close();
            form.requestSubmit();
        }));
        popup.querySelector('[data-agreement-cancel]').addEventListener('click', () => popup.close());
    }

    form.addEventListener('submit', function (e) {
        if (form.dataset.mode === 'search') {
            e.preventDefault();
            showStatus('Pick the business from the list, or enter it yourself.');
            query.focus();
            return;
        }
        if (popup && !answered && !(parseFloat(form.dataset.rating) >= minRating)) {
            e.preventDefault();
            askAgreement();
            return;
        }
        button.disabled = true;
        button.textContent = 'Saving…';
    });

    window.addEventListener('pageshow', function () {
        answered = false;
        answer.value = '';
        button.textContent = 'Save & continue to documents →';
        if (form.dataset.mode !== 'selected' || form.querySelector('[data-check="not_submitted"]').dataset.state !== 'fail') button.disabled = false;
    });

    const errors = document.getElementById('formErrors');
    if (errors) errors.focus();
})();
