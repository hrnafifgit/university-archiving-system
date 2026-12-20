import { PALETTE, escapeHtml } from './formatters';

function attachChartTooltip(card, svg) {
    let tip = null;
    const ensureTip = () => {
        if (!tip) {
            card.style.position = 'relative';
            tip = document.createElement('div');
            tip.className = 'gpt-chart-tooltip hidden';
            card.appendChild(tip);
        }
        return tip;
    };
    svg.querySelectorAll('[data-tip]').forEach((el) => {
        el.style.cursor = 'pointer';
        el.addEventListener('mouseenter', (ev) => {
            const t = ensureTip();
            t.textContent = el.getAttribute('data-tip') || '';
            t.classList.remove('hidden');
            const rect = card.getBoundingClientRect();
            const targetRect = el.getBoundingClientRect();
            t.style.left = `${targetRect.left - rect.left + targetRect.width / 2}px`;
            t.style.top = `${Math.max(24, targetRect.top - rect.top)}px`;
        });
        el.addEventListener('mouseleave', () => {
            if (tip) tip.classList.add('hidden');
        });
    });
}

export function renderKpiGrid(kpis) {
    if (!Array.isArray(kpis) || !kpis.length) return null;
    const toneMap = {
        teal: 'border-teal-500/30 bg-[#1a2625]',
        emerald: 'border-emerald-500/30 bg-[#192622]',
        amber: 'border-amber-500/30 bg-[#262119]',
        rose: 'border-rose-500/30 bg-[#271b1f]',
        blue: 'border-sky-500/30 bg-[#19222b]',
        slate: 'border-[#333333] bg-[#1e1e1e]',
    };
    const grid = document.createElement('div');
    grid.className = 'mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3';
    kpis.slice(0, 8).forEach((k) => {
        const cls = toneMap[k.tone || 'slate'] || toneMap.slate;
        grid.insertAdjacentHTML('beforeend',
            `<div class="rounded-xl border px-3.5 py-3 ${cls}">
                <div class="text-xs text-[#a3a3a3]">${escapeHtml(k.label || '')}</div>
                <div class="mt-1.5 text-lg font-extrabold tracking-tight text-white tabular-nums">${escapeHtml(k.value ?? '-')}</div>
            </div>`
        );
    });
    return grid;
}

