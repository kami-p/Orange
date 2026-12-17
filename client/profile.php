<?php
/**
 * profile.php — Client profile page (Orange Tech)
 *
 * Responsibilities:
 *  - AJAX endpoints (dispatched via ?action=...):
 *      checkout        — Place a new order from the session cart
 *      cancel_order    — Cancel a pending order belonging to the logged-in user
 *      clear_history   — Delete finalized (delivered / cancelled) orders
 *      update_profile  — Update client personal info and avatar photo
 *      change_password — Validate and update the client password
 *  - Full-page POST fallbacks for profile update and password change
 *  - Fetches and renders active orders and order history for the current user
 */
session_start();
require __DIR__ . '/../db_config.php';

/**
 * Emit a JSON response, set the correct Content-Type header, and halt execution.
 *
 * @param array $d Associative array that will be encoded to JSON
 */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }

/**
 * Emit a successful JSON response: { ok: true, ...extra }.
 *
 * @param array $x Optional extra fields to merge into the response payload
 */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }

/**
 * Emit an error JSON response: { ok: false, error: $m }.
 *
 * @param string $m Human-readable error description sent back to the client
 */
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// ── Auth guard ────────────────────────────────────────────────────────────────
// If the session has no user_id the visitor is not authenticated.
// AJAX calls receive a JSON error; regular page visits are redirected to home.
if (empty($_SESSION['user_id'])) {
    if (($_GET['action'] ?? '') !== '') jErr('Non connecté');
    header('Location: /index.php');
    exit;
}

