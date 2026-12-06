@props(['chart'])

{{-- جدول مصغّر للتوزيعات المنحازة (مثلاً 490 مقابل 1) حيث لا تظهر الأعمدة الصغيرة في رسم شريطي --}}
@php
    $labels = $chart['labels'] ?? [];
    $data = $chart['data'] ?? [];
    $total = max(1, (int) ($chart['total'] ?? array_sum($data)));
@endphp

<div class="w-full overflow-hidden rounded-lg border border-slate-200">
    <table class="w-full text-xs">
        <thead class="bg-slate-50 text-slate-600">
            <tr>
                <th class="px-3 py-2 text-start font-semibold">الفئة</th>
                <th class="px-3 py-2 text-center font-semibold">العدد</th>
                <th class="px-3 py-2 text-center font-semibold">النسبة</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($labels as $i => $label)
                @php
                    $count = (int) ($data[$i] ?? 0);
                    $pct = ($count / $total) * 100;
                @endphp
                <tr>
                    <td class="px-3 py-2 font-semibold text-slate-800">{{ $label }}</td>
                    <td class="px-3 py-2 text-center font-bold text-slate-900"><bdi class="font-mono">{{ number_format($count) }}</bdi></td>
                    <td class="px-3 py-2 text-center text-slate-600"><bdi class="font-mono">{{ $pct >= 10 ? number_format($pct, 0) : number_format($pct, 1) }}%</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
