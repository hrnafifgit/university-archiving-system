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
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #e2e8f0;
            color: #0f172a;
        }
        .toolbar {
            background: #fff;
            border-bottom: 1px solid #cbd5e1;
            padding: 10px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 8px;
            padding: 7px 14px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #1e293b;
        }
        .btn-primary { background: #0e5638; border-color: #0e5638; color: #fff; }
        .stage { display: flex; justify-content: center; padding: 24px 12px; }
        .id-card-sheet-root {
            width: 794px;
            padding: 36px 24px 26px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-shadow: 0 10px 28px -8px rgba(15, 23, 42, 0.2);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 22px;
        }
        .id-card-pair { display: flex; flex-wrap: wrap; justify-content: center; gap: 20px; width: 100%; }
        .id-card-slot { display: flex; flex-direction: column; align-items: center; gap: 8px; }
        .id-card-slot-label { font-size: 11px; font-weight: 800; color: #334155; background: #fff; border: 1px solid #cbd5e1; padding: 2px 14px; border-radius: 999px; }
        .ibb-card { --ibb-accent: #0e5638; --ibb-accent-dark: #093c27; --ibb-gold: #c59a2d; width: 85.6mm; height: 53.98mm; background: #fff; border: 0.35mm solid #cbd5e1; border-radius: 2.8mm; overflow: hidden; position: relative; display: flex; flex-direction: column; box-shadow: 0 6px 18px -6px rgba(15,23,42,.24); }
        .ibb-card.is-academic { --ibb-accent: #0b3d6d; --ibb-accent-dark: #082b4d; }
        .ibb-card-watermark { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; z-index: 0; padding-top: 7mm; }
        .ibb-card-watermark img { width: 48mm; height: auto; opacity: 0.065; }
        .ibb-gold-bar { height: 0.8mm; width: 100%; background: var(--ibb-gold); position: relative; z-index: 2; flex-shrink: 0; }
        .ibb-front-band { position: relative; z-index: 2; background: linear-gradient(135deg, var(--ibb-accent) 0%, var(--ibb-accent-dark) 100%); color: #fff; padding: 1.6mm 3mm; display: flex; align-items: center; justify-content: space-between; gap: 2mm; flex-shrink: 0; }
        .ibb-brand-group { display: flex; align-items: center; gap: 1.8mm; min-width: 0; }
        .ibb-logo-badge { background: #fff; border-radius: 1.2mm; padding: 0.5mm 1.1mm; display: flex; align-items: center; justify-content: center; height: 7.4mm; flex-shrink: 0; }
        .ibb-logo-badge img { height: 6.2mm; width: auto; object-fit: contain; display: block; }
        .ibb-brand-text { line-height: 1.15; }
        .ibb-brand-ar { font-size: 8.6pt; font-weight: 900; }
        .ibb-brand-en { font-size: 4pt; font-weight: 700; letter-spacing: 0.6pt; color: rgba(255,255,255,.82); font-family: ui-sans-serif, system-ui, sans-serif; }
        .ibb-type-pill { background: rgba(255,255,255,.14); border: 0.25mm solid rgba(255,255,255,.38); color: #fff; font-size: 5.5pt; font-weight: 800; padding: 0.7mm 2.4mm; border-radius: 999px; white-space: nowrap; flex-shrink: 0; }
        .ibb-front-body { position: relative; z-index: 2; flex: 1; display: flex; align-items: center; justify-content: space-between; gap: 3mm; padding: 2.6mm 3mm 1.4mm; min-height: 0; }
        .ibb-fields { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; gap: 1.7mm; }
        .ibb-field { display: flex; flex-direction: column; line-height: 1.18; }
        .ibb-lbl { font-size: 4.5pt; font-weight: 800; color: var(--ibb-accent); }
        .ibb-val { font-size: 6.4pt; font-weight: 800; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ibb-val-name { font-size: 7.8pt; font-weight: 900; }
        .ibb-val-num { font-family: ui-monospace, Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; text-align: right; font-size: 6.8pt; font-weight: 900; }
        .ibb-photo-frame { width: 19mm; height: 24mm; border-radius: 1.8mm; border: 0.45mm solid var(--ibb-accent); background: #f8fafc; overflow: hidden; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .ibb-photo-frame img { width: 100%; height: 100%; object-fit: cover; object-position: top center; }
        .ibb-photo-fallback { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 13pt; }
        .ibb-front-signs { position: relative; z-index: 2; display: flex; align-items: flex-end; justify-content: space-between; gap: 6mm; padding: 0 3.2mm 2mm; flex-shrink: 0; }
        .ibb-sign { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 0.7mm; }
        .ibb-sign-line { width: 100%; border-top: 0.22mm solid #cbd5e1; }
        .ibb-sign-lbl { font-size: 4.9pt; font-weight: 800; color: #334155; white-space: nowrap; }
        .ibb-back-band { position: relative; z-index: 2; background: linear-gradient(135deg, var(--ibb-accent) 0%, var(--ibb-accent-dark) 100%); color: #fff; padding: 1.35mm 3mm; display: flex; align-items: center; justify-content: space-between; font-size: 5.8pt; font-weight: 800; flex-shrink: 0; }
        .ibb-back-band-tag { font-size: 5.1pt; opacity: 0.88; }
        .ibb-back-body { position: relative; z-index: 2; flex: 1; display: flex; flex-direction: column; justify-content: space-between; padding: 2.2mm 3.2mm 2mm; gap: 1.5mm; min-height: 0; }
        .ibb-meta-strip { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5mm; background: #f4f6f5; border: 0.2mm solid #e2e8f0; border-radius: 1.4mm; padding: 1.3mm 2mm; text-align: center; }
        .ibb-meta-cell { display: flex; flex-direction: column; line-height: 1.25; }
        .ibb-meta-lbl { font-size: 4.3pt; font-weight: 700; color: #64748b; }
        .ibb-meta-val { font-size: 5.6pt; font-weight: 900; color: #0f172a; }
        .ibb-mono { font-family: ui-monospace, Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; }
        .ibb-back-note { font-size: 5pt; font-weight: 700; color: #334155; text-align: center; line-height: 1.35; }
        .ibb-pdf417-frame { flex: 1; display: flex; align-items: stretch; justify-content: stretch; background: #fff; border-top: 0.2mm solid #cbd5e1; border-bottom: 0.2mm solid #cbd5e1; width: calc(100% + 6.4mm); margin: 0 -3.2mm; padding: 1.4mm 2.8mm; min-height: 17mm; overflow: hidden; box-sizing: border-box; }
        .ibb-pdf417-frame svg { width: 100%; height: 100%; min-height: 16mm; max-height: 22mm; display: block; }
        .ibb-back-footer { display: flex; align-items: center; justify-content: space-between; font-size: 5.8pt; font-weight: 900; color: var(--ibb-accent); line-height: 1; padding: 0 0.6mm; }
        .ibb-foot-ver { font-size: 5.2pt; color: #475569; letter-spacing: 0.4pt; }
        .id-card-print-hint { font-size: 11px; color: #475569; font-weight: 600; text-align: center; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            html, body { background: #fff !important; }
            .toolbar, .print\:hidden { display: none !important; }
            .stage { padding: 0 !important; }
            .id-card-sheet-root { width: 100% !important; border: none !important; box-shadow: none !important; background: #fff !important; padding: 0 !important; }
            .id-card-pair { flex-wrap: nowrap !important; gap: 8mm !important; }
            .id-card-slot { border: 0.25mm dashed #94a3b8 !important; padding: 2mm !important; border-radius: 3mm !important; }
            .ibb-card { box-shadow: none !important; border: 0.35mm solid #94a3b8 !important; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ $isOwnProfile ? route('profile.self') : route('employees.show', $employee->employee_id) }}" class="btn">العودة لملف الكادر</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">طباعة البطاقة (الوجهين)</button>
    </div>
    <div class="stage">
        @include('reports.partials._individual_preview_id_card')
    </div>
</body>
</html>
