'use strict';

(() => {
    const $ = (id) => document.getElementById(id);
    const basePath = document.querySelector('meta[name="app-base"]').content;
    const url = (path) => `${basePath}/${path}`;
    const PAGE = 200;
    const state = { drives: [], token: '', canAdd: false, files: [], total: 0, request: 0, renameId: null, removeId: null, previewIndex: -1, previewVersion: 0, scanning: false, media: null, lookup: null, matchFile: null, collections: [], collectionEdit: null, playingCollection: false, savePlayback: null };
    const progressWrites = new Map();
    const icons = { image: 'far fa-image', video: 'fas fa-film', audio: 'fas fa-music', other: 'far fa-file' };
    const kindNames = { image: 'Pictures', video: 'Videos', audio: 'Audio', other: 'Other files' };
    let toastTimer;
    let searchTimer;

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
        const unit = Math.min(4, Math.floor(Math.log(value) / Math.log(1024)));
        return `${(value / 1024 ** unit).toFixed(unit ? 1 : 0)} ${['B', 'KB', 'MB', 'GB', 'TB'][unit]}`;
    }
    function date(value) {
        const parsed = typeof value === 'number' ? new Date(value * 1000) : new Date(String(value).replace(' ', 'T'));
        return !value || Number.isNaN(parsed.getTime()) ? 'Unknown date' : parsed.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }
    function plural(count, word) {
        return `${count.toLocaleString()} ${word}${count === 1 ? '' : 's'}`;
    }
    function notify(message) {
        $('toast').textContent = message;
        $('toast').hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { $('toast').hidden = true; }, 6000);
    }
    function formBusy(dialogId, busy) {
        const dialog = $(dialogId);
        dialog.dataset.busy = String(busy);
        dialog.querySelectorAll('button, input').forEach((control) => { control.disabled = busy; });
    }
    function driveById(id) {
        return state.drives.find((drive) => drive.id === id);
    }
    async function request(method, path, values) {
        let response;
        try {
            response = await fetch(url(path), {
                method,
                cache: 'no-store',
                keepalive: path.endsWith('/state'),
                headers: method === 'GET' ? {} : { 'X-CSRF-Token': state.token, 'Content-Type': 'application/json' },
                body: method === 'GET' || method === 'DELETE' ? undefined : JSON.stringify(values || {})
            });
        } catch {
            throw new Error('Cannot reach the server. Check that Filebox is running and try again.');
        }
        let data;
        try { data = await response.json(); } catch { throw new Error(`The server returned an unreadable response (${response.status}). Check the server log.`); }
        if (!response.ok || !data.success) throw new Error(data.message || `Request failed (${response.status}).`);
        return data;
    }
    function actionButton(label, className, iconName, onClick, text) {
        const button = element('button', text ? `button secondary ${className || ''}` : `icon-button ${className || ''}`);
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.append(icon(iconName));
        if (text) button.append(document.createTextNode(` ${text}`));
        button.addEventListener('click', onClick);
        return button;
    }

    async function loadDrives() {
        $('driveList').setAttribute('aria-busy', 'true');
        $('drivesError').hidden = true;
        try {
            const data = await request('GET', 'api/drives');
            state.drives = data.drives;
            state.token = data.csrf_token;
            state.canAdd = data.can_add;
            $('openAddDrive').hidden = !state.canAdd;
            renderDrives();
            loadMediaStatus();
            return true;
        } catch (error) {
            $('drivesError').textContent = `${error.message} Use Check drives to try again.`;
            $('drivesError').hidden = false;
            return false;
        } finally {
            $('driveList').setAttribute('aria-busy', 'false');
        }
    }
    function renderDrives() {
        $('driveList').replaceChildren(...state.drives.map(driveCard));
        $('drivesEmpty').hidden = state.drives.length !== 0;
        $('drivesEmptyText').textContent = state.canAdd
            ? 'Plug in an external drive and choose Add a drive to save a list of its files.'
            : 'Drives can be added from the computer running Filebox.';
        const select = $('driveFilter');
        const selected = select.value;
        select.replaceChildren(new Option('All drives', ''), ...state.drives.map((drive) => new Option(drive.name, String(drive.id))));
        select.value = state.drives.some((drive) => String(drive.id) === selected) ? selected : '';
    }
    function driveCard(drive) {
        const card = element('article', `drive-card ${drive.connected ? 'connected' : 'offline'}`);
        const head = element('div', 'drive-head');
        const mark = element('span', 'drive-icon');
        mark.append(icon('fas fa-hdd'));
        const title = element('div', 'drive-title');
        title.append(element('h3', '', drive.name));
        const status = element('span', 'drive-status', drive.connected ? `Connected at ${drive.location}` : 'Not connected');
        status.title = drive.connected ? drive.location : `Plug in this drive to play its files${drive.folder ? ` (folder ${drive.folder})` : ''}.`;
        title.append(status);
        head.append(mark, title);
        const counts = element('p', 'drive-counts', `${plural(drive.videos, 'video')} / ${drive.audio.toLocaleString()} audio / ${plural(drive.images, 'picture')} / ${plural(drive.others, 'other file')}`);
        const meta = element('p', 'drive-meta', `${bytes(drive.total_size)} / Scanned ${date(drive.scanned_at)}${drive.folder ? ` / Folder: ${drive.folder}` : ''}`);
        const actions = element('div', 'drive-actions');
        actions.append(actionButton(`Browse ${drive.name}`, '', 'fas fa-folder-open', () => {
            $('driveFilter').value = String(drive.id);
            resetFiles();
            $('libraryTitle').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 'Browse'));
        const rescan = actionButton(drive.connected ? `Rescan ${drive.name}` : `Connect ${drive.name} to rescan it`, 'rescan-button', 'fas fa-sync-alt', () => rescanDrive(drive, card), 'Rescan');
        rescan.disabled = !drive.connected || state.scanning;
        actions.append(rescan,
            actionButton(`Rename ${drive.name}`, 'push-right', 'fas fa-pen', () => openRename(drive)),
            actionButton(`Remove ${drive.name} from catalog`, 'delete-button', 'far fa-trash-alt', () => openRemove(drive)));
        const progress = element('p', 'drive-progress');
        progress.hidden = true;
        card.append(head, counts, meta, progress, actions);
        return card;
    }
    function setScanning(scanning) {
        state.scanning = scanning;
        document.querySelectorAll('.rescan-button').forEach((button) => {
            button.disabled = scanning || button.closest('.drive-card').classList.contains('offline');
        });
        $('openAddDrive').disabled = scanning;
    }
    async function rescanDrive(drive, card) {
        if (state.scanning) return;
        setScanning(true);
        const progress = card.querySelector('.drive-progress');
        progress.hidden = false;
        progress.textContent = 'Scanning... large drives can take several minutes. You can keep browsing.';
        try {
            const result = await request('POST', `api/drives/${drive.id}/scan`);
            notify(`${drive.name}: ${result.message}`);
        } catch (error) {
            notify(`${drive.name}: ${error.message}`);
        } finally {
            setScanning(false);
            await loadDrives();
            try { await loadCollections(); } catch (error) { notify(`Could not refresh collections: ${error.message}`); }
            await loadFilterOptions();
            resetFiles();
        }
    }

    function filters(offset) {
        const params = new URLSearchParams({ q: $('search').value.trim(), sort: $('sort').value, offset: String(offset), limit: String(PAGE) });
        if ($('driveFilter').value) params.set('drive', $('driveFilter').value);
        if ($('kindFilter').value) params.set('kind', $('kindFilter').value);
        for (const [id, key] of [['collectionFilter', 'collection'], ['genreFilter', 'genre'], ['yearFilter', 'year'], ['ratingFilter', 'rating']]) {
            if ($(id).value) params.set(key, $(id).value);
        }
        if ($('favoriteFilter').checked) params.set('favorite', '1');
        return params;
    }
    async function loadFiles(append) {
        const requestId = ++state.request;
        const offset = append ? state.files.length : 0;
        let loaded = false;
        $('filesGrid').setAttribute('aria-busy', 'true');
        $('libraryError').hidden = true;
        $('loadMore').disabled = true;
        $('playCollection').disabled = true;
        try {
            const data = await request('GET', `api/drive-files?${filters(offset)}`);
            if (requestId !== state.request) return;
            state.files = append ? state.files.concat(data.files) : data.files;
            state.total = data.total;
            loaded = true;
            renderFiles(append ? data.files : null);
        } catch (error) {
            if (requestId !== state.request) return;
            $('libraryError').textContent = `${error.message} Change a filter or use Check drives to try again.`;
            $('libraryError').hidden = false;
            $('resultCount').textContent = 'List unavailable';
        } finally {
            if (requestId === state.request) {
                $('filesGrid').setAttribute('aria-busy', 'false');
                $('loadMore').disabled = false;
                $('playCollection').disabled = !loaded;
            }
        }
    }
    function resetFiles() {
        clearTimeout(searchTimer);
        loadFiles(false);
    }
    function renderFiles(added) {
        const drive = driveById(Number($('driveFilter').value));
        const kind = $('kindFilter').value;
        const collection = state.collections.find((item) => String(item.id) === $('collectionFilter').value);
        $('libraryTitle').textContent = `${collection ? collection.name : drive ? drive.name : 'All drives'}${kind ? ` / ${kindNames[kind]}` : ''}`;
        $('resultCount').textContent = state.total > state.files.length
            ? `Showing ${state.files.length.toLocaleString()} of ${state.total.toLocaleString()}`
            : plural(state.total, 'file');
        const start = added ? state.files.length - added.length : 0;
        const cards = (added || state.files).map((file, index) => card(file, start + index));
        if (added) $('filesGrid').append(...cards);
        else $('filesGrid').replaceChildren(...cards);
        $('loadMore').hidden = state.files.length >= state.total;
        $('emptyState').hidden = state.files.length !== 0;
        const filtered = Boolean($('search').value.trim() || $('kindFilter').value || $('driveFilter').value || $('collectionFilter').value || $('favoriteFilter').checked || $('genreFilter').value || $('yearFilter').value || $('ratingFilter').value);
        $('emptyTitle').textContent = state.drives.length ? 'No matching files' : 'Nothing here yet';
        $('emptyText').textContent = !state.drives.length ? 'Add a drive to see its files here.'
            : filtered ? 'Try a different search, drive, or type.' : 'Your drives have no files yet. Rescan after adding some.';
    }
    function whereIs(file) {
        const drive = driveById(file.drive_id);
        return `${drive ? drive.name : 'Drive'}${file.folder ? ` / ${file.folder}` : ''}`;
    }
    function card(file, index) {
        const article = element('article', `file-card${file.available ? '' : ' unavailable'}`);
        const visual = element('button', `file-visual ${file.kind}`);
        visual.type = 'button';
        visual.setAttribute('aria-label', `Open ${file.name}`);
        visual.addEventListener('click', () => { state.playingCollection = Boolean($('collectionFilter').value); preview(index); });
        const poster = file.media && file.media.poster_url;
        if (poster || (file.kind === 'image' && file.available)) {
            const image = element('img');
            if (poster) visual.classList.add('has-poster');
            image.src = poster || file.url;
            image.alt = '';
            image.loading = 'lazy';
            image.decoding = 'async';
            image.addEventListener('error', () => {
                visual.classList.remove('has-poster');
                visual.replaceChildren(icon(icons[file.kind]), element('span', 'type-badge', poster ? 'NO POSTER' : 'NO PREVIEW'));
            }, { once: true });
            visual.append(image);
        } else {
            visual.append(icon(icons[file.kind]));
        }
        const extension = file.name.includes('.') ? file.name.split('.').pop().slice(0, 12).toUpperCase() : 'FILE';
        visual.append(element('span', 'type-badge', file.available ? extension : `${extension} / OFFLINE`));
        const info = element('div', 'file-info');
        const heading = mediaTitle(file);
        const title = element('button', 'file-name', heading || file.name);
        title.type = 'button';
        title.title = file.name;
        title.addEventListener('click', () => { state.playingCollection = Boolean($('collectionFilter').value); preview(index); });
        const details = element('div', 'file-details');
        details.append(element('span', '', bytes(file.file_size)), element('span', '', '/'), element('span', '', date(file.modified_at)));
        info.append(title);
        if (heading) {
            const subtitle = element('span', 'file-subtitle', file.name);
            subtitle.title = file.name;
            info.append(subtitle);
        }
        info.append(details);
        if (file.kind === 'video' && file.progress > 0) {
            const seconds = Math.floor(file.progress);
            const time = seconds >= 3600
                ? `${Math.floor(seconds / 3600)}:${String(Math.floor(seconds / 60) % 60).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`
                : `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
            info.append(element('span', 'file-subtitle', `Resume at ${time}`));
        }
        const bottom = element('div', 'file-bottom');
        const where = element('span', '', whereIs(file));
        where.title = whereIs(file);
        bottom.append(where);
        const actions = element('div');
        const favorite = actionButton(file.favorite ? 'Remove from favorites' : 'Add to favorites', file.favorite ? 'favorite-active' : '', file.favorite ? 'fas fa-star' : 'far fa-star', () => toggleFavorite(file));
        actions.append(favorite);
        if ($('collectionFilter').value) {
            actions.append(actionButton('Move earlier in collection', '', 'fas fa-arrow-up', () => changeCollectionFile(file, 'up')),
                actionButton('Move later in collection', '', 'fas fa-arrow-down', () => changeCollectionFile(file, 'down')),
                actionButton('Remove from collection', '', 'fas fa-times', () => changeCollectionFile(file, 'remove')));
        }
        if (file.available) {
            const download = element('a', 'icon-button');
            download.href = file.download_url;
            download.download = '';
            download.title = 'Download';
            download.setAttribute('aria-label', `Download ${file.name}`);
            download.append(icon('fas fa-download'));
            actions.append(download);
        } else {
            const offline = element('span', 'offline-icon');
            offline.title = 'Drive not connected';
            offline.append(icon('fas fa-unlink'));
            actions.append(offline);
        }
        bottom.append(actions);
        const reveal = element('div', 'card-reveal');
        const extra = element('div', 'card-extra');
        const overview = file.media && (file.media.episode_overview || file.media.overview);
        if (overview) extra.append(element('p', 'card-description', overview));
        info.querySelectorAll('.file-subtitle, .file-details').forEach((item) => extra.append(item.cloneNode(true)));
        reveal.append(extra, bottom);
        article.append(visual, info, reveal);
        return article;
    }

    function fallback(file, title, message, canDownload) {
        const box = element('div', 'preview-fallback');
        box.append(icon(icons[file.kind]), element('h3', '', title), element('p', '', message));
        if (canDownload) {
            const link = element('a', 'button primary', 'Download file');
            link.href = file.download_url;
            link.download = '';
            box.append(link);
        }
        $('previewBody').replaceChildren(box);
    }
    function preview(index) {
        const file = state.files[index];
        if (!file) return;
        if (state.savePlayback) state.savePlayback();
        state.savePlayback = null;
        state.previewIndex = index;
        const version = ++state.previewVersion;
        const current = () => state.previewVersion === version && $('previewDialog').open;
        $('previewTitle').textContent = file.name;
        $('previewMeta').textContent = `${bytes(file.file_size)} / ${date(file.modified_at)} / ${whereIs(file)}`;
        $('previewDownload').hidden = !file.available;
        if (file.available) $('previewDownload').href = file.download_url;
        $('previewPosition').textContent = `${(index + 1).toLocaleString()} of ${state.total.toLocaleString()}`;
        $('previousFile').disabled = index === 0;
        $('nextFile').disabled = index >= state.files.length - 1 && state.files.length >= state.total;
        $('previewBody').replaceChildren();
        $('previewFavorite').textContent = file.favorite ? 'Remove from favorites' : 'Add to favorites';
        $('previewFavorite').setAttribute('aria-pressed', String(file.favorite));
        $('addToCollection').disabled = file.kind === 'other';
        $('addCollectionFile').disabled = file.kind === 'other';
        renderDetails(file);
        if (!$('previewDialog').open) $('previewDialog').showModal();
        if (!file.available) {
            const drive = driveById(file.drive_id);
            fallback(file, 'Drive not connected', `Plug in "${drive ? drive.name : 'this drive'}", then choose Check drives to play or view this file.`, false);
            return;
        }
        if (file.kind === 'other') {
            fallback(file, 'No preview for this file type', 'Filebox plays videos and audio and shows pictures. Download this file to open it in another app.', true);
        } else if (file.kind === 'image') {
            const image = element('img');
            image.alt = file.name;
            image.src = file.url;
            image.addEventListener('error', () => { if (current()) fallback(file, 'Preview unavailable', 'Your browser cannot display this picture format (for example RAW or HEIC), or the file was moved. Download it to open it in a photo app.', true); });
            $('previewBody').append(image);
        } else {
            const media = element(file.kind);
            media.controls = true;
            media.autoplay = false;
            media.preload = 'metadata';
            media.src = file.url;
            if (file.kind === 'video') {
                let completed = false;
                let lastSaved = 0;
                const save = () => {
                    if (completed || media.readyState === 0 || !Number.isFinite(media.currentTime)) return;
                    file.progress = media.currentTime;
                    saveProgress(file.id, media.currentTime);
                };
                state.savePlayback = save;
                media.addEventListener('loadedmetadata', () => {
                    if (file.progress > 0 && Number.isFinite(media.duration) && file.progress < media.duration - 1) {
                        media.currentTime = file.progress;
                    }
                }, { once: true });
                media.addEventListener('timeupdate', () => {
                    if (Date.now() - lastSaved >= 5000 && media.currentTime > 0) {
                        lastSaved = Date.now();
                        save();
                    }
                });
                media.addEventListener('pause', save);
                media.addEventListener('seeked', save);
                media.addEventListener('ended', () => {
                    completed = true;
                    file.progress = 0;
                    saveProgress(file.id, 0);
                });
            }
            media.addEventListener('ended', () => { if (state.playingCollection && current()) advanceCollection(); });
            media.addEventListener('error', () => { if (current()) fallback(file, 'Cannot play here', 'Your browser cannot play this format or codec (common for MKV, AVI, WMV, and WMA), or the file was moved. Download it to play it in a media player such as VLC.', true); });
            $('previewBody').append(media);
        }
    }
    async function stepPreview(direction) {
        const target = state.previewIndex + direction;
        if (target >= state.files.length && state.files.length < state.total) await loadFiles(true);
        if (state.playingCollection && direction === 1) await advanceCollection();
        else preview(target);
    }

    async function advanceCollection() {
        let next = state.previewIndex + 1;
        const version = state.previewVersion;
        while (true) {
            if (!state.playingCollection || state.previewVersion !== version) return;
            if (next >= state.files.length && state.files.length < state.total) {
                const previousLength = state.files.length;
                await loadFiles(true);
                if (!state.playingCollection || state.previewVersion !== version) return;
                if (state.files.length === previousLength) {
                    state.playingCollection = false;
                    return;
                }
            }
            if (next >= state.files.length) {
                state.playingCollection = false;
                notify('End of collection.');
                return;
            }
            if (state.files[next].available) {
                preview(next);
                return;
            }
            next++;
        }
    }

    function saveProgress(id, progress) {
        let write = progressWrites.get(id);
        if (!write) {
            write = { pending: null, running: false };
            progressWrites.set(id, write);
        }
        write.pending = Math.min(604800, Math.max(0, progress));
        if (write.running) return;
        const flush = async () => {
            write.running = true;
            while (write.pending !== null) {
                const value = write.pending;
                write.pending = null;
                try {
                    await request('PATCH', `api/drive-files/${id}/state`, { progress: value });
                } catch (error) {
                    notify(`Could not save playback progress: ${error.message}`);
                }
            }
            write.running = false;
            progressWrites.delete(id);
        };
        flush();
    }

    async function toggleFavorite(file) {
        try {
            await request('PATCH', `api/drive-files/${file.id}/state`, { favorite: !file.favorite });
            file.favorite = !file.favorite;
            renderFiles(null);
            if ($('previewDialog').open && state.files[state.previewIndex] === file) {
                $('previewFavorite').textContent = file.favorite ? 'Remove from favorites' : 'Add to favorites';
                $('previewFavorite').setAttribute('aria-pressed', String(file.favorite));
            }
            if ($('favoriteFilter').checked && !file.favorite && !$('previewDialog').open) resetFiles();
        } catch (error) { notify(error.message); }
    }

    async function loadCollections(selected = $('collectionFilter').value) {
        const data = await request('GET', 'api/collections');
        state.collections = data.collections;
        const options = state.collections.map((collection) => new Option(`${collection.name} (${collection.file_count})`, String(collection.id)));
        $('collectionFilter').replaceChildren(new Option('All collections', ''), ...options);
        $('collectionFilter').value = state.collections.some((collection) => String(collection.id) === selected) ? selected : '';
        $('addToCollection').replaceChildren(new Option('Choose a collection', ''), ...state.collections.map((collection) => new Option(collection.name, String(collection.id))));
        collectionControls();
    }

    async function loadFilterOptions() {
        try {
            const data = await request('GET', 'api/drive-filters');
            for (const [id, values, label] of [['genreFilter', data.genres, 'All genres'], ['yearFilter', data.years, 'All years']]) {
                const selected = $(id).value;
                $(id).replaceChildren(new Option(label, ''), ...values.map((value) => new Option(String(value), String(value))));
                if (values.some((value) => String(value) === selected)) $(id).value = selected;
            }
            updateMovieFilterState();
        } catch (error) { notify(`Could not load movie filters: ${error.message}`); }
    }

    function updateMovieFilterState() {
        $('filterSummary').hidden = !['genreFilter', 'yearFilter', 'ratingFilter'].some((id) => $(id).value);
    }

    function collectionControls() {
        const selected = Boolean($('collectionFilter').value);
        for (const id of ['renameCollection', 'deleteCollection', 'playCollection']) $(id).hidden = !selected;
        $('sort').disabled = selected;
    }

    async function changeCollectionFile(file, action, collectionId = $('collectionFilter').value) {
        if (!collectionId) {
            notify('Choose a collection first.');
            return;
        }
        try {
            await request('POST', `api/collections/${collectionId}/files/${file.id}`, { action });
            await loadCollections($('collectionFilter').value);
            if (action === 'add') notify('Added to collection.');
            else resetFiles();
        } catch (error) { notify(error.message); }
    }

    function openCollection(edit) {
        const collection = state.collections.find((item) => String(item.id) === $('collectionFilter').value);
        state.collectionEdit = edit && collection ? collection.id : null;
        $('collectionTitle').textContent = state.collectionEdit ? 'Rename collection' : 'New collection';
        $('collectionName').value = state.collectionEdit ? collection.name : '';
        $('collectionStatus').textContent = '';
        $('collectionDialog').showModal();
        $('collectionName').select();
    }

    $('newCollection').addEventListener('click', () => openCollection(false));
    $('renameCollection').addEventListener('click', () => openCollection(true));
    $('collectionForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('collectionDialog', true);
        try {
            const editing = state.collectionEdit;
            const result = await request(editing ? 'PATCH' : 'POST', editing ? `api/collections/${editing}` : 'api/collections', { name: $('collectionName').value });
            $('collectionDialog').close();
            try { await loadCollections(String(editing || result.id)); }
            catch (error) { notify(`Collection saved, but the list could not be refreshed: ${error.message}`); }
            resetFiles();
        } catch (error) { $('collectionStatus').textContent = error.message; }
        finally { formBusy('collectionDialog', false); }
    });
    $('deleteCollection').addEventListener('click', () => {
        const collection = state.collections.find((item) => String(item.id) === $('collectionFilter').value);
        if (!collection) return;
        $('deleteCollectionText').textContent = `${collection.name} (${plural(collection.file_count, 'file')})`;
        $('deleteCollectionStatus').textContent = '';
        $('deleteCollectionDialog').showModal();
    });
    $('deleteCollectionForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('deleteCollectionDialog', true);
        try {
            await request('DELETE', `api/collections/${$('collectionFilter').value}`);
            $('deleteCollectionDialog').close();
            try { await loadCollections(''); }
            catch (error) { notify(`Collection deleted, but the list could not be refreshed: ${error.message}`); }
            resetFiles();
        } catch (error) { $('deleteCollectionStatus').textContent = error.message; }
        finally { formBusy('deleteCollectionDialog', false); }
    });
    $('playCollection').addEventListener('click', () => {
        state.playingCollection = true;
        state.previewIndex = -1;
        advanceCollection();
    });
    $('previewFavorite').addEventListener('click', () => {
        const file = state.files[state.previewIndex];
        if (file) toggleFavorite(file);
    });
    $('addCollectionFile').addEventListener('click', () => {
        const file = state.files[state.previewIndex];
        if (file) changeCollectionFile(file, 'add', $('addToCollection').value);
    });

    function episodeCode(media) {
        if (media.season === null || media.episode === null) return '';
        return `S${String(media.season).padStart(2, '0')}E${String(media.episode).padStart(2, '0')}`;
    }
    function mediaTitle(file) {
        const media = file.media;
        if (!media || !media.title) return '';
        if (media.type === 'tv') return [media.title, episodeCode(media), media.episode_title].filter(Boolean).join(' / ');
        return media.year ? `${media.title} (${media.year})` : media.title;
    }
    function renderDetails(file) {
        const box = $('previewDetails');
        const media = file.media;
        const canFix = Boolean(state.media && state.media.configured);
        box.replaceChildren();
        box.hidden = file.kind !== 'video' || (!media && !canFix);
        if (box.hidden) return;
        const text = element('div', 'media-text');
        const links = element('div', 'media-links');
        if (media && media.title) {
            if (media.poster_url) {
                const poster = element('img', 'media-poster');
                poster.src = media.poster_url;
                poster.alt = `Poster for ${media.title}`;
                poster.addEventListener('error', () => poster.remove(), { once: true });
                box.append(poster);
            }
            text.append(element('h3', '', media.year ? `${media.title} (${media.year})` : media.title));
            const facts = [media.type === 'tv' ? 'TV show' : 'Movie', media.genres.join(', '), media.runtime ? `${media.runtime} min` : '',
                media.rating ? `${media.rating.toFixed(1)} / 10 on TMDB` : ''].filter(Boolean);
            text.append(element('p', 'media-facts', facts.join(' / ')));
            if (media.type === 'tv' && media.season !== null) {
                text.append(element('p', 'media-episode', [episodeCode(media) || `Season ${media.season}`, media.episode_title].filter(Boolean).join(': ')));
            }
            const overview = (media.type === 'tv' && media.episode_overview) || media.overview;
            text.append(element('p', 'media-overview', overview || 'No description available.'));
            const tmdb = element('a', 'button secondary');
            tmdb.href = media.tmdb_url;
            tmdb.target = '_blank';
            tmdb.rel = 'noopener noreferrer';
            tmdb.append(icon('fas fa-external-link-alt'), document.createTextNode(' View on TMDB'));
            links.append(tmdb);
        } else {
            const messages = {
                ignored: 'Marked as not a movie or TV show.',
                skipped: 'This looks like a sample or trailer, so no details were looked up.',
                none: 'No match was found on TMDB for this file name.'
            };
            text.append(element('p', 'muted', media ? messages[media.status] || messages.none : 'Movie details have not been looked up for this video yet.'));
        }
        if (canFix) links.append(actionButton(`Choose the movie or show for ${file.name}`, '', media && media.title ? 'fas fa-pen' : 'fas fa-search', () => openMatch(file), media && media.title ? 'Fix match' : 'Find details'));
        if (links.childElementCount) text.append(links);
        box.append(text);
    }

    function banner(message) {
        $('mediaBannerText').textContent = message;
        $('mediaBanner').hidden = false;
    }
    async function loadMediaStatus() {
        try {
            state.media = await request('GET', 'api/media/status');
        } catch {
            state.media = null;
        }
        renderMediaStatus();
    }
    function renderMediaStatus() {
        const media = state.media;
        const button = $('lookupMedia');
        button.hidden = !media;
        if (!media) return;
        let label = 'Movie info';
        button.disabled = Boolean(state.lookup);
        button.title = '';
        if (!media.configured) {
            button.title = 'Set up a free TMDB key to show posters and descriptions';
        } else if (media.pending) {
            label = `Find movie info (${media.pending.toLocaleString()})`;
            button.title = 'Look up posters, descriptions, and genres for videos that have none yet';
        } else if (media.unmatched) {
            label = `Retry unmatched (${media.unmatched.toLocaleString()})`;
            button.title = 'Search again for videos that found no match, for example after renaming them';
        } else {
            label = 'Movie info up to date';
            button.disabled = true;
        }
        $('lookupMediaLabel').textContent = label;
    }
    async function runLookup() {
        const media = state.media;
        if (!media || state.lookup) return;
        if (!media.configured) {
            banner('To show posters and descriptions, add a free TMDB API key to config/local.php (see the README), then reload this page.');
            return;
        }
        const retry = !media.pending && media.unmatched > 0;
        const total = media.pending + (retry ? media.unmatched : 0);
        const run = { stop: false };
        state.lookup = run;
        renderMediaStatus();
        $('stopLookup').hidden = false;
        $('stopLookup').disabled = false;
        let after = 0;
        let done = 0;
        let matched = 0;
        let failure = null;
        try {
            while (!run.stop) {
                banner(`Looking up movie and TV details... ${done.toLocaleString()} of ${total.toLocaleString()} done, ${matched.toLocaleString()} matched. You can keep browsing.`);
                const result = await request('POST', 'api/media/lookup', { after, retry });
                done += result.processed;
                matched += result.matched;
                after = result.last_id;
                if (!result.processed || !result.remaining) break;
            }
        } catch (error) {
            failure = error;
        }
        state.lookup = null;
        $('stopLookup').hidden = true;
        banner(failure ? `Lookup stopped: ${failure.message}`
            : `${run.stop ? 'Stopped' : 'Finished'}: ${matched.toLocaleString()} of ${plural(done, 'video')} matched.${done > matched ? ' To fix one, open it and choose Find details.' : ''}`);
        await loadMediaStatus();
        await loadFilterOptions();
        resetFiles();
    }

    function guessTitle(file) {
        const base = file.name.replace(/\.[^.]+$/, '').replace(/[._]+/g, ' ').trim();
        const episode = base.match(/^(.*?)[\s-]*\bS(\d{1,2})\s?E(\d{1,3})/i);
        if (episode) return { type: 'tv', title: episode[1].trim(), year: '', season: Number(episode[2]), episode: Number(episode[3]) };
        const dated = base.match(/^(.+?)[\s([-]*((?:19|20)\d{2})\b/);
        return dated ? { type: 'movie', title: dated[1].trim(), year: dated[2] } : { type: 'movie', title: base, year: '' };
    }
    function toggleTvFields() {
        const tv = $('matchType').value === 'tv';
        document.querySelectorAll('#matchDialog .tv-only').forEach((field) => { field.hidden = !tv; });
    }
    function openMatch(file) {
        state.matchFile = file;
        const media = file.media && file.media.title ? file.media : null;
        const guess = guessTitle(file);
        $('matchFile').textContent = file.folder ? `${file.folder}\\${file.name}` : file.name;
        $('matchType').value = media ? media.type : guess.type;
        $('matchQuery').value = media ? media.title : guess.title || file.name;
        $('matchYear').value = media && media.type === 'movie' ? media.year || '' : media ? '' : guess.year;
        $('matchSeason').value = media && media.season !== null ? media.season : guess.season ?? '';
        $('matchEpisode').value = media && media.episode !== null ? media.episode : guess.episode ?? '';
        $('matchStatus').textContent = '';
        $('matchStatus').classList.remove('working');
        $('matchResults').replaceChildren();
        toggleTvFields();
        $('matchDialog').showModal();
        $('matchQuery').select();
    }
    async function saveMatch(values) {
        const file = state.matchFile;
        formBusy('matchDialog', true);
        $('matchStatus').classList.add('working');
        $('matchStatus').textContent = 'Saving and downloading the poster...';
        try {
            const result = await request('POST', `api/drive-files/${file.id}/media`, values);
            $('matchDialog').close();
            notify(result.message);
            const reopen = $('previewDialog').open;
            await loadFiles(false);
            loadMediaStatus();
            loadFilterOptions();
            const index = state.files.findIndex((item) => item.id === file.id);
            if (reopen && index >= 0) preview(index);
            else if (reopen) $('previewDialog').close();
        } catch (error) {
            $('matchStatus').classList.remove('working');
            $('matchStatus').textContent = error.message;
        } finally {
            formBusy('matchDialog', false);
        }
    }
    function resultButton(result, type) {
        const button = element('button', 'match-result');
        button.type = 'button';
        button.append(element('strong', '', result.year ? `${result.title} (${result.year})` : result.title),
            element('span', '', result.overview || 'No description.'));
        button.addEventListener('click', () => {
            const number = (id) => ($(id).value === '' ? null : Number($(id).value));
            saveMatch(type === 'tv'
                ? { type, tmdb_id: result.id, season: number('matchSeason'), episode: number('matchEpisode') }
                : { type, tmdb_id: result.id });
        });
        return button;
    }
    $('matchForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        const type = $('matchType').value;
        const params = new URLSearchParams({ type, q: $('matchQuery').value.trim() });
        if ($('matchYear').value) params.set('year', $('matchYear').value);
        formBusy('matchDialog', true);
        $('matchStatus').classList.add('working');
        $('matchStatus').textContent = 'Searching TMDB...';
        $('matchResults').replaceChildren();
        try {
            const data = await request('GET', `api/media/search?${params}`);
            $('matchStatus').textContent = data.results.length ? 'Choose the right title:' : 'Nothing found. Try a shorter title, remove the year, or switch between Movie and TV show.';
            $('matchResults').replaceChildren(...data.results.map((result) => resultButton(result, type)));
        } catch (error) {
            $('matchStatus').classList.remove('working');
            $('matchStatus').textContent = error.message;
        } finally {
            formBusy('matchDialog', false);
        }
    });
    $('matchIgnore').addEventListener('click', () => saveMatch({ ignore: true }));
    $('matchType').addEventListener('change', toggleTvFields);
    $('lookupMedia').addEventListener('click', runLookup);
    $('stopLookup').addEventListener('click', () => {
        if (!state.lookup) return;
        state.lookup.stop = true;
        $('stopLookup').disabled = true;
        banner('Stopping after the current batch...');
    });

    async function openAddDrive() {
        if (state.scanning) return;
        $('drivePath').value = '';
        $('driveName').value = '';
        $('addDriveStatus').textContent = '';
        $('volumeList').replaceChildren(element('p', 'muted', 'Looking for connected drives...'));
        $('addDriveDialog').showModal();
        $('drivePath').focus();
        try {
            const data = await request('GET', 'api/volumes');
            const buttons = data.volumes.map((volume) => {
                const button = element('button', 'volume-option');
                button.type = 'button';
                button.append(icon('fas fa-hdd'), element('strong', '', volume.root), element('span', '', volume.label || 'No label'));
                if (volume.drive_id) button.append(element('small', '', 'Already added - scanning again refreshes it'));
                button.addEventListener('click', () => {
                    $('drivePath').value = volume.root;
                    $('volumeList').querySelectorAll('.volume-option').forEach((option) => option.classList.toggle('selected', option === button));
                });
                return button;
            });
            $('volumeList').replaceChildren(...(buttons.length ? buttons : [element('p', 'muted', 'No other drives were detected. Type a drive letter or folder path below.')]));
        } catch (error) {
            $('volumeList').replaceChildren(element('p', 'muted', `${error.message} You can still type a path below.`));
        }
    }
    $('addDriveForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('addDriveDialog', true);
        setScanning(true);
        $('addDriveStatus').classList.add('working');
        $('addDriveStatus').textContent = 'Scanning... large drives can take several minutes. Keep this page open.';
        try {
            const result = await request('POST', 'api/drives', { path: $('drivePath').value, name: $('driveName').value });
            $('addDriveDialog').close();
            notify(result.message);
            await loadDrives();
            $('driveFilter').value = String(result.drive_id);
            resetFiles();
        } catch (error) {
            $('addDriveStatus').textContent = error.message;
        } finally {
            $('addDriveStatus').classList.remove('working');
            formBusy('addDriveDialog', false);
            setScanning(false);
        }
    });

    function openRename(drive) {
        state.renameId = drive.id;
        $('renameInput').value = drive.name;
        $('renameStatus').textContent = '';
        $('renameDialog').showModal();
        $('renameInput').select();
    }
    $('renameForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('renameDialog', true);
        try {
            await request('PATCH', `api/drives/${state.renameId}`, { name: $('renameInput').value });
            $('renameDialog').close();
            notify('Drive renamed.');
            await loadDrives();
            renderFiles(null);
        } catch (error) { $('renameStatus').textContent = error.message; }
        finally { formBusy('renameDialog', false); }
    });
    function openRemove(drive) {
        state.removeId = drive.id;
        $('removeDescription').textContent = `${drive.name} (${plural(drive.file_count, 'saved file')})`;
        $('removeStatus').textContent = '';
        $('removeDialog').showModal();
    }
    $('removeForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        formBusy('removeDialog', true);
        try {
            const result = await request('DELETE', `api/drives/${state.removeId}`);
            $('removeDialog').close();
            notify(result.message);
            await loadDrives();
            try { await loadCollections(); } catch (error) { notify(`Could not refresh collections: ${error.message}`); }
            await loadFilterOptions();
            resetFiles();
        } catch (error) { $('removeStatus').textContent = error.message; }
        finally { formBusy('removeDialog', false); }
    });

    document.querySelectorAll('[data-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
    document.querySelectorAll('dialog').forEach((dialog) => dialog.addEventListener('cancel', (event) => {
        if (dialog.dataset.busy === 'true') event.preventDefault();
    }));
    $('previewDialog').addEventListener('close', () => {
        if (state.savePlayback) state.savePlayback();
        state.savePlayback = null;
        state.playingCollection = false;
        state.previewVersion++;
        $('previewBody').replaceChildren();
        if ($('favoriteFilter').checked) resetFiles();
        else renderFiles(null);
    });
    window.addEventListener('pagehide', () => { if (state.savePlayback) state.savePlayback(); });
    $('previewDialog').addEventListener('keydown', (event) => {
        if (['VIDEO', 'AUDIO'].includes(event.target.tagName)) return;
        if (event.key === 'ArrowLeft') stepPreview(-1);
        if (event.key === 'ArrowRight') stepPreview(1);
    });
    $('previousFile').addEventListener('click', () => stepPreview(-1));
    $('nextFile').addEventListener('click', () => stepPreview(1));
    $('openAddDrive').addEventListener('click', openAddDrive);
    $('refreshDrives').addEventListener('click', async () => { await loadDrives(); await loadFilterOptions(); resetFiles(); });
    $('loadMore').addEventListener('click', () => loadFiles(true));
    $('search').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => loadFiles(false), 250); });
    ['driveFilter', 'kindFilter', 'sort', 'genreFilter', 'yearFilter', 'ratingFilter', 'favoriteFilter'].forEach((id) => $(id).addEventListener('change', () => { state.playingCollection = false; updateMovieFilterState(); resetFiles(); }));
    $('clearMovieFilters').addEventListener('click', () => {
        ['genreFilter', 'yearFilter', 'ratingFilter'].forEach((id) => { $(id).value = ''; });
        updateMovieFilterState();
        resetFiles();
    });
    $('collectionFilter').addEventListener('change', () => { state.playingCollection = false; collectionControls(); resetFiles(); });
    function setView(list) {
        $('filesGrid').classList.toggle('list-mode', list);
        $('listView').classList.toggle('selected', list);
        $('gridView').classList.toggle('selected', !list);
        $('listView').setAttribute('aria-pressed', String(list));
        $('gridView').setAttribute('aria-pressed', String(!list));
        try { localStorage.setItem('filebox-drive-view', list ? 'list' : 'grid'); }
        catch { /* View selection still works when browser storage is disabled. */ }
    }
    $('gridView').addEventListener('click', () => setView(false));
    $('listView').addEventListener('click', () => setView(true));
    try { setView(localStorage.getItem('filebox-drive-view') === 'list'); }
    catch { /* Browser storage is optional. */ }
    loadDrives().then(async (loaded) => {
        if (!loaded) return;
        try { await loadCollections(); } catch (error) { notify(`Could not load collections: ${error.message}`); }
        await loadFilterOptions();
        loadFiles(false);
    });
})();
