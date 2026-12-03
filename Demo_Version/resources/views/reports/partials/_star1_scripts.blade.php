@php
    $m = $matrixData['matrices'] ?? [];
@endphp

Chart.defaults.font.family = 'Cairo, sans-serif';
Chart.defaults.font.size = 9;

const commonBarOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    plugins: {
        legend: { display: false },
        datalabels: {
            anchor: 'end',
            align: 'top',
            offset: 1,
            font: { weight: 'bold', size: 9 },
            color: '#0f172a',
            formatter: function(val) { return val > 0 ? val : ''; }
        }
    },
    layout: {
        padding: { top: 14 }
    },
    scales: {
        y: {
            beginAtZero: true,
            ticks: { font: { size: 8 }, precision: 0 },
            grid: { color: '#e2e8f0', borderDash: [3, 3] },
            border: { display: false }
        },
        x: {
            ticks: { font: { size: 8, weight: '600' }, maxRotation: 35, minRotation: 0 },
            grid: { display: false }
        }
    }
};

// 1. رسم الجنس (Doughnut Chart أنيق بألوان الهوية)
safeCreateChart('chart-gender', {
    type: 'doughnut',
    data: {
        labels: {!! json_encode($m['gender']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['gender']['data'] ?? []) !!},
            backgroundColor: ['#0a6168', '#c69a47', '#94a3b8'],
            borderWidth: 2,
            borderColor: '#ffffff',
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        cutout: '56%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: { boxWidth: 10, padding: 6, font: { size: 8.5, weight: 'bold' }, usePointStyle: true }
            },
            datalabels: {
                color: '#ffffff',
                font: { weight: 'bold', size: 9.5 },
                formatter: function(val) { return val > 0 ? val : ''; }
            }
        }
    }
});

// 2. رسم الدرجة الحالية (Bar Chart)
safeCreateChart('chart-rank', {
    type: 'bar',
    data: {
        labels: {!! json_encode($m['ranks']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['ranks']['data'] ?? []) !!},
            backgroundColor: '#0d7982',
            borderRadius: 5,
            maxBarThickness: 28
        }]
    },
    options: commonBarOptions
});

// 3. رسم الموقف الوظيفي (Bar Chart)
safeCreateChart('chart-appointment', {
    type: 'bar',
    data: {
        labels: {!! json_encode($m['position']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['position']['data'] ?? []) !!},
            backgroundColor: '#6366f1',
            borderRadius: 5,
            maxBarThickness: 28
        }]
    },
    options: commonBarOptions
});

// 4. رسم الحالة بكشف الراتب
let payOptions = JSON.parse(JSON.stringify(commonBarOptions));
payOptions.scales.x.ticks.maxRotation = 35;
payOptions.scales.x.ticks.font.size = 8;
safeCreateChart('chart-payroll', {
    type: 'bar',
    data: {
        labels: {!! json_encode($m['payroll']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['payroll']['data'] ?? []) !!},
            backgroundColor: '#10b981',
            borderRadius: 5,
            maxBarThickness: 28
        }]
    },
    options: payOptions
});

// 5. رسم المؤهل العلمي
let qualOptions = JSON.parse(JSON.stringify(commonBarOptions));
qualOptions.scales.x.ticks.maxRotation = 40;
qualOptions.scales.x.ticks.font.size = 7.5;
safeCreateChart('chart-qualification', {
    type: 'bar',
    data: {
        labels: {!! json_encode($m['qualifications']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['qualifications']['data'] ?? []) !!},
            backgroundColor: '#c69a47',
            borderRadius: 5,
            maxBarThickness: 24
        }]
    },
    options: qualOptions
});

// 6. رسم الحالة بشؤون أكاديمية (أشرطة أفقية لقراءة الأسماء العربية بوضوح تام دون التفاف)
safeCreateChart('chart-academic', {
    type: 'bar',
    data: {
        labels: {!! json_encode($m['academicStatus']['labels'] ?? []) !!},
        datasets: [{
            data: {!! json_encode($m['academicStatus']['data'] ?? []) !!},
            backgroundColor: '#b91c1c',
            borderRadius: 4,
            maxBarThickness: 16
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        layout: { padding: { left: 18, right: 4 } },
        plugins: {
            legend: { display: false },
            datalabels: {
                anchor: 'end',
                align: 'end',
                offset: 2,
                font: { weight: 'bold', size: 8.5 },
                color: '#0f172a',
                formatter: function(val) { return val > 0 ? val : ''; }
            }
        },
        scales: {
            x: {
                beginAtZero: true,
                ticks: { font: { size: 8 }, precision: 0 },
                grid: { color: '#e2e8f0', borderDash: [3, 3] },
                border: { display: false }
            },
            y: {
                ticks: { font: { size: 8.5, weight: '600' }, autoSkip: false },
                grid: { display: false }
            }
        }
    }
});
