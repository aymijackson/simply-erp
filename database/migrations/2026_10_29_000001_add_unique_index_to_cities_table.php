<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Failsafe against duplicate cities: nothing previously stopped the same
 * city name being inserted twice under the same state. Before adding the
 * constraint, de-duplicate any pre-existing exact (name, state_id) pairs
 * - keeping the lowest id and re-pointing any city_id foreign keys to it
 * - or the migration would fail outright on data that already violates it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicateGroups = DB::table('cities')
            ->select('name', 'state_id', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('name', 'state_id')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicateGroups as $group) {
            $duplicateIds = DB::table('cities')
                ->where('name', $group->name)
                ->where('state_id', $group->state_id)
                ->where('id', '!=', $group->keep_id)
                ->pluck('id');

            if ($duplicateIds->isEmpty()) {
                continue;
            }

            // Re-point the two real FK references (confirmed via
            // information_schema.KEY_COLUMN_USAGE) at the row we're keeping.
            DB::table('customer_addresses')->whereIn('city_id', $duplicateIds)->update(['city_id' => $group->keep_id]);
            DB::table('supplier_addresses')->whereIn('city_id', $duplicateIds)->update(['city_id' => $group->keep_id]);

            DB::table('cities')->whereIn('id', $duplicateIds)->delete();
        }

        // name is varchar(255) in utf8mb4 (4 bytes/char) - a plain unique()
        // on (state_id, name) exceeds MySQL's 767-byte index key limit on
        // this table's row format. Index only the first 191 chars of name
        // (191*4=764 bytes, fits) - no two real city names in the same
        // state differ only after 191 characters, so this is still a
        // complete duplicate-prevention guarantee in practice.
        DB::statement('ALTER TABLE cities ADD UNIQUE KEY cities_state_id_name_unique (state_id, name(191))');
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropUnique('cities_state_id_name_unique');
        });
    }
};
