<?php

namespace Modules\HRM\Http\Controllers;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;

class HrmDocsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:hrm.docs.view')->only(['index', 'pdf']);
    }

    public function index()
    {
        return view('hrm.docs.index', [
            'appName' => config('app.name', 'ERP'),
        ]);
    }

    public function pdf()
    {
        $pdf = Pdf::loadView('hrm.docs.pdf', [
            'appName' => config('app.name', 'ERP'),
            'company' => pdf_company_branding(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('hrm_module_guide.pdf');
    }
}
