<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $existing = DB::table('identity_document_types')->where('code', 'PPT')->first();

        if ($existing === null) {
            DB::table('identity_document_types')->insert([
                'code' => 'PPT',
                'name' => 'Permiso por Protección Temporal',
                'is_active' => true,
                'sort_order' => 25,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('identity_document_types')->where('code', 'PPT')->update([
            'name' => 'Permiso por Protección Temporal',
            'is_active' => true,
            'sort_order' => 25,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('identity_document_types')->where('code', 'PPT')->delete();
    }
};
