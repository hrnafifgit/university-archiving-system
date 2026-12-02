<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>تسجيل الدخول — جامعة إب</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { font-size: 15px; }
        body { font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-3">

    <div class="w-full max-w-[380px] sm:max-w-[420px] bg-white border border-slate-200 border-t-2 border-t-gold rounded-lg shadow-sm overflow-hidden">

        {{-- ترويسة رسمية خفيفة --}}
        <div class="pt-5 pb-4 px-5 text-center bg-white border-b border-slate-100 select-none">
            <x-university-logo class="h-14 w-auto max-w-[200px] mx-auto mb-2" imgClass="h-full w-auto object-contain" fallbackSize="text-2xl text-primary" />
            <h1 class="text-base font-black text-primary">جامعة إب</h1>
            <p class="text-xs font-semibold text-slate-500 mt-0.5">نظام إدارة وأرشفة الكادر</p>
        </div>

        <x-flash-messages top="top-4" />

        <form id="login-form" method="POST" action="{{ route('login.post') }}" class="p-5 sm:p-6 space-y-3.5">
            @csrf

            <div>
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
                           @class(['w-full bg-white border border-slate-300 rounded-lg pr-9 pl-3 py-2 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                    <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
                @error('username')<p class="text-[11px] text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="password" class="block text-xs font-bold text-slate-700 mb-1.5">كلمة المرور</label>
                <div class="relative">
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           maxlength="128"
                           autocomplete="current-password"
                           placeholder="أدخل كلمة المرور"
                           @class(['w-full bg-white border border-slate-300 rounded-lg pr-9 pl-9 py-2 text-sm font-mono font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                    <i class="fa-solid fa-lock absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <button type="button"
                            onclick="togglePasswordVisibility()"
                            class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs cursor-pointer p-1"
                            title="إظهار / إخفاء كلمة المرور"
                            aria-label="إظهار / إخفاء كلمة المرور">
                        <i id="toggle-icon" class="fa-regular fa-eye"></i>
                    </button>
                </div>
                @error('password')<p class="text-[11px] text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <button type="submit"
                    id="login-submit-btn"
                    class="w-full bg-primary hover:bg-primary-dark text-white font-bold py-2.5 px-4 rounded-lg text-sm transition flex items-center justify-center gap-2 cursor-pointer">
                <i class="fa-solid fa-arrow-right-to-bracket text-gold text-xs"></i>
                <span>تسجيل الدخول</span>
            </button>

            <div class="pt-3 text-center border-t border-slate-100 flex items-center justify-center">
                <a href="{{ route('register') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-user-plus text-gold text-xs"></i>
                    <span>إنشاء حساب جديد</span>
                </a>
            </div>
        </form>

        @if(!app()->isProduction() && !empty($quickLoginOptions))
            <div class="px-5 pb-5 pt-3 bg-amber-50/70 border-t border-amber-200">
                <form method="POST" action="{{ route('login.quick_role') }}" class="space-y-2">
                    @csrf
                    <div class="flex items-center justify-between text-[11px] font-extrabold text-amber-900">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-bolt text-amber-600"></i>
                            دخول سريع للتجربة (مؤقت)
                        </span>
                        <span class="text-[10px] font-mono bg-amber-100 px-1.5 py-0.5 rounded border border-amber-300">DEV</span>
                    </div>
                    <select name="target" required class="w-full bg-white border border-amber-300 rounded px-2.5 py-1.5 text-[11px] font-bold text-slate-800 focus:outline-none focus:border-primary">
                        @foreach($quickLoginOptions as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="w-full bg-amber-700 hover:bg-amber-800 text-white font-bold py-1.5 px-3 rounded text-xs transition flex items-center justify-center gap-1.5 shadow-xs cursor-pointer">
                        <i class="fa-solid fa-user-shield text-amber-200 text-xs"></i>
                        <span>دخول سريع بالدور المختار</span>
                    </button>
                </form>
            </div>
        @endif
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const icon = document.getElementById('toggle-icon');
            if (!input || !icon) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.classList.toggle('fa-eye', !isHidden);
            icon.classList.toggle('fa-eye-slash', isHidden);
        }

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
