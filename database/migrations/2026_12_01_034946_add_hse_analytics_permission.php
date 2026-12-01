<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Follow-up to 2026_12_01_033033_add_hse_module_and_permissions.php - one combined analytics permission for both Incidents and Inspections. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => 'hse.analytics.view',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', 'hse.analytics.view')->value('id');
        $roleIds = DB::table('roles')->whereIn('name', ['Super Admin', 'Administrator'])->pluck('id');

        $rows = [];
        foreach ($roleIds as $roleId) {
            $rows[] = ['role_id' => $roleId, 'permission_id' => $permissionId];
        }

        if (!empty($rows)) {
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'hse.analytics.view')->delete();
    }
};
