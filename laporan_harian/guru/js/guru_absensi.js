/**
 * Guru Absensi JavaScript Handlers for Eduvay Laporan Harian
 * Features: Geolocation Leaflet Mapping, Biometric Face Matching, Multi-Tier Fallback Selfie, UI Badges & Confirmation Modals.
 */

// Global configuration fallback
const config = window.ABSENSI_CONFIG || {};
const registeredDescriptorStr = config.registeredDescriptorStr || '';
const SCHOOL_LAT = config.schoolLat ?? -6.2;
const SCHOOL_LNG = config.schoolLng ?? 106.8;
const RADIUS_METERS = config.radiusMeters ?? 100;
const WAJIB_FOTO = config.wajibFoto ?? false;

const SCHOOL_MARKER_ICON = L.icon({
    iconUrl: 'https://cdn0.iconfinder.com/data/icons/small-n-flat/24/678111-map-marker-512.png',
    iconSize: [32, 32],
    iconAnchor: [16, 32],
    popupAnchor: [0, -32]
});

// Confirmation Modal Logic
let pendingSection = null;
let isConfirmed = {
    'Masuk': false,
    'Pulang': false,
    'Izin': false
};

function getSelectedIzinMeta() {
    const selectEl = document.getElementById('jenisIzinSelect');
    const isDL = selectEl && selectEl.value === 'dinas_luar';
    return {
        isDL,
        value: isDL ? 'dinas_luar' : 'izin',
        label: isDL ? 'Dinas Luar (DL)' : 'Izin',
        confirmTitle: isDL ? 'Konfirmasi Dinas Luar (DL)' : 'Konfirmasi Pengajuan Izin',
        confirmHtml: isDL
            ? 'Apakah Anda yakin ingin mengajukan <strong>Dinas Luar (DL)</strong> untuk tanggal tersebut?'
            : 'Apakah Anda yakin ingin mengajukan <strong>Izin</strong> untuk tanggal tersebut?',
        iconClass: isDL ? 'fas fa-briefcase' : 'fas fa-envelope',
        iconContainerClasses: isDL
            ? ['bg-teal-50', 'text-teal-600', 'border', 'border-teal-100']
            : ['bg-blue-50', 'text-blue-500', 'border', 'border-blue-100'],
        btnClasses: isDL
            ? ['bg-teal-600', 'hover:bg-teal-700', 'shadow-teal-600/10']
            : ['bg-blue-600', 'hover:bg-blue-700', 'shadow-blue-600/10']
    };
}

function updateIzinFormLabels() {
    const meta = getSelectedIzinMeta();
    const lblTanggal = document.getElementById('labelTanggalIzin');
    const lblAlasan = document.getElementById('labelAlasanIzin');
    const alasanInput = document.getElementById('alasanIzinInput');
    const submitLabel = document.getElementById('izinSubmitLabel');

    if (lblTanggal) lblTanggal.textContent = meta.isDL ? 'Tanggal dinas luar' : 'Tanggal izin';
    if (lblAlasan) lblAlasan.textContent = meta.isDL ? 'Keterangan / tugas dinas luar' : 'Alasan / keterangan izin';
    if (alasanInput) alasanInput.placeholder = meta.isDL ? 'Tuliskan detail tugas atau kegiatan dinas luar...' : 'Tuliskan detail alasan izin Anda...';
    if (submitLabel) submitLabel.textContent = meta.isDL ? 'Ajukan Dinas Luar (DL)' : 'Ajukan Izin Sekarang';
}

function showConfirmModal(section) {
    pendingSection = section;

    const modal = document.getElementById('confirmModal');
    const content = document.getElementById('confirmContent');
    const titleEl = document.getElementById('confirmTitle');
    const msgEl = document.getElementById('confirmMessage');
    const iconContainer = document.getElementById('confirmIconContainer');
    const icon = document.getElementById('confirmIcon');
    const submitBtn = document.getElementById('confirmSubmitBtn');

    if (!modal || !content || !titleEl || !msgEl || !iconContainer || !icon || !submitBtn) return;

    // Reset classes
    iconContainer.className = "w-16 h-16 rounded-full flex items-center justify-center  ";
    icon.className = "";
    submitBtn.className = "flex-1 font-semibold text-xs py-3 rounded-md transition duration-200 border";

    if (section === 'Masuk') {
        titleEl.textContent = 'Konfirmasi Absen Masuk';
        msgEl.innerHTML = 'Apakah Anda yakin ingin mengirim <strong>Absen Masuk</strong> hari ini?';
        iconContainer.classList.add('bg-[#e6f1f4]', 'text-[#1b6c80]', 'border', 'border-[#b8d8e0]');
        icon.className = 'fas fa-fingerprint';
        submitBtn.classList.add('bg-[#e6f1f4]', 'hover:bg-[#d7eaef]', 'text-[#134e5c]', 'border-[#1b6c80]');
    } else if (section === 'Pulang') {
        titleEl.textContent = 'Konfirmasi Absen Pulang';
        msgEl.innerHTML = 'Apakah Anda yakin ingin mengirim <strong>Absen Pulang</strong> sekarang?';
        iconContainer.classList.add('bg-amber-50', 'text-amber-500', 'border', 'border-amber-100');
        icon.className = 'fas fa-sign-out-alt';
        submitBtn.classList.add('bg-amber-50', 'hover:bg-amber-100', 'text-amber-800', 'border-amber-500');
    } else if (section === 'Izin') {
        const meta = getSelectedIzinMeta();
        titleEl.textContent = meta.confirmTitle;
        msgEl.innerHTML = meta.confirmHtml;
        iconContainer.classList.add(...meta.iconContainerClasses);
        icon.className = meta.iconClass;
        submitBtn.classList.add(...meta.btnClasses);
    }

    modal.classList.remove('hidden');
    setTimeout(() => {
        content.classList.remove('scale-95');
        content.classList.add('scale-100');
    }, 10);
}

