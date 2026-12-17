<?php
/**
 * livreur/index.php — Technicien dashboard (Orange Tech)
 *
 * Handles authentication and all real-time delivery operations.
 * Session key: $_SESSION['technicien_id']
 *
 * AJAX actions (POST ?action=...):
 *   login    — authenticate from JSON body (allowed BEFORE session check)
 *   accept   — assign an open order to this technicien (en_attente → en_traitement)
 *   deliver  — mark an order as delivered (en_traitement → livree)
 *   poll     — return current state: open orders + my active orders + delivered count
 *   history  — return last 30 completed deliveries
 *
 * Traditional POST:
 *   technicien_login field — form-based login fallback when JS is disabled
 *
 * GET:
 *   ?logout — destroy session and redirect to login screen
 */
session_start();
require __DIR__ . '/../db_config.php';

/** jOut — Emit a JSON response and halt. */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
/** jOk — Emit {ok:true, ...extra} and halt. */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
/** jErr — Emit {ok:false, error:"..."} and halt. */
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {    // Login is allowed before session check
    if ($_GET['action'] === 'login') {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $email = trim($input['email'] ?? '');
        $pass  = $input['password'] ?? '';
        if (!$email || !$pass) jErr('Veuillez remplir tous les champs.');
            $stmt  = $pdo->prepare('SELECT id_technicien, mot_de_passe, secteur, nom, prenom FROM technicien WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($pass, $row['mot_de_passe'])) jErr('Email ou mot de passe incorrect.');
        // Clear any stale client session data to avoid role confusion
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_photo'], $_SESSION['cart']);
        $_SESSION['technicien_id']    = $row['id_technicien'];
        $_SESSION['technicien_email'] = $email;
            $_SESSION['technicien_secteur']  = $row['secteur'];
        $_SESSION['technicien_name']  = trim($row['prenom'] . ' ' . $row['nom']);
        jOk();
    }
    // All other actions require a valid technicien session
    if (empty($_SESSION['technicien_id'])) jErr('Non autorisé');
    $technicienId = (int) $_SESSION['technicien_id'];
    $input = json_decode(file_get_contents('php://input'), true);

    // Accept an open order: set status to 'en_traitement' and upsert a livraison row
    if ($_GET['action'] === 'accept') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        // Update commande status to en_traitement
        $pdo->prepare("UPDATE commande SET statut_commande='en_traitement' WHERE id_commande=? AND statut_commande='en_attente'")
            ->execute([$orderId]);
        // Upsert livraison row (may already exist if order was previously reassigned)
            $exists = $pdo->prepare('SELECT id_intervention FROM intervention WHERE id_commande = ?');
        $exists->execute([$orderId]);
        if ($exists->fetch()) {
                $pdo->prepare('UPDATE intervention SET id_technicien=?, statut_intervention=\'en_cours\' WHERE id_commande=?')
                ->execute([$technicienId, $orderId]);
        } else {
                $pdo->prepare('INSERT INTO intervention (id_commande, id_technicien, statut_intervention) VALUES (?,?,\'en_cours\')')
                ->execute([$orderId, $technicienId]);
        }
        jOk();
    }

    // Mark an order as delivered: update both commande and livraison tables
    if ($_GET['action'] === 'deliver') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        $pdo->prepare("UPDATE commande SET statut_commande='terminee' WHERE id_commande=? AND statut_commande='en_traitement'")
            ->execute([$orderId]);
            $pdo->prepare("UPDATE intervention SET statut_intervention='terminee', date_intervention=NOW() WHERE id_commande=? AND id_technicien=?")
            ->execute([$orderId, $technicienId]);
        jOk();
    }

    // Poll current state: returns three datasets in one request to minimize round-trips:
    // - mine: orders currently assigned to this technicien (en_traitement)
    // - open: unassigned en_attente orders available to accept
    // - delivered: total count of completed interventions by this technicien
    if ($_GET['action'] === 'poll') {
        $myStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom, cl.telephone, cl.adresse
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            LEFT JOIN intervention l ON l.id_commande = c.id_commande
            WHERE c.statut_commande = 'en_traitement'
              AND l.id_technicien = ?
            ORDER BY c.date_commande ASC
        ");
        $myStmt->execute([$technicienId]);
        $mine = array_values($myStmt->fetchAll(PDO::FETCH_ASSOC));

        $openStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom, cl.adresse
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            LEFT JOIN intervention l ON l.id_commande = c.id_commande
            WHERE c.statut_commande = 'en_attente'
              AND (l.id_technicien IS NULL OR l.id_commande IS NULL)
            ORDER BY c.date_commande ASC
        ");
        $openStmt->execute();
        $open = array_values($openStmt->fetchAll(PDO::FETCH_ASSOC));

        $dStmt = $pdo->prepare("SELECT COUNT(*) FROM intervention l JOIN commande c ON c.id_commande=l.id_commande WHERE l.id_technicien=? AND c.statut_commande='terminee'");
        $dStmt->execute([$technicienId]);
        jOk(['open' => $open, 'mine' => $mine, 'delivered' => (int)$dStmt->fetchColumn()]);
    }

    // History: last 30 completed interventions for this technicien (for the history tab)
    if ($_GET['action'] === 'history') {
        $hStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom,
                   l.date_intervention AS date_livraison
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            JOIN intervention l ON l.id_commande = c.id_commande
            WHERE l.id_technicien = ? AND c.statut_commande = 'terminee'
            ORDER BY l.date_intervention DESC
            LIMIT 30
        ");
        $hStmt->execute([$technicienId]);
        jOk(['history' => array_values($hStmt->fetchAll(PDO::FETCH_ASSOC))]);
    }

    jErr('Action inconnue');
}

