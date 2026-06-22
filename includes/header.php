<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$user = get_user();
$notifications = [];
$unread_count = 0;

if ($user) {
    // Récupérer les 5 dernières notifications
    $stmtNotif = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $stmtNotif->execute([$user['id']]);
    $notifications = $stmtNotif->fetchAll();
    
    // Compter les non lues
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmtCount->execute([$user['id']]);
    $unread_count = $stmtCount->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RDV Santé — Plateforme de Prise de Rendez-vous</title>
    <link rel="stylesheet" href="css/style.css">
    <!-- Chart.js pour les graphiques admin -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <header>
        <div class="navbar">
            <a href="index.php" class="nav-brand">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--primary);"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                <span>RDV Santé</span>
            </a>
            
            <?php if ($user): ?>
                <ul class="nav-links">
                    <li><a href="index.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">Accueil</a></li>
                    
                    <?php if ($user['role'] === 'client'): ?>
                        <li><a href="book.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'book.php' ? 'active' : ''; ?>">Prendre RDV</a></li>
                        <li><a href="history.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'history.php' ? 'active' : ''; ?>">Mes RDV</a></li>
                    <?php elseif ($user['role'] === 'agent'): ?>
                        <li><a href="agent_appointments.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'agent_appointments.php' ? 'active' : ''; ?>">Demandes RDV</a></li>
                        <li><a href="agent_schedule.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'agent_schedule.php' ? 'active' : ''; ?>">Mon Planning</a></li>
                        <li><a href="agent_calendar.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'agent_calendar.php' ? 'active' : ''; ?>">Calendrier</a></li>
                    <?php elseif ($user['role'] === 'admin'): ?>
                        <li><a href="admin_dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'admin_dashboard.php' ? 'active' : ''; ?>">Dashboard</a></li>
                        <li><a href="admin_users.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'admin_users.php' ? 'active' : ''; ?>">Utilisateurs</a></li>
                        <li><a href="admin_settings.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'admin_settings.php' ? 'active' : ''; ?>">Paramètres</a></li>
                    <?php endif; ?>
                    
                    <li><a href="profile.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'profile.php' ? 'active' : ''; ?>">Mon Profil</a></li>
                </ul>
                
                <div class="nav-user">
                    <!-- Cloche de Notifications -->
                    <div class="notifications-dropdown">
                        <button id="notif-btn" class="btn btn-outline btn-sm" style="position: relative; border-radius: 9999px; padding: 0.5rem;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                            <?php if ($unread_count > 0): ?>
                                <span class="notif-badge"><?php echo $unread_count; ?></span>
                            <?php endif; ?>
                        </button>
                        <div id="notif-menu" class="notif-menu">
                            <?php if (empty($notifications)): ?>
                                <div class="notif-empty">Aucune notification</div>
                            <?php else: ?>
                                <?php foreach ($notifications as $n): ?>
                                    <div class="notif-item <?php echo !$n['is_read'] ? 'unread' : ''; ?>">
                                        <div><?php echo sanitize($n['message']); ?></div>
                                        <span class="notif-time"><?php echo date('d/m/Y H:i', strtotime($n['created_at'])); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <span class="user-badge <?php echo $user['role']; ?>">
                        <?php echo sanitize($user['first_name'] . ' ' . $user['last_name']); ?> (<?php echo $user['role']; ?>)
                    </span>
                    <a href="logout.php" class="btn btn-danger btn-sm">Déconnexion</a>
                </div>
            <?php else: ?>
                <div class="nav-user">
                    <a href="login.php" class="btn btn-outline btn-sm">Connexion</a>
                    <a href="register.php" class="btn btn-primary btn-sm">Inscription</a>
                </div>
            <?php endif; ?>
        </div>
    </header>
    <main>
    <?php display_flash_messages(); ?>
