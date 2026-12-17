<?php
/**
 * admin/index.php — Administration panel (Orange Tech)
 *
 * Single-file admin: handles all AJAX endpoints AND renders the HTML admin UI.
 * Session key: $_SESSION['admin_id']
 *
 * AJAX actions (POST ?action=...):
 *   admin_login          — authenticate admin (JSON body)
 *   update_status        — change order status
 *   delete_client        — delete a client account
 *   create_technicien       — create a delivery driver (multipart/form-data)
 *   update_technicien    — update technicien details
 *   delete_technicien       — remove a delivery driver
 *   delete_avis          — remove a customer review
 *   save_produit           — insert or update a produit (multipart/form-data)
 *   delete_produit         — remove a produit
 *   save_service         — insert or update a service
 *   delete_service       — remove a service
 *   save_promo           — insert or update a promotion
 *   delete_promo         — remove a promotion
 *   get_client_orders    — fetch all orders for a client (with line items)
 *   get_order_details    — fetch line items for a single order
 *   admin_update_info    — update admin name/email
 *   admin_change_password — change admin password (requires current pw)
 *
 * GET actions:
 *   get_chart_data       — order count by day/month for dashboard chart
 *
 * Traditional POST (non-AJAX):
 *   admin_login field    — form-based login fallback
 *   update_admin_profile — profile update form (with optional password change)
 */
session_start();
require __DIR__ . '/../db_config.php';

// ── HELPERS ──────────────────────────────────────────────────────────────────
/**
 * uploadImg — Handle a file upload for a named form field.
 *
 * Validates MIME type against an allowed whitelist, creates the target
 * directory if needed, and moves the file to a unique name.
 *
 * @param string $key  $_FILES key to look for
 * @param string $dir  Target directory relative to project root (e.g. 'uploads/produits')
 * @param string $keep Value to return when no valid upload was provided (existing path)
 * @return string      New relative path on success, or $keep if no upload / invalid type
 */
function uploadImg(string $key, string $dir, string $keep): string {
    if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== UPLOAD_ERR_OK) return $keep;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$key]['tmp_name']);
    $exts = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
    if (!isset($exts[$mime])) return $keep;
    @mkdir(__DIR__.'/../'.$dir, 0755, true);
    $fn = uniqid('img_', true).'.'.$exts[$mime];
    @move_uploaded_file($_FILES[$key]['tmp_name'], __DIR__.'/../'.$dir.'/'.$fn);
    return $dir.'/'.$fn;
}
/** jOut — Emit a JSON response and halt execution. */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
/** jOk — Emit {ok:true, ...extra} and halt. */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
/** jErr — Emit {ok:false, error:".."} and halt. */
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }
/**
 * pwBtn — Return the HTML for a password-visibility toggle button.
 * Reused in admin login and profile forms to avoid duplicating the SVG.
 */
function pwBtn(): string {
    static $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    return '<button type="button" class="pw-toggle" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe">'.$svg.'</button>';
}
/**
 * statusSelect — Generate a <select> element for order status.
 * The inline onchange calls JS updateStatus() to AJAX-update the DB.
 *
 * @param int    $id  Order ID embedded in the onchange handler
 * @param string $cur Current status value (pre-selects the matching option)
 * @return string     Complete <select> HTML string
 */
function statusSelect(int $id, string $cur): string {
    $opts = ['en_attente'=>'En attente','en_traitement'=>'En traitement','terminee'=>'Terminée','annulee'=>'Annulée'];
    $html = '<select class="status-select" onchange="updateStatus('.$id.',this)">';
    foreach ($opts as $v => $l) $html .= '<option value="'.$v.'"'.($cur===$v?' selected':'').'>'.$l.'</option>';
    return $html.'</select>';
}

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────

// ── AJAX: admin login (JSON body) ───────────────────────────────────────────
// Reads email+password from JSON body; uses password_verify to prevent timing attacks.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'admin_login') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $email = trim($input['email'] ?? '');
    $pass  = $input['password'] ?? '';
    if (!$email || !$pass) jErr('Veuillez remplir tous les champs.');
    $row = $pdo->prepare('SELECT id_administrateur, nom, mot_de_passe FROM administrateur WHERE email = ?');
    $row->execute([$email]);
    $admin = $row->fetch();
    if (!$admin || !password_verify($pass, $admin['mot_de_passe'])) jErr('Email ou mot de passe incorrect.');
    $_SESSION['admin_id']    = $admin['id_administrateur'];
    $_SESSION['admin_email'] = $email;
    $_SESSION['admin_nom']   = $admin['nom'];
    jOk();
}

// ── Traditional form login (non-JS fallback) ───────────────────────────────
// Used when the browser has JS disabled; redirects back to index.php on success.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $row   = $pdo->prepare('SELECT id_administrateur, nom, mot_de_passe FROM administrateur WHERE email = ?');
    $row->execute([$email]);
    $admin = $row->fetch();
    if ($admin && password_verify($pass, $admin['mot_de_passe'])) {
        $_SESSION['admin_id']    = $admin['id_administrateur'];
        $_SESSION['admin_email'] = $email;
        $_SESSION['admin_nom']   = $admin['nom'];
        header('Location: index.php');
    } else {
        $loginError = 'Email ou mot de passe incorrect.';
    }
}

// ── Logout via GET ?logout ──────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_id'], $_SESSION['admin_email'], $_SESSION['admin_nom']);
    header('Location: index.php');
    exit;
}

// ── Admin profile update (traditional form POST) ───────────────────────────
// Handles name/email change, and optionally a password change if new_password is provided.
// Current password must be verified before any password update.
$profileSuccess = $profileError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin_profile'])) {
    if (!empty($_SESSION['admin_id'])) {
        $nom            = trim($_POST['nom']              ?? '');
        $email          = trim($_POST['email']            ?? '');
        $pass           = $_POST['new_password']          ?? '';
        $confirm        = $_POST['confirm_password']      ?? '';
        $currentPass    = $_POST['current_password']      ?? '';
        if ($nom && $email) {
            if ($pass !== '') {
                // verify current password first
                $row = $pdo->prepare('SELECT mot_de_passe FROM administrateur WHERE id_administrateur = ?');
                $row->execute([$_SESSION['admin_id']]);
                $adminRow = $row->fetch();
                if (!$adminRow || !password_verify($currentPass, $adminRow['mot_de_passe'])) {
                    $profileError = 'Mot de passe actuel incorrect.';
                } elseif ($pass !== $confirm) {
                    $profileError = 'Les nouveaux mots de passe ne correspondent pas.';
                } else {
                    $hash = password_hash($pass, PASSWORD_BCRYPT);
                    $pdo->prepare('UPDATE administrateur SET nom=?, email=?, mot_de_passe=? WHERE id_administrateur=?')
                        ->execute([$nom, $email, $hash, $_SESSION['admin_id']]);
                }
            } else {
                $pdo->prepare('UPDATE administrateur SET nom=?, email=? WHERE id_administrateur=?')
                    ->execute([$nom, $email, $_SESSION['admin_id']]);
            }
            if (empty($profileError)) {
                $_SESSION['admin_email'] = $email;
                $_SESSION['admin_nom']   = $nom;
                $profileSuccess = 'Profil mis à jour avec succès.';
            }
        } else {
            $profileError = 'Le nom et l\'email sont obligatoires.';
        }
    }
}

