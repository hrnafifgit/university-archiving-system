<?php

namespace Database\Seeders;

use App\Models\AcademicRankHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CleanBkRankSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $bkRankIds = DB::table('academic_ranks')
                ->where('rank_code', 'BK')
                ->pluck('academic_rank_id');

            if ($bkRankIds->isEmpty()) {
                return;
            }

            $affectedEmployeeIds = AcademicRankHistory::whereIn('academic_rank_id', $bkRankIds)
                ->pluck('employee_id')
                ->unique();

            AcademicRankHistory::whereIn('academic_rank_id', $bkRankIds)->delete();

            foreach ($affectedEmployeeIds as $employeeId) {
                $hasCurrent = AcademicRankHistory::where('employee_id', $employeeId)
                    ->where('is_current', true)
                    ->exists();

                if (! $hasCurrent) {
                    $latest = AcademicRankHistory::where('employee_id', $employeeId)
                        ->orderByDesc('start_date')
                        ->first();

                    if ($latest) {
                        $latest->update([
                            'is_current' => true,
                            'end_date' => null,
                        ]);
                    }
                }
            }

            DB::table('academic_ranks')->whereIn('academic_rank_id', $bkRankIds)->delete();
        });
    }
}
