/*
 * Merchant application, Step 3 "Documents".
 * Each file: checked here (type, 10MB) → signed S3 form from our server → straight to S3 with
 * progress → recorded on the application. The server checks everything again, keeps the
 * required-document count, and only accepts the submit when it is complete.
 */
(function () {
    const root = document.getElementById('docsStep');
    if (!root) return;

    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const fields = JSON.parse(root.dataset.fields);
    const maxBytes = parseInt(root.dataset.maxBytes, 10);
    const PARALLEL = 3;

    // field -> [{ id, name, size, status: queued|uploading|done|failed, loaded, error, xhr, file }]
    const store = {};
    const queue = [];
    let active = 0;
    let progress = JSON.parse(root.dataset.progress);
    let submitting = false;
    const readyNote = document.getElementById('submitNote').textContent;

    Object.keys(fields).forEach(field => store[field] = []);

    // Files already on the application
    root.querySelectorAll('[data-list]').forEach(function (list) {
        list.querySelectorAll('[data-file-id]').forEach(function (chip) {
            store[list.dataset.list].push({
                id: parseInt(chip.dataset.fileId, 10),
                name: chip.querySelector('span').textContent,
                sizeLabel: chip.querySelector('em').textContent.split(' · ')[0],
                status: 'done',
            });
        });
    });

    function api(url, method, body) {
        return fetch(url, {
            method: method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: body ? JSON.stringify(body) : undefined,
        });
    }

    async function errorOf(res, fallback) {
        if (res.status === 419) return 'Your session expired. Reload the page and try again.';
        if (res.status === 429) return 'Too many uploads at once. Wait a moment and try again.';
        const data = await res.json().catch(() => ({}));
        const first = data.errors ? Object.values(data.errors)[0] : null;
        return (first && first[0]) || data.message || fallback;
    }

    function sizeLabel(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function extOf(name) {
        const i = name.lastIndexOf('.');
        return i === -1 ? '' : name.slice(i + 1).toLowerCase();
    }

    function showError(text) {
        const box = document.getElementById('docsError');
        box.textContent = text || '';
        box.hidden = !text;
    }

    // ---------- Rendering ----------

    function statusText(entry) {
        if (entry.status === 'queued') return 'Waiting…';
        if (entry.status === 'uploading') return 'Uploading · ' + Math.round((entry.loaded || 0) / entry.size * 100) + '%';
        if (entry.status === 'failed') return entry.error;
        return (entry.sizeLabel || sizeLabel(entry.size)) + ' · Uploaded';
    }

    function render(field) {
        const list = root.querySelector('[data-list="' + field + '"]');
        const zone = list.closest('[data-zone]').querySelector('.upload');
        list.innerHTML = '';

        store[field].forEach(function (entry) {
            const chip = document.createElement('span');
            chip.className = 'chip chip-' + entry.status;
            if (entry.status === 'uploading') {
                chip.style.setProperty('--p', Math.round((entry.loaded || 0) / entry.size * 100) + '%');
            }

            const name = document.createElement('span');
            name.textContent = entry.name;
            const status = document.createElement('em');
            status.textContent = statusText(entry);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', (entry.status === 'uploading' ? 'Cancel ' : 'Remove ') + entry.name);
            remove.addEventListener('click', () => removeEntry(field, entry));

            chip.append(name, status, remove);
            list.appendChild(chip);
        });

        zone.classList.toggle('is-filled', store[field].some(e => e.status === 'done'));
    }

    function busy() {
        return Object.values(store).some(list => list.some(e => e.status === 'queued' || e.status === 'uploading'));
    }

    function renderProgress() {
        const sections = progress.sections;
        let uploaded = 0;
        let needed = 0;

        Object.keys(sections).forEach(function (field) {
            uploaded += sections[field].uploaded;
            needed += sections[field].needed;
        });

        ['statement_bank', 'statement_ccp'].forEach(function (field) {
            const count = sections[field] ? sections[field].uploaded : 0;
            const counter = root.querySelector('[data-count="' + field + '"]');
            if (counter) counter.textContent = count;
            root.querySelectorAll('[data-months="' + field + '"] > div').forEach((bar, i) => bar.classList.toggle('on', i < count));
        });

        root.querySelectorAll('#checklist [data-item]').forEach(function (li) {
            const section = sections[li.dataset.item];
            li.hidden = !section;
            li.classList.toggle('done', !!(section && section.done));
        });

        const isNew = !sections.statement_bank;
        root.querySelector('[data-show="statements"]').hidden = isNew;
        root.querySelector('[data-show="projections"]').hidden = !isNew;
        root.querySelectorAll('[data-new]').forEach(b => b.setAttribute('aria-pressed', String((b.dataset.new === '1') === isNew)));

        document.getElementById('score').textContent = uploaded + '/' + needed;
        document.getElementById('scoreBar').style.width = (needed ? Math.round(uploaded / needed * 100) : 0) + '%';

        const button = document.getElementById('submitDocs');
        const note = document.getElementById('submitNote');
        button.disabled = submitting || !progress.complete || busy();
        note.textContent = busy() ? 'Waiting for your uploads to finish…'
            : progress.complete ? readyNote
            : 'Unlocks when every required document is uploaded.';
    }

    // ---------- Uploading ----------

    function addFiles(field, files) {
        const config = fields[field];
        showError('');

        if (!config.multi) {
            files = files.slice(-1);
        }

        files.forEach(function (file) {
            const entry = { name: file.name, size: file.size, status: 'queued', loaded: 0, file: file };

            if (config.ext.indexOf(extOf(file.name)) === -1) {
                entry.status = 'failed';
                entry.error = 'File type not accepted';
            } else if (file.size > maxBytes) {
                entry.status = 'failed';
                entry.error = 'Too large · max 10MB';
            } else if (file.size === 0) {
                entry.status = 'failed';
                entry.error = 'This file is empty';
            } else if (config.multi && store[field].filter(e => e.status !== 'failed').length >= config.max) {
                entry.status = 'failed';
                entry.error = 'Up to ' + config.max + ' files here';
            }

            store[field].push(entry);
            if (entry.status === 'queued') queue.push({ field, entry });
        });

        render(field);
        renderProgress();
        pump();
    }

    function pump() {
        while (active < PARALLEL && queue.length) {
            const job = queue.shift();
            if (job.entry.status !== 'queued') continue;
            active++;
            upload(job.field, job.entry).finally(function () {
                active--;
                pump();
                renderProgress();
            });
        }
    }

    async function upload(field, entry) {
        entry.status = 'uploading';
        render(field);

        try {
            const presign = await api(root.dataset.presignUrl, 'POST', {
                field: field, name: entry.name, size: entry.size, type: entry.file.type || '',
            });
            if (!presign.ok) throw new Error(await errorOf(presign, 'Upload failed. Try again.'));
            const target = await presign.json();

            const data = new FormData();
            Object.entries(target.fields).forEach(([k, v]) => data.append(k, v));
            data.append('file', entry.file);

            await new Promise(function (resolve, reject) {
                const xhr = new XMLHttpRequest();
                entry.xhr = xhr;
                xhr.open('POST', target.url);
                xhr.upload.onprogress = function (e) {
                    entry.loaded = e.loaded;
                    render(field);
                };
                xhr.onload = () => xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error('Upload failed. Try again.'));
                xhr.onerror = () => reject(new Error('Network error. Try again.'));
                xhr.onabort = () => reject(new Error('aborted'));
                xhr.send(data);
            });

            const saved = await api(root.dataset.filesUrl, 'POST', { field: field, key: target.key, name: entry.name });
            if (!saved.ok) throw new Error(await errorOf(saved, 'Upload failed. Try again.'));
            const body = await saved.json();

            // Cancelled while it was being recorded: take it off the application again
            if (entry.status === 'removed') {
                const undo = await api(root.dataset.filesUrl + '/' + body.file.id, 'DELETE');
                if (undo.ok) progress = (await undo.json()).progress;
                return;
            }

            entry.id = body.file.id;
            entry.sizeLabel = body.file.size;
            entry.status = 'done';
            entry.file = null;
            progress = body.progress;

            // Single-file sections keep only the newest file (the server removed the older one)
            if (!fields[field].multi) {
                store[field] = store[field].filter(e => e === entry || e.status !== 'done');
            }
        } catch (err) {
            if (entry.status === 'removed') return;
            entry.status = 'failed';
            entry.error = err.message === 'aborted' ? 'Cancelled' : err.message;
        } finally {
            entry.xhr = null;
            render(field);
        }
    }

    async function removeEntry(field, entry) {
        if (entry.status === 'uploading' || entry.status === 'queued') {
            entry.status = 'removed';
            if (entry.xhr) entry.xhr.abort();
        } else if (entry.status === 'done') {
            const res = await api(root.dataset.filesUrl + '/' + entry.id, 'DELETE');
            if (!res.ok) {
                showError(await errorOf(res, 'That file could not be removed. Try again.'));
                return;
            }
            progress = (await res.json()).progress;
        }

        store[field] = store[field].filter(e => e !== entry);
        render(field);
        renderProgress();
    }

    // ---------- Inputs ----------

    root.querySelectorAll('[data-input]').forEach(function (input) {
        const field = input.dataset.input;
        const zone = input.closest('.upload');

        input.addEventListener('change', function () {
            addFiles(field, Array.from(input.files));
            input.value = '';
        });

        ['dragenter', 'dragover'].forEach(type => zone.addEventListener(type, function (e) {
            e.preventDefault();
            zone.classList.add('is-dragover');
        }));
        ['dragleave', 'drop'].forEach(type => zone.addEventListener(type, () => zone.classList.remove('is-dragover')));
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            addFiles(field, Array.from(e.dataTransfer.files));
        });
    });

    root.querySelectorAll('[data-new]').forEach(function (button) {
        button.addEventListener('click', async function () {
            if (button.getAttribute('aria-pressed') === 'true') return;
            const res = await api(root.dataset.newLocationUrl, 'POST', { new_location: button.dataset.new === '1' });
            if (!res.ok) {
                showError(await errorOf(res, 'That could not be saved. Try again.'));
                return;
            }
            progress = (await res.json()).progress;
            renderProgress();
        });
    });

    document.getElementById('submitDocs').addEventListener('click', async function () {
        const button = this;
        submitting = true;
        button.classList.add('loading');
        renderProgress();
        showError('');

        try {
            const res = await api(root.dataset.submitUrl, 'POST');
            if (!res.ok) throw new Error(await errorOf(res, 'The application could not be submitted. Try again.'));
            window.location.replace((await res.json()).redirect);
            return;
        } catch (err) {
            showError(err.message);
        }

        submitting = false;
        button.classList.remove('loading');
        renderProgress();
    });

    // "Finish later" while files are still uploading would lose them
    root.querySelector('[data-later-form]').addEventListener('submit', function (e) {
        if (busy() && !window.confirm('Some files are still uploading. Leave now and lose them?')) e.preventDefault();
    });

    window.addEventListener('beforeunload', function (e) {
        if (busy()) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    Object.keys(store).forEach(render);
    renderProgress();
})();
