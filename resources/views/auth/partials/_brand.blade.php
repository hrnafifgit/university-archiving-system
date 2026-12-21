{{-- لوحة الهوية المختصرة لصفحات الدخول (نفس التقسيم بدون نصوص زائدة) --}}
<aside class="uas-auth-brand relative flex flex-col items-center justify-center gap-3 px-6 py-5 lg:px-10 lg:py-12 text-center select-none">
    <div class="uas-auth-pattern" aria-hidden="true"></div>

    <div class="relative flex flex-row lg:flex-col items-center gap-3.5 lg:gap-4">
        <x-university-logo
            class="uas-auth-logo w-12 h-12 lg:w-20 lg:h-20 p-1.5 lg:p-2 shrink-0"
            imgClass="h-full w-full object-contain"
            fallbackSize="text-xl lg:text-3xl text-primary" />
        <div class="text-right lg:text-center leading-tight">
            <div class="text-base lg:text-2xl font-black text-white">جامعة إب</div>
            <div class="mt-0.5 lg:mt-1.5 text-xs lg:text-sm font-semibold text-white/75">نظام الأرشفة الجامعي</div>
        </div>
    </div>

    <ul class="relative hidden lg:flex flex-col gap-2.5 w-full max-w-xs mt-5 pt-5 border-t border-white/10 text-right text-xs font-semibold text-white/85">
        <li class="flex items-center gap-2.5">
            <span class="uas-auth-feature-icon w-7 h-7 rounded-lg inline-flex items-center justify-center shrink-0">
                <i class="fa-solid fa-folder-open text-[11px] text-gold-light" aria-hidden="true"></i>
            </span>
            <span>ملف رقمي موحّد للكوادر والوثائق</span>
        </li>
        <li class="flex items-center gap-2.5">
            <span class="uas-auth-feature-icon w-7 h-7 rounded-lg inline-flex items-center justify-center shrink-0">
                <i class="fa-solid fa-file-signature text-[11px] text-gold-light" aria-hidden="true"></i>
            </span>
            <span>إدارة القرارات ومسارات الاعتماد</span>
        </li>
        <li class="flex items-center gap-2.5">
            <span class="uas-auth-feature-icon w-7 h-7 rounded-lg inline-flex items-center justify-center shrink-0">
                <i class="fa-solid fa-shield-halved text-[11px] text-gold-light" aria-hidden="true"></i>
            </span>
            <span>تقارير إحصائية وسجل تدقيق</span>
        </li>
    </ul>

    <div class="hidden lg:block absolute bottom-6 inset-x-0 text-center text-[11px] font-medium text-white/45">
        &copy; {{ date('Y') }} جامعة إب
    </div>
</aside>
