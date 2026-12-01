<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Convenience data seed so an admin doesn't have to know to create a
 * "Safety & Compliance" category before attaching a safety certificate -
 * the Documents admin UI can still add more types later. One category +
 * two types per company, matching MeasurementTemplateTypesSeeder's
 * per-company loop convention.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $categoryId = DB::table('document_categories')->where('company_id', $companyId)->where('name', 'Safety & Compliance')->value('id');

            if (!$categoryId) {
                $categoryId = DB::table('document_categories')->insertGetId([
                    'company_id'  => $companyId,
                    'name'        => 'Safety & Compliance',
                    'code'        => 'SAFETY',
                    'description' => 'HSE certificates, permits and compliance documents.',
                    'is_active'   => true,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            foreach (['Safety Certificate', 'Permit to Work'] as $typeName) {
                $exists = DB::table('document_types')->where('company_id', $companyId)->where('name', $typeName)->exists();

                if (!$exists) {
                    DB::table('document_types')->insert([
                        'company_id'            => $companyId,
                        'category_id'           => $categoryId,
                        'name'                  => $typeName,
                        'code'                  => strtoupper(str_replace(' ', '_', $typeName)),
                        'requires_expiry_date'  => true,
                        'is_active'             => true,
                        'created_at'            => $now,
                        'updated_at'            => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('document_types')->whereIn('name', ['Safety Certificate', 'Permit to Work'])
            ->whereIn('category_id', DB::table('document_categories')->where('name', 'Safety & Compliance')->pluck('id'))
            ->delete();

        DB::table('document_categories')->where('name', 'Safety & Compliance')->delete();
    }
};
