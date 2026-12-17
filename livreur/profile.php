<?php
/**
 * livreur/profile.php — Technicien profile page (Orange Tech)
 *
 * Requires an active technicien session ($_SESSION['technicien_id']).
 * Redirects to livreur/index.php if the session is missing.
 *
 * AJAX actions (GET ?action=...):
 *   update_profile  — update name, email, secteur, phone and optional photo (multipart)
 *   change_password — change password (requires current password verification)
 *
 * Page data:
 *   - Full technicien row from DB
 *   - Delivery statistics (total deliveries + total earnings)
 */
session_start();
require __DIR__ . '/../db_config.php';

/** jOut — Emit a JSON response and halt. */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
/** jOk — Emit {ok:true, ...extra} and halt. */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
/** jErr — Emit {ok:false, error:"..."} and halt. */
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// ── GUARD ────────────────────────────────────────────────────────────────────
if (empty($_SESSION['technicien_id'])) {
    if (!empty($_GET['action'])) jErr('Non connecté');
    header('Location: index.php');
    exit;
}

$technicienId = (int)$_SESSION['technicien_id'];

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────
if (!empty($_GET['action'])) {

    if ($_GET['action'] === 'update_profile') {
        $nom       = trim($_POST['nom']       ?? '');
        $prenom    = trim($_POST['prenom']    ?? '');
        $telephone = trim($_POST['telephone'] ?? '');
        $email     = trim($_POST['email']     ?? '');
        $secteur      = trim($_POST['secteur']      ?? '');
        if (!$nom || !$prenom || !$email) jErr('Nom, prénom et email sont requis.');

        // Fetch current photo path before overwriting (needed for old-file cleanup)
        $row = $pdo->prepare('SELECT photo FROM technicien WHERE id_technicien=?');
        $row->execute([$technicienId]);
        $newPhoto = $row->fetchColumn() ?: null;

        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            // Validate MIME type against whitelist (blocks disguised executables)
            $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
            $mime    = mime_content_type($_FILES['photo']['tmp_name']);
            if (!in_array($mime, $allowed)) jErr('Format de photo invalide.');
            if ($_FILES['photo']['size'] > 2*1024*1024) jErr('Photo trop volumineuse (max 2 Mo).');
            if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) @unlink(__DIR__ . '/../' . $newPhoto);
            $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $filename = 'l_' . uniqid() . '.' . strtolower($ext);
            $dir      = __DIR__ . '/../uploads/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) jErr("Erreur lors de l'upload.");
            $newPhoto = 'uploads/' . $filename;
        }

        // Prevent email collision with another technicien account
        $check = $pdo->prepare('SELECT id_technicien FROM technicien WHERE email=? AND id_technicien!=?');
        $check->execute([$email, $technicienId]);
        if ($check->fetch()) jErr('Cet email est déjà utilisé par un autre technicien.');

        $pdo->prepare('UPDATE technicien SET nom=?,prenom=?,telephone=?,email=?,secteur=?,photo=? WHERE id_technicien=?')
            ->execute([$nom, $prenom, $telephone, $email, $secteur, $newPhoto, $technicienId]);
        $_SESSION['technicien_email'] = $email;
        $_SESSION['technicien_secteur']  = $secteur;
        $_SESSION['technicien_name']  = trim($prenom . ' ' . $nom);
        jOk(['photo'=>$newPhoto, 'name'=>trim($prenom.' '.$nom)]);
    }

    if ($_GET['action'] === 'change_password') {
        $input     = json_decode(file_get_contents('php://input'), true) ?? [];
        $currentPw = $input['current_password'] ?? '';
        $newPw     = $input['new_password']     ?? '';
        $confirmPw = $input['confirm_password'] ?? '';

        // Fetch current hash to verify before allowing the change
        $row = $pdo->prepare('SELECT mot_de_passe FROM technicien WHERE id_technicien=?');
        $row->execute([$technicienId]);
        $hash = $row->fetchColumn();

        if (!password_verify($currentPw, $hash)) jErr('Mot de passe actuel incorrect.');
        if ($newPw !== $confirmPw) jErr('Les mots de passe ne correspondent pas.');
        if (strlen($newPw) < 4) jErr('Le mot de passe doit contenir au moins 4 caractères.');
        $pdo->prepare('UPDATE technicien SET mot_de_passe=? WHERE id_technicien=?')
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $technicienId]);
        jOk();
    }

    jErr('Action inconnue.');
}

