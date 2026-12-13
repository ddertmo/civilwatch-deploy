// ============================================================
// CIVILWATCH Admin — Settings page (settings.html)
// Every control here is stored on the server; nothing is sample data.
// ============================================================

const SettingsPage = (() => {
    const $ = id => document.getElementById(id);
    const esc = v => Utils.esc(v);
    const ROLE_NAMES = { super_admin: 'Super Admin', ceo: 'CEO Admin', cenro: 'CENRO Admin' };
    let concerns = [];
    let offices = [];

    const emptyRow = (cols, text) =>
        `<tr><td colspan="${cols}" style="text-align:center;padding:40px;color:var(--gray-500)">${esc(text)}</td></tr>`;

    function switchHtml(on, attrs, label) {
        return `<div class="toggle-wrap"><label class="toggle">
            <input type="checkbox" ${on ? 'checked' : ''} ${attrs} aria-label="${esc(label)}" />
            <div class="toggle-track"></div><div class="toggle-thumb"></div></label>
            <span class="toggle-label">${on ? 'Active' : 'Inactive'}</span></div>`;
    }

    const iconBtn = (cls, icon, title, attrs, disabled) =>
        `<button type="button" class="row-icon-btn ${cls}" title="${esc(title)}" aria-label="${esc(title)}" ${attrs} ${disabled ? 'disabled' : ''}>` +
        `<span class="material-symbols-outlined">${icon}</span></button>`;

    // Run one change; on success reload with `after`, on failure put back
    // what the server really has (e.g. a refused switch).
    async function change(promise, after) {
        let json = null;
        try {
            json = await promise;
        } catch (e) {
            json = { success: false, message: 'Could not reach the server.' };
        }
        if (json === null) return; // session expired, redirecting
        Utils.showToast(json.message || 'Request failed.', json.success ? 'success' : 'error', json.success ? 3000 : 5000);
        await after();
    }

    // ── Sections ─────────────────────────────────────────────
    function switchSection(id, el) {
        document.querySelectorAll('.settings-section').forEach(s => s.classList.remove('active'));
        document.querySelectorAll('.settings-nav-item').forEach(n => n.classList.remove('active'));
        $('section-' + id).classList.add('active');
        el.classList.add('active');
        if (id === 'logs') loadLogs(1);
    }

    // ── General, notifications, security: one form per section ──
    function fillSettings(values) {
        document.querySelectorAll('[data-setting]').forEach(el => {
            const v = values[el.dataset.setting];
            if (el.type === 'checkbox') el.checked = !!v;
            else el.value = String(v);
        });
    }

    async function loadSettings() {
        const json = await Api.get('/api/settings');
        if (json && json.success) fillSettings(json.data);
        else if (json) Utils.showToast('Could not load the settings: ' + (json.message || ''), 'error');
        document.querySelectorAll('[data-save]').forEach(b => { b.disabled = !(json && json.success); });
    }

    async function saveSection(btn) {
        const body = {};
        document.querySelectorAll('#section-' + btn.dataset.save + ' [data-setting]').forEach(el => {
            body[el.dataset.setting] = el.type === 'checkbox' ? el.checked :
                el.dataset.number !== undefined ? Number(el.value) : el.value.trim();
        });
        btn.disabled = true;
        try {
            const json = await Api.put('/api/admin/settings', body);
            if (json === null) return;
            Utils.showToast(json.message || 'Could not save.', json.success ? 'success' : 'error');
            if (json.success) {
                fillSettings(json.data);
                App.useSettings(json.data);
            }
        } catch (e) {
            Utils.showToast('Could not reach the server. Nothing was saved.', 'error');
        } finally {
            btn.disabled = false;
        }
    }

    // ── Report categories ────────────────────────────────────
    async function loadConcerns() {
        const json = await Api.get('/api/admin/concern-types');
        if (json === null) return;
        concerns = json.success ? json.data : [];
        ['Infrastructure', 'Environment'].forEach(cat => {
            const list = concerns.filter(c => c.category === cat);
            $(cat === 'Infrastructure' ? 'infraCatBody' : 'envCatBody').innerHTML = list.map((c, i) => `
                <tr>
                  <td style="white-space:nowrap">
                    ${iconBtn('', 'arrow_upward', 'Move up', `data-move="-1" data-id="${c.id}"`, i === 0)}
                    ${iconBtn('', 'arrow_downward', 'Move down', `data-move="1" data-id="${c.id}"`, i === list.length - 1)}
                  </td>
                  <td><div class="cat-row-name">${esc(c.name)}</div></td>
                  <td><span class="cat-row-desc">${esc(c.description || '')}</span></td>
                  <td>${switchHtml(c.is_active, `data-concern-active="${c.id}"`, c.name + ' active')}</td>
                  <td><div class="row-actions">
                    ${iconBtn('edit', 'edit', 'Edit ' + c.name, `data-concern-edit="${c.id}"`)}
                    ${iconBtn('delete', 'delete', 'Delete ' + c.name, `data-concern-delete="${c.id}"`)}
                  </div></td>
                </tr>`).join('') || emptyRow(5, json.success ? 'No categories.' : 'Could not load the categories.');
        });
    }

    function switchCatTab(tab, el) {
        document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
        el.classList.add('active');
        $('cat-infra').style.display = tab === 'infra' ? '' : 'none';
        $('cat-env').style.display = tab === 'env' ? '' : 'none';
    }

    function editConcern(c) {
        const current = $('cat-env').style.display === 'none' ? 'Infrastructure' : 'Environment';
        CwForm.open({
            title: c ? 'Edit category' : 'Add category',
            fields: [
                ...(c ? [] : [{ name: 'category', label: 'Type', type: 'select', value: current,
                    options: [['Infrastructure', 'Infrastructure'], ['Environment', 'Environment']] }]),
                { name: 'name', label: 'Name', value: c ? c.name : '', required: true, maxlength: 100,
                    help: c ? 'Reports already submitted keep the old name.' : '' },
                { name: 'description', label: 'Description', type: 'textarea', value: c ? c.description || '' : '', maxlength: 255 },
            ],
            onSubmit: v => c ? Api.put('/api/admin/concern-types/' + c.id, v) : Api.post('/api/admin/concern-types', v),
            onDone: loadConcerns,
        });
    }

    function moveConcern(id, step) {
        const c = concerns.find(x => x.id === id);
        const ids = concerns.filter(x => x.category === c.category).map(x => x.id);
        const i = ids.indexOf(id);
        [ids[i], ids[i + step]] = [ids[i + step], ids[i]];
        change(Api.post('/api/admin/concern-types/reorder', { category: c.category, ids }), loadConcerns);
    }

    // ── Government offices ───────────────────────────────────
    async function loadOffices() {
        const json = await Api.get('/api/admin/offices', { all: 1 });
        if (json === null) return;
        offices = json.success ? json.data : [];
        $('officesBody').innerHTML = offices.map(o => {
            const env = o.handlesValue === 'Environment';
            const contact = [o.contactNumber, o.email].filter(Boolean).join(' · ');
            return `
            <tr>
              <td>
                <div style="font-size:13px;font-weight:600;color:var(--gray-800)">${esc(o.name)}</div>
                <div style="font-size:12px;color:var(--gray-500)">${esc(contact)}</div>
              </td>
              <td><span class="ref-id">${esc(o.abbreviation)}</span></td>
              <td><span class="office-type-badge ${env ? 'env' : o.handlesValue === 'Both' ? 'gen' : 'infra'}">${env ? 'Environment' : esc(o.handlesValue)}</span></td>
              <td style="font-size:12px;color:var(--gray-600)">${o.isStaffed ? 'Receives reports' + (o.openReports ? ` (${o.openReports} open)` : '') : 'Contact only'}</td>
              <td>${switchHtml(o.isActive, `data-office-active="${o.id}"`, o.name + ' active')}</td>
              <td><div class="row-actions">${iconBtn('edit', 'edit', 'Edit ' + o.name, `data-office-edit="${o.id}"`)}</div></td>
            </tr>`;
        }).join('') || emptyRow(6, json.success ? 'No offices.' : 'Could not load the offices.');
    }

    function editOffice(o) {
        const codeLocked = o && o.isStaffed;
        CwForm.open({
            title: o ? 'Edit office' : 'Add office',
            fields: [
                { name: 'name', label: 'Office name', value: o ? o.name : '', required: true, maxlength: 255 },
                ...(codeLocked ? [] : [{ name: 'abbreviation', label: 'Code', value: o ? o.abbreviation : '', required: true, maxlength: 20,
                    help: 'Offices other than CEO and CENRO have no staff login, so they are contacts only and cannot be assigned reports.' }]),
                { name: 'handles', label: 'Handles', type: 'select', value: o ? o.handlesValue : 'Both',
                    options: [['Infrastructure', 'Infrastructure'], ['Environment', 'Environment'], ['Both', 'Both']] },
                { name: 'phone', label: 'Phone', value: o ? o.contactNumber : '', maxlength: 30 },
                { name: 'email', label: 'Email', type: 'email', value: o ? o.email || '' : '', maxlength: 191 },
                { name: 'address', label: 'Address', type: 'textarea', value: o ? o.address || '' : '', maxlength: 500 },
            ],
            onSubmit: v => o ? Api.put('/api/admin/offices/' + o.id, v) : Api.post('/api/admin/offices', v),
            onDone: loadOffices,
        });
    }

    // ── System logs ──────────────────────────────────────────
    let logPage = 1;
    let logRequest = 0;

    function logFilters() {
        const f = { search: $('logSearch').value.trim(), action: $('logActivityFilter').value, user: $('logUserFilter').value };
        return Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    }

    // Rebuild a filter's options without losing what is selected.
    function fillFilter(sel, first, pairs) {
        const keep = sel.value;
        sel.innerHTML = `<option value="">${first}</option>` +
            pairs.map(([v, l]) => `<option value="${esc(v)}">${esc(l)}</option>`).join('');
        sel.value = keep;
        if (sel.value !== keep) sel.value = '';
    }

    async function loadLogs(page) {
        const mine = ++logRequest;
        let json;
        try {
            json = await Api.get('/api/admin/audit-logs', { ...logFilters(), page, per_page: $('logPerPage').value });
        } catch (e) {
            json = { success: false };
        }
        if (mine !== logRequest || json === null) return;
        if (!json.success) {
            $('logsBody').innerHTML = emptyRow(6, 'Could not load the logs.');
            return;
        }
        const d = json.data;
        logPage = d.current_page;
        fillFilter($('logActivityFilter'), 'All activities', Object.entries(d.actions));
        fillFilter($('logUserFilter'), 'All users', d.users.map(u => [u, u]));
        $('logsBody').innerHTML = d.data.map(l => `
            <tr>
              <td><div style="font-size:13px;color:var(--gray-700)">${esc(Utils.shortDate(l.at))}</div>
                  <div style="font-size:12px;color:var(--gray-500)">${esc(Utils.shortTime(l.at))}</div></td>
              <td style="font-size:13px;font-weight:600;color:var(--gray-800)">${esc(l.user)}</td>
              <td style="font-size:12px;color:var(--gray-600)">${esc(ROLE_NAMES[l.role] || '—')}</td>
              <td><span class="log-activity-badge ${esc(['login', 'logout', 'validate', 'assign'].includes(l.action) ? l.action : 'update')}">${esc(l.label)}</span></td>
              <td style="font-size:12px;color:var(--gray-600);max-width:260px;overflow-wrap:anywhere">${esc(l.details)}</td>
              <td style="font-size:12px;color:var(--gray-600);font-family:monospace">${esc(l.ip || '—')}</td>
            </tr>`).join('') || emptyRow(6, 'No logs found.');
        $('logShowing').textContent = d.total ? `Showing ${d.from} to ${d.to} of ${d.total} logs` : '';
        $('logPages').innerHTML = d.last_page <= 1 ? '' :
            [[d.current_page - 1, 'chevron_left', d.current_page === 1], null, [d.current_page + 1, 'chevron_right', d.current_page === d.last_page]]
            .map(b => b ? `<button type="button" class="page-btn" data-log-page="${b[0]}" ${b[2] ? 'disabled' : ''}><span class="material-symbols-outlined">${b[1]}</span></button>` :
                Utils.pageNumbers(d.current_page, d.last_page).map(n => n ?
                    `<button type="button" class="page-btn ${n === d.current_page ? 'active' : ''}" data-log-page="${n}">${n}</button>` :
                    '<span class="page-gap">…</span>').join('')).join('');
    }

    // ── Wiring ───────────────────────────────────────────────
    function init() {
        document.querySelectorAll('[data-save]').forEach(b => b.addEventListener('click', () => saveSection(b)));
        $('addConcernBtn').addEventListener('click', () => editConcern(null));
        $('addOfficeBtn').addEventListener('click', () => editOffice(null));
        $('changePasswordBtn').addEventListener('click', () => CwForm.changePassword());
        $('exportLogsBtn').addEventListener('click', async () => {
            await Utils.download('/api/admin/audit-logs/export', logFilters());
            loadLogs(1);
        });
        $('logSearch').addEventListener('input', Utils.debounce(() => loadLogs(1), 300));
        ['logActivityFilter', 'logUserFilter', 'logPerPage'].forEach(id => $(id).addEventListener('change', () => loadLogs(1)));

        $('section-logs').addEventListener('click', e => {
            const b = e.target.closest('[data-log-page]');
            if (b) loadLogs(Number(b.dataset.logPage));
        });
        $('section-categories').addEventListener('click', e => {
            const b = e.target.closest('button');
            if (!b) return;
            const d = b.dataset;
            const find = id => concerns.find(c => c.id === Number(id));
            if (d.move) moveConcern(Number(d.id), Number(d.move));
            else if (d.concernEdit) editConcern(find(d.concernEdit));
            else if (d.concernDelete) {
                const c = find(d.concernDelete);
                if (confirm(`Delete "${c.name}"? Citizens can no longer choose it. Reports already submitted keep it.`)) {
                    change(Api.delete('/api/admin/concern-types/' + c.id), loadConcerns);
                }
            }
        });
        $('section-categories').addEventListener('change', e => {
            const id = e.target.dataset.concernActive;
            if (id) change(Api.put('/api/admin/concern-types/' + id, { is_active: e.target.checked }), loadConcerns);
        });
        $('section-offices').addEventListener('click', e => {
            const b = e.target.closest('[data-office-edit]');
            if (b) editOffice(offices.find(o => o.id === b.dataset.officeEdit));
        });
        $('section-offices').addEventListener('change', e => {
            const id = e.target.dataset.officeActive;
            if (id) change(Api.put('/api/admin/offices/' + id, { is_active: e.target.checked }), loadOffices);
        });

        [loadSettings, loadConcerns, loadOffices].forEach(f => f().catch(err => {
            console.error('Settings load failed:', err);
            Utils.showToast('Could not reach the server. Reload the page to try again.', 'error', 5000);
        }));
    }

    return { init, switchSection, switchCatTab };
})();

// Used by the inline onclick attributes in settings.html.
function switchSection(id, el) { SettingsPage.switchSection(id, el); }
function switchCatTab(tab, el) { SettingsPage.switchCatTab(tab, el); }

document.addEventListener('DOMContentLoaded', SettingsPage.init);
