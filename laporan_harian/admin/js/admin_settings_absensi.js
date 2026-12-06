/**
 * Settings Absensi & Geofencing Map Handlers for Eduvay Laporan Harian
 */

document.addEventListener('DOMContentLoaded', () => {
    // Toast auto-dismiss
    const toast = document.getElementById('toast');
    if (toast) {
        toast.classList.remove('opacity-0');
        setTimeout(() => {
            toast.classList.add('opacity-0');
            setTimeout(() => {
                toast.remove();
            }, 300);
        }, 3500);
    }

    // Initialize Leaflet Map if container exists
    const mapElement = document.getElementById('map');
    if (mapElement && typeof L !== 'undefined') {
        const defaultLat = parseFloat(window.defaultLat) || -6.2088;
        const defaultLng = parseFloat(window.defaultLng) || 106.8456;

        const map = L.map('map').setView([defaultLat, defaultLng], 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(map);

        const marker = L.marker([defaultLat, defaultLng], {
            draggable: true
        }).addTo(map);

        // Update inputs when map is clicked
        map.on('click', function (e) {
            marker.setLatLng(e.latlng);
            const latEl = document.getElementById('latitude');
            const lngEl = document.getElementById('longitude');
            if (latEl) latEl.value = e.latlng.lat.toFixed(6);
            if (lngEl) lngEl.value = e.latlng.lng.toFixed(6);
        });

        // Update inputs when marker dragging ends
        marker.on('dragend', function () {
            const position = marker.getLatLng();
            const latEl = document.getElementById('latitude');
            const lngEl = document.getElementById('longitude');
            if (latEl) latEl.value = position.lat.toFixed(6);
            if (lngEl) lngEl.value = position.lng.toFixed(6);
        });

        function updateMarkerFromInputs() {
            const latEl = document.getElementById('latitude');
            const lngEl = document.getElementById('longitude');
            if (!latEl || !lngEl) return;
            const lat = parseFloat(latEl.value);
            const lng = parseFloat(lngEl.value);
            if (!isNaN(lat) && !isNaN(lng)) {
                marker.setLatLng([lat, lng]);
                map.setView([lat, lng]);
            }
        }

        const latInput = document.getElementById('latitude');
        const lngInput = document.getElementById('longitude');
        if (latInput) latInput.addEventListener('change', updateMarkerFromInputs);
        if (lngInput) lngInput.addEventListener('change', updateMarkerFromInputs);

        // GPS Geolocation button
        const btnGetLocation = document.getElementById('btn-get-location');
        if (btnGetLocation) {
            btnGetLocation.addEventListener('click', function () {
                const locationStatus = document.getElementById('location-status');
                if (!navigator.geolocation) {
                    if (locationStatus) locationStatus.textContent = 'Geolocation tidak didukung peramban Anda.';
                    return;
                }
                if (locationStatus) locationStatus.textContent = 'Menghubungi satelit GPS...';
                navigator.geolocation.getCurrentPosition(function (position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    if (latInput) latInput.value = lat.toFixed(6);
                    if (lngInput) lngInput.value = lng.toFixed(6);
                    marker.setLatLng([lat, lng]);
                    map.setView([lat, lng], 16);
                    if (locationStatus) locationStatus.textContent = 'GPS Terkunci.';
                }, function () {
                    if (locationStatus) locationStatus.textContent = 'Gagal melacak posisi GPS.';
                });
            });
        }

        // Batal / Reset form trigger
        const btnBatal = document.getElementById('btn-batal');
        if (btnBatal) {
            btnBatal.addEventListener('click', function () {
                const form = document.getElementById('settings-form');
                if (form) form.reset();
                
                marker.setLatLng([defaultLat, defaultLng]);
                map.setView([defaultLat, defaultLng], 14);

                const logoPreview = document.getElementById('logo-preview');
                const logoPlaceholder = document.getElementById('logo-placeholder');
                const initialLogo = window.initialSchoolLogo || '';
                
                if (logoPreview) {
                    if (initialLogo) {
                        logoPreview.src = initialLogo;
                        logoPreview.classList.remove('hidden');
                    } else {
                        logoPreview.src = '';
                        logoPreview.classList.add('hidden');
                        if (logoPlaceholder) logoPlaceholder.classList.remove('hidden');
                    }
                }
                const deleteInput = document.getElementById('delete-logo-input');
                if (deleteInput) deleteInput.value = '0';

                const locationStatus = document.getElementById('location-status');
                if (locationStatus) locationStatus.textContent = '';
            });
        }
    }

    // Image file upload preview logic
    const schoolLogoInput = document.getElementById('school_logo');
    const logoPreview = document.getElementById('logo-preview');
    const removeLogoBtn = document.getElementById('btn-remove-logo');
    const logoPlaceholder = document.getElementById('logo-placeholder');

    if (schoolLogoInput) {
        schoolLogoInput.addEventListener('change', function (event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    if (logoPreview) {
                        logoPreview.src = e.target.result;
                        logoPreview.classList.remove('hidden');
                    }
                    if (logoPlaceholder) {
                        logoPlaceholder.classList.add('hidden');
                    }
                    const deleteInput = document.getElementById('delete-logo-input');
                    if (deleteInput) deleteInput.value = '0';
                };
                reader.readAsDataURL(file);
            }
        });
    }

    if (removeLogoBtn) {
        removeLogoBtn.addEventListener('click', function () {
            if (schoolLogoInput) schoolLogoInput.value = '';
            if (logoPreview) {
                logoPreview.src = '';
                logoPreview.classList.add('hidden');
            }
            if (logoPlaceholder) {
                logoPlaceholder.classList.remove('hidden');
            }
            const deleteInput = document.getElementById('delete-logo-input');
            if (deleteInput) deleteInput.value = '1';
        });
    }
});
