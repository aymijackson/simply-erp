<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every sidebar section (Procurement, Inventory, Sales, Finance, HRM,
 * Production, Projects, CRM, Documents, Reports) is gated by
 * canAccessModule($slug), which checks role_has_modules. That table had
 * NO admin UI anywhere - the only prior writes were two one-off
 * migrations hardcoding module grants for two specific legacy roles. Any
 * OTHER role (every custom role ever created through the Role management
 * UI, including ones already in production) got zero rows there, so its
 * entire module section stayed hidden in the sidebar no matter how many
 * permissions were granted underneath it.
 *
 * RoleController now derives module access automatically from granted
 * permissions going forward (permission prefixes already match module
 * slugs 1:1 - 'procurement.*' -> 'procurement', etc.) - this migration
 * applies that same derivation retroactively to every role that already
 * exists, so already-created roles don't stay broken until someone
 * re-saves them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $modules = DB::table('modules')->pluck('id', 'slug');

        $rolePermissions = DB::table('role_has_permissions as rhp')
            ->join('permissions as p', 'p.id', '=', 'rhp.permission_id')
            ->select('rhp.role_id', 'p.name')
            ->get()
            ->groupBy('role_id');

        $rows = [];

        foreach ($rolePermissions as $roleId => $permissions) {
            $slugs = $permissions->pluck('name')
                ->map(fn ($name) => explode('.', $name)[0] ?? null)
                ->filter()
                ->unique();

            foreach ($slugs as $slug) {
                if (isset($modules[$slug])) {
                    $rows[] = ['role_id' => $roleId, 'module_id' => $modules[$slug]];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('role_has_modules')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        // Irreversible by design - this only ever ADDS grants a role's own
        // permissions already justify; there's no prior state to restore.
    }
};
