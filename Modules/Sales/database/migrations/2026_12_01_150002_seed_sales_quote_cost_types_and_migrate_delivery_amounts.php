<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds every company with 3 starter cost types (Delivery/Installation
 * shown by default, matching current behaviour; Shipping and Clearance
 * added but optional, matching the user's ask), then migrates every
 * quote's existing non-zero delivery_installation_amount into a real
 * sales_quote_cost_lines row against that company's Delivery/
 * Installation type - no historical data is lost. The old column is
 * left in place (still read by sales_quote_templates' "load defaults"
 * flow - out of scope here) but new code stops writing to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $companyIds = DB::table('companies')->pluck('id');

        $deliveryTypeIdByCompany = [];

        foreach ($companyIds as $companyId) {
            $types = [
                ['name' => 'Delivery/Installation', 'is_default_included' => true, 'sort_order' => 0],
                ['name' => 'Shipping', 'is_default_included' => false, 'sort_order' => 1],
                ['name' => 'Clearance', 'is_default_included' => false, 'sort_order' => 2],
            ];

            foreach ($types as $type) {
                $id = DB::table('sales_quote_cost_types')->insertGetId([
                    'company_id' => $companyId,
                    'name' => $type['name'],
                    'is_default_included' => $type['is_default_included'],
                    'is_active' => true,
                    'sort_order' => $type['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($type['name'] === 'Delivery/Installation') {
                    $deliveryTypeIdByCompany[$companyId] = $id;
                }
            }
        }

        DB::table('sales_quotes')
            ->where('delivery_installation_amount', '>', 0)
            ->orderBy('id')
            ->get(['id', 'company_id', 'delivery_installation_amount'])
            ->each(function ($quote) use ($deliveryTypeIdByCompany, $now) {
                DB::table('sales_quote_cost_lines')->insert([
                    'sales_quote_id' => $quote->id,
                    'sales_quote_cost_type_id' => $deliveryTypeIdByCompany[$quote->company_id] ?? null,
                    'label' => 'Delivery/Installation',
                    'amount' => $quote->delivery_installation_amount,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        DB::table('sales_quote_cost_lines')->delete();
        DB::table('sales_quote_cost_types')->delete();
    }
};
