// \u2500\u2500 TOAST UTILITY \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * showLivreurToast — Show a brief notification toast in the bottom-right corner.
 * @param {string} msg   Text to display
 * @param {string} type  'success' (green check) or 'error' (red cross)
 */
function showLivreurToast(msg, type) {
    type = type || 'success';
    const c = document.getElementById('toastContainer');
    if (!c) return;
    const t = document.createElement('div');
    t.className = 'toast ' + type;
    t.innerHTML = '<span class="toast-icon">' + (type === 'success' ? '✅' : '❌') + '</span><span class="toast-message">' + msg + '</span>';
    c.appendChild(t);
    setTimeout(function () { t.style.animation = 'slideInToast .3s ease reverse'; setTimeout(function () { t.remove(); }, 300); }, 4000);
}

// ── GENERAL UTILITY HELPERS ───────────────────────────────────────────────────────────────────
/**
 * esc — HTML-escape a string to prevent XSS when inserting into innerHTML.
 * @param  {*}      s  Value to escape (coerced to string)
 * @return {string}    Escaped string safe for HTML insertion
 */
/**
 * esc — HTML-escape a value to prevent XSS when inserting into innerHTML.
 * @param  {*}      s  Value to escape (coerced to string)
 * @return {string}    Safe HTML string
 */
