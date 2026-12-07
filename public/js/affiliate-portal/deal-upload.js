/*
 * Submit a deal, "Upload now": one request per file (with progress), checked here first
 * (type, 10MB, how many files a section keeps) and again on the server. Submit unlocks when
 * the server says every required document is in and nothing is still uploading.
 */
(function () {
    const root = document.getElementById('dealUpload');
    if (!root) return;

    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const categories = JSON.parse(root.dataset.categories);
    const maxBytes = parseInt(root.dataset.maxKb, 10) * 1024;
    const readyNote = root.dataset.readyNote;
    const removable = root.hasAttribute('data-removable');
    const PARALLEL = 3;
    const queue = [];
    const store = {};
    let active = 0;
    let submitting = false;

    Object.keys(categories).forEach(c => store[c] = []);

    // Files already on the deal
    root.querySelectorAll('[data-list]').forEach(function (list) {
        list.querySelectorAll('[data-id]').forEach(function (row) {
            store[list.dataset.list].push({
                id: parseInt(row.dataset.id, 10),
                name: row.querySelector('.file-main strong').textContent,
                sizeLabel: row.querySelector('.file-main span').textContent,
                status: 'done',
                canRemove: !!row.querySelector('.file-remove'),
            });
        });
    });

    function sizeLabel(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function ext(name) {
        const i = name.lastIndexOf('.');
        return i === -1 ? '' : name.slice(i + 1).toLowerCase();
    }

    function showError(text) {
        const box = document.getElementById('uploadError');
        box.textContent = text || '';
        box.hidden = !text;
    }

    function busy() {
        return Object.values(store).some(l => l.some(e => e.status === 'queued' || e.status === 'uploading'));
    }

    async function errorOf(status, body, fallback) {
        if (status === 401) return 'Your session ended. Reload the page and sign in again.';
        if (status === 419) return 'This page expired. Reload it and try again.';
        if (status === 413) return 'Too large · max 10MB';
        if (status === 429) return 'Too many uploads at once. Wait a moment and try again.';
        const first = body && body.errors ? Object.values(body.errors)[0] : null;
        return (first && first[0]) || (body && body.message) || fallback;
    }

    function api(url, method, data) {
        return fetch(url, {
            method: method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: data ? JSON.stringify(data) : undefined,
        });
    }

    // ---------- Rendering ----------

    const icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path><path d="M14 3v5h5"></path></svg>';

    function render(category) {
        const list = root.querySelector('[data-list="' + category + '"]');
        list.innerHTML = '';

        store[category].forEach(function (entry) {
            const row = document.createElement('li');
            row.className = 'file-row is-' + entry.status;
            const pct = entry.size ? Math.round((entry.loaded || 0) / entry.size * 100) : 0;

            row.innerHTML = '<span class="file-icon">' + icon + '</span><span class="file-main"><strong></strong><span></span></span><span class="file-state"></span>';
            row.querySelector('strong').textContent = entry.name;
            row.querySelector('.file-main span').textContent = entry.status === 'done' ? entry.sizeLabel
                : entry.status === 'uploading' ? 'Uploading · ' + sizeLabel(entry.size) : sizeLabel(entry.size);
            row.querySelector('.file-state').textContent = entry.status === 'done' ? 'Uploaded'
                : entry.status === 'uploading' ? pct + '%' : entry.status === 'queued' ? 'Waiting…' : entry.error;

            if (entry.status === 'uploading') {
                const bar = document.createElement('span');
                bar.className = 'file-bar';
                bar.innerHTML = '<i style="width:' + pct + '%"></i>';
                row.querySelector('.file-main').appendChild(bar);
            }

            // Files already saved stay put where the page offers no remove
            if (entry.status === 'done' && !(entry.canRemove ?? removable)) {
                list.appendChild(row);
                return;
            }

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'file-remove';
            remove.textContent = '×';
            remove.setAttribute('aria-label', (entry.status === 'uploading' || entry.status === 'queued' ? 'Cancel ' : 'Remove ') + entry.name);
            remove.addEventListener('click', () => removeEntry(category, entry));
            row.appendChild(remove);
            list.appendChild(row);
        });
    }

    function renderProgress(progress) {
        if (progress) {
            root.dataset.complete = progress.complete ? '1' : '0';
            const slots = progress.slots;

            root.querySelectorAll('[data-slot]').forEach(function (li) {
                const slot = slots[li.dataset.slot];
                li.hidden = !slot;
                if (!slot) return;
                const done = slot.have >= slot.need;
                li.className = done ? 'is-done' : slot.have ? 'is-part' : 'is-missing';
                li.querySelector('strong').textContent = done ? 'Done' : slot.have + ' of ' + slot.need;
            });

            ['owner_id', 'bank', 'processing', 'projections'].forEach(function (c) {
                const section = root.querySelector('[data-category="' + c + '"]');
                if (section) section.hidden = !slots[c];
                const count = root.querySelector('[data-count="' + c + '"]');
                if (slots[c] && count) count.textContent = slots[c].have + ' of ' + slots[c].need;
                root.querySelectorAll('[data-months="' + c + '"] > span').forEach((chip, i) => chip.classList.toggle('on', !!slots[c] && i < slots[c].have));
            });

            const isNew = !!slots.projections;
            root.querySelectorAll('[data-new]').forEach(b => b.setAttribute('aria-pressed', String((b.dataset.new === '1') === isNew)));

            document.getElementById('score').textContent = progress.uploaded + '/' + progress.total;
            document.getElementById('scoreBar').style.width = (progress.total ? Math.round(progress.uploaded / progress.total * 100) : 0) + '%';
            root.dataset.total = progress.total;
        }

        const complete = root.dataset.complete === '1';
        const total = root.dataset.total || document.getElementById('score').textContent.split('/')[1];
        document.getElementById('submitDocs').disabled = submitting || !complete || busy();
        document.getElementById('submitNote').textContent = busy() ? 'Waiting for your uploads to finish…'
            : complete ? readyNote
            : 'Unlocks at ' + total + ' of ' + total + '. Everything uploaded so far is saved on the deal.';
    }

    // ---------- Uploading ----------

    function addFiles(category, files) {
        const config = categories[category];
        showError('');

        files.forEach(function (file) {
            const entry = { name: file.name, size: file.size, loaded: 0, status: 'queued', file: file };
            const kept = store[category].filter(e => e.status !== 'failed').length;

            if (config.ext.indexOf(ext(file.name)) === -1) {
                entry.status = 'failed';
                entry.error = 'File type not accepted';
            } else if (file.size > maxBytes) {
                entry.status = 'failed';
                entry.error = 'Too large · max 10MB';
            } else if (file.size === 0) {
                entry.status = 'failed';
                entry.error = 'This file is empty';
            } else if (kept >= config.max) {
                entry.status = 'failed';
                entry.error = 'Up to ' + config.max + ' files here';
            }

            store[category].push(entry);
            if (entry.status === 'queued') queue.push({ category, entry });
        });

        render(category);
        renderProgress();
        pump();
    }

    function pump() {
        while (active < PARALLEL && queue.length) {
            const job = queue.shift();
            if (job.entry.status !== 'queued') continue;
            active++;
            upload(job.category, job.entry).finally(function () {
                active--;
                pump();
                renderProgress();
            });
        }
    }

    function upload(category, entry) {
        entry.status = 'uploading';
        render(category);

        return new Promise(function (resolve) {
            const data = new FormData();
            data.append('category', category);
            data.append('file', entry.file);

            const xhr = new XMLHttpRequest();
            entry.xhr = xhr;
            xhr.open('POST', root.dataset.filesUrl);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            xhr.upload.onprogress = function (e) {
                entry.loaded = e.loaded;
                render(category);
            };
            xhr.onload = async function () {
                let body = null;
                try { body = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }

                if (xhr.status === 201 && body) {
                    entry.id = body.document.id;
                    entry.sizeLabel = body.document.size;
                    entry.status = 'done';
                    entry.file = null;
                    renderProgress(body.progress);
                } else {
                    entry.status = 'failed';
                    entry.error = await errorOf(xhr.status, body, 'Upload failed. Try again.');
                }
                finish();
            };
            xhr.onerror = function () {
                entry.status = 'failed';
                entry.error = 'Network error. Try again.';
                finish();
            };
            xhr.onabort = function () {
                finish();
            };

            function finish() {
                entry.xhr = null;
                render(category);
                resolve();
            }

            xhr.send(data);
        });
    }

    async function removeEntry(category, entry) {
        if (entry.status === 'uploading' || entry.status === 'queued') {
            entry.status = 'removed';
            if (entry.xhr) entry.xhr.abort();
        } else if (entry.status === 'done') {
            const res = await api(root.dataset.filesUrl + '/' + entry.id, 'DELETE');
            const body = await res.json().catch(() => null);
            if (!res.ok) {
                showError(await errorOf(res.status, body, 'That file could not be removed. Try again.'));
                return;
            }
            renderProgress(body.progress);
        }

        store[category] = store[category].filter(e => e !== entry);
        render(category);
        renderProgress();
    }

    // ---------- Inputs ----------

    root.querySelectorAll('[data-input]').forEach(function (input) {
        const category = input.dataset.input;
        const zone = input.closest('.drop-zone');

        input.addEventListener('change', function () {
            addFiles(category, Array.from(input.files));
            input.value = '';
        });

        ['dragenter', 'dragover'].forEach(t => zone.addEventListener(t, function (e) {
            e.preventDefault();
            zone.classList.add('is-over');
        }));
        ['dragleave', 'drop'].forEach(t => zone.addEventListener(t, () => zone.classList.remove('is-over')));
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            addFiles(category, Array.from(e.dataTransfer.files));
        });
    });

    root.querySelectorAll('[data-new]').forEach(function (button) {
        button.addEventListener('click', async function (e) {
            e.preventDefault();
            if (button.getAttribute('aria-pressed') === 'true') return;
            const res = await api(root.dataset.newLocationUrl, 'PUT', { new_location: button.dataset.new === '1' });
            const body = await res.json().catch(() => null);
            if (!res.ok) {
                showError(await errorOf(res.status, body, 'That could not be saved. Try again.'));
                return;
            }
            renderProgress(body);
        });
    });

    document.getElementById('submitForm').addEventListener('submit', function (e) {
        if (busy()) {
            e.preventDefault();
            return;
        }
        submitting = true;
        const button = document.getElementById('submitDocs');
        button.disabled = true;
        button.textContent = 'Submitting…';
    });

    window.addEventListener('beforeunload', function (e) {
        if (busy() && !submitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    root.querySelectorAll('.drop-form').forEach(f => f.addEventListener('submit', e => e.preventDefault()));
    root.dataset.complete = document.getElementById('submitDocs').disabled ? '0' : '1';
    Object.keys(store).forEach(render);
    renderProgress();
})();
