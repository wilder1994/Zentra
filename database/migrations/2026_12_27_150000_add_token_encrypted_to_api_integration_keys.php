<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_integration_keys', function (Blueprint $table): void {
            $table->text('token_encrypted')->nullable()->after('token_hint');
        });
    }

    public function down(): void
    {
        Schema::table('api_integration_keys', function (Blueprint $table): void {
            $table->dropColumn('token_encrypted');
        });
    }
};
