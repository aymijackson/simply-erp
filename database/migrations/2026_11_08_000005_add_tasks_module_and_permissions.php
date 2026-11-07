<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New standalone "Tasks" module (cross-module general/Work Order/CRM/
 * Procurement-taskable tasks) and its permission set, following the same
 * pattern as 2026_10_27_000002_add_sales_settings_permissions.php -
 * existing projects.tasks.* permissions are left completely untouched and
 * keep gating the Project-embedded tab exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('modules')->insertOrIgnore([
            'name' => 'Tasks',
            'slug' => 'tasks',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissions = [
            'tasks.view',
            'tasks.create',
            'tasks.edit',
            'tasks.delete',
            'tasks.assign',
            'tasks.confirm',
            'tasks.blockers.manage',
            'tasks.checklists.manage',
            'tasks.dependencies.manage',
            'tasks.time_logs.manage',
            'tasks.analytics.view',
        ];

        DB::table('permissions')->insertOrIgnore(array_map(
            fn ($name) => ['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            $permissions
        ));

        $permissionIds = DB::table('permissions')->whereIn('name', $permissions)->pluck('id');
        $roleIds = DB::table('roles')->whereIn('name', ['Super Admin', 'Administrator'])->pluck('id');

        $rolePermissionRows = [];
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $rolePermissionRows[] = ['role_id' => $roleId, 'permission_id' => $permissionId];
            }
        }

        if (!empty($rolePermissionRows)) {
            DB::table('role_has_permissions')->insertOrIgnore($rolePermissionRows);
        }

        $tasksModuleId = DB::table('modules')->where('slug', 'tasks')->value('id');
        if ($tasksModuleId) {
            $roleModuleRows = [];
            foreach ($roleIds as $roleId) {
                $roleModuleRows[] = ['role_id' => $roleId, 'module_id' => $tasksModuleId];
            }

            if (!empty($roleModuleRows)) {
                DB::table('role_has_modules')->insertOrIgnore($roleModuleRows);
            }
        }

        // Writing role_has_permissions via a raw DB insert (instead of
        // Role::givePermissionTo(), which auto-busts the cache on save)
        // leaves Spatie's cached permission list stale - $user->can() for
        // these permissions would keep returning false for up to the cache
        // TTL even though the grants above are already correct in the DB.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', [
            'tasks.view',
            'tasks.create',
            'tasks.edit',
            'tasks.delete',
            'tasks.assign',
            'tasks.confirm',
            'tasks.blockers.manage',
            'tasks.checklists.manage',
            'tasks.dependencies.manage',
            'tasks.time_logs.manage',
            'tasks.analytics.view',
        ])->delete();

        DB::table('modules')->where('slug', 'tasks')->delete();
    }
};
