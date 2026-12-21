/**
 * Desktop collapsible sidebar, mobile slide-over rail, and mobile header search bar.
 */
const desktopSidebarMedia = window.matchMedia('(min-width: 1024px)');

window.desktopSidebarMedia = desktopSidebarMedia;

window.toggleSystemSidebar = function () {
    const slot = document.getElementById('system-sidebar-slot');
    if (!slot) return;
    slot.classList.add('sidebar-is-collapsed');
};

window.toggleMobileSidebarVisibility = function (forceHidden) {
    const slot = document.getElementById('system-sidebar-slot');
    if (!slot) return;
    const isHidden =
        typeof forceHidden === 'boolean'
            ? forceHidden
            : !slot.classList.contains('mobile-sidebar-hidden');
    slot.classList.toggle('mobile-sidebar-hidden', isHidden);
    if (!isHidden) {
        const rail = document.getElementById('mobile-nav-peek-rail');
        if (rail) rail.innerHTML = '';
    }
    if (isHidden) {
        const popover = document.getElementById('header-alerts-popover');
        if (popover) {
            popover.classList.add('hidden');
            popover.style.display = '';
            if (popover._origParent && popover.parentElement === document.body) {
                popover._origParent.appendChild(popover);
            }
        }
    }
    try {
        localStorage.setItem('uas_mobile_sidebar_hidden', isHidden ? 'true' : 'false');
    } catch {}
};

window.openMobileGlobalSearch = function () {
    const header = document.getElementById('mobile-top-header');
    const bar = document.getElementById('mobile-search-bar');
    const input = document.getElementById('mobile-global-search-input');
    const wrapper = document.getElementById('mobile-global-search-wrapper');
    if (!bar || !input) return;
    const ctx = typeof window.getMobileSearchContext === 'function'
        ? window.getMobileSearchContext()
        : { context: 'all', placeholder: 'ابحث بالاسم، الرقم الوظيفي، القرار، أو الوثيقة...' };
    input.placeholder = ctx.placeholder;
    if (wrapper && wrapper.dataset.activeContext !== ctx.context) {
        wrapper.dataset.activeContext = ctx.context;
        delete wrapper.dataset.searchedQuery;
        input.value = '';
    }
    if (header) {
        header.classList.remove('z-30');
        header.classList.add('z-[9965]');
    }
    bar.classList.remove('hidden');
    bar.classList.add('flex');
    setTimeout(() => {
        input.focus();
        input.select();
    }, 30);
};

window.closeMobileGlobalSearch = function () {
    const header = document.getElementById('mobile-top-header');
    const bar = document.getElementById('mobile-search-bar');
    if (bar) {
        bar.classList.add('hidden');
        bar.classList.remove('flex');
    }
    if (header) {
        header.classList.remove('z-[9965]');
        header.classList.add('z-30');
    }
    if (typeof window.closeGlobalSearch === 'function') {
        window.closeGlobalSearch();
    }
};

window.handleSidebarToggleClick = function () {
    if (!desktopSidebarMedia.matches) {
        window.toggleMobileSidebarVisibility(true);
    } else {
        window.toggleSystemSidebar();
    }
};

function syncSidebarStateForViewport() {
    try {
        const slot = document.getElementById('system-sidebar-slot');
        if (!slot) return;
        if (desktopSidebarMedia.matches) {
            slot.classList.remove('mobile-sidebar-hidden');
            window.closeMobileGlobalSearch();
            slot.classList.add('sidebar-is-collapsed');
        } else {
            slot.classList.remove('sidebar-is-collapsed');
            const isMobileHidden = localStorage.getItem('uas_mobile_sidebar_hidden') !== 'false';
            slot.classList.toggle('mobile-sidebar-hidden', isMobileHidden);
        }
    } catch {}
}

if (!window.__uasSidebarBound) {
    window.__uasSidebarBound = true;

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !desktopSidebarMedia.matches) {
            window.closeMobileGlobalSearch();
        }
    });

    if (desktopSidebarMedia.addEventListener) {
        desktopSidebarMedia.addEventListener('change', syncSidebarStateForViewport);
    } else if (desktopSidebarMedia.addListener) {
        desktopSidebarMedia.addListener(syncSidebarStateForViewport);
    }
}

syncSidebarStateForViewport();
