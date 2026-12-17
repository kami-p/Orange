    /**
     * updateStatus — AJAX-update an order's status and redraw its color badge inline.
     * @param {number}          id   Order ID (id_commande)
     * @param {HTMLSelectElement} sel The <select> element whose value changed
     */
    function updateStatus(id, sel) {
        const orig = sel.dataset.orig || sel.querySelector('[selected]')?.value || sel.value;
        fetch('index.php?action=update_status', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: id, statut: sel.value })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Update badge in the same row if present
                const cell = document.querySelector('.badge-cell-' + id);
                if (cell) {
                    const map = { en_attente:'⏳ En attente', en_traitement:'🔧 En traitement', terminee:'✅ Terminée', annulee:'❌ Annulée' };
                    const colors = { en_attente:'#f59e0b', en_traitement:'#8b5cf6', terminee:'#10b981', annulee:'#ef4444' };
                    cell.innerHTML = `<span style="display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:20px;font-size:.75rem;font-weight:700;color:#fff;background:${colors[sel.value]};white-space:nowrap">${map[sel.value]}</span>`;
                }
            } else {
                alert('Erreur: ' + (d.error || 'Impossible de mettre à jour'));
                sel.value = orig;
            }
        })
        .catch(() => { alert('Erreur réseau'); sel.value = orig; });
        sel.dataset.orig = sel.value;
    }

    // Toggle produit/service visibility

    /**
     * deleteClient — Confirm and AJAX-delete a client account, then remove its table row.
     * @param {number}          id   Client ID (id_client)
     * @param {HTMLButtonElement} btn The delete button (disabled during request)
     */
    function deleteClient(id, btn) {
        if (!confirm('Supprimer ce client ? Cette action est irréversible.')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_client', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_client: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                document.getElementById('client-' + id)?.remove();
            } else {
                alert(d.error || 'Impossible de supprimer.');
                btn.disabled = false;
            }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    /**
     * showTab — Switch the active menu management tab (Produits | Services | Promotions).
     * @param {string}          tabId  ID of the tab panel to show
     * @param {HTMLButtonElement} btn  The tab button that was clicked (gets .active class)
     */
    function showTab(tabId, btn) {
        document.querySelectorAll('#menuTabs .stab').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        ['tab-produit','tab-service'].forEach(t => {
            document.getElementById(t).style.display = t === tabId ? '' : 'none';
        });
    }

    /**
     * createTechnicien — Validate, submit and render a new technicien.
     * Injects the new row directly into the techniciens table on success.
     */
    function createTechnicien() {
        const nom    = document.getElementById('tcNom').value.trim();
        const prenom = document.getElementById('tcPrenom').value.trim();
        const phone  = document.getElementById('tcPhone').value.trim();
        const email  = document.getElementById('tcEmail').value.trim();
        const pass   = document.getElementById('tcPass').value.trim();
        const zone   = document.getElementById('tcSecteur').value.trim();
        const errEl  = document.getElementById('lvError');
        const btn    = document.getElementById('lvCreateBtn');
        errEl.style.display = 'none';
        if (!nom || !prenom || !email || !pass) { 
            errEl.textContent = 'Nom, prénom, email et mot de passe sont requis.'; 
            errEl.style.display = 'block'; 
            return; 
        }
        btn.disabled = true; btn.textContent = '...';
        fetch('index.php?action=create_technicien', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ nom, prenom, telephone: phone, email, password: pass, zone })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Add row to table
                const tbody = document.querySelector('#techniciensTable') || null;
                if (tbody) {
                    const today = new Date().toLocaleDateString('fr-FR');
                    const tr = document.createElement('tr');
                    tr.id = 'lv-' + d.id;
                    tr.innerHTML = `<td style="color:#aaa">${d.id}</td><td>${nom}</td><td>${prenom}</td><td>${phone||'—'}</td><td style="font-weight:600">${email}</td><td>${zone||'—'}</td><td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700">0</span></td><td style="font-size:.78rem;color:#aaa">${today}</td><td><button class="icon-btn del-btn" onclick="deleteTechnicien(${d.id},this)" title="Supprimer">🗑️</button></td>`;
                    tbody.querySelector('tbody')?.appendChild(tr) || tbody.appendChild(tr);
                }
                document.getElementById('tcNom').value = '';
                document.getElementById('tcPrenom').value = '';
                document.getElementById('tcPhone').value = '';
                document.getElementById('tcEmail').value = '';
                document.getElementById('tcPass').value  = '';
                document.getElementById('tcSecteur').value  = '';
            } else {
                errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block';
            }
            btn.disabled = false; btn.textContent = 'Créer';
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Créer'; });
    }

    /**
     * deleteTechnicien — Confirm and AJAX-delete a technicien, then remove its table row.
     * @param {number}          id   Technicien ID
     * @param {HTMLButtonElement} btn The delete button
     */
    function deleteTechnicien(id, btn) {
        if (!confirm('Supprimer ce technicien ?')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_technicien', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id_technicien: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById('lv-' + id)?.remove(); }
            else { alert(d.error || 'Erreur.'); btn.disabled = false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    /**
     * deleteAvis — Confirm and AJAX-delete a customer review.
     * @param {number}          id   Review ID (id_avis)
     * @param {HTMLButtonElement} btn The delete button
     */
    function deleteAvis(id, btn) {
        if (!confirm('Supprimer cet avis ?')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_avis', {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({id_avis: id})
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById('avis-'+id)?.remove(); }
            else { alert('Erreur: '+(d.error||'Impossible de supprimer')); btn.disabled=false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled=false; });
    }
    /** toggleSidebar — Open or close the mobile navigation menu (adds/removes .open on overlay too). */
    function toggleSidebar(){
        document.getElementById('topnavLinks').classList.toggle('open');
        document.getElementById('sidebarOverlay').classList.toggle('open');
    }
    /** closeSidebar — Force-close the mobile navigation menu. */
    function closeSidebar(){
        document.getElementById('topnavLinks').classList.remove('open');
        document.getElementById('sidebarOverlay').classList.remove('open');
    }
