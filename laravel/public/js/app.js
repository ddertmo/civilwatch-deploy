// ============================================================
// CIVILWATCH Admin Dashboard — App Shell
// Handles: Sidebar, Navbar, Notifications Panel, Dark Mode
// ============================================================

// ── HTML escaping ─────────────────────────────────────────────
// Same rules as Utils.esc (public/js/utils.js), kept local so the shell
// never depends on script order. Names, titles and notification text come
// from the API/localStorage and must never be inserted as raw HTML.
function appEsc(value) {
    return String(value ?? '').replace(/[&<>"'`]/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '`': '&#96;',
    }[c]));
}

// ── API Helper ────────────────────────────────────────────────
const Api = {
    token() {
        return localStorage.getItem('cw_token');
    },

    headers(extra = {}) {
        return {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            ...(this.token() ? {
                'Authorization': `Bearer ${this.token()}`
            } : {}),
            ...extra,
        };
    },

    async get(url, params = {}) {
        const qs = Object.keys(params).length ? '?' + new URLSearchParams(params).toString() : '';
        const res = await fetch(url + qs, {
            method: 'GET',
            headers: this.headers()
        });
        return this._handle(res);
    },

    async post(url, body = {}) {
        const res = await fetch(url, {
            method: 'POST',
            headers: this.headers(),
            body: JSON.stringify(body),
        });
        return this._handle(res);
    },

    async put(url, body = {}) {
        const res = await fetch(url, {
            method: 'PUT',
            headers: this.headers(),
            body: JSON.stringify(body),
        });
        return this._handle(res);
    },

    async delete(url) {
        const res = await fetch(url, {
            method: 'DELETE',
            headers: this.headers()
        });
        return this._handle(res);
    },

    async _handle(res) {
        if (res.status === 401) {
            localStorage.removeItem('cw_token');
            const depth = window.location.pathname.includes('/offices/') ? '../../' : '';
            window.location.href = depth + 'index.html';
            return null;
        }
        // Laravel validation (422), authorization (403) and not-found (404)
        // errors come back as {message, errors} without a `success` key.
        // Mark every non-2xx response as a failure so callers checking
        // `json.success` never mistake an error for success.
        let json;
        try {
            json = await res.json();
        } catch (e) {
            json = { message: `Request failed (HTTP ${res.status}).` };
        }
        if (!res.ok && json && typeof json === 'object' && json.success !== false) {
            json = { ...json, success: false, message: json.message || `Request failed (HTTP ${res.status}).` };
        }
        return json;
    },

    // ── Action helper ─────────────────────────────────────────
    // Use for any user-triggered mutation (validate, assign, status
    // update, delete) that needs loading → success/error feedback.
    //
    // Example:
    //   await Api.action('POST', '/api/admin/citizen-reports/5/validate', {}, {
    //     loading: 'Validating report...',
    //     success: 'Report validated and published.',
    //     errorTitle: 'Validation failed',
    //   });
    //
    // Options:
    //   loading      {string}   loading modal message
    //   success      {string}   success modal message (falsy = toast only)
    //   successTitle {string}   success modal title   (default 'Done!')
    //   errorTitle   {string}   error modal title     (default 'Request Failed')
    //   onSuccess    {function} called after user dismisses success modal
    //   silent       {boolean}  suppress all modals (for background calls)
    // ─────────────────────────────────────────────────────────
    async action(method, url, body = {}, opts = {}) {
        const {
            loading = 'Processing...',
                success = null,
                successTitle = 'Done!',
                errorTitle = 'Request Failed',
                silent = false,
        } = opts;
        // Many pages pass `onAction` (CwModal's option name) instead of
        // `onSuccess`; accept both so their post-success refresh/redirect runs.
        const onSuccess = opts.onSuccess || opts.onAction || null;

        if (!silent) CwModal.loading(loading);

        try {
            let json;
            const m = method.toUpperCase();
            if (m === 'GET') json = await this.get(url, body);
            else if (m === 'POST') json = await this.post(url, body);
            else if (m === 'PUT') json = await this.put(url, body);
            else if (m === 'DELETE') json = await this.delete(url);
            else throw new Error(`Unknown method: ${method}`);

            if (!silent) CwModal.hide();

            // json === null means 401 redirect already happened
            if (json === null) return null;

            if (json.success === false) {
                const msg = json.message || 'An unexpected error occurred.';
                if (!silent) {
                    CwModal.error(errorTitle, msg);
                } else {
                    Utils.showToast(msg, 'error');
                }
                return null;
            }

            // Success
            if (!silent && success) {
                CwModal.success(successTitle, success, {
                    onAction: onSuccess
                });
            } else if (!silent && success === null && onSuccess) {
                // No modal requested — just fire the callback
                onSuccess();
            } else if (!silent && onSuccess) {
                onSuccess();
            }

            if (!silent && success) return json; // caller waits for modal dismiss
            return json;

        } catch (err) {
            if (!silent) {
                CwModal.hide();
                CwModal.error(
                    errorTitle,
                    'Could not reach the server. Check your connection and try again.'
                );
            }
            console.error('[Api.action]', method, url, err);
            return null;
        }
    },
};

