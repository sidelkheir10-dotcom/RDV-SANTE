<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_role('admin');
$user = get_user();

$error = '';
$success = '';

// Mettre à jour le rôle ou la spécialité d'un utilisateur (CRUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $edit_user_id = (int)$_POST['user_id'];
    $role = sanitize($_POST['role'] ?? 'client');
    $specialty = sanitize($_POST['specialty'] ?? '');
    
    // Empêcher l'admin de se rétrograder lui-même
    if ($edit_user_id === $user['id']) {
        $error = "Vous ne pouvez pas modifier votre propre rôle d'administrateur.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE users SET role = ?, specialty = ? WHERE id = ?");
            $stmt->execute([$role, !empty($specialty) ? $specialty : null, $edit_user_id]);
            
            // Envoyer une notification à l'utilisateur
            add_notification($edit_user_id, "Votre profil a été mis à jour par l'administrateur (Nouveau rôle : {$role}).");
            
            set_flash_message('success', 'Utilisateur mis à jour avec succès.');
            header('Location: admin_users.php');
            exit;
        } catch (PDOException $e) {
            $error = "Erreur lors de la mise à jour : " . $e->getMessage();
        }
    }
}

// Supprimer un utilisateur
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $delete_user_id = (int)$_POST['user_id'];
    
    if ($delete_user_id === $user['id']) {
        $error = "Vous ne pouvez pas vous supprimer vous-même.";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$delete_user_id]);
            
            set_flash_message('success', 'Utilisateur supprimé avec succès.');
            header('Location: admin_users.php');
            exit;
        } catch (PDOException $e) {
            $error = "Erreur lors de la suppression : " . $e->getMessage();
        }
    }
}

// Récupérer la liste de tous les utilisateurs (US-04)
$stmt = $pdo->query("SELECT * FROM users ORDER BY role ASC, last_name ASC");
$all_users = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card" style="padding: 2.5rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid var(--border); padding-bottom: 0.5rem; margin-bottom: 1.5rem;">
        <h2 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text);">Gestion des Utilisateurs</h2>
        <a href="admin_settings.php?tab=rgpd" class="btn btn-outline btn-sm" style="font-size: 0.85rem;">Outils RGPD (Export & Oubli) &rarr;</a>
    </div>
    
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Utilisateur</th>
                    <th>Email</th>
                    <th>Date d'inscription</th>
                    <th>Rôle</th>
                    <th>Spécialité (si agent)</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_users as $u): ?>
                    <tr>
                        <td style="font-weight: 600;"><?php echo sanitize($u['last_name'] . ' ' . $u['first_name']); ?></td>
                        <td><?php echo sanitize($u['email']); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($u['created_at'])); ?></td>
                        <td>
                            <form action="admin_users.php" method="POST" style="display: flex; gap: 0.5rem; align-items: center; margin: 0;">
                                <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                
                                <select name="role" class="form-control" style="width: auto; padding: 0.25rem 0.5rem; height: 32px;" <?php echo $u['id'] === $user['id'] ? 'disabled' : ''; ?>>
                                    <option value="client" <?php echo $u['role'] === 'client' ? 'selected' : ''; ?>>Client</option>
                                    <option value="agent" <?php echo $u['role'] === 'agent' ? 'selected' : ''; ?>>Agent (Praticien)</option>
                                    <option value="admin" <?php echo $u['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                </select>
                        </td>
                        <td>
                            <input type="text" name="specialty" class="form-control" style="max-width: 150px; padding: 0.25rem 0.5rem; height: 32px;" placeholder="Ex: Dentiste" value="<?php echo sanitize($u['specialty'] ?? ''); ?>" <?php echo $u['role'] !== 'agent' ? 'disabled' : ''; ?> id="spec-input-<?php echo $u['id']; ?>">
                        </td>
                        <td>
                            <div style="display: flex; gap: 0.5rem;">
                                <?php if ($u['id'] !== $user['id']): ?>
                                    <button type="submit" name="update_user" class="btn btn-secondary btn-sm" style="padding: 0.35rem 0.7rem;">Sauver</button>
                                    </form> <!-- fermeture du form d'édition -->
                                    
                                    <form action="admin_users.php" method="POST" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cet utilisateur définitivement ?');" style="margin: 0;">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <button type="submit" name="delete_user" class="btn btn-danger btn-sm" style="padding: 0.35rem 0.7rem;">Supprimer</button>
                                    </form>
                                <?php else: ?>
                                    </form>
                                    <span style="color: var(--text-muted); font-size: 0.85rem;">(Vous-même)</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Activer/désactiver l'input spécialité dynamiquement en fonction du rôle sélectionné
document.querySelectorAll('select[name="role"]').forEach(select => {
    select.addEventListener('change', function() {
        const userId = this.closest('form').querySelector('input[name="user_id"]').value;
        const specInput = document.getElementById('spec-input-' + userId);
        if (specInput) {
            specInput.disabled = (this.value !== 'agent');
            if (this.value !== 'agent') {
                specInput.value = '';
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
