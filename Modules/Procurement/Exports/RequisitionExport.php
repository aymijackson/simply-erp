<?php

namespace Modules\Procurement\Exports;

use Maatwebsite\Excel\Concerns\FromView;

class RequisitionExport implements FromView
{
    protected array $viewModel;

    public function __construct(array $viewModel)
    {
        $this->viewModel = $viewModel;
    }

    public function view(): \Illuminate\Contracts\View\View
    {
        return view('procurement.purchase_requisitions.export', $this->viewModel);
    }
}
