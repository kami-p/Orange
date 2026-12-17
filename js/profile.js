/**
 * profile.js — Client profile page interactions (Orange Tech)
 *
 * Responsibilities:
 *  - Password field visibility toggle (togglePw)
 *  - Inline form field error display helpers (fieldErr, clearFieldErrs)
 *  - Toast notification system (showProfileToast)
 *  - AJAX form submission: profile update and password change
 *  - Order actions: cancel (cancelOrder), reorder (reorderOrder)
 *  - Avatar photo live preview before upload
 *  - Header button wiring: cart, logout, login, mobile menu
 */

    // ── SVG icons for password visibility toggle buttons ────────────────────────
    // Pre-built as template literals to avoid DOM creation overhead on each click
    const _eyeOpen  = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`;
    const _eyeClose = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;

    /**
     * Toggle a password input between masked and visible, swapping the button icon.
     *
     * @param {string}      id  - The id of the <input type="password"> element
     * @param {HTMLElement} btn - The eye-icon button that was clicked
     */
    function togglePw(id, btn) {
        const inp = document.getElementById(id);
        const reveal = inp.type === 'password';   // true = currently masked → we want to show it
        inp.type = reveal ? 'text' : 'password';
        btn.innerHTML = reveal ? _eyeClose : _eyeOpen;   // Swap icon to reflect the new state
    }

    // ── Field validation helpers ──────────────────────────────────────────────
    /**
     * Mark an input as invalid and display an error message below it.
     * Creates a <span class="field-error-msg"> element on first use; reuses it on
     * subsequent calls so there is never more than one error span per field.
     *
     * @param {HTMLInputElement} inp - The form input that failed validation
     * @param {string}           msg - Human-readable error text to display
     */
    function fieldErr(inp, msg) {
        inp.classList.add('field-invalid');
        let span = inp.closest('.form-group')?.querySelector('.field-error-msg');
        if (!span) {
            span = document.createElement('span');
            span.className = 'field-error-msg';
            const group = inp.closest('.form-group');
            (group || inp).appendChild(span);
        }
        span.textContent = msg;
        span.classList.add('show');
    }

    /**
     * Remove all validation error styling and messages from a form.
     * Called before each submit attempt so stale errors are cleared first.
     *
     * @param {HTMLFormElement} form - The form to reset
     */
    function clearFieldErrs(form) {
        form.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
        form.querySelectorAll('.field-error-msg').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
    }

    /**
     * Basic e-mail format check using a regex (no DNS lookup).
     *
     * @param  {string}  v - Value to test
     * @returns {boolean}
     */
    function isValidEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }

    /**
     * Display a transient toast notification at the top of the page.
     *
     * The toast slides in via CSS animation (profileSlideInToast), stays visible
     * for 8 seconds, then reverses the animation and removes itself from the DOM.
     *
     * @param {string} message - Text to show inside the toast
     * @param {'error'|'success'} type - Controls the icon and CSS modifier class
     */
    function showProfileToast(message, type = 'error') {
        const container = document.getElementById('profileToastContainer');
        const toast = document.createElement('div');
        toast.className = `profile-toast ${type}`;
        // Prepend an icon based on type for quick visual differentiation
        toast.innerHTML = `<span class="profile-toast-icon">${type === 'success' ? '✅' : '❌'}</span><span class="profile-toast-message">${message}</span>`;
        container.appendChild(toast);
        // After 8 s, reverse the slide-in animation then remove the element
        setTimeout(() => {
            toast.style.animation = 'profileSlideInToast 0.3s ease reverse';
            setTimeout(() => toast.remove(), 300);   // Wait for animation to finish
        }, 8000);
    }

    // ── Profile update form — AJAX submit ──────────────────────────────────
    // Intercepts the native form POST, validates fields client-side, then sends
    // the data as multipart/form-data via fetch so the avatar file is included.
    // On success the avatar and display name in the header are updated in-place.
    const profileUpdateForm = document.getElementById('profileUpdateForm');
    if (profileUpdateForm) {
        profileUpdateForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            clearFieldErrs(profileUpdateForm);   // Remove any previous error messages

            // Read current field values
            const prenom = document.getElementById('profilePrenom')?.value.trim() || '';
            const nom    = document.getElementById('profileNom')?.value.trim() || '';
            const tel    = document.getElementById('profileTelephone')?.value.trim() || '';

            // Client-side validation — mirrors the server-side checks in profile.php
            let valid = true;
            if (!prenom) {
                fieldErr(document.getElementById('profilePrenom'), 'Le prénom est obligatoire.'); valid = false;
            } else if (prenom.length < 2) {
                fieldErr(document.getElementById('profilePrenom'), 'Le prénom doit contenir au moins 2 caractères.'); valid = false;
            }
            if (!nom) {
                fieldErr(document.getElementById('profileNom'), 'Le nom est obligatoire.'); valid = false;
            } else if (nom.length < 2) {
                fieldErr(document.getElementById('profileNom'), 'Le nom doit contenir au moins 2 caractères.'); valid = false;
            }
            if (!tel) {
                fieldErr(document.getElementById('profileTelephone'), 'Le numéro de téléphone est obligatoire.'); valid = false;
            } else if (!/^\d{10}$/.test(tel)) {
                fieldErr(document.getElementById('profileTelephone'), 'Le numéro doit contenir exactement 10 chiffres.'); valid = false;
            }
            if (!valid) return;   // Stop here if any field failed validation

            // Disable the submit button and show a loading indicator
            const btn = profileUpdateForm.querySelector('button[type="submit"]');
            const orig = btn.textContent;
            btn.disabled = true; btn.textContent = '⏳ Enregistrement...';
            try {
                // FormData automatically includes the file input for the avatar upload
                const fd = new FormData(profileUpdateForm);
                const r  = await fetch('profile.php?action=update_profile', { method: 'POST', body: fd });
                const d  = await r.json();
                if (d.ok) {
                    showProfileToast('✅ Profil mis à jour avec succès!', 'success');
                    // If a new avatar was uploaded, refresh all avatar <img> elements
                    if (d.photo) {
                        const avatar = document.querySelector('.profile-avatar');
                        // Append timestamp as cache-buster so the browser loads the new image
                        if (avatar) { avatar.src = '../' + d.photo + '?' + Date.now(); avatar.style.display = 'block'; }
                        const previewImg = document.getElementById('formAvatarImg');
                        if (previewImg) { previewImg.src = '../' + d.photo + '?' + Date.now(); previewImg.style.display = 'block'; }
                        const ph = document.querySelector('#formAvatarPreview span');
                        if (ph) ph.style.display = 'none';   // Hide the placeholder icon
                    }
                    // Update the displayed full name without a page reload
                    if (d.name) {
                        const nameEl = document.querySelector('.profile-name');
                        if (nameEl) nameEl.textContent = d.name;
                    }
                } else {
                    showProfileToast('❌ ' + (d.error || 'Erreur lors de la mise à jour'));
                }
            } catch { showProfileToast('❌ Erreur réseau'); }
            btn.disabled = false; btn.textContent = orig;   // Re-enable the button
        });
    }

    // ── Password change form — AJAX submit ────────────────────────────────
    // Sends JSON (not FormData) because there are no file inputs.
    // On success the form is reset so it's ready for another use.
    const pwChangeForm = document.getElementById('pwChangeForm');
    if (pwChangeForm) {
        pwChangeForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            clearFieldErrs(pwChangeForm);   // Remove stale error messages

            const currentPw = document.getElementById('pwCurrent').value;
            const newPw     = document.getElementById('pwNew').value;
            const confirmPw = document.getElementById('pwConfirm').value;

            // Client-side validation (mirrors server rules)
            let valid = true;
            if (!currentPw) {
                fieldErr(document.getElementById('pwCurrent'), 'Le mot de passe actuel est obligatoire.'); valid = false;
            }
            if (!newPw) {
                fieldErr(document.getElementById('pwNew'), 'Le nouveau mot de passe est obligatoire.'); valid = false;
            } else if (newPw.length < 6) {
                fieldErr(document.getElementById('pwNew'), 'Le mot de passe doit contenir au moins 6 caractères.'); valid = false;
            }
            if (!confirmPw) {
                fieldErr(document.getElementById('pwConfirm'), 'Veuillez confirmer le mot de passe.'); valid = false;
            } else if (newPw && newPw !== confirmPw) {
                fieldErr(document.getElementById('pwConfirm'), 'Les mots de passe ne correspondent pas.'); valid = false;
            }
            if (!valid) return;   // Abort if any field is invalid

            // Show loading state while the request is in-flight
            const btn  = pwChangeForm.querySelector('button[type="submit"]');
            const orig = btn.textContent;
            btn.disabled = true; btn.textContent = '⏳ Modification...';
            try {
                // Send as JSON — server-side reads php://input for this action
                const r = await fetch('profile.php?action=change_password', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({current_password: currentPw, new_password: newPw, confirm_password: confirmPw})
                });
                const d = await r.json();
                if (d.ok) {
                    showProfileToast('✅ Mot de passe modifié avec succès!', 'success');
                    pwChangeForm.reset();   // Clear the fields after a successful change
                }
                else { showProfileToast('❌ ' + d.error); }
            } catch { showProfileToast('❌ Erreur réseau'); }
            btn.disabled = false; btn.textContent = orig;
        });

        // ── Live confirm-field match feedback ───────────────────────────────
        // As the user types in the confirm input, immediately show/clear the
        // mismatch error rather than waiting for form submission.
        document.getElementById('pwConfirm').addEventListener('input', function() {
            const newPw = document.getElementById('pwNew').value;
            if (this.value && newPw !== this.value) {
                fieldErr(this, 'Les mots de passe ne correspondent pas.');
            } else {
                // Passwords match (or confirm is empty) — clear the error
                this.classList.remove('field-invalid');
                const span = this.closest('.form-group')?.querySelector('.field-error-msg');
                if (span) { span.textContent = ''; span.classList.remove('show'); }
            }
        });
    }

    /**
     * Switch between profile tabs (orders / profile edit).
     * @param {string} tabName - 'orders' or 'profile'
     */
    function switchProfileTab(tabName) {
        document.querySelectorAll('.profile-nav-item').forEach(item => item.classList.remove('active'));
        document.querySelectorAll('.profile-panel').forEach(panel => panel.classList.remove('active'));
        const navItem = document.querySelector('.profile-nav-item[onclick*="' + tabName + '"]');
        if (navItem) navItem.classList.add('active');
        const panel = document.getElementById('panel-' + tabName);
        if (panel) panel.classList.add('active');
    }

    /**
     * Expand or collapse the order history panel.
     * Toggles the CSS class 'open' on both the button (rotates the arrow icon)
     * and the body element (shows/hides the list via a CSS max-height transition).
     */
    function toggleHistory() {
        const btn  = document.getElementById('historyToggleBtn');
        const body = document.getElementById('historyBody');
        btn.classList.toggle('open');    // Rotates the ▼ arrow when open
        body.classList.toggle('open');   // CSS transition reveals the history list
    }

    /**
     * Cancel a pending order and update the UI optimistically without a page reload.
     *
     * Flow:
     *  1. Show a native confirm dialog — abort if the user clicks Cancel.
     *  2. Disable the button and show a loading indicator.
     *  3. POST to profile.php?action=cancel_order with the order ID as JSON.
     *  4. On success: change the status pill to 'Annulée' and remove the button.
     *  5. On failure: re-enable the button and show an alert with the error.
     *
     * @param {HTMLButtonElement} btn     - The cancel button that was clicked
     * @param {number}            orderId - The commande ID to cancel
     */
    function cancelOrder(btn, orderId) {
        if (!confirm('Annuler la commande #' + orderId + ' ?')) return;   // Require explicit confirmation
        btn.disabled = true;
        btn.textContent = '...';   // Visual loading state while the request is in-flight
        fetch('profile.php?action=cancel_order', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: orderId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                // Update the status pill in-place and remove the cancel button
                const card = btn.closest('.order-card');
                const pill = card.querySelector('.order-status-pill');
                pill.style.background = '#ef4444';   // Red to match the 'annulee' colour
                pill.textContent = '❌ Annulée';
                btn.remove();   // No point keeping the cancel button on a cancelled order
            } else {
                // Server-side rejection (e.g. order already processed)
                alert(data.error || 'Impossible d\'annuler cette commande.');
                btn.disabled = false;
                btn.textContent = '✕ Annuler';
            }
        })
        .catch(() => {
            // Network error or unparseable response
            alert('Erreur réseau.');
            btn.disabled = false;
            btn.textContent = '✕ Annuler';
        });
    }

    // Reorder - add items from past order to cart
    function reorderOrder(orderId) {
        if (!confirm('Ajouter les articles de cette commande au panier ?')) return;
        
        fetch('cart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'reorder', id_commande: orderId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                alert('✅ Articles ajoutés au panier ! Redirection vers la page d\'accueil...');
                window.location.href = '../index.php#menu';
            } else {
                alert(data.error || 'Erreur lors de la recommande.');
            }
        })
        .catch(() => {
            alert('Erreur réseau.');
        });
    }

    // ── Avatar photo live preview ─────────────────────────────────────────────
    // When the user selects a new photo, show a local preview immediately using
    // FileReader so they can confirm the image before submitting the form.
    document.getElementById('profilePhotoInput').addEventListener('change', function() {
        if (!this.files || !this.files[0]) return;   // No file selected — nothing to preview
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('formAvatarImg');
            img.src = e.target.result;    // Data-URL of the selected image
            img.style.display = 'block';
            // Hide the default placeholder icon (👤 emoji span) when a photo is chosen
            const placeholder = document.querySelector('#formAvatarPreview span');
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(this.files[0]);   // Trigger the async read
    });

    // ── Header button wiring (shared header on profile page) ──────────────────
    // The header is included via PHP (includes/header.php) and may include cartBtn,
    // logoutBtn, logoutBtnMobile, and loginBtn depending on session state.

    // Cart button — navigate to the home page (cart is rendered there)
    const cartBtn = document.getElementById('cartBtn');
    if (cartBtn) cartBtn.addEventListener('click', () => { window.location.href = '../index.php'; });

    // Desktop logout button — call the auth endpoint then redirect home
    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', async () => {
            // POST to auth.php to destroy the server session before redirecting
            await fetch('../client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
            window.location.href = '../index.php';
        });
    }

    // Mobile logout button — same logic as the desktop one
    const logoutBtnMobile = document.getElementById('logoutBtnMobile');
    if (logoutBtnMobile) {
        logoutBtnMobile.addEventListener('click', async () => {
            await fetch('../client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
            window.location.href = '../index.php';
        });
    }

    // Login button (shown when not authenticated) — redirect to home where auth modal opens
    const loginBtn = document.getElementById('loginBtn');
    if (loginBtn) loginBtn.addEventListener('click', () => { window.location.href = '../index.php'; });

    // ── Mobile navigation menu toggle ──────────────────────────────────────
    // Toggles the 'active' class on both the hamburger button and the nav links
    // container to show/hide the mobile dropdown.
    const menuToggle = document.getElementById('menuToggle');
    const navLinks   = document.getElementById('navLinks');
    if (menuToggle && navLinks) {
        menuToggle.addEventListener('click', () => { menuToggle.classList.toggle('active'); navLinks.classList.toggle('active'); });
        // Close the menu when any nav link is clicked (single-page navigation feel)
        navLinks.querySelectorAll('a').forEach(l => l.addEventListener('click', () => { menuToggle.classList.remove('active'); navLinks.classList.remove('active'); }));
    }
