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

                        @php
                            $sessionLockoutUntil = (int) session('login_lockout_until', 0);
                            $cacheLockoutUntil = (int) ($activeLockoutUntil ?? 0);
                            $lockoutUntilTs = max($sessionLockoutUntil, $cacheLockoutUntil);
                            $lockoutRemainingSeconds = max(0, $lockoutUntilTs - now()->timestamp);
                            $isLockoutActive = $lockoutRemainingSeconds > 0;
                            $remainingAttempts = session('login_remaining_attempts');
                            $lockoutInitMm = str_pad((string) floor($lockoutRemainingSeconds / 60), 2, '0', STR_PAD_LEFT);
                            $lockoutInitSs = str_pad((string) ($lockoutRemainingSeconds % 60), 2, '0', STR_PAD_LEFT);
                        @endphp

                        @if($isLockoutActive)
                            <div id="login-lockout-box"
                                 data-lockout-until="{{ $lockoutUntilTs }}"
                                 data-remaining-seconds="{{ $lockoutRemainingSeconds }}"
                                 role="alert"
                                 aria-live="polite"
                                 class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-3 text-center space-y-1 shadow-2xs">
                                <div class="text-xs font-black text-rose-800 flex items-center justify-center gap-1.5">
                                    <i class="fa-solid fa-ban text-xs"></i>
                                    <span>تم حظر محاولات تسجيل الدخول مؤقتاً</span>
                                </div>
                                <div class="text-[11px] font-bold text-rose-700">
                                    الوقت المتبقي لإعادة المحاولة:
                                    <span id="login-lockout-timer" class="font-mono font-black text-rose-900 bg-white border border-rose-200 rounded px-1.5 py-0.5 text-xs tabular-nums inline-block min-w-[52px]" dir="ltr">{{ $lockoutInitMm }}:{{ $lockoutInitSs }}</span>
                                </div>
                            </div>
                        @elseif($remainingAttempts !== null && (int) $remainingAttempts > 0)
                            @php
                                $remCount = (int) $remainingAttempts;
                                $remText = match ($remCount) {
                                    1 => 'محاولة واحدة',
                                    2 => 'محاولتان',
                                    default => $remCount . ' محاولات',
                                };
                            @endphp
                            <div class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-center text-[11px] font-bold text-amber-900">
                                المحاولات المتبقية قبل الحظر المؤقت: <span class="font-black">{{ $remText }}</span>
                            </div>
                        @endif

                        <div class="uas-auth-field">
                            <label for="username" class="block text-xs font-bold text-slate-700 mb-1.5">اسم المستخدم   </label>
                            <div class="relative">
                                <input type="text"
                                       id="username"
                                       name="username"
                                       value="{{ old('username') }}"
                                       required
                                       @disabled($isLockoutActive)
                                       @if(! $isLockoutActive) autofocus @endif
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
                                       @disabled($isLockoutActive)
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
                                :disabled="$isLockoutActive"
                                @class(['w-full h-11 2xl:h-12 text-sm 2xl:text-base', 'opacity-50 pointer-events-none' => $isLockoutActive])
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
        (function () {
            const lockoutBox = document.getElementById('login-lockout-box');
            const timerEl = document.getElementById('login-lockout-timer');
            const submitBtn = document.getElementById('login-submit-btn');
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            const loginForm = document.getElementById('login-form');

            let isCurrentlyLocked = Boolean(lockoutBox && timerEl);

            if (lockoutBox && timerEl) {
                const remainingFromServer = Number(lockoutBox.dataset.remainingSeconds || 0);
                const absoluteTargetMs = Number(lockoutBox.dataset.lockoutUntil || 0) * 1000;
                // Prefer server-computed relative seconds so client clock drift never clears the countdown early.
                const targetMs = remainingFromServer > 0
                    ? Date.now() + (remainingFromServer * 1000)
                    : absoluteTargetMs;

                const setLocked = (locked) => {
                    isCurrentlyLocked = locked;
                    if (submitBtn) {
                        submitBtn.disabled = locked;
                        submitBtn.classList.toggle('opacity-50', locked);
                        submitBtn.classList.toggle('pointer-events-none', locked);
                    }
                    if (usernameInput) {
                        usernameInput.disabled = locked;
                        usernameInput.classList.toggle('opacity-60', locked);
                    }
                    if (passwordInput) {
                        passwordInput.disabled = locked;
                        passwordInput.classList.toggle('opacity-60', locked);
                    }
                };

                const fmt = (sec) => {
                    const s = Math.max(0, Math.floor(sec));
                    const mm = String(Math.floor(s / 60)).padStart(2, '0');
                    const ss = String(s % 60).padStart(2, '0');
                    return mm + ':' + ss;
                };

                let timerId = null;
                const tick = () => {
                    const left = Math.max(0, Math.ceil((targetMs - Date.now()) / 1000));
                    timerEl.textContent = fmt(left);
                    if (left <= 0) {
                        if (timerId) clearInterval(timerId);
                        lockoutBox.remove();
                        setLocked(false);
                        usernameInput?.focus();
                        return;
                    }
                    setLocked(true);
                };

                tick();
                timerId = setInterval(tick, 500);
            }

            loginForm?.addEventListener('submit', function (e) {
                if (isCurrentlyLocked) {
                    e.preventDefault();
                    return;
                }
                const pwd = document.getElementById('password');
                if (pwd && pwd.type === 'text') {
                    pwd.type = 'password';
                }
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-70', 'pointer-events-none');
                }
            });
        })();
    </script>
</body>
</html>
