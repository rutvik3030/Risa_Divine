<?php
// admin/includes/footer.php
?>
    </main> <!-- End Main Content -->

    <!-- Floating Action Button (Mobile) -->
    <button class="btn btn-primary d-md-none position-fixed shadow-lg" style="bottom: 20px; right: 20px; width: 56px; height: 56px; border-radius: 50%; background: var(--accent-blue); border: none; z-index: 1050;">
        <i class="fa-solid fa-plus fa-lg"></i>
    </button>

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Mobile Sidebar Toggle Logic
        document.addEventListener('DOMContentLoaded', () => {
            // If you add a hamburger menu later, this will toggle the sidebar
            const toggleBtn = document.getElementById('sidebarToggle');
            const sidebar = document.querySelector('.sidebar');
            if(toggleBtn) {
                toggleBtn.addEventListener('click', () => sidebar.classList.toggle('show'));
            }
        });
    </script>
</body>
</html>