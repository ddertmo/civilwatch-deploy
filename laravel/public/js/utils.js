// ============================================================
// CIVILWATCH Admin Dashboard — Utilities
// ============================================================

const Utils = {

    // ── Output escaping (XSS) ─────────────────────────────────────────
    // Every value that comes from the API, the URL or localStorage — report
    // concern/description, citizen name/phone/address, barangay, notification
    // text, office names, notes — MUST pass through one of these before it is
    // put into innerHTML, insertAdjacentHTML, a template string that becomes
    // HTML, or a Leaflet bindPopup/bindTooltip string. Citizens control most
    // of that text, and the panel holds a staff bearer token in localStorage.

    // HTML text and quoted attribute values.
    esc(value) {
        return String(value ?? '').replace(/[&<>"'`]/g, c => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
            '`': '&#96;',
        }[c]));
    },

    // A JS string literal for use INSIDE an inline handler attribute, e.g.
    //   onclick="openReport(${Utils.jsArg(r.ref)})"
    // JSON.stringify makes a valid JS string; esc() then stops the browser's
    // HTML-attribute decoding from turning &#39; back into a quote.
    jsArg(value) {
        return Utils.esc(JSON.stringify(String(value ?? '')));
    },

    // Escaped URL for src/href. Allows http(s)://, data:image/*, and relative
    // paths (e.g. /storage/report-photos/x.jpg). Anything else — javascript:,
    // data:text/html, protocol-relative //host — becomes ''.
    safeUrl(value) {
        const s = String(value ?? '').trim();
        if (!s) return '';
        if (/^https?:\/\//i.test(s)) return Utils.esc(s);
        if (/^data:image\/(png|jpe?g|gif|webp);/i.test(s)) return Utils.esc(s);
        if (/^[a-z][a-z0-9+.-]*:/i.test(s) || s.startsWith('//') || s.startsWith('\\')) return '';
        return Utils.esc(s);
    },

    // Shown when a citizen attached no photo. Never a stock picture: staff
    // would take it for the real incident.
    NO_PHOTO: 'data:image/svg+xml,' + encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300">' +
        '<rect width="400" height="300" fill="#E5E7EB"/>' +
        '<text x="200" y="158" font-family="sans-serif" font-size="26" fill="#4B5563" text-anchor="middle">No photo</text></svg>'),

    // Report photo for a src attribute inside an HTML string.
    photoSrc(url) {
        return Utils.safeUrl(url) || Utils.esc(Utils.NO_PHOTO);
    },

    // Format date string
    formatDate(dateStr) {
        return dateStr || '—';
    },

    // Canonical status colours — single source of truth for status pins,
    // legend chips and analytics (mirrors STATUS_ORDER on the API).
    STATUS_COLORS: {
        'Submitted': '#9CA3AF',
        'Pending Validation': '#F59E0B',
        'Approved': '#0E7C7B',
        'Assigned to Office': '#1A56DB',
        'Assigned': '#1A56DB', // short-label alias
        'In Progress': '#7C3AED',
        'Resolved': '#10B981',
        'Rejected': '#EF4444',
    },

    // Get status badge HTML
    statusBadge(status) {
        const map = {
            'Submitted': {
                cls: 'badge-submitted',
                icon: 'schedule_send',
                label: 'Submitted'
            },
            'Pending Validation': {
                cls: 'badge-validation',
                icon: 'schedule',
                label: 'Pending Validation'
            },
            'Approved': {
                cls: 'badge-approved',
                icon: 'verified',
                label: 'Approved'
            },
            'Assigned to Office': {
                cls: 'badge-assigned',
                icon: 'assignment_ind',
                label: 'Assigned'
            },
            'Assigned': {
                cls: 'badge-assigned',
                icon: 'assignment_ind',
                label: 'Assigned'
            },
            'In Progress': {
                cls: 'badge-inprogress',
                icon: 'autorenew',
                label: 'In Progress'
            },
            'Resolved': {
                cls: 'badge-resolved',
                icon: 'check_circle',
                label: 'Resolved'
            },
            'Rejected': {
                cls: 'badge-rejected',
                icon: 'cancel',
                label: 'Rejected'
            },
        };
        const s = map[status] || {
            cls: 'badge-pending',
            icon: 'help',
            label: status
        };
        return `<span class="badge ${s.cls}"><span class="material-symbols-outlined">${s.icon}</span>${Utils.esc(s.label)}</span>`;
    },

    // Get category badge HTML. The category is 'Environment' everywhere (API,
    // app, panel); old data saying 'Environmental' shows the same badge.
    categoryBadge(category) {
        const labels = {
            'Infrastructure': {
                cls: 'badge-infra',
                icon: 'construction',
                label: 'Infrastructure'
            },
            'Environment': {
                cls: 'badge-env',
                icon: 'eco',
                label: 'Environment'
            },
            'Environmental': {
                cls: 'badge-env',
                icon: 'eco',
                label: 'Environment'
            },
        };
        const b = labels[category] || {
            cls: 'badge-pending',
            icon: 'help',
            label: category
        };
        return `<span class="badge ${b.cls}"><span class="material-symbols-outlined">${b.icon}</span>${Utils.esc(b.label)}</span>`;
    },

    // Placeholder image for broken/missing photos
    photoPlaceholder() {
        return `<div class="table-photo-placeholder"><span class="material-symbols-outlined">image</span></div>`;
    },

    // Show toast notification
    showToast(message, type = 'info', duration = 3000) {
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        const icons = {
            success: 'check_circle',
            error: 'error',
            info: 'info'
        };
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        // message is plain text (it often carries server/API messages).
        toast.innerHTML = `<span class="material-symbols-outlined" style="font-size:18px">${icons[type] || 'info'}</span>${Utils.esc(message)}`;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.animation = 'none';
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    },

    // Debounce
    debounce(fn, delay = 300) {
        let t;
        return (...args) => {
            clearTimeout(t);
            t = setTimeout(() => fn(...args), delay);
        };
    },

    // Get URL param
    getParam(name) {
        return new URLSearchParams(window.location.search).get(name);
    },

    // Compose a citizen's home address from its separate parts
    // (street, purok, barangay, city, province), skipping blank fields.
    fullAddress(citizen) {
        if (!citizen) return '—';
        const parts = [citizen.street, citizen.purok, citizen.barangay, citizen.city, citizen.province]
            .map(p => (p || '').trim())
            .filter(Boolean);
        return parts.length ? parts.join(', ') : '—';
    },

    // ── Office report helpers ─────────────────────────────────────────
    // The API stores the canonical status 'Assigned to Office'; the office
    // pages show the short label 'Assigned'. apiStatusValue() is the exact
    // inverse, used when posting a status change back to the API.
    officeStatusLabel(status) {
        const s = String(status || '');
        return s === 'Assigned to Office' ? 'Assigned' : s;
    },

    apiStatusValue(label) {
        const s = String(label || '');
        return s === 'Assigned' ? 'Assigned to Office' : s;
    },

    // The settings every page needs, cached by App.loadSettings (js/app.js).
    settings() {
        try { return JSON.parse(localStorage.getItem('cw_settings')) || {}; } catch (e) { return {}; }
    },

    // Format an API timestamp as e.g. 'May 21, 2026' / '9:20 AM', in the
    // formats chosen in Settings → General.
    shortDate(str) {
        if (!str) return '—';
        const d = new Date(str);
        if (isNaN(d)) return String(str);
        const [y, m, day] = [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')];
        switch (Utils.settings().date_format) {
            case 'mdy': return `${m}/${day}/${y}`;
            case 'dmy': return `${day}/${m}/${y}`;
            case 'iso': return `${y}-${m}-${day}`;
            default: return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
        }
    },

    shortTime(str) {
        if (!str) return '';
        const d = new Date(str);
        if (isNaN(d)) return '';
        return Utils.settings().time_format === '24' ?
            d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) :
            d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', hour12: true });
    },

    // Download a file from the API (a plain link cannot send the token).
    async download(url, params = {}) {
        try {
            const qs = new URLSearchParams(params).toString();
            const res = await fetch(url + (qs ? '?' + qs : ''), { headers: Api.headers() });
            if (!res.ok) {
                const json = await Api._handle(res);
                if (json) Utils.showToast(json.message || 'Download failed.', 'error');
                return false;
            }
            const name = /filename="?([^";]+)"?/.exec(res.headers.get('Content-Disposition') || '');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await res.blob());
            link.download = name ? name[1] : 'download.csv';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 10000);
            return true;
        } catch (e) {
            Utils.showToast('Download failed. Check your connection.', 'error');
            return false;
        }
    },

    // The date a report was handed to an office (its 'Assigned to Office'
    // activity), falling back to the submission date.
    assignedDate(r) {
        const acts = (r && (r.activityLog || r.activities)) || [];
        const a = acts.find(x => x && x.status === 'Assigned to Office');
        return this.shortDate((a && a.timestamp) || r.submittedAt || r.created_at);
    },

    // Flatten one report from GET /api/admin/citizen-reports into the shape
    // every office list page renders.
    officeReport(r) {
        r = r || {};
        const submittedAt = r.submittedAt || r.created_at || null;
        const resolvedAt = r.resolvedAt || r.resolved_at || null;
        return {
            id: r.id != null ? r.id : null,
            ref: r.referenceNumber || r.reference_number || (r.id != null ? String(r.id) : ''),
            issue: r.issue || r.concern || 'Report',
            category: r.category || '',
            barangay: r.barangay || '—',
            priority: r.priority || 'Medium',
            status: this.officeStatusLabel(r.status),
            rawStatus: r.status || '',
            date: this.shortDate(submittedAt),
            time: this.shortTime(submittedAt),
            dateAssigned: this.assignedDate(r),
            dateResolved: this.shortDate(resolvedAt),
            imageUrl: r.imageUrl || r.photo_url || null,
            assignedBy: r.assignedOffice || '',
            lat: (r.latitude != null ? parseFloat(r.latitude) : (r.lat != null ? parseFloat(r.lat) : null)),
            lng: (r.longitude != null ? parseFloat(r.longitude) : (r.lng != null ? parseFloat(r.lng) : null)),
            submittedAt: submittedAt,
            resolvedAt: resolvedAt,
            dueAt: r.dueAt || null,
            overdueDays: Number(r.overdueDays) || 0,
            conditionTags: Array.isArray(r.conditionTags) ? r.conditionTags : [],
            fullAddress: r.fullAddress || null,
            street: r.street || null,
            purok: r.purok || null,
            city: r.city || 'Digos City',
        };
    },

    // Fetch EVERY report matching `params` (e.g. { status: 'Approved' }),
    // following the API's pages. Asking for one page of 200/500 rows silently
    // hid the rest. Returns an array, or throws when a page cannot be loaded.
    async fetchAllReports(params = {}) {
        const rows = [];
        const seen = new Set();
        let page = 1;
        let lastPage = 1;
        do {
            const json = await Api.get('/api/admin/citizen-reports', { ...params, limit: 500, page: page });
            if (!json || !json.success) throw new Error((json && json.message) || 'API error');
            const d = json.data || {};
            // A report submitted between two page requests shifts the pages,
            // so the same row can come back twice.
            (Array.isArray(d.data) ? d.data : []).forEach(r => {
                if (!seen.has(r.id)) { seen.add(r.id); rows.push(r); }
            });
            lastPage = Number(d.last_page) || 1;
            page++;
        } while (page <= lastPage && page <= 50); // hard stop: 25k rows
        return rows;
    },

    // Fetch every report assigned to the signed-in office (the API scopes
    // CEO/CENRO users to their own office), paging through all pages.
    // Never substitutes sample data: on failure it returns
    // { reports: [], live: false, error } so the caller can show an error
    // state. The argument is ignored (kept so existing callers don't break).
    async fetchOfficeReports(_unusedSampleRows) {
        if (typeof Api === 'undefined' || !Api.token()) {
            return { reports: [], live: false, error: 'You are not signed in.' };
        }
        try {
            const rows = [];
            let page = 1;
            let lastPage = 1;
            do {
                const json = await Api.get('/api/admin/citizen-reports', { limit: 500, page: page });
                if (json === null) {
                    return { reports: [], live: false, error: 'Your session has expired.' };
                }
                if (!json || !json.success) {
                    return { reports: [], live: false, error: (json && json.message) || 'Could not load reports.' };
                }
                const d = json.data || {};
                const batch = Array.isArray(d.data) ? d.data : (Array.isArray(d) ? d : []);
                rows.push(...batch);
                lastPage = Number(d.last_page) || 1;
                page++;
            } while (page <= lastPage && page <= 50); // hard stop: 25k rows
            return { reports: rows.map(r => Utils.officeReport(r)), live: true };
        } catch (e) {
            console.error('Office reports load failed:', e);
            return { reports: [], live: false, error: 'Could not reach the server. Check your connection.' };
        }
    },

    // Shared error/empty row for office list tables when fetchOfficeReports
    // returns live: false.
    officeLoadErrorRow(colspan, message) {
        return `<tr><td colspan="${Number(colspan) || 1}" style="text-align:center;padding:40px;color:var(--gray-500);">` +
            `<span class="material-symbols-outlined" style="font-size:36px;display:block;margin-bottom:8px">wifi_off</span>` +
            `Could not load reports. ${Utils.esc(message || '')}</td></tr>`;
    },

    // Format relative time
    relativeTime(minutesAgo) {
        if (minutesAgo < 1) return 'just now';
        // '1 minute ago' / '1 day ago', not '1 minutes' / '1 days' (change 160).
        if (minutesAgo < 60) return minutesAgo === 1 ? '1 minute ago' : `${minutesAgo} minutes ago`;
        if (minutesAgo < 120) return '1 hour ago';
        if (minutesAgo < 1440) return `${Math.floor(minutesAgo / 60)} hours ago`;
        const days = Math.floor(minutesAgo / 1440);
        return days === 1 ? '1 day ago' : `${days} days ago`;
    },

    // Page buttons to show: first, last and the pages around the current one
    // (0 = a gap). One button per page ran off the screen on long lists.
    pageNumbers(current, total) {
        const out = [];
        for (let i = 1; i <= total; i++) {
            if (i === 1 || i === total || Math.abs(i - current) <= 1) out.push(i);
            else if (out[out.length - 1] !== 0) out.push(0);
        }
        return out;
    },

    // '3 days overdue' badge, or '' when the report is on time.
    overdueBadge(days) {
        const n = Number(days) || 0;
        return n > 0 ? `<span class="badge badge-overdue"><span class="material-symbols-outlined">alarm</span>${n} day${n === 1 ? '' : 's'} overdue</span>` : '';
    },

    // 'Due Dec 8, 2026' for a report an office is still working on.
    dueText(r) {
        return r && r.dueAt && ['Assigned to Office', 'Assigned', 'In Progress'].includes(r.status) ? 'Due ' + Utils.shortDate(r.dueAt) : '';
    },

    // Fill #performance (Analytics pages) from GET /api/analytics/performance.
    async loadPerformance() {
        const el = document.getElementById('performance');
        if (!el) return;
        try {
            const json = await Api.get('/api/analytics/performance');
            if (json === null) return;
            if (!json.success) throw new Error(json.message);
            const d = json.data;
            el.innerHTML = `<table class="da-table"><thead><tr><th scope="col">Office</th><th scope="col" class="num">Open</th><th scope="col" class="num">Overdue</th>
                <th scope="col" class="num">Resolved</th><th scope="col" class="num">Average days to resolve</th><th scope="col" class="num">Resolved on time</th></tr></thead><tbody>` +
                d.offices.map(o => `<tr><th scope="row">${Utils.esc(o.name)}</th><td class="num">${o.open}</td><td class="num">${o.overdue ? `<strong>${o.overdue}</strong>` : 0}</td>
                <td class="num">${o.resolved}</td><td class="num">${o.average_days ?? '—'}</td><td class="num">${o.on_time_percent === null ? '—' : o.on_time_percent + '%'}</td></tr>`).join('') +
                '</tbody></table>';
            document.getElementById('performanceNote').textContent =
                `Target from assignment: High ${d.targets.High}, Medium ${d.targets.Medium}, Low ${d.targets.Low} days.`;
        } catch (e) {
            console.error('Performance load failed:', e);
            el.textContent = 'Could not load the office performance.';
        }
    },

    // Highlight search term
    // Returns HTML: both the text and the query are escaped first.
    highlight(text, query) {
        const safe = Utils.esc(text);
        if (!query) return safe;
        const q = Utils.esc(query);
        const re = new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
        return safe.replace(re, '<mark style="background:#FEF9C3;border-radius:2px">$1</mark>');
    }
};

