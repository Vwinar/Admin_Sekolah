/**
 * Reset Password & Account Recovery Handlers for Eduvay Superadmin
 */
let currentRole = 'all';
let editUsernameState = { original: '', available: true, checking: false };
let createUsernameState = { available: true, checking: false };

function filterRole(role, chip) {
    currentRole = role;
    document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
    chip.classList.add('active');
    applyFilters();
}

function filterUsers(q) { applyFilters(q); }

function applyFilters(q) {
    q = q || document.querySelector('.search-input')?.value || '';
    const ql = q.toLowerCase();
    document.querySelectorAll('.user-item').forEach(item => {
        const nameMatch = (item.dataset.name || '').includes(ql)
            || (item.dataset.username || '').includes(ql)
            || (item.dataset.school || '').includes(ql);
        const roleMatch = currentRole === 'all' || item.dataset.role === currentRole;
        item.style.display = (nameMatch && roleMatch) ? '' : 'none';
    });
}

function selectUser(fullname, username, role, schoolName, schoolCode, userId) {
    // Highlight selected
    document.querySelectorAll('.user-item').forEach(i => i.classList.remove('selected'));
    if (window.event && window.event.currentTarget) {
        window.event.currentTarget.classList.add('selected');
    }

    // Update display
    const nameEl   = document.getElementById('selectedName');
    const metaEl   = document.getElementById('selectedMeta');
    const avEl     = document.getElementById('selectedAvatar');
    const dispEl   = document.getElementById('selectedUserDisplay');
    const holderEl = document.getElementById('placeholderMsg');
    const formEl   = document.getElementById('resetForm');

    if (nameEl) nameEl.textContent = fullname;
    if (metaEl) metaEl.textContent = `@${username} · ${schoolName} · ${role}`;
    if (avEl) {
        avEl.className = 'avatar-circle ' + ({'admin':'av-admin','guru':'av-guru','siswa':'av-siswa'}[role] || 'av-guru');
        avEl.textContent = fullname.charAt(0).toUpperCase();
    }

    if (dispEl)   dispEl.classList.add('visible');
    if (holderEl) holderEl.style.display = 'none';
    if (formEl)   formEl.style.display = 'block';

    // Fill fields
    const fCode = document.getElementById('f_school_code');
    const fId   = document.getElementById('f_user_id');
    const fUser = document.getElementById('f_display_username');

    if (fCode) fCode.value = schoolCode;
    if (fId)   fId.value = userId;
    if (fUser) {
        fUser.value = username;
        fUser.dataset.original = username;
    }

    editUsernameState = { original: username, available: true, checking: false };
    const uMsg = document.getElementById('editUsernameMsg');
    if (uMsg) uMsg.textContent = '';

    // Clear passwords
    const pw  = document.getElementById('newPassword');
    const cpw = document.getElementById('confirmPassword');
    if (pw)  pw.value = '';
    if (cpw) cpw.value = '';

    const bar  = document.getElementById('strengthBar');
    const txt  = document.getElementById('strengthText');
    const msg  = document.getElementById('matchMsg');

    if (bar) bar.style.width = '0';
    if (txt) txt.textContent = '';
    if (msg) msg.textContent = '';
    validateResetForm();
}

function checkStrength(val) {
    const bar  = document.getElementById('strengthBar');
    const text = document.getElementById('strengthText');
    if (!bar || !text) return;

    if (!val) {
        bar.style.width = '0';
        text.textContent = '';
        checkMatch();
        return;
    }

    let score = 0;
    if (val.length >= 6)  score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    const colors = ['var(--negative)', 'var(--warning)', 'var(--warning)', 'var(--positive)', 'var(--positive)'];
    const labels = ['Sangat Lemah', 'Lemah', 'Cukup', 'Kuat', 'Sangat Kuat'];
    bar.style.width = (score * 20) + '%';
    bar.style.background = colors[score - 1] || 'var(--negative)';
    text.textContent = val ? (labels[score - 1] || 'Sangat Lemah') : '';
    text.style.color = colors[score - 1] || 'var(--negative)';
    checkMatch();
}

function checkMatch() {
    const pwEl  = document.getElementById('newPassword');
    const cpwEl = document.getElementById('confirmPassword');
    const msg   = document.getElementById('matchMsg');
    if (!pwEl || !cpwEl || !msg) return;

    const pw  = pwEl.value;
    const cpw = cpwEl.value;

    if (!pw && !cpw) {
        msg.textContent = '';
    } else if (pw === cpw && pw.length >= 6) {
        msg.textContent = 'Password cocok';
        msg.style.color = 'var(--positive)';
    } else {
        msg.textContent = pw !== cpw ? 'Password tidak cocok' : 'Minimal 6 karakter';
        msg.style.color = 'var(--negative)';
    }
    validateResetForm();
}