function closeConfirmModal() {
    const modal = document.getElementById('confirmModal');
    const content = document.getElementById('confirmContent');
    if (content) {
        content.classList.remove('scale-100');
        content.classList.add('scale-95');
    }
    setTimeout(() => {
        if (modal) modal.classList.add('hidden');
        pendingSection = null;
    }, 150);
}

function submitConfirmedForm() {
    if (!pendingSection) return;

    const section = pendingSection;
    isConfirmed[section] = true;
    closeConfirmModal();

    const formId = section === 'Masuk' ? 'absenMasukForm' : (section === 'Pulang' ? 'absenPulangForm' : 'izinForm');
    const form = document.getElementById(formId);
    if (form) {
        const btn = form.querySelector('button[type="submit"]');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Memproses...';
        }
        form.submit();
    }
}

// Custom Notification Modal Logic
function showNotification(message, type = 'info', title = 'Pemberitahuan') {
    const modal = document.getElementById('notificationModal');
    const iconContainer = document.getElementById('notificationIconContainer');
    const icon = document.getElementById('notificationIcon');
    const titleEl = document.getElementById('notificationTitle');
    const msgEl = document.getElementById('notificationMessage');

    if (!modal || !iconContainer || !icon || !titleEl || !msgEl) return;

    titleEl.textContent = title;
    msgEl.textContent = message;

    iconContainer.className = "w-16 h-16 rounded-md flex items-center justify-center ";
    icon.className = "";

    if (type === 'success') {
        iconContainer.classList.add('bg-emerald-50', 'text-emerald-500');
        icon.className = 'fas fa-check-circle text-3xl';
        if (title === 'Pemberitahuan') titleEl.textContent = 'Berhasil';
    } else if (type === 'error') {
        iconContainer.classList.add('bg-rose-50', 'text-rose-500');
        icon.className = 'fas fa-exclamation-circle text-3xl';
        if (title === 'Pemberitahuan') titleEl.textContent = 'Terjadi Kesalahan';
    } else if (type === 'warning') {
        iconContainer.classList.add('bg-amber-50', 'text-amber-500');
        icon.className = 'fas fa-exclamation-triangle text-3xl';
        if (title === 'Pemberitahuan') titleEl.textContent = 'Peringatan';
    } else {
        iconContainer.classList.add('bg-blue-50', 'text-blue-500');
        icon.className = 'fas fa-info-circle text-3xl';
    }

    modal.classList.remove('hidden');
    setTimeout(() => {
        const content = document.getElementById('notificationContent');
        if (content) {
            content.classList.remove('scale-95');
            content.classList.add('scale-100');
        }
    }, 10);
}

function closeNotificationModal() {
    const modal = document.getElementById('notificationModal');
    const content = document.getElementById('notificationContent');
    if (content) {
        content.classList.remove('scale-100');
        content.classList.add('scale-95');
    }
    setTimeout(() => {
        if (modal) modal.classList.add('hidden');
    }, 150);
}