function esc(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
/**
 * fmtDate — Format a MySQL datetime string as a human-readable French locale string.
 * @param  {string} str  ISO-ish datetime from DB (e.g. '2024-03-10 14:30:00')
 * @return {string}      Formatted string like '10/03/2024 14:30'
 */
/**
 * fmtDate — Format a MySQL datetime into a human-readable French locale string.
 * @param  {string} str  MySQL datetime (e.g. '2024-03-10 14:30:00')
 * @return {string}      Formatted like '10/03/2024 14:30'
 */
function fmtDate(str) {
    if (!str) return '';
    const d = new Date(str.replace(' ', 'T'));
    return d.toLocaleDateString('fr-FR') + ' ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}

// \u2500\u2500 TAB NAVIGATION \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * switchTab — Activate a dashboard tab panel and deactivate all others.
 * Also triggers loadHistory() when the user switches to the history tab.
 * @param {string}   tabId  ID of the panel to show
 * @param {HTMLElement} btn  The tab button that was clicked
 */
function switchTab(tabId, btn) {
    document.querySelectorAll('.tab, .lv-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById(tabId).classList.add('active');
    if (tabId === 'tab-history') loadHistory();
}

// \u2500\u2500 CARD RENDERER FUNCTIONS \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * renderMineCard — Build HTML for an order currently assigned to this livreur.
 * Includes client contact info and a confirm-delivery button.
 * @param  {Object} o  Order object from poll.mine
 * @return {string}    HTML string
 */
function renderMineCard(o) {
    const phone = o.telephone ? ' — 📞 ' + esc(o.telephone) : '';
    return `<div class="ocard mine" id="ocard-${o.id_commande}">
        <div class="ocard-head">
            <div class="ocard-meta">
                <div class="ocard-id">#${o.id_commande}</div>
                <div class="ocard-time">${fmtDate(o.date_commande)}</div>
                <div class="ocard-client">👤 ${esc(o.prenom + ' ' + o.nom)}${phone}</div>
                <div class="ocard-addr">📍 ${esc(o.adresse || '—')}</div>
            </div>
            <div class="ocard-right">
                <span class="badge purple">En cours</span>
                <span class="ocard-total">${parseFloat(o.total).toFixed(2)} DH</span>
                <button class="btn-deliver" onclick="deliverOrder(${o.id_commande}, this)">✅ Terminer</button>
            </div>
        </div>
    </div>`;
}
/**
 * renderOpenCard — Render an HTML card for an unassigned order available to accept.
 * @param  {Object} o  Order row from poll.open array
 * @return {string}    HTML string
 */
/**
 * renderOpenCard — Build HTML for an unassigned order available to accept.
 * @param  {Object} o  Order object from poll.open
 * @return {string}    HTML string
 */
function renderOpenCard(o) {
    return `<div class="ocard open" id="ocard-${o.id_commande}">
        <div class="ocard-head">
            <div class="ocard-meta">
                <div class="ocard-id">#${o.id_commande}</div>
                <div class="ocard-time">${fmtDate(o.date_commande)}</div>
                <div class="ocard-client">👤 ${esc(o.prenom + ' ' + o.nom)}</div>
                <div class="ocard-addr">📍 ${esc(o.adresse || '—')}</div>
            </div>
            <div class="ocard-right">
                <span class="badge warning">En attente</span>
                <span class="ocard-total">${parseFloat(o.total).toFixed(2)} DH</span>
                <button class="btn-accept" onclick="acceptOrder(${o.id_commande}, this)">🛠️ Accepter</button>
            </div>
        </div>
    </div>`;
}
/**
 * renderHistoryCard — Render an HTML card for a completed delivery in the history tab.
 * @param  {Object} o  Delivery history row (includes date_livraison)
 * @return {string}    HTML string
 */
/**
 * renderHistoryCard — Build HTML for a completed delivery in the history tab.
 * @param  {Object} o  Delivery history row (includes date_livraison)
 * @return {string}    HTML string
 */
function renderHistoryCard(o) {
    const delivDate = o.date_livraison
        ? `<div class="ocard-addr" style="color:#28A745;font-weight:600">Terminée le ${fmtDate(o.date_livraison)}</div>` : '';
    return `<div class="ocard done">
        <div class="ocard-head">
            <div class="ocard-meta">
                <div class="ocard-id">#${o.id_commande}</div>
                <div class="ocard-time">Demande créée le ${fmtDate(o.date_commande)}</div>
                <div class="ocard-client">👤 ${esc(o.prenom + ' ' + o.nom)}</div>
                ${delivDate}
            </div>
            <div class="ocard-right">
                <span class="badge green">Terminée</span>
                <span class="ocard-total">${parseFloat(o.total).toFixed(2)} DH</span>
            </div>
        </div>
    </div>`;
}

// ── STATS BAR ─────────────────────────────────────────────────────────────────────────────
/**
 * updateStats — Refresh the three counter values in the stats bar and update tab labels.
 * @param {number} openCount      Number of unassigned open orders
 * @param {number} mineCount      Number of orders assigned to this livreur
 * @param {number} deliveredCount Total deliveries completed by this livreur
 */
/**
 * updateStats — Refresh the three counter values in the stats bar and update tab labels.
 * @param {number} openCount      Unassigned open orders
 * @param {number} mineCount      Orders assigned to this livreur currently in progress
 * @param {number} deliveredCount Total deliveries completed by this livreur
 */
function updateStats(openCount, mineCount, deliveredCount) {
    const vals = document.querySelectorAll('.s-val');
    if (vals[0]) vals[0].textContent = openCount;
    if (vals[1]) vals[1].textContent = mineCount;
    if (vals[2]) vals[2].textContent = deliveredCount;

    const heroOpen  = document.getElementById('dashOpenCount');
    const heroMine  = document.getElementById('dashMineCount');
    const heroDone  = document.getElementById('dashDoneCount');
    if (heroOpen) heroOpen.textContent = openCount;
    if (heroMine) heroMine.textContent = mineCount;
    if (heroDone) heroDone.textContent = deliveredCount;

    const countBadges = document.querySelectorAll('.lv-tab-count');
    if (countBadges[0]) countBadges[0].textContent = (openCount + mineCount);
    if (countBadges[1]) countBadges[1].textContent = deliveredCount;
}

// \u2500\u2500 RENDER ACTIVE PANEL \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * renderActivePanel — Re-render the "En cours" tab content from fresh poll data.
 * Shows assigned orders (mine) first, then available open orders.
 * @param {Object} data  Response from poll action ({mine, open, delivered})
 */
function renderActivePanel(data) {
    const panel = document.getElementById('tab-active');
    if (!panel) return;
    const mine = data.mine || [];
    const open = data.open || [];
    let html = '';
    if (mine.length) {
        html += '<h2 class="section-title">🛠️ Mes interventions assignées</h2><div class="order-list" style="margin-bottom:1.5rem">';
        mine.forEach(o => { html += renderMineCard(o); });
        html += '</div>';
    }
    if (open.length) {
        html += '<h2 class="section-title">📋 Demandes d\'intervention disponibles</h2><div class="order-list">';
        open.forEach(o => { html += renderOpenCard(o); });
        html += '</div>';
    }
    if (!mine.length && !open.length) {
        html = '<div class="empty-state"><span>🛠️</span><p>Aucune demande d\'intervention disponible pour le moment.</p></div>';
    }
    panel.innerHTML = html;
    updateStats(open.length, mine.length, data.delivered || 0);
}

// \u2500\u2500 AUTO-POLLING (every 20 seconds) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
let _lastOpenIds = null;

/**
 * pollOrders — Fetch current order state and refresh the dashboard.
 * Detects newly appeared orders by comparing IDs to the previous poll snapshot
 * and fires a toast notification when new orders are available.
 */
async function pollOrders() {
    try {
        const r = await fetch('index.php?action=poll', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: '{}'
        });
        if (!r.ok) return;
        const data = await r.json();
        if (!data.ok) return;

        // Notify on newly appeared open orders
        const currentIds = (data.open || []).map(o => String(o.id_commande)).sort().join(',');
        if (_lastOpenIds !== null && currentIds !== _lastOpenIds) {
            const prev = new Set(_lastOpenIds ? _lastOpenIds.split(',').filter(Boolean) : []);
            const newOnes = (data.open || []).filter(o => !prev.has(String(o.id_commande)));
            if (newOnes.length) showLivreurToast('📋 ' + newOnes.length + ' nouvelle(s) demande(s) d\'intervention disponible(s) !', 'success');
        }
        _lastOpenIds = currentIds;

        renderActivePanel(data);
    } catch (e) {}
}

// \u2500\u2500 HISTORY TAB (lazy-loaded on tab click) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * loadHistory — Fetch and render the last 30 completed interventions (lazy load on tab click).
 */
async function loadHistory() {
    const panel = document.getElementById('tab-history');
    if (!panel) return;
    panel.innerHTML = '<div class="empty-state"><span>⏳</span><p>Chargement...</p></div>';
    try {
        const r = await fetch('index.php?action=history', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: '{}'
        });
        const data = await r.json();
        if (!data.ok) { panel.innerHTML = '<div class="empty-state"><span>❌</span><p>Erreur de chargement.</p></div>'; return; }
        const hist = data.history || [];
        panel.innerHTML = hist.length
            ? '<div class="order-list">' + hist.map(renderHistoryCard).join('') + '</div>'
            : '<div class="empty-state"><span>📜</span><p>Vous n\'avez pas encore terminé d\'interventions.</p></div>';
    } catch (e) {
        panel.innerHTML = '<div class="empty-state"><span>❌</span><p>Erreur réseau.</p></div>';
    }
}

// \u2500\u2500 ORDER ACTIONS \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * acceptOrder — Assign an open order to this livreur and refresh the dashboard.
 * @param {number}          id   Order ID (id_commande)
 * @param {HTMLButtonElement} btn The accept button
 */
function acceptOrder(id, btn) {
    btn.disabled = true; btn.textContent = '...';
    fetch('index.php?action=accept', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id_commande: id })
    })
    .then(r => r.json())
    .then(d => {
        if (d.ok) {
            showLivreurToast('Demande #' + id + ' acceptee et assignee !', 'success');
            pollOrders();
        } else {
            showLivreurToast(d.error || 'Erreur', 'error');
            btn.disabled = false; btn.textContent = '🛠️ Accepter';
        }
    })
    .catch(() => { showLivreurToast('Erreur réseau', 'error'); btn.disabled = false; btn.textContent = '🛠️ Accepter'; });
}

