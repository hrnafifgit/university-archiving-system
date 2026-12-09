export const PALETTE = ['#10a37f', '#60a5fa', '#a78bfa', '#fbbf24', '#34d399', '#94a3b8'];

export function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

export function formatText(raw) {
    const text = String(raw || '');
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

        let safe = escapeHtml(seg);
        safe = safe.replace(/^###\s+(.+)$/gm, '<div class="mt-2 mb-1 text-sm font-bold text-white">$1</div>');
        safe = safe.replace(/^##\s+(.+)$/gm, '<div class="mt-3 mb-1 text-base font-bold text-white">$1</div>');
        safe = safe.replace(/`([^`]+)`/g, '<code class="rounded bg-[#2a2a2a] px-1.5 py-0.5 text-xs text-emerald-300" dir="ltr">$1</code>');
        safe = safe.replace(/\*\*([^*]+)\*\*/g, '<strong class="font-bold text-white">$1</strong>');
        return safe;
    }).join('');
}
