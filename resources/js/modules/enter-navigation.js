/**
 * التنقل السلس بين حقول النماذج باستخدام مفتاح Enter (مع احترام عناصر البحث والقوائم والنصوص متعددة الأسطر).
 *
 * @param {HTMLFormElement|null} form
 * @param {{ ignoreSelector?: string }} [options]
 */
export function initEnterKeyNavigation(form, options = {}) {
    if (!form || form.dataset.enterNavBound === '1') return;
    form.dataset.enterNavBound = '1';

    const ignoreSelector = options.ignoreSelector || '';

    const isFocusableField = (el) => {
        if (!el || el.disabled || el.readOnly) return false;
        if (el.tabIndex < 0) return false;
        if (el.type === 'hidden' || el.type === 'file' || el.type === 'submit' || el.type === 'button' || el.type === 'reset') {
            return false;
        }
        if (el.getClientRects().length === 0) return false;
        return true;
    };

    const getNavigableFields = () => {
        const selector = 'input, select, textarea';
        return Array.from(form.querySelectorAll(selector)).filter(isFocusableField);
    };

    form.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
        if (e.isComposing) return;

        // احترام أي معالج سابق ألغى الحدث (مثل البحث عن الموظف أو اختيار من قائمة الاقتراحات)
        if (e.defaultPrevented) return;

        const target = e.target;
        if (!(target instanceof HTMLElement)) return;

        const tag = target.tagName.toLowerCase();
        // السماح بإدخال سطر جديد داخل textarea وبالضغط على الأزرار والروابط
        if (tag === 'textarea' || tag === 'button' || tag === 'a') return;
        if (target.closest('[data-enter-ignore]')) return;
        if (ignoreSelector && target.closest(ignoreSelector)) return;
        if (!target.matches('input, select')) return;
        if (['file', 'submit', 'button', 'reset', 'hidden'].includes(target.type)) return;

        const fields = getNavigableFields();
        const currentIndex = fields.indexOf(target);
        if (currentIndex === -1) return;

        e.preventDefault();

        const nextField = fields[currentIndex + 1];
        if (nextField) {
            nextField.focus();
            nextField.scrollIntoView?.({ behavior: 'smooth', block: 'nearest' });
            if (
                nextField.tagName.toLowerCase() === 'input' &&
                ['text', 'number', 'email', 'tel', 'search'].includes(nextField.type) &&
                typeof nextField.select === 'function'
            ) {
                try {
                    nextField.select();
                } catch (_) {}
            }
            return;
        }

        // عند الوصول لآخر حقل في الشاشة، الانتقال إلى زر التالي/الحفظ
        const nextBtn = form.querySelector('button[type="submit"]:not([disabled]):not(.hidden)');
        if (nextBtn && nextBtn.getClientRects().length > 0) {
            nextBtn.focus();
        }
    });
}
