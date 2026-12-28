<aside id="workspaceSidebar" class="sidebar">
    <a href="<?= $url() ?>" class="brand"><span class="brand-mark"><i class="fas fa-cube" aria-hidden="true"></i></span>filebox<span class="brand-dot">.</span></a>
    <div class="workspace-label">YOUR WORKSPACE</div>
    <nav aria-label="Library">
        <a href="<?= $url() ?>#all" data-filter="all" class="nav-link<?= $page === 'library' ? ' active' : '' ?>"><i class="fas fa-layer-group" aria-hidden="true"></i> All files<?php if ($page === 'library'): ?> <span id="navTotal">0</span><?php endif; ?></a>
        <a href="<?= $url() ?>#image" data-filter="image" class="nav-link"><i class="far fa-image" aria-hidden="true"></i> Images</a>
        <a href="<?= $url() ?>#video" data-filter="video" class="nav-link"><i class="fas fa-film" aria-hidden="true"></i> Videos</a>
        <a href="<?= $url() ?>#audio" data-filter="audio" class="nav-link"><i class="fas fa-music" aria-hidden="true"></i> Audio</a>
        <a href="<?= $url() ?>#document" data-filter="document" class="nav-link"><i class="far fa-file-alt" aria-hidden="true"></i> Documents</a>
        <a href="<?= $url() ?>#note" data-filter="note" class="nav-link"><i class="far fa-sticky-note" aria-hidden="true"></i> Notes</a>
        <a href="<?= $url('drives') ?>" class="nav-link<?= $page === 'drives' ? ' active' : '' ?>"<?= $page === 'drives' ? ' aria-current="page"' : '' ?>><i class="fas fa-hdd" aria-hidden="true"></i> External drives</a>
    </nav>
    <div class="sidebar-bottom">
        <div class="local-label"><span></span> Local workspace</div>
        <p>Your files, in one place.<br>No external preview services.</p>
    </div>
</aside>
