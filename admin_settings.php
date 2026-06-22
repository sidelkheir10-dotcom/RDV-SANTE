<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('admin');
$user = get_user();

$error = '';
$success = '';

// Traitement de l'exportation RGPD en JSON (avant toute sortie HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gdpr_export'])) {
    $export_user_id = (int)$_POST['export_user_id'];
    
    // Charger l'utilisateur
    $stmtExp = $pdo->prepare("SELECT id, email, first_name, last_name, role, specialty, created_at FROM users WHERE id = ?");
    $stmtExp->execute([$export_user_id]);
    $expUser = $stmtExp->fetch();
    
    if ($expUser) {
        // Charger ses rendez-vous
        $stmtApps = $pdo->prepare("SELECT id, agent_id, date, start_time, end_time, status, priority, notes FROM appointments WHERE client_id = ? OR agent_id = ?");
        $stmtApps->execute([$export_user_id, $export_user_id]);
        $apps = $stmtApps->fetchAll();
        
        // Déchiffrer les notes si l'exporté est client
        foreach ($apps as &$ap) {
            if (!empty($ap['notes'])) {
                $ap['notes_decrypted'] = decrypt_data($ap['notes']);
            }
        }
        unset($ap);
        
        // Charger ses notifications
        $stmtNotifs = $pdo->prepare("SELECT id, message, is_read, created_at FROM notifications WHERE user_id = ?");
        $stmtNotifs->execute([$export_user_id]);
        $notifs = $stmtNotifs->fetchAll();
        
        $exportData = [
            'exported_at' => date('c'),
            'user_profile' => $expUser,
            'appointments' => $apps,
            'notifications' => $notifs
        ];
        
        $filename = "export_rgpd_user_" . $export_user_id . "_" . date('Ymd_His') . ".json";
        
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    } else {
        $error = "Utilisateur pour l'exportation introuvable.";
    }
}

// Traiter l'anonymisation RGPD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gdpr_anonymize'])) {
    $anon_user_id = (int)$_POST['anon_user_id'];
    
    if ($anon_user_id === $user['id']) {
        $error = "Vous ne pouvez pas anonymiser votre propre compte administrateur connecté.";
    } else {
        // Charger l'utilisateur
        $stmtCheck = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmtCheck->execute([$anon_user_id]);
        $uToAnon = $stmtCheck->fetch();
        
        if ($uToAnon) {
            try {
                $pdo->beginTransaction();
                
                // Anonymiser les infos personnelles
                $anon_email = "anon_" . bin2hex(random_bytes(4)) . "@rdv-sante.fr";
                $anon_name = "Utilisateur Anonymisé";
                $dummy_pass = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                
                $stmtAnon = $pdo->prepare("UPDATE users SET email = ?, first_name = 'Anonyme', last_name = 'Anonyme', password_hash = ?, specialty = NULL WHERE id = ?");
                $stmtAnon->execute([$anon_email, $dummy_pass, $anon_user_id]);
                
                // Supprimer les notifications du compte anonymisé
                $stmtDelNotifs = $pdo->prepare("DELETE FROM notifications WHERE user_id = ?");
                $stmtDelNotifs->execute([$anon_user_id]);
                
                // Chiffrer ou vider les notes médicales des RDV liés à cet utilisateur
                // Si c'est un client, on vide les notes chiffrées des RDV passés/futurs pour effacer l'historique de santé
                $stmtDelNotes = $pdo->prepare("UPDATE appointments SET notes = NULL WHERE client_id = ?");
                $stmtDelNotes->execute([$anon_user_id]);
                
                $pdo->commit();
                $success = "Le compte de " . sanitize($uToAnon['first_name'] . ' ' . $uToAnon['last_name']) . " a été anonymisé avec succès (RGPD).";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Erreur lors de l'anonymisation : " . $e->getMessage();
            }
        } else {
            $error = "Utilisateur à anonymiser introuvable.";
        }
    }
}

// Enregistrer les réglages généraux et sécurité
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_general_settings'])) {
    $prioritize_urgent = isset($_POST['prioritize_urgent']) ? '1' : '0';
    $limit_pending_rdv = isset($_POST['limit_pending_rdv']) ? '1' : '0';
    $jwt_lifetime = (int)($_POST['jwt_lifetime'] ?? 7200);
    $min_cancel_delay = (int)($_POST['min_cancel_delay'] ?? 24);
    $password_min_length = (int)($_POST['password_min_length'] ?? 6);
    $password_complexity = isset($_POST['password_complexity']) ? '1' : '0';
    
    if ($jwt_lifetime <= 0 || $min_cancel_delay < 0 || $password_min_length < 4) {
        $error = "Veuillez entrer des valeurs numériques cohérentes (Session > 0s, Délai >= 0h, Mot de passe >= 4 car.).";
    } else {
        update_setting('prioritize_urgent', $prioritize_urgent);
        update_setting('limit_pending_rdv', $limit_pending_rdv);
        update_setting('jwt_lifetime', $jwt_lifetime);
        update_setting('min_cancel_delay', $min_cancel_delay);
        update_setting('password_min_length', $password_min_length);
        update_setting('password_complexity', $password_complexity);
        
        $success = "Les paramètres généraux et de sécurité ont été mis à jour.";
    }
}

