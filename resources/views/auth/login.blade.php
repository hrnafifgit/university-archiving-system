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

    <div class="min-h-[100dvh] flex flex-col lg:grid lg:grid-rows-1 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">

        @include('auth.partials._brand')

        <main class="relative flex-1 flex items-center justify-center px-4 pt-24 pb-6 sm:px-8 sm:pt-24 sm:pb-8 lg:px-12 lg:py-8 xl:px-16">
            <x-flash-messages top="top-20 lg:top-3" />

            <div class="w-full max-w-[390px] xl:max-w-[420px] 2xl:max-w-[460px]">
                <div class="uas-auth-card rounded-2xl overflow-hidden">
                    {{-- ترويسة موحّدة داخل الصندوق: الشعار + العنوان --}}
                    <div class="pt-5 pb-4 px-5 sm:pt-6 sm:px-6 2xl:pt-8 2xl:pb-5 text-center border-b border-slate-100 select-none">
                        <x-university-logo
                            class="h-12 sm:h-14 2xl:h-16 w-auto max-w-[180px] mx-auto mb-2.5"
                            imgClass="h-full w-auto object-contain"
                            fallbackSize="text-2xl text-primary" />
                        <h1 class="text-lg sm:text-xl 2xl:text-2xl font-black text-slate-900">تسجيل الدخول</h1>
                    </div>

                    <form id="login-form" method="POST" action="{{ route('login.post') }}" class="p-5 sm:p-6 2xl:p-7 space-y-3.5 sm:space-y-4">
                        @csrf

                        <div class="uas-auth-field">
                            <label for="username" class="block text-xs font-bold text-slate-700 mb-1.5">اسم المستخدم   </label>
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
                                       placeholder="أدخل اسم المستخدم "
                                       @class(['w-full bg-slate-50/80 border border-slate-200 rounded-lg pr-10 pl-3 text-base sm:text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 focus:bg-white transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                                <i class="uas-auth-field-icon fa-solid fa-user absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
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
                                       @class(['w-full bg-slate-50/80 border border-slate-200 rounded-lg pr-10 pl-10 text-base sm:text-sm font-mono font-medium text-slate-800 placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 focus:bg-white transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                                <i class="uas-auth-field-icon fa-solid fa-lock absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                                <x-button type="button"
                                        variant="ghost"
                                        size="none"
                                        onclick="togglePasswordVisibility()"
                                        class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary text-xs w-8 h-8 rounded-lg"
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
                                class="w-full h-11 2xl:h-12 text-sm 2xl:text-base"
                                icon="fa-solid fa-arrow-right-to-bracket text-white/90 text-xs">
                            تسجيل الدخول
                        </x-button>

                        <div class="pt-3 text-center border-t border-slate-100">
                            <a href="{{ route('register') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1">
                                <span>إنشاء حساب جديد</span>
                            </a>
                        </div>
                    </form>
                </div>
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
