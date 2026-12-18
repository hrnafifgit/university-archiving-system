/**
 * Shared table row selection and document preview helpers.
 */
const HIGHLIGHT_CLASSES = ['bg-primary-surface', 'ring-1', 'ring-inset', 'ring-primary/40'];

export function isInteractiveTarget(event) {
    return Boolean(event?.target && event.target.closest('a, button, input, select, form'));
}

export function highlightSelectedRow(row, selector) {
    document.querySelectorAll(selector).forEach((item) => {
        item.classList.remove(...HIGHLIGHT_CLASSES);
    });
    row.classList.add(...HIGHLIGHT_CLASSES);
}

export function previewRowDocument(row) {
    if (!row) return;
    const viewerAttr = row.dataset.viewer || '';
    if (viewerAttr && viewerAttr !== 'null' && typeof window.openDocumentViewer === 'function') {
        try {
            window.openDocumentViewer(JSON.parse(viewerAttr));
            return;
        } catch (_) {
            // Fall through to preview URL fallback
        }
    }

    const previewUrl = row.dataset.previewUrl || '';
    if (previewUrl) {
        window.open(previewUrl, '_blank', 'noopener');
    }
}
