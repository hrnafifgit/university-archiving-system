{{-- لوحة الهوية الجامعية لصفحات الدخول: تظهر كاملة على الشاشات الكبيرة ومختصرة أعلى الصفحة على الهاتف --}}
<aside class="uas-auth-brand relative flex flex-col justify-between gap-8 px-6 py-6 sm:px-10 sm:py-9 lg:px-14 lg:py-12 select-none">
    <div class="uas-auth-pattern" aria-hidden="true"></div>
    <span class="uas-auth-orb uas-auth-orb--a hidden lg:block" aria-hidden="true"></span>
    <span class="uas-auth-orb uas-auth-orb--b hidden lg:block" aria-hidden="true"></span>

    <div class="relative flex items-center gap-3">
        <div class="flex items-center gap-3">
            <x-university-logo class="uas-auth-logo w-14 h-14 lg:w-16 lg:h-16 p-1.5" imgClass="h-full w-full object-contain" fallbackSize="text-2xl text-primary" />
            <div class="leading-tight">
                <div class="text-base lg:text-lg font-black">جامعة إب</div>
                <div class="text-[11px] lg:text-xs font-semibold text-white/60">الجمهورية اليمنية</div>
            </div>
        </div>
    </div>

    <div class="relative hidden lg:block max-w-lg">
        <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] font-bold text-[#f0d79a]">
            <span class="w-1.5 h-1.5 rounded-full bg-[#dfb662] shadow-[0_0_10px_#dfb662]"></span>
            المنصة الرقمية لشؤون الكادر الجامعي
        </span>
        <h1 class="mt-5 text-[2.15rem] leading-[1.3] font-black text-white">
            نظام الأرشفة وإدارة شؤون
            <span class="bg-gradient-to-l from-[#f3dca4] to-[#dfb662] bg-clip-text text-transparent">أعضاء الهيئة الجامعية</span>
        </h1>
        <p class="mt-4 text-sm leading-[1.9] text-white/70 max-w-md">ملف رقمي واحد لكل عضو، واعتمادات إلكترونية متتبَّعة، ووثائق محفوظة ومشفّرة بدلاً من الجداول والملفات الورقية المتفرقة.</p>

        <ul class="mt-8 grid gap-2.5">
            <li class="uas-auth-feature flex items-center gap-3 rounded-2xl px-3.5 py-3 text-sm font-semibold text-white/90">
                <span class="uas-auth-feature-icon w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0"><i class="fa-solid fa-id-card-clip"></i></span>
                <span>ملف موحّد يجمع البيانات والمؤهلات والقرارات</span>
            </li>
            <li class="uas-auth-feature flex items-center gap-3 rounded-2xl px-3.5 py-3 text-sm font-semibold text-white/90">
                <span class="uas-auth-feature-icon w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0"><i class="fa-solid fa-route"></i></span>
                <span>مسار اعتماد واضح من القسم حتى الإدارة العليا</span>
            </li>
            <li class="uas-auth-feature flex items-center gap-3 rounded-2xl px-3.5 py-3 text-sm font-semibold text-white/90">
                <span class="uas-auth-feature-icon w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0"><i class="fa-solid fa-shield-halved"></i></span>
                <span>تشفير للوثائق وسجل تدقيق لكل تعديل</span>
            </li>
        </ul>
    </div>

    <div class="relative hidden lg:flex items-center justify-between text-[11px] text-white/45 font-semibold">
        <span>&copy; {{ date('Y') }} جامعة إب</span>
        <span class="inline-flex items-center gap-2"><span class="w-6 h-px bg-white/25"></span>نظام إدارة وأرشفة الكادر</span>
    </div>
</aside>