// Dynamic Toast Notification Logic
function showToast(message, type = 'error') {
    const existingToasts = document.querySelectorAll('.dynamic-toast');
    existingToasts.forEach(toast => toast.remove());

    const toastContainer = document.createElement('div');
    toastContainer.className = 'toast dynamic-toast';

    const isSuccess = type === 'success';
    const bgClass = isSuccess ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200';
    const textHeaderClass = isSuccess ? 'text-emerald-800' : 'text-rose-800';
    const textDescClass = isSuccess ? 'text-emerald-600' : 'text-rose-600';
    const iconBgClass = isSuccess ? 'bg-emerald-100 text-emerald-500' : 'bg-rose-100 text-rose-500';
    const iconClass = isSuccess ? 'fas fa-check-circle' : 'fas fa-exclamation-circle';
    const headerText = isSuccess ? 'Berhasil' : 'Gagal';

    toastContainer.innerHTML = `
        <div class="border rounded-md shadow-lg p-4 flex items-center gap-3 ${bgClass}">
            <div class="w-10 h-10 rounded-md flex items-center justify-center flex-shrink-0 ${iconBgClass}">
                <i class="${iconClass} text-lg"></i>
            </div>
            <div class="flex-1">
                <p class="text-sm font-semibold ${textHeaderClass}">${headerText}</p>
                <p class="text-xs ${textDescClass}">${message}</p>
            </div>
        </div>
    `;

    document.body.appendChild(toastContainer);

    setTimeout(() => {
        toastContainer.remove();
    }, 4000);
}

// Digital clock logic
function updateClock() {
    const now = new Date();
    const hours = now.getHours().toString().padStart(2, '0');
    const minutes = now.getMinutes().toString().padStart(2, '0');
    const seconds = now.getSeconds().toString().padStart(2, '0');
    const clockEl = document.getElementById('liveClock');
    if (clockEl) clockEl.textContent = `${hours}:${minutes}:${seconds}`;
}

function getDistanceFromLatLonInM(lat1, lon1, lat2, lon2) {
    const R = 6371000;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
}

let gpsRetryCount = {};

function setLocation(section, retryAttempt = 0) {
    const statusEl = document.getElementById(`gpsStatus${section}`);
    const infoEl = document.getElementById(`gpsInfo${section}`);
    const maxRetries = 2;

    if (!gpsRetryCount[section]) gpsRetryCount[section] = 0;

    if (statusEl) statusEl.textContent = retryAttempt > 0 ? "Mencari lagi..." : "Mencari...";
    if (infoEl) infoEl.textContent = "Mendeteksi posisi Anda saat ini...";

    document.getElementById('loadingLocationModal').classList.remove('hidden');

    if (!navigator.geolocation) {
        document.getElementById('loadingLocationModal').classList.add('hidden');
        showNotification('Browser Anda tidak mendukung fitur GPS.', 'error', 'GPS Tidak Didukung');
        return;
    }

    navigator.geolocation.getCurrentPosition(
        function (position) {
            document.getElementById('loadingLocationModal').classList.add('hidden');

            const lat = position.coords.latitude;
            const lng = position.coords.longitude;
            const acc = position.coords.accuracy;
            const distance = getDistanceFromLatLonInM(lat, lng, SCHOOL_LAT, SCHOOL_LNG);

            gpsRetryCount[section] = 0;

            const retryBtn = document.getElementById(`retryGps${section}`);
            if (retryBtn) retryBtn.classList.add('hidden');

            if (statusEl) {
                if (section === 'Izin') {
                    statusEl.textContent = "GPS siap";
                    statusEl.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]";
                } else if (distance > RADIUS_METERS) {
                    statusEl.textContent = "Di luar radius";
                    statusEl.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#ffedea] text-[#831c1e] border border-[#fecaca]";
                } else {
                    statusEl.textContent = "Dalam radius";
                    statusEl.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#dcfae5] text-[#04250e] border border-[#a7f3d0]";
                }
            }
            if (infoEl) {
                infoEl.textContent = `Akurasi ±${Math.round(acc)} m`;
            }

            const latInput = document.getElementById(`lokasiLat${section}`);
            const lngInput = document.getElementById(`lokasiLng${section}`);
            const jarakInput = document.getElementById(`jarak${section}`);

            if (latInput) latInput.value = lat;
            if (lngInput) lngInput.value = lng;
            if (jarakInput) jarakInput.value = distance.toFixed(2);

            // Set up Leaflet map
            const mapId = `map${section}`;
            const mapElement = document.getElementById(mapId);

            if (mapElement) {
                setTimeout(() => {
                    if (!mapElement._map) {
                        try {
                            const map = L.map(mapElement, {
                                center: [lat, lng],
                                zoom: 16,
                                zoomControl: false,
                                attributionControl: false
                            });
                            mapElement._map = map;

                            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                maxZoom: 19
                            }).addTo(map);
                        } catch (e) {
                            console.error('Map init error:', e);
                            return;
                        }
                    }

                    const map = mapElement._map;
                    map.setView([lat, lng], 16);

                    // Clear old markers
                    map.eachLayer(layer => {
                        if (layer instanceof L.Marker || layer instanceof L.Polyline || layer instanceof L.Circle) {
                            map.removeLayer(layer);
                        }
                    });

                    // Add markers
                    L.marker([lat, lng]).addTo(map).bindPopup('Lokasi Anda');
                    L.marker([SCHOOL_LAT, SCHOOL_LNG], { icon: SCHOOL_MARKER_ICON }).addTo(map).bindPopup('Sekolah');

                    // Draw path and radius circle
                    L.polyline([[lat, lng], [SCHOOL_LAT, SCHOOL_LNG]], { color: '#1b6c80', weight: 2, dashArray: '4,4' }).addTo(map);
                    L.circle([SCHOOL_LAT, SCHOOL_LNG], { color: '#1e7b4f', fillColor: '#1e7b4f', fillOpacity: 0.08, radius: RADIUS_METERS, weight: 1.5 }).addTo(map);

                    // Auto adjust viewport
                    const bounds = L.latLngBounds([[lat, lng], [SCHOOL_LAT, SCHOOL_LNG]]);
                    map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });

                    setTimeout(() => { map.invalidateSize(); }, 300);
                }, 100);
            }

            // Handle Form Submission buttons based on radius
            let formId;
            if (section === 'Masuk') formId = 'absenMasukForm';
            else if (section === 'Pulang') formId = 'absenPulangForm';
            else if (section === 'Izin') formId = 'izinForm';

            const form = document.getElementById(formId);
            if (form) {
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn && section !== 'Izin') {
                    if (distance > RADIUS_METERS) {
                        submitBtn.disabled = true;
                        showRadiusWarning(distance, section);
                    } else if (!registeredDescriptorStr && WAJIB_FOTO) {
                        submitBtn.disabled = true;
                    } else {
                        submitBtn.disabled = false;
                    }
                }
            }
        },
        function (error) {
            document.getElementById('loadingLocationModal').classList.add('hidden');
            console.error('GPS error:', error);

            if (statusEl) {
                statusEl.textContent = "Error GPS";
                statusEl.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#ffedea] text-[#831c1e] border border-[#fecaca]";
            }

            if (retryAttempt < maxRetries) {
                setTimeout(() => { setLocation(section, retryAttempt + 1); }, 2000);
            } else {
                if (infoEl) infoEl.textContent = "Gagal memuat GPS. Pastikan lokasi HP Anda aktif.";
                const retryBtn = document.getElementById(`retryGps${section}`);
                if (retryBtn) retryBtn.classList.remove('hidden');
            }
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
}

