/**
 * Floating fast-scroll scrubber (Android Contacts / Files style).
 * - Appears automatically only while actively scrolling long lists/tables.
 * - Auto-hides shortly after scrolling stops (unless hovered or dragged).
 * - Fully draggable via pointer/touch events to jump smoothly anywhere in the list.
 * - Positioned on the left edge (non-intrusive for RTL Arabic content).
 */
if (!window.__uasFastScrollInitialized) {
    window.__uasFastScrollInitialized = true;

    const HIDE_DELAY_MS = 1350;
    const MIN_SCROLL_RATIO = 1.35; // Only activate when content is meaningfully taller than viewport
    const MIN_FAST_DELTA_PX = 28; // Show immediately on noticeable scroll movement
    const THUMB_HEIGHT = 44;
    const EDGE_PAD_Y = 10;

    let wrapperEl = null;
    let thumbEl = null;
    let bubbleEl = null;
    let activeTarget = null;
    let hideTimer = null;
    let isDragging = false;
    let isHovered = false;
    let lastScrollMap = new WeakMap();
    let dragStartY = 0;
    let dragStartRatio = 0;
    let rafUpdate = 0;

    function isScrollableElement(el) {
        if (!el || el === document || el === window) return false;
        if (!(el instanceof HTMLElement)) return false;
        if (el.closest('.uas-modal-panel, [data-excel-filter-menu], #header-alerts-popover')) return false;
        if (el.clientHeight < 180 || el.clientWidth < 180) return false;
        const style = window.getComputedStyle(el);
        const overflowY = style.overflowY;
        if (overflowY !== 'auto' && overflowY !== 'scroll' && overflowY !== 'overlay') return false;
        return el.scrollHeight > el.clientHeight * MIN_SCROLL_RATIO && el.scrollHeight - el.clientHeight > 120;
    }

    function ensureElements() {
        if (wrapperEl && document.body.contains(wrapperEl)) return;

        wrapperEl = document.createElement('div');
        wrapperEl.id = 'uas-fast-scroll-rail';
        wrapperEl.className = 'fixed z-[9940] pointer-events-none opacity-0 transition-opacity duration-200 print:hidden select-none';
        wrapperEl.setAttribute('aria-hidden', 'true');
        wrapperEl.style.width = '40px';
        wrapperEl.style.display = 'none';

        thumbEl = document.createElement('button');
        thumbEl.type = 'button';
        thumbEl.tabIndex = -1;
        thumbEl.title = 'اسحب للتمرير السريع';
        thumbEl.className = 'pointer-events-auto absolute left-1.5 w-8 h-11 rounded-full bg-white/95 hover:bg-primary border border-slate-300/90 hover:border-primary text-primary hover:text-white shadow-lg backdrop-blur-xs flex items-center justify-center cursor-grab active:cursor-grabbing transition-colors duration-150';
        thumbEl.style.touchAction = 'none';
        thumbEl.innerHTML = '<i class="fa-solid fa-up-down text-xs pointer-events-none"></i>';

        bubbleEl = document.createElement('div');
        bubbleEl.className = 'hidden pointer-events-none absolute left-11 px-2 py-0.5 rounded-md bg-slate-900/90 text-white text-2xs font-mono font-bold shadow-md whitespace-nowrap';

        wrapperEl.appendChild(bubbleEl);
        wrapperEl.appendChild(thumbEl);
        document.body.appendChild(wrapperEl);

        thumbEl.addEventListener('pointerenter', () => {
            isHovered = true;
            cancelHide();
        });
        thumbEl.addEventListener('pointerleave', () => {
            isHovered = false;
            if (!isDragging) scheduleHide();
        });

        thumbEl.addEventListener('pointerdown', (e) => {
            if (!activeTarget) return;
            e.preventDefault();
            e.stopPropagation();
            isDragging = true;
            cancelHide();
            thumbEl.setPointerCapture?.(e.pointerId);
            thumbEl.classList.add('bg-primary', 'text-white', 'border-primary', 'scale-105');
            bubbleEl.classList.remove('hidden');

            const bounds = getTrackBounds(activeTarget);
            const maxScroll = Math.max(1, activeTarget.scrollHeight - activeTarget.clientHeight);
            dragStartY = e.clientY;
            dragStartRatio = activeTarget.scrollTop / maxScroll;
            positionThumb(activeTarget);
            void bounds;
        });

        thumbEl.addEventListener('pointermove', (e) => {
            if (!isDragging || !activeTarget) return;
            e.preventDefault();
            const bounds = getTrackBounds(activeTarget);
            const usableHeight = Math.max(1, bounds.height - THUMB_HEIGHT);
            const deltaY = e.clientY - dragStartY;
            const nextRatio = Math.min(1, Math.max(0, dragStartRatio + deltaY / usableHeight));
            const maxScroll = Math.max(0, activeTarget.scrollHeight - activeTarget.clientHeight);
            activeTarget.scrollTop = nextRatio * maxScroll;
            positionThumb(activeTarget);
        });

        const endDrag = (e) => {
            if (!isDragging) return;
            isDragging = false;
            try {
                thumbEl.releasePointerCapture?.(e.pointerId);
            } catch (_) {
                // Ignore release errors
            }
            thumbEl.classList.remove('bg-primary', 'text-white', 'border-primary', 'scale-105');
            bubbleEl.classList.add('hidden');
            scheduleHide();
        };
        thumbEl.addEventListener('pointerup', endDrag);
        thumbEl.addEventListener('pointercancel', endDrag);
    }

    function getTrackBounds(target) {
        const rect = target.getBoundingClientRect();
        const top = Math.max(8, rect.top + EDGE_PAD_Y);
        const bottom = Math.min(window.innerHeight - 8, rect.bottom - EDGE_PAD_Y);
        const height = Math.max(THUMB_HEIGHT + 16, bottom - top);
        const left = Math.max(2, rect.left + 2);
        return { top, height, left };
    }

    function positionThumb(target) {
        if (!wrapperEl || !thumbEl || !target) return;
        const maxScroll = Math.max(1, target.scrollHeight - target.clientHeight);
        const ratio = Math.min(1, Math.max(0, target.scrollTop / maxScroll));
        const bounds = getTrackBounds(target);

        wrapperEl.style.top = `${bounds.top}px`;
        wrapperEl.style.left = `${bounds.left}px`;
        wrapperEl.style.height = `${bounds.height}px`;

        const usableHeight = Math.max(0, bounds.height - THUMB_HEIGHT);
        const thumbTop = ratio * usableHeight;
        thumbEl.style.top = `${thumbTop}px`;

        if (bubbleEl && isDragging) {
            const pct = Math.round(ratio * 100);
            bubbleEl.textContent = `${pct}%`;
            bubbleEl.style.top = `${thumbTop + THUMB_HEIGHT / 2 - 11}px`;
        }
    }

    function showFor(target) {
        ensureElements();
        activeTarget = target;
        wrapperEl.style.display = 'block';
        positionThumb(target);
        requestAnimationFrame(() => {
            if (wrapperEl && activeTarget === target) {
                wrapperEl.classList.remove('opacity-0');
                wrapperEl.classList.add('opacity-100');
            }
        });
        cancelHide();
        if (!isDragging && !isHovered) {
            scheduleHide();
        }
    }

    function hideNow() {
        cancelHide();
        if (!wrapperEl) return;
        wrapperEl.classList.remove('opacity-100');
        wrapperEl.classList.add('opacity-0');
        isDragging = false;
        isHovered = false;
        bubbleEl?.classList.add('hidden');
        setTimeout(() => {
            if (wrapperEl && wrapperEl.classList.contains('opacity-0')) {
                wrapperEl.style.display = 'none';
            }
        }, 220);
    }

    function cancelHide() {
        if (hideTimer) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
    }

    function scheduleHide() {
        cancelHide();
        hideTimer = setTimeout(() => {
            if (!isDragging && !isHovered) {
                hideNow();
            }
        }, HIDE_DELAY_MS);
    }

    function onAnyScroll(e) {
        const target = e.target;
        if (!isScrollableElement(target)) return;

        const now = performance.now();
        const prev = lastScrollMap.get(target) || { top: target.scrollTop, time: now, streak: 0 };
        const delta = Math.abs(target.scrollTop - prev.top);
        const dt = Math.max(1, now - prev.time);
        const velocity = delta / dt; // px per ms
        const streak = dt < 220 ? prev.streak + delta : delta;
        lastScrollMap.set(target, { top: target.scrollTop, time: now, streak });

        const alreadyVisible = wrapperEl && wrapperEl.classList.contains('opacity-100') && activeTarget === target;
        const isFastOrSustained = velocity >= 0.45 || delta >= MIN_FAST_DELTA_PX || streak >= 110;

        if (!alreadyVisible && !isFastOrSustained && !isDragging) {
            return;
        }

        if (rafUpdate) cancelAnimationFrame(rafUpdate);
        rafUpdate = requestAnimationFrame(() => {
            rafUpdate = 0;
            showFor(target);
        });
    }

    document.addEventListener('scroll', onAnyScroll, { capture: true, passive: true });

    window.addEventListener('resize', () => {
        if (activeTarget && wrapperEl && wrapperEl.classList.contains('opacity-100')) {
            if (!document.body.contains(activeTarget) || !isScrollableElement(activeTarget)) {
                hideNow();
            } else {
                positionThumb(activeTarget);
            }
        }
    }, { passive: true });

    document.addEventListener('uas:page-load', () => {
        activeTarget = null;
        lastScrollMap = new WeakMap();
        hideNow();
    });
}
