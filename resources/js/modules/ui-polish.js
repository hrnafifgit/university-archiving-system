/**
 * لمسات الواجهة الموحدة: ساعة وتاريخ التذييل، التلميحات المنسقة للأيقونات،
 * تموّج الضغط على الأزرار، والعدّ التصاعدي لأرقام المؤشرات.
 * كل ميزة مستقلة وآمنة: لا تغيّر معرفات أو أسماء حقول، وتحترم «تقليل الحركة».
 */

const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ------------------------------------------------------------------
 * 1) الساعة والتاريخ (ميلادي + هجري) في تذييل النظام
 * ------------------------------------------------------------------ */
const clockFormatters = (() => {
    const make = (locale, options) => {
        try {
            return new Intl.DateTimeFormat(locale, options);
        } catch {
            return null;
        }
    };
    return {
        time: make('ar-YE-u-nu-latn', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }),
        date: make('ar-YE-u-nu-latn', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
        hijri: make('ar-SA-u-ca-islamic-umalqura-nu-latn', { day: 'numeric', month: 'long', year: 'numeric' }),
    };
})();

function renderFooterClock() {
    const root = document.getElementById('uas-footer-clock');
    if (!root) return;
    const now = new Date();
    const timeEl = root.querySelector('[data-clock-time]');
    const dateEl = root.querySelector('[data-clock-date]');
    const hijriEl = root.querySelector('[data-clock-hijri]');
    if (timeEl && clockFormatters.time) timeEl.textContent = clockFormatters.time.format(now);
    if (dateEl && clockFormatters.date) dateEl.textContent = clockFormatters.date.format(now);
    if (hijriEl && clockFormatters.hijri) hijriEl.textContent = clockFormatters.hijri.format(now);
    root.setAttribute('datetime', now.toISOString());
}

function startFooterClock() {
    if (window.__uasClockTimer) return;
    renderFooterClock();
    const tick = () => {
        renderFooterClock();
        window.__uasClockTimer = window.setTimeout(tick, 1000 - (Date.now() % 1000) + 5);
    };
    window.__uasClockTimer = window.setTimeout(tick, 1000 - (Date.now() % 1000) + 5);
}

/* ------------------------------------------------------------------
 * 2) تلميحات منسقة بدل تلميح المتصفح الافتراضي (للأيقونات والأزرار)
 *    تقرأ title مؤقتاً وتعيده فور المغادرة، فلا تتأثر الشيفرة التي تقرأه.
 * ------------------------------------------------------------------ */
let tipEl = null;
let tipTarget = null;
let tipTimer = null;

function ensureTipEl() {
    if (tipEl && document.body.contains(tipEl)) return tipEl;
    tipEl = document.createElement('div');
    tipEl.className = 'uas-tip';
    tipEl.setAttribute('role', 'tooltip');
    tipEl.id = 'uas-tip';
    document.body.appendChild(tipEl);
    return tipEl;
}

function restoreTitle(el) {
    if (!el) return;
    const saved = el.getAttribute('data-uas-tip');
    if (saved !== null) {
        if (!el.getAttribute('title')) el.setAttribute('title', saved);
        el.removeAttribute('data-uas-tip');
    }
    if (el.getAttribute('aria-describedby') === 'uas-tip') el.removeAttribute('aria-describedby');
}

function hideTip() {
    window.clearTimeout(tipTimer);
    if (tipEl) tipEl.classList.remove('is-visible');
    restoreTitle(tipTarget);
    tipTarget = null;
}

function positionTip(el) {
    const tip = ensureTipEl();
    const rect = el.getBoundingClientRect();
    const tipRect = tip.getBoundingClientRect();
    const gap = 8;
    let top = rect.top - tipRect.height - gap;
    let placement = 'top';
    if (top < 6) {
        top = rect.bottom + gap;
        placement = 'bottom';
    }
    let left = rect.left + rect.width / 2 - tipRect.width / 2;
    left = Math.max(6, Math.min(left, window.innerWidth - tipRect.width - 6));
    tip.style.top = `${Math.round(top)}px`;
    tip.style.left = `${Math.round(left)}px`;
    tip.dataset.placement = placement;
}

function showTipFor(el) {
    const text = (el.getAttribute('data-uas-tip') || el.getAttribute('title') || '').trim();
    if (!text) return;
    if (el.hasAttribute('title')) {
        el.setAttribute('data-uas-tip', el.getAttribute('title'));
        el.removeAttribute('title');
    }
    const tip = ensureTipEl();
    tip.textContent = text;
    tip.classList.remove('is-visible');
    positionTip(el);
    el.setAttribute('aria-describedby', 'uas-tip');
    requestAnimationFrame(() => tip.classList.add('is-visible'));
}

