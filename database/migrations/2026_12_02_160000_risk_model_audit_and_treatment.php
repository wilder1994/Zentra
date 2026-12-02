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
            $table->decimal('closed_report_factor', 3, 2)->default(1)->after('color_critical');
            $table->date('last_reviewed_on')->nullable()->after('closed_report_factor');
            $table->date('next_review_on')->nullable()->after('last_reviewed_on');
            $table->string('treatment_inferior', 500)->default('Banda opcional. No tratar el puntaje como riesgo aceptable hasta definir el umbral bajo.')->after('next_review_on');
            $table->string('treatment_low', 500)->default('Vigilancia rutinaria del puesto y registro de la novedad.')->after('treatment_inferior');
            $table->string('treatment_medium', 500)->default('Reforzar la ronda y verificar el puesto durante el turno.')->after('treatment_low');
            $table->string('treatment_high', 500)->default('Intervenir el puesto, avisar al supervisor y dejar constancia del tratamiento.')->after('treatment_medium');
            $table->string('treatment_critical', 500)->default('Activar el protocolo de emergencia y escalar de inmediato a la empresa.')->after('treatment_high');
        });

        Schema::create('risk_model_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 40);
            $table->string('target_key', 80);
            $table->json('old_values');
            $table->json('new_values');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['security_company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_model_audit_logs');

        Schema::table('risk_model_parameters', function (Blueprint $table): void {
            $table->dropColumn([
                'closed_report_factor',
                'last_reviewed_on',
                'next_review_on',
                'treatment_inferior',
                'treatment_low',
                'treatment_medium',
                'treatment_high',
                'treatment_critical',
            ]);
        });
    }
};
