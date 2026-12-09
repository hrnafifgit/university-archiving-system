@props([
    'employee',
    'variant' => 'pill',
])

@php
    $isAcad = $employee->isAcademic();
    $isAdmin = $employee->isAdministrative();
    $isHourly = $employee->isHourly();

    if ($isAcad && $isAdmin) {
        $label = $variant === 'compact' ? 'مزدوج' : 'أكاديمي وإداري';
        $icon = 'fa-solid fa-user-graduate text-gold';
        $cls = 'bg-amber-50 text-amber-950 border-gold/60';
    } elseif ($isAcad) {
        $label = 'أكاديمي';
        $icon = 'fa-solid fa-graduation-cap text-gold';
        $cls = 'bg-primary/5 text-primary border-primary/20';
    } elseif ($isAdmin) {
        $label = 'إداري';
        $icon = 'fa-solid fa-briefcase text-slate-600';
        $cls = 'bg-slate-100 text-slate-700 border-slate-200';
    } elseif ($isHourly) {
        $label = $variant === 'compact' ? 'بالساعة' : 'متعاقد بالساعة';
        $icon = 'fa-solid fa-clock text-slate-500';
        $cls = 'bg-slate-100 text-slate-600 border-slate-200';
    } else {
        $label = $variant === 'compact' ? 'غير مصنف' : 'غير محدد';
        $icon = null;
        $cls = 'bg-slate-100 text-slate-600 border-slate-200';
    }
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 px-2 py-0.5 rounded text-compact font-semibold border select-none {$cls}"]) }}>
    @if($variant === 'card' && $icon)
        <i class="{{ $icon }}"></i>
    @endif
    {{ $label }}
</span>
