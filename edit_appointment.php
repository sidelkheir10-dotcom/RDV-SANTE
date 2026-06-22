<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('client');
$user = get_user();

$appointment_id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;

if ($appointment_id <= 0) {
    set_flash_message('danger', "Rendez-vous non spécifié.");
    header('Location: history.php');
    exit;
}

// Charger le rendez-vous pour vérification
$stmtApp = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND client_id = ?");
$stmtApp->execute([$appointment_id, $user['id']]);
$app = $stmtApp->fetch();

if (!$app) {
    set_flash_message('danger', "Rendez-vous introuvable ou vous n'avez pas l'autorisation de le modifier.");
    header('Location: history.php');
    exit;
}

// Vérifier si le rendez-vous est dans le futur et si le délai de prévenance est respecté
$app_datetime = strtotime($app['date'] . ' ' . $app['start_time']);
$now = time();
$diff_hours = ($app_datetime - $now) / 3600;
$min_delay = (int)get_setting('min_cancel_delay', 24);

if ($app_datetime <= $now) {
    set_flash_message('danger', "Impossible de modifier un rendez-vous passé.");
    header('Location: history.php');
    exit;
}

if ($diff_hours < $min_delay) {
    set_flash_message('danger', "Modification impossible : vous devez modifier au moins {$min_delay} heures à l'avance.");
    header('Location: history.php');
    exit;
}

if (in_array($app['status'], ['cancelled', 'rejected'])) {
    set_flash_message('danger', "Impossible de modifier un rendez-vous annulé ou refusé.");
    header('Location: history.php');
    exit;
}

// Récupérer la liste des agents
$stmtAgents = $pdo->query("SELECT id, first_name, last_name, specialty FROM users WHERE role = 'agent' ORDER BY last_name ASC");
$agents = $stmtAgents->fetchAll();

// Agent et date sélectionnés (par défaut les valeurs actuelles du rendez-vous)
$selected_agent_id = isset($_GET['agent_id']) ? (int)$_GET['agent_id'] : (int)$app['agent_id'];
$selected_date = isset($_GET['date']) ? sanitize($_GET['date']) : $app['date'];

$available_slots = [];
$suggestions = [];
$error = '';
$success = '';

