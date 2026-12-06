/**
 * Review Laporan Handlers for Eduvay Laporan Harian
 */

function openTab(evt, tabName) {
    document.querySelectorAll('.tab-content').forEach(el => {
        el.classList.add('hidden');
        el.classList.remove('block');
    });

    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.className = "tab-btn px-4 py-2.5 text-xs font-bold rounded-xl transition-all duration-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700 flex items-center";
    });

    const activeTab = document.getElementById(tabName);
    if (activeTab) {
        activeTab.classList.add('block');
        activeTab.classList.remove('hidden');
    }

    if (evt && evt.currentTarget) {
        evt.currentTarget.className = "tab-btn px-4 py-2.5 text-xs font-bold rounded-xl transition-all duration-200 bg-brand-600 text-white shadow-sm flex items-center";
    }

    document.querySelectorAll('.approval-form-container').forEach(el => {
        el.classList.add('hidden');
        el.classList.remove('block');
    });

    const activeForm = document.getElementById('approval-form-' + tabName);
    if (activeForm) {
        activeForm.classList.add('block');
        activeForm.classList.remove('hidden');
    }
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

async function previewPDF(filename) {
    const modal = document.getElementById('pdfModal');
    const container = document.getElementById('pdf-container');
    const loading = document.getElementById('loading');
    if (!modal || !container || !loading) return;

    modal.style.display = "block";
    loading.style.display = 'block';
    loading.innerText = 'Memuat Dokumen...';
    container.innerHTML = '';

    container.appendChild(canvas);

    const controls = document.createElement('div');
    controls.id = 'pdf-controls';
    controls.style.marginTop = '15px';
    controls.style.textAlign = 'center';
    controls.style.display = 'none';
    controls.innerHTML = `
        <button id="prevBtn" style="margin-right: 15px; padding: 6px 15px; background: #374151; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 11px; font-weight: 600;">← Sebelumnya</button>
        <span style="font-size: 11px; color: white; font-weight: bold;">Halaman <span id="page_num_display">1</span> / <span id="page_count">--</span></span>
        <button id="nextBtn" style="margin-left: 15px; padding: 6px 15px; background: #374151; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 11px; font-weight: 600;">Selanjutnya →</button>
    `;
    container.appendChild(controls);

    try {
        loading.innerText = 'Mengunduh data...';
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Gagal menghubungi server');

        const json = await response.json();
        if (json.error) throw new Error(json.error);

        loading.innerText = 'Memproses data...';
        const binaryString = atob(json.content);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;

        const countEl = document.getElementById('page_count');
        const ctrlEl = document.getElementById('pdf-controls');
        if (countEl) countEl.textContent = pdfDoc.numPages;
        if (ctrlEl) ctrlEl.style.display = 'block';
        loading.style.display = 'none';

        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        if (prevBtn) prevBtn.onclick = onPrevPage;
        if (nextBtn) nextBtn.onclick = onNextPage;

        pageNum = 1;
        renderPage(pageNum);

    } catch (err) {
        console.error("PDF Load Error:", err);
        loading.style.display = 'none';
        loading.style.color = '#ff6b6b';
        loading.innerText = 'Gagal memuat PDF: ' + err.message;
        loading.style.display = 'block';
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    if (modal) modal.style.display = "none";
    if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
    pdfDoc = null;
    pageNum = 1;
}

document.addEventListener('DOMContentLoaded', () => {
    window.addEventListener('click', function (event) {
        const modal = document.getElementById('pdfModal');
        if (event.target === modal) closePdfModal();
    });
});
