<?php

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Models\Product\Brand;
use Modules\Inventory\Models\Product\BrandManufacturer;
use Modules\Inventory\Models\Product\Category;
use Modules\Inventory\Models\Product\Product;
use Modules\Inventory\Models\Product\ProductAttribute;
use Modules\Inventory\Models\Product\ProductAttributeType;
use Modules\Inventory\Models\Product\ProductAttributeValue;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Inventory\Models\Product\Unit;

/**
 * Raw-material catalog for a furniture manufacturing company: wood-based
 * boards, solid timber, metal stock, and hardware/fasteners. Every
 * product gets a full set of real-world variants (thickness, size,
 * finish/colour, texture, etc.) rather than a single bare SKU.
 *
 * Entirely idempotent (firstOrCreate throughout) - safe to re-run on any
 * environment without creating duplicates.
 *
 * IMPORTANT schema quirk this seeder works around: attribute VALUES are
 * scoped to a per-product `product_attributes` junction row, not shared
 * globally across products - "Thickness: 18mm" for MDF and "Thickness:
 * 18mm" for Plywood are two distinct product_attribute_values rows, even
 * though only one shared `product_attribute_types` row ("Thickness")
 * exists underneath both. seedProduct() below handles this correctly.
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $boards = $this->brand('Generic Board Manufacturer', 'GENBRD', 'Generic Boards');
            $timber = $this->brand('Generic Timber Supplier', 'GENTBR', 'Generic Timber');
            $metal = $this->brand('Generic Metal Supplier', 'GENMTL', 'Generic Metal');
            $hardware = $this->brand('Generic Hardware Manufacturer', 'GENHDW', 'Generic Hardware');

            $sheet = $this->unit('Sheet', 'sht');
            $piece = $this->unit('Piece', 'pcs');
            $metre = $this->unit('Metre', 'm');
            $kg = $this->unit('Kilogram', 'kg');
            $box = $this->unit('Box', 'box');
            $roll = $this->unit('Roll', 'roll');

            $catBoards = $this->category('Boards', 'Wood-based sheet material: MDF, HDF, plywood, particle board, veneer, laminate.');
            $catTimber = $this->category('Solid Wood', 'Solid timber planks/boards by species.');
            $catMetal = $this->category('Metal Stock', 'Raw metal sheet, pipe/tube, and profile stock.');
            $catHardware = $this->category('Hardware & Fasteners', 'Nails, screws, hinges, slides, handles, and other fittings.');

            $thickness = $this->attributeType('Thickness');
            $size = $this->attributeType('Size');
            $finish = $this->attributeType('Finish');
            $color = $this->attributeType('Colour');
            $texture = $this->attributeType('Texture');
            $grade = $this->attributeType('Grade');
            $species = $this->attributeType('Species');
            $width = $this->attributeType('Width');
            $diameter = $this->attributeType('Diameter/Profile');
            $length = $this->attributeType('Length');
            $gauge = $this->attributeType('Gauge');

            // ---------------------------------------------------------- BOARDS

            $this->seedProduct([
                'code' => 'MDF-BOARD', 'name' => 'MDF Board', 'sku_prefix' => 'MDF',
                'description' => 'Medium Density Fibreboard, standard 1220x2440mm sheet.',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 8500, 'reorder_point' => 20,
                'dimensions' => [
                    $thickness->id => ['3mm', '6mm', '9mm', '12mm', '15mm', '18mm', '25mm'],
                    $finish->id => ['Plain', 'White Melamine', 'Black Melamine'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'HDF-BOARD', 'name' => 'HDF Board', 'sku_prefix' => 'HDF',
                'description' => 'High Density Fibreboard, used for panel backing and drawer bottoms.',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 6000, 'reorder_point' => 20,
                'dimensions' => [
                    $thickness->id => ['2mm', '3mm', '4.5mm', '6mm'],
                    $finish->id => ['Plain', 'White'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'PLYWOOD', 'name' => 'Plywood', 'sku_prefix' => 'PLY',
                'description' => 'Cross-laminated wood veneer sheet.',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 9500, 'reorder_point' => 20,
                'dimensions' => [
                    $thickness->id => ['4mm', '6mm', '9mm', '12mm', '15mm', '18mm', '25mm'],
                    $grade->id => ['MR (Moisture Resistant)', 'BWP (Boiling Water Proof)', 'Marine'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'PARTICLE-BOARD', 'name' => 'Particle Board / Chipboard', 'sku_prefix' => 'PTCL',
                'description' => 'Particle board, plain and melamine-faced (MFC).',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 7000, 'reorder_point' => 20,
                'dimensions' => [
                    $thickness->id => ['12mm', '15mm', '18mm', '25mm'],
                    $finish->id => ['Plain', 'Melamine White', 'Melamine Oak', 'Melamine Walnut', 'Melamine Grey'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'BLOCKBOARD', 'name' => 'Blockboard', 'sku_prefix' => 'BLK',
                'description' => 'Wood-core board for long, heavy panels (shelves, table tops).',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 11000, 'reorder_point' => 10,
                'dimensions' => [
                    $thickness->id => ['12mm', '19mm', '25mm', '32mm'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'VENEER-SHEET', 'name' => 'Veneer Sheet', 'sku_prefix' => 'VNR',
                'description' => 'Thin natural wood veneer for surface finishing.',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 4500, 'reorder_point' => 15,
                'dimensions' => [
                    $species->id => ['Oak', 'Walnut', 'Teak', 'Mahogany', 'Ash'],
                    $thickness->id => ['0.6mm', '1mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'HPL-LAMINATE', 'name' => 'High Pressure Laminate (HPL) Sheet', 'sku_prefix' => 'HPL',
                'description' => 'Decorative surface laminate for boards and panels.',
                'brand' => $boards, 'unit' => $sheet, 'category' => $catBoards,
                'price_base' => 5500, 'reorder_point' => 15,
                'dimensions' => [
                    $color->id => ['White', 'Black', 'Grey', 'Oak Woodgrain', 'Walnut Woodgrain', 'Red', 'Blue'],
                    $texture->id => ['Glossy', 'Matt', 'Suede'],
                    $thickness->id => ['1mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'EDGE-BANDING', 'name' => 'PVC Edge Banding Tape', 'sku_prefix' => 'EDGE',
                'description' => 'Edge-sealing tape matching common board finishes.',
                'brand' => $boards, 'unit' => $roll, 'category' => $catBoards,
                'price_base' => 2500, 'reorder_point' => 30,
                'dimensions' => [
                    $color->id => ['White', 'Black', 'Oak', 'Walnut', 'Grey'],
                    $width->id => ['18mm', '22mm', '50mm'],
                ],
            ]);

            // ---------------------------------------------------------- SOLID WOOD

            $this->seedProduct([
                'code' => 'TIMBER-PLANK', 'name' => 'Solid Timber Plank', 'sku_prefix' => 'WOOD',
                'description' => 'Sawn solid wood planks by species and thickness.',
                'brand' => $timber, 'unit' => $piece, 'category' => $catTimber,
                'price_base' => 6500, 'reorder_point' => 25,
                'dimensions' => [
                    $species->id => ['Mahogany', 'Iroko', 'Opepe', 'Afara', 'Mukwa', 'Teak', 'Obeche'],
                    $thickness->id => ['25mm', '38mm', '50mm'],
                ],
            ]);

            // ---------------------------------------------------------- METAL STOCK

            $this->seedProduct([
                'code' => 'STEEL-SHEET', 'name' => 'Mild Steel Sheet', 'sku_prefix' => 'MSS',
                'description' => 'Flat mild steel sheet/plate stock.',
                'brand' => $metal, 'unit' => $sheet, 'category' => $catMetal,
                'price_base' => 15000, 'reorder_point' => 10,
                'dimensions' => [
                    $thickness->id => ['0.8mm', '1mm', '1.5mm', '2mm', '3mm'],
                    $size->id => ['1220x2440mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'STEEL-PIPE', 'name' => 'Steel Pipe/Tube', 'sku_prefix' => 'SPT',
                'description' => 'Round and square steel tube for frames and legs.',
                'brand' => $metal, 'unit' => $metre, 'category' => $catMetal,
                'price_base' => 3500, 'reorder_point' => 40,
                'dimensions' => [
                    $diameter->id => ['12mm Round', '19mm Round', '25x25mm Square', '40x40mm Square'],
                    $thickness->id => ['1mm', '1.5mm'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'ALU-PROFILE', 'name' => 'Aluminium Profile', 'sku_prefix' => 'ALU',
                'description' => 'Aluminium extrusion profiles for frames and trims.',
                'brand' => $metal, 'unit' => $metre, 'category' => $catMetal,
                'price_base' => 4000, 'reorder_point' => 30,
                'dimensions' => [
                    $diameter->id => ['U-Channel', 'L-Angle', 'Flat Bar'],
                    $size->id => ['20mm', '25mm', '40mm'],
                ],
            ]);

            // ---------------------------------------------------------- HARDWARE & FASTENERS

            $this->seedProduct([
                'code' => 'WIRE-NAILS', 'name' => 'Wire Nails', 'sku_prefix' => 'NAIL',
                'description' => 'Standard steel wire nails, sold by size.',
                'brand' => $hardware, 'unit' => $kg, 'category' => $catHardware,
                'price_base' => 1200, 'reorder_point' => 50,
                'dimensions' => [
                    $length->id => ['1 inch', '1.5 inch', '2 inch', '2.5 inch', '3 inch', '4 inch'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'WOOD-SCREWS', 'name' => 'Wood/Chipboard Screws', 'sku_prefix' => 'SCRW',
                'description' => 'Self-tapping wood screws by length and gauge.',
                'brand' => $hardware, 'unit' => $box, 'category' => $catHardware,
                'price_base' => 2200, 'reorder_point' => 40,
                'dimensions' => [
                    $length->id => ['1 inch', '1.5 inch', '2 inch', '3 inch'],
                    $gauge->id => ['#6', '#8'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'HINGES', 'name' => 'Cabinet Hinges', 'sku_prefix' => 'HNG',
                'description' => 'Butt, concealed/soft-close, and piano hinges.',
                'brand' => $hardware, 'unit' => $piece, 'category' => $catHardware,
                'price_base' => 450, 'reorder_point' => 60,
                'dimensions' => [
                    $finish->id => ['Butt Hinge', 'Concealed Soft-Close Hinge', 'Piano Hinge'],
                    $size->id => ['2 inch', '3 inch', '4 inch'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'DRAWER-SLIDES', 'name' => 'Drawer Slides', 'sku_prefix' => 'SLD',
                'description' => 'Telescopic drawer slide rails by length.',
                'brand' => $hardware, 'unit' => $piece, 'category' => $catHardware,
                'price_base' => 1800, 'reorder_point' => 40,
                'dimensions' => [
                    $length->id => ['12 inch', '16 inch', '18 inch', '20 inch', '24 inch'],
                ],
            ]);

            $this->seedProduct([
                'code' => 'CABINET-HANDLES', 'name' => 'Cabinet Handles & Knobs', 'sku_prefix' => 'HDL',
                'description' => 'Pull handles and knobs in various finishes.',
                'brand' => $hardware, 'unit' => $piece, 'category' => $catHardware,
                'price_base' => 900, 'reorder_point' => 50,
                'dimensions' => [
                    $finish->id => ['Chrome', 'Matte Black', 'Brushed Nickel', 'Gold'],
                    $grade->id => ['Bar Handle', 'Knob'],
                ],
            ]);
        });
    }

    private function unit(string $name, string $symbol): Unit
    {
        return Unit::firstOrCreate(['name' => $name], ['symbol' => $symbol]);
    }

    private function brand(string $manufacturerName, string $brandCode, string $brandName): Brand
    {
        $manufacturer = BrandManufacturer::firstOrCreate(['manufacturer_name' => $manufacturerName]);

        return Brand::firstOrCreate(
            ['brand_code' => $brandCode],
            ['manufacturer_id' => $manufacturer->id, 'brand_name' => $brandName]
        );
    }

    private function category(string $name, string $description): Category
    {
        return Category::firstOrCreate(['name' => $name], ['description' => $description]);
    }

    private function attributeType(string $name): ProductAttributeType
    {
        return ProductAttributeType::firstOrCreate(['name' => $name]);
    }

    /**
     * Creates one Product, assigns it to its category, builds a
     * per-product ProductAttribute + ProductAttributeValue set for every
     * dimension given, then generates every variant in the cartesian
     * product of those dimensions - e.g. 7 thicknesses x 3 finishes = 21
     * variants for MDF, each with the right attribute values attached.
     *
     * $def['dimensions'] is [attribute_type_id => [value, value, ...]].
     */
    private function seedProduct(array $def): Product
    {
        $product = Product::firstOrCreate(
            ['product_code' => $def['code']],
            [
                'product_name' => $def['name'],
                'product_description' => $def['description'],
                'brand_id' => $def['brand']->id,
                'unit_id' => $def['unit']->id,
                'is_active' => true,
            ]
        );

        $product->categories()->syncWithoutDetaching([$def['category']->id]);

        $valueIdsByType = [];
        foreach ($def['dimensions'] as $attributeTypeId => $values) {
            $productAttribute = ProductAttribute::firstOrCreate([
                'product_id' => $product->id,
                'attribute_type_id' => $attributeTypeId,
            ]);

            foreach ($values as $value) {
                $pav = ProductAttributeValue::firstOrCreate([
                    'product_attribute_id' => $productAttribute->id,
                    'value' => $value,
                ]);

                $valueIdsByType[$attributeTypeId][$value] = $pav->id;
            }
        }

        foreach ($this->cartesian($def['dimensions']) as $combo) {
            $skuSuffix = implode('-', array_map(
                fn ($v) => Str::upper(Str::slug($v, '')),
                array_values($combo)
            ));
            $sku = $def['sku_prefix'].'-'.$skuSuffix;

            $variant = ProductVariant::firstOrCreate(
                ['sku' => $sku],
                [
                    'product_id' => $product->id,
                    'item_type' => 'raw',
                    'price' => $def['price_base'],
                    'reorder_point' => $def['reorder_point'] ?? 10,
                ]
            );

            $attributeValueIds = [];
            foreach ($combo as $attributeTypeId => $value) {
                $attributeValueIds[] = $valueIdsByType[$attributeTypeId][$value];
            }
            $variant->attributeValues()->sync($attributeValueIds);
        }

        return $product;
    }

    /**
     * Cartesian product of [key => [v1, v2, ...], key => [v1, v2, ...]]
     * into a flat list of [key => v, key => v] combinations, preserving
     * each dimension's own key throughout.
     */
    private function cartesian(array $dimensions): array
    {
        $result = [[]];

        foreach ($dimensions as $key => $values) {
            $append = [];
            foreach ($result as $combo) {
                foreach ($values as $value) {
                    $append[] = $combo + [$key => $value];
                }
            }
            $result = $append;
        }

        return $result;
    }
}
