<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول — جامعة إب</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { font-size: 15px; }
        body { font-family: 'Cairo', sans-serif; user-select: none; }
        input { font-family: 'Cairo', sans-serif; border-radius: 6px !important; }
    </style>
</head>
<body class="bg-[#eaedf0] min-h-screen flex items-center justify-center p-3 select-none">

    <!-- بطاقة الدخول المدمجة النظيفة والخالية من أي حشو -->
    <div class="w-full max-w-[380px] sm:max-w-[430px] md:max-w-[460px] bg-white border border-slate-300 border-t-3 border-t-gold shadow-lg rounded-lg overflow-hidden">
        
        <!-- الشعار والهوية المقتضبة -->
        <div class="pt-6 pb-4 text-center bg-white border-b border-slate-100">
            <x-university-logo class="h-16 w-auto max-w-[240px] mx-auto mb-2" imgClass="h-full w-auto object-contain" fallbackSize="text-2xl text-primary" />
            <h1 class="text-base font-black text-primary">جامعة إب</h1>
            <h2 class="text-xs font-bold text-slate-500 mt-0.5">نظام إدارة وأرشفة الكادر</h2>
        </div>

        <!-- إشعارات عائمة لا تؤثر على تخطيط البطاقة -->
        <x-flash-messages top="top-4" />

        <!-- النموذج المباشر عبر الأيقونات -->
        <form method="POST" action="{{ route('login.post') }}" class="p-5 sm:p-6 md:p-7 space-y-3.5">
            @csrf

            <!-- اسم المستخدم مع أيقونة معبرة -->
            <div>
                <div class="relative">
                    <input type="text" id="username" name="username" value="{{ old('username') }}" required autofocus maxlength="120" autocomplete="username"
                           placeholder="اسم المستخدم أو البريد أو الرقم الوظيفي" 
                           @class(['w-full bg-slate-50 border border-slate-300 px-3 py-2 text-xs font-bold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white transition pr-9', 'border-rose-500' => $errors->has('username')])>
                    <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
                @error('username')<p class="text-[10px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
            </div>

            <!-- كلمة المرور مع أيقونة معبرة وزر الكشف -->
            <div>
                <div class="relative">
                    <input type="password" id="password" name="password" required maxlength="128" autocomplete="current-password"
                           placeholder="كلمة المرور" 
                           @class(['w-full bg-slate-50 border border-slate-300 px-3 py-2 text-xs font-mono font-bold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white transition pr-9 pl-8', 'border-rose-500' => $errors->has('password')])>
                    <i class="fa-solid fa-lock absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <button type="button" onclick="togglePasswordVisibility()" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs cursor-pointer" title="كشف">
                        <i id="toggle-icon" class="fa-regular fa-eye"></i>
                    </button>
                </div>
                @error('password')<p class="text-[10px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
            </div>

            <!-- زر الدخول المقتضب -->
            <button type="submit" class="w-full bg-primary hover:bg-primary-dark text-white font-bold py-2 px-4 rounded text-xs transition flex items-center justify-center gap-1.5 shadow-xs cursor-pointer active:scale-[0.99]">
                <i class="fa-solid fa-arrow-right-to-bracket text-gold text-xs"></i>
                <span>دخول</span>
            </button>

            <!-- زر إنشاء حساب جديد بالأيقونة والتسمية المختصرة -->
            <div class="pt-2 text-center border-t border-slate-100 flex items-center justify-center">
                <a href="{{ route('register') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition flex items-center gap-1.5">
                    <i class="fa-solid fa-user-plus text-gold text-xs"></i>
                    <span>حساب جديد</span>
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
</body>
</html>