<?php

namespace Modules\Projects\database\seeders;

use Illuminate\Database\Seeder;
use App\Models\Company;
use Modules\Projects\Models\MeasurementTemplateType;

/**
 * Seeds the "Door Schedule" template, harmonizing two real reference
 * documents the user supplied:
 * - "THEKAN Service Door Schedule Template" (blank) - door_mark,
 *   location_room, door_type, width/height/thickness(mm), door leaf/frame
 *   material, finish/colour, hardware, fire rating, remarks.
 * - "Governor's Door Schedule" (a real completed schedule) - adds qty,
 *   a long per-door finish/security description, Exterior/Interior
 *   preview photos per door, a floor/area grouping, and a decomposed
 *   swing-type/opening-direction/security-classification (that document
 *   crammed all three into one colour-coded "Remark" banner of free
 *   text - captured here as proper structured columns instead, so they
 *   stay filterable/consistent rather than another free-text blob).
 *
 * data_type "image" columns (exterior_preview/interior_preview) store an
 * uploaded photo's file path - see MeasurementScheduleController::saveRows().
 *
 * updateOrCreate (not firstOrCreate) so re-running this seeder refreshes
 * the harmonized column set on an already-seeded "Door Schedule" row -
 * per-row data in existing schedules is untouched either way (see
 * MeasurementTemplateTypeController::update()'s own documented caveat
 * about column edits not retroactively touching existing schedule rows).
 */
class MeasurementTemplateTypesSeeder extends Seeder
{
    public function run(): void
    {
        $columns = [
            ['key' => 'door_mark',           'label' => 'Door Mark',               'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => true,  'sort_order' => 0],
            ['key' => 'location_room',       'label' => 'Location / Room',         'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => true,  'sort_order' => 1],
            ['key' => 'area_section',        'label' => 'Area / Section',          'data_type' => 'select', 'unit' => null, 'options' => ['Exterior', 'Ground Floor Interior', 'First Floor Interior', 'Other'], 'is_required' => false, 'sort_order' => 2],
            ['key' => 'door_type',           'label' => 'Door Type',               'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 3],
            ['key' => 'door_classification', 'label' => 'Classification',          'data_type' => 'select', 'unit' => null, 'options' => ['Security Door / Bullet Proof', 'Regular Door', 'Fire Door', 'Other'], 'is_required' => false, 'sort_order' => 4],
            ['key' => 'swing_type',          'label' => 'Swing',                   'data_type' => 'select', 'unit' => null, 'options' => ['Single Swing', 'Double Swing', 'One and a Half Swing'], 'is_required' => false, 'sort_order' => 5],
            ['key' => 'opening_direction',   'label' => 'Opening Direction',       'data_type' => 'select', 'unit' => null, 'options' => ['Left', 'Right', 'N/A'], 'is_required' => false, 'sort_order' => 6],
            ['key' => 'width',               'label' => 'Width',                   'data_type' => 'number', 'unit' => 'mm', 'options' => null, 'is_required' => false, 'sort_order' => 7],
            ['key' => 'height',              'label' => 'Height',                  'data_type' => 'number', 'unit' => 'mm', 'options' => null, 'is_required' => false, 'sort_order' => 8],
            ['key' => 'thickness',           'label' => 'Thickness',               'data_type' => 'number', 'unit' => 'mm', 'options' => null, 'is_required' => false, 'sort_order' => 9],
            ['key' => 'door_leaf_material',  'label' => 'Door Leaf Material',      'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 10],
            ['key' => 'frame_material',      'label' => 'Frame Material',          'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 11],
            ['key' => 'finish_colour',       'label' => 'Finish / Colour',         'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 12],
            ['key' => 'hardware',            'label' => 'Hardware / Ironmongery',  'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 13],
            ['key' => 'fire_rating',         'label' => 'Fire Rating',             'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 14],
            ['key' => 'qty',                 'label' => 'Qty',                     'data_type' => 'number', 'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 15],
            ['key' => 'description',         'label' => 'Description',             'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 16],
            ['key' => 'exterior_preview',    'label' => 'Exterior Preview',        'data_type' => 'image',  'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 17],
            ['key' => 'interior_preview',    'label' => 'Interior Preview',        'data_type' => 'image',  'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 18],
            ['key' => 'remarks',             'label' => 'Remarks',                 'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 19],
            ['key' => 'review',              'label' => 'Review',                  'data_type' => 'text',   'unit' => null, 'options' => null, 'is_required' => false, 'sort_order' => 20],
        ];

        foreach (Company::all() as $company) {
            MeasurementTemplateType::updateOrCreate(
                ['company_id' => $company->id, 'name' => 'Door Schedule'],
                [
                    'description' => 'Architectural door schedule - record per-door measurements, specification and site photos during a visit or inspection.',
                    'columns'     => $columns,
                    'is_active'   => true,
                ]
            );
        }
    }
}
