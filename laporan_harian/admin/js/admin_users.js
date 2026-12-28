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

function toggleExemptFotoDate(formType) {
    const cb = formType === 'add' ? document.getElementById('addExemptFoto') : document.getElementById('editExemptFoto');
    const wrap = formType === 'add' ? document.getElementById('addExemptFotoDateWrap') : document.getElementById('editExemptFotoDateWrap');
    if (wrap && cb) {
        wrap.style.display = cb.checked ? 'block' : 'none';
    }
}

function toggleSiswaFields(formType) {
    const roleSelect = formType === 'add' ? document.getElementById('addRoleSelect') : document.getElementById('editRole');
    const siswaFields = formType === 'add' ? document.getElementById('addSiswaFields') : document.getElementById('editSiswaFields');
    const autoAbsenGroup = formType === 'add' ? document.getElementById('addAutoAbsenGroup') : document.getElementById('editAutoAbsenGroup');
    const exemptFotoGroup = formType === 'add' ? document.getElementById('addExemptFotoGroup') : document.getElementById('editExemptFotoGroup');

    if (!roleSelect) return;
    if (siswaFields) {
        siswaFields.style.display = (roleSelect.value === 'siswa') ? 'block' : 'none';
    }
    if (autoAbsenGroup) {
        autoAbsenGroup.style.display = (roleSelect.value === 'guru') ? 'block' : 'none';
    }
    if (exemptFotoGroup) {
        exemptFotoGroup.style.display = (roleSelect.value === 'guru') ? 'block' : 'none';
    }
}

let resetEditUsernameCheck = null;

function openEditModal(id, username, fullName, role, subject, assignedClass, nip, autoAbsen = 0, exemptFoto = 0, exemptFotoUntil = '') {
    const editModal = document.getElementById('editModal');
    const idEl = document.getElementById('editUserId');
    const userEl = document.getElementById('editUsername');
    const nameEl = document.getElementById('editFullName');
    const roleEl = document.getElementById('editRole');
    const subjEl = document.getElementById('editSubject');
    const classEl = document.getElementById('editAssignedClass');
    const nipEl = document.getElementById('editNip');
    const pwEl = document.getElementById('editPassword');
    const autoAbsenEl = document.getElementById('editAutoAbsen');
    const exemptFotoEl = document.getElementById('editExemptFoto');
    const exemptFotoUntilEl = document.getElementById('editExemptFotoUntil');

    if (idEl) idEl.value = id;
    if (userEl) userEl.value = username;
    if (nameEl) nameEl.value = fullName;
    if (roleEl) roleEl.value = role;
    if (subjEl) subjEl.value = subject || '';
    if (classEl) classEl.value = assignedClass || '';
    if (nipEl) nipEl.value = nip || '';
    if (pwEl) pwEl.value = '';
    if (autoAbsenEl) autoAbsenEl.checked = (Number(autoAbsen) === 1);
    if (exemptFotoEl) exemptFotoEl.checked = (Number(exemptFoto) === 1);
    if (exemptFotoUntilEl) exemptFotoUntilEl.value = exemptFotoUntil || '';

    toggleSiswaFields('edit');
    toggleExemptFotoDate('edit');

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

    if (typeof resetEditUsernameCheck === 'function') {
        resetEditUsernameCheck();
    } else {
        const editFb = document.getElementById('editUsernameFeedback');
        const editSubmitBtn = document.getElementById('editSubmitBtn');
        if (editFb) {
            editFb.style.display = 'none';
            editFb.textContent = '';
        }
        if (editSubmitBtn) {
            editSubmitBtn.disabled = false;
            editSubmitBtn.style.opacity = '';
            editSubmitBtn.style.cursor = '';
        }
    }

    if (editModal) editModal.style.display = 'flex';
}

function closeEditModal() {
    if (typeof resetEditUsernameCheck === 'function') {
        resetEditUsernameCheck();
    }
    const editModal = document.getElementById('editModal');
    if (editModal) editModal.style.display = 'none';
}

function setupRealtimeUsernameCheck(inputId, feedbackId, submitBtnId, getUserIdFn) {
    const input = document.getElementById(inputId);
    const feedback = document.getElementById(feedbackId);
    const submitBtn = document.getElementById(submitBtnId);
    if (!input || !feedback) return null;

    let debounceTimer = null;
    let latestSeq = 0;
    let activeController = null;

    function setSubmitBlocked(blocked) {
        if (!submitBtn) return;
        submitBtn.disabled = blocked;
        submitBtn.style.opacity = blocked ? '0.6' : '';
        submitBtn.style.cursor = blocked ? 'not-allowed' : '';
    }

    function reset() {
        clearTimeout(debounceTimer);
        debounceTimer = null;
        latestSeq++;
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
        feedback.style.display = 'none';
        feedback.textContent = '';
        setSubmitBlocked(false);
    }

    input.addEventListener('input', function () {
        const val = input.value.trim();
        clearTimeout(debounceTimer);
        if (activeController) {
            activeController.abort();
            activeController = null;
        }

        if (val === '') {
            reset();
            return;
        }

        const seq = ++latestSeq;
        feedback.style.display = 'block';
        feedback.style.color = '#64748b';
        feedback.textContent = 'Memeriksa ketersediaan username...';

        debounceTimer = setTimeout(() => {
            const params = new URLSearchParams({ username: val });
            if (window.CURRENT_SCHOOL_ID) {
                params.append('school_id', window.CURRENT_SCHOOL_ID);
            }
            const uid = typeof getUserIdFn === 'function' ? getUserIdFn() : '';
            if (uid) {
                params.append('user_id', uid);
            }

            const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            activeController = controller;

            fetch('../../api/check_username.php?' + params.toString(), {
                credentials: 'same-origin',
                signal: controller ? controller.signal : undefined
            })
                .then(res => res.json())
                .then(data => {
                    if (seq !== latestSeq || input.value.trim() !== val) return;
                    activeController = null;
                    if (data.exists) {
                        feedback.style.display = 'block';
                        feedback.style.color = '#dc2626';
                        feedback.textContent = data.message || 'Username sudah digunakan di sistem!';
                        setSubmitBlocked(true);
                    } else {
                        feedback.style.display = 'block';
                        feedback.style.color = '#059669';
                        feedback.textContent = 'Username tersedia.';
                        setSubmitBlocked(false);
                    }
                })
                .catch(err => {
                    if (err && err.name === 'AbortError') return;
                    if (seq !== latestSeq) return;
                    activeController = null;
                    feedback.style.display = 'none';
                    setSubmitBlocked(false);
                });
        }, 300);
    });

    return reset;
}

document.addEventListener('DOMContentLoaded', () => {
    window.addEventListener('click', function (event) {
        const modal = document.getElementById('deleteModal');
        const editModal = document.getElementById('editModal');

        if (event.target === modal) closeModal();
        if (event.target === editModal) closeEditModal();
    });

    setupRealtimeUsernameCheck('addUsername', 'addUsernameFeedback', 'addSubmitBtn', null);
    resetEditUsernameCheck = setupRealtimeUsernameCheck('editUsername', 'editUsernameFeedback', 'editSubmitBtn', () => {
        const el = document.getElementById('editUserId');
        return el ? el.value : '';
    });
});