// Loading Spinner Helpers
function showLoadingSpinner(title = 'Memproses Wajah...', subtitle = 'Harap tidak menutup halaman ini') {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) {
        const pEls = spinner.querySelectorAll('p');
        if (pEls && pEls.length >= 1) pEls[0].textContent = title;
        if (pEls && pEls.length >= 2) pEls[1].textContent = subtitle;
        spinner.classList.remove('hidden');
    }
}

function hideLoadingSpinner() {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) {
        spinner.classList.add('hidden');
    }
}

// Face detection models loading state (on-demand)
let faceModelsLoaded = false;
let faceModelsLoadingPromise = null;
let faceApiScriptPromise = null;
let useFaceMatching = true;
let useFaceDetection = true;

function ensureFaceApiLibrary() {
    if (typeof faceapi !== 'undefined') {
        return Promise.resolve(true);
    }
    if (faceApiScriptPromise) {
        return faceApiScriptPromise;
    }

    faceApiScriptPromise = new Promise((resolve) => {
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/dist/face-api.js';
        script.async = true;
        script.onload = () => resolve(typeof faceapi !== 'undefined');
        script.onerror = () => {
            console.warn('Gagal memuat library face-api.js dari CDN. Beralih ke mode selfie dasar.');
            resolve(false);
        };
        document.head.appendChild(script);
    });

    return faceApiScriptPromise;
}

async function loadFaceModels() {
    if (faceModelsLoaded) return;
    if (!registeredDescriptorStr) {
        useFaceMatching = false;
        useFaceDetection = false;
        faceModelsLoaded = true;
        return;
    }
    if (faceModelsLoadingPromise) {
        return faceModelsLoadingPromise;
    }

    faceModelsLoadingPromise = (async () => {
        const libReady = await ensureFaceApiLibrary();
        if (!libReady || typeof faceapi === 'undefined') {
            console.warn("faceapi JS library is missing. Switching to basic selfie mode.");
            useFaceMatching = false;
            useFaceDetection = false;
            faceModelsLoaded = true;
            return;
        }

        const modelUrl = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/model';

        // 1. Coba muat model Detector (ssdMobilenetv1 / tinyFaceDetector)
        let detectorLoaded = false;
        try {
            await faceapi.nets.ssdMobilenetv1.loadFromUri(modelUrl);
            detectorLoaded = true;
        } catch (errDetector) {
            console.warn("Gagal memuat ssdMobilenetv1. Mencoba tinyFaceDetector:", errDetector);
            try {
                await faceapi.nets.tinyFaceDetector.loadFromUri(modelUrl);
                detectorLoaded = true;
            } catch (errTiny) {
                console.warn("Gagal memuat tinyFaceDetector juga. Beralih ke mode selfie dasar:", errTiny);
                detectorLoaded = false;
            }
        }

        if (!detectorLoaded) {
            useFaceMatching = false;
            useFaceDetection = false;
            faceModelsLoaded = true;
            return;
        }

        // 2. Jika detector berhasil, coba muat model Landmark & Recognition untuk Face Matching biometrik
        try {
            await faceapi.nets.faceLandmark68Net.loadFromUri(modelUrl);
            await faceapi.nets.faceRecognitionNet.loadFromUri(modelUrl);
            useFaceMatching = true;
            useFaceDetection = true;
        } catch (e) {
            console.warn("Gagal memuat model Landmark/Recognition. Mengalihkan ke Mode Deteksi Wajah saja (Selfie):", e);
            useFaceMatching = false;
            useFaceDetection = true;
        }

        faceModelsLoaded = true;
    })();

    try {
        await faceModelsLoadingPromise;
    } finally {
        faceModelsLoadingPromise = null;
    }
}