// ── Auth Guard ────────────────────────────────────────────────
function requireAuth() {
    const token = localStorage.getItem('cw_token');
    const role = localStorage.getItem('cw_role');
    if (!token || !role) {
        const depth = window.location.pathname.includes('/offices/') ? '../../' : '';
        window.location.href = depth + 'index.html';
        return false;
    }
    return true;
}

// ── App Shell ─────────────────────────────────────────────────
const App = {
    sidebarCollapsed: false,

    init() {
        this.renderSidebar();
        this.renderNavbar();
        this.renderNotifPanel();
        this.bindEvents();
        this.setActiveNav();
        this.loadTheme();
        this.loadNotifications();
        this.startNotifPolling();
        this.initGlobalSearch();
        this.initIdleLogout();
        this.loadSettings();
    },

    // ── Role helpers ──────────────────────────────────────────
    getRole() {
        return localStorage.getItem('cw_role') || 'super_admin';
    },
    getName() {
        return localStorage.getItem('cw_name') || 'Super Administrator';
    },
    getTitle() {
        return localStorage.getItem('cw_title') ||
            ({ ceo: 'City Engineering Officer', cenro: 'CENRO Administrator' })[this.getRole()] || 'Super Admin';
    },
    getInitials() {
        return this.getName().split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
    },

    // ── Sidebar ───────────────────────────────────────────────
    renderSidebar() {
        const sidebar = document.getElementById('sidebar');
        if (!sidebar) return;

        const role = this.getRole();
        const depth = window.location.pathname.includes('/offices/') ? '../../' : '';

        // Logo
        let logoBrand = '';
        if (role === 'ceo') {
            logoBrand = `
        <div class="sidebar-logo">
          <div class="sidebar-logo-icon sidebar-logo-img-wrap">
            <img src="${depth}img/CEO.png" alt="CEO Logo" class="sidebar-logo-img" />
          </div>
          <div class="sidebar-logo-text">
            <div class="sidebar-logo-title" style="font-size:11px;line-height:1.3;">CITY ENGINEERING<br>OFFICE</div>
          </div>
        </div>`;
        } else if (role === 'cenro') {
            logoBrand = `
        <div class="sidebar-logo">
          <div class="sidebar-logo-icon sidebar-logo-img-wrap">
            <img src="${depth}img/CENRO.jpg" alt="CENRO Logo" class="sidebar-logo-img" />
          </div>
          <div class="sidebar-logo-text">
            <div class="sidebar-logo-title" style="font-size:11px;line-height:1.3;">CENRO</div>
            <div class="sidebar-logo-subtitle">Environmental Office</div>
          </div>
        </div>`;
        } else {
            logoBrand = `
        <div class="sidebar-logo">
          <div class="sidebar-logo-icon sidebar-logo-img-wrap">
            <img src="${depth}img/CVlogo.jpg" alt="CivilWatch Logo" class="sidebar-logo-img" />
          </div>
          <div class="sidebar-logo-text">
            <div class="sidebar-logo-title">${appEsc(this.systemName())}</div>
            <div class="sidebar-logo-subtitle">Digos City</div>
          </div>
        </div>`;
        }

        // Nav items
        let navItems = '';
        if (role === 'super_admin') {
            navItems = `
        <a class="nav-item" href="${depth}dashboard.html" data-page="dashboard">
          <span class="material-symbols-outlined">dashboard</span>
          <span class="nav-item-label">Dashboard</span>
        </a>
        <a class="nav-item" href="${depth}pending-reports.html" data-page="pending-reports">
          <span class="material-symbols-outlined">pending_actions</span>
          <span class="nav-item-label">Pending Reports</span>
          <span class="nav-badge" id="pendingBadge" hidden></span>
        </a>
        <a class="nav-item" href="${depth}assign-office.html" data-page="assign-office">
          <span class="material-symbols-outlined">assignment_ind</span>
          <span class="nav-item-label">Assign Office</span>
        </a>
        <a class="nav-item" href="${depth}monitoring.html" data-page="monitoring">
          <span class="material-symbols-outlined">track_changes</span>
          <span class="nav-item-label">Monitoring</span>
          <span class="nav-badge" id="overdueBadge" title="Overdue reports" hidden></span>
        </a>
        <a class="nav-item" href="${depth}gis-map.html" data-page="gis-map">
          <span class="material-symbols-outlined">map</span>
          <span class="nav-item-label">GIS Map</span>
        </a>
        <a class="nav-item" href="${depth}analytics.html" data-page="analytics">
          <span class="material-symbols-outlined">bar_chart</span>
          <span class="nav-item-label">Analytics</span>
        </a>
        <a class="nav-item" href="${depth}resolved-reports.html" data-page="resolved-reports">
          <span class="material-symbols-outlined">task_alt</span>
          <span class="nav-item-label">Resolved Reports</span>
        </a>
        <a class="nav-item" href="${depth}announcements.html" data-page="announcements">
          <span class="material-symbols-outlined">campaign</span>
          <span class="nav-item-label">Announcements</span>
        </a>
        <a class="nav-item" href="${depth}users.html" data-page="users">
          <span class="material-symbols-outlined">group</span>
          <span class="nav-item-label">Users</span>
        </a>
        <a class="nav-item" href="${depth}settings.html" data-page="settings">
          <span class="material-symbols-outlined">settings</span>
          <span class="nav-item-label">Settings</span>
        </a>`;
        } else if (role === 'ceo') {
            navItems = `
        <a class="nav-item" href="${depth}offices/ceo/dashboard.html" data-page="dashboard">
          <span class="material-symbols-outlined">dashboard</span>
          <span class="nav-item-label">Dashboard</span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/reports.html" data-page="reports">
          <span class="material-symbols-outlined">assignment</span>
          <span class="nav-item-label">My Assigned Reports</span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/inprogress.html" data-page="inprogress">
          <span class="material-symbols-outlined">autorenew</span>
          <span class="nav-item-label">Active Reports</span>
          <span class="nav-badge" id="overdueBadge" title="Overdue reports" hidden></span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/resolved.html" data-page="resolved">
          <span class="material-symbols-outlined">task_alt</span>
          <span class="nav-item-label">Resolved Reports</span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/map.html" data-page="map">
          <span class="material-symbols-outlined">map</span>
          <span class="nav-item-label">Map</span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/analytics.html" data-page="analytics">
          <span class="material-symbols-outlined">bar_chart</span>
          <span class="nav-item-label">Analytics</span>
        </a>
        <a class="nav-item" href="${depth}offices/ceo/settings.html" data-page="settings">
          <span class="material-symbols-outlined">settings</span>
          <span class="nav-item-label">Settings</span>
        </a>`;
        } else if (role === 'cenro') {
            navItems = `
        <a class="nav-item" href="${depth}offices/cenro/dashboard.html" data-page="dashboard">
          <span class="material-symbols-outlined">dashboard</span>
          <span class="nav-item-label">Dashboard</span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/reports.html" data-page="reports">
          <span class="material-symbols-outlined">assignment</span>
          <span class="nav-item-label">My Assigned Reports</span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/inprogress.html" data-page="inprogress">
          <span class="material-symbols-outlined">autorenew</span>
          <span class="nav-item-label">Active Reports</span>
          <span class="nav-badge" id="overdueBadge" title="Overdue reports" hidden></span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/resolved.html" data-page="resolved">
          <span class="material-symbols-outlined">task_alt</span>
          <span class="nav-item-label">Resolved Reports</span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/map.html" data-page="map">
          <span class="material-symbols-outlined">map</span>
          <span class="nav-item-label">Map</span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/analytics.html" data-page="analytics">
          <span class="material-symbols-outlined">bar_chart</span>
          <span class="nav-item-label">Analytics</span>
        </a>
        <a class="nav-item" href="${depth}offices/cenro/settings.html" data-page="settings">
          <span class="material-symbols-outlined">settings</span>
          <span class="nav-item-label">Settings</span>
        </a>`;
        }

        const logoutLink = `
      <a class="nav-item" href="#" onclick="App.logout(event)" style="margin-top:4px;">
        <span class="material-symbols-outlined">logout</span>
        <span class="nav-item-label">Log out</span>
      </a>`;

        sidebar.innerHTML = `
      ${logoBrand}
      <nav class="sidebar-nav" aria-label="Main menu">
        ${navItems}
        ${logoutLink}
      </nav>
      <div class="sidebar-footer">
        <div class="sidebar-user">
          <div class="sidebar-user-avatar">${appEsc(this.getInitials())}</div>
          <div class="sidebar-user-info">
            <div class="sidebar-user-name">${appEsc(this.getName())}</div>
            <div class="sidebar-user-role">${appEsc(this.getTitle())}</div>
          </div>
        </div>
        <div class="sidebar-user-status" style="padding:2px 12px 8px;margin-left:2px;">
          <div class="status-dot"></div>
          <span style="font-size:11px;color:rgba(255,255,255,0.78)">Online</span>
        </div>
      </div>`;

        if (role === 'cenro') {
            sidebar.style.background = 'linear-gradient(180deg, #166534 0%, #14532d 100%)';
        }

        // Sidebar badges: pending (super admin) and overdue (every role)
        Api.get('/api/analytics/summary').then(json => {
            if (!json || !json.success) return;
            // The number of overdue reports, said as "N late" so it is not
            // read as the number of reports on the page.
            const late = document.getElementById('overdueBadge');
            if (late) {
                const n = json.data.overdue || 0;
                late.textContent = n ? n + ' late' : '';
                late.title = n + ' overdue report' + (n === 1 ? '' : 's');
                late.hidden = !n;
            }
            const badge = document.getElementById('pendingBadge');
            if (badge) {
                badge.textContent = json.data.pending_validation || '';
                badge.hidden = !json.data.pending_validation;
            }
        }).catch(() => {});
    },

    // ── Navbar ────────────────────────────────────────────────
    renderNavbar() {
        const navbar = document.getElementById('navbar');
        if (!navbar) return;
        navbar.innerHTML = `
      <div class="navbar-left">
        <button class="navbar-toggle" id="sidebarToggle" title="Menu" aria-label="Menu" aria-controls="sidebar" aria-expanded="false">
          <span class="material-symbols-outlined">menu</span>
        </button>
        <div class="navbar-search">
          <span class="material-symbols-outlined navbar-search-icon">search</span>
          <input type="text" placeholder="Search reports, locations..." id="globalSearch" />
        </div>
      </div>
      <div class="navbar-right">
        <button class="navbar-icon-btn" id="darkModeBtn" title="Toggle Dark Mode">
          <span class="material-symbols-outlined" id="darkModeIcon">dark_mode</span>
        </button>
        <button class="navbar-icon-btn" id="notifBtn" title="Notifications">
          <span class="material-symbols-outlined">notifications</span>
          <span class="notif-badge" id="notifBadge" hidden></span>
        </button>
        <div class="navbar-profile-wrap">
          <button type="button" class="navbar-profile" id="profileBtn" aria-haspopup="menu" aria-expanded="false" aria-controls="profileMenu" aria-label="Account menu">
            <span class="navbar-avatar" aria-hidden="true">${appEsc(this.getInitials())}</span>
            <span class="navbar-profile-info">
              <span class="navbar-profile-name">${appEsc(this.getName())}</span>
              <span class="navbar-profile-role">${appEsc(this.getTitle())}</span>
            </span>
            <span class="material-symbols-outlined" aria-hidden="true">expand_more</span>
          </button>
          <div class="profile-menu" id="profileMenu" role="menu" hidden>
            <div class="profile-menu-head">
              <div class="profile-menu-name">${appEsc(this.getName())}</div>
              <div class="profile-menu-role">${appEsc(this.getTitle())}</div>
            </div>
            <a class="profile-menu-item" role="menuitem" href="${appEsc(this.settingsUrl())}"><span class="material-symbols-outlined">settings</span>Settings</a>
            <button type="button" class="profile-menu-item" role="menuitem" id="profileMenuPassword"><span class="material-symbols-outlined">lock</span>Change password</button>
            <button type="button" class="profile-menu-item danger" role="menuitem" id="profileMenuLogout"><span class="material-symbols-outlined">logout</span>Log out</button>
          </div>
        </div>
      </div>`;
    },

    // ── Notifications Panel ───────────────────────────────────
    renderNotifPanel() {
        if (document.getElementById('notifPanel')) return;

        const panel = document.createElement('div');
        panel.className = 'notif-panel';
        panel.id = 'notifPanel';
        panel.innerHTML = `
      <div class="notif-panel-header">
        <div class="notif-panel-title-wrap">
          <span class="notif-panel-title">Notifications</span>
          <span class="notif-count-badge" id="notifCountBadge" hidden></span>
        </div>
        <div class="notif-panel-actions">
          <button type="button" class="notif-mark-read" id="markAllReadBtn">Mark all as read</button>
          <button type="button" class="notif-close" id="notifClose" aria-label="Close notifications" title="Close">
            <span class="material-symbols-outlined">close</span>
          </button>
        </div>
      </div>
      <div class="notif-list" id="notifList" tabindex="0" aria-label="Notifications">
        <div style="text-align:center;padding:24px;color:var(--gray-500);font-size:13px;">Loading notifications...</div>
      </div>
      <div class="notif-panel-footer">Showing the latest 50 notifications. Tap one to open its report.</div>`;
        document.body.appendChild(panel);

        const overlay = document.createElement('div');
        overlay.className = 'overlay';
        overlay.id = 'notifOverlay';
        overlay.addEventListener('click', () => this.closeNotif());
        document.body.appendChild(overlay);
    },

    // ── Events ────────────────────────────────────────────────
    bindEvents() {
        document.addEventListener('click', e => {
            if (e.target.closest('#sidebarToggle')) this.toggleSidebar();
            if (e.target.closest('#notifBtn')) this.openNotif();
            if (e.target.closest('#notifClose')) this.closeNotif();
            if (e.target.closest('#markAllReadBtn')) this.markAllRead();
            if (e.target.closest('#darkModeBtn')) this.toggleDarkMode();
            // Account menu under the avatar (change 154).
            if (e.target.closest('#profileBtn')) this.setProfileMenu(document.getElementById('profileMenu')?.hidden);
            else if (!e.target.closest('#profileMenu')) this.setProfileMenu(false);
            if (e.target.closest('#profileMenuPassword')) { this.setProfileMenu(false); CwForm.changePassword(); }
            if (e.target.closest('#profileMenuLogout')) { this.setProfileMenu(false); this.logout(e); }
            // Chart "i" buttons (office Analytics): say what the chart shows.
            const info = e.target.closest('.chart-info-btn[data-info]');
            if (info) Utils.showToast(info.dataset.info, 'info', 6000);
        });
    },

    setProfileMenu(open) {
        const menu = document.getElementById('profileMenu');
        const btn = document.getElementById('profileBtn');
        if (!menu || !btn || menu.hidden === !open) return;
        menu.hidden = !open;
        btn.setAttribute('aria-expanded', String(!!open));
        if (open) {
            menu.querySelector('.profile-menu-item')?.focus();
            if (!this._profileKeys) {
                this._profileKeys = true;
                document.addEventListener('keydown', e => {
                    if (e.key === 'Escape' && !menu.hidden) { this.setProfileMenu(false); btn.focus(); }
                });
            }
        }
    },

    settingsUrl() {
        const role = this.getRole();
        return (role === 'ceo' || role === 'cenro') ? `/offices/${role}/settings.html` : '/settings.html';
    },

    toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const mainArea = document.getElementById('mainArea');
        const navbar = document.getElementById('navbar');
        // Phones (change 145): the menu slides in over the page instead.
        if (window.matchMedia('(max-width: 768px)').matches) {
            this.setMobileMenu(!(sidebar && sidebar.classList.contains('mobile-open')));
            return;
        }
        this.sidebarCollapsed = !this.sidebarCollapsed;
        if (sidebar) sidebar.classList.toggle('collapsed', this.sidebarCollapsed);
        if (mainArea) mainArea.classList.toggle('sidebar-collapsed', this.sidebarCollapsed);
        if (navbar) navbar.classList.toggle('sidebar-collapsed', this.sidebarCollapsed);
    },

    // Phone menu drawer (css/responsive.css, max-width 768px).
    setMobileMenu(open) {
        const sidebar = document.getElementById('sidebar');
        const btn = document.getElementById('sidebarToggle');
        if (!sidebar) return;
        sidebar.classList.toggle('mobile-open', open);
        document.documentElement.classList.toggle('menu-open', open);
        if (btn) btn.setAttribute('aria-expanded', String(open));
        let bd = document.getElementById('sidebarBackdrop');
        if (open && !bd) {
            bd = document.createElement('div');
            bd.id = 'sidebarBackdrop';
            bd.className = 'sidebar-backdrop';
            bd.addEventListener('click', () => this.setMobileMenu(false));
            document.body.appendChild(bd);
        }
        if (bd) bd.hidden = !open;
        if (open) {
            const first = sidebar.querySelector('a[href], button');
            if (first) requestAnimationFrame(() => first.focus());
        } else if (btn && sidebar.contains(document.activeElement)) {
            btn.focus();
        }
        if (!this._mobileMenuReady) {
            this._mobileMenuReady = true;
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape' && sidebar.classList.contains('mobile-open')) this.setMobileMenu(false);
            });
            // Picking a menu item closes the drawer (e.g. Logout's confirm box).
            sidebar.addEventListener('click', e => {
                if (e.target.closest('.nav-item') && sidebar.classList.contains('mobile-open')) this.setMobileMenu(false);
            });
            window.matchMedia('(max-width: 768px)').addEventListener('change', m => {
                if (!m.matches) this.setMobileMenu(false);
            });
        }
    },

    // ── Unread badge ──────────────────────────────────────────
    // Single place that drives every unread indicator: the navbar bell
    // (#notifBadge), the dashboard quick-action badge (#notifQuickBadge) and
    // the count inside the panel (#notifCountBadge). A badge with nothing to
    // count is HIDDEN — it used to stay visible as an empty red circle.
    unreadCount: 0,

    setUnreadCount(n) {
        const count = Math.max(0, parseInt(n, 10) || 0);
        this.unreadCount = count;
        const label = count > 99 ? '99+' : String(count);
        ['notifBadge', 'notifQuickBadge'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = count > 0 ? label : '';
            el.hidden = count === 0;
            // Inline display wins over [hidden], so set it explicitly; badges
            // styled inline say which display to use via data-show-display.
            el.style.display = count === 0 ? 'none' : (el.dataset.showDisplay || '');
            el.setAttribute('aria-label', count > 0 ? `${count} unread notifications` : 'No unread notifications');
        });
        const countBadge = document.getElementById('notifCountBadge');
        if (countBadge) {
            countBadge.textContent = count > 0 ? label : '';
            countBadge.hidden = count === 0;
        }
    },

    // Clear the highlight on items already seen (after the panel closes).
    clearUnreadHighlights() {
        document.querySelectorAll('.notif-item.unread').forEach(el => {
            el.classList.remove('unread');
            const dot = el.querySelector('.unread-dot');
            if (dot) dot.remove();
        });
    },

    // Mark the feed read for THIS staff user (server keeps per-user read
    // state, see NotificationController). Badge is cleared immediately and
    // restored if the request fails.
    async markReadOnServer() {
        const previous = this.unreadCount;
        this.setUnreadCount(0);
        try {
            const json = await Api.action('POST', '/api/notifications/read-all', {}, { silent: true });
            if (json && json.success === false) throw new Error(json.message || 'failed');
            return true;
        } catch (_) {
            this.setUnreadCount(previous);
            return false;
        }
    },

    openNotif() {
        const panel = document.getElementById('notifPanel');
        const overlay = document.getElementById('notifOverlay');
        if (panel) panel.classList.add('open');
        if (overlay) overlay.classList.add('active');
        document.querySelectorAll('.leaflet-control-container').forEach(el => {
            el.style.visibility = 'hidden';
        });
        // Viewing the notifications counts as reading them: the badge goes
        // away now. New items stay highlighted while the panel is open so the
        // user can still see what was new; the highlight clears on close.
        if (this.unreadCount > 0) {
            this._seenWhileOpen = true;
            this.markReadOnServer();
        }
    },

    closeNotif() {
        const panel = document.getElementById('notifPanel');
        const overlay = document.getElementById('notifOverlay');
        if (panel) panel.classList.remove('open');
        if (overlay) overlay.classList.remove('active');
        document.querySelectorAll('.leaflet-control-container').forEach(el => {
            el.style.visibility = '';
        });
        if (this._seenWhileOpen) {
            this._seenWhileOpen = false;
            this.clearUnreadHighlights();
        }
    },

    async markAllRead() {
        this.clearUnreadHighlights();
        const ok = await this.markReadOnServer();
        if (typeof Utils !== 'undefined') {
            Utils.showToast(ok ? 'All notifications marked as read' : 'Could not mark notifications as read', ok ? 'success' : 'error');
        }
    },

    // ── Dark Mode ─────────────────────────────────────────────
    toggleDarkMode() {
        const html = document.documentElement;
        const isDark = html.getAttribute('data-theme') === 'dark';
        const newTheme = isDark ? 'light' : 'dark';
        html.setAttribute('data-theme', newTheme);
        localStorage.setItem('theme', newTheme);
        const icon = document.getElementById('darkModeIcon');
        if (icon) icon.textContent = isDark ? 'dark_mode' : 'light_mode';
        // Canvas charts don't follow CSS — re-colour them for the new theme.
        if (typeof CwChartTheme !== 'undefined') CwChartTheme.refreshAll();
        if (typeof Utils !== 'undefined') Utils.showToast(`${isDark ? 'Light' : 'Dark'} mode enabled`, 'info');
    },

    loadTheme() {
        const saved = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', saved);
        const icon = document.getElementById('darkModeIcon');
        if (icon) icon.textContent = saved === 'dark' ? 'light_mode' : 'dark_mode';
    },

    setActiveNav() {
        const page = document.body.dataset.page;
        if (!page) return;
        document.querySelectorAll('.nav-item').forEach(el => {
            el.classList.toggle('active', el.dataset.page === page);
        });
    },

    // ── Settings every page needs (Settings page → server) ────
    cachedSettings() {
        try { return JSON.parse(localStorage.getItem('cw_settings')) || {}; } catch (e) { return {}; }
    },

    systemName() {
        return this.cachedSettings().system_name || 'CIVILWATCH';
    },

    async loadSettings() {
        try {
            const json = await Api.get('/api/settings');
            if (json && json.success) this.useSettings(json.data);
        } catch (e) { /* keep the cached copy */ }
    },

    useSettings(values) {
        localStorage.setItem('cw_settings', JSON.stringify(values));
        if (this.getRole() === 'super_admin') {
            const el = document.querySelector('#sidebar .sidebar-logo-title');
            if (el) el.textContent = this.systemName();
        }
        this.checkIdle();
    },

    // ── Automatic logout after inactivity ─────────────────────
    // The last activity is shared by every open tab through localStorage, so
    // working in one tab keeps the others signed in. It is also checked when
    // a page opens, so a closed browser counts as inactive.
    initIdleLogout() {
        if (!localStorage.getItem('cw_last_active')) this.markActive();
        this.checkIdle();
        ['pointerdown', 'keydown', 'scroll', 'mousemove'].forEach(type =>
            document.addEventListener(type, () => this.markActive(), { passive: true, capture: true }));
        setInterval(() => this.checkIdle(), 10000);
    },

    markActive() {
        if (this.idleOut) return;
        const now = Date.now();
        if (now - (this.lastMark || 0) < 5000) return;
        this.lastMark = now;
        // Coming back after the limit is not activity: log out first.
        if (!this.checkIdle()) localStorage.setItem('cw_last_active', String(now));
    },

    checkIdle() {
        const minutes = Number(this.cachedSettings().idle_logout_minutes) || 0;
        const last = Number(localStorage.getItem('cw_last_active')) || 0;
        if (this.idleOut || !minutes || !last || Date.now() - last <= minutes * 60000) return !!this.idleOut;
        this.idleOut = true;
        this.logout();
        return true;
    },

    // ── Top-bar search ────────────────────────────────────────
    // Enter opens the role's report list with ?search=…; that list's own
    // search box is then filled in and filters as if it had been typed.
    initGlobalSearch() {
        const box = document.getElementById('globalSearch');
        if (!box) return;
        const pages = {
            super_admin: '/monitoring.html',
            ceo: '/offices/ceo/reports.html',
            cenro: '/offices/cenro/reports.html',
        };
        const target = pages[this.getRole()];
        box.addEventListener('keydown', (e) => {
            const q = box.value.trim();
            if (e.key !== 'Enter' || !q || !target) return;
            window.location.href = target + '?search=' + encodeURIComponent(q);
        });

        const q = new URLSearchParams(window.location.search).get('search');
        const listBox = document.getElementById('searchInput');
        if (q && listBox && window.location.pathname === target) {
            box.value = q;
            listBox.value = q;
            listBox.dispatchEvent(new Event('input', { bubbles: true }));
        }
    },

    // ── Logout ────────────────────────────────────────────────
    logout(e) {
        if (e) e.preventDefault();
        CwModal.loading('Logging out...');
        Api.post('/api/logout')
            .catch(() => {})
            .finally(() => {
                ['cw_token', 'cw_role', 'cw_name', 'cw_title', 'cw_email', 'cw_last_active'].forEach(k => localStorage.removeItem(k));
                const depth = window.location.pathname.includes('/offices/') ? '../../' : '';
                window.location.href = depth + 'index.html';
            });
    },

    // Report page for the signed-in role (super admin or the office's own).
    reportUrl(id) {
        const role = this.getRole();
        const q = 'report-details.html?id=' + encodeURIComponent(id);
        return (role === 'ceo' || role === 'cenro') ? `/offices/${role}/${q}` : '/' + q;
    },

    // ── Notifications from API ────────────────────────────────
    async loadNotifications() {
        try {
            const json = await Api.get('/api/notifications');
            if (!json || !json.success) return;

            const {
                notifications,
                unread_count
            } = json.data;

            this.setUnreadCount(unread_count);

            const list = document.getElementById('notifList');
            if (!list) return;

            if (!notifications || notifications.length === 0) {
                list.innerHTML = `<div style="text-align:center;padding:24px;color:var(--gray-500);font-size:13px;">No notifications yet.</div>`;
                return;
            }

            const iconMap = {
                report_submitted: {
                    icon: 'description',
                    cls: 'submit'
                },
                report_assigned: {
                    icon: 'person_add',
                    cls: 'assign'
                },
                status_update: {
                    icon: 'autorenew',
                    cls: 'progress'
                },
                report_resolved: {
                    icon: 'check_circle',
                    cls: 'resolved'
                },
                system: {
                    icon: 'notifications',
                    cls: 'system'
                },
            };

            list.innerHTML = notifications.map(n => {
                const im = iconMap[n.type] || {
                    icon: 'notifications',
                    cls: 'system'
                };
                const mins = Math.floor((Date.now() - new Date(n.created_at)) / 60000);
                const time = (typeof Utils !== 'undefined' && Utils.relativeTime) ?
                    Utils.relativeTime(mins) : n.created_at;
                const label = String(n.type || 'system').replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                // Each notification opens its report (change 147); offices
                // only receive their own reports' notifications (148).
                const href = n.citizen_report_id ? this.reportUrl(n.citizen_report_id) : '';
                const tag = href ? 'a' : 'div';
                return `
          <${tag} class="notif-item ${n.is_read ? '' : 'unread'}" data-id="${appEsc(n.id)}"${href ? ` href="${appEsc(href)}"` : ''}>
            <div class="notif-icon ${im.cls}">
              <span class="material-symbols-outlined">${im.icon}</span>
            </div>
            <div class="notif-content">
              <div class="notif-title">${appEsc(label)}</div>
              <div class="notif-desc">${appEsc(n.message)}</div>
              <div class="notif-time">${appEsc(time)}</div>
            </div>
            ${n.is_read ? '' : '<div class="unread-dot"></div>'}
          </${tag}>`;
            }).join('');
        } catch (_) {
            // Non-critical — fail silently
        }
    },

    startNotifPolling() {
        setInterval(async () => {
            // Don't re-light the badge while the user is looking at the panel.
            if (document.getElementById('notifPanel')?.classList.contains('open')) return;
            try {
                const json = await Api.get('/api/notifications/unread-count');
                if (!json || !json.success) return;
                const count = json.data.unread_count;
                // Something new arrived: reload the list so it shows up too.
                if (count > this.unreadCount) {
                    this.loadNotifications();
                } else {
                    this.setUnreadCount(count);
                }
            } catch (_) {}
        }, 30000);
    },
};

document.addEventListener('DOMContentLoaded', () => {
    App.init();
});