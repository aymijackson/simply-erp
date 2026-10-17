<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Inventory\Models\Brand;
use Modules\Inventory\Models\Product\BrandManufacturer;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\ProductInstance;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Invoice;
use Modules\Inventory\Models\ManufacturingProcess;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\Validator;

class InventoryController extends Controller
{
    public function index()
    {
        // Fetch inventory summary data
        $itemsInStock = Product::count();
        $lowStockCount = Product::where('product_stock_quantity', '<', 10)->count(); // Example threshold
        $outOfStockCount = Product::where('product_stock_quantity', 0)->count();
        $newOrders = StockMovement::where('movement_type', 'inbound')->count(); // Adjust based on your logic

        // Fetch recent stock movements
        $recentTransactions = StockMovement::latest()->take(5)->get();

        // Fetch total product instances
        $totalProductInstances = ProductInstance::count();
        $productInstances = ProductInstance::with('product')->latest()->take(5)->get();

        return view('inventory::dashboard', compact(
            'itemsInStock', 'lowStockCount', 'outOfStockCount', 'newOrders', 'recentTransactions', 'totalProductInstances', 'productInstances'
        ));
    }

    /**
     * List all brands.
     */
    
    public function logout(Request $request)
    {
        auth()->logout();
    
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    
        return redirect()->route('login');
    }
    
     public function brands()
     {
        $data['manufacturers'] = BrandManufacturer::all();
         return view('inventory::brands.index', $data);
     }

     
    public function brands_datatable(Request $request)
    {
        $brands = Brand::with('manufacturer')->select(['id', 'manufacturer_id', 'brand_name', 'brand_code']);
    
    return DataTables::of($brands)
        ->addColumn('manufacturer_name', function ($brand) {
            return $brand->manufacturer ? $brand->manufacturer->manufacturer_name : 'N/A';
        })
        ->addColumn('action', function ($brand) {
            return '
                <button class="btn btn-sm btn-warning edit" data-id="' . $brand->id . '">
                    <i class="fas fa-edit"></i>
                </button>
                <button class="btn btn-sm btn-danger delete" data-id="' . $brand->id . '">
                    <i class="fas fa-trash"></i>
                </button>';
        })
        ->rawColumns(['action'])
        ->make(true);
    }
    