export function renderTimeline(tl) {
    const events = tl?.events || [];
    if (!events.length) return null;
    const card = document.createElement('div');
    card.className = 'gpt-dark-surface mt-4 p-4';
    const kindColors = {
        'تعيين': 'bg-teal-500/15 text-teal-300 border-teal-500/35',
        'مؤهل': 'bg-sky-500/15 text-sky-300 border-sky-500/35',
        'رتبة': 'bg-amber-500/15 text-amber-300 border-amber-500/35',
        'درجة': 'bg-violet-500/15 text-violet-300 border-violet-500/35',
        'تنسيب': 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
        'قرار': 'bg-rose-500/15 text-rose-300 border-rose-500/35',
    };
    let html = `<div class="mb-3.5 text-xs font-bold text-[#ececec]">${escapeHtml(tl.title || 'السيرة الزمنية')}</div>
        <div class="relative space-y-3 border-r-2 border-[#343434] pr-4">`;
    events.forEach((ev) => {
        const badgeCls = kindColors[ev.kind] || 'bg-slate-500/15 text-slate-300 border-slate-500/35';
        html += `<div class="relative">
            <span class="absolute -right-[21px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-[#1b1b1b] bg-[#10b981]"></span>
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
    card.className = 'gpt-dark-surface mt-4 p-4 sm:p-5';

    const header = document.createElement('div');
    header.className = 'mb-3.5 flex items-center justify-between gap-2 border-b border-[#2a2a2a] pb-2.5';
    header.innerHTML = `<span class="text-xs font-bold text-[#f3f3f3]">${escapeHtml(chart.title || 'مؤشر تحليلي')}</span>
        <button type="button" class="gpt-download-svg-btn hidden rounded-lg border border-[#3a3a3a] bg-[#242424] px-2.5 py-1 text-2xs font-semibold text-[#d4d4d4] hover:bg-[#333333] hover:text-white cursor-pointer">حفظ الرسم SVG</button>`;
    card.appendChild(header);

    let hasSvg = false;
    const uid = Math.random().toString(36).slice(2, 8);

    if (type === 'gauge') {
        const val = Math.max(0, Number(chart.value ?? 0));
        const max = Math.max(1, Number(chart.max ?? 100));
        const frac = Math.min(1, val / max);
        const strokeColor = frac >= 0.8 ? '#10b981' : (frac >= 0.5 ? '#f59e0b' : '#f43f5e');
        const r = 64;
        const arcLen = Math.PI * r;
        const dash = frac * arcLen;
        const unit = escapeHtml(chart.unit || '%');
        card.insertAdjacentHTML('beforeend',
            `<div class="flex flex-col items-center py-2">
                <svg width="210" height="122" viewBox="0 0 210 122" class="overflow-visible">
                    <defs>
                        <linearGradient id="gauge-g-${uid}" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stop-color="${strokeColor}" stop-opacity="0.75" />
                            <stop offset="100%" stop-color="${strokeColor}" />
                        </linearGradient>
                    </defs>
                    <path d="M 41 96 A ${r} ${r} 0 0 1 169 96" fill="none" stroke="#2a2a2a" stroke-width="15" stroke-linecap="round" />
                    <path d="M 41 96 A ${r} ${r} 0 0 1 169 96" fill="none" stroke="url(#gauge-g-${uid})" stroke-width="15" stroke-linecap="round" stroke-dasharray="${dash} ${arcLen}" data-tip="${escapeHtml(chart.title || '')}: ${val}${unit}" />
                    <text x="105" y="84" text-anchor="middle" class="fill-white text-2xl font-extrabold tabular-nums">${val}${unit}</text>
                    <text x="41" y="114" text-anchor="middle" class="fill-[#737373] text-2xs">0</text>
                    <text x="169" y="114" text-anchor="middle" class="fill-[#737373] text-2xs">${max}</text>
                </svg>
            </div>`
        );
        hasSvg = true;
    } else if (type === 'doughnut' && labels.length && values.reduce((a, b) => a + b, 0) > 0) {
        const total = values.reduce((a, b) => a + b, 0);
        const wrap = document.createElement('div');
        wrap.className = 'flex flex-wrap items-center justify-between gap-6 py-1';
        const r = 52;
        const c = 2 * Math.PI * r;
        let offset = 0;
        let circles = '';
        values.forEach((val, idx) => {
            const dash = (val / total) * c;
            const pct = Math.round((val / total) * 100);
            const color = PALETTE[idx % PALETTE.length];
            circles += `<circle cx="72" cy="72" r="${r}" fill="transparent" stroke="${color}" stroke-width="18" stroke-dasharray="${Math.max(0, dash - 1.5)} ${c}" stroke-dashoffset="${-offset}" data-tip="${escapeHtml(labels[idx])}: ${val} (${pct}%)" />`;
            offset += dash;
        });
        wrap.insertAdjacentHTML('beforeend',
            `<svg width="144" height="144" viewBox="0 0 144 144" class="-rotate-90 shrink-0 mx-auto sm:mx-0">
                <circle cx="72" cy="72" r="${r}" fill="transparent" stroke="#262626" stroke-width="18" />
                ${circles}
                <text x="72" y="70" text-anchor="middle" class="rotate-90 origin-center fill-white text-base font-extrabold tabular-nums">${total}</text>
                <text x="72" y="86" text-anchor="middle" class="rotate-90 origin-center fill-[#8e8e8e] text-2xs">الإجمالي</text>
            </svg>`
        );
        const legend = document.createElement('div');
        legend.className = 'flex-1 grid grid-cols-1 gap-2 text-xs min-w-[180px]';
        labels.forEach((lbl, idx) => {
            const val = values[idx] || 0;
            const pct = Math.round((val / total) * 100);
            const color = PALETTE[idx % PALETTE.length];
            legend.insertAdjacentHTML('beforeend',
                `<div class="flex items-center justify-between gap-3 rounded-lg bg-[#222222] px-3 py-1.5">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-block h-2.5 w-2.5 rounded-full shrink-0" style="background:${color}"></span>
                        <span class="truncate text-[#d4d4d4]">${escapeHtml(lbl)}</span>
                    </div>
                    <span class="font-bold text-white tabular-nums shrink-0">${val} <span class="text-2xs font-normal text-[#9b9b9b]">(${pct}%)</span></span>
                </div>`
            );
        });
        wrap.appendChild(legend);
        card.appendChild(wrap);
        hasSvg = true;
    } else if (type === 'line' && labels.length && values.length) {
        const w = Math.max(460, labels.length * 60);
        const h = 210;
        const padL = 36, padR = 24, padT = 24, padB = 38;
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
            const tickVal = Math.round(maxVal * (1 - g / 3));
            grid += `<line x1="${padL}" y1="${gy}" x2="${w - padR}" y2="${gy}" stroke="#2a2a2a" stroke-dasharray="3 3" />
                     <text x="${padL - 6}" y="${gy + 3}" text-anchor="end" class="fill-[#737373] text-2xs tabular-nums">${tickVal}</text>`;
        }
        const nodes = pts.map((p) =>
            `<circle cx="${p.x}" cy="${p.y}" r="5" fill="#10b981" stroke="#1b1b1b" stroke-width="2" data-tip="${escapeHtml(p.lbl)}: ${p.v}" />
             <text x="${p.x}" y="${p.y - 10}" text-anchor="middle" class="fill-white text-2xs font-bold tabular-nums">${p.v}</text>
             <text x="${p.x}" y="${h - 12}" text-anchor="middle" class="fill-[#9b9b9b] text-2xs">${escapeHtml(String(p.lbl).slice(0, 12))}</text>`
        ).join('');
        card.insertAdjacentHTML('beforeend',
            `<div class="overflow-x-auto no-scrollbar">
                <svg viewBox="0 0 ${w} ${h}" class="w-full h-auto min-w-[380px]">
                    <defs>
                        <linearGradient id="area-g-${uid}" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#10b981" stop-opacity="0.32" />
                            <stop offset="100%" stop-color="#10b981" stop-opacity="0.02" />
                        </linearGradient>
                    </defs>
                    ${grid}
                    <polygon points="${area}" fill="url(#area-g-${uid})" />
                    <polyline points="${poly}" fill="none" stroke="#10b981" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                    ${nodes}
                </svg>
            </div>`
        );
        hasSvg = true;
    } else if (type === 'column' && labels.length && values.length) {
        const w = Math.max(460, labels.length * 68);
        const h = 220;
        const padL = 36, padR = 20, padT = 24, padB = 46;
        const maxVal = Math.max(...values, 1);
        const plotW = w - padL - padR;
        const plotH = h - padT - padB;
        const slotW = plotW / labels.length;
        const barW = Math.min(38, Math.max(18, slotW * 0.52));
        let grid = '';
        for (let g = 0; g <= 3; g++) {
            const gy = Math.round(padT + (g * plotH) / 3);
            const tickVal = Math.round(maxVal * (1 - g / 3));
            grid += `<line x1="${padL}" y1="${gy}" x2="${w - padR}" y2="${gy}" stroke="#2a2a2a" stroke-dasharray="3 3" />
                     <text x="${padL - 6}" y="${gy + 3}" text-anchor="end" class="fill-[#737373] text-2xs tabular-nums">${tickVal}</text>`;
        }
        let barsSvg = '';
        labels.forEach((lbl, idx) => {
            const v = values[idx] || 0;
            const bh = Math.max(4, Math.round((v / maxVal) * plotH));
            const x = Math.round(padL + idx * slotW + (slotW - barW) / 2);
            const y = padT + plotH - bh;
            const cx = Math.round(x + barW / 2);
            const color = PALETTE[idx % PALETTE.length];
            barsSvg += `<rect x="${x}" y="${y}" width="${barW}" height="${bh}" rx="6" fill="${color}" fill-opacity="0.9" data-tip="${escapeHtml(lbl)}: ${v}" />
                <text x="${cx}" y="${y - 7}" text-anchor="middle" class="fill-white text-2xs font-bold tabular-nums">${v}</text>
                <text x="${cx}" y="${h - 14}" text-anchor="middle" class="fill-[#a3a3a3] text-2xs">${escapeHtml(String(lbl).slice(0, 14))}</text>`;
        });
        card.insertAdjacentHTML('beforeend',
            `<div class="overflow-x-auto no-scrollbar">
                <svg viewBox="0 0 ${w} ${h}" class="w-full h-auto min-w-[380px]">
                    ${grid}
                    <line x1="${padL}" y1="${padT + plotH}" x2="${w - padR}" y2="${padT + plotH}" stroke="#3a3a3a" />
                    ${barsSvg}
                </svg>
            </div>`
        );
        hasSvg = true;
    } else if (type === 'stacked_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        let legendHtml = '<div class="mb-3.5 flex flex-wrap gap-3 text-xs">';
        series.forEach((s, si) => {
            legendHtml += `<span class="inline-flex items-center gap-1.5 text-[#d4d4d4]"><span class="h-2.5 w-2.5 rounded-full" style="background:${PALETTE[si % PALETTE.length]}"></span>${escapeHtml(s.name)}</span>`;
        });
        legendHtml += '</div>';
        const totals = labels.map((_, li) => series.reduce((sum, s) => sum + Number((s.values || [])[li] || 0), 0));
        const maxTotal = Math.max(...totals, 1);
        let rowsHtml = '<div class="space-y-3">';
        labels.forEach((lbl, li) => {
            const rowTotal = totals[li];
            let segs = '';
            series.forEach((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const pct = (v / maxTotal) * 100;
                if (pct > 0) {
                    segs += `<div title="${escapeHtml(s.name)}: ${v}" class="h-full transition-all" style="width:${pct}%;background:${PALETTE[si % PALETTE.length]}"></div>`;
                }
            });
            rowsHtml += `<div>
                <div class="mb-1 flex justify-between text-xs"><span class="text-[#d4d4d4]">${escapeHtml(lbl)}</span><span class="font-bold text-white tabular-nums">${rowTotal}</span></div>
                <div class="flex h-3 w-full overflow-hidden rounded-full bg-[#2a2a2a]">${segs}</div>
            </div>`;
        });
        rowsHtml += '</div>';
        card.insertAdjacentHTML('beforeend', legendHtml + rowsHtml);
    } else if (type === 'grouped_bar' && Array.isArray(chart.series) && labels.length) {
        const series = chart.series;
        const allVals = series.flatMap((s) => (s.values || []).map(Number));
        const maxVal = Math.max(...allVals, 1);
        let legendHtml = '<div class="mb-3.5 flex flex-wrap gap-3 text-xs">';
        series.forEach((s, si) => {
            legendHtml += `<span class="inline-flex items-center gap-1.5 text-[#d4d4d4]"><span class="h-2.5 w-2.5 rounded-full" style="background:${PALETTE[si % PALETTE.length]}"></span>${escapeHtml(s.name)}</span>`;
        });
        legendHtml += '</div><div class="space-y-3.5">';
        labels.forEach((lbl, li) => {
            legendHtml += `<div class="rounded-lg bg-[#222222] p-2.5"><div class="mb-1.5 text-xs font-semibold text-[#ececec]">${escapeHtml(lbl)}</div><div class="space-y-1.5">`;
            series.forEach((s, si) => {
                const v = Number((s.values || [])[li] || 0);
                const wPct = Math.max(2, Math.round((v / maxVal) * 100));
                legendHtml += `<div class="flex items-center gap-2.5 text-xs">
                    <span class="w-24 truncate text-[#9b9b9b]">${escapeHtml(s.name)}</span>
                    <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-[#2e2e2e]"><div class="h-full rounded-full" style="width:${wPct}%;background:${PALETTE[si % PALETTE.length]}"></div></div>
                    <span class="w-10 text-left font-bold text-white tabular-nums">${v}</span>
                </div>`;
            });
            legendHtml += '</div></div>';
        });
        legendHtml += '</div>';
        card.insertAdjacentHTML('beforeend', legendHtml);
    } else if (labels.length && values.length) {
        const maxVal = Math.max(...values, 1);
        const total = values.reduce((a, b) => a + b, 0) || 1;
        const bars = document.createElement('div');
        bars.className = 'space-y-3';
        labels.forEach((lbl, idx) => {
            const val = values[idx] || 0;
            const widthPct = Math.max(2, Math.round((val / maxVal) * 100));
            const sharePct = Math.round((val / total) * 100);
            const color = PALETTE[idx % PALETTE.length];
            bars.insertAdjacentHTML('beforeend',
                `<div>
                    <div class="mb-1 flex justify-between gap-2 text-xs">
                        <span class="text-[#d4d4d4]">${escapeHtml(lbl)}</span>
                        <span class="font-bold text-white tabular-nums">${val} <span class="text-2xs font-normal text-[#8e8e8e]">(${sharePct}%)</span></span>
                    </div>
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-[#2a2a2a]">
                        <div class="h-full rounded-full transition-all" style="width:${widthPct}%;background:${color}"></div>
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
        const svgEl = card.querySelector('svg');
        if (svgEl) attachChartTooltip(card, svgEl);
    }
    return card;
}

export function renderSeverityBadge(val) {
    const map = {
        'حرج': 'bg-rose-500/15 text-rose-300 border-rose-500/35',
        'عالي': 'bg-amber-500/15 text-amber-300 border-amber-500/35',
        'متوسط': 'bg-sky-500/15 text-sky-300 border-sky-500/35',
        'منخفض': 'bg-slate-500/15 text-slate-300 border-slate-500/35',
    };
    const cls = map[String(val).trim()];
    if (!cls) return escapeHtml(val ?? '-');
    return `<span class="inline-block rounded-full border px-2 py-0.5 text-2xs font-bold ${cls}">${escapeHtml(val)}</span>`;
}

export function renderTable(tbl) {
    if (!tbl || !Array.isArray(tbl.rows) || !tbl.rows.length) return null;
    const wrap = document.createElement('div');
    wrap.className = 'gpt-dark-surface mt-4 overflow-x-auto no-scrollbar';
    const rowUrls = Array.isArray(tbl.row_urls) ? tbl.row_urls : [];
    const linkCol = Number.isInteger(tbl.link_col) ? tbl.link_col : -1;
    let html = `<div class="flex items-center justify-between gap-2 border-b border-[#2e2e2e] px-4 py-2.5">
        <span class="text-xs font-bold text-[#ececec]">${escapeHtml(tbl.title || 'جدول البيانات')}</span>
    </div>`;
    html += '<table class="w-full text-right text-xs border-collapse"><thead><tr class="bg-[#232323] text-[#b4b4b4]">';
    (tbl.columns || []).forEach((col) => {
        html += `<th class="border-b border-[#2e2e2e] px-3.5 py-2.5 font-bold">${escapeHtml(col)}</th>`;
    });
    html += '</tr></thead><tbody>';
    tbl.rows.forEach((row, rIdx) => {
        const url = rowUrls[rIdx] || '';
        html += '<tr class="border-b border-[#262626] last:border-b-0 hover:bg-[#222222]">';
        (row || []).forEach((cell, cIdx) => {
            let safeUrl = '';
            if (cIdx === linkCol && url) {
                try {
                    const parsed = new URL(String(url), window.location.origin);
                    if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
                        safeUrl = parsed.href;
                    }
                } catch (_) {
                    safeUrl = '';
                }
            }
            if (safeUrl) {
                html += `<td class="px-3.5 py-2.5 text-[#e5e5e5]"><a href="${escapeHtml(safeUrl)}" target="_blank" rel="noopener noreferrer" class="font-semibold text-teal-300 hover:underline inline-flex items-center gap-1">${escapeHtml(cell ?? '-')}<i class="fa-solid fa-arrow-up-right-from-square text-micro opacity-75"></i></a></td>`;
            } else {
                html += `<td class="px-3.5 py-2.5 text-[#e5e5e5]">${renderSeverityBadge(cell)}</td>`;
            }
        });
        html += '</tr>';
    });
    html += '</tbody></table>';
    wrap.innerHTML = html;
    return wrap;
}

export function renderExternalImages(images) {
    if (!Array.isArray(images) || !images.length) return null;
    const wrap = document.createElement('div');
    wrap.className = 'mt-4 grid grid-cols-2 sm:grid-cols-3 gap-3';
    images.slice(0, 6).forEach((im) => {
        if (!im || typeof im.url !== 'string' || !im.url.startsWith('https://')) return;
        const card = document.createElement('a');
        card.href = im.url;
        card.target = '_blank';
        card.rel = 'noopener noreferrer';
        card.className = 'group overflow-hidden rounded-xl border border-[#323232] bg-[#1a1a1a] transition hover:border-[#4b4b4b]';
        card.innerHTML = `
            <div class="aspect-video w-full overflow-hidden bg-[#141414]">
                <img src="${escapeHtml(im.url)}" alt="${escapeHtml(im.title || '')}" loading="lazy" class="h-full w-full object-cover transition duration-200 group-hover:scale-105">
            </div>
            <div class="px-2.5 py-1.5">
                <div class="truncate text-xs font-medium text-[#ececec]">${escapeHtml(im.title || 'صورة مرجعية')}</div>
                ${im.source ? `<div class="truncate text-2xs text-[#8e8e8e]">${escapeHtml(im.source)}</div>` : ''}
            </div>`;
        wrap.appendChild(card);
    });
    return wrap.childElementCount ? wrap : null;
}

export function appendMessageExtras(bodyWrap, msg, rawText) {
    bodyWrap._aiMsg = msg;
    const kpiNode = renderKpiGrid(msg.kpis);
    if (kpiNode) bodyWrap.appendChild(kpiNode);

    const imgNode = renderExternalImages(msg.images);
    if (imgNode) bodyWrap.appendChild(imgNode);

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
        attachmentsWrap.className = 'mt-4 flex flex-wrap gap-2';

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
            link.className = 'inline-flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-[#1a2824] px-3 py-2 text-xs text-emerald-200 transition hover:bg-[#22352f]';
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
        citDetails.className = 'mt-4 rounded-xl border border-[#2f2f2f] bg-[#1c1c1c] px-3.5 py-2.5 text-xs';
        const citSummary = document.createElement('summary');
        citSummary.className = 'cursor-pointer select-none font-semibold text-teal-300 flex items-center gap-1.5';
        citSummary.innerHTML = `<i class="fa-solid fa-book-open text-2xs"></i><span>المصادر والأسانيد (${msg.citations.length})</span>`;
        citDetails.appendChild(citSummary);
        const citList = document.createElement('div');
        citList.className = 'mt-2 space-y-1.5 border-t border-[#2b2b2b] pt-2';
        msg.citations.forEach((c) => {
            if (!c || !c.title) return;
            const item = document.createElement('div');
            item.className = 'rounded-lg bg-[#161616] px-2.5 py-1.5 text-[#d4d4d4]';
            item.innerHTML = `<div class="font-semibold text-white">${escapeHtml(c.title)}${c.reference ? ` <span class="text-teal-300">(${escapeHtml(c.reference)})</span>` : ''}</div>`
                + (c.detail ? `<div class="mt-0.5 text-2xs text-[#9b9b9b]">${escapeHtml(String(c.detail).slice(0, 180))}</div>` : '');
            citList.appendChild(item);
        });
        citDetails.appendChild(citList);
        bodyWrap.appendChild(citDetails);
    }

    // شريط الإجراءات السفلي النظيف (بدون طباعة أو أسماء أدوات ملونة أو أسئلة مقترحة)
    const footer = document.createElement('div');
    footer.className = 'mt-3 flex flex-wrap items-center gap-2.5 text-xs text-[#8e8e8e]';

    const copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'gpt-feedback-btn';
    copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';
    copyBtn.addEventListener('click', () => {
        navigator.clipboard?.writeText(rawText || '');
        copyBtn.innerHTML = '<i class="fa-solid fa-check text-emerald-400"></i><span>تم النسخ</span>';
        setTimeout(() => {
            copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';
        }, 1500);
    });
    footer.appendChild(copyBtn);

    const upBtn = document.createElement('button');
    upBtn.type = 'button';
    upBtn.title = 'أعجبني الرد';
    upBtn.className = 'gpt-feedback-btn';
    upBtn.innerHTML = '<i class="fa-regular fa-thumbs-up"></i><span>أعجبني</span>';

    const downBtn = document.createElement('button');
    downBtn.type = 'button';
    downBtn.title = 'لم يعجبني الرد';
    downBtn.className = 'gpt-feedback-btn';
    downBtn.innerHTML = '<i class="fa-regular fa-thumbs-down"></i><span>لم يعجبني</span>';

    footer.appendChild(upBtn);
    footer.appendChild(downBtn);

    if (typeof msg.confidence === 'number' && msg.verification_status === 'verified') {
        const pct = Math.round(msg.confidence * 100);
        footer.insertAdjacentHTML('beforeend', `<span class="text-2xs text-[#8e8e8e]">موثوقية ${pct}%</span>`);
    }
    if (msg.duration_ms) {
        footer.insertAdjacentHTML('beforeend', `<span class="text-2xs text-[#737373]">${(msg.duration_ms / 1000).toFixed(1)} ث</span>`);
    }

    bodyWrap.appendChild(footer);

    // نموذج الملاحظة النصية لسبب التفاعل (يُخزن في ملف TXT وقاعدة التقييم)
    const fbBox = document.createElement('div');
    fbBox.className = 'hidden mt-2.5 rounded-xl border border-[#353535] bg-[#1a1a1a] p-3 text-xs';
    let selectedRating = null;

    const fbPrompt = document.createElement('div');
    fbPrompt.className = 'mb-2 font-semibold text-[#ececec]';
    const fbInput = document.createElement('textarea');
    fbInput.rows = 2;
    fbInput.placeholder = 'اكتب سبب تقييمك أو ملاحظتك لتحسين النظام لاحقاً...';
    fbInput.className = 'w-full rounded-lg border border-[#3a3a3a] bg-[#242424] px-3 py-2 text-xs text-white placeholder-[#8e8e8e] focus:border-[#555] focus:outline-none';

    const fbActions = document.createElement('div');
    fbActions.className = 'mt-2 flex items-center justify-end gap-2';
    const fbCancel = document.createElement('button');
    fbCancel.type = 'button';
    fbCancel.className = 'rounded-lg px-2.5 py-1 text-xs text-[#9b9b9b] hover:text-white cursor-pointer';
    fbCancel.textContent = 'إلغاء';
    const fbSubmit = document.createElement('button');
    fbSubmit.type = 'button';
    fbSubmit.className = 'rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-500 cursor-pointer';
    fbSubmit.textContent = 'حفظ التقييم';

    fbActions.appendChild(fbCancel);
    fbActions.appendChild(fbSubmit);
    fbBox.appendChild(fbPrompt);
    fbBox.appendChild(fbInput);
    fbBox.appendChild(fbActions);
    bodyWrap.appendChild(fbBox);

    const openFb = (rating) => {
        selectedRating = rating;
        upBtn.classList.toggle('is-active-up', rating === 'up');
        downBtn.classList.toggle('is-active-down', rating === 'down');
        fbPrompt.textContent = rating === 'up'
            ? 'ما الذي أعجبك في الإجابة؟ (يساعدنا في تحسين الجودة)'
            : 'يرجى توضيح سبب عدم الرضا أو الخطأ ليتم حفظه للتطوير:';
        fbBox.classList.remove('hidden');
        fbInput.focus();
    };

    upBtn.addEventListener('click', () => openFb('up'));
    downBtn.addEventListener('click', () => openFb('down'));
    fbCancel.addEventListener('click', () => {
        fbBox.classList.add('hidden');
    });

    fbSubmit.addEventListener('click', async () => {
        const note = fbInput.value.trim();
        if (selectedRating === 'down' && !note) {
            fbInput.focus();
            fbInput.placeholder = 'اكتب سبباً مختصراً للملاحظة قبل الحفظ...';
            return;
        }
        fbSubmit.disabled = true;
        fbSubmit.textContent = 'جاري الحفظ...';
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fbUrl = document.getElementById('chatgpt-shell')?.dataset?.feedbackUrl || '/ai-assistant/feedback';
        try {
            await fetch(fbUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    rating: selectedRating || 'up',
                    correlation_id: String(msg.correlation_id || ''),
                    domain: String(msg.domain || ''),
                    question: String(msg.question || ''),
                    reply_excerpt: String(rawText || '').slice(0, 3900),
                    tools_used: (msg.tools_used || []).map((t) => t.name).filter(Boolean),
                    note,
                }),
            });
            upBtn.disabled = true;
            downBtn.disabled = true;
            fbBox.innerHTML = '<div class="text-emerald-400 font-semibold">✓ تم حفظ تقييمك وملاحظتك في سجل التطوير بنجاح.</div>';
        } catch {
            fbSubmit.disabled = false;
            fbSubmit.textContent = 'حفظ التقييم';
        }
    });
}

