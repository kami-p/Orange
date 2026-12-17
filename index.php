<?php
/**
 * index.php — Home page (Orange Tech)
 *
 * Responsibilities:
 *  - Fetch all products (produit) and services from the DB and pass them to
 *    the JS layer as a JSON array (window.produits) for client-side rendering.
 *  - Fetch active promotions, build a product-to-best-promo map, and apply
 *    discounts to matching product items (oldPrice / badge / new price).
 *  - Render the full HTML page: hero, category tabs, product grid, auth modal,
 *    cart sidebar, product detail / review modal, payment modal.
 */
session_start();
require __DIR__ . '/db_config.php';

// ── Session variables made available to includes/header.php ──────────────────
$sessionUser  = $_SESSION['user_name']  ?? null;
$sessionPhoto = $_SESSION['user_photo'] ?? null;
$basePath     = '';

// ── Fetch products from DB ────────────────────────────────────────────────────
// Alias DB columns to the keys expected by the JS CartManager / card renderer.
// Three optional image columns allow a 3-image carousel on product cards.
$menuItems = [];

$rows = $pdo->query(
    "SELECT id_produit AS id, nom_produit AS name, categorie_produit AS category,
            UPPER(categorie_produit) AS categoryLabel,
            COALESCE(description,'') AS description,
            CAST(prix AS DECIMAL(10,2)) AS price,
            COALESCE(image,'') AS image,
            COALESCE(image2,'') AS image2,
            COALESCE(image3,'') AS image3,
            NULL AS oldPrice, NULL AS badge
     FROM produit ORDER BY id_produit"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']       = (int)   $r['id'];
    $r['uid']      = 'produit_' . $r['id'];
    $r['price']    = (float) $r['price'];
    $r['oldPrice'] = null;
    $r['badge']    = null;
    $menuItems[] = $r;
}

// ── Fetch services from DB ──────────────────────────────────────────────────
// Services have a description column — reuse nom_service as the description
// so the card renderer always has something to display.
$rows = $pdo->query(
    "SELECT id_service AS id, nom_service AS name, 'service' AS category,
            'SERVICE' AS categoryLabel,
            COALESCE(description,'') AS description,
            CAST(prix AS DECIMAL(10,2)) AS price,
            COALESCE(image,'') AS image,
            '' AS image2, '' AS image3,
            NULL AS oldPrice, NULL AS badge
     FROM service ORDER BY id_service"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']       = (int)   $r['id'];
    $r['uid']      = 'service_' . $r['id'];
    $r['price']    = (float) $r['price'];
    $r['oldPrice'] = null;
    $r['badge']    = null;
    $menuItems[] = $r;
}

// ── Fetch promotions and apply discounts to product items ──────────────────────
// Strategy:
//  1. Load all promotions; build a per-product map keeping only the BEST discount.
//  2. Walk the $menuItems array and mutate matching product entries in-place:
//       oldPrice → original price (shown crossed out)
//       price    → discounted price
//       badge    → promo label for the card corner ribbon
// Wrapped in try/catch because the promotion table columns may not exist
// in older DB migrations.
$promoItems = [];
try {
    $promoRows = $pdo->query('SELECT id_promotion, statut, taux_reduction, date_debut, date_fin, image_promotion, id_produit FROM promotion ORDER BY id_promotion')->fetchAll();
    $produitPromoMap = [];
    foreach ($promoRows as $r) {
        $promoItems[] = [
            'id'             => (int)$r['id_promotion'],
            'id_produit'     => $r['id_produit'] !== null ? (int)$r['id_produit'] : null,
            'statut'         => $r['statut'] ?? '',
            'taux_reduction' => $r['taux_reduction'] !== null ? (float)$r['taux_reduction'] : null,
            'date_debut'     => $r['date_debut'] ?? null,
            'date_fin'       => $r['date_fin']   ?? null,
            'image'          => $r['image_promotion'] ?? '',
        ];
        if ($r['id_produit'] !== null && $r['taux_reduction'] !== null) {
            $pid = (int)$r['id_produit'];
            // Only keep the single best promo per product to avoid double-discounting
            if (!isset($produitPromoMap[$pid]) || (float)$r['taux_reduction'] > $produitPromoMap[$pid]['taux']) {
                $produitPromoMap[$pid] = [
                    'taux'   => (float)$r['taux_reduction'],
                    'statut' => $r['statut'] ?? '',
                ];
            }
        }
    }
    // Apply the best available discount to each matching product
    foreach ($menuItems as &$item) {
        if ($item['category'] !== 'service' && isset($produitPromoMap[$item['id']])) {
            $promo = $produitPromoMap[$item['id']];
            $item['oldPrice'] = $item['price'];
            $item['price']    = round($item['price'] * (1 - $promo['taux'] / 100), 2);
            $item['badge']    = $promo['statut'] ?: '-'.number_format($promo['taux'],0).'%';
        }
    }
    unset($item);
} catch (Throwable $e) { /* Silently skip if promotion table/columns don’t exist yet */ }

