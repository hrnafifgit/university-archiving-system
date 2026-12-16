import { PALETTE, escapeHtml } from './formatters';

export function renderKpiGrid(kpis) {
    if (!Array.isArray(kpis) || !kpis.length) return null;
    const toneMap = {
        teal: 'border-teal-500/35 bg-teal-500/10 text-teal-300',
        emerald: 'border-emerald-500/35 bg-emerald-500/10 text-emerald-300',
        amber: 'border-amber-500/35 bg-amber-500/10 text-amber-300',
        rose: 'border-rose-500/35 bg-rose-500/10 text-rose-300',
        blue: 'border-sky-500/35 bg-sky-500/10 text-sky-300',
        slate: 'border-[#383838] bg-[#242424] text-[#ececec]',
    };
    const grid = document.createElement('div');
    grid.className = 'mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2.5';
    kpis.slice(0, 8).forEach((k) => {
        const cls = toneMap[k.tone || 'slate'] || toneMap.slate;
        grid.insertAdjacentHTML('beforeend',
            `<div class="rounded-xl border px-3 py-2.5 ${cls}">
                <div class="text-compact opacity-80">${escapeHtml(k.label || '')}</div>
                <div class="mt-1 text-lg font-extrabold tracking-tight text-white">${escapeHtml(k.value ?? '-')}</div>
            </div>`
        );
    });
    return grid;
}

export function renderTimeline(tl) {
    const events = tl?.events || [];
    if (!events.length) return null;
    const card = document.createElement('div');
    card.className = 'gpt-dark-surface mt-3 p-4';
    const kindColors = {
        'تعيين': 'bg-teal-500/20 text-teal-300 border-teal-500/40',
        'مؤهل': 'bg-sky-500/20 text-sky-300 border-sky-500/40',
        'رتبة': 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        'درجة': 'bg-violet-500/20 text-violet-300 border-violet-500/40',
        'تنسيب': 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
        'قرار': 'bg-rose-500/20 text-rose-300 border-rose-500/40',
    };
    let html = `<div class="mb-3 text-xs font-bold text-[#ececec]">${escapeHtml(tl.title || 'السيرة الزمنية')}</div>
        <div class="relative space-y-3 border-r-2 border-[#343434] pr-4">`;
    events.forEach((ev) => {
        const badgeCls = kindColors[ev.kind] || 'bg-slate-500/20 text-slate-300 border-slate-500/40';
        html += `<div class="relative">
            <span class="absolute -right-[21px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-[#1f1f1f] bg-[#10a37f]"></span>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-compact font-mono text-[#9b9b9b]">${escapeHtml(ev.date || '')}</span>
                <span class="rounded-full border px-2 py-0.5 text-2xs font-bold ${badgeCls}">${escapeHtml(ev.kind || '')}</span>
                <span class="text-xs font-bold text-[#ececec]">${escapeHtml(ev.title || '')}</span>
            </div>
            ${ev.detail ? `<div class="mt-0.5 text-xs text-[#a3a3a3]">${escapeHtml(ev.detail)}</div>` : ''}
        </div>`;
    });
    html += '</div>';
    card.innerHTML = html;
    return card;
}