// ============================================================
// CwForm — small form in a native <dialog>
// ============================================================
//
// CwForm.open({
//   title, submit = 'Save',
//   fields: [{ name, label, type, value, options: [[value, label]], required,
//              maxlength, help }],
//   onSubmit: async values => the API's JSON,
//   onDone:   json => {},      // only after { success: true }
// });
// The dialog stays open, with what was typed, until the server accepts it.
// ============================================================

const CwForm = {
    open({ title, fields, submit = 'Save', onSubmit, onDone }) {
        const esc = v => Utils.esc(v);
        const dlg = document.createElement('dialog');
        dlg.className = 'cw-form';
        dlg.setAttribute('aria-label', title);
        dlg.innerHTML = `<form novalidate>
            <div class="cw-form-title">${esc(title)}</div>
            ${fields.map(f => {
                const attrs = `id="cwf-${esc(f.name)}" name="${esc(f.name)}" class="${f.type === 'select' ? 'form-select' : 'form-input'}"` +
                    (f.required ? ' required' : '') + (f.maxlength ? ` maxlength="${Number(f.maxlength)}"` : '');
                const control = f.type === 'select' ?
                    `<select ${attrs}>${f.options.map(([v, l]) => `<option value="${esc(v)}" ${v === f.value ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>` :
                    f.type === 'textarea' ?
                    `<textarea ${attrs} rows="3">${esc(f.value || '')}</textarea>` :
                    `<input ${attrs} type="${esc(f.type || 'text')}" value="${esc(f.value || '')}" autocomplete="${esc(f.autocomplete || 'off')}" />`;
                return `<div class="form-group"><label class="form-label" for="cwf-${esc(f.name)}">${esc(f.label)}</label>${control}` +
                    (f.help ? `<div class="cw-form-help">${esc(f.help)}</div>` : '') + '</div>';
            }).join('')}
            <div class="cw-form-error" role="alert" hidden></div>
            <div class="cw-form-actions">
              <button type="button" class="btn btn-secondary" data-cancel>Cancel</button>
              <button type="submit" class="btn btn-primary">${esc(submit)}</button>
            </div></form>`;
        document.body.appendChild(dlg);

        const form = dlg.querySelector('form');
        const error = dlg.querySelector('.cw-form-error');
        const btn = dlg.querySelector('[type=submit]');
        let busy = false;
        // Remove right away: browsers may delay the dialog's own close event.
        const done = () => { if (dlg.open) dlg.close(); dlg.remove(); };
        const fail = msg => { error.textContent = msg; error.hidden = false; };

        dlg.querySelector('[data-cancel]').addEventListener('click', () => { if (!busy) done(); });
        dlg.addEventListener('cancel', e => { if (busy) e.preventDefault(); });
        dlg.addEventListener('close', done);
        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (busy) return;
            const values = {};
            for (const f of fields) {
                const el = form.elements[f.name];
                // Passwords are never trimmed: a space may be part of them.
                values[f.name] = f.type === 'password' ? el.value : el.value.trim();
                if (f.required && !values[f.name]) {
                    el.focus();
                    return fail(f.label + ' is required.');
                }
            }
            busy = true;
            btn.disabled = true;
            error.hidden = true;
            try {
                const json = await onSubmit(values);
                if (json === null) return; // session expired, redirecting
                if (!json.success) {
                    const first = json.errors && Object.values(json.errors)[0];
                    return fail((first && first[0]) || json.message || 'The change was not saved.');
                }
                done();
                Utils.showToast(json.message || 'Saved.', 'success');
                if (onDone) onDone(json);
            } catch (err) {
                console.error('[CwForm]', err);
                fail('Could not reach the server. Nothing was saved.');
            } finally {
                busy = false;
                btn.disabled = false;
            }
        });
        dlg.showModal();
        return dlg;
    },

    changePassword() {
        const pw = (name, label, autocomplete) => ({ name, label, type: 'password', required: true, maxlength: 200, autocomplete });
        return this.open({
            title: 'Change my password',
            submit: 'Change password',
            fields: [
                pw('current_password', 'Current password', 'current-password'),
                pw('password', 'New password', 'new-password'),
                pw('password_confirmation', 'New password again', 'new-password'),
            ],
            onSubmit: v => Api.put('/api/profile/password', v),
        });
    },
};

// ============================================================
// CwChartTheme — dark-mode colours for Chart.js
// ============================================================
//
// Charts are drawn on <canvas>, so CSS (and the dark theme's CSS variables)
// never reach them: the pages hard-code light-theme axis/grid colours
// (#6B7280 ticks, #F3F4F6 / rgba(0,0,0,.1) grid) and white doughnut borders.
// In dark mode this re-colours every chart from the CSS variables; in light
// mode it restores each chart's own original colours, so the light design is
// unchanged. Applied automatically to new charts (plugin below) and to all
// existing charts when the theme is toggled (App.toggleDarkMode).
// ============================================================

const CwChartTheme = {
    isDark() {
        return document.documentElement.getAttribute('data-theme') === 'dark';
    },

    colors() {
        const cs = getComputedStyle(document.documentElement);
        const v = (name, fallback) => cs.getPropertyValue(name).trim() || fallback;
        return {
            text: v('--gray-500', '#93A4BA'),
            grid: 'rgba(148, 164, 186, 0.15)',
            surface: v('--white', '#1E2330'), // card colour, for doughnut gaps
        };
    },

    apply(chart) {
        const o = chart && chart.options;
        if (!o) return;
        const scales = o.scales || {};

        // Remember the chart's own (light) colours once, to restore them.
        if (!chart.$cwOriginal) {
            const orig = { scales: {}, borders: (chart.data.datasets || []).map(d => d.borderColor) };
            Object.keys(scales).forEach(id => {
                const s = scales[id] || {};
                orig.scales[id] = {
                    tick: s.ticks && s.ticks.color,
                    grid: s.grid && s.grid.color,
                    border: s.border && s.border.color,
                };
            });
            orig.legend = o.plugins && o.plugins.legend && o.plugins.legend.labels && o.plugins.legend.labels.color;
            chart.$cwOriginal = orig;
        }

        const dark = this.isDark();
        const c = this.colors();
        const orig = chart.$cwOriginal;

        Object.keys(scales).forEach(id => {
            const s = scales[id];
            const so = orig.scales[id] || {};
            if (!s) return;
            if (s.ticks) s.ticks.color = dark ? c.text : so.tick;
            if (s.grid) s.grid.color = dark ? c.grid : so.grid;
            if (s.border) s.border.color = dark ? c.grid : so.border;
        });

        if (o.plugins && o.plugins.legend && o.plugins.legend.labels) {
            o.plugins.legend.labels.color = dark ? c.text : orig.legend;
        }

        if (['doughnut', 'pie', 'polarArea'].includes(chart.config.type)) {
            (chart.data.datasets || []).forEach((d, i) => {
                d.borderColor = dark ? c.surface : orig.borders[i];
            });
        }
    },

    refreshAll() {
        if (typeof Chart === 'undefined') return;
        Object.values(Chart.instances || {}).forEach(chart => {
            try {
                this.apply(chart);
                chart.update('none');
            } catch (e) { /* never break a page over chart colours */ }
        });
    },
};

// New charts: re-colour right after creation when the page is in dark mode.
if (typeof Chart !== 'undefined' && Chart.register) {
    Chart.register({
        id: 'cwChartTheme',
        afterInit(chart) {
            if (!CwChartTheme.isDark()) return;
            setTimeout(() => {
                try {
                    CwChartTheme.apply(chart);
                    chart.update('none');
                } catch (e) { /* ignore */ }
            }, 0);
        },
    });
}


// ============================================================
// CwModal — Loading / Success / Error modal system
// ============================================================
//
// Usage:
//   CwModal.loading('Saving changes...')   — show non-dismissible spinner
//   CwModal.success('Done!', 'Report validated successfully.')
//   CwModal.error('Failed', 'Could not reach the server.')
//   CwModal.hide()                         — close whatever is open
//
// Only one modal exists in the DOM at a time (singleton shell).
// ============================================================

const CwModal = (() => {
    const SHELL_ID = 'cwModalShell';
    let _hideTimer = null;

    // ── Ensure the shell exists ───────────────────────────────────────────
    function _ensureShell() {
        if (document.getElementById(SHELL_ID)) return;

        const shell = document.createElement('div');
        shell.id = SHELL_ID;
        shell.innerHTML = `
      <div class="cw-modal-backdrop" id="cwModalBackdrop"></div>
      <div class="cw-modal-wrap" id="cwModalWrap" role="dialog" aria-modal="true">
        <div class="cw-modal-box" id="cwModalBox">
          <div class="cw-modal-icon-wrap" id="cwModalIconWrap"></div>
          <div class="cw-modal-title" id="cwModalTitle"></div>
          <div class="cw-modal-message" id="cwModalMessage"></div>
          <div class="cw-modal-actions" id="cwModalActions"></div>
        </div>
      </div>`;
        document.body.appendChild(shell);

        // Backdrop click closes dismissible modals
        document.getElementById('cwModalBackdrop')
            .addEventListener('click', () => {
                if (document.getElementById(SHELL_ID).dataset.dismissible === 'true') {
                    CwModal.hide();
                }
            });
    }

    // ── Show helper ───────────────────────────────────────────────────────
    function _show({
        variant,
        title,
        message,
        actionLabel,
        onAction,
        dismissible = true
    }) {
        _ensureShell();
        // A hide() just before (e.g. loading → success) must not close the
        // modal we are about to show when its delayed timer fires.
        if (_hideTimer) { clearTimeout(_hideTimer); _hideTimer = null; }
        const shell = document.getElementById(SHELL_ID);
        const iconWrap = document.getElementById('cwModalIconWrap');
        const titleEl = document.getElementById('cwModalTitle');
        const msgEl = document.getElementById('cwModalMessage');
        const actionsEl = document.getElementById('cwModalActions');
        const box = document.getElementById('cwModalBox');

        // Reset classes
        box.className = 'cw-modal-box';

        shell.dataset.dismissible = String(dismissible);

        // ── Variant config ────────────────────────────────────────────────
        const cfg = {
            loading: {
                iconHtml: `<div class="cw-modal-spinner"></div>`,
                boxClass: 'cw-modal-box--loading',
                showActions: false,
            },
            success: {
                iconHtml: `<span class="material-symbols-outlined cw-modal-icon cw-modal-icon--success">check_circle</span>`,
                boxClass: 'cw-modal-box--success',
                showActions: true,
            },
            error: {
                iconHtml: `<span class="material-symbols-outlined cw-modal-icon cw-modal-icon--error">error</span>`,
                boxClass: 'cw-modal-box--error',
                showActions: true,
            },
        } [variant] || cfg.error;

        box.classList.add(cfg.boxClass);
        iconWrap.innerHTML = cfg.iconHtml;
        titleEl.textContent = title || '';
        msgEl.textContent = message || '';
        titleEl.style.display = title ? '' : 'none';
        msgEl.style.display = message ? '' : 'none';

        // Actions
        actionsEl.innerHTML = '';
        if (cfg.showActions) {
            const btn = document.createElement('button');
            btn.className = 'cw-modal-btn';
            btn.textContent = actionLabel || 'OK';
            btn.classList.add(variant === 'success' ? 'cw-modal-btn--success' : 'cw-modal-btn--error');
            btn.addEventListener('click', () => {
                CwModal.hide();
                if (typeof onAction === 'function') onAction();
            });
            actionsEl.appendChild(btn);
        }

        // Animate in
        shell.classList.add('cw-modal--active');
        requestAnimationFrame(() => {
            requestAnimationFrame(() => box.classList.add('cw-modal-box--visible'));
        });
    }

    // ── Public API ────────────────────────────────────────────────────────
    return {
        loading(message = 'Please wait...') {
            _show({
                variant: 'loading',
                message,
                dismissible: false
            });
        },

        success(title, message, {
            actionLabel = 'OK',
            onAction
        } = {}) {
            _show({
                variant: 'success',
                title,
                message,
                actionLabel,
                onAction,
                dismissible: false
            });
        },

        error(title, message, {
            actionLabel = 'Close',
            onAction
        } = {}) {
            _show({
                variant: 'error',
                title,
                message,
                actionLabel,
                onAction,
                dismissible: true
            });
        },

        hide() {
            const shell = document.getElementById(SHELL_ID);
            if (!shell) return;
            const box = document.getElementById('cwModalBox');
            if (box) box.classList.remove('cw-modal-box--visible');
            if (_hideTimer) clearTimeout(_hideTimer);
            _hideTimer = setTimeout(() => {
                _hideTimer = null;
                shell.classList.remove('cw-modal--active');
            }, 220);
        },
    };
})();

// ============================================================
// Skeleton helpers
// ============================================================
//
// Usage:
//   Skeleton.box(width, height, radius)       — returns HTML string
//   Skeleton.text(width)                      — slim text-line placeholder
//   Skeleton.row(cols)                        — table row of skeleton cells
//   Skeleton.tableRows(rowCount, colCount)    — full tbody placeholder
//   Skeleton.card()                           — stat-card placeholder
//   Skeleton.injectTableRows(tbodyId, rows, cols) — inject & auto-remove
//
// Skeletons remove themselves when real content is inserted via
// Skeleton.clear(tbodyId).
// ============================================================

const Skeleton = (() => {
    const box = (w = '100%', h = 14, r = 6) =>
        `<div class="sk-box" style="width:${typeof w === 'number' ? w + 'px' : w};height:${h}px;border-radius:${r}px"></div>`;

    const text = (w = '80%') => box(w, 13, 6);

    const cell = (w = '80%') =>
        `<td><div class="sk-cell">${box(w, 13)}</div></td>`;

    const row = (cols = 6) =>
        `<tr class="sk-row">${Array.from({ length: cols }, (_, i) =>
            cell(i === 0 ? '60%' : i === cols - 1 ? '40%' : '75%')
        ).join('')}</tr>`;

    const tableRows = (rowCount = 5, colCount = 6) =>
        Array.from({
            length: rowCount
        }, () => row(colCount)).join('');

    const card = () => `
    <div class="sk-card">
      ${box('40%', 12)} 
      <div style="margin-top:10px">${box('55%', 28, 4)}</div>
      <div style="margin-top:8px">${text('70%')}</div>
    </div>`;

    const injectTableRows = (tbodyId, rowCount = 5, colCount = 6) => {
        const tbody = document.getElementById(tbodyId);
        if (!tbody) return;
        tbody.innerHTML = tableRows(rowCount, colCount);
    };

    const clear = (tbodyId) => {
        const tbody = document.getElementById(tbodyId);
        if (tbody) {
            tbody.querySelectorAll('.sk-row').forEach(r => r.remove());
        }
    };

    return {
        box,
        text,
        cell,
        row,
        tableRows,
        card,
        injectTableRows,
        clear
    };
})();
// Map pins (Leaflet) are buttons for keyboard and screen-reader users, but
// had no name ("button" only). Give each one a name from its title, its
// tooltip or its popup text (read as plain text, never run as HTML).
if (window.L && L.Marker && L.Marker.addInitHook) {
    L.Marker.addInitHook(function () {
        // After the current script step, so a popup bound right after
        // addTo(map) (marker.addTo(map).bindPopup(...)) is seen too.
        this.on('add', function () { setTimeout(() => nameMarker(this), 0); });
        const nameMarker = function (m) {
            const el = m.getElement && m.getElement();
            if (!el || el.hasAttribute('aria-label')) return;
            // Text pieces joined with ", " (block elements have no spaces
            // between them in textContent).
            const text = c => {
                if (typeof c === 'function') return '';
                const root = c instanceof Element ? c
                    : new DOMParser().parseFromString(String(c || ''), 'text/html').body;
                const walk = root.ownerDocument.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                const parts = [];
                for (let n = walk.nextNode(); n; n = walk.nextNode()) {
                    const t = n.nodeValue.trim();
                    if (t) parts.push(t);
                }
                return parts.join(', ');
            };
            const tip = m.getTooltip && m.getTooltip();
            const pop = m.getPopup && m.getPopup();
            // Leaflet's own default alt text is just "Marker": use it last.
            const alt = m.options.alt && m.options.alt !== 'Marker' ? m.options.alt : '';
            let name = m.options.title
                || (tip && text(tip.getContent())) || (pop && text(pop.getContent())) || alt || '';
            name = name.replace(/\s+/g, ' ').trim().slice(0, 120);
            el.setAttribute('aria-label', name || 'Report on the map');
        };
    });
}

/* ---- Full-screen photo viewer (change 144) ---------------------------------
 * Click or tap any report photo (served from /storage/report-photos/, or an
 * <img data-photo-viewer>) to see it whole and uncropped, with zoom (buttons,
 * mouse wheel, double-click / double-tap, pinch) and dragging when zoomed.
 * Several photos of one report (before / after): previous / next with the
 * arrows, the keyboard or a swipe. Esc, the X or a tap beside the photo closes.
 */
(function () {
    if (window.PhotoViewer) return;
    var PHOTO_RE = /\/storage\/report-photos\/[^\/?#]+$/;
    var MAX = 6;
    var ov, stage, img, countEl, labelEl, openEl, prevBtn, nextBtn, closeBtn;
    var list = [], idx = 0, scale = 1, tx = 0, ty = 0, lastFocus = null, prevOverflow = '';
    var pointers = {}, pinch = null, drag = null, moved = false, lastTap = 0;

    function srcOf(el) { return el.currentSrc || el.src || ''; }
    function visible(el) { return el.offsetWidth > 0 || el.getClientRects().length > 0; }
    function isPhoto(el) {
        if (!el || el.tagName !== 'IMG') return false;
        if (el.hasAttribute('data-photo-viewer')) return true;
        return PHOTO_RE.test(srcOf(el).split('?')[0]);
    }

    function css() {
        var s = document.createElement('style');
        s.textContent =
            'img[src*="/storage/report-photos/"],img[data-photo-viewer]{cursor:zoom-in}' +
            '.pv-overlay{position:fixed;inset:0;z-index:10000;background:rgba(10,14,22,.94);display:none;color:#fff;font-family:inherit}' +
            '.pv-overlay.pv-open{display:block}' +
            '.pv-stage{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;overflow:hidden;touch-action:none;user-select:none;-webkit-user-select:none}' +
            '.pv-img{max-width:100vw;max-height:100vh;max-height:100dvh;object-fit:contain;transform-origin:center center;will-change:transform;-webkit-user-drag:none;cursor:zoom-in}' +
            '.pv-zoomed .pv-img{cursor:grab}' +
            '.pv-anim .pv-img{transition:transform .18s ease}' +
            '.pv-top{position:absolute;top:0;left:0;right:0;display:flex;align-items:center;gap:10px;padding:10px 12px;background:linear-gradient(rgba(0,0,0,.6),rgba(0,0,0,0));pointer-events:none}' +
            '.pv-top>*{pointer-events:auto}' +
            '.pv-count{font-size:14px;font-weight:700;white-space:nowrap}' +
            '.pv-label{font-size:13px;opacity:.9;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
            '.pv-tools{display:flex;gap:6px;margin-left:auto}' +
            '.pv-btn{width:42px;height:42px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;text-decoration:none}' +
            '.pv-btn:hover,.pv-btn:focus-visible{background:rgba(255,255,255,.3);outline:2px solid #fff;outline-offset:1px}' +
            '.pv-btn .material-symbols-outlined{font-size:22px}' +
            '.pv-nav{position:absolute;top:50%;transform:translateY(-50%);width:48px;height:48px}' +
            '.pv-prev{left:10px}.pv-next{right:10px}' +
            '.pv-single .pv-nav,.pv-single .pv-count{display:none}' +
            '@media (max-width:600px){.pv-btn{width:38px;height:38px}.pv-nav{top:auto;bottom:18px;transform:none}}';
        document.head.appendChild(s);
    }

    function btn(cls, icon, label) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'pv-btn ' + cls;
        b.setAttribute('aria-label', label);
        b.title = label;
        b.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">' + icon + '</span>';
        return b;
    }

    function build() {
        css();
        ov = document.createElement('div');
        ov.className = 'pv-overlay';
        ov.setAttribute('role', 'dialog');
        ov.setAttribute('aria-modal', 'true');
        ov.setAttribute('aria-label', 'Photo viewer');
        stage = document.createElement('div');
        stage.className = 'pv-stage';
        img = document.createElement('img');
        img.className = 'pv-img';
        img.alt = '';
        img.draggable = false;
        stage.appendChild(img);

        var top = document.createElement('div');
        top.className = 'pv-top';
        countEl = document.createElement('span');
        countEl.className = 'pv-count';
        countEl.setAttribute('aria-live', 'polite');
        labelEl = document.createElement('span');
        labelEl.className = 'pv-label';
        var tools = document.createElement('div');
        tools.className = 'pv-tools';
        var zOut = btn('pv-zout', 'zoom_out', 'Zoom out');
        var zIn = btn('pv-zin', 'zoom_in', 'Zoom in');
        var fit = btn('pv-fit', 'fit_screen', 'Fit to screen');
        openEl = document.createElement('a');
        openEl.className = 'pv-btn';
        openEl.target = '_blank';
        openEl.rel = 'noopener';
        openEl.setAttribute('aria-label', 'Open the original photo in a new tab');
        openEl.title = 'Open the original photo in a new tab';
        openEl.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>';
        closeBtn = btn('pv-close', 'close', 'Close');
        tools.appendChild(zOut); tools.appendChild(zIn); tools.appendChild(fit);
        tools.appendChild(openEl); tools.appendChild(closeBtn);
        top.appendChild(countEl); top.appendChild(labelEl); top.appendChild(tools);

        prevBtn = btn('pv-nav pv-prev', 'chevron_left', 'Previous photo');
        nextBtn = btn('pv-nav pv-next', 'chevron_right', 'Next photo');
        ov.appendChild(stage); ov.appendChild(top); ov.appendChild(prevBtn); ov.appendChild(nextBtn);
        document.body.appendChild(ov);

        var centre = function () { var r = stage.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
        zIn.onclick = function () { var c = centre(); zoomTo(scale * 1.5, c[0], c[1], true); };
        zOut.onclick = function () { var c = centre(); zoomTo(scale / 1.5, c[0], c[1], true); };
        fit.onclick = function () { reset(true); };
        closeBtn.onclick = close;
        prevBtn.onclick = function () { go(-1); };
        nextBtn.onclick = function () { go(1); };

        stage.addEventListener('wheel', function (e) {
            e.preventDefault();
            zoomTo(scale * (e.deltaY < 0 ? 1.2 : 1 / 1.2), e.clientX, e.clientY, false);
        }, { passive: false });
        stage.addEventListener('dblclick', function (e) { toggleZoom(e.clientX, e.clientY); });
        stage.addEventListener('pointerdown', down);
        stage.addEventListener('pointermove', move);
        stage.addEventListener('pointerup', up);
        stage.addEventListener('pointercancel', up);
        stage.addEventListener('click', function (e) {
            if (e.target === stage && !moved) close();
        });
        ov.addEventListener('keydown', keys);
    }

    function apply(anim) {
        ov.classList.toggle('pv-anim', !!anim);
        ov.classList.toggle('pv-zoomed', scale > 1.001);
        img.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')';
    }

    function clampPan() {
        var w = img.offsetWidth * scale, h = img.offsetHeight * scale;
        var mx = Math.max(0, (w - stage.clientWidth) / 2), my = Math.max(0, (h - stage.clientHeight) / 2);
        tx = Math.min(mx, Math.max(-mx, tx));
        ty = Math.min(my, Math.max(-my, ty));
    }

    function zoomTo(next, cx, cy, anim) {
        next = Math.min(MAX, Math.max(1, next));
        var r = stage.getBoundingClientRect();
        var px = cx - (r.left + r.width / 2), py = cy - (r.top + r.height / 2);
        tx = px - (px - tx) * (next / scale);
        ty = py - (py - ty) * (next / scale);
        scale = next;
        if (scale <= 1.001) { scale = 1; tx = 0; ty = 0; }
        clampPan();
        apply(anim);
    }

    function toggleZoom(cx, cy) {
        if (scale > 1.001) reset(true); else zoomTo(2.5, cx, cy, true);
    }

    function reset(anim) { scale = 1; tx = 0; ty = 0; apply(anim); }

    function dist(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }

    function down(e) {
        if (e.target.closest && e.target.closest('.pv-btn')) return;
        try { stage.setPointerCapture(e.pointerId); } catch (err) { /* not an active pointer */ }
        pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
        var ids = Object.keys(pointers);
        if (ids.length === 1) {
            moved = false;
            drag = { x: e.clientX, y: e.clientY, tx: tx, ty: ty };
        } else if (ids.length === 2) {
            var a = pointers[ids[0]], b = pointers[ids[1]];
            pinch = { d: dist(a, b), s: scale };
            drag = null;
            moved = true;
        }
    }

    function move(e) {
        if (!pointers[e.pointerId]) return;
        pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
        var ids = Object.keys(pointers);
        if (pinch && ids.length >= 2) {
            var a = pointers[ids[0]], b = pointers[ids[1]];
            zoomTo(pinch.s * dist(a, b) / pinch.d, (a.x + b.x) / 2, (a.y + b.y) / 2, false);
        } else if (drag) {
            var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
            if (Math.abs(dx) > 4 || Math.abs(dy) > 4) moved = true;
            if (scale > 1.001) {
                tx = drag.tx + dx; ty = drag.ty + dy;
                clampPan();
                apply(false);
            }
        }
    }

    function up(e) {
        var p = pointers[e.pointerId];
        delete pointers[e.pointerId];
        if (Object.keys(pointers).length < 2) pinch = null;
        if (!drag || !p) { if (!Object.keys(pointers).length) drag = null; return; }
        var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
        // Swipe left / right changes photo when not zoomed.
        if (scale <= 1.001 && list.length > 1 && Math.abs(dx) > 60 && Math.abs(dy) < 80) go(dx < 0 ? 1 : -1);
        // Double-tap to zoom on touch screens (dblclick is not reliable there).
        if (e.pointerType === 'touch' && !moved) {
            var now = Date.now();
            if (now - lastTap < 300) { toggleZoom(e.clientX, e.clientY); lastTap = 0; } else lastTap = now;
        }
        drag = null;
    }

    function keys(e) {
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
        else if (e.key === '+' || e.key === '=') { var r = stage.getBoundingClientRect(); zoomTo(scale * 1.5, r.left + r.width / 2, r.top + r.height / 2, true); }
        else if (e.key === '-') { var q = stage.getBoundingClientRect(); zoomTo(scale / 1.5, q.left + q.width / 2, q.top + q.height / 2, true); }
        else if (e.key === '0') reset(true);
        else if (e.key === 'Tab') {
            // Keep keyboard focus inside the viewer.
            var f = Array.prototype.filter.call(ov.querySelectorAll('button,a'), visible);
            if (!f.length) return;
            var i = f.indexOf(document.activeElement);
            e.preventDefault();
            f[(i + (e.shiftKey ? f.length - 1 : 1)) % f.length].focus();
        }
    }

    function show() {
        var item = list[idx];
        reset(false);
        img.src = item.src;
        img.alt = item.label || 'Report photo';
        openEl.href = item.src;
        countEl.textContent = (idx + 1) + ' / ' + list.length;
        labelEl.textContent = item.label || '';
        ov.classList.toggle('pv-single', list.length < 2);
    }

    function go(step) {
        if (list.length < 2) return;
        idx = (idx + step + list.length) % list.length;
        show();
    }

    function groupFor(el) {
        // A details page shows one report: every photo on it belongs together.
        // Elsewhere (lists, maps) only the photos next to the clicked one.
        var scope = /report-details/.test(location.pathname) ? document
            : (el.closest('tr, li, [role="dialog"], .modal, .modal-content, .leaflet-popup-content, .report-card') || null);
        var seen = {}, out = [];
        var add = function (im) {
            var s = srcOf(im);
            if (!s || seen[s]) return;
            seen[s] = 1;
            out.push({ src: s, label: im.getAttribute('alt') || '' });
        };
        if (scope) Array.prototype.forEach.call(scope.querySelectorAll('img'), function (im) {
            if (isPhoto(im) && visible(im)) add(im);
        });
        if (!seen[srcOf(el)]) add(el);
        return out;
    }

    function open(el) {
        if (!ov) build();
        list = groupFor(el);
        idx = Math.max(0, list.map(function (x) { return x.src; }).indexOf(srcOf(el)));
        lastFocus = document.activeElement;
        prevOverflow = document.documentElement.style.overflow;
        document.documentElement.style.overflow = 'hidden';
        ov.classList.add('pv-open');
        show();
        closeBtn.focus();
    }

    function close() {
        if (!ov) return;
        ov.classList.remove('pv-open');
        document.documentElement.style.overflow = prevOverflow;
        pointers = {}; pinch = null; drag = null;
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    // Capture phase, so a click on a photo inside a clickable row opens the
    // viewer instead of the row's own action.
    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!isPhoto(t) || (ov && ov.contains(t))) return;
        e.preventDefault();
        e.stopPropagation();
        open(t);
    }, true);

    window.PhotoViewer = { open: open, close: close };
})();

/* ---- Phone tables (change 146) ---------------------------------------------
 * On phones .data-table rows are cards (css/tables.css). Each cell gets its
 * column name from the table head as data-label; tables filled in later by
 * the page's own script are labelled as soon as their rows appear.
 */
(function () {
    function label(table) {
        var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
            return (th.textContent || '').replace(/\s+/g, ' ').trim();
        });
        if (!heads.length) return;
        // Pin an "Actions" column to the right on wide screens (change 162).
        var hasActions = /^actions?$/i.test(heads[heads.length - 1]);
        if (hasActions !== table.hasAttribute('data-actions')) table.toggleAttribute('data-actions', hasActions);
        Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (tr) {
            var col = 0;
            Array.prototype.forEach.call(tr.children, function (td) {
                var h = (td.colSpan || 1) > 1 ? '' : (heads[col] || '');
                if (td.getAttribute('data-label') !== h) td.setAttribute('data-label', h);
                col += td.colSpan || 1;
            });
        });
    }
    var queued = false;
    function run() {
        queued = false;
        // .da-table: Analytics daily table and Office performance (change 150).
        Array.prototype.forEach.call(document.querySelectorAll('table.data-table, table.da-table'), label);
    }
    function start() {
        run();
        new MutationObserver(function () {
            if (!queued) { queued = true; requestAnimationFrame(run); }
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
