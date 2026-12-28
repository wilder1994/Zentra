<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revoked_api_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('token_id')->index();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('security_company_id')->constrained('security_companies')->cascadeOnDelete();
            $table->string('reason', 40);
            $table->timestamp('revoked_at');
            $table->timestamps();
        });

        Schema::create('supervisor_shift_close_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supervisor_shift_id')->unique()->constrained('supervisor_shifts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('km_end')->nullable();
            $table->string('odometer_path')->nullable();
            $table->string('selfie_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supervisor_shift_close_drafts');
        Schema::dropIfExists('revoked_api_tokens');
    }
};
