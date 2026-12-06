/**
 * Admin Supervisi Administrasi Guru Handlers for Eduvay Laporan Harian
 */

if (typeof pdfjsLib !== 'undefined') {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

function updateTeacherInfo(select) {
    if (!select || !select.options) return;
    const selectedOption = select.options[select.selectedIndex];
    if (!selectedOption) return;
    
    const nip = selectedOption.getAttribute('data-nip') || '';
    const subject = selectedOption.getAttribute('data-subject') || '';
    const classValue = selectedOption.getAttribute('data-class') || '';
    
    const nipField = document.getElementById('nuptk');
    if (nipField) nipField.value = nip;
    
    const subjectField = document.getElementById('subject');
    if (subjectField && subject) {
        for (let i = 0; i < subjectField.options.length; i++) {
            if (subjectField.options[i].value === subject) {
                subjectField.selectedIndex = i;
                break;
            }
        }
    }
    
    const classField = document.getElementById('class');
    if (classField && classValue) {
        for (let i = 0; i < classField.options.length; i++) {
            if (classField.options[i].value === classValue) {
                classField.selectedIndex = i;
                break;
            }
        }
    }
}

function confirmDelete(id) {
    const deleteId = document.getElementById('deleteId');
    const deleteModal = document.getElementById('deleteModal');
    if (deleteId) deleteId.value = id;
    if (deleteModal) deleteModal.style.display = 'block';
}

function openUploadModal(id) {
    const uploadId = document.getElementById('uploadId');
    const uploadModal = document.getElementById('uploadModal');
    if (uploadId) uploadId.value = id;
    if (uploadModal) uploadModal.style.display = 'block';
}

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
let pageNumPending = null;
const scale = 1.5;

function renderPage(num) {
    pageRendering = true;
    const canvas = document.getElementById('pdf-canvas');
    if (!canvas || !pdfDoc) return;
    const ctx = canvas.getContext('2d');

    pdfDoc.getPage(num).then(function (page) {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;
        const renderContext = { canvasContext: ctx, viewport: viewport };
        const renderTask = page.render(renderContext);
        renderTask.promise.then(function () {
            pageRendering = false;
            if (pageNumPending !== null) { renderPage(pageNumPending); pageNumPending = null; }
        });
    });
    const pageNumEl = document.getElementById('page_num');
    if (pageNumEl) pageNumEl.textContent = num;
}

function queueRenderPage(num) {
    if (pageRendering) pageNumPending = num;
    else renderPage(num);
}

function onPrevPage() { if (pageNum <= 1) return; pageNum--; queueRenderPage(pageNum); }
function onNextPage() { if (!pdfDoc || pageNum >= pdfDoc.numPages) return; pageNum++; queueRenderPage(pageNum); }

async function viewPdf(filename) {
    const pdfModal = document.getElementById('pdfModal');
    const loading = document.getElementById('loading');
    const pdfControls = document.getElementById('pdf-controls');
    const canvas = document.getElementById('pdf-canvas');

    if (pdfModal) pdfModal.style.display = 'block';
    if (loading) loading.style.display = 'block';
    if (pdfControls) pdfControls.style.display = 'none';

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
        for (let i = 0; i < len; i++) bytes[i] = binaryString.charCodeAt(i);

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;
        const pageCountEl = document.getElementById('page_count');
        if (pageCountEl) pageCountEl.textContent = pdfDoc.numPages;

        if (pdfControls) pdfControls.style.display = 'block';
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
    const pdfModal = document.getElementById('pdfModal');
    const canvas = document.getElementById('pdf-canvas');
    if (pdfModal) pdfModal.style.display = 'none';
    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
    pdfDoc = null;
    pageNum = 1;
}

function printData(data) {
    const printWindow = window.open('', '', 'width=800,height=600');
    let scores = {};
    try { scores = JSON.parse(data.item_scores); } catch (e) { }

    const components = window.supervisiAdminComponents || {};
    let scoresHtml = '';
    let total = 0;

    for (let i = 1; i <= 12; i++) {
        let s = scores[i] || 0;
        total += parseInt(s);
        let comp = components[i] || { title: '', crit: '' };
        scoresHtml += `<tr>
             <td style="border:1px solid #000; padding:5px; text-align:center;">${i}</td>
             <td style="border:1px solid #000; padding:5px;"><b>${comp.title}</b><br><small>${comp.crit}</small></td>
             <td style="border:1px solid #000; padding:5px; text-align:center;"><b>${s}</b></td>
          </tr>`;
    }

    printWindow.document.write(`
         <html><head><title>Supervisi ${data.teacher_name}</title>
         <style>
            body { font-family: 'Times New Roman', serif; padding: 20px; }
            table { width: 100%; border-collapse: collapse; }
            td, th { border: 1px solid #000; padding: 5px; }
            h2, p { text-align: center; margin: 5px 0; }
         </style></head><body>
             <h2>INSTRUMEN SUPERVISI ADMINISTRASI GURU</h2>
             <p>Tahun Pelajaran ${data.academic_year}</p>
             <br>
             <table>
                 <tr><td>Nama: ${data.teacher_name}</td><td>NIP: ${data.nuptk}</td></tr>
                 <tr><td>Mapel: ${data.subject}</td><td>Kelas: ${data.class}</td></tr>
                 <tr><td>Tanggal: ${data.supervision_date}</td><td>Supervisor: ${data.supervisor_name}</td></tr>
             </table>
             <br>
             <h3>HASIL PENILAIAN</h3>
             <table>
                 <thead><tr><th width="5%">No</th><th>Komponen & Kriteria</th><th width="10%">Skor</th></tr></thead>
                 <tbody>${scoresHtml}</tbody>
                 <tfoot>
                     <tr><td colspan="2" align="right"><b>Total Skor</b></td><td align="center"><b>${total}</b></td></tr>
                     <tr><td colspan="2" align="right"><b>Nilai Akhir</b></td><td align="center"><b>${parseFloat(data.final_score).toFixed(1)}</b></td></tr>
                     <tr><td colspan="2" align="right"><b>Predikat</b></td><td align="center"><b>${data.predicate}</b></td></tr>
                 </tfoot>
             </table>
             <br>
             <p><b>Catatan:</b><br>${data.strengths || '-'}<br>${data.weaknesses || '-'}<br>${data.recommendations || '-'}</p>
             <script>window.print();<\/script>
         </body></html>
     `);
    printWindow.document.close();
}

document.addEventListener('DOMContentLoaded', () => {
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

    // Modal click outside handler
    window.addEventListener('click', function (event) {
        if (event.target == document.getElementById('deleteModal')) document.getElementById('deleteModal').style.display = 'none';
        if (event.target == document.getElementById('uploadModal')) document.getElementById('uploadModal').style.display = 'none';
        if (event.target == document.getElementById('pdfModal')) closePdfModal();
    });
});
