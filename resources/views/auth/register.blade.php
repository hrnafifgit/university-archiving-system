<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>إنشاء حساب — جامعة إب</title>
    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-xl bg-white border border-slate-200 border-t-2 border-t-gold rounded-xl shadow-xs overflow-hidden">

        {{-- ترويسة رسمية خفيفة مطابقة لواجهة الدخول --}}
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between gap-3 select-none">
            <div class="flex items-center gap-3">
                <x-university-logo class="h-11 w-auto max-w-[140px] shrink-0" imgClass="h-full w-auto object-contain" fallbackSize="text-xl text-primary" />
                <div>
                    <h1 class="text-sm font-black text-slate-900">جامعة إب</h1>
                    <p class="text-xs font-semibold text-slate-500">إنشاء حساب جديد</p>
                </div>
            </div>
            <a href="{{ route('login') }}" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 shrink-0">
                <i class="fa-solid fa-right-to-bracket text-gold text-xs"></i>
                <span>تسجيل الدخول</span>
            </a>
        </div>

        <x-flash-messages top="top-4" />

        <form id="register-form" method="POST" action="{{ route('register.post') }}" class="p-6 space-y-4">
            @csrf

            <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs text-amber-900 flex items-start gap-2">
                <i class="fa-solid fa-shield-halved text-amber-600 mt-0.5 shrink-0"></i>
                <span>يُنشأ الحساب المسجل ذاتياً في حالة «قيد المراجعة» ولا يتفعل الدخول إلا بعد التحقق والاعتماد من إدارة النظام؛ وفي حال وجود سجل وظيفي مسبق يُرجى مراجعة إدارة النظام لتفعيل حسابك.</span>
            </div>

            @php
                $inputCls = 'w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition';
                $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
            @endphp

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label for="full_name_ar" class="{{ $labelCls }}">الاسم الكامل <span class="text-rose-600">*</span></label>
                    <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="200" autocomplete="name" value="{{ old('full_name_ar') }}" placeholder="الاسم الرباعي واللقب"
                           @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                    @error('full_name_ar')<p class="text-compact text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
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
                    <label for="job_classification" class="{{ $labelCls }}">تصنيف المتعاقد / ملاحظة الازدواجية</label>
                    <div class="flex flex-col gap-1.5">
                        <select id="job_classification" name="job_classification" @class([$inputCls])>
                            <option value="academic" @selected(old('job_classification', 'academic') === 'academic')>متعاقد أكاديمي (عند اختيار متعاقد)</option>
                            <option value="administrative" @selected(old('job_classification') === 'administrative')>متعاقد إداري (عند اختيار متعاقد)</option>
                        </select>
                        <label class="inline-flex items-center gap-1.5 text-2xs font-bold text-slate-600 cursor-pointer">
                            <input type="checkbox" name="is_dual_role" value="1" @checked(old('is_dual_role')) class="rounded text-primary">
                            <span>مزدوج المهام (يُسجّل في التصنيف الأساسي مع تدوين ملاحظة الازدواجية)</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label for="gender" class="{{ $labelCls }}">الجنس <span class="text-rose-600">*</span></label>
                    <select id="gender" name="gender" required @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')])>
                        <option value="male" @selected(old('gender', 'male') === 'male')>ذكر</option>
                        <option value="female" @selected(old('gender') === 'female')>أنثى</option>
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
            </div>

            <div class="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                <div>
                    <label for="username" class="{{ $labelCls }}">اسم المستخدم <span class="text-rose-600">*</span></label>
                    <input type="text" id="username" name="username" required minlength="3" maxlength="50" dir="ltr" autocomplete="username" spellcheck="false" value="{{ old('username') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')])>
                    @error('username')<p class="text-compact text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="password" class="{{ $labelCls }}">كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" id="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"
                           @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')])>
                    @error('password')<p class="text-compact text-rose-600 mt-1 font-bold">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="password_confirmation" class="{{ $labelCls }}">تأكيد كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password"
                           class="{{ $inputCls }} font-mono">
                </div>
            </div>

            <div class="pt-2 flex justify-end">
                <x-button type="submit"
                        id="register-submit-btn"
                        variant="primary"
                        size="lg"
                        class="w-full sm:w-auto px-6 py-2.5"
                        icon="fa-solid fa-user-plus text-gold text-xs">
                    إنشاء الحساب
                </x-button>
            </div>
        </form>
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
