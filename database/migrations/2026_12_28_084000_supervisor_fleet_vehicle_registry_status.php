<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supervisor_fleet_vehicles', function (Blueprint $table) {
            if (! Schema::hasColumn('supervisor_fleet_vehicles', 'displacement_cc')) {
                $table->unsignedSmallInteger('displacement_cc')->nullable()->after('type');
            }
            if (! Schema::hasColumn('supervisor_fleet_vehicles', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('displacement_cc');
            }
            if (! Schema::hasColumn('supervisor_fleet_vehicles', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('supervisor_fleet_vehicles', function (Blueprint $table) {
            foreach (['archived_at', 'is_active', 'displacement_cc'] as $column) {
                if (Schema::hasColumn('supervisor_fleet_vehicles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