// ── CHECKOUT ACTION (AJAX) ────────────────────────────────────────────────────
// Creates a new order from the current session cart.
// Inserts: commande (parent row) → ligne_commande (one row per cart item) → paiement.
// All three writes are wrapped in a transaction for atomicity.
// Expects: POST body JSON with optional 'methode' (cash | carte | paypal).
// Returns: JSON { ok, id_commande, total, methode }
if (($_GET['action'] ?? '') === 'checkout' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $userId  = (int) $_SESSION['user_id'];
    $cart    = $_SESSION['cart'] ?? [];   // Cart items stored in the PHP session
    $input   = json_decode(file_get_contents('php://input'), true);
    // Accept only whitelisted payment methods; fall back to 'cash' for any unknown value
    $methode = in_array($input['methode'] ?? '', ['cash','carte','paypal']) ? $input['methode'] : 'cash';

    if (empty($cart)) jErr('Panier vide');

    // Sum up the order total from session cart data (price × quantity per item)
    $total = 0;
    foreach ($cart as $item) {
        $total += (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 1);
    }

    try {
        // Begin transaction — all inserts succeed together or are rolled back
        $pdo->beginTransaction();

        // 1) Insert the parent order row with initial status 'en_attente'
        $stmt = $pdo->prepare('
            INSERT INTO commande (id_client, date_commande, statut_commande, total)
            VALUES (?, NOW(), \'en_attente\', ?)
        ');
        $stmt->execute([$userId, $total]);
        $orderId = (int) $pdo->lastInsertId();   // Retrieve auto-generated order ID

        // 2) Prepare the line-item insert once and reuse it for each cart entry
        $lineStmt = $pdo->prepare('
            INSERT INTO ligne_commande (id_commande, id_produit, id_service, quantite, prix_unitaire)
            VALUES (?, ?, ?, ?, ?)
        ');

        // id_produit and id_service are mutually exclusive foreign keys:
        //   - produits → id_produit set,   id_service NULL
        //   - services → id_service set, id_produit NULL
        foreach ($cart as $item) {
            $itemId    = (int)   ($item['id']       ?? 0);
            $qty       = (int)   ($item['quantity'] ?? 1);
            $price     = (float) ($item['price']    ?? 0);
            $category  = $item['category'] ?? '';
            $idProduit = $category === 'service' ? null : $itemId;   // NULL when item is a service
            $idService = $category === 'service' ? $itemId : null;   // NULL when item is a produit
            $lineStmt->execute([$orderId, $idProduit, $idService, $qty, $price]);
        }

        // 3) Insert the corresponding payment record for this order
        $pdo->prepare('
            INSERT INTO paiement (id_commande, date_paiement, montant)
            VALUES (?, NOW(), ?)
        ')->execute([$orderId, $total]);

        $pdo->commit();
        $_SESSION['cart'] = [];   // Empty the session cart after successful placement
        jOk(['id_commande'=>$orderId,'total'=>$total,'methode'=>$methode]);

    } catch (Throwable $e) {
        // On any failure, roll back all changes so the DB stays consistent
        $pdo->rollBack();
        jErr('Erreur serveur: '.$e->getMessage());
    }
}

// ── CANCEL ORDER ACTION (AJAX) ────────────────────────────────────────────────
// Transitions a pending order to status 'annulee' (cancelled).
// Security policy enforced in a single UPDATE:
//   - id_client = session user → prevents cancelling another user's order
//   - statut_commande = 'en_attente' → only pending orders can be cancelled
// Expects: POST body JSON with 'id_commande' (integer).
// Returns: JSON { ok } on success or { ok: false, error } on failure.
if (($_GET['action'] ?? '') === 'cancel_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $userId  = (int) $_SESSION['user_id'];
    $input   = json_decode(file_get_contents('php://input'), true);
    $orderId = (int)($input['id_commande'] ?? 0);
    if (!$orderId) jErr('Commande invalide');   // Reject missing or zero IDs early

    // One atomic UPDATE handles both ownership and status validation.
    // rowCount() returns 0 if no row matched (wrong user, wrong status, or bad ID).
    $stmt = $pdo->prepare('
        UPDATE commande
        SET statut_commande = \'annulee\'
        WHERE id_commande = ? AND id_client = ? AND statut_commande = \'en_attente\'
    ');
    $stmt->execute([$orderId, $userId]);

    if ($stmt->rowCount() > 0) {
        jOk();   // Order successfully cancelled
    } else {
        // Could be: wrong user, order not found, or already processed past en_attente
        jErr("Impossible d'annuler cette commande");
    }
}

// ── CLEAR HISTORY ACTION (AJAX) ──────────────────────────────────────────────
// Permanently deletes the current user's finalized orders from the database.
// Only orders with status 'livree' (delivered) or 'annulee' (cancelled) are removed.
// Active orders (en_attente, confirmee, en_cours, en_livraison) are never touched.
// Returns: JSON { ok, deleted } where 'deleted' is the number of rows removed.
if (($_GET['action'] ?? '') === 'clear_history' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) $_SESSION['user_id'];
    // Scope the DELETE to this user AND only finalized statuses for safety
    $stmt = $pdo->prepare('
        DELETE FROM commande
        WHERE id_client = ?
          AND statut_commande IN (\'terminee\', \'annulee\')
    ');
    $stmt->execute([$userId]);
    jOk(['deleted'=>$stmt->rowCount()]);   // Return how many rows were removed
}

// ── UPDATE PROFILE (AJAX) ────────────────────────────────────────────────────
// Updates the client's personal info (name, phone, address) and optionally
// replaces the avatar photo. Sent as multipart/form-data so $_POST and
// $_FILES are both available.
// Returns: JSON { ok, photo, name } where photo is the new relative path
//          (or null) and name is the formatted full name.
if (($_GET['action'] ?? '') === 'update_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId    = (int) $_SESSION['user_id'];
    // Trim whitespace from all text fields to avoid accidental leading/trailing spaces
    $newPrenom = trim($_POST['prenom']    ?? '');
    $newNom    = trim($_POST['nom']       ?? '');
    $newTel    = trim($_POST['telephone'] ?? '');
    $newAdr    = trim($_POST['adresse']   ?? '');
    // First and last name are mandatory
    if (!$newPrenom || !$newNom) jErr('Prénom et nom sont requis.');
    // Phone must be exactly 10 digits (Moroccan format)
    if (!$newTel || !preg_match('/^\d{10}$/', $newTel)) jErr('Le numéro de téléphone doit contenir exactement 10 chiffres.');

    // Retrieve the current photo path so we can delete it if a new one is uploaded
    $row = $pdo->prepare('SELECT photo FROM client WHERE id_client=?');
    $row->execute([$userId]);
    $newPhoto = $row->fetchColumn() ?: null;

    // Handle optional photo upload
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        // Whitelist of accepted MIME types to prevent arbitrary file uploads
        $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
        $mime    = mime_content_type($_FILES['photo']['tmp_name']);   // Verify by content, not extension
        if (!in_array($mime, $allowed)) jErr('Format de photo invalide (jpg/png/gif/webp).');
        if ($_FILES['photo']['size'] > 2*1024*1024) jErr('Photo trop volumineuse (max 2 Mo).');
        // Remove the previous avatar file from disk to avoid orphaned files
        if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) @unlink(__DIR__ . '/../' . $newPhoto);
        $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $filename = 'u_' . uniqid() . '.' . strtolower($ext);   // Unique filename to prevent collisions
        $dir      = __DIR__ . '/../uploads/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);              // Create uploads dir if it doesn't exist yet
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) jErr("Erreur lors de l'upload.");
        $newPhoto = 'uploads/' . $filename;   // Store relative path in the DB
    }

    // Persist the updated profile data
    $pdo->prepare('UPDATE client SET prenom=?, nom=?, telephone=?, adresse=?, photo=? WHERE id_client=?')
        ->execute([$newPrenom, $newNom, $newTel, $newAdr, $newPhoto, $userId]);
    // Keep the session in sync so the header reflects the new name/photo immediately
    $_SESSION['user_name']  = $newPrenom . ' ' . $newNom;
    $_SESSION['user_photo'] = $newPhoto;
    jOk(['photo'=>$newPhoto, 'name'=>$newPrenom.' '.$newNom]);
}

// ── CHANGE PASSWORD (AJAX) ───────────────────────────────────────────────────
// Validates the current password then stores a new bcrypt hash.
// Expects: POST body JSON with current_password, new_password, confirm_password.
// Returns: JSON { ok } on success or { ok: false, error } with a descriptive message.
if (($_GET['action'] ?? '') === 'change_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId    = (int) $_SESSION['user_id'];
    $input     = json_decode(file_get_contents('php://input'), true) ?? [];
    $currentPw = $input['current_password'] ?? '';
    $newPw     = $input['new_password']     ?? '';
    $confirmPw = $input['confirm_password'] ?? '';

    // Fetch the current bcrypt hash from the database for verification
    $row = $pdo->prepare('SELECT mot_de_passe FROM client WHERE id_client=?');
    $row->execute([$userId]);
    $hash = $row->fetchColumn();

    // Verify the submitted current password against the stored hash
    if (!password_verify($currentPw, $hash)) jErr('Mot de passe actuel incorrect.');
    // Enforce a minimum length policy
    if (strlen($newPw) < 6) jErr('Le mot de passe doit contenir au moins 6 caractères.');
    // Ensure both new-password fields match before writing
    if ($newPw !== $confirmPw) jErr('Les mots de passe ne correspondent pas.');
    // Store as a new bcrypt hash — never store plaintext passwords
    $pdo->prepare('UPDATE client SET mot_de_passe=? WHERE id_client=?')
        ->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
    jOk();
}

// ── Page-level data initialisation ───────────────────────────────────────────
// These values power the page render below; the session already holds basic info
// for the header, but we re-query the DB for up-to-date profile fields.
$userId   = (int)  $_SESSION['user_id'];
$userName = $_SESSION['user_name']  ?? '';
$userPhoto= $_SESSION['user_photo'] ?? null;

// ── Fetch complete client row ─────────────────────────────────────────────────
// Retrieves all editable profile fields for the current user.
$stmt = $pdo->prepare('SELECT nom, prenom, email, telephone, adresse, photo FROM client WHERE id_client = ?');
$stmt->execute([$userId]);
$client = $stmt->fetch();

// ── Fetch all orders for this client ─────────────────────────────────────────
// LEFT JOIN intervention so we also get on-site address and status when available.
// Results are ordered newest-first so the most recent order appears at the top.
$orders = $pdo->prepare('
    SELECT
        c.id_commande,
        c.date_commande,
        c.statut_commande,
        c.total,
        i.statut_intervention AS statut_livraison,
        i.adresse_intervention AS adresse_livraison,
        i.date_intervention AS date_livraison
    FROM commande c
    LEFT JOIN intervention i ON i.id_commande = c.id_commande
    WHERE c.id_client = ?
    ORDER BY c.date_commande DESC
');
$orders->execute([$userId]);
$orderList = $orders->fetchAll();

// ── Fetch line items for every order ─────────────────────────────────────────
// COALESCE merges produit name and service name into a single 'nom_produit' column
// since each ligne_commande row references exactly one of the two.
// Keyed by id_commande for O(1) lookup during HTML rendering below.
$orderDetails = [];
foreach ($orderList as $order) {
    $lines = $pdo->prepare('
        SELECT
            lc.quantite,
            lc.prix_unitaire,
            COALESCE(p.nom_produit, b.nom_service) AS nom_produit
        FROM ligne_commande lc
        LEFT JOIN produit   p ON p.id_produit   = lc.id_produit
        LEFT JOIN service b ON b.id_service = lc.id_service
        WHERE lc.id_commande = ?
    ');
    $lines->execute([$order['id_commande']]);
    $orderDetails[$order['id_commande']] = $lines->fetchAll();
}

// ── Split orders into active and history ─────────────────────────────────────
// Active orders are shown prominently at the top of the orders panel.
// Completed or cancelled orders are grouped in the collapsible history section.
$activeStatuses  = ['en_attente','en_livraison','confirmee','en_cours','en_traitement'];
$activeOrders    = array_filter($orderList, fn($o) => in_array($o['statut_commande'], $activeStatuses));
$historyOrders   = array_filter($orderList, fn($o) => !in_array($o['statut_commande'], $activeStatuses));

$flash = '';   // Flash message key for the profile update form ('success' | 'error' | 'tel_invalid')
// ── Handle profile update form (non-AJAX fallback POST) ──────────────────────
// This block handles the traditional HTML form POST (no JavaScript).
// The AJAX path (action=update_profile) is preferred and handled above.
// On success, the in-memory $client array and session are updated so the page
// renders the new values without a second DB query.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newPrenom = trim($_POST['prenom'] ?? '');
    $newNom    = trim($_POST['nom']    ?? '');
    $newTel    = trim($_POST['telephone'] ?? '');
    $newAdr    = trim($_POST['adresse']   ?? '');
    $newPhoto  = $client['photo'];   // Keep existing photo unless a new one is uploaded

    if ($newPrenom && $newNom) {
        // Validate phone: must be exactly 10 digits
        if (!$newTel || !preg_match('/^\d{10}$/', $newTel)) {
            $flash = 'tel_invalid';
        } else {
        // ── Optional: replace the avatar photo ───────────────────────────────
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
            $mime    = mime_content_type($_FILES['photo']['tmp_name']);   // Check by content
            if (in_array($mime, $allowed) && $_FILES['photo']['size'] <= 2*1024*1024) {
                // Remove the old avatar file before saving the new one
                if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) {
                    @unlink(__DIR__ . '/../' . $newPhoto);
                }
                $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                $filename = 'u_' . uniqid() . '.' . strtolower($ext);   // Unique filename
                $dir      = __DIR__ . '/../uploads/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) {
                    $newPhoto = 'uploads/' . $filename;
                }
            }
        }

        // Persist the updated fields in the database
        $upd = $pdo->prepare('UPDATE client SET prenom=?, nom=?, telephone=?, adresse=?, photo=? WHERE id_client=?');
        $upd->execute([$newPrenom, $newNom, $newTel, $newAdr, $newPhoto, $userId]);

        // Sync session so the header navbar reflects the change immediately
        $_SESSION['user_name']  = $newPrenom . ' ' . $newNom;
        $_SESSION['user_photo'] = $newPhoto;

        // Update the in-memory $client array to avoid a second DB query for the render
        $client['prenom']    = $newPrenom;
        $client['nom']       = $newNom;
        $client['telephone'] = $newTel;
        $client['adresse']   = $newAdr;
        $client['photo']     = $newPhoto;
        $userName  = $_SESSION['user_name'];
        $userPhoto = $newPhoto;
        $flash = 'success';
        } // end else (tel valid)
    } else {
        $flash = 'error';   // Prenom or nom is empty
    }
}

$flashPw = '';   // Flash message key for the password form ('success' | 'wrong' | 'short' | 'mismatch')
// ── Handle password change form (non-AJAX fallback POST) ─────────────────────
// Like the profile form above, this is the traditional form POST fallback.
// The AJAX path (action=change_password) handles the typical JS-enabled case.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPw  = $_POST['current_password']  ?? '';
    $newPw      = $_POST['new_password']       ?? '';
    $confirmPw  = $_POST['confirm_password']   ?? '';

    // Load the stored bcrypt hash for verification
    $row = $pdo->prepare('SELECT mot_de_passe FROM client WHERE id_client = ?');
    $row->execute([$userId]);
    $hash = $row->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        $flashPw = 'wrong';      // Submitted current password did not match
    } elseif (strlen($newPw) < 6) {
        $flashPw = 'short';      // New password is too short (< 6 characters)
    } elseif ($newPw !== $confirmPw) {
        $flashPw = 'mismatch';   // Confirmation field doesn't match the new password
    } else {
        // Store a fresh bcrypt hash — PASSWORD_DEFAULT ensures future-proof hashing
        $pdo->prepare('UPDATE client SET mot_de_passe = ? WHERE id_client = ?')
            ->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
        $flashPw = 'success';
    }
}

