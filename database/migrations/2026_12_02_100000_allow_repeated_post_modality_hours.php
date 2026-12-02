<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supervisor_post_modalities', function (Blueprint $table) {
            $table->dropUnique(['security_company_id', 'hours']);
            $table->string('name_key', 80)->default('')->after('name');
        });

        DB::table('supervisor_post_modalities')->orderBy('id')->each(function (object $row): void {
            $name = preg_replace('/\s+/u', ' ', trim((string) ($row->name ?? ''))) ?? '';
            DB::table('supervisor_post_modalities')->where('id', $row->id)->update([
                'name' => $name === '' ? null : $name,
                'name_key' => $name === '' ? '' : mb_strtolower($name),
            ]);
        });

        Schema::table('supervisor_post_modalities', function (Blueprint $table) {
            $table->unique(['security_company_id', 'hours', 'name_key'], 'spm_company_hours_name_unique');
        });

        Schema::table('supervisor_posts', function (Blueprint $table) {
            $table->foreignId('supervisor_post_modality_id')
                ->nullable()
                ->after('modality')
                ->constrained('supervisor_post_modalities')
                ->nullOnDelete();
        });

        DB::statement('
            UPDATE supervisor_posts p
            INNER JOIN clients c ON c.id = p.client_id
            SET p.supervisor_post_modality_id = (
                SELECT MIN(m.id)
                FROM supervisor_post_modalities m
                WHERE m.security_company_id = c.security_company_id
                  AND m.hours = p.modality
            )
            WHERE p.supervisor_post_modality_id IS NULL
        ');
    }

    public function down(): void
    {
        Schema::table('supervisor_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supervisor_post_modality_id');
        });

        Schema::table('supervisor_post_modalities', function (Blueprint $table) {
            $table->dropUnique('spm_company_hours_name_unique');
            $table->dropColumn('name_key');
            $table->unique(['security_company_id', 'hours']);
        });
    }
};
