<x-modal id="modal-new-evaluation" title="تسجيل / تحديث تقييم فصلي" icon="fa-solid fa-chart-line" iconClass="text-gold" headerClass="bg-primary text-white border-b border-primary-dark" maxWidth="max-w-md" :staticBackdrop="true">
    <form method="POST" action="{{ route('employees.evaluations.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-new-evaluation" class="p-3.5 sm:p-4 space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <x-form.input type="text" name="academic_year" id="eval_academic_year" label="العام الجامعي" required :value="date('Y').'-'.(date('Y')+1)" placeholder="2026-2027" class="font-mono" dir="ltr" />
            <x-form.select name="semester" id="eval_semester" label="الفصل الدراسي" required>
                <option value="1">الفصل الأول</option>
                <option value="2">الفصل الثاني</option>
            </x-form.select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <x-form.input type="number" name="performance_score" id="eval_performance_score" label="مستوى الأداء الوظيفي (%)" required min="0" max="100" step="0.5" placeholder="0 - 100" class="font-mono" dir="ltr" oninput="window.uasCalcEvalPreview && window.uasCalcEvalPreview()" />
            <x-form.input type="number" name="discipline_score" id="eval_discipline_score" label="مستوى الانضباط (%)" required min="0" max="100" step="0.5" placeholder="0 - 100" class="font-mono" dir="ltr" oninput="window.uasCalcEvalPreview && window.uasCalcEvalPreview()" />
        </div>

        <div id="eval-preview-bar" class="hidden bg-slate-50 border border-slate-200 rounded-md px-3 py-2 flex items-center justify-between text-compact">
            <span class="font-bold text-slate-600">المعدل العام المتوقع:</span>
            <span class="font-mono font-extrabold text-primary" id="eval-preview-avg" dir="ltr">—</span>
        </div>

        <div>
            <label for="eval_notes" class="block text-compact font-bold text-slate-700 mb-1">ملاحظات (اختياري)</label>
            <textarea name="notes" id="eval_notes" rows="2" maxlength="1000" placeholder="ملاحظات مختصرة حول الأداء أو الانضباط..." class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs focus:border-primary focus:ring-1 focus:ring-primary"></textarea>
        </div>

        <p class="text-2xs-plus text-slate-500 bg-slate-50 border border-slate-200 rounded px-2.5 py-1.5">
            إذا كان يوجد تقييم لنفس العام الجامعي والفصل، سيتم تحديثه تلقائياً بالنسبة الجديدة.
        </p>

        <x-modal-footer closeId="modal-new-evaluation" submitLabel="حفظ التقييم" submitIcon="fa-solid fa-check" />
    </form>
</x-modal>
<script nonce="{{ $cspNonce ?? '' }}">
    window.uasCalcEvalPreview = function () {
        var p = parseFloat(document.getElementById('eval_performance_score')?.value);
        var d = parseFloat(document.getElementById('eval_discipline_score')?.value);
        var bar = document.getElementById('eval-preview-bar');
        var avgEl = document.getElementById('eval-preview-avg');
        if (!bar || !avgEl) return;
        if (!isNaN(p) && !isNaN(d)) {
            var avg = ((Math.min(100, Math.max(0, p)) + Math.min(100, Math.max(0, d))) / 2).toFixed(1);
            var label = avg >= 90 ? 'ممتاز' : (avg >= 80 ? 'جيد جداً' : (avg >= 70 ? 'جيد' : (avg >= 60 ? 'مقبول' : 'ضعيف')));
            avgEl.textContent = avg + '% (' + label + ')';
            bar.classList.remove('hidden');
        } else {
            bar.classList.add('hidden');
        }
    };
</script>
