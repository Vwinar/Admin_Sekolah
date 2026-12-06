/**
 * Common Admin Sidebar Toggle for Eduvay Laporan Harian
 */
document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const dashboardLayout = document.querySelector('.dashboard-layout');

    if (!dashboardLayout) return;

    // Restore state from localStorage
    const sidebarState = localStorage.getItem('sidebarCollapsed');
    if (sidebarState === 'true') {
        dashboardLayout.classList.add('sidebar-collapsed');
        if (sidebarToggle) sidebarToggle.classList.add('active');
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            dashboardLayout.classList.toggle('sidebar-collapsed');
            sidebarToggle.classList.toggle('active');

            const isCollapsed = dashboardLayout.classList.contains('sidebar-collapsed');
            localStorage.setItem('sidebarCollapsed', isCollapsed);
        });
    }

    // Close sidebar on mobile when clicking outside
    document.addEventListener('click', function (event) {
        if (window.innerWidth <= 768 && sidebar && sidebarToggle) {
            if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                    dashboardLayout.classList.add('sidebar-collapsed');
                    sidebarToggle.classList.add('active');
                    localStorage.setItem('sidebarCollapsed', 'true');
                }
            }
        }
    });
});
