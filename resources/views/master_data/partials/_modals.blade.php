@php
    $unitTypeOptionsAdd = [];
    $unitTypeOptionsEdit = [];
    foreach (($activeUnitTypes ?? $unitTypes ?? collect())->filter(fn ($ut) => $ut->effectiveScopeLevel() !== 'university') as $ut) {
        $unitTypeOptionsAdd[$ut->unit_type_id] = ['label' => $ut->type_name_ar, 'attr_map' => ['data-scope' => $ut->effectiveScopeLevel()]];
    }
    foreach (($unitTypes ?? collect()) as $ut) {
        $unitTypeOptionsEdit[$ut->unit_type_id] = ['label' => $ut->type_name_ar, 'attr_map' => ['data-scope' => $ut->effectiveScopeLevel()]];
    }
    $facultyTypeId = ($activeUnitTypes ?? $unitTypes ?? collect())
        ->first(fn ($ut) => $ut->effectiveScopeLevel() === 'faculty' && $ut->is_top_branch)?->unit_type_id;

    $parentUnitOptions = [];
    foreach ($allUnitHierarchyOptions ?? [] as $opt) {
        $parentUnitOptions[$opt['id']] = [
            'label' => $opt['depth'] === 1 ? $opt['name'] . ' (الجذر)' : $opt['indented_label'],
            'attr_map' => ['title' => $opt['full_path']],
        ];
    }

    $qualOptions = ['' => 'بدون اشتراط'];
    $prereqOptions = ['' => 'بدون متطلب'];
    foreach ($qualificationLevels ?? [] as $ql) {
        $qualOptions[$ql->qualification_level_id] = $ql->level_name_ar;
        $prereqOptions[$ql->qualification_level_id] = $ql->level_name_ar;
    }

    $countryOptions = ['' => '-- غير محددة --'];
    foreach ($countries ?? [] as $c) {
        $countryOptions[$c->country_id] = $c->country_name_ar;
    }

    $parentSpecOptions = ['' => '-- لا يوجد (رئيسي) --'];
    foreach ($generalSpecializations ?? [] as $ps) {
        $parentSpecOptions[$ps->specialization_id] = $ps->specialization_name_ar;
    }

    $unitTypeChecklist = [];
    foreach ($unitTypes ?? [] as $ut) {
        $unitTypeChecklist[] = ['value' => (string) $ut->unit_type_id, 'label' => $ut->type_name_ar];
    }

    $entityModalPairs = [
        [
            'key' => 'unit',
            'icon' => 'fa-solid fa-sitemap',
            'addTitle' => 'إضافة وحدة تنظيمية جديدة',
            'editTitle' => 'تعديل بيانات الوحدة التنظيمية',
            'addSubmitLabel' => 'حفظ الوحدة',
            'editSubmitLabel' => 'تحديث',
            'storeRoute' => 'master_data.units.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'unit_name_ar', 'editId' => 'edit_unit_name_ar', 'label' => 'اسم الوحدة بالعربية', 'required' => true],
                ]],
                ['fields' => [
                    ['type' => 'select', 'name' => 'unit_type_id', 'editId' => 'edit_unit_type_id', 'label' => 'نوع الوحدة', 'required' => true, 'options' => $unitTypeOptionsAdd, 'optionsEdit' => $unitTypeOptionsEdit, 'defaultSelected' => $facultyTypeId],
                ]],
                ['fields' => [
                    ['type' => 'select', 'name' => 'parent_unit_id', 'editId' => 'edit_unit_parent_id', 'label' => 'يتبع للوحدة العليا', 'options' => $parentUnitOptions, 'editEmptyLabel' => '-- مستوى جذري --'],
                ]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_unit_is_active', 'label' => 'وحدة تنظيمية نشطة ومفعلة', 'defaultChecked' => true, 'hiddenZero' => true],
                ]],
            ],
        ],
        [
            'key' => 'unittype',
            'icon' => 'fa-solid fa-tags',
            'addTitle' => 'إضافة نوع وحدة تنظيمية جديد',
            'editTitle' => 'تعديل نوع الوحدة التنظيمية',
            'addSubmitLabel' => 'حفظ النوع',
            'editSubmitLabel' => 'تحديث النوع',
            'storeRoute' => 'master_data.unit_types.store',
            'rows' => [
                ['fields' => [
                    ['type' => 'number', 'name' => 'sort_order', 'editId' => 'edit_unittype_sort_order', 'label' => 'الترتيب', 'defaultValue' => 10, 'min' => 0, 'max' => 999],
                ]],
                ['fields' => [
                    ['name' => 'type_name_ar', 'editId' => 'edit_unittype_name_ar', 'label' => 'الاسم بالعربية', 'required' => true, 'placeholder' => 'عمادة / شعبة...'],
                ]],
                ['fields' => [
                    [
                        'type' => 'select',
                        'name' => 'scope_level',
                        'editId' => 'edit_unittype_scope_level',
                        'label' => 'مستوى النطاق المكاني',
                        'defaultSelected' => 'department',
                        'options' => [
                            'university' => 'على مستوى الجامعة (الجذر)',
                            'faculty' => 'على مستوى كلية / مركز',
                            'department' => 'على مستوى قسم / وحدة فرعية',
                            'unit' => 'على مستوى وحدة مستقلة',
                        ],
                    ],
                ]],
                ['type' => 'checkboxes', 'wrapperClass' => 'pt-1', 'items' => [
                    ['name' => 'is_top_branch', 'editId' => 'edit_unittype_is_top_branch', 'label' => 'يُعد جهة عليا في الفلاتر والتقارير', 'hiddenZero' => true],
                    ['name' => 'is_scope_enabled', 'editId' => 'edit_unittype_is_scope_enabled', 'label' => 'مفعّل كخيار نطاق مكاني للأدوار والمستخدمين', 'hiddenZero' => true],
                    ['name' => 'is_active', 'editId' => 'edit_unittype_is_active', 'label' => 'مفعل', 'defaultChecked' => true, 'hiddenZero' => true],
                ]],
            ],
        ],
        [
            'key' => 'rank',
            'addTitle' => 'إضافة رتبة علمية جديدة',
            'editTitle' => 'تعديل الرتبة العلمية',
            'storeRoute' => 'master_data.ranks.store',
            'rows' => [
                ['fields' => [
                    ['type' => 'number', 'name' => 'rank_order', 'editId' => 'edit_rank_order', 'label' => 'الترتيب', 'required' => true, 'defaultValue' => 1],
                ]],
                ['fields' => [['name' => 'rank_name_ar', 'editId' => 'edit_rank_name_ar', 'label' => 'الاسم بالعربية', 'required' => true]]],
                ['fields' => [['type' => 'select', 'name' => 'min_qualification_level_id', 'editId' => 'edit_rank_min_qual', 'label' => 'أدنى مؤهل مطلوب', 'options' => $qualOptions]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_entry_rank', 'editId' => 'edit_rank_is_entry', 'label' => 'رتبة بدائية (يصح التعيين الأول عليها)', 'hiddenZero' => true],
                ]],
            ],
        ],
        [
            'key' => 'grade',
            'addTitle' => 'إضافة درجة وظيفية',
            'editTitle' => 'تعديل الدرجة الوظيفية',
            'storeRoute' => 'master_data.grades.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'grade_name_ar', 'editId' => 'edit_grade_name_ar', 'label' => 'اسم الدرجة بالعربية', 'required' => true],
                ]],
                ['fields' => [['name' => 'description', 'editId' => 'edit_grade_description', 'label' => 'الوصف']]],
            ],
        ],
        [
            'key' => 'status',
            'addTitle' => 'إضافة حالة وظيفية',
            'editTitle' => 'تعديل الحالة الوظيفية',
            'storeRoute' => 'master_data.statuses.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'status_name_ar', 'editId' => 'edit_status_name_ar', 'label' => 'اسم الحالة بالعربية', 'required' => true],
                ]],
                ['fields' => [['type' => 'select', 'name' => 'is_active_status', 'editId' => 'edit_status_is_active', 'label' => 'التصنيف الإحصائي', 'required' => true, 'options' => ['1' => 'على رأس العمل (نشط)', '0' => 'خارج رأس العمل / متوقف']]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'allows_active_payroll', 'editId' => 'edit_status_allows_payroll', 'label' => 'يسمح بصرف راتب نشط', 'defaultChecked' => true, 'hiddenZero' => true],
                ]],
            ],
        ],
        [
            'key' => 'doctype',
            'addTitle' => 'إضافة نوع وثيقة',
            'editTitle' => 'تعديل نوع الوثيقة',
            'storeRoute' => 'master_data.doctypes.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'type_name_ar', 'editId' => 'edit_doctype_name_ar', 'label' => 'الاسم بالعربية', 'required' => true],
                ]],
                ['fields' => [['type' => 'select', 'name' => 'applies_to', 'editId' => 'edit_doctype_applies_to', 'label' => 'النطاق', 'required' => true, 'options' => ['employee' => 'ملف الكادر', 'qualification' => 'المؤهل العلمي', 'decision' => 'القرارات الإدارية', 'employment' => 'التكليف الوظيفي', 'general' => 'عام']]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_required_by_default', 'editId' => 'edit_doctype_is_required', 'label' => 'وثيقة إلزامية افتراضياً'],
                    ['name' => 'is_active', 'editId' => 'edit_doctype_is_active', 'label' => 'نوع مفعل', 'defaultChecked' => true],
                ]],
            ],
        ],
        [
            'key' => 'jobtitle',
            'addTitle' => 'إضافة مسمى وظيفي',
            'editTitle' => 'تعديل المسمى الوظيفي',
            'storeRoute' => 'master_data.jobtitles.store',
            'rows' => [
                ['fields' => [['name' => 'title_name_ar', 'editId' => 'edit_jobtitle_name_ar', 'label' => 'المسمى بالعربية', 'required' => true]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_jobtitle_is_active', 'label' => 'مفعل', 'defaultChecked' => true],
                    ['name' => 'is_unique_per_unit', 'editId' => 'edit_jobtitle_is_unique', 'label' => 'منصب قيادي فريد لكل وحدة', 'hiddenZero' => true],
                ]],
            ],
            'checklist' => [
                'label' => 'أنواع الوحدات المسموحة (اختياري)',
                'name' => 'allowed_unit_type_ids[]',
                'editContainerId' => 'edit_jobtitle_unit_types',
                'editCheckboxClass' => 'edit-jt-ut-cb',
                'items' => $unitTypeChecklist,
            ],
        ],
        [
            'key' => 'position',
            'addTitle' => 'إضافة موقف وظيفي',
            'editTitle' => 'تعديل الموقف الوظيفي',
            'storeRoute' => 'master_data.positions.store',
            'rows' => [
                ['fields' => [['name' => 'position_name_ar', 'editId' => 'edit_position_name_ar', 'label' => 'الاسم بالعربية', 'required' => true]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_position_is_active', 'label' => 'مفعل', 'defaultChecked' => true],
                ]],
            ],
        ],
        [
            'key' => 'payrollstatus',
            'addTitle' => 'إضافة حالة كشف راتب',
            'editTitle' => 'تعديل حالة كشف الراتب',
            'storeRoute' => 'master_data.payroll_statuses.store',
            'rows' => [
                ['fields' => [['name' => 'status_name_ar', 'editId' => 'edit_ps_name_ar', 'label' => 'اسم الحالة', 'required' => true]]],
                ['fields' => [['type' => 'select', 'name' => 'scope', 'editId' => 'edit_ps_scope', 'label' => 'النطاق', 'required' => true, 'options' => ['all' => 'الجميع', 'academic' => 'أكاديمي', 'administrative' => 'إداري']]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_ps_is_active', 'label' => 'مفعل', 'defaultChecked' => true],
                    ['name' => 'is_active_disbursement', 'editId' => 'edit_ps_is_disbursement', 'label' => 'صرف راتب فعلي/مستمر', 'hiddenZero' => true],
                ]],
            ],
        ],
        [
            'key' => 'decisiontype',
            'addTitle' => 'إضافة نوع قرار إداري',
            'editTitle' => 'تعديل نوع القرار الإداري',
            'storeRoute' => 'master_data.decisiontypes.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'type_name_ar', 'editId' => 'edit_decisiontype_name_ar', 'label' => 'الاسم بالعربية', 'required' => true],
                ]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'requires_end_date', 'editId' => 'edit_decisiontype_requires_end_date', 'label' => 'يتطلب تاريخ انتهاء سريان'],
                    ['name' => 'is_active', 'editId' => 'edit_decisiontype_is_active', 'label' => 'مفعل', 'defaultChecked' => true],
                ]],
            ],
        ],
        [
            'key' => 'university',
            'addTitle' => 'إضافة جامعة جديدة',
            'editTitle' => 'تعديل بيانات الجامعة',
            'storeRoute' => 'master_data.universities.store',
            'rows' => [
                ['fields' => [['name' => 'university_name_ar', 'editId' => 'edit_university_name_ar', 'label' => 'اسم الجامعة', 'required' => true]]],
                ['fields' => [['type' => 'select', 'name' => 'country_id', 'editId' => 'edit_university_country_id', 'label' => 'الدولة', 'options' => $countryOptions]]],
            ],
        ],
        [
            'key' => 'specialization',
            'addTitle' => 'إضافة تخصص علمي',
            'editTitle' => 'تعديل التخصص العلمي',
            'storeRoute' => 'master_data.specializations.store',
            'rows' => [
                ['fields' => [['name' => 'specialization_name_ar', 'editId' => 'edit_spec_name_ar', 'label' => 'اسم التخصص بالعربية', 'required' => true]]],
                ['fields' => [
                    ['type' => 'select', 'name' => 'specialization_type', 'editId' => 'edit_spec_type', 'label' => 'النوع', 'required' => true, 'options' => ['general' => 'تخصص عام', 'sub' => 'تخصص دقيق']],
                    ['type' => 'select', 'name' => 'parent_specialization_id', 'editId' => 'edit_spec_parent_id', 'label' => 'التخصص الرئيسي', 'options' => $parentSpecOptions],
                ]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_spec_is_active', 'label' => 'مفعل', 'defaultChecked' => true],
                ]],
            ],
        ],
        [
            'key' => 'quallevel',
            'addTitle' => 'إضافة مستوى علمي',
            'editTitle' => 'تعديل المستوى العلمي',
            'storeRoute' => 'master_data.quallevels.store',
            'rows' => [
                ['fields' => [
                    ['type' => 'number', 'name' => 'level_order', 'editId' => 'edit_quallevel_order', 'label' => 'الترتيب', 'required' => true, 'defaultValue' => 1, 'min' => 1, 'max' => 50],
                ]],
                ['fields' => [['name' => 'level_name_ar', 'editId' => 'edit_quallevel_name_ar', 'label' => 'المستوى بالعربية', 'required' => true]]],
                ['fields' => [
                    ['type' => 'select', 'name' => 'prerequisite_level_id', 'editId' => 'edit_quallevel_prereq', 'label' => 'المؤهل المتطلب قبله', 'options' => $prereqOptions],
                    ['type' => 'number', 'name' => 'min_graduation_age', 'editId' => 'edit_quallevel_min_age', 'label' => 'أدنى عمر للتخرج', 'defaultValue' => 15, 'min' => 12, 'max' => 40],
                ]],
            ],
        ],
        [
            'key' => 'country',
            'icon' => 'fa-solid fa-earth-americas',
            'addTitle' => 'إضافة دولة جديدة',
            'editTitle' => 'تعديل بيانات الدولة',
            'storeRoute' => 'master_data.countries.store',
            'rows' => [
                ['fields' => [['name' => 'country_name_ar', 'editId' => 'edit_country_name_ar', 'label' => 'اسم الدولة بالعربية', 'required' => true]]],
            ],
        ],
        [
            'key' => 'appointingauthority',
            'icon' => 'fa-solid fa-building-user',
            'addTitle' => 'إضافة جهة تعيين جديدة',
            'editTitle' => 'تعديل جهة التعيين',
            'storeRoute' => 'master_data.appointing_authorities.store',
            'rows' => [
                ['fields' => [['name' => 'name_ar', 'editId' => 'edit_aa_name_ar', 'label' => 'اسم الجهة بالعربية', 'required' => true]]],
                ['type' => 'checkboxes', 'items' => [
                    ['name' => 'is_active', 'editId' => 'edit_aa_is_active', 'label' => 'جهة مفعلة', 'defaultChecked' => true, 'hiddenZero' => true],
                ]],
            ],
        ],
    ];
@endphp

@php
    $activeModalKeys = [
        'org_units' => 'unit',
        'unit_types' => 'unittype',
        'ranks' => 'rank',
        'grades' => 'grade',
        'statuses' => 'status',
        'doc_types' => 'doctype',
        'job_titles' => 'jobtitle',
        'job_positions' => 'position',
        'payroll_statuses' => 'payrollstatus',
        'decision_types' => 'decisiontype',
        'specializations' => 'specialization',
        'qualification_levels' => 'quallevel',
        'countries' => 'country',
        'appointing_authorities' => 'appointingauthority',
    ][$tab] ?? null;
    $activeModalKeys = match ($tab) {
        'countries' => ['country', 'university', 'quallevel'],
        default => $activeModalKeys ? [$activeModalKeys] : [],
    };
@endphp

@foreach($entityModalPairs as $modalDef)
    @if(in_array($modalDef['key'], $activeModalKeys, true))
        @include('master_data.partials._entity_modal_pair', $modalDef)
    @endif
@endforeach