function tipCandidate(target) {
    if (!(target instanceof Element)) return null;
    const el = target.closest('[title], [data-uas-tip]');
    if (!el || el === document.body) return null;
    if (el.closest('[data-no-tip], select, option, iframe, .uas-tip')) return null;
    if (el.matches('input, textarea')) return null;
    return el;
}

function bindTooltips() {
    if (window.__uasTipsBound) return;
    window.__uasTipsBound = true;

    document.addEventListener('pointerover', (event) => {
        if (event.pointerType === 'touch') return;
        const el = tipCandidate(event.target);
        if (el === tipTarget) return;
        hideTip();
        if (!el) return;
        tipTarget = el;
        tipTimer = window.setTimeout(() => {
            if (tipTarget === el && document.body.contains(el)) showTipFor(el);
        }, 320);
    });

    document.addEventListener('pointerout', (event) => {
        if (!tipTarget) return;
        const next = event.relatedTarget;
        if (next instanceof Node && tipTarget.contains(next)) return;
        hideTip();
    });

    document.addEventListener('focusin', (event) => {
        const el = tipCandidate(event.target);
        if (!el || !el.matches(':focus-visible')) return;
        hideTip();
        tipTarget = el;
        showTipFor(el);
    });
    document.addEventListener('focusout', hideTip);
    ['pointerdown', 'keydown', 'wheel'].forEach((type) => document.addEventListener(type, hideTip, { passive: true }));
    window.addEventListener('scroll', hideTip, { passive: true, capture: true });
    document.addEventListener('uas:page-load', hideTip);
}

/* ------------------------------------------------------------------
 * 3) تموّج خفيف عند الضغط على الأزرار والتبويبات
 * ------------------------------------------------------------------ */
const RIPPLE_SELECTOR = '.uas-btn, .uas-action, .uas-tab, .uas-nav-link, .uas-chip';

function bindRipple() {
    if (window.__uasRippleBound) return;
    window.__uasRippleBound = true;

    document.addEventListener('pointerdown', (event) => {
        if (reduceMotion() || event.button !== 0) return;
        const host = event.target instanceof Element ? event.target.closest(RIPPLE_SELECTOR) : null;
        if (!host || host.matches(':disabled, [aria-disabled="true"]')) return;
        const rect = host.getBoundingClientRect();
        if (getComputedStyle(host).position === 'static') return;

        const layer = document.createElement('span');
        layer.className = 'uas-ripple-layer';
        layer.setAttribute('aria-hidden', 'true');
        const wave = document.createElement('span');
        wave.className = 'uas-ripple';
        const size = Math.max(rect.width, rect.height) * 2.2;
        wave.style.width = wave.style.height = `${size}px`;
        wave.style.left = `${event.clientX - rect.left - size / 2}px`;
        wave.style.top = `${event.clientY - rect.top - size / 2}px`;
        layer.appendChild(wave);
        host.appendChild(layer);
        window.setTimeout(() => layer.remove(), 650);
    });
}

/* ------------------------------------------------------------------
 * 4) عدّ تصاعدي لأرقام المؤشرات عند فتح الصفحة (مرة واحدة لكل عنصر)
 * ------------------------------------------------------------------ */
function animateStatValues(scope = document) {
    if (reduceMotion()) return;
    scope.querySelectorAll('[data-stat-value]:not([data-counted])').forEach((el) => {
        el.setAttribute('data-counted', '1');
        const raw = (el.textContent || '').trim();
        if (!/^[\d,٬.]+$/.test(raw)) return;
        const target = Number(raw.replace(/[,٬]/g, ''));
        if (!Number.isFinite(target) || target <= 0 || target > 10_000_000) return;
        const decimals = raw.includes('.') ? raw.split('.')[1].length : 0;
        const useGrouping = /[,٬]/.test(raw) || target >= 1000;
        const fmt = new Intl.NumberFormat('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals, useGrouping });
        const duration = Math.min(1100, 450 + Math.log10(target + 1) * 160);
        const start = performance.now();
        const step = (now) => {
            if (!el.isConnected) return;
            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = fmt.format(target * eased);
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = raw;
            }
        };
        requestAnimationFrame(step);
    });
}

