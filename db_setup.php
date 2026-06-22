<?php
// Script d'installation et de peuplement de la base de données
$host = '127.0.0.1';
$port = '3306';
$user = 'root';
$pass = '';

try {
    // Connexion initiale sans base pour créer la base de données
    $pdo = new PDO("mysql:host=$host;port=$port", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "Connexion réussie au serveur de base de données.\n";
    
    // Lire et exécuter schema.sql
    $schemaFile = __DIR__ . '/schema.sql';
    if (!file_exists($schemaFile)) {
        die("Erreur: Le fichier schema.sql est introuvable.\n");
    }
    
    $sql = file_get_contents($schemaFile);
    $pdo->exec($sql);
    echo "Structure de la base de données initialisée avec succès.\n";
    
    // Se reconnecter à la base de données rdv_sante
    $pdo->exec("USE `rdv_sante`");
    
    // Nettoyer les tables existantes (pour éviter les doublons au ré-exécution)
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
    $pdo->exec("TRUNCATE TABLE `notifications`;");
    $pdo->exec("TRUNCATE TABLE `appointments`;");
    $pdo->exec("TRUNCATE TABLE `availabilities`;");
    $pdo->exec("TRUNCATE TABLE `users`;");
    $pdo->exec("TRUNCATE TABLE `settings`;");
    $pdo->exec("TRUNCATE TABLE `service_settings`;");
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
    echo "Tables nettoyées.\n";
    
    // Insérer les utilisateurs (Administrateurs, Agents, Clients)
    $users = [
        [
            'email' => 'admin@rdv.fr',
            'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
            'first_name' => 'Jean-Luc',
            'last_name' => 'Admin',
            'role' => 'admin',
            'specialty' => null
        ],
        [
            'email' => 'agent1@rdv.fr',
            'password_hash' => password_hash('agent123', PASSWORD_DEFAULT),
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'role' => 'agent',
            'specialty' => 'Généraliste'
        ],
        [
            'email' => 'agent2@rdv.fr',
            'password_hash' => password_hash('agent123', PASSWORD_DEFAULT),
            'first_name' => 'Marie',
            'last_name' => 'Martin',
            'role' => 'agent',
            'specialty' => 'Dentiste'
        ],
        [
            'email' => 'agent3@rdv.fr',
            'password_hash' => password_hash('agent123', PASSWORD_DEFAULT),
            'first_name' => 'Pierre',
            'last_name' => 'Durand',
            'role' => 'agent',
            'specialty' => 'Cardiologue'
        ],
        [
            'email' => 'client1@rdv.fr',
            'password_hash' => password_hash('client123', PASSWORD_DEFAULT),
            'first_name' => 'Alice',
            'last_name' => 'Bernard',
            'role' => 'client',
            'specialty' => null
        ],
        [
            'email' => 'client2@rdv.fr',
            'password_hash' => password_hash('client123', PASSWORD_DEFAULT),
            'first_name' => 'Bob',
            'last_name' => 'Petit',
            'role' => 'client',
            'specialty' => null
        ]
    ];
    
    $stmtUser = $pdo->prepare("INSERT INTO `users` (email, password_hash, first_name, last_name, role, specialty) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($users as $u) {
        $stmtUser->execute([$u['email'], $u['password_hash'], $u['first_name'], $u['last_name'], $u['role'], $u['specialty']]);
    }
    echo "Utilisateurs insérés.\n";
    
    // Récupérer les IDs des agents pour insérer les disponibilités
    $stmtIds = $pdo->query("SELECT id, email FROM users WHERE role = 'agent'");
    $agentIds = [];
    while ($row = $stmtIds->fetch(PDO::FETCH_ASSOC)) {
        $agentIds[$row['email']] = $row['id'];
    }
    
    // Disponibilités par défaut
    // day_of_week: 1=Lundi, 2=Mardi, 3=Mercredi, 4=Jeudi, 5=Vendredi
    $availabilities = [
        // Jean Dupont (Généraliste, agent1)
        [
            'agent_id' => $agentIds['agent1@rdv.fr'],
            'day_of_week' => 1, // Lundi
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'slot_duration' => 30
        ],
        [
            'agent_id' => $agentIds['agent1@rdv.fr'],
            'day_of_week' => 1, // Lundi
            'start_time' => '14:00:00',
            'end_time' => '17:00:00',
            'slot_duration' => 30
        ],
        [
            'agent_id' => $agentIds['agent1@rdv.fr'],
            'day_of_week' => 2, // Mardi
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'slot_duration' => 30
        ],
        [
            'agent_id' => $agentIds['agent1@rdv.fr'],
            'day_of_week' => 4, // Jeudi
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'slot_duration' => 30
        ],
        // Marie Martin (Dentiste, agent2)
        [
            'agent_id' => $agentIds['agent2@rdv.fr'],
            'day_of_week' => 3, // Mercredi
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'slot_duration' => 45
        ],
        [
            'agent_id' => $agentIds['agent2@rdv.fr'],
            'day_of_week' => 3, // Mercredi
            'start_time' => '14:00:00',
            'end_time' => '18:00:00',
            'slot_duration' => 45
        ],
        [
            'agent_id' => $agentIds['agent2@rdv.fr'],
            'day_of_week' => 5, // Vendredi
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'slot_duration' => 45
        ],
        // Pierre Durand (Cardiologue, agent3)
        [
            'agent_id' => $agentIds['agent3@rdv.fr'],
            'day_of_week' => 1, // Lundi
            'start_time' => '14:00:00',
            'end_time' => '18:00:00',
            'slot_duration' => 60
        ],
        [
            'agent_id' => $agentIds['agent3@rdv.fr'],
            'day_of_week' => 4, // Jeudi
            'start_time' => '09:00:00',
            'end_time' => '13:00:00',
            'slot_duration' => 60
        ]
    ];
    
    $stmtAvail = $pdo->prepare("INSERT INTO `availabilities` (agent_id, day_of_week, start_time, end_time, slot_duration) VALUES (?, ?, ?, ?, ?)");
    foreach ($availabilities as $av) {
        $stmtAvail->execute([$av['agent_id'], $av['day_of_week'], $av['start_time'], $av['end_time'], $av['slot_duration']]);
    }
    echo "Disponibilités initiales des agents insérées.\n";
    
    // Insérer quelques rendez-vous existants pour le test
    // Récupérer ID des clients
    $stmtClients = $pdo->query("SELECT id, email FROM users WHERE role = 'client'");
    $clientIds = [];
    while ($row = $stmtClients->fetch(PDO::FETCH_ASSOC)) {
        $clientIds[$row['email']] = $row['id'];
    }
    
    // Calculer une date (par exemple, le lundi prochain)
    $nextMonday = date('Y-m-d', strtotime('next monday'));
    $nextWednesday = date('Y-m-d', strtotime('next monday + 2 days'));
    
    $appointments = [
        [
            'client_id' => $clientIds['client1@rdv.fr'],
            'agent_id' => $agentIds['agent1@rdv.fr'],
            'date' => $nextMonday,
            'start_time' => '09:00:00',
            'end_time' => '09:30:00',
            'status' => 'confirmed',
            'priority' => 'normal',
            'notes' => 'Première consultation de contrôle'
        ],
        [
            'client_id' => $clientIds['client2@rdv.fr'],
            'agent_id' => $agentIds['agent2@rdv.fr'],
            'date' => $nextWednesday,
            'start_time' => '10:30:00',
            'end_time' => '11:15:00',
            'status' => 'pending',
            'priority' => 'urgent',
            'notes' => 'Rage de dent sévère'
        ]
    ];
    
    $stmtApp = $pdo->prepare("INSERT INTO `appointments` (client_id, agent_id, date, start_time, end_time, status, priority, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($appointments as $ap) {
        $stmtApp->execute([$ap['client_id'], $ap['agent_id'], $ap['date'], $ap['start_time'], $ap['end_time'], $ap['status'], $ap['priority'], $ap['notes']]);
    }
    echo "Rendez-vous de test insérés.\n";
    
    // Insérer les réglages généraux par défaut
    $default_settings = [
        ['prioritize_urgent', '1', 'Prioriser les rendez-vous urgents en haut de la liste (1 = Oui, 0 = Non)'],
        ['limit_pending_rdv', '0', 'Limiter à un seul rendez-vous en attente par client (1 = Oui, 0 = Non)'],
        ['jwt_lifetime', '7200', 'Durée de validité de la session JWT (en secondes)'],
        ['min_cancel_delay', '24', 'Délai d\'annulation/modification minimum requis (en heures)'],
        ['password_min_length', '6', 'Longueur minimale des mots de passe (nombre de caractères)'],
        ['password_complexity', '0', 'Exiger des caractères complexes (chiffres, majuscules, spéciaux) (1 = Oui, 0 = Non)']
    ];
    
    $stmtSet = $pdo->prepare("INSERT INTO `settings` (setting_key, setting_value, description) VALUES (?, ?, ?)");
    foreach ($default_settings as $s) {
        $stmtSet->execute($s);
    }
    echo "Réglages généraux insérés.\n";
    
    // Insérer les durées par défaut par service (spécialité)
    $default_services = [
        ['Généraliste', 30],
        ['Dentiste', 45],
        ['Cardiologue', 60]
    ];
    
    $stmtServ = $pdo->prepare("INSERT INTO `service_settings` (service_name, slot_duration) VALUES (?, ?)");
    foreach ($default_services as $srv) {
        $stmtServ->execute($srv);
    }
    echo "Services et durées de créneaux insérés.\n";
    
    echo "\n=== INITIALISATION RÉUSSIE ===\n";
    echo "Identifiants de test :\n";
    echo "- Administrateur : admin@rdv.fr / admin123\n";
    echo "- Agent 1 (Généraliste) : agent1@rdv.fr / agent123\n";
    echo "- Agent 2 (Dentiste) : agent2@rdv.fr / agent123\n";
    echo "- Agent 3 (Cardiologue) : agent3@rdv.fr / agent123\n";
    echo "- Client 1 : client1@rdv.fr / client123\n";
    echo "- Client 2 : client2@rdv.fr / client123\n";
    
} catch (PDOException $e) {
    die("Erreur PDO: " . $e->getMessage() . "\n");
}
