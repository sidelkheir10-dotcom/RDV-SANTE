<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('client');
$user = get_user();

// Récupérer la liste des agents (praticiens)
$stmtAgents = $pdo->query("SELECT id, first_name, last_name, specialty FROM users WHERE role = 'agent' ORDER BY last_name ASC");
$agents = $stmtAgents->fetchAll();

$selected_agent_id = isset($_GET['agent_id']) ? (int)$_GET['agent_id'] : (count($agents) > 0 ? $agents[0]['id'] : 0);
$selected_date = isset($_GET['date']) ? sanitize($_GET['date']) : date('Y-m-d');

$available_slots = [];
$suggestions = [];
$error = '';
$success = '';

// Si un agent et une date sont sélectionnés
if ($selected_agent_id > 0 && !empty($selected_date)) {
    // Calculer le jour de la semaine (1 = Lundi, ..., 7 = Dimanche)
    $day_of_week = date('N', strtotime($selected_date));
    
    // Récupérer les horaires de l'agent pour ce jour
    $stmtSched = $pdo->prepare("SELECT * FROM availabilities WHERE agent_id = ? AND day_of_week = ?");
    $stmtSched->execute([$selected_agent_id, $day_of_week]);
    $scheds = $stmtSched->fetchAll();
    
    // Récupérer les rendez-vous existants pour ce jour-là
    $stmtApps = $pdo->prepare("SELECT start_time, end_time FROM appointments WHERE agent_id = ? AND date = ? AND status IN ('pending', 'confirmed')");
    $stmtApps->execute([$selected_agent_id, $selected_date]);
    $booked_apps = $stmtApps->fetchAll();
    
    // Mettre les heures réservées dans un tableau simple
    $booked_times = [];
    foreach ($booked_apps as $ba) {
        $booked_times[] = substr($ba['start_time'], 0, 5); // ex: '09:00'
    }
    
    // Générer les créneaux
    if (!empty($scheds)) {
        foreach ($scheds as $sc) {
            $start = strtotime($sc['start_time']);
            $end = strtotime($sc['end_time']);
            $duration = $sc['slot_duration'] * 60; // en secondes
            
            for ($t = $start; $t < $end; $t += $duration) {
                $slot_start_time = date('H:i', $t);
                $slot_end_time = date('H:i', $t + $duration);
                
                // Vérifier si le créneau est dans le passé pour aujourd'hui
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
    
    // US-11 : Si aucun créneau disponible sur le jour choisi, suggérer les jours suivants
    if (empty($available_slots) || count(array_filter($available_slots, fn($s) => $s['available'])) === 0) {
        // Chercher sur les 7 prochains jours
        for ($i = 1; $i <= 7; $i++) {
            $check_date = date('Y-m-d', strtotime("$selected_date + $i days"));
            $check_day = date('N', strtotime($check_date));
            
            // Y a-t-il des dispos ce jour-là ?
            $stmtC = $pdo->prepare("SELECT * FROM availabilities WHERE agent_id = ? AND day_of_week = ?");
            $stmtC->execute([$selected_agent_id, $check_day]);
            if ($stmtC->fetchColumn() > 0) {
                // Et y a-t-il au moins un créneau libre ?
                $stmtA = $pdo->prepare("SELECT start_time FROM appointments WHERE agent_id = ? AND date = ? AND status IN ('pending', 'confirmed')");
                $stmtA->execute([$selected_agent_id, $check_date]);
                $check_booked = $stmtA->fetchAll(PDO::FETCH_COLUMN);
                
                // Simuler rapidement les créneaux pour voir s'il en reste de libres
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
            if (count($suggestions) >= 3) break; // limiter à 3 suggestions
        }
    }
}

// Soumission du rendez-vous
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {
    $agent_id = (int)($_POST['agent_id'] ?? 0);
    $date = sanitize($_POST['date'] ?? '');
    $time_start = sanitize($_POST['time_start'] ?? '');
    $priority = sanitize($_POST['priority'] ?? 'normal');
    $notes = sanitize($_POST['notes'] ?? '');
    
    if ($agent_id <= 0 || empty($date) || empty($time_start)) {
        $error = "Veuillez remplir toutes les informations requises.";
    } else {
        // Vérifier si la limite de RDV en attente est active
        $limit_pending = get_setting('limit_pending_rdv', '0') === '1';
        $has_pending = false;
        if ($limit_pending) {
            $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE client_id = ? AND status = 'pending'");
            $stmtPending->execute([$user['id']]);
            if ($stmtPending->fetchColumn() > 0) {
                $has_pending = true;
                $error = "Réservation impossible : vous avez déjà un rendez-vous en attente de validation.";
            }
        }
        
        if (!$has_pending) {
        // Calculer l'heure de fin à partir de la durée configurée
        $day_of_week = date('N', strtotime($date));
        $stmtSched = $pdo->prepare("SELECT slot_duration FROM availabilities WHERE agent_id = ? AND day_of_week = ? LIMIT 1");
        $stmtSched->execute([$agent_id, $day_of_week]);
        $duration = (int)$stmtSched->fetchColumn();
        
        if ($duration <= 0) {
            $duration = 30; // valeur par défaut
        }
        
        $time_end = date('H:i:s', strtotime("$time_start + $duration minutes"));
        $time_start_db = date('H:i:s', strtotime($time_start));
        
        // US-12 : Évitement automatique des conflits (Double-check de sécurité)
        $stmtCheck = $pdo->prepare("
            SELECT COUNT(*) FROM appointments 
            WHERE agent_id = ? AND date = ? AND start_time = ? AND status IN ('pending', 'confirmed')
        ");
        $stmtCheck->execute([$agent_id, $date, $time_start_db]);
        
        if ($stmtCheck->fetchColumn() > 0) {
            $error = "Désolé, ce créneau vient tout juste d'être réservé par un autre utilisateur. Veuillez en choisir un autre.";
        } else {
            try {
                // US-24 : Chiffrement des notes médicales sensibles en AES-256
                $encrypted_notes = encrypt_data($notes);
                
                $stmtInsert = $pdo->prepare("
                    INSERT INTO appointments (client_id, agent_id, date, start_time, end_time, status, priority, notes)
                    VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)
                ");
                $stmtInsert->execute([$user['id'], $agent_id, $date, $time_start_db, $time_end, $priority, $encrypted_notes]);
                
                // Envoyer une notification à l'agent
                $stmtAgentName = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $stmtAgentName->execute([$agent_id]);
                $agentName = $stmtAgentName->fetch();
                
                $clientName = $user['first_name'] . ' ' . $user['last_name'];
                $notifMsg = "Nouveau rendez-vous demandé par {$clientName} le " . date('d/m/Y', strtotime($date)) . " à " . date('H\hi', strtotime($time_start)) . " (Priorité : {$priority}).";
                add_notification($agent_id, $notifMsg);
                
                set_flash_message('success', 'Votre demande de rendez-vous a bien été envoyée et est en attente de validation.');
                header('Location: history.php');
                exit;
            } catch (PDOException $e) {
                $error = "Erreur lors de la prise de rendez-vous : " . $e->getMessage();
            }
        }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 800px; margin: 0 auto;">
    <div class="card">
        <h2 class="card-title">Prendre un rendez-vous</h2>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Formulaire de recherche de créneaux -->
        <form method="GET" action="book.php" id="search-form" style="margin-bottom: 2.5rem; display: grid; grid-template-columns: 1fr 1fr auto; gap: 1rem; align-items: end;">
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
            <form action="book.php" method="POST" id="booking-form">
                <input type="hidden" name="agent_id" value="<?php echo $selected_agent_id; ?>">
                <input type="hidden" name="date" value="<?php echo $selected_date; ?>">
                <input type="hidden" name="time_start" id="selected-time-start" value="">
                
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
                                <button type="button" class="slot-btn <?php echo !$slot['available'] ? 'disabled' : ''; ?>" <?php echo !$slot['available'] ? 'disabled' : ''; ?> onclick="selectSlot(this, '<?php echo $slot['start']; ?>');">
                                    <?php echo $slot['start']; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Suggestions automatiques si complet (US-11) -->
                <?php if (!empty($suggestions)): ?>
                    <div style="margin: 2rem 0; padding: 1.25rem; background: rgba(79, 70, 229, 0.05); border: 1px dashed var(--primary); border-radius: var(--radius-sm);">
                        <h4 style="color: var(--primary); font-weight: 600; margin-bottom: 0.5rem; font-size: 0.95rem;">💡 Suggestions automatiques (créneaux disponibles prochainement) :</h4>
                        <div style="display: flex; gap: 0.75rem; margin-top: 0.75rem;">
                            <?php foreach ($suggestions as $sug): ?>
                                <a href="book.php?agent_id=<?php echo $selected_agent_id; ?>&date=<?php echo $sug['date']; ?>" class="btn btn-outline btn-sm" style="font-size: 0.82rem; background: white;">
                                    Le <?php echo $sug['label']; ?> &rarr;
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div style="border-top: 1px solid var(--border); margin-top: 2rem; padding-top: 1.5rem;">
                    <!-- Priorisation des urgences (US-13/14) -->
                    <div class="form-group">
                        <label for="priority">Priorité du rendez-vous</label>
                        <select id="priority" name="priority" class="form-control" style="max-width: 250px;">
                            <option value="normal">Normal (Contrôle, suivi...)</option>
                            <option value="urgent">Urgent (Douleurs intenses, urgence médicale...)</option>
                        </select>
                        <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">Les rendez-vous urgents sont mis en avant pour les agents.</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notes / Raison de la consultation (Optionnel - sera chiffré)</label>
                        <textarea id="notes" name="notes" class="form-control" rows="3" placeholder="Décrivez brièvement le motif..."></textarea>
                    </div>
                    
                    <button type="submit" name="book_appointment" id="submit-btn" class="btn btn-primary" style="width: 100%; margin-top: 1rem;" disabled>
                        Confirmer la demande de rendez-vous
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
function selectSlot(btn, time) {
    // Retirer la sélection de tous les autres boutons
    document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('selected'));
    
    // Ajouter la sélection au bouton cliqué
    btn.classList.add('selected');
    
    // Mettre à jour la valeur cachée
    document.getElementById('selected-time-start').value = time;
    
    // Activer le bouton de soumission
    document.getElementById('submit-btn').disabled = false;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