// Générer les créneaux pour l'agent et la date choisis
if ($selected_agent_id > 0 && !empty($selected_date)) {
    $day_of_week = date('N', strtotime($selected_date));
    
    // Récupérer les horaires de l'agent pour ce jour
    $stmtSched = $pdo->prepare("SELECT * FROM availabilities WHERE agent_id = ? AND day_of_week = ?");
    $stmtSched->execute([$selected_agent_id, $day_of_week]);
    $scheds = $stmtSched->fetchAll();
    
    // Récupérer les rendez-vous existants (exclure le rendez-vous en cours de modification)
    $stmtApps = $pdo->prepare("
        SELECT start_time, end_time FROM appointments 
        WHERE agent_id = ? AND date = ? AND status IN ('pending', 'confirmed') AND id != ?
    ");
    $stmtApps->execute([$selected_agent_id, $selected_date, $appointment_id]);
    $booked_apps = $stmtApps->fetchAll();
    
    $booked_times = [];
    foreach ($booked_apps as $ba) {
        $booked_times[] = substr($ba['start_time'], 0, 5);
    }
    
    if (!empty($scheds)) {
        foreach ($scheds as $sc) {
            $start = strtotime($sc['start_time']);
            $end = strtotime($sc['end_time']);
            $duration = $sc['slot_duration'] * 60;
            
            for ($t = $start; $t < $end; $t += $duration) {
                $slot_start_time = date('H:i', $t);
                $slot_end_time = date('H:i', $t + $duration);
                
                $is_past = false;
                if ($selected_date === date('Y-m-d')) {
                    $is_past = $t < strtotime(date('H:i'));
                }
                
                $is_booked = in_array($slot_start_time, $booked_times);
                
                $available_slots[] = [
                    'start' => $slot_start_time,
                    'end' => $slot_end_time,
                    'available' => !$is_booked && !$is_past
                ];
            }
        }
    }
    
    // Suggestions de jours alternatifs si complet
    if (empty($available_slots) || count(array_filter($available_slots, fn($s) => $s['available'])) === 0) {
        for ($i = 1; $i <= 7; $i++) {
            $check_date = date('Y-m-d', strtotime("$selected_date + $i days"));
            $check_day = date('N', strtotime($check_date));
            
            $stmtC = $pdo->prepare("SELECT * FROM availabilities WHERE agent_id = ? AND day_of_week = ?");
            $stmtC->execute([$selected_agent_id, $check_day]);
            if ($stmtC->fetchColumn() > 0) {
                $stmtA = $pdo->prepare("
                    SELECT start_time FROM appointments 
                    WHERE agent_id = ? AND date = ? AND status IN ('pending', 'confirmed') AND id != ?
                ");
                $stmtA->execute([$selected_agent_id, $check_date, $appointment_id]);
                $check_booked = $stmtA->fetchAll(PDO::FETCH_COLUMN);
                
                $stmtC->execute([$selected_agent_id, $check_day]);
                $avail = $stmtC->fetchAll();
                $has_free = false;
                
                foreach ($avail as $av) {
                    $st = strtotime($av['start_time']);
                    $en = strtotime($av['end_time']);
                    $dur = $av['slot_duration'] * 60;
                    for ($t = $st; $t < $en; $t += $dur) {
                        $s_time = date('H:i', $t);
                        if (!in_array($s_time, $check_booked)) {
                            $has_free = true;
                            break 2;
                        }
                    }
                }
                
                if ($has_free) {
                    $suggestions[] = [
                        'date' => $check_date,
                        'label' => date('d/m/Y', strtotime($check_date))
                    ];
                }
            }
            if (count($suggestions) >= 3) break;
        }
    }
}

// Soumission du formulaire de modification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_appointment'])) {
    $agent_id = (int)($_POST['agent_id'] ?? 0);
    $date = sanitize($_POST['date'] ?? '');
    $time_start = sanitize($_POST['time_start'] ?? '');
    $priority = sanitize($_POST['priority'] ?? 'normal');
    $notes = sanitize($_POST['notes'] ?? '');
    
    if ($agent_id <= 0 || empty($date) || empty($time_start)) {
        $error = "Veuillez remplir toutes les informations requises.";
    } else {
        // Déterminer l'heure de fin
        $day_of_week = date('N', strtotime($date));
        $stmtSched = $pdo->prepare("SELECT slot_duration FROM availabilities WHERE agent_id = ? AND day_of_week = ? LIMIT 1");
        $stmtSched->execute([$agent_id, $day_of_week]);
        $duration = (int)$stmtSched->fetchColumn();
        
        if ($duration <= 0) {
            $duration = 30;
        }
        
        $time_end = date('H:i:s', strtotime("$time_start + $duration minutes"));
        $time_start_db = date('H:i:s', strtotime($time_start));
        
        // Double-check de conflit de créneau (exclure le rendez-vous actuel)
        $stmtCheck = $pdo->prepare("
            SELECT COUNT(*) FROM appointments 
            WHERE agent_id = ? AND date = ? AND start_time = ? AND status IN ('pending', 'confirmed') AND id != ?
        ");
        $stmtCheck->execute([$agent_id, $date, $time_start_db, $appointment_id]);
        
        if ($stmtCheck->fetchColumn() > 0) {
            $error = "Désolé, ce créneau est déjà réservé par un autre utilisateur.";
        } else {
            try {
                // Chiffrer les notes médicales sensibles en AES-256
                $encrypted_notes = encrypt_data($notes);
                
                // Mettre à jour le rendez-vous
                $stmtUpdate = $pdo->prepare("
                    UPDATE appointments 
                    SET agent_id = ?, date = ?, start_time = ?, end_time = ?, priority = ?, notes = ?, status = 'pending'
                    WHERE id = ? AND client_id = ?
                ");
                $stmtUpdate->execute([$agent_id, $date, $time_start_db, $time_end, $priority, $encrypted_notes, $appointment_id, $user['id']]);
                
                // Notifier l'agent
                $clientName = $user['first_name'] . ' ' . $user['last_name'];
                $old_date_formatted = date('d/m/Y', strtotime($app['date']));
                $old_time_formatted = date('H\hi', strtotime($app['start_time']));
                $new_date_formatted = date('d/m/Y', strtotime($date));
                $new_time_formatted = date('H\hi', strtotime($time_start));
                
                // Si l'agent a changé, on doit aussi notifier l'ancien agent que le RDV a été déplacé/annulé
                if ($agent_id !== (int)$app['agent_id']) {
                    $notifOldAgent = "Le rendez-vous de {$clientName} du {$old_date_formatted} à {$old_time_formatted} a été déplacé chez un autre praticien.";
                    add_notification($app['agent_id'], $notifOldAgent);
                    
                    $notifNewAgent = "Nouveau rendez-vous (déplacé) demandé par {$clientName} le {$new_date_formatted} à {$new_time_formatted} (Priorité : {$priority}).";
                    add_notification($agent_id, $notifNewAgent);
                } else {
                    $notifAgent = "Le rendez-vous du {$old_date_formatted} à {$old_time_formatted} avec {$clientName} a été MODIFIÉ pour le {$new_date_formatted} à {$new_time_formatted} (Priorité : {$priority}).";
                    add_notification($agent_id, $notifAgent);
                }
                
                set_flash_message('success', 'Votre rendez-vous a bien été modifié et est en attente de validation par le praticien.');
                header('Location: history.php');
                exit;
            } catch (PDOException $e) {
                $error = "Erreur lors de la modification : " . $e->getMessage();
            }
        }
    }
}

// Déchiffrer les notes actuelles pour le pré-remplissage du formulaire
$current_notes = decrypt_data($app['notes'] ?? '');

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 800px; margin: 0 auto;">
    <div style="margin-bottom: 1.5rem;">
        <a href="history.php" style="text-decoration: none; color: var(--primary); font-weight: 600;">&larr; Retour à l'historique</a>
    </div>

    <div class="card">
        <h2 class="card-title">Modifier mon rendez-vous</h2>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Formulaire de recherche de créneaux -->
        <form method="GET" action="edit_appointment.php" id="search-form" style="margin-bottom: 2.5rem; display: grid; grid-template-columns: 1fr 1fr auto; gap: 1rem; align-items: end;">
            <input type="hidden" name="id" value="<?php echo $appointment_id; ?>">
            
            <div class="form-group" style="margin-bottom: 0;">
                <label for="agent_id">Praticien / Service</label>
                <select id="agent_id" name="agent_id" class="form-control" onchange="document.getElementById('search-form').submit();">
                    <?php foreach ($agents as $a): ?>
                        <option value="<?php echo $a['id']; ?>" <?php echo $selected_agent_id == $a['id'] ? 'selected' : ''; ?>>
                            Dr. <?php echo sanitize($a['last_name'] . ' ' . $a['first_name']); ?> (<?php echo sanitize($a['specialty'] ?? 'Généraliste'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group" style="margin-bottom: 0;">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" class="form-control" min="<?php echo date('Y-m-d'); ?>" value="<?php echo $selected_date; ?>" onchange="document.getElementById('search-form').submit();">
            </div>
            
            <button type="submit" class="btn btn-secondary" style="height: 42px;">Rechercher</button>
        </form>
        
        <!-- Sélection du créneau -->
        <?php if ($selected_agent_id > 0): ?>
            <form action="edit_appointment.php" method="POST" id="booking-form">
                <input type="hidden" name="id" value="<?php echo $appointment_id; ?>">
                <input type="hidden" name="agent_id" value="<?php echo $selected_agent_id; ?>">
                <input type="hidden" name="date" value="<?php echo $selected_date; ?>">
                <input type="hidden" name="time_start" id="selected-time-start" value="<?php echo ($selected_agent_id == $app['agent_id'] && $selected_date == $app['date']) ? substr($app['start_time'], 0, 5) : ''; ?>">
                
                <div class="form-group">
                    <label style="font-weight: 600;">Créneaux horaires disponibles le <?php echo date('d/m/Y', strtotime($selected_date)); ?> :</label>
                    
                    <?php if (empty($available_slots)): ?>
                        <div class="alert alert-warning" style="margin-top: 1rem;">
                            Le praticien ne travaille pas ce jour-là.
                        </div>
                    <?php elseif (count(array_filter($available_slots, fn($s) => $s['available'])) === 0): ?>
                        <div class="alert alert-warning" style="margin-top: 1rem;">
                            Aucun créneau disponible pour cette journée. Tous les créneaux sont réservés ou passés.
                        </div>
                    <?php else: ?>
                        <div class="slots-grid">
                            <?php foreach ($available_slots as $slot): ?>
                                <?php 
                                // Déterminer si c'est le créneau actuellement réservé du rdv
                                $is_current_slot = ($selected_agent_id == $app['agent_id'] && $selected_date == $app['date'] && $slot['start'] == substr($app['start_time'], 0, 5));
                                $selected_class = $is_current_slot ? 'selected' : '';
                                ?>
                                <button type="button" class="slot-btn <?php echo $selected_class; ?> <?php echo !$slot['available'] ? 'disabled' : ''; ?>" <?php echo !$slot['available'] ? 'disabled' : ''; ?> onclick="selectSlot(this, '<?php echo $slot['start']; ?>');">
                                    <?php echo $slot['start']; ?> <?php echo $is_current_slot ? '(Actuel)' : ''; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Suggestions automatiques si complet -->
                <?php if (!empty($suggestions)): ?>
                    <div style="margin: 2rem 0; padding: 1.25rem; background: rgba(79, 70, 229, 0.05); border: 1px dashed var(--primary); border-radius: var(--radius-sm);">
                        <h4 style="color: var(--primary); font-weight: 600; margin-bottom: 0.5rem; font-size: 0.95rem;">💡 Suggestions automatiques (créneaux disponibles prochainement) :</h4>
                        <div style="display: flex; gap: 0.75rem; margin-top: 0.75rem;">
                            <?php foreach ($suggestions as $sug): ?>
                                <a href="edit_appointment.php?id=<?php echo $appointment_id; ?>&agent_id=<?php echo $selected_agent_id; ?>&date=<?php echo $sug['date']; ?>" class="btn btn-outline btn-sm" style="font-size: 0.82rem; background: white;">
                                    Le <?php echo $sug['label']; ?> &rarr;
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div style="border-top: 1px solid var(--border); margin-top: 2rem; padding-top: 1.5rem;">
                    <div class="form-group">
                        <label for="priority">Priorité du rendez-vous</label>
                        <select id="priority" name="priority" class="form-control" style="max-width: 250px;">
                            <option value="normal" <?php echo $app['priority'] === 'normal' ? 'selected' : ''; ?>>Normal (Contrôle, suivi...)</option>
                            <option value="urgent" <?php echo $app['priority'] === 'urgent' ? 'selected' : ''; ?>>Urgent (Douleurs intenses, urgence médicale...)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notes / Raison de la consultation (Optionnel - sera chiffré)</label>
                        <textarea id="notes" name="notes" class="form-control" rows="3" placeholder="Décrivez brièvement le motif..."><?php echo sanitize($current_notes); ?></textarea>
                    </div>
                    
                    <button type="submit" name="edit_appointment" id="submit-btn" class="btn btn-primary" style="width: 100%; margin-top: 1rem;" <?php echo ($selected_agent_id == $app['agent_id'] && $selected_date == $app['date']) ? '' : 'disabled'; ?>>
                        Enregistrer les modifications du rendez-vous
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
function selectSlot(btn, time) {
    document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
    document.getElementById('selected-time-start').value = time;
    document.getElementById('submit-btn').disabled = false;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
