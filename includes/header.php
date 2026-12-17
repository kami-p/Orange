<?php
/**
 * includes/header.php — Shared navigation header
 *
 * Included by every page that needs the top nav bar.
 * Parent pages are expected to set the following variables BEFORE include:
 *
 *   $sessionUser   string|null  Logged-in user's display name (null = guest)
 *   $sessionPhoto  string|null  Path to avatar image relative to project root
 *   $basePath      string       '' for root pages, '../' for subdirectory pages
 *   $hideNavExtras bool         Set true to hide the profile dropdown and cart button
 *   $hideCart      bool         Set true to hide the cart button specifically
 *
 * All variables have safe defaults so the include never causes undefined-variable errors.
 */

// ── Defaults ─────────────────────────────────────────────────────────────────
$basePath      = $basePath      ?? '';   // '' for root, '../' for subdir pages
$hideNavExtras = $hideNavExtras ?? false;

// Determine role: technicien session takes precedence over client session
$isLivreur = !empty($_SESSION['technicien_id']);

// Hide the cart for techniciens — they don't order, they service
$hideCart = $hideCart ?? $isLivreur;

// Profile link differs by role (technicien vs client)
$profileLink   = $isLivreur ? $basePath . 'livreur/profile.php' : $basePath . 'client/profile.php';

// Techniciens get a dashboard link; clients do not
$dashboardLink = $isLivreur ? $basePath . 'livreur/index.php' : null;
?>
<header>
    <nav>
        <!-- ── LEFT: profile dropdown or login/logout buttons ── -->
            <div class="nav-left">
                <?php if (!$hideNavExtras): ?>
                <!-- Profile dropdown — shown only when a user is logged in (display toggled by JS) -->
                <div class="nav-profile-wrap" id="navProfileWrap" style="display:<?php echo $sessionUser ? 'flex' : 'none'; ?>;">
                    <button class="nav-profile-btn" id="navProfileBtn" aria-haspopup="true" aria-expanded="false" aria-label="Menu utilisateur">
                        <?php if ($sessionUser && $sessionPhoto): ?>
                        <img id="navAvatar" src="<?= htmlspecialchars($basePath . $sessionPhoto) ?>" alt="avatar" class="nav-avatar-img">
                        <?php else: ?>
                        <span class="nav-avatar-fallback" id="navAvatarFallback">
                            <svg viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <img id="navAvatar" src="" alt="avatar" class="nav-avatar-img" style="display:none;">
                        <?php endif; ?>
                        <span id="navUserName" class="nav-username"><?php echo $sessionUser ? htmlspecialchars($sessionUser) : ''; ?></span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="nav-dropdown" id="navDropdown" role="menu">
                        <!-- Dropdown menu items for this role -->
                        <a class="nav-dd-item" href="<?= $profileLink ?>" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                            <?= $isLivreur ? 'Profil' : 'Profil/Commande' ?>
                        </a>
                        <?php if ($dashboardLink): ?>
                        <a class="nav-dd-item" href="<?= $dashboardLink ?>" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                            Tableau de bord
                        </a>
                        <?php endif; ?>
                        <?php if (!$isLivreur): ?>
                        <a class="nav-dd-item" href="<?= $basePath ?>index.php#catalogue" role="menuitem">&#x1F4F1; Catalogue</a>
                        <a class="nav-dd-item" href="<?= $basePath ?>index.php#contact" role="menuitem">📞 Contact</a>
                        <?php endif; ?>
                        <div class="nav-dd-divider"></div>
                        <button class="nav-dd-item nav-dd-logout" id="dropdownLogoutBtn" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            Déconnexion
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                <button class="login-btn" id="loginBtn" aria-label="Se connecter" style="<?php echo $sessionUser ? 'display:none;' : ''; ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                    Connexion
                </button>
                <button class="login-btn" id="logoutBtn" style="display:none;" aria-label="Se déconnecter">Déconnexion</button>
            </div><!-- /nav-left -->

            <!-- ── CENTER: logo linked to home page ── -->
            <div class="logo">
                <a href="<?= $basePath ?>index.php"><img src="<?= $basePath ?>uploads/logo.png" alt="Orange Tech" style="height:48px;width:auto;display:block;"></a></a>
            </div>

            <!-- ── RIGHT: theme toggle + cart button (hidden for techniciens and when $hideNavExtras is true) ── -->
            <div class="nav-right">
                <!-- Theme toggle -->
                <button class="theme-toggle-btn" id="themeToggle" title="Mode sombre" aria-label="Activer le mode sombre">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
                <?php if (!$hideNavExtras && !$hideCart): ?>
                <!-- Cart button with live item count badge (updated by CartManager via JS) -->
                <button class="cart-btn" id="cartBtn" aria-label="Ouvrir le panier">
                    🛒
                    <span class="cart-count" id="cartCount">0</span>
                </button>
                <?php endif; ?>


        </div><!-- /nav-right -->

    </nav>
