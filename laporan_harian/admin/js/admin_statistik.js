/**
 * Admin Statistik & Chart.js Handlers for Eduvay Laporan Harian
 */

document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined' || typeof window.adminStatistikData === 'undefined') return;

    const statsData = window.adminStatistikData;
    const colors = {
        primary: ['#667eea', '#764ba2', '#f093fb', '#f5576c', '#4facfe', '#00f2fe', '#11998e', '#38ef7d'],
        success: ['#11998e', '#38ef7d'],
        warning: ['#f093fb', '#f5576c'],
        info: ['#4facfe', '#00f2fe']
    };

    // Chart Per Kelas (Stacked Bar Chart)
    const elPerKelas = document.getElementById('chartPerKelas');
    if (elPerKelas && statsData.perKelasLabels && statsData.perKelasLabels.length > 0) {
        new Chart(elPerKelas, {
            type: 'bar',
            data: {
                labels: statsData.perKelasLabels,
                datasets: [
                    {
                        label: 'Laki-laki',
                        data: statsData.lakiLakiData,
                        backgroundColor: '#667eea',
                        borderRadius: 8,
                        barThickness: 40
                    },
                    {
                        label: 'Perempuan',
                        data: statsData.perempuanData,
                        backgroundColor: '#f5576c',
                        borderRadius: 8,
                        barThickness: 40
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: { padding: 15, font: { size: 14 } }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0,0,0,0.8)',
                        padding: 12,
                        borderRadius: 8,
                        callbacks: {
                            footer: function (tooltipItems) {
                                let total = 0;
                                tooltipItems.forEach(function (tooltipItem) {
                                    total += tooltipItem.parsed.y;
                                });
                                return 'Total: ' + total;
                            }
                        }
                    }
                },
                scales: {
                    x: { stacked: true },
                    y: { stacked: true, beginAtZero: true, ticks: { stepSize: 5 } }
                }
            }
        });
    }

    // Chart Gender (Doughnut Chart)
    const elGender = document.getElementById('chartGender');
    if (elGender && statsData.genderLabels && statsData.genderLabels.length > 0) {
        new Chart(elGender, {
            type: 'doughnut',
            data: {
                labels: statsData.genderLabels,
                datasets: [{
                    data: statsData.genderValues,
                    backgroundColor: ['#667eea', '#f5576c'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { padding: 20, font: { size: 14 } } }
                }
            }
        });
    }

    // Chart Nilai Rata-rata (Bar Chart)
    const elNilaiRata = document.getElementById('chartNilaiRata');
    if (elNilaiRata && statsData.nilaiRataSubjects && statsData.nilaiRataSubjects.length > 0) {
        new Chart(elNilaiRata, {
            type: 'bar',
            data: {
                labels: statsData.nilaiRataSubjects,
                datasets: [{
                    label: 'Nilai Rata-rata',
                    data: statsData.nilaiRataValues,
                    backgroundColor: colors.primary,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, max: 100, ticks: { stepSize: 10 } }
                }
            }
        });
    }

    // Chart Kehadiran (Pie Chart)
    const elKehadiran = document.getElementById('chartKehadiran');
    if (elKehadiran && statsData.kehadiranLabels && statsData.kehadiranLabels.length > 0) {
        new Chart(elKehadiran, {
            type: 'pie',
            data: {
                labels: statsData.kehadiranLabels,
                datasets: [{
                    data: statsData.kehadiranValues,
                    backgroundColor: ['#38ef7d', '#f5576c', '#00f2fe', '#764ba2'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 20 } } }
            }
        });
    }

    // Chart Ekstrakurikuler (Horizontal Bar)
    const elEkstra = document.getElementById('chartEkstra');
    if (elEkstra && statsData.ekstraLabels && statsData.ekstraLabels.length > 0) {
        new Chart(elEkstra, {
            type: 'bar',
            data: {
                labels: statsData.ekstraLabels,
                datasets: [{
                    label: 'Jumlah Peserta',
                    data: statsData.ekstraValues,
                    backgroundColor: colors.info,
                    borderRadius: 8
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true } }
            }
        });
    }

    // Chart Prestasi (Doughnut)
    const elPrestasi = document.getElementById('chartPrestasi');
    if (elPrestasi && statsData.prestasiLabels && statsData.prestasiLabels.length > 0) {
        new Chart(elPrestasi, {
            type: 'doughnut',
            data: {
                labels: statsData.prestasiLabels,
                datasets: [{
                    data: statsData.prestasiValues,
                    backgroundColor: colors.primary,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 20 } } }
            }
        });
    }

    // Chart Pelanggaran (Bar)
    const elPelanggaran = document.getElementById('chartPelanggaran');
    if (elPelanggaran && statsData.pelanggaranLabels && statsData.pelanggaranLabels.length > 0) {
        new Chart(elPelanggaran, {
            type: 'bar',
            data: {
                labels: statsData.pelanggaranLabels,
                datasets: [{
                    label: 'Jumlah Pelanggaran',
                    data: statsData.pelanggaranValues,
                    backgroundColor: colors.warning,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }

    // Chart BK Type & Trend
    const elBkType = document.getElementById('chartBkType');
    if (elBkType && statsData.bkTypeLabels && statsData.bkTypeLabels.length > 0) {
        new Chart(elBkType, {
            type: 'pie',
            data: {
                labels: statsData.bkTypeLabels,
                datasets: [{
                    data: statsData.bkTypeValues,
                    backgroundColor: colors.info,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 20 } } }
            }
        });
    }

    const elBkTrend = document.getElementById('chartBkTrend');
    if (elBkTrend && statsData.bkTrendLabels && statsData.bkTrendLabels.length > 0) {
        new Chart(elBkTrend, {
            type: 'line',
            data: {
                labels: statsData.bkTrendLabels,
                datasets: [{
                    label: 'Jumlah Konsultasi',
                    data: statsData.bkTrendValues,
                    borderColor: '#764ba2',
                    backgroundColor: 'rgba(118, 75, 162, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }

    // Chart Mutasi (Doughnut)
    const elMutasi = document.getElementById('chartMutasi');
    if (elMutasi && statsData.mutasiLabels && statsData.mutasiLabels.length > 0) {
        new Chart(elMutasi, {
            type: 'doughnut',
            data: {
                labels: statsData.mutasiLabels,
                datasets: [{
                    data: statsData.mutasiValues,
                    backgroundColor: colors.primary,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 20 } } }
            }
        });
    }
});