// ── FETCH TECHNICIEN DATA ───────────────────────────────────────────────────────
// Redirect if the technicien row doesn't exist (e.g. deleted by admin)
$stmt = $pdo->prepare('SELECT * FROM technicien WHERE id_technicien = ?');
$stmt->execute([$technicienId]);
$technicien = $stmt->fetch();

if (!$technicien) {
    header('Location: index.php');
    exit;
}

// ── FETCH STATISTICS ─────────────────────────────────────────────────────────
// One query: total completed interventions and sum of order totals for earnings display
$stats = $pdo->prepare('
    SELECT 
        COUNT(*) as total_deliveries,
        SUM(c.total) as total_earned
    FROM intervention i
    JOIN commande c ON c.id_commande = i.id_commande
    WHERE i.id_technicien = ? AND i.statut_intervention = "terminee"
');
$stats->execute([$technicienId]);
$stats = $stats->fetch();

// ── PREPARE VARIABLES FOR HEADER INCLUDE ────────────────────────────────────
// header.php reads these to render the nav avatar and detect the technicien role
$sessionUser  = $_SESSION['technicien_name'] ?? $technicien['email'];
$sessionPhoto = null;
$basePath     = '../';
$hideNavExtras = false;
$hideCart      = true;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil Technicien — Orange Tech</title>
    <meta name="description" content="Gérez votre profil Technicien Orange Tech : modifiez vos informations personnelles, votre secteur d'intervention et votre mot de passe.">
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
    <link rel="stylesheet" href="../css/profile.css?v=<?= filemtime(__DIR__.'/../css/profile.css') ?>">
    <link rel="stylesheet" href="../css/dark-theme.css?v=<?= filemtime(__DIR__.'/../css/dark-theme.css') ?>">
    <script src="../js/theme.js?v=<?= filemtime(__DIR__.'/../js/theme.js') ?>"></script>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div id="technicienToastContainer" style="position:fixed;bottom:2rem;right:2rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem;pointer-events:none"></div>

<main class="profile-container">
    <h1 class="sr-only">Mon profil Technicien</h1>

    <!-- ── PROFILE HERO BANNER ── -->
    <div class="lv-hero">
        <div class="lv-hero-avatar">
            <?php if ($technicien['photo']): ?>
                <img id="formAvatarImg" src="../<?= htmlspecialchars($technicien['photo']) ?>" alt="Photo de <?= htmlspecialchars($technicien['nom']) ?>">
            <?php else: ?>
                <div class="lv-hero-avatar-placeholder">👷</div>
            <?php endif; ?>
        </div>
        <div class="lv-hero-info">
            <span class="lv-hero-name"><?= htmlspecialchars($technicien['prenom'] . ' ' . $technicien['nom']) ?></span>
            <p class="lv-hero-role">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="10" r="3"/><path d="M12 2a8 8 0 0 0-8 8c0 5.4 8 12 8 12s8-6.6 8-12a8 8 0 0 0-8-8z"/></svg>
                Technicien &mdash; <?= htmlspecialchars($technicien['secteur'] ?? 'Non défini') ?>
            </p>
        </div>
        <div class="lv-hero-stats">
            <div class="lv-hero-stat">
                <span class="lv-hero-stat-val"><?= (int)($stats['total_deliveries'] ?? 0) ?></span>
                <span class="lv-hero-stat-lbl">Livraisons</span>
            </div>
            <div class="lv-hero-stat">
                <span class="lv-hero-stat-val"><?= number_format((float)($stats['total_earned'] ?? 0), 2) ?> DH</span>
                <span class="lv-hero-stat-lbl">Gains totaux</span>
            </div>
        </div>
    </div>

    <div class="profile-content">
        <!-- Profile Information -->
        <div class="profile-card">
            <h2>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                Informations personnelles
            </h2>
            <form method="POST" class="profile-form" enctype="multipart/form-data" id="technicienProfileForm" novalidate>
                <!-- Avatar -->
                <div class="form-avatar-row">
                    <div class="form-avatar-preview" id="formAvatarPreview" title="Choisir une photo">
                        <?php if ($technicien['photo']): ?>
                            <img id="formAvatarImg" src="../<?= htmlspecialchars($technicien['photo']) ?>" style="display:block" alt="avatar">
                        <?php else: ?>
                            <img id="formAvatarImg" src="../uploads/default-avatar.png" style="display:block" alt="avatar">
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="form-avatar-hint">Photo de profil</div>
                        <div class="form-avatar-change" onclick="document.getElementById('profilePhotoInput').click()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                            Changer la photo
                        </div>
                        <input type="file" name="photo" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="nom">Nom *</label>
                        <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($technicien['nom']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="prenom">Prénom *</label>
                        <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($technicien['prenom']) ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="text" id="email" name="email" value="<?= htmlspecialchars($technicien['email']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="telephone">Téléphone</label>
                        <input type="tel" id="telephone" name="telephone" value="<?= htmlspecialchars($technicien['telephone'] ?? '') ?>" placeholder="+212 6XX-XXXXXX">
                    </div>
                </div>

                <div class="form-group">
                    <label for="secteur">Secteur d'intervention</label>
                    <input type="text" id="secteur" name="secteur" value="<?= htmlspecialchars($technicien['secteur'] ?? '') ?>" placeholder="Ex: Centre-ville, Hay Qods, etc.">
                </div>

                <button type="submit" class="btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    Enregistrer les modifications
                </button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="profile-card">
            <h2>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Modifier le mot de passe
            </h2>
            <form method="POST" class="profile-form" id="technicienPwForm" novalidate>
                <div class="form-group">
                    <label for="current_password">Mot de passe actuel *</label>
                    <input type="password" id="current_password" name="current_password">
                </div>
                <div class="form-group">
                    <label for="new_password">Nouveau mot de passe *</label>
                    <input type="password" id="new_password" name="new_password">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirmer le mot de passe *</label>
                    <input type="password" id="confirm_password" name="confirm_password">
                </div>
                <button type="submit" class="btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Changer le mot de passe
                </button>
            </form>
        </div>

        <!-- Actions -->
        <div class="profile-actions">
            <a href="index.php" class="btn-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                Tableau de bord
            </a>
            <a href="index.php?logout=1" class="btn-danger">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Déconnexion
            </a>
        </div>
    </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// ── Toast helper ────────────────────────────────────────────────────────────
function technicienToast(msg, type = 'success') {
    const c = document.getElementById('technicienToastContainer');
    const t = document.createElement('div');
    t.style.cssText = 'background:' + (type === 'success' ? '#10b981' : '#ef4444') + ';color:#fff;padding:.75rem 1.2rem;border-radius:10px;font-weight:700;font-size:.88rem;box-shadow:0 4px 18px rgba(0,0,0,.2);pointer-events:auto';
    t.textContent = msg;
    c.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 8000);
}

// ── Field validation helpers ─────────────────────────────────────────────────
function fieldErr(input, msg) {
    input.classList.add('field-invalid');
    let span = input.parentNode.querySelector('.field-error-msg');
    if (!span) { span = document.createElement('span'); span.className = 'field-error-msg'; input.after(span); }
    span.textContent = msg;
    span.classList.add('show');
}
function clearFieldErrs(form) {
    form.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
    form.querySelectorAll('.field-error-msg').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
}
function isValidEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }
function isValidPhone(v) { return v === '' || /^\+?[\d\s\-]{8,15}$/.test(v); }

