<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate('company.fleet.view', 'web');
        Permission::findOrCreate('company.fleet.manage', 'web');

        $rows = DB::table('user_module_grants')
            ->where('scope', 'company')
            ->where('module', 'supervision')
            ->get();

        foreach ($rows as $row) {
            $exists = DB::table('user_module_grants')
                ->where('user_id', $row->user_id)
                ->where('scope', $row->scope)
                ->where('scope_id', $row->scope_id)
                ->where('module', 'fleet')
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('user_module_grants')->insert([
                'user_id' => $row->user_id,
                'scope' => $row->scope,
                'scope_id' => $row->scope_id,
                'module' => 'fleet',
                'level' => $row->level,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $fleetGrants = DB::table('user_module_grants')
            ->where('scope', 'company')
            ->where('module', 'fleet')
            ->get();

        foreach ($fleetGrants as $grant) {
            $user = User::query()->find($grant->user_id);
            if ($user === null) {
                continue;
            }
            $user->givePermissionTo('company.fleet.view');
            if ($grant->level === 'manage') {
                $user->givePermissionTo('company.fleet.manage');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('user_module_grants')->where('module', 'fleet')->delete();
        Permission::query()->whereIn('name', ['company.fleet.view', 'company.fleet.manage'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