/* ------------------------------------------------------------------
 * 5) التنبيه الفوري لأخطاء الحقول عند الخروج منها (Inline Blur Validation)
 * ------------------------------------------------------------------ */
function arabicValidityMessage(el) {
    const v = el.validity;
    if (!v || v.valid) return '';
    if (v.valueMissing) return 'هذا الحقل مطلوب.';
    if (v.typeMismatch) {
        if (el.type === 'email') return 'يرجى إدخال بريد إلكتروني صحيح.';
        if (el.type === 'url') return 'يرجى إدخال رابط إلكتروني صحيح.';
        return 'القيمة المدخلة غير صالحة.';
    }
    if (v.tooShort) return `يجب ألا يقل عن ${el.minLength} أحرف.`;
    if (v.tooLong) return `يجب ألا يتجاوز ${el.maxLength} حرفاً.`;
    if (v.rangeUnderflow) return `القيمة يجب أن تكون ${el.min} أو أكثر.`;
    if (v.rangeOverflow) return `القيمة يجب أن تكون ${el.max} أو أقل.`;
    if (v.patternMismatch) return el.getAttribute('data-pattern-message') || 'الصيغة المدخلة غير مطابقة للمطلوب.';
    return 'يرجى التحقق من صحة القيمة المدخلة.';
}

function isInlineValidatableField(el) {
    if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) return false;
    if (el.disabled || el.readOnly || el.hasAttribute('data-no-inline-validate')) return false;
    if (el instanceof HTMLInputElement && ['hidden', 'search', 'file', 'checkbox', 'radio', 'submit', 'button', 'reset'].includes(el.type)) {
        return false;
    }
    const form = el.form;
    if (!form || form.id === 'login-form' || form.hasAttribute('data-no-inline-validate')) return false;
    if ((form.getAttribute('action') || '').includes('/logout')) return false;
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    return method !== 'GET' || form.hasAttribute('data-validate-inline');
}

function getInlineErrorAnchor(el) {
    const rel = el.closest('.relative');
    if (rel && rel.parentElement && rel.querySelectorAll('input, select, textarea').length === 1) {
        return rel;
    }
    return el;
}

function setFieldInlineError(el, message) {
    const anchor = getInlineErrorAnchor(el);
    const parent = anchor.parentElement;
    if (!parent) return;

    let errEl = anchor.nextElementSibling;
    if (!(errEl && errEl.hasAttribute('data-uas-inline-error'))) {
        errEl = null;
    }

    if (!message) {
        el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
        if (el.getAttribute('data-uas-invalid') === '1') {
            el.removeAttribute('aria-invalid');
            el.removeAttribute('data-uas-invalid');
        }
        if (errEl) errEl.remove();
        return;
    }

    el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('data-uas-invalid', '1');

    if (!errEl) {
        errEl = document.createElement('p');
        errEl.className = 'text-[11px] text-rose-600 mt-1 font-bold';
        errEl.setAttribute('data-uas-inline-error', '1');
        anchor.insertAdjacentElement('afterend', errEl);
    }
    errEl.textContent = message;
}

function bindInlineValidation() {
    if (window.__uasInlineValBound) return;
    window.__uasInlineValBound = true;

    document.addEventListener('focusout', (event) => {
        const el = event.target;
        if (!isInlineValidatableField(el)) return;
        const msg = el.checkValidity() ? '' : arabicValidityMessage(el);
        setFieldInlineError(el, msg);
    });

    const clearIfValid = (event) => {
        const el = event.target;
        if (!isInlineValidatableField(el)) return;
        if (el.getAttribute('data-uas-invalid') === '1' && el.checkValidity()) {
            setFieldInlineError(el, '');
        }
    };
    document.addEventListener('input', clearIfValid);
    document.addEventListener('change', clearIfValid);
}

/* ------------------------------------------------------------------
 * التشغيل: مرة عند التحميل الأول، ومع كل تنقل PJAX
 * ------------------------------------------------------------------ */
function initUiPolish() {
    startFooterClock();
    bindTooltips();
    bindRipple();
    bindInlineValidation();
    animateStatValues(document.getElementById('system-main-container') || document);
}

if (!window.__uasUiPolishBound) {
    window.__uasUiPolishBound = true;
    document.addEventListener('uas:page-load', () => {
        animateStatValues(document.getElementById('system-main-container') || document);
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initUiPolish, { once: true });
    } else {
        initUiPolish();
    }
}

export { animateStatValues };
