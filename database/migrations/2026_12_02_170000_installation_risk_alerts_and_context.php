<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_model_parameters', function (Blueprint $table): void {
            $table->boolean('alerts_enabled')->default(true)->after('treatment_critical');
        });

        Schema::table('installations', function (Blueprint $table): void {
            $table->string('critical_schedule', 20)->nullable()->after('longitude');
            $table->string('risk_context_notes', 500)->nullable()->after('critical_schedule');
            $table->string('last_risk_band', 20)->nullable()->after('risk_context_notes');
        });

        Schema::create('installation_risk_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installation_id')->constrained()->cascadeOnDelete();
            $table->string('previous_band', 20)->nullable();
            $table->string('new_band', 20);
            $table->decimal('r_final', 5, 1);
            $table->string('trigger_source', 20);
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['security_company_id', 'acknowledged_at'], 'risk_alerts_company_ack_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_risk_alerts');

        Schema::table('installations', function (Blueprint $table): void {
            $table->dropColumn(['critical_schedule', 'risk_context_notes', 'last_risk_band']);
        });

        Schema::table('risk_model_parameters', function (Blueprint $table): void {
            $table->dropColumn('alerts_enabled');
        });
    }
};
