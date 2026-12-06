/**
 * School Management Handlers for Eduvay Superadmin
 */
function confirmDelete(id, code, name) {
    const nameEl = document.getElementById('deleteSchoolName');
    const idEl   = document.getElementById('deleteSchoolId');
    const modal  = document.getElementById('deleteModal');
    if (nameEl) nameEl.textContent = name + ' (' + code + ')';
    if (idEl)   idEl.value = id;
    if (modal)  modal.classList.add('show');
}

function closeModal() {
    const modal = document.getElementById('deleteModal');
    if (modal) modal.classList.remove('show');
}

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('deleteModal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
    }
});