// ── LOGIN (traditional form POST — non-JS fallback) ──────────────────────────────
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['technicien_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $stmt  = $pdo->prepare('SELECT id_technicien, mot_de_passe, secteur, nom, prenom FROM technicien WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row && password_verify($pass, $row['mot_de_passe'])) {
        // Clear any client session data to avoid role confusion
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_photo'], $_SESSION['cart']);
        
        $_SESSION['technicien_id']    = $row['id_technicien'];
        $_SESSION['technicien_email'] = $email;
        $_SESSION['technicien_secteur']  = $row['secteur'];
        $_SESSION['technicien_name']  = trim($row['prenom'] . ' ' . $row['nom']);
        header('Location: index.php');
        exit;
    }
    $loginError = 'Email ou mot de passe incorrect.';
}

// ── LOGOUT ────────────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

// ── GUARD ────────────────────────────────────────────────────────────────────
$isTechnicien = !empty($_SESSION['technicien_id']);
$technicienId = $isTechnicien ? (int)$_SESSION['technicien_id'] : 0;

// \u2500\u2500 DATA: initial page load queries (JS will live-update via poll) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
$myOrders      = [];  // assigned to me + en_traitement
$openOrders    = [];  // en_traitement, not yet assigned or assigned to me
$historyOrders = [];  // livree orders I delivered
$stats = ['delivered'=>0,'in_progress'=>0];

if ($isTechnicien) {
    // Orders in progress assigned to me
    $myOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total, c.statut_commande,
               cl.prenom, cl.nom, cl.telephone, cl.adresse,
                             l.adresse_intervention AS adresse_livraison,
                             l.statut_intervention AS statut_livraison
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        LEFT JOIN intervention l ON l.id_commande = c.id_commande
        WHERE c.statut_commande = 'en_traitement'
          AND l.id_technicien = ?
        ORDER BY c.date_commande ASC
    ");
    $myOrders->execute([$technicienId]);
    $myOrders = $myOrders->fetchAll();

    // Available en_attente orders not yet assigned
    $openOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total,
               cl.prenom, cl.nom, cl.adresse
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        LEFT JOIN intervention l ON l.id_commande = c.id_commande
        WHERE c.statut_commande = 'en_attente'
          AND (l.id_technicien IS NULL OR l.id_commande IS NULL)
        ORDER BY c.date_commande ASC
    ");
    $openOrders->execute();
    $openOrders = $openOrders->fetchAll();

    // Delivery history
    $historyOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total, c.statut_commande,
               cl.prenom, cl.nom,
               l.date_intervention AS date_livraison,
               l.adresse_intervention AS adresse_livraison
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        JOIN intervention l ON l.id_commande = c.id_commande
        WHERE l.id_technicien = ? AND c.statut_commande = 'terminee'
        ORDER BY l.date_intervention DESC
        LIMIT 30
    ");
    $historyOrders->execute([$technicienId]);
    $historyOrders = $historyOrders->fetchAll();

    $stats['in_progress'] = count($myOrders);
    $stats['delivered']   = count($historyOrders);
}

