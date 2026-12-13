// ============================================================
// CIVILWATCH — CEO / CENRO Settings page (own account)
// ============================================================

(() => {
    const $ = id => document.getElementById(id);
    let me = null;

    function render() {
        $('osName').textContent = me.name;
        $('osEmail').textContent = me.email;
        $('osLastLogin').textContent = me.last_login_at ?
            Utils.shortDate(me.last_login_at) + ', ' + Utils.shortTime(me.last_login_at) : '—';
        const o = me.office || {};
        $('osOffice').textContent = o.name || '—';
        $('osPhone').textContent = o.phone || '—';
        $('osOfficeEmail').textContent = o.email || '—';
        $('osAddress').textContent = o.address || '—';
    }

    async function load() {
        try {
            const json = await Api.get('/api/profile');
            if (json === null) return;
            if (!json.success) throw new Error(json.message);
            me = json.data;
            render();
            $('osEditName').disabled = false;
        } catch (e) {
            Utils.showToast('Could not load your account. Reload the page to try again.', 'error', 5000);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        $('osEditName').addEventListener('click', () => CwForm.open({
            title: 'Edit name',
            fields: [{ name: 'name', label: 'Name', value: me.name, required: true, maxlength: 120 }],
            onSubmit: v => Api.put('/api/profile', v),
            onDone: json => {
                me.name = json.data.name;
                localStorage.setItem('cw_name', me.name);
                App.renderSidebar();
                App.renderNavbar();
                App.initGlobalSearch();
                App.setActiveNav();
                App.loadTheme();
                App.loadNotifications();
                render();
            },
        }));
        $('osPassword').addEventListener('click', () => CwForm.changePassword());
        $('osDark').checked = document.documentElement.getAttribute('data-theme') === 'dark';
        $('osDark').addEventListener('change', () => App.toggleDarkMode());
        load();
    });
})();
