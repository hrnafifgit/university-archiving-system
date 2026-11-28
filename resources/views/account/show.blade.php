@extends('layouts.app')

@section('title', 'جامعة إب — إعدادات الحساب والأمان ورموز API')

@section('content')
@php
    $scopeLabels = [
        'system' => 'نظام شامل',
        'university' => 'الجامعة',
        'faculty' => 'الكلية',
        'department' => 'القسم',
        'self' => 'ملف شخصي',
    ];
    $scopeLabel = $scopeLabels[$user->scope_level] ?? $user->scope_level;
    $permMeta = \App\Support\StaffConstants::PERMISSION_METADATA;
@endphp
<div class="flex-1 flex flex-col gap-2.5 lg:min-h-0 lg:overflow-y-auto no-scrollbar pb-4">

    {{-- 1. بيانات الحساب --}}
    <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-2 shrink-0">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-lg bg-slate-900 text-gold flex items-center justify-center text-sm shrink-0">
                <i class="fa-solid fa-user-shield"></i>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs sm:text-sm font-black text-slate-900 truncate">{{ $user->display_name }}</span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[11px] font-bold text-slate-700" dir="ltr">{{ $user->username }}</span>
                    <span class="px-2 py-0.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-bold">{{ $scopeLabel }}</span>
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2.5">
                    <span>{{ $user->scopeUnit?->unit_name_ar ?? 'نطاق الجامعة' }}</span>
                    <span>•</span>
                    <span>آخر دخول: <strong class="font-mono text-slate-700" dir="ltr">{{ $user->last_login_at ? $user->last_login_at->format('Y-m-d H:i') : 'الحالية' }}</strong></span>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0 text-xs">
            @if($user->employee)
                <a href="{{ route('employees.show', $user->employee->employee_id) }}" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded-md inline-flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-id-card text-gold"></i>
                    <span>ملفي</span>
                </a>
            @endif
            <a href="{{ route('dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-3 py-1 rounded-md border border-slate-300 transition">
                الرئيسية
            </a>
        </div>
    </div>

    {{-- عرض الرمز الخام لمرة واحدة بعد الإنشاء --}}
    @if(session('plain_api_token'))
        <div class="bg-emerald-950 text-white border border-emerald-500 rounded-lg p-3 space-y-2 text-xs shrink-0">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold text-emerald-300 flex items-center gap-1.5">
                    <i class="fa-solid fa-key text-gold"></i>
                    <span>رمز الوصول ({{ session('plain_api_token_name') }}) — انسخه الآن:</span>
                </span>
                <button type="button" onclick="copyNewApiToken(this)" class="bg-emerald-700 hover:bg-emerald-600 text-white font-bold px-3 py-1 rounded text-[11px] cursor-pointer shrink-0 inline-flex items-center gap-1 transition">
                    <i class="fa-regular fa-copy"></i>
                    <span>نسخ</span>
                </button>
            </div>
            <div id="plain-token-box" class="bg-black/40 border border-emerald-700 rounded px-3 py-2 font-mono text-xs text-amber-300 break-all select-all" dir="ltr">
                {{ session('plain_api_token') }}
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5">

        {{-- العمود الأيمن: كلمة المرور + الصلاحيات --}}
        <div class="lg:col-span-5 space-y-2.5">
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-lock text-primary text-xs"></i>
                    <span class="text-xs font-extrabold text-slate-800">تحديث كلمة المرور</span>
                </div>
                <form method="POST" action="{{ route('account.password.update') }}" class="p-3 space-y-2 text-xs">
                    @csrf
                    <div>
                        <label for="acc_current_password" class="block font-bold text-slate-700 mb-1">كلمة المرور الحالية</label>
                        <div class="relative">
                            <input type="password" name="current_password" id="acc_current_password" required
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_current_password', 'acc_eye_1')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_1" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="acc_new_password" class="block font-bold text-slate-700 mb-1">كلمة المرور الجديدة</label>
                        <div class="relative">
                            <input type="password" name="password" id="acc_new_password" required minlength="8"
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_new_password', 'acc_eye_2')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_2" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="acc_confirm_password" class="block font-bold text-slate-700 mb-1">تأكيد كلمة المرور</label>
                        <div class="relative">
                            <input type="password" name="password_confirmation" id="acc_confirm_password" required minlength="8"
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_confirm_password', 'acc_eye_3')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_3" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded-md text-xs cursor-pointer transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-shield-halved text-gold"></i>
                            <span>حفظ</span>
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex items-center justify-between">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-user-tag text-gold"></i> الأدوار والصلاحيات
                    </span>
                    <span class="font-mono text-[11px] text-slate-500">{{ count($effectivePermissions) }}</span>
                </div>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex flex-wrap gap-1.5">
                        @forelse($user->roles as $role)
                            <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 font-bold text-[11px]">
                                {{ $role->role_name }}
                            </span>
                        @empty
                            <span class="text-slate-400 text-[11px]">—</span>
                        @endforelse
                    </div>
                    <div class="flex flex-wrap gap-1.5 pt-2 border-t border-slate-100">
                        @forelse($effectivePermissions as $permCode)
                            @php $meta = $permMeta[$permCode] ?? null; @endphp
                            <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-700 text-[10.5px] font-semibold" title="{{ $permCode }}">
                                {{ $meta['operation_name'] ?? $permCode }}
                            </span>
                        @empty
                            <span class="text-slate-400 text-[11px]">عرض الملف الشخصي فقط</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- العمود الأيسر: رموز API وسجل النشاط --}}
        <div class="lg:col-span-7 space-y-2.5">
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-key text-gold"></i>
                        <span>رموز API ({{ $tokens->count() }})</span>
                    </span>
                    <a href="{{ route('developer.api_docs') }}" class="text-[11px] font-bold text-primary hover:underline inline-flex items-center gap-1">
                        <i class="fa-solid fa-terminal text-[10px]"></i> توثيق API
                    </a>
                </div>

                <form method="POST" action="{{ route('account.tokens.store') }}" class="p-2.5 border-b border-slate-200 bg-slate-50/50 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end text-xs">
                    @csrf
                    <div class="sm:col-span-5">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">اسم الرمز</label>
                        <input type="text" name="token_name" required placeholder="اسم التطبيق..."
                               class="w-full bg-white border border-slate-300 rounded-md px-2.5 py-1.5 focus:border-primary focus:outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">الصلاحية</label>
                        <select name="abilities" class="w-full bg-white border border-slate-300 rounded-md px-2 py-1.5 font-bold focus:border-primary focus:outline-none">
                            <option value="read">قراءة (read)</option>
                            @if($canIssueWriteToken)
                                <option value="read,write">قراءة وكتابة</option>
                            @endif
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1" title="0 = بلا انتهاء">الأيام</label>
                        <input type="number" name="expires_days" value="90" min="0" max="3650" title="0 = بلا انتهاء"
                               class="w-full bg-white border border-slate-300 rounded-md px-2 py-1.5 font-mono focus:border-primary focus:outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full bg-slate-900 hover:bg-primary text-white font-bold px-3 py-1.5 rounded-md text-xs cursor-pointer transition">
                            + إنشاء
                        </button>
                    </div>
                </form>

                {{-- بطاقات الهاتف --}}
                <div class="md:hidden divide-y divide-slate-100">
                    @forelse($tokens as $tok)
                        <div class="p-2.5 text-xs space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-slate-900">{{ $tok->token_name }}</span>
                                <span class="px-2 py-0.5 rounded font-mono text-[10px] font-bold {{ $tok->isExpired() ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                    {{ $tok->isExpired() ? 'منتهي' : $tok->abilities }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-slate-500">
                                <span class="font-mono" dir="ltr">{{ $tok->expires_at ? $tok->expires_at->format('Y-m-d') : 'بلا انتهاء' }}</span>
                                <form method="POST" action="{{ route('account.tokens.destroy', $tok->token_id) }}" onsubmit="return confirm('تأكيد إلغاء هذا الرمز البرمجي؟')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-600 font-bold cursor-pointer">إلغاء</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-center text-slate-400 text-xs">لا توجد رموز مسجلة.</div>
                    @endforelse
                </div>

                {{-- جدول الديسكتوب --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200 text-[11px]">
                            <tr>
                                <th class="p-2 px-3">الاسم</th>
                                <th class="p-2 px-3">النطاق</th>
                                <th class="p-2 px-3 text-center">آخر استخدام</th>
                                <th class="p-2 px-3 text-center">الانتهاء</th>
                                <th class="p-2 px-3 text-center w-20">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($tokens as $tok)
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="p-2 px-3 font-bold text-slate-900">{{ $tok->token_name }}</td>
                                    <td class="p-2 px-3 font-mono text-[11px]">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200">{{ $tok->abilities }}</span>
                                    </td>
                                    <td class="p-2 px-3 text-center font-mono text-[11px] text-slate-500" dir="ltr">
                                        {{ $tok->last_used_at ? $tok->last_used_at->format('Y-m-d H:i') : '—' }}
                                    </td>
                                    <td class="p-2 px-3 text-center font-mono text-[11px] {{ $tok->isExpired() ? 'text-rose-600 font-bold' : 'text-slate-600' }}" dir="ltr">
                                        {{ $tok->expires_at ? $tok->expires_at->format('Y-m-d') : 'بلا انتهاء' }}
                                    </td>
                                    <td class="p-2 px-3 text-center">
                                        <form method="POST" action="{{ route('account.tokens.destroy', $tok->token_id) }}" onsubmit="return confirm('تأكيد إلغاء هذا الرمز البرمجي؟')" class="inline">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="px-2 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold cursor-pointer transition">
                                                إلغاء
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="p-4 text-center text-slate-400">لا توجد رموز مسجلة.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- أحدث العمليات الأمنية --}}
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex items-center justify-between">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-clock-rotate-left text-primary"></i> آخر النشاطات
                    </span>
                    <span class="font-mono text-[11px] text-slate-500">{{ $recentLogs->count() }}</span>
                </div>
                <div class="divide-y divide-slate-100 max-h-56 overflow-y-auto">
                    @forelse($recentLogs as $log)
                        <div class="px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs hover:bg-slate-50/70">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="px-2 py-0.5 rounded border font-mono font-bold text-[10.5px] {{ $log->actionBadgeClass() }}">{{ $log->action_code }}</span>
                                <span class="font-mono text-[11px] text-slate-600 truncate">{{ $log->entity_name }}</span>
                            </div>
                            <div class="font-mono text-[11px] text-slate-500 flex items-center gap-1.5 shrink-0" dir="ltr">
                                <span>{{ $log->ip_address ?: '127.0.0.1' }}</span>
                                <span class="text-slate-300">•</span>
                                <span>{{ $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i') : '-' }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-center text-slate-400 text-xs">لا توجد حركات مسجلة.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function copyNewApiToken(btn) {
    const tokenEl = document.getElementById('plain-token-box');
    const txt = tokenEl ? tokenEl.textContent.trim() : '';
    if (!navigator.clipboard || !txt) return;
    navigator.clipboard.writeText(txt);
    const label = btn.querySelector('span');
    if (label) label.textContent = 'تم النسخ ✓';
    setTimeout(() => {
        if (label) label.textContent = 'نسخ';
    }, 1800);
}
</script>
@endsection
