

<?php $__env->startSection('title', 'جامعة إب — البيانات المرجعية والهيكل التنظيمي'); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 lg:overflow-hidden pb-2 lg:pb-0">
    <?php echo $__env->make('master_data.partials._sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <div class="flex-1 min-w-0 min-h-0 w-full flex flex-col lg:flex-row gap-1.5 lg:h-full lg:overflow-hidden">
        <div class="flex-1 min-w-0 min-h-0 flex flex-col lg:h-full lg:overflow-y-auto no-scrollbar">
            <?php echo $__env->make('master_data.partials._org_tree', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('master_data.partials._lookup_tables', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <?php echo $__env->make('master_data.partials._lookup_stats_panel', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>
</div>

<?php echo $__env->make('master_data.partials._modals', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
function switchMasterTab(tabKey) {
    document.querySelectorAll('[data-tab-panel]').forEach(panel => {
        panel.classList.toggle('hidden', panel.getAttribute('data-tab-panel') !== tabKey);
    });

    const mobileSelect = document.getElementById('md-mobile-tab-select');
    if (mobileSelect && mobileSelect.value !== tabKey) {
        mobileSelect.value = tabKey;
    }

    const collapsedLabel = document.getElementById('md-collapsed-label');
    document.querySelectorAll('[data-tab-btn]').forEach(btn => {
        const active = btn.getAttribute('data-tab-btn') === tabKey;
        const count = btn.querySelector('.md-sidebar-count');

        btn.classList.toggle('bg-primary', active);
        btn.classList.toggle('text-white', active);
        btn.classList.toggle('text-slate-700', !active);
        btn.classList.toggle('hover:bg-slate-50', !active);

        if (active && collapsedLabel) {
            collapsedLabel.textContent = btn.getAttribute('data-tab-label') || '';
        }

        if (count) {
            count.classList.toggle('bg-white/20', active);
            count.classList.toggle('text-white', active);
            count.classList.toggle('bg-slate-100', !active);
            count.classList.toggle('text-slate-500', !active);
        }
    });

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabKey);
    window.history.replaceState({}, '', url.toString());

    if (typeof updateLookupStatsPanel === 'function') {
        updateLookupStatsPanel(tabKey);
    }
}

function openEditModalFromBtn(btn, formId, modalId, fieldMap) {
    const form = document.getElementById(formId);
    const data = JSON.parse(btn.getAttribute('data-payload') || '{}');
    if (form) {
        form.action = btn.getAttribute('data-update-url');
    }

    Object.entries(fieldMap).forEach(([prop, inputId]) => {
        const el = document.getElementById(inputId);
        if (el) {
            if (el.type === 'checkbox') {
                el.checked = Boolean(data[prop]);
            } else {
                el.value = data[prop] ?? '';
            }
        }
    });

    openModal(modalId);
}

function openEditUnit(btn) {
    openEditModalFromBtn(btn, 'form-edit-unit', 'modal-edit-unit', {
        unit_name_ar: 'edit_unit_name_ar',
        unit_name_en: 'edit_unit_name_en',
        unit_code: 'edit_unit_code',
        unit_type: 'edit_unit_type',
        parent_unit_id: 'edit_unit_parent_id',
        is_active: 'edit_unit_is_active',
    });
}

function openEditStatus(btn) {
    const data = JSON.parse(btn.getAttribute('data-payload') || '{}');
    document.getElementById('form-edit-status').action = btn.getAttribute('data-update-url');
    document.getElementById('edit_status_code').value = data.status_code ?? '';
    document.getElementById('edit_status_name_ar').value = data.status_name_ar ?? '';
    document.getElementById('edit_status_name_en').value = data.status_name_en ?? '';
    document.getElementById('edit_status_is_active').value = data.is_active_status ? '1' : '0';
    openModal('modal-edit-status');
}

function openEditDecisionType(btn) {
    openEditModalFromBtn(btn, 'form-edit-decisiontype', 'modal-edit-decisiontype', {
        type_code: 'edit_decisiontype_code',
        type_name_ar: 'edit_decisiontype_name_ar',
        type_name_en: 'edit_decisiontype_name_en',
        requires_end_date: 'edit_decisiontype_requires_end_date',
        is_active: 'edit_decisiontype_is_active',
    });
}

function openEditSpecialization(btn) {
    const data = JSON.parse(btn.getAttribute('data-payload') || '{}');
    document.getElementById('form-edit-specialization').action = btn.getAttribute('data-update-url');
    document.getElementById('edit_spec_name_ar').value = data.specialization_name_ar ?? '';
    document.getElementById('edit_spec_name_en').value = data.specialization_name_en ?? '';
    document.getElementById('edit_spec_type').value = data.specialization_type ?? 'general';
    document.getElementById('edit_spec_parent_id').value = data.parent_specialization_id ?? '';
    document.getElementById('edit_spec_is_active').checked = data.is_active !== false;
    openModal('modal-edit-specialization');
}
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\master_data\index.blade.php ENDPATH**/ ?>