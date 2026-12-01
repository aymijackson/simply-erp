<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New standalone "HSE" (Health, Safety, Environment) module - Incident
 * Reports and Safety Inspections - following the same pattern as
 * 2026_11_08_000005_add_tasks_module_and_permissions.php.
 */
return new class extends Migration
{
    private function permissionNames(): array
    {
        return [
            'hse.incidents.view',
            'hse.incidents.create',
            'hse.incidents.edit',
            'hse.incidents.delete',
            'hse.inspections.view',
            'hse.inspections.create',
            'hse.inspections.edit',
            'hse.inspections.delete',
        ];
    }

    public function up(): void
    {
        $now = now();

        DB::table('modules')->insertOrIgnore([
            'name' => 'HSE',
            'slug' => 'hse',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissions = $this->permissionNames();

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

        $hseModuleId = DB::table('modules')->where('slug', 'hse')->value('id');
        if ($hseModuleId) {
            $roleModuleRows = [];
            foreach ($roleIds as $roleId) {
                $roleModuleRows[] = ['role_id' => $roleId, 'module_id' => $hseModuleId];
            }

            if (!empty($roleModuleRows)) {
                DB::table('role_has_modules')->insertOrIgnore($roleModuleRows);
            }
        }

        // Raw role_has_permissions inserts (instead of Role::givePermissionTo())
        // leave Spatie's cached permission list stale - see the Tasks module
        // migration this one mirrors.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', $this->permissionNames())->delete();
        DB::table('modules')->where('slug', 'hse')->delete();
    }
};
