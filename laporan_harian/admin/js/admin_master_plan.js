/**
 * Admin Master Plan Handlers for Eduvay Laporan Harian
 */

function switchTab(tabName, evt) {
    const tabRooms = document.getElementById('tab-rooms');
    const tabDocs = document.getElementById('tab-documents');
    if (tabRooms) tabRooms.style.display = 'none';
    if (tabDocs) tabDocs.style.display = 'none';
    
    document.querySelectorAll('.nav-tab').forEach(el => el.classList.remove('active'));

    const targetTab = document.getElementById('tab-' + tabName);
    if (targetTab) targetTab.style.display = 'block';
    if (evt && evt.target) evt.target.classList.add('active');
}

function openRoomModal(mode, data = null) {
    const modal = document.getElementById('roomModal');
    const title = document.getElementById('roomModalTitle');
    const action = document.getElementById('roomAction');
    const idInput = document.getElementById('roomId');
    const nameInput = document.getElementById('roomName');
    const catInput = document.getElementById('roomCategory');
    const areaInput = document.getElementById('roomArea');
    const condInput = document.getElementById('roomCondition');
    const picInput = document.getElementById('roomPic');
    const notesInput = document.getElementById('roomNotes');
    const existingPhoto = document.getElementById('existingPhoto');

    if (modal) modal.style.display = 'block';
    if (mode === 'add') {
        if (title) title.innerText = 'Tambah Ruangan';
        if (action) action.value = 'add_room';
        if (idInput) idInput.value = '';
        if (nameInput) nameInput.value = '';
        if (picInput) picInput.value = '';
        if (notesInput) notesInput.value = '';
        if (areaInput) areaInput.value = '';
    } else if (data) {
        if (title) title.innerText = 'Edit Ruangan';
        if (action) action.value = 'edit_room';
        if (idInput) idInput.value = data.id || '';
        if (nameInput) nameInput.value = data.name || '';
        if (catInput) catInput.value = data.category || '';
        if (areaInput) areaInput.value = data.area || '';
        if (condInput) condInput.value = data.condition || '';
        if (picInput) picInput.value = data.pic || '';
        if (notesInput) notesInput.value = data.notes || '';
        if (existingPhoto) existingPhoto.value = data.photo_path || '';
    }
}

function openNeedModal() {
    const modal = document.getElementById('needModal');
    if (modal) modal.style.display = 'block';
}

function openDocModal() {
    const modal = document.getElementById('docModal');
    if (modal) modal.style.display = 'block';
}

document.addEventListener('DOMContentLoaded', () => {
    // File size limit check
    document.querySelectorAll('input[type="file"]').forEach(input => {
        input.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                const maxSizeBytes = 1.5 * 1024 * 1024;
                if (file.size > maxSizeBytes) {
                    alert('Ukuran file terlalu besar! Maksimal ukuran file adalah 1.5 MB. Silakan kompres atau pilih file yang lebih kecil.');
                    this.value = '';
                }
            }
        });
    });

    // Close modals when clicking outside
    window.addEventListener('click', function (event) {
        if (event.target && event.target.classList.contains('modal')) {
            event.target.style.display = "none";
        }
    });
});
