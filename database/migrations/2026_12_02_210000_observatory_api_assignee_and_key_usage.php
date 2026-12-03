<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observatory_events', function (Blueprint $table): void {
            $table->foreignId('assigned_to_user_id')
                ->nullable()
                ->after('closed_by_user_id')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::table('api_integration_keys', function (Blueprint $table): void {
            $table->timestamp('last_used_at')->nullable()->after('token_hint');
        });

        Schema::table('meta_conversations', function (Blueprint $table): void {
            $table->boolean('minor_treatment_accepted')->default(false)->after('is_adult');
        });
    }

    public function down(): void
    {
        Schema::table('meta_conversations', function (Blueprint $table): void {
            $table->dropColumn('minor_treatment_accepted');
        });

        Schema::table('api_integration_keys', function (Blueprint $table): void {
            $table->dropColumn('last_used_at');
        });

        Schema::table('observatory_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_to_user_id');
        });
    }
};
