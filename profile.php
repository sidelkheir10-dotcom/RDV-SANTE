<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/jwt.php';

require_login();
$user = get_user();

$error = '';
$success = '';

// Récupérer les données fraîches de la base
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$userData = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = sanitize($_POST['first_name'] ?? '');
    $last_name = sanitize($_POST['last_name'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $specialty = sanitize($_POST['specialty'] ?? '');
    
    if (empty($first_name) || empty($last_name)) {
        $error = "Veuillez remplir votre prénom et votre nom.";
    } else {
        try {
            // Mettre à jour les infos de base
            if ($user['role'] === 'agent') {
                $stmtUpdate = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, specialty = ? WHERE id = ?");
                $stmtUpdate->execute([$first_name, $last_name, $specialty, $user['id']]);
            } else {
                $stmtUpdate = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?");
                $stmtUpdate->execute([$first_name, $last_name, $user['id']]);
            }
            
            // Si le mot de passe est saisi, le mettre à jour
            if (!empty($password)) {
                $min_len = (int)get_setting('password_min_length', 6);
                $complexity_required = get_setting('password_complexity', '0') === '1';
                
                if (strlen($password) < $min_len) {
                    throw new Exception("Le nouveau mot de passe doit faire au moins {$min_len} caractères.");
                }
                if ($complexity_required && (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password))) {
                    throw new Exception("Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un caractère spécial.");
                }
                if ($password !== $password_confirm) {
                    throw new Exception("Les mots de passe ne correspondent pas.");
                }
                
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtPass = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $stmtPass->execute([$password_hash, $user['id']]);
            }
            
            // Re-générer le JWT avec les nouvelles données
            $payload = [
                'id' => $user['id'],
                'email' => $userData['email'],
                'first_name' => $first_name,
                'last_name' => $last_name,
                'role' => $user['role']
            ];
            $jwt_lifetime = (int)get_setting('jwt_lifetime', 7200);
            $token = JWT::generate($payload, JWT_SECRET, $jwt_lifetime);
            setcookie('auth_token', $token, time() + $jwt_lifetime, '/', '', false, true);
            
            $success = "Profil mis à jour avec succès.";
            
            // Rafraîchir les infos de la page
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$user['id']]);
            $userData = $stmt->fetch();
            $user = $payload; // pour l'affichage immédiat
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 600px; margin: 0 auto;">
    <div class="card">
        <h2 class="card-title">Gérer mon profil</h2>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <form action="profile.php" method="POST">
            <div class="form-group">
                <label>Adresse email (non modifiable)</label>
                <input type="text" class="form-control" value="<?php echo sanitize($userData['email']); ?>" disabled style="background-color: #f1f5f9; color: var(--text-muted);">
            </div>
            
            <div class="grid-2" style="gap: 1rem; margin-bottom: 0;">
                <div class="form-group">
                    <label for="first_name">Prénom</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required value="<?php echo sanitize($userData['first_name']); ?>">
                </div>
                
                <div class="form-group">
                    <label for="last_name">Nom</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required value="<?php echo sanitize($userData['last_name']); ?>">
                </div>
            </div>
            
            <?php if ($user['role'] === 'agent'): ?>
                <div class="form-group">
                    <label for="specialty">Spécialité</label>
                    <input type="text" id="specialty" name="specialty" class="form-control" value="<?php echo sanitize($userData['specialty'] ?? ''); ?>">
                </div>
            <?php endif; ?>
            
            <h3 style="margin: 2rem 0 1rem 0; font-size: 1.1rem; border-bottom: 1px solid var(--border); padding-bottom: 0.5rem; color: var(--text-muted);">Modifier mon mot de passe (laisser vide pour ne pas changer)</h3>
            
            <div class="form-group">
                <label for="password">Nouveau mot de passe</label>
                <input type="password" id="password" name="password" class="form-control" placeholder="Au moins 6 caractères">
            </div>
            
            <div class="form-group">
                <label for="password_confirm">Confirmer le nouveau mot de passe</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control">
            </div>
            
            <button type="submit" class="btn btn-primary" style="margin-top: 1rem; width: 100%;">Enregistrer les modifications</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