// Ajouter ou modifier un service/spécialité
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_service'])) {
    $service_name = sanitize($_POST['service_name'] ?? '');
    $slot_duration = (int)($_POST['slot_duration'] ?? 30);
    
    if (empty($service_name)) {
        $error = "Le nom du service ne peut pas être vide.";
    } elseif ($slot_duration != 15 && $slot_duration != 20 && $slot_duration != 30 && $slot_duration != 45 && $slot_duration != 60) {
        $error = "Durée de créneau invalide.";
    } else {
        save_service_setting($service_name, $slot_duration);
        $success = "Le service '{$service_name}' a été enregistré avec une durée de {$slot_duration} minutes.";
    }
}

// Supprimer un service
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_service'])) {
    $service_name = sanitize($_POST['service_name'] ?? '');
    if (!empty($service_name)) {
        delete_service_setting($service_name);
        $success = "Le service '{$service_name}' a été supprimé des paramètres.";
    }
}

// Charger tous les réglages et services
$settings_list = get_all_settings();
$services_list = get_all_services();

// Récupérer la liste des utilisateurs pour les outils RGPD
$stmtAllUsers = $pdo->query("SELECT id, email, first_name, last_name, role FROM users ORDER BY last_name ASC");
$users_for_rgpd = $stmtAllUsers->fetchAll();

// Onglet actif
$active_tab = sanitize($_GET['tab'] ?? 'general');

require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 2rem;">
    <h1 style="font-size: 1.8rem; font-weight: 700; margin-bottom: 0.25rem;">Paramètres de la Plateforme</h1>
    <p style="color: var(--text-muted);">Configurez les priorités, les créneaux par service, la sécurité et la conformité RGPD.</p>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="alert alert-success"><?php echo $success; ?></div>
<?php endif; ?>

<!-- Menu des onglets -->
<div style="display: flex; gap: 0.5rem; margin-bottom: 2rem; border-bottom: 2px solid var(--border); padding-bottom: 2px;">
    <a href="admin_settings.php?tab=general" class="btn <?php echo $active_tab === 'general' ? 'btn-primary' : 'btn-outline'; ?> btn-sm" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">Général & Priorisation</a>
    <a href="admin_settings.php?tab=services" class="btn <?php echo $active_tab === 'services' ? 'btn-primary' : 'btn-outline'; ?> btn-sm" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">Créneaux par Service</a>
    <a href="admin_settings.php?tab=security" class="btn <?php echo $active_tab === 'security' ? 'btn-primary' : 'btn-outline'; ?> btn-sm" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">Sécurité de l'Authentification</a>
    <a href="admin_settings.php?tab=rgpd" class="btn <?php echo $active_tab === 'rgpd' ? 'btn-primary' : 'btn-outline'; ?> btn-sm" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">RGPD & Protection des données</a>
</div>

<!-- Onglet 1 : Général & Priorisation -->
<?php if ($active_tab === 'general'): ?>
    <div class="card">
        <h2 class="card-title">Règles de Priorisation & Réservation</h2>
        <form action="admin_settings.php?tab=general" method="POST">
            <div class="form-group" style="display: flex; align-items: flex-start; gap: 1rem; margin-bottom: 2rem; background: rgba(0,0,0,0.02); padding: 1rem; border-radius: var(--radius-sm);">
                <input type="checkbox" id="prioritize_urgent" name="prioritize_urgent" style="width: 20px; height: 20px; margin-top: 0.2rem;" <?php echo get_setting('prioritize_urgent', '1') === '1' ? 'checked' : ''; ?>>
                <div>
                    <label for="prioritize_urgent" style="font-weight: 600; cursor: pointer; margin-bottom: 0.15rem;">Prioriser les rendez-vous urgents pour les praticiens</label>
                    <span style="font-size: 0.85rem; color: var(--text-muted); display: block;">Si activé, les rendez-vous marqués comme urgents s'afficheront en premier sur le tableau de bord des agents.</span>
                </div>
            </div>
            
            <div class="form-group" style="display: flex; align-items: flex-start; gap: 1rem; margin-bottom: 2rem; background: rgba(0,0,0,0.02); padding: 1rem; border-radius: var(--radius-sm);">
                <input type="checkbox" id="limit_pending_rdv" name="limit_pending_rdv" style="width: 20px; height: 20px; margin-top: 0.2rem;" <?php echo get_setting('limit_pending_rdv', '0') === '1' ? 'checked' : ''; ?>>
                <div>
                    <label for="limit_pending_rdv" style="font-weight: 600; cursor: pointer; margin-bottom: 0.15rem;">Limiter à un seul rendez-vous en attente par client</label>
                    <span style="font-size: 0.85rem; color: var(--text-muted); display: block;">Empêche un client de prendre un nouveau rendez-vous s'il a déjà une demande en attente (`pending`) de validation par un médecin.</span>
                </div>
            </div>
            
            <!-- Champs cachés pour conserver les autres valeurs lors du submit -->
            <input type="hidden" name="jwt_lifetime" value="<?php echo get_setting('jwt_lifetime', 7200); ?>">
            <input type="hidden" name="min_cancel_delay" value="<?php echo get_setting('min_cancel_delay', 24); ?>">
            <input type="hidden" name="password_min_length" value="<?php echo get_setting('password_min_length', 6); ?>">
            <input type="hidden" name="password_complexity" value="<?php echo get_setting('password_complexity', 0); ?>">
            
            <button type="submit" name="save_general_settings" class="btn btn-primary">Enregistrer les règles</button>
        </form>
    </div>
