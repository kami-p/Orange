        // ── CART MANAGER — session-backed shopping cart via client/cart.php ────────────────────────────────────────────────────────────────
        // All mutations go through the server so the cart survives page refreshes.
        class CartManager {
            constructor() {
                this.items = [];          // local mirror of the server-side session cart
                this.attachEventListeners();
                this.fetchCart();         // hydrate from session on page load
            }

            /** fetchCart — Sync local cart state from the server session. */
            async fetchCart() {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'get'}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); }
                } catch(e) {}
            }

            /**
             * addItem — Add a product to the cart (creates new entry or increments quantity).
             * @param {Object} product  Product object with id, name, price, category fields
             */
            async addItem(item) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'add', item: item}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); this.showToast(`${item.name} ajoute au panier!`, 'success'); }
                } catch(e) { this.showToast('Erreur réseau', 'error'); }
            }

            /**
             * updateQuantity — Increment or decrement a cart item's quantity.
             * Removes the item automatically when quantity reaches 0 (handled server-side).
             * @param {number} id      Item ID
             * @param {number} change  +1 to increase, -1 to decrease
             */
            async updateQuantity(id, category, change) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'update', id, category, change}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); }
                } catch(e) {}
            }

            /** removeItem — Remove an item from the cart entirely. */
            async removeItem(id, category) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'remove', id, category}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); this.showToast('Article retiré du panier', 'success'); }
                } catch(e) {}
            }

            /** getTotal — Sum of price * quantity over all cart items (float). */
            getTotal() { return this.items.reduce((s, i) => s + (i.price * i.quantity), 0); }

            /** updateUI — Re-render the cart sidebar and update the badge count. */
            updateUI() {
                const cartCount  = document.getElementById('cartCount');
                const cartItems  = document.getElementById('cartItems');
                const cartTotal  = document.getElementById('cartTotal');
                const checkoutBtn = document.getElementById('checkoutBtn');
                const total = this.items.reduce((s, i) => s + i.quantity, 0);

                if (total > 0) { cartCount.textContent = total; cartCount.classList.add('show'); }
                else cartCount.classList.remove('show');

                if (this.items.length === 0) {
                    cartItems.innerHTML = `<div class="cart-empty"><div class="cart-empty-icon">🛒</div><p>Votre panier est vide</p></div>`;
                    checkoutBtn.disabled = true;
                } else {
                    cartItems.innerHTML = this.items.map(item => `
                        <div class="cart-item">
                            <img class="cart-item-img" src="${item.image || '../uploads/default-product.png'}" alt="${item.name}" onerror="this.src='../uploads/default-product.png'">
                            <div class="cart-item-info">
                                <span class="cart-item-cat">${(item.category || item.type || 'Produit').toUpperCase()}</span>
                                <h4 class="cart-item-name">${item.name}</h4>
                                <span class="cart-item-price">${item.price} DH</span>
                            </div>
                            <div class="cart-item-qty-wrap">
                                <button class="cart-item-qty-btn" onclick="cart.updateQuantity(${item.id},'${item.category}',-1)">−</button>
                                <span class="cart-item-qty">${item.quantity}</span>
                                <button class="cart-item-qty-btn" onclick="cart.updateQuantity(${item.id},'${item.category}',1)">+</button>
                            </div>
                            <button class="cart-item-remove" onclick="cart.removeItem(${item.id},'${item.category}')" title="Retirer">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            </button>
                        </div>`).join('');
                    checkoutBtn.disabled = false;
                }

                cartTotal.textContent = `${this.getTotal()} DH`;
            }

            /**
             * showToast — Display a temporary notification at the bottom of the screen.
             * @param {string} message  Text to display
             * @param {string} type     'success' (green) or 'error' (red)
             */
            showToast(message, type = 'success') {
                const container = document.getElementById('toastContainer');
                const toast = document.createElement('div');
                toast.className = `toast ${type}`;
                toast.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '❌'}</span><span class="toast-message">${message}</span>`;
                container.appendChild(toast);
                setTimeout(() => { toast.style.animation = 'slideInToast 0.3s ease reverse'; setTimeout(() => toast.remove(), 300); }, 8000);
            }

            /** attachEventListeners — Wire up the cart open/close and checkout buttons. */
            attachEventListeners() {
                document.getElementById('cartBtn').addEventListener('click', () => {
                    document.getElementById('cartModal').classList.add('open');
                    document.getElementById('cartOverlay').classList.add('show');
                });
                document.getElementById('closeCart').addEventListener('click', () => this.closeCart());
                document.getElementById('cartOverlay').addEventListener('click', () => this.closeCart());
                document.getElementById('checkoutBtn').addEventListener('click', () => this.checkout());
            }

            /** closeCart — Slide the cart sidebar closed. */
            closeCart() {
                document.getElementById('cartModal').classList.remove('open');
                document.getElementById('cartOverlay').classList.remove('show');
            }

            /**
             * checkout — Submit the cart as a new order (cash on delivery).
             * Prompts login if the user is not authenticated.
             * Triggers the loading overlay while the request is in flight.
             */
            checkout() {
                if (!this.items.length) return;
                if (!loggedInUser) {
                    this.closeCart();
                    this.showToast('Connectez-vous pour passer la commande', 'error');
                    setTimeout(() => {
                        document.getElementById('loginModal').classList.add('open');
                        document.getElementById('loginModalOverlay').classList.add('show');
                    }, 400);
                    return;
                }
                this.closeCart();
                const loading = document.getElementById('loading');
                if (loading) loading.classList.add('show');
                fetch('client/profile.php?action=checkout', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ methode: 'cash' })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        this.items = [];
                        this.updateUI();
                        this.showToast('✅ Commande #' + data.id_commande + ' confirmée! 💵 Paiement à la livraison', 'success');
                    } else {
                        this.showToast('❌ ' + (data.error || 'Erreur'), 'error');
                    }
                })
                .catch(() => this.showToast('❌ Erreur réseau, réessayez.', 'error'))
                .finally(() => { if (loading) loading.classList.remove('show'); });
            }
        }

        const cart = new CartManager();

        /**
         * loadProduits — Render the product grid for the given category tab.
         *
         * Category logic:
         *   'all'        → show everything (products + services)
         *   'product'      → only products with NO active promotion badge
         *   'promotions' → only products that HAVE a promotion badge
         *   'service'   → only services
         *
         * @param {string} category  One of 'all' | 'smartphone' | 'service' | 'promotions'
         */
        function loadProducts(category = 'all') {
            const grid = document.getElementById('productGrid');
            const title = document.getElementById('menuTitle');
            const titles = { all:'Notre Catalogue', smartphone:'Smartphones', routeur:'Routeurs', accessoire:'Accessoires', tablette:'Tablettes', service:'Nos Services', promotions:'Nos Promotions' };
            title.textContent = titles[category] || 'Notre Catalogue';

            const items = category === 'all'
                ? products
                : category === 'promotions'
                    ? products.filter(p => p.badge)
                    : category === 'product'
                        ? products.filter(p => !p.badge)
                        : products.filter(p => p.category === category);
            if (!items.length) { grid.innerHTML = '<p style="text-align:center;grid-column:1/-1;color:#999">Aucun produit</p>'; return; }
            grid.innerHTML = items.map(function(item) { return buildCardHTML(item); }).join('');
            
            // Initialize carousels
            initCarousels();
            
            // Event delegation for grid clicks
            grid.onclick = function(e) {
                var addBtn = e.target.closest('[data-add-id]');
                if (addBtn) {
                    e.stopPropagation();
                    var uid = addBtn.getAttribute('data-add-id');
                    var item = products.find(function(p){ return (p.uid||p.id) == uid; });
                    if (!item) return;
                    cart.addItem(item);
                    return;
                }
                var card = e.target.closest('[data-produit-id]');
                if (card) {
                    var uid = card.getAttribute('data-produit-id');
                    showProductModal(uid);
                }
            };
        }

        // ── CAROUSEL INITIALIZATION ──────────────────────────────────────────
        function initCarousels() {
            const carousels = document.querySelectorAll('.card-carousel');
            carousels.forEach(carousel => {
                let currentIndex = 0;
                const images = carousel.querySelectorAll('.carousel-img');
                const dots = carousel.querySelectorAll('.dot');
                let autoPlayInterval;

                function showImage(index) {
                    images.forEach(img => img.classList.remove('active'));
                    dots.forEach(dot => dot.classList.remove('active'));
                    images[index].classList.add('active');
                    dots[index].classList.add('active');
                    currentIndex = index;
                }

                function nextImage() {
                    let next = (currentIndex + 1) % images.length;
                    showImage(next);
                }

                // Dot navigation
                dots.forEach(dot => {
                    dot.addEventListener('click', (e) => {
                        e.stopPropagation(); // Prevent opening product modal
                        const index = parseInt(dot.getAttribute('data-index'));
                        showImage(index);
                        resetAutoPlay();
                    });
                });

                // Auto-play
                function startAutoPlay() {
                    autoPlayInterval = setInterval(nextImage, 3000);
                }

                function stopAutoPlay() {
                    clearInterval(autoPlayInterval);
                }

                function resetAutoPlay() {
                    stopAutoPlay();
                    startAutoPlay();
                }

                // Start auto-play
                startAutoPlay();

                // Pause on hover
                carousel.addEventListener('mouseenter', stopAutoPlay);
                carousel.addEventListener('mouseleave', startAutoPlay);
            });
        }

        // Categories
        document.querySelectorAll('.cat-item').forEach(item => {
            item.addEventListener('click', function() {
                document.querySelectorAll('.cat-item').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                loadProducts(this.getAttribute('data-category'));
                const menuSection = document.getElementById('catalogue');
                if (menuSection) {
                    const headerH = (document.querySelector('header') || {offsetHeight:0}).offsetHeight;
                    const catsH   = (document.querySelector('.categories') || {offsetHeight:0}).offsetHeight;
                    const top = menuSection.getBoundingClientRect().top + window.scrollY - headerH - catsH;
                    window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
                }
            });
            item.addEventListener('keypress', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); item.click(); } });
        });

        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(a => {
            a.addEventListener('click', e => {
                e.preventDefault();
                const t = document.querySelector(a.getAttribute('href'));
                if (t) t.scrollIntoView({ behavior: 'smooth' });
            });
        });

        // Mobile menu
        const menuToggle = document.getElementById('menuToggle');
        const navLinks = document.getElementById('navLinks');
        if (menuToggle && navLinks) {
            menuToggle.addEventListener('click', () => { menuToggle.classList.toggle('active'); navLinks.classList.toggle('active'); });
            navLinks.querySelectorAll('a').forEach(l => l.addEventListener('click', () => { menuToggle.classList.remove('active'); navLinks.classList.remove('active'); }));
        }

// ── Login / Register Modal ───────────────────────────────────────────────────────────────
        const loginModal = document.getElementById('loginModal');
        const loginModalOverlay = document.getElementById('loginModalOverlay');

        document.getElementById('loginBtn').addEventListener('click', () => {
            loginModal.classList.add('open');
            loginModalOverlay.classList.add('show');
        });

        document.getElementById('closeLoginModal').addEventListener('click', () => closeLoginModal());
        loginModalOverlay.addEventListener('click', () => closeLoginModal());

        function closeLoginModal() {
            loginModal.classList.remove('open');
            loginModalOverlay.classList.remove('show');
        }

        // ── Toggle login / register panels ────────────────────────────────
        document.getElementById('showRegisterBtn').addEventListener('click', () => {
            document.getElementById('loginPanel').classList.remove('active');
            document.getElementById('registerPanel').classList.add('active');
            document.querySelector('#loginModal h3').textContent = 'Créer un compte';
        });
        document.getElementById('showLoginBtn').addEventListener('click', () => {
            document.getElementById('registerPanel').classList.remove('active');
            document.getElementById('loginPanel').classList.add('active');
            document.querySelector('#loginModal h3').textContent = 'Connexion';
        });

        // ── Modal field validation helpers ──────────────────────────────────
        function modalFieldErr(inputEl, msg) {
            inputEl.classList.add('field-invalid');
            const group = inputEl.closest('.input-group');
            if (!group) return;
            let span = group.querySelector('.input-field-error');
            if (!span) { span = document.createElement('span'); span.className = 'input-field-error'; group.appendChild(span); }
            span.textContent = msg; span.classList.add('show');
        }
        /** clearModalFieldErrs — Remove all field-level error states inside a container. */
        function clearModalFieldErrs(container) {
            container.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
            container.querySelectorAll('.input-field-error').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
        }
        /** isValidEmail — Quick regex check for a well-formed email address. */
        function isValidEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }

        /**
         * setLoggedIn — Update all UI elements to reflect a freshly authenticated user.
         * Called after both login and registration succeed.
         * Updates: nav avatar, username, profile dropdown visibility, mobile nav items.
         * @param {string} name   Display name
         * @param {string} photo  Relative path to avatar image
         */
        function setLoggedIn(name, photo) {
            // Update name
            const userNameEl = document.getElementById('navUserName');
            userNameEl.textContent = name;
            // Update avatar
            const navAvatar = document.getElementById('navAvatar');
            if (navAvatar && photo) {
                navAvatar.src = photo;
                navAvatar.style.display = 'block';
                const fallback = document.getElementById('navAvatarFallback');
                if (fallback) fallback.style.display = 'none';
            }
            // Show profile dropdown
            const navProfileWrap = document.getElementById('navProfileWrap');
            if (navProfileWrap) navProfileWrap.style.display = 'flex';
            document.getElementById('loginBtn').style.display = 'none';
            document.getElementById('logoutBtn').style.display = 'none';
            // Mobile nav items
            const mobileUserLi   = document.getElementById('mobileUserLi');
            const mobileLogoutLi = document.getElementById('mobileLogoutLi');
            if (mobileUserLi)   { mobileUserLi.querySelector('span').textContent = name; mobileUserLi.style.display = 'list-item'; }
            if (mobileLogoutLi) mobileLogoutLi.style.display = 'list-item';
            const navAvatarMobile = document.getElementById('navAvatarMobile');
            if (navAvatarMobile && photo) { navAvatarMobile.src = photo; navAvatarMobile.style.display = 'block'; }
            loggedInUser = name;
            closeLoginModal();
            cart.showToast('Bienvenue, ' + name + '! 🎉', 'success');
        }

        // ── LOGIN submit handler ──────────────────────────────────────────────────────────
        // Validates email format and non-empty password before hitting the server
        document.getElementById('loginSubmitBtn').addEventListener('click', async () => {
            const loginPanel = document.getElementById('loginPanel');
            clearModalFieldErrs(loginPanel);
            const emailEl = document.getElementById('loginEmail');
            const passEl  = document.getElementById('loginPassword');
            const email = emailEl.value.trim();
            const pass  = passEl.value;
            let valid = true;
            if (!email) {
                modalFieldErr(emailEl, "L'adresse email est obligatoire."); valid = false;
            } else if (!isValidEmail(email)) {
                modalFieldErr(emailEl, "L'adresse email n'est pas valide."); valid = false;
            }
            if (!pass) {
                modalFieldErr(passEl, 'Le mot de passe est obligatoire.'); valid = false;
            }
            if (!valid) return;
            const btn = document.getElementById('loginSubmitBtn');
            btn.textContent = 'Connexion...'; btn.disabled = true;
            try {
                const res  = await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'login', email, password:pass}) });
                const data = await res.json();
                if (data.ok) { setLoggedIn(data.name, data.photo); }
                else { cart.showToast(data.message, 'error'); }
            } catch(e) { cart.showToast('Erreur réseau', 'error'); }
            btn.textContent = 'Se connecter'; btn.disabled = false;
        });

        // ── REGISTER submit handler ────────────────────────────────────────────────────────
        // Uses FormData (not JSON) because the avatar photo is a binary upload
        // Avatar preview
        document.getElementById('avatarPreview').addEventListener('click', () => document.getElementById('regPhoto').click());
        document.getElementById('regPhoto').addEventListener('change', function() {
            if (!this.files || !this.files[0]) return;
            // FileReader lets us preview the image before upload
            const reader = new FileReader();
            reader.onload = e => {
                const img = document.getElementById('avatarPreviewImg');
                img.src = e.target.result;
                img.style.display = 'block';
                document.querySelector('#avatarPreview .avatar-placeholder').style.display = 'none';
            };
            reader.readAsDataURL(this.files[0]);
        });

        document.getElementById('registerSubmitBtn').addEventListener('click', async () => {
            const regPanel = document.getElementById('registerPanel');
            clearModalFieldErrs(regPanel);
            const prenomEl    = document.getElementById('regPrenom');
            const nomEl       = document.getElementById('regNom');
            const emailEl     = document.getElementById('regEmail');
            const passEl      = document.getElementById('regPassword');
            const confirmEl   = document.getElementById('regConfirmPassword');
            const telEl       = document.getElementById('regTelephone');
            const adresseEl   = document.getElementById('regAdresse');
            const prenom      = prenomEl.value.trim();
            const nom         = nomEl.value.trim();
            const email       = emailEl.value.trim();
            const password    = passEl.value;
            const confirmPassword = confirmEl.value;
            const telephone   = telEl.value.trim();
            const adresse     = adresseEl.value.trim();

            let valid = true;
            if (!prenom) { modalFieldErr(prenomEl, 'Le prénom est obligatoire.'); valid = false; }
            else if (prenom.length < 2) { modalFieldErr(prenomEl, 'Le prénom doit contenir au moins 2 caractères.'); valid = false; }
            if (!nom) { modalFieldErr(nomEl, 'Le nom est obligatoire.'); valid = false; }
            else if (nom.length < 2) { modalFieldErr(nomEl, 'Le nom doit contenir au moins 2 caractères.'); valid = false; }
            if (!email) { modalFieldErr(emailEl, "L'adresse email est obligatoire."); valid = false; }
            else if (!isValidEmail(email)) { modalFieldErr(emailEl, "L'adresse email n'est pas valide."); valid = false; }
            if (!password) { modalFieldErr(passEl, 'Le mot de passe est obligatoire.'); valid = false; }
            else if (password.length < 6) { modalFieldErr(passEl, 'Le mot de passe doit contenir au moins 6 caractères.'); valid = false; }
            if (!confirmPassword) { modalFieldErr(confirmEl, 'Veuillez confirmer le mot de passe.'); valid = false; }
            else if (password && password !== confirmPassword) { modalFieldErr(confirmEl, 'Les mots de passe ne correspondent pas.'); valid = false; }
            if (!telephone) { modalFieldErr(telEl, 'Le numéro de téléphone est obligatoire.'); valid = false; }
            else if (!/^\d{10}$/.test(telephone)) { modalFieldErr(telEl, 'Le numéro doit contenir exactement 10 chiffres.'); valid = false; }
            if (!adresse) { modalFieldErr(adresseEl, "L'adresse est obligatoire."); valid = false; }
            if (!valid) return;

            const btn = document.getElementById('registerSubmitBtn');
            btn.textContent = 'Création...'; btn.disabled = true;
            try {
                const fd = new FormData();
                fd.append('action', 'register');
                fd.append('nom', nom); fd.append('prenom', prenom);
                fd.append('email', email); fd.append('password', password);
                fd.append('telephone', telephone); fd.append('adresse', adresse);
                const photoFile = document.getElementById('regPhoto').files[0];
                if (photoFile) fd.append('photo', photoFile);
                const res  = await fetch('client/auth.php', { method:'POST', body: fd });
                const data = await res.json();
                if (data.ok) { setLoggedIn(data.name, data.photo); }
                else { cart.showToast(data.message, 'error'); }
            } catch(e) { cart.showToast('Erreur réseau', 'error'); }
            btn.textContent = 'Créer mon compte'; btn.disabled = false;
        });

        // ── LOGOUT handlers ───────────────────────────────────────────────────────────────────
        // Three logout buttons: desktop top-bar, mobile nav, profile dropdown
        const logoutBtn = document.getElementById('logoutBtn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', async () => {
                await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                location.reload();
            });
        }
        const logoutBtnMobile = document.getElementById('logoutBtnMobile');
        if (logoutBtnMobile) {
            logoutBtnMobile.addEventListener('click', async () => {
                await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                location.reload();
            });
        }
        const dropdownLogoutBtn = document.getElementById('dropdownLogoutBtn');
        if (dropdownLogoutBtn) {
            dropdownLogoutBtn.addEventListener('click', async () => {
                // Check if technicien session exists
                if (window.location.pathname.includes('/livreur/')) {
                    window.location.href = 'index.php?logout=1';
                } else {
                    await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                    location.reload();
                }
            });
        }


        // ── product DETAIL MODAL ───────────────────────────────────────────────────────────────
        var productCurrentId = null;      // tracks which product is open in the modal
        var selectedStars = 0;     // star rating selected by user

        /**
         * showProductModal — Open the product detail overlay for a given product.
         * Includes image carousel (if multiple images), pricing, description,
         * and the review form / login-prompt.
         * @param {number} id  Product ID
         */
        function showProductModal(uid) {
            var product = products.find(function(p){ return (p.uid||p.id) == uid; });
            if (!product) return;
            productCurrentId = product.id;
            selectedStars = 0;
            var isService = (product.type === 'service' || (product.uid && String(product.uid).startsWith('service-')));
            document.getElementById('prodAddReviewForm').style.display = isService ? 'none' : (loggedInUser ? 'block' : 'none');
            if (isService) {
                document.getElementById('prodReviewList').innerHTML = '';
            }
            document.querySelectorAll('.prod-star').forEach(function(b){ b.classList.remove('lit'); });
            document.getElementById('prodComment').value = '';

            // Setup carousel for modal if multiple images exist
            const imgWrap = document.getElementById('prodImgWrap');
            const closeBtn = document.getElementById('prodClose');
            
            if (product.image2 && product.image3) {
                // Multiple images - create carousel
                imgWrap.innerHTML = '<div class="prod-carousel">'
                    + '<div class="prod-carousel-images">'
                    + '<img class="prod-img prod-carousel-img active" src="'+product.image+'" alt="'+product.name+'">'
                    + '<img class="prod-img prod-carousel-img" src="'+product.image2+'" alt="'+product.name+'">'
                    + '<img class="prod-img prod-carousel-img" src="'+product.image3+'" alt="'+product.name+'">'
                    + '</div>'
                    + '<button class="prod-carousel-prev">&#10094;</button>'
                    + '<button class="prod-carousel-next">&#10095;</button>'
                    + '<div class="prod-carousel-dots">'
                    + '<span class="prod-dot active" data-index="0"></span>'
                    + '<span class="prod-dot" data-index="1"></span>'
                    + '<span class="prod-dot" data-index="2"></span>'
                    + '</div></div>';
                imgWrap.appendChild(closeBtn);
                
                // Initialize modal carousel
                let currentIdx = 0;
                const imgs = imgWrap.querySelectorAll('.prod-carousel-img');
                const dots = imgWrap.querySelectorAll('.prod-dot');
                const prevBtn = imgWrap.querySelector('.prod-carousel-prev');
                const nextBtn = imgWrap.querySelector('.prod-carousel-next');
                let autoPlay;
                
                function showImg(idx) {
                    imgs.forEach(i => i.classList.remove('active'));
                    dots.forEach(d => d.classList.remove('active'));
                    imgs[idx].classList.add('active');
                    dots[idx].classList.add('active');
                    currentIdx = idx;
                }
                
                function nextImg() {
                    showImg((currentIdx + 1) % imgs.length);
                }
                
                function prevImg() {
                    showImg((currentIdx - 1 + imgs.length) % imgs.length);
                }
                
                function startAutoPlay() {
                    autoPlay = setInterval(nextImg, 3000);
                }
                
                function stopAutoPlay() {
                    clearInterval(autoPlay);
                }
                
                nextBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    nextImg();
                    stopAutoPlay();
                    startAutoPlay();
                });
                
                prevBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    prevImg();
                    stopAutoPlay();
                    startAutoPlay();
                });
                
                dots.forEach(dot => {
                    dot.addEventListener('click', function(e) {
                        e.stopPropagation();
                        showImg(parseInt(this.getAttribute('data-index')));
                        stopAutoPlay();
                        startAutoPlay();
                    });
                });
                
                imgWrap.addEventListener('mouseenter', stopAutoPlay);
                imgWrap.addEventListener('mouseleave', startAutoPlay);
                startAutoPlay();
            } else {
                // Single image
                imgWrap.innerHTML = '<img class="prod-img" src="'+product.image+'" alt="'+product.name+'">';
                imgWrap.appendChild(closeBtn);
            }

            document.getElementById('prodName').textContent = product.name;
            document.getElementById('prodPrice').textContent = product.price + ' DH';
            document.getElementById('prodDesc').textContent = product.description;
            document.getElementById('prodOrderBtn').onclick = function() { var item = products.find(function(p){ return (p.uid||p.id) == uid; }); if(item) { cart.addItem(item); } closeProductModal(); };

            document.getElementById('prodAddReviewForm').style.display = loggedInUser ? 'block' : 'none';
            document.getElementById('prodLoginPrompt').style.display  = loggedInUser ? 'none'  : 'block';

            renderProductReviews(product.id);
            document.getElementById('prodOverlay').classList.add('open');
        }

        /**
         * renderProductReviews — Fetch and display customer reviews for a product.
         * Shows the first 3 reviews immediately, with a "see more" button for the rest.
         * @param {number} id  Product ID
         */
        function renderProductReviews(id) {
            var list = document.getElementById('prodReviewList');
            list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem;font-size:.9rem'>Chargement...</p>";
            fetch('client/auth.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action: 'get_avis', id_produit: id})
            })
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (!data.ok || !data.reviews.length) {
                    list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem;font-size:.9rem'>Aucun avis. Soyez le premier!</p>";
                    return;
                }
                function buildReviewHTML(r) {
                    var stars = '';
                    for(var i=1;i<=5;i++) stars += i<=r.note ? '\u2605' : '\u2606';
                    var d = new Date(r.date_avis);
                    var dateStr = d.toLocaleDateString('fr-FR', {day:'numeric', month:'long', year:'numeric'});
                    return '<div class="prod-review">'
                        + '<div class="prod-review-top"><span class="prod-review-author">\u{1F464} '+r.nom+'</span><span class="prod-review-stars">'+stars+'</span></div>'
                        + '<p class="prod-review-text">'+r.commentaire+'</p>'
                        + '<div class="prod-review-date">'+dateStr+'</div>'
                        + '</div>';
                }

                var reviews = data.reviews;
                var top3    = reviews.slice(0, 3);
                var rest    = reviews.slice(3);

                list.innerHTML = top3.map(buildReviewHTML).join('');

                if (rest.length > 0) {
                    var moreBtn = document.createElement('button');
                    moreBtn.className = 'prod-see-more-btn';
                    moreBtn.textContent = 'Voir plus (' + rest.length + ' avis)';
                    moreBtn.addEventListener('click', function() {
                        var extra = document.createElement('div');
                        extra.innerHTML = rest.map(buildReviewHTML).join('');
                        list.insertBefore(extra, moreBtn);
                        moreBtn.remove();
                    });
                    list.appendChild(moreBtn);
                }
            })
            .catch(function(){ list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem'>Erreur de chargement</p>"; });
        }

        /** closeProductModal — Close the product detail overlay and reset state. */
        function closeProductModal() {
            document.getElementById('prodOverlay').classList.remove('open');
            productCurrentId = null;
        }

        // Init
        loadProducts();

        // ── product MODAL LISTENERS (after HTML) ──
        document.getElementById('prodClose').addEventListener('click', function(e){
            e.stopPropagation();
            closeProductModal();
        });
        document.getElementById('prodOverlay').addEventListener('click', function(e){
            if (e.target === this) closeProductModal();
        });
        document.getElementById('prodStars').addEventListener('click', function(e){
            var btn = e.target.closest('.prod-star');
            if (!btn) return;
            selectedStars = parseInt(btn.getAttribute('data-v'));
            document.querySelectorAll('.prod-star').forEach(function(b){
                b.classList.toggle('lit', parseInt(b.getAttribute('data-v')) <= selectedStars);
            });
        });
        document.getElementById('prodSubmit').addEventListener('click', function(){
            if (!loggedInUser) { cart.showToast('Connectez-vous pour laisser un avis', 'error'); return; }
            var text = document.getElementById('prodComment').value.trim();
            if (!selectedStars) { cart.showToast('Choisissez une note', 'error'); return; }
            if (!text)            { cart.showToast('Ecrivez un commentaire', 'error'); return; }
            fetch('client/auth.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action: 'add_avis', id_produit: productCurrentId, note: selectedStars, commentaire: text})
            })
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    document.getElementById('prodComment').value = '';
document.querySelectorAll('.prod-star').forEach(function(b){ b.classList.remove('lit'); });
                    selectedStars = 0;
                    renderProductReviews(productCurrentId);
                    cart.showToast('Avis publié! Merci 🙏', 'success');
                } else {
                    cart.showToast(data.message, 'error');
                }
            })
            .catch(function(){ cart.showToast('Erreur réseau', 'error'); });
        });

// ── PAYMENT MODAL ─────────────────────────────────────────────────────
        // Supports three payment methods: cash, card, PayPal
        let currentPayMethod = 'cash';

        /**
         * selectPayMethod — Switch between cash / card / paypal panels.
         * @param {string} method  'cash' | 'carte' | 'paypal'
         */
        function selectPayMethod(method) {
            currentPayMethod = method;
            ['cash','carte','paypal'].forEach(m => {
                document.getElementById('pm-' + m).classList.toggle('selected', m === method);
                document.getElementById('panel-' + m).classList.toggle('active', m === method);
            });
            // Clear errors on switch
            document.getElementById('cardError').style.display = 'none';
            document.getElementById('ppError').style.display   = 'none';
        }

        function closePayModal() {
            document.getElementById('payOverlay').classList.remove('show');
        }
        // Click outside to close
        document.getElementById('payOverlay').addEventListener('click', function(e) {
            if (e.target === this) closePayModal();
        });

        /**
         * formatCardNumber — Format input as groups of 4 digits (e.g. 1234 5678 9012 3456).
         * @param {HTMLInputElement} inp
         */
        function formatCardNumber(inp) {
            let v = inp.value.replace(/\D/g,'').substring(0,16);
            inp.value = v.replace(/(.{4})/g,'$1 ').trim();
        }
        /**
         * formatExpiry — Auto-insert '/' after 2 digits for MM/YY format.
         * @param {HTMLInputElement} inp
         */
        function formatExpiry(inp) {
            let v = inp.value.replace(/\D/g,'');
            if (v.length >= 2) v = v.substring(0,2) + '/' + v.substring(2,4);
            inp.value = v;
        }
        /**
         * luhn — Validate a credit card number using the Luhn algorithm.
         * Used to catch typos before the order is submitted.
         * @param  {string}  num  16-digit card number (digits only)
         * @return {boolean}      true if the number passes the Luhn checksum
         */
        function luhn(num) {
            let s=0,d=false;
            for (let i=num.length-1;i>=0;i--) {
                let n=parseInt(num[i]);
                if (d && (n*=2)>9) n-=9;
                s+=n; d=!d;
            }
            return s%10===0;
        }

        /**
         * submitPayment — Validate and submit the order with the selected payment method.
         * Validates card number (Luhn), expiry (MM/YY), CVV, or PayPal email/password.
         * On success: clears the cart and shows a confirmation toast.
         */
        function submitPayment() {
            // Validate based on method
            if (currentPayMethod === 'carte') {
                const errEl  = document.getElementById('cardError');
                const num    = document.getElementById('cardNumber').value.replace(/\s/g,'');
                const name   = document.getElementById('cardName').value.trim();
                const expiry = document.getElementById('cardExpiry').value.trim();
                const cvv    = document.getElementById('cardCvv').value.trim();
                errEl.style.display = 'none';
                if (num.length < 16 || !luhn(num))   { errEl.textContent = 'Numéro de carte invalide.'; errEl.style.display='block'; return; }
                if (!name)                            { errEl.textContent = 'Veuillez entrer le nom sur la carte.'; errEl.style.display='block'; return; }
                if (!/^\d{2}\/\d{2}$/.test(expiry))  { errEl.textContent = 'Date d\'expiration invalide (MM/AA).'; errEl.style.display='block'; return; }
                if (cvv.length < 3)                   { errEl.textContent = 'CVV invalide.'; errEl.style.display='block'; return; }
            }
            if (currentPayMethod === 'paypal') {
                const errEl = document.getElementById('ppError');
                const email = document.getElementById('ppEmail').value.trim();
                const pass  = document.getElementById('ppPass').value;
                errEl.style.display = 'none';
                if (!email || !email.includes('@')) { errEl.textContent = 'Adresse email PayPal invalide.'; errEl.style.display='block'; return; }
                if (pass.length < 4)                { errEl.textContent = 'Mot de passe trop court.'; errEl.style.display='block'; return; }
            }

            // Place order
            const btn = document.querySelector('#panel-' + currentPayMethod + ' .pay-confirm-btn') ||
                        document.querySelector('.pay-confirm-btn');
            if (btn) { btn.disabled = true; btn.textContent = 'Traitement...'; }
            const loading = document.getElementById('loading');
            loading.classList.add('show');

            fetch('client/profile.php?action=checkout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ methode: currentPayMethod })
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    closePayModal();
                    cart.items = [];
                    cart.updateUI();
                    const labels = { cash:'💵 Paiement à la livraison', carte:'💳 Paiement par carte', paypal:'🅿️ Paiement PayPal' };
                    cart.showToast('✅ Commande #' + data.id_commande + ' confirmée! ' + labels[data.methode], 'success');
                } else {
                    cart.showToast('❌ ' + (data.error || 'Erreur'), 'error');
                }
            })
            .catch(() => cart.showToast('❌ Erreur réseau, réessayez.', 'error'))
            .finally(() => {
                loading.classList.remove('show');
                if (btn) { btn.disabled = false; btn.textContent = btn.textContent.replace('Traitement...', btn.id === 'payConfirmBtn' ? '✅ Confirmer la commande' : btn.textContent); }
            });
        }

        // ── Password visibility toggle ────────────────────────────────────────────────────────────────
        // SVG icons stored in variables to avoid repeating the markup in every button
        const _eyeOpen  = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        const _eyeClose = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
        /**
         * togglePw — Toggle the visibility of the password field associated with this button.
         * Swaps the input type between 'password' and 'text', and updates the eye SVG icon.
         * @param {HTMLButtonElement} btn  The toggle button that was clicked
         */
        function togglePw(btn) {
            const inp = btn.closest('.input-wrapper, .pw-wrap').querySelector('input[type="password"], input[type="text"]');
            if (!inp) return;
            const reveal = inp.type === 'password';
            inp.type = reveal ? 'text' : 'password';
            btn.innerHTML = reveal ? _eyeClose : _eyeOpen;
        }

        // ── Search functionality ──
        var searchInput = document.getElementById('searchInput');
        var searchClear = document.getElementById('searchClear');
        if (searchInput && searchClear) {
            searchInput.addEventListener('input', function() {
                var query = this.value.trim().toLowerCase();
                searchClear.style.display = query ? '' : 'none';

                var grid = document.getElementById('productGrid');
                if (!grid) return;

                if (!query) {
                    document.querySelectorAll('.cat-item').forEach(function(c) { c.classList.remove('active'); });
                    var allTab = document.querySelector('.cat-item[data-category="all"]');
                    if (allTab) allTab.classList.add('active');
                    loadProducts('all');
                    return;
                }

                document.querySelectorAll('.cat-item').forEach(function(c) { c.classList.remove('active'); });
                var filtered = products.filter(function(p) {
                    return (p.name || '').toLowerCase().indexOf(query) !== -1
                        || (p.description || '').toLowerCase().indexOf(query) !== -1
                        || (p.category || '').toLowerCase().indexOf(query) !== -1;
                });

                grid.innerHTML = filtered.length
                    ? filtered.map(function(item) { return buildCardHTML(item); }).join('')
                    : '<div class="no-results"><div style="font-size:2.5rem;margin-bottom:.5rem">🔍</div><p>Aucun résultat pour "' + this.value + '"</p></div>';

                initCarousels();
            });

            searchClear.addEventListener('click', function() {
                searchInput.value = '';
                searchClear.style.display = 'none';
                document.querySelectorAll('.cat-item').forEach(function(c) { c.classList.remove('active'); });
                var allTab = document.querySelector('.cat-item[data-category="all"]');
                if (allTab) allTab.classList.add('active');
                loadProducts('all');
                searchInput.focus();
            });
        }

        /**
         * buildCardHTML — Generate the HTML for a single product card (extracted for search reuse).
         */
        function buildCardHTML(item) {
            var cardClick = 'data-produit-id="' + (item.uid || item.id) + '"';

            var imgHtml = '';
            if (item.image2 && item.image3) {
                imgHtml = '<div class="card-carousel">'
                    + '<div class="card-carousel-images">'
                    + '<img src="' + item.image + '" alt="' + item.name + '" loading="lazy" class="carousel-img active card-img">'
                    + '<img src="' + item.image2 + '" alt="' + item.name + '" loading="lazy" class="carousel-img card-img">'
                    + '<img src="' + item.image3 + '" alt="' + item.name + '" loading="lazy" class="carousel-img card-img">'
                    + '</div>'
                    + '<div class="carousel-dots">'
                    + '<span class="dot active" data-index="0"></span>'
                    + '<span class="dot" data-index="1"></span>'
                    + '<span class="dot" data-index="2"></span>'
                    + '</div></div>';
            } else {
                imgHtml = '<img src="' + item.image + '" alt="' + item.name + '" loading="lazy" class="card-img">';
            }

            return '<div class="card" style="cursor:pointer" ' + cardClick + '>'
                + '<div class="card-img-wrap">'
                + imgHtml
                + (item.badge ? '<span class="card-badge">' + item.badge + '</span>' : '')
                + '</div>'
                + '<div class="card-body">'
                + '<div class="card-category">' + (item.category || '').toUpperCase() + '</div>'
                + '<div class="card-name">' + item.name + '</div>'
                + '<div class="card-desc">' + (item.description || '') + '</div>'
                + '<div class="card-foot">'
                + (item.oldPrice ? '<span class="card-old-price">' + item.oldPrice + ' DH</span>' : '')
                + '<span class="card-price">' + item.price + ' DH</span>'
                + '</div>'
                + '</div>'
                + '<button class="card-add-btn" data-add-id="' + (item.uid || item.id) + '">➕</button>'
                + '</div>';
        }
