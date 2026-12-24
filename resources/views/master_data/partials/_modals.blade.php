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
        if ($ql->level_order !== null) {
            $prereqOptions[$ql->qualification_level_id] = "{$ql->level_order} — {$ql->level_name_ar}";
        }
    }

    $countryOptions = ['' => '-- غير محددة --'];
    foreach ($countries ?? [] as $c) {
        $countryOptions[$c->country_id] = $c->country_name_ar;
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
                    ['type' => 'unit_tree', 'name' => 'parent_unit_id', 'editId' => 'edit_unit_parent_id', 'label' => 'يتبع للوحدة العليا', 'editEmptyLabel' => '-- مستوى جذري --'],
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
                ['fields' => [
                    ['type' => 'select', 'name' => 'min_qualification_level_id', 'editId' => 'edit_rank_min_qual', 'label' => 'أدنى مؤهل مطلوب', 'options' => $qualOptions],
                    ['type' => 'select', 'name' => 'max_qualification_level_id', 'editId' => 'edit_rank_max_qual', 'label' => 'أعلى مؤهل مسموح', 'options' => $qualOptions],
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
                    ['name' => 'grade_code', 'editId' => 'edit_grade_code', 'label' => 'الرمز (اختياري، مثل G1)', 'placeholder' => 'G1 (يُولد تلقائياً إن تُرك فارغاً)'],
                    ['name' => 'grade_name_ar', 'editId' => 'edit_grade_name_ar', 'label' => 'اسم الدرجة بالعربية', 'required' => true],
                ]],
            ],
        ],
        [
            'key' => 'status',
            'addTitle' => 'إضافة وضع حالي',
            'editTitle' => 'تعديل الوضع الحالي',
            'storeRoute' => 'master_data.statuses.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'status_name_ar', 'editId' => 'edit_status_name_ar', 'label' => 'اسم الوضع بالعربية', 'required' => true],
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
                    ['name' => 'is_required_by_default', 'editId' => 'edit_doctype_is_required', 'label' => 'وثيقة إلزامية افتراضياً', 'hiddenZero' => true],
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
                    ['name' => 'requires_end_date', 'editId' => 'edit_decisiontype_requires_end_date', 'label' => 'يتطلب تاريخ انتهاء سريان', 'hiddenZero' => true],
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
                    ['type' => 'select', 'name' => 'applicable_track', 'editId' => 'edit_quallevel_track', 'label' => 'المسار المسموح', 'required' => true, 'defaultSelected' => 'both', 'options' => \App\Models\QualificationLevel::TRACK_LABELS],
                    ['type' => 'number', 'name' => 'level_order', 'editId' => 'edit_quallevel_order', 'label' => 'الترتيب التصاعدي (فارغ = بدون تسلسل)', 'required' => false, 'min' => 1, 'max' => 50, 'placeholder' => 'اختياري'],
                ]],
                ['fields' => [['name' => 'level_name_ar', 'editId' => 'edit_quallevel_name_ar', 'label' => 'المستوى بالعربية', 'required' => true]]],
                ['fields' => [
                    ['type' => 'select', 'name' => 'prerequisite_level_id', 'editId' => 'edit_quallevel_prereq', 'label' => 'المؤهل المتطلب قبله (للمرتبة فقط)', 'options' => $prereqOptions],
                ]],
            ],
        ],
        [
            'key' => 'qualgrade',
            'addTitle' => 'إضافة تقدير علمي',
            'editTitle' => 'تعديل التقدير العلمي',
            'storeRoute' => 'master_data.qualgrades.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'grade_name_ar', 'editId' => 'edit_qualgrade_name_ar', 'label' => 'التقدير بالعربية', 'required' => true],
                    ['type' => 'number', 'name' => 'sort_order', 'editId' => 'edit_qualgrade_order', 'label' => 'الترتيب', 'defaultValue' => 1, 'min' => 0, 'max' => 100],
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
            'key' => 'governorate',
            'icon' => 'fa-solid fa-location-dot',
            'addTitle' => 'إضافة محافظة جديدة',
            'editTitle' => 'تعديل بيانات المحافظة',
            'storeRoute' => 'master_data.governorates.store',
            'rows' => [
                ['fields' => [
                    ['name' => 'name_ar', 'editId' => 'edit_gov_name_ar', 'label' => 'اسم المحافظة بالعربية', 'required' => true],
                    ['name' => 'country_id', 'editId' => 'edit_gov_country_id', 'label' => 'الدولة', 'type' => 'select', 'editEmptyLabel' => '-- غير محدد --', 'options' => ['' => '-- غير محدد --'] + collect($countries ?? [])->pluck('country_name_ar', 'country_id')->all()],
                ]],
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
        'decision_types' => 'decisiontype',
        'specializations' => 'specialization',
        'qualification_levels' => 'quallevel',
        'qualification_grades' => 'qualgrade',
        'countries' => 'country',
        'governorates' => 'governorate',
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
