<?php

namespace Modules\Projects\database\seeders;

use Illuminate\Database\Seeder;
use App\Models\Company;
use Modules\Projects\Models\MeasurementTemplateType;

/**
 * Seeds the interior-design schedule template library - one row per
 * template per company (updateOrCreate on company_id+name, so reruns
 * refresh an already-seeded template's column set; per-row data in
 * existing schedules is untouched either way - see
 * MeasurementTemplateTypeController::update()'s own documented caveat
 * about column edits not retroactively touching existing schedule rows).
 *
 * "Door Schedule" harmonizes two real reference documents the user
 * originally supplied (see git history); the rest were added later to
 * cover the other schedule types an interior-design project typically
 * needs. Each template marks at most one `number` column
 * `is_qty_source` (read by MeasurementScheduleConversionController when
 * converting a schedule to a BoQ/Sales Quote line's quantity) and sets a
 * `default_uom` (the line's unit of measure on conversion).
 */
class MeasurementTemplateTypesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as $template) {
            foreach (Company::all() as $company) {
                MeasurementTemplateType::updateOrCreate(
                    ['company_id' => $company->id, 'name' => $template['name']],
                    [
                        'description' => $template['description'],
                        'columns'     => $template['columns'],
                        'default_uom' => $template['default_uom'],
                        'is_active'   => true,
                    ]
                );
            }
        }
    }

    private function templates(): array
    {
        return [
            $this->doorSchedule(),
            $this->windowSchedule(),
            $this->wallSchedule(),
            $this->flooringSchedule(),
            $this->ceilingSchedule(),
            $this->wallPaintSchedule(),
            $this->wallpaperCladdingSchedule(),
            $this->tileSchedule(),
            $this->wardrobeJoinerySchedule(),
            $this->lightingSchedule(),
            $this->plumbingFixtureSchedule(),
            $this->ironmongerySchedule(),
            $this->curtainBlindSchedule(),
        ];
    }

    private function cols(array $rows): array
    {
        foreach ($rows as $i => &$row) {
            $row['sort_order']    = $i;
            $row['unit']          = $row['unit'] ?? null;
            $row['options']       = $row['options'] ?? null;
            $row['is_required']   = $row['is_required'] ?? false;
            $row['is_qty_source'] = $row['is_qty_source'] ?? false;
        }

        return $rows;
    }

    private function doorSchedule(): array
    {
        return [
            'name' => 'Door Schedule',
            'description' => 'Architectural door schedule - record per-door measurements, specification and site photos during a visit or inspection.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'door_mark',           'label' => 'Door Mark',               'data_type' => 'text',   'is_required' => true],
                ['key' => 'location_room',       'label' => 'Location / Room',         'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',        'label' => 'Area / Section',          'data_type' => 'select', 'options' => ['Exterior', 'Ground Floor Interior', 'First Floor Interior', 'Other']],
                ['key' => 'door_type',           'label' => 'Door Type',               'data_type' => 'select', 'options' => ['Single Swing', 'Double Swing', 'One and a Half Swing', 'Sliding', 'Pocket Sliding', 'Bi-Fold / Folding', 'Pivot', 'Roller Shutter', 'Revolving', 'French', 'Dutch', 'Flush', 'Panel', 'Louvered', 'Other']],
                ['key' => 'door_classification', 'label' => 'Classification',          'data_type' => 'select', 'options' => ['Security Door / Bullet Proof', 'Regular Door', 'Fire Door', 'Other']],
                ['key' => 'swing_type',          'label' => 'Swing',                   'data_type' => 'select', 'options' => ['Single Swing', 'Double Swing', 'One and a Half Swing', 'N/A']],
                ['key' => 'opening_direction',   'label' => 'Opening Direction',       'data_type' => 'select', 'options' => ['Left', 'Right', 'N/A']],
                ['key' => 'width',               'label' => 'Width',                   'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'height',              'label' => 'Height',                  'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'thickness',           'label' => 'Thickness',               'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'door_leaf_material',  'label' => 'Door Leaf Material',      'data_type' => 'text'],
                ['key' => 'frame_material',      'label' => 'Frame Material',          'data_type' => 'text'],
                ['key' => 'finish_colour',       'label' => 'Finish / Colour',         'data_type' => 'text'],
                ['key' => 'hardware',            'label' => 'Hardware / Ironmongery',  'data_type' => 'text'],
                ['key' => 'fire_rating',         'label' => 'Fire Rating',             'data_type' => 'text'],
                ['key' => 'qty',                 'label' => 'Qty',                     'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'description',         'label' => 'Description',             'data_type' => 'text'],
                ['key' => 'exterior_preview',    'label' => 'Exterior Preview',        'data_type' => 'image'],
                ['key' => 'interior_preview',    'label' => 'Interior Preview',        'data_type' => 'image'],
                ['key' => 'remarks',             'label' => 'Remarks',                 'data_type' => 'text'],
                ['key' => 'review',              'label' => 'Review',                  'data_type' => 'text'],
            ]),
        ];
    }

    private function windowSchedule(): array
    {
        return [
            'name' => 'Window Schedule',
            'description' => 'Per-window measurements and specification - operation type, glazing, dimensions and site photos.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'window_mark',     'label' => 'Window Mark',       'data_type' => 'text',   'is_required' => true],
                ['key' => 'location_room',   'label' => 'Location / Room',   'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',    'label' => 'Area / Section',    'data_type' => 'select', 'options' => ['Exterior', 'Ground Floor Interior', 'First Floor Interior', 'Other']],
                ['key' => 'window_type',     'label' => 'Window Type',       'data_type' => 'text'],
                ['key' => 'operation_type',  'label' => 'Operation',         'data_type' => 'select', 'options' => ['Fixed', 'Casement', 'Sliding', 'Awning', 'Louvre', 'Other']],
                ['key' => 'frame_material',  'label' => 'Frame Material',    'data_type' => 'text'],
                ['key' => 'glazing_type',    'label' => 'Glazing Type',      'data_type' => 'select', 'options' => ['Single', 'Double', 'Laminated', 'Tinted', 'Other']],
                ['key' => 'glass_thickness', 'label' => 'Glass Thickness',   'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'width',           'label' => 'Width',             'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'height',          'label' => 'Height',            'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'grill_mesh',      'label' => 'Grill / Mesh',      'data_type' => 'text'],
                ['key' => 'finish_colour',   'label' => 'Finish / Colour',   'data_type' => 'text'],
                ['key' => 'qty',             'label' => 'Qty',               'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',         'label' => 'Remarks',           'data_type' => 'text'],
                ['key' => 'exterior_preview', 'label' => 'Exterior Preview', 'data_type' => 'image'],
                ['key' => 'interior_preview', 'label' => 'Interior Preview', 'data_type' => 'image'],
            ]),
        ];
    }

    private function wallSchedule(): array
    {
        return [
            'name' => 'Wall Schedule',
            'description' => 'Wall/partition construction schedule - type, material and dimensions (not finishes - see Wall Paint/Finish and Wallpaper/Cladding schedules).',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'wall_mark',      'label' => 'Wall Mark',            'data_type' => 'text',   'is_required' => true],
                ['key' => 'location_room',  'label' => 'Location / Room',      'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',   'label' => 'Area / Section',       'data_type' => 'select', 'options' => ['Exterior', 'Ground Floor Interior', 'First Floor Interior', 'Other']],
                ['key' => 'wall_type',      'label' => 'Wall Type',            'data_type' => 'select', 'options' => ['Partition', 'Load-Bearing', 'Curtain Wall', 'Other']],
                ['key' => 'material',       'label' => 'Material',             'data_type' => 'select', 'options' => ['Blockwork', 'Drywall / Gypsum', 'Glass', 'Timber', 'Other']],
                ['key' => 'thickness',      'label' => 'Thickness',            'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'length',         'label' => 'Length',               'data_type' => 'number', 'unit' => 'm'],
                ['key' => 'height',         'label' => 'Height',               'data_type' => 'number', 'unit' => 'm'],
                ['key' => 'finish_both_sides', 'label' => 'Finish (Both Sides)', 'data_type' => 'text'],
                ['key' => 'fire_rating',    'label' => 'Fire Rating',          'data_type' => 'text'],
                ['key' => 'acoustic_rating', 'label' => 'Acoustic Rating',     'data_type' => 'text'],
                ['key' => 'area_sqm',       'label' => 'Area',                 'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',        'label' => 'Remarks',              'data_type' => 'text'],
                ['key' => 'preview',        'label' => 'Preview',              'data_type' => 'image'],
            ]),
        ];
    }

    private function flooringSchedule(): array
    {
        return [
            'name' => 'Flooring Schedule',
            'description' => 'Floor finish schedule - finish type, material and area per room.',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'location_room',     'label' => 'Location / Room',  'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',      'label' => 'Area / Section',   'data_type' => 'select', 'options' => ['Ground Floor', 'First Floor', 'Exterior', 'Other']],
                ['key' => 'floor_finish_type', 'label' => 'Floor Finish Type', 'data_type' => 'select', 'options' => ['Tiles', 'Marble', 'Wood / Parquet', 'Vinyl', 'Carpet', 'Epoxy', 'Other']],
                ['key' => 'material',          'label' => 'Material',         'data_type' => 'text'],
                ['key' => 'pattern',           'label' => 'Pattern / Laying',  'data_type' => 'text'],
                ['key' => 'thickness',         'label' => 'Thickness',        'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'skirting',          'label' => 'Skirting',         'data_type' => 'text'],
                ['key' => 'underlayment',      'label' => 'Underlayment',     'data_type' => 'text'],
                ['key' => 'area_sqm',          'label' => 'Area',             'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',           'label' => 'Remarks',          'data_type' => 'text'],
                ['key' => 'preview',           'label' => 'Preview',          'data_type' => 'image'],
            ]),
        ];
    }

    private function ceilingSchedule(): array
    {
        return [
            'name' => 'Ceiling Schedule',
            'description' => 'Ceiling type and finish schedule per room/area.',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'location_room',   'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',    'label' => 'Area / Section',  'data_type' => 'select', 'options' => ['Ground Floor', 'First Floor', 'Other']],
                ['key' => 'ceiling_type',    'label' => 'Ceiling Type',    'data_type' => 'select', 'options' => ['Suspended', 'POP (Plaster of Paris)', 'Gypsum Board', 'Exposed', 'Other']],
                ['key' => 'material',        'label' => 'Material',        'data_type' => 'text'],
                ['key' => 'drop_height',     'label' => 'Drop Height',      'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'finish',          'label' => 'Finish',          'data_type' => 'text'],
                ['key' => 'lighting_cutouts', 'label' => 'Lighting Cutouts', 'data_type' => 'text'],
                ['key' => 'cove_moulding',   'label' => 'Cove / Moulding', 'data_type' => 'text'],
                ['key' => 'area_sqm',        'label' => 'Area',            'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',         'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',         'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function wallPaintSchedule(): array
    {
        return [
            'name' => 'Wall Paint / Finish Schedule',
            'description' => 'Paint/finish specification per wall surface - type, colour and coats.',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'location_room',   'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',    'label' => 'Area / Section',  'data_type' => 'select', 'options' => ['Interior', 'Exterior', 'Other']],
                ['key' => 'wall_surface',    'label' => 'Wall Surface',    'data_type' => 'text'],
                ['key' => 'paint_type',      'label' => 'Paint Type',      'data_type' => 'select', 'options' => ['Emulsion', 'Gloss', 'Satin', 'Textured', 'Other']],
                ['key' => 'colour_code',     'label' => 'Colour / Code',   'data_type' => 'text'],
                ['key' => 'brand',           'label' => 'Brand',           'data_type' => 'text'],
                ['key' => 'number_of_coats', 'label' => 'Number of Coats', 'data_type' => 'number'],
                ['key' => 'area_sqm',        'label' => 'Area',            'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',         'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',         'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function wallpaperCladdingSchedule(): array
    {
        return [
            'name' => 'Wallpaper / Wall Cladding Schedule',
            'description' => 'Decorative wall cladding/wallpaper schedule per surface.',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'location_room',  'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',   'label' => 'Area / Section',  'data_type' => 'select', 'options' => ['Interior', 'Exterior', 'Other']],
                ['key' => 'cladding_type',  'label' => 'Type',            'data_type' => 'select', 'options' => ['Wallpaper', 'Wood Panel', 'PVC Panel', 'Stone Veneer', 'Other']],
                ['key' => 'material',       'label' => 'Material',        'data_type' => 'text'],
                ['key' => 'pattern',        'label' => 'Pattern',         'data_type' => 'text'],
                ['key' => 'finish',         'label' => 'Finish',          'data_type' => 'text'],
                ['key' => 'area_sqm',       'label' => 'Area',            'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',        'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',        'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function tileSchedule(): array
    {
        return [
            'name' => 'Tile Schedule',
            'description' => 'Tiling schedule (floor/wall) - material, size and area per location.',
            'default_uom' => 'Sqm',
            'columns' => $this->cols([
                ['key' => 'location_room', 'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'area_section',  'label' => 'Area / Section',  'data_type' => 'select', 'options' => ['Floor', 'Wall', 'Other']],
                ['key' => 'tile_type',     'label' => 'Tile Type',       'data_type' => 'text'],
                ['key' => 'material',      'label' => 'Material',        'data_type' => 'select', 'options' => ['Ceramic', 'Porcelain', 'Marble', 'Granite', 'Mosaic', 'Other']],
                ['key' => 'size',          'label' => 'Size',            'data_type' => 'text'],
                ['key' => 'finish',        'label' => 'Finish',          'data_type' => 'select', 'options' => ['Matte', 'Glossy', 'Textured']],
                ['key' => 'pattern',       'label' => 'Pattern',         'data_type' => 'text'],
                ['key' => 'grout_colour',  'label' => 'Grout Colour',    'data_type' => 'text'],
                ['key' => 'area_sqm',      'label' => 'Area',            'data_type' => 'number', 'unit' => 'sqm', 'is_qty_source' => true],
                ['key' => 'remarks',       'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',       'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function wardrobeJoinerySchedule(): array
    {
        return [
            'name' => 'Wardrobe / Joinery Schedule',
            'description' => 'Built-in furniture/joinery schedule - wardrobes, cabinets, TV units etc.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'item_mark',        'label' => 'Item Mark',       'data_type' => 'text',   'is_required' => true],
                ['key' => 'location_room',    'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'item_type',        'label' => 'Item Type',       'data_type' => 'select', 'options' => ['Wardrobe', 'Kitchen Cabinet', 'TV Unit', 'Bookshelf', 'Vanity Unit', 'Other']],
                ['key' => 'width',            'label' => 'Width',           'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'height',           'label' => 'Height',          'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'depth',            'label' => 'Depth',           'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'carcass_material', 'label' => 'Carcass Material', 'data_type' => 'text'],
                ['key' => 'finish_colour',    'label' => 'Finish / Colour', 'data_type' => 'text'],
                ['key' => 'door_style',       'label' => 'Door Style',      'data_type' => 'text'],
                ['key' => 'hardware',         'label' => 'Hardware',        'data_type' => 'text'],
                ['key' => 'qty',              'label' => 'Qty',             'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',          'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',          'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function lightingSchedule(): array
    {
        return [
            'name' => 'Lighting Schedule',
            'description' => 'Light fixture schedule per room/location.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'location_room',       'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'fixture_type',        'label' => 'Fixture Type',    'data_type' => 'select', 'options' => ['Downlight', 'Pendant', 'Chandelier', 'Wall Sconce', 'Strip Light', 'Spotlight', 'Other']],
                ['key' => 'brand_model',         'label' => 'Brand / Model',   'data_type' => 'text'],
                ['key' => 'wattage',             'label' => 'Wattage',         'data_type' => 'number', 'unit' => 'W'],
                ['key' => 'colour_temperature',  'label' => 'Colour Temperature', 'data_type' => 'text'],
                ['key' => 'mounting_type',       'label' => 'Mounting Type',   'data_type' => 'text'],
                ['key' => 'control_type',        'label' => 'Control',         'data_type' => 'select', 'options' => ['Switch', 'Dimmer', 'Smart', 'Sensor']],
                ['key' => 'qty',                 'label' => 'Qty',             'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',             'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',             'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function plumbingFixtureSchedule(): array
    {
        return [
            'name' => 'Plumbing Fixture / Sanitary Ware Schedule',
            'description' => 'Sanitary ware and plumbing fixture schedule per room.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'location_room', 'label' => 'Location / Room', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'fixture_type',  'label' => 'Fixture Type',    'data_type' => 'select', 'options' => ['WC', 'Wash Basin', 'Shower', 'Bathtub', 'Kitchen Sink', 'Tap / Mixer', 'Other']],
                ['key' => 'brand_model',   'label' => 'Brand / Model',   'data_type' => 'text'],
                ['key' => 'size',          'label' => 'Size',            'data_type' => 'text'],
                ['key' => 'finish_colour', 'label' => 'Finish / Colour', 'data_type' => 'text'],
                ['key' => 'qty',           'label' => 'Qty',             'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',       'label' => 'Remarks',         'data_type' => 'text'],
                ['key' => 'preview',       'label' => 'Preview',         'data_type' => 'image'],
            ]),
        ];
    }

    private function ironmongerySchedule(): array
    {
        return [
            'name' => 'Ironmongery / Hardware Schedule',
            'description' => 'Door/window/cabinet hardware schedule (hinges, locks, handles etc.) independent of the Door/Window/Joinery schedules.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'reference_mark', 'label' => 'Reference / Mark', 'data_type' => 'text',   'is_required' => true],
                ['key' => 'location',       'label' => 'Location',         'data_type' => 'text'],
                ['key' => 'item_type',      'label' => 'Item Type',        'data_type' => 'select', 'options' => ['Hinge', 'Lock', 'Handle', 'Door Closer', 'Door Stopper', 'Other']],
                ['key' => 'related_to',     'label' => 'Related To',       'data_type' => 'select', 'options' => ['Door', 'Window', 'Cabinet', 'Other']],
                ['key' => 'finish',         'label' => 'Finish',          'data_type' => 'text'],
                ['key' => 'brand',          'label' => 'Brand',            'data_type' => 'text'],
                ['key' => 'qty',            'label' => 'Qty',              'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',        'label' => 'Remarks',          'data_type' => 'text'],
            ]),
        ];
    }

    private function curtainBlindSchedule(): array
    {
        return [
            'name' => 'Curtain / Blind Schedule',
            'description' => 'Soft-furnishing schedule for curtains, blinds and shutters per window/door.',
            'default_uom' => 'Nos',
            'columns' => $this->cols([
                ['key' => 'location_room',    'label' => 'Location / Room',  'data_type' => 'text',   'is_required' => true],
                ['key' => 'window_door_ref',  'label' => 'Window/Door Ref',  'data_type' => 'text'],
                ['key' => 'treatment_type',   'label' => 'Treatment Type',   'data_type' => 'select', 'options' => ['Curtain', 'Roller Blind', 'Roman Blind', 'Vertical Blind', 'Shutter', 'Other']],
                ['key' => 'fabric_material',  'label' => 'Fabric / Material', 'data_type' => 'text'],
                ['key' => 'colour_pattern',   'label' => 'Colour / Pattern', 'data_type' => 'text'],
                ['key' => 'width',            'label' => 'Width',            'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'drop_height',      'label' => 'Drop / Height',    'data_type' => 'number', 'unit' => 'mm'],
                ['key' => 'track_rod_type',   'label' => 'Track / Rod Type', 'data_type' => 'text'],
                ['key' => 'qty',              'label' => 'Qty',              'data_type' => 'number', 'is_qty_source' => true],
                ['key' => 'remarks',          'label' => 'Remarks',          'data_type' => 'text'],
                ['key' => 'preview',          'label' => 'Preview',          'data_type' => 'image'],
            ]),
        ];
    }
}
