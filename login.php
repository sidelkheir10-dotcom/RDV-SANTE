<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/jwt.php';

// Rediriger si déjà connecté
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = "Veuillez remplir tous les champs.";
    } else {
        // Rechercher l'utilisateur
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Créer le payload JWT (sans inclure de données ultra-sensibles comme le mot de passe)
            $payload = [
                'id' => $user['id'],
                'email' => $user['email'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'role' => $user['role']
            ];
            
            // Générer le token JWT (valide selon réglage)
            $jwt_lifetime = (int)get_setting('jwt_lifetime', 7200);
            $token = JWT::generate($payload, JWT_SECRET, $jwt_lifetime);
            
            // Stocker le token dans un cookie sécurisé (HttpOnly)
            setcookie('auth_token', $token, time() + $jwt_lifetime, '/', '', false, true);
            
            set_flash_message('success', 'Ravi de vous revoir, ' . $user['first_name'] . ' !');
            
            // Rediriger
            header('Location: index.php');
            exit;
        } else {
            $error = "Identifiants incorrects.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — RDV Santé</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body style="min-height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #4f46e5 0%, #0d9488 100%);">
    
    <div style="width: 100%; max-width: 420px; padding: 1rem;">
        <div class="card" style="background: rgba(255, 255, 255, 0.9);">
            <div style="text-align: center; margin-bottom: 2rem;">
                <a href="index.php" class="nav-brand" style="justify-content: center; font-size: 1.8rem; margin-bottom: 0.5rem;">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--primary);"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                    <span>RDV Santé</span>
                </a>
                <p style="color: var(--text-muted); font-size: 0.95rem;">Accédez à votre espace de prise de rendez-vous</p>
            </div>
            
            <?php display_flash_messages(); ?>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form action="login.php" method="POST">
                <div class="form-group">
                    <label for="email">Adresse email</label>
                    <input type="email" id="email" name="email" class="form-control" required value="<?php echo isset($_POST['email']) ? sanitize($_POST['email']) : ''; ?>">
                </div>
                
                <div class="form-group" style="margin-bottom: 2rem;">
                    <label for="password">Mot de passe</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.85rem;">Se connecter</button>
            </form>
            
            <div style="text-align: center; margin-top: 1.5rem; font-size: 0.9rem; color: var(--text-muted);">
                Nouveau sur la plateforme ? <a href="register.php" style="color: var(--primary); font-weight: 600; text-decoration: none;">Créez un compte</a>
            </div>
        </div>
        
        <div style="background: rgba(255, 255, 255, 0.25); margin-top: 1rem; border-radius: var(--radius-sm); padding: 1rem; font-size: 0.82rem; color: white;">
            <strong>Comptes de test rapides :</strong><br>
            • Client : <code>client1@rdv.fr</code> / <code>client123</code><br>
            • Agent (Généraliste) : <code>agent1@rdv.fr</code> / <code>agent123</code><br>
            • Admin : <code>admin@rdv.fr</code> / <code>admin123</code><br>
                        DEVELOPPER PAR SIDI EL KHEIR 
        </div>
    </div>

</body>
</html>
