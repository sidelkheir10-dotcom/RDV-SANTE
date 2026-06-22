<?php
// Connexion à la base de données
require_once __DIR__ . '/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die("Erreur de connexion à la base de données: " . $e->getMessage());
}

// Ajouter une notification dans la base de données
function add_notification($user_id, $message) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO `notifications` (user_id, message) VALUES (?, ?)");
        $stmt->execute([$user_id, $message]);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// Récupérer un réglage général (avec cache statique)
function get_setting($key, $default = '', $clear_cache = false) {
    global $pdo;
    static $settings = null;
    
    if ($clear_cache) {
        $settings = null;
        return;
    }
    
    if ($settings === null) {
        $settings = [];
        try {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM `settings`");
            while ($row = $stmt->fetch()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (PDOException $e) {
            // Table non créée ou autre erreur
        }
    }
    
    return isset($settings[$key]) ? $settings[$key] : $default;
}

// Mettre à jour un réglage général
function update_setting($key, $value) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO `settings` (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $res = $stmt->execute([$key, $value, $value]);
        if ($res) {
            get_setting('', '', true); // Invalider le cache statique
        }
        return $res;
    } catch (PDOException $e) {
        return false;
    }
}

// Récupérer tous les réglages
function get_all_settings() {
    global $pdo;
    try {
        return $pdo->query("SELECT * FROM `settings` ORDER BY setting_key ASC")->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Récupérer tous les services/spécialités et leurs durées
function get_all_services() {
    global $pdo;
    try {
        return $pdo->query("SELECT * FROM `service_settings` ORDER BY service_name ASC")->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Récupérer la durée de créneau par service/spécialité
function get_service_duration($service_name, $default = 30) {
    global $pdo;
    if (empty($service_name)) {
        return $default;
    }
    try {
        $stmt = $pdo->prepare("SELECT slot_duration FROM `service_settings` WHERE service_name = ?");
        $stmt->execute([$service_name]);
        $duration = $stmt->fetchColumn();
        return $duration !== false ? (int)$duration : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

// Mettre à jour ou insérer la durée de créneau d'un service
function save_service_setting($service_name, $duration) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO `service_settings` (service_name, slot_duration) VALUES (?, ?) ON DUPLICATE KEY UPDATE slot_duration = ?");
        return $stmt->execute([$service_name, $duration, $duration]);
    } catch (PDOException $e) {
        return false;
    }
}

// Supprimer un service
function delete_service_setting($service_name) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("DELETE FROM `service_settings` WHERE service_name = ?");
        return $stmt->execute([$service_name]);
    } catch (PDOException $e) {
        return false;
    }
}

