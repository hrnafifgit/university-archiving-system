<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full touch-manipulation">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>التحقق بخطوتين — جامعة إب</title>
    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="uas-auth min-h-screen">

  <div class="min-h-[100dvh] grid grid-rows-[auto_1fr] lg:grid-rows-1 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">

    @include('auth.partials._brand')

    <main class="relative flex items-center justify-center px-4 py-8 sm:px-8">
    <div class="w-full max-w-[420px] uas-auth-card rounded-3xl overflow-hidden">

        <div class="relative pt-8 pb-6 px-6 text-center border-b border-slate-200/80 select-none bg-gradient-to-b from-primary-surface/60 to-transparent">
            <span class="uas-topbar-icon w-14 h-14 rounded-2xl inline-flex items-center justify-center mb-3.5"><i class="fa-solid fa-shield-halved text-xl"></i></span>
            <h1 class="text-lg font-black text-slate-900">التحقق بخطوتين</h1>
            <p class="text-xs font-semibold text-slate-500 mt-1">أدخل رمز التحقق المكون من 6 أرقام من تطبيق المصادقة</p>
        </div>

        <x-flash-messages top="top-4" />

        <form method="POST" action="{{ route('auth.2fa.verify') }}" class="p-5 sm:p-7 space-y-5">
            @csrf

            <div>
                <label for="code" class="block text-xs font-bold text-slate-700 mb-1.5">رمز المصادقة (6 أرقام)</label>
                <input type="text"
                       id="code"
                       name="code"
                       inputmode="numeric"
                       pattern="[0-9]{6}"
                       maxlength="6"
                       required
                       autofocus
                       autocomplete="one-time-code"
                       dir="ltr"
                       placeholder="000000"
                       class="w-full text-center tracking-[0.6em] font-mono text-2xl font-extrabold bg-slate-50/80 border border-slate-200 rounded-2xl px-3 py-3.5 text-slate-800 placeholder:text-slate-300 focus:outline-none focus:bg-white">
                @error('code')<p class="text-compact text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center justify-between gap-2 pt-1">
                <a href="{{ route('login') }}" class="text-xs font-bold text-slate-500 hover:text-primary inline-flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    العودة لتسجيل الدخول
                </a>
                <x-button type="submit" variant="primary" size="md" class="px-6 h-11" icon="fa-solid fa-check text-xs">
                    تأكيد الدخول
                </x-button>
            </div>
        </form>
    </div>
    </main>
  </div>

</body>
</html>
