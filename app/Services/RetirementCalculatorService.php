<?php

namespace App\Services;

use App\Models\Employee;
use App\Support\StaffConstants;
use Carbon\Carbon;

/**
 * خدمة احتساب التقاعد الأولي الموحدة وفق المادة (20) من قانون التأمينات والمعاشات رقم (25) لسنة 1991م.
 *
 * تطابق معادلات نموذج إكسل جامعة إب:
 * - سن التقاعد: 60 للذكر و55 للأنثى.
 * - تاريخ بلوغ السن: EDATE(date_of_birth, retirement_age * 12).
 * - تاريخ إكمال 35 سنة خدمة: EDATE(first_appointment_date, 35 * 12).
 * - التاريخ الأسبق: MIN(age_retirement_date, service_retirement_date).
 * - العمر وسنوات الخدمة بالسنوات الكاملة: DATEDIF(start, reference_date, "Y").
 */
class RetirementCalculatorService
{
    public const MALE_RETIREMENT_AGE = 60;

    public const FEMALE_RETIREMENT_AGE = 55;

    public const MANDATORY_SERVICE_YEARS = 35;

    public const ALERT_LEAD_DAYS = 90;

    public const STATUS_MISSING_DATA = 'بيانات ناقصة';

    public const STATUS_MISSING_REFERENCE = 'أدخل تاريخ المرجع';

    public const STATUS_CANNOT_CALCULATE = 'تعذر الحساب';

    public const STATUS_DUE_AUDIT = 'بلغ/تجاوز أحد الحدين - يلزم تدقيق';

    public const STATUS_NOT_DUE = 'لم يبلغ الحدين وفق المدخلات';

    public function retirementAgeForGender(?string $gender): ?int
    {
        $normalized = StaffConstants::normalizeGender($gender);

        return match ($normalized) {
            StaffConstants::GENDER_MALE => self::MALE_RETIREMENT_AGE,
            StaffConstants::GENDER_FEMALE => self::FEMALE_RETIREMENT_AGE,
            default => null,
        };
    }

    /**
     * @return array{
     *     reference_date: ?string,
     *     gender_normalized: ?string,
     *     retirement_age: ?int,
     *     date_of_birth: ?string,
     *     service_start_date: ?string,
     *     age_retirement_date: ?Carbon,
     *     service_retirement_date: ?Carbon,
     *     earliest_retirement_date: ?Carbon,
     *     trigger: ?string,
     *     trigger_label: ?string,
     *     age_years: ?int,
     *     service_years: ?int,
     *     has_missing_inputs: bool,
     *     is_due: ?bool,
     *     check_status: string
     * }
     */
    public function calculateForEmployee(Employee $employee, ?Carbon $referenceDate = null): array
    {
        return $this->calculate(
            gender: $employee->gender,
            dateOfBirth: $employee->date_of_birth,
            serviceStartDate: $employee->first_appointment_date,
            referenceDate: $referenceDate ?? now(),
        );
    }

