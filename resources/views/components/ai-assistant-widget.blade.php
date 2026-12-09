<div id="uas-ai-widget-root" dir="rtl" class="print:hidden {{ request()->routeIs('ai_assistant.index') ? 'hidden' : '' }}">
    <a
        id="uas-ai-fab"
        href="{{ route('ai_assistant.index') }}"
        data-no-pjax
        title="فتح واجهة المساعد الذكي"
        aria-label="فتح واجهة المساعد الذكي"
        class="fixed bottom-8 left-3 sm:bottom-5 sm:left-5 z-[9960] w-11 h-11 inline-flex items-center justify-center rounded-full bg-gradient-to-br from-white via-white to-slate-100/90 text-primary shadow-md border border-slate-200 ring-1 ring-primary/15 transition hover:scale-105 hover:border-primary/40 hover:to-primary-surface"
    >
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-primary shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M11.25 3.5a.75.75 0 0 1 1.5 0c0 3.73 2.02 5.75 5.75 5.75a.75.75 0 0 1 0 1.5c-3.73 0-5.75 2.02-5.75 5.75a.75.75 0 0 1-1.5 0c0-3.73-2.02-5.75-5.75-5.75a.75.75 0 0 1 0-1.5c3.73 0 5.75-2.02 5.75-5.75Zm7.25 11.25a.6.6 0 0 1 1.2 0c0 1.49.81 2.3 2.3 2.3a.6.6 0 0 1 0 1.2c-1.49 0-2.3.81-2.3 2.3a.6.6 0 0 1-1.2 0c0-1.49-.81-2.3-2.3-2.3a.6.6 0 0 1 0-1.2c1.49 0 2.3-.81 2.3-2.3Z" />
        </svg>
    </a>
</div>
