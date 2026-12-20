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
    <title>مندب · المساعد الذكي</title>
    @vite(['resources/css/app.css', 'resources/css/ai-chat.css', 'resources/js/app.js', 'resources/js/pages/ai-chat.js'])
</head>
<body>
<div id="chatgpt-shell" dir="rtl" class="gpt-shell"
     data-status-url="{{ route('ai_assistant.status', [], false) }}"
     data-tasks-url="{{ route('ai_assistant.tasks.start', [], false) }}"
     data-task-status-base-url="{{ url('/ai-assistant/tasks') }}"
     data-cancel-url="{{ route('ai_assistant.cancel', [], false) }}"
     data-feedback-url="{{ route('ai_assistant.feedback', [], false) }}">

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

        {{-- شريط علوي نظيف --}}
        <header class="flex h-14 shrink-0 items-center justify-between border-b border-[#2a2a2a] px-4 sm:px-6">
            <div class="flex items-center gap-2">
                <button id="ai-sidebar-toggle" type="button" class="gpt-icon-btn" title="القائمة الجانبية">
                    <i class="fa-solid fa-bars text-sm"></i>
                </button>
                <button id="ai-mobile-new-btn" type="button" class="gpt-icon-btn md:hidden" title="محادثة جديدة">
                    <i class="fa-regular fa-pen-to-square text-sm"></i>
                </button>
                <input type="hidden" id="ai-page-model" value="qwen3:1.7b">
                <div class="inline-flex items-center gap-2 rounded-lg px-2.5 py-1 text-sm font-bold text-[#ececec]">
                    <span class="inline-block h-2 w-2 rounded-full bg-emerald-400"></span>
                    <span>مندب</span>
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <button id="ai-header-new-btn" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-[#343434] bg-[#262626] px-2.5 py-1.5 text-xs font-medium text-[#d4d4d4] transition hover:bg-[#323232] hover:text-white cursor-pointer" title="بدء محادثة جديدة">
                    <i class="fa-regular fa-pen-to-square text-xs"></i>
                    <span class="hidden sm:inline">محادثة جديدة</span>
                </button>
            </div>
        </header>

        {{-- منطقة الرسائل المقسمة والمرتبة (بدون شريط تمرير ظاهر + نقاط تنقّل سريعة) --}}
        <div class="relative flex-1 min-h-0 flex flex-col">
            <nav id="ai-question-minimap" class="gpt-question-rail hidden" aria-label="التنقل السريع بين الأسئلة"></nav>
            <div id="ai-chat-scroll" class="flex-1 overflow-y-auto no-scrollbar px-4 py-6 sm:px-6">
            <div id="ai-chat-container" class="mx-auto flex w-full max-w-3xl flex-col gap-6">

                {{-- شاشة البداية: محادثة جديدة --}}
                <div id="ai-empty-state" class="my-auto flex flex-col items-center justify-center py-10 text-center">
                    <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl border border-[#383838] bg-[#282828] text-emerald-400 shadow-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                        </svg>
                    </div>
                    <h1 class="mb-2 text-2xl sm:text-3xl font-bold text-[#ececec]">مرحباً بك في مندب</h1>
                    <p class="mb-7 max-w-lg text-xs leading-relaxed text-[#9b9b9b]">مساعدك الذكي لإحصاءات الكادر، فحص الجودة، التشريعات، قراءة الوثائق، والبحث المعرفي العام.</p>

                    <div class="grid w-full max-w-2xl grid-cols-1 gap-3 sm:grid-cols-2">
                        <button type="button" class="gpt-prompt-card" data-q="اعرض توزيع الموظفين حسب الكليات والوحدات التنظيمية مع رسم بياني">
                            <div class="text-body-sm font-semibold text-[#ececec]">إحصائيات وتوزيع الكادر</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">عرض التوزيع والرسوم البيانية ومؤشرات الكليات</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="شغّل رادار المخاطر المؤسسية وأعرض النشرة الرقابية الاستباقية">
                            <div class="text-body-sm font-semibold text-[#ececec]">رادار المخاطر والنشرة الاستباقية</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">مؤشر المخاطر، العقود المنتهية، والفجوات الحرجة</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="افحص جودة البيانات واذكر التضاربات والأخطاء الحرجة">
                            <div class="text-body-sm font-semibold text-[#ececec]">فحص جودة البيانات والتضاربات</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">اكتشاف تعارض الرتب والمؤهلات والبيانات الناقصة</div>
                        </button>
                        <button type="button" class="gpt-prompt-card" data-q="ما ضوابط الترقية والإجازات في القوانين المفهرسة؟">
                            <div class="text-body-sm font-semibold text-[#ececec]">التشريعات والبحث الخارجي</div>
                            <div class="mt-1 text-xs text-[#9b9b9b]">الاستشهاد بالمواد القانونية أو البحث المعرفي العام</div>
                        </button>
                    </div>
                </div>

            </div>
        </div>
        </div>

        {{-- صندوق الإدخال السفلي --}}
        <div class="shrink-0 px-4 pb-5 pt-2 sm:px-6">
            <div class="mx-auto w-full max-w-3xl">
                <div id="ai-image-preview" class="hidden mb-2 flex items-center justify-between rounded-xl border border-[#383838] bg-[#2a2a2a] px-3 py-1.5 text-xs text-[#ececec]">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <img id="ai-image-thumb" src="" alt="" class="h-8 w-8 rounded-lg object-cover border border-[#3f3f3f]">
                        <div class="min-w-0">
                            <div id="ai-image-name" class="truncate text-[#d4d4d4]"></div>
                            <div class="text-2xs text-[#9b9b9b]">مرفق للتحليل ومطابقة الوثائق عبر قارئ الوثائق (قراءة فقط)</div>
                        </div>
                    </div>
                    <button id="ai-image-clear" type="button" class="text-[#9b9b9b] hover:text-white cursor-pointer px-1" title="إزالة المرفق">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <form id="ai-page-form" class="gpt-composer">
                    <input id="ai-image-input" type="file" accept="image/png,image/jpeg,image/webp,application/pdf" class="hidden">
                    <button id="ai-image-btn" type="button" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[#b4b4b4] transition hover:bg-[#3a3a3a] hover:text-white cursor-pointer" title="إرفاق وثيقة (صورة أو PDF) لاستخراج ومطابقة البيانات">
                        <i class="fa-solid fa-paperclip text-sm"></i>
                    </button>
                    <textarea
                        id="ai-page-input"
                        rows="1"
                        placeholder="اسأل مندب أو أرفق وثيقة..."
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

<template id="gpt-thinking-template"><div class="gpt-thinking-card"></div></template>
</body>
</html>