    public function store_brand(Request $request)
    {
        // Validate the request data
        $request->validate([
            'manufacturer_id' => 'required|exists:brand_manufacturers,id',
            'brand_name' => 'required|string|max:255|unique:brands,brand_name',
            'brand_code' => 'required|string|max:50|unique:brands,brand_code',
        ]);

        try {
            // Create new brand
            $brand = Brand::create([
                'manufacturer_id' => $request->manufacturer_id,
                'brand_name' => $request->brand_name,
                'brand_code' => $request->brand_code,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Brand added successfully!',
                'brand' => $brand
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error saving brand: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing brand.
     */
    public function update(Request $request, Brand $brand)
    {
        $validator = Validator::make($request->all(), [
            'manufacturer_id' => 'required|exists:manufacturers,id',
            'brand_name' => 'required|string|max:255|unique:brands,brand_name,' . $brand->id,
            'brand_code' => 'required|string|max:50|unique:brands,brand_code,' . $brand->id,
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $brand->update([
            'manufacturer_id' => $request->manufacturer_id,
            'brand_name' => $request->brand_name,
            'brand_code' => $request->brand_code,
        ]);

        return response()->json(['success' => true, 'message' => 'Brand updated successfully!', 'brand' => $brand]);
    }

    /**
     * Delete a brand.
     */
    public function destroy_brand(Brand $brand)
    {
        $brand->delete();
        return response()->json(['success' => true, 'message' => 'Brand deleted successfully!']);
    }

     public function manufacturers()
     {
         return view('inventory::manufacturers.index');
     }

     
    public function manufacturers_datatable(Request $request)
    {
        // Fetch all manufacturers (adjust columns as needed)
        $manufacturers = BrandManufacturer::select(['id', 'manufacturer_name'])
                    ->whereNotNull('manufacturer_name')
                    ->where('manufacturer_name', '!=', '');
        return DataTables::of($manufacturers)
            // Map the 'name' attribute to 'manufacturer_name' for the table
            ->addColumn('manufacturer_name', function ($row) {
                return $row->manufacturer_name;
            })
            // Add an 'action' column with edit and delete buttons
            ->addColumn('action', function ($row) {
                $editBtn = '<button class="btn btn-sm btn-primary edit" data-id="' . $row->id . '" data-name="'. $row->manufacturer_name .'">Edit</button>';
                $deleteBtn = '<button class="btn btn-sm btn-danger delete" data-id="' . $row->id . '">Delete</button>';
                return $editBtn . ' ' . $deleteBtn;
            })
            // Ensure that HTML in the action column is rendered
            ->rawColumns(['action'])
            ->make(true);
    }

    
    public function get_manufacturers_metrics()
    {
        $totalManufacturers = BrandManufacturer::count();

        return response()->json([
            'total' => $totalManufacturers,
        ]);
    }

    public function destroy_manufacturer($id)
    {
        try {
            $manufacturer = BrandManufacturer::findOrFail($id);
            $manufacturer->delete();

            return response()->json(['success' => true, 'message' => 'Manufacturer deleted successfully.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error deleting manufacturer.'], 500);
        }
    }

    public function store_manufacturer(Request $request)
    { 
        $validator = Validator::make($request->all(), [
            'manufacturer_name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $manufacturer = BrandManufacturer::updateOrCreate(
            ['id' => $request->id], // If `id` exists, update. Otherwise, create.
            ['manufacturer_name' => $request->manufacturer_name]
        );

        return response()->json(['success' => true, 'message' => 'Manufacturer saved successfully.', 'manufacturer' => $manufacturer]);
    }

    /**
     * List all products.
     */
    public function products()
    {
        $products = Product::all();
        return view('inventory::products.index', compact('products'));
    }

    /**
     * Create a new product.
     */
    public function storeProduct(Request $request)
    {
        $request->validate([
            'product_code' => 'required|unique:products',
            'product_name' => 'required|string',
            'product_price' => 'required|numeric',
            'category_id' => 'required|exists:item_categories,id',
            'group_id' => 'required|exists:item_groups,id',
        ]);

        Product::create($request->all());

        return redirect()->route('inventory.products')->with('success', 'Product added successfully.');
    }

    /**
     * Manage product instances.
     */
    public function productInstances($productId)
    {
        $instances = ProductInstance::where('product_id', $productId)->get();
        return view('inventory::instances.index', compact('instances'));
    }

    /**
     * Add a new product instance.
     */
    public function storeProductInstance(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'serial_number' => 'required|unique:product_instances',
        ]);

        ProductInstance::create($request->all());

        return back()->with('success', 'Product instance added successfully.');
    }

    public function get_products_metrics()
    {
        $totalRawMaterials = Product::count();
        $lowStock = Product::where('product_stock_quantity', '<', 10)->where('product_stock_quantity', '>', 0)->count();
        $outOfStock = Product::where('product_stock_quantity', '=', 0)->count();

        return response()->json([
            'total' => $totalRawMaterials,
            'lowStock' => $lowStock,
            'outOfStock' => $outOfStock,
        ]);
    }

    /**
     * Track stock movements.
     */
    public function stockMovements()
    {
        $movements = StockMovement::latest()->get();
        return view('inventory::stock.movements', compact('movements'));
    }

    /**
     * Record stock movement.
     */
    public function recordStockMovement(Request $request)
    {
        $request->validate([
            'product_instance_id' => 'required|exists:product_instances,id',
            'movement_type' => 'required|in:inbound,outbound',
            'quantity' => 'required|numeric|min:1',
        ]);

        StockMovement::create($request->all());

        return back()->with('success', 'Stock movement recorded.');
    }

    /**
     * Manage suppliers.
     */
    public function suppliers()
    {
        $suppliers = Supplier::all();
        return view('inventory::suppliers.index', compact('suppliers'));
    }

    /**
     * Add a new supplier.
     */
    public function storeSupplier(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:suppliers',
            'contact' => 'required|string',
        ]);

        Supplier::create($request->all());

        return back()->with('success', 'Supplier added successfully.');
    }

    /**
     * Track manufacturing processes.
     */
    public function manufacturingProcesses()
    {
        $processes = ManufacturingProcess::all();
        return view('inventory::manufacturing.index', compact('processes'));
    }

    /**
     * Record a manufacturing process.
     */
    public function storeManufacturingProcess(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'worker_id' => 'required|exists:workers,id',
            'process_details' => 'required|string',
        ]);

        ManufacturingProcess::create($request->all());

        return back()->with('success', 'Manufacturing process recorded.');
    }

    /**
     * Manage invoices.
     */
    public function invoices()
    {
        $invoices = Invoice::all();
        return view('inventory::invoices.index', compact('invoices'));
    }

    /**
     * Generate an invoice.
     */
    public function storeInvoice(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'total_amount' => 'required|numeric',
        ]);

        Invoice::create($request->all());

        return back()->with('success', 'Invoice generated successfully.');
    }
}
