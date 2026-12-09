import { PALETTE, escapeHtml, formatText } from './formatters';

export function buildPrintPairs(messages) {
    const pairs = [];
    let pendingUser = null;
    (messages || []).forEach((m) => {
        if (!m) return;
        if (m.role === 'user') {
            if (pendingUser) {
                pairs.push({ question: pendingUser, answer: null });
            }
            pendingUser = m;
        } else {
            pairs.push({ question: pendingUser, answer: m });
            pendingUser = null;
        }
    });
    if (pendingUser) {
        pairs.push({ question: pendingUser, answer: null });
    }
    return pairs;
}

export function renderPrintKpis(kpis) {
    if (!Array.isArray(kpis) || !kpis.length) return '';
    const items = kpis.slice(0, 8).map((k) => `
        <div class="print-kpi-item">
            <div style="font-size:10.5px;color:#475569;">${escapeHtml(k.label || '')}</div>
            <div style="margin-top:2px;font-size:15px;font-weight:800;color:#0f172a;">${escapeHtml(k.value ?? '-')}</div>
        </div>`).join('');
    return `<div class="print-kpi-grid">${items}</div>`;
}

export function renderPrintChart(chart) {
    if (!chart) return '';
    const type = chart.type || 'bar';
    const labels = chart.labels || [];
    const values = (chart.values || []).map(Number);
    let body = '';

    if (type === 'gauge') {
        const val = Math.max(0, Number(chart.value ?? 0));
        const max = Math.max(1, Number(chart.max ?? 100));
        const frac = Math.min(1, val / max);
        const strokeColor = frac >= 0.8 ? '#059669' : (frac >= 0.5 ? '#d97706' : '#dc2626');
        const r = 56;
        const arcLen = Math.PI * r;
        const dash = frac * arcLen;
        const unit = escapeHtml(chart.unit || '%');
        body = `<div style="display:flex;justify-content:center;padding:4px 0;">
            <svg width="160" height="94" viewBox="0 0 160 94" class="print-chart-svg">
                <path d="M 24 80 A ${r} ${r} 0 0 1 136 80" fill="none" stroke="#e2e8f0" stroke-width="14" stroke-linecap="round" />
                <path d="M 24 80 A ${r} ${r} 0 0 1 136 80" fill="none" stroke="${strokeColor}" stroke-width="14" stroke-linecap="round" stroke-dasharray="${dash} ${arcLen}" />
                <text x="80" y="72" text-anchor="middle" fill="#0f172a" font-size="18" font-weight="800">${val}${unit}</text>
            </svg>
        </div>`;
    } else if (type === 'doughnut' && labels.length && values.reduce((a, b) => a + b, 0) > 0) {
        const total = values.reduce((a, b) => a + b, 0);
        const r = 46;
        const c = 2 * Math.PI * r;
        let offset = 0;
        let circles = '';
        values.forEach((val, idx) => {
            const dash = (val / total) * c;
            const color = PRINT_PALETTE[idx % PRINT_PALETTE.length];
            circles += `<circle cx="62" cy="62" r="${r}" fill="transparent" stroke="${color}" stroke-width="16" stroke-dasharray="${dash} ${c}" stroke-dashoffset="${-offset}" />`;
            offset += dash;
        });
        const legend = labels.map((lbl, idx) => {
            const val = values[idx] || 0;
            const pct = Math.round((val / total) * 100);
            const color = PRINT_PALETTE[idx % PRINT_PALETTE.length];
            return `<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:11.5px;margin-bottom:4px;">
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:${color};flex-shrink:0;"></span>
                    <span style="color:#334155;">${escapeHtml(lbl)}</span>
                </div>
                <span style="font-weight:700;color:#0f172a;">${val} <span style="font-size:10px;font-weight:400;color:#64748b;">(${pct}%)</span></span>
            </div>`;
        }).join('');
        body = `<div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
            <svg width="124" height="124" viewBox="0 0 124 124" style="flex-shrink:0;">
                <g transform="rotate(-90 62 62)">${circles}</g>
                <text x="62" y="66" text-anchor="middle" fill="#0f172a" font-size="14" font-weight="800">${total}</text>
            </svg>
            <div style="flex:1;min-width:160px;">${legend}</div>
        </div>`;
    } else if (type === 'line' && labels.length && values.length) {
        const w = Math.max(360, labels.length * 46);
        const h = 175;
        const padL = 24, padR = 24, padT = 22, padB = 34;
        const maxVal = Math.max(...values, 1);
        const plotW = w - padL - padR;
        const plotH = h - padT - padB;
        const pts = values.map((v, i) => {
            const x = labels.length === 1 ? padL + plotW / 2 : padL + (i * plotW) / (labels.length - 1);
            const y = padT + plotH - (v / maxVal) * plotH;
            return { x: Math.round(x), y: Math.round(y), v, lbl: labels[i] };
        });
        const poly = pts.map((p) => `${p.x},${p.y}`).join(' ');
        const area = `${pts[0].x},${padT + plotH} ${poly} ${pts[pts.length - 1].x},${padT + plotH}`;
        let grid = '';
        for (let g = 0; g <= 3; g++) {
            const gy = Math.round(padT + (g * plotH) / 3);
            grid += `<line x1="${padL}" y1="${gy}" x2="${w - padR}" y2="${gy}" stroke="#e2e8f0" stroke-dasharray="3 3" />`;
        }
        const nodes = pts.map((p) =>
            `<circle cx="${p.x}" cy="${p.y}" r="4" fill="#0f766e" stroke="#ffffff" stroke-width="1.5" />
             <text x="${p.x}" y="${p.y - 8}" text-anchor="middle" fill="#0f172a" font-size="10" font-weight="700">${p.v}</text>
             <text x="${p.x}" y="${h - 10}" text-anchor="middle" fill="#475569" font-size="10">${escapeHtml(String(p.lbl).slice(0, 10))}</text>`
        ).join('');
        body = `<svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" class="print-chart-svg">
            ${grid}
            <polygon points="${area}" fill="#0f766e" fill-opacity="0.12" />
            <polyline points="${poly}" fill="none" stroke="#0f766e" stroke-width="2.5" stroke-linejoin="round" />
            ${nodes}
        </svg>`;
    } else if (type === 'column' && labels.length && values.length) {
        const w = Math.max(360, labels.length * 64);
        const h = 185;
        const padL = 18, padR = 18, padT = 22, padB = 42;
        const maxVal = Math.max(...values, 1);
        const plotW = w - padL - padR;
        const plotH = h - padT - padB;
        const slotW = plotW / labels.length;
        const barW = Math.min(34, Math.max(14, slotW * 0.52));
        let barsSvg = '';
        labels.forEach((lbl, idx) => {
            const v = values[idx] || 0;
            const bh = Math.max(3, Math.round((v / maxVal) * plotH));
            const x = Math.round(padL + idx * slotW + (slotW - barW) / 2);
            const y = padT + plotH - bh;
            const cx = Math.round(x + barW / 2);
            const color = PRINT_PALETTE[idx % PRINT_PALETTE.length];
            barsSvg += `<rect x="${x}" y="${y}" width="${barW}" height="${bh}" rx="4" fill="${color}" />
                <text x="${cx}" y="${y - 6}" text-anchor="middle" fill="#0f172a" font-size="10.5" font-weight="700">${v}</text>
                <text x="${cx}" y="${h - 14}" text-anchor="middle" fill="#475569" font-size="10">${escapeHtml(String(lbl).slice(0, 12))}</text>`;
        });
        body = `<svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" class="print-chart-svg">
            <line x1="${padL}" y1="${padT + plotH}" x2="${w - padR}" y2="${padT + plotH}" stroke="#cbd5e1" />
            ${barsSvg}
        </svg>`;
    } else if (type === 'stacked_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        const legend = series.map((s, si) => `<span style="display:inline-flex;align-items:center;gap:5px;font-size:11px;color:#334155;margin-left:12px;"><span style="width:9px;height:9px;border-radius:2px;background:${PRINT_PALETTE[si % PRINT_PALETTE.length]};display:inline-block;"></span>${escapeHtml(s.name)}</span>`).join('');
        const totals = labels.map((_, li) => series.reduce((sum, s) => sum + Number((s.values || [])[li] || 0), 0));
        const maxTotal = Math.max(...totals, 1);
        const rows = labels.map((lbl, li) => {
            const segs = series.map((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const pct = (v / maxTotal) * 100;
                return pct > 0 ? `<div style="height:100%;width:${pct}%;background:${PRINT_PALETTE[si % PRINT_PALETTE.length]};"></div>` : '';
            }).join('');
            return `<div style="margin-bottom:8px;">
                <div style="display:flex;justify-content:space-between;font-size:11.5px;margin-bottom:3px;"><span style="color:#334155;">${escapeHtml(lbl)}</span><span style="font-weight:700;color:#0f172a;">${totals[li]}</span></div>
                <div class="print-bar-track" style="display:flex;height:10px;width:100%;">${segs}</div>
            </div>`;
        }).join('');
        body = `<div style="margin-bottom:8px;">${legend}</div>${rows}`;
    } else if (type === 'grouped_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        const allVals = series.flatMap((s) => (s.values || []).map(Number));
        const maxVal = Math.max(...allVals, 1);
        const legend = series.map((s, si) => `<span style="display:inline-flex;align-items:center;gap:5px;font-size:11px;color:#334155;margin-left:12px;"><span style="width:9px;height:9px;border-radius:2px;background:${PRINT_PALETTE[si % PRINT_PALETTE.length]};display:inline-block;"></span>${escapeHtml(s.name)}</span>`).join('');
        const rows = labels.map((lbl, li) => {
            const bars = series.map((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const wPct = Math.max(2, Math.round((v / maxVal) * 100));
                return `<div style="display:flex;align-items:center;gap:8px;font-size:11px;margin-bottom:3px;">
                    <div class="print-bar-track" style="height:8px;flex:1;"><div style="height:100%;width:${wPct}%;background:${PRINT_PALETTE[si % PRINT_PALETTE.length]};border-radius:9999px;"></div></div>
                    <span style="width:32px;text-align:left;font-weight:700;color:#0f172a;">${v}</span>
                </div>`;
            }).join('');
            return `<div style="margin-bottom:8px;"><div style="font-size:11.5px;font-weight:700;color:#0f172a;margin-bottom:3px;">${escapeHtml(lbl)}</div>${bars}</div>`;
        }).join('');
        body = `<div style="margin-bottom:8px;">${legend}</div>${rows}`;
    } else if (labels.length && values.length) {
        const maxVal = Math.max(...values, 1);
        body = labels.map((lbl, idx) => {
            const val = values[idx] || 0;
            const widthPct = Math.max(2, Math.round((val / maxVal) * 100));
            const color = PRINT_PALETTE[idx % PRINT_PALETTE.length];
            return `<div style="margin-bottom:8px;">
                <div style="display:flex;justify-content:space-between;font-size:11.5px;margin-bottom:3px;"><span style="color:#334155;">${escapeHtml(lbl)}</span><span style="font-weight:700;color:#0f172a;">${val}</span></div>
                <div class="print-bar-track" style="height:8px;width:100%;"><div style="height:100%;width:${widthPct}%;background:${color};border-radius:9999px;"></div></div>
            </div>`;
        }).join('');
    } else {
        return '';
    }

    return `<div class="print-card">
        <div class="print-card-title">${escapeHtml(chart.title || 'رسم بياني')}</div>
        ${body}
    </div>`;
}