<?php endif; ?>

<!-- Onglet 2 : Créneaux par Service -->
<?php if ($active_tab === 'services'): ?>
    <div class="grid-2">
        <div class="card">
            <h2 class="card-title">Durées de consultation par service</h2>
            <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 1.5rem;">Définissez la durée par défaut des créneaux horaires générés par service (spécialité). Les praticiens utilisant ces spécialités hériteront par défaut de ces durées.</p>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Service (Spécialité)</th>
                            <th>Durée de créneau</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($services_list)): ?>
                            <tr>
                                <td colspan="3" style="text-align: center; color: var(--text-muted);">Aucun service configuré. Le système utilisera la valeur standard (30 min).</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($services_list as $srv): ?>
                                <tr>
                                    <td style="font-weight: 600;"><?php echo sanitize($srv['service_name']); ?></td>
                                    <td><strong><?php echo $srv['slot_duration']; ?> minutes</strong></td>
                                    <td>
                                        <form action="admin_settings.php?tab=services" method="POST" onsubmit="return confirm('Supprimer le service ?');" style="margin: 0;">
                                            <input type="hidden" name="service_name" value="<?php echo sanitize($srv['service_name']); ?>">
                                            <button type="submit" name="delete_service" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem;">Supprimer</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="card">
            <h2 class="card-title">Ajouter ou modifier un service</h2>
            <form action="admin_settings.php?tab=services" method="POST">
                <div class="form-group">
                    <label for="service_name">Nom du Service (Spécialité exacte)</label>
                    <input type="text" id="service_name" name="service_name" class="form-control" placeholder="Ex: Ophtalmologue, Kinésithérapeute..." required>
                    <small style="color: var(--text-muted);">Doit correspondre à l'orthographe exacte saisie dans la spécialité des agents.</small>
                </div>
                
                <div class="form-group">
                    <label for="slot_duration">Durée standard des consultations</label>
                    <select id="slot_duration" name="slot_duration" class="form-control">
                        <option value="15">15 minutes</option>
                        <option value="20">20 minutes</option>
                        <option value="30" selected>30 minutes</option>
                        <option value="45">45 minutes</option>
                        <option value="60">60 minutes</option>
                    </select>
                </div>
                
                <button type="submit" name="save_service" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Enregistrer le service</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Onglet 3 : Sécurité de l'Authentification -->
