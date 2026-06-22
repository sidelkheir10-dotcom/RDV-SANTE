<?php
// Middleware d'authentification par JWT
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';

$current_user = null;

// Vérifier si le token JWT est présent dans les cookies
if (isset($_COOKIE['auth_token'])) {
    $token = $_COOKIE['auth_token'];
    $payload = JWT::validate($token, JWT_SECRET);
    
    if ($payload) {
        $current_user = $payload;
    } else {
        // Supprimer le cookie invalide/expiré
        setcookie('auth_token', '', time() - 3600, '/', '', false, true);
    }
}

// Fonction pour vérifier la connexion
function is_logged_in() {
    global $current_user;
    return $current_user !== null;
}

// Récupérer les infos de l'utilisateur connecté
function get_user() {
    global $current_user;
    return $current_user;
}

// Forcer la connexion
function require_login() {
    if (!is_logged_in()) {
        set_flash_message('danger', 'Veuillez vous connecter pour accéder à cette page.');
        header('Location: login.php');
        exit;
    }
}

// Forcer un ou plusieurs rôles spécifiques
function require_role($allowed_roles) {
    require_login();
    global $current_user;
    
    if (is_string($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }
    
    if (!in_array($current_user['role'], $allowed_roles)) {
        set_flash_message('danger', "Accès refusé. Vous n'avez pas l'autorisation d'accéder à cette page.");
        header('Location: index.php');
        exit;
    }
}