export function renderChart(chart) {
    if (!chart) return null;
    const type = chart.type || 'bar';
    const labels = chart.labels || [];
    const values = (chart.values || []).map(Number);

    const card = document.createElement('div');
    card.className = 'gpt-dark-surface mt-3 p-4';

    const header = document.createElement('div');
    header.className = 'mb-3 flex items-center justify-between gap-2';
    header.innerHTML = `<span class="text-xs font-bold text-[#ececec]">${escapeHtml(chart.title || 'رسم بياني')}</span>
        <button type="button" class="gpt-download-svg-btn hidden rounded-md border border-[#3c3c3c] bg-[#262626] px-2 py-0.5 text-2xs-plus font-semibold text-[#d4d4d4] hover:bg-[#353535] hover:text-white cursor-pointer">تنزيل SVG</button>`;
    card.appendChild(header);

    let hasSvg = false;

    if (type === 'gauge') {
        const val = Math.max(0, Number(chart.value ?? 0));
        const max = Math.max(1, Number(chart.max ?? 100));
        const frac = Math.min(1, val / max);
        const strokeColor = frac >= 0.8 ? '#10b981' : (frac >= 0.5 ? '#f59e0b' : '#ef4444');
        const r = 56;
        const arcLen = Math.PI * r;
        const dash = frac * arcLen;
        const unit = escapeHtml(chart.unit || '%');
        card.insertAdjacentHTML('beforeend',
            `<div class="flex flex-col items-center py-1">
                <svg width="160" height="94" viewBox="0 0 160 94" class="overflow-visible">
                    <path d="M 24 80 A ${r} ${r} 0 0 1 136 80" fill="none" stroke="#2f2f2f" stroke-width="14" stroke-linecap="round" />
                    <path d="M 24 80 A ${r} ${r} 0 0 1 136 80" fill="none" stroke="${strokeColor}" stroke-width="14" stroke-linecap="round" stroke-dasharray="${dash} ${arcLen}" />
                    <text x="80" y="72" text-anchor="middle" class="fill-white text-xl font-extrabold">${val}${unit}</text>
                </svg>
            </div>`
        );
        hasSvg = true;
    } else if (type === 'doughnut' && labels.length && values.reduce((a, b) => a + b, 0) > 0) {
        const total = values.reduce((a, b) => a + b, 0);
        const wrap = document.createElement('div');
        wrap.className = 'flex flex-wrap items-center gap-6';
        const r = 46;
        const c = 2 * Math.PI * r;
        let offset = 0;
        let circles = '';
        values.forEach((val, idx) => {
            const dash = (val / total) * c;
            const color = PALETTE[idx % PALETTE.length];
            circles += `<circle cx="62" cy="62" r="${r}" fill="transparent" stroke="${color}" stroke-width="16" stroke-dasharray="${dash} ${c}" stroke-dashoffset="${-offset}" />`;
            offset += dash;
        });
        wrap.insertAdjacentHTML('beforeend',
            `<svg width="124" height="124" viewBox="0 0 124 124" class="-rotate-90 shrink-0">${circles}<text x="62" y="66" text-anchor="middle" class="rotate-90 origin-center fill-[#ececec] text-sm font-bold">${total}</text></svg>`
        );
        const legend = document.createElement('div');
        legend.className = 'flex-1 space-y-1.5 text-xs min-w-[150px]';
        labels.forEach((lbl, idx) => {
            const val = values[idx] || 0;
            const pct = Math.round((val / total) * 100);
            const color = PALETTE[idx % PALETTE.length];
            legend.insertAdjacentHTML('beforeend',
                `<div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-sm shrink-0" style="background:${color}"></span><span class="text-[#d4d4d4]">${escapeHtml(lbl)}</span></div>
                    <span class="font-bold text-white">${val} <span class="text-2xs font-normal text-[#8e8e8e]">(${pct}%)</span></span>
                </div>`
            );
        });
        wrap.appendChild(legend);
        card.appendChild(wrap);
        hasSvg = true;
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
            grid += `<line x1="${padL}" y1="${gy}" x2="${w - padR}" y2="${gy}" stroke="#2f2f2f" stroke-dasharray="3 3" />`;
        }
        const nodes = pts.map((p) =>
            `<circle cx="${p.x}" cy="${p.y}" r="4" fill="#10a37f" stroke="#181818" stroke-width="1.5" />
             <text x="${p.x}" y="${p.y - 8}" text-anchor="middle" class="fill-white text-2xs font-bold">${p.v}</text>
             <text x="${p.x}" y="${h - 10}" text-anchor="middle" class="fill-[#9b9b9b] text-2xs">${escapeHtml(String(p.lbl).slice(0, 10))}</text>`
        ).join('');
        card.insertAdjacentHTML('beforeend',
            `<div class="overflow-x-auto no-scrollbar">
                <svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" class="min-w-full">
                    ${grid}
                    <polygon points="${area}" fill="#10a37f" fill-opacity="0.16" />
                    <polyline points="${poly}" fill="none" stroke="#10a37f" stroke-width="2.5" stroke-linejoin="round" />
                    ${nodes}
                </svg>
            </div>`
        );
        hasSvg = true;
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
            const color = PALETTE[idx % PALETTE.length];
            barsSvg += `<rect x="${x}" y="${y}" width="${barW}" height="${bh}" rx="4" fill="${color}" />
                <text x="${cx}" y="${y - 6}" text-anchor="middle" class="fill-white text-2xs-plus font-bold">${v}</text>
                <text x="${cx}" y="${h - 14}" text-anchor="middle" class="fill-[#b4b4b4] text-2xs">${escapeHtml(String(lbl).slice(0, 12))}</text>`;
        });
        card.insertAdjacentHTML('beforeend',
            `<div class="overflow-x-auto no-scrollbar">
                <svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" class="min-w-full">
                    <line x1="${padL}" y1="${padT + plotH}" x2="${w - padR}" y2="${padT + plotH}" stroke="#343434" />
                    ${barsSvg}
                </svg>
            </div>`
        );
        hasSvg = true;
    } else if (type === 'stacked_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        let legendHtml = '<div class="mb-3 flex flex-wrap gap-3 text-compact">';
        series.forEach((s, si) => {
            legendHtml += `<span class="inline-flex items-center gap-1.5 text-[#d4d4d4]"><span class="h-2.5 w-2.5 rounded-sm" style="background:${PALETTE[si % PALETTE.length]}"></span>${escapeHtml(s.name)}</span>`;
        });
        legendHtml += '</div>';
        const totals = labels.map((_, li) => series.reduce((sum, s) => sum + Number((s.values || [])[li] || 0), 0));
        const maxTotal = Math.max(...totals, 1);
        let rowsHtml = '<div class="space-y-2.5">';
        labels.forEach((lbl, li) => {
            const rowTotal = totals[li];
            let segs = '';
            series.forEach((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const pct = (v / maxTotal) * 100;
                if (pct > 0) {
                    segs += `<div title="${escapeHtml(s.name)}: ${v}" class="h-full" style="width:${pct}%;background:${PALETTE[si % PALETTE.length]}"></div>`;
                }
            });
            rowsHtml += `<div>
                <div class="mb-1 flex justify-between text-xs"><span class="text-[#d4d4d4]">${escapeHtml(lbl)}</span><span class="font-bold text-white">${rowTotal}</span></div>
                <div class="flex h-3 w-full overflow-hidden rounded-full bg-[#2c2c2c]">${segs}</div>
            </div>`;
        });
        rowsHtml += '</div>';
        card.insertAdjacentHTML('beforeend', legendHtml + rowsHtml);
    } else if (type === 'grouped_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        const allVals = series.flatMap((s) => (s.values || []).map(Number));
        const maxVal = Math.max(...allVals, 1);
        let legendHtml = '<div class="mb-3 flex flex-wrap gap-3 text-compact">';
        series.forEach((s, si) => {
            legendHtml += `<span class="inline-flex items-center gap-1.5 text-[#d4d4d4]"><span class="h-2.5 w-2.5 rounded-sm" style="background:${PALETTE[si % PALETTE.length]}"></span>${escapeHtml(s.name)}</span>`;
        });
        legendHtml += '</div><div class="space-y-3">';
        labels.forEach((lbl, li) => {
            legendHtml += `<div><div class="mb-1 text-xs font-semibold text-[#ececec]">${escapeHtml(lbl)}</div><div class="space-y-1">`;
            series.forEach((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const wPct = Math.max(2, Math.round((v / maxVal) * 100));
                legendHtml += `<div class="flex items-center gap-2 text-compact">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-[#2c2c2c]"><div class="h-full rounded-full" style="width:${wPct}%;background:${PALETTE[si % PALETTE.length]}"></div></div>
                    <span class="w-8 text-left font-bold text-white">${v}</span>
                </div>`;
            });
            legendHtml += '</div></div>';
        });
        legendHtml += '</div>';
        card.insertAdjacentHTML('beforeend', legendHtml);
    } else if (labels.length && values.length) {
        const maxVal = Math.max(...values, 1);
        const bars = document.createElement('div');
        bars.className = 'space-y-2.5';
        labels.forEach((lbl, idx) => {
            const val = values[idx] || 0;
            const widthPct = Math.max(2, Math.round((val / maxVal) * 100));
            const color = PALETTE[idx % PALETTE.length];
            bars.insertAdjacentHTML('beforeend',
                `<div>
                    <div class="mb-1 flex justify-between text-xs">
                        <span class="text-[#d4d4d4]">${escapeHtml(lbl)}</span>
                        <span class="font-bold text-white">${val}</span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-[#2c2c2c]">
                        <div class="h-full rounded-full" style="width:${widthPct}%;background:${color}"></div>
                    </div>
                </div>`
            );
        });
        card.appendChild(bars);
    } else {
        return null;
    }

    if (hasSvg) {
        header.querySelector('.gpt-download-svg-btn')?.classList.remove('hidden');
    }
    return card;
}

