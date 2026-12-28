'use strict';

(() => {
    const sidebar = document.getElementById('workspaceSidebar');
    const toggle = document.getElementById('navToggle');
    if (!sidebar || !toggle) return;

    let hidden = false;
    try { hidden = localStorage.getItem('filebox-navigation-hidden') === 'true'; }
    catch { /* Navigation remains available when browser storage is disabled. */ }

    function render() {
        sidebar.hidden = hidden;
        toggle.setAttribute('aria-expanded', String(!hidden));
        toggle.setAttribute('aria-label', hidden ? 'Show navigation' : 'Hide navigation');
        toggle.title = hidden ? 'Show navigation' : 'Hide navigation';
    }

    toggle.addEventListener('click', () => {
        hidden = !hidden;
        render();
        try { localStorage.setItem('filebox-navigation-hidden', String(hidden)); }
        catch { /* The toggle still works for this page when storage is disabled. */ }
    });
    render();
    toggle.hidden = false;
})();
