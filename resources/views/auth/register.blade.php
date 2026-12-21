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

            <div class="w-full max-w-2xl">
                <h1 class="mb-4 text-xl sm:text-2xl font-black text-slate-900">إنشاء حساب جديد</h1>

                <div class="uas-auth-card rounded-2xl overflow-hidden">
                    <form id="register-form" method="POST" action="{{ route('register.post') }}" class="p-4 sm:p-6 space-y-3.5">
                        @csrf

                        <div class="rounded-xl border border-primary/20 bg-primary-surface/70 px-3.5 py-2 text-[11px] leading-snug text-slate-700 flex items-center gap-2">
                            <i class="fa-solid fa-circle-info text-primary shrink-0"></i>
                            <span>يُنشأ الحساب في حالة «قيد المراجعة» ولا يتفعل الدخول إلا بعد اعتماد إدارة النظام؛ وإن وُجد لك سجل وظيفي مسبق فراجع الإدارة لتفعيله.</span>
                        </div>

                        @php
                            $inputCls = 'w-full h-9 bg-slate-50/80 border border-slate-200 rounded-xl px-3 text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 focus:bg-white transition';
                            $labelCls = 'block text-[11px] font-bold text-slate-700 mb-1';
                        @endphp

                        <div class="flex items-center gap-2 pt-0.5">
                            <span class="uas-auth-step w-5 h-5 rounded-md inline-flex items-center justify-center text-[10px] font-black">١</span>
                            <span class="text-xs font-extrabold text-slate-800">البيانات الشخصية والوظيفية</span>
                            <span class="flex-1 h-px bg-slate-200"></span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                            <div class="sm:col-span-2">
                                <label for="full_name_ar" class="{{ $labelCls }}">الاسم الكامل <span class="text-rose-600">*</span></label>
                                <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="200" autocomplete="name" value="{{ old('full_name_ar') }}" placeholder="الاسم الرباعي واللقب"
                                       @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                                @error('full_name_ar')<p class="text-[11px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
                            </div>

                            <div>
                                <label for="gender" class="{{ $labelCls }}">الجنس <span class="text-rose-600">*</span></label>
                                <select id="gender" name="gender" required @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')])>
                                    <option value="male" @selected(old('gender', 'male') === 'male')>ذكر</option>
                                    <option value="female" @selected(old('gender') === 'female')>أنثى</option>
                                </select>
                            </div>

                            <div>
                                <label for="staff_type" class="{{ $labelCls }}">نوع الكادر <span class="text-rose-600">*</span></label>
                                <select id="staff_type" name="staff_type" required @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('staff_type')])>
                                    <option value="academic" @selected(old('staff_type', 'academic') === 'academic')>أكاديمي</option>
                                    <option value="administrative" @selected(old('staff_type') === 'administrative')>إداري</option>
                                    <option value="hourly" @selected(old('staff_type') === 'hourly')>متعاقد</option>
                                </select>
                            </div>

                            <div>
                                <label for="job_classification" class="{{ $labelCls }}">تصنيف المتعاقد</label>
                                <select id="job_classification" name="job_classification" @class([$inputCls])>
                                    <option value="academic" @selected(old('job_classification', 'academic') === 'academic')>متعاقد أكاديمي (عند اختيار متعاقد)</option>
                                    <option value="administrative" @selected(old('job_classification') === 'administrative')>متعاقد إداري (عند اختيار متعاقد)</option>
                                </select>
                            </div>

                            <div>
                                <label for="organizational_unit_id" class="{{ $labelCls }}">الوحدة التنظيمية</label>
                                <select id="organizational_unit_id" name="organizational_unit_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('organizational_unit_id')])>
                                    <option value="">-- اختر الوحدة --</option>
                                    @foreach($units ?? [] as $u)
                                        <option value="{{ $u->organizational_unit_id }}" @selected(old('organizational_unit_id') === $u->organizational_unit_id)>
                                            {{ $u->unit_name_ar }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="employee_number" class="{{ $labelCls }}">الرقم الوظيفي</label>
                                <input type="text" id="employee_number" name="employee_number" maxlength="50" dir="ltr" value="{{ old('employee_number') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')])>
                            </div>

                            <div>
                                <label for="national_id" class="{{ $labelCls }}">الرقم الوطني</label>
                                <input type="text" id="national_id" name="national_id" maxlength="50" dir="ltr" value="{{ old('national_id') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')])>
                            </div>

                            <div>
                                <label for="phone_number" class="{{ $labelCls }}">رقم الهاتف</label>
                                <input type="text" id="phone_number" name="phone_number" maxlength="40" dir="ltr" autocomplete="tel" value="{{ old('phone_number') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('phone_number')])>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
                            <span class="uas-auth-step w-5 h-5 rounded-md inline-flex items-center justify-center text-[10px] font-black">٢</span>
                            <span class="text-xs font-extrabold text-slate-800">بيانات الدخول</span>
                            <span class="flex-1 h-px bg-slate-200"></span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label for="username" class="{{ $labelCls }}">اسم المستخدم <span class="text-rose-600">*</span></label>
                                <input type="text" id="username" name="username" required minlength="3" maxlength="50" dir="ltr" autocomplete="username" spellcheck="false" value="{{ old('username') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                                @error('username')<p class="text-[11px] text-rose-600 mt-0.5 font-bold">{{ $message }}</p>@enderror
                            </div>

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
