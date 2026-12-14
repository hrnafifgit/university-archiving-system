@extends('layouts.app')

@section('title', 'جامعة إب — الحساب والأمان')

@section('content')
@php
    $anchoredScope = $user->resolveAnchoredScopeLevel();
    $scopeLabel = \App\Support\StaffConstants::SCOPE_LEVELS[$anchoredScope]
        ?? ($anchoredScope === 'system' ? 'نظام شامل' : $anchoredScope);
    $permMeta = \App\Support\StaffConstants::PERMISSION_METADATA;
@endphp
<div class="flex-1 flex flex-col gap-3 lg:min-h-0 lg:overflow-hidden pb-12 lg:pb-2">

    {{-- 1. بطاقة بيانات الحساب الرئيسية --}}
    <div class="bg-white border border-slate-200 rounded-xl px-4 py-3.5 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-3 shrink-0">
        <div class="flex items-center gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-xl bg-primary/10 text-primary border border-primary/15 flex items-center justify-center text-base shrink-0">
                <i class="fa-solid fa-user-shield"></i>
            </div>
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-sm font-extrabold text-slate-900 truncate">{{ $user->display_name }}</h1>
                    <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-mono text-compact text-slate-600" dir="ltr">{{ $user->username }}</span>
                    <span class="px-2 py-0.5 rounded-md bg-primary/10 border border-primary/20 text-primary text-compact font-bold">{{ $scopeLabel }}</span>
                </div>
                <div class="text-compact text-slate-500 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-building-columns text-slate-400 text-2xs"></i>
                        <span>{{ $user->scopeUnit?->unit_name_ar ?? 'نطاق الجامعة' }}</span>
                    </span>
                    <span class="text-slate-300">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <i class="fa-regular fa-clock text-slate-400 text-2xs"></i>
                        <span>آخر دخول:</span>
                        <span class="font-mono text-slate-700 font-semibold" dir="ltr">{{ $user->last_login_at ? $user->last_login_at->format('Y-m-d H:i') : 'الجلسة الحالية' }}</span>
                    </span>
                </div>
            </div>
        </div>

        @if($user->employee)
            <div class="flex items-center gap-2 shrink-0 text-xs">
                <a href="{{ route('employees.show', $user->employee->employee_id) }}"
                   class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-2 rounded-lg inline-flex items-center gap-1.5 shadow-xs transition">
                    <i class="fa-solid fa-id-card text-compact"></i>
                    <span>ملفي الشخصي</span>
                </a>
            </div>
        @endif
    </div>

    {{-- 2. الشبكة الرئيسية: العمود الأيمن (كلمة المرور + الأدوار) والعمود الأيسر (آخر العمليات) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 lg:flex-1 lg:min-h-0">

        {{-- العمود الأيمن: تحديث كلمة المرور + الأدوار والصلاحيات --}}
        <div class="lg:col-span-5 flex flex-col gap-3 lg:min-h-0">

            {{-- بطاقة تحديث كلمة المرور --}}
            <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden shrink-0">
                <div class="border-b border-slate-100 bg-slate-50/60 px-4 py-2.5 flex items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-lock text-primary"></i>
                        <span>تحديث كلمة المرور</span>
                    </span>
                    <span class="text-2xs text-slate-500 font-medium">حماية الحساب</span>
                </div>
                <form method="POST" action="{{ route('account.password.update') }}" class="p-4 space-y-3 text-xs">
                    @csrf
                    <div>
                        <label for="acc_current_password" class="block font-bold text-slate-700 mb-1">كلمة المرور الحالية</label>
                        <div class="relative">
                            <input type="password" name="current_password" id="acc_current_password" required autocomplete="current-password"
                                   class="w-full bg-slate-50 border {{ $errors->has('current_password') ? 'border-rose-400' : 'border-slate-300' }} rounded-lg px-3 py-2 pl-9 font-mono text-xs focus:bg-white focus:border-primary focus:outline-none">
                            <x-button type="button" variant="icon-ghost" size="none" onclick="togglePasswordVisibility('acc_current_password', 'acc_eye_1')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" aria-label="إظهار">
                                <i id="acc_eye_1" class="fa-regular fa-eye"></i>
                            </x-button>
                        </div>
                        @error('current_password')
                            <p class="mt-1 text-2xs font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="acc_new_password" class="block font-bold text-slate-700 mb-1">كلمة المرور الجديدة</label>
                        <div class="relative">
                            <input type="password" name="password" id="acc_new_password" required minlength="8" autocomplete="new-password"
                                   class="w-full bg-slate-50 border {{ $errors->has('password') ? 'border-rose-400' : 'border-slate-300' }} rounded-lg px-3 py-2 pl-9 font-mono text-xs focus:bg-white focus:border-primary focus:outline-none">
                            <x-button type="button" variant="icon-ghost" size="none" onclick="togglePasswordVisibility('acc_new_password', 'acc_eye_2')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" aria-label="إظهار">
                                <i id="acc_eye_2" class="fa-regular fa-eye"></i>
                            </x-button>
                        </div>
                        @error('password')
                            <p class="mt-1 text-2xs font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="acc_confirm_password" class="block font-bold text-slate-700 mb-1">تأكيد كلمة المرور الجديدة</label>
                        <div class="relative">
                            <input type="password" name="password_confirmation" id="acc_confirm_password" required minlength="8" autocomplete="new-password"
                                   class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 pl-9 font-mono text-xs focus:bg-white focus:border-primary focus:outline-none">
                            <x-button type="button" variant="icon-ghost" size="none" onclick="togglePasswordVisibility('acc_confirm_password', 'acc_eye_3')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" aria-label="إظهار">
                                <i id="acc_eye_3" class="fa-regular fa-eye"></i>
                            </x-button>
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200/80 rounded-lg px-3 py-2 text-2xs text-slate-600 flex items-center gap-2">
                        <i class="fa-solid fa-circle-info text-primary shrink-0"></i>
                        <span>يجب أن تحتوي على 8 أحرف على الأقل، تشمل أحرفاً كبيرة وصغيرة وأرقاماً.</span>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <x-button type="submit" variant="primary" size="sm" class="px-4 py-2 rounded-lg" icon="fa-solid fa-check text-compact">
                            حفظ التغيير
                        </x-button>
                    </div>
                </form>

                {{-- إعدادات المصادقة الثنائية والأمان الشخصي --}}
                <div class="border-t border-slate-100 p-4 space-y-3 bg-slate-50/40">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-shield-halved text-primary"></i>
                                <span>المصادقة الثنائية (TOTP 2FA)</span>
                            </div>
                            <div class="text-2xs text-slate-500 mt-0.5">
                                مهلة الجلسة: <strong class="font-mono text-slate-700">{{ $user->session_timeout_minutes ? $user->session_timeout_minutes.' دقيقة' : 'الافتراضية' }}</strong>
                                @if($user->password_changed_at)
                                    • آخر تغيير لكلمة المرور: <strong class="font-mono text-slate-700" dir="ltr">{{ $user->password_changed_at->format('Y-m-d H:i') }}</strong>
                                @endif
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded border text-2xs font-bold {{ $user->two_factor_enabled ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                            {{ $user->two_factor_enabled ? 'مفعّلة' : 'غير مفعّلة' }}
                        </span>
                    </div>

                    @if($user->two_factor_enabled)
                        <form method="POST" action="{{ route('account.2fa.disable') }}" class="flex flex-wrap items-end gap-2 m-0">
                            @csrf
                            <div class="flex-1 min-w-[180px]">
                                <label class="block text-2xs font-bold text-slate-600 mb-1">كلمة المرور لتعطيل 2FA</label>
                                <input type="password" name="current_password" required class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs">
                                @error('disable_2fa_password')<p class="text-2xs text-rose-600 font-bold mt-1">{{ $message }}</p>@enderror
                            </div>
                            <x-button type="submit" variant="secondary" size="sm" class="text-rose-700 border-rose-200 hover:bg-rose-50">
                                تعطيل المصادقة الثنائية
                            </x-button>
                        </form>
                    @elseif(!empty($pendingSetupSecret))
                        <div class="bg-white border border-slate-200 rounded-lg p-3 space-y-2 text-xs">
                            <div class="text-2xs text-slate-600 font-semibold">أضف هذا المفتاح السري في تطبيق المصادقة (Google Authenticator / Authy) ثم أدخل الرمز لتأكيد التفعيل:</div>
                            <div class="font-mono text-xs font-extrabold text-primary bg-primary/5 border border-primary/20 rounded px-2.5 py-1.5 select-all text-center" dir="ltr">
                                {{ $pendingSetupSecret }}
                            </div>
                            <form method="POST" action="{{ route('account.2fa.enable') }}" class="flex flex-wrap items-end gap-2 m-0 pt-1">
                                @csrf
                                <div class="flex-1 min-w-[150px]">
                                    <label class="block text-2xs font-bold text-slate-600 mb-1">رمز التحقق (6 أرقام)</label>
                                    <input type="text" name="code" inputmode="numeric" maxlength="6" required dir="ltr" placeholder="000000"
                                           class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono text-xs text-center">
                                    @error('two_factor_code')<p class="text-2xs text-rose-600 font-bold mt-1">{{ $message }}</p>@enderror
                                </div>
                                <x-button type="submit" variant="primary" size="sm">
                                    تفعيل 2FA
                                </x-button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>

            {{-- بطاقة الأدوار والصلاحيات --}}
            <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden flex flex-col lg:flex-1 lg:min-h-0">
                <div class="border-b border-slate-100 bg-slate-50/60 px-4 py-2.5 flex items-center justify-between gap-2 shrink-0">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-user-tag text-primary"></i>
                        <span>الأدوار والصلاحيات</span>
                    </span>
                    <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-mono text-2xs font-bold text-slate-600">
                        {{ count($effectivePermissions) }} صلاحية
                    </span>
                </div>
                <div class="p-4 space-y-3 text-xs lg:flex-1 lg:min-h-0 lg:overflow-y-auto no-scrollbar">
                    <div>
                        <div class="text-2xs font-bold text-slate-500 mb-1.5">الأدوار المسندة</div>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse($user->roles as $role)
                                <span class="px-2.5 py-1 rounded-md bg-primary/10 text-primary border border-primary/20 font-bold text-compact">
                                    {{ $role->role_name }}
                                </span>
                            @empty
                                <span class="text-slate-400 text-compact">بدون دور محدد</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="pt-2.5 border-t border-slate-100">
                        <div class="text-2xs font-bold text-slate-500 mb-2">الصلاحيات المعتمدة</div>
                        @if(count($effectivePermissions) > 0)
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($effectivePermissions as $permCode)
                                    @php $meta = $permMeta[$permCode] ?? null; @endphp
                                    <span class="px-2 py-0.5 rounded-md bg-slate-50 border border-slate-200 text-slate-700 text-2xs font-medium" title="{{ $permCode }}">
                                        {{ $meta['operation_name'] ?? $permCode }}
                                    </span>
                                @endforeach
                            </div>
                        @else
                            <div class="text-slate-400 text-compact">عرض الملف الشخصي فقط</div>
                        @endif
                    </div>
                </div>
            </div>

        </div>

        {{-- العمود الأيسر: سجل آخر العمليات --}}
        <div class="lg:col-span-7 flex flex-col lg:min-h-0">
            <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden flex flex-col flex-1 min-h-0">
                <div class="border-b border-slate-100 bg-slate-50/60 px-4 py-2.5 flex items-center justify-between gap-2 shrink-0">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-clock-rotate-left text-primary"></i>
                        <span>آخر النشاطات والعمليات</span>
                    </span>
                    <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-mono text-2xs font-bold text-slate-600">
                        {{ $recentLogs->count() }} حركة
                    </span>
                </div>

                <div class="divide-y divide-slate-100 flex-1 min-h-0 overflow-y-auto no-scrollbar">
                    @forelse($recentLogs as $log)
                        @php $entityLabel = $log->entityLabel(); @endphp
                        <div class="px-4 py-2.5 flex items-center justify-between gap-3 text-xs hover:bg-slate-50/80 transition-colors">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-2 h-2 rounded-full bg-primary/40 shrink-0"></span>
                                <div class="min-w-0 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span class="font-bold {{ $log->actionBadgeClass() }}" title="{{ $log->action_code }}">
                                        {{ $log->actionLabel() }}
                                    </span>
                                    @if($entityLabel !== '' && $entityLabel !== '—')
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-2xs font-semibold">
                                            {{ $entityLabel }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div class="font-mono text-2xs text-slate-500 flex items-center gap-2 shrink-0" dir="ltr">
                                <span class="px-1.5 py-0.5 rounded bg-slate-50 border border-slate-200/80 text-slate-600">{{ $log->ip_address ?: '127.0.0.1' }}</span>
                                <span class="text-slate-600">{{ $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i') : '—' }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-slate-400 text-xs flex flex-col items-center justify-center gap-2">
                            <i class="fa-solid fa-clock-rotate-left text-xl text-slate-300"></i>
                            <span>لا توجد حركات مسجلة لهذا الحساب حتى الآن.</span>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

    </div>

</div>
@endsection