    /**
     * @return array{
     *     reference_date: ?string,
     *     gender_normalized: ?string,
     *     retirement_age: ?int,
     *     date_of_birth: ?string,
     *     service_start_date: ?string,
     *     age_retirement_date: ?Carbon,
     *     service_retirement_date: ?Carbon,
     *     earliest_retirement_date: ?Carbon,
     *     trigger: ?string,
     *     trigger_label: ?string,
     *     age_years: ?int,
     *     service_years: ?int,
     *     has_missing_inputs: bool,
     *     is_due: ?bool,
     *     check_status: string
     * }
     */
    public function calculate(
        ?string $gender,
        ?Carbon $dateOfBirth,
        ?Carbon $serviceStartDate,
        ?Carbon $referenceDate = null,
    ): array {
        $genderNormalized = StaffConstants::normalizeGender($gender);
        $retirementAge = $this->retirementAgeForGender($gender);

        $dob = $dateOfBirth?->copy()->startOfDay();
        $serviceStart = $serviceStartDate?->copy()->startOfDay();
        $ref = $referenceDate?->copy()->startOfDay();

        $ageRetirementDate = ($dob !== null && $retirementAge !== null)
            ? $this->addYearsLikeEdate($dob, $retirementAge)
            : null;

        $serviceRetirementDate = $serviceStart !== null
            ? $this->addYearsLikeEdate($serviceStart, self::MANDATORY_SERVICE_YEARS)
            : null;

        $earliestDate = null;
        $trigger = null;
        if ($ageRetirementDate !== null && $serviceRetirementDate !== null) {
            if ($ageRetirementDate->equalTo($serviceRetirementDate)) {
                $earliestDate = $ageRetirementDate->copy();
                $trigger = 'both';
            } elseif ($ageRetirementDate->lt($serviceRetirementDate)) {
                $earliestDate = $ageRetirementDate->copy();
                $trigger = 'age';
            } else {
                $earliestDate = $serviceRetirementDate->copy();
                $trigger = 'service';
            }
        } elseif ($ageRetirementDate !== null) {
            $earliestDate = $ageRetirementDate->copy();
            $trigger = 'age';
        } elseif ($serviceRetirementDate !== null) {
            $earliestDate = $serviceRetirementDate->copy();
            $trigger = 'service';
        }

        $triggerLabel = match ($trigger) {
            'age' => "بلوغ سن {$retirementAge} سنة",
            'service' => 'إكمال '.self::MANDATORY_SERVICE_YEARS.' سنة خدمة',
            'both' => "بلوغ سن {$retirementAge} سنة وإكمال ".self::MANDATORY_SERVICE_YEARS.' سنة خدمة',
            default => null,
        };

        $ageYears = ($dob !== null && $ref !== null)
            ? $this->fullYearsBetween($dob, $ref)
            : null;

        $serviceYears = ($serviceStart !== null && $ref !== null)
            ? $this->fullYearsBetween($serviceStart, $ref)
            : null;

        $hasMissingInputs = ($genderNormalized === null || $dob === null || $serviceStart === null);
        $isDue = ($earliestDate !== null && $ref !== null) ? $earliestDate->lte($ref) : null;

        $checkStatus = match (true) {
            $hasMissingInputs => self::STATUS_MISSING_DATA,
            $ref === null => self::STATUS_MISSING_REFERENCE,
            $earliestDate === null => self::STATUS_CANNOT_CALCULATE,
            $isDue === true => self::STATUS_DUE_AUDIT,
            default => self::STATUS_NOT_DUE,
        };

        return [
            'reference_date' => $ref?->toDateString(),
            'gender_normalized' => $genderNormalized,
            'retirement_age' => $retirementAge,
            'date_of_birth' => $dob?->toDateString(),
            'service_start_date' => $serviceStart?->toDateString(),
            'age_retirement_date' => $ageRetirementDate,
            'service_retirement_date' => $serviceRetirementDate,
            'earliest_retirement_date' => $earliestDate,
            'trigger' => $trigger,
            'trigger_label' => $triggerLabel,
            'age_years' => $ageYears,
            'service_years' => $serviceYears,
            'has_missing_inputs' => $hasMissingInputs,
            'is_due' => $isDue,
            'check_status' => $checkStatus,
        ];
    }

    /**
     * مكافئ دالة EDATE(date, years * 12) في إكسل (معالجة آمنة ليوم 29 فبراير).
     */
    public function addYearsLikeEdate(Carbon $date, int $years): Carbon
    {
        return $date->copy()->startOfDay()->addMonthsNoOverflow($years * 12);
    }

    /**
     * مكافئ دالة DATEDIF(start, end, "Y") في إكسل (سنوات كاملة فقط بدون كسور).
     */
    public function fullYearsBetween(Carbon $start, Carbon $end): ?int
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();

        if ($startDay->gt($endDay)) {
            return null;
        }

        return (int) $startDay->diffInYears($endDay, false);
    }
}
