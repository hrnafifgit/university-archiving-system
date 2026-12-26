@php
    $p = $academicStatement['personal'];
    $e = $academicStatement['employment'];
    $quals = $academicStatement['qualifications'];
    $rankHistories = $academicStatement['rank_histories'];
    $movements = $academicStatement['movements'];
    $activity = $academicStatement['activity'];
    $checklist = $academicStatement['checklist'];
    $review = $academicStatement['review'];

    $statementNumber = $academicStatement['statement_number'];
    $preparedDate = $academicStatement['prepared_date'];
    $hasYemenEmblem = $academicStatement['has_yemen_emblem'];
    $yemenEmblemUrl = $academicStatement['yemen_emblem_url'];

    $dots = '<span class="acad-dots">....................</span>';
    $dotsWide = '<span class="acad-dots">..............................</span>';
    $dateDots = '<span class="acad-dots" dir="ltr">....../....../..........</span>';
    $dateDotsShort = '<span class="acad-dots" dir="ltr">....../....../....</span>';
    $yearDots = '<span class="acad-dots">.........</span>';

    $genderDisplay = match ($p['gender']) {
        'male' => 'ذكر',
        'female' => 'أنثى',
        default => null,
    };

    $statusDisplay = match ($e['status_key']) {
        'active' => 'على رأس العمل',
        'seconded' => 'منتدب',
        'loaned' => 'معار',
        'leave' => 'إجازة',
        'dispatched' => 'مبتعث',
        'other' => filled($e['status_note']) ? $e['status_note'] : 'أخرى',
        default => null,
    };

    $fileStatusDisplay = match ($review['file_status']) {
        'complete' => 'مكتمل',
        'incomplete' => 'غير مكتمل',
        default => 'قيد الاستكمال',
    };

    $rankPadCount = max(0, 3 - count($rankHistories));
    $movementPadCount = max(0, 3 - count($movements));
@endphp