export function renderPrintTimeline(tl) {
    const events = tl?.events || [];
    if (!events.length) return '';
    const items = events.map((ev) => `
        <div style="padding-right:12px;border-right:2px solid #0f766e;margin-bottom:8px;">
            <div style="font-size:11.5px;font-weight:700;color:#0f172a;">
                <span style="font-family:monospace;color:#475569;margin-left:6px;">${escapeHtml(ev.date || '')}</span>
                ${ev.kind ? `<span style="background:#f1f5f9;border:1px solid #cbd5e1;border-radius:9999px;padding:0 6px;font-size:10px;margin-left:6px;">${escapeHtml(ev.kind)}</span>` : ''}
                <span>${escapeHtml(ev.title || '')}</span>
            </div>
            ${ev.detail ? `<div style="font-size:11px;color:#475569;margin-top:2px;">${escapeHtml(ev.detail)}</div>` : ''}
        </div>`).join('');
    return `<div class="print-card">
        <div class="print-card-title">${escapeHtml(tl.title || 'السيرة الزمنية')}</div>
        ${items}
    </div>`;
}

export function renderPrintTable(tbl) {
    if (!tbl || !Array.isArray(tbl.rows) || !tbl.rows.length) return '';
    const ths = (tbl.columns || []).map((c) => `<th>${escapeHtml(c)}</th>`).join('');
    const trs = tbl.rows.map((r) => `<tr>${(r || []).map((cell) => `<td>${escapeHtml(cell ?? '-')}</td>`).join('')}</tr>`).join('');
    return `<div class="print-table-wrap">
        <div style="padding:7px 10px;background:#f8fafc;border-bottom:1px solid #cbd5e1;font-size:12px;font-weight:800;color:#0f172a;">${escapeHtml(tbl.title || 'جدول البيانات')}</div>
        <table class="print-table"><thead><tr>${ths}</tr></thead><tbody>${trs}</tbody></table>
    </div>`;
}

