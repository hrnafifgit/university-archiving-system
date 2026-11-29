<?php

namespace App\Http\Requests;

use App\Rules\ValidFileSignature;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // بيانات الكادر الأساسية (جدول employees المشترك)
            'full_name_ar' => 'required|string|max:250',
            'employee_number' => 'nullable|string|max:50|unique:employees,employee_number',
            'national_id' => 'nullable|string|max:50|unique:employees,national_id',
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'phone_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:180',
            'date_of_birth' => 'nullable|date',
            'place_of_birth' => 'nullable|string|max:180',
            'first_appointment_date' => 'nullable|date',
            'initial_appointing_entity' => 'nullable|string|max:220',
            'exact_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'appointment_qual_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'approval_status' => 'nullable|in:pending,under_review,approved,rejected',
            'notes' => 'nullable|string|max:2000',
            'contract_notes' => 'nullable|string|max:1000',
            'staff_type' => 'required|in:academic,administrative,hourly,dual',

            // بيانات تفصيلية اختيارية تُستكمل عادة من ملف الكادر 360° (مُبقاة للتوافق والاستيراد)
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'unit_start_date' => 'nullable|date',

            // السجل الوظيفي (employment_records)
            'employment_status_id' => 'nullable|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'start_date' => 'nullable|date',
            'decision_number' => 'nullable|string|max:100',

            // بيانات المسار الأكاديمي (academic_staff + يتدرج_برتبة)
            'academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'academic_appointment_date' => 'nullable|date',
            'is_department_head' => 'nullable|boolean',
            'rank_histories' => 'nullable|array',
            'rank_histories.*.academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'rank_histories.*.start_date' => 'nullable|date',
            'rank_histories.*.end_date' => 'nullable|date',
            'rank_histories.*.is_current' => 'nullable|boolean',

            // بيانات المسار الإداري (administrative_staff)
            'admin_appointment_date' => 'nullable|date',
            'contract_type' => 'nullable|string|max:50',
            'grade_histories' => 'nullable|array',
            'grade_histories.*.job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'grade_histories.*.start_date' => 'nullable|date',
            'grade_histories.*.end_date' => 'nullable|date',
            'grade_histories.*.is_current' => 'nullable|boolean',

            // بيانات المتعاقد (hourly_contractors + عقد متعاقد contractor_contracts)
            'first_contract_date' => 'nullable|date',
            'job_classification' => 'nullable|string|max:30',
            'contract_number' => 'nullable|string|max:60',
            'wage_system' => 'nullable|in:hourly,monthly',
            'approved_wage' => 'nullable|numeric|min:0',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'contract_start_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',

            // كشف الراتب الأولي (payroll_records)
            'payroll_month' => 'nullable|string|max:20',
            'payroll_status_id' => 'nullable|exists:payroll_statuses,payroll_status_id',
            'payroll_job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'payroll_job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'payroll_notes' => 'nullable|string|max:1000',

            // المؤهلات العلمية (employee_qualifications 1:N)
            'qualifications' => 'nullable|array',
            'qualifications.*.qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qualifications.*.specialization_id' => 'nullable|exists:specializations,specialization_id',
            'qualifications.*.university_id' => 'nullable|exists:universities,university_id',
            'qualifications.*.country_id' => 'nullable|exists:countries,country_id',
            'qualifications.*.degree_title' => 'nullable|string|max:200',
            'qualifications.*.grade_or_gpa' => 'nullable|string|max:100',
            'qualifications.*.study_mode' => 'nullable|in:internal,external',
            'qualifications.*.graduation_date' => 'nullable|date',
            'qualifications.*.award_date' => 'nullable|date',
            'qualifications.*.verification_status' => 'nullable|in:unknown,verified,pending,rejected',
            'qualifications.*.is_highest_qualification' => 'nullable|boolean',
            'qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qual_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'degree_title' => 'nullable|string|max:200',
            'qual_title' => 'nullable|string|max:200',
            'graduation_date' => 'nullable|date',
            'graduation_year' => 'nullable|integer|min:1940|max:2100',
            'award_date' => 'nullable|date',
            'study_mode' => 'nullable|in:internal,external',
            'verification_status' => 'nullable|in:unknown,verified,pending,rejected',
            'university_id' => 'nullable|exists:universities,university_id',
            'university_name' => 'nullable|string|max:200',
            'country_id' => 'nullable|exists:countries,country_id',
            'grade_or_gpa' => 'nullable|string|max:100',

            // المرفقات والصور (documents)
            'photo_file' => ['nullable', 'image', 'max:10240', new ValidFileSignature(['jpg', 'jpeg', 'png'])],
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'document_type_id' => 'nullable|exists:document_types,document_type_id',
            'document_title' => 'nullable|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'documents' => 'nullable|array',
            'documents.*.document_type_id' => 'nullable|exists:document_types,document_type_id',
            'documents.*.document_title' => 'nullable|string|max:250',
            'documents.*.auto_link_number' => 'nullable|string|max:100',
            'documents.*.document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ];
    }
}
