@php
    $cspNonce = $cspNonce ?? '';
    $previousUrl = url()->previous();
    $aiPath = rtrim(parse_url(route('ai_assistant.index'), PHP_URL_PATH) ?? '/ai-assistant', '/');
    $prevPath = $previousUrl ? rtrim((string) parse_url($previousUrl, PHP_URL_PATH), '/') : '';
    $backUrl = ($previousUrl && $prevPath !== '' && $prevPath !== $aiPath && str_starts_with($previousUrl, url('/')))
        ? $previousUrl
        : route('dashboard');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="csp-nonce" content="{{ $cspNonce }}">
    <title>المساعد الذكي</title>
    @vite(['resources/css/app.css', 'resources/css/ai-chat.css', 'resources/js/app.js', 'resources/js/pages/ai-chat.js'])
</head>
<body>
<div id="chatgpt-shell" dir="rtl" class="gpt-shell"
     data-status-url="{{ route('ai_assistant.status', [], false) }}"
     data-tasks-url="{{ route('ai_assistant.tasks.start', [], false) }}"
     data-task-status-base-url="{{ url('/ai-assistant/tasks') }}"
     data-cancel-url="{{ route('ai_assistant.cancel', [], false) }}">

    <div id="ai-mobile-backdrop" class="gpt-backdrop"></div>

    {{-- الشريط الجانبي --}}
    <aside id="ai-sidebar" class="gpt-sidebar">
        <div class="flex items-center justify-between px-3 pt-3 pb-2 shrink-0">
            <button id="ai-sidebar-close-btn" type="button" class="gpt-icon-btn" title="إخفاء القائمة">
                <i class="fa-solid fa-bars text-sm"></i>
            </button>
            <button id="ai-new-chat-btn" type="button" class="gpt-icon-btn" title="محادثة جديدة">
                <i class="fa-regular fa-pen-to-square text-sm"></i>
            </button>
        </div>

        <div class="px-2.5 pb-1.5 shrink-0">
            <div class="flex items-center gap-2 rounded-lg border border-[#303030] bg-[#212121] px-2.5 py-1.5 text-xs text-[#d4d4d4] focus-within:border-[#4b4b4b]">
                <i class="fa-solid fa-magnifying-glass text-compact text-[#7e7e7e]"></i>
                <input id="ai-sidebar-search" type="search" placeholder="بحث في المحادثات..." class="w-full bg-transparent text-xs text-[#ececec] placeholder-[#7e7e7e] focus:outline-none">
            </div>
        </div>

        <div id="ai-history-list" class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 space-y-1"></div>

        <div class="p-3 border-t border-[#262626] space-y-2 shrink-0">
            <div class="flex items-center gap-2 px-1 text-xs text-[#9b9b9b]">
                <span id="ai-page-status-dot" class="inline-block h-2 w-2 rounded-full bg-[#666]"></span>
                <span id="ai-page-status-text">جاري الفحص...</span>
            </div>
            <a href="{{ $backUrl }}" class="gpt-back-link w-full justify-center">
                <i class="fa-solid fa-arrow-right text-xs"></i>
                <span>العودة للنظام</span>
            </a>
        </div>
    </aside>

    {{-- مساحة المحادثة --}}
    <main class="flex min-w-0 flex-1 flex-col bg-[#212121]">

        {{-- شريط علوي بسيط جداً مثل ChatGPT --}}
        <header class="flex h-14 shrink-0 items-center justify-between px-3 sm:px-4">
            <div class="flex items-center gap-1.5">
                <button id="ai-sidebar-toggle" type="button" class="gpt-icon-btn" title="القائمة الجانبية">
                    <i class="fa-solid fa-bars text-sm"></i>
                </button>
                <button id="ai-mobile-new-btn" type="button" class="gpt-icon-btn md:hidden" title="محادثة جديدة">
                    <i class="fa-regular fa-pen-to-square text-sm"></i>
                </button>
                <div class="relative" id="ai-model-dropdown">
                    <input type="hidden" id="ai-page-model" value="qwen3:1.7b">
                    <button id="ai-model-trigger" type="button" class="gpt-model-btn" aria-haspopup="true" aria-expanded="false">
                        <span id="ai-model-trigger-label">مندب 1</span>
                        <i class="fa-solid fa-chevron-down text-2xs text-[#9b9b9b]"></i>
                    </button>
                    <div id="ai-model-menu" class="gpt-model-menu hidden">
                        <button type="button"
                                class="ai-model-option flex w-full items-center justify-between rounded-lg bg-[#343434] px-3 py-2 text-right text-xs text-white transition hover:bg-[#3a3a3a] cursor-pointer"
                                data-model="qwen3:1.7b"
                                data-label="مندب 1">
                            <div>
                                <div class="font-bold">مندب 1</div>
                                <div class="text-2xs-plus text-[#a3a3a3]">الأسرع للاستفسارات الخفيفة</div>
                            </div>
                            <i class="ai-model-check fa-solid fa-check text-compact text-[#ececec]"></i>
                        </button>
                        <button type="button"
                                disabled
                                aria-disabled="true"
                                data-locked="true"
                                title="هذا النموذج مغلق ومتاح في باقة Pro"
                                class="ai-model-option mt-1 flex w-full items-center justify-between rounded-lg px-3 py-2 text-right text-xs text-[#8e8e8e] opacity-75 cursor-not-allowed select-none"
                                data-model="qwen3.5:9b"
                                data-label="مندب 2">
                            <div>
                                <div class="flex items-center gap-1.5 font-bold text-[#a3a3a3]">
                                    <span>مندب 2</span>
                                    <span class="gpt-pro-badge">PRO</span>
                                </div>
                                <div class="text-2xs-plus text-[#7e7e7e]">الأدق والأقوى في التحليل · مغلق</div>
                            </div>
                            <span class="inline-flex items-center text-[#9b9b9b]" aria-label="مغلق">
                                <i class="fa-solid fa-lock text-compact"></i>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <button id="ai-export-chat-btn" type="button" class="gpt-icon-btn cursor-pointer" title="تنزيل المحادثة كملف PDF" aria-label="تنزيل المحادثة كملف PDF">
                    <i class="fa-solid fa-file-pdf text-xs"></i>
                </button>
            </div>
        </header>

        {{-- الرسائل --}}
        <div id="ai-chat-scroll" class="flex-1 overflow-y-auto no-scrollbar px-4 py-6">
            <div id="ai-chat-container" class="mx-auto flex w-full max-w-3xl flex-col space-y-6">

                {{-- شاشة البداية النظيفة --}}
                <div id="ai-empty-state" class="my-auto flex flex-col items-center justify-center py-12 text-center">
                    <div class="mb-4 flex h-11 w-11 items-center justify-center rounded-full border border-[#383838] bg-[#2a2a2a] text-[#ececec]">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                        </svg>
                    </div>
                    <h1 class="mb-7 text-2xl sm:text-3xl font-bold text-[#ececec]">بماذا يمكنني مساعدتك؟</h1>

                    <div class="grid w-full max-w-2xl grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <button type="button" class="gpt-prompt-card" data-q="اعرض توزيع الموظفين حسب الكليات والوحدات التنظيمية مع رسم بياني">
                            <div class="text-body-sm font-semibold text-[#ececec]">إحصائيات وتوزيع الكادر</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">عرض توزيع الأكاديميين والإداريين والمتعاقدين حسب الوحدات</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="قدّم تشخيصاً تنفيذياً شاملاً ونقداً لمؤشرات الكادر والأرشيف والتقاعد">
                            <div class="text-body-sm font-semibold text-[#ececec]">المؤشرات والتشخيص التنفيذي</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">ملخص مؤشرات الأداء وجاهزية الأرشيف ومخاطر التقاعد</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="افحص جودة البيانات واذكر التضاربات والأخطاء الحرجة">
                            <div class="text-body-sm font-semibold text-[#ececec]">كشف التضاربات وجودة البيانات</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">فحص تعارض الدرجات والرتب والتواريخ والبيانات الناقصة</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="اعرض الخط الزمني للتعيينات عبر السنوات ومن يستحقون الترقية">
                            <div class="text-body-sm font-semibold text-[#ececec]">الخط الزمني للتعيينات والترقيات</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">تحليل موجات التعيين ومتوسط الخدمة ومستحقي الترقية</div>
                        </button>
                    </div>
                </div>

            </div>
        </div>

        {{-- صندوق الإدخال السفلي --}}
        <div class="shrink-0 px-4 pb-5 pt-2">
            <div class="mx-auto w-full max-w-3xl">
                <div id="ai-image-preview" class="hidden mb-2 flex items-center justify-between rounded-xl border border-[#383838] bg-[#2a2a2a] px-3 py-1.5 text-xs text-[#ececec]">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <img id="ai-image-thumb" src="" alt="" class="h-8 w-8 rounded-lg object-cover border border-[#3f3f3f]">
                        <span id="ai-image-name" class="truncate text-[#d4d4d4]"></span>
                    </div>
                    <button id="ai-image-clear" type="button" class="text-[#9b9b9b] hover:text-white cursor-pointer px-1" title="إزالة الصورة">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <form id="ai-page-form" class="gpt-composer">
                    <input id="ai-image-input" type="file" accept="image/png,image/jpeg,image/webp,application/pdf" class="hidden">
                    <button id="ai-image-btn" type="button" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[#b4b4b4] transition hover:bg-[#3a3a3a] hover:text-white cursor-pointer" title="إرفاق صورة أو ملف PDF للتحليل بالـOCR">
                        <i class="fa-solid fa-paperclip text-sm"></i>
                    </button>
                    <textarea
                        id="ai-page-input"
                        rows="1"
                        placeholder="اكتب رسالتك أو أرفق صورة وثيقة..."
                        class="max-h-40 flex-1 resize-none bg-transparent px-2 py-1.5 text-sm text-[#ececec] placeholder-[#8e8e8e] focus:outline-none no-scrollbar"
                    ></textarea>
                    <button id="ai-page-send" type="submit" class="gpt-send-btn" title="إرسال">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5M5 12l7-7 7 7" />
                        </svg>
                    </button>
                    <button id="ai-page-stop" type="button" class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#2f2f2f] transition hover:bg-[#3f3f3f] cursor-pointer" title="إيقاف المعالجة" aria-label="إيقاف المعالجة">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="#e5534b">
                            <rect x="2" y="2" width="12" height="12" rx="2.2" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </main>
</div>

{{-- حاوية الطباعة وتصدير PDF --}}
<div id="ai-print-root" dir="rtl"></div>


<template id="gpt-thinking-template"><div class="gpt-thinking-card"></div></template>
</body>
</html>
