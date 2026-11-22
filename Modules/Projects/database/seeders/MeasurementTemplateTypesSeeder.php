<?php

namespace Modules\Projects\database\seeders;

use Illuminate\Database\Seeder;
use App\Models\Company;
use Modules\Projects\Models\MeasurementTemplateType;

/**
 * Seeds the "Door Schedule" template, reproducing the THEKAN Service Door
 * Schedule reference document's columns verbatim - including its own
 * inconsistency (column headers say "(mm)", the General Notes boilerplate
 * says dimensions are in CM) - not corrected here, since that's the
 * source document's own wording and templates are now admin-editable if
 * the user wants to fix it themselves. One row per existing company;
 * run again (or duplicate via the admin UI) for any company added later.
 */
class MeasurementTemplateTypesSeeder extends Seeder
{
    public function run(): void
    {
        $columns = [
            ['key' => 'door_mark',        'label' => 'Door Mark',            'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => true,  'sort_order' => 0],
            ['key' => 'location_room',    'label' => 'Location / Room',      'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => true,  'sort_order' => 1],
            ['key' => 'door_type',        'label' => 'Door Type',            'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 2],
            ['key' => 'width',            'label' => 'Width',                'data_type' => 'number', 'unit' => 'mm',  'options' => null, 'is_required' => false, 'sort_order' => 3],
            ['key' => 'height',           'label' => 'Height',               'data_type' => 'number', 'unit' => 'mm',  'options' => null, 'is_required' => false, 'sort_order' => 4],
            ['key' => 'thickness',        'label' => 'Thickness',            'data_type' => 'number', 'unit' => 'mm',  'options' => null, 'is_required' => false, 'sort_order' => 5],
            ['key' => 'door_leaf_material', 'label' => 'Door Leaf Material', 'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 6],
            ['key' => 'frame_material',   'label' => 'Frame Material',       'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 7],
            ['key' => 'finish_colour',    'label' => 'Finish / Colour',      'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 8],
            ['key' => 'hardware',         'label' => 'Hardware / Ironmongery', 'data_type' => 'text', 'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 9],
            ['key' => 'fire_rating',      'label' => 'Fire Rating',          'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 10],
            ['key' => 'remarks',          'label' => 'Remarks',              'data_type' => 'text',   'unit' => null,  'options' => null, 'is_required' => false, 'sort_order' => 11],
        ];

        foreach (Company::all() as $company) {
            MeasurementTemplateType::firstOrCreate(
                ['company_id' => $company->id, 'name' => 'Door Schedule'],
                [
                    'description' => 'Architectural door schedule - record per-door measurements and specifications during a site visit.',
                    'columns'     => $columns,
                    'is_active'   => true,
                ]
            );
        }
    }
}
