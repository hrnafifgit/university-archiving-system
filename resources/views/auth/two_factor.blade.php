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
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-3">

    <div class="w-full max-w-[380px] sm:max-w-[420px] bg-white border border-slate-200 border-t-2 border-t-gold rounded-lg shadow-sm overflow-hidden">

        <div class="pt-5 pb-4 px-5 text-center bg-white border-b border-slate-100 select-none">
            <x-university-logo class="h-14 w-auto max-w-[200px] mx-auto mb-2" imgClass="h-full w-auto object-contain" fallbackSize="text-2xl text-primary" />
            <h1 class="text-base font-black text-primary">التحقق بخطوتين (2FA)</h1>
            <p class="text-xs font-semibold text-slate-500 mt-0.5">أدخل رمز التحقق المكون من 6 أرقام من تطبيق المصادقة</p>
        </div>

        <x-flash-messages top="top-4" />

        <form method="POST" action="{{ route('auth.2fa.verify') }}" class="p-5 sm:p-6 space-y-4">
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
                       class="w-full text-center tracking-[0.4em] font-mono text-lg font-extrabold bg-white border border-slate-300 rounded-lg px-3 py-2.5 text-slate-800 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                @error('code')<p class="text-compact text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center justify-between gap-2 pt-1">
                <a href="{{ route('login') }}" class="text-xs font-bold text-slate-500 hover:text-slate-700">
                    العودة لتسجيل الدخول
                </a>
                <x-button type="submit" variant="primary" size="md" class="px-5">
                    تأكيد الدخول
                </x-button>
            </div>
        </form>
    </div>

</body>
</html>
