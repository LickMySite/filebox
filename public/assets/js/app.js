'use strict';

(() => {
    const $ = (id) => document.getElementById(id);
    const basePath = document.querySelector('meta[name="app-base"]').content;
    const url = (path) => `${basePath}/${path}`;
    const state = { files: [], visible: [], filter: 'all', token: '', limit: 0, queue: [], uploading: false, editId: null, deleteId: null, previewId: null, previewVersion: 0 };
    const titles = { all: 'All files', image: 'Images', video: 'Videos', audio: 'Audio', document: 'Documents', note: 'Notes' };
    const icons = { image: 'far fa-image', video: 'fas fa-film', audio: 'fas fa-music', pdf: 'far fa-file-pdf', text: 'far fa-file-alt', other: 'far fa-file', note: 'far fa-sticky-note' };
    let toastTimer;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }
    function icon(name) {
        const node = element('i', name);
        node.setAttribute('aria-hidden', 'true');
        return node;
    }
    function bytes(value) {
        if (!value) return '0 B';
        const unit = Math.min(3, Math.floor(Math.log(value) / Math.log(1024)));
        return `${(value / 1024 ** unit).toFixed(unit ? 1 : 0)} ${['B', 'KB', 'MB', 'GB'][unit]}`;
    }
    function name(file) {
        return file.original_filename || (file.notes || '').split(/\r?\n/)[0].slice(0, 80) || 'Untitled note';
    }
    function date(value) {
        const parsed = new Date(value.replace(' ', 'T'));
        return Number.isNaN(parsed.getTime()) ? 'Unknown date' : parsed.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }
    function notify(message) {
        $('toast').textContent = message;
        $('toast').hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { $('toast').hidden = true; }, 4500);
    }
    function formBusy(dialogId, busy) {
        const dialog = $(dialogId);
        dialog.dataset.busy = String(busy);
        dialog.querySelectorAll('button, input, textarea').forEach((control) => { control.disabled = busy; });
    }
    async function api(action, values = {}) {
        const routes = {
            add_note: ['POST', 'api/notes'],
            update_note: ['PATCH', `api/items/${values.id}`],
            update_item: ['PATCH', `api/items/${values.id}`],
            delete: ['DELETE', `api/items/${values.id}`]
        };
        const [method, path] = routes[action];
        let response;
        try {
            response = await fetch(url(path), {
                method,
                headers: { 'X-CSRF-Token': state.token, 'Content-Type': 'application/json' },
                body: method === 'DELETE' ? undefined : JSON.stringify(values)
            });
        } catch {
            throw new Error('Cannot reach the server. Check your connection and try again.');
        }
        let data;
        try { data = await response.json(); } catch { throw new Error(`The server returned an unreadable response (${response.status}). Check the server log.`); }
        if (!response.ok || !data.success) throw new Error(data.message || `Request failed (${response.status}).`);
        return data;
    }
    async function load() {
        $('filesGrid').setAttribute('aria-busy', 'true');
        $('libraryError').hidden = true;
        try {
            const response = await fetch(url('api/items'), { cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Unable to load your library.');
            state.files = data.files;
            state.token = data.csrf_token;
            state.limit = data.upload_limit;
            $('uploadLimit').textContent = `Up to ${bytes(state.limit)} per file.`;
            $('modalLimit').textContent = `Multiple files supported. Up to ${bytes(state.limit)} per file.`;
            const files = state.files.filter((file) => file.kind !== 'note');
            $('totalFiles').textContent = files.length;
            $('navTotal').textContent = state.files.length;
            $('totalMedia').textContent = files.filter((file) => ['image', 'video', 'audio'].includes(file.kind)).length;
            $('totalNotes').textContent = state.files.length - files.length;
            $('totalStorage').textContent = bytes(files.reduce((sum, file) => sum + file.file_size, 0));
            render();
            return true;
        } catch (error) {
            $('libraryError').textContent = `${error.message} Use Refresh to try again.`;
            $('libraryError').hidden = false;
            $('resultCount').textContent = 'Library unavailable';
            return false;
        } finally {
            $('filesGrid').setAttribute('aria-busy', 'false');
        }
    }
    function actionButton(label, className, iconName, onClick) {
        const button = element('button', `icon-button ${className || ''}`);
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.append(icon(iconName));
        button.addEventListener('click', onClick);
        return button;
    }
    function render() {
        const query = $('search').value.trim().toLocaleLowerCase();
        state.visible = state.files.filter((file) => {
            const matchesKind = state.filter === 'all' || file.kind === state.filter || (state.filter === 'document' && ['pdf', 'text', 'other'].includes(file.kind));
            return matchesKind && `${name(file)} ${file.notes || ''}`.toLocaleLowerCase().includes(query);
        });
        state.visible.sort((a, b) => {
            switch ($('sort').value) {
                case 'name': return name(a).localeCompare(name(b), undefined, { numeric: true });
                case 'size': return b.file_size - a.file_size || b.id - a.id;
                case 'oldest': return a.created_at.localeCompare(b.created_at) || a.id - b.id;
                default: return b.created_at.localeCompare(a.created_at) || b.id - a.id;
            }
        });
        $('libraryTitle').textContent = titles[state.filter];
        $('resultCount').textContent = `${state.visible.length} item${state.visible.length === 1 ? '' : 's'}`;
        document.querySelectorAll('[data-filter]').forEach((link) => {
            const active = link.dataset.filter === state.filter;
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        $('filesGrid').replaceChildren(...state.visible.map(card));
        $('emptyState').hidden = state.visible.length !== 0;
        const filtered = Boolean(query) || state.filter !== 'all';
        $('emptyTitle').textContent = filtered ? 'Nothing here yet' : 'Your library is ready';
        $('emptyText').textContent = filtered ? 'Try a different search or category, or add something new.' : 'Upload your first file or save a note to get started.';
    }
    function card(file) {
        const article = element('article', 'file-card');
        const visual = element('button', `file-visual ${file.kind}`);
        visual.type = 'button';
        visual.setAttribute('aria-label', `Preview ${name(file)}`);
        visual.addEventListener('click', () => preview(file.id));
        if (file.kind === 'image') {
            const image = element('img');
            image.src = file.url;
            image.alt = '';
            image.loading = 'lazy';
            image.addEventListener('error', () => {
                visual.replaceChildren(icon(icons.image), element('span', 'type-badge', 'PREVIEW UNAVAILABLE'));
            }, { once: true });
            visual.append(image);
        } else if (file.kind === 'note') {
            visual.append(element('span', 'note-excerpt', file.notes));
        } else {
            visual.append(icon(icons[file.kind] || icons.other));
        }
        const extension = file.kind === 'note' ? 'NOTE' : file.original_filename.split('.').pop().slice(0, 12).toUpperCase();
        visual.append(element('span', 'type-badge', file.original_filename.includes('.') || file.kind === 'note' ? extension : 'FILE'));
        const info = element('div', 'file-info');
        const title = element('button', 'file-name', name(file));
        title.type = 'button';
        title.title = name(file);
        title.addEventListener('click', () => preview(file.id));
        const details = element('div', 'file-details');
        details.append(element('span', '', file.kind === 'note' ? 'Note' : bytes(file.file_size)), element('span', '', '/'), element('span', '', date(file.created_at)));
        info.append(title, details);
        const bottom = element('div', 'file-bottom');
        bottom.append(element('span', '', file.notes && file.kind !== 'note' ? 'Note attached' : file.kind === 'note' ? 'Just a little idea' : 'In your library'));
        const actions = element('div');
        if (file.url) {
            const download = element('a', 'icon-button');
            download.href = file.download_url;
            download.download = '';
            download.title = 'Download';
            download.setAttribute('aria-label', `Download ${name(file)}`);
            download.append(icon('fas fa-download'));
            actions.append(download);
        }
        actions.append(actionButton(`Edit ${name(file)}`, '', 'fas fa-pen', () => edit(file)));
        actions.append(actionButton(`Delete ${name(file)}`, 'delete-button', 'far fa-trash-alt', () => confirmDelete(file)));
        bottom.append(actions);
        article.append(visual, info, bottom);
        return article;
    }
    function edit(file = null) {
        state.editId = file ? file.id : null;
        const isFile = file && file.kind !== 'note';
        $('editTitle').textContent = file ? (isFile ? 'Edit file' : 'Edit note') : 'New note';
        $('nameField').hidden = !isFile;
        $('editName').required = Boolean(isFile);
        $('editName').value = file ? file.original_filename : '';
        $('editNotes').value = file ? file.notes || '' : '';
        $('editNotes').required = !isFile;
        $('editStatus').textContent = '';
        $('editSubmit').textContent = file ? 'Save changes' : 'Save note';
        $('editDialog').showModal();
        (isFile ? $('editName') : $('editNotes')).focus();
    }
    function confirmDelete(file) {
        state.deleteId = file.id;
        $('deleteDescription').textContent = name(file);
        $('deleteStatus').textContent = '';
        $('deleteDialog').showModal();
    }
    function fallback(file, message) {
        const box = element('div', 'preview-fallback');
        box.append(icon(icons[file.kind] || icons.other), element('h3', '', 'Preview unavailable'), element('p', '', message));
        const link = element('a', 'button primary', 'Download file');
        link.href = file.download_url;
        link.download = '';
        box.append(link);
        $('previewBody').replaceChildren(box);
    }
    async function preview(id) {
        const file = state.visible.find((entry) => entry.id === id);
        if (!file) return;
        state.previewId = id;
        const version = ++state.previewVersion;
        const current = () => state.previewVersion === version && $('previewDialog').open;
        $('previewTitle').textContent = name(file);
        $('previewMeta').textContent = `${file.kind === 'note' ? 'Note' : bytes(file.file_size)} / ${date(file.created_at)}${file.file_type ? ` / ${file.file_type}` : ''}`;
        $('previewDownload').hidden = !file.url;
        if (file.url) $('previewDownload').href = file.download_url;
        $('previewNotes').textContent = file.notes || '';
        $('previewNotes').hidden = !file.notes || file.kind === 'note';
        const position = state.visible.findIndex((entry) => entry.id === id);
        $('previewPosition').textContent = `${position + 1} of ${state.visible.length}`;
        $('previousFile').disabled = position === 0;
        $('nextFile').disabled = position === state.visible.length - 1;
        $('previewBody').replaceChildren();
        if (!$('previewDialog').open) $('previewDialog').showModal();
        if (file.kind === 'note') {
            $('previewBody').append(element('pre', '', file.notes));
        } else if (file.kind === 'image') {
            const image = element('img');
            image.alt = file.original_filename;
            image.src = file.url;
            image.addEventListener('error', () => { if (current()) fallback(file, 'The image could not be loaded. The stored file may be missing or the format may not be supported.'); });
            $('previewBody').append(image);
        } else if (['video', 'audio'].includes(file.kind)) {
            const media = element(file.kind);
            media.controls = true;
            media.preload = 'metadata';
            media.src = file.url;
            media.addEventListener('error', () => { if (current()) fallback(file, 'Your browser cannot play this file or codec. Download it to open it in a compatible player.'); });
            $('previewBody').append(media);
        } else if (file.kind === 'pdf') {
            const frame = element('iframe');
            frame.title = `PDF preview: ${name(file)}`;
            frame.src = file.url;
            $('previewBody').append(frame);
            $('previewNotes').hidden = false;
            $('previewNotes').textContent = `If your browser does not display PDFs, use Download to open this file.${file.notes ? `\n\n${file.notes}` : ''}`;
        } else if (file.kind === 'text') {
            $('previewBody').append(element('p', 'muted', 'Loading text preview...'));
            try {
                const response = await fetch(file.url, { headers: file.file_size ? { Range: 'bytes=0-262143' } : {} });
                if (!response.ok) throw new Error(`The file could not be loaded (${response.status}).`);
                const text = await response.text();
                if (!current()) return;
                if (text.includes('\u0000')) {
                    fallback(file, 'This appears to be a binary file. Download it to view in a compatible application.');
                    return;
                }
                $('previewBody').replaceChildren(element('pre', '', text || '(Empty file)'));
                if (file.file_size > 262144) {
                    $('previewBody').append(element('p', 'muted', 'Showing the first 256 KB. Download to read the complete file.'));
                }
            } catch (error) {
                if (current()) fallback(file, error.message);
            }
        } else {
            fallback(file, 'This file type does not have a browser preview. Download it to open it with the right application. Office documents and archives are kept intact.');
        }
    }
    function stepPreview(direction) {
        const position = state.visible.findIndex((file) => file.id === state.previewId);
        const file = state.visible[position + direction];
        if (file) preview(file.id);
    }
    function showUpload(files = []) {
        if (state.uploading) return;
        if (!$('uploadDialog').open) {
            state.queue = [];
            $('uploadNotes').value = '';
            $('uploadStatus').textContent = '';
            $('uploadProgress').hidden = true;
            $('fileInput').value = '';
            $('uploadDialog').showModal();
        }
        addFiles(files);
    }
    function addFiles(files) {
        if (state.uploading) return;
        for (const file of files) {
            if (!state.queue.some((entry) => entry.file.name === file.name && entry.file.size === file.size && entry.file.lastModified === file.lastModified)) {
                state.queue.push({ file, status: '', done: false });
            }
        }
        renderQueue();
    }
    function renderQueue() {
        $('uploadQueue').replaceChildren(...state.queue.map((entry, index) => {
            const row = element('li');
            row.append(element('span', '', entry.file.name), element('small', '', bytes(entry.file.size)));
            if (entry.status) row.append(element('span', `queue-result ${entry.done ? '' : 'failed'}`, entry.status));
            if (!entry.done && !state.uploading) row.append(actionButton(`Remove ${entry.file.name}`, '', 'fas fa-times', () => { state.queue.splice(index, 1); renderQueue(); }));
            return row;
        }));
    }
    function uploadOne(entry, index, total) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url('api/files'));
            xhr.setRequestHeader('X-CSRF-Token', state.token);
            xhr.responseType = 'json';
            xhr.timeout = 600000;
            xhr.upload.addEventListener('progress', (event) => {
                if (event.lengthComputable) $('uploadProgress').value = ((index + event.loaded / event.total) / total) * 100;
            });
            xhr.addEventListener('load', () => {
                if (xhr.status >= 200 && xhr.status < 300 && xhr.response?.success) resolve();
                else reject(new Error(xhr.response?.message || `Upload failed (${xhr.status}). Check the server log.`));
            });
            xhr.addEventListener('error', () => reject(new Error('Connection lost. Refresh the library before retrying to check whether this file was saved.')));
            xhr.addEventListener('timeout', () => reject(new Error('Upload timed out. Refresh the library before retrying.')));
            const body = new FormData();
            body.set('file', entry.file);
            body.set('notes', $('uploadNotes').value);
            xhr.send(body);
        });
    }
    $('uploadForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.uploading) return;
        const pending = state.queue.filter((entry) => !entry.done);
        if (!pending.length) { $('uploadStatus').textContent = 'Choose at least one file.'; return; }
        if (!state.token) { $('uploadStatus').textContent = 'The library is not connected. Close this dialog and refresh the library.'; return; }
        state.uploading = true;
        $('uploadSubmit').disabled = true;
        $('fileInput').disabled = true;
        $('uploadNotes').disabled = true;
        $('uploadDialog').querySelectorAll('[data-close]').forEach((button) => { button.disabled = true; });
        $('uploadProgress').hidden = false;
        let completed = 0;
        for (const [index, entry] of pending.entries()) {
            $('uploadStatus').textContent = `Uploading ${index + 1} of ${pending.length}...`;
            try {
                if (entry.file.size > state.limit) throw new Error(`Exceeds the ${bytes(state.limit)} limit.`);
                await uploadOne(entry, index, pending.length);
                entry.done = true;
                entry.status = 'Uploaded';
                completed++;
            } catch (error) { entry.status = error.message; }
            renderQueue();
        }
        state.uploading = false;
        $('uploadSubmit').disabled = false;
        $('fileInput').disabled = false;
        $('uploadNotes').disabled = false;
        $('uploadDialog').querySelectorAll('[data-close]').forEach((button) => { button.disabled = false; });
        $('uploadProgress').value = 100;
        renderQueue();
        await load();
        if (completed === pending.length) {
            $('uploadDialog').close();
            notify(`${completed} file${completed === 1 ? '' : 's'} uploaded.`);
        } else {
            $('uploadStatus').textContent = `${completed} of ${pending.length} uploaded. Failed files are listed above; retry uploads only the remaining files.`;
        }
    });
    $('editForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('editDialog', true);
        $('editStatus').textContent = '';
        try {
            const file = state.files.find((entry) => entry.id === state.editId);
            await api(state.editId === null ? 'add_note' : file.kind === 'note' ? 'update_note' : 'update_item', { id: state.editId || '', new_name: $('editName').value, notes: $('editNotes').value });
            $('editDialog').close();
            notify('Saved to your library.');
            await load();
        } catch (error) { $('editStatus').textContent = error.message; }
        finally { formBusy('editDialog', false); }
    });
    $('deleteForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('deleteDialog', true);
        try {
            const result = await api('delete', { id: state.deleteId });
            $('deleteDialog').close();
            notify(result.message);
            await load();
        } catch (error) { $('deleteStatus').textContent = error.message; }
        finally { formBusy('deleteDialog', false); }
    });
    document.querySelectorAll('[data-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
    document.querySelectorAll('dialog').forEach((dialog) => dialog.addEventListener('cancel', (event) => {
        if (dialog.dataset.busy === 'true') event.preventDefault();
    }));
    $('uploadDialog').addEventListener('cancel', (event) => { if (state.uploading) event.preventDefault(); });
    $('previewDialog').addEventListener('close', () => { state.previewVersion++; $('previewBody').replaceChildren(); });
    $('previewDialog').addEventListener('keydown', (event) => {
        if (['VIDEO', 'AUDIO', 'IFRAME'].includes(event.target.tagName)) return;
        if (event.key === 'ArrowLeft') stepPreview(-1);
        if (event.key === 'ArrowRight') stepPreview(1);
    });
    $('previousFile').addEventListener('click', () => stepPreview(-1));
    $('nextFile').addEventListener('click', () => stepPreview(1));
    $('newNote').addEventListener('click', () => edit());
    $('openUpload').addEventListener('click', () => showUpload());
    $('quickDrop').addEventListener('click', () => { showUpload(); $('fileInput').click(); });
    $('fileInput').addEventListener('change', (event) => { addFiles(event.target.files); event.target.value = ''; });
    ['quickDrop', 'modalDrop'].forEach((id) => {
        const target = $(id);
        target.addEventListener('dragover', (event) => { event.preventDefault(); target.classList.add('drag-over'); });
        target.addEventListener('dragleave', () => target.classList.remove('drag-over'));
        target.addEventListener('drop', (event) => {
            event.preventDefault();
            target.classList.remove('drag-over');
            showUpload(event.dataTransfer.files);
        });
    });
    document.addEventListener('dragover', (event) => { if (event.dataTransfer.types.includes('Files')) event.preventDefault(); });
    document.addEventListener('drop', (event) => { if (event.dataTransfer.types.includes('Files')) event.preventDefault(); });
    $('search').addEventListener('input', render);
    $('sort').addEventListener('change', render);
    $('refresh').addEventListener('click', load);
    function setView(list) {
        $('filesGrid').classList.toggle('list-mode', list);
        $('listView').classList.toggle('selected', list);
        $('gridView').classList.toggle('selected', !list);
        $('listView').setAttribute('aria-pressed', String(list));
        $('gridView').setAttribute('aria-pressed', String(!list));
        try { localStorage.setItem('filebox-view', list ? 'list' : 'grid'); }
        catch { /* View selection still works when browser storage is disabled. */ }
    }
    $('gridView').addEventListener('click', () => setView(false));
    $('listView').addEventListener('click', () => setView(true));
    try { setView(localStorage.getItem('filebox-view') === 'list'); }
    catch { /* Browser storage is optional. */ }
    function route() {
        const hash = location.hash.slice(1);
        state.filter = Object.hasOwn(titles, hash) ? hash : 'all';
        render();
        if (hash === 'upload') showUpload();
        if (hash === 'new-note') edit();
    }
    window.addEventListener('hashchange', route);
    load().then(route);
})();
