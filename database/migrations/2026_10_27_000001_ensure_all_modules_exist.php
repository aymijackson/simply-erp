<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The `modules` table is plain CRUD data (managed via the Modules admin
 * page), not seeded anywhere - so when procurement/projects/documents/
 * reports were added to the codebase as real module-gated sections, some
 * environments (production) never got rows created for them, while others
 * (local dev) did. canAccessModule($slug) - which every sidebar section
 * checks - can never return true for a slug with no matching row, no
 * matter how many permissions a role has; this is what was silently
 * hiding Projects (and would equally hide Procurement/Documents/Reports)
 * in production regardless of the role_has_modules derivation fix in
 * RoleController, since there was nothing for it to match against.
 *
 * insertOrIgnore on slug makes this safe to run anywhere: environments
 * that already have a given module (by slug) get nothing changed.
 *
 * The 2026_10_26_000001 backfill (role_has_modules from permissions) ran
 * BEFORE these rows existed on an environment missing them, so any role
 * whose permissions only matched a missing module slug got skipped, not
 * just left for a future re-save. Re-running that same derivation here,
 * after the modules exist, closes that gap immediately rather than
 * depending on every affected role being manually re-saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        $modules = [
            ['name' => 'Inventory', 'slug' => 'inventory'],
            ['name' => 'CRM', 'slug' => 'crm'],
            ['name' => 'HRM', 'slug' => 'hrm'],
            ['name' => 'Production', 'slug' => 'production'],
            ['name' => 'Finance', 'slug' => 'finance'],
            ['name' => 'Sales', 'slug' => 'sales'],
            ['name' => 'Procurement', 'slug' => 'procurement'],
            ['name' => 'Projects', 'slug' => 'projects'],
            ['name' => 'Documents', 'slug' => 'documents'],
            ['name' => 'Reports', 'slug' => 'reports'],
        ];

        $existingSlugs = DB::table('modules')->pluck('slug')->all();

        $toInsert = array_values(array_filter(
            $modules,
            fn ($m) => !in_array($m['slug'], $existingSlugs, true)
        ));

        foreach ($toInsert as &$row) {
            $row['created_at'] = now();
            $row['updated_at'] = now();
        }

        if (!empty($toInsert)) {
            DB::table('modules')->insert($toInsert);
        }

        $this->backfillRoleHasModules();
    }

    private function backfillRoleHasModules(): void
    {
        $moduleIds = DB::table('modules')->pluck('id', 'slug');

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
                if (isset($moduleIds[$slug])) {
                    $rows[] = ['role_id' => $roleId, 'module_id' => $moduleIds[$slug]];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('role_has_modules')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        // Irreversible by design - this only ever adds modules the app's
        // own permission-prefix convention already requires; there's no
        // prior state to restore, and removing rows here could break
        // sidebar gating for roles that came to depend on them.
    }
};
