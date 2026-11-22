<?php

namespace Modules\Projects\Exports;

use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Illuminate\Support\Facades\Storage;

/**
 * Same technique as Modules\Sales\Exports\BoqExport: FromView because this
 * is one formatted document (not a tabular list), rendered through its own
 * leaner export.blade.php (a plain HTML table PhpSpreadsheet's HTML reader
 * turns into real cells) rather than the dompdf-only pdf.blade.php, since
 * PhpSpreadsheet can't render that view's CSS watermark/signature layout.
 */
class MeasurementScheduleExport implements FromView, WithDrawings
{
    protected array $viewModel;

    public function __construct(array $viewModel)
    {
        $this->viewModel = $viewModel;
    }

    public function view(): \Illuminate\Contracts\View\View
    {
        return view('projects.measurement_schedules.export', $this->viewModel);
    }

    public function drawings(): array
    {
        $logoPath = $this->viewModel['company']['logo_path'] ?? null;
        if (! $logoPath || ! Storage::disk('uploads')->exists($logoPath)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setPath(Storage::disk('uploads')->path($logoPath));
        $drawing->setHeight(70);
        $drawing->setCoordinates('A1');

        return [$drawing];
    }
}
