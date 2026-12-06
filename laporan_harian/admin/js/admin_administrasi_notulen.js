/**
 * Admin Administrasi Notulen Rapat Handlers for Eduvay Laporan Harian
 */

function switchTab(tabId, evt) {
    document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    
    const target = document.getElementById(tabId);
    if (target) target.style.display = 'block';
    
    if (evt && evt.target) {
        evt.target.classList.add('active');
    }
}

function addAttendee(data = {}) {
    const tbody = document.getElementById('attendeesBody');
    if (!tbody) return;

    const row = document.createElement('tr');
    row.innerHTML = `
        <td><input type="text" name="att_name[]" class="form-control" placeholder="Nama Lengkap" value="${data.name || ''}" required></td>
        <td><input type="text" name="att_role[]" class="form-control" placeholder="Jabatan / Peran" value="${data.role || ''}"></td>
        <td>
            <select name="att_status[]" class="form-control">
                <option value="Hadir" ${data.status === 'Hadir' ? 'selected' : ''}>Hadir</option>
                <option value="Izin" ${data.status === 'Izin' ? 'selected' : ''}>Izin</option>
                <option value="Sakit" ${data.status === 'Sakit' ? 'selected' : ''}>Sakit</option>
                <option value="Alpha" ${data.status === 'Alpha' ? 'selected' : ''}>Alpha</option>
            </select>
        </td>
        <td><input type="text" name="att_notes[]" class="form-control" placeholder="Keterangan" value="${data.notes || ''}"></td>
        <td style="text-align: center;"><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    `;
    tbody.appendChild(row);
}

function addDecision(data = {}) {
    const tbody = document.getElementById('decisionsBody');
    if (!tbody) return;

    const row = document.createElement('tr');
    row.innerHTML = `
        <td><textarea name="dec_point[]" class="form-control" rows="2" placeholder="Poin Keputusan / Hasil Pembahasan" required>${data.point || ''}</textarea></td>
        <td><input type="text" name="dec_pic[]" class="form-control" placeholder="PJ / Pelaksana" value="${data.pic || ''}"></td>
        <td><input type="date" name="dec_deadline[]" class="form-control" value="${data.deadline || ''}"></td>
        <td style="text-align: center;"><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    `;
    tbody.appendChild(row);
}

function openUploadModal(id) {
    const uploadId = document.getElementById('uploadId');
    const modal = document.getElementById('uploadModal');
    if (uploadId) uploadId.value = id;
    if (modal) modal.style.display = 'block';
}

function closeUploadModal() {
    const modal = document.getElementById('uploadModal');
    if (modal) modal.style.display = 'none';
}