<div id="a4-paper" class="academic-statement-root shrink-0" dir="rtl">
    @foreach([1, 2] as $pageNum)
        <section class="academic-a4-page {{ $pageNum === 1 ? 'academic-page-break' : '' }}">
            <div class="academic-page-body">
                {{-- الترويسة الرسمية الموحدة في الصفحتين (div لتجنب إخفائها بقاعدة header في الطباعة العامة) --}}
                <div class="acad-header">
                    <div class="acad-header-right">
                        <div class="acad-brand-lockup">
                            <x-university-logo
                                class="acad-univ-logo"
                                imgClass="acad-univ-logo-img"
                                fallbackSize="text-2xl text-primary" />
                            <div class="acad-brand-text">
                                <div class="acad-brand-ar">جامعة إب</div>
                                <div class="acad-brand-en" dir="ltr">IBB UNIVERSITY</div>
                            </div>
                        </div>
                    </div>

                    <div class="acad-header-center">
                        @if($hasYemenEmblem && $yemenEmblemUrl)
                            <img src="{{ $yemenEmblemUrl }}" alt="شعار الجمهورية اليمنية" class="acad-emblem-img">
                        @endif
                    </div>

                    <div class="acad-header-left">
                        <div class="acad-meta-line">
                            <span>رقم البيان</span>
                            <span dir="ltr" class="font-mono">(&nbsp;{{ $statementNumber ?: '      ' }}&nbsp;)</span>
                        </div>
                        <div class="acad-meta-line">
                            <span>تاريخ إعداد البيان</span>
                            <span dir="ltr" class="font-mono">{{ $preparedDate }}</span>
                        </div>
                    </div>
                </div>

                <div class="acad-header-rule"></div>

                @if($pageNum === 1)
                    {{-- ==================== الصفحة الأولى ==================== --}}
                    <h1 class="acad-main-title">نموذج بيان حالة وظيفية وأكاديمية</h1>

                    {{-- أولاً : البيانات الشخصية --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">أولاً : البيانات الشخصية</h2>
                        <table class="acad-table acad-kv-table">
                            <tbody>
                                <tr>
                                    <td class="acad-label">الاسم الرباعي</td>
                                    <td class="acad-value acad-value-strong">{!! filled($p['full_name_ar']) ? e($p['full_name_ar']) : $dotsWide !!}</td>
                                    <td class="acad-label">الرقم الوظيفي</td>
                                    <td class="acad-value acad-mono">{!! filled($p['employee_number']) ? e($p['employee_number']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">الرقم الوطني</td>
                                    <td class="acad-value acad-mono">{!! filled($p['national_id']) ? e($p['national_id']) : $dotsWide !!}</td>
                                    <td class="acad-label">تاريخ الميلاد</td>
                                    <td class="acad-value acad-mono">{!! filled($p['date_of_birth']) ? '<span dir="ltr">'.e($p['date_of_birth']).'</span>' : $dateDots !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">النوع</td>
                                    <td class="acad-value acad-value-strong">{!! filled($genderDisplay) ? e($genderDisplay) : $dotsWide !!}</td>
                                    <td class="acad-label">الحالة الاجتماعية</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">رقم الهاتف</td>
                                    <td class="acad-value acad-mono">{!! filled($p['phone_number']) ? '<span dir="ltr">'.e($p['phone_number']).'</span>' : $dotsWide !!}</td>
                                    <td class="acad-label">البريد الإلكتروني</td>
                                    <td class="acad-value acad-mono">{!! filled($p['email']) ? '<span dir="ltr">'.e($p['email']).'</span>' : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">مكان الميلاد</td>
                                    <td class="acad-value">{!! filled($p['birth_place']) ? e($p['birth_place']) : $dotsWide !!}</td>
                                    <td class="acad-label">محل الإقامة</td>
                                    <td class="acad-value">{!! filled($p['address']) ? e($p['address']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">نوع الوثيقة الشخصية</td>
                                    <td class="acad-value">{!! filled($p['personal_doc_type']) ? e($p['personal_doc_type']) : $dotsWide !!}</td>
                                    <td class="acad-label">تاريخ صدورها</td>
                                    <td class="acad-value acad-mono">{!! filled($p['personal_doc_date']) ? '<span dir="ltr">'.e($p['personal_doc_date']).'</span>' : $dateDots !!}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- ثانياً : البيانات الوظيفية --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">ثانياً : البيانات الوظيفية</h2>
                        <table class="acad-table acad-kv-table">
                            <tbody>
                                <tr>
                                    <td class="acad-label">الكلية / المركز</td>
                                    <td class="acad-value">{!! filled($e['faculty']) ? e($e['faculty']) : $dotsWide !!}</td>
                                    <td class="acad-label">القسم العلمي</td>
                                    <td class="acad-value">{!! filled($e['department']) ? e($e['department']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">التخصص العام</td>
                                    <td class="acad-value">{!! filled($e['general_specialization']) ? e($e['general_specialization']) : $dotsWide !!}</td>
                                    <td class="acad-label">التخصص الدقيق</td>
                                    <td class="acad-value">{!! filled($e['exact_specialization']) ? e($e['exact_specialization']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">المسمى الوظيفي</td>
                                    <td class="acad-value">{!! filled($e['job_title']) ? e($e['job_title']) : $dotsWide !!}</td>
                                    <td class="acad-label">الدرجة الوظيفية</td>
                                    <td class="acad-value">{!! filled($e['job_grade']) ? e($e['job_grade']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">المرتبة الأكاديمية</td>
                                    <td class="acad-value acad-value-strong">{!! filled($e['academic_rank']) ? e($e['academic_rank']) : $dotsWide !!}</td>
                                    <td class="acad-label">تاريخ التعيين</td>
                                    <td class="acad-value acad-mono">{!! filled($e['appointment_date']) ? '<span dir="ltr">'.e($e['appointment_date']).'</span>' : $dateDots !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">رقم قرار التعيين</td>
                                    <td class="acad-value acad-mono">{!! filled($e['appointment_decision_number']) ? e($e['appointment_decision_number']) : $dotsWide !!}</td>
                                    <td class="acad-label">تاريخ القرار</td>
                                    <td class="acad-value acad-mono">{!! filled($e['appointment_decision_date']) ? '<span dir="ltr">'.e($e['appointment_decision_date']).'</span>' : $dateDots !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">جهة التعيين</td>
                                    <td class="acad-value">{!! filled($e['appointing_authority']) ? e($e['appointing_authority']) : $dotsWide !!}</td>
                                    <td class="acad-label">تاريخ المباشرة</td>
                                    <td class="acad-value acad-mono">{!! filled($e['commencement_date']) ? '<span dir="ltr">'.e($e['commencement_date']).'</span>' : $dateDots !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">الحالة الوظيفية</td>
                                    <td class="acad-value acad-value-strong">
                                        @if(filled($statusDisplay))
                                            <span class="acad-single-status">{{ $statusDisplay }}</span>
                                        @else
                                            {!! $dotsWide !!}
                                        @endif
                                    </td>
                                    <td class="acad-label">مقر العمل الفعلي</td>
                                    <td class="acad-value">{!! filled($e['actual_workplace']) ? e($e['actual_workplace']) : $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">تاريخ التقاعد</td>
                                    <td class="acad-value acad-mono">{!! filled($e['retirement_date']) ? '<span dir="ltr">'.e($e['retirement_date']).'</span>' : $dotsWide !!}</td>
                                    <td class="acad-label">سنوات الخدمة</td>
                                    <td class="acad-value">{!! filled($e['service_years']) ? e($e['service_years']) : $dotsWide !!}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- ثالثاً : المؤهلات العلمية --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">ثالثاً : المؤهلات العلمية</h2>
                        <table class="acad-table acad-grid-table">
                            <thead>
                                <tr>
                                    <th style="width: 14%;">المؤهل</th>
                                    <th style="width: 26%;">التخصص العام والدقيق</th>
                                    <th style="width: 22%;">الجامعة</th>
                                    <th style="width: 11%;">الدولة</th>
                                    <th style="width: 9%;">سنة<br>التخرج</th>
                                    <th style="width: 18%;">المعادلة / رقمها</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($quals as $qRow)
                                    @php $q = $qRow['qual']; @endphp
                                    <tr>
                                        <td class="acad-row-label">{{ $qRow['label'] }}</td>
                                        <td>{!! filled($q?->specialization?->specialization_name_ar) ? e($q->specialization->specialization_name_ar) : $dots !!}</td>
                                        <td>{!! filled($q?->university?->university_name_ar) ? e($q->university->university_name_ar) : $dots !!}</td>
                                        <td>{!! filled($q?->country?->country_name_ar) ? e($q->country->country_name_ar) : $yearDots !!}</td>
                                        <td class="acad-mono">{!! $q?->graduation_date ? e($q->graduation_date->format('Y')) : $yearDots !!}</td>
                                        <td>{!! filled($qRow['equivalency']) ? e($qRow['equivalency']) : $dots !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- رابعاً : المسار الأكاديمي والترقيات --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">رابعاً : المسار الأكاديمي والترقيات</h2>
                        <table class="acad-table acad-grid-table">
                            <thead>
                                <tr>
                                    <th style="width: 22%;">المرتبة الأكاديمية</th>
                                    <th style="width: 18%;">رقم قرار الترقية</th>
                                    <th style="width: 16%;">تاريخ القرار</th>
                                    <th style="width: 16%;">تاريخ الاستحقاق</th>
                                    <th style="width: 28%;">ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rankHistories as $rh)
                                    <tr>
                                        <td class="acad-value-strong">{!! filled($rh['rank_name']) ? e($rh['rank_name']) : $dots !!}</td>
                                        <td class="acad-mono">{!! filled($rh['decision_number']) ? e($rh['decision_number']) : $dots !!}</td>
                                        <td class="acad-mono">{!! filled($rh['decision_date']) ? '<span dir="ltr">'.e($rh['decision_date']).'</span>' : $dateDotsShort !!}</td>
                                        <td class="acad-mono">{!! filled($rh['entitlement_date']) ? '<span dir="ltr">'.e($rh['entitlement_date']).'</span>' : $dateDotsShort !!}</td>
                                        <td>{!! filled($rh['notes']) ? e($rh['notes']) : $dots !!}</td>
                                    </tr>
                                @endforeach
                                @for($i = 0; $i < $rankPadCount; $i++)
                                    <tr>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dateDotsShort !!}</td>
                                        <td>{!! $dateDotsShort !!}</td>
                                        <td>{!! $dots !!}</td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                @else
                    {{-- ==================== الصفحة الثانية ==================== --}}

                    {{-- خامساً : الإيفاد والإجازات والانتدابات والإعارات --}}
                    <div class="acad-section acad-section-first-p2">
                        <h2 class="acad-section-title">خامساً : الإيفاد والإجازات والانتدابات والإعارات</h2>
                        <table class="acad-table acad-grid-table">
                            <thead>
                                <tr>
                                    <th style="width: 18%;">نوع الإجراء</th>
                                    <th style="width: 16%;">الدولة / الجهة</th>
                                    <th style="width: 22%;">رقم القرار وتاريخه</th>
                                    <th style="width: 22%;">الفترة من – إلى</th>
                                    <th style="width: 22%;">الوضع الحالي / الملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($movements as $mv)
                                    <tr>
                                        <td class="acad-value-strong">{!! filled($mv['action_type']) ? e($mv['action_type']) : $dots !!}</td>
                                        <td>{!! filled($mv['country_entity']) ? e($mv['country_entity']) : $dots !!}</td>
                                        <td class="acad-mono">{!! filled($mv['decision_info']) ? e($mv['decision_info']) : $dots !!}</td>
                                        <td class="acad-mono">{!! filled($mv['period']) ? '<span dir="ltr">'.e($mv['period']).'</span>' : $dots !!}</td>
                                        <td>{!! filled($mv['status_notes']) ? e($mv['status_notes']) : $dots !!}</td>
                                    </tr>
                                @endforeach
                                @for($i = 0; $i < $movementPadCount; $i++)
                                    <tr>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dots !!}</td>
                                        <td>{!! $dots !!}</td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>

                    {{-- سادساً : النشاط العلمي والأكاديمي --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">سادساً : النشاط العلمي والأكاديمي</h2>
                        <table class="acad-table acad-kv-table">
                            <tbody>
                                <tr>
                                    <td class="acad-label">المقررات التي يدرسها</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                    <td class="acad-label">الفصل / العام الدراسي</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">الإشراف على الرسائل</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                    <td class="acad-label">عدد الرسائل</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">الأبحاث المنشورة</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                    <td class="acad-label">عدد الأبحاث</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">المؤتمرات والندوات</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                    <td class="acad-label">آخر مشاركة</td>
                                    <td class="acad-value">{!! $dotsWide !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">اللجان والمهام</td>
                                    <td class="acad-value">{!! filled($activity['committees']) ? e($activity['committees']) : $dotsWide !!}</td>
                                    <td class="acad-label">المناصب الإدارية</td>
                                    <td class="acad-value">{!! filled($activity['admin_positions']) ? e($activity['admin_positions']) : $dotsWide !!}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- سابعاً : الوثائق والمستندات المرفقة بالملف --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">سابعاً : الوثائق والمستندات المرفقة بالملف</h2>
                        <table class="acad-table acad-grid-table acad-checklist-table">
                            <thead>
                                <tr>
                                    <th style="width: 6%;">م</th>
                                    <th style="width: 34%;">اسم الوثيقة</th>
                                    <th style="width: 31%;">حالة الوثيقة</th>
                                    <th style="width: 29%;">ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($checklist as $item)
                                    <tr>
                                        <td class="acad-mono">{{ $item['index'] }}</td>
                                        <td class="acad-doc-name">{{ $item['label'] }}</td>
                                        <td>
                                            @if($item['is_present'])
                                                <span class="acad-doc-status is-present">{{ $item['present_label'] }}</span>
                                            @else
                                                <span class="acad-doc-status is-absent">{{ $item['absent_label'] }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if(filled($item['note']))
                                                <span class="acad-note-text">{{ $item['note'] }}</span>
                                                @if(! empty($item['preview_url']))
                                                    <a href="{{ $item['preview_url'] }}" target="_blank" class="acad-preview-link print:hidden" title="معاينة الوثيقة">
                                                        <i class="fa-solid fa-up-right-from-square"></i>
                                                    </a>
                                                @endif
                                            @else
                                                {!! $dots !!}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- ثامناً : نتيجة مراجعة الملف --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">ثامناً : نتيجة مراجعة الملف</h2>
                        <table class="acad-table acad-kv-table">
                            <tbody>
                                <tr>
                                    <td class="acad-label">حالة الملف</td>
                                    <td class="acad-value acad-value-strong">
                                        <span class="acad-file-status is-{{ $review['file_status'] }}">{{ $fileStatusDisplay }}</span>
                                    </td>
                                    <td class="acad-label">تاريخ المراجعة</td>
                                    <td class="acad-value acad-mono">{!! $dateDots !!}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">الوثائق الناقصة</td>
                                    <td class="acad-value">{!! filled($review['missing_items']) ? e($review['missing_items']) : $dotsWide !!}</td>
                                    <td class="acad-label">عددها</td>
                                    <td class="acad-value acad-mono">{{ $review['missing_count'] }}</td>
                                </tr>
                                <tr>
                                    <td class="acad-label">ملاحظات المختص</td>
                                    <td class="acad-value">{!! filled($review['specialist_notes']) ? e($review['specialist_notes']) : $dotsWide !!}</td>
                                    <td class="acad-label">رقم الأرشفة</td>
                                    <td class="acad-value acad-mono">{!! filled($review['archive_number']) ? e($review['archive_number']) : $dotsWide !!}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- تاسعاً : الإقرار والاعتماد --}}
                    <div class="acad-section">
                        <h2 class="acad-section-title">تاسعاً : الإقرار والاعتماد</h2>
                        <p class="acad-declaration">
                            أقر بأن البيانات الواردة في هذا البيان تمت مراجعتها وفق الوثائق المتاحة في الملف الوظيفي، وتتحمل الجهة المختصة مسؤولية التحقق من صحتها واعتمادها.
                        </p>
                        <table class="acad-table acad-sign-table">
                            <thead>
                                <tr>
                                    <th style="width: 25%;">إعداد المختص</th>
                                    <th style="width: 25%;">رئيس القسم العلمي</th>
                                    <th style="width: 25%;">عميد الكلية / المركز</th>
                                    <th style="width: 25%;">الإدارة العامة للشؤون الأكاديمية</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="acad-footer">
                نموذج داخلي لأغراض التوثيق وتحديث قاعدة بيانات أعضاء هيئة التدريس – جامعة إب
            </div>
        </section>
    @endforeach
</div>
