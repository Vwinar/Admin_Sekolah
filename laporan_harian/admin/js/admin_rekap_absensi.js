/**
 * Rekap Absensi Handlers for Eduvay Laporan Harian
 */

// Tab switching logic
function switchTab(tabId) {
    document.querySelectorAll('.tab-content').forEach(el => {
        el.classList.remove('active');
    });
    const activeTab = document.getElementById('tab-content-' + tabId);
    if (activeTab) activeTab.classList.add('active');

    const tabs = ['matrix', 'ringkasan', 'log'];
    tabs.forEach(t => {
        const btn = document.getElementById('tab-btn-' + t);
        if (btn) {
            if (t === tabId) {
                btn.className = "inline-flex items-center gap-2 py-2.5 text-sm font-semibold text-[#131416] border-b-2 border-[#1b6c80] -mb-px whitespace-nowrap transition-colors";
            } else {
                btn.className = "inline-flex items-center gap-2 py-2.5 text-sm font-normal text-[#595d60] hover:text-[#131416] border-b-2 border-transparent -mb-px whitespace-nowrap transition-colors";
            }
        }
    });
}

// Modal animations and displays
function showModal(modalId) {
    const modal = document.getElementById(modalId);
    const container = document.getElementById(modalId + 'Container');
    if (!modal || !container) return;
    
    modal.classList.remove('hidden');
    if (modalId === 'printDateModal') modal.classList.add('flex');
    
    setTimeout(() => {
        container.classList.remove('scale-95', 'opacity-0');
        container.classList.add('scale-100', 'opacity-100');
    }, 50);
}

function hideModal(modalId) {
    const modal = document.getElementById(modalId);
    const container = document.getElementById(modalId + 'Container');
    if (!modal || !container) return;
    
    container.classList.remove('scale-100', 'opacity-100');
    container.classList.add('scale-95', 'opacity-0');
    
    setTimeout(() => {
        modal.classList.add('hidden');
        if (modalId === 'printDateModal' || modalId === 'imagePreviewModal') modal.classList.remove('flex');
    }, 200);
}

function showImagePreview(src, title) {
    const img = document.getElementById('previewFullImage');
    const caption = document.getElementById('previewFullCaption');
    if (!img || !caption) return;
    
    img.src = src;
    caption.textContent = title;
    showModal('imagePreviewModal');
    const modal = document.getElementById('imagePreviewModal');
    if (modal) modal.classList.add('flex');
}

