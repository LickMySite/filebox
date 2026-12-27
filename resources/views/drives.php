<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'top.php'; ?>
<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'nav.php'; ?>
<main id="main" class="main">
    <header class="topbar">
        <span class="breadcrumb">Workspace <span>/</span> <strong>External drives</strong></span>
        <span class="topbar-caption"><i class="fas fa-hdd" aria-hidden="true"></i> Files stay on your drives</span>
    </header>
    <div class="page-content">
        <section class="page-heading">
            <div><div class="eyebrow">YOUR COLLECTION, ANYWHERE</div><h1>External drives</h1><p>A saved list of the files on your drives. Plug a drive in to play its videos and music and see its pictures.</p></div>
            <div class="heading-actions">
                <button id="refreshDrives" class="button secondary"><i class="fas fa-sync-alt" aria-hidden="true"></i> Check drives</button>
                <button id="lookupMedia" class="button secondary" hidden><i class="fas fa-ticket-alt" aria-hidden="true"></i> <span id="lookupMediaLabel">Find movie info</span></button>
                <button id="openAddDrive" class="button primary" hidden><i class="fas fa-plus" aria-hidden="true"></i> Add a drive</button>
            </div>
        </section>
        <div id="drivesError" class="error-banner" role="alert" hidden></div>
        <div id="mediaBanner" class="media-banner" role="status" hidden><span id="mediaBannerText"></span><button id="stopLookup" class="button secondary" type="button" hidden>Stop</button></div>
        <section id="driveList" class="drive-list" aria-label="Your drives" aria-busy="true"></section>
        <div id="drivesEmpty" class="empty-state drive-empty" hidden><i class="fas fa-hdd" aria-hidden="true"></i><h3>No drives yet</h3><p id="drivesEmptyText">Plug in an external drive and choose Add a drive to save a list of its files.</p></div>
        <section class="library" aria-labelledby="libraryTitle">
            <div class="library-heading"><div><h2 id="libraryTitle">All drive files</h2><span id="resultCount">Loading...</span></div></div>
            <div class="toolbar">
                <label class="search"><i class="fas fa-search" aria-hidden="true"></i><input id="search" type="search" placeholder="Search names, folders, titles, genres..." aria-label="Search drive files"></label>
                <div class="toolbar-end">
                    <label class="sort-label">Drive <select id="driveFilter" aria-label="Filter by drive"><option value="">All drives</option></select></label>
                    <label class="sort-label">Type <select id="kindFilter" aria-label="Filter by type"><option value="">All files</option><option value="video">Videos</option><option value="audio">Audio</option><option value="image">Pictures</option><option value="other">Other files</option></select></label>
                    <label class="sort-label">Sort by <select id="sort" aria-label="Sort files"><option value="name">Name A-Z</option><option value="path">Folder</option><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="size">Largest first</option></select></label>
                    <div class="view-toggle" aria-label="View style"><button id="gridView" class="icon-button selected" aria-label="Grid view" aria-pressed="true"><i class="fas fa-th-large" aria-hidden="true"></i></button><button id="listView" class="icon-button" aria-label="List view" aria-pressed="false"><i class="fas fa-list" aria-hidden="true"></i></button></div>
                </div>
            </div>
            <div id="libraryError" class="error-banner" role="alert" hidden></div>
            <div id="filesGrid" class="file-grid" aria-live="polite" aria-busy="true"></div>
            <div class="load-more"><button id="loadMore" class="button secondary" hidden>Show more</button></div>
            <div id="emptyState" class="empty-state" hidden><i class="far fa-folder-open" aria-hidden="true"></i><h3 id="emptyTitle">Nothing here yet</h3><p id="emptyText">Add a drive to see its files here.</p></div>
        </section>
        <footer class="page-footer"><span>Your files never leave your drives. Movie and TV details and posters come from <a href="https://www.themoviedb.org/" target="_blank" rel="noopener noreferrer">TMDB</a>. This product uses the TMDB API but is not endorsed or certified by TMDB.</span><span>Filebox / External drives</span></footer>
    </div>
</main>

