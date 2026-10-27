<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New permissions for the Sales Settings page - no migration in this
 * codebase has ever created permission rows before (every existing one
 * was added by hand through the Permissions admin page), but a migration
 * is the only way to make a new permission exist consistently across
 * local dev and production without a manual step on each environment.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            ['name' => 'sales.settings.view', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'sales.settings.edit', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // There's no Gate::before bypass for Super Admin/Administrator in
        // this app - they see every permission-gated page purely because
        // they're individually granted every permission that exists. A
        // brand new permission has to be explicitly added to them too, or
        // even Super Admin would get a 403 on the new Sales Settings page.
        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['sales.settings.view', 'sales.settings.edit'])
            ->pluck('id');

        $roleIds = DB::table('roles')
            ->whereIn('name', ['Super Admin', 'Administrator'])
            ->pluck('id');

        $rows = [];
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $rows[] = ['role_id' => $roleId, 'permission_id' => $permissionId];
            }
        }

        if (!empty($rows)) {
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', ['sales.settings.view', 'sales.settings.edit'])->delete();
    }
};