?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orange Tech — Produits &amp; Services Télécom</title>
    <meta name="description" content="Orange Tech : smartphones, routeurs, accessoires et services de maintenance télécom. Installation fibre, réparation, configuration réseau. Commandez en ligne.">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/indexe.css?v=<?= filemtime(__DIR__.'/css/indexe.css') ?>">
    <link rel="stylesheet" href="css/dark-theme.css?v=<?= filemtime(__DIR__.'/css/dark-theme.css') ?>">
    <script src="js/theme.js?v=<?= filemtime(__DIR__.'/js/theme.js') ?>"></script>
</head>
<body>

    <?php include __DIR__ . '/includes/header.php'; ?>

    <main>

    <section class="hero" id="accueil">
        <div class="hero-content">
            <div class="hero-text">
                <div class="hero-badge">&#x1F7E0; Orange Maroc</div>
                <h1>TECH &amp; TELECOM AU MEILLEUR PRIX</h1>
                <div class="price-tag">Smartphones &middot; Routeurs &middot; Services</div>
                <p>Découvrez notre gamme complète de produits Orange et bénéficiez de nos services de maintenance télécom à domicile. Installation fibre, réparation, configuration réseau.</p>
                <a href="#catalogue" class="cta-btn">EXPLORER LE CATALOGUE</a>
            </div>
            <div class="hero-image">
                <img src="uploads/bg.png" alt="Orange Tech" class="hero-bg">
            </div>
        </div>
    </section>

    <!-- Feature badges -->
    <div class="features-bar">
        <div class="features-bar-inner">
            <div class="feature-item">
                <span class="feature-icon">&#x1F4E6;</span>
                <div><strong>Livraison rapide</strong><span>Partout au Maroc</span></div>
            </div>
            <div class="feature-item">
                <span class="feature-icon">&#x1F6E1;&#xFE0F;</span>
                <div><strong>Garantie officielle</strong><span>Produits Orange certifiés</span></div>
            </div>
            <div class="feature-item">
                <span class="feature-icon">&#x1F527;</span>
                <div><strong>Techniciens certifiés</strong><span>Intervention à domicile</span></div>
            </div>
            <div class="feature-item">
                <span class="feature-icon">&#x1F4AC;</span>
                <div><strong>Support 24/7</strong><span>Assistance disponible</span></div>
            </div>
        </div>
    </div>

    <div class="search-bar-wrap" id="searchBarWrap">
        <div class="search-bar-inner">
            <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" class="search-input" id="searchInput" placeholder="Rechercher un produit, un service..." autocomplete="off">
            <button class="search-clear" id="searchClear" title="Effacer" style="display:none">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
    </div>

    <div class="categories" id="catalogue">
        <div class="cat-container" role="tablist">
            <div class="cat-item active" data-category="all"        role="tab" tabindex="0"><div class="cat-icon">&#x1F3EA;</div><div>Tout</div></div>
            <div class="cat-item"        data-category="smartphone" role="tab" tabindex="0"><div class="cat-icon">&#x1F4F1;</div><div>Smartphones</div></div>
            <div class="cat-item"        data-category="routeur"    role="tab" tabindex="0"><div class="cat-icon">&#x1F4E1;</div><div>Routeurs</div></div>
            <div class="cat-item"        data-category="accessoire" role="tab" tabindex="0"><div class="cat-icon">&#x1F50C;</div><div>Accessoires</div></div>
            <div class="cat-item"        data-category="tablette"   role="tab" tabindex="0"><div class="cat-icon">&#x1F4BB;</div><div>Tablettes</div></div>
            <div class="cat-item"        data-category="service"    role="tab" tabindex="0"><div class="cat-icon">&#x1F527;</div><div>Services</div></div>
            <div class="cat-item"        data-category="promotions" role="tab" tabindex="0"><div class="cat-icon">&#x1F381;</div><div>Promos</div></div>
        </div>
    </div>

    <section class="section" id="menu">
        <h2 class="section-title" id="menuTitle">Notre Catalogue</h2>
        <div class="grid" id="productGrid"></div>
    </section>

    <!-- Login Modal -->
    <div class="login-modal-overlay" id="loginModalOverlay"></div>
    <div class="login-modal" id="loginModal" role="dialog" aria-modal="true">
        <div class="login-modal-header">
            <div class="login-logo">&#x1F7E0;</div>
            <h3>Connexion</h3>
            <p>Connectez-vous pour profiter de nos offres</p>
            <button class="close-login-modal" id="closeLoginModal">&times;</button>
        </div>
        <div class="login-modal-body">

            <!-- LOGIN PANEL -->
            <div class="auth-panel active" id="loginPanel">
                <div class="input-group">
                    <label for="loginEmail">Email</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <input type="email" id="loginEmail" placeholder="votre@email.com">
                    </div>
                </div>
                <div class="input-group">
                    <label for="loginPassword">Mot de passe</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="loginPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <button class="login-submit-btn" id="loginSubmitBtn">Se connecter</button>
                <div class="login-divider"><span>ou</span></div>
                <button class="register-btn" id="showRegisterBtn">Créer un compte</button>
            </div>

            <!-- REGISTER PANEL -->
            <div class="auth-panel" id="registerPanel">
                <button class="auth-back-btn" id="showLoginBtn">&#8592; Retour à la connexion</button>
                <div class="input-group">
                    <label for="regPrenom">Prénom</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input type="text" id="regPrenom" placeholder="Votre prénom">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regNom">Nom</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input type="text" id="regNom" placeholder="Votre nom">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regTelephone">Téléphone</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.6 3.37A2 2 0 0 1 3.56 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.73a16 16 0 0 0 6.29 6.29l1.85-1.85a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <input type="tel" id="regTelephone" placeholder="0612345678">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regAdresse">Adresse</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <input type="text" id="regAdresse" placeholder="Votre adresse complète">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regEmail">Email</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <input type="email" id="regEmail" placeholder="votre@email.com">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regPassword">Mot de passe <small style="color:#999">(min. 6 caractères)</small></label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="regPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <div class="input-group">
                    <label for="regConfirmPassword">Confirmer le mot de passe</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="regConfirmPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <div class="avatar-picker">
                    <label style="font-size:.85rem;color:#555;font-weight:500;align-self:flex-start">Photo de profil <small style="color:#aaa">(optionnel)</small></label>
                    <div class="avatar-preview" id="avatarPreview" title="Cliquez pour choisir une photo">
                        <span class="avatar-placeholder">👤</span>
                        <img id="avatarPreviewImg" src="" alt="preview">
                        <span class="avatar-edit-badge">✎</span>
                    </div>
                    <span class="avatar-hint">JPG, PNG, WEBP — max 2 Mo</span>
                    <input type="file" id="regPhoto" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                </div>
                <button class="login-submit-btn" id="registerSubmitBtn">Créer mon compte</button>
            </div>

        </div>
    </div>

    <!-- Cart Modal -->
    <div class="cart-overlay" id="cartOverlay"></div>
    <div class="cart-modal" id="cartModal" role="dialog" aria-modal="true">
        <div class="cart-header">
            <h2>Mon Panier</h2>
            <button class="close-cart" id="closeCart">&times;</button>
        </div>
        <div class="cart-items" id="cartItems">
            <div class="cart-empty">
                <div class="cart-empty-icon">🛒</div>
                <p>Votre panier est vide</p>
            </div>
        </div>
        <div class="cart-footer">
            <div class="cart-total">
                <span class="cart-total-label">Total :</span>
                <span class="cart-total-amount" id="cartTotal">0 DH</span>
            </div>
            <button class="checkout-btn" id="checkoutBtn" disabled>Passer la commande</button>
        </div>
    </div>

    <div class="toast-container" id="toastContainer" aria-live="polite"></div>
    <div class="loading" id="loading"><div class="spinner"></div></div>

    <!-- â”€â”€ PAYMENT MODAL â”€â”€ -->
    <div class="pay-overlay" id="payOverlay">
        <div class="pay-modal">
            <div class="pay-head">
                <h3>💳 Choisir le paiement</h3>
                <button class="pay-close" onclick="closePayModal()">×</button>
            </div>
            <div class="pay-summary">
                <span>Total à payer</span>
                <strong id="payTotalDisplay">0 DH</strong>
            </div>

            <!-- Method selector -->
            <div class="pay-methods">
                <div class="pay-method selected" id="pm-cash" onclick="selectPayMethod('cash')">
                    <span class="pm-icon">💵</span>
                    <div class="pm-name">À la livraison</div>
                    <div class="pm-desc">Payer en espèces</div>
                </div>
                <div class="pay-method" id="pm-carte" onclick="selectPayMethod('carte')">
                    <span class="pm-icon">💳</span>
                    <div class="pm-name">Carte bancaire</div>
                    <div class="pm-desc">Visa / Mastercard</div>
                </div>
                <div class="pay-method" id="pm-paypal" onclick="selectPayMethod('paypal')">
                    <span class="pm-icon">🅿️</span>
                    <div class="pm-name">PayPal</div>
                    <div class="pm-desc">Paiement sécurisé</div>
                </div>
            </div>

            <!-- Cash panel -->
            <div class="pay-panel active" id="panel-cash">
                <div class="cash-box">
                    <span class="cash-icon">👛</span>
                    <p>Votre commande sera préparée et livrée.<br>Vous réglerez le montant en espèces<br><strong>à la réception de votre commande.</strong></p>
                </div>
                <button class="pay-confirm-btn" id="payConfirmBtn" onclick="submitPayment()">✅ Confirmer la commande</button>
            </div>

            <!-- Card panel -->
            <div class="pay-panel" id="panel-carte">
                <div id="cardError" class="pay-error"></div>
                <div class="pf-group">
                    <label>Numéro de carte</label>
                    <input type="text" id="cardNumber" placeholder="1234 5678 9012 3456" oninput="formatCardNumber(this)">
                    ...
                        <input type="text" id="cardExpiry" placeholder="MM/AA" oninput="formatExpiry(this)">
                        <input type="password" id="cardCvv" placeholder="•••">
                    </div>
                </div>
                <button class="pay-confirm-btn" onclick="submitPayment()">💳 Payer maintenant</button>
            </div>

            <!-- PayPal panel -->
            <div class="pay-panel" id="panel-paypal">
                <div class="paypal-box">
                    <div style="font-size:2rem;margin-bottom:.4rem">🅿️</div>
                    <div style="font-weight:800;font-size:1.1rem;color:#003087;margin-bottom:.3rem">PayPal</div>
                    <div style="font-size:.8rem;color:#666;margin-bottom:.9rem">Connectez-vous à votre compte PayPal pour payer en toute sécurité.</div>
                    <div id="ppError" class="pay-error" style="text-align:left"></div>
                    <div class="pf-group" style="text-align:left">
                        <label>Email PayPal</label>
                        <input type="email" id="ppEmail" placeholder="exemple@email.com">
                    </div>
                    <div class="pf-group" style="text-align:left">
                        <label>Mot de passe</label>
                        <input type="password" id="ppPass" placeholder="••••••••">
                    </div>
                </div>
                <button class="pay-confirm-btn" style="background:#003087" onclick="submitPayment()">🅿️ Payer avec PayPal</button>
            </div>
        </div>
    </div>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script>

    <!-- PRODUCT DETAIL MODAL -->
    <div class="prod-overlay" id="prodOverlay">
      <div class="prod-box" id="prodBox">
        <div class="prod-img-wrap" id="prodImgWrap">
          <img class="prod-img" id="prodImg" src="" alt="">
          <button class="prod-close" id="prodClose">&times;</button>
        </div>
        <div class="prod-body">
          <div class="prod-header">
            <div class="prod-name" id="prodName"></div>
            <div class="prod-price" id="prodPrice"></div>
          </div>
          <p class="prod-desc" id="prodDesc"></p>
          <button class="prod-order-btn" id="prodOrderBtn">🛒 Commander ce produit</button>
          <div class="prod-reviews-title">⭐ Avis clients</div>
          <div class="prod-review-list" id="prodReviewList"></div>
          <div class="prod-add-review">
            <h4>✍️ Laisser un avis</h4>
            <div id="prodLoginPrompt" style="display:none;text-align:center;padding:.8rem;background:#fff5e6;border-radius:.5rem;color:#FF6600;font-size:.9rem;margin-bottom:.5rem">
              🔒 Connectez-vous pour laisser un avis
            </div>
            <div id="prodAddReviewForm">
              <div class="prod-stars" id="prodStars">
                <button class="prod-star" data-v="1">★</button>
                <button class="prod-star" data-v="2">★</button>
                <button class="prod-star" data-v="3">★</button>
                <button class="prod-star" data-v="4">★</button>
                <button class="prod-star" data-v="5">★</button>
              </div>
              <textarea class="prod-input prod-textarea" id="prodComment" placeholder="Votre commentaire..."></textarea>
              <button class="prod-submit" id="prodSubmit">Publier</button>
            </div>
          </div>
        </div>
      </div>
    </div>


        <script>
        const products = <?php echo json_encode($menuItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const promos = <?php echo json_encode($promoItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var loggedInUser = <?php echo $sessionUser ? json_encode($sessionUser) : 'null'; ?>;
    </script>
    <script src="js/indexe.js?v=<?= filemtime(__DIR__.'/js/indexe.js') ?>" charset="utf-8"></script>

    <a href="#catalogue" class="scroll-up-btn" title="Retour au catalogue" aria-label="Retour au catalogue" onclick="event.preventDefault();document.getElementById('catalogue').scrollIntoView({behavior:'smooth',block:'start'});window.scrollBy({top:-60,behavior:'smooth'})">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><polyline points="18 15 12 9 6 15"/></svg>
    </a>
</body>
</html>
