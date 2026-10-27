<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesSettingsController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:sales.settings.view')->only(['index']);
        $this->middleware('permission:sales.settings.edit')->only(['save']);
    }

    public function index()
    {
        $companyId = current_company_id();

        $settings = DB::table('sales_company_settings')
            ->where('company_id', $companyId)
            ->first();

        return view('sales.settings.index', [
            'settings' => $settings,
        ]);
    }

    public function save(Request $request)
    {
        $companyId = current_company_id();

        $data = $request->validate([
            'require_unique_quote_catalog_code' => 'nullable|boolean',
        ]);

        DB::table('sales_company_settings')->updateOrInsert(
            ['company_id' => $companyId],
            [
                'require_unique_quote_catalog_code' => $request->boolean('require_unique_quote_catalog_code'),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->audit('sales.settings', 'updated', 'Sales settings updated.');

        return response()->json(['message' => 'Sales settings saved successfully.']);
    }
}
