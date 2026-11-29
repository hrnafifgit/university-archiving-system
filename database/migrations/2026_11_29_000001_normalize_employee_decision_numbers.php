<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $decisions = DB::table('employee_decisions')
                ->orderByRaw('COALESCE(issue_date, created_at) ASC')
                ->orderBy('created_at')
                ->orderBy('decision_id')
                ->get(['decision_id', 'decision_year', 'issue_date', 'created_at']);

            $counters = [];

            foreach ($decisions as $decision) {
                $year = $decision->decision_year;

                if (! $year && $decision->issue_date) {
                    $year = (int) date('Y', strtotime((string) $decision->issue_date));
                } elseif (! $year && $decision->created_at) {
                    $year = (int) date('Y', strtotime((string) $decision->created_at));
                }

                $year = (int) ($year ?: now()->year);

                $counters[$year] = ($counters[$year] ?? 0) + 1;
                $seq = $counters[$year];

                DB::table('employee_decisions')
                    ->where('decision_id', $decision->decision_id)
                    ->update([
                        'decision_year' => $year,
                        'annual_number' => (string) $seq,
                        'decision_number' => "{$year}-{$seq}",
                    ]);
            }
        });
    }

    public function down(): void
    {
        // لا يمكن التراجع عن إعادة ترقيم القرارات السابقة تلقائياً
    }
};