function showDetailModal(data) {
    const container = document.getElementById('modalContent');
    if (!container) return;

    const fotoMasukPath = data.foto_masuk ?
        (data.foto_masuk.startsWith('../') ? data.foto_masuk : '../' + data.foto_masuk) : null;
    const fotoPulangPath = data.foto_pulang ?
        (data.foto_pulang.startsWith('../') ? data.foto_pulang : '../' + data.foto_pulang) : null;

    const mapHtml = data.lokasi_lat ?
        `<div class="relative overflow-hidden rounded-xl border border-slate-200 shadow-inner h-52 w-full">
            <iframe 
                width="100%" 
                height="100%" 
                frameborder="0" 
                style="border:0;" 
                src="https://maps.google.com/maps?q=${data.lokasi_lat},${data.lokasi_lng}&z=15&output=embed"
                allowfullscreen>
            </iframe>
        </div>`
        : `<div class="flex flex-col items-center justify-center border border-dashed border-slate-200 rounded-xl p-6 bg-slate-50 text-slate-400">
            <i class="fas fa-map-marked-alt text-xl mb-1"></i>
            <p class="text-xs font-semibold italic">Tidak ada data lokasi perekaman</p>
           </div>`;

    let badgeClass = 'bg-slate-50 text-slate-600 border border-slate-200';
    if (data.status === 'Hadir') badgeClass = 'bg-emerald-50 text-emerald-700 border border-emerald-100';
    else if (data.status === 'Terlambat') badgeClass = 'bg-amber-50 text-amber-700 border border-amber-100';
    else if (data.status === 'Izin') badgeClass = 'bg-blue-50 text-blue-700 border border-blue-100';
    else if (data.status === 'DL' || data.status === 'Dinas Luar') badgeClass = 'bg-teal-50 text-teal-700 border border-teal-100';
    else if (data.status === 'Libur') badgeClass = 'bg-purple-50 text-purple-700 border border-purple-100';

    const esc = str => String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    const html = `
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="bg-slate-50/50 rounded-2xl border border-slate-150 p-4 space-y-3 shadow-inner">
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Nama</span>
                    <span class="text-sm text-slate-800 font-bold col-span-2">${esc(data.full_name || data.username)}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">NIP</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2">${esc(data.nip || '-')}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Tanggal</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2"><i class="far fa-calendar-alt text-slate-400 mr-1.5"></i>${esc(data.date)}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100 items-center">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Status</span>
                    <div class="col-span-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${badgeClass}">
                            ${esc(data.status)}
                        </span>
                    </div>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Jam Masuk</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2"><i class="far fa-clock text-slate-400 mr-1.5"></i>${data.jam_masuk ? esc(data.jam_masuk.substring(0, 5)) : '-'}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Jam Pulang</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2"><i class="far fa-clock text-slate-400 mr-1.5"></i>${data.jam_pulang ? esc(data.jam_pulang.substring(0, 5)) : '-'}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Durasi Kerja</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2">${esc(data.durasi || '-')}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5 border-b border-slate-100">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Jarak</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2">${data.jarak ? Math.round(data.jarak) + ' meter' : '-'}</span>
                </div>
                <div class="grid grid-cols-3 py-1.5">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider col-span-1">Keterangan</span>
                    <span class="text-sm text-slate-700 font-semibold col-span-2">${esc(data.keterangan || '-')}</span>
                </div>
            </div>
            
            <div class="flex flex-col justify-between">
                <span class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2 pl-1"><i class="fas fa-map-marker-alt text-brand-600 mr-1"></i> Lokasi Rekaman</span>
                ${mapHtml}
                
                <div class="grid grid-cols-2 gap-3 mt-4">
                    <div class="flex flex-col">
                        <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5 pl-1">Foto Masuk</span>
                        ${fotoMasukPath ? `
                            <div class="relative overflow-hidden rounded-xl border border-slate-200 shadow-sm aspect-video bg-slate-50 flex items-center justify-center cursor-pointer group" onclick="showImagePreview('${fotoMasukPath}', 'Foto Masuk - ${data.full_name || data.username}')">
                                <img src="${fotoMasukPath}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200" alt="Foto Masuk" 
                                    onerror="this.parentElement.innerHTML = '<div class=\\'text-center text-rose-500 text-[10px] font-medium p-3\\'><i class=\\'fas fa-image-slash text-base mb-1 block\\'></i>Foto tidak ditemukan</div>';">
                                <div class="absolute inset-0 bg-slate-900/30 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs gap-1.5 font-semibold">
                                    <i class="fas fa-search-plus text-sm"></i> Perbesar
                                </div>
                            </div>
                        ` : `
                            <div class="flex flex-col items-center justify-center border border-dashed border-slate-200 rounded-xl p-3 bg-slate-50/50 text-slate-400 aspect-video">
                                <i class="far fa-image text-lg mb-1"></i>
                                <span class="text-[9px] italic">Tidak ada foto</span>
                            </div>
                        `}
                    </div>
                    
                    <div class="flex flex-col">
                        <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5 pl-1">Foto Pulang</span>
                        ${fotoPulangPath ? `
                            <div class="relative overflow-hidden rounded-xl border border-slate-200 shadow-sm aspect-video bg-slate-50 flex items-center justify-center cursor-pointer group" onclick="showImagePreview('${fotoPulangPath}', 'Foto Pulang - ${data.full_name || data.username}')">
                                <img src="${fotoPulangPath}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200" alt="Foto Pulang" 
                                    onerror="this.parentElement.innerHTML = '<div class=\\'text-center text-rose-500 text-[10px] font-medium p-3\\'><i class=\\'fas fa-image-slash text-base mb-1 block\\'></i>Foto tidak ditemukan</div>';">
                                <div class="absolute inset-0 bg-slate-900/30 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs gap-1.5 font-semibold">
                                    <i class="fas fa-search-plus text-sm"></i> Perbesar
                                </div>
                            </div>
                        ` : `
                            <div class="flex flex-col items-center justify-center border border-dashed border-slate-200 rounded-xl p-3 bg-slate-50/50 text-slate-400 aspect-video">
                                <i class="far fa-image text-lg mb-1"></i>
                                <span class="text-[9px] italic">Tidak ada foto</span>
                            </div>
                        `}
                    </div>
                </div>
            </div>
        </div>
    `;
    container.innerHTML = html;
    showModal('detailModal');
}

