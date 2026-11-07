<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permanently deleting a product is a different risk level than the
 * existing soft-delete (gated only behind inventory.products.view, same
 * as everything else on that controller) - this is a dedicated, stricter
 * permission so it can be granted separately. Same pattern as
 * 2026_10_27_000002_add_sales_settings_permissions.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => 'inventory.products.force_delete',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', 'inventory.products.force_delete')->value('id');
        $roleIds = DB::table('roles')->whereIn('name', ['Super Admin', 'Administrator'])->pluck('id');

        $rows = $roleIds->map(fn ($roleId) => ['role_id' => $roleId, 'permission_id' => $permissionId])->all();

        if (!empty($rows)) {
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }

        // Writing role_has_permissions via a raw DB insert (instead of
        // Role::givePermissionTo(), which auto-busts the cache on save)
        // leaves Spatie's cached permission list stale - $user->can() for
        // this permission would keep returning false for up to the cache
        // TTL even though the grant above is already correct in the DB.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'inventory.products.force_delete')->delete();
    }
};
