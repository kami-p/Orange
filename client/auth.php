<?php
/**
 * auth.php — Authentication & user-action endpoint (Orange Tech)
 *
 * All responses are JSON: { ok: bool, message: string, ...extras }
 *
 * Supported actions (dispatched via the 'action' field):
 *  login      — Verify credentials and open a client session
 *  register   — Create a new client account (with optional avatar photo upload)
 *  get_avis   — Fetch all reviews for a given product (public, no auth required)
 *  add_avis   — Submit a new star-rating review for a product (auth required)
 *  logout     — Destroy the current session
 *
 * Input format:
 *  - multipart/form-data when 'action' is in $_POST (used for register with photo)
 *  - application/json (raw body) for all other actions
 */
session_start();
require __DIR__ . '/../db_config.php';

header('Content-Type: application/json; charset=utf-8');

// Detect input format:
//   multipart/form-data → register-with-photo path (file uploads need $_POST/$_FILES)
//   JSON body           → all other actions (login, logout, avis, …)
if (!empty($_POST['action'])) {
    $data   = $_POST;
    $action = $_POST['action'];
} else {
    $data   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $data['action'] ?? '';
}

// ── Response helper ──────────────────────────────────────────────────────────────
/**
 * Emit a JSON response and halt execution.
 *
 * @param bool   $ok    Whether the operation succeeded
 * @param string $msg   Human-readable status or error message
 * @param array  $extra Optional extra fields merged into the response payload
 */
function resp(bool $ok, string $msg, array $extra = []): void {
    echo json_encode(array_merge(['ok' => $ok, 'message' => $msg], $extra));
    exit;
}

