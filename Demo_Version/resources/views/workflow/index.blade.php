@extends('layouts.app')

@section('title', 'جامعة إب — مسار الاعتماد والتأكيد المتسلسل')

@section('content')
@php
    $currentUserId = session('logged_user_id');
    $currentRole = session('logged_role_name', 'مدير نظام');
    $isSuperAdmin = ($currentRole === 'مدير نظام' || $currentRole === 'مدير النظام');
    $canCreateTx = \App\Services\PermissionService::hasPerm('workflow.create') || $isSuperAdmin;
    $canSwitchRole = \App\Services\PermissionService::hasPerm('system_settings.edit') || session()->has('impersonator_user_id');

    $pendingCount = $transactions->whereIn('status', ['pending_dept_head', 'pending_admin_manager', 'pending_sec_general', 'draft'])->count();
    $approvedCount = $transactions->where('status', 'approved')->count();
    $returnedCount = $transactions->where('status', 'returned')->count();

    $typeIcon = fn($type) => match ($type) {
        'hourly_contract' => ['icon' => 'fa-clock', 'bg' => 'bg-sky-50 text-sky-700 border-sky-200'],
        'budget' => ['icon' => 'fa-coins', 'bg' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'legal_decision' => ['icon' => 'fa-scale-balanced', 'bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
        'academic_decision' => ['icon' => 'fa-graduation-cap', 'bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'missing_document' => ['icon' => 'fa-file-circle-exclamation', 'bg' => 'bg-rose-50 text-rose-700 border-rose-200'],
        'employee_update' => ['icon' => 'fa-user-pen', 'bg' => 'bg-violet-50 text-violet-700 border-violet-200'],
        default => ['icon' => 'fa-stamp', 'bg' => 'bg-emerald-50 text-[#14532d] border-emerald-200'],
    };
@endphp

<div class="flex-1 flex flex-col gap-3 min-h-0">

    <!-- 1. الشريط العلوي: الهوية + مؤشرات سريعة بالأيقونات + زر الإنشاء -->
    <div class="bg-white border border-slate-200 rounded-2xl p-3 px-5 flex flex-wrap items-center justify-between gap-3 shadow-xs shrink-0 select-none">
        <div class="flex items-center gap-3 flex-wrap">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-[#14532d] text-white flex items-center justify-center text-base shadow-xs">
                    <i class="fa-solid fa-stamp"></i>
                </div>
                <div>
                    <h1 class="text-sm font-black text-slate-900 leading-tight">مركز الاعتمادات</h1>
                    <p class="text-[11px] text-slate-500 font-bold">متابعة التوقيعات وسير المعاملات</p>
                </div>
            </div>

            <div class="h-7 w-px bg-slate-200 hidden md:block mx-1"></div>

            <!-- مؤشرات أيقونية سريعة -->
            <div class="flex items-center gap-2 flex-wrap">
                <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold">
                    <i class="fa-solid fa-hourglass-half"></i>
                    <span>قيد الانتظار:</span>
                    <span class="font-mono font-black">{{ $pendingCount }}</span>
                </div>
                <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-[#14532d] text-xs font-bold">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>معتمد:</span>
                    <span class="font-mono font-black">{{ $approvedCount }}</span>
                </div>
                @if($returnedCount > 0)
                <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                    <i class="fa-solid fa-rotate-left"></i>
                    <span>مرجع:</span>
                    <span class="font-mono font-black">{{ $returnedCount }}</span>
                </div>
                @endif
            </div>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            @if($canSwitchRole && $demoUsers->count() > 1)
            <form method="POST" action="{{ route('security.switch_role') }}" class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1" title="تبديل الحساب للمراجعة">
                @csrf
                <i class="fa-solid fa-user-gear text-[#14532d] text-xs"></i>
                <select name="user_id" onchange="this.form.submit()" class="bg-transparent text-[11px] font-bold text-slate-700 focus:outline-none cursor-pointer max-w-[190px]">
                    @foreach($demoUsers as $du)
                        @php $duRole = $du->roles->first()?->role_name ?? 'مستخدم'; @endphp
                        <option value="{{ $du->user_id }}" {{ ($currentUserId === $du->user_id) ? 'selected' : '' }}>
                            {{ $duRole }} — {{ $du->display_name_ar ?? $du->username }}
                        </option>
                    @endforeach
                </select>
            </form>
            @endif

            @if(!$canCreateTx)
                <span class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 border border-slate-200 text-xs font-bold flex items-center gap-1.5">
                    <i class="fa-solid fa-eye text-[11px]"></i> عرض فقط
                </span>
            @else
                <button type="button" onclick="document.getElementById('newWorkflowModal').classList.remove('hidden')"
                        class="bg-[#14532d] hover:bg-[#166534] text-white font-bold px-4 py-2 rounded-xl text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-plus"></i>
                    <span>معاملة جديدة</span>
                </button>
            @endif
        </div>
    </div>

    <!-- 2. مساحة العمل: قائمة المعاملات (يمين) + مسار الاعتماد البصري (يسار) -->
    <div class="flex-1 grid grid-cols-1 lg:grid-cols-12 gap-3 min-h-0">

        <!-- العمود الأيمن: قائمة المعاملات مع تبويبات فرز أيقونية -->
        <div class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl shadow-xs flex flex-col min-h-0 overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 p-2.5 px-3 flex items-center gap-1.5 flex-wrap shrink-0">
                <button type="button" onclick="filterWorkflowList('all', this)" class="wf-tab active-tab px-3 py-1.5 rounded-xl text-[11px] font-bold flex items-center gap-1.5 bg-[#14532d] text-white cursor-pointer transition">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>الكل ({{ $transactions->count() }})</span>
                </button>
                <button type="button" onclick="filterWorkflowList('pending', this)" class="wf-tab px-3 py-1.5 rounded-xl text-[11px] font-bold flex items-center gap-1.5 bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 cursor-pointer transition">
                    <i class="fa-solid fa-hourglass-half text-amber-600"></i>
                    <span>بانتظار ({{ $pendingCount }})</span>
                </button>
                <button type="button" onclick="filterWorkflowList('approved', this)" class="wf-tab px-3 py-1.5 rounded-xl text-[11px] font-bold flex items-center gap-1.5 bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 cursor-pointer transition">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    <span>معتمد ({{ $approvedCount }})</span>
                </button>
                <button type="button" onclick="filterWorkflowList('returned', this)" class="wf-tab px-3 py-1.5 rounded-xl text-[11px] font-bold flex items-center gap-1.5 bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 cursor-pointer transition">
                    <i class="fa-solid fa-rotate-left text-rose-600"></i>
                    <span>مرجع ({{ $returnedCount }})</span>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-slate-100 custom-scrollbar" id="workflowListContainer">
                @forelse($transactions as $tx)
                    @php
                        $badge = $tx->status_badge;
                        $tIcon = $typeIcon($tx->transaction_type);
                        $isSel = $activeTx && $activeTx->transaction_id === $tx->transaction_id;
                        $filterGroup = $tx->status === 'approved' ? 'approved' : ($tx->status === 'returned' ? 'returned' : 'pending');
                        $totalSteps = max(1, $tx->steps->count());
                        $doneSteps = $tx->steps->whereIn('action', ['submitted', 'confirmed'])->count();
                    @endphp
                    <a href="{{ route('workflow.index', ['tx' => $tx->transaction_id]) }}"
                       data-filter-group="{{ $filterGroup }}"
                       class="wf-item block p-3.5 px-4 transition hover:bg-slate-50 {{ $isSel ? 'bg-emerald-50/70 border-r-4 border-[#14532d]' : '' }}">
                        <div class="flex items-start gap-3">
                            <!-- أيقونة تعبيرية لنوع المعاملة -->
                            <div class="w-10 h-10 rounded-xl border {{ $tIcon['bg'] }} flex items-center justify-center text-sm shrink-0 mt-0.5">
                                <i class="fa-solid {{ $tIcon['icon'] }}"></i>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <span class="text-[11px] font-bold text-slate-500 truncate">{{ $tx->type_label }}</span>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $badge['bg'] }} {{ $badge['text'] }} {{ $badge['border'] }}">
                                        <i class="fa-solid {{ $badge['icon'] }} text-[9px]"></i>
                                        <span>{{ $badge['label'] }}</span>
                                    </span>
                                </div>

                                <h3 class="text-xs font-black text-slate-900 leading-snug mb-2 truncate" title="{{ $tx->title }}">{{ $tx->title }}</h3>

                                <!-- شريط تقدم مرئي مصغر -->
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-1 text-[11px] text-slate-500 truncate">
                                        <i class="fa-solid fa-building-columns text-slate-400 text-[10px]"></i>
                                        <span class="truncate">{{ $tx->department_name ?? 'غير محدد' }}</span>
                                    </div>

                                    <div class="flex items-center gap-1 shrink-0" title="تم إنجاز {{ $doneSteps }} من {{ $totalSteps }} مراحل">
                                        @foreach($tx->steps as $miniStep)
                                            @php
                                                $miniColor = in_array($miniStep->action, ['submitted', 'confirmed'], true)
                                                    ? 'bg-[#14532d]'
                                                    : ($miniStep->action === 'returned' ? 'bg-rose-500' : ($tx->current_step === $miniStep->step_number ? 'bg-amber-400 animate-pulse' : 'bg-slate-200'));
                                            @endphp
                                            <span class="w-4 h-1.5 rounded-full {{ $miniColor }}"></span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="p-10 text-center text-slate-400 text-xs flex flex-col items-center gap-2">
                        <i class="fa-solid fa-inbox text-2xl text-slate-300"></i>
                        <span>لا توجد معاملات مسجلة</span>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- العمود الأيسر: تفاصيل المعاملة + شريط الخطوات الأفقي + صندوق القرار -->
        <div class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl shadow-xs flex flex-col min-h-0 overflow-hidden">
            @if($activeTx)
                @php
                    $txBadge = $activeTx->status_badge;
                    $activeIcon = $typeIcon($activeTx->transaction_type);
                    $activeStepObj = $activeTx->steps->firstWhere('step_number', $activeTx->current_step);
                    $hasConfirmPerm = $isSuperAdmin || \App\Services\PermissionService::hasPerm('workflow.confirm');
                    $canActCurrentStep = $activeStepObj
                        && in_array($activeTx->status, ['pending_dept_head', 'pending_admin_manager', 'pending_sec_general'], true)
                        && $hasConfirmPerm
                        && ($isSuperAdmin || $currentRole === $activeStepObj->required_role);
                @endphp

                <!-- ترويسة المعاملة -->
                <div class="bg-slate-50 border-b border-slate-200 px-5 py-3.5 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl border {{ $activeIcon['bg'] }} flex items-center justify-center text-base shrink-0">
                            <i class="fa-solid {{ $activeIcon['icon'] }}"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 text-[11px] font-bold text-slate-500">
                                <span>{{ $activeTx->type_label }}</span>
                                <span>•</span>
                                <span class="font-mono text-slate-400">{{ $activeTx->transaction_code }}</span>
                            </div>
                            <h2 class="text-sm font-black text-slate-900 truncate">{{ $activeTx->title }}</h2>
                        </div>
                    </div>

                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black border shrink-0 {{ $txBadge['bg'] }} {{ $txBadge['text'] }} {{ $txBadge['border'] }}">
                        <i class="fa-solid {{ $txBadge['icon'] }}"></i>
                        <span>{{ $txBadge['label'] }}</span>
                    </span>
                </div>

                <div class="flex-1 overflow-y-auto p-5 space-y-5 custom-scrollbar">

                    <!-- 1. شريط المراحل الأفقي البصري (Horizontal Visual Stepper) -->
                    <div class="bg-slate-50/70 border border-slate-200 rounded-2xl p-4">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 relative">
                            @foreach($activeTx->steps as $step)
                                @php
                                    $isDone = in_array($step->action, ['submitted', 'confirmed'], true);
                                    $isReturned = ($step->action === 'returned');
                                    $isCurrent = ($activeTx->current_step === $step->step_number && !$isDone && !$isReturned);
                                @endphp
                                <div class="flex flex-col items-center text-center p-2.5 rounded-xl border transition {{ $isDone ? 'bg-emerald-50/70 border-emerald-200' : ($isCurrent ? 'bg-amber-50 border-amber-300 shadow-2xs' : ($isReturned ? 'bg-rose-50 border-rose-200' : 'bg-white border-slate-200 opacity-75')) }}">
                                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm mb-2 {{ $isDone ? 'bg-[#14532d] text-white' : ($isCurrent ? 'bg-amber-500 text-white animate-pulse' : ($isReturned ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-400')) }}">
                                        @if($isDone)
                                            <i class="fa-solid fa-check"></i>
                                        @elseif($isReturned)
                                            <i class="fa-solid fa-rotate-left"></i>
                                        @elseif($isCurrent)
                                            <i class="fa-solid fa-hourglass-half"></i>
                                        @else
                                            <i class="fa-solid fa-lock text-xs"></i>
                                        @endif
                                    </div>
                                    <span class="text-[11px] font-black text-slate-900 leading-tight mb-1">{{ $step->step_title }}</span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $isDone ? 'bg-emerald-100 text-[#14532d]' : ($isCurrent ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500') }}">
                                        {{ $step->required_role }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- 2. بطاقات البيانات الأساسية بالأيقونات -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-building-columns"></i>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-[10px] font-bold text-slate-400">الجهة</span>
                                <strong class="block text-slate-800 truncate">{{ $activeTx->department_name ?? '—' }}</strong>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-user-tie"></i>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-[10px] font-bold text-slate-400">مقدم الطلب</span>
                                <strong class="block text-slate-800 truncate">{{ $activeTx->created_by_name ?? '—' }}</strong>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-coins"></i>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-[10px] font-bold text-slate-400">المبلغ</span>
                                <strong class="block text-slate-800 font-mono truncate">{{ $activeTx->amount ? number_format($activeTx->amount, 0) . ' ر.ي' : '—' }}</strong>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-calendar-day"></i>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-[10px] font-bold text-slate-400">التاريخ</span>
                                <strong class="block text-slate-800 font-mono truncate">{{ $activeTx->created_at?->format('Y-m-d') }}</strong>
                            </div>
                        </div>
                    </div>

                    @if($activeTx->description)
                        <div class="p-3.5 rounded-xl bg-slate-50/70 border border-slate-200 text-xs text-slate-700 flex items-start gap-2.5">
                            <i class="fa-solid fa-align-right text-slate-400 mt-0.5"></i>
                            <p class="leading-relaxed">{{ $activeTx->description }}</p>
                        </div>
                    @endif

                    <!-- 3. منطقة الإجراء والقرار المباشر -->
                    @if($canActCurrentStep)
                        <form method="POST" action="{{ route('workflow.act', $activeTx->transaction_id) }}" class="p-4 bg-emerald-50/50 border-2 border-[#14532d]/20 rounded-2xl space-y-3">
                            @csrf
                            <div class="flex items-center gap-2 text-xs font-black text-[#14532d]">
                                <i class="fa-solid fa-signature text-sm"></i>
                                <span>قرارك مطلوب الآن: {{ $activeStepObj->step_title }}</span>
                            </div>

                            <textarea name="notes" id="wfActionNotes" rows="2" placeholder="اكتب ملاحظات الاعتماد (اختياري) أو سبب الإرجاع (مطلوب عند الإرجاع)..." class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-800 focus:border-[#14532d] focus:outline-none"></textarea>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <button type="submit" name="action_type" value="confirm" class="bg-[#14532d] hover:bg-[#166534] text-white font-bold px-5 py-2 rounded-xl text-xs transition flex items-center gap-2 shadow-xs cursor-pointer">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span>اعتماد وتمرير</span>
                                </button>
                                <button type="submit" name="action_type" value="return" onclick="if(!document.getElementById('wfActionNotes').value.trim()){alert('يرجى كتابة سبب الإرجاع للتعديل'); return false;}" class="bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 font-bold px-4 py-2 rounded-xl text-xs transition flex items-center gap-2 cursor-pointer">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>إرجاع للتعديل</span>
                                </button>
                            </div>
                        </form>
                    @elseif(in_array($activeTx->status, ['draft', 'returned'], true) && $canCreateTx)
                        <form method="POST" action="{{ route('workflow.act', $activeTx->transaction_id) }}" class="p-4 bg-amber-50/60 border border-amber-200 rounded-2xl flex flex-wrap items-center justify-between gap-3">
                            @csrf
                            <div class="flex items-center gap-2 text-xs font-bold text-amber-900">
                                <i class="fa-solid fa-paper-plane text-amber-600"></i>
                                <span>المعاملة جاهزة للإرسال إلى مسار الاعتماد</span>
                            </div>
                            <button type="submit" name="action_type" value="submit" class="bg-[#14532d] hover:bg-[#166534] text-white font-bold px-5 py-2 rounded-xl text-xs transition flex items-center gap-2 shadow-xs cursor-pointer">
                                <i class="fa-solid fa-paper-plane"></i>
                                <span>إرسال للاعتماد</span>
                            </button>
                        </form>
                    @elseif($activeTx->status === 'approved')
                        <div class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-bold text-[#14532d] flex items-center gap-2.5">
                            <i class="fa-solid fa-award text-base"></i>
                            <span>تم اعتماد هذه المعاملة نهائياً واستكمال جميع التوقيعات.</span>
                        </div>
                    @else
                        <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-600 flex items-center gap-2.5">
                            <i class="fa-solid fa-hourglass-half text-amber-600"></i>
                            <span>المعاملة بانتظار إجراء من: <strong class="text-slate-900">{{ $activeStepObj?->required_role }}</strong></span>
                        </div>
                    @endif

                    <!-- 4. سجل التوقيعات والملاحظات -->
                    <div>
                        <h3 class="text-xs font-black text-slate-800 flex items-center gap-2 mb-2.5">
                            <i class="fa-solid fa-clock-rotate-left text-[#14532d]"></i>
                            <span>سجل التوقيعات والملاحظات</span>
                        </h3>
                        <div class="space-y-2">
                            @foreach($activeTx->steps->where('action', '!=', 'pending') as $logStep)
                                <div class="p-3 rounded-xl border border-slate-200 bg-white flex items-center justify-between gap-3 text-xs">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 {{ $logStep->action === 'returned' ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-[#14532d]' }}">
                                            <i class="fa-solid {{ $logStep->action === 'returned' ? 'fa-rotate-left' : 'fa-user-check' }}"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 truncate">
                                                {{ $logStep->actor_name ?? $logStep->required_role }}
                                                <span class="text-slate-400 font-normal">({{ $logStep->step_title }})</span>
                                            </div>
                                            @if($logStep->notes)
                                                <p class="text-[11px] text-slate-500 truncate">{{ $logStep->notes }}</p>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="text-[11px] font-mono text-slate-400 shrink-0">{{ $logStep->acted_at?->format('Y-m-d H:i') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                </div>
            @else
                <div class="flex-1 flex flex-col items-center justify-center p-10 text-slate-400 text-xs gap-2">
                    <i class="fa-solid fa-hand-pointer text-3xl text-slate-300"></i>
                    <span>اختر معاملة من القائمة لعرض مسارها واتخاذ القرار</span>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- نافذة إضافة معاملة جديدة -->
<div id="newWorkflowModal" class="fixed inset-0 bg-black/50 backdrop-blur-xs z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white border border-slate-200 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
        <div class="bg-[#14532d] text-white p-4 px-5 flex items-center justify-between">
            <h3 class="text-sm font-black flex items-center gap-2">
                <i class="fa-solid fa-file-circle-plus"></i> معاملة اعتماد جديدة
            </h3>
            <button type="button" onclick="document.getElementById('newWorkflowModal').classList.add('hidden')" class="text-white/70 hover:text-white cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('workflow.store') }}" class="p-5 space-y-3.5 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-slate-800 mb-1">نوع المعاملة</label>
                <select name="transaction_type" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 font-bold">
                    <option value="missing_document">وثيقة ناقصة / أرشيف (تأكيد الموارد البشرية ثم إدارة النظام)</option>
                    <option value="academic_decision">قرار أكاديمي (تأكيد مدير عام الشؤون الأكاديمية)</option>
                    <option value="legal_decision">قرار شؤون قانونية (تأكيد الشؤون الإدارية / الأكاديمية)</option>
                    <option value="hourly_contract">عقد ساعات</option>
                    <option value="budget">بند موازنة</option>
                    <option value="decision">قرار إداري</option>
                    <option value="employee_update">تعديل بيانات كادر</option>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-800 mb-1">عنوان المعاملة *</label>
                <input type="text" name="title" required placeholder="أدخل عنوان المعاملة..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 font-bold">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">الجهة / القسم</label>
                    <input type="text" name="department_name" placeholder="مثال: كلية الهندسة" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-800 mb-1">المبلغ (إن وجد)</label>
                    <input type="number" name="amount" placeholder="0" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-800 mb-1">التفاصيل</label>
                <textarea name="description" rows="2" placeholder="وصف مختصر..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2"></textarea>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="submit" name="submit_mode" value="draft" class="px-4 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">حفظ كمسودة</button>
                <button type="submit" name="submit_mode" value="submit" class="px-5 py-2 rounded-xl bg-[#14532d] hover:bg-[#166534] text-white font-bold cursor-pointer">إرسال للاعتماد</button>
            </div>
        </form>
    </div>
</div>

<script>
function filterWorkflowList(group, btn) {
    document.querySelectorAll('.wf-tab').forEach(b => {
        b.classList.remove('bg-[#14532d]', 'text-white');
        b.classList.add('bg-white', 'border', 'border-slate-200', 'text-slate-600');
    });
    btn.classList.remove('bg-white', 'border', 'border-slate-200', 'text-slate-600');
    btn.classList.add('bg-[#14532d]', 'text-white');

    document.querySelectorAll('.wf-item').forEach(item => {
        item.style.display = (group === 'all' || item.dataset.filterGroup === group) ? '' : 'none';
    });
}
</script>
@endsection