export function renderSeverityBadge(val) {
    const map = {
        'حرج': 'bg-rose-500/20 text-rose-300 border-rose-500/40',
        'عالي': 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        'متوسط': 'bg-sky-500/20 text-sky-300 border-sky-500/40',
        'منخفض': 'bg-slate-500/20 text-slate-300 border-slate-500/40',
    };
    const cls = map[String(val).trim()];
    if (!cls) return escapeHtml(val ?? '-');
    return `<span class="inline-block rounded-full border px-2 py-0.5 text-2xs-plus font-bold ${cls}">${escapeHtml(val)}</span>`;
}

export function renderTable(tbl) {
    if (!tbl || !Array.isArray(tbl.rows) || !tbl.rows.length) return null;
    const wrap = document.createElement('div');
    wrap.className = 'gpt-dark-surface mt-3 overflow-x-auto no-scrollbar';
    const rowUrls = Array.isArray(tbl.row_urls) ? tbl.row_urls : [];
    const linkCol = Number.isInteger(tbl.link_col) ? tbl.link_col : -1;
    let html = `<div class="flex items-center justify-between gap-2 border-b border-[#303030] px-3.5 py-2">
        <span class="text-xs font-bold text-[#ececec]">${escapeHtml(tbl.title || 'جدول البيانات')}</span>
    </div>`;
    html += '<table class="w-full text-right text-xs border-collapse"><thead><tr class="bg-[#232323] text-[#b4b4b4]">';
    (tbl.columns || []).forEach((col) => {
        html += `<th class="border-b border-[#303030] px-3.5 py-2 font-bold">${escapeHtml(col)}</th>`;
    });
    html += '</tr></thead><tbody>';
    tbl.rows.forEach((row, rIdx) => {
        const url = rowUrls[rIdx] || '';
        html += '<tr class="border-b border-[#262626] last:border-b-0">';
        (row || []).forEach((cell, cIdx) => {
            if (cIdx === linkCol && url) {
                html += `<td class="px-3.5 py-2 text-[#e5e5e5]"><a href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer" class="font-semibold text-teal-300 hover:underline inline-flex items-center gap-1">${escapeHtml(cell ?? '-')}<i class="fa-solid fa-arrow-up-right-from-square text-micro opacity-75"></i></a></td>`;
            } else {
                html += `<td class="px-3.5 py-2 text-[#e5e5e5]">${renderSeverityBadge(cell)}</td>`;
            }
        });
        html += '</tr>';
    });
    html += '</tbody></table>';
    wrap.innerHTML = html;
    return wrap;
}

