<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New sales.boqs.reverse permission - kept separate from sales.boqs.edit
 * since undoing an issued document is a bigger trust decision than
 * editing a draft (same reasoning `issue` itself reused .edit for, but
 * reverse shouldn't inherit that by accident).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => 'sales.boqs.reverse',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', 'sales.boqs.reverse')->value('id');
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
        DB::table('permissions')->where('name', 'sales.boqs.reverse')->delete();
    }
};