export function renderPrintDocument(printRoot, title, messages) {
    if (!printRoot) return;
    const pairs = buildPrintPairs(messages);
    const nowStr = new Date().toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' });
    const pairsHtml = pairs.map((pair, idx) => {
        let qHtml = '';
        if (pair.question) {
            const attach = pair.question.image_name ? `<div style="font-size:11px;color:#0f766e;margin-bottom:3px;">مرفق: ${escapeHtml(pair.question.image_name)}</div>` : '';
            qHtml = `<div class="print-q-box">
                <div class="print-role-badge print-role-q">السؤال ${pairs.length > 1 ? idx + 1 : ''}</div>
                ${attach}
                <div class="print-q-text">${escapeHtml(pair.question.content || '')}</div>
            </div>`;
        }
        let aHtml = '';
        if (pair.answer) {
            const m = pair.answer;
            const chartsHtml = Array.isArray(m.charts) ? m.charts.map(renderPrintChart).join('') : '';
            const timelinesHtml = Array.isArray(m.timelines) ? m.timelines.map(renderPrintTimeline).join('') : '';
            const tablesHtml = Array.isArray(m.tables) ? m.tables.map(renderPrintTable).join('') : '';
            aHtml = `<div class="print-a-box">
                <div class="print-role-badge print-role-a">الإجابة</div>
                <div class="print-markdown">${formatText(m.content || '')}</div>
                ${renderPrintKpis(m.kpis)}
                ${chartsHtml}
                ${timelinesHtml}
                ${tablesHtml}
            </div>`;
        }
        return `<section class="print-qa-pair">${qHtml}${aHtml}</section>`;
    }).join('');

    printRoot.innerHTML = `
        <div class="print-doc-header">
            <div>
                <h1 class="print-doc-title">${escapeHtml(title || 'محادثة المساعد الذكي')}</h1>
                <div style="font-size:11px;color:#475569;margin-top:2px;">نظام الأرشفة الجامعية — تقرير المساعد الذكي</div>
            </div>
            <div class="print-doc-meta">تاريخ التصدير: ${escapeHtml(nowStr)}</div>
        </div>
        ${pairsHtml || '<p style="color:#64748b;">لا توجد رسائل للطباعة.</p>'}`;
}
