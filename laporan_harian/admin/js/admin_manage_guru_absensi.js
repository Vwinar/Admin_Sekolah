/**
 * Admin Manage Guru & Absensi Handlers for Eduvay Laporan Harian
 */

let confirmCallback = null;

function showCustomConfirm(title, message, iconClass, iconBgClass, yesBtnBgClass, callback) {
    const modal = document.getElementById('customConfirmModal');
    const content = document.getElementById('confirmModalContent');
    const titleEl = document.getElementById('confirmTitle');
    const msgEl = document.getElementById('confirmMessage');
    const iconEl = document.getElementById('confirmIcon');
    const iconBgEl = document.getElementById('confirmIconBg');
    const yesBtn = document.getElementById('confirmYesBtn');

    if (!modal) return;

    if (titleEl) titleEl.textContent = title;
    if (msgEl) msgEl.textContent = message;
    if (iconEl) iconEl.className = iconClass;
    if (iconBgEl) iconBgEl.className = `w-12 h-12 rounded-full flex items-center justify-center ` + iconBgClass;
    if (yesBtn) yesBtn.className = `flex-1 text-white font-semibold py-2 rounded-xl text-xs transition-all shadow-sm ` + yesBtnBgClass;

    confirmCallback = callback;

    modal.classList.remove('hidden');
    setTimeout(() => {
        if (content) {
            content.classList.remove('scale-95');
            content.classList.add('scale-100');
        }
    }, 50);
}

function closeConfirmModal() {
    const modal = document.getElementById('customConfirmModal');
    const content = document.getElementById('confirmModalContent');
    if (content) {
        content.classList.remove('scale-100');
        content.classList.add('scale-95');
    }
    setTimeout(() => {
        if (modal) modal.classList.add('hidden');
    }, 180);
}

function submitManageGuruPost(params) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'manage_guru_absensi.php';
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = 'csrf_token';
    csrf.value = window.CSRF_TOKEN || '';
    form.appendChild(csrf);
    Object.keys(params).forEach(key => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = params[key];
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

function showDeleteConfirmation(userId, userName) {
    showCustomConfirm(
        'Hapus Pengguna',
        `Apakah Anda yakin ingin menghapus akun ${userName}? Data riwayat absensi yang terkait dengan guru ini akan ikut terpengaruh.`,
        'fas fa-trash-alt text-lg',
        'bg-rose-50 text-rose-500 border-rose-100',
        'bg-rose-600 hover:bg-rose-700',
        function() {
            submitManageGuruPost({ delete: userId });
        }
    );
}

function confirmApproveFace(userId, userName) {
    showCustomConfirm(
        'Setujui Wajah',
        `Apakah Anda yakin ingin memverifikasi dan menyetujui pendaftaran referensi wajah untuk ${userName}?`,
        'fas fa-check text-lg',
        'bg-emerald-50 text-emerald-600 border-emerald-100',
        'bg-emerald-600 hover:bg-emerald-700',
        function() {
            submitManageGuruPost({ approve_face: userId });
        }
    );
}

function confirmRejectFace(userId, userName) {
    showCustomConfirm(
        'Tolak Wajah',
        `Apakah Anda yakin ingin menolak berkas pendaftaran wajah baru untuk ${userName}? Berkas foto akan otomatis dibersihkan dari server.`,
        'fas fa-times text-lg',
        'bg-rose-50 text-rose-500 border-rose-100',
        'bg-rose-600 hover:bg-rose-700',
        function() {
            submitManageGuruPost({ reject_face: userId });
        }
    );
}

function confirmResetFace(userId, userName) {
    showCustomConfirm(
        'Reset Wajah',
        `Apakah Anda yakin ingin me-reset / menghapus data foto & deskriptor wajah untuk ${userName}?`,
        'fas fa-undo text-lg',
        'bg-amber-50 text-amber-600 border-amber-100',
        'bg-amber-600 hover:bg-amber-700',
        function() {
            submitManageGuruPost({ reset_face: userId });
        }
    );
}

document.addEventListener('DOMContentLoaded', () => {
    // Dismiss alert toasts automatically
    setTimeout(() => {
        const toasts = document.querySelectorAll('.toast');
        toasts.forEach(toast => {
            toast.style.opacity = '0';
            setTimeout(() => {
                toast.style.display = 'none';
            }, 300);
        });
    }, 5000);

    // Search engine live filtering
    const searchInput = document.getElementById('teacher-search');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#teacher-table-body tr');
            let visibleCount = 0;

            rows.forEach(row => {
                const nameEl = row.querySelector('.search-name');
                const nipEl = row.querySelector('.search-nip');
                const name = nameEl ? nameEl.textContent.toLowerCase() : '';
                const nip = nipEl ? nipEl.textContent.toLowerCase() : '';

                if (name.includes(query) || nip.includes(query)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            const countBadge = document.getElementById('active-count');
            if (countBadge) countBadge.textContent = visibleCount;
        });
    }

    const confirmCancelBtn = document.getElementById('confirmCancelBtn');
    const confirmYesBtn = document.getElementById('confirmYesBtn');
    if (confirmCancelBtn) confirmCancelBtn.addEventListener('click', closeConfirmModal);
    if (confirmYesBtn) {
        confirmYesBtn.addEventListener('click', () => {
            if (confirmCallback) confirmCallback();
            closeConfirmModal();
        });
    }
});
