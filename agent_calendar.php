<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('agent');
$user = get_user();

// Paramètres de navigation du mois
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Ajuster si débordement de mois
if ($month < 1) {
    $month = 12;
    $year--;
} elseif ($month > 12) {
    $month = 1;
    $year++;
}

// Calculer les dates clés du calendrier
$first_day_timestamp = mktime(0, 0, 0, $month, 1, $year);
$days_in_month = date('t', $first_day_timestamp);
$start_day_of_week = date('N', $first_day_timestamp); // 1 (Lundi) à 7 (Dimanche)

// Noms des mois
$months_fr = [
    1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 
    5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août', 
    9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
];

// Récupérer tous les rendez-vous de l'agent pour ce mois
$start_date = "$year-$month-01";
$end_date = "$year-$month-$days_in_month";

$stmt = $pdo->prepare("
    SELECT a.*, u.first_name AS client_first, u.last_name AS client_last
    FROM appointments a
    JOIN users u ON a.client_id = u.id
    WHERE a.agent_id = ? AND a.date BETWEEN ? AND ? AND a.status IN ('pending', 'confirmed')
    ORDER BY a.start_time ASC
");
$stmt->execute([$user['id'], $start_date, $end_date]);
$appointments = $stmt->fetchAll();

// Indexer les rendez-vous par jour pour un accès rapide
$appointments_by_day = [];
foreach ($appointments as $ap) {
    $day = (int)date('d', strtotime($ap['date']));
    $appointments_by_day[$day][] = $ap;
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 2rem;">
    <h1 style="font-size: 1.8rem; font-weight: 700; margin-bottom: 0.25rem;">Calendrier de Consultation</h1>
    <p style="color: var(--text-muted);">Visualisez vos rendez-vous confirmés et en attente sur une vue mensuelle.</p>
</div>

<div class="calendar-container">
    <!-- En-tête du calendrier avec boutons de navigation -->
    <div class="calendar-header">
        <a href="agent_calendar.php?month=<?php echo $month - 1; ?>&year=<?php echo $year; ?>" class="btn btn-outline btn-sm">&larr; Mois Précédent</a>
        <h2 style="font-size: 1.4rem; font-weight: 700; color: var(--primary);">
            <?php echo $months_fr[$month] . ' ' . $year; ?>
        </h2>
        <a href="agent_calendar.php?month=<?php echo $month + 1; ?>&year=<?php echo $year; ?>" class="btn btn-outline btn-sm">Mois Suivant &rarr;</a>
    </div>

    <!-- Grille du calendrier -->
    <div class="calendar-grid">
        <!-- En-têtes des jours -->
        <div class="calendar-day-header">Lun</div>
        <div class="calendar-day-header">Mar</div>
        <div class="calendar-day-header">Mer</div>
        <div class="calendar-day-header">Jeu</div>
        <div class="calendar-day-header">Ven</div>
        <div class="calendar-day-header">Sam</div>
        <div class="calendar-day-header">Dim</div>

        <?php
        // Cellules vides avant le premier jour du mois
        for ($i = 1; $i < $start_day_of_week; $i++) {
            echo '<div class="calendar-day other-month"></div>';
        }

        // Cellules des jours du mois
        for ($day = 1; $day <= $days_in_month; $day++) {
            $is_today = ($day == date('j') && $month == date('n') && $year == date('Y'));
            $today_class = $is_today ? 'today' : '';
            
            echo '<div class="calendar-day ' . $today_class . '">';
            echo '<div class="calendar-day-num">' . $day . '</div>';
            
            // Afficher les rendez-vous s'il y en a pour ce jour
            if (isset($appointments_by_day[$day])) {
                foreach ($appointments_by_day[$day] as $ap) {
                    $time = date('H:i', strtotime($ap['start_time']));
                    $name = sanitize($ap['client_last'] . ' ' . substr($ap['client_first'], 0, 1) . '.');
                    $class = $ap['status'] === 'pending' ? 'event-pending' : 'event-confirmed';
                    $title = $ap['status'] === 'pending' ? 'En attente de validation' : 'Confirmé';
                    
                    echo '<div class="calendar-event ' . $class . '" title="' . $title . '">';
                    echo '<strong>' . $time . '</strong> ' . $name;
                    echo '</div>';
                }
            }
            
            echo '</div>';
        }

        // Cellules vides après le dernier jour pour compléter la semaine si nécessaire
        $total_cells = ($start_day_of_week - 1) + $days_in_month;
        $remaining_cells = 7 - ($total_cells % 7);
        if ($remaining_cells < 7) {
            for ($i = 0; $i < $remaining_cells; $i++) {
                echo '<div class="calendar-day other-month"></div>';
            }
        }
        ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
