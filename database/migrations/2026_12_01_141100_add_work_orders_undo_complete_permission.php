<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New production.work_orders.undo_complete permission, kept separate
 * from .complete/.edit for the same reason sales.boqs.reverse was kept
 * separate from sales.boqs.edit - undoing a completed, GL-posted
 * document is a bigger trust decision than completing/editing one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => 'production.work_orders.undo_complete',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', 'production.work_orders.undo_complete')->value('id');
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
        DB::table('permissions')->where('name', 'production.work_orders.undo_complete')->delete();
    }
};
