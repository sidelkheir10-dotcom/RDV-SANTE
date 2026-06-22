<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('agent');
$user = get_user();

$error = '';
$success = '';

// Récupérer la spécialité de l'agent et la durée par défaut configurée pour ce service
$stmtAgent = $pdo->prepare("SELECT specialty FROM users WHERE id = ?");
$stmtAgent->execute([$user['id']]);
$specialty = $stmtAgent->fetchColumn();
$default_duration = get_service_duration($specialty, 30);

// Noms des jours de la semaine
$days = [
    1 => 'Lundi',
    2 => 'Mardi',
    3 => 'Mercredi',
    4 => 'Jeudi',
    5 => 'Vendredi',
    6 => 'Samedi',
    7 => 'Dimanche'
];

// Ajouter une disponibilité (US-15)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_availability'])) {
    $day_of_week = (int)($_POST['day_of_week'] ?? 0);
    $start_time = sanitize($_POST['start_time'] ?? '');
    $end_time = sanitize($_POST['end_time'] ?? '');
    $slot_duration = (int)($_POST['slot_duration'] ?? 30);
    
    if ($day_of_week < 1 || $day_of_week > 7 || empty($start_time) || empty($end_time)) {
        $error = "Veuillez remplir tous les champs obligatoires.";
    } elseif (strtotime($start_time) >= strtotime($end_time)) {
        $error = "L'heure de début doit être antérieure à l'heure de fin.";
    } else {
        try {
            // Insérer la disponibilité
            $stmt = $pdo->prepare("
                INSERT INTO availabilities (agent_id, day_of_week, start_time, end_time, slot_duration)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$user['id'], $day_of_week, $start_time, $end_time, $slot_duration]);
            
            set_flash_message('success', 'Créneau de disponibilité ajouté avec succès.');
            header('Location: agent_schedule.php');
            exit;
        } catch (PDOException $e) {
            $error = "Erreur lors de l'ajout : " . $e->getMessage();
        }
    }
}

// Supprimer une disponibilité
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_availability'])) {
    $avail_id = (int)$_POST['avail_id'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM availabilities WHERE id = ? AND agent_id = ?");
        $stmt->execute([$avail_id, $user['id']]);
        
        set_flash_message('success', 'Créneau de disponibilité supprimé.');
        header('Location: agent_schedule.php');
        exit;
    } catch (PDOException $e) {
        $error = "Erreur lors de la suppression : " . $e->getMessage();
    }
}

// Récupérer les disponibilités de l'agent
$stmt = $pdo->prepare("SELECT * FROM availabilities WHERE agent_id = ? ORDER BY day_of_week ASC, start_time ASC");
$stmt->execute([$user['id']]);
$availabilities = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="grid-2">
    <!-- Liste des disponibilités -->
    <div class="card">
        <h2 class="card-title">Mes disponibilités hebdomadaires</h2>
        
        <?php if (empty($availabilities)): ?>
            <p style="color: var(--text-muted); font-style: italic;">Vous n'avez configuré aucune disponibilité pour le moment.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Jour</th>
                            <th>Horaires</th>
                            <th>Durée créneau</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($availabilities as $av): ?>
                            <tr>
                                <td style="font-weight: 600;"><?php echo $days[$av['day_of_week']]; ?></td>
                                <td>
                                    <?php echo date('H\hi', strtotime($av['start_time'])); ?> - <?php echo date('H\hi', strtotime($av['end_time'])); ?>
                                </td>
                                <td><?php echo $av['slot_duration']; ?> min</td>
                                <td>
                                    <form action="agent_schedule.php" method="POST" onsubmit="return confirm('Supprimer ce créneau ?');">
                                        <input type="hidden" name="avail_id" value="<?php echo $av['id']; ?>">
                                        <button type="submit" name="delete_availability" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem;">Supprimer</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Ajouter une disponibilité -->
    <div class="card">
        <h2 class="card-title">Ajouter une disponibilité</h2>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form action="agent_schedule.php" method="POST">
            <div class="form-group">
                <label for="day_of_week">Jour de la semaine</label>
                <select id="day_of_week" name="day_of_week" class="form-control" required>
                    <option value="">Sélectionnez un jour...</option>
                    <?php foreach ($days as $num => $label): ?>
                        <option value="<?php echo $num; ?>"><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="grid-2" style="gap: 1rem; margin-bottom: 0;">
                <div class="form-group">
                    <label for="start_time">Heure de début</label>
                    <input type="time" id="start_time" name="start_time" class="form-control" step="900" required>
                </div>
                <div class="form-group">
                    <label for="end_time">Heure de fin</label>
                    <input type="time" id="end_time" name="end_time" class="form-control" step="900" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="slot_duration">Durée de chaque consultation</label>
                <select id="slot_duration" name="slot_duration" class="form-control">
                    <option value="15" <?php echo $default_duration == 15 ? 'selected' : ''; ?>>15 minutes</option>
                    <option value="20" <?php echo $default_duration == 20 ? 'selected' : ''; ?>>20 minutes</option>
                    <option value="30" <?php echo $default_duration == 30 ? 'selected' : ''; ?>>30 minutes</option>
                    <option value="45" <?php echo $default_duration == 45 ? 'selected' : ''; ?>>45 minutes</option>
                    <option value="60" <?php echo $default_duration == 60 ? 'selected' : ''; ?>>60 minutes</option>
                </select>
                <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">Les créneaux de prise de rendez-vous seront générés automatiquement selon ce pas.</small>
            </div>
            
            <button type="submit" name="add_availability" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Enregistrer la disponibilité</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
