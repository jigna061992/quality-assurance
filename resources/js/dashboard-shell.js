/** Sidebar (collapsible from tablet width, drawer on phones) and the header menus. */
const root = document.documentElement;
const wideScreen = window.matchMedia('(width >= 48rem)');

function rememberSidebar(state) {
    root.dataset.sidebar = state;

    try {
        localStorage.setItem('sidebar', state);
    } catch {
        // Storage can be blocked; the sidebar then resets on the next page.
    }
}

export function initDashboardShell(sidebar) {
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const page = document.querySelector('[data-page]');

    const syncToggle = () => {
        const isOpen = wideScreen.matches ? root.dataset.sidebar !== 'collapsed' : root.dataset.drawer === 'open';
        toggle.setAttribute('aria-expanded', String(isOpen));
    };

    const setDrawer = (isOpen) => {
        if (isOpen === (root.dataset.drawer === 'open')) {
            return;
        }

        root.dataset.drawer = isOpen ? 'open' : 'closed';
        page.inert = isOpen;
        syncToggle();
        (isOpen ? sidebar.querySelector('[data-drawer-close]') : toggle).focus();
    };

    const setCollapsed = (isCollapsed) => {
        rememberSidebar(isCollapsed ? 'collapsed' : 'expanded');
        syncToggle();
    };

    toggle.addEventListener('click', () => {
        if (wideScreen.matches) {
            setCollapsed(root.dataset.sidebar !== 'collapsed');
        } else {
            setDrawer(true);
        }
    });

    document.querySelectorAll('[data-drawer-close]').forEach((element) => element.addEventListener('click', () => setDrawer(false)));

    // A collapsed sidebar has no room for submenus: its icons open the sidebar at that section.
    sidebar.querySelectorAll('[data-nav-section] > summary').forEach((summary) => summary.addEventListener('click', (event) => {
        if (wideScreen.matches && root.dataset.sidebar === 'collapsed') {
            event.preventDefault();
            summary.parentElement.open = true;
            setCollapsed(false);
        }
    }));

    const menus = document.querySelectorAll('[data-menu]');

    document.addEventListener('click', (event) => menus.forEach((menu) => {
        if (!menu.contains(event.target)) {
            menu.open = false;
        }
    }));

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        setDrawer(false);

        menus.forEach((menu) => {
            if (menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });

    wideScreen.addEventListener('change', () => {
        setDrawer(false);
        syncToggle();
    });

    syncToggle();
}