function validateResetForm() {
    const btn   = document.getElementById('submitBtn');
    const fUser = document.getElementById('f_display_username');
    const pwEl  = document.getElementById('newPassword');
    const cpwEl = document.getElementById('confirmPassword');
    if (!btn || !fUser || !pwEl || !cpwEl) return;

    const newU = fUser.value.trim();
    const origU = editUsernameState.original || '';
    const usernameChanged = newU !== origU;
    const usernameFormatOk = newU.length >= 3 && !/\s/.test(newU);

    const pw = pwEl.value;
    const cpw = cpwEl.value;
    const passwordEntered = pw.length > 0 || cpw.length > 0;
    const passwordValid = !passwordEntered || (pw.length >= 6 && pw === cpw);

    const hasValidChange = (usernameChanged || passwordEntered)
        && usernameFormatOk
        && editUsernameState.available
        && !editUsernameState.checking
        && passwordValid;

    btn.disabled = !hasValidChange;
}

function setupSuperadminUsernameChecks() {
    const editInput = document.getElementById('f_display_username');
    const editMsg   = document.getElementById('editUsernameMsg');
    if (editInput && editMsg) {
        let timer = null;
        let seq = 0;
        editInput.addEventListener('input', function () {
            const val = editInput.value.trim();
            clearTimeout(timer);

            if (val === editUsernameState.original) {
                editUsernameState.available = true;
                editUsernameState.checking = false;
                editMsg.textContent = '';
                validateResetForm();
                return;
            }
            if (val.length < 3 || /\s/.test(val)) {
                editUsernameState.available = false;
                editUsernameState.checking = false;
                editMsg.textContent = 'Minimal 3 karakter dan tanpa spasi.';
                editMsg.style.color = 'var(--negative)';
                validateResetForm();
                return;
            }

            const curSeq = ++seq;
            editUsernameState.checking = true;
            editMsg.textContent = 'Memeriksa ketersediaan username...';
            editMsg.style.color = 'var(--muted)';
            validateResetForm();

            timer = setTimeout(() => {
                const params = new URLSearchParams({
                    username: val,
                    school_id: document.getElementById('f_school_code')?.value || '',
                    user_id: document.getElementById('f_user_id')?.value || ''
                });
                fetch('../api/check_username.php?' + params.toString(), { credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(data => {
                        if (curSeq !== seq) return;
                        editUsernameState.checking = false;
                        editUsernameState.available = !data.exists;
                        editMsg.textContent = data.exists ? (data.message || 'Username sudah digunakan!') : 'Username tersedia.';
                        editMsg.style.color = data.exists ? 'var(--negative)' : 'var(--positive)';
                        validateResetForm();
                    })
                    .catch(() => {
                        if (curSeq !== seq) return;
                        editUsernameState.checking = false;
                        editUsernameState.available = true;
                        editMsg.textContent = '';
                        validateResetForm();
                    });
            }, 300);
        });
    }

    const createInput = document.getElementById('createAdminUsername');
    const createMsg   = document.getElementById('createAdminUsernameMsg');
    const createBtn   = document.getElementById('createAdminBtn');
    if (createInput && createMsg) {
        let timer = null;
        let seq = 0;
        createInput.addEventListener('input', function () {
            const val = createInput.value.trim();
            clearTimeout(timer);

            if (!val) {
                createUsernameState = { available: true, checking: false };
                createMsg.textContent = '';
                if (createBtn) createBtn.disabled = false;
                return;
            }
            if (val.length < 3 || /\s/.test(val)) {
                createUsernameState = { available: false, checking: false };
                createMsg.textContent = 'Minimal 3 karakter dan tanpa spasi.';
                createMsg.style.color = 'var(--negative)';
                if (createBtn) createBtn.disabled = true;
                return;
            }

            const curSeq = ++seq;
            createUsernameState.checking = true;
            createMsg.textContent = 'Memeriksa ketersediaan username...';
            createMsg.style.color = 'var(--muted)';
            if (createBtn) createBtn.disabled = true;

            timer = setTimeout(() => {
                const params = new URLSearchParams({
                    username: val,
                    school_id: document.getElementById('createAdminSchool')?.value || ''
                });
                fetch('../api/check_username.php?' + params.toString(), { credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(data => {
                        if (curSeq !== seq) return;
                        createUsernameState.checking = false;
                        createUsernameState.available = !data.exists;
                        createMsg.textContent = data.exists ? (data.message || 'Username sudah digunakan!') : 'Username tersedia.';
                        createMsg.style.color = data.exists ? 'var(--negative)' : 'var(--positive)';
                        if (createBtn) createBtn.disabled = !!data.exists;
                    })
                    .catch(() => {
                        if (curSeq !== seq) return;
                        createUsernameState = { available: true, checking: false };
                        createMsg.textContent = '';
                        if (createBtn) createBtn.disabled = false;
                    });
            }, 300);
        });
    }
}

document.addEventListener('DOMContentLoaded', setupSuperadminUsernameChecks);

function togglePw(id, btn) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.type === 'password') {
        el.type = 'text';
        btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
    } else {
        el.type = 'password';
        btn.innerHTML = '<i class="fas fa-eye"></i>';
    }
}
