/**
 * Reset Password User Handlers for Eduvay Superadmin
 */
let currentRole = 'all';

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
        const nameMatch = item.dataset.name.includes(ql) || item.dataset.username.includes(ql);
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

    // Fill hidden fields
    const fCode = document.getElementById('f_school_code');
    const fId   = document.getElementById('f_user_id');
    const fUser = document.getElementById('f_display_username');

    if (fCode) fCode.value = schoolCode;
    if (fId)   fId.value = userId;
    if (fUser) fUser.value = username;

    // Clear passwords
    const pw  = document.getElementById('newPassword');
    const cpw = document.getElementById('confirmPassword');
    if (pw)  pw.value = '';
    if (cpw) cpw.value = '';

    const bar  = document.getElementById('strengthBar');
    const txt  = document.getElementById('strengthText');
    const msg  = document.getElementById('matchMsg');
    const btn  = document.getElementById('submitBtn');

    if (bar) bar.style.width = '0';
    if (txt) txt.textContent = '';
    if (msg) msg.textContent = '';
    if (btn) btn.disabled = true;
}

function checkStrength(val) {
    const bar  = document.getElementById('strengthBar');
    const text = document.getElementById('strengthText');
    if (!bar || !text) return;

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
    const btn   = document.getElementById('submitBtn');
    if (!pwEl || !cpwEl || !msg || !btn) return;

    const pw  = pwEl.value;
    const cpw = cpwEl.value;

    if (!cpw) { msg.textContent = ''; btn.disabled = true; return; }
    if (pw === cpw && pw.length >= 6) {
        msg.textContent = 'Password cocok';
        msg.style.color = 'var(--positive)';
        btn.disabled = false;
    } else {
        msg.textContent = pw !== cpw ? 'Password tidak cocok' : 'Minimal 6 karakter';
        msg.style.color = 'var(--negative)';
        btn.disabled = true;
    }
}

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
