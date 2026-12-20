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
<body class="uas-auth min-h-screen">

    <div class="min-h-[100dvh] grid grid-rows-[auto_1fr] lg:grid-rows-1 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">

        @include('auth.partials._brand')

        <main class="relative flex items-center justify-center px-4 py-8 sm:px-8 lg:px-12">
            <x-flash-messages top="top-3" />

            <div class="w-full max-w-[420px]">
                <div class="mb-7">
                    <span class="uas-auth-step inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-bold">
                        <i class="fa-solid fa-building-columns text-[10px]"></i>
                        نظام الأرشفة الجامعي
                    </span>
                    <h2 class="mt-3 text-[1.75rem] leading-tight font-black text-slate-900">مرحباً بعودتك</h2>
                    <p class="mt-1.5 text-sm text-slate-500">سجّل الدخول للمتابعة إلى مساحة عملك.</p>
                </div>

                <div class="uas-auth-card rounded-3xl overflow-hidden">
                    <form id="login-form" method="POST" action="{{ route('login.post') }}" class="p-5 sm:p-8 space-y-5">
                        @csrf

                        <div class="uas-auth-field">
                            <label for="username" class="block text-xs font-bold text-slate-700 mb-1.5">اسم المستخدم أو الرقم الوظيفي</label>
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
                                       @class(['w-full bg-slate-50/80 border border-slate-200 rounded-2xl pr-11 pl-3 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:bg-white', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                                <i class="uas-auth-field-icon fa-solid fa-user absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                            </div>
                            @error('username')<p class="text-[11px] text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
                        </div>

                        <div class="uas-auth-field">
                            <label for="password" class="block text-xs font-bold text-slate-700 mb-1.5">كلمة المرور</label>
                            <div class="relative">
                                <input type="password"
                                       id="password"
                                       name="password"
                                       required
                                       maxlength="128"
                                       autocomplete="current-password"
                                       placeholder="أدخل كلمة المرور"
                                       @class(['w-full bg-slate-50/80 border border-slate-200 rounded-2xl pr-11 pl-11 text-sm font-mono font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:bg-white', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                                <i class="uas-auth-field-icon fa-solid fa-lock absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                                <x-button type="button"
                                        variant="ghost"
                                        size="none"
                                        onclick="togglePasswordVisibility()"
                                        class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary hover:bg-white text-xs w-8 h-8 rounded-xl"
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
                                size="lg"
                                class="w-full h-12 text-sm"
                                icon="fa-solid fa-arrow-right-to-bracket text-white/90 text-xs">
                            تسجيل الدخول
                        </x-button>

                        <div class="uas-auth-divider h-px"></div>

                        <div class="text-center flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
                            <a href="{{ route('register') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-user-plus text-[11px] text-slate-400"></i>
                                <span>إنشاء حساب جديد</span>
                            </a>
                            <a href="{{ route('erd.diagram') }}"
                               target="_blank"
                               rel="noopener"
                               class="text-xs font-bold text-primary hover:text-primary-dark transition inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-diagram-project text-[11px]"></i>
                                <span>المخطط الرسمي للنظام (مؤقت)</span>
                            </a>
                        </div>
                    </form>

                    @if(!app()->isProduction() && !empty($quickLoginOptions))
                        <div class="px-5 sm:px-8 pb-6 pt-4 bg-amber-50/70 border-t border-dashed border-amber-300">
                            <form method="POST" action="{{ route('login.quick_role') }}" class="space-y-2">
                                @csrf
                                <div class="flex items-center justify-between text-compact font-extrabold text-amber-900">
                                    <span class="flex items-center gap-1.5">
                                        <i class="fa-solid fa-bolt text-amber-600"></i>
                                        دخول سريع للتجربة (مؤقت)
                                    </span>
                                    <span class="text-2xs font-mono bg-amber-100 px-1.5 py-0.5 rounded border border-amber-300">DEV</span>
                                </div>
                                <select name="target" required class="w-full bg-white border border-amber-300 rounded-xl px-3 py-2 text-compact font-bold text-slate-800 focus:outline-none focus:border-primary">
                                    @foreach(collect($quickLoginOptions)->groupBy('group') as $groupLabel => $groupOptions)
                                        <optgroup label="{{ $groupLabel }}">
                                            @foreach($groupOptions as $opt)
                                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <x-button type="submit" variant="warning-dark" size="sm" class="w-full" icon="fa-solid fa-user-shield text-amber-200 text-xs">
                                    دخول سريع بالدور المختار
                                </x-button>
                            </form>
                        </div>
                    @endif
                </div>

                <p class="mt-6 text-center text-[11px] text-slate-400 lg:hidden">&copy; {{ date('Y') }} جامعة إب — نظام إدارة وأرشفة الكادر</p>
                <p class="mt-6 hidden lg:flex items-center justify-center gap-1.5 text-[11px] text-slate-400 font-semibold">
                    <i class="fa-solid fa-shield-halved text-gold text-[10px]"></i>
                    بيانات الدخول خاصة بك، فلا تشاركها مع أحد
                </p>
            </div>
        </main>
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
