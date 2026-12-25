<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full touch-manipulation">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>انتظار موافقة الدخول — جامعة إب</title>
    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="uas-auth min-h-screen">

    <div class="min-h-[100dvh] flex flex-col lg:grid lg:grid-rows-1 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">

        @include('auth.partials._brand')

        <main class="relative flex-1 flex items-center justify-center px-4 pt-24 pb-6 sm:px-8 sm:pt-24 sm:pb-8 lg:px-12 lg:py-8 xl:px-16">
            <div class="w-full max-w-[390px]">
                <div class="bg-white border-2 border-black shadow-lg">
                    <div class="border-b border-black px-5 py-3.5 flex items-center justify-between gap-3 bg-white select-none">
                        <h1 class="text-sm sm:text-base font-black text-black">انتظار موافقة الدخول</h1>
                        <x-university-logo
                            class="h-8 w-auto max-w-[120px] shrink-0"
                            imgClass="h-full w-auto object-contain"
                            fallbackSize="text-base text-black" />
                    </div>

                    <div class="p-5 space-y-3.5 text-xs text-black">
                        <p class="font-bold text-black text-center">
                            بانتظار موافقة الجهاز النشط على طلب الدخول.
                        </p>

                        <div class="border border-black divide-y divide-slate-300">
                            <div class="flex items-center justify-between gap-2 px-3 py-1.5 bg-white">
                                <span class="font-bold text-slate-700">الجهاز</span>
                                <span class="font-bold text-black">{{ $deviceLabel }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 px-3 py-1.5 bg-white">
                                <span class="font-bold text-slate-700">IP</span>
                                <span class="font-mono font-bold text-black" dir="ltr">{{ $ip }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 px-3 py-1.5 bg-white">
                                <span class="font-bold text-slate-700">الوقت المتبقي</span>
                                <span id="approval-countdown" class="font-mono font-black text-black text-sm" dir="ltr">--:--</span>
                            </div>
                        </div>

                        <div id="approval-status-msg" class="text-center text-xs font-bold text-black">
                            جارٍ انتظار الرد...
                        </div>

                        <form method="POST" action="{{ route('login.pending.cancel', ['token' => $token]) }}">
                            @csrf
                            <button type="submit"
                                    class="w-full h-9 bg-white hover:bg-slate-100 text-black text-xs font-bold border border-black transition cursor-pointer">
                                إلغاء الطلب
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            const statusUrl = @json(route('login.pending.status', ['token' => $token]));
            const countdownEl = document.getElementById('approval-countdown');
            const msgEl = document.getElementById('approval-status-msg');
            let targetMs = Date.now() + ({{ (int) $remainingSeconds }} * 1000);
            let stopped = false;

            const fmt = (sec) => {
                const s = Math.max(0, Math.floor(sec));
                const mm = String(Math.floor(s / 60)).padStart(2, '0');
                const ss = String(s % 60).padStart(2, '0');
                return mm + ':' + ss;
            };

            const renderTick = () => {
                if (stopped) return;
                const left = Math.max(0, Math.ceil((targetMs - Date.now()) / 1000));
                if (countdownEl) countdownEl.textContent = fmt(left);
            };
            renderTick();
            const tickTimer = setInterval(renderTick, 500);

            async function pollStatus() {
                if (stopped) return;
                try {
                    const res = await fetch(statusUrl, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    if (typeof data.remaining_seconds === 'number') {
                        targetMs = Date.now() + (data.remaining_seconds * 1000);
                        renderTick();
                    }
                    if (data.status === 'approved' && data.redirect) {
                        stopped = true;
                        clearInterval(tickTimer);
                        if (msgEl) msgEl.textContent = 'تمت الموافقة، جارٍ الدخول...';
                        window.location.assign(data.redirect);
                        return;
                    }
                    if (['denied', 'expired', 'invalid'].includes(data.status)) {
                        stopped = true;
                        clearInterval(tickTimer);
                        if (msgEl) msgEl.textContent = data.message || 'تم رفض الطلب أو انتهت مهلته.';
                        setTimeout(() => {
                            window.location.assign(data.redirect || @json(route('login')));
                        }, 1600);
                        return;
                    }
                } catch (_) {
                    // ignore transient errors
                }
                setTimeout(pollStatus, 2000);
            }

            setTimeout(pollStatus, 1500);
        })();
    </script>
</body>
</html>
