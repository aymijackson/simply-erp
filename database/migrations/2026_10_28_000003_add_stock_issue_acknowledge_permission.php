<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            ['name' => 'inventory.stock.issues.acknowledge', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // No Gate::before bypass for Super Admin/Administrator in this app -
        // a brand new permission has to be explicitly added to them too.
        $permissionId = DB::table('permissions')->where('name', 'inventory.stock.issues.acknowledge')->value('id');

        $roleIds = DB::table('roles')->whereIn('name', ['Super Admin', 'Administrator'])->pluck('id');

        $rows = $roleIds->map(fn ($roleId) => ['role_id' => $roleId, 'permission_id' => $permissionId])->all();

        if (!empty($rows)) {
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'inventory.stock.issues.acknowledge')->delete();
    }
};