let recordToDelete = null;

function confirmDelete(data) {
    recordToDelete = data;
    const info = document.getElementById('deleteInfo');
    const escDel = str => String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    if (info) {
        info.innerHTML = `
            <div class="flex justify-between py-1 border-b border-slate-100">
                <span class="text-slate-400">Guru:</span>
                <span class="font-bold text-slate-700">${escDel(data.full_name || data.username)}</span>
            </div>
            <div class="flex justify-between py-1 border-b border-slate-100">
                <span class="text-slate-400">Tanggal:</span>
                <span class="font-semibold text-slate-700">${escDel(data.date)}</span>
            </div>
            <div class="flex justify-between py-1">
                <span class="text-slate-400">Tipe Log:</span>
                <span class="font-semibold uppercase text-brand-600">${escDel(data.type)}</span>
            </div>
        `;
    }
    showModal('deleteModal');
}

document.addEventListener('DOMContentLoaded', () => {
    const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
    if (confirmDeleteBtn) {
        confirmDeleteBtn.onclick = function () {
            if (!recordToDelete) return;

            const formData = new FormData();
            formData.append('action', 'delete_record');
            formData.append('date', recordToDelete.date);
            formData.append('username', recordToDelete.username);
            formData.append('type', recordToDelete.type);

            fetch('rekap_absensi.php', {
                method: 'POST',
                body: formData
            })
                .then(response => {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(res => {
                    if (res.success) {
                        location.reload();
                    } else {
                        alert('Gagal menghapus data: ' + (res.message || 'Terjadi kesalahan'));
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('Terjadi kesalahan koneksi database');
                });
        };
    }

    const logSearchInput = document.getElementById('logSearchInput');
    const logStatusFilter = document.getElementById('logStatusFilter');

    function filterLogTable() {
        const query = logSearchInput ? logSearchInput.value.toLowerCase() : '';
        const selectedStatus = logStatusFilter ? logStatusFilter.value : 'all';
        const rows = document.querySelectorAll('#logTableBody tr');
        let visibleCount = 0;

        rows.forEach(row => {
            const nameCol = row.querySelector('.teacher-name');
            const nipCol = row.querySelector('.teacher-nip');
            if (!nameCol) return;

            const name = nameCol.textContent.toLowerCase();
            const nip = nipCol ? nipCol.textContent.toLowerCase() : '';
            const rowStatus = (row.dataset.status || '').trim();
            const rowStatusUpper = rowStatus.toUpperCase();

            const matchText = name.includes(query) || nip.includes(query);
            let matchStatus = true;
            if (selectedStatus === 'tepat_waktu') {
                matchStatus = (rowStatusUpper === 'HADIR' || rowStatusUpper === 'TEPAT WAKTU');
            } else if (selectedStatus === 'DL') {
                matchStatus = (rowStatusUpper === 'DL' || rowStatusUpper === 'DINAS LUAR' || rowStatusUpper === 'DINAS_LUAR');
            } else if (selectedStatus !== 'all') {
                matchStatus = (rowStatusUpper === selectedStatus.toUpperCase());
            }

            if (matchText && matchStatus) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        const countText = document.getElementById('logCountText');
        if (countText) countText.textContent = visibleCount;
    }

    if (logSearchInput) {
        logSearchInput.addEventListener('input', filterLogTable);
    }
    if (logStatusFilter) {
        logStatusFilter.addEventListener('change', filterLogTable);
    }

    const selectPrintBtn = document.getElementById('selectPrintDateBtn');
    const cancelPrintBtn = document.getElementById('cancelPrintDateBtn');
    const confirmPrintBtn = document.getElementById('confirmPrintDateBtn');
    const clearKorwilBtn = document.getElementById('clearKorwilBtn');

    if (selectPrintBtn) {
        selectPrintBtn.addEventListener('click', function () {
            const ps = window.printSettings || {};
            const inputDate = document.getElementById('printDateInput');
            const inputJabatan = document.getElementById('korwilJabatanInput');
            const inputNama = document.getElementById('korwilNamaInput');
            const inputPangkat = document.getElementById('korwilPangkatInput');
            const inputNip = document.getElementById('korwilNipInput');

            if (inputDate) inputDate.value = ps.tanggal ?? window.tanggalCetak ?? '';
            if (inputJabatan) inputJabatan.value = ps.korwil_jabatan ?? '';
            if (inputNama) inputNama.value = ps.korwil_nama ?? '';
            if (inputPangkat) inputPangkat.value = ps.korwil_pangkat ?? '';
            if (inputNip) inputNip.value = ps.korwil_nip ?? '';
            showModal('printDateModal');
        });
    }

    if (clearKorwilBtn) {
        clearKorwilBtn.addEventListener('click', function () {
            ['korwilJabatanInput', 'korwilNamaInput', 'korwilPangkatInput', 'korwilNipInput'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        });
    }

    if (cancelPrintBtn) {
        cancelPrintBtn.addEventListener('click', function () {
            hideModal('printDateModal');
        });
    }

    if (confirmPrintBtn) {
        confirmPrintBtn.addEventListener('click', function () {
            const params = new URLSearchParams();
            params.append('action', 'save_tanggal_cetak');
            params.append('tanggal', document.getElementById('printDateInput')?.value || '');
            params.append('korwil_jabatan', document.getElementById('korwilJabatanInput')?.value || '');
            params.append('korwil_nama', document.getElementById('korwilNamaInput')?.value || '');
            params.append('korwil_pangkat', document.getElementById('korwilPangkatInput')?.value || '');
            params.append('korwil_nip', document.getElementById('korwilNipInput')?.value || '');

            fetch('rekap_absensi.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params.toString()
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Pengaturan cetak berhasil disimpan!');
                        location.reload();
                    } else {
                        alert('Gagal menyimpan pengaturan cetak');
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('Terjadi kesalahan koneksi server');
                });
            hideModal('printDateModal');
        });
    }

    // Auto-sync jumlah_hari & max when month filter changes
    const monthInput = document.querySelector('input[name="month"]');
    const jumlahHariInput = document.querySelector('input[name="jumlah_hari"]');
    if (monthInput && jumlahHariInput) {
        const syncDaysToMonth = function () {
            const parts = (monthInput.value || '').split('-');
            if (parts.length === 2) {
                const y = parseInt(parts[0], 10);
                const m = parseInt(parts[1], 10);
                if (!isNaN(y) && !isNaN(m) && m >= 1 && m <= 12) {
                    const days = new Date(y, m, 0).getDate();
                    jumlahHariInput.max = days;
                    jumlahHariInput.value = days;
                }
            }
        };
        monthInput.addEventListener('change', syncDaysToMonth);
        monthInput.addEventListener('input', syncDaysToMonth);
    }
});