export function appendMessageExtras(bodyWrap, msg, rawText) {
    bodyWrap._aiMsg = msg;
    const kpiNode = renderKpiGrid(msg.kpis);
    if (kpiNode) bodyWrap.appendChild(kpiNode);

    if (Array.isArray(msg.charts)) {
        msg.charts.forEach((c) => {
            const node = renderChart(c);
            if (node) bodyWrap.appendChild(node);
        });
    }

    if (Array.isArray(msg.timelines)) {
        msg.timelines.forEach((tl) => {
            const node = renderTimeline(tl);
            if (node) bodyWrap.appendChild(node);
        });
    }

    if (Array.isArray(msg.tables)) {
        msg.tables.forEach((t) => {
            const node = renderTable(t);
            if (node) bodyWrap.appendChild(node);
        });
    }

    if (Array.isArray(msg.attachments) && msg.attachments.length) {
        const attachmentsWrap = document.createElement('div');
        attachmentsWrap.className = 'mt-3 flex flex-wrap gap-2';

        msg.attachments.forEach((attachment) => {
            if (!attachment || typeof attachment.download_url !== 'string') return;
            let downloadUrl;
            try {
                downloadUrl = new URL(attachment.download_url, window.location.origin);
            } catch {
                return;
            }
            if (
                downloadUrl.origin !== window.location.origin
                || !downloadUrl.pathname.startsWith('/ai-assistant/files/')
            ) return;

            const link = document.createElement('a');
            link.href = downloadUrl.pathname + downloadUrl.search;
            link.download = String(attachment.name || 'document.pdf');
            link.rel = 'noopener';
            link.className = 'inline-flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200 transition hover:bg-emerald-500/20';
            link.innerHTML = '<i class="fa-regular fa-file-pdf"></i>';
            const label = document.createElement('span');
            label.textContent = 'تنزيل PDF · ' + String(attachment.name || 'ملف PDF');
            link.appendChild(label);
            attachmentsWrap.appendChild(link);
        });

        if (attachmentsWrap.childElementCount) bodyWrap.appendChild(attachmentsWrap);
    }

    if (Array.isArray(msg.citations) && msg.citations.length) {
        const citDetails = document.createElement('details');
        citDetails.className = 'mt-3 rounded-xl border border-[#323232] bg-[#212121] px-3 py-2 text-xs';
        const citSummary = document.createElement('summary');
        citSummary.className = 'cursor-pointer select-none font-bold text-teal-300 flex items-center gap-1.5';
        citSummary.innerHTML = `<i class="fa-solid fa-shield-check"></i><span>المصادر والأسانيد الموثقة (${msg.citations.length})</span>`;
        citDetails.appendChild(citSummary);
        const citList = document.createElement('div');
        citList.className = 'mt-2 space-y-1.5 border-t border-[#2d2d2d] pt-2';
        msg.citations.forEach((c) => {
            if (!c || !c.title) return;
            const item = document.createElement('div');
            item.className = 'rounded-lg bg-[#1a1a1a] px-2.5 py-1.5 text-[#d4d4d4]';
            item.innerHTML = `<div class="font-semibold text-white">${escapeHtml(c.title)}${c.reference ? ` <span class="text-teal-300">(${escapeHtml(c.reference)})</span>` : ''}</div>`
                + (c.detail ? `<div class="mt-0.5 text-2xs text-[#9b9b9b]">${escapeHtml(String(c.detail).slice(0, 180))}</div>` : '');
            citList.appendChild(item);
        });
        citDetails.appendChild(citList);
        bodyWrap.appendChild(citDetails);
    }

    if (Array.isArray(msg.suggestions) && msg.suggestions.length) {
        const chipsWrap = document.createElement('div');
        chipsWrap.className = 'mt-3 flex flex-wrap gap-2';
        msg.suggestions.forEach((s) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'gpt-followup-chip rounded-full border border-[#383838] bg-[#262626] px-3 py-1 text-xs text-[#d4d4d4] transition hover:border-[#555] hover:bg-[#323232] hover:text-white cursor-pointer';
            chip.setAttribute('data-q', s);
            chip.innerHTML = `<i class="fa-solid fa-wand-magic-sparkles text-2xs text-emerald-400 ml-1.5"></i><span>${escapeHtml(s)}</span>`;
            chipsWrap.appendChild(chip);
        });
        bodyWrap.appendChild(chipsWrap);
    }

    const footer = document.createElement('div');
    footer.className = 'mt-2.5 flex flex-wrap items-center gap-3 text-compact text-[#8e8e8e]';

    const copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'hover:text-[#ececec] transition cursor-pointer inline-flex items-center gap-1';
    copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';
    copyBtn.addEventListener('click', () => {
        navigator.clipboard?.writeText(rawText || '');
        copyBtn.innerHTML = '<i class="fa-solid fa-check"></i><span>تم النسخ</span>';
        setTimeout(() => {
            copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';
        }, 1500);
    });
    footer.appendChild(copyBtn);

    const printBtn = document.createElement('button');
    printBtn.type = 'button';
    printBtn.className = 'gpt-print-msg-btn hover:text-[#ececec] transition cursor-pointer inline-flex items-center gap-1';
    printBtn.innerHTML = '<i class="fa-solid fa-print"></i><span>طباعة</span>';
    footer.appendChild(printBtn);

    // Verification & Confidence Badge (Stage 8)
    const vStatus = msg.verification_status;
    if (vStatus) {
        const confPct = typeof msg.confidence === 'number' ? Math.round(msg.confidence * 100) : null;
        const badgeMap = {
            verified: { text: confPct ? `موثّق ${confPct}%` : 'موثّق', cls: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35' },
            partially_verified: { text: confPct ? `تحقق جزئي ${confPct}%` : 'تحقق جزئي', cls: 'bg-amber-500/15 text-amber-300 border-amber-500/35' },
            unverified_general: { text: 'إجابة عامة', cls: 'bg-sky-500/15 text-sky-300 border-sky-500/35' },
            clarification_needed: { text: 'استيضاح', cls: 'bg-violet-500/15 text-violet-300 border-violet-500/35' },
            fallback: { text: 'رد بديل آمن', cls: 'bg-rose-500/15 text-rose-300 border-rose-500/35' },
        };
        const badge = badgeMap[vStatus];
        if (badge) {
            footer.insertAdjacentHTML('beforeend', `<span class="rounded-full border px-2 py-0.5 text-2xs-plus font-bold ${badge.cls}">${escapeHtml(badge.text)}</span>`);
        }
    }

    // Continuous Learning Feedback Buttons (Stage 10)
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const sendFb = async (rating, activeBtn, otherBtn) => {
        activeBtn.disabled = true;
        otherBtn.disabled = true;
        activeBtn.classList.add(rating === 'up' ? 'text-emerald-400' : 'text-rose-400');
        try {
            await fetch('/ai-assistant/feedback', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    rating,
                    correlation_id: String(msg.correlation_id || ''),
                    domain: String(msg.domain || ''),
                    question: String(msg.question || ''),
                    reply_excerpt: String(rawText || '').slice(0, 800),
                    tools_used: (msg.tools_used || []).map((t) => t.name).filter(Boolean),
                }),
            });
        } catch {}
    };
    const upBtn = document.createElement('button');
    upBtn.type = 'button';
    upBtn.title = 'إجابة دقيقة ومفيدة';
    upBtn.className = 'hover:text-emerald-300 transition cursor-pointer inline-flex items-center gap-1';
    upBtn.innerHTML = '<i class="fa-regular fa-thumbs-up"></i>';
    const downBtn = document.createElement('button');
    downBtn.type = 'button';
    downBtn.title = 'يحتاج مراجعة';
    downBtn.className = 'hover:text-rose-300 transition cursor-pointer inline-flex items-center gap-1';
    downBtn.innerHTML = '<i class="fa-regular fa-thumbs-down"></i>';
    upBtn.addEventListener('click', () => sendFb('up', upBtn, downBtn));
    downBtn.addEventListener('click', () => sendFb('down', downBtn, upBtn));
    footer.appendChild(upBtn);
    footer.appendChild(downBtn);

    const tools = (msg.tools_used || []).map((t) => t.name).filter(Boolean).join('، ');
    if (tools) {
        footer.insertAdjacentHTML('beforeend', `<span class="rounded-full bg-[#24342f] px-2 py-0.5 text-2xs-plus font-semibold text-emerald-300">✓ ${escapeHtml(tools)}</span>`);
    }

    if (msg.duration_ms) {
        footer.insertAdjacentHTML('beforeend', `<span>${(msg.duration_ms / 1000).toFixed(1)} ث</span>`);
    }

    bodyWrap.appendChild(footer);
}

