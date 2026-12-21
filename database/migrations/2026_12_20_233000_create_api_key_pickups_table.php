<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_key_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_company_id')->constrained('security_companies')->cascadeOnDelete();
            $table->foreignId('api_integration_key_id')->constrained('api_integration_keys')->cascadeOnDelete();
            $table->unsignedBigInteger('wcodex_request_id')->nullable();
            $table->text('token_encrypted');
            $table->timestamp('revealed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('api_integration_keys', function (Blueprint $table) {
            $table->boolean('visible_to_company')->default(true)->after('token_hint');
        });
    }

    public function down(): void
    {
        Schema::table('api_integration_keys', function (Blueprint $table) {
            $table->dropColumn('visible_to_company');
        });
        Schema::dropIfExists('api_key_pickups');
    }
};
