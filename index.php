<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

// Si non connecté, rediriger vers login
if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

$user = get_user();

// Redirection selon le rôle
if ($user['role'] === 'admin') {
    header('Location: admin_dashboard.php');
    exit;
} elseif ($user['role'] === 'agent') {
    header('Location: agent_appointments.php');
    exit;
}

// Pour un client, afficher son tableau de bord d'accueil
require_once __DIR__ . '/includes/header.php';

// Récupérer les prochains rendez-vous (confirmés ou en attente)
$stmt = $pdo->prepare("
    SELECT a.*, u.first_name AS agent_first, u.last_name AS agent_last, u.specialty
    FROM appointments a
    JOIN users u ON a.agent_id = u.id
    WHERE a.client_id = ? AND a.date >= CURDATE() AND a.status IN ('pending', 'confirmed')
    ORDER BY a.date ASC, a.start_time ASC
    LIMIT 3
");
$stmt->execute([$user['id']]);
$upcoming = $stmt->fetchAll();
?>

<div style="margin-bottom: 3rem;">
    <h1 style="font-size: 2rem; font-weight: 700; margin-bottom: 0.5rem;">Bonjour, <?php echo sanitize($user['first_name']); ?> 👋</h1>
    <p style="color: var(--text-muted);">Bienvenue sur votre espace patient. Gérez vos rendez-vous médicaux en toute simplicité.</p>
</div>

<div class="grid-2">
    <!-- Colonne Actions -->
    <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 250px;">
        <div>
            <h2 style="font-size: 1.3rem; margin-bottom: 1rem;">Besoin d'un rendez-vous ?</h2>
            <p style="color: var(--text-muted); margin-bottom: 1.5rem;">Prenez rendez-vous en ligne avec nos praticiens. Notre système vous suggère automatiquement les meilleurs créneaux disponibles selon les horaires des praticiens.</p>
        </div>
        <div>
            <a href="book.php" class="btn btn-primary" style="width: 100%;">Prendre un rendez-vous</a>
        </div>
    </div>

    <!-- Prochains RDV -->
    <div class="card" style="min-height: 250px;">
        <h2 style="font-size: 1.3rem; margin-bottom: 1rem;">Vos prochains rendez-vous</h2>
        
        <?php if (empty($upcoming)): ?>
            <div style="text-align: center; padding: 2rem 0; color: var(--text-muted);">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 0.5rem; opacity: 0.5;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <p>Aucun rendez-vous à venir.</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <?php foreach ($upcoming as $ap): ?>
                    <div style="border: 1px solid var(--border); padding: 1rem; border-radius: var(--radius-sm); background: white;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.5rem;">
                            <span style="font-weight: 600; font-size: 0.95rem;">Dr. <?php echo sanitize($ap['agent_first'] . ' ' . $ap['agent_last']); ?></span>
                            <span class="badge badge-<?php echo $ap['status']; ?>"><?php echo $ap['status'] === 'pending' ? 'En attente' : 'Confirmé'; ?></span>
                        </div>
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.25rem;">
                            Spécialité : <?php echo sanitize($ap['specialty'] ?? 'Généraliste'); ?>
                        </div>
                        <div style="font-size: 0.88rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem; color: var(--primary);">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            Le <?php echo date('d/m/Y', strtotime($ap['date'])); ?> à <?php echo date('H\hi', strtotime($ap['start_time'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div style="text-align: right; margin-top: 1rem;">
                <a href="history.php" style="font-size: 0.9rem; color: var(--primary); font-weight: 600; text-decoration: none;">Voir tous mes rendez-vous &rarr;</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
