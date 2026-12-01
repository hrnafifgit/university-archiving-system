<?php
    $m = $matrixData['matrices'] ?? [];
?>

Chart.defaults.font.family = 'Cairo, sans-serif';
Chart.defaults.font.size = 8;

const commonBarOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    plugins: {
        legend: { display: false },
        datalabels: {
            anchor: 'end',
            align: 'top',
            offset: 0,
            font: { weight: 'bold', size: 8 },
            color: '#1e293b',
            formatter: function(val) { return val > 0 ? val : ''; }
        }
    },
    scales: {
        y: {
            beginAtZero: true,
            ticks: { font: { size: 7.5 }, stepSize: 5 },
            grid: { color: '#e2e8f0' }
        },
        x: {
            ticks: { font: { size: 7, weight: 'bold' }, maxRotation: 45, minRotation: 45 },
            grid: { display: false }
        }
    }
};

// 1. رسم الجنس (Pie Chart)
safeCreateChart('chart-gender', {
    type: 'pie',
    data: {
        labels: <?php echo json_encode($m['gender']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['gender']['data'] ?? []); ?>,
            backgroundColor: ['#4682b4', '#d9534f', '#a0aec0'],
            borderWidth: 1,
            borderColor: '#ffffff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: { boxWidth: 8, padding: 3, font: { size: 7.5, weight: 'bold' } }
            },
            datalabels: {
                color: '#ffffff',
                font: { weight: 'bold', size: 8.5 },
                formatter: function(val) { return val > 0 ? val : ''; }
            }
        }
    }
});

// 2. رسم الدرجة الحالية (Bar Chart)
safeCreateChart('chart-rank', {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($m['ranks']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['ranks']['data'] ?? []); ?>,
            backgroundColor: '#d0533f',
            borderRadius: 1
        }]
    },
    options: commonBarOptions
});

// 3. رسم الموقف الوظيفي (Bar Chart)
safeCreateChart('chart-appointment', {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($m['position']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['position']['data'] ?? []); ?>,
            backgroundColor: '#8770a9',
            borderRadius: 1
        }]
    },
    options: commonBarOptions
});

// 4. رسم الحالة بكشف الراتب
let payOptions = JSON.parse(JSON.stringify(commonBarOptions));
payOptions.scales.x.ticks.maxRotation = 60;
payOptions.scales.x.ticks.minRotation = 60;
payOptions.scales.x.ticks.font.size = 6.5;
safeCreateChart('chart-payroll', {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($m['payroll']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['payroll']['data'] ?? []); ?>,
            backgroundColor: '#cc4c39',
            borderRadius: 1
        }]
    },
    options: payOptions
});

// 5. رسم المؤهل العلمي
let qualOptions = JSON.parse(JSON.stringify(commonBarOptions));
qualOptions.scales.x.ticks.maxRotation = 60;
qualOptions.scales.x.ticks.minRotation = 60;
qualOptions.scales.x.ticks.font.size = 6.5;
safeCreateChart('chart-qualification', {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($m['qualifications']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['qualifications']['data'] ?? []); ?>,
            backgroundColor: '#b82e24',
            borderRadius: 1
        }]
    },
    options: qualOptions
});

// 6. رسم الحالة بشؤون أكاديمية
let acadOptions = JSON.parse(JSON.stringify(commonBarOptions));
acadOptions.scales.y.ticks.stepSize = 1;
acadOptions.scales.x.ticks.maxRotation = 90;
acadOptions.scales.x.ticks.minRotation = 90;
acadOptions.scales.x.ticks.font.size = 6;
safeCreateChart('chart-academic', {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($m['academicStatus']['labels'] ?? []); ?>,
        datasets: [{
            data: <?php echo json_encode($m['academicStatus']['data'] ?? []); ?>,
            backgroundColor: '#d0533f',
            borderRadius: 1
        }]
    },
    options: acadOptions
});
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\reports\partials\_star1_scripts.blade.php ENDPATH**/ ?>