// PDF.js rendering integration
if (typeof pdfjsLib !== 'undefined') {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
let pageNumPending = null;
const scale = 1.5;
const canvas = document.createElement('canvas');
const ctx = canvas.getContext('2d');

function renderPage(num) {
    pageRendering = true;
    if (!pdfDoc) return;

    pdfDoc.getPage(num).then(function (page) {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;

        const renderTask = page.render({
            canvasContext: ctx,
            viewport: viewport
        });

        renderTask.promise.then(function () {
            pageRendering = false;
            const numDisplay = document.getElementById('page_num_display');
            if (numDisplay) numDisplay.textContent = num;
            const infoDisplay = document.getElementById('page_info');
            if (infoDisplay) infoDisplay.textContent = `Halaman ${num} dari ${pdfDoc.numPages}`;

            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        });
    });
}

function queueRenderPage(num) {
    if (pageRendering) {
        pageNumPending = num;
    } else {
        renderPage(num);
    }
}

function onPrevPage() {
    if (pageNum <= 1) return;
    pageNum--;
    queueRenderPage(pageNum);
}

function onNextPage() {
    if (!pdfDoc || pageNum >= pdfDoc.numPages) return;
    pageNum++;
    queueRenderPage(pageNum);
}

async function viewDocument(filename) {
    const modal = document.getElementById('pdfModal');
    const container = document.getElementById('pdf-container');
    const loading = document.getElementById('loading');

    if (modal) modal.style.display = 'block';
    if (loading) {
        loading.style.display = 'block';
        loading.innerText = 'Memuat Dokumen...';
    }
    if (container) container.innerHTML = '';

    if (container) container.appendChild(canvas);

    const controls = document.createElement('div');
    controls.id = 'pdf-controls';
    controls.style.marginTop = '15px';
    controls.style.textAlign = 'center';
    controls.style.display = 'none';
    controls.innerHTML = `
        <button id="prevBtn" type="button" style="margin-right: 15px; padding: 6px 15px; background: #4b5563; color: white; border: none; border-radius: 4px; cursor: pointer;">← Sebelumnya</button>
        <span style="color:white;">Halaman <span id="page_num_display">1</span> / <span id="page_count">--</span></span>
        <button id="nextBtn" type="button" style="margin-left: 15px; padding: 6px 15px; background: #4b5563; color: white; border: none; border-radius: 4px; cursor: pointer;">Berikutnya →</button>
    `;
    if (container) container.appendChild(controls);

    try {
        if (loading) loading.innerText = 'Mengunduh data...';
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Gagal menghubungi server');

        const json = await response.json();
        if (json.error) throw new Error(json.error);

        if (loading) loading.innerText = 'Memproses data...';
        const binaryString = atob(json.content);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;

        if (loading) loading.style.display = 'none';
        if (controls) controls.style.display = 'block';

        const countDisplay = document.getElementById('page_count');
        if (countDisplay) countDisplay.textContent = pdfDoc.numPages;

        pageNum = 1;
        renderPage(pageNum);

        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        if (prevBtn) prevBtn.onclick = onPrevPage;
        if (nextBtn) nextBtn.onclick = onNextPage;
    } catch (error) {
        console.error('Error loading PDF:', error);
        if (loading) {
            loading.style.color = '#ff6b6b';
            loading.innerText = 'Gagal memuat PDF: ' + error.message;
            loading.style.display = 'block';
        }
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    if (modal) modal.style.display = 'none';
    const container = document.getElementById('pdf-container');
    if (container) container.innerHTML = '';
    pdfDoc = null;
}

document.addEventListener('DOMContentLoaded', () => {
    // Leader select manual toggle
    const notulenForm = document.getElementById('notulenForm');
    if (notulenForm) {
        notulenForm.addEventListener('submit', function () {
            const lnSelect = document.getElementById('leader_name');
            const lnManual = document.getElementById('leader_name_manual');

            if (lnSelect && lnManual) {
                if (lnSelect.value === 'Manual') {
                    lnSelect.removeAttribute('name');
                    lnManual.setAttribute('name', 'leader_name');
                } else {
                    lnManual.removeAttribute('name');
                    lnSelect.setAttribute('name', 'leader_name');
                }
            }
        });
    }

    const leaderNameSelect = document.getElementById('leader_name');
    if (leaderNameSelect) {
        leaderNameSelect.addEventListener('change', function () {
            const val = this.value;
            const man = document.getElementById('leader_name_manual');
            const nip = document.getElementById('leader_nip');

            if (val === 'Manual') {
                if (man) { man.style.display = 'block'; man.value = ''; }
                if (nip) nip.value = '';
            } else {
                if (man) man.style.display = 'none';
                const selected = this.options[this.selectedIndex];
                if (selected && nip) {
                    nip.value = selected.getAttribute('data-nip') || '';
                }
            }
        });
    }

    // Init Dynamic Data
    if (typeof window.initialNotulenData !== 'undefined' && window.initialNotulenData) {
        const attData = window.initialNotulenData.attendees || [];
        if (attData.length > 0) {
            attData.forEach(d => addAttendee(d));
        } else if (document.getElementById('attendeesBody')) {
            addAttendee();
        }

        const decData = window.initialNotulenData.decisions || [];
        if (decData.length > 0) {
            decData.forEach(d => addDecision(d));
        } else if (document.getElementById('decisionsBody')) {
            addDecision();
        }
    }

    // PDF view listener
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-view-pdf');
        if (btn) {
            const pdfPath = btn.getAttribute('data-pdf-path');
            if (pdfPath) viewDocument(pdfPath);
        }
    });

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
});