// ── PREPARE FOR HEADER ───────────────────────────────────────────────────────
$sessionUser = $isTechnicien ? ($_SESSION['technicien_name'] ?? $_SESSION['technicien_email']) : null;
$sessionPhoto = null;
$basePath     = '../';
$hideNavExtras = false;
$hideCart      = true;

?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Espace Technicien — Orange Tech</title>
<meta name="description" content="Espace Technicien Orange Tech : consultez et gérez vos interventions en cours, acceptez de nouvelles commandes et suivez votre historique.">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
<link rel="stylesheet" href="../css/livreur.css?v=<?= filemtime(__DIR__.'/../css/livreur.css') ?>">
<link rel="stylesheet" href="../css/dark-theme.css?v=<?= filemtime(__DIR__.'/../css/dark-theme.css') ?>">
<script src="../js/theme.js?v=<?= filemtime(__DIR__.'/../js/theme.js') ?>"></script>
</head>
<body>
<div id="toastContainer" class="toast-container"></div>

<?php if ($isTechnicien): include __DIR__ . '/../includes/header.php'; endif; ?>

<?php if (!$isTechnicien): ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? LOGIN ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->
<main class="login-wrap">
    <div class="login-card">
        <div class="login-brand"><img src="../uploads/logo.png" alt="Orange Tech" style="max-width:160px;max-height:70px;object-fit:contain"></div>
        <div class="login-sub">Espace Technicien</div>
        <h2>Connexion</h2>
        <?php if ($loginError): ?>
            <script>document.addEventListener('DOMContentLoaded',function(){ if(window.showTechnicienToast) showTechnicienToast(<?= json_encode(htmlspecialchars($loginError)) ?>, 'error'); });</script>
        <?php endif; ?>
        <form method="POST" id="technicienLoginForm" novalidate>
            <div class="lf-group">
                <label>Email</label>
                <input type="email" name="email" required autofocus placeholder="tech@orange.ma">
            </div>
            <div class="lf-group">
                <label>Mot de passe</label>
                <input type="password" name="password" required>
            </div>
            <button class="lf-btn" type="submit" name="technicien_login">Se connecter</button>
        </form>
    </div>
</main>

<?php else: ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? DASHBOARD ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->

<!-- ════ DASHBOARD ════ -->
<div class="lv-dash-hero">
    <div class="lv-dash-hero-inner">
        <div class="lv-dash-welcome">
            <h2>Bonjour, <?= htmlspecialchars($isTechnicien ? explode(' ', $_SESSION['technicien_name'])[0] : '') ?> 👋</h2>
            <p>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="10" r="3"/><path d="M12 2a8 8 0 0 0-8 8c0 5.4 8 12 8 12s8-6.6 8-12a8 8 0 0 0-8-8z"/></svg>
                Secteur : <?= htmlspecialchars($_SESSION['technicien_secteur'] ?? 'Non défini') ?>
            </p>
        </div>
        <div class="lv-dash-stats">
            <div class="lv-dash-stat">
                <span class="lv-dash-stat-val" id="dashOpenCount"><?= count($openOrders) ?></span>
                <span class="lv-dash-stat-lbl">Disponibles</span>
            </div>
            <div class="lv-dash-stat">
                <span class="lv-dash-stat-val" id="dashMineCount"><?= count($myOrders) ?></span>
                <span class="lv-dash-stat-lbl">En cours</span>
            </div>
            <div class="lv-dash-stat">
                <span class="lv-dash-stat-val" id="dashDoneCount"><?= $stats['delivered'] ?></span>
                <span class="lv-dash-stat-lbl">Terminées</span>
            </div>
        </div>
    </div>
</div>

<main class="lv-content">
<h1 class="sr-only">Tableau de bord technicien</h1>