// ── Status helpers ────────────────────────────────────────────────────────────
/**
 * Map an order status string to a display label, badge colour, and icon emoji.
 *
 * Used when rendering order cards in both the active panel and the history section.
 * Covers all possible statut_commande values stored in the database:
 *   en_attente   — order placed, waiting for confirmation
 *   confirmee    — confirmed by the kitchen / admin
 *   en_cours     — order being prepared
 *   en_livraison — out for delivery
 *   livree       — successfully delivered
 *   annulee      — cancelled by the client or admin
 *
 * @param  string $s  The raw status string from the commande table
 * @return array{label: string, color: string, icon: string}
 */
function statusLabel(string $s): array {
    return match($s) {
        'en_attente'   => ['label' => 'En attente',    'color' => '#f59e0b', 'icon' => '⏳'],
        'en_traitement'=> ['label' => 'En traitement',  'color' => '#8b5cf6', 'icon' => '🔧'],
        'en_livraison' => ['label' => 'En livraison',  'color' => '#8b5cf6', 'icon' => '🚗'],
        'confirmee'    => ['label' => 'Confirmée',     'color' => '#3b82f6', 'icon' => '✅'],
        'en_cours'     => ['label' => 'En cours',      'color' => '#3b82f6', 'icon' => '🔄'],
        'livree'       => ['label' => 'Livrée',        'color' => '#10b981', 'icon' => '✅'],
        'terminee'     => ['label' => 'Terminée',      'color' => '#10b981', 'icon' => '✅'],
        'annulee'      => ['label' => 'Annulée',       'color' => '#ef4444', 'icon' => '❌'],
        default        => ['label' => ucfirst($s),     'color' => '#6b7280', 'icon' => '❓'],
    };
}