export function createThinkingBlock(initialText = '', expanded = true, isStreaming = false, thinkingSec = null, modelLabel = '') {
    const card = document.createElement('div');
    card.className = 'gpt-thinking-card' + (expanded ? '' : ' is-collapsed');

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'gpt-thinking-toggle';
    toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');

    const iconEl = document.createElement('i');
    iconEl.className = 'fa-solid fa-atom text-compact text-emerald-400' + (isStreaming ? ' animate-spin' : '');

    let currentModel = String(modelLabel || '').trim();
    const labelEl = document.createElement('span');
    const formatDoneLabel = (sec) => {
        const base = sec && sec > 0 ? `خطوات التفكير (${sec} ث)` : 'خطوات التفكير';
        return currentModel ? `${base} · ${currentModel}` : base;
    };
    const formatLiveLabel = () => (currentModel ? `جاري التحليل والتفكير (${currentModel})...` : 'جاري التحليل والتفكير...');
    labelEl.textContent = isStreaming ? formatLiveLabel() : formatDoneLabel(thinkingSec);

    const chevEl = document.createElement('i');
    chevEl.className = 'fa-solid fa-chevron-down gpt-thinking-chevron';

    toggleBtn.appendChild(iconEl);
    toggleBtn.appendChild(labelEl);
    toggleBtn.appendChild(chevEl);

    const bodyEl = document.createElement('div');
    bodyEl.className = 'gpt-thinking-body';
    const textEl = document.createElement('div');
    textEl.setAttribute('dir', 'auto');
    textEl.textContent = initialText || '';
    bodyEl.appendChild(textEl);

    // احترام تمرير المستخدم اليدوي أثناء التفكير
    let followBottom = true;
    bodyEl.addEventListener('scroll', () => {
        const dist = bodyEl.scrollHeight - bodyEl.scrollTop - bodyEl.clientHeight;
        followBottom = dist <= 24;
    }, { passive: true });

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
            if (followBottom) {
                bodyEl.scrollTop = bodyEl.scrollHeight;
            }
        },
        setStreaming(active, sec = null) {
            iconEl.className = 'fa-solid fa-atom text-compact text-emerald-400' + (active ? ' animate-spin' : '');
            labelEl.textContent = active ? formatLiveLabel() : formatDoneLabel(sec);
        },
        setModel(model) {
            currentModel = String(model || '').trim();
        },
        setCollapsed(collapsed) {
            card.classList.toggle('is-collapsed', Boolean(collapsed));
            toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        },
    };
}
