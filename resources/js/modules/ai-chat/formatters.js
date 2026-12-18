export const PALETTE = ['#10b981', '#3b82f6', '#8b5cf6', '#f59e0b', '#06b6d4', '#ec4899', '#94a3b8'];

export function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function formatInline(raw) {
    let safe = escapeHtml(raw);
    safe = safe.replace(/`([^`]+)`/g, '<code dir="ltr">$1</code>');
    safe = safe.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    safe = safe.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="text-emerald-400 underline hover:text-emerald-300">$1</a>');
    return safe;
}

function formatPlainSegment(seg) {
    const lines = String(seg || '').split('\n');
    const out = [];
    let listType = null; // 'ul' | 'ol'

    const closeList = () => {
        if (listType) {
            out.push(`</${listType}>`);
            listType = null;
        }
    };

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const trimmed = line.trim();

        if (!trimmed) {
            closeList();
            continue;
        }

        const h2 = trimmed.match(/^##\s+(.+)$/);
        if (h2) {
            closeList();
            out.push(`<h2>${formatInline(h2[1])}</h2>`);
            continue;
        }
        const h3 = trimmed.match(/^###\s+(.+)$/);
        if (h3) {
            closeList();
            out.push(`<h3>${formatInline(h3[1])}</h3>`);
            continue;
        }
        const h1 = trimmed.match(/^#\s+(.+)$/);
        if (h1) {
            closeList();
            out.push(`<h2>${formatInline(h1[1])}</h2>`);
            continue;
        }

        const bq = trimmed.match(/^>\s*(.+)$/);
        if (bq) {
            closeList();
            out.push(`<blockquote>${formatInline(bq[1])}</blockquote>`);
            continue;
        }

        const ul = trimmed.match(/^[-*•]\s+(.+)$/);
        if (ul) {
            if (listType !== 'ul') {
                closeList();
                listType = 'ul';
                out.push('<ul>');
            }
            out.push(`<li>${formatInline(ul[1])}</li>`);
            continue;
        }

        const ol = trimmed.match(/^\d+[.)]\s+(.+)$/);
        if (ol) {
            if (listType !== 'ol') {
                closeList();
                listType = 'ol';
                out.push('<ol>');
            }
            out.push(`<li>${formatInline(ol[1])}</li>`);
            continue;
        }

        closeList();
        out.push(`<p>${formatInline(trimmed)}</p>`);
    }

    closeList();
    return out.join('');
}

export function formatText(raw) {
    let text = String(raw || '');
    // Normalize unclosed trailing code fence during live streaming so layout stays formatted
    const fenceCount = (text.match(/```/g) || []).length;
    if (fenceCount % 2 === 1) {
        text += '\n```';
    }

    const segments = text.split(/(```[\s\S]*?```)/g);
    return segments.map((seg) => {
        if (seg.startsWith('```') && seg.endsWith('```')) {
            const lines = seg.slice(3, -3).split('\n');
            const lang = (lines[0] || '').trim();
            const codeBody = (lang && !lang.includes(' ') ? lines.slice(1) : lines).join('\n').trim();
            const encoded = encodeURIComponent(codeBody);
            return `<div class="my-3 overflow-hidden rounded-xl border border-[#343434] bg-[#141414]" dir="ltr">
                <div class="flex items-center justify-between border-b border-[#2a2a2a] bg-[#1e1e1e] px-3 py-1.5 text-compact text-[#9b9b9b]">
                    <span>${escapeHtml(lang || 'code')}</span>
                    <button type="button" class="gpt-copy-code-btn rounded px-2 py-0.5 text-compact font-semibold text-[#d4d4d4] hover:bg-[#303030] hover:text-white cursor-pointer" data-code="${encoded}">نسخ</button>
                </div>
                <pre class="overflow-x-auto p-3 text-xs leading-relaxed text-[#e5e5e5] no-scrollbar"><code>${escapeHtml(codeBody)}</code></pre>
            </div>`;
        }
        return formatPlainSegment(seg);
    }).join('');
}