// ── Profile photo preview ────────────────────────────────────────────────────
const photoInput = document.getElementById('profilePhotoInput');
if (photoInput) {
    photoInput.addEventListener('change', function() {
        if (!this.files || !this.files[0]) return;
        const file = this.files[0];
        if (!file.type.startsWith('image/')) { technicienToast('Format de photo invalide (jpg/png/webp/gif)', 'error'); this.value = ''; return; }
        if (file.size > 2 * 1024 * 1024) { technicienToast('Photo trop volumineuse (max 2 Mo)', 'error'); this.value = ''; return; }
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('formAvatarImg');
            img.src = e.target.result;
            img.style.display = 'block';
            const placeholder = document.querySelector('#formAvatarPreview span');
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(file);
    });
}

// ── AJAX: profile update ─────────────────────────────────────────────────────
const technicienProfileForm = document.getElementById('technicienProfileForm');
if (technicienProfileForm) {
    technicienProfileForm.addEventListener('submit', async e => {
        e.preventDefault();
        clearFieldErrs(technicienProfileForm);

        const nom       = document.getElementById('nom').value.trim();
        const prenom    = document.getElementById('prenom').value.trim();
        const email     = document.getElementById('email').value.trim();
        const telephone = document.getElementById('telephone').value.trim();

        let valid = true;
        if (!nom) {
            fieldErr(document.getElementById('nom'), 'Le nom est obligatoire.'); valid = false;
        } else if (nom.length < 2) {
            fieldErr(document.getElementById('nom'), 'Le nom doit contenir au moins 2 caractères.'); valid = false;
        }
        if (!prenom) {
            fieldErr(document.getElementById('prenom'), 'Le prénom est obligatoire.'); valid = false;
        } else if (prenom.length < 2) {
            fieldErr(document.getElementById('prenom'), 'Le prénom doit contenir au moins 2 caractères.'); valid = false;
        }
        if (!email) {
            fieldErr(document.getElementById('email'), "L'email est obligatoire."); valid = false;
        } else if (!isValidEmail(email)) {
            fieldErr(document.getElementById('email'), "L'adresse email n'est pas valide."); valid = false;
        }
        if (telephone && !isValidPhone(telephone)) {
            fieldErr(document.getElementById('telephone'), 'Le numéro de téléphone n\'est pas valide.'); valid = false;
        }
        if (!valid) return;

        const btn = technicienProfileForm.querySelector('button[type="submit"]');
        const orig = btn.textContent;
        btn.disabled = true; btn.textContent = '⏳ Enregistrement...';
        try {
            const fd = new FormData(technicienProfileForm);
            const r  = await fetch('profile.php?action=update_profile', { method: 'POST', body: fd });
            const d  = await r.json();
            if (d.ok) {
                technicienToast('✅ Profil mis à jour avec succès!');
                if (d.photo) {
                    const imgs = document.querySelectorAll('#formAvatarImg, .profile-avatar');
                    imgs.forEach(img => { img.src = '../' + d.photo + '?' + Date.now(); img.style.display = 'block'; });
                    const ph = document.querySelector('#formAvatarPreview span');
                    if (ph) ph.style.display = 'none';
                }
            } else {
                technicienToast('❌ ' + (d.error || 'Erreur'), 'error');
            }
        } catch { technicienToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false; btn.textContent = orig;
    });
}

// ── AJAX: password change ────────────────────────────────────────────────────
const technicienPwForm = document.getElementById('technicienPwForm');
if (technicienPwForm) {
    technicienPwForm.addEventListener('submit', async e => {
        e.preventDefault();
        clearFieldErrs(technicienPwForm);

        const currentPw = document.getElementById('current_password').value;
        const newPw     = document.getElementById('new_password').value;
        const confirmPw = document.getElementById('confirm_password').value;

        let valid = true;
        if (!currentPw) {
            fieldErr(document.getElementById('current_password'), 'Le mot de passe actuel est obligatoire.'); valid = false;
        }
        if (!newPw) {
            fieldErr(document.getElementById('new_password'), 'Le nouveau mot de passe est obligatoire.'); valid = false;
        } else if (newPw.length < 4) {
            fieldErr(document.getElementById('new_password'), 'Le mot de passe doit contenir au moins 4 caractères.'); valid = false;
        }
        if (!confirmPw) {
            fieldErr(document.getElementById('confirm_password'), 'Veuillez confirmer le mot de passe.'); valid = false;
        } else if (newPw && newPw !== confirmPw) {
            fieldErr(document.getElementById('confirm_password'), 'Les mots de passe ne correspondent pas.'); valid = false;
        }
        if (!valid) return;

        const btn = technicienPwForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        try {
            const r = await fetch('profile.php?action=change_password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({current_password: currentPw, new_password: newPw, confirm_password: confirmPw})
            });
            const d = await r.json();
            if (d.ok) { technicienToast('✅ Mot de passe modifié avec succès!'); technicienPwForm.reset(); }
            else { technicienToast('❌ ' + d.error, 'error'); }
        } catch { technicienToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false;
    });

    // Live confirm match
    document.getElementById('confirm_password').addEventListener('input', function() {
        const newPw = document.getElementById('new_password').value;
        if (this.value && newPw !== this.value) {
            fieldErr(this, 'Les mots de passe ne correspondent pas.');
        } else {
            this.classList.remove('field-invalid');
            const span = this.parentNode.querySelector('.field-error-msg');
            if (span) { span.textContent = ''; span.classList.remove('show'); }
        }
    });
}
</script>

</body>
</html>