function resetFotoInput(input, imgId, hiddenInputId) {
    input.value = '';
    const img = document.getElementById(imgId);
    if (img) {
        img.src = '#';
        img.classList.add('hidden');
        const placeholder = img.nextElementSibling || document.getElementById('noFoto' + imgId.replace('fotoPreview', ''));
        if (placeholder) placeholder.classList.remove('hidden');
    }
    const hidden = document.getElementById(hiddenInputId);
    if (hidden) hidden.value = '';
}

// Helper to accept photo directly when faceapi is not working
function acceptPhotoDirectly(imgElement, imgId, hiddenInputId, input = null) {
    const MAX_WIDTH = 600;
    const MAX_HEIGHT = 600;
    let width = imgElement.width;
    let height = imgElement.height;

    if (width > height) {
        if (width > MAX_WIDTH) { height *= MAX_WIDTH / width; width = MAX_WIDTH; }
    } else {
        if (height > MAX_HEIGHT) { width *= MAX_HEIGHT / height; height = MAX_HEIGHT; }
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(imgElement, 0, 0, width, height);

    const compressed = canvas.toDataURL('image/jpeg', 0.7);
    const img = document.getElementById(imgId);
    if (img) {
        img.src = compressed;
        img.classList.remove('hidden');
    }

    const placeholder = document.getElementById('noFoto' + imgId.replace('fotoPreview', ''));
    if (placeholder) placeholder.classList.add('hidden');

    const hidden = document.getElementById(hiddenInputId);
    if (hidden) hidden.value = compressed;

    // Kosongkan input file agar file kamera mentah tidak ikut terkirim bersama base64 terkompresi
    if (input) input.value = '';
}

async function previewFoto(event, imgId, hiddenInputId) {
    const input = event.target;
    if (input.files && input.files[0]) {
        const isAttendance = (imgId === 'fotoPreviewMasuk' || imgId === 'fotoPreviewPulang');

        // If it is check-in / check-out, verify face reference is registered (only when WAJIB_FOTO is active)
        if (isAttendance && WAJIB_FOTO && !registeredDescriptorStr) {
            showToast("Wajah referensi Anda belum terdaftar! Silakan mendaftarkan wajah Anda di halaman Profil terlebih dahulu.", "error");
            input.value = '';
            return;
        }

        // Tampilkan spinner loading langsung dengan status informatif
        if (isAttendance) {
            showLoadingSpinner("Membaca Foto Selfie...", "Menyiapkan dan mengolah gambar");
        } else {
            showLoadingSpinner("Membaca Dokumen...", "Mengompresi gambar dokumen");
        }

        const file = input.files[0];
        const reader = new FileReader();
        reader.onerror = function () {
            hideLoadingSpinner();
            showToast("Gagal membaca berkas foto.", "error");
        };
        reader.onload = function (e) {
            const imgElement = new Image();
            imgElement.src = e.target.result;
            imgElement.onerror = function () {
                hideLoadingSpinner();
                showToast("Gagal memuat gambar.", "error");
            };
            imgElement.onload = async function () {
                // Mode Foto Opsional: Jika foto kamera tidak wajib dan wajah belum terdaftar, terima foto langsung tanpa face matching
                if (isAttendance && !WAJIB_FOTO && !registeredDescriptorStr) {
                    showToast("Foto selfie diterima (Mode Opsional).", "info");
                    acceptPhotoDirectly(imgElement, imgId, hiddenInputId, input);
                    hideLoadingSpinner();
                    return;
                }

                // Pastikan library face-api.js dimuat on-demand saat dibutuhkan untuk verifikasi wajah
                if (isAttendance && registeredDescriptorStr) {
                    showLoadingSpinner("Memuat Modul Wajah...", "Menyiapkan library Face API");
                    await ensureFaceApiLibrary();
                }

                // FALLBACK 1: If faceapi is completely missing, bypass all checks but still accept the image
                if (isAttendance && typeof faceapi === 'undefined') {
                    showToast("Verifikasi wajah tidak aktif (perangkat tidak mendukung). Foto tetap diterima.", "warning");
                    acceptPhotoDirectly(imgElement, imgId, hiddenInputId, input);
                    hideLoadingSpinner();
                    return;
                }

                if (isAttendance) {
                    showLoadingSpinner("Memuat Model Pendeteksi...", "Menyiapkan modul Face API");
                } else {
                    showLoadingSpinner("Mengompresi Gambar...", "Optimasi ukuran foto");
                }

                try {
                    const MAX_WIDTH = 600;
                    const MAX_HEIGHT = 600;
                    let width = imgElement.width;
                    let height = imgElement.height;

                    if (width > height) {
                        if (width > MAX_WIDTH) { height *= MAX_WIDTH / width; width = MAX_WIDTH; }
                    } else {
                        if (height > MAX_HEIGHT) { width *= MAX_HEIGHT / height; height = MAX_HEIGHT; }
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d', { willReadFrequently: true });
                    ctx.drawImage(imgElement, 0, 0, width, height);

                    if (isAttendance) {
                        let verified = false;
                        let detection = null;

                        // Safely ensure face models state is loaded
                        try {
                            if (!faceModelsLoaded) {
                                showLoadingSpinner("Mengunduh Model Wajah...", "Proses awal muat model Face API");
                            }
                            await loadFaceModels();
                        } catch (loadErr) {
                            console.warn("Error loading face models in preview, using fallback:", loadErr);
                            useFaceMatching = false;
                            useFaceDetection = false;
                            faceModelsLoaded = true;
                        }
                        updateFaceDetectionStatus();

                        // 1. Try Face Matching if active and reference face exists
                        if (useFaceMatching && registeredDescriptorStr) {
                            showLoadingSpinner("Pencocokan Biometrik Wajah...", "Membandingkan fitur wajah selfie dengan data profil");
                            try {
                                detection = await faceapi.detectSingleFace(canvas)
                                    .withFaceLandmarks()
                                    .withFaceDescriptor();

                                if (detection) {
                                    const refDescriptor = Float32Array.from(JSON.parse(registeredDescriptorStr));
                                    const queryDescriptor = detection.descriptor;
                                    const distance = faceapi.euclideanDistance(refDescriptor, queryDescriptor);
                                    console.log("Euclidean distance to reference face:", distance);

                                    if (distance <= 0.6) {
                                        verified = true;
                                        showToast("Pencocokan wajah biometrik berhasil!", "success");
                                    } else {
                                        hideLoadingSpinner();
                                        showToast("Wajah tidak cocok dengan wajah terdaftar! Harap pastikan mengambil foto wajah Anda sendiri.", "error");
                                        resetFotoInput(input, imgId, hiddenInputId);
                                        return;
                                    }
                                } else {
                                    hideLoadingSpinner();
                                    showToast("Wajah tidak terdeteksi! Ambil foto selfie ulang.", "error");
                                    resetFotoInput(input, imgId, hiddenInputId);
                                    return;
                                }
                            } catch (matchErr) {
                                console.warn("Face matching failed/crashed on this device. Falling back to Face Detection only:", matchErr);
                                useFaceMatching = false;
                                // Fall through to face detection below
                            }
                        }

                        // 2. Try simple Face Detection if face matching is not active/failed
                        if (!verified && useFaceDetection) {
                            showLoadingSpinner("Mendeteksi Wajah Selfie...", "Memeriksa keberadaan wajah di foto");
                            try {
                                if (faceapi.nets.ssdMobilenetv1.isLoaded) {
                                    detection = await faceapi.detectSingleFace(canvas);
                                } else if (faceapi.nets.tinyFaceDetector && faceapi.nets.tinyFaceDetector.isLoaded) {
                                    detection = await faceapi.detectSingleFace(canvas, new faceapi.TinyFaceDetectorOptions());
                                }

                                if (!detection) {
                                    hideLoadingSpinner();
                                    showToast("Wajah tidak terdeteksi! Ambil foto selfie ulang dengan wajah menghadap kamera.", "error");
                                    resetFotoInput(input, imgId, hiddenInputId);
                                    return;
                                }
                                showToast("Deteksi wajah berhasil (Mode Fallback Selfie)!", "success");
                                verified = true;
                            } catch (detectErr) {
                                console.warn("Face detection crashed on this device. Bypassing and accepting selfie directly:", detectErr);
                                useFaceDetection = false;
                                showToast("Mode selfie aktif (perangkat tidak mendukung pendeteksian). Foto tetap diterima.", "warning");
                            }
                        }

                        // 3. Fallback Total (Basic Selfie)
                        if (!verified && !useFaceDetection) {
                            showToast("Foto selfie berhasil diambil.", "info");
                        }

                        // Draw bounding box if we have detection coordinates
                        if (detection) {
                            const box = detection.box || (detection.detection && detection.detection.box);
                            if (box) {
                                ctx.strokeStyle = '#1e7b4f';
                                ctx.lineWidth = 4;
                                ctx.strokeRect(box.x, box.y, box.width, box.height);
                            }
                        }
                    }

                    const compressed = canvas.toDataURL('image/jpeg', 0.7);
                    hideLoadingSpinner();

                    const img = document.getElementById(imgId);
                    img.src = compressed;
                    img.classList.remove('hidden');

                    const placeholder = document.getElementById('noFoto' + imgId.replace('fotoPreview', ''));
                    if (placeholder) placeholder.classList.add('hidden');

                    const hidden = document.getElementById(hiddenInputId);
                    if (hidden) hidden.value = compressed;

                    input.value = '';
                } catch (err) {
                    showToast("Gagal memproses gambar: " + err.message, "error");
                    hideLoadingSpinner();
                    resetFotoInput(input, imgId, hiddenInputId);
                }
            }
        }
        reader.readAsDataURL(file);
    }
}

function validateForm(section) {
    if (isConfirmed[section]) {
        return true;
    }

    if ((section === 'Masuk' || section === 'Pulang') && WAJIB_FOTO && !registeredDescriptorStr) {
        showToast("Wajah referensi Anda belum terdaftar! Silakan mendaftarkan wajah Anda di halaman Profil terlebih dahulu.", "error");
        return false;
    }

    if (WAJIB_FOTO) {
        const hiddenInput = document.getElementById(`fotoBase64${section}`);
        if (!hiddenInput || !hiddenInput.value) {
            const label = section === 'Masuk' ? 'Absen Masuk' : (section === 'Pulang' ? 'Absen Pulang' : 'Pengajuan ' + getSelectedIzinMeta().label);
            showToast(`Anda harus mengambil foto selfie terlebih dahulu sebelum mengirim ${label}.`, "error");
            return false;
        }
    }

    showConfirmModal(section);
    return false;
}

let lastRadiusSection = 'Masuk';

function showRadiusWarning(distance, section = 'Masuk') {
    lastRadiusSection = section;
    const modal = document.getElementById('radiusWarningModal');
    const distSpan = document.getElementById('warningDistance');
    const izinBtn = document.getElementById('radiusIzinBtn');
    const hintEl = document.getElementById('radiusActionHint');
    const btnIzin = document.getElementById('tab_izin');
    const izinBlocked = (lastRadiusSection === 'Pulang') || (btnIzin && btnIzin.disabled);

    if (modal && distSpan) {
        distSpan.textContent = Math.round(distance);
        if (izinBtn) {
            izinBtn.classList.toggle('hidden', izinBlocked);
        }
        if (hintEl) {
            if (lastRadiusSection === 'Pulang') {
                hintEl.textContent = 'Anda sudah absen masuk hari ini. Pengajuan izin/DL tidak tersedia untuk tanggal yang sama — silakan kembali ke dalam radius sekolah untuk absen pulang.';
                hintEl.classList.remove('hidden');
            } else {
                hintEl.textContent = '';
                hintEl.classList.add('hidden');
            }
        }
        modal.classList.remove('hidden');
    }
}

function retryLocationFromRadius() {
    const modal = document.getElementById('radiusWarningModal');
    if (modal) modal.classList.add('hidden');
    setLocation(lastRadiusSection || 'Masuk');
}

function showTab(tabName) {
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.add('hidden'));
    const content = document.getElementById(`${tabName}_content`);
    if (content) content.classList.remove('hidden');

    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active', 'bg-white', 'text-[#1b6c80]');
        btn.classList.add('text-slate-400');
    });
    const activeBtn = document.getElementById(`tab_${tabName}`);
    if (activeBtn) {
        activeBtn.classList.add('active', 'bg-white', 'text-[#1b6c80]');
        activeBtn.classList.remove('text-slate-400');
    }

    let section;
    if (tabName === 'absen_masuk') section = 'Masuk';
    else if (tabName === 'absen_pulang') section = 'Pulang';
    else if (tabName === 'izin') section = 'Izin';

    if (section) {
        const mapId = `map${section}`;
        const mapElement = document.getElementById(mapId);
        if (mapElement && mapElement._map) {
            setTimeout(() => { mapElement._map.invalidateSize(); }, 200);
        }
        setLocation(section);

        // Muat face-api.js & modelnya secara on-demand hanya saat tab absen dibuka & wajah sudah terdaftar
        if ((section === 'Masuk' || section === 'Pulang') && registeredDescriptorStr) {
            if (!faceModelsLoaded) {
                loadFaceModels().then(() => {
                    updateFaceDetectionStatus();
                }).catch(err => {
                    console.error("On-demand face models loading failed:", err);
                    useFaceMatching = false;
                    useFaceDetection = false;
                    faceModelsLoaded = true;
                    updateFaceDetectionStatus();
                });
            }
        }
    }
}

