        </main>

        <footer class="admin-footer">
            <p style="margin: 0;">&copy; <?= date('Y') ?> Heritage Cottage Hotel. Staff Management Panel. Confidential.</p>
        </footer>
    </div><!-- /.admin-shell -->

    <script>
    function toggleAdminSidebar(forceOpen) {
        var sidebar = document.getElementById('adminSidebar');
        var overlay = document.getElementById('adminSidebarOverlay');
        var toggleBtn = document.getElementById('mobileSidebarToggle');
        if (!sidebar || !overlay) return;

        var isOpen = sidebar.classList.contains('is-open');
        var shouldOpen = (typeof forceOpen === 'boolean') ? forceOpen : !isOpen;

        if (shouldOpen) {
            sidebar.classList.add('is-open');
            overlay.classList.add('is-open');
        } else {
            sidebar.classList.remove('is-open');
            overlay.classList.remove('is-open');
        }

        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var toggleBtn = document.getElementById('mobileSidebarToggle');
        var overlay = document.getElementById('adminSidebarOverlay');

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleAdminSidebar();
            });
        }

        if (overlay) {
            overlay.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleAdminSidebar(false);
            });
        }

        var navLinks = document.querySelectorAll('#adminSidebar .nav-link');
        navLinks.forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 768) {
                    toggleAdminSidebar(false);
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                toggleAdminSidebar(false);
            }
        });
    });
    </script>
    <script src="../animations.js?v=2" defer></script>
</body>
</html>
