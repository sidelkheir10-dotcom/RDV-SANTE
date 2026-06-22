<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

// Supprimer le cookie de session JWT
setcookie('auth_token', '', time() - 3600, '/', '', false, true);

set_flash_message('success', 'Vous avez été déconnecté avec succès.');
header('Location: login.php');
exit;