function switchToIzinFromRadius() {
    const modal = document.getElementById('radiusWarningModal');
    if (modal) modal.classList.add('hidden');

    const btnIzin = document.getElementById('tab_izin');
    if (lastRadiusSection === 'Pulang' || (btnIzin && btnIzin.disabled)) {
        showToast('Anda sudah absen masuk hari ini. Silakan kembali ke dalam radius sekolah untuk absen pulang.', 'error');
        return;
    }

    showTab('izin');
    const btnMasuk = document.getElementById('tab_absen_masuk');
    if (btnMasuk) {
        btnMasuk.disabled = true;
        btnMasuk.classList.add('opacity-50', 'cursor-not-allowed');
    }
}

function triggerCamera(inputId) {
    document.getElementById(inputId).click();
}

function updateFaceDetectionStatus() {
    const isLoaded = faceModelsLoaded;
    const badges = [
        document.getElementById('faceStatusMasuk'),
        document.getElementById('faceStatusPulang')
    ];

    badges.forEach(badge => {
        if (badge) {
            if (!registeredDescriptorStr && !WAJIB_FOTO) {
                badge.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]";
                badge.textContent = 'Opsional';
                return;
            }

            if (isLoaded) {
                if (useFaceMatching) {
                    badge.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]";
                    badge.textContent = 'Wajah siap';
                } else if (useFaceDetection) {
                    badge.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]";
                    badge.textContent = 'Deteksi wajah';
                } else {
                    badge.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#fffbeb] text-[#92400e] border border-[#fde68a]";
                    badge.textContent = 'Mode selfie';
                }
            } else {
                badge.className = "text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]";
                badge.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Menyiapkan...';
            }
        }
    });

    const labelMasuk = document.getElementById('cameraTriggerTextMasuk');
    const labelPulang = document.getElementById('cameraTriggerTextPulang');
    if (!registeredDescriptorStr && !WAJIB_FOTO) {
        if (labelMasuk) labelMasuk.textContent = "Ambil selfie";
        if (labelPulang) labelPulang.textContent = "Ambil selfie";
    } else if (isLoaded) {
        if (labelMasuk) labelMasuk.textContent = "Ambil selfie";
        if (labelPulang) labelPulang.textContent = "Ambil selfie";
    } else {
        if (labelMasuk) labelMasuk.textContent = "Menyiapkan kamera...";
        if (labelPulang) labelPulang.textContent = "Menyiapkan kamera...";
    }
}

