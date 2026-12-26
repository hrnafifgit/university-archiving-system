<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full touch-manipulation">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>إنشاء حساب — جامعة إب</title>
    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="uas-auth min-h-screen">

    <div class="min-h-[100dvh] flex flex-col lg:grid lg:grid-rows-1 lg:grid-cols-[minmax(0,0.68fr)_minmax(0,1.32fr)]">

        @include('auth.partials._brand')

        <main class="relative flex-1 flex items-center justify-center px-4 pt-24 pb-6 sm:px-8 sm:pt-24 lg:px-10 lg:py-6">
            <x-flash-messages top="top-20 lg:top-3" />

            <div class="w-full max-w-lg">
                <h1 class="mb-4 text-xl sm:text-2xl font-black text-slate-900">إنشاء حساب جديد</h1>

                <div class="uas-auth-card rounded-2xl overflow-hidden">
                    <form id="register-form" method="POST" action="{{ route('register.post') }}" class="p-4 sm:p-6 space-y-4">
                        @csrf

                        <div class="rounded-xl border border-primary/20 bg-primary-surface/70 px-3.5 py-2.5 text-[11px] leading-snug text-slate-700 flex items-center gap-2">
                            <i class="fa-solid fa-circle-info text-primary shrink-0"></i>
                            <span>يُنشأ الحساب في حالة «قيد المراجعة» ولا يتفعل الدخول إلا بعد اعتماد إدارة النظام؛ وإن وُجد لك سجل وظيفي مسبق فراجع الإدارة لربطه وتفعيله.</span>
                        </div>

                        @php
                            $inputCls = 'w-full h-10 bg-slate-50/80 border border-slate-200 rounded-xl px-3 text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 focus:bg-white transition';
                            $labelCls = 'block text-[11px] font-bold text-slate-700 mb-1';
                        @endphp

                        <div class="space-y-3">
                            <div>
                                <label for="full_name_ar" class="{{ $labelCls }}">الاسم الكامل <span class="text-rose-600">*</span></label>
                                <input type="text" id="full_name_ar" name="full_name_ar" required minlength="4" maxlength="200" autocomplete="name" value="{{ old('full_name_ar') }}" placeholder="الاسم الكامل"
                                       @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                                @error('full_name_ar')<p class="text-[11px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
                            </div>

                            <div>
                                <label for="username" class="{{ $labelCls }}">اسم المستخدم <span class="text-rose-600">*</span></label>
                                <input type="text" id="username" name="username" required minlength="3" maxlength="50" dir="ltr" autocomplete="username" spellcheck="false" value="{{ old('username') }}" placeholder="username"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                                @error('username')<p class="text-[11px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="password" class="{{ $labelCls }}">كلمة المرور <span class="text-rose-600">*</span></label>
                                    <input type="password" id="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"
                                           @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                                    @error('password')<p class="text-[11px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="password_confirmation" class="{{ $labelCls }}">تأكيد كلمة المرور <span class="text-rose-600">*</span></label>
                                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password"
                                           class="{{ $inputCls }} font-mono">
                                </div>
                            </div>
                        </div>

                        <div class="pt-1.5 space-y-2">
                            <x-button type="submit"
                                    id="register-submit-btn"
                                    variant="primary"
                                    size="md"
                                    class="w-full h-11 rounded-xl text-xs sm:text-sm"
                                    icon="fa-solid fa-user-plus text-white/90 text-xs">
                                إنشاء الحساب
                            </x-button>

                            <div class="pt-2.5 text-center border-t border-slate-100">
                                <a href="{{ route('login') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1">
                                    <span>لديك حساب بالفعل؟ تسجيل الدخول</span>
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        document.getElementById('register-form')?.addEventListener('submit', function () {
            const btn = document.getElementById('register-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'pointer-events-none');
            }
        });
    </script>
</body>
</html>
