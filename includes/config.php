<?php
// Configuration globale et paramètres de sécurité
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Paramètres de la base de données
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'rdv_sante');
define('DB_USER', 'root');
define('DB_PASS', '');

// Fuseau horaire
date_default_timezone_set('Europe/Paris');

// Clés secrètes de sécurité (générées de façon statique pour cette instance)
define('JWT_SECRET', 'rdv_sante_secret_jwt_key_2026_very_long_string_for_hs256');
define('ENCRYPTION_KEY', 'rdv_sante_aes_key_32_bytes_long_string!!!'); // 32 caractères pour AES-256

// Helper de nettoyage d'entrées
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Chiffrement réversible (AES-256-CBC) pour les notes médicales
function encrypt_data($data) {
    if (empty($data)) return '';
    $cipher = "AES-256-CBC";
    $iv_length = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($iv_length);
    $encrypted = openssl_encrypt($data, $cipher, ENCRYPTION_KEY, 0, $iv);
    // Retourne l'IV combiné avec le texte chiffré en base64
    return base64_encode($iv . $encrypted);
}

// Déchiffrement
function decrypt_data($data) {
    if (empty($data)) return '';
    $cipher = "AES-256-CBC";
    $data = base64_decode($data);
    $iv_length = openssl_cipher_iv_length($cipher);
    $iv = substr($data, 0, $iv_length);
    $encrypted = substr($data, $iv_length);
    return openssl_decrypt($encrypted, $cipher, ENCRYPTION_KEY, 0, $iv);
}

// Fonction de notification flash
function set_flash_message($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function display_flash_messages() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo "<div class='alert alert-{$flash['type']}'>{$flash['message']}</div>";
    }
}
