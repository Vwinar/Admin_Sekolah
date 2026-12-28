/**
 * Admin Statistik & Chart.js Handlers — Eduvay Framed-Sheet System
 * Anti-slop rules: single data hue (#1b6c80) with neutral companion tones,
 * straight line segments, horizontal gridlines only, sentence-case labels,
 * tabular numerals, zero legends on single-series charts, integer count ticks.
 *
 * Lazy tab rendering prevents Chart.js infinite resize loops inside hidden/flex containers.
 */

(function () {
    const chartInstances = {};
    const tabInitializers = {};

    function mountChart(canvasId, config) {
        const el = document.getElementById(canvasId);
        if (!el || typeof Chart === 'undefined') return null;

        if (chartInstances[canvasId]) {
            chartInstances[canvasId].resize();
            return chartInstances[canvasId];
        }

        // Force parent bounds so Chart.js ResizeObserver can never expand endlessly
        const parent = el.parentElement;
        if (parent) {
            parent.style.position = 'relative';
            parent.style.width = '100%';
            parent.style.maxWidth = '100%';
            parent.style.minWidth = '0';
        }

        const instance = new Chart(el, config);
        chartInstances[canvasId] = instance;
        return instance;
    }

    window.renderAdminStatistikTab = function (tabName) {
        const initFn = tabInitializers[tabName];
        if (typeof initFn === 'function') {
            initFn();
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (typeof Chart === 'undefined' || typeof window.adminStatistikData === 'undefined') return;

        const statsData = window.adminStatistikData;

        const PALETTE = {
            accent: '#1b6c80',
            accentMid: '#4c8e9e',
            accentSoft: '#8fb8c2',
            accentTint: 'rgba(27, 108, 128, 0.08)',
            neutral: '#94a0a8',
            neutralLight: '#cbd3d8',
            ink: '#131416',
            muted: '#595d60',
            grid: '#e4e7e9',
            positive: '#1e7b4f',
            warning: '#b45309',
            negative: '#c4242a'
        };

        const STATUS_COLORS = {
            'hadir': PALETTE.positive,
            'sakit': PALETTE.accentMid,
            'izin': PALETTE.warning,
            'alpa': PALETTE.negative,
            'alpha': PALETTE.negative,
            'bolos': PALETTE.negative
        };

        const MONO_RAMP = [
            PALETTE.accent,
            PALETTE.accentMid,
            PALETTE.accentSoft,
            PALETTE.neutral,
            PALETTE.neutralLight
        ];

        Chart.defaults.font.family = "'IBM Plex Sans', system-ui, -apple-system, sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.color = PALETTE.muted;

        const baseTooltip = {
            backgroundColor: '#ffffff',
            titleColor: PALETTE.ink,
            bodyColor: PALETTE.muted,
            footerColor: PALETTE.ink,
            borderColor: '#cdced1',
            borderWidth: 1,
            padding: 10,
            cornerRadius: 6,
            displayColors: true,
            boxPadding: 5,
            titleFont: { weight: '600', size: 12 },
            bodyFont: { weight: '400', size: 12 },
            footerFont: { weight: '600', size: 12 }
        };

        const baseGridY = {
            color: PALETTE.grid,
            drawTicks: false
        };

        const baseBorderNone = { display: false };

        const legendTop = {
            display: true,
            position: 'top',
            align: 'start',
            labels: {
                boxWidth: 8,
                boxHeight: 8,
                usePointStyle: true,
                pointStyle: 'circle',
                padding: 16,
                color: PALETTE.muted,
                font: { size: 12, weight: '500' }
            }
        };

        const countTickConfig = {
            beginAtZero: true,
            ticks: {
                precision: 0,
                color: PALETTE.muted,
                padding: 8
            },
            grid: baseGridY,
            border: baseBorderNone
        };

        // Tab 1: Demografi
        tabInitializers.demografi = function () {
            if (statsData.perKelasLabels && statsData.perKelasLabels.length > 0) {
                const hasGenderBreakdown =
                    (statsData.lakiLakiData || []).some(v => Number(v) > 0) ||
                    (statsData.perempuanData || []).some(v => Number(v) > 0);

                const datasets = hasGenderBreakdown
                    ? [
                        {
                            label: 'Laki-laki',
                            data: statsData.lakiLakiData,
                            backgroundColor: PALETTE.accent,
                            borderRadius: { topLeft: 0, topRight: 0 },
                            maxBarThickness: 44
                        },
                        {
                            label: 'Perempuan',
                            data: statsData.perempuanData,
                            backgroundColor: PALETTE.accentSoft,
                            borderRadius: { topLeft: 2, topRight: 2 },
                            maxBarThickness: 44
                        }
                    ]
                    : [
                        {
                            label: 'Jumlah siswa',
                            data: statsData.perKelasTotals || [],
                            backgroundColor: PALETTE.accent,
                            borderRadius: { topLeft: 2, topRight: 2 },
                            maxBarThickness: 44
                        }
                    ];

                mountChart('chartPerKelas', {
                    type: 'bar',
                    data: { labels: statsData.perKelasLabels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: hasGenderBreakdown ? legendTop : { display: false },
                            tooltip: {
                                ...baseTooltip,
                                callbacks: {
                                    footer: hasGenderBreakdown
                                        ? (items) => 'Total: ' + items.reduce((s, it) => s + Number(it.parsed.y || 0), 0)
                                        : undefined
                                }
                            }
                        },
                        scales: {
                            x: {
                                stacked: hasGenderBreakdown,
                                grid: { display: false },
                                border: { color: PALETTE.grid },
                                ticks: { color: PALETTE.muted }
                            },
                            y: {
                                stacked: hasGenderBreakdown,
                                ...countTickConfig
                            }
                        }
                    }
                });
            }

            if (statsData.genderValues && statsData.genderValues.some(v => Number(v) > 0)) {
                mountChart('chartGender', {
                    type: 'doughnut',
                    data: {
                        labels: statsData.genderLabels,
                        datasets: [{
                            data: statsData.genderValues,
                            backgroundColor: [PALETTE.accent, PALETTE.accentSoft],
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: {
                            legend: legendTop,
                            tooltip: baseTooltip
                        }
                    }
                });
            }
        };

        // Tab 2: Akademik
        tabInitializers.akademik = function () {
            if (statsData.nilaiRataSubjects && statsData.nilaiRataSubjects.length > 0) {
                mountChart('chartNilaiRata', {
                    type: 'bar',
                    data: {
                        labels: statsData.nilaiRataSubjects,
                        datasets: [{
                            label: 'Rata-rata nilai',
                            data: statsData.nilaiRataValues.map(v => Number(Number(v).toFixed(1))),
                            backgroundColor: PALETTE.accent,
                            borderRadius: { topLeft: 2, topRight: 2 },
                            maxBarThickness: 48
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: baseTooltip
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { color: PALETTE.grid },
                                ticks: { color: PALETTE.muted }
                            },
                            y: {
                                beginAtZero: true,
                                max: 100,
                                ticks: { stepSize: 20, color: PALETTE.muted, padding: 8 },
                                grid: baseGridY,
                                border: baseBorderNone
                            }
                        }
                    }
                });
            }

            if (statsData.prestasiLabels && statsData.prestasiLabels.length > 0) {
                mountChart('chartPrestasi', {
                    type: 'doughnut',
                    data: {
                        labels: statsData.prestasiLabels,
                        datasets: [{
                            data: statsData.prestasiValues,
                            backgroundColor: statsData.prestasiLabels.map((_, i) => MONO_RAMP[i % MONO_RAMP.length]),
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: {
                            legend: legendTop,
                            tooltip: baseTooltip
                        }
                    }
                });
            }
        };

        // Tab 3: Non-Akademik
        tabInitializers.nonakademik = function () {
            if (statsData.kehadiranValues && statsData.kehadiranValues.some(v => Number(v) > 0)) {
                const bgColors = (statsData.kehadiranLabels || []).map(lbl => {
                    const key = String(lbl || '').toLowerCase().trim();
                    return STATUS_COLORS[key] || PALETTE.neutral;
                });

                mountChart('chartKehadiran', {
                    type: 'doughnut',
                    data: {
                        labels: statsData.kehadiranLabels,
                        datasets: [{
                            data: statsData.kehadiranValues,
                            backgroundColor: bgColors,
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: {
                            legend: legendTop,
                            tooltip: baseTooltip
                        }
                    }
                });
            }

            if (statsData.ekstraLabels && statsData.ekstraLabels.length > 0) {
                mountChart('chartEkstra', {
                    type: 'bar',
                    data: {
                        labels: statsData.ekstraLabels,
                        datasets: [{
                            label: 'Jumlah peserta',
                            data: statsData.ekstraValues,
                            backgroundColor: PALETTE.accent,
                            borderRadius: { topRight: 2, bottomRight: 2 },
                            maxBarThickness: 28
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: baseTooltip
                        },
                        scales: {
                            x: {
                                ...countTickConfig,
                                grid: { color: PALETTE.grid, drawTicks: false }
                            },
                            y: {
                                grid: { display: false },
                                border: { color: PALETTE.grid },
                                ticks: { color: PALETTE.ink }
                            }
                        }
                    }
                });
            }

            if (statsData.pelanggaranLabels && statsData.pelanggaranLabels.length > 0) {
                mountChart('chartPelanggaran', {
                    type: 'bar',
                    data: {
                        labels: statsData.pelanggaranLabels,
                        datasets: [{
                            label: 'Jumlah kasus',
                            data: statsData.pelanggaranValues,
                            backgroundColor: PALETTE.negative,
                            borderRadius: { topLeft: 2, topRight: 2 },
                            maxBarThickness: 44
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: baseTooltip
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { color: PALETTE.grid },
                                ticks: { color: PALETTE.muted }
                            },
                            y: countTickConfig
                        }
                    }
                });
            }
        };

        // Tab 4: Bimbingan
        tabInitializers.bimbingan = function () {
            if (statsData.bkTypeLabels && statsData.bkTypeLabels.length > 0) {
                mountChart('chartBkType', {
                    type: 'doughnut',
                    data: {
                        labels: statsData.bkTypeLabels,
                        datasets: [{
                            data: statsData.bkTypeValues,
                            backgroundColor: statsData.bkTypeLabels.map((_, i) => MONO_RAMP[i % MONO_RAMP.length]),
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: {
                            legend: legendTop,
                            tooltip: baseTooltip
                        }
                    }
                });
            }

            if (statsData.bkTrendLabels && statsData.bkTrendLabels.length > 0) {
                mountChart('chartBkTrend', {
                    type: 'line',
                    data: {
                        labels: statsData.bkTrendLabels,
                        datasets: [{
                            label: 'Jumlah konsultasi',
                            data: statsData.bkTrendValues,
                            borderColor: PALETTE.accent,
                            backgroundColor: PALETTE.accentTint,
                            borderWidth: 2,
                            pointRadius: 0,
                            pointHoverRadius: 4,
                            pointHoverBackgroundColor: PALETTE.accent,
                            tension: 0,
                            fill: true
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: baseTooltip
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { color: PALETTE.grid },
                                ticks: { color: PALETTE.muted }
                            },
                            y: countTickConfig
                        }
                    }
                });
            }
        };

        // Tab 5: Mutasi & Alumni
        tabInitializers.alumni = function () {
            if (statsData.mutasiLabels && statsData.mutasiLabels.length > 0) {
                mountChart('chartMutasi', {
                    type: 'doughnut',
                    data: {
                        labels: statsData.mutasiLabels,
                        datasets: [{
                            data: statsData.mutasiValues,
                            backgroundColor: statsData.mutasiLabels.map((_, i) => MONO_RAMP[i % MONO_RAMP.length]),
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '72%',
                        plugins: {
                            legend: legendTop,
                            tooltip: baseTooltip
                        }
                    }
                });
            }
        };

        // Render only the initially active tab
        const activePanel = document.querySelector('.tab-content.active');
        const initialTab = activePanel ? activePanel.id.replace('tab-', '') : 'demografi';
        window.renderAdminStatistikTab(initialTab);
    });
})();
