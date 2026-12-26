/**
 * Lightweight monochrome horizontal swipe actions (mobile touch & desktop mouse drag).
 * - Swipe RIGHT (dx > 0): view / details / preview action.
 * - Swipe LEFT  (dx < 0): edit / secondary action.
 * - Zero bright colors, zero ghosting/artifact trails, zero drag overhead on vertical scroll.
 * - On URL navigation: clears row/strip immediately and activates the unified nav dim overlay (prevents stacked requests).
 */
if (!window.__uasSwipeActionsInitialized) {
    window.__uasSwipeActionsInitialized = true;

    const LOCK_PX = 8;
    const THRESHOLD_PX = 64;
    const MAX_DRAG_PX = 104;

    let row = null;
    let pointerId = null;
    let isMouse = false;
    let startX = 0;
    let startY = 0;
    let state = 'idle'; // 'idle' | 'pending' | 'swiping'
    let dir = null;
    let armed = false;
    let strip = null;
    let lockedScrollEl = null;
    let lockedScrollPrevOverflowX = '';
    let lockedScrollLeft = 0;
    let suppressClickUntil = 0;
    let listenersActive = false;

    function lockHorizontalScroll(targetRow) {
        unlockHorizontalScroll();
        let p = targetRow?.parentElement;
        while (p && p !== document.body) {
            const st = getComputedStyle(p);
            if (st.overflowX === 'auto' || st.overflowX === 'scroll') {
                lockedScrollEl = p;
                lockedScrollPrevOverflowX = p.style.overflowX || '';
                lockedScrollLeft = p.scrollLeft;
                p.style.overflowX = 'hidden';
                break;
            }
            p = p.parentElement;
        }
    }

    function unlockHorizontalScroll() {
        if (!lockedScrollEl) return;
        const el = lockedScrollEl;
        const prev = lockedScrollPrevOverflowX;
        const left = lockedScrollLeft;
        lockedScrollEl = null;
        lockedScrollPrevOverflowX = '';
        lockedScrollLeft = 0;
        el.style.overflowX = prev;
        if (Math.abs(el.scrollLeft - left) > 0.5) {
            el.scrollLeft = left;
        }
    }

    function getMeta(el, side) {
        const prefix = side === 'right' ? 'data-swipe-right' : 'data-swipe-left';
        const url = el.getAttribute(`${prefix}-url`) || '';
        const action = el.getAttribute(`${prefix}-action`) || '';
        if (!url && !action) return null;
        return {
            url,
            action,
            label: el.getAttribute(`${prefix}-label`) || (side === 'right' ? 'التفاصيل' : 'تعديل'),
            icon: el.getAttribute(`${prefix}-icon`) || (side === 'right' ? 'fa-solid fa-eye' : 'fa-solid fa-pen-to-square'),
            target: el.getAttribute(`${prefix}-target`) || '',
        };
    }

    function bindMove() {
        if (listenersActive) return;
        listenersActive = true;
        document.addEventListener('pointermove', onMove, { passive: false });
        document.addEventListener('pointerup', onUp, { passive: true });
        document.addEventListener('pointercancel', onCancel, { passive: true });
    }

    function unbindMove() {
        if (!listenersActive) return;
        listenersActive = false;
        document.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerup', onUp);
        document.removeEventListener('pointercancel', onCancel);
    }

    function getClippedBounds(targetRow) {
        const rect = targetRow.getBoundingClientRect();
        let top = Math.max(0, rect.top);
        let bottom = Math.min(window.innerHeight, rect.bottom);
        let left = Math.max(0, rect.left);
        let right = Math.min(window.innerWidth, rect.right);

        let p = targetRow.parentElement;
        while (p && p !== document.body) {
            const st = getComputedStyle(p);
            const pr = p.getBoundingClientRect();
            if (st.overflowX === 'auto' || st.overflowX === 'scroll' || st.overflowX === 'hidden' || st.overflowX === 'clip') {
                left = Math.max(left, pr.left);
                right = Math.min(right, pr.right);
            }
            if (st.overflowY === 'auto' || st.overflowY === 'scroll' || st.overflowY === 'hidden' || st.overflowY === 'clip') {
                top = Math.max(top, pr.top);
                bottom = Math.min(bottom, pr.bottom);
            }
            p = p.parentElement;
        }

        return {
            top,
            left,
            width: Math.max(0, right - left),
            height: Math.max(0, bottom - top),
        };
    }

    function removeStrip() {
        if (strip) {
            strip.remove();
            strip = null;
        }
    }

    function createStrip(targetRow) {
        removeStrip();
        const b = getClippedBounds(targetRow);
        if (b.width < 24 || b.height < 16) return;

        const el = document.createElement('div');
        el.className = 'pointer-events-none fixed z-[15] flex items-center px-3.5 text-xs font-bold text-slate-600 bg-slate-100 select-none overflow-hidden';
        el.setAttribute('aria-hidden', 'true');
        el.style.top = `${b.top}px`;
        el.style.left = `${b.left}px`;
        el.style.width = `${b.width}px`;
        el.style.height = `${b.height}px`;
        const radius = getComputedStyle(targetRow).borderRadius;
        if (radius && radius !== '0px') {
            el.style.borderRadius = radius;
        }
        document.body.appendChild(el);
        strip = el;
    }

    function renderStrip(meta, side, isReady) {
        if (!strip || !meta) return;
        strip.style.justifyContent = side === 'right' ? 'flex-start' : 'flex-end';
        strip.style.backgroundColor = isReady ? '#e5e7eb' : '#f3f4f6';
        strip.style.color = isReady ? '#111827' : '#4b5563';
        strip.innerHTML = side === 'right'
            ? `<span class="inline-flex items-center gap-1.5 whitespace-nowrap"><i class="${meta.icon} text-[11px]"></i><span>${meta.label}</span></span>`
            : `<span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span>${meta.label}</span><i class="${meta.icon} text-[11px]"></i></span>`;
    }

    function resetRow(el, animate = false) {
        if (!el) return;
        const clear = () => {
            el.style.transform = '';
            el.style.transition = '';
            el.style.position = '';
            el.style.zIndex = '';
            el.style.backgroundColor = '';
            el.style.clipPath = '';
            el.style.userSelect = '';
            unlockHorizontalScroll();
        };
        if (!animate) {
            removeStrip();
            clear();
            return;
        }
        removeStrip();
        el.style.transition = 'transform 140ms ease-out';
        el.style.transform = 'translate3d(0,0,0)';
        setTimeout(clear, 150);
    }

    function clearAll() {
        unbindMove();
        removeStrip();
        unlockHorizontalScroll();
        if (row) {
            resetRow(row, false);
            row = null;
        }
        document.querySelectorAll('[data-swipe-row]').forEach((el) => {
            if (el.style.transform || el.style.zIndex) {
                resetRow(el, false);
            }
        });
        pointerId = null;
        state = 'idle';
        dir = null;
        armed = false;
    }

    window.uasClearSwipeState = clearAll;

    function runAction(targetRow, meta) {
        switch (meta.action) {
            case 'decision-preview':
                window.previewSelectedDecisionRow?.(targetRow);
                return false;
            case 'archive-preview':
                window.previewSelectedArchiveRow?.(targetRow);
                return false;
            case 'archive-edit':
                window.selectArchiveRow?.(targetRow);
                window.openArchiveEditMetaModal?.(targetRow);
                return false;
            case 'user-edit':
                window.openEditUserModal?.(targetRow);
                return false;
            case 'cr-review':
                window.openApprovalModal?.(targetRow.querySelector('[data-process-url]') || targetRow);
                return false;
            case 'audit-details':
                window.openPayloadModalFromBtn?.(targetRow.querySelector('[data-audit-payload]') || targetRow);
                return false;
            default:
                if (!meta.url) return false;
                if (meta.target === '_blank') {
                    window.open(meta.url, '_blank', 'noopener');
                    return false;
                }
                // Clear swipe visuals immediately and show unified navigation dim overlay to block duplicate requests
                clearAll();
                window.uasShowNavOverlay?.();
                if (typeof window.pjaxNavigate === 'function') {
                    window.pjaxNavigate(meta.url, true);
                } else {
                    window.location.assign(meta.url);
                }
                return true;
        }
    }

    function onDown(e) {
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        const target = e.target instanceof Element ? e.target : null;
        if (!target || target.closest('button, input, select, textarea, summary, [data-no-swipe]')) return;
        const targetRow = target.closest('[data-swipe-row]');
        if (!targetRow || (!getMeta(targetRow, 'right') && !getMeta(targetRow, 'left'))) return;

        clearAll();
        row = targetRow;
        pointerId = e.pointerId;
        isMouse = e.pointerType === 'mouse';
        startX = e.clientX;
        startY = e.clientY;
        dir = null;
        armed = false;
        state = 'pending';
        bindMove();
    }

    function onMove(e) {
        if (!row || e.pointerId !== pointerId) return;
        const dxRaw = e.clientX - startX;
        const dyRaw = e.clientY - startY;
        const absX = Math.abs(dxRaw);
        const absY = Math.abs(dyRaw);

        if (state === 'pending') {
            if (absX < LOCK_PX && absY < LOCK_PX) return;
            if (absY > (isMouse ? absX * 1.4 : absX * 0.85)) {
                row = null;
                pointerId = null;
                state = 'idle';
                unbindMove();
                return;
            }
            state = 'swiping';
            window.getSelection?.()?.removeAllRanges?.();
            lockHorizontalScroll(row);
            row.style.position = 'relative';
            row.style.zIndex = '18';
            row.style.transition = 'none';
            row.style.backgroundColor = '#ffffff';
            row.style.userSelect = 'none';
            createStrip(row);
        }

        if (e.cancelable) e.preventDefault();
        const side = dxRaw > 0 ? 'right' : 'left';
        const meta = getMeta(row, side);
        dir = side;

        const sign = dxRaw < 0 ? -1 : 1;
        const dx = Math.round(meta
            ? (absX <= THRESHOLD_PX ? dxRaw : sign * Math.min(MAX_DRAG_PX, THRESHOLD_PX + (absX - THRESHOLD_PX) * 0.35))
            : dxRaw * 0.12);

        row.style.transform = `translate3d(${dx}px,0,0)`;
        if (meta && strip) {
            armed = absX >= THRESHOLD_PX;
            renderStrip(meta, side, armed);
        } else if (strip) {
            strip.innerHTML = '';
        }
    }

    function onUp(e) {
        if (!row || e.pointerId !== pointerId) return;
        const targetRow = row;
        const wasSwiping = state === 'swiping';
        const side = dir;
        const shouldRun = armed;
        const meta = side ? getMeta(targetRow, side) : null;

        row = null;
        pointerId = null;
        state = 'idle';
        dir = null;
        armed = false;
        unbindMove();

        if (!wasSwiping) return;
        suppressClickUntil = Date.now() + 360;

        if (shouldRun && meta) {
            const navigating = runAction(targetRow, meta);
            if (navigating) {
                return;
            }
        }
        resetRow(targetRow, true);
    }

    function onCancel(e) {
        if (!row || e.pointerId !== pointerId) return;
        clearAll();
    }

    document.addEventListener('pointerdown', onDown, { passive: true });
    document.addEventListener('dragstart', (e) => {
        if (e.target instanceof Element && e.target.closest('[data-swipe-row]')) e.preventDefault();
    });
    document.addEventListener('click', (e) => {
        if (Date.now() < suppressClickUntil) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);
    document.addEventListener('dblclick', (e) => {
        if (Date.now() < suppressClickUntil) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);
    window.addEventListener('resize', clearAll, { passive: true });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearAll();
    });
    document.addEventListener('uas:page-load', clearAll);
}