export function createThinkingBlock(initialText = '', expanded = true, isStreaming = false, thinkingSec = null) {
    const card = document.createElement('div');
    card.className = 'gpt-thinking-card' + (expanded ? '' : ' is-collapsed');

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'gpt-thinking-toggle';
    toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');

    const iconEl = document.createElement('i');
    iconEl.className = 'fa-solid fa-atom text-compact text-amber-300' + (isStreaming ? ' animate-spin' : '');

    const labelEl = document.createElement('span');
    const formatDoneLabel = (sec) => (sec && sec > 0 ? `تم التفكير (${sec} ث)` : 'تم التفكير');
    labelEl.textContent = isStreaming ? 'جاري التفكير...' : formatDoneLabel(thinkingSec);

    const chevEl = document.createElement('i');
    chevEl.className = 'fa-solid fa-chevron-down gpt-thinking-chevron';

    toggleBtn.appendChild(iconEl);
    toggleBtn.appendChild(labelEl);
    toggleBtn.appendChild(chevEl);

    const bodyEl = document.createElement('div');
    bodyEl.className = 'gpt-thinking-body no-scrollbar';
    const textEl = document.createElement('div');
    textEl.setAttribute('dir', 'auto');
    textEl.textContent = initialText || '';
    bodyEl.appendChild(textEl);

    toggleBtn.addEventListener('click', () => {
        const collapsed = card.classList.toggle('is-collapsed');
        toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });

    card.appendChild(toggleBtn);
    card.appendChild(bodyEl);

    return {
        card,
        bodyEl,
        setText(txt) {
            textEl.textContent = txt || '';
            bodyEl.scrollTop = bodyEl.scrollHeight;
        },
        setStreaming(active, sec = null) {
            iconEl.className = 'fa-solid fa-atom text-compact text-amber-300' + (active ? ' animate-spin' : '');
            labelEl.textContent = active ? 'جاري التفكير...' : formatDoneLabel(sec);
        },
        setCollapsed(collapsed) {
            card.classList.toggle('is-collapsed', Boolean(collapsed));
            toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        },
    };
}