</header>

<style>
    :root { --orange: #FF6600; }
    .nav-profile-wrap { position: relative; display: flex; align-items: center; }

    .nav-profile-btn {
        display: flex; align-items: center; gap: 8px;
        background: none; border: none; cursor: pointer;
        padding: 4px 8px; border-radius: 25px;
        transition: background .2s;
        font-family: 'Poppins', sans-serif;
    }
    .nav-profile-btn:hover { background: rgba(0,0,0,.06); }

    .nav-avatar-img {
        width: 36px; height: 36px; border-radius: 50%;
        object-fit: cover; border: 2px solid var(--orange);
    }
    .nav-avatar-fallback {
        width: 36px; height: 36px; border-radius: 50%;
        background: var(--orange); color: #fff;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid var(--orange);
    }
    .nav-username { font-weight: 600; color: var(--orange); font-size: .92rem; }
    .nav-chevron  { color: var(--orange); transition: transform .2s; flex-shrink: 0; }
    .nav-profile-wrap.open .nav-chevron { transform: rotate(180deg); }

    .nav-dropdown {
        display: none;
        position: absolute; top: calc(100% + 10px); left: 0;
        background: #fff; border-radius: 12px;
        box-shadow: 0 8px 30px rgba(0,0,0,.14);
        min-width: 190px; overflow: hidden;
        z-index: 9999;
        animation: ddFadeIn .18s ease;
    }
    .nav-profile-wrap.open .nav-dropdown { display: block; }

    @keyframes ddFadeIn {
        from { opacity: 0; transform: translateY(-6px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .nav-dd-item {
        display: flex; align-items: center; gap: 10px;
        padding: .7rem 1.1rem;
        color: #222; text-decoration: none;
        font-size: .88rem; font-weight: 500;
        font-family: 'Poppins', sans-serif;
        transition: background .15s;
        width: 100%; text-align: left;
        background: none; border: none; cursor: pointer;
    }
    .nav-dd-item:hover { background: #f5f5f5; }

    .nav-dd-divider { height: 1px; background: #eee; margin: .3rem 0; }

    .nav-dd-logout { color: #dc3545; font-weight: 600; }
    .nav-dd-logout:hover { background: #fff0f0; }

    .theme-toggle-btn {
        background: none; border: none; cursor: pointer;
        width: 36px; height: 36px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        color: #666; transition: all .2s;
        flex-shrink: 0;
    }
    .theme-toggle-btn:hover { background: rgba(0,0,0,.06); color: var(--orange); }
    [data-theme="dark"] .theme-toggle-btn { color: #aaa; }
    [data-theme="dark"] .theme-toggle-btn:hover { background: rgba(255,255,255,.08); color: var(--orange); }
</style>

<script>
    (function() {
        var wrap = document.getElementById('navProfileWrap');
        var btn  = document.getElementById('navProfileBtn');
        var ddLogout = document.getElementById('dropdownLogoutBtn');
        if (!btn) return;

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var open = wrap.classList.toggle('open');
            btn.setAttribute('aria-expanded', open);
        });

        document.addEventListener('click', function() {
            wrap.classList.remove('open');
            btn.setAttribute('aria-expanded', 'false');
        });

        wrap.addEventListener('click', function(e) { e.stopPropagation(); });

        // Escape key closes
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                wrap.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });

        // Wire dropdown logout
        if (ddLogout) {
            ddLogout.addEventListener('click', function() {
                <?php if ($isLivreur): ?>
                window.location.href = '<?= $basePath ?>livreur/index.php?logout=1';
                <?php else: ?>
                fetch('<?= $basePath ?>client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) })
                    .then(function() { window.location.href = '<?= $basePath ?>index.php'; });
                <?php endif; ?>
            });
        }
    })();
</script>
