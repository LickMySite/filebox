<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'top.php'; ?>
<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'nav.php'; ?>
<main id="main" class="main">
    <header class="topbar">
        <div class="topbar-start"><button id="navToggle" class="nav-toggle" type="button" aria-controls="workspaceSidebar" aria-expanded="true" aria-label="Hide navigation" hidden><i class="fas fa-bars" aria-hidden="true"></i><span>Menu</span></button><span class="breadcrumb">Workspace <span>/</span> <strong>Library</strong></span></div>
        <span class="topbar-caption"><i class="fas fa-lock" aria-hidden="true"></i> Stored on your server</span>
    </header>
    <div class="page-content">
        <section class="page-heading">
            <div><div class="eyebrow">A LITTLE MORE ORGANIZED</div><h1>Your file library</h1><p>A home for everything you want to keep.</p></div>
            <div class="heading-actions">
                <button id="newNote" class="button secondary"><i class="fas fa-plus" aria-hidden="true"></i> New note</button>
                <button id="openUpload" class="button primary"><i class="fas fa-arrow-up" aria-hidden="true"></i> Upload files</button>
            </div>
        </section>
        <section class="stats" aria-label="Library summary">
            <div class="stat"><span class="stat-icon violet"><i class="far fa-folder" aria-hidden="true"></i></span><div><span>Total files</span><strong id="totalFiles">--</strong></div></div>
            <div class="stat"><span class="stat-icon peach"><i class="far fa-image" aria-hidden="true"></i></span><div><span>Images &amp; media</span><strong id="totalMedia">--</strong></div></div>
            <div class="stat"><span class="stat-icon green"><i class="far fa-sticky-note" aria-hidden="true"></i></span><div><span>Saved notes</span><strong id="totalNotes">--</strong></div></div>
            <div class="stat"><span class="stat-icon blue"><i class="fas fa-database" aria-hidden="true"></i></span><div><span>Storage used</span><strong id="totalStorage">--</strong></div></div>
        </section>
        <button id="quickDrop" class="quick-drop">
            <span class="drop-icon"><i class="fas fa-cloud-upload-alt" aria-hidden="true"></i></span>
            <span><strong>Make room for your next idea</strong><span>Drop files here, or click to browse. <span id="uploadLimit">Checking upload limit...</span></span></span>
            <span class="drop-plus" aria-hidden="true">+</span>
        </button>
        <section class="library" aria-labelledby="libraryTitle">
            <div class="library-heading"><div><h2 id="libraryTitle">All files</h2><span id="resultCount">Loading your library...</span></div><button id="refresh" class="icon-button" aria-label="Refresh library" title="Refresh"><i class="fas fa-sync-alt" aria-hidden="true"></i></button></div>
            <div class="toolbar">
                <label class="search"><i class="fas fa-search" aria-hidden="true"></i><input id="search" type="search" placeholder="Search files and notes..." aria-label="Search files and notes"></label>
                <div class="toolbar-end">
                    <label class="sort-label">Sort by <select id="sort" aria-label="Sort files"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="name">Name A-Z</option><option value="size">Largest first</option></select></label>
                    <div class="view-toggle" aria-label="View style"><button id="gridView" class="icon-button selected" aria-label="Grid view" aria-pressed="true"><i class="fas fa-th-large" aria-hidden="true"></i></button><button id="listView" class="icon-button" aria-label="List view" aria-pressed="false"><i class="fas fa-list" aria-hidden="true"></i></button></div>
                </div>
            </div>
            <div id="libraryError" class="error-banner" role="alert" hidden></div>
            <div id="filesGrid" class="file-grid" aria-live="polite" aria-busy="true"></div>
            <div id="emptyState" class="empty-state" hidden><i class="far fa-folder-open" aria-hidden="true"></i><h3 id="emptyTitle">Your library is ready</h3><p id="emptyText">Upload your first file or save a note to get started.</p></div>
        </section>
        <footer class="page-footer"><span>A place for files. A little space for ideas.</span><span>Filebox / Local library</span></footer>
    </div>
</main>

<dialog id="uploadDialog" class="form-dialog" aria-labelledby="uploadTitle">
    <form id="uploadForm">
        <div class="dialog-heading"><div><span class="eyebrow">ADD TO YOUR LIBRARY</span><h2 id="uploadTitle">Upload files</h2></div><button type="button" class="icon-button" data-close aria-label="Close upload"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <label id="modalDrop" class="modal-drop"><i class="fas fa-cloud-upload-alt" aria-hidden="true"></i><strong>Choose files or drop them here</strong><span id="modalLimit"></span><input id="fileInput" type="file" multiple aria-label="Choose files"></label>
        <ul id="uploadQueue" class="upload-queue"></ul>
        <label class="field">Notes <span class="muted">(optional, added to every file)</span><textarea id="uploadNotes" rows="3" placeholder="What would you like to remember?"></textarea></label>
        <div id="uploadStatus" role="status" class="form-status"></div>
        <progress id="uploadProgress" max="100" value="0" hidden></progress>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Cancel</button><button id="uploadSubmit" class="button primary" type="submit">Upload files</button></div>
    </form>
</dialog>
<dialog id="editDialog" class="form-dialog" aria-labelledby="editTitle">
    <form id="editForm">
        <div class="dialog-heading"><h2 id="editTitle">New note</h2><button type="button" class="icon-button" data-close aria-label="Close editor"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <label id="nameField" class="field" hidden>Filename<input id="editName" type="text" maxlength="255"></label>
        <label class="field">Notes<textarea id="editNotes" rows="8" placeholder="Write something worth keeping..."></textarea></label>
        <div id="editStatus" class="form-status" role="alert"></div>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Cancel</button><button id="editSubmit" type="submit" class="button primary">Save note</button></div>
    </form>
</dialog>
<dialog id="previewDialog" class="preview-dialog" aria-labelledby="previewTitle">
    <div class="preview-header"><div><h2 id="previewTitle"></h2><p id="previewMeta"></p></div><div><a id="previewDownload" class="button secondary" download><i class="fas fa-download" aria-hidden="true"></i> Download</a><button class="icon-button" data-close aria-label="Close preview"><i class="fas fa-times" aria-hidden="true"></i></button></div></div>
    <div id="previewBody" class="preview-body"></div>
    <div id="previewNotes" class="preview-notes" hidden></div>
    <div class="preview-footer"><span id="previewPosition"></span><div><button id="previousFile" class="button secondary" aria-label="Previous file"><i class="fas fa-arrow-left" aria-hidden="true"></i> Previous</button><button id="nextFile" class="button secondary" aria-label="Next file">Next <i class="fas fa-arrow-right" aria-hidden="true"></i></button></div></div>
</dialog>
<dialog id="deleteDialog" class="form-dialog small-dialog" aria-labelledby="deleteTitle" aria-describedby="deleteDescription">
    <form id="deleteForm">
        <div class="dialog-heading"><h2 id="deleteTitle">Delete this item?</h2><button type="button" class="icon-button" data-close aria-label="Cancel deletion"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <p id="deleteDescription"></p><p class="muted">This permanently removes the item and its stored file. This cannot be undone.</p>
        <div id="deleteStatus" class="form-status" role="alert"></div>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Keep item</button><button id="deleteSubmit" class="button danger" type="submit">Delete item</button></div>
    </form>
</dialog>
<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'end.php'; ?>
