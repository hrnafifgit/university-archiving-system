<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full touch-manipulation">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>تسجيل الدخول — جامعة إب</title>
    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50/80 min-h-screen flex items-center justify-center p-2.5 sm:p-4">

    <div class="w-full max-w-[340px] sm:max-w-[370px] bg-white border border-slate-200/80 rounded-xl shadow-sm overflow-hidden">

        {{-- ترويسة نظيفة --}}
        <div class="pt-4 pb-3 px-4 text-center bg-white border-b border-slate-100 select-none">
            <x-university-logo class="h-11 w-auto max-w-[170px] mx-auto mb-1.5" imgClass="h-full w-auto object-contain" fallbackSize="text-xl text-primary" />
            <p class="text-xs font-bold text-primary">نظام الأرشفة الجامعي</p>
        </div>

        <x-flash-messages top="top-3" />

        <form id="login-form" method="POST" action="{{ route('login.post') }}" class="p-4 sm:p-5 space-y-3">
            @csrf

            <div>
                <label for="username" class="block text-[11px] font-bold text-slate-700 mb-1">اسم المستخدم أو الرقم الوظيفي</label>
                <div class="relative">
                    <input type="text"
                           id="username"
                           name="username"
                           value="{{ old('username') }}"
                           required
                           autofocus
                           maxlength="120"
                           autocomplete="username"
                           spellcheck="false"
                           placeholder="أدخل اسم المستخدم أو الرقم الوظيفي"
                           @class(['w-full bg-white border border-slate-200 rounded-lg pr-8 pl-3 py-1.5 text-xs sm:text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                    <i class="fa-solid fa-user absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>
                @error('username')<p class="text-[11px] text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="password" class="block text-[11px] font-bold text-slate-700 mb-1">كلمة المرور</label>
                <div class="relative">
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           maxlength="128"
                           autocomplete="current-password"
                           placeholder="أدخل كلمة المرور"
                           @class(['w-full bg-white border border-slate-200 rounded-lg pr-8 pl-8 py-1.5 text-xs sm:text-sm font-mono font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                    <i class="fa-solid fa-lock absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    <x-button type="button"
                            variant="ghost"
                            size="none"
                            onclick="togglePasswordVisibility()"
                            class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs p-1"
                            title="إظهار / إخفاء كلمة المرور"
                            aria-label="إظهار / إخفاء كلمة المرور">
                        <i id="toggle-icon" class="fa-regular fa-eye"></i>
                    </x-button>
                </div>
                @error('password')<p class="text-[11px] text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <x-button type="submit"
                    id="login-submit-btn"
                    variant="primary"
                    size="md"
                    class="w-full py-2 rounded-lg text-xs sm:text-sm"
                    icon="fa-solid fa-arrow-right-to-bracket text-white/90 text-xs">
                تسجيل الدخول
            </x-button>

            <div class="pt-2.5 text-center border-t border-slate-100 flex flex-wrap items-center justify-center gap-2.5">
                <a href="{{ route('register') }}" class="text-[11px] font-bold text-slate-500 hover:text-primary transition inline-flex items-center gap-1">
                    <span>إنشاء حساب جديد</span>
                </a>
                <span class="text-slate-200">|</span>
                <a href="{{ route('erd.diagram') }}"
                   target="_blank"
                   rel="noopener"
                   class="text-[11px] font-bold text-primary hover:underline transition inline-flex items-center gap-1">
                    <span>المخطط الرسمي للنظام (مؤقت)</span>
                </a>
            </div>
        </form>

        @if(!app()->isProduction() && !empty($quickLoginOptions))
            <div class="px-4 pb-3.5 pt-2.5 bg-amber-50/70 border-t border-amber-200">
                <form method="POST" action="{{ route('login.quick_role') }}" class="space-y-1.5">
                    @csrf
                    <div class="flex items-center justify-between text-compact font-extrabold text-amber-900">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-bolt text-amber-600"></i>
                            دخول سريع للتجربة (مؤقت)
                        </span>
                        <span class="text-2xs font-mono bg-amber-100 px-1.5 py-0.5 rounded border border-amber-300">DEV</span>
                    </div>
                    <select name="target" required class="w-full bg-white border border-amber-300 rounded px-2.5 py-1.5 text-compact font-bold text-slate-800 focus:outline-none focus:border-primary">
                        @foreach(collect($quickLoginOptions)->groupBy('group') as $groupLabel => $groupOptions)
                            <optgroup label="{{ $groupLabel }}">
                                @foreach($groupOptions as $opt)
                                    <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <x-button type="submit" variant="warning-dark" size="sm" class="w-full shadow-xs" icon="fa-solid fa-user-shield text-amber-200 text-xs">
                        دخول سريع بالدور المختار
                    </x-button>
                </form>
            </div>
        @endif
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        document.getElementById('login-form')?.addEventListener('submit', function () {
            const pwd = document.getElementById('password');
            if (pwd && pwd.type === 'text') {
                pwd.type = 'password';
            }
            const btn = document.getElementById('login-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'pointer-events-none');
            }
        });
    </script>
</body>
</html>
