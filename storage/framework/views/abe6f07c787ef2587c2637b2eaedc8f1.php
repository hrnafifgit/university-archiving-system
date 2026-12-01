<?php $__env->startSection('title', 'جامعة إب - إصدار قرار إداري رسمي'); ?>

<?php $__env->startSection('content'); ?>
<div class="w-full max-w-[1200px] mx-auto flex-1 flex flex-col min-h-0">
    <form id="form-new-decision" method="POST" action="<?php echo e(route('decisions.store')); ?>" enctype="multipart/form-data" onsubmit="return validateNewDecisionEmployees()"
          class="bg-white border border-slate-200 rounded-xl shadow-xs flex-1 flex flex-col min-h-0 overflow-hidden">
        <?php echo csrf_field(); ?>

        
        <div class="bg-white border-b border-slate-200 px-4 py-2 flex items-center justify-between gap-2 shrink-0 select-none">
            <span class="font-extrabold text-sm text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-stamp text-primary"></i>
                <span>إصدار قرار</span>
            </span>

            <button type="submit"
                    title="حفظ القرار"
                    aria-label="حفظ القرار"
                    class="w-9 h-9 bg-primary hover:bg-primary-dark text-white rounded-lg transition flex items-center justify-center shadow-2xs cursor-pointer shrink-0">
                <i class="fa-solid fa-floppy-disk text-sm"></i>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-4 space-y-4 text-xs">
            <?php if($errors->any()): ?>
                <div class="bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-2.5 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5 pr-1 font-medium">
                        <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $err): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($err); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            <?php endif; ?>

            
            <div id="decision-emp-picker" class="bg-slate-50/50 border border-slate-200 rounded-xl p-3.5 space-y-2">
                <div class="flex items-center justify-between">
                    <label class="font-bold text-slate-700">الكوادر المعنية <span class="text-rose-600">*</span></label>
                    <span id="decision-emp-count" class="text-[11px] font-mono text-slate-500">0 محدد</span>
                </div>

                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    <input type="search"
                           id="decision-emp-search-input"
                           value=""
                           data-search-url="<?php echo e(route('employees.search')); ?>"
                           autocomplete="off"
                           placeholder="ابحث بالاسم أو الرقم الوظيفي..."
                           oninput="debouncedDecisionEmpSearch(this)"
                           onfocus="if(this.value.trim()!=='') debouncedDecisionEmpSearch(this)"
                           class="w-full bg-white border border-slate-300 pr-8 pl-3 py-2 text-xs focus:outline-none focus:border-primary font-medium rounded-lg">
                    <div id="decision-emp-search-results"
                         class="hidden absolute right-0 left-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-56 overflow-y-auto z-50 divide-y divide-slate-100">
                    </div>
                </div>

                <div id="decision-selected-employees" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                <p id="decision-emp-error" class="hidden text-[11px] text-rose-600 font-semibold">يرجى اختيار كادر واحد على الأقل.</p>
            </div>

            
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-bold text-slate-700">نوع القرار <span class="text-rose-600">*</span></label>
                        <button type="button" onclick="openQuickAdd('decision_type', 'new_dec_type_select', 'اسم نوع القرار:', 'إضافة نوع قرار')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-bold flex items-center gap-0.5 transition cursor-pointer" title="إضافة نوع قرار">
                            <i class="fa-solid fa-plus text-[9px]"></i>
                        </button>
                    </div>
                    <select name="decision_type_id" id="new_dec_type_select" required class="w-full bg-white border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-lg">
                        <?php $__currentLoopData = $decisionTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($dt->decision_type_id); ?>" <?php if(old('decision_type_id') == $dt->decision_type_id): echo 'selected'; endif; ?>><?php echo e($dt->type_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القرار</label>
                    <input type="text" value="<?php echo e($suggestedAnnualNumber ?? ''); ?>" disabled class="w-full bg-slate-100 border border-slate-300 p-2 text-xs text-slate-500 cursor-not-allowed font-mono font-medium rounded-lg">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">الرقم السنوي</label>
                    <input type="text" value="<?php echo e(explode('-', $suggestedAnnualNumber ?? '')[1] ?? ''); ?>" disabled class="w-full bg-slate-100 border border-slate-300 p-2 text-xs text-slate-500 cursor-not-allowed font-mono rounded-lg">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">السنة</label>
                    <input type="number" value="<?php echo e(date('Y')); ?>" disabled class="w-full bg-slate-100 border border-slate-300 p-2 text-xs text-slate-500 cursor-not-allowed font-mono rounded-lg">
                </div>
            </div>

            
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الإصدار <span class="text-rose-600">*</span></label>
                    <input type="date" name="issue_date" required value="<?php echo e(old('issue_date', date('Y-m-d'))); ?>" class="w-full bg-white border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ النفاذ <span class="text-rose-600">*</span></label>
                    <input type="date" name="effective_start_date" required value="<?php echo e(old('effective_start_date', date('Y-m-d'))); ?>" class="w-full bg-white border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الانتهاء</label>
                    <input type="date" name="effective_end_date" value="<?php echo e(old('effective_end_date')); ?>" class="w-full bg-white border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">حالة السريان <span class="text-rose-600">*</span></label>
                    <select name="is_valid" required class="w-full bg-white border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-lg">
                        <option value="1" <?php if(old('is_valid', '1') === '1'): echo 'selected'; endif; ?>>سارٍ</option>
                        <option value="0" <?php if(old('is_valid') === '0'): echo 'selected'; endif; ?>>غير سارٍ</option>
                    </select>
                </div>
            </div>

            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">بيان القرار</label>
                    <textarea name="statement" rows="3" class="w-full bg-white border border-slate-300 p-2.5 text-xs focus:outline-none focus:border-primary rounded-lg"><?php echo e(old('statement')); ?></textarea>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">الملاحظات</label>
                    <textarea name="notes" rows="3" class="w-full bg-white border border-slate-300 p-2.5 text-xs focus:outline-none focus:border-primary rounded-lg"><?php echo e(old('notes')); ?></textarea>
                </div>
            </div>

            <div class="max-w-md">
                <label class="block font-bold mb-1 text-slate-700">وثيقة القرار</label>
                <input type="file" name="decision_file" accept="application/pdf,image/*" class="w-full bg-white border border-slate-300 p-1.5 text-xs file:py-1 file:px-3 file:ml-2 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs rounded-lg">
            </div>
        </div>
    </form>
