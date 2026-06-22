<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('agent');
$user = get_user();

$error = '';
$success = '';

// Gérer les actions de validation et de refus (US-10)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $action = sanitize($_POST['action'] ?? '');
    
    if ($appointment_id > 0 && in_array($action, ['confirm', 'reject'])) {
        // Charger le RDV pour vérification
        $stmtApp = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND agent_id = ?");
        $stmtApp->execute([$appointment_id, $user['id']]);
        $app = $stmtApp->fetch();
        
        if ($app) {
            $new_status = ($action === 'confirm') ? 'confirmed' : 'rejected';
            
            try {
                $stmtUpdate = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
                $stmtUpdate->execute([$new_status, $appointment_id]);
                
                // Envoyer une notification au client (US-17)
                $agentName = "Dr. " . $user['first_name'] . ' ' . $user['last_name'];
                $app_date = date('d/m/Y', strtotime($app['date']));
                $app_time = date('H\hi', strtotime($app['start_time']));
                
                if ($new_status === 'confirmed') {
                    $notifMsg = "Votre rendez-vous du {$app_date} à {$app_time} avec {$agentName} a été CONFIRMÉ.";
                    $success = "Le rendez-vous a été confirmé avec succès.";
                } else {
                    $notifMsg = "Votre demande de rendez-vous du {$app_date} à {$app_time} avec {$agentName} a été REFUSÉE.";
                    $success = "Le rendez-vous a été refusé.";
                }
                
                add_notification($app['client_id'], $notifMsg);
                
                set_flash_message('success', $success);
                header('Location: agent_appointments.php');
                exit;
            } catch (PDOException $e) {
                $error = "Erreur lors de la mise à jour : " . $e->getMessage();
            }
        } else {
            $error = "Rendez-vous introuvable.";
        }
    }
}

// Filtre de statut (US-09)
$filter = sanitize($_GET['filter'] ?? 'all');
$where_clause = "WHERE a.agent_id = ?";
$params = [$user['id']];

if ($filter === 'pending') {
    $where_clause .= " AND a.status = 'pending'";
} elseif ($filter === 'confirmed') {
    $where_clause .= " AND a.status = 'confirmed'";
} elseif ($filter === 'past') {
    $where_clause .= " AND a.date < CURDATE()";
}

// Récupérer les rendez-vous en respectant la priorisation configurée par l'admin (prioritize_urgent)
$prioritize = get_setting('prioritize_urgent', '1') === '1';
$order_by = $prioritize 
    ? "CASE WHEN a.priority = 'urgent' AND a.status = 'pending' THEN 1 ELSE 2 END, a.date ASC, a.start_time ASC"
    : "a.date ASC, a.start_time ASC";

$stmt = $pdo->prepare("
    SELECT a.*, u.first_name AS client_first, u.last_name AS client_last, u.email AS client_email
    FROM appointments a
    JOIN users u ON a.client_id = u.id
    $where_clause
    ORDER BY $order_by
");
$stmt->execute($params);
$appointments = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; margin-bottom: 0.25rem;">Gestion des Rendez-vous</h1>
        <p style="color: var(--text-muted);">Validez ou refusez les demandes de consultations et suivez votre planning.</p>
    </div>
    
    <!-- Filtres (US-09) -->
    <div style="display: flex; gap: 0.5rem; background: white; padding: 0.25rem; border-radius: var(--radius-sm); border: 1px solid var(--border);">
        <a href="agent_appointments.php?filter=all" class="btn <?php echo $filter === 'all' ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Tous</a>
        <a href="agent_appointments.php?filter=pending" class="btn <?php echo $filter === 'pending' ? 'btn-primary' : 'btn-outline'; ?> btn-sm">En attente</a>
        <a href="agent_appointments.php?filter=confirmed" class="btn <?php echo $filter === 'confirmed' ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Confirmés</a>
        <a href="agent_appointments.php?filter=past" class="btn <?php echo $filter === 'past' ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Passés</a>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<div class="card" style="padding: 1.5rem;">
    <h2 class="card-title" style="margin-bottom: 1rem;">
        <?php 
        if ($filter === 'pending') echo 'Demandes en attente';
        elseif ($filter === 'confirmed') echo 'Consultations confirmées';
        elseif ($filter === 'past') echo 'Consultations passées';
        else echo 'Toutes les consultations';
        ?>
    </h2>

    <?php if (empty($appointments)): ?>
        <p style="text-align: center; padding: 3rem 0; color: var(--text-muted); font-style: italic;">Aucun rendez-vous ne correspond à ce filtre.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Patient</th>
                        <th>Date & Heure</th>
                        <th>Priorité</th>
                        <th>Notes chiffrées (Déchiffrées)</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $ap): ?>
                        <?php 
                        // US-24 : Déchiffrer les notes médicales
                        $decrypted_notes = decrypt_data($ap['notes'] ?? '');
                        
                        // Déterminer le style de la ligne si Urgent et En attente (US-14)
                        $row_style = '';
                        if ($ap['priority'] === 'urgent' && $ap['status'] === 'pending') {
                            $row_style = 'background-color: rgba(239, 68, 68, 0.04);';
                        }
                        ?>
                        <tr style="<?php echo $row_style; ?>">
                            <td>
                                <strong style="font-size: 0.95rem;"><?php echo sanitize($ap['client_last'] . ' ' . $ap['client_first']); ?></strong><br>
                                <span style="font-size: 0.8rem; color: var(--text-muted);"><?php echo sanitize($ap['client_email']); ?></span>
                            </td>
                            <td>
                                <strong><?php echo date('d/m/Y', strtotime($ap['date'])); ?></strong><br>
                                <span style="color: var(--text-muted); font-size: 0.85rem;">
                                    <?php echo date('H\hi', strtotime($ap['start_time'])); ?> - <?php echo date('H\hi', strtotime($ap['end_time'])); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $ap['priority']; ?>">
                                    <?php echo $ap['priority'] === 'urgent' ? 'Urgent' : 'Normal'; ?>
                                </span>
                            </td>
                            <td style="max-width: 250px; font-size: 0.88rem; color: var(--text-muted);">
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
                                <?php if ($ap['status'] === 'pending'): ?>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <form action="agent_appointments.php" method="POST" style="margin: 0;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $ap['id']; ?>">
                                            <input type="hidden" name="action" value="confirm">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="background: var(--success);">Valider</button>
                                        </form>
                                        <form action="agent_appointments.php" method="POST" style="margin: 0;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $ap['id']; ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <button type="submit" class="btn btn-danger btn-sm">Refuser</button>
                                        </form>
                                    </div>
                                <?php elseif ($ap['status'] === 'confirmed' && strtotime($ap['date'] . ' ' . $ap['start_time']) > time()): ?>
                                    <form action="agent_appointments.php" method="POST" onsubmit="return confirm('Annuler cette consultation confirmée ?');">
                                        <input type="hidden" name="appointment_id" value="<?php echo $ap['id']; ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="btn btn-danger btn-sm">Annuler</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.85rem;">Aucune action</span>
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