<?php if ($active_tab === 'security'): ?>
    <div class="card" style="max-width: 650px; margin: 0 auto;">
        <h2 class="card-title">Paramètres de Sécurité</h2>
        <form action="admin_settings.php?tab=security" method="POST">
            <!-- Conserver les valeurs de l'onglet général -->
            <input type="hidden" name="prioritize_urgent" value="<?php echo get_setting('prioritize_urgent', '1'); ?>">
            <input type="hidden" name="limit_pending_rdv" value="<?php echo get_setting('limit_pending_rdv', '0'); ?>">
            
            <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--primary); margin-bottom: 1rem;">Session & Cookies (JWT)</h3>
            <div class="form-group">
                <label for="jwt_lifetime">Durée de vie du Token JWT de session (en secondes)</label>
                <input type="number" id="jwt_lifetime" name="jwt_lifetime" class="form-control" value="<?php echo get_setting('jwt_lifetime', 7200); ?>" required>
                <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">Par défaut : 7200 (2 heures). Une fois expiré, l'utilisateur sera automatiquement déconnecté.</small>
            </div>
            
            <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--primary); margin-top: 2rem; margin-bottom: 1rem;">Protection des données & Annulations</h3>
            <div class="form-group">
                <label for="min_cancel_delay">Délai minimum requis pour annuler/modifier un rendez-vous (en heures)</label>
                <input type="number" id="min_cancel_delay" name="min_cancel_delay" class="form-control" value="<?php echo get_setting('min_cancel_delay', 24); ?>" required>
                <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">Par défaut : 24 (24 heures). Le client ne pourra plus modifier ni annuler son rendez-vous passé ce délai.</small>
            </div>
            
            <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--primary); margin-top: 2rem; margin-bottom: 1rem;">Règles de complexité des mots de passe</h3>
            <div class="form-group">
                <label for="password_min_length">Longueur minimale du mot de passe</label>
                <input type="number" id="password_min_length" name="password_min_length" class="form-control" value="<?php echo get_setting('password_min_length', 6); ?>" min="4" max="32" required>
            </div>
            
            <div class="form-group" style="display: flex; align-items: flex-start; gap: 1rem; margin-top: 1rem; background: rgba(0,0,0,0.02); padding: 1rem; border-radius: var(--radius-sm);">
                <input type="checkbox" id="password_complexity" name="password_complexity" style="width: 20px; height: 20px; margin-top: 0.2rem;" <?php echo get_setting('password_complexity', '0') === '1' ? 'checked' : ''; ?>>
                <div>
                    <label for="password_complexity" style="font-weight: 600; cursor: pointer; margin-bottom: 0.15rem;">Exiger un mot de passe complexe</label>
                    <span style="font-size: 0.85rem; color: var(--text-muted); display: block;">Si activé, les mots de passe saisis à l'inscription ou lors d'une modification de profil devront obligatoirement contenir au moins une lettre majuscule, une minuscule, un chiffre et un caractère spécial.</span>
                </div>
            </div>
            
            <button type="submit" name="save_general_settings" class="btn btn-primary" style="margin-top: 1.5rem; width: 100%;">Enregistrer les paramètres de sécurité</button>
        </form>
    </div>
<?php endif; ?>

<!-- Onglet 4 : RGPD & Protection des données -->
<?php if ($active_tab === 'rgpd'): ?>
    <div class="grid-2">
        <!-- Exportation des données -->
        <div class="card">
            <h2 class="card-title">Portabilité des Données (Droit d'accès)</h2>
            <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 1.5rem;">Conformément à l'Article 20 du RGPD, les utilisateurs peuvent demander l'exportation de l'intégralité de leurs données personnelles. Sélectionnez un compte pour générer le dump JSON.</p>
            
            <form action="admin_settings.php?tab=rgpd" method="POST">
                <div class="form-group">
                    <label for="export_user_id">Sélectionner l'utilisateur</label>
                    <select id="export_user_id" name="export_user_id" class="form-control" required style="max-height: 200px;">
                        <option value="">Sélectionner...</option>
                        <?php foreach ($users_for_rgpd as $u): ?>
                            <option value="<?php echo $u['id']; ?>">
                                <?php echo sanitize($u['last_name'] . ' ' . $u['first_name']); ?> (<?php echo sanitize($u['email']); ?>) [<?php echo $u['role']; ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" name="gdpr_export" class="btn btn-secondary" style="width: 100%; margin-top: 1rem;">
                    Générer et télécharger l'export JSON
                </button>
            </form>
        </div>
        
        <!-- Anonymisation / Droit à l'oubli -->
        <div class="card">
            <h2 class="card-title">Droit à l'oubli (Anonymisation)</h2>
            <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 1.5rem;">Conformément à l'Article 17 du RGPD, un utilisateur peut exiger la suppression de ses données. Pour préserver les statistiques de la clinique sans données nominatives, cette fonction anonymise définitivement le compte (email et noms aléatoires, notes médicales vidées).</p>
            
            <form action="admin_settings.php?tab=rgpd" method="POST" onsubmit="return confirm('ATTENTION : L\'anonymisation est IRRÉVERSIBLE. Toutes les informations nominatives, notifications et notes de consultation seront supprimées pour cet utilisateur. Continuer ?');">
                <div class="form-group">
                    <label for="anon_user_id">Sélectionner l'utilisateur à effacer</label>
                    <select id="anon_user_id" name="anon_user_id" class="form-control" required>
                        <option value="">Sélectionner...</option>
                        <?php foreach ($users_for_rgpd as $u): ?>
                            <?php if ($u['id'] !== $user['id']): ?>
                                <option value="<?php echo $u['id']; ?>">
                                    <?php echo sanitize($u['last_name'] . ' ' . $u['first_name']); ?> (<?php echo sanitize($u['email']); ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" name="gdpr_anonymize" class="btn btn-danger" style="width: 100%; margin-top: 1rem;">
                    Anonymiser définitivement l'utilisateur
                </button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
