<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('client');
$user = get_user();

$error = '';
$success = '';

// Traiter l'annulation d'un rendez-vous (US-07)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment'])) {
    $appointment_id = (int)$_POST['appointment_id'];
    
    // Récupérer le rendez-vous pour vérification
    $stmtApp = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND client_id = ?");
    $stmtApp->execute([$appointment_id, $user['id']]);
    $app = $stmtApp->fetch();
    
    if ($app) {
        $app_datetime = strtotime($app['date'] . ' ' . $app['start_time']);
        $now = time();
        $diff_hours = ($app_datetime - $now) / 3600;
        
        // Délai de prévenance minimal
        $min_delay = (int)get_setting('min_cancel_delay', 24);
        if ($diff_hours < $min_delay) {
            $error = "Annulation impossible : vous devez annuler au moins {$min_delay} heures avant l'heure du rendez-vous.";
        } elseif (in_array($app['status'], ['cancelled', 'rejected'])) {
            $error = "Ce rendez-vous est déjà annulé ou refusé.";
        } else {
            try {
                // Annuler le RDV
                $stmtCancel = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
                $stmtCancel->execute([$appointment_id]);
                
                // Prévenir l'agent
                $stmtAgent = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $stmtAgent->execute([$app['agent_id']]);
                $agent = $stmtAgent->fetch();
                
                $clientName = $user['first_name'] . ' ' . $user['last_name'];
                $notifMsg = "Le rendez-vous du " . date('d/m/Y', strtotime($app['date'])) . " à " . date('H\hi', strtotime($app['start_time'])) . " a été ANNULÉ par le client {$clientName}.";
                add_notification($app['agent_id'], $notifMsg);
                
                set_flash_message('success', 'Rendez-vous annulé avec succès.');
                header('Location: history.php');
                exit;
            } catch (PDOException $e) {
                $error = "Erreur lors de l'annulation : " . $e->getMessage();
            }
        }
    } else {
        $error = "Rendez-vous introuvable.";
    }
}

// Récupérer tous les rendez-vous du client (US-08)
$stmt = $pdo->prepare("
    SELECT a.*, u.first_name AS agent_first, u.last_name AS agent_last, u.specialty
    FROM appointments a
    JOIN users u ON a.agent_id = u.id
    WHERE a.client_id = ?
    ORDER BY a.date DESC, a.start_time DESC
");
$stmt->execute([$user['id']]);
$appointments = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h2 class="card-title">Mon historique de rendez-vous</h2>
    
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <?php if (empty($appointments)): ?>
        <div style="text-align: center; padding: 3rem 0; color: var(--text-muted);">
            <p style="font-size: 1.1rem; margin-bottom: 1rem;">Vous n'avez pas encore demandé de rendez-vous.</p>
            <a href="book.php" class="btn btn-primary">Prendre mon premier rendez-vous</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Praticien</th>
                        <th>Spécialité</th>
                        <th>Date & Heure</th>
                        <th>Priorité</th>
                        <th>Notes (Déchiffrées)</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $ap): ?>
                        <?php 
                        // Calculer si annulable/modifiable (selon délai dynamique)
                        $app_datetime = strtotime($ap['date'] . ' ' . $ap['start_time']);
                        $is_future = $app_datetime > time();
                        $diff_hours = ($app_datetime - time()) / 3600;
                        $min_delay = (int)get_setting('min_cancel_delay', 24);
                        $can_cancel = $is_future && $diff_hours >= $min_delay && !in_array($ap['status'], ['cancelled', 'rejected']);
                        
                        // US-24 : Déchiffrer les notes médicales sensibles
                        $decrypted_notes = decrypt_data($ap['notes'] ?? '');
                        ?>
                        <tr>
                            <td style="font-weight: 600;">Dr. <?php echo sanitize($ap['agent_first'] . ' ' . $ap['agent_last']); ?></td>
                            <td><?php echo sanitize($ap['specialty'] ?? 'Généraliste'); ?></td>
                            <td>
                                <strong><?php echo date('d/m/Y', strtotime($ap['date'])); ?></strong><br>
                                <span style="color: var(--text-muted);"><?php echo date('H\hi', strtotime($ap['start_time'])); ?> - <?php echo date('H\hi', strtotime($ap['end_time'])); ?></span>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $ap['priority']; ?>">
                                    <?php echo $ap['priority'] === 'urgent' ? 'Urgent' : 'Normal'; ?>
                                </span>
                            </td>
                            <td style="max-width: 200px; font-size: 0.88rem; color: var(--text-muted);">
                                <em><?php echo !empty($decrypted_notes) ? sanitize($decrypted_notes) : 'Aucune note'; ?></em>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $ap['status']; ?>">
                                    <?php 
                                    if ($ap['status'] === 'pending') echo 'En attente';
                                    elseif ($ap['status'] === 'confirmed') echo 'Confirmé';
                                    elseif ($ap['status'] === 'rejected') echo 'Refusé';
                                    elseif ($ap['status'] === 'cancelled') echo 'Annulé';
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($can_cancel): ?>
                                    <div style="display: inline-flex; gap: 0.25rem;">
                                        <a href="edit_appointment.php?id=<?php echo $ap['id']; ?>" class="btn btn-secondary btn-sm" style="background: var(--primary);">Modifier</a>
                                        <form action="history.php" method="POST" onsubmit="return confirm('Êtes-vous sûr de vouloir annuler ce rendez-vous ?');" style="margin:0;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $ap['id']; ?>">
                                            <button type="submit" name="cancel_appointment" class="btn btn-danger btn-sm">Annuler</button>
                                        </form>
                                    </div>
                                <?php elseif ($is_future && !in_array($ap['status'], ['cancelled', 'rejected'])): ?>
                                    <span style="font-size: 0.8rem; color: var(--danger); font-weight: 500;">Action bloquée (&lt; <?php echo $min_delay; ?>h)</span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.85rem;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
