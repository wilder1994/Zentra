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
        Schema::table('supervisor_fleet_vehicles', function (Blueprint $table) {
            $table->string('owner_type', 20)->default('company')->after('registered_by_user_id');
            $table->unsignedBigInteger('owner_id')->nullable()->after('owner_type');
            $table->index(['security_company_id', 'owner_type', 'owner_id'], 'sup_fleet_owner_idx');
        });

        DB::table('supervisor_fleet_vehicles')
            ->whereNull('owner_id')
            ->update([
                'owner_type' => 'company',
                'owner_id' => DB::raw('security_company_id'),
            ]);

        Schema::create('supervisor_fleet_vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supervisor_fleet_vehicle_id')
                ->constrained('supervisor_fleet_vehicles', 'id', 'sup_fleet_doc_vehicle_fk')
                ->cascadeOnDelete();
            $table->string('kind', 30);
            $table->date('expires_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->foreignId('uploaded_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'sup_fleet_doc_uploader_fk')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['supervisor_fleet_vehicle_id', 'kind'], 'sup_fleet_doc_kind_uidx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supervisor_fleet_vehicle_documents');

        Schema::table('supervisor_fleet_vehicles', function (Blueprint $table) {
            $table->dropIndex('sup_fleet_owner_idx');
            $table->dropColumn(['owner_type', 'owner_id']);
        });
    }
};