// (mark as delivered \u2014 see deliverOrder() below)
/**
 * deliverOrder — Mark an in-progress order as delivered after user confirmation.
 * @param {number}          id   Order ID (id_commande)
 * @param {HTMLButtonElement} btn The deliver button
 */
function deliverOrder(id, btn) {
    if (!confirm('Confirmer la fin de l\'intervention #' + id + ' ?')) return;
    btn.disabled = true; btn.textContent = '...';
    fetch('index.php?action=deliver', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id_commande: id })
    })
    .then(r => r.json())
    .then(d => {
        if (d.ok) {
            showLivreurToast('Intervention #' + id + ' terminee avec succes !', 'success');
            pollOrders();
        } else {
            showLivreurToast(d.error || 'Erreur', 'error');
            btn.disabled = false; btn.textContent = '✅ Terminer';
        }
    })
    .catch(() => { showLivreurToast('Erreur réseau', 'error'); btn.disabled = false; btn.textContent = '✅ Terminer'; });
}

// \u2500\u2500 LOGIN FORM \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * _livFieldErr — Mark an input as invalid and display an inline error message.
 * @param {HTMLInputElement} inp  Input to mark
 * @param {string}           msg  Error text to show
 */
function _livFieldErr(inp, msg) {
    inp.classList.add('field-invalid');
    let span = inp.parentNode.querySelector('.field-error-msg');
    if (!span) { span = document.createElement('span'); span.className = 'field-error-msg'; inp.after(span); }
    span.textContent = msg; span.classList.add('show');
}
/** _livClearErrs — Clear all field error states in a form. */
/** _livClearErrs — Remove all inline field errors inside a form element. */
function _livClearErrs(form) {
    form.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
    form.querySelectorAll('.field-error-msg').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
}

const livreurLoginForm = document.getElementById('technicienLoginForm');
if (livreurLoginForm) {
    livreurLoginForm.addEventListener('submit', async e => {
        e.preventDefault();
        _livClearErrs(livreurLoginForm);

        const emailEl = livreurLoginForm.querySelector('input[name="email"]');
        const passEl  = livreurLoginForm.querySelector('input[name="password"]');
        const email   = emailEl.value.trim();
        const pass    = passEl.value;

        let valid = true;
        if (!email) {
            _livFieldErr(emailEl, "L'adresse email est obligatoire."); valid = false;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) {
            _livFieldErr(emailEl, "L'adresse email n'est pas valide."); valid = false;
        }
        if (!pass) {
            _livFieldErr(passEl, 'Le mot de passe est obligatoire.'); valid = false;
        }
        if (!valid) return;

        const btn   = livreurLoginForm.querySelector('button[type="submit"]');
        btn.disabled = true; btn.textContent = 'Connexion...';
        try {
            const r = await fetch('index.php?action=login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ email, password: pass })
            });
            const d = await r.json();
            if (d.ok) {
                window.location.reload();
            } else {
                showLivreurToast(d.error, 'error');
                btn.disabled = false; btn.textContent = 'Se connecter';
            }
        } catch { btn.disabled = false; btn.textContent = 'Se connecter'; }
    });
}

// \u2500\u2500 BOOTSTRAP: start polling on dashboard load \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
if (document.getElementById('tab-active')) {
    pollOrders();
    setInterval(pollOrders, 20000);
}