<dialog id="addDriveDialog" class="form-dialog" aria-labelledby="addDriveTitle">
    <form id="addDriveForm">
        <div class="dialog-heading"><div><span class="eyebrow">SAVE A LIST OF ITS FILES</span><h2 id="addDriveTitle">Add a drive</h2></div><button type="button" class="icon-button" data-close aria-label="Close"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <p class="muted">Filebox only reads the drive. Nothing is copied, moved, or changed.</p>
        <div id="volumeList" class="volume-list" aria-label="Connected drives"></div>
        <label class="field">Drive or folder<input id="drivePath" type="text" maxlength="1024" placeholder="E:\" required autocomplete="off" spellcheck="false"></label>
        <label class="field">Name <span class="muted">(optional)</span><input id="driveName" type="text" maxlength="100" placeholder="For example: Movies backup"></label>
        <div id="addDriveStatus" class="form-status" role="alert"></div>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Cancel</button><button id="addDriveSubmit" class="button primary" type="submit">Scan drive</button></div>
    </form>
</dialog>
<dialog id="renameDialog" class="form-dialog small-dialog" aria-labelledby="renameTitle">
    <form id="renameForm">
        <div class="dialog-heading"><h2 id="renameTitle">Rename drive</h2><button type="button" class="icon-button" data-close aria-label="Close"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <label class="field">Name<input id="renameInput" type="text" maxlength="100" required></label>
        <div id="renameStatus" class="form-status" role="alert"></div>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Cancel</button><button class="button primary" type="submit">Save</button></div>
    </form>
</dialog>
<dialog id="removeDialog" class="form-dialog small-dialog" aria-labelledby="removeTitle" aria-describedby="removeDescription">
    <form id="removeForm">
        <div class="dialog-heading"><h2 id="removeTitle">Remove this drive?</h2><button type="button" class="icon-button" data-close aria-label="Cancel"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <p id="removeDescription"></p><p class="muted">This deletes the saved list from Filebox. Nothing on the drive itself is changed. You can add the drive again later.</p>
        <div id="removeStatus" class="form-status" role="alert"></div>
        <div class="dialog-actions"><button type="button" class="button secondary" data-close>Keep drive</button><button class="button danger" type="submit">Remove from catalog</button></div>
    </form>
</dialog>
<dialog id="previewDialog" class="preview-dialog" aria-labelledby="previewTitle">
    <div class="preview-header"><div><h2 id="previewTitle"></h2><p id="previewMeta"></p></div><div><a id="previewDownload" class="button secondary" download><i class="fas fa-download" aria-hidden="true"></i> Download</a><button class="icon-button" data-close aria-label="Close preview"><i class="fas fa-times" aria-hidden="true"></i></button></div></div>
    <div id="previewBody" class="preview-body"></div>
    <section id="previewDetails" class="media-details" aria-label="Movie details" hidden></section>
    <div class="preview-footer"><span id="previewPosition"></span><div><button id="previousFile" class="button secondary" aria-label="Previous file"><i class="fas fa-arrow-left" aria-hidden="true"></i> Previous</button><button id="nextFile" class="button secondary" aria-label="Next file">Next <i class="fas fa-arrow-right" aria-hidden="true"></i></button></div></div>
</dialog>
<dialog id="matchDialog" class="form-dialog" aria-labelledby="matchTitle">
    <form id="matchForm">
        <div class="dialog-heading"><div><span class="eyebrow">MOVIE AND TV DETAILS</span><h2 id="matchTitle">Fix match</h2></div><button type="button" class="icon-button" data-close aria-label="Close"><i class="fas fa-times" aria-hidden="true"></i></button></div>
        <p id="matchFile" class="muted match-file"></p>
        <div class="match-fields">
            <label class="field">Type<select id="matchType"><option value="movie">Movie</option><option value="tv">TV show</option></select></label>
            <label class="field match-title">Title<input id="matchQuery" type="text" maxlength="200" required autocomplete="off"></label>
            <label class="field">Year <span class="muted">(optional)</span><input id="matchYear" type="number" min="1870" max="2200" inputmode="numeric"></label>
            <label class="field tv-only">Season<input id="matchSeason" type="number" min="0" max="9999" inputmode="numeric"></label>
            <label class="field tv-only">Episode<input id="matchEpisode" type="number" min="0" max="9999" inputmode="numeric"></label>
        </div>
        <div class="dialog-actions match-search"><button id="matchSearch" class="button primary" type="submit"><i class="fas fa-search" aria-hidden="true"></i> Search TMDB</button></div>
        <div id="matchStatus" class="form-status" role="alert"></div>
        <div id="matchResults" class="match-results" aria-label="Search results"></div>
        <div class="dialog-actions"><button id="matchIgnore" type="button" class="button secondary">Not a movie or show</button><button type="button" class="button secondary" data-close>Cancel</button></div>
    </form>
</dialog>
<?php require __DIR__ . DIRECTORY_SEPARATOR . 'layout' . DIRECTORY_SEPARATOR . 'end.php'; ?>
