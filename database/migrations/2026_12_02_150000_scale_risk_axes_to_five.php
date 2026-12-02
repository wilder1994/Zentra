<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('observatory_crime_types')->get(['id', 'impacto', 'probabilidad']) as $row) {
            DB::table('observatory_crime_types')->where('id', $row->id)->update([
                'impacto' => $this->toFive((int) $row->impacto),
                'probabilidad' => $this->toFive((int) $row->probabilidad),
            ]);
        }

        foreach (DB::table('observatory_report_types')->get(['id', 'impacto', 'urgencia']) as $row) {
            DB::table('observatory_report_types')->where('id', $row->id)->update([
                'impacto' => $this->toFive((int) $row->impacto),
                'urgencia' => $this->toFive((int) $row->urgencia),
            ]);
        }
    }

    public function down(): void
    {
        // Los ejes 6–10 no se pueden reconstruir desde 1–5.
    }

    private function toFive(int $value): int
    {
        if ($value <= 5) {
            return max(1, $value);
        }

        return max(1, min(5, (int) round($value / 2)));
    }
};
