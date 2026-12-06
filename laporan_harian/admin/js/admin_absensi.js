/**
 * Admin Absensi Handlers for Eduvay Absen App
 */

// Mobile menu toggle & Desktop sidebar toggle
document.addEventListener('DOMContentLoaded', () => {
    const menuToggle = document.getElementById('menu-toggle');
    if (menuToggle) {
        menuToggle.addEventListener('click', function () {
            const menu = document.getElementById('sidebar-menu');
            const bottomMenu = document.getElementById('sidebar-bottom');
            
            if (menu) {
                menu.classList.toggle('hidden');
                menu.classList.toggle('block');
            }
            if (bottomMenu) {
                bottomMenu.classList.toggle('hidden');
                bottomMenu.classList.toggle('block');
            }
        });
    }

    // Desktop sidebar toggle with localStorage persistence
    const desktopToggle = document.getElementById('desktop-sidebar-toggle');
    const appLayout = document.getElementById('app-layout');
    
    if (localStorage.getItem('sidebar-collapsed') === 'true' && appLayout) {
        appLayout.classList.add('sidebar-hidden');
    }
    
    if (desktopToggle && appLayout) {
        desktopToggle.addEventListener('click', function() {
            appLayout.classList.toggle('sidebar-hidden');
            const isCollapsed = appLayout.classList.contains('sidebar-hidden');
            localStorage.setItem('sidebar-collapsed', isCollapsed);
        });
    }
});

// Modal triggers animate classes helpers
function animateShowModal(modalId) {
    const modal = document.getElementById(modalId);
    const container = document.getElementById(modalId + 'Container');
    if (!modal || !container) return;
    
    modal.classList.remove('hidden');
    setTimeout(() => {
        container.classList.remove('scale-95', 'opacity-0');
        container.classList.add('scale-100', 'opacity-100');
    }, 50);
}

function animateHideModal(modalId) {
    const modal = document.getElementById(modalId);
    const container = document.getElementById(modalId + 'Container');
    if (!modal || !container) return;
    
    container.classList.remove('scale-100', 'opacity-100');
    container.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 180);
}

// Database reset triggers
function showConfirmDialog() {
    animateShowModal('confirmDialog');
}

function hideConfirmDialog() {
    animateHideModal('confirmDialog');
}

function submitPostWithCsrf(actionUrl) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = actionUrl;
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'csrf_token';
    input.value = window.CSRF_TOKEN || '';
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}

function proceedToReset() {
    submitPostWithCsrf('reset_absensi_data.php');
}

// Uploads clear triggers
function showUploadsConfirmDialog() {
    animateShowModal('uploadsConfirmDialog');
}

function hideUploadsConfirmDialog() {
    animateHideModal('uploadsConfirmDialog');
}

function proceedToClearUploads() {
    submitPostWithCsrf('clear_uploads_absensi.php');
}
