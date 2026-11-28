<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>جامعة إب | التسجيل الذاتي وتفعيل حساب الكادر</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Cairo', Tahoma, sans-serif; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-100 via-slate-50 to-amber-50/40 min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-2xl bg-white border border-slate-200 shadow-2xl rounded-2xl overflow-hidden border-t-4 border-t-primary">

        {{-- ترويسة شعار الجامعة --}}
        <div class="bg-slate-900 text-white p-5 sm:px-7 flex flex-col sm:flex-row items-center justify-between gap-4 border-b border-slate-800">
            <div class="flex items-center gap-3.5 text-center sm:text-right">
                <x-university-logo class="w-12 h-12 shrink-0" />
                <div>
                    <h1 class="text-base sm:text-lg font-extrabold tracking-wide">جامعة إب — نظام شؤون الكادر والأرشفة</h1>
                    <p class="text-[11px] text-amber-300 font-semibold mt-0.5">إنشاء حساب كادر جديد والربط المباشر بالملف الوظيفي</p>
                </div>
            </div>
            <a href="{{ route('login') }}" class="text-xs font-bold bg-white/10 hover:bg-white/20 text-white px-3.5 py-1.5 rounded-lg transition border border-white/15 shrink-0">
                <i class="fa-solid fa-right-to-bracket ml-1 text-gold"></i> لديّ حساب مسبق
            </a>
        </div>

        <form method="POST" action="{{ route('register.post') }}" class="p-6 sm:p-7 space-y-4 text-xs">
            @csrf

            <x-flash-messages top="top-4" />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الاسم الكامل الرباعي بالعربية <span class="text-rose-600">*</span></label>
                    <input type="text" name="full_name_ar" required value="{{ old('full_name_ar') }}" placeholder="الاسم الرباعي مع اللقب"
                           class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-bold focus:bg-white focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تصنيف الكادر (Total ISA) <span class="text-rose-600">*</span></label>
                    <select name="staff_type" required class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-bold focus:bg-white focus:border-primary focus:outline-none">
                        <option value="academic" {{ old('staff_type', 'academic') === 'academic' ? 'selected' : '' }}>أكاديمي (هيئة تدريس)</option>
                        <option value="administrative" {{ old('staff_type') === 'administrative' ? 'selected' : '' }}>إداري وفني</option>
                        <option value="dual" {{ old('staff_type') === 'dual' ? 'selected' : '' }}>مزدوج (أكاديمي وإداري)</option>
                        <option value="hourly" {{ old('staff_type') === 'hourly' ? 'selected' : '' }}>متعاقد بالساعة</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الجنس <span class="text-rose-600">*</span></label>
                    <select name="gender" required class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-bold focus:bg-white focus:border-primary focus:outline-none">
                        <option value="male" {{ old('gender', 'male') === 'male' ? 'selected' : '' }}>ذكر</option>
                        <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>أنثى</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرقم الوظيفي (إن وُجد)</label>
                    <input type="text" name="employee_number" value="{{ old('employee_number') }}" placeholder="لربط ملفك الموجود إن كنت مسجلاً"
                           class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرقم الوطني / الهوية</label>
                    <input type="text" name="national_id" value="{{ old('national_id') }}" placeholder="الرقم الوطني"
                           class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم الهاتف</label>
                    <input type="text" name="phone_number" value="{{ old('phone_number') }}" placeholder="77xxxxxxx"
                           class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الوحدة التنظيمية / الكلية</label>
                    <select name="organizational_unit_id" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:bg-white focus:border-primary focus:outline-none">
                        <option value="">-- اختر وحدتك التنظيمية --</option>
                        @foreach($units ?? [] as $u)
                            <option value="{{ $u->organizational_unit_id }}" {{ old('organizational_unit_id') === $u->organizational_unit_id ? 'selected' : '' }}>
                                {{ $u->unit_name_ar }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 pt-2 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">اسم المستخدم (إنجليزي) <span class="text-rose-600">*</span></label>
                        <input type="text" name="username" required value="{{ old('username') }}" placeholder="dr_ahmed"
                               class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">كلمة المرور <span class="text-rose-600">*</span></label>
                        <input type="password" name="password" required placeholder="••••••••"
                               class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">تأكيد كلمة المرور <span class="text-rose-600">*</span></label>
                        <input type="password" name="password_confirmation" required placeholder="••••••••"
                               class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 font-mono focus:bg-white focus:border-primary focus:outline-none">
                    </div>
                </div>
            </div>

            <div class="pt-3 flex items-center justify-between gap-3">
                <span class="text-[11px] text-slate-500 font-medium">
                    <i class="fa-solid fa-shield-halved text-primary ml-1"></i> يخضع التسجيل لقواعد التغطية الكلية وتدقيق النطاق التنظيمي.
                </span>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-6 py-2.5 rounded-lg text-xs shadow-md cursor-pointer transition flex items-center gap-2 shrink-0">
                    <i class="fa-solid fa-user-plus text-gold"></i> إنشاء الحساب والدخول
                </button>
            </div>
        </form>
    </div>

</body>
</html>