</div>

<script>
    var decisionEmpTimer = null;
    var decisionEmpAbort = null;
    var selectedDecisionEmployees = new Map();

    function debouncedDecisionEmpSearch(input) {
        clearTimeout(decisionEmpTimer);
        const q = (input?.value || '').trim();
        const resultsEl = document.getElementById('decision-emp-search-results');
        if (!resultsEl) return;
        if (q === '') {
            resultsEl.classList.add('hidden');
            resultsEl.innerHTML = '';
            return;
        }
        decisionEmpTimer = setTimeout(() => fetchDecisionEmpResults(input, q), 200);
    }

    async function fetchDecisionEmpResults(input, q) {
        const resultsEl = document.getElementById('decision-emp-search-results');
        const searchUrl = input?.dataset.searchUrl;
        if (!resultsEl || !searchUrl) return;

        if (decisionEmpAbort) decisionEmpAbort.abort();
        decisionEmpAbort = new AbortController();

        try {
            const url = new URL(searchUrl, window.location.origin);
            url.searchParams.set('q', q);
            const res = await fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: decisionEmpAbort.signal,
            });
            if (!res.ok) return;
            const items = await res.json();
            renderDecisionEmpResults(resultsEl, items);
        } catch (e) {
            if (e.name !== 'AbortError') resultsEl.classList.add('hidden');
        }
    }

    function renderDecisionEmpResults(resultsEl, items) {
        resultsEl.innerHTML = '';
        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-2 text-xs text-slate-400 text-center font-medium';
            empty.textContent = 'لا توجد نتائج مطابقة';
            resultsEl.appendChild(empty);
            resultsEl.classList.remove('hidden');
            return;
        }

        items.forEach(emp => {
            const already = selectedDecisionEmployees.has(emp.employee_id);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 transition flex items-center justify-between gap-2 cursor-pointer ' + (already ? 'bg-primary/5 text-primary' : '');

            const nameWrap = document.createElement('div');
            nameWrap.className = 'flex flex-wrap items-baseline gap-1.5 min-w-0';
            const nameSpan = document.createElement('span');
            nameSpan.className = 'font-bold text-slate-800';
            nameSpan.textContent = emp.full_name_ar || '';
            nameWrap.appendChild(nameSpan);

            if (emp.unit_name) {
                const unitSpan = document.createElement('span');
                unitSpan.className = 'text-[10.5px] font-normal text-slate-500';
                unitSpan.textContent = '(' + emp.unit_name + ')';
                nameWrap.appendChild(unitSpan);
            }
            btn.appendChild(nameWrap);

            const rightSpan = document.createElement('span');
            rightSpan.className = 'text-[10.5px] font-mono shrink-0 ' + (already ? 'text-primary font-bold' : 'text-slate-400');
            rightSpan.textContent = already ? '✓ مضاف' : (emp.employee_number || '');
            btn.appendChild(rightSpan);

            btn.addEventListener('click', () => {
                addDecisionEmployee(emp);
                const input = document.getElementById('decision-emp-search-input');
                if (input) {
                    input.value = '';
                    input.focus();
                }
                resultsEl.classList.add('hidden');
            });
            resultsEl.appendChild(btn);
        });

        resultsEl.classList.remove('hidden');
    }

    function addDecisionEmployee(emp) {
        if (!emp || !emp.employee_id || selectedDecisionEmployees.has(emp.employee_id)) return;
        selectedDecisionEmployees.set(emp.employee_id, emp);
        renderSelectedDecisionEmployees();
    }

    function removeDecisionEmployee(employeeId) {
        selectedDecisionEmployees.delete(employeeId);
        renderSelectedDecisionEmployees();
    }

    function renderSelectedDecisionEmployees() {
        const container = document.getElementById('decision-selected-employees');
        const countEl = document.getElementById('decision-emp-count');
        const errEl = document.getElementById('decision-emp-error');
        if (!container) return;

        container.innerHTML = '';
        selectedDecisionEmployees.forEach((emp, id) => {
            const chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-primary/10 border border-primary/25 text-primary text-[11px] font-bold';

            const label = document.createElement('span');
            label.textContent = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
            chip.appendChild(label);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'text-primary/70 hover:text-rose-600 font-bold cursor-pointer leading-none';
            removeBtn.innerHTML = '&times;';
            removeBtn.title = 'إزالة';
            removeBtn.addEventListener('click', () => removeDecisionEmployee(id));
            chip.appendChild(removeBtn);

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'employee_ids[]';
            hidden.value = id;
            chip.appendChild(hidden);

            container.appendChild(chip);
        });

        if (countEl) countEl.textContent = selectedDecisionEmployees.size + ' محدد';
        if (errEl && selectedDecisionEmployees.size > 0) errEl.classList.add('hidden');
    }

    function validateNewDecisionEmployees() {
        const errEl = document.getElementById('decision-emp-error');
        if (selectedDecisionEmployees.size === 0) {
            if (errEl) errEl.classList.remove('hidden');
            document.getElementById('decision-emp-search-input')?.focus();
            return false;
        }
        return true;
    }

    document.addEventListener('click', (e) => {
        const picker = document.getElementById('decision-emp-picker');
        const resultsEl = document.getElementById('decision-emp-search-results');
        if (picker && resultsEl && !picker.contains(e.target)) {
            resultsEl.classList.add('hidden');
        }
    });
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\decisions\create.blade.php ENDPATH**/ ?>