// Initializations on Document Ready / Window Load
document.addEventListener('DOMContentLoaded', () => {
    // Start digital clock
    setInterval(updateClock, 1000);
    updateClock();

    updateFaceDetectionStatus();

    const jenisIzinSelect = document.getElementById('jenisIzinSelect');
    if (jenisIzinSelect) {
        jenisIzinSelect.addEventListener('change', updateIzinFormLabels);
        updateIzinFormLabels();
    }
});

window.onload = function () {
    // Mencegah resubmit form saat reload
    if (window.history.replaceState) {
        window.history.replaceState(null, null, window.location.href);
    }

    // Hapus element toast statis (dari PHP) setelah 4 detik
    setTimeout(() => {
        const staticToasts = document.querySelectorAll('.toast:not(.dynamic-toast)');
        staticToasts.forEach(toast => toast.remove());
    }, 4000);

    let activeTab = 'rekap';
    if (document.getElementById('tab_absen_masuk') && document.getElementById('tab_absen_masuk').classList.contains('active')) activeTab = 'absen_masuk';
    else if (document.getElementById('tab_absen_pulang') && document.getElementById('tab_absen_pulang').classList.contains('active')) activeTab = 'absen_pulang';
    else if (document.getElementById('tab_izin') && document.getElementById('tab_izin').classList.contains('active')) activeTab = 'izin';

    showTab(activeTab);
    updateFaceDetectionStatus();

    // Sesi Keep-Alive Heartbeat (setiap 5 menit)
    setInterval(() => {
        fetch('../utils/keep_alive.php')
            .then(response => response.json())
            .then(data => {
                console.log("Session Keep-Alive status:", data.status);
            })
            .catch(err => {
                console.warn("Session Keep-Alive failed:", err);
            });
    }, 300000);
};
