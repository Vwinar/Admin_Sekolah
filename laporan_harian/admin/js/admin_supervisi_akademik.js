/**
 * Admin Supervisi Akademik Handlers for Eduvay Laporan Harian
 */

function showTab(n) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.nav-tab').forEach(el => el.classList.remove('active'));
    
    const targetTab = document.getElementById('tab' + n);
    if (targetTab) targetTab.classList.add('active');
    
    const tabs = document.querySelectorAll('.nav-tab');
    if (tabs[n - 1]) tabs[n - 1].classList.add('active');
}

function calcScores() {
    let total = 0;
    document.querySelectorAll('.score-input').forEach(el => { total += parseInt(el.value || 0); });
    let max = 80;
    let pct = (total / max) * 100;

    const displayTotal = document.getElementById('display_total');
    const inputTotal = document.getElementById('input_total');
    if (displayTotal) displayTotal.innerText = total;
    if (inputTotal) inputTotal.value = total;

    let finalPct = pct.toFixed(1);
    const displayPct = document.getElementById('display_percentage');
    const inputPct = document.getElementById('input_percentage');
    if (displayPct) displayPct.innerText = finalPct;
    if (inputPct) inputPct.value = finalPct;

    let recSelect = document.querySelector('select[name="recommendation"]');
    if (recSelect) {
        let recVal = "";
        if (finalPct >= 91) recVal = "Sangat Baik";
        else if (finalPct >= 81) recVal = "Baik";
        else if (finalPct >= 71) recVal = "Cukup";
        else if (total > 0 && finalPct < 71) recVal = "Perlu Perbaikan";

        if (recVal) recSelect.value = recVal;
        else if (total === 0) recSelect.value = "";
    }
}

function printSupervision(id) {
    window.open('../print/get_supervisiakademik_print.php?id=' + id, '_blank');
}

function openUploadModal(id) {
    const uploadId = document.getElementById('upload_id');
    const modal = document.getElementById('uploadModal');
    if (uploadId) uploadId.value = id;
    if (modal) modal.style.display = "block";
}

function closeUploadModal() {
    const modal = document.getElementById('uploadModal');
    if (modal) modal.style.display = "none";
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

function renderPage(num) {
    const canvas = document.getElementById('pdf-canvas');
    if (!canvas || !pdfDoc) return;
    const ctx = canvas.getContext('2d');

    pageRendering = true;
    pdfDoc.getPage(num).then(function (page) {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;

        const renderContext = {
            canvasContext: ctx,
            viewport: viewport
        };
        const renderTask = page.render(renderContext);

        renderTask.promise.then(function () {
            pageRendering = false;
            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        });
    });

    const pageNumEl = document.getElementById('page_num');
    if (pageNumEl) pageNumEl.textContent = num;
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

async function viewPdf(filename) {
    const modal = document.getElementById('pdfModal');
    const loading = document.getElementById('loading');
    const controls = document.getElementById('pdf-controls');
    const canvas = document.getElementById('pdf-canvas');

    if (modal) modal.style.display = 'block';
    if (loading) {
        loading.style.display = 'block';
        loading.innerText = 'Menyiapkan dokumen...';
    }
    if (controls) controls.style.display = 'none';

    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }

    try {
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Gagal menghubungi server');

        const json = await response.json();
        if (json.error) throw new Error(json.error);

        const binaryString = atob(json.content);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;

        const countEl = document.getElementById('page_count');
        if (countEl) countEl.textContent = pdfDoc.numPages;
        if (controls) controls.style.display = 'block';
        if (loading) loading.style.display = 'none';

        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        if (prevBtn) prevBtn.onclick = onPrevPage;
        if (nextBtn) nextBtn.onclick = onNextPage;

        pageNum = 1;
        renderPage(pageNum);

    } catch (err) {
        console.error("PDF Load Error:", err);
        if (loading) loading.innerText = 'Gagal memuat PDF: ' + err.message;
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    const canvas = document.getElementById('pdf-canvas');
    if (modal) modal.style.display = "none";
    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
    pdfDoc = null;
    pageNum = 1;
}

document.addEventListener('DOMContentLoaded', () => {
    // Score calculation triggers
    document.querySelectorAll('.score-input').forEach(el => {
        el.addEventListener('change', calcScores);
        el.addEventListener('input', calcScores);
    });
    if (document.querySelector('.score-input')) calcScores();

    // Teacher select change auto-fill
    const teacherSelect = document.querySelector('select[name="teacher_id"]');
    if (teacherSelect) {
        teacherSelect.addEventListener('change', function () {
            let opt = this.options[this.selectedIndex];
            if (opt.value) {
                const subjInput = document.querySelector('input[name="subject"]');
                const classInput = document.querySelector('input[name="class_name"]');
                if (subjInput) subjInput.value = opt.getAttribute('data-subject') || '';
                if (classInput) classInput.value = opt.getAttribute('data-class') || '';
            }
        });
    }

    // Enforce 1.5 MB size limit for file inputs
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

    // Window outside click for modals
    window.addEventListener('click', function (event) {
        const uploadModal = document.getElementById('uploadModal');
        const pdfModal = document.getElementById('pdfModal');
        if (event.target === uploadModal) closeUploadModal();
        if (event.target === pdfModal) closePdfModal();
    });
});