$sessionUser    = $_SESSION['user_name']  ?? null;
$sessionPhoto   = $_SESSION['user_photo'] ?? null;
$basePath       = '../';
$hideNavExtras  = false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Profil — Orange Tech</title>
<meta name="description" content="Gérez votre profil client Orange Tech : modifiez vos informations, consultez vos commandes en cours et votre historique.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
<link rel="stylesheet" href="../css/profile.css?v=<?= filemtime(__DIR__.'/../css/profile.css') ?>">
<link rel="stylesheet" href="../css/dark-theme.css?v=<?= filemtime(__DIR__.'/../css/dark-theme.css') ?>">
<script src="../js/theme.js?v=<?= filemtime(__DIR__.'/../js/theme.js') ?>"></script>
</head>
<body>

<div id="profileToastContainer" class="profile-toast-container"></div>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main class="container">
    <h1 class="sr-only">Mon profil client</h1>

    <aside class="profile-sidebar">
        <div class="profile-sidebar-header">
            <div class="profile-avatar-wrap">
                <?php if ($client['photo']): ?>
                    <img class="profile-avatar" src="../<?= htmlspecialchars($client['photo']) ?>" alt="avatar">
                <?php else: ?>
                    <img class="profile-avatar" src="../uploads/default-avatar.png" alt="avatar">
                <?php endif; ?>
            </div>
            <div class="profile-name"><?= htmlspecialchars($client['prenom'] . ' ' . $client['nom']) ?></div>
            <div class="profile-email"><?= htmlspecialchars($client['email']) ?></div>
        </div>
        <nav class="profile-nav">
            <a href="javascript:void(0)" class="profile-nav-item active" onclick="switchProfileTab('orders')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Mes commandes</span>
            </a>
            <a href="javascript:void(0)" class="profile-nav-item" onclick="switchProfileTab('profile')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>Modifier le profil</span>
            </a>
        </nav>
    </aside>

    <div class="profile-content">
        <!-- Orders panel -->
        <div class="profile-panel active" id="panel-orders">
            <div class="card">
                <div class="orders-header">
                    <div class="orders-header-left">
                        <h2>📋 Mes commandes</h2>
                        <p id="activeOrderCount"><?= count($activeOrders) ?> commande<?= count($activeOrders) !== 1 ? 's' : '' ?> en cours</p>
                    </div>
                </div>
                <div class="orders-panel" id="activePanel" style="padding:.8rem 0 .5rem">
                    <?php if (empty($activeOrders)): ?>
                        <div class="no-orders">
                            <span>🛒</span>
                            <p>Aucune commande en cours.</p>
                            <a href="../index.php#menu" style="color:var(--red);font-weight:600;font-size:.9rem;text-decoration:none">Commander maintenant →</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($activeOrders as $order):
                            $st    = statusLabel($order['statut_commande']);
                            $lines = $orderDetails[$order['id_commande']] ?? [];
                        ?>
                        <div class="order-card" onclick="this.classList.toggle('open')">
                            <div class="order-card-head">
                                <div class="order-meta">
                                    <span class="order-id">#<?= $order['id_commande'] ?></span>
                                    <span class="order-date"><?= date('d/m/Y H:i', strtotime($order['date_commande'])) ?></span>
                                </div>
                                <div class="order-right">
                                    <span class="order-status-pill" style="background:<?= $st['color'] ?>"><?= $st['icon'] ?> <?= $st['label'] ?></span>
                                    <span class="order-total"><?= number_format($order['total'], 2) ?> DH</span>
                                    <?php if ($order['statut_commande'] === 'en_attente'): ?>
                                    <button class="cancel-btn" onclick="event.stopPropagation(); cancelOrder(this, <?= $order['id_commande'] ?>)">✕ Annuler</button>
                                    <?php endif; ?>
                                    <span class="order-chevron">›</span>
                                </div>
                            </div>
                            <div class="order-lines">
                                <?php foreach ($lines as $line): ?>
                                <div class="order-line">
                                    <div>
                                        <div class="order-line-name"><?= htmlspecialchars($line['nom_produit'] ?? 'Article') ?></div>
                                        <div class="order-line-qty">x<?= $line['quantite'] ?></div>
                                    </div>
                                    <div class="order-line-price"><?= number_format($line['prix_unitaire'] * $line['quantite'], 2) ?> DH</div>
                                </div>
                                <?php endforeach; ?>
                                <?php if ($order['adresse_livraison']): ?>
                                <div class="order-delivery">
                                    🚗 <span>Livraison : <?= htmlspecialchars($order['adresse_livraison']) ?>
                                    <?php if ($order['statut_livraison']): ?>
                                     — <strong><?= htmlspecialchars($order['statut_livraison']) ?></strong>
                                    <?php endif; ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!empty($historyOrders)): ?>
                <div class="history-section">
                    <button class="history-toggle-btn" id="historyToggleBtn" onclick="toggleHistory()">
                        <span class="htb-left">
                            📜 Historique des commandes
                            <span class="htb-count"><?= count($historyOrders) ?></span>
                        </span>
                        <span class="htb-arrow">▼</span>
                    </button>
                    <div class="history-body" id="historyBody">
                        <?php foreach ($historyOrders as $order):
                            $st    = statusLabel($order['statut_commande']);
                            $lines = $orderDetails[$order['id_commande']] ?? [];
                        ?>
                        <div class="order-card" onclick="this.classList.toggle('open')">
                            <div class="order-card-head">
                                <div class="order-meta">
                                    <span class="order-id">#<?= $order['id_commande'] ?></span>
                                    <span class="order-date"><?= date('d/m/Y H:i', strtotime($order['date_commande'])) ?></span>
                                </div>
                                <div class="order-right">
                                    <span class="order-status-pill" style="background:<?= $st['color'] ?>"><?= $st['icon'] ?> <?= $st['label'] ?></span>
                                    <span class="order-total"><?= number_format($order['total'], 2) ?> DH</span>
                                    <button class="reorder-btn" onclick="event.stopPropagation(); reorderOrder(<?= $order['id_commande'] ?>)" title="Commander à nouveau">🔄</button>
                                    <span class="order-chevron">›</span>
                                </div>
                            </div>
                            <div class="order-lines">
                                <?php foreach ($lines as $line): ?>
                                <div class="order-line">
                                    <div>
                                        <div class="order-line-name"><?= htmlspecialchars($line['nom_produit'] ?? 'Article') ?></div>
                                        <div class="order-line-qty">x<?= $line['quantite'] ?></div>
                                    </div>
                                    <div class="order-line-price"><?= number_format($line['prix_unitaire'] * $line['quantite'], 2) ?> DH</div>
                                </div>
                                <?php endforeach; ?>
                                <?php if ($order['adresse_livraison']): ?>
                                <div class="order-delivery">
                                    🚗 <span>Livraison : <?= htmlspecialchars($order['adresse_livraison']) ?>
                                    <?php if ($order['statut_livraison']): ?>
                                     — <strong><?= htmlspecialchars($order['statut_livraison']) ?></strong>
                                    <?php endif; ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Profile edit panel -->
        <div class="profile-panel" id="panel-profile">
            <div class="card">
                <div class="profile-body">
                    <h2>✏️ Modifier le profil</h2>

                    <?php if ($flash === 'success'): ?>
                        <div class="flash success">✅ Profil mis à jour avec succès!</div>
                    <?php elseif ($flash === 'error'): ?>
                        <div class="flash error">❌ Veuillez remplir les champs obligatoires.</div>
                    <?php elseif ($flash === 'tel_invalid'): ?>
                        <div class="flash error">❌ Le numéro de téléphone est obligatoire et doit contenir exactement 10 chiffres.</div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" id="profileUpdateForm" novalidate>
                        <div class="form-avatar-row">
                            <div class="form-avatar-preview" id="formAvatarPreview" title="Choisir une photo">
                                <?php if ($client['photo']): ?>
                                    <img id="formAvatarImg" src="../<?= htmlspecialchars($client['photo']) ?>" style="display:block" alt="avatar">
                                <?php else: ?>
                                    <img id="formAvatarImg" src="../uploads/default-avatar.png" style="display:block" alt="avatar">
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="form-avatar-hint">Photo de profil</div>
                                <div class="form-avatar-change" onclick="document.getElementById('profilePhotoInput').click()">📷 Changer la photo</div>
                                <input type="file" name="photo" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Prénom *</label>
                            <input type="text" id="profilePrenom" name="prenom" value="<?= htmlspecialchars($client['prenom']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Nom *</label>
                            <input type="text" id="profileNom" name="nom" value="<?= htmlspecialchars($client['nom']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Téléphone</label>
                            <input type="tel" name="telephone" id="profileTelephone" value="<?= htmlspecialchars($client['telephone'] ?? '') ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Adresse</label>
                            <input type="text" id="profileAdresse" name="adresse" value="<?= htmlspecialchars($client['adresse'] ?? '') ?>">
                        </div>
                        <button type="submit" name="update_profile" class="save-btn">💾 Enregistrer</button>
                    </form>
                </div>
            </div>

            <div class="card" style="margin-top:1.2rem">
                <div class="profile-body">
                    <h2>🔒 Changer le mot de passe</h2>

                    <?php if ($flashPw === 'success'): ?>
                        <div class="flash success">✅ Mot de passe modifié avec succès !</div>
                    <?php elseif ($flashPw === 'wrong'): ?>
                        <div class="flash error">❌ Mot de passe actuel incorrect.</div>
                    <?php elseif ($flashPw === 'short'): ?>
                        <div class="flash error">❌ Le nouveau mot de passe doit contenir au moins 6 caractères.</div>
                    <?php elseif ($flashPw === 'mismatch'): ?>
                        <div class="flash error">❌ Les deux nouveaux mots de passe ne correspondent pas.</div>
                    <?php endif; ?>

                    <form method="POST" id="pwChangeForm" novalidate>
                        <div class="form-group">
                            <label>Mot de passe actuel</label>
                            <div class="pw-wrap">
                                <input type="password" name="current_password" id="pwCurrent" required autocomplete="current-password">
                                <button type="button" class="pw-eye" onclick="togglePw('pwCurrent',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Nouveau mot de passe</label>
                            <div class="pw-wrap">
                                <input type="password" name="new_password" id="pwNew" required autocomplete="new-password">
                                <button type="button" class="pw-eye" onclick="togglePw('pwNew',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Confirmer le nouveau mot de passe</label>
                            <div class="pw-wrap">
                                <input type="password" name="confirm_password" id="pwConfirm" required autocomplete="new-password">
                                <button type="button" class="pw-eye" onclick="togglePw('pwConfirm',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                        </div>
                        <button type="submit" name="change_password" class="save-btn">🔒 Modifier le mot de passe</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

</main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="../js/profile.js?v=<?= filemtime(__DIR__.'/../js/profile.js') ?>"></script>
</body>
</html>
