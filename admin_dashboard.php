<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('admin');
$user = get_user();

// 1. Statistiques Globales (US-20/21)
// Nombre total de rendez-vous
$total_rdv = $pdo->query("SELECT COUNT(*) FROM appointments")->fetchColumn();

// Taux d'annulation
$cancelled_rdv = $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'cancelled'")->fetchColumn();
$cancellation_rate = $total_rdv > 0 ? round(($cancelled_rdv / $total_rdv) * 100, 1) : 0;

// Nombre de praticiens actifs
$total_agents = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'agent'")->fetchColumn();

// Nombre de clients inscrits
$total_clients = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();

// 2. Calcul du taux d'occupation (US-21)
// Heures de consultations confirmées (durée totale réservée)
$stmtBooked = $pdo->query("
    SELECT SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))) / 3600 
    FROM appointments 
    WHERE status = 'confirmed' AND date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
");
$hours_booked = (float)$stmtBooked->fetchColumn();

// Heures de disponibilités hebdomadaires totales offertes par les agents
$stmtAvail = $pdo->query("
    SELECT SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))) / 3600 
    FROM availabilities
");
$hours_available = (float)$stmtAvail->fetchColumn();

// Taux d'occupation = (Heures réservées sur les 7 derniers jours) / (Heures dispo par semaine) * 100
// Note: Ceci est un indicateur de la charge hebdomadaire de l'équipe
$occupation_rate = $hours_available > 0 ? round(($hours_booked / $hours_available) * 100, 1) : 0;
// Borner à 100% au cas où
if ($occupation_rate > 100) $occupation_rate = 100;

// 3. Préparer les données pour les graphiques Chart.js (US-20)
// Répartition par statut
$status_counts = $pdo->query("
    SELECT status, COUNT(*) as count 
    FROM appointments 
    GROUP BY status
")->fetchAll();

$chart_status_labels = [];
$chart_status_data = [];
$status_names_fr = [
    'pending' => 'En attente',
    'confirmed' => 'Confirmé',
    'rejected' => 'Refusé',
    'cancelled' => 'Annulé'
];

foreach ($status_counts as $sc) {
    $chart_status_labels[] = $status_names_fr[$sc['status']] ?? $sc['status'];
    $chart_status_data[] = (int)$sc['count'];
}

// Volume de RDV par praticien
$agent_rdv = $pdo->query("
    SELECT u.first_name, u.last_name, COUNT(a.id) as count
    FROM users u
    LEFT JOIN appointments a ON u.id = a.agent_id
    WHERE u.role = 'agent'
    GROUP BY u.id
")->fetchAll();

$chart_agent_labels = [];
$chart_agent_data = [];
foreach ($agent_rdv as $ar) {
    $chart_agent_labels[] = 'Dr. ' . $ar['last_name'];
    $chart_agent_data[] = (int)$ar['count'];
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 2rem;">
    <h1 style="font-size: 1.8rem; font-weight: 700; margin-bottom: 0.25rem;">Tableau de Bord Administrateur</h1>
    <p style="color: var(--text-muted);">Indicateurs de performance de la plateforme, répartition et taux d'occupation.</p>
</div>

<!-- Grille des statistiques phares -->
<div class="grid-3" style="margin-bottom: 2.5rem; grid-template-columns: repeat(4, 1fr);">
    <div class="stat-card">
        <span class="stat-label">Total RDV</span>
        <span class="stat-val"><?php echo $total_rdv; ?></span>
        <span style="font-size: 0.8rem; color: var(--text-muted);">Prises de RDV cumulées</span>
    </div>
    
    <div class="stat-card">
        <span class="stat-label">Taux d'Annulation</span>
        <span class="stat-val" style="color: var(--danger);"><?php echo $cancellation_rate; ?>%</span>
        <span style="font-size: 0.8rem; color: var(--text-muted);">RDV annulés par les clients</span>
    </div>
    
    <div class="stat-card">
        <span class="stat-label">Taux d'Occupation</span>
        <span class="stat-val" style="color: var(--secondary);"><?php echo $occupation_rate; ?>%</span>
        <span style="font-size: 0.8rem; color: var(--text-muted);">Derniers 7 jours vs dispo</span>
    </div>
    
    <div class="stat-card">
        <span class="stat-label">Effectifs RDV Santé</span>
        <span class="stat-val" style="color: #6366f1;"><?php echo $total_agents; ?> <span style="font-size: 1.2rem; font-weight: 500;">Drs</span> / <?php echo $total_clients; ?> <span style="font-size: 1.2rem; font-weight: 500;">Patients</span></span>
        <span style="font-size: 0.8rem; color: var(--text-muted);">Utilisateurs actifs</span>
    </div>
</div>

<!-- Section Graphiques -->
<div class="grid-2" style="margin-bottom: 2rem;">
    <!-- Graphique Statuts -->
    <div class="card" style="padding: 1.5rem;">
        <h3 style="font-size: 1.1rem; font-weight: 600; margin-bottom: 1.5rem; text-align: center;">Répartition des Statuts de Rendez-vous</h3>
        <div style="max-height: 280px; display: flex; justify-content: center;">
            <canvas id="statusChart" style="max-width: 280px;"></canvas>
        </div>
    </div>
    
    <!-- Graphique Volume praticiens -->
    <div class="card" style="padding: 1.5rem;">
        <h3 style="font-size: 1.1rem; font-weight: 600; margin-bottom: 1.5rem; text-align: center;">Volume d'Activité par Praticien (RDV Totaux)</h3>
        <div style="max-height: 280px;">
            <canvas id="agentChart"></canvas>
        </div>
    </div>
</div>

<!-- Script d'initialisation des graphiques (US-20) -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    // 1. Graphique Statuts (Doughnut)
    const ctxStatus = document.getElementById('statusChart').getContext('2d');
    new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($chart_status_labels); ?>,
            datasets: [{
                data: <?php echo json_encode($chart_status_data); ?>,
                backgroundColor: [
                    '#f59e0b', // En attente
                    '#10b981', // Confirmé
                    '#ef4444', // Refusé
                    '#64748b'  // Annulé
                ],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        boxWidth: 12,
                        font: { family: 'Inter', size: 12 }
                    }
                }
            }
        }
    });

    // 2. Graphique Activité Praticiens (Bar)
    const ctxAgent = document.getElementById('agentChart').getContext('2d');
    new Chart(ctxAgent, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($chart_agent_labels); ?>,
            datasets: [{
                label: 'Nombre de rendez-vous',
                data: <?php echo json_encode($chart_agent_data); ?>,
                backgroundColor: '#4f46e5',
                borderRadius: 6,
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        font: { family: 'Inter' }
                    },
                    grid: {
                        color: '#f1f5f9'
                    }
                },
                x: {
                    ticks: {
                        font: { family: 'Inter', weight: 'bold' }
                    },
                    grid: {
                        display: false
                    }
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
