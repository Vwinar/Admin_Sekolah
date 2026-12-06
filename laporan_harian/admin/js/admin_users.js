/**
 * User Management Handlers for Eduvay Laporan Harian
 */

function confirmDelete(id, name) {
    const modal = document.getElementById('deleteModal');
    const deleteUserIdInput = document.getElementById('deleteUserId');
    const deleteUserNameDisplay = document.getElementById('deleteUserName');

    if (deleteUserIdInput) deleteUserIdInput.value = id;
    if (deleteUserNameDisplay) deleteUserNameDisplay.textContent = name;
    if (modal) modal.style.display = 'flex';
}

function closeModal() {
    const modal = document.getElementById('deleteModal');
    if (modal) modal.style.display = 'none';
}

function toggleSiswaFields(formType) {
    const roleSelect = formType === 'add' ? document.getElementById('addRoleSelect') : document.getElementById('editRole');
    const siswaFields = formType === 'add' ? document.getElementById('addSiswaFields') : document.getElementById('editSiswaFields');

    if (!roleSelect || !siswaFields) return;
    siswaFields.style.display = (roleSelect.value === 'siswa') ? 'block' : 'none';
}

function openEditModal(id, username, fullName, role, subject, assignedClass, nip) {
    const editModal = document.getElementById('editModal');
    const idEl = document.getElementById('editUserId');
    const userEl = document.getElementById('editUsername');
    const nameEl = document.getElementById('editFullName');
    const roleEl = document.getElementById('editRole');
    const subjEl = document.getElementById('editSubject');
    const classEl = document.getElementById('editAssignedClass');
    const nipEl = document.getElementById('editNip');
    const pwEl = document.getElementById('editPassword');

    if (idEl) idEl.value = id;
    if (userEl) userEl.value = username;
    if (nameEl) nameEl.value = fullName;
    if (roleEl) roleEl.value = role;
    if (subjEl) subjEl.value = subject || '';
    if (classEl) classEl.value = assignedClass || '';
    if (nipEl) nipEl.value = nip || '';
    if (pwEl) pwEl.value = '';

    toggleSiswaFields('edit');

    if (role === 'siswa') {
        const genderL = document.getElementById('editGenderL');
        const genderP = document.getElementById('editGenderP');
        if (genderL) genderL.checked = false;
        if (genderP) genderP.checked = false;

        document.querySelectorAll('.edit-ekstra').forEach(cb => cb.checked = false);

        fetch('../utils/get_student_data.php?name=' + encodeURIComponent(fullName) + '&class=' + encodeURIComponent(assignedClass))
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.gender === 'Laki-laki' && genderL) genderL.checked = true;
                    if (data.gender === 'Perempuan' && genderP) genderP.checked = true;

                    if (data.activities && data.activities.length > 0) {
                        data.activities.forEach(activity => {
                            document.querySelectorAll('.edit-ekstra').forEach(cb => {
                                if (cb.value === activity) cb.checked = true;
                            });
                        });
                    }
                }
            })
            .catch(error => console.error('Error fetching student data:', error));
    }

    if (editModal) editModal.style.display = 'flex';
}

function closeEditModal() {
    const editModal = document.getElementById('editModal');
    if (editModal) editModal.style.display = 'none';
}

document.addEventListener('DOMContentLoaded', () => {
    window.addEventListener('click', function (event) {
        const modal = document.getElementById('deleteModal');
        const editModal = document.getElementById('editModal');

        if (event.target === modal) closeModal();
        if (event.target === editModal) closeEditModal();
    });
});