// ── All remaining AJAX POST actions require a valid admin session ────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    if (empty($_SESSION['admin_id'])) jErr('Non autorisé');
    $input = json_decode(file_get_contents('php://input'), true);

    // Update a single order's status (en_attente / en_traitement / livree / annulee)
    if ($_GET['action'] === 'update_status') {
        $id     = (int)($input['id_commande'] ?? 0);
        $status = $input['statut'] ?? '';
        if (!$id || !in_array($status, ['en_attente','en_traitement','terminee','annulee'])) jErr('Données invalides');
        $pdo->prepare('UPDATE commande SET statut_commande=? WHERE id_commande=?')->execute([$status, $id]);
        jOk();
    }

    if ($_GET['action'] === 'toggle_item') jErr('Fonctionnalité non disponible.');

    // Delete a client — DB foreign-key constraint prevents deletion if the client has orders
    if ($_GET['action'] === 'delete_client') {
        $id = (int)($input['id_client'] ?? 0);
        if (!$id) jErr('ID invalide');
        try {
            $pdo->prepare('DELETE FROM client WHERE id_client = ?')->execute([$id]);
            jOk();
        } catch (Throwable) {
            jErr('Ce client a des commandes actives.');
        }
    }

    // Create a new technicien (multipart/form-data because of optional photo upload)
    if ($_GET['action'] === 'create_technicien') {
        $email  = trim($_POST['email'] ?? '');
        $pass   = trim($_POST['password'] ?? '');
        $secteur = trim($_POST['secteur'] ?? '');
        $nom    = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['telephone'] ?? '');
        if (!$email || !$pass || !$nom || !$prenom) jErr('Nom, prénom, email et mot de passe sont requis');
        $photo = uploadImg('photo', 'uploads/techniciens', '') ?: null;
        try {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $pdo->prepare('INSERT INTO technicien (nom, prenom, telephone, email, mot_de_passe, secteur, photo) VALUES (?,?,?,?,?,?,?)')
                ->execute([$nom, $prenom, $tel ?: null, $email, $hash, $secteur ?: null, $photo]);
            jOk(['id'=>(int)$pdo->lastInsertId(),'photo'=>$photo]);
        } catch (Throwable $e) {
            jErr(str_contains($e->getMessage(),'Duplicate') ? 'Cet email est déjà utilisé.' : 'Erreur serveur.');
        }
    }

    // Update an existing technicien; password only updated when a new value is provided
    if ($_GET['action'] === 'update_technicien') {
        $id     = (int)($_POST['id_technicien'] ?? 0);
        $nom    = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['telephone'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $secteur = trim($_POST['secteur'] ?? '');
        $pass   = trim($_POST['password'] ?? '');
        if (!$id || !$email || !$nom || !$prenom) jErr('Nom, prénom et email sont requis');
        $photo = uploadImg('photo', 'uploads/techniciens', trim($_POST['current_photo'] ?? '')) ?: null;
        try {
            if ($pass) {
                $hash = password_hash($pass, PASSWORD_BCRYPT);
                $pdo->prepare('UPDATE technicien SET nom=?, prenom=?, telephone=?, email=?, secteur=?, mot_de_passe=?, photo=? WHERE id_technicien=?')
                    ->execute([$nom, $prenom, $tel ?: null, $email, $secteur ?: null, $hash, $photo, $id]);
            } else {
                $pdo->prepare('UPDATE technicien SET nom=?, prenom=?, telephone=?, email=?, secteur=?, photo=? WHERE id_technicien=?')
                    ->execute([$nom, $prenom, $tel ?: null, $email, $secteur ?: null, $photo, $id]);
            }
            jOk(['photo'=>$photo]);
        } catch (Throwable $e) {
            jErr(str_contains($e->getMessage(),'Duplicate') ? 'Cet email est déjà utilisé.' : 'Erreur serveur.');
        }
    }

    if ($_GET['action'] === 'delete_technicien') {
        $id = (int)($input['id_technicien'] ?? 0);
        if (!$id) jErr('ID invalide');
        $pdo->prepare('DELETE FROM technicien WHERE id_technicien = ?')->execute([$id]);
        jOk();
    }

    // Delete a customer review by ID (no FK guard needed — avis has no dependants)
    if ($_GET['action'] === 'delete_avis') {
        $id = (int)($input['id_avis'] ?? 0);
        if (!$id) jErr('ID invalide');
        $pdo->prepare('DELETE FROM avis WHERE id_avis = ?')->execute([$id]);
        jOk();
    }

    // ── PRODUIT CRUD ──────────────────────────────────────────────────────────
    // save_produit handles both INSERT (id=0) and UPDATE (id>0); supports up to 3 images
    if ($_GET['action'] === 'save_produit') {
        $id    = (int)($_POST['id'] ?? 0);
        $nom   = trim($_POST['nom'] ?? '');
        $prix  = (float)($_POST['prix'] ?? 0);
        $desc  = trim($_POST['description'] ?? '');
        $categorie = trim($_POST['categorie'] ?? 'accessoire');
        if (!$nom || $prix <= 0) jErr('Nom et prix requis');
        $img  = uploadImg('image',  'uploads/produits', trim($_POST['current_image']  ?? ''));
        $img2 = uploadImg('image2', 'uploads/produits', trim($_POST['current_image2'] ?? ''));
        $img3 = uploadImg('image3', 'uploads/produits', trim($_POST['current_image3'] ?? ''));
        if ($id) {
            $pdo->prepare('UPDATE produit SET nom_produit=?, categorie_produit=?, prix=?, image=?, image2=?, image3=?, description=? WHERE id_produit=?')
                ->execute([$nom, $categorie, $prix, $img ?: null, $img2 ?: null, $img3 ?: null, $desc ?: null, $id]);
            jOk(['id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO produit (nom_produit, categorie_produit, prix, image, image2, image3, description) VALUES (?,?,?,?,?,?,?)')
                ->execute([$nom, $categorie, $prix, $img ?: null, $img2 ?: null, $img3 ?: null, $desc ?: null]);
            jOk(['id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
    }

    // Delete produit — FK on ligne_commande prevents deletion if produit appears in any order
    if ($_GET['action'] === 'delete_produit') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) jErr('ID invalide');
        try {
            $pdo->prepare('DELETE FROM produit WHERE id_produit=?')->execute([$id]);
            jOk();
        } catch (Throwable) {
            jErr('Ce produit est liée à des commandes existantes.');
        }
    }

    // ── SERVICE CRUD ────────────────────────────────────────────────────────
    if ($_GET['action'] === 'save_service') {
        $id   = (int)($_POST['id'] ?? 0);
        $nom  = trim($_POST['nom'] ?? '');
        $prix = (float)($_POST['prix'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $duree = strlen(trim($_POST['duree_estimee'] ?? '')) ? (float)$_POST['duree_estimee'] : null;
        if (!$nom || $prix <= 0) jErr('Nom et prix requis');
        $img = uploadImg('image', 'uploads/services', trim($_POST['current_image'] ?? ''));
        if ($id) {
            $pdo->prepare('UPDATE service SET nom_service=?, prix=?, image=?, description=?, duree_estimee=? WHERE id_service=?')
                ->execute([$nom, $prix, $img ?: null, $desc ?: null, $duree, $id]);
            jOk(['id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO service (nom_service, prix, image, description, duree_estimee) VALUES (?,?,?,?,?)')
                ->execute([$nom, $prix, $img ?: null, $desc ?: null, $duree]);
            jOk(['id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
    }

    // Delete service — same FK guard as produit deletion
    if ($_GET['action'] === 'delete_service') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) jErr('ID invalide');
        try {
            $pdo->prepare('DELETE FROM service WHERE id_service=?')->execute([$id]);
            jOk();
        } catch (Throwable) {
            jErr('Ce service est lié à des commandes existantes.');
        }
    }

    // ── PROMO CRUD ──────────────────────────────────────────────────────────
    // Promotions are optionally linked to a produit or service (nullable FK)
    if ($_GET['action'] === 'save_promo') {
        $id      = (int)($_POST['id'] ?? 0);
        $taux    = strlen(trim($_POST['taux'] ?? '')) ? (float)$_POST['taux'] : null;
        $statut  = trim($_POST['statut'] ?? '');
        $debut   = trim($_POST['date_debut'] ?? '');
        $fin     = trim($_POST['date_fin'] ?? '');
        $id_produit = ($_POST['id_produit'] ?? '') !== '' ? (int)$_POST['id_produit'] : null;
        $id_service = ($_POST['id_service'] ?? '') !== '' ? (int)$_POST['id_service'] : null;
        $img = uploadImg('image', 'uploads/promos', trim($_POST['current_image'] ?? ''));
        if ($id) {
            $pdo->prepare('UPDATE promotion SET taux_reduction=?, statut=?, date_debut=?, date_fin=?, image_promotion=?, id_produit=?, id_service=? WHERE id_promotion=?')
                ->execute([$taux, $statut ?: null, $debut ?: null, $fin ?: null, $img ?: null, $id_produit, $id_service, $id]);
            jOk(['id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO promotion (taux_reduction, statut, date_debut, date_fin, image_promotion, id_produit, id_service) VALUES (?,?,?,?,?,?,?)')
                ->execute([$taux, $statut ?: null, $debut ?: null, $fin ?: null, $img ?: null, $id_produit, $id_service]);
            jOk(['id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
    }

    if ($_GET['action'] === 'delete_promo') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) jErr('ID invalide');
        $pdo->prepare('DELETE FROM promotion WHERE id_promotion=?')->execute([$id]);
        jOk();
    }

    // Fetch all orders for a specific client, including line-item details
    if ($_GET['action'] === 'get_client_orders') {
        $id = (int)($input['id_client'] ?? 0);
        if (!$id) jErr('ID invalide');
        $rows = $pdo->prepare("
            SELECT id_commande, date_commande, statut_commande, total
            FROM commande
            WHERE id_client = ?
            ORDER BY date_commande DESC
        ");
        $rows->execute([$id]);
        $orders = $rows->fetchAll(PDO::FETCH_ASSOC);
        // Attach line items to each order (produit or service via COALESCE)
        foreach ($orders as &$ord) {
            $lines = $pdo->prepare("
                SELECT COALESCE(p.nom_produit, b.nom_service) AS nom,
                       lc.quantite, lc.prix_unitaire,
                       CASE WHEN lc.id_service IS NOT NULL THEN 'service' ELSE 'produit' END AS type
                FROM ligne_commande lc
                LEFT JOIN produit p ON p.id_produit = lc.id_produit
                LEFT JOIN service b ON b.id_service = lc.id_service
                WHERE lc.id_commande = ?
            ");
            $lines->execute([$ord['id_commande']]);
            $ord['lines'] = $lines->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($ord);
        jOk(['orders'=>$orders]);
    }

    // Fetch only the line items for one order (used in order detail modal)
    if ($_GET['action'] === 'get_order_details') {
        $id = (int)($input['id_commande'] ?? 0);
        if (!$id) jErr('ID invalide');
        $rows = $pdo->prepare("
            SELECT
                COALESCE(p.nom_produit, b.nom_service) AS nom,
                lc.quantite, lc.prix_unitaire,
                CASE WHEN lc.id_service IS NOT NULL THEN 'service' ELSE 'produit' END AS type
            FROM ligne_commande lc
            LEFT JOIN produit p ON p.id_produit = lc.id_produit
            LEFT JOIN service b ON b.id_service = lc.id_service
            WHERE lc.id_commande = ?
        ");
        $rows->execute([$id]);
        jOk(['lines'=>$rows->fetchAll(PDO::FETCH_ASSOC)]);
    }

    // Update admin name + email (no password change here — use admin_change_password instead)
    if ($_GET['action'] === 'admin_update_info') {
        $nom   = trim($input['nom']   ?? '');
        $email = trim($input['email'] ?? '');
        if (!$nom || !$email) jErr('Nom et email sont requis.');
        $pdo->prepare('UPDATE administrateur SET nom=?, email=? WHERE id_administrateur=?')
            ->execute([$nom, $email, $_SESSION['admin_id']]);
        $_SESSION['admin_email'] = $email;
        $_SESSION['admin_nom']   = $nom;
        jOk();
    }

    // Change admin password — requires verifying the current password first
    if ($_GET['action'] === 'admin_change_password') {
        $currentPw = $input['current_password'] ?? '';
        $newPw     = $input['new_password']     ?? '';
        $confirmPw = $input['confirm_password'] ?? '';
        $row = $pdo->prepare('SELECT mot_de_passe FROM administrateur WHERE id_administrateur=?');
        $row->execute([$_SESSION['admin_id']]);
        $hash = $row->fetchColumn();
        if (!password_verify($currentPw, $hash)) jErr('Mot de passe actuel incorrect.');
        if ($newPw !== $confirmPw) jErr('Les mots de passe ne correspondent pas.');
        if (strlen($newPw) < 4) jErr('Mot de passe trop court (min. 4 caractères).');
        $pdo->prepare('UPDATE administrateur SET mot_de_passe=? WHERE id_administrateur=?')
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $_SESSION['admin_id']]);
        jOk();
    }

    jErr('Action inconnue');
}

// ── CHART DATA (GET ?action=get_chart_data) ──────────────────────────────────
// Returns order or client counts grouped by day or month for the dashboard chart.
// type=orders (default) | type=clients
// range=7 → last 7 days | range=30 → last 30 days | range=year → current year by month
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_chart_data') {
    if (empty($_SESSION['admin_id'])) jErr('Non autorisé');
    $type  = $_GET['type'] ?? 'orders';
    $range = $_GET['range'] ?? '7';
    $table = $type === 'clients' ? 'client' : 'commande';
    $col   = $type === 'clients' ? 'date_inscription' : 'date_commande';
    if ($range === 'year') {
        $rows = $pdo->query("
            SELECT DATE_FORMAT($col, '%Y-%m') AS day, COUNT(*) AS total
            FROM $table
            WHERE YEAR($col) = YEAR(CURDATE())
            GROUP BY day
            ORDER BY day
        ")->fetchAll(PDO::FETCH_ASSOC);
        // Build complete month range Jan–Dec for current year
        $map = []; foreach ($rows as $r) $map[$r['day']] = (int)$r['total'];
        $filled = [];
        for ($m = 1; $m <= 12; $m++) {
            $key = date('Y') . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
            $filled[] = ['day' => $key, 'total' => $map[$key] ?? 0];
        }
        $rows = $filled;
    } else {
        $days = (int)$range;
        $where = "$col >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        $rows = $pdo->query("
            SELECT DATE($col) AS day, COUNT(*) AS total
            FROM $table
            WHERE $where
            GROUP BY day
            ORDER BY day
        ")->fetchAll(PDO::FETCH_ASSOC);
        // Build complete day range with 0-filled gaps
        $map = []; foreach ($rows as $r) $map[$r['day']] = (int)$r['total'];
        $filled = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $key = date('Y-m-d', strtotime("-$i days"));
            $filled[] = ['day' => $key, 'total' => $map[$key] ?? 0];
        }
        $rows = $filled;
    }
    jOk(['rows'=>$rows,'range'=>$range,'type'=>$type]);
}

// ── GUARD ────────────────────────────────────────────────────────────────────
$isAdmin = !empty($_SESSION['admin_id']);

// ── AUTO-MIGRATE: add nom / prenom / telephone to technicien if missing ──────────
try {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM technicien')->fetchAll(), 'Field');
    if (!in_array('nom', $cols))       $pdo->exec('ALTER TABLE technicien ADD COLUMN nom VARCHAR(120) NULL AFTER id_technicien');
    if (!in_array('prenom', $cols))    $pdo->exec('ALTER TABLE technicien ADD COLUMN prenom VARCHAR(120) NULL AFTER nom');
    if (!in_array('telephone', $cols)) $pdo->exec('ALTER TABLE technicien ADD COLUMN telephone VARCHAR(30) NULL AFTER prenom');
} catch (Throwable $e) { /* ignore */ }
// ── AUTO-MIGRATE: add image_promotion to promotion if missing ─────────────
try {
    $pcols = array_column($pdo->query('SHOW COLUMNS FROM promotion')->fetchAll(), 'Field');
    if (!in_array('image_promotion', $pcols)) $pdo->exec('ALTER TABLE promotion ADD COLUMN image_promotion VARCHAR(500) NULL');
    if (!in_array('id_produit', $pcols))        $pdo->exec('ALTER TABLE promotion ADD COLUMN id_produit INT UNSIGNED NULL');
} catch (Throwable $e) { /* ignore */ }

// \u2500\u2500 DATA for current page (only fetch what the active tab needs) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
$page = $_GET['page'] ?? 'dashboard';
$stats = $orders = $clients = $produits = $services = [];

if ($isAdmin) {
    // Summary stats always fetched (sidebar badges + dashboard stat cards)
    $stats['total_orders']   = $pdo->query('SELECT COUNT(*) FROM commande')->fetchColumn();
    $stats['revenue']        = $pdo->query("SELECT COALESCE(SUM(total),0) FROM commande WHERE statut_commande = 'terminee'")->fetchColumn();
    $stats['pending']        = $pdo->query('SELECT COUNT(*) FROM commande WHERE statut_commande = \'en_attente\'')->fetchColumn();
    $stats['total_clients']  = $pdo->query('SELECT COUNT(*) FROM client')->fetchColumn();

    if ($page === 'orders' || $page === 'dashboard') {
        $limit = $page === 'dashboard' ? 'LIMIT 5' : '';
        $orders = $pdo->query("
            SELECT c.id_commande, c.date_commande, c.statut_commande, c.total,
                   cl.prenom, cl.nom, cl.email
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            ORDER BY c.date_commande DESC $limit
        ")->fetchAll();
    }
        // Dashboard specific data
        if ($page === 'dashboard') {
            $recent_clients = $pdo->query("SELECT id_client, prenom, nom, email, date_inscription FROM client ORDER BY date_inscription DESC LIMIT 5")->fetchAll();
            $orders_by_day = $pdo->query("
                SELECT DATE(date_commande) AS day, COUNT(*) AS total
                FROM commande
                WHERE date_commande >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                GROUP BY day
                ORDER BY day
            ")->fetchAll();
            $clients_by_day = $pdo->query("
                SELECT DATE(date_inscription) AS day, COUNT(*) AS total
                FROM client
                WHERE date_inscription >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                GROUP BY day
                ORDER BY day
            ")->fetchAll();
            // Build a complete 7-day range with 0 for missing days
            $clients_labels = []; $clients_values = []; $clients_map = [];
            foreach ($clients_by_day as $r) $clients_map[$r['day']] = (int)$r['total'];
            for ($i = 6; $i >= 0; $i--) {
                $d = date('Y-m-d', strtotime("-$i days"));
                $clients_labels[] = $d;
                $clients_values[] = $clients_map[$d] ?? 0;
            }
        }
    if ($page === 'clients') {
        $clients = $pdo->query("
            SELECT id_client, prenom, nom, email, telephone, adresse, date_inscription,
                   (SELECT COUNT(*) FROM commande WHERE id_client = c.id_client) AS nb_commandes
            FROM client c ORDER BY date_inscription DESC
        ")->fetchAll();
    }
    if ($page === 'menu') {
        $produits = $pdo->query('SELECT id_produit, nom_produit, categorie_produit, prix, image, image2, image3, description FROM produit ORDER BY id_produit')->fetchAll();
        $services = $pdo->query('SELECT id_service, nom_service, prix, image, description, duree_estimee FROM service ORDER BY id_service')->fetchAll();
        $promos  = $pdo->query('SELECT pr.id_promotion, pr.statut, pr.taux_reduction, pr.date_debut, pr.date_fin, pr.image_promotion, pr.id_produit, pr.id_service, p.nom_produit, s.nom_service FROM promotion pr LEFT JOIN produit p ON p.id_produit = pr.id_produit LEFT JOIN service s ON s.id_service = pr.id_service ORDER BY pr.id_promotion')->fetchAll();
    }
    if ($page === 'techniciens') {
        $techniciens = $pdo->query("
            SELECT l.id_technicien, l.email, l.nom, l.prenom, l.telephone, l.secteur, l.photo, l.date_recrutement,
                   COUNT(lv.id_intervention) AS nb_interventions
            FROM technicien l
            LEFT JOIN intervention lv ON lv.id_technicien = l.id_technicien
            GROUP BY l.id_technicien ORDER BY l.date_recrutement DESC
        ")->fetchAll();
    }
    if ($page === 'profil') {
        $stAdmin = $pdo->prepare('SELECT nom, email FROM administrateur WHERE id_administrateur = ?');
        $stAdmin->execute([$_SESSION['admin_id']]);
        $adminProfile = $stAdmin->fetch(PDO::FETCH_ASSOC);
    }
    if ($page === 'avis') {
        $avis_list = $pdo->query("
            SELECT a.id_avis, a.id_produit, a.id_service, a.note, a.commentaire, a.date_avis,
                   COALESCE(c.prenom, 'Anonyme') AS auteur,
                   COALESCE(p.nom_produit, s.nom_service) AS nom_item
            FROM avis a
            LEFT JOIN client c ON c.id_client = a.id_client
            LEFT JOIN produit p ON p.id_produit = a.id_produit
            LEFT JOIN service s ON s.id_service = a.id_service
            ORDER BY a.date_avis DESC
        ")->fetchAll();
        $produits_avis_stats = $pdo->query("
            SELECT p.id_produit, p.nom_produit, p.image AS image_produit,
                   COUNT(a.id_avis) AS nb_avis,
                   ROUND(AVG(a.note), 1) AS avg_note
            FROM produit p
            INNER JOIN avis a ON a.id_produit = p.id_produit
            GROUP BY p.id_produit
            ORDER BY avg_note DESC, nb_avis DESC
        ")->fetchAll();
        $services_avis_stats = $pdo->query("
            SELECT s.id_service, s.nom_service, s.image AS image_service,
                   COUNT(a.id_avis) AS nb_avis,
                   ROUND(AVG(a.note), 1) AS avg_note
            FROM service s
            INNER JOIN avis a ON a.id_service = s.id_service
            GROUP BY s.id_service
            ORDER BY avg_note DESC, nb_avis DESC
        ")->fetchAll();
    }
}

// \u2500\u2500 STATUS BADGE HELPER \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
/**
 * stBadge \u2014 Render a color-coded HTML badge for an order status.
 * Inline styles are used to be self-contained without extra CSS class dependencies.
 *
 * @param  string $s  Raw status from DB ('en_attente','en_traitement','terminee','annulee')
 * @return string     HTML <span> badge
 */
function stBadge(string $s): string {
    $map = [
        'en_attente'   => ['⏳ En attente',   '#f59e0b'],
        'en_traitement' => ['🛵 En traitement',  '#8b5cf6'],
        'terminee'       => ['✅ Terminée',        '#10b981'],
        'annulee'      => ['❌ Annulée',       '#ef4444'],
    ];
    [$label,$color] = $map[$s] ?? [ucfirst($s),'#6b7280'];
    return "<span style='display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:20px;font-size:.75rem;font-weight:700;color:#fff;background:$color;white-space:nowrap'>$label</span>";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Administration — Orange Tech</title>
<meta name="description" content="Panneau d'administration Orange Tech : gérez les commandes, le catalogue, les techniciens, les clients et les avis.">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
      --orange:        #FF6600;
      --orange-dark:   #E05500;
      --orange-light:  #FF8533;
      --orange-pale:   #FFF3EC;
      --dark:          #1A1A1A;
      --text:          #333333;
      --muted:         #777777;
      --border:        #E5E5E5;
      --bg:            #F7F7F7;
      --white:         #FFFFFF;
      --success:       #28A745;
      --error:         #DC3545;
      --radius:        8px;
      --radius-lg:     16px;
      --shadow:        0 2px 8px rgba(0,0,0,.08);
      --shadow-md:     0 4px 20px rgba(0,0,0,.12);
      --shadow-lg:     0 20px 50px rgba(0,0,0,.15);
      --shadow-xl:     0 25px 70px rgba(0,0,0,.15);
      --transition:    all .3s cubic-bezier(.34,.69,.46,1.12);
      --transition-fast: all .15s ease-out;
      --sidebar-w:240px;
    }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Poppins',sans-serif; background:var(--bg); color:var(--text); min-height:100vh; }
    .sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); border:0; }

    /* ── LOGIN ── */
    .login-wrap { min-height:100vh; display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg, var(--bg) 0%, #f0f0f0 100%); }
    .login-card { background:var(--white); border-radius:var(--radius-lg); padding:2.5rem 2rem; width:100%; max-width:400px; box-shadow:var(--shadow-lg); border:1px solid var(--border); }
    .login-card .brand { text-align:center; font-size:1.5rem; font-weight:900; color:var(--orange); margin-bottom:1.5rem; }
    .login-card h2 { font-size:1.1rem; font-weight:800; text-align:center; margin-bottom:1.5rem; color:var(--dark); }
    .lf-group { margin-bottom:1rem; }
    .lf-group label { display:block; font-size:.78rem; font-weight:600; color:var(--muted); margin-bottom:.35rem; text-transform:uppercase; letter-spacing:.04em; }
    .lf-group input { width:100%; padding:.65rem 1rem; border:1.5px solid var(--border); border-radius:var(--radius); font-family:'Poppins',sans-serif; font-size:.9rem; outline:none; transition:border-color .2s; background:var(--bg); color:var(--text); }
    .lf-group input:focus { border-color:var(--orange); background:var(--white); box-shadow:0 0 0 3px rgba(255,102,0,.12); }
    .lf-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; border-radius:var(--radius); padding:.6rem .9rem; font-size:.82rem; margin-bottom:1rem; }
    .lf-btn { width:100%; padding:.75rem; background:linear-gradient(135deg, var(--orange) 0%, var(--orange-dark) 100%); color:#fff; border:none; border-radius:50px; font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:800; cursor:pointer; transition:var(--transition); box-shadow:0 6px 20px rgba(255,102,0,.3); }
    .lf-btn:hover { transform:translateY(-2px); box-shadow:0 10px 30px rgba(255,102,0,.4); }

    /* ── LAYOUT ── */
    .shell { display:flex; flex-direction:column; min-height:100vh; }

    /* ── TOPNAV ── */
    .topnav { background:var(--white); border-bottom:1px solid var(--border); padding:0 1.5rem; display:flex; align-items:center; height:60px; position:sticky; top:0; z-index:100; box-shadow:0 1px 0 var(--border), 0 4px 12px rgba(0,0,0,.03); gap:.5rem; }
    .topnav-brand { display:flex; align-items:center; gap:.7rem; flex-shrink:0; }
    .topnav-brand img { max-height:34px; object-fit:contain; display:block; }
    .topnav-brand span { font-size:.7rem; color:var(--muted); font-weight:400; white-space:nowrap; }
    .topnav-menu-label { display:none; align-items:center; gap:.45rem; font-size:.82rem; font-weight:600; color:var(--text); cursor:pointer; padding:.4rem .7rem; border-radius:var(--radius); transition:var(--transition); white-space:nowrap; }
    .topnav-menu-label:hover { background:var(--bg); color:var(--orange); }
    .topnav-menu-label svg { flex-shrink:0; }
    .topnav-links { display:flex; align-items:center; gap:.1rem; margin-left:1.2rem; flex:1; overflow-x:auto; }
    .nav-label { display:none; }
    .nav-item { display:flex; align-items:center; gap:.5rem; padding:.4rem .7rem; text-decoration:none; color:var(--text); font-size:.82rem; font-weight:500; cursor:pointer; transition:var(--transition); border-radius:.4rem; white-space:nowrap; border-left:none; border-bottom:2px solid transparent; margin:0; }
    .nav-item::before { display:none; }
    .nav-item:hover { background:var(--bg); color:var(--orange); }
    .nav-item.active { background:var(--orange-pale); color:var(--orange); border-left-color:transparent; border-bottom-color:var(--orange); font-weight:700; box-shadow:none; }
    .nav-item::before { display:none; }
    .nav-item:hover { background:var(--bg); color:var(--orange); }
    .nav-item.active { background:var(--orange-pale); color:var(--orange); border-left-color:var(--orange); border-bottom-color:transparent; font-weight:700; box-shadow:none; }
    .nav-item.active::before { opacity:0; }
    .nav-item .ico { font-size:.9rem; width:18px; height:18px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    .nav-item .ico svg { width:15px; height:15px; }
    .nav-item:hover .ico { transform:scale(1.1); }
    .nav-item.active .ico { transform:scale(1.05); }
    .nav-badge-arrow { display:none; }
    .nav-count-badge { background:var(--orange); color:#fff; font-size:.58rem; padding:.1rem .4rem; border-radius:20px; font-weight:800; letter-spacing:.02em; box-shadow:0 2px 8px rgba(255,102,0,.3); margin-left:.25rem; }
    .topnav-right { display:flex; align-items:center; gap:.7rem; flex-shrink:0; margin-left:auto; }
    .topnav-meta { font-size:.78rem; color:var(--muted); background:var(--bg); padding:.3rem .8rem; border-radius:50px; font-weight:500; white-space:nowrap; }
    .logout-btn { display:flex; align-items:center; gap:.5rem; color:var(--muted); font-size:.82rem; text-decoration:none; padding:.45rem .7rem; border-radius:var(--radius); transition:var(--transition); white-space:nowrap; }
    .logout-btn:hover { color:var(--error); background:rgba(220,53,69,.06); }
    .logout-btn svg { flex-shrink:0; transition:transform .25s ease; }
    .logout-btn:hover svg { transform:translateX(3px); }

    /* ── MAIN ── */
    .main { flex:1; display:flex; flex-direction:column; overflow:hidden; background:var(--bg); }
    .content { padding:1.5rem 1.8rem; flex:1; overflow-y:auto; background:var(--bg); }

    /* ── STAT CARDS ── */
    .stats-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:1.25rem; margin-bottom:1.5rem; position:relative; z-index:1; }
    @media(max-width:900px) { .stats-grid { grid-template-columns:repeat(2,1fr); } }
    @media(max-width:480px) { .stats-grid { grid-template-columns:1fr; } }
    .stat-card { background:var(--white); border-radius:var(--radius-lg); padding:1.4rem 1.5rem; box-shadow:var(--shadow); display:flex; flex-direction:column; gap:.5rem; transition:var(--transition); border:1px solid var(--border); position:relative; overflow:hidden; }
    .stat-card::after { content:''; position:absolute; top:-20px; right:-20px; width:80px; height:80px; border-radius:50%; background:rgba(255,102,0,.04); transition:transform .3s ease; }
    .stat-card:hover { box-shadow:var(--shadow-md); transform:translateY(-3px); border-color:var(--orange); }
    .stat-card:hover::after { transform:scale(2); }
    .stat-card .st-icon { font-size:1.8rem; position:relative; z-index:1; display:flex; align-items:center; gap:.5rem; }
    .stat-card .st-icon svg { width:24px; height:24px; }
    .stat-card .st-val { font-size:1.6rem; font-weight:900; color:var(--dark); line-height:1; position:relative; z-index:1; }
    .stat-card .st-lbl { font-size:.78rem; color:var(--muted); font-weight:500; position:relative; z-index:1; }
    .stat-card.accent { background:linear-gradient(135deg, var(--orange) 0%, var(--orange-dark) 100%); border:none; }
    .stat-card.accent::after { background:rgba(255,255,255,.1); }
    .stat-card.accent .st-val, .stat-card.accent .st-lbl { color:var(--white); }

    /* ── TABLE ── */
    .section-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:1.5rem; border:1px solid var(--border); transition:var(--transition); }
    .section-card:hover { box-shadow:var(--shadow-md); }
    .section-head { padding:1rem 1.4rem; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; background:linear-gradient(180deg, rgba(255,102,0,.02) 0%, transparent 100%); }
    .section-head h2 { font-size:.95rem; font-weight:800; color:var(--dark); display:flex; align-items:center; gap:.5rem; }
    .section-head h3 { font-size:.95rem; font-weight:800; color:var(--dark); }
    .section-head h2 svg { flex-shrink:0; width:18px; height:18px; color:var(--orange); }
    .tbl { width:100%; border-collapse:collapse; }
    .tbl th { padding:.65rem 1rem; text-align:left; font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--muted); background:var(--bg); border-bottom:1px solid var(--border); white-space:nowrap; }
    .tbl td { padding:.75rem 1rem; font-size:.84rem; border-bottom:1px solid var(--border); vertical-align:middle; color:var(--text); transition:background .15s; }
    .tbl tr:last-child td { border-bottom:none; }
    .tbl tbody tr { transition:background .2s; }
    .tbl tbody tr:hover td { background:rgba(255,102,0,.03); }

    /* ── ORDER DETAIL PANEL ── */
    .order-detail-panel { background:var(--bg); padding:1rem 1.4rem; border-top:1px solid var(--border); }
    .order-detail-panel td { color:var(--text); }
    .order-detail-panel .od-subtotal { font-weight:700; color:var(--orange); }
    .order-detail-panel .od-type { color:var(--muted); }
    .order-detail-panel .od-loading { color:var(--muted); font-size:.85rem; }
    .order-detail-panel .od-error { color:var(--error); font-size:.85rem; }
    .order-detail-panel table { width:100%; border-collapse:collapse; font-size:.82rem; }
    .order-detail-panel thead tr { color:var(--muted); }
    .order-detail-panel thead th { text-align:left; padding:.3rem .5rem; }
    .order-detail-panel tbody td { padding:.35rem .5rem; }
    .order-detail-panel tbody tr { border-top:1px solid var(--border); }
    .order-detail-panel tbody td:first-child { font-weight:600; }

    /* ── STATUS SELECT ── */
    .status-select { border:1.5px solid var(--border); border-radius:50px; padding:.3rem .7rem; font-family:'Poppins',sans-serif; font-size:.78rem; font-weight:600; outline:none; cursor:pointer; background:var(--white); transition:var(--transition); box-shadow:0 1px 3px rgba(0,0,0,.04); }
    .status-select:focus { border-color:var(--orange); box-shadow:0 0 0 3px rgba(255,102,0,.12); }

    /* ── TOGGLE ── */
    .toggle-wrap { display:flex; align-items:center; gap:.5rem; }
    .toggle { position:relative; width:40px; height:22px; }
    .toggle input { opacity:0; width:0; height:0; }
    .toggle-slider { position:absolute; inset:0; background:var(--border); border-radius:22px; cursor:pointer; transition:background .2s ease; }
    .toggle-slider::before { content:''; position:absolute; width:16px; height:16px; left:3px; top:3px; background:var(--white); border-radius:50%; transition:transform .25s ease; box-shadow:0 1px 3px rgba(0,0,0,.15); }
    .toggle input:checked + .toggle-slider { background:var(--orange); }
    .toggle input:checked + .toggle-slider::before { transform:translateX(18px); }

    /* ── STAB (sub-tabs) ── */
    .section-tab { display:flex; flex-direction:column; gap:0; background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); border:1px solid var(--border); overflow:hidden; flex-shrink:0; width:210px; }
    .stab { padding:.65rem 1rem; font-size:.82rem; font-weight:600; background:transparent; color:var(--muted); cursor:pointer; border:none; font-family:'Poppins',sans-serif; transition:var(--transition); border-left:3px solid transparent; border-bottom:none; border-radius:0; text-align:left; }
    .stab:hover { color:var(--orange); background:var(--bg); }
    .stab.active { background:var(--orange-pale); color:var(--orange); border-left-color:var(--orange); font-weight:700; }
    .catalogue-layout { display:flex; gap:1.25rem; align-items:start; }
    .catalogue-content { flex:1; min-width:0; }
    .avis-filter-sidebar { width:300px; }

    /* ── MENU GRID ── */
    .menu-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:1.25rem; padding:1rem 1.4rem; }
    .menu-item { border:1px solid var(--border); border-radius:var(--radius-lg); overflow:hidden; transition:var(--transition); display:flex; flex-direction:column; background:var(--white); }
    .menu-item.inactive { opacity:.5; filter:grayscale(.8); }
    .menu-item:hover { box-shadow:0 12px 30px rgba(255,102,0,.15); transform:translateY(-4px); border-color:var(--orange); }
    .menu-img { width:100%; height:180px; object-fit:cover; background:var(--bg); }
    .menu-info { padding:1rem; flex:1; display:flex; flex-direction:column; background:var(--white); }
    .menu-name { font-size:.95rem; font-weight:700; margin-bottom:.5rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; color:var(--dark); }
    .menu-price { font-size:.82rem; color:var(--orange); font-weight:700; margin-bottom:.5rem; }
    .menu-foot { display:flex; align-items:center; justify-content:space-between; font-size:.75rem; color:var(--muted); margin-bottom:.5rem; }

    /* ── MENU CARD ACTIONS ── */
    .menu-item { position:relative; }
    .menu-actions { position:absolute; top:.5rem; right:.5rem; }
    .menu-dots-btn { border:none; background:rgba(255,255,255,.85); backdrop-filter:blur(4px); border-radius:50%; width:28px; height:28px; font-size:1rem; cursor:pointer; display:flex; align-items:center; justify-content:center; box-shadow:0 1px 4px rgba(0,0,0,.15); transition:background .15s; }
    .menu-dots-btn:hover { background:#fff; }
    .menu-dots-dropdown { display:none; position:absolute; top:32px; right:0; background:#fff; border:1.5px solid var(--border); border-radius:var(--radius); box-shadow:0 6px 20px rgba(0,0,0,.12); min-width:130px; z-index:200; overflow:hidden; }
    .menu-dots-dropdown.open { display:block; }
    .menu-dd-item { display:flex; align-items:center; gap:.5rem; width:100%; padding:.55rem .9rem; border:none; background:none; font-family:'Poppins',sans-serif; font-size:.8rem; font-weight:600; cursor:pointer; text-align:left; transition:background .12s; }
    .menu-dd-item:hover { background:var(--bg); }
    .menu-dd-item.edit { color:#4f46e5; }
    .menu-dd-item.del  { color:#ef4444; }

    /* ── ICON BTN ── */
    .icon-btn { border:none; background:none; cursor:pointer; font-size:1rem; padding:.35rem; border-radius:var(--radius); transition:all .2s; color:var(--muted); }
    .icon-btn:hover { background:var(--bg); color:var(--orange); transform:scale(1.1); }
    .chart-range-btn { border:1px solid var(--border); background:var(--white); cursor:pointer; font-size:.74rem; padding:.3rem .7rem; border-radius:50px; font-weight:600; color:var(--muted); transition:var(--transition); font-family:'Poppins',sans-serif; }
    .chart-range-btn:hover { border-color:var(--orange); color:var(--orange); transform:translateY(-1px); }
    .chart-range-btn.active { background:linear-gradient(135deg, var(--orange) 0%, var(--orange-dark) 100%); border-color:var(--orange); color:#fff; box-shadow:0 4px 12px rgba(255,102,0,.25); }

    /* ── ADD BUTTON ── */
    .add-btn { padding:.5rem 1.1rem; background:linear-gradient(135deg, var(--orange) 0%, var(--orange-dark) 100%); color:#fff; border:none; border-radius:50px; font-family:'Poppins',sans-serif; font-size:.82rem; font-weight:700; cursor:pointer; white-space:nowrap; transition:var(--transition); box-shadow:0 4px 14px rgba(255,102,0,.25); display:inline-flex; align-items:center; gap:.4rem; }
    .add-btn:hover { transform:translateY(-2px); box-shadow:0 8px 24px rgba(255,102,0,.35); }
    .add-btn svg { width:14px; height:14px; }

    /* ── AVIS FILTER ── */
    .avis-filter-btn { display:flex; align-items:center; gap:.5rem; padding:.6rem 1rem; border:none; border-left:3px solid transparent; background:transparent; cursor:pointer; font-family:'Poppins',sans-serif; transition:var(--transition); white-space:nowrap; color:var(--text); font-size:.82rem; font-weight:500; border-radius:0; width:100%; text-align:left; }
    .avis-filter-btn:hover { color:var(--orange); background:var(--bg); }
    .avis-filter-btn.active { background:var(--orange-pale); color:var(--orange); border-left-color:var(--orange); font-weight:700; }
    .avis-filter-btn.active .avis-filter-count { background:var(--orange); color:#fff; }
    .avis-filter-count { background:var(--bg); border-radius:20px; padding:.1rem .45rem; font-size:.7rem; font-weight:700; color:var(--muted); margin-left:auto; }

    /* ── PAGINATION ── */
    .pagination-container { padding:.85rem 1.4rem; display:flex; justify-content:space-between; align-items:center; border-top:1px solid var(--border); }
    .pagination-info { font-size:.78rem; color:var(--muted); }
    .pagination { display:flex; align-items:center; gap:.3rem; flex-wrap:wrap; }
    .page-btn { min-width:34px; height:34px; padding:0 .65rem; border:1.5px solid var(--border); border-radius:.55rem; background:var(--white); font-family:'Poppins',sans-serif; font-size:.82rem; font-weight:600; color:var(--muted); cursor:pointer; transition:var(--transition); }
    .page-btn:hover:not(:disabled) { border-color:var(--orange); color:var(--orange); background:var(--orange-pale); transform:translateY(-1px); }
    .page-btn.active { background:var(--orange); border-color:var(--orange); color:#fff; box-shadow:0 4px 12px rgba(255,102,0,.25); }
    .page-btn:disabled { opacity:.35; cursor:not-allowed; }
    .page-ellipsis { color:var(--muted); font-size:.85rem; padding:0 .2rem; line-height:34px; }

    /* ── MODAL ── */
    .mf-group { margin-bottom:.85rem; }
    .mf-label { display:block; font-size:.72rem; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.05em; margin-bottom:.3rem; }
    .mf-input { width:100%; padding:.55rem .9rem; border:1.5px solid var(--border); border-radius:var(--radius); font-family:'Poppins',sans-serif; font-size:.88rem; outline:none; transition:border-color .2s; background:var(--white); color:var(--text); }
    .mf-input:focus { border-color:var(--orange); box-shadow:0 0 0 3px rgba(255,102,0,.15); }
    textarea.mf-input { resize:vertical; }
    .mf-input.field-invalid { border-color:var(--error) !important; box-shadow:0 0 0 3px rgba(220,53,69,.12) !important; }
    .field-error-msg { display:none; align-items:center; gap:8px; background:var(--white); border-radius:var(--radius); box-shadow:var(--shadow-md); padding:8px 14px 8px 10px; margin-top:8px; font-size:.8rem; font-weight:600; color:var(--text); }
    .field-error-msg::before { content:'✕'; display:inline-flex; align-items:center; justify-content:center; min-width:22px; height:22px; background:var(--error); color:#fff; border-radius:50%; font-size:.7rem; font-weight:800; flex-shrink:0; }
    .field-error-msg.show { display:flex; }
    .mf-btn-save { padding:.6rem 1.4rem; background:linear-gradient(135deg, var(--orange) 0%, var(--orange-dark) 100%); color:#fff; border:none; border-radius:50px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:700; cursor:pointer; transition:var(--transition); box-shadow:0 6px 20px rgba(255,102,0,.3); }
    .mf-btn-save:hover { transform:translateY(-2px); box-shadow:0 10px 30px rgba(255,102,0,.4); }
    .mf-btn-cancel { padding:.6rem 1.2rem; background:var(--bg); color:var(--text); border:none; border-radius:50px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:600; cursor:pointer; transition:var(--transition); }
    .mf-btn-cancel:hover { background:linear-gradient(135deg, rgba(255,102,0,.08) 0%, transparent 100%); }
    .img-up-btn { display:inline-flex; align-items:center; gap:.4rem; cursor:pointer; background:var(--bg); border:1.5px dashed var(--border); border-radius:var(--radius); padding:.35rem .85rem; font-size:.82rem; color:var(--muted); transition:border-color .2s,color .2s; }
    .img-up-btn:hover { border-color:var(--orange); color:var(--orange); }
    .img-up-preview { width:64px; height:48px; object-fit:cover; border-radius:7px; border:1px solid var(--border); background:var(--bg); }

    /* ── TOAST ── */
    .admin-toast-container { position:fixed; top:24px; right:24px; z-index:9999; display:flex; flex-direction:column; gap:.7rem; pointer-events:none; }
    .admin-toast { background:var(--white); padding:.85rem 1.2rem; border-radius:var(--radius); box-shadow:var(--shadow-lg); display:flex; align-items:center; gap:.75rem; min-width:270px; max-width:380px; animation:adminSlideIn .3s ease; border-left:4px solid var(--error); pointer-events:all; }
    .admin-toast.success { border-left-color:var(--success); }
    .admin-toast.error   { border-left-color:var(--error); }
    .admin-toast-icon { font-size:1.3rem; flex-shrink:0; }
    .admin-toast-msg  { flex:1; font-size:.87rem; font-weight:600; color:var(--text); }
    @keyframes adminSlideIn { from { opacity:0; transform:translateX(80px); } to { opacity:1; transform:translateX(0); } }

    /* ── ORDER DETAIL PANEL ── */
    .order-detail-panel { background:var(--bg); padding:1rem 1.4rem; border-top:1px solid var(--border); }
    .order-detail-panel td { color:var(--text); }
    .order-detail-panel .od-subtotal { font-weight:700; color:var(--orange); }
    .order-detail-panel .od-type { color:var(--muted); }
    .order-detail-panel .od-loading { color:var(--muted); font-size:.85rem; }
    .order-detail-panel .od-error { color:var(--error); font-size:.85rem; }
    .order-detail-panel table { width:100%; border-collapse:collapse; font-size:.82rem; }
    .order-detail-panel thead tr { color:var(--muted); }
    .order-detail-panel thead th { text-align:left; padding:.3rem .5rem; }
    .order-detail-panel tbody td { padding:.35rem .5rem; }
    .order-detail-panel tbody tr { border-top:1px solid var(--border); }
    .order-detail-panel tbody td:first-child { font-weight:600; }

    /* ── RESPONSIVE ── */
    .burger { display:none; flex-direction:column; gap:4px; background:none; border:none; cursor:pointer; padding:4px; flex-shrink:0; }
    .burger span { width:22px; height:2px; background:var(--dark); border-radius:2px; transition:var(--transition); }
    .sidebar-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:999; }
    .sidebar-overlay.open { display:block; }
    @media(max-width:768px) {
        .burger { display:flex; }
        .topnav { padding:0 .8rem; }
        .topnav-brand span { display:none; }
        .topnav-links { display:none; position:fixed; top:60px; left:0; right:0; bottom:0; flex-direction:column; background:var(--white); padding:.5rem; gap:.1rem; z-index:1000; overflow-y:auto; margin-left:0; }
        .topnav-links.open { display:flex; }
        .topnav-links .nav-item { padding:.65rem 1rem; font-size:.88rem; border-radius:.5rem; border-bottom:none; border-left:3px solid transparent; }
        .topnav-links .nav-item.active { border-left-color:var(--orange); border-bottom-color:transparent; background:var(--orange-pale); }
        .topnav-links .nav-count-badge { margin-left:auto; }
        .topnav-right .topnav-meta { display:none; }
        .topnav-right .logout-btn { display:none; }
        .topnav .theme-toggle-btn { flex-shrink:0; }
        .content { padding:1rem .8rem; }
        .stats-grid { grid-template-columns:repeat(2,1fr); gap:.8rem; }
        .stat-card { padding:1rem; }
    }
    .field-error-msg::before {
        content: '✕';
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 22px;
        background: #ef4444;
        color: #fff;
        border-radius: 50%;
        font-size: .72rem;
        font-weight: 800;
        flex-shrink: 0;
    }
    .field-error-msg.show { display: flex; }
    .mf-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; border-radius:7px; padding:.5rem .8rem; font-size:.82rem; margin-top:.5rem; }
    .mf-btn-save { padding:.6rem 1.4rem; background:var(--orange); color:#fff; border:none; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:700; cursor:pointer; }
    .mf-btn-save:hover { background:linear-gradient(135deg, var(--orange-dark) 0%, var(--orange) 100%); }
    .mf-btn-cancel { padding:.6rem 1.2rem; background:#f0f0f0; color:#555; border:none; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:600; cursor:pointer; }
    .mf-btn-cancel:hover { background:#e5e5e5; }
    .img-up-btn { display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;background:#f5f5f5;border:1.5px dashed #ccc;border-radius:8px;padding:.35rem .85rem;font-size:.82rem;color:#555;transition:border-color .2s,color .2s; }
    .img-up-btn:hover { border-color:var(--orange);color:var(--orange); }
    .img-up-preview { width:64px;height:48px;object-fit:cover;border-radius:7px;border:1px solid #e5e5e5;background:#f5f5f5; }

    /* ── RESPONSIVE (continued) ── */
    @media(max-width:768px) {
        .main { width:100%; overflow-x:hidden; }
        .content { padding:1rem .8rem; }
        .stats-grid { grid-template-columns:repeat(2,1fr); gap:.7rem; }
        .tbl th, .tbl td { padding:.5rem .7rem; font-size:.78rem; }
        .section-card { overflow-x:auto; }
        .section-card > .tbl { min-width:600px; }
        .menu-grid { grid-template-columns:repeat(2,1fr); padding:.8rem; }
        .section-head { padding:.8rem 1rem; flex-wrap:wrap; gap:.5rem; }
        .catalogue-layout { flex-direction:column; }
        .section-tab { flex-direction:row; width:100%; overflow-x:auto; }
        .stab { padding:.5rem .8rem; font-size:.76rem; text-align:center; border-left:none; border-bottom:3px solid transparent; }
        .stab.active { border-left-color:transparent; border-bottom-color:var(--orange); }
        .avis-filter-sidebar { flex-direction:row; width:100%; overflow-x:auto; }
        .avis-filter-btn { padding:.45rem .75rem; font-size:.76rem; border-left:none; border-radius:8px; }
        .avis-filter-btn.active { border-left-color:transparent; }
    }
    @media(max-width:480px) {
        .stats-grid { grid-template-columns:1fr 1fr; }
        .stat-card .st-val { font-size:1.3rem; }
        .menu-grid { grid-template-columns:1fr 1fr; }
        .topnav-meta { display:none; }
    }

    /* ── PASSWORD TOGGLE ── */
    .pw-wrap { position:relative; display:flex; align-items:center; }
    .pw-wrap input { flex:1; padding-right:2.6rem !important; }
    .pw-toggle { position:absolute; right:.55rem; background:none; border:none; cursor:pointer; padding:.25rem; color:#bbb; transition:color .15s; display:flex; align-items:center; justify-content:center; flex-shrink:0; line-height:1; }
    .pw-toggle:hover { color:var(--orange); }
    input[type="password"]::-ms-reveal, input[type="password"]::-ms-clear { display:none; }

    /* ── PAGINATION ── */
    .pagination-container { padding:.75rem 1.4rem; display:flex; justify-content:center; border-top:1px solid #f0f0f0; }
    .pagination { display:flex; align-items:center; gap:.3rem; flex-wrap:wrap; justify-content:center; }
    .page-btn { min-width:34px; height:34px; padding:0 .65rem; border:1.5px solid #e5e5e5; border-radius:8px; background:#fff; font-family:'Poppins',sans-serif; font-size:.82rem; font-weight:600; color:#555; cursor:pointer; transition:all .15s; }
    .page-btn:hover:not(:disabled) { border-color:var(--orange); color:var(--orange); }
    .page-btn.active { background:var(--orange); border-color:var(--orange); color:#fff; }
    .page-btn:disabled { opacity:.4; cursor:not-allowed; }
    .page-ellipsis { color:#bbb; font-size:.85rem; padding:0 .2rem; line-height:34px; }

    /* ── TOAST ── */
    .admin-toast-container { position:fixed; top:24px; right:24px; z-index:9999; display:flex; flex-direction:column; gap:.7rem; pointer-events:none; }
    .admin-toast { background:#fff; padding:.85rem 1.2rem; border-radius:13px; box-shadow:0 6px 24px rgba(0,0,0,.18); display:flex; align-items:center; gap:.75rem; min-width:270px; max-width:380px; animation:adminSlideIn .3s ease; border-left:4px solid #ef4444; pointer-events:all; }
    .admin-toast.success { border-left-color:#22c55e; }
    .admin-toast.error   { border-left-color:#ef4444; }
    .admin-toast-icon { font-size:1.3rem; flex-shrink:0; }
    .admin-toast-msg  { flex:1; font-size:.87rem; font-weight:600; color:#333; }
    @keyframes adminSlideIn { from { opacity:0; transform:translateX(80px); } to { opacity:1; transform:translateX(0); } }

    /* ── DARK MODE ── */
    [data-theme="dark"] body { background:#121212; color:#d0d0d0; color-scheme:dark; }
    [data-theme="dark"] .login-wrap { background:#0a0a0a; }
    [data-theme="dark"] .login-card { background:#1e1e1e; border-color:#333; }
    [data-theme="dark"] .login-card h2 { color:#e0e0e0; }
    [data-theme="dark"] .lf-group input { background:#2d2d2d; border-color:#444; color:#e0e0e0; }
    [data-theme="dark"] .topnav { background:#1a1a1a; border-bottom-color:#333; }
    [data-theme="dark"] .topnav-brand span { color:#999; }
    [data-theme="dark"] .nav-item { color:#aaa; }
    [data-theme="dark"] .nav-item:hover { background:#2a2a2a; color:var(--orange); }
    [data-theme="dark"] .nav-item.active { background:var(--orange-pale); color:var(--orange); }
    [data-theme="dark"] .nav-label { color:#777; }
    [data-theme="dark"] .topnav-meta { background:#2d2d2d; color:#999; }
    [data-theme="dark"] .logout-btn { color:#999; }
    [data-theme="dark"] .logout-btn:hover { color:var(--error); background:rgba(220,53,69,.08); }
    [data-theme="dark"] .main { background:#121212; }
    [data-theme="dark"] .content { background:#121212; }
    [data-theme="dark"] .topnav-links { background:#1a1a1a; }
    [data-theme="dark"] .burger span { background:#e0e0e0; }
    [data-theme="dark"] .section-card { background:#1e1e1e; border-color:#333; box-shadow:0 2px 8px rgba(0,0,0,.4); }
    [data-theme="dark"] .section-head { border-bottom-color:#333; background:linear-gradient(180deg, rgba(255,102,0,.04) 0%, transparent 100%); }
    [data-theme="dark"] .section-head h2 { color:#e0e0e0; }
    [data-theme="dark"] .stat-card { background:#1e1e1e; border-color:#333; }
    [data-theme="dark"] .stat-card .st-val { color:#e0e0e0; }
    [data-theme="dark"] .st-lbl { color:#999; }
    [data-theme="dark"] .tbl th { background:#141414; color:#999; border-bottom-color:#333; }
    [data-theme="dark"] .tbl td { color:#d0d0d0; border-bottom-color:#2a2a2a; }
    [data-theme="dark"] .tbl tbody tr:hover td { background:rgba(255,102,0,.04); }
    [data-theme="dark"] .stab { color:#aaa; }
    [data-theme="dark"] .menu-item { background:#1e1e1e; border-color:#333; }
    [data-theme="dark"] .menu-name { color:#e0e0e0; }
    [data-theme="dark"] .menu-info { background:#1e1e1e; }
    [data-theme="dark"] .menu-dots-btn { background:rgba(0,0,0,.7); color:#ddd; }
    [data-theme="dark"] .menu-dots-dropdown { background:#2d2d2d; border-color:#444; }
    [data-theme="dark"] .menu-dd-item { color:#d0d0d0; }
    [data-theme="dark"] .menu-dd-item:hover { background:#3a3a3a; }
    [data-theme="dark"] .avis-filter-btn { background:transparent; color:#aaa; }
    [data-theme="dark"] .avis-filter-btn:hover { background:#2a2a2a; color:var(--orange); }
    [data-theme="dark"] .avis-filter-btn.active { background:var(--orange-pale); color:var(--orange); }
    [data-theme="dark"] .avis-filter-count { background:#333; color:#aaa; }
    [data-theme="dark"] .icon-btn { color:#aaa; }
    [data-theme="dark"] .icon-btn:hover { background:#2a2a2a; color:var(--orange); }
    [data-theme="dark"] .admin-toast { background:#333; box-shadow:var(--shadow-lg); }
    [data-theme="dark"] .admin-toast-msg { color:#e0e0e0; }
    [data-theme="dark"] .mf-input { background:#2d2d2d; border-color:#444; color:#e0e0e0; }
    [data-theme="dark"] .mf-label { color:#bbb; }
    [data-theme="dark"] .field-error-msg { background:#2d2d2d; color:#e0e0e0; }
    [data-theme="dark"] .chart-range-btn { background:#2d2d2d; border-color:#444; color:#aaa; }
    [data-theme="dark"] .pagination-container { border-top-color:#333; }
    [data-theme="dark"] .page-btn { background:#2d2d2d; border-color:#444; color:#aaa; }
    [data-theme="dark"] .page-btn:hover:not(:disabled) { background:var(--orange-pale); }
    [data-theme="dark"] .page-btn:disabled { opacity:.25; }
    [data-theme="dark"] .status-select { background:#2d2d2d; border-color:#444; color:#e0e0e0; }
    [data-theme="dark"] .status-select option,
    [data-theme="dark"] select option { background:#2d2d2d; color:#e0e0e0; }
    [data-theme="dark"] .order-detail-panel { background:#141414; border-top-color:#333; }
    [data-theme="dark"] .order-detail-panel td { color:#d0d0d0; }
    [data-theme="dark"] .order-detail-panel tbody tr { border-top-color:#333; }
    [data-theme="dark"] .pw-toggle { color:#999; }
    [data-theme="dark"] .pw-toggle:hover { color:var(--orange); }
    [data-theme="dark"] .theme-toggle-btn { color:#aaa; }
    [data-theme="dark"] .theme-toggle-btn:hover { background:rgba(255,255,255,.08); color:var(--orange); }
    [data-theme="dark"] .section-tab { background:#1e1e1e; border-color:#333; }
    [data-theme="dark"] .section-tab .stab { background:transparent; color:#aaa; }
    [data-theme="dark"] .section-tab .stab:hover { background:#2d2d2d; }
    [data-theme="dark"] .section-tab .stab.active { background:var(--orange-pale); color:var(--orange); }
</style>
<link rel="stylesheet" href="../css/dark-theme.css?v=<?= filemtime(__DIR__.'/../css/dark-theme.css') ?>">
<script src="../js/theme.js?v=<?= filemtime(__DIR__.'/../js/theme.js') ?>"></script>
</head>
<body>
<div id="adminToastContainer" class="admin-toast-container"></div>
<script>
function showAdminToast(msg, type) {
    type = type || 'error';
    const c = document.getElementById('adminToastContainer');
    if (!c) return;
    const t = document.createElement('div');
    t.className = 'admin-toast ' + type;
    t.innerHTML = '<span class="admin-toast-icon">' + (type === 'success' ? '✅' : '❌') + '</span><span class="admin-toast-msg">' + msg + '</span>';
    c.appendChild(t);
    setTimeout(() => { t.style.animation = 'adminSlideIn .3s ease reverse'; setTimeout(() => t.remove(), 300); }, 4000);
}
</script>

<?php if (!$isAdmin): ?>
<!-- ═══════════════════════════════════ LOGIN ═══════════════════════════════ -->
<div class="login-wrap">
    <div class="login-card">
        <div class="brand"><img src="../uploads/logo.png" alt="Orange Tech" style="max-width:160px;max-height:70px;object-fit:contain"></div>
        <h2>Panel Administrateur</h2>
        <?php if (!empty($loginError)): ?>
            <script>document.addEventListener('DOMContentLoaded', function(){ showAdminToast(<?= json_encode(htmlspecialchars($loginError)) ?>, 'error'); });</script>
        <?php endif; ?>
        <form method="POST" id="adminLoginForm">
            <div class="lf-group">
                <label>Email</label>
                <input type="email" name="email" required autofocus placeholder="admin@orange.ma">
            </div>
            <div class="lf-group">
                <label>Mot de passe</label>
                <div class="pw-wrap">
                    <input type="password" name="password" required placeholder="••••••••">
                    <?= pwBtn() ?>
                </div>
            </div>
            <button class="lf-btn" type="submit" name="admin_login">Se connecter</button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ════════════════════════════════ DASHBOARD ══════════════════════════════ -->
<nav class="topnav" id="mainNav">
    <div class="topnav-brand">
        <img src="../uploads/logo.png" alt="Orange Tech" style="max-height:34px;object-fit:contain;display:block">
        <span>Administration</span>
    </div>
    <button class="burger" onclick="toggleSidebar()" aria-label="Menu"><span></span><span></span><span></span></button>
    <div class="topnav-links" id="topnavLinks">
        <a href="index.php?page=dashboard" class="nav-item <?= $page==='dashboard'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg></span> Tableau de bord</a>
        <a href="index.php?page=orders" class="nav-item <?= $page==='orders'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></span> Commandes<?php if ($stats['pending'] > 0): ?><span class="nav-count-badge"><?= $stats['pending'] ?></span><?php endif; ?></a>
        <a href="index.php?page=clients" class="nav-item <?= $page==='clients'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span> Clients</a>
        <a href="index.php?page=menu" class="nav-item <?= $page==='menu'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></span> Catalogue</a>
        <a href="index.php?page=techniciens" class="nav-item <?= $page==='techniciens'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span> Techniciens</a>
        <a href="index.php?page=avis" class="nav-item <?= $page==='avis'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span> Avis clients</a>
        <a href="index.php?page=profil" class="nav-item <?= $page==='profil'?'active':'' ?>"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span> Mon profil</a>
    </div>
    <div class="topnav-right">
        <span class="topnav-meta"><?= htmlspecialchars($_SESSION['admin_nom'] ?? $_SESSION['admin_email']) ?> — <?= date('d/m/Y H:i') ?></span>
        <button class="theme-toggle-btn" id="themeToggle" title="Mode sombre" aria-label="Activer le mode sombre" style="background:none;border:none;cursor:pointer;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#666;transition:all .2s">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </button>
        <a href="index.php?logout=1" class="logout-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg> Déconnexion</a>
    </div>
</nav>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
<div class="shell">
    <main class="main">
        <div class="content">
        <h1 class="sr-only">Panneau d'administration — Orange Tech</h1>

        <?php if ($page === 'dashboard'): ?>
        <!-- ── STATS ── -->
        <div class="stats-grid">
            <div class="stat-card accent"><div class="st-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div><div class="st-val"><?= $stats['total_orders'] ?></div><div class="st-lbl">Commandes totales</div></div>
            <div class="stat-card"><div class="st-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div><div class="st-val"><?= number_format($stats['revenue'], 0) ?> DH</div><div class="st-lbl">Chiffre d'affaires</div></div>
            <div class="stat-card"><div class="st-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div><div class="st-val"><?= $stats['pending'] ?></div><div class="st-lbl">En attente</div></div>
            <div class="stat-card"><div class="st-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><div class="st-val"><?= $stats['total_clients'] ?></div><div class="st-lbl">Clients inscrits</div></div>
            </div>
        </div>

        <!-- ── DASHBOARD: RECENT ORDERS + CHART ── -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem">
            <div class="section-card">
                <div class="section-head"><h2>Commandes récentes</h2><a href="index.php?page=orders" style="font-size:.8rem;color:var(--orange);text-decoration:none;font-weight:700">Voir tout →</a></div>
                <?php if (empty($orders)): ?>
                    <div class="empty-state">Aucune commande pour le moment.</div>
                <?php else: ?>
                <div style="overflow-x:auto">
                <table class="tbl">
                    <tr><th>Client</th><th>Date</th><th>Total (DH)</th><th>Statut</th><th>Action</th></tr>
                    <?php foreach ($orders as $o): ?>
                    <tr>
                        <td><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?><br><span style="color:#aaa;font-size:.75rem"><?= htmlspecialchars($o['email']) ?></span></td>
                        <td style="color:#888;font-size:.8rem;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></td>
                        <td style="font-weight:700;color:var(--orange)"><?= number_format($o['total'],2) ?></td>
                        <td><?= stBadge($o['statut_commande']) ?></td>
                        <td><?= statusSelect($o['id_commande'], $o['statut_commande']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="section-card">
                <div class="section-head">
                    <h2 id="chartTitle">Variation des commandes</h2>
                    <div style="display:flex;gap:.4rem;flex-shrink:0">
                        <button class="chart-range-btn active" onclick="loadChartData('7','orders')">7 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('30','orders')">30 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('year','orders')">Cette année</button>
                    </div>
                </div>
                <div style="padding:1rem 1.2rem">
                    <canvas id="ordersChart" style="width:100%;height:220px"></canvas>
                </div>
            </div>
        </div>

        <!-- ── DASHBOARD: RECENT CLIENTS + CLIENTS CHART ── -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem">
            <div class="section-card">
                <div class="section-head">
                    <h2>Clients récents</h2>
                    <a href="index.php?page=clients" style="font-size:.8rem;color:var(--orange);text-decoration:none;font-weight:700">Voir tout →</a>
                </div>
                <?php if (empty($recent_clients)): ?>
                    <div class="empty-state">Aucun client récent.</div>
                <?php else: ?>
                <div style="overflow-x:auto">
                <table class="tbl">
                    <tr><th>Nom</th><th>Email</th><th>Inscrit le</th></tr>
                    <?php foreach ($recent_clients as $rc): ?>
                    <tr>
                        <td style="font-weight:600"><?= htmlspecialchars($rc['prenom'].' '.$rc['nom']) ?></td>
                        <td style="font-size:.82rem"><?= htmlspecialchars($rc['email']) ?></td>
                        <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($rc['date_inscription'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="section-card">
                <div class="section-head">
                    <h2 id="clientsChartTitle">Variation des clients</h2>
                    <div style="display:flex;gap:.4rem;flex-shrink:0">
                        <button class="chart-range-btn active" onclick="loadChartData('7','clients')">7 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('30','clients')">30 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('year','clients')">Cette année</button>
                    </div>
                </div>
                <div style="padding:1rem 1.2rem">
                    <canvas id="clientsChart" style="width:100%;height:220px"></canvas>
                </div>
            </div>
        </div>

        <?php elseif ($page === 'orders'): ?>
        <!-- ════ ALL ORDERS ════ -->
        <div class="section-card">
            <div class="section-head"><h2>Toutes les commandes (<?= count($orders) ?>)</h2></div>
            <?php if (empty($orders)): ?>
                <div class="empty-state">Aucune commande.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="ordersTable">
                <tr><th style="width:36px"></th><th>Client</th><th>Date</th><th>Total (DH)</th><th>Statut</th><th>Modifier statut</th></tr>
                <?php foreach ($orders as $o): ?>
                <tr id="row-<?= $o['id_commande'] ?>">
                    <td style="text-align:center">
                        <button class="order-toggle-btn" id="toggle-btn-<?= $o['id_commande'] ?>" onclick="toggleOrderDetails(<?= $o['id_commande'] ?>)" title="Voir le détail" style="background:none;border:none;cursor:pointer;font-size:1rem;color:#888;transition:transform .2s">&#9654;</button>
                    </td>
                    <td><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?><br><span style="color:#aaa;font-size:.75rem"><?= htmlspecialchars($o['email']) ?></span></td>
                    <td style="color:#888;font-size:.8rem;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></td>
                    <td style="font-weight:700;color:var(--orange)"><?= number_format($o['total'],2) ?></td>
                    <td class="badge-cell-<?= $o['id_commande'] ?>"><?= stBadge($o['statut_commande']) ?></td>
                    <td><?= statusSelect($o['id_commande'], $o['statut_commande']) ?></td>
                </tr>
                <tr id="detail-row-<?= $o['id_commande'] ?>" style="display:none">
                    <td colspan="6" style="padding:0">
                        <div class="order-detail-panel" id="detail-panel-<?= $o['id_commande'] ?>" style="padding:1rem 1.4rem">
                            <em style="color:#aaa;font-size:.85rem">Chargement...</em>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>
        <div id="orders-pagination" class="pagination-container"></div>

        <?php elseif ($page === 'clients'): ?>
        <!-- ════ CLIENTS ════ -->
        <div class="section-card">
            <div class="section-head"><h2>Clients inscrits (<?= count($clients) ?>)</h2></div>
            <?php if (empty($clients)): ?>
                <div class="empty-state">Aucun client inscrit.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="clientsTable">
                <tr><th style="width:32px"></th><th>Nom</th><th>Email</th><th>Téléphone</th><th>Adresse</th><th>Commandes</th><th>Inscrit le</th><th></th></tr>
                <?php foreach ($clients as $c): ?>
                <tr id="client-<?= $c['id_client'] ?>">
                    <td style="text-align:center">
                        <button id="ctoggle-<?= $c['id_client'] ?>" onclick="toggleClientOrders(<?= $c['id_client'] ?>)" title="Historique des commandes" style="background:none;border:none;cursor:pointer;font-size:1rem;color:#888;transition:transform .2s">&#9654;</button>
                    </td>
                    <td style="font-weight:600"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['email']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['telephone'] ?? '—') ?></td>
                    <td style="font-size:.8rem;max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($c['adresse'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $c['nb_commandes'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($c['date_inscription'])) ?></td>
                    <td><button class="icon-btn del-btn" title="Supprimer" onclick="deleteClient(<?= $c['id_client'] ?>, this)">🗑️</button></td>
                </tr>
                <tr id="client-orders-row-<?= $c['id_client'] ?>" style="display:none">
                    <td colspan="8" style="padding:0">
                        <div class="order-detail-panel" id="client-orders-panel-<?= $c['id_client'] ?>" style="padding:1rem 1.4rem">
                            <em style="color:#aaa;font-size:.85rem">Chargement...</em>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>
        <div id="clients-pagination" class="pagination-container"></div>

        <?php elseif ($page === 'menu'): ?>
        <!-- ════ CATALOGUE ════ -->
        <div class="catalogue-layout">
            <div class="section-tab" id="menuTabs">
                <button class="stab active" onclick="showTab('tab-produit',this)">📦 Produits (<?= count($produits) ?>)</button>
                <button class="stab"        onclick="showTab('tab-service',this)">🔧 Services (<?= count($services) ?>)</button>
                <button class="stab"        onclick="showTab('tab-promos',this)">🏷️ Promotions (<?= count($promos) ?>)</button>
            </div>
            <div class="catalogue-content">
                <!-- ── PRODUITS ── -->
                <div id="tab-produit">
            <div class="section-card">
                <div class="section-head">
                    <h3>Produits</h3>
                    <button class="add-btn" onclick="openItemModal('produit',null)">➕ Ajouter un produit</button>
                </div>
                <div class="menu-grid">
                    <?php foreach ($produits as $p): ?>
                    <div class="menu-item" id="produit-<?= $p['id_produit'] ?>"
                         data-item='<?= htmlspecialchars(json_encode(['nom'=>$p['nom_produit'],'prix'=>$p['prix'],'image'=>$p['image'],'image2'=>$p['image2'],'image3'=>$p['image3'],'description'=>$p['description'],'categorie'=>$p['categorie_produit']]),ENT_QUOTES) ?>'>
                        <?php $pImg = $p['image'] ? (preg_match('/^https?:\/\//', $p['image']) ? $p['image'] : '../'.$p['image']) : 'https://placehold.co/200x110?text=Produit'; ?>
                        <img class="menu-img" src="<?= htmlspecialchars($pImg) ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Produit'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($p['nom_produit']) ?>"><?= htmlspecialchars($p['nom_produit']) ?></div>
                            <div class="menu-price"><?= number_format($p['prix'],2) ?> DH</div>
                            <div class="menu-foot"><span style="font-size:.75rem;color:#888"><?= htmlspecialchars(($p['categorie_produit'] ? ucfirst($p['categorie_produit']).' · ' : '').($p['description'] ? mb_strimwidth($p['description'],0,32,'…') : '—')) ?></span></div>
                            <div class="menu-actions">
                                <button class="menu-dots-btn" onclick="toggleDotsMenu(event,this)" title="Actions">⋯</button>
                                <div class="menu-dots-dropdown">
                                    <button class="menu-dd-item edit" onclick="openItemModal('produit',<?= $p['id_produit'] ?>)">✏️ Modifier</button>
                                    <button class="menu-dd-item" style="color:#f59e0b" onclick="openPromoModal(null,<?= $p['id_produit'] ?>)">🏷️ Promo</button>
                                    <button class="menu-dd-item del"  onclick="deleteItem('produit',<?= $p['id_produit'] ?>,this)">🗑️ Supprimer</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ── SERVICES ── -->
        <div id="tab-service" style="display:none">
            <div class="section-card">
                <div class="section-head">
                    <h3>Services</h3>
                    <button class="add-btn" onclick="openItemModal('service',null)">➕ Ajouter un service</button>
                </div>
                <div class="menu-grid">
                    <?php foreach ($services as $b): ?>
                    <div class="menu-item" id="service-<?= $b['id_service'] ?>"
                         data-item='<?= htmlspecialchars(json_encode(['nom'=>$b['nom_service'],'prix'=>$b['prix'],'image'=>$b['image'],'description'=>$b['description'],'duree_estimee'=>$b['duree_estimee']]),ENT_QUOTES) ?>'>
                        <?php $bImg = $b['image'] ? (preg_match('/^https?:\/\//', $b['image']) ? $b['image'] : '../'.$b['image']) : 'https://placehold.co/200x110?text=Service'; ?>
                        <img class="menu-img" src="<?= htmlspecialchars($bImg) ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Service'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($b['nom_service']) ?>"><?= htmlspecialchars($b['nom_service']) ?></div>
                            <div class="menu-price"><?= number_format($b['prix'],2) ?> DH</div>
                            <div class="menu-foot"><span style="font-size:.75rem;color:var(--muted)"><?= htmlspecialchars(($b['duree_estimee'] ? $b['duree_estimee'].' h · ' : '').($b['description'] ? mb_strimwidth($b['description'],0,24,'…') : '—')) ?></span></div>
                            <div class="menu-actions">
                                <button class="menu-dots-btn" onclick="toggleDotsMenu(event,this)" title="Actions">⋯</button>
                                <div class="menu-dots-dropdown">
                                    <button class="menu-dd-item edit" onclick="openItemModal('service',<?= $b['id_service'] ?>)">✏️ Modifier</button>
                                    <button class="menu-dd-item" style="color:#f59e0b" onclick="openPromoModal(null,null,<?= $b['id_service'] ?>)">🏷️ Promo</button>
                                    <button class="menu-dd-item del"  onclick="deleteItem('service',<?= $b['id_service'] ?>,this)">🗑️ Supprimer</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ── PROMOTIONS ── -->
        <div id="tab-promos" style="display:none">
            <div class="section-card">
                <div class="section-head">
                    <h3>Promotions actives</h3>
                    <button class="add-btn" onclick="openPromoModal(null,null)">🏷️ Nouvelle promo</button>
                </div>
                <?php if (empty($promos)): ?>
                <div style="padding:2rem;text-align:center;color:var(--muted)">Aucune promotion en cours.</div>
                <?php else: ?>
                <div style="overflow-x:auto">
                <table class="tbl">
                    <tr><th>Article</th><th>Réduction</th><th>Statut</th><th>Début</th><th>Fin</th><th></th></tr>
                    <?php foreach ($promos as $pr):
                        $promoName = $pr['nom_produit'] ?? $pr['nom_service'] ?? '—';
                        $promoType = $pr['id_service'] ? '🔧' : '📦';
                    ?>
                    <tr id="promo-<?= $pr['id_promotion'] ?>" data-promo='<?= htmlspecialchars(json_encode(['id_promotion'=>$pr['id_promotion'],'statut'=>$pr['statut'],'taux_reduction'=>$pr['taux_reduction'],'date_debut'=>$pr['date_debut'],'date_fin'=>$pr['date_fin'],'image_promotion'=>$pr['image_promotion'],'id_produit'=>$pr['id_produit'],'id_service'=>$pr['id_service']]),ENT_QUOTES) ?>'>
                        <td style="font-weight:600"><?= $promoType ?> <?= htmlspecialchars($promoName) ?></td>
                        <td style="color:var(--orange);font-weight:700">-<?= number_format($pr['taux_reduction'],0) ?>%</td>
                        <td><?= htmlspecialchars($pr['statut']) ?></td>
                        <td style="font-size:.8rem;color:var(--muted)"><?= $pr['date_debut'] ? date('d/m/Y', strtotime($pr['date_debut'])) : '—' ?></td>
                        <td style="font-size:.8rem;color:var(--muted)"><?= $pr['date_fin'] ? date('d/m/Y', strtotime($pr['date_fin'])) : '—' ?></td>
                        <td>
                            <button class="icon-btn" onclick="openPromoModal(<?= $pr['id_promotion'] ?>,null)" title="Modifier">✏️</button>
                            <button class="icon-btn" onclick="deletePromo(<?= $pr['id_promotion'] ?>,this)" title="Supprimer" style="color:var(--error)">🗑️</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
            </div>
        </div>


        <?php elseif ($page === 'techniciens'): ?>
        <!-- ════ TECHNICIENS ════ -->
        <!-- Create form -->
        <div class="section-card" style="margin-bottom:1.5rem">
            <div class="section-head"><h2>➕ Ajouter un technicien</h2></div>
            <div style="padding:1.2rem 1.4rem">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr 1fr 1fr auto;gap:.8rem;align-items:end">
                    <div><label class="mf-label">Nom *</label><input id="lvNom" type="text" placeholder="Ex: Alaoui" class="mf-input"></div>
                    <div><label class="mf-label">Prénom *</label><input id="lvPrenom" type="text" placeholder="Ex: Karim" class="mf-input"></div>
                    <div><label class="mf-label">Téléphone *</label><input id="lvTel" type="text" placeholder="Ex: 0612345678" maxlength="10" class="mf-input"></div>
                    <div><label class="mf-label">Photo</label><input id="lvPhoto" type="file" accept="image/*" class="mf-input"></div>
                    <div><label class="mf-label">Email *</label><input id="lvEmail" type="email" placeholder="tech@orange.ma" class="mf-input"></div>
                    <div><label class="mf-label">Mot de passe *</label><div class="pw-wrap"><input id="lvPass" type="password" placeholder="Ex: Orange123!" class="mf-input"><?= pwBtn() ?></div></div>
                    <div><label class="mf-label">Secteur *</label><input id="lvZone" type="text" placeholder="Ex: Centre-ville Oujda" class="mf-input"></div>
                    <button id="lvCreateBtn" class="mf-btn-save" onclick="createTechnicien()">Créer</button>
                </div>
            </div>
        </div>

        <div class="section-card">
            <div class="section-head"><h2>Techniciens (<?= count($techniciens ?? []) ?>)</h2></div>
            <?php if (empty($techniciens)): ?>
                <div class="empty-state">Aucun technicien enregistré.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="techniciensTable">
                <tr><th></th><th>Nom</th><th>Prénom</th><th>Téléphone</th><th>Email</th><th>Secteur</th><th>Interventions</th><th>Créé le</th><th></th></tr>
                <?php foreach ($techniciens as $lv): ?>
                <tr id="lv-<?= $lv['id_technicien'] ?>" data-lv='<?= htmlspecialchars(json_encode(['nom'=>$lv['nom'],'prenom'=>$lv['prenom'],'telephone'=>$lv['telephone'],'email'=>$lv['email'],'secteur'=>$lv['secteur'],'photo'=>$lv['photo']]),ENT_QUOTES) ?>'>
                    <td><?php if ($lv['photo']): ?><img src="../<?= htmlspecialchars($lv['photo']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt=""><?php else: ?><img src="../uploads/default-avatar.png" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt=""><?php endif; ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($lv['nom'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['prenom'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['telephone'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['email']) ?></td>
                    <td><?= htmlspecialchars($lv['secteur'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $lv['nb_interventions'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($lv['date_recrutement'])) ?></td>
                    <td style="white-space:nowrap">
                        <button class="icon-btn" style="color:#6366f1" title="Modifier" onclick="openEditTechnicien(<?= $lv['id_technicien'] ?>)">✏️</button>
                        <button class="icon-btn del-btn" onclick="deleteTechnicien(<?= $lv['id_technicien'] ?>, this)" title="Supprimer">🗑️</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'avis'): ?>
        <!-- ════ AVIS CLIENTS ════ -->
        <div class="catalogue-layout">

        <!-- Product filter sidebar -->
        <div class="section-tab avis-filter-sidebar">
            <button class="avis-filter-btn active" data-produit="0" data-type="all" onclick="filterAvis(0, this, 'all')">
                <span style="font-size:.82rem;font-weight:700">Tous les articles</span>
                <span class="avis-filter-count"><?= count($avis_list ?? []) ?></span>
            </button>
            <?php foreach ($produits_avis_stats ?? [] as $ps): ?>
            <?php
                $avg = round((float)$ps['avg_note']);
                $avgStars = '';
                for ($i = 1; $i <= 5; $i++) $avgStars .= $i <= $avg ? '★' : '☆';
            ?>
            <button class="avis-filter-btn" data-produit="<?= $ps['id_produit'] ?>" data-type="produit" onclick="filterAvis(<?= $ps['id_produit'] ?>, this, 'produit')">
                <?php if ($ps['image_produit']): ?>
                <img src="../<?= htmlspecialchars($ps['image_produit']) ?>" style="width:24px;height:24px;border-radius:5px;object-fit:cover;flex-shrink:0" alt="">
                <?php endif; ?>
                <span style="font-size:.82rem;font-weight:600"><?= htmlspecialchars($ps['nom_produit']) ?></span>
                <span class="avis-filter-count"><?= $ps['nb_avis'] ?></span>
            </button>
            <?php endforeach; ?>
            <?php foreach ($services_avis_stats ?? [] as $ss): ?>
            <?php
                $avg = round((float)$ss['avg_note']);
                $avgStars = '';
                for ($i = 1; $i <= 5; $i++) $avgStars .= $i <= $avg ? '★' : '☆';
            ?>
            <button class="avis-filter-btn" data-service="<?= $ss['id_service'] ?>" data-type="service" onclick="filterAvis(<?= $ss['id_service'] ?>, this, 'service')">
                <?php if ($ss['image_service']): ?>
                <img src="../<?= htmlspecialchars($ss['image_service']) ?>" style="width:24px;height:24px;border-radius:5px;object-fit:cover;flex-shrink:0" alt="">
                <?php endif; ?>
                <span style="font-size:.82rem;font-weight:600"><?= htmlspecialchars($ss['nom_service']) ?></span>
                <span class="avis-filter-count"><?= $ss['nb_avis'] ?></span>
            </button>
            <?php endforeach; ?>
        </div>

        <div class="catalogue-content">
        <!-- Avis table -->
        <div class="section-card">
            <div class="section-head">
                <h2 id="avisTitle">Avis clients (<?= count($avis_list ?? []) ?>)</h2>
            </div>
            <?php if (empty($avis_list)): ?>
                <div class="empty-state">Aucun avis pour l'instant.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="avisTable">
                <tr><th>Article</th><th>Auteur</th><th>Note</th><th>Commentaire</th><th>Date</th><th></th></tr>
                <?php foreach ($avis_list as $av):
                    $itemType = $av['id_service'] ? '🔧' : '📦';
                ?>
                <?php
                    $stars = '';
                    for ($i=1;$i<=5;$i++) $stars .= $i<=$av['note'] ? '★' : '☆';
                ?>
                <tr id="avis-<?= $av['id_avis'] ?>" data-produit="<?= $av['id_produit'] ?>" data-service="<?= $av['id_service'] ?>" data-type="<?= $av['id_service'] ? 'service' : 'produit' ?>">
                    <td style="font-weight:600"><?= $itemType ?> <?= htmlspecialchars($av['nom_item'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($av['auteur']) ?></td>
                    <td style="color:#f59e0b;letter-spacing:.1em;font-size:1rem"><?= $stars ?> <span style="color:#888;font-size:.78rem">(<?= $av['note'] ?>/5)</span></td>
                    <td style="max-width:280px;white-space:normal;font-size:.85rem"><?= htmlspecialchars($av['commentaire']) ?></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($av['date_avis'])) ?></td>
                    <td><button class="icon-btn del-btn" onclick="deleteAvis(<?= $av['id_avis'] ?>, this)" title="Supprimer">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>
        </div>
        </div>
        <div id="avis-pagination" class="pagination-container"></div>

        <?php elseif ($page === 'profil'): ?>
        <!-- ════ ADMIN PROFILE ════ -->
        <div style="display:flex;gap:1.5rem;align-items:flex-start;flex-wrap:wrap">

            <!-- Left: info card -->
            <div class="section-card" style="flex:1;min-width:280px;overflow:visible">
                <div style="padding:1.4rem 1.6rem;border-bottom:1px solid #f0f0f0">
                    <h2 style="font-size:1rem;font-weight:800;margin:0">👤 Informations du compte</h2>
                </div>
                <div style="padding:1.4rem 1.6rem">
                <?php if ($profileSuccess): ?>
                    <div style="background:#d1fae5;color:#065f46;border-radius:10px;padding:.75rem 1rem;margin-bottom:1rem;font-size:.88rem;font-weight:600">✅ <?= htmlspecialchars($profileSuccess) ?></div>
                <?php endif; ?>
                <?php if ($profileError): ?>
                    <div style="background:#fee2e2;color:#991b1b;border-radius:10px;padding:.75rem 1rem;margin-bottom:1rem;font-size:.88rem;font-weight:600">❌ <?= htmlspecialchars($profileError) ?></div>
                <?php endif; ?>
                <form method="POST" action="index.php?page=profil" id="adminProfileInfoForm">
                    <input type="hidden" name="update_admin_profile" value="1">
                    <div class="mf-group">
                        <label class="mf-label">Nom *</label>
                        <input type="text" id="adminNom" name="nom" class="mf-input" value="<?= htmlspecialchars($adminProfile['nom'] ?? '') ?>">
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Email *</label>
                        <input type="text" id="adminEmail" name="email" class="mf-input" value="<?= htmlspecialchars($adminProfile['email'] ?? '') ?>">
                    </div>
                    <button type="submit" class="mf-btn-save" style="width:100%;padding:.75rem;font-size:.9rem;margin-top:.4rem">💾 Enregistrer</button>
                </form>
                </div>
            </div>

            <!-- Right: password card -->
            <div class="section-card" style="flex:1;min-width:280px;overflow:visible">
                <div style="padding:1.4rem 1.6rem;border-bottom:1px solid #f0f0f0">
                    <h3 style="font-size:1rem;font-weight:800;margin:0">🔒 Changer le mot de passe</h3>
                </div>
                <div style="padding:1.4rem 1.6rem">
                <p style="font-size:.83rem;color:#aaa;margin:0 0 1.2rem">Laissez vide si vous ne souhaitez pas modifier votre mot de passe.</p>
                <form method="POST" action="index.php?page=profil" id="adminPwForm">
                    <input type="hidden" name="update_admin_profile" value="1">
                    <input type="hidden" name="nom" value="<?= htmlspecialchars($adminProfile['nom'] ?? '') ?>">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($adminProfile['email'] ?? '') ?>">
                    <div class="mf-group">
                        <label class="mf-label">Mot de passe actuel *</label>
                        <div class="pw-wrap"><input type="password" name="current_password" class="mf-input" placeholder="••••••••"><?= pwBtn() ?></div>
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Nouveau mot de passe</label>
                        <div class="pw-wrap"><input type="password" name="new_password" class="mf-input" placeholder="••••••••"><?= pwBtn() ?></div>
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Confirmer le mot de passe</label>
                        <div class="pw-wrap"><input type="password" name="confirm_password" class="mf-input" placeholder="••••••••"><?= pwBtn() ?></div>
                    </div>
                    <button type="submit" class="mf-btn-save" style="width:100%;padding:.75rem;font-size:.9rem;margin-top:.4rem">🔑 Mettre à jour</button>
                </form>
                </div>
            </div>

        </div>

        <?php endif; ?>

        </div><!-- /content -->
    </main><!-- /main -->
</div><!-- /shell -->

<!-- ── Edit Technicien Modal ── -->
<div id="lvEditModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:480px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 style="font-size:1rem;font-weight:800">✏️ Modifier le technicien</h3>
            <button onclick="closeLvModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <input type="hidden" id="lvEditId">
        <input type="hidden" id="lvEditCurrentPhoto">
        <div style="display:flex;align-items:center;gap:1rem;margin-bottom:.8rem">
            <img id="lvEditPhotoPreview" src="" alt="" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5;display:none">
            <div id="lvEditPhotoPlaceholder" style="width:64px;height:64px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;flex-shrink:0"><img src="../uploads/default-avatar.png" style="width:100%;height:100%;border-radius:50%;object-fit:cover" alt=""></div>
            <div class="mf-group" style="flex:1;margin:0">
                <label class="mf-label">Photo <span style="font-weight:400;text-transform:none;color:#bbb">(laisser vide = inchangée)</span></label>
                <input id="lvEditPhoto" type="file" accept="image/*" class="mf-input" style="padding:.35rem .6rem">
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem">
            <div class="mf-group">
                <label class="mf-label">Nom *</label>
                <input id="lvEditNom" type="text" class="mf-input" placeholder="Ex: Alaoui">
            </div>
            <div class="mf-group">
                <label class="mf-label">Prénom *</label>
                <input id="lvEditPrenom" type="text" class="mf-input" placeholder="Ex: Karim">
            </div>
            <div class="mf-group">
                <label class="mf-label">Téléphone *</label>
                <input id="lvEditTel" type="text" class="mf-input" placeholder="Ex: 0612345678" maxlength="10">
            </div>
            <div class="mf-group">
                <label class="mf-label">Email *</label>
                <input id="lvEditEmail" type="email" class="mf-input" placeholder="tech@orange.ma">
            </div>
            <div class="mf-group">
                <label class="mf-label">Secteur *</label>
                <input id="lvEditZone" type="text" class="mf-input" placeholder="Ex: Centre-ville Oujda">
            </div>
        </div>
        <div class="mf-group">
            <label class="mf-label">Nouveau mot de passe <span style="font-weight:400;text-transform:none;color:#bbb">(laisser vide = inchangé)</span></label>
            <div class="pw-wrap"><input id="lvEditPass" type="password" class="mf-input" placeholder="Laisser vide pour ne pas changer"><?= pwBtn() ?></div>
        </div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closeLvModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="saveEditTechnicien()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<!-- ── Item Modal (Produit / Service) ── -->
<div id="itemModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:480px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:90vh;overflow-y:auto">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 id="itemModalTitle" style="font-size:1rem;font-weight:800"></h3>
            <button onclick="closeItemModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <div class="mf-group">
            <label class="mf-label">Nom *</label>
            <input id="itemNom" type="text" class="mf-input" placeholder="Nom de l'article" required>
        </div>
        <div class="mf-group">
            <label class="mf-label">Prix (DH) *</label>
            <input id="itemPrix" type="number" step="0.01" min="0" class="mf-input" placeholder="Ex: 80.00" required>
        </div>
        <div id="itemExtraFields">
            <!-- extra fields injected by JS -->
        </div>
        <div id="itemMainImg"></div>
        <div id="itemExtraFields2"></div>
        <div id="itemError" style="display:none"></div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closeItemModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="saveItem()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<!-- ── Promo Modal ── -->
<div id="promoModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:460px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:90vh;overflow-y:auto">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 id="promoModalTitle" style="font-size:1rem;font-weight:800"></h3>
            <button onclick="closePromoModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <div class="mf-group">
            <label class="mf-label">Produit concerné</label>
            <select id="promoProduitId" class="mf-input">
                <option value="">— Aucun —</option>
                <?php foreach (($produits ?? $pdo->query('SELECT id_produit, nom_produit FROM produit ORDER BY nom_produit')->fetchAll()) as $pz): ?>
                <option value="<?= $pz['id_produit'] ?>"><?= htmlspecialchars($pz['nom_produit']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mf-group">
            <label class="mf-label">Service concerné</label>
            <select id="promoServiceId" class="mf-input">
                <option value="">— Aucun —</option>
                <?php foreach (($services ?? $pdo->query('SELECT id_service, nom_service FROM service ORDER BY nom_service')->fetchAll()) as $sz): ?>
                <option value="<?= $sz['id_service'] ?>"><?= htmlspecialchars($sz['nom_service']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem">
            <div class="mf-group">
                <label class="mf-label">Réduction (%)</label>
                <input id="promoTaux" type="number" step="0.01" min="0" max="100" class="mf-input" placeholder="Ex: 25">
            </div>
            <div class="mf-group">
                <label class="mf-label">Date de début</label>
                <input id="promoDebut" type="date" class="mf-input">
            </div>
            <div class="mf-group">
                <label class="mf-label">Date de fin</label>
                <input id="promoFin" type="date" class="mf-input">
            </div>
        </div>
        <div id="promoError" style="display:none"></div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closePromoModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="savePromo()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<script>
    // Update order status
    const statusLabels = {
        'en_attente':   '⏳ En attente',
        'en_traitement': '🛵 En traitement',
        'terminee':       '✅ Terminée',
        'annulee':      '❌ Annulée'
    };
    const statusColors = {
        'en_attente':   '#f59e0b',
        'en_traitement': '#8b5cf6',
        'terminee':       '#10b981',
        'annulee':      '#ef4444'
    };

    function toggleClientOrders(id) {
        const row   = document.getElementById('client-orders-row-' + id);
        const panel = document.getElementById('client-orders-panel-' + id);
        const btn   = document.getElementById('ctoggle-' + id);
        if (!row) return;
        const isOpen = row.style.display !== 'none';
        if (isOpen) { row.style.display = 'none'; btn.style.transform = 'rotate(0deg)'; return; }
        row.style.display = '';
        btn.style.transform = 'rotate(90deg)';
        if (panel.dataset.loaded) return;
        fetch('?action=get_client_orders', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id_client: id})
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.orders.length) {
                panel.innerHTML = '<em style="color:#aaa;font-size:.85rem">Aucune commande pour ce client.</em>';
                panel.dataset.loaded = '1';
                return;
            }
            let html = '';
            data.orders.forEach(o => {
                const label = statusLabels[o.statut_commande] || o.statut_commande;
                const color = statusColors[o.statut_commande] || '#6b7280';
                const d = new Date(o.date_commande);
                const dateStr = d.toLocaleDateString('fr-FR') + ' ' + d.toLocaleTimeString('fr-FR', {hour:'2-digit',minute:'2-digit'});
                // items summary
                const itemsSummary = (o.lines || []).map(l => {
                    const icon = l.type === 'service' ? '🔧' : '📦';
                    return `${icon} ${l.nom} x${l.quantite}`;
                }).join(', ') || '—';
                html += `<div style="display:flex;align-items:center;gap:1rem;padding:.65rem 1rem;border-top:1px solid var(--border);flex-wrap:wrap">`;
                html += `<div style="flex:1;min-width:200px;font-size:.83rem;color:var(--text)">${itemsSummary}</div>`;
                html += `<div style="font-size:.78rem;color:#aaa;white-space:nowrap">${dateStr}</div>`;
                html += `<span style="display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:20px;font-size:.72rem;font-weight:700;color:#fff;background:${color};white-space:nowrap">${label}</span>`;
                                html += '<div style="font-weight:700;color:var(--orange);white-space:nowrap;min-width:70px;text-align:right">' + parseFloat(o.total).toFixed(2) + '</div>';
                html += '</div>';
            });
            panel.innerHTML = html;
            panel.dataset.loaded = '1';
        })
        .catch(() => { panel.innerHTML = '<em style="color:red;font-size:.85rem">Erreur de chargement.</em>'; });
    }

    function toggleOrderDetails(id) {
        const row = document.getElementById('detail-row-' + id);
        const panel = document.getElementById('detail-panel-' + id);
        const btn = document.getElementById('toggle-btn-' + id);
        if (!row || !panel) return;
        const isOpen = row.style.display !== 'none';
        if (isOpen) {
            row.style.display = 'none';
            btn.style.transform = 'rotate(0deg)';
            return;
        }
        row.style.display = '';
        btn.style.transform = 'rotate(90deg)';
        if (panel.dataset.loaded) return;
        fetch('?action=get_order_details', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id_commande: id})
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.lines.length) {
                panel.innerHTML = '<em style="color:#aaa;font-size:.85rem">Aucun article trouvé.</em>';
                return;
            }
            let html = '<table style="width:100%;border-collapse:collapse;font-size:.82rem">';
            html += '<thead><tr style="color:#888"><th style="text-align:left;padding:.3rem .5rem">Article</th><th style="text-align:center;padding:.3rem .5rem">Type</th><th style="text-align:center;padding:.3rem .5rem">Qté</th><th style="text-align:right;padding:.3rem .5rem">Prix unit.</th><th style="text-align:right;padding:.3rem .5rem">Sous-total</th></tr></thead><tbody>';
            data.lines.forEach(l => {
                const sub = (parseFloat(l.prix_unitaire) * parseInt(l.quantite)).toFixed(2);
                const typeLabel = l.type === 'service' ? '🔧 Service' : '📦 Produit';
                html += `<tr style="border-top:1px solid var(--border)">`;
                html += `<td style="padding:.35rem .5rem;font-weight:600">${l.nom || '—'}</td>`;
                html += `<td style="text-align:center;padding:.35rem .5rem;color:var(--muted)">${typeLabel}</td>`;
                html += `<td style="text-align:center;padding:.35rem .5rem">${l.quantite}</td>`;
                html += `<td style="text-align:right;padding:.35rem .5rem">${parseFloat(l.prix_unitaire).toFixed(2)} DH</td>`;
                html += `<td class="od-subtotal" style="text-align:right;padding:.35rem .5rem">${sub} DH</td>`;
                html += '</tr>';
            });
            html += '</tbody></table>';
            panel.innerHTML = html;
            panel.dataset.loaded = '1';
        })
        .catch(() => { panel.innerHTML = '<em style="color:red;font-size:.85rem">Erreur de chargement.</em>'; });
    }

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
                showAdminToast('Erreur: ' + (d.error || 'Impossible de mettre à jour'), 'error');
                sel.value = orig;
            }
        })
        .catch(() => { showAdminToast('Erreur réseau', 'error'); sel.value = orig; });
        sel.dataset.orig = sel.value;
    }

    // Toggle produit/service visibility
    function toggleItem(type, id, checkbox) {
        const card = document.getElementById(type + '-' + id);
        fetch('index.php?action=toggle_item', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ type, id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const active = checkbox.checked;
                card.classList.toggle('inactive', !active);
                card.querySelector('.menu-foot span').textContent = active ? '✅ Visible' : '🚫 Masqué';
            } else {
                checkbox.checked = !checkbox.checked;
                showAdminToast('Erreur lors de la mise à jour.', 'error');
            }
        })
        .catch(() => { checkbox.checked = !checkbox.checked; showAdminToast('Erreur réseau.', 'error'); });
    }

    // Delete client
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
                paginateClients(clientsCurrentPage);
            } else {
                showAdminToast(d.error || 'Impossible de supprimer.', 'error');
                btn.disabled = false;
            }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); btn.disabled = false; });
    }

    // Menu tab switch
    function showTab(tabId, btn) {
        document.querySelectorAll('#menuTabs .stab').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        ['tab-produit','tab-service','tab-promos'].forEach(t => {
            const el = document.getElementById(t);
            if (el) el.style.display = t === tabId ? '' : 'none';
        });
    }

    // ── Item Modal (Produit / Service) ──
    let _itemType = null, _itemId = null;
    let _currentImage = '', _currentImage2 = '', _currentImage3 = '';
    function previewImg(input, previewId) {
        const prev = document.getElementById(previewId);
        if (!prev || !input.files || !input.files[0]) return;
        prev.src = URL.createObjectURL(input.files[0]);
        prev.style.display = '';
        const nm = document.getElementById(input.id + 'Name');
        if (nm) nm.textContent = input.files[0].name;
    }
    function makeUploadField(fileId, labelText, currentPath) {
        const src = currentPath ? (currentPath.match(/^https?:\/\//) ? currentPath : '../' + currentPath) : '';
        const fname = currentPath ? currentPath.split('/').pop() : 'Aucun fichier';
        return `<div class="mf-group">
            <label class="mf-label">${labelText}</label>
            <div style="display:flex;align-items:center;gap:.7rem;flex-wrap:wrap">
                <img id="${fileId}Prev" src="${src}" alt="" class="img-up-preview"${src ? '' : ' style="display:none"'}>
                <label class="img-up-btn">📁 Choisir
                    <input id="${fileId}" type="file" accept="image/*" style="display:none"
                           onchange="previewImg(this,'${fileId}Prev')">
                </label>
                <span id="${fileId}Name" style="font-size:.75rem;color:#888">${fname}</span>
            </div>
        </div>`;
    }
    function toggleDotsMenu(e, btn) {
        e.stopPropagation();
        const dd = btn.nextElementSibling;
        const isOpen = dd.classList.contains('open');
        document.querySelectorAll('.menu-dots-dropdown.open').forEach(el => el.classList.remove('open'));
        if (!isOpen) dd.classList.add('open');
    }
    document.addEventListener('click', () => {
        document.querySelectorAll('.menu-dots-dropdown.open').forEach(el => el.classList.remove('open'));
    });

    function openItemModal(type, id) {
        _itemType = type;
        _itemId   = id;
        const label = type === 'produit' ? 'Produit' : 'Service';
        document.getElementById('itemModalTitle').textContent = id ? 'Modifier ' + label : 'Ajouter ' + label;
        let data = {};
        if (id) {
            const card = document.getElementById(type + '-' + id);
            if (card && card.dataset.item) data = JSON.parse(card.dataset.item);
        }
        _currentImage  = data.image  || '';
        _currentImage2 = data.image2 || '';
        _currentImage3 = data.image3 || '';
        document.getElementById('itemNom').value  = data.nom  || '';
        document.getElementById('itemPrix').value = data.prix || '';
        // Extra fields
        const extra = document.getElementById('itemExtraFields');
        const extra2 = document.getElementById('itemExtraFields2');
        if (type === 'produit') {
            extra.innerHTML = `
                <div class="mf-group"><label class="mf-label">Catégorie *</label>
                <select id="itemCategorie" class="mf-input">
                    <option value="smartphone" ${data.categorie === 'smartphone' ? 'selected' : ''}>Smartphone</option>
                    <option value="routeur" ${data.categorie === 'routeur' ? 'selected' : ''}>Routeur</option>
                    <option value="accessoire" ${!data.categorie || data.categorie === 'accessoire' ? 'selected' : ''}>Accessoire</option>
                    <option value="tablette" ${data.categorie === 'tablette' ? 'selected' : ''}>Tablette</option>
                </select></div>
                <div class="mf-group"><label class="mf-label">Description *</label>
                <textarea id="itemDesc" class="mf-input" rows="2" placeholder="Description du produit..." required>${(data.description||'')}</textarea></div>`;
            extra2.innerHTML = `
                ${makeUploadField('itemImageFile2','Image 2 *',_currentImage2)}
                ${makeUploadField('itemImageFile3','Image 3 *',_currentImage3)}`;
        } else {
            extra.innerHTML = `
                <div class="mf-group"><label class="mf-label">Description</label>
                    <textarea id="itemDesc" class="mf-input" rows="2" placeholder="Description du service...">${(data.description||'')}</textarea>
                </div>
                <div class="mf-group"><label class="mf-label">Durée estimée (heures)</label>
                    <input id="itemDuree" type="number" step="0.1" min="0" class="mf-input" placeholder="Ex: 2.0" value="${data.duree_estimee || ''}">
                </div>`;
            extra2.innerHTML = '';
        }
        document.getElementById('itemMainImg').innerHTML = makeUploadField('itemImageFile', 'Image principale *', _currentImage);
        document.getElementById('itemModal').style.display = 'flex';
    }
    function closeItemModal() { document.getElementById('itemModal').style.display = 'none'; }
    function saveItem() {
        const nom  = document.getElementById('itemNom').value.trim();
        const prix = parseFloat(document.getElementById('itemPrix').value);
        if (!nom || isNaN(prix) || prix <= 0) { showAdminToast('Le nom et un prix > 0 sont requis.', 'error'); return; }
        const f1 = document.getElementById('itemImageFile');
        if (!_currentImage && (!f1 || !f1.files[0])) { showAdminToast("L'image principale est obligatoire.", 'error'); return; }
        if (_itemType === 'produit') {
            const desc = document.getElementById('itemDesc')?.value.trim();
            const categorie = document.getElementById('itemCategorie')?.value || 'accessoire';
            const f2 = document.getElementById('itemImageFile2');
            const f3 = document.getElementById('itemImageFile3');
            if (!desc) { showAdminToast('La description est obligatoire.', 'error'); return; }
            if (!_currentImage2 && (!f2 || !f2.files[0])) { showAdminToast("L'image 2 est obligatoire.", 'error'); return; }
            if (!_currentImage3 && (!f3 || !f3.files[0])) { showAdminToast("L'image 3 est obligatoire.", 'error'); return; }
            if (!categorie) { showAdminToast('La catégorie est obligatoire.', 'error'); return; }
        }
        const action = _itemType === 'produit' ? 'save_produit' : 'save_service';
        const fd = new FormData();
        fd.append('id',   _itemId || 0);
        fd.append('nom',  nom);
        fd.append('prix', prix);
        fd.append('current_image', _currentImage);
        if (f1 && f1.files[0]) fd.append('image', f1.files[0]);
        if (_itemType === 'produit') {
            fd.append('categorie', (document.getElementById('itemCategorie')?.value || 'accessoire').trim());
            fd.append('description', (document.getElementById('itemDesc')?.value    || '').trim());
            fd.append('current_image2', _currentImage2);
            fd.append('current_image3', _currentImage3);
            const f2 = document.getElementById('itemImageFile2');
            const f3 = document.getElementById('itemImageFile3');
            if (f2 && f2.files[0]) fd.append('image2', f2.files[0]);
            if (f3 && f3.files[0]) fd.append('image3', f3.files[0]);
        } else {
            fd.append('description', (document.getElementById('itemDesc')?.value || '').trim());
            fd.append('duree_estimee', (document.getElementById('itemDuree')?.value || '').trim());
        }
        fetch('index.php?action=' + action, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { closeItemModal(); location.reload(); }
            else { showAdminToast(d.error || 'Erreur.', 'error'); }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); });
    }
    function deleteItem(type, id, btn) {
        if (!confirm('Supprimer cet élément ? Cette action est irréversible.')) return;
        btn.disabled = true;
        const action = type === 'produit' ? 'delete_produit' : 'delete_service';
        fetch('index.php?action=' + action, {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById(type + '-' + id)?.remove(); }
            else { alert(d.error || 'Impossible de supprimer.'); btn.disabled = false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    // ── Promo Modal ──
    let _promoId = null, _currentPromoImage = '';
    function openPromoModal(id, presetProduitId, presetServiceId) {
        _promoId = id;
        document.getElementById('promoModalTitle').textContent = id ? 'Modifier la promotion' : 'Ajouter une promotion';
        let data = {};
        if (id) {
            const row = document.getElementById('promo-' + id);
            if (row && row.dataset.promo) data = JSON.parse(row.dataset.promo);
        }
        _currentPromoImage = data.image_promotion || '';
        const produitSel = document.getElementById('promoProduitId');
        const serviceSel = document.getElementById('promoServiceId');
        if (produitSel) {
            produitSel.value = presetProduitId != null ? presetProduitId : (data.id_produit != null ? data.id_produit : '');
            produitSel.closest('.mf-group').style.display = presetServiceId != null ? 'none' : '';
        }
        if (serviceSel) {
            serviceSel.value = presetServiceId != null ? presetServiceId : (data.id_service != null ? data.id_service : '');
            serviceSel.closest('.mf-group').style.display = presetProduitId != null ? 'none' : '';
        }
        document.getElementById('promoTaux').value   = data.taux_reduction   != null ? data.taux_reduction   : '';
        document.getElementById('promoDebut').value  = data.date_debut       || '';
        document.getElementById('promoFin').value    = data.date_fin         || '';
        document.getElementById('promoModal').style.display = 'flex';
    }
    function closePromoModal() { document.getElementById('promoModal').style.display = 'none'; }
    function savePromo() {
        const produitId = document.getElementById('promoProduitId').value;
        const serviceId = document.getElementById('promoServiceId').value;
        const taux   = document.getElementById('promoTaux').value;
        const debut  = document.getElementById('promoDebut').value;
        const fin    = document.getElementById('promoFin').value;
        const fd = new FormData();
        fd.append('id',            _promoId || 0);
        fd.append('id_produit',      produitId);
        fd.append('id_service',      serviceId);
        fd.append('taux',          taux);
        fd.append('date_debut',    debut);
        fd.append('date_fin',      fin);
        fd.append('current_image', _currentPromoImage);
        fetch('index.php?action=save_promo', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { closePromoModal(); location.reload(); }
            else { showAdminToast(d.error || 'Erreur.', 'error'); }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); });
    }
    function deletePromo(id, btn) {
        if (!confirm('Supprimer cette promotion ?')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_promo', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById('promo-' + id)?.remove(); }
            else { showAdminToast(d.error || 'Impossible de supprimer.', 'error'); btn.disabled = false; }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); btn.disabled = false; });
    }

    // Create technicien
    function createTechnicien() {
        const nom    = document.getElementById('lvNom').value.trim();
        const prenom = document.getElementById('lvPrenom').value.trim();
        const tel    = document.getElementById('lvTel').value.trim();
        const email  = document.getElementById('lvEmail').value.trim();
        const pass   = document.getElementById('lvPass').value.trim();
        const secteur = document.getElementById('lvZone').value.trim();
        const btn    = document.getElementById('lvCreateBtn');
        if (!nom || nom.length < 2) { showAdminToast('Le nom doit contenir au moins 2 caractères.', 'error'); return; }
        if (!prenom || prenom.length < 2) { showAdminToast('Le prénom doit contenir au moins 2 caractères.', 'error'); return; }
        if (!tel || !/^\d{10}$/.test(tel)) { showAdminToast('Le numéro de téléphone doit contenir exactement 10 chiffres.', 'error'); return; }
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showAdminToast('Adresse email invalide.', 'error'); return; }
        if (!pass || pass.length < 6) { showAdminToast('Le mot de passe doit contenir au moins 6 caractères.', 'error'); return; }
        if (!secteur || secteur.length < 2) { showAdminToast('Le secteur est obligatoire (au moins 2 caractères).', 'error'); return; }
        btn.disabled = true; btn.textContent = '...';
        const fd = new FormData();
        fd.append('nom', nom); fd.append('prenom', prenom); fd.append('telephone', tel);
        fd.append('email', email); fd.append('password', pass); fd.append('secteur', secteur);
        const photoFile = document.getElementById('lvPhoto').files[0];
        if (photoFile) fd.append('photo', photoFile);
        fetch('index.php?action=create_technicien', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const tbody = document.querySelector('#techniciensTable') || null;
                if (tbody) {
                    const today = new Date().toLocaleDateString('fr-FR');
                    const tr = document.createElement('tr');
                    tr.id = 'lv-' + d.id;
                    tr.dataset.lv = JSON.stringify({ nom, prenom, telephone: tel, email, secteur, photo: d.photo || '' });
                    const avatarHtml = d.photo
                        ? `<img src="../${d.photo}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`
                        : `<img src="../uploads/default-avatar.png" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`;
                    tr.innerHTML = `<td>${avatarHtml}</td><td style="font-weight:600">${nom||'—'}</td><td style="font-size:.85rem">${prenom||'—'}</td><td style="font-size:.85rem">${tel||'—'}</td><td style="font-size:.85rem">${email}</td><td>${secteur||'—'}</td><td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700">0</span></td><td style="font-size:.78rem;color:#aaa">${today}</td><td style="white-space:nowrap"><button class="icon-btn" style="color:#6366f1" title="Modifier" onclick="openEditTechnicien(${d.id})">✏️</button><button class="icon-btn del-btn" onclick="deleteTechnicien(${d.id},this)" title="Supprimer">🗑️</button></td>`;
                    tbody.querySelector('tbody')?.appendChild(tr) || tbody.appendChild(tr);
                }
                ['lvNom','lvPrenom','lvTel','lvEmail','lvPass','lvZone'].forEach(id => document.getElementById(id).value = '');
                document.getElementById('lvPhoto').value = '';
            } else {
                showAdminToast(d.error || 'Erreur.', 'error');
            }
            btn.disabled = false; btn.textContent = 'Créer';
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); btn.disabled = false; btn.textContent = 'Créer'; });
    }

    // Edit technicien
    function openEditTechnicien(id) {
        const row = document.getElementById('lv-' + id);
        const data = row && row.dataset.lv ? JSON.parse(row.dataset.lv) : {};
        document.getElementById('lvEditId').value           = id;
        document.getElementById('lvEditCurrentPhoto').value = data.photo || '';
        document.getElementById('lvEditNom').value          = data.nom       || '';
        document.getElementById('lvEditPrenom').value       = data.prenom    || '';
        document.getElementById('lvEditTel').value          = data.telephone || '';
        document.getElementById('lvEditEmail').value        = data.email     || '';
        document.getElementById('lvEditZone').value         = data.secteur   || '';
        document.getElementById('lvEditPass').value         = '';
        document.getElementById('lvEditPhoto').value        = '';
        const preview = document.getElementById('lvEditPhotoPreview');
        const placeholder = document.getElementById('lvEditPhotoPlaceholder');
        if (data.photo) {
            preview.src = '../' + data.photo;
            preview.style.display = 'block';
            placeholder.style.display = 'none';
        } else {
            preview.style.display = 'none';
            placeholder.style.display = 'flex';
        }
        document.getElementById('lvEditPhoto').onchange = function() {
            if (this.files[0]) {
                preview.src = URL.createObjectURL(this.files[0]);
                preview.style.display = 'block';
                placeholder.style.display = 'none';
            }
        };
        document.getElementById('lvEditModal').style.display = 'flex';
    }
    function closeLvModal() { document.getElementById('lvEditModal').style.display = 'none'; }
    function saveEditTechnicien() {
        const id     = parseInt(document.getElementById('lvEditId').value);
        const nom    = document.getElementById('lvEditNom').value.trim();
        const prenom = document.getElementById('lvEditPrenom').value.trim();
        const tel    = document.getElementById('lvEditTel').value.trim();
        const email  = document.getElementById('lvEditEmail').value.trim();
        const secteur = document.getElementById('lvEditZone').value.trim();
        const pass   = document.getElementById('lvEditPass').value.trim();
        if (!nom || nom.length < 2) { showAdminToast('Le nom doit contenir au moins 2 caractères.', 'error'); return; }
        if (!prenom || prenom.length < 2) { showAdminToast('Le prénom doit contenir au moins 2 caractères.', 'error'); return; }
        if (!tel || !/^\d{10}$/.test(tel)) { showAdminToast('Le numéro de téléphone doit contenir exactement 10 chiffres.', 'error'); return; }
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showAdminToast('Adresse email invalide.', 'error'); return; }
        if (pass && pass.length < 6) { showAdminToast('Le mot de passe doit contenir au moins 6 caractères.', 'error'); return; }
        if (!secteur || secteur.length < 2) { showAdminToast('Le secteur est obligatoire (au moins 2 caractères).', 'error'); return; }
        const fd = new FormData();
        fd.append('id_technicien', id); fd.append('nom', nom); fd.append('prenom', prenom);
        fd.append('telephone', tel); fd.append('email', email); fd.append('secteur', secteur);
        fd.append('password', pass);
        fd.append('current_photo', document.getElementById('lvEditCurrentPhoto').value);
        const photoFile = document.getElementById('lvEditPhoto').files[0];
        if (photoFile) fd.append('photo', photoFile);
        fetch('index.php?action=update_technicien', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const row = document.getElementById('lv-' + id);
                if (row) {
                    const cells = row.querySelectorAll('td');
                    const newPhoto = d.photo || '';
                    cells[0].innerHTML = newPhoto
                        ? `<img src="../${newPhoto}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`
                        : `<img src="../uploads/default-avatar.png" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`;
                    cells[1].textContent = nom    || '—';
                    cells[2].textContent = prenom || '—';
                    cells[3].textContent = tel    || '—';
                    cells[4].textContent = email;
                    cells[5].textContent = secteur || '—';
                    row.dataset.lv = JSON.stringify({ nom, prenom, telephone: tel, email, secteur, photo: newPhoto });
                }
                closeLvModal();
            } else {
                showAdminToast(d.error || 'Erreur.', 'error');
            }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); });
    }

    // Delete technicien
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
            else { showAdminToast(d.error || 'Erreur.', 'error'); btn.disabled = false; }
        })
        .catch(() => { showAdminToast('Erreur réseau.', 'error'); btn.disabled = false; });
    }
</script>
<?php endif; ?>
<script>
// ── PAGINATION ───────────────────────────────────────────────────────────────
const PER_PAGE = 8;

function renderPagination(containerId, currentPage, totalPages, fnName) {
    const c = document.getElementById(containerId);
    if (!c) return;
    if (totalPages <= 1) { c.innerHTML = ''; return; }
    let html = '<div class="pagination">';
    html += `<button class="page-btn" onclick="${fnName}(${currentPage - 1})" ${currentPage <= 1 ? 'disabled' : ''}>&#8249; Préc.</button>`;
    let s = Math.max(1, currentPage - 2), e = Math.min(totalPages, currentPage + 2);
    if (currentPage <= 3) e = Math.min(5, totalPages);
    if (currentPage >= totalPages - 2) s = Math.max(1, totalPages - 4);
    if (s > 1) { html += `<button class="page-btn" onclick="${fnName}(1)">1</button>`; if (s > 2) html += '<span class="page-ellipsis">…</span>'; }
    for (let i = s; i <= e; i++) html += `<button class="page-btn${i === currentPage ? ' active' : ''}" onclick="${fnName}(${i})">${i}</button>`;
    if (e < totalPages) { if (e < totalPages - 1) html += '<span class="page-ellipsis">…</span>'; html += `<button class="page-btn" onclick="${fnName}(${totalPages})">${totalPages}</button>`; }
    html += `<button class="page-btn" onclick="${fnName}(${currentPage + 1})" ${currentPage >= totalPages ? 'disabled' : ''}>Suiv. &#8250;</button>`;
    html += '</div>';
    c.innerHTML = html;
}

// Orders pagination
let ordersCurrentPage = 1;
function paginateOrders(page) {
    const mainRows = Array.from(document.querySelectorAll('#ordersTable tr[id^="row-"]'));
    const totalPages = Math.ceil(mainRows.length / PER_PAGE) || 1;
    page = Math.max(1, Math.min(page, totalPages));
    ordersCurrentPage = page;
    const start = (page - 1) * PER_PAGE, end = start + PER_PAGE;
    mainRows.forEach((row, i) => {
        const show = i >= start && i < end;
        row.style.display = show ? '' : 'none';
        const id = row.id.replace('row-', '');
        const dr = document.getElementById('detail-row-' + id);
        if (dr) dr.style.display = 'none';
        const tb = document.getElementById('toggle-btn-' + id);
        if (tb) tb.style.transform = 'rotate(0deg)';
    });
    renderPagination('orders-pagination', page, totalPages, 'paginateOrders');
}

// Clients pagination
let clientsCurrentPage = 1;
function paginateClients(page) {
    const mainRows = Array.from(document.querySelectorAll('#clientsTable tr[id^="client-"]:not([id^="client-orders-row"])'));
    const totalPages = Math.ceil(mainRows.length / PER_PAGE) || 1;
    page = Math.max(1, Math.min(page, totalPages));
    clientsCurrentPage = page;
    const start = (page - 1) * PER_PAGE, end = start + PER_PAGE;
    mainRows.forEach((row, i) => {
        const show = i >= start && i < end;
        row.style.display = show ? '' : 'none';
        const id = row.id.replace('client-', '');
        const dr = document.getElementById('client-orders-row-' + id);
        if (dr) dr.style.display = 'none';
        const tb = document.getElementById('ctoggle-' + id);
        if (tb) tb.style.transform = 'rotate(0deg)';
    });
    renderPagination('clients-pagination', page, totalPages, 'paginateClients');
}

// Avis pagination (works with filter)
let avisCurrentPage = 1;
function paginateAvis(page) {
    const allRows = Array.from(document.querySelectorAll('#avisTable tr[data-produit]'));
    const eligible = allRows.filter(r => r.dataset.filterVisible !== '0');
    const totalPages = Math.ceil(eligible.length / PER_PAGE) || 1;
    page = Math.max(1, Math.min(page, totalPages));
    avisCurrentPage = page;
    const start = (page - 1) * PER_PAGE, end = start + PER_PAGE;
    allRows.forEach(r => { r.style.display = 'none'; });
    eligible.slice(start, end).forEach(r => { r.style.display = ''; });
    const titleEl = document.getElementById('avisTitle');
    if (titleEl) {
        const activeBtn = document.querySelector('.avis-filter-btn.active');
        const produitId = activeBtn ? parseInt(activeBtn.dataset.produit) : 0;
        const serviceId = activeBtn ? parseInt(activeBtn.dataset.service) : 0;
        const type = activeBtn ? activeBtn.dataset.type : 'all';
        let label = 'Avis clients';
        if (type === 'produit' && produitId) label = (activeBtn?.querySelector('span')?.textContent.trim() || 'Avis');
        else if (type === 'service' && serviceId) label = (activeBtn?.querySelector('span')?.textContent.trim() || 'Avis');
        titleEl.textContent = label + ' (' + eligible.length + ')';
    }
    renderPagination('avis-pagination', page, totalPages, 'paginateAvis');
}

function filterAvis(id, btn, type) {
    type = type || 'produit';
    document.querySelectorAll('.avis-filter-btn').forEach(b => b.classList.toggle('active', b === btn));
    document.querySelectorAll('#avisTable tr[data-produit]').forEach(r => {
        const match = id === 0
            ? true
            : (type === 'service' ? parseInt(r.dataset.service) === id : parseInt(r.dataset.produit) === id);
        r.dataset.filterVisible = match ? '1' : '0';
    });
    paginateAvis(1);
}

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
        if (d.ok) {
            document.getElementById('avis-'+id)?.remove();
            // recount visible rows
            const activeBtn = document.querySelector('.avis-filter-btn.active');
            if (activeBtn) filterAvis(parseInt(activeBtn.dataset.produit) || 0, activeBtn);
        }
        else { alert('Erreur: '+(d.error||'Impossible de supprimer')); btn.disabled=false; }
    })
    .catch(() => { alert('Erreur réseau.'); btn.disabled=false; });
}
const _eyeOpen  = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`;
const _eyeClose = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;
function togglePw(btn) {
    const inp = btn.closest('.input-wrapper, .pw-wrap').querySelector('input[type="password"], input[type="text"]');
    if (!inp) return;
    const reveal = inp.type === 'password';
    inp.type = reveal ? 'text' : 'password';
    btn.innerHTML = reveal ? _eyeClose : _eyeOpen;
}
function toggleSidebar(){
    document.getElementById('topnavLinks').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('open');
}
function closeSidebar(){
    document.getElementById('topnavLinks').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('open');
}
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('ordersTable'))  paginateOrders(1);
    if (document.getElementById('clientsTable')) paginateClients(1);
    if (document.getElementById('avisTable'))    paginateAvis(1);
});

// ── Admin toast notification ──────────────────────────────────────────────────
function adminToast(msg, type = 'success') {
    let t = document.getElementById('_adminToast');
    if (!t) {
        t = document.createElement('div');
        t.id = '_adminToast';
        t.style.cssText = 'position:fixed;bottom:2rem;right:2rem;padding:.8rem 1.5rem;border-radius:12px;font-weight:700;font-size:.9rem;color:#fff;z-index:9999;box-shadow:0 4px 24px rgba(0,0,0,.25);transition:opacity .4s;pointer-events:none';
        document.body.appendChild(t);
    }
    t.style.background = type === 'success' ? '#10b981' : '#ef4444';
    t.textContent = msg;
    t.style.opacity = '1';
    clearTimeout(t._timer);
    t._timer = setTimeout(() => t.style.opacity = '0', 8000);
}

// ── AJAX: admin login form ────────────────────────────────────────────────────
const adminLoginForm = document.getElementById('adminLoginForm');
if (adminLoginForm) {
    adminLoginForm.addEventListener('submit', async e => {
        e.preventDefault();
        const btn   = adminLoginForm.querySelector('button[type="submit"]');
        const email = adminLoginForm.querySelector('input[name="email"]').value;
        const pass  = adminLoginForm.querySelector('input[name="password"]').value;
        btn.disabled = true; btn.textContent = 'Connexion...';
        try {
            const r = await fetch('index.php?action=admin_login', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({email, password: pass})
            });
            const d = await r.json();
            if (d.ok) {
                window.location.reload();
            } else {
                let err = adminLoginForm.querySelector('.lf-error');
                if (!err) { err = document.createElement('div'); err.className = 'lf-error'; adminLoginForm.prepend(err); }
                err.textContent = d.error;
                btn.disabled = false; btn.textContent = 'Se connecter';
            }
        } catch { btn.disabled = false; btn.textContent = 'Se connecter'; }
    });
}

// ── Admin profile field helpers ───────────────────────────────────────────────
function adminFieldErr(inp, msg) {
    inp.classList.add('field-invalid');
    const group = inp.closest('.mf-group');
    let span = group.querySelector('.field-error-msg');
    if (!span) { span = document.createElement('span'); span.className = 'field-error-msg'; group.appendChild(span); }
    span.textContent = msg; span.classList.add('show');
}
function adminClearFieldErrs(form) {
    form.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
    form.querySelectorAll('.field-error-msg').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
}
function adminIsValidEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }

// ── AJAX: admin profile info form ─────────────────────────────────────────────
const adminProfileInfoForm = document.getElementById('adminProfileInfoForm');
if (adminProfileInfoForm) {
    adminProfileInfoForm.addEventListener('submit', async e => {
        e.preventDefault();
        adminClearFieldErrs(adminProfileInfoForm);
        const nomEl   = document.getElementById('adminNom');
        const emailEl = document.getElementById('adminEmail');
        const nom     = nomEl.value.trim();
        const email   = emailEl.value.trim();
        let valid = true;
        if (!nom) { adminFieldErr(nomEl, 'Le nom est obligatoire.'); valid = false; }
        else if (nom.length < 2) { adminFieldErr(nomEl, 'Le nom doit contenir au moins 2 caractères.'); valid = false; }
        if (!email) { adminFieldErr(emailEl, "L'email est obligatoire."); valid = false; }
        else if (!adminIsValidEmail(email)) { adminFieldErr(emailEl, "L'adresse email n'est pas valide."); valid = false; }
        if (!valid) return;
        const btn = adminProfileInfoForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        try {
            const r = await fetch('index.php?action=admin_update_info', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({nom, email})
            });
            const d = await r.json();
            if (d.ok) {
                adminToast('✅ Profil mis à jour');
                const meta = document.querySelector('.topnav-meta');
                if (meta) meta.textContent = nom + ' — ' + new Date().toLocaleString('fr-FR', {day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
            } else {
                adminToast('❌ ' + d.error, 'error');
            }
        } catch { adminToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false;
    });
}

// ── AJAX: admin password form ─────────────────────────────────────────────────
const adminPwForm = document.getElementById('adminPwForm');
if (adminPwForm) {
    adminPwForm.addEventListener('submit', async e => {
        e.preventDefault();
        adminClearFieldErrs(adminPwForm);
        const currentEl = adminPwForm.querySelector('input[name="current_password"]');
        const newEl     = adminPwForm.querySelector('input[name="new_password"]');
        const confirmEl = adminPwForm.querySelector('input[name="confirm_password"]');
        const currentPw = currentEl.value;
        const newPw     = newEl.value;
        const confirmPw = confirmEl.value;
        let valid = true;
        if (!currentPw) { adminFieldErr(currentEl, 'Le mot de passe actuel est obligatoire.'); valid = false; }
        if (!newPw) { adminFieldErr(newEl, 'Le nouveau mot de passe est obligatoire.'); valid = false; }
        else if (newPw.length < 6) { adminFieldErr(newEl, 'Le mot de passe doit contenir au moins 6 caractères.'); valid = false; }
        if (!confirmPw) { adminFieldErr(confirmEl, 'Veuillez confirmer le mot de passe.'); valid = false; }
        else if (newPw && confirmPw !== newPw) { adminFieldErr(confirmEl, 'Les mots de passe ne correspondent pas.'); valid = false; }
        if (!valid) return;
        const btn = adminPwForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        try {
            const r = await fetch('index.php?action=admin_change_password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({current_password: currentPw, new_password: newPw, confirm_password: confirmPw})
            });
            const d = await r.json();
            if (d.ok) {
                adminToast('✅ Mot de passe modifié');
                adminPwForm.reset();
            } else {
                adminToast('❌ ' + d.error, 'error');
            }
        } catch { adminToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false;
    });
    adminPwForm.querySelector('input[name="confirm_password"]').addEventListener('input', function() {
        const newPw = adminPwForm.querySelector('input[name="new_password"]').value;
        if (this.value && this.value !== newPw) adminFieldErr(this, 'Les mots de passe ne correspondent pas.');
        else { this.classList.remove('field-invalid'); const s = this.closest('.mf-group')?.querySelector('.field-error-msg'); if(s){s.textContent='';s.classList.remove('show');} }
    });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
let ordersChartInstance = null;
let clientsChartInstance = null;

function loadChartData(range, type) {
    type = type || 'orders';
    const chartEl = type === 'clients' ? document.getElementById('clientsChart') : document.getElementById('ordersChart');
    const instance = type === 'clients' ? clientsChartInstance : ordersChartInstance;
    const cardEl = chartEl ? chartEl.closest('.section-card') : null;
    if (cardEl) {
        cardEl.querySelectorAll('.chart-range-btn').forEach(b => {
            const onclick = b.getAttribute('onclick') || '';
            b.classList.toggle('active', onclick.includes("'" + range + "'") && onclick.includes("'" + type + "'"));
        });
    }

    fetch('?action=get_chart_data&range=' + encodeURIComponent(range) + '&type=' + encodeURIComponent(type))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) return;
            const labels = data.rows.map(r => {
                if (data.range === 'year') {
                    const [yr, mo] = r.day.split('-');
                    return new Date(yr, mo - 1, 1).toLocaleDateString('fr-FR', {month: 'short', year: 'numeric'});
                }
                return new Date(r.day + 'T00:00:00').toLocaleDateString('fr-FR', {day: '2-digit', month: '2-digit'});
            });
            const values = data.rows.map(r => parseInt(r.total));
            if (instance) {
                instance.data.labels = labels;
                instance.data.datasets[0].data = values;
                instance.update();
            }
        })
        .catch(() => {});
}

// ── Orders chart initialisation ────────────────────────────────────────────────
(function(){
    const el = document.getElementById('ordersChart');
    if (!el) return;
    const phpDays = <?= json_encode(array_column($orders_by_day ?? [], 'day')) ?>;
    const labels = phpDays.map(d => { const dt = new Date(d + 'T00:00:00'); return dt.toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit'}); });
    const data = <?= json_encode(array_map(function($r){ return (int)$r['total']; }, $orders_by_day ?? [])) ?>;
    const ctx = el.getContext('2d');
    ordersChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Commandes',
                data: data,
                borderColor: '#FF6600',
                backgroundColor: 'rgba(255,102,0,0.12)',
                fill: true,
                tension: 0.3,
                pointRadius: 4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();

// ── Clients chart initialisation ───────────────────────────────────────────────
(function(){
    const el = document.getElementById('clientsChart');
    if (!el) return;
    const labels = <?= json_encode($clients_labels ?? []) ?>.map(d => { const dt = new Date(d + 'T00:00:00'); return dt.toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit'}); });
    const data = <?= json_encode($clients_values ?? []) ?>;
    const ctx = el.getContext('2d');
    clientsChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Clients',
                data: data,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.12)',
                fill: true,
                tension: 0.3,
                pointRadius: 4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
</body>
</html>