// ── LOGIN ────────────────────────────────────────────────────────────────────
// Authenticates a client by email + password.
// On success: populates the PHP session and returns name + photo to the JS caller
//             so the header can be updated without a page reload.
// On failure: returns a generic error (same message for bad email AND bad password
//             to avoid user enumeration).
// Expects: JSON { email, password }
// Returns: JSON { ok, message, name, photo }
if ($action === 'login') {
    $email = trim($data['email'] ?? '');
    $pass  = $data['password'] ?? '';

    // Reject immediately if either field is empty to avoid a pointless DB query
    if (!$email || !$pass) resp(false, 'Veuillez remplir tous les champs.');

    global $pdo;
    // LIMIT 1 — email is unique, but makes the intent explicit and avoids extra rows
    $stmt = $pdo->prepare('SELECT id_client, nom, prenom, mot_de_passe, photo FROM client WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Intentionally use the same error for both "user not found" and "wrong password"
    // so an attacker cannot determine whether an email address is registered
    if (!$user || !password_verify($pass, $user['mot_de_passe'])) {
        resp(false, 'Email ou mot de passe incorrect.');
    }

    // Remove any stale technicien session to prevent privilege bleed
    unset($_SESSION['technicien_id'], $_SESSION['technicien_email'], $_SESSION['technicien_secteur']);
    
    // Populate the client session
    $_SESSION['user_id']    = $user['id_client'];
    $_SESSION['user_name']  = $user['prenom'] . ' ' . $user['nom'];
    $_SESSION['user_photo'] = $user['photo'];
    resp(true, 'Connexion réussie!', ['name' => $_SESSION['user_name'], 'photo' => $user['photo']]);
}

// ── REGISTER ─────────────────────────────────────────────────────────────────
if ($action === 'register') {
    $nom       = trim($data['nom']       ?? '');
    $prenom    = trim($data['prenom']    ?? '');
    $email     = trim($data['email']     ?? '');
    $pass      = $data['password']       ?? '';
    $telephone = trim($data['telephone'] ?? '');
    $adresse   = trim($data['adresse']   ?? '');

    if (!$nom || !$prenom || !$email || !$pass || !$telephone || !$adresse) resp(false, 'Veuillez remplir tous les champs.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) resp(false, 'Email invalide.');
    if (!preg_match('/^\d{10}$/', $telephone)) resp(false, 'Le numéro de téléphone doit contenir exactement 10 chiffres.');
    if (strlen($pass) < 6) resp(false, 'Le mot de passe doit contenir au moins 6 caractères.');

    // ── Handle optional profile photo ────────────────────────────────────────
    $photoPath = null;
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
        $mime    = mime_content_type($_FILES['photo']['tmp_name']);
        if (!in_array($mime, $allowed)) resp(false, 'Format de photo invalide (jpg/png/gif/webp).');
        if ($_FILES['photo']['size'] > 2 * 1024 * 1024) resp(false, 'Photo trop volumineuse (max 2 Mo).');
        $ext       = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $filename  = 'u_' . uniqid() . '.' . strtolower($ext);
        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $filename)) {
            resp(false, "Erreur lors de l'upload de la photo.");
        }
        $photoPath = 'uploads/' . $filename;
    }

    global $pdo;
    $check = $pdo->prepare('SELECT id_client FROM client WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) resp(false, 'Cet email est déjà utilisé.');

    $hash = password_hash($pass, PASSWORD_BCRYPT);
    $ins  = $pdo->prepare(
        'INSERT INTO client (nom, prenom, email, mot_de_passe, telephone, adresse, photo) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([$nom, $prenom, $email, $hash, $telephone, $adresse, $photoPath]);

    // Clear any technicien session data
    unset($_SESSION['technicien_id'], $_SESSION['technicien_email'], $_SESSION['technicien_secteur']);
    
    $_SESSION['user_id']    = (int) $pdo->lastInsertId();
    $_SESSION['user_name']  = $prenom . ' ' . $nom;
    $_SESSION['user_photo'] = $photoPath;
    resp(true, 'Compte créé avec succès!', ['name' => $_SESSION['user_name'], 'photo' => $photoPath]);
}

// ── GET AVIS (reviews) ───────────────────────────────────────────────────────
// Returns all reviews for the requested product, newest first.
// Public endpoint — no authentication required.
// The LEFT JOIN on client uses COALESCE so deleted accounts show as 'Anonyme'.
// Expects: JSON { id_produit: int }
// Returns: JSON { ok, reviews: [{ nom, note, commentaire, date_avis }] }
if ($action === 'get_avis') {
    $id_produit = (int) ($data['id_produit'] ?? 0);
    if (!$id_produit) resp(false, 'Produit introuvable.');
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT
            COALESCE(c.prenom, \'Anonyme\') AS nom,   -- Fallback when linked client was deleted
            a.note,
            a.commentaire,
            a.date_avis
        FROM avis a
        LEFT JOIN client c ON c.id_client = a.id_client
        WHERE a.id_produit = ?
        ORDER BY a.date_avis DESC
    ');
    $stmt->execute([$id_produit]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['ok' => true, 'reviews' => $rows]);
    exit;
}

// ── ADD AVIS (submit a review) ───────────────────────────────────────────────
// Inserts a new review row linked to the logged-in client and nominated product.
// Auth-gated: anonymous users receive an error.
// Validates: product ID must exist (non-zero), note must be 1–5, comment is required.
// Expects: JSON { id_produit: int, note: int, commentaire: string }
// Returns: JSON { ok, message }
if ($action === 'add_avis') {
    // Only authenticated clients may post reviews
    if (empty($_SESSION['user_id'])) resp(false, 'Vous devez être connecté pour laisser un avis.');
    $id_produit    = (int)   ($data['id_produit']    ?? 0);
    $note        = (int)   ($data['note']        ?? 0);
    $commentaire = trim($data['commentaire'] ?? '');
    if (!$id_produit)              resp(false, 'Produit introuvable.');       // Invalid or missing product ID
    if ($note < 1 || $note > 5)  resp(false, 'Note invalide.');           // Stars must be in range 1–5
    if (!$commentaire)           resp(false, 'Veuillez écrire un commentaire.');  // Empty comment rejected
    global $pdo;
    $ins = $pdo->prepare('INSERT INTO avis (id_client, id_produit, note, commentaire) VALUES (?, ?, ?, ?)');
    $ins->execute([$_SESSION['user_id'], $id_produit, $note, $commentaire]);
    resp(true, 'Avis publié!');
}

// ── LOGOUT ───────────────────────────────────────────────────────────────────
// Destroys the entire PHP session, clearing all session variables.
// The JS caller is expected to reload or redirect after receiving { ok: true }.
// Expects: JSON { action: 'logout' }
// Returns: JSON { ok, message }
if ($action === 'logout') {
    session_destroy();   // Invalidates the session ID and clears all session data
    resp(true, 'Déconnecté.');
}

// ── Unknown action fallback ─────────────────────────────────────────────────
// Reached only if none of the action blocks above matched — bad or missing 'action' value.
resp(false, 'Action inconnue.');
