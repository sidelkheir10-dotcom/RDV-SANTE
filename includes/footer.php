    </main>
    <footer>
        <p>&copy; <?php echo date('Y'); ?> RDV Santé — Plateforme de Prise de Rendez-vous Médicaux. Tous droits réservés.</p>
    </footer>

    <script>
    // Toggle menu de notifications
    const notifBtn = document.getElementById('notif-btn');
    const notifMenu = document.getElementById('notif-menu');

    if (notifBtn && notifMenu) {
        notifBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            notifMenu.classList.toggle('show');
            
            // Si le menu s'ouvre, marquer toutes les notifications comme lues
            if (notifMenu.classList.contains('show')) {
                fetch('mark_notifications_read.php', {
                    method: 'POST'
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const badge = notifBtn.querySelector('.notif-badge');
                        if (badge) badge.remove();
                        // Enlever la classe unread visuellement
                        document.querySelectorAll('.notif-item.unread').forEach(item => {
                            item.classList.remove('unread');
                        });
                    }
                })
                .catch(err => console.error(err));
            }
        });

        // Fermer le menu si clic en dehors
        document.addEventListener('click', (e) => {
            if (!notifMenu.contains(e.target) && e.target !== notifBtn) {
                notifMenu.classList.remove('show');
            }
        });
    }
    </script>
</body>
</html>
