<?php

namespace Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;

class ProductionDocsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:production.docs.view')->only(['index', 'pdf']);
    }

    public function index()
    {
        return view('production.docs.index', [
            'appName' => config('app.name', 'ERP'),
        ]);
    }

    public function pdf()
    {
        $pdf = Pdf::loadView('production.docs.pdf', [
            'appName' => config('app.name', 'ERP'),
            'company' => pdf_company_branding(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('production_module_guide.pdf');
    }
}