<!-- ── TABS ── -->
<div class="lv-tabs">
    <button class="lv-tab active" onclick="switchTab('tab-active',this)">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        Interventions
        <span class="lv-tab-count"><?= count($myOrders) + count($openOrders) ?></span>
    </button>
    <button class="lv-tab" onclick="switchTab('tab-history',this)">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        Historique
        <span class="lv-tab-count"><?= $stats['delivered'] ?></span>
    </button>
</div>


<!-- ── TAB: Active ── -->
<div class="tab-panel active" id="tab-active">

    <?php if (!empty($myOrders)): ?>
    <h2 class="lv-section-title">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
        Mes interventions assignées
    </h2>
    <div class="lv-order-list" style="margin-bottom:1.5rem">
        <?php foreach ($myOrders as $o): ?>
        <div class="lv-ocard mine" id="ocard-<?= $o['id_commande'] ?>">
            <div class="lv-ocard-head">
                <div class="lv-ocard-meta">
                    <div class="lv-ocard-id"><span class="prefix">#</span><?= $o['id_commande'] ?></div>
                    <div class="lv-ocard-time"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                    <div class="lv-ocard-client"><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?>
                        <?php if ($o['telephone']): ?> · <?= htmlspecialchars($o['telephone']) ?><?php endif; ?>
                    </div>
                    <div class="lv-ocard-addr"><?= htmlspecialchars($o['adresse'] ?: '—') ?></div>
                </div>
                <div class="lv-ocard-right">
                    <span class="lv-badge purple">En cours</span>
                    <span class="lv-ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                    <button class="lv-btn lv-btn-deliver" onclick="deliverOrder(<?= $o['id_commande'] ?>, this)">Terminer</button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($openOrders)): ?>
    <h2 class="lv-section-title">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        Demandes d'intervention disponibles
    </h2>
    <div class="lv-order-list">
        <?php foreach ($openOrders as $o): ?>
        <div class="lv-ocard open" id="ocard-<?= $o['id_commande'] ?>">
            <div class="lv-ocard-head">
                <div class="lv-ocard-meta">
                    <div class="lv-ocard-id"><span class="prefix">#</span><?= $o['id_commande'] ?></div>
                    <div class="lv-ocard-time"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                    <div class="lv-ocard-client"><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?></div>
                    <div class="lv-ocard-addr"><?= htmlspecialchars($o['adresse'] ?: '—') ?></div>
                </div>
                <div class="lv-ocard-right">
                    <span class="lv-badge warning">En attente</span>
                    <span class="lv-ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                    <button class="lv-btn lv-btn-accept" onclick="acceptOrder(<?= $o['id_commande'] ?>, this)">Accepter</button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($myOrders) && empty($openOrders)): ?>
    <div class="lv-empty">
        <span class="lv-empty-icon">🛠️</span>
        <p class="lv-empty-msg">Aucune demande d'intervention disponible pour le moment.</p>
    </div>
    <?php endif; ?>

</div><!-- /tab-active -->

<!-- ── TAB: History ── -->
<div class="tab-panel" id="tab-history">
    <?php if (empty($historyOrders)): ?>
    <div class="lv-empty">
        <span class="lv-empty-icon">📋</span>
        <p class="lv-empty-msg">Vous n'avez pas encore terminé d'interventions.</p>
    </div>
    <?php else: ?>
    <h2 class="lv-section-title">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        Historique des interventions
    </h2>
    <div class="lv-order-list">
        <?php foreach ($historyOrders as $o): ?>
        <div class="lv-ocard done">
            <div class="lv-ocard-head">
                <div class="lv-ocard-meta">
                    <div class="lv-ocard-id"><span class="prefix">#</span><?= $o['id_commande'] ?></div>
                    <div class="lv-ocard-time">Demande du <?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                    <div class="lv-ocard-client"><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?></div>
                    <?php if ($o['date_livraison']): ?>
                    <div class="lv-ocard-addr" style="color:var(--success);font-weight:500">Terminée le <?= date('d/m/Y H:i', strtotime($o['date_livraison'])) ?></div>
                    <?php endif; ?>
                </div>
                <div class="lv-ocard-right">
                    <span class="lv-badge green">Terminée</span>
                    <span class="lv-ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div><!-- /tab-history -->

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="../js/livreur.js?v=<?= filemtime(__DIR__.'/../js/livreur.js') ?>"></script>
<?php endif; ?>
</body>
</html>
