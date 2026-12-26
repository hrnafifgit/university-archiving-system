<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>البطاقة الوظيفية — {{ $employee->full_name_ar }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fonts/cairo/cairo.css') }}">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        html, body { margin: 0; padding: 0; font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif; background: #e2e8f0; color: #1e293b; }
        .toolbar { background: #fff; border-bottom: 1px solid #cbd5e1; padding: 10px 18px; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; border-radius: 8px; padding: 7px 14px; font-family: inherit; font-size: 12px; font-weight: 800; cursor: pointer; text-decoration: none; border: 1px solid #cbd5e1; background: #f8fafc; color: #1e293b; }
        .btn-primary { background: #0e5638; border-color: #0e5638; color: #fff; }
        .stage { display: flex; justify-content: center; padding: 24px 12px; }
        .id-card-sheet-root { width: 794px; padding: 36px 24px; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 10px 28px -8px rgba(15,23,42,.18); display: flex; flex-direction: column; align-items: center; }
        .id-card-pair { display: flex; flex-wrap: wrap; justify-content: center; gap: 20px; width: 100%; }
        .id-card-slot { display: flex; flex-direction: column; align-items: center; }
        .mod-card { width: 85.6mm; height: 53.98mm; background: #f8fbfa; border: 0.3mm solid #d1e3dd; border-radius: 3.2mm; overflow: hidden; position: relative; display: flex; flex-direction: column; box-shadow: 0 10px 22px -10px rgba(15,23,42,.25); }
        .mod-card-wave { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 0; }
        .mod-front-header { position: relative; z-index: 2; height: 12.8mm; padding: 0.4mm 4.2mm 0.2mm; display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; flex-shrink: 0; }
        .mod-hdr-ar { font-size: 7.4pt; font-weight: 800; color: #1e293b; text-align: right; }
        .mod-hdr-en { font-size: 6.2pt; font-weight: 800; color: #1e293b; text-align: left; letter-spacing: 0.02em; white-space: nowrap; }
        .mod-hdr-logo { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.35mm; }
        .mod-hdr-logo img.mod-hdr-shield { height: 6.8mm; width: auto; max-width: 24mm; object-fit: contain; display: block; }
        .mod-hdr-logo img.mod-hdr-wordmark { height: 4.3mm; width: auto; max-width: 24mm; object-fit: contain; display: block; }
        .mod-hdr-logo-text { font-size: 5pt; font-weight: 800; color: #0e5638; line-height: 1; white-space: nowrap; }
        .mod-front-body { position: relative; z-index: 2; flex: 1; display: flex; align-items: stretch; justify-content: space-between; gap: 2.8mm; padding: 2mm 4.2mm 2.8mm; min-height: 0; }
        .mod-fields { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: space-between; padding: 0; }
        .mod-fields-list { flex: 1; display: flex; flex-direction: column; justify-content: center; gap: 2.1mm; }
        .mod-row { display: flex; align-items: baseline; justify-content: flex-start; gap: 1.2mm; line-height: 1.3; }
        .mod-label { width: auto; display: flex; align-items: center; flex-shrink: 0; }
        .mod-lbl-ar { font-size: 5.7pt; font-weight: 800; color: #0f172a; white-space: nowrap; }
        .mod-value { flex: 1; min-width: 0; font-size: 5.8pt; font-weight: 700; color: #0f172a; text-align: right; white-space: normal; overflow-wrap: break-word; }
        .mod-val-name { font-size: 6.5pt; font-weight: 800; }
        .mod-val-mono { font-family: ui-monospace, Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; text-align: right; font-size: 5.9pt; font-weight: 700; white-space: nowrap; }
        .mod-front-signs { margin-top: 0; padding-top: 1.5mm; flex-shrink: 0; display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 2mm; align-items: end; }
        .mod-sign { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 0.7mm; min-width: 0; }
        .mod-sign-line { width: 100%; max-width: 24mm; height: 4.2mm; border-bottom: 0.2mm solid #64748b; }
        .mod-sign-lbl { font-size: 4.9pt; font-weight: 800; color: #0f172a; line-height: 1.25; white-space: nowrap; }
        .mod-media-col { width: 17.5mm; display: flex; flex-direction: column; align-items: center; justify-content: space-between; gap: 1.8mm; flex-shrink: 0; padding: 0.4mm 0; }
        .mod-photo-box { width: 16.4mm; height: 19mm; border-radius: 5.2mm 1.2mm 5.2mm 1.2mm; border: 0.45mm solid #b5ded3; background: #fff; overflow: hidden; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .mod-photo-box img { width: 100%; height: 100%; object-fit: cover; object-position: top center; }
        .mod-photo-fallback { width: 100%; height: 100%; display: flex; align-items: flex-end; justify-content: center; color: #64748b; background: #eef4f2; font-size: 11pt; }
        .mod-photo-fallback svg { width: 78%; height: 82%; display: block; }
        .mod-photo-box img.mod-photo-fallback-img { width: 100%; height: 100%; object-fit: cover; object-position: top center; display: block; }
        .mod-qr-box { width: 15.8mm; height: 15.8mm; border-radius: 1.4mm 5.2mm 1.4mm 5.2mm; border: 0.45mm solid #b5ded3; background: #fff; padding: 1.4mm; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0; }
        .mod-qr-box svg { width: 100%; height: 100%; display: block; }
        .mod-card-back { align-items: center; justify-content: center; padding: 7mm; text-align: center; }
        .mod-back-warning { position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; gap: 2.2mm; max-width: 68mm; }
        .mod-warn-title { font-size: 9pt; font-weight: 900; color: #0e5638; line-height: 1.2; }
        .mod-warn-text { margin: 0; font-size: 7pt; font-weight: 700; color: #1e293b; line-height: 1.65; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            html, body { background: #fff !important; }
            .toolbar, .print\:hidden { display: none !important; }
            .stage { padding: 0 !important; }
            .id-card-sheet-root { width: 100% !important; border: none !important; box-shadow: none !important; background: #fff !important; padding: 0 !important; }
            .id-card-pair { flex-wrap: nowrap !important; gap: 8mm !important; }
            .id-card-slot { border: 0.25mm dashed #94a3b8 !important; padding: 2mm !important; border-radius: 3.4mm !important; }
            .mod-card { box-shadow: none !important; border: 0.35mm solid #94a3b8 !important; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ $isOwnProfile ? route('profile.self') : route('employees.show', $employee->employee_id) }}" class="btn">العودة لملف الكادر</a>
        <button type="button" class="btn btn-primary" data-print-trigger onclick="window.uasSafePrint(this)">طباعة البطاقة (الوجهين)</button>
    </div>
    <div class="stage">
        @include('reports.partials._individual_preview_id_card')
    </div>
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            var printing = false;
            var timer = null;
            var nativePrint = window.print.bind(window);
            function setLocked(locked) {
                document.querySelectorAll('[data-print-trigger]').forEach(function (btn) {
                    btn.disabled = locked;
                    btn.setAttribute('aria-busy', locked ? 'true' : 'false');
                    btn.style.opacity = locked ? '0.6' : '';
                    btn.style.pointerEvents = locked ? 'none' : '';
                });
            }
            function unlock() {
                printing = false;
                if (timer) { clearTimeout(timer); timer = null; }
                setLocked(false);
            }
            window.uasSafePrint = function () {
                if (printing) return;
                printing = true;
                setLocked(true);
                try { nativePrint(); } finally {
                    timer = setTimeout(unlock, 2500);
                }
            };
            window.print = window.uasSafePrint;
            window.addEventListener('beforeprint', function () { printing = true; setLocked(true); });
            window.addEventListener('afterprint', unlock);
            window.addEventListener('pageshow', unlock);
        })();
    </script>
</body>
</html